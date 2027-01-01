/*
 * Import d'un PDF comme modele. Tout se passe dans le navigateur : le PDF
 * n'est jamais envoye au serveur ni a un service exterieur.
 *
 *   readPdf()  lit le fichier avec pdf.js (texte positionne, logo)
 *   convert()  reconstruit paragraphes, titres et listes, puis repere les
 *              zones a remplir et les signatures (fonction pure, testee
 *              par tests/pdf-import.test.mjs)
 *
 * Le HTML produit suit le contrat de l'editeur (voir ContentRenderer). En
 * cas de doute, le texte d'origine est garde tel quel et signale : c'est un
 * document juridique, rien ne doit disparaitre en silence.
 */

const MAX_PAGES = 30;
// Zone a remplir venant d'un formulaire PDF (caracteres a usage prive).
const BLANK = '\uE000';
const SIGN = '\uE001';
// Fin d'un mot deja ecrit sur une ligne de pointilles.
const FILLED = '\uE002';

// ---------- Lecture du PDF ----------

export class ImportError extends Error {
    constructor(code) { super(code); this.code = code; }
}

export async function readPdf(file) {
    const version = new URL(import.meta.url).search; // ?v= : jamais une ancienne copie
    const pdfjs = await import('../vendor/pdfjs/pdf.min.js' + version);
    pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.min.js' + version, import.meta.url).href;

    if (/\.(pages|docx?|odt|rtf)$/i.test(file.name || '')) { throw new ImportError('format'); }

    let pdf;
    try {
        pdf = await pdfjs.getDocument({
            data: new Uint8Array(await file.arrayBuffer()), useWasm: false, enableXfa: false,
            // Donne acces au nom des polices (gras, italique).
            fontExtraProperties: true
        }).promise;
    } catch (e) {
        throw new ImportError(e && e.name === 'PasswordException' ? 'password' : 'invalid');
    }

    if (pdf.numPages > MAX_PAGES) { throw new ImportError('pages'); }

    const pages = [];
    let logo = null;

    for (let n = 1; n <= pdf.numPages; n++) {
        const page = await pdf.getPage(n);
        const view = page.getViewport({ scale: 1 });
        // Charge aussi les polices : leur nom indique le gras et l'italique.
        const ops = await page.getOperatorList();
        const content = await page.getTextContent();
        const items = [];

        content.items.forEach((it) => {
            if (typeof it.str !== 'string' || it.str === '') { return; }
            const m = pdfjs.Util.transform(view.transform, it.transform);
            const size = Math.hypot(m[2], m[3]);
            // Texte pivote (filigrane, mention en marge) : ignore.
            if (size < 1 || Math.abs(m[1]) > 0.2 * size) { return; }
            let name = '';
            try { name = page.commonObjs.get(it.fontName).name || ''; } catch { /* police non chargee */ }
            items.push({
                str: it.str, x: m[4], y: m[5], w: it.width, size: size,
                bold: /bold|black|heavy|demi/i.test(name), italic: /italic|oblique/i.test(name)
            });
        });

        (await page.getAnnotations()).forEach((a) => {
            if (a.subtype !== 'Widget' || a.hidden) { return; }
            const r = view.convertToViewportPoint(a.rect[0], a.rect[1]).concat(view.convertToViewportPoint(a.rect[2], a.rect[3]));
            const x = Math.min(r[0], r[2]), w = Math.abs(r[2] - r[0]);
            const top = Math.min(r[1], r[3]), h = Math.abs(r[3] - r[1]);
            const str = a.fieldType === 'Sig' ? SIGN : a.fieldType === 'Btn' ? (a.checkBox || a.radioButton ? '☐' : '') : BLANK;
            if (str) { items.push({ str: str, x: x, y: top + Math.min(h, 14) * 0.75, w: w, size: 10, widget: true }); }
        });

        if (n === 1) { logo = await findLogo(pdfjs, page, view, ops); }
        pages.push({ width: view.width, height: view.height, items: items });
    }

    const letters = pages.reduce((s, p) => s + p.items.reduce((a, i) => a + i.str.replace(/[^\p{L}]/gu, '').length, 0), 0);
    if (letters < 40) { throw new ImportError('scan'); }

    return { pdf: pdf, pages: pages, logo: logo };
}

/** Plus grande image en haut de la premiere page, decoupee dans le rendu. */
async function findLogo(pdfjs, page, view, ops) {
    const O = pdfjs.OPS;
    const images = [O.paintImageXObject, O.paintInlineImageXObject, O.paintImageMaskXObject].filter((v) => v !== undefined);
    const stack = [];
    let m = view.transform.slice();
    let best = null;

    ops.fnArray.forEach((fn, i) => {
        const args = ops.argsArray[i];
        if (fn === O.save || fn === O.paintFormXObjectBegin) {
            stack.push(m.slice());
            if (fn === O.paintFormXObjectBegin && args && args[0]) { m = pdfjs.Util.transform(m, Array.from(args[0])); }
        } else if (fn === O.restore || fn === O.paintFormXObjectEnd) {
            m = stack.pop() || m;
        } else if (fn === O.transform) {
            m = pdfjs.Util.transform(m, Array.from(args));
        } else if (images.includes(fn)) {
            const xs = [m[4], m[4] + m[0], m[4] + m[2], m[4] + m[0] + m[2]];
            const ys = [m[5], m[5] + m[1], m[5] + m[3], m[5] + m[1] + m[3]];
            const b = { x: Math.min(...xs), y: Math.min(...ys) };
            b.w = Math.max(...xs) - b.x;
            b.h = Math.max(...ys) - b.y;
            const fits = b.w > 20 && b.h > 10 && b.w < view.width * 0.75 && b.h < view.height * 0.25
                && b.x >= -1 && b.y >= -1 && b.y + b.h < view.height * 0.35;
            if (fits && (!best || b.w * b.h > best.w * best.h)) { best = b; }
        }
    });

    if (!best) { return null; }

    try {
        const scale = Math.min(4, 1000 / best.w);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(best.w * scale);
        canvas.height = Math.round(best.h * scale);
        await page.render({
            canvas: canvas,
            viewport: page.getViewport({ scale: scale, offsetX: -best.x * scale, offsetY: -best.y * scale })
        }).promise;
        const blob = await new Promise((done) => canvas.toBlob(done, 'image/png'));
        const middle = (best.x + best.w / 2) / view.width;
        return blob && {
            blob: blob,
            // Largeur dans la page de Belsign (A4 a 96 points par pouce).
            width: Math.max(60, Math.min(700, Math.round(best.w / view.width * 79.4) * 10)),
            align: middle < 0.4 ? 'left' : middle > 0.6 ? 'right' : 'center'
        };
    } catch {
        return null;
    }
}

// ---------- Lignes ----------

const median = (list, q = 0.5) => list.length ? list.slice().sort((a, b) => a - b)[Math.floor((list.length - 1) * q)] : 0;
const letterCount = (s) => s.replace(/[^\p{L}\p{N}]/gu, '').length;

/** Regroupe les morceaux de texte en rangees, puis en segments separes par de grands vides. */
function pageRows(page) {
    const rows = [];

    page.items.slice().sort((a, b) => a.y - b.y || a.x - b.x).forEach((it) => {
        const row = rows.slice(-3).find((r) => Math.abs(r.y - it.y) < 0.45 * Math.max(r.size, it.size));
        if (row) {
            row.items.push(it);
            if (it.size > row.size && it.str.trim()) { row.size = it.size; }
        } else {
            rows.push({ y: it.y, size: it.size, items: [it] });
        }
    });

    return rows.map((row) => {
        const segs = [];
        let seg = null;
        let space = false;

        row.items.sort((a, b) => a.x - b.x).forEach((it) => {
            if (it.str.trim() === '') { space = true; return; }
            const gap = seg ? it.x - seg.x1 : 0;
            // Champ de formulaire pose sur des pointilles : une seule zone.
            if (it.widget && seg && gap < -2 && /[._…]\s*$/.test(seg.text)) { space = false; return; }
            if (!seg || gap > Math.max(2.5 * row.size, 24)) {
                seg = { x0: it.x, x1: it.x, runs: [], text: '' };
                segs.push(seg);
            } else if ((space || gap > 0.15 * row.size || it.widget) && !/\s$/.test(seg.text) && !/^\s/.test(it.str)) {
                seg.runs.push({ str: ' ', bold: it.bold, italic: it.italic });
                seg.text += ' ';
            }
            const str = it.str.normalize('NFC').replace(/\s+/g, ' ');
            seg.runs.push({ str: str, bold: !!it.bold, italic: !!it.italic });
            seg.text += str;
            seg.x1 = Math.max(seg.x1, it.x + it.w);
            space = false;
        });

        // Puce isolee suivie d'une tabulation : meme segment que son texte.
        if (segs.length > 1 && (BULLET.test(segs[0].text + ' ') || /^(\d{1,2}|[a-zA-Z])[.)]$/.test(segs[0].text.trim()))) {
            const first = segs.shift();
            segs[0] = { x0: first.x0, x1: segs[0].x1, text: first.text + ' ' + segs[0].text, runs: first.runs.concat([{ str: ' ' }], segs[0].runs) };
        }
        // Taille du texte lui-meme : une puce est souvent plus grosse.
        const main = row.items.slice().sort((a, b) => letterCount(b.str) - letterCount(a.str))[0];
        return { y: row.y, size: letterCount(main.str) ? main.size : row.size, segs: segs };
    }).filter((r) => r.segs.length);
}

/** Cherche un couloir vertical vide (texte sur deux colonnes). */
function findColumns(rows, width) {
    let best = null;

    for (let x = width * 0.35; x <= width * 0.65; x += 4) {
        let start = 0;
        for (let i = 0; i <= rows.length; i++) {
            const crosses = i === rows.length || rows[i].segs.some((s) => s.x0 < x && s.x1 > x);
            if (!crosses) { continue; }
            const block = rows.slice(start, i);
            const left = block.flatMap((r) => r.segs.filter((s) => s.x1 <= x));
            const right = block.flatMap((r) => r.segs.filter((s) => s.x0 >= x));
            const avg = (l) => l.reduce((n, s) => n + letterCount(s.text), 0) / (l.length || 1);
            const score = Math.min(left.length, right.length);
            if (score >= 6 && avg(left) >= 15 && avg(right) >= 15 && (!best || score > best.score)) {
                best = { x: x, from: start, to: i, score: score };
            }
            start = i + 1;
        }
    }
    return best;
}

function toLines(page, pageIndex, report) {
    const rows = pageRows(page);
    const col = findColumns(rows, page.width);
    const lines = [];
    let block = pageIndex * 10;

    const line = (row, segs) => ({
        page: pageIndex, block: block, y: row.y, size: row.size, height: page.height, width: page.width,
        x0: segs[0].x0, x1: segs[segs.length - 1].x1,
        runs: segs.flatMap((s, i) => i ? [{ str: '  ' }].concat(s.runs) : s.runs)
    });
    const push = (list, filter) => {
        list.forEach((row) => {
            const segs = filter ? row.segs.filter(filter) : row.segs;
            if (!segs.length) { return; }
            // Signatures cote a cote : une ligne chacune.
            if (segs.length > 1 && segs.some((s) => /signature/i.test(s.text))) {
                segs.forEach((s) => lines.push(Object.assign(line(row, [s]), { alone: true })));
            } else {
                if (segs.length > 2 && segs.every((s) => letterCount(s.text) > 0)) { report.tables = true; }
                lines.push(line(row, segs));
            }
        });
        block++;
    };

    if (col) {
        report.columns = true;
        push(rows.slice(0, col.from));
        push(rows.slice(col.from, col.to), (s) => s.x1 <= col.x);
        push(rows.slice(col.from, col.to), (s) => s.x0 >= col.x);
        push(rows.slice(col.to));
    } else {
        push(rows);
    }

    lines.forEach((l) => {
        unfill(l, report);
        l.text = l.runs.map((r) => r.str).join('');
        const inked = l.runs.filter((r) => r.str.trim());
        l.bold = inked.length > 0 && inked.every((r) => r.bold);
    });
    return lines;
}

/**
 * Mot deja ecrit par-dessus une ligne de pointilles ("....communication....",
 * parfois entremele : "..c..om..m..") : on garde le mot seul.
 */
function unfill(l, report) {
    const text = l.runs.map((r) => r.str).join('');
    if (!/^\s*[._…]{4,}.*[._…]{4,}\s*$/.test(text.replace(/…/g, '...'))) { return; }

    const dots = /…|_|\.(?=[\s.…_])|(?<=[\s.…_])\./g;
    const word = text.replace(dots, '').trim();
    if (!/^[\p{L}'’-]{4,30}[.,;]?$/u.test(word) || matchLabel(plain(word), '')) { return; }

    report.prefilled.push(word);
    report.dropped += text.match(dots).join('');
    l.runs = [{ str: word + FILLED, bold: false, italic: false }];
}

/** En-tetes et pieds de page repetes, numeros de page. */
function dropRepeated(lines, pageCount, report) {
    const edge = (l) => l.y < l.height * 0.09 || l.y > l.height * 0.9;
    const shape = (l) => l.text.trim().replace(/\d+/g, '#');
    const seen = {};

    lines.filter(edge).forEach((l) => { (seen[shape(l)] = seen[shape(l)] || new Set()).add(l.page); });

    return lines.filter((l) => {
        if (!edge(l)) { return true; }
        const number = /^(page\s*)?[-–]?\s*\d{1,3}\s*[-–]?(\s*(\/|sur|of|de)\s*\d{1,3})?$/i.test(l.text.trim());
        if (!number && !(pageCount > 1 && seen[shape(l)].size > pageCount / 2 && seen[shape(l)].size > 1)) { return true; }
        const text = l.text.trim();
        if (!number && !report.removed.includes(text)) { report.removed.push(text); }
        report.dropped += text;
        return false;
    });
}

// ---------- Paragraphes ----------

const BULLET = /^\s*[\u0000-\u0008\u000e-\u001f\u007f\u2022\u25cf\u25aa\u25ab\u25a0\u25cb\u25e6\u2043\u2023\u27a2\u2713\u2714\uf0b7\uf0a7\uf0d8\uf0fc\u00b7\-\u2013\u2014*]\s+(?=\S)/; // eslint-disable-line no-control-regex
const ENDS_BLANK = /([._…\uE000]\s*){3,}$|\uE000\s*$/;
const ONLY_BLANK = /^(?=.*[._…\uE000])[\s._…\uE000;,]+$/;

function toParagraphs(lines) {
    const blocks = {};
    lines.forEach((l) => {
        const b = blocks[l.block] = blocks[l.block] || { left: Infinity, right: 0 };
        b.left = Math.min(b.left, l.x0);
        b.right = Math.max(b.right, l.x1);
    });

    const ratios = [];
    lines.forEach((l, i) => {
        const p = lines[i - 1];
        const r = p && p.block === l.block ? (l.y - p.y) / l.size : 0;
        if (r > 0.9 && r < 2.4) { ratios.push(r); }
    });
    const spacing = median(ratios, 0.25) || 1.3;

    const usual = median(lines.map((l) => l.size));

    lines.forEach((l) => {
        const b = blocks[l.block];
        const inLeft = l.x0 - b.left, inRight = b.right - l.x1;
        const middle = (l.x0 + l.x1) / 2;
        const centered = Math.abs(inLeft - inRight) < 12 || Math.abs(middle - l.width / 2) < 6;
        // Une ligne presque pleine n'est pas centree : c'est un texte en retrait.
        const narrow = l.size > 1.2 * usual || l.x1 - l.x0 < (b.right - b.left) * 0.8;
        l.align = inLeft > 2 * l.size && centered && narrow && inRight > 2 * l.size ? 'center'
            : inLeft > (b.right - b.left) * 0.5 && inRight < 4 * l.size && !l.alone ? 'right' : '';
        l.bullet = BULLET.test(l.text);
    });

    const paras = [];
    let prev = null;

    lines.forEach((l) => {
        const para = paras[paras.length - 1];
        if (!para || breaks(prev, l, para, blocks, spacing)) {
            paras.push({ lines: [l], bullet: l.bullet, align: l.align, size: l.size, x0: l.x0, bold: l.bold });
        } else {
            para.lines.push(l);
        }
        prev = l;
    });

    // Puces dessinees (et non ecrites) : paragraphes en retrait qui suivent
    // une ligne terminee par deux-points.
    paras.forEach((p, i) => {
        const before = paras[i - 1];
        const shift = p.x0 - blocks[p.lines[0].block].left;
        const text = p.lines.map((l) => l.text).join(' ').trim();
        if (!before || p.bullet || p.align || shift < 1.2 * p.size || shift > 6 * p.size) { return; }
        if (ENDS_BLANK.test(text) || /^(\d{1,2}|[a-zA-Z])[.)]/.test(text)) { return; }
        if (/:\s*$/.test(before.lines[before.lines.length - 1].text) || (before.drawn && Math.abs(before.x0 - p.x0) < 2)) {
            p.bullet = p.drawn = true;
        }
    });
    return paras;
}

function breaks(prev, l, para, blocks, spacing) {
    if (l.bullet || l.alone || prev.alone) { return true; }
    if (ONLY_BLANK.test(l.text)) { return false; }
    // Canva melange 9 et 10 points dans un meme paragraphe.
    if (Math.max(l.size, prev.size) > 1.15 * Math.min(l.size, prev.size)) { return true; }

    const lower = /^\s*[\p{Ll}(,;]/u.test(l.text);
    const open = !/[.:;!?]\s*$/.test(prev.text);
    if (ENDS_BLANK.test(prev.text)) { return !lower; }
    // Apres deux-points : nouvelle phrase, ou liste en retrait.
    if (/:\s*$/.test(prev.text) && (!lower || l.x0 - prev.x0 > 1.2 * l.size)) { return true; }
    if (l.block !== prev.block) { return !(lower && open); }
    // Phrase qui continue : minuscule, sans ponctuation finale avant.
    if (lower && open && l.y - prev.y < Math.min(2.2, 1.9 * spacing) * l.size) { return false; }
    if (l.y - prev.y > 1.3 * spacing * l.size) { return true; }
    if (l.align !== para.align && (l.align === 'center' || para.align === 'center')) { return true; }
    if (l.bold !== prev.bold && !lower) { return true; }
    if (para.align === 'center') { return false; }

    // Ligne presque pleine sans ponctuation forte : la marge de droite peut
    // etre faussee par une seule ligne plus large que les autres.
    const b = blocks[l.block];
    if (open && prev.x1 - b.left > 0.85 * (b.right - b.left)) { return false; }
    if (para.bullet && l.x0 <= para.x0 + 1 && !lower) { return true; }

    // Le premier mot aurait tenu sur la ligne precedente : retour voulu.
    const word = l.text.trim().split(/\s/)[0].length;
    const charWidth = (l.x1 - l.x0) / Math.max(1, l.text.length);
    if (prev.x1 + (word + 1) * charWidth < blocks[l.block].right - l.size) { return true; }

    // Retrait de premiere ligne.
    return !para.bullet && l.x0 - prev.x0 > l.size && !lower;
}

/** Caracteres d'un paragraphe, avec leur mise en forme. */
function paragraphChars(para, report) {
    const chars = [];
    const add = (str, r) => { for (const c of str.split('')) { chars.push({ c: c, b: !!r.bold, i: !!r.italic }); } };

    para.lines.forEach((l, n) => {
        if (n > 0) {
            while (chars.length && /\s/.test(chars[chars.length - 1].c)) { chars.pop(); }
            const last = chars.length ? chars[chars.length - 1] : { c: '' };
            if (last.c === '\u00ad') {
                chars.pop();
            } else if (last.c === '-' && /\p{L}/u.test((chars[chars.length - 2] || {}).c || '') && /^\s*\p{Ll}/u.test(l.text)) {
                // "peut-/etre" ou mot coupe ? Le tiret est garde et signale.
                report.hyphens.push((l0(para.lines[n - 1].text) + l.text.trim().split(/\s/)[0]));
            } else {
                add(' ', { bold: last.b, italic: last.i });
            }
        }
        l.runs.forEach((r) => add(r.str, r));
    });

    while (chars.length && /\s/.test(chars[0].c)) { chars.shift(); }
    if (para.bullet && !para.drawn) {
        report.dropped += chars.shift().c;
        while (chars.length && /\s/.test(chars[0].c)) { chars.shift(); }
    }
    while (chars.length && /\s/.test(chars[chars.length - 1].c)) { chars.pop(); }
    chars.forEach((ch) => { if (/[\uf0a8\uf06f\u25a1\u2610]/.test(ch.c)) { ch.c = '☐'; report.checkboxes = true; } });
    return chars;
}

const l0 = (text) => text.trim().split(/\s/).pop();

// ---------- Champs ----------

/** Minuscules sans accents, longueur inchangee (positions conservees). */
const plain = (s) => s.split('').map((c) => (c === '’' ? '\'' : (c.normalize('NFD')[0] || c).toLowerCase())).join('');

// Libelles precedant une zone a remplir. Le plus proche de la zone gagne.
const RULES = [
    [/\bsignatures?\b/g, ['@signature']],
    // Finalite : aucun champ equivalent, la zone est gardee et signalee.
    [/\b(aux|a des) fins? (de|d')|\bdans le but (de|d')|\bfor the purposes? of\b/g, ['@inconnu']],
    [/\bautorise,?( par la presente,?)?\s*$/g, ['client']],
    [/\bnoms?\s*(et|\/|,|&|-)\s*prenoms?\b|\bfull name\b/g, ['nom', 'prenom']],
    [/\bprenoms?\s*(et|\/|,|&|-)\s*noms?\b/g, ['prenom', 'nom']],
    [/\bsoussigne\b(\s*\(?e?\)?(\s*\(?s\)?)?)?|\bundersigned\b/g, ['prenom', 'nom']],
    [/\bprenoms?\b|\b(first|given) names?\b/g, ['prenom']],
    [/\bnoms?( de famille| de naissance| d'usage)?\b|\b(last|family) name\b|\bsurname\b/g, ['nom']],
    [/\bname\b/g, ['prenom', 'nom']],
    [/\bnom (de la |du |de l')?(societe|production|producteur|client|entreprise|structure|association)\b|\b(societe|production|producteur|entreprise|client|company|producer)\b/g, ['client']],
    [/\bdate de naissance\b|\bnee?\s*(\(e\))?\s*le\b|\bdate of birth\b|\bborn on\b/g, ['date_naissance']],
    [/\blieu de naissance\b|\bnee?\s*(\(e\))?\s*a\b|\bplace of birth\b|\bborn in\b/g, ['lieu_naissance']],
    [/\bdemeurant\b|\bdomicilie?e?\b|\bdomicile\b|\bresidant\b|\badresse( postale| complete)?\b|\bresiding\b|\b(home )?address\b/g, ['domicile']],
    [/\btel\b|\btelephone\b|\bportable\b|\bmobile\b|\bphone( number)?\b/g, ['telephone']],
    [/\b(adresse )?(e-?mail( address)?|courriel|mel)\b/g, ['email']],
    [/\b(fait|signe) a\b|\blieu( du tournage| de tournage| de la prise de vues?)?\b|\b(signed|done) (at|in)\b|\bplace\b|\blocation\b/g, ['lieu']],
    [/\bdate\s*(et|\/|,|&|-|and)\s*(lieu|place)\b/g, ['date_autorisation', 'lieu']],
    [/\b(lieu|place)\s*(et|\/|,|&|-|and)\s*date\b/g, ['lieu', 'date_autorisation']],
    [/\bdate\b|(^|[\s,])le\s*:?\s*$|(^|[\s,])on\s*:?\s*$/g, ['date_autorisation']],
    [/\bsupports?( de diffusion)?\b|\bmedia\b/g, ['support_diffusion']]
];
// Libelles reconnus comme debut du champ suivant ("Nom :   Prenom :").
const NEXT_LABEL = /^(pre)?noms?\b|^date\b|^lieu\b|^adresse\b|^tel|^e-?mail|^courriel|^nee?\b|^le\s*:|^(first|last|family|given) name|^surname|^address|^phone|^place\b/;

function matchLabel(label, previousKey, strict) {
    let best = null;
    RULES.forEach((rule) => {
        for (const m of label.matchAll(rule[0])) {
            const end = m.index + m[0].trimEnd().length;
            const between = label.slice(end);
            // Sans pointilles, le libelle doit toucher les deux-points.
            if (strict && !/^\s*(\([^)]*\))?\s*:?\s*$/.test(between)) { continue; }
            if (between.length > 32 || /[.;!?]\s/.test(between.replace(/\b(m|mr|mme|mlle|mrs|ms)\./g, ''))) { continue; }
            if (!best || end > best.end || (end === best.end && m[0].trim().length > best.length)) {
                best = { end: end, length: m[0].trim().length, keys: rule[1] };
            }
        }
    });
    if (!best && /(^|[\s,])(a|in)\s*:?\s*$/.test(label) && previousKey === 'date_naissance') { return ['lieu_naissance']; }
    if (!best && previousKey === 'date_autorisation' && /^[\s,]*(a|in|at)\s*:?\s*$/.test(label)) { return ['lieu']; }
    return best && best.keys[0] !== '@inconnu' ? best.keys : null;
}

/** Zones a remplir d'un paragraphe : pointilles, soulignes, champs de formulaire, "Nom :" sans rien apres. */
function findBlanks(text) {
    const found = [];
    const datePattern = '(?:[._…]\\s?){1,}\\s*\\/\\s*(?:[._…]\\s?){1,}\\s*\\/\\s*(?:(?:20)?\\d{2}\\s?(?:[._…]\\s?)*|(?:[._…]\\s?){1,})';

    for (const m of text.matchAll(new RegExp('\\uE002[\\s._…]*|' + datePattern + '|[\\uE000\\uE001]|(?:[._…]\\s?)*[._…]', 'g'))) {
        const s = m[0];
        if (s[0] === FILLED) { found.push({ start: m.index, end: m.index + s.length, filled: true }); continue; }
        const weight = (s.match(/[._]/g) || []).length + 3 * (s.match(/…/g) || []).length + 3 * (s.match(/_/g) || []).length;
        const afterColon = /:\s*$/.test(text.slice(0, m.index));
        if (/[\uE000\uE001/]/.test(s) || weight >= 6 || (afterColon && weight >= 2)) {
            found.push({ start: m.index, end: m.index + s.replace(/\s+$/, '').length });
        }
    }

    if (text.length < 140) {
        for (const m of text.matchAll(/:/g)) {
            const at = m.index + 1;
            const rest = plain(text.slice(at)).trim();
            if ((rest === '' || NEXT_LABEL.test(rest)) && !found.some((b) => b.start >= at && text.slice(at, b.start).trim() === '')) {
                found.push({ start: at, end: at, soft: true });
            }
        }
        // "Je/nous soussigne(e)(s) :        /" : zones dessinees, pas ecrites.
        const two = /^(.*soussigne.*:)(\s*\/)\s*$/.exec(plain(text));
        if (two) {
            found.push({ start: two[1].length, end: two[1].length, soft: true }, { start: text.length, end: text.length, soft: true });
        }

        // "Fait a      , le" : des espaces en guise de zones a remplir.
        const made = /^(\W*(?:fait|signe) a)(\s*,?\s*)(le\b)?\s*:?\s*$/.exec(plain(text));
        if (made && !found.length) {
            found.push({ start: made[1].length, end: made[1].length, soft: true });
            if (made[3]) { found.push({ start: text.length, end: text.length, soft: true }); }
        }
        found.sort((a, b) => a.start - b.start);
    }
    return found;
}

const MINOR_START = /^\W*(si|dans le cas|pour les?|pour un|en cas|a remplir|cas|if|for)\b.{0,70}\b(mineure?s?|minors?)\b|^\W*autorisation parentale\b|^\W*representants?\W.{0,6}lega(l|ux)\b.{0,20}$|^\W*(parental|guardian) consent\b/;
const GUARDIAN = /representant|parent|tuteur|tutrice|\bpere\b|\bmere\b|guardian/;
const COMPANY = /product|societe|producteur|entreprise|client|realisat|photographe|company/;

function isSignatureLabel(p) {
    if (!/\bsignatures?\b/.test(p) || p.length > 120) { return false; }
    if (/(compter|date|jour|lors|apres|avant|from|upon|of) (de |of )?(la |the |its )?(presente )?signature/.test(p)) { return false; }
    return /^\W*((date|lieu|nom|lu et approuve)\b.{0,25})?signatures?\b/.test(p) || /signatures?\b[^.]*:?\s*$/.test(p);
}

// ---------- Conversion ----------

const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

export function convert(pages, catalog) {
    const report = {
        found: [], unknown: [], signatures: [], removed: [], hyphens: [], prefilled: [], repeated: [], dropped: '',
        minor: false, companySignature: false, columns: false, tables: false, checkboxes: false, garbled: false, complete: true
    };
    const fields = Object.fromEntries(catalog.fields.map((f) => [f.key, f]));
    const signatures = Object.fromEntries(catalog.signatures.map((s) => [s.key, s]));

    const all = pages.flatMap((p, i) => toLines(p, i, report));
    // Texte d'origine : y compris les pointilles retires autour d'un mot.
    const source = all.map((l) => l.text).join('') + report.dropped;
    report.garbled = (source.match(/[\uFFFD\uE003-\uEFFF]/g) || []).length > source.length * 0.02;

    const paras = toParagraphs(dropRepeated(all, pages.length, report));
    const sizes = [];
    paras.forEach((p) => p.lines.forEach((l) => { for (let n = letterCount(l.text); n > 0; n -= 10) { sizes.push(l.size); } }));
    const body = median(sizes);
    const titleSize = Math.max(...paras.map((p) => p.size));
    const bullets = paras.filter((p) => p.bullet).map((p) => p.x0);
    const bulletLeft = Math.min(...bullets);

    const out = [];
    let kept = '';
    let minor = false;
    let guardian = 1;
    let pending = null;   // signature a poser apres la mention entre parentheses
    let lastKey = '';
    let previousHadField = false;
    const usedGuardian = new Set();
    const placed = {};

    const flush = () => {
        if (!pending) { return; }
        const s = signatures[pending];
        if (s && !report.signatures.includes(pending)) {
            const cond = s.condition ? ' ql-condition-mineur' : '';
            out.push({ html: '<div class="signature-slot' + cond + '" data-key="' + s.key + '" data-display="' + esc(s.display) + '">' + esc(s.display) + '</div>' });
            report.signatures.push(pending);
        }
        pending = null;
    };
    const askSignature = (context) => {
        if (!minor && COMPANY.test(context) && !/modele|interesse|signataire|personne|participant/.test(context)) {
            report.companySignature = true;
            return;
        }
        if (minor) {
            pending = report.signatures.includes('representant1') || /(2|second|deuxieme|mere)\b/.test(context) && report.signatures.includes('representant1')
                ? 'representant2' : 'representant1';
        } else if (!GUARDIAN.test(context)) {
            pending = 'signataire';
        } else {
            report.unknown.push(context.trim());
        }
    };

    paras.forEach((para, index) => {
        const chars = paragraphChars(para, report);
        if (!chars.length) { return; }
        const text = chars.map((c) => c.c).join('');
        const p = plain(text);
        const footer = para.lines[0].y > para.lines[0].height * 0.85 && !/signature/.test(p);
        const heading = para.size >= body * 1.18 && !para.bullet && !footer && !isSignatureLabel(p) && text.length < 200;

        if (pending && !/^\s*[("«]/.test(text) && !ONLY_BLANK.test(text)) { flush(); }

        const signed = report.signatures.includes('signataire');

        // Passage reserve aux mineurs : s'arrete au titre suivant ou des que
        // le texte reparle de la signature de la personne elle-meme.
        if (MINOR_START.test(p)) {
            minor = true;
        } else if (minor && (heading || (para.align === 'center' && para.lines[0].y > para.lines[0].height * 0.92)
            // L'encadre des mineurs a souvent ses propres "Fait a" et signature :
            // on n'en sort que si la personne n'a pas encore signe plus haut.
            || (!signed && /^\W*(fait|signe|signed|done) (a|at|in)\b/.test(p))
            || (!signed && isSignatureLabel(p) && /modele|interesse|signataire|participant|majeur/.test(p) && !GUARDIAN.test(p)))) {
            minor = false;
        }
        if (minor) { report.minor = true; }

        const edits = [];
        let from = 0;
        let signHere = false;
        const afterBlank = previousHadField;

        findBlanks(text).forEach((blank) => {
            // "Supports concernes :" qui introduit une liste.
            if (blank.soft && (paras[index + 1] || {}).bullet) { return; }
            if (blank.filled) {
                edits.push({ start: blank.start, end: blank.end, keys: [], text: ' ' });
                from = blank.end;
                return;
            }

            const label = p.slice(Math.max(from, blank.start - 90), blank.start);
            const bare = label.replace(/[\s,;:()'".-]/g, '') === '';

            if (text[blank.start] === SIGN) {
                edits.push({ start: blank.start, end: blank.end, keys: [] });
                signHere = true;
                from = blank.end;
                return;
            }
            // Lignes de pointilles supplementaires pour le meme champ.
            if (bare && !blank.soft && lastKey && (from > 0 || (ONLY_BLANK.test(text) && afterBlank))) {
                edits.push({ start: blank.start, end: blank.end, keys: [] });
                from = blank.end;
                return;
            }

            let keys = matchLabel(label, lastKey, blank.soft);
            // "Je/nous soussigne(e)(s) : ...... / ......" : second representant.
            if (!keys && minor && /^\W*(\/|et|and|&)\s*$/.test(label) && usedGuardian.size) { keys = ['prenom', 'nom']; }
            if (keys && keys[0] === '@signature') {
                if (!blank.soft) { edits.push({ start: blank.start, end: blank.end, keys: [] }); signHere = true; }
                from = blank.end;
                return;
            }
            if (keys && minor && !/enfant|mineur|child|minor/.test(label)) {
                if (keys.every((k) => k === 'nom' || k === 'prenom')) {
                    if (keys.some((k) => usedGuardian.has(guardian + k)) && guardian === 1) { guardian = 2; }
                    keys.forEach((k) => usedGuardian.add(guardian + k));
                    keys = keys.map((k) => 'representant' + guardian + '_' + k);
                } else if (!['lieu', 'date_autorisation', 'client'].includes(keys[0])) {
                    // Adresse ou telephone du parent : Belsign ne les demande pas.
                    keys = null;
                }
            }
            if (keys && GUARDIAN.test(label) && !minor) { keys = null; }

            if (keys && keys.every((k) => fields[k])) {
                edits.push({ start: blank.start, end: blank.end, keys: keys });
                // Date et lieu du tournage ou de la signature : Belsign n'en a qu'un.
                if (['date_autorisation', 'lieu'].includes(keys[0]) && !minor) {
                    (placed[keys[0]] = placed[keys[0]] || []).push(label);
                    if (placed[keys[0]].length > 1 && !report.repeated.includes(keys[0])) { report.repeated.push(keys[0]); }
                }
                keys.forEach((k) => { if (!report.found.includes(k)) { report.found.push(k); } });
                lastKey = keys[keys.length - 1];
            } else if (!blank.soft) {
                report.unknown.push(text.slice(Math.max(from, blank.start - 60), blank.start)
                    .replace(blank.start - 60 > from ? /^\S*\s/ : '', '').replace(/[\uE000-\uE002]/g, '').trim() || '…');
                lastKey = '';
                // Champ de formulaire sans equivalent : visible dans le texte.
                if (text[blank.start] === BLANK) { edits.push({ start: blank.start, end: blank.end, keys: [], text: '……………' }); }
            }
            from = blank.end;
        });

        // HTML du paragraphe.
        let html = '';
        let open = '';
        const style = (s) => {
            if (s === open) { return; }
            html += open.split('').reverse().map((c) => c === 'b' ? '</strong>' : '</em>').join('');
            html += s.split('').map((c) => c === 'b' ? '<strong>' : '<em>').join('');
            open = s;
        };
        const edited = (at) => edits.filter((e) => e.start === at);

        for (let i = 0; i <= chars.length; i++) {
            edited(i).forEach((e) => {
                style('');
                if (e.keys.length && /[^\s(]$/.test(html)) { html += ' '; }
                html += e.keys.map((k) => '<span class="var-chip" data-key="' + k + '">' + esc(fields[k].label) + '</span>').join(' ') + (e.text || '');
                const next = (chars[e.end] || { c: ' ' }).c;
                if (e.keys.length && !/[\s,.;:)\/]/.test(next)) { html += ' '; }
            });
            if (i === chars.length) { break; }
            if (edits.some((e) => i >= e.start && i < e.end)) { report.dropped += chars[i].c; continue; }
            kept += chars[i].c;
            style((chars[i].b && !heading ? 'b' : '') + (chars[i].i ? 'i' : ''));
            html += esc(chars[i].c);
        }
        style('');
        html = html.replace(/ {2,}/g, ' ').trim();

        const classes = (minor ? ['ql-condition-mineur'] : []);
        if (html !== '') {
            if (para.bullet) {
                if (para.x0 - bulletLeft > 12) { classes.push('ql-indent-' + (para.x0 - bulletLeft > 40 ? 2 : 1)); }
            } else if (para.align) {
                classes.push('ql-align-' + para.align);
            }
            const tag = para.bullet ? 'li' : !heading ? 'p' : para.size > body * 1.3 && para.size > titleSize - 1 ? 'h1' : 'h2';
            out.push({
                list: para.bullet,
                html: '<' + tag + (para.bullet ? ' data-list="bullet"' : '') + (classes.length ? ' class="' + classes.join(' ') + '"' : '') + '>' + html + '</' + tag + '>'
            });
        }

        previousHadField = edits.some((e) => e.keys.length && e.end > text.length - 3);
        if (signHere || isSignatureLabel(p)) { askSignature(p); }
    });
    flush();

    // Second representant saisi mais une seule zone ("Signature des
    // representants legaux") : on ajoute la sienne. Belsign la retire du
    // document quand il n'y a pas de second representant.
    if (usedGuardian.has('2nom') && report.signatures.includes('representant1') && !report.signatures.includes('representant2')) {
        const at = out.findIndex((o) => o.html.includes('data-key="representant1"'));
        const after = out.splice(at + 1);
        pending = 'representant2';
        flush();
        out.push(...after);
    }

    // Controle : chaque caractere du PDF est dans le texte, ou retire pour une raison connue.
    const count = (s) => { const m = {}; for (const c of s.replace(/[\s\u00ad\uE000-\uE002\u2610\uf0a8\uf06f\u25a1]/g, '')) { m[c] = (m[c] || 0) + 1; } return m; };
    const a = count(source), b = count(kept + report.dropped);
    report.complete = Object.keys(a).every((c) => a[c] === b[c]);
    delete report.dropped;

    let html = '';
    out.forEach((o, i) => {
        if (o.list && !(out[i - 1] || {}).list) { html += '<ol>'; }
        html += o.html;
        if (o.list && !(out[i + 1] || {}).list) { html += '</ol>'; }
    });
    return { html: html, report: report };
}

/** Affiche le PDF d'origine, page par page, a cote de l'editeur. */
export async function renderPages(pdf, container) {
    container.textContent = '';
    for (let n = 1; n <= pdf.numPages; n++) {
        const page = await pdf.getPage(n);
        const canvas = document.createElement('canvas');
        const viewport = page.getViewport({ scale: 1400 / page.getViewport({ scale: 1 }).width });
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        container.appendChild(canvas);
        await page.render({ canvas: canvas, viewport: viewport }).promise;
    }
}

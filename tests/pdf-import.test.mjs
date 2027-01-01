// Tests de la conversion d'un PDF en modele : node --test tests/*.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// Le fichier est un module ES servi en .js : charge ici sans package.json.
const code = readFileSync(new URL('../public/assets/js/pdf-import.js', import.meta.url), 'utf8');
const { convert } = await import('data:text/javascript;base64,' + Buffer.from(code).toString('base64'));

const keys = ['client', 'nom', 'prenom', 'date_autorisation', 'lieu', 'domicile', 'email', 'telephone', 'date_naissance', 'lieu_naissance',
    'support_diffusion', 'representant1_nom', 'representant1_prenom', 'representant2_nom', 'representant2_prenom'];
const catalog = {
    fields: keys.map((k) => ({ key: k, label: k })),
    signatures: [{ key: 'signataire', display: 'S' }, { key: 'representant1', display: 'R1', condition: 'mineur' }, { key: 'representant2', display: 'R2', condition: 'mineur' }]
};

/** Une page : chaque ligne est un texte, ou [texte, options]. */
function page(lines) {
    let y = 120;
    return {
        width: 595, height: 842,
        items: lines.map((l) => {
            const [str, o = {}] = Array.isArray(l) ? l : [l];
            y += o.gap || 22;
            return { str, x: 60, y, w: str.length * 5.2, size: 11, bold: false, italic: false, ...o };
        })
    };
}
const run = (...pages) => {
    const r = convert(pages.map(page), catalog);
    r.text = r.html.replace(/<span class="var-chip" data-key="(\w+)">.*?<\/span>/g, '[$1]').replace(/<div class="signature-slot.*?data-key="(\w+)".*?<\/div>/g, '{$1}').replace(/<[^>]+>/g, '');
    return r;
};
const dots = '.'.repeat(20);

test('champs en pointilles', () => {
    const r = run([`Je soussigné(e) ${dots}, né(e) le ${dots} à ${dots}, demeurant ${dots}`]);
    assert.equal(r.text, 'Je soussigné(e) [prenom] [nom], né(e) le [date_naissance] à [lieu_naissance], demeurant [domicile]');
    assert.ok(r.report.complete);
});

test('libelles sans pointilles', () => {
    assert.equal(run(['Nom :', 'Prénom :', 'Fait à         , le']).text, 'Nom : [nom]Prénom : [prenom]Fait à [lieu] , le [date_autorisation]');
});

test('« Fait à » apres une date de naissance reste le lieu de signature', () => {
    assert.match(run([`Date de naissance : ${dots}`, `Fait à ${dots}, le ${dots}`]).text, /Fait à \[lieu\], le \[date_autorisation\]/);
});

test('zone inconnue : gardee et signalee', () => {
    const r = run([`N° de sécurité sociale : ${dots}`]);
    assert.ok(r.text.includes(dots));
    assert.equal(r.report.unknown.length, 1);
});

test('le texte courant ne cree ni champ ni signature', () => {
    const r = run(['Valable dix ans à compter de la signature de la présente, sur tous supports, etc...', 'Conditions :']);
    assert.deepEqual([r.report.found, r.report.signatures], [[], []]);
});

test('signature apres la mention entre parentheses, societe signalee', () => {
    const r = run(['Signature de la production :', 'Signature de l\'intéressé :', '(lu et approuvé)', 'Fin.']);
    assert.match(r.text, /\(lu et approuvé\)\{signataire\}Fin\./);
    assert.ok(r.report.companySignature);
});

test('mineurs : champs et deux signatures, sans deborder sur la suite', () => {
    const r = run(['Si la personne est mineure :', `Nom et prénom : ${dots}`, `Nom du second représentant : ${dots}`, 'Signature des représentants légaux :', `Fait à ${dots}`]);
    assert.match(r.text, /\[representant1_nom\] \[representant1_prenom\].*\[representant2_nom\].*\{representant1\}\{representant2\}Fait à \[lieu\]/);
    assert.match(r.html, /<p>Fait à/);
});

test('adresse d\'un parent : jamais confondue avec celle du mineur', () => {
    const r = run(['Si la personne est mineure :', `Adresse : ${dots}`]);
    assert.equal(r.report.found.length, 0);
    assert.equal(r.report.unknown.length, 1);
});

test('numeros de page et en-tetes repetes retires, avec trace', () => {
    const head = ['ACME confidentiel', { y: 30 }], foot = (n) => [`Page ${n} / 2`, { y: 820 }];
    const r = run([head, 'Premier texte.', foot(1)], [head, 'Second texte.', foot(2)]);
    assert.equal(r.text, 'Premier texte.Second texte.');
    assert.deepEqual(r.report.removed, ['ACME confidentiel']);
    assert.ok(r.report.complete);
});

test('listes, gras et HTML echappe', () => {
    const r = run([['<script>alert(1)</script>', { bold: true }], '• un', '• deux']);
    assert.match(r.html, /<p><strong>&lt;script&gt;/);
    assert.match(r.html, /<ol><li data-list="bullet">un<\/li><li data-list="bullet">deux<\/li><\/ol>/);
});

test('puces dessinees : liste reconnue par le retrait', () => {
    const r = run(['Les supports sont :', ['la télévision ;', { x: 90 }], ['internet.', { x: 90 }], 'La suite du document, sur une ligne assez longue pour fixer la marge de droite.']);
    assert.match(r.html, /<ol><li data-list="bullet">la télévision ;<\/li><li data-list="bullet">internet\.<\/li><\/ol><p>La suite/);
    assert.ok(r.report.complete);
});

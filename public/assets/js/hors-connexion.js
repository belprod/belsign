/*
 * Signature hors connexion (app/hors-connexion.php).
 *
 * Les textes et la cle publique du serveur sont gardes dans IndexedDB. Un
 * document signe est chiffre des la signature (AES-256-GCM, cle protegee par
 * RSA-OAEP) : rien de lisible ne reste sur l'appareil. Il n'en est retire
 * qu'une fois le serveur certain de l'avoir enregistre.
 */
(function () {
    'use strict';

    var root = document.getElementById('offline');
    var network = document.getElementById('network');
    var API = '/app/hors-connexion-donnees.php';
    var WEEK = 7 * 86400000;
    var SHOOT = ['client', 'lieu', 'date_autorisation', 'support_diffusion'];
    var shoot = {};
    var busy = false;
    var signing = false;
    var notice = null;
    var needLogin = false;

    function t(text, vars) {
        var out = window.BELSIGN_I18N[text] || text;
        Object.keys(vars || {}).forEach(function (k) { out = out.replace('{' + k + '}', vars[k]); });
        return out;
    }

    /** Element HTML ; le texte n'est jamais interprete comme du HTML. */
    function el(tag, props, children) {
        var node = document.createElement(tag);
        Object.keys(props || {}).forEach(function (k) {
            if (k === 'text') { node.textContent = props[k]; }
            else if (k === 'on') { Object.keys(props.on).forEach(function (type) { node.addEventListener(type, props.on[type]); }); }
            else if (props[k] === true) { node.setAttribute(k, ''); }
            else if (props[k] !== false && props[k] !== null) { node.setAttribute(k, props[k]); }
        });
        (children || []).forEach(function (c) { if (c) { node.appendChild(c); } });
        return node;
    }

    function show(nodes) {
        root.replaceChildren.apply(root, nodes.filter(Boolean));
        window.scrollTo(0, 0);
    }

    function pad(n) { return String(n).padStart(2, '0'); }
    function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }

    /** Meme format que I18n::date (PHP). */
    function formatDate(value) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(value || '');
        if (!m) { return value || ''; }
        if (window.BELSIGN_LANG === 'en') {
            return ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][m[2] - 1] + ' ' + Number(m[3]) + ', ' + m[1];
        }
        return m[3] + '/' + m[2] + '/' + m[1];
    }

    function dateTime(stamp) {
        var d = new Date(stamp);
        return formatDate(iso(d)) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    // ---------- Stockage ----------

    var opening = null;
    function db() {
        opening = opening || new Promise(function (resolve, reject) {
            var r = indexedDB.open('belsign-hors-connexion', 1);
            r.onupgradeneeded = function () {
                r.result.createObjectStore('meta');
                r.result.createObjectStore('records', { keyPath: 'id' });
            };
            r.onsuccess = function () { resolve(r.result); };
            r.onerror = function () { reject(r.error); };
        });
        return opening;
    }

    /** Operation resolue quand la transaction est vraiment ecrite. */
    function store(name, mode, run) {
        return db().then(function (d) {
            return new Promise(function (resolve, reject) {
                var tx = d.transaction(name, mode);
                var request = run(tx.objectStore(name));
                tx.oncomplete = function () { resolve(request.result); };
                tx.onerror = tx.onabort = function () { reject(tx.error); };
            });
        });
    }

    function getMeta() { return store('meta', 'readonly', function (s) { return s.get('pack'); }); }
    function getRecords() { return store('records', 'readonly', function (s) { return s.getAll(); }); }

    // ---------- Chiffrement ----------

    function toBase64(buffer) {
        var bytes = new Uint8Array(buffer);
        var out = '';
        for (var i = 0; i < bytes.length; i += 32768) { out += String.fromCharCode.apply(null, bytes.subarray(i, i + 32768)); }
        return btoa(out);
    }

    async function encrypt(publicKey, content) {
        var spki = Uint8Array.from(atob(publicKey), function (c) { return c.charCodeAt(0); });
        var rsa = await crypto.subtle.importKey('spki', spki, { name: 'RSA-OAEP', hash: 'SHA-1' }, false, ['encrypt']);
        var secret = crypto.getRandomValues(new Uint8Array(32));
        var iv = crypto.getRandomValues(new Uint8Array(12));
        var aes = await crypto.subtle.importKey('raw', secret, 'AES-GCM', false, ['encrypt']);
        var data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, aes, new TextEncoder().encode(JSON.stringify(content)));
        return { key: toBase64(await crypto.subtle.encrypt({ name: 'RSA-OAEP' }, rsa, secret)), iv: toBase64(iv), data: toBase64(data) };
    }

    // ---------- Preparation ----------

    function keepPage() {
        return navigator.serviceWorker.register('/app/sw.js', { scope: '/app/', updateViaCache: 'none' }).then(function () {
            return navigator.serviceWorker.ready;
        }).then(function (registration) {
            var files = Array.prototype.map.call(document.querySelectorAll('link[rel="stylesheet"], link[rel="icon"], script[src], .nav-logo'), function (n) {
                return n.getAttribute('href') || n.getAttribute('src');
            });
            return new Promise(function (resolve, reject) {
                var channel = new MessageChannel();
                channel.port1.onmessage = function (e) { e.data.ok ? resolve() : reject(new Error('cache')); };
                setTimeout(function () { reject(new Error('cache')); }, 30000);
                registration.active.postMessage({ type: 'keep', files: Array.from(new Set(files)) }, [channel.port2]);
            });
        });
    }

    async function prepare() {
        notice = null;
        needLogin = false;
        busy = true;
        await home();
        try {
            var response = await fetch(API, { credentials: 'same-origin', cache: 'no-store' });
            if (response.status === 401) { needLogin = true; return; }
            var data = await response.json();
            if (!data.ok) { notice = ['error', data.error]; return; }
            await keepPage();
            if (navigator.storage && navigator.storage.persist) { await navigator.storage.persist().catch(function () {}); }
            await store('meta', 'readwrite', function (s) {
                return s.put({ key: data.key, models: data.models, at: Date.now(), lang: window.BELSIGN_LANG }, 'pack');
            });
        } catch (e) {
            notice = ['error', t('La préparation a échoué. Vérifiez votre réseau, puis réessayez.')];
        } finally {
            busy = false;
            await home();
        }
    }

    // ---------- Envoi ----------

    async function sync() {
        if (busy || signing || !navigator.onLine) { return; }
        var records = await getRecords();
        if (!records.length) { return; }
        busy = true;
        notice = null;
        needLogin = false;
        await home();
        try {
            for (var i = 0; i < records.length; i++) {
                var session = await fetch('/ping.php', { credentials: 'same-origin', cache: 'no-store' });
                if (session.status === 401) { needLogin = true; return; }
                var form = new FormData();
                form.append('csrf_token', (await session.json()).csrf);
                ['id', 'key', 'iv', 'data'].forEach(function (k) { form.append(k, records[i][k]); });
                var response = await fetch(API, { method: 'POST', body: form, credentials: 'same-origin' });
                if (response.status === 401) { needLogin = true; return; }
                var answer = await response.json().catch(function () { return {}; });
                if (response.ok && answer.ok === true) {
                    await store('records', 'readwrite', function (s) { return s.delete(records[i].id); });
                } else {
                    records[i].error = answer.error || ('HTTP ' + response.status);
                    await store('records', 'readwrite', function (s) { return s.put(records[i]); });
                }
            }
            if (!(await getRecords()).length) { notice = ['success-banner', t('Tous les documents ont été envoyés.')]; }
        } catch (e) {
            // Reseau perdu en route : les documents restants partiront plus tard.
        } finally {
            busy = false;
            if (!signing) { await home(); }
        }
    }

    // ---------- Accueil ----------

    function loginBox(text) {
        return el('div', { 'class': 'notice' }, [
            el('p', { text: text }),
            el('a', { 'class': 'button', href: '/login.php', text: t('Se connecter') })
        ]);
    }

    async function home() {
        signing = false;
        document.body.classList.remove('is-signing');
        var meta = await getMeta();
        var records = await getRecords();
        var online = navigator.onLine;
        var nodes = [el('h1', { text: t('Signer hors connexion') })];

        if (notice) { nodes.push(el('div', { 'class': notice[0], role: 'status', text: notice[1] })); }
        if (needLogin) { nodes.push(loginBox(records.length ? t('Connectez-vous à Belsign pour les envoyer.') : t('Connectez-vous d\'abord à Belsign, puis revenez ici.'))); }

        if (records.length) {
            nodes.push(el('section', { 'class': 'card settings-section', id: 'to-send' }, [
                el('h2', { text: t(records.length > 1 ? '{n} documents à envoyer' : '{n} document à envoyer', { n: records.length }) }),
                el('p', { 'class': 'muted', text: t('Chiffrés sur cet appareil : seul votre serveur peut les lire. N\'effacez pas les données du navigateur.') }),
                el('p', { 'class': 'muted', text: t('Envoyez-les dans les 7 jours : au-delà, certains navigateurs (Safari) effacent ce qu\'ils gardent.') }),
                el('ul', { 'class': 'dash-list' }, records.map(function (r) {
                    return el('li', {}, [
                        el('div', {}, [el('strong', { text: t('Signé le {date}', { date: dateTime(r.at) }) }), r.error ? el('span', { 'class': 'field-error', text: r.error }) : null]),
                        r.error ? el('button', { type: 'button', 'class': 'link-button link-button--danger', text: t('Supprimer de cet appareil'), on: { click: function () {
                            if (!window.confirm(t('Supprimer définitivement ce document signé de cet appareil ? Il n\'a pas été envoyé.'))) { return; }
                            store('records', 'readwrite', function (s) { return s.delete(r.id); }).then(home);
                        } } }) : null
                    ]);
                })),
                online
                    ? el('button', { type: 'button', id: 'send', disabled: busy, text: busy ? t('Envoi…') : t('Envoyer maintenant'), on: { click: sync } })
                    : el('p', { text: t('Ils partiront dès le retour du réseau.') })
            ]));
        }

        if (!meta) {
            nodes.push(el('section', { 'class': 'card settings-section' }, [
                el('p', { text: t('Préparez cet appareil pendant que vous avez du réseau. Vous pourrez ensuite faire signer sans connexion.') }),
                el('button', { type: 'button', id: 'prepare', disabled: busy || !online, text: busy ? t('Préparation…') : t('Préparer cet appareil'), on: { click: prepare } })
            ]));
        } else {
            nodes.push(el('section', { 'class': 'card settings-section' }, [
                el('p', {}, [el('strong', { text: t('Appareil prêt. Modèles à jour au {date}.', { date: dateTime(meta.at) }) })]),
                Date.now() - meta.at > WEEK ? el('div', { 'class': 'notice', text: t('Ces modèles datent de plus de 7 jours : mettez-les à jour dès que possible.') }) : null,
                el('p', { 'class': 'muted', text: t('Ouvrez cette même page sur le lieu du tournage, sans réseau. Gardez son adresse en favori.') }),
                online ? el('button', { type: 'button', id: 'prepare', 'class': 'button button--secondary', disabled: busy, text: busy ? t('Préparation…') : t('Mettre à jour les modèles'), on: { click: prepare } }) : null
            ]));
            nodes.push(el('h2', { text: t('Choisir un modèle') }));
            nodes.push(el('div', { 'class': 'model-list' }, meta.models.map(function (model) {
                return el('button', { type: 'button', 'class': 'card model-card', on: { click: function () { start(meta, model); } } }, [
                    el('strong', { text: model.name }), model.description ? el('p', { 'class': 'muted', text: model.description }) : null
                ]);
            })));
        }

        show([el('div', { 'class': 'container container--wide stack' }, nodes)]);
    }

    // ---------- Parcours ----------

    function start(meta, model) {
        notice = null;
        signing = true;
        document.body.classList.add('is-signing');
        if (!model.mention) { form(meta, model, null); return; }
        show([el('div', { 'class': 'container' }, [
            el('p', { 'class': 'step-indicator', text: t('À lire avant de commencer') }),
            el('h1', { text: model.name }),
            el('div', { 'class': 'card' }, [el('p', { 'class': 'mention-text', text: model.mention })]),
            el('p'),
            el('button', { type: 'button', id: 'go', text: t('J\'ai lu, je continue'), on: { click: function () { form(meta, model, null); } } }),
            el('p', {}, [el('button', { type: 'button', 'class': 'link-button', text: t('Retour'), on: { click: home } })])
        ])]);
    }

    function validDate(value) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
        if (!m || m[1] < 1900 || m[1] > 2200) { return false; }
        var d = new Date(Date.UTC(m[1], m[2] - 1, m[3]));
        return d.toISOString().slice(0, 10) === value;
    }

    /** Memes regles que DocumentForm::validate (PHP), qui controle a nouveau a l'envoi. */
    function validate(model, values) {
        var errors = {};
        model.fields.forEach(function (f) {
            var v = values[f.key];
            if (f.type === 'checkbox' || (f.condition && !values[f.condition])) { return; }
            if (f.required && v === '') { errors[f.key] = t('Ce champ est obligatoire.'); }
            else if (f.type === 'email' && v !== '' && !/^[^\s@]+@[^\s@.]+(\.[^\s@.]+)+$/.test(v)) { errors[f.key] = t('Adresse email invalide.'); }
            else if (f.type === 'date' && v !== '' && !validDate(v)) { errors[f.key] = t('Date invalide.'); }
        });
        var birth = values.date_naissance || '';
        if (birth && !errors.date_naissance) {
            var today = iso(new Date());
            var day = validDate(values.date_autorisation || '') && values.date_autorisation < today ? values.date_autorisation : today;
            var adult = (Number(birth.slice(0, 4)) + 18) + birth.slice(4);
            if (adult.slice(5) === '02-29' && !validDate(adult)) { adult = adult.slice(0, 4) + '-03-01'; }
            if (birth > today) { errors.date_naissance = t('Date invalide.'); }
            else if (adult > day && !values.mineur) {
                if ('mineur' in values) { errors.mineur = t('D\'après sa date de naissance, la personne est mineure : cochez cette case et renseignez son représentant légal.'); }
                else { errors.date_naissance = t('La personne est mineure, et ce modèle ne prévoit pas la signature des représentants légaux. Utilisez un autre modèle.'); }
            }
        }
        return errors;
    }

    function form(meta, model, previous) {
        var inputs = {};
        var boxes = {};
        var groups = [];

        var fields = model.fields.map(function (f) {
            var value = previous ? previous[f.key] : (SHOOT.indexOf(f.key) !== -1 ? shoot[f.key] : '') || (f.key === 'date_autorisation' ? iso(new Date()) : '');
            var input = inputs[f.key] = f.type === 'checkbox'
                ? el('input', { type: 'checkbox', id: f.key })
                : el('input', { type: f.type, id: f.key, maxlength: 200, autocomplete: 'off', 'aria-required': f.required ? 'true' : null });
            if (f.type === 'checkbox') { input.checked = !!value; } else { input.value = value || ''; }
            var label = el('label', { 'for': f.key, text: f.label });
            boxes[f.key] = el('div', { 'class': 'error', id: 'erreur-' + f.key, hidden: true });
            var box = el('div', { 'class': f.type === 'checkbox' ? 'checkbox-field' : 'field' }, f.type === 'checkbox' ? [input, label, boxes[f.key]] : [label, input, boxes[f.key]]);
            if (f.condition) { groups.push([box, f.condition]); }
            return box;
        });

        function refresh() { groups.forEach(function (g) { g[0].hidden = !inputs[g[1]].checked; }); }
        groups.forEach(function (g) { inputs[g[1]].addEventListener('change', refresh); });
        refresh();

        show([el('div', { 'class': 'container' }, [
            el('p', { 'class': 'step-indicator', text: t('Renseignez le document') }),
            el('h1', { text: model.name }),
            el('form', { novalidate: true, id: 'form', on: { submit: function (e) {
                e.preventDefault();
                var values = {};
                model.fields.forEach(function (f) { values[f.key] = f.type === 'checkbox' ? inputs[f.key].checked : inputs[f.key].value.trim(); });
                model.fields.forEach(function (f) { if (f.condition && !values[f.condition]) { values[f.key] = ''; } });
                var errors = validate(model, values);
                var first = null;
                model.fields.forEach(function (f) {
                    boxes[f.key].hidden = !errors[f.key];
                    boxes[f.key].textContent = errors[f.key] || '';
                    if (errors[f.key]) { inputs[f.key].setAttribute('aria-invalid', 'true'); inputs[f.key].setAttribute('aria-describedby', 'erreur-' + f.key); first = first || inputs[f.key]; }
                    else { inputs[f.key].removeAttribute('aria-invalid'); }
                });
                if (first) { first.focus(); return; }
                SHOOT.forEach(function (k) { if (values[k]) { shoot[k] = values[k]; } });
                read(meta, model, values);
            } } }, fields.concat([el('button', { type: 'submit', text: t('Continuer vers la signature') })])),
            el('p', {}, [el('button', { type: 'button', 'class': 'link-button', text: t('Retour'), on: { click: home } })])
        ])]);
    }

    /** Document rempli : meme resultat que ContentRenderer::render (PHP). */
    function render(model, values) {
        // Texte deja filtre par le serveur (ContentRenderer::sanitize).
        var page = new DOMParser().parseFromString(model.logo + model.content, 'text/html').body;
        var second = values.mineur && ((values.representant2_nom || '') + (values.representant2_prenom || '')).trim() !== '';
        var slots = [];
        page.querySelectorAll('span.ql-ui').forEach(function (n) { n.remove(); });
        page.querySelectorAll('.ql-condition-mineur').forEach(function (n) { if (values.mineur) { n.classList.remove('ql-condition-mineur'); } else { n.remove(); } });
        page.querySelectorAll('span.var-chip').forEach(function (n) {
            var key = n.getAttribute('data-key');
            var v = values[key];
            n.replaceWith(document.createTextNode(/^date_/.test(key) ? formatDate(v) : (typeof v === 'string' ? v : '')));
        });
        page.querySelectorAll('div.signature-slot').forEach(function (n) {
            var key = n.getAttribute('data-key');
            if (key === 'representant2' && !second) { n.remove(); return; }
            if (slots.indexOf(key) === -1) { slots.push(key); }
            n.replaceWith(el('div', { 'class': 'signature-box signature-placeholder', text: 'Signature' }));
        });
        return { nodes: Array.from(page.childNodes), slots: slots };
    }

    var LABELS = { signataire: 'Signature du signataire', representant1: 'Signature du représentant légal 1', representant2: 'Signature du représentant légal 2' };

    function read(meta, model, values) {
        var doc = render(model, values);
        var failed = el('div', { 'class': 'error', role: 'alert', hidden: true, text: t('Le document n\'a pas pu être enregistré sur cet appareil. Ne fermez pas cette page et réessayez.') });
        var submit = el('button', { type: 'submit', text: t('Signer le document') });
        var pads = doc.slots.map(function (key) {
            var name = t(LABELS[key] || key);
            return el('div', { 'class': 'signature-pad', 'data-key': key }, [
                el('span', { 'class': 'signature-pad__label', id: 'label_' + key, text: name }),
                el('canvas', { 'class': 'signature-canvas', width: 1200, height: 600, role: 'img', 'aria-labelledby': 'label_' + key }),
                el('div', { 'class': 'error', role: 'alert', hidden: true, text: t('Signature manquante.') }),
                el('button', { type: 'button', 'class': 'signature-clear', 'aria-label': t('Effacer') + ' : ' + name, text: t('Effacer') }),
                el('input', { type: 'hidden', 'data-image': true }), el('input', { type: 'hidden', 'data-drawn': true, value: '' })
            ]);
        });
        var signForm = el('form', { id: 'signature-form' }, pads.concat([failed, submit]));

        show([
            el('div', { 'class': 'page-actions' }, [
                el('div', {}, [el('h1', { 'class': 'read-title', text: t('Lisez le document en entier') })]),
                el('a', { 'class': 'page-actions__link', href: '#signature-form', text: t('Aller à la signature') + ' ↓' }),
                el('button', { type: 'button', 'class': 'link-button', text: t('Retour'), on: { click: function () { form(meta, model, values); } } })
            ]),
            el('div', { 'class': 'a4-page' }, doc.nodes),
            el('div', { 'class': 'container container--medium' }, [
                el('h2', { 'class': 'signature-title', text: t('Signature') }),
                el('p', { 'class': 'muted', text: t('En signant, vous acceptez le document ci-dessus.') }),
                signForm
            ])
        ]);

        window.BelsignSignature(signForm);
        signForm.addEventListener('submit', async function (e) {
            if (e.defaultPrevented) { return; } // signature manquante
            e.preventDefault();
            submit.disabled = true;
            failed.hidden = true;
            try {
                var signatures = {};
                pads.forEach(function (p) { signatures[p.getAttribute('data-key')] = p.querySelector('[data-image]').value; });
                var now = new Date();
                var record = await encrypt(meta.key, { pack: model.id, values: values, signatures: signatures, signed_at: now.toISOString() });
                record.id = crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, function (c) { return (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16); });
                record.at = now.getTime();
                await store('records', 'readwrite', function (s) { return s.add(record); });
                finished(meta, model);
            } catch (error) {
                console.error(error);
                failed.hidden = false;
                submit.disabled = false;
            }
        });
    }

    function finished(meta, model) {
        signing = false;
        show([el('div', { 'class': 'container' }, [el('div', { 'class': 'card' }, [
            el('div', { 'class': 'result-icon', text: '✓' }),
            el('h1', { text: t('Document signé') }),
            el('p', { text: t('Il est gardé chiffré sur cet appareil et sera envoyé dès le retour du réseau.') }),
            el('p', {}, [el('button', { type: 'button', id: 'again', text: t('Faire signer une autre personne'), on: { click: function () { start(meta, model); } } })]),
            el('p', {}, [el('button', { type: 'button', 'class': 'button button--secondary', id: 'back-home', text: t('Retour'), on: { click: function () { home().then(sync); } } })])
        ])])]);
    }

    // ---------- Demarrage ----------

    function status() {
        network.textContent = navigator.onLine ? t('En ligne') : t('Hors connexion');
        network.classList.toggle('dash-tag--warn', !navigator.onLine);
    }

    window.addEventListener('online', function () { status(); if (!signing && !root.querySelector('.result-icon')) { home().then(sync); } });
    window.addEventListener('offline', function () { status(); if (!signing && !root.querySelector('.result-icon')) { home(); } });
    window.addEventListener('beforeunload', function (e) { if (signing) { e.preventDefault(); e.returnValue = ''; } });

    status();
    if (!window.isSecureContext || !('serviceWorker' in navigator) || !window.indexedDB || !window.crypto || !crypto.subtle) {
        show([el('div', { 'class': 'container' }, [el('div', { 'class': 'error', text: t('Ce navigateur ne permet pas le mode hors connexion. Utilisez une adresse en https:// et un navigateur à jour, hors navigation privée.') })])]);
        return;
    }
    home().then(getMeta).then(function (meta) {
        // Nouvelle version de Belsign : la copie de la page est refaite.
        if (meta && navigator.onLine) { keepPage().catch(function () {}); }
        return sync();
    }).catch(function () {
        show([el('div', { 'class': 'container' }, [el('div', { 'class': 'error', text: t('Ce navigateur ne permet pas le mode hors connexion. Utilisez une adresse en https:// et un navigateur à jour, hors navigation privée.') })])]);
    });
})();

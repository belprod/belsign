/*
 * Aucune saisie perdue quand la session expire.
 *
 * <form data-session-guard data-expired="message" data-offline="message">
 *   - tant que la personne saisit, la session est prolongee ;
 *   - avant l'envoi, la session est verifiee : si elle est fermee, la page
 *     reste en place avec sa saisie et un lien pour se reconnecter.
 * L'evenement "session-refused" est emis sur le formulaire dans ce cas.
 */
(function () {
    'use strict';

    var EVERY = 5 * 60 * 1000;

    function ping() {
        return fetch('/ping.php', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
            if (r.status === 401) { return null; }
            if (!r.ok) { throw new Error('ping ' + r.status); }
            return r.json();
        });
    }

    document.querySelectorAll('form[data-session-guard]').forEach(function (form) {
        var active = false;
        var busy = false;

        ['input', 'pointerdown', 'keydown'].forEach(function (type) {
            form.addEventListener(type, function () { active = true; });
        });

        window.setInterval(function () {
            if (!active) { return; }
            active = false;
            ping().catch(function () {});
        }, EVERY);

        function refuse(expired) {
            var box = form.querySelector('.session-alert');
            if (!box) {
                box = document.createElement('div');
                box.className = 'error session-alert';
                box.setAttribute('role', 'alert');
                form.appendChild(box);
            }
            box.textContent = form.getAttribute(expired ? 'data-expired' : 'data-offline') + ' ';
            if (expired) {
                var link = document.createElement('a');
                link.href = '/login.php';
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = form.getAttribute('data-login');
                box.appendChild(link);
            }
            form.dispatchEvent(new CustomEvent('session-refused'));
        }

        // Enregistre en dernier : les controles de la page passent avant.
        window.setTimeout(function () {
            form.addEventListener('submit', function (e) {
                if (e.defaultPrevented || (e.submitter && e.submitter.hasAttribute('data-preview'))) { return; }
                e.preventDefault();
                if (busy) { return; }
                busy = true;
                ping().then(function (session) {
                    if (!session) { busy = false; refuse(true); return; }
                    form.querySelectorAll('input[name=csrf_token]').forEach(function (i) { i.value = session.csrf; });
                    HTMLFormElement.prototype.submit.call(form);
                    window.setTimeout(function () { busy = false; }, 4000);
                }).catch(function () { busy = false; refuse(false); });
            });
        }, 0);
    });
})();

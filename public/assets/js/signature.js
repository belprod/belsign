/*
 * Cadres de signature. Le dessin a toujours les proportions du cadre
 * (2 pour 1, voir .signature-canvas) : il n'est jamais deforme, quelle que
 * soit la taille de l'ecran. Rien n'est envoye tant qu'il manque une
 * signature : celles deja faites restent a l'ecran.
 */
window.BelsignSignature = function (form) {
    'use strict';

    var pads = Array.prototype.map.call(form.querySelectorAll('.signature-pad'), function (box) {
        var canvas = box.querySelector('canvas');
        var ctx = canvas.getContext('2d');
        var data = box.querySelector('[data-image]');
        var drawn = box.querySelector('[data-drawn]');
        var error = box.querySelector('.error');
        var pointer = null;

        ctx.lineWidth = 4.5;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#111111';

        function pos(e) {
            var r = canvas.getBoundingClientRect();
            return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height };
        }

        canvas.addEventListener('pointerdown', function (e) {
            if (pointer !== null) { return; }
            pointer = e.pointerId;
            try { canvas.setPointerCapture(pointer); } catch (err) { /* pointeur deja relache */ }
            var p = pos(e);
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
            e.preventDefault();
        });
        canvas.addEventListener('pointermove', function (e) {
            if (e.pointerId !== pointer) { return; }
            var p = pos(e);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
            drawn.value = '1';
            error.hidden = true;
            e.preventDefault();
        });
        ['pointerup', 'pointercancel'].forEach(function (type) {
            canvas.addEventListener(type, function (e) { if (e.pointerId === pointer) { pointer = null; } });
        });
        box.querySelector('.signature-clear').addEventListener('click', function () {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            drawn.value = '';
            data.value = '';
        });

        return { box: box, canvas: canvas, data: data, drawn: drawn, error: error };
    });

    form.addEventListener('submit', function (e) {
        var missing = pads.filter(function (p) { return p.drawn.value !== '1'; });
        missing.forEach(function (p) { p.error.hidden = false; });
        if (missing.length) {
            e.preventDefault();
            missing[0].box.scrollIntoView({ block: 'center' });
            return;
        }
        pads.forEach(function (p) { p.data.value = p.canvas.toDataURL('image/png'); });
    });
};

(function () {
    var form = document.getElementById('signature-form');
    if (form) { window.BelsignSignature(form); }
})();

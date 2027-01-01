/* Selection de documents (historique, conservation) : tout cocher, nombre
   choisi, barre d'actions. Sans JavaScript, les cases et les boutons
   fonctionnent quand meme. */
(function () {
    document.querySelectorAll('form[data-selection]').forEach(function (form) {
        var boxes = Array.prototype.slice.call(document.querySelectorAll('input[name="ids[]"][form="' + form.id + '"]'));
        var page = document.querySelector('[data-select-page="' + form.id + '"]');
        var all = form.querySelector('[data-select-all]');
        var allInput = form.querySelector('input[name="all"]');
        var count = form.querySelector('[data-count]');

        function refresh() {
            var n = boxes.filter(function (b) { return b.checked; }).length;
            var everything = allInput && allInput.value === '1';
            var full = n === boxes.length && n > 0;

            form.classList.toggle('is-active', n > 0);
            form.hidden = n === 0;
            page.checked = full;
            page.indeterminate = n > 0 && !full;
            var total = everything ? parseInt(all.getAttribute('data-total'), 10) : n;
            count.textContent = (total > 1 ? count.getAttribute('data-many') : count.getAttribute('data-one')).replace('{n}', total);
            if (all) { all.hidden = !full || everything; }
        }

        function change() {
            if (allInput) { allInput.value = ''; }
            refresh();
        }

        boxes.forEach(function (b) { b.addEventListener('change', change); });
        page.addEventListener('change', function () {
            boxes.forEach(function (b) { b.checked = page.checked; });
            change();
        });
        page.closest('[hidden]').hidden = false;

        if (all) {
            all.addEventListener('click', function () {
                allInput.value = '1';
                refresh();
            });
        }

        // Retour arriere du navigateur : il restaure les cases cochees.
        window.addEventListener('pageshow', change);
        change();
    });
})();

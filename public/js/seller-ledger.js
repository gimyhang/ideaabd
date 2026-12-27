/* Income and expense page: show only the fields of the chosen kind, and suggest books while typing. */
(function () {
    'use strict';
    var form = document.getElementById('slForm');
    if (form) {
        var kind = form.querySelector('[name="kind"]');
        var show = function () {
            form.querySelectorAll('.sl-kind').forEach(function (box) {
                var on = box.getAttribute('data-for').split(' ').indexOf(kind.value) > -1;
                box.hidden = !on;
                // a hidden field is not sent, so two "category" boxes do not overwrite each other
                box.querySelectorAll('input, select').forEach(function (f) { f.disabled = !on; });
            });
        };
        kind.addEventListener('change', show);
        show();
    }

    var book = document.getElementById('sl_book');
    if (!book) return;
    var list = document.getElementById('sl_books');
    var timer;
    book.addEventListener('input', function () {
        clearTimeout(timer);
        var q = book.value.trim();
        if (q.length < 2 || /^\d+\s*—/.test(q)) return;
        timer = setTimeout(function () {
            fetch(book.dataset.search + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (rows) {
                    var items = Array.isArray(rows) ? rows : (rows.data || rows.books || []);
                    list.textContent = '';
                    items.slice(0, 20).forEach(function (b) {
                        var option = document.createElement('option');
                        option.value = b.id + ' — ' + b.title;
                        list.appendChild(option);
                    });
                })
                .catch(function () {});
        }, 250);
    });
})();

/* The "বিষয়" menu. Mouse: opens on hover, a click on the key goes to the books page. Touch: the first tap opens,
   the second goes. Keyboard: Down opens and moves in, arrows move, Esc closes. The search box narrows every list. */
(function () {
    'use strict';

    // Bangla য়, ড়, ঢ় can be typed as one or as two characters
    function plain(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\s,./\-–—]+/g, ' ').trim(); }

    function finder(root) {
        var input = root.querySelector('[data-sm-find]');
        if (!input) return;
        var rows = [].slice.call(root.querySelectorAll('[data-sm-row]')).map(function (el) { return { el: el, name: plain(el.dataset.name), extra: el.hasAttribute('data-sm-extra') }; });
        var groups = [].slice.call(root.querySelectorAll('[data-sm-group]'));
        var none = root.querySelector('[data-sm-none]');
        var more = root.querySelector('[data-sm-more]');
        var all = false, before = null;

        function draw() {
            var words = plain(input.value).split(' ').filter(Boolean), found = 0;
            if (words.length && !before) before = groups.map(function (g) { return g.open; });
            rows.forEach(function (r) {
                r.hit = words.every(function (w) { return r.name.indexOf(w) !== -1; });
                r.el.hidden = words.length ? !r.hit : (r.extra && !all);
                if (r.hit) found++;
            });
            if (words.length) {
                // a sub-subject that matches keeps its subject in view; a matching subject or shop shows what is under it
                rows.forEach(function (r) {
                    if (!r.hit) return;
                    var holder = r.el.parentElement.closest('[data-sm-row]');
                    if (holder) holder.hidden = false;
                    if (r.el.tagName === 'LI') r.el.querySelectorAll('[data-sm-row]').forEach(function (c) { c.hidden = false; });
                    if (r.el.classList.contains('sm-shop-name')) r.el.parentElement.querySelectorAll('[data-sm-row]').forEach(function (c) { c.hidden = false; });
                });
            }
            groups.forEach(function (g, i) {
                var any = !!g.querySelector('[data-sm-row]:not([hidden])');
                if (g.classList.contains('sm-shop') && any) g.querySelector('.sm-shop-name').hidden = false;
                g.hidden = words.length > 0 && !any;
                if (g.tagName === 'DETAILS') { if (words.length) g.open = any; else if (before) g.open = before[i]; }
            });
            if (!words.length) before = null;
            if (none) none.hidden = !words.length || found > 0;
            if (more) more.hidden = all || words.length > 0;
        }
        input.addEventListener('input', draw);
        input.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            var first = rows.filter(function (r) { return r.hit && input.value.trim(); })[0];
            var link = first && (first.el.matches('a') ? first.el : first.el.querySelector('a'));
            if (link) link.click();
        });
        if (more) more.addEventListener('click', function () {
            all = true; draw();
            var next = root.querySelector('[data-sm-extra]');
            next = next && (next.matches('a') ? next : next.querySelector('a'));
            if (next) next.focus({ preventScroll: true });
        });
        return { reset: function () { if (input.value) { input.value = ''; draw(); } } };
    }

    function desktop(item) {
        var key = item.querySelector('.site-nav__all'), panel = item.querySelector('.sm-panel'), timer = 0, touched = false;
        var find = finder(panel);
        function isOpen() { return item.classList.contains('is-open'); }
        function set(open) {
            clearTimeout(timer);
            if (open === isOpen()) return;
            if (open) panel.style.setProperty('--sm-top', Math.max(0, Math.round(item.closest('.site-navbar').getBoundingClientRect().bottom)) + 'px');
            item.classList.toggle('is-open', open);
            key.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (!open && find) find.reset();
        }
        function later(open, ms) { clearTimeout(timer); timer = setTimeout(function () { set(open); }, ms); }

        item.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') later(true, 90); });
        item.addEventListener('pointerleave', function (e) {
            // someone typing in the search box keeps the panel when the mouse drifts off
            if (e.pointerType === 'mouse' && !(document.activeElement && document.activeElement.matches('.sm-panel input') && document.activeElement.value)) later(false, 220);
        });
        key.addEventListener('pointerdown', function (e) { touched = e.pointerType !== 'mouse'; });
        key.addEventListener('click', function (e) {
            if (touched && !isOpen()) { e.preventDefault(); set(true); }
            touched = false;
        });
        panel.addEventListener('click', function (e) { if (e.target.closest('a[href]') && !e.ctrlKey && !e.metaKey) set(false); });
        document.addEventListener('pointerdown', function (e) { if (!item.contains(e.target)) set(false); });
        item.addEventListener('focusout', function (e) { if (e.relatedTarget && !item.contains(e.relatedTarget)) set(false); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && isOpen()) { var inside = panel.contains(document.activeElement); set(false); if (inside) key.focus(); }
        });
        item.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
            var stops = [].slice.call(panel.querySelectorAll('input, a, button')).filter(function (el) { return el.offsetParent; });
            if (document.activeElement === key) {
                if (e.key !== 'ArrowDown') return;
                e.preventDefault(); set(true);
                stops[0].focus();
                return;
            }
            var at = stops.indexOf(document.activeElement);
            if (at < 0) return;
            e.preventDefault();
            var to = at + (e.key === 'ArrowDown' ? 1 : -1);
            (to < 0 ? key : stops[Math.min(to, stops.length - 1)]).focus();
        });
        window.addEventListener('pageshow', function () { set(false); });
    }

    document.querySelectorAll('[data-subject-menu]').forEach(desktop);
    document.querySelectorAll('[data-subject-menu-mobile]').forEach(finder);
})();

/* The seller's pages on a phone. Everything still works without this file; it only brings things within reach. */
(function () {
    var body = document.body, $ = function (q) { return document.querySelector(q); };
    var phone = window.matchMedia('(max-width: 767.98px)');

    /* the menu that rises from below */
    var menu = $('#spMenu'), key = $('#spMenuKey');
    if (menu && key) {
        key.addEventListener('click', function (e) { e.stopPropagation(); menu.open = !menu.open; });
        menu.addEventListener('toggle', function () {
            body.classList.toggle('sp-menu-open', menu.open);
            key.setAttribute('aria-expanded', menu.open ? 'true' : 'false');
            if (menu.open && phone.matches) { var a = menu.querySelector('.sp-drop a.active') || menu.querySelector('.sp-drop a'); if (a) a.focus({ preventScroll: true }); }
        });
        menu.addEventListener('keydown', function (e) { if (e.key === 'Escape' && phone.matches) key.focus(); });
    }

    /* the keys step aside while something is being typed */
    var writes = function (t) { return t && t.matches && t.matches('textarea, input:not([type=checkbox]):not([type=radio]):not([type=date]):not([type=month]):not([type=file]):not([type=submit]):not([readonly])'); };
    document.addEventListener('focusin', function (e) { if (writes(e.target)) body.classList.add('sp-typing'); });
    document.addEventListener('focusout', function () { setTimeout(function () { if (!writes(document.activeElement)) body.classList.remove('sp-typing'); }, 120); });
    if (window.visualViewport) {   // the keyboard was put away with the phone's own back key: the box keeps its focus
        var tall = window.visualViewport.height;
        window.visualViewport.addEventListener('resize', function () {
            var h = window.visualViewport.height;
            if (h > tall * 0.85) body.classList.remove('sp-typing'); else if (writes(document.activeElement)) body.classList.add('sp-typing');
            tall = Math.max(tall, h);
        });
        window.addEventListener('orientationchange', function () { setTimeout(function () { tall = window.visualViewport.height; }, 400); });
    }

    /* the chosen pill is never hidden at the side */
    document.querySelectorAll('.sb-pills, .sp-kin').forEach(function (row) {
        var on = row.querySelector('.active');
        if (on && row.scrollWidth > row.clientWidth) row.scrollLeft = on.offsetLeft - row.offsetLeft - 40;
    });

    /* a long page opens part by part: the first part, the part last worked in, and any part with a mistake in it */
    var main = $('main');
    if (main && phone.matches && !body.classList.contains('sp-home') && !$('#quick')) {
        var parts = [].filter.call(main.querySelectorAll('.s3d-card'), function (c) { return c.offsetParent && !c.parentElement.closest('.s3d-card'); })
            .map(function (c) { var h = c.querySelector('h1, h2, h3'); while (h && h.parentElement !== c) h = h.parentElement; return h ? [c, h] : null; }).filter(Boolean);
        var kept = [], store = 'spParts:' + location.pathname;
        try { kept = JSON.parse(sessionStorage.getItem(store)) || []; } catch (e) {}
        if (parts.length > 3) {
            var target = null;
            try { target = location.hash && document.querySelector(location.hash); } catch (e) {}
            var title = function (p) { return p[1].querySelector('h1, h2, h3') ? p[1].querySelector('h1, h2, h3').textContent.trim() : p[1].textContent.trim(); };
            var set = function (p, open) { p[0].classList.toggle('sp-shut', !open); p[1].setAttribute('aria-expanded', open ? 'true' : 'false'); };
            parts.forEach(function (p, i) {
                p[1].classList.add('sp-part-head');
                p[1].setAttribute('role', 'button');
                p[1].tabIndex = 0;
                set(p, i === 0 || kept.indexOf(title(p)) >= 0 || !!p[0].querySelector('.is-invalid, .alert-danger') || !!(target && (p[0].contains(target) || target.contains(p[0]))));
                var turn = function (e) {
                    if (e.target.closest('a, button, input, select, textarea, label')) return;
                    if (e.type === 'keydown') { if (e.key !== 'Enter' && e.key !== ' ') return; e.preventDefault(); }
                    set(p, p[0].classList.contains('sp-shut'));
                    try { sessionStorage.setItem(store, JSON.stringify(parts.filter(function (x) { return !x[0].classList.contains('sp-shut'); }).map(title))); } catch (x) {}
                };
                p[1].addEventListener('click', turn);
                p[1].addEventListener('keydown', turn);
            });
            if (target) target.scrollIntoView();
            window.addEventListener('hashchange', function () {
                var t = null;
                try { t = document.querySelector(location.hash); } catch (e) {}
                parts.forEach(function (p) { if (t && (p[0].contains(t) || t.contains(p[0]))) set(p, true); });
                if (t) t.scrollIntoView();
            });
            /* the browser cannot point at an empty box inside a closed part */
            main.addEventListener('invalid', function (e) { parts.forEach(function (p) { if (p[0].contains(e.target)) set(p, true); }); }, true);
        }
    }
    /* seen = out of the way */
    var whenSeen = function (target, tell) { if (target && 'IntersectionObserver' in window) new IntersectionObserver(function (l) { tell(l[l.length - 1].isIntersecting); }).observe(target); };

    /* a bill being written: the total and the key to save it stay in sight */
    var save = $('#submitBillBtn'), total = $('#grandTotalDisplay');
    if (save && total) {
        var bar = document.createElement('div'), words = document.createElement('span'), small = document.createElement('small'), sum = document.createElement('b'), go = document.createElement('button');
        bar.className = 'sp-save';
        small.textContent = 'সর্বমোট';
        go.type = 'button';
        go.className = 's3d-btn s3d-btn--green';
        go.textContent = save.textContent.trim();
        words.append(small, sum);
        bar.append(words, go);
        body.append(bar);
        var copy = function () { sum.textContent = total.textContent; go.disabled = save.disabled; };
        new MutationObserver(copy).observe(total, { childList: true, characterData: true, subtree: true });
        new MutationObserver(copy).observe(save, { attributes: true, attributeFilter: ['disabled'] });
        copy();
        go.addEventListener('click', function () { save.click(); });
        whenSeen(save, function (seen) { bar.hidden = seen; });
    }
    var jump = $('#qJump');
    if (jump) whenSeen($('#qSave'), function (seen) { jump.classList.toggle('is-off', seen); });

    /* fields seldom needed wait behind one key; a field with something in it, or a mistake, is always shown */
    document.querySelectorAll('[data-opt-box]').forEach(function (box) {
        var open = function () { box.classList.add('sp-opt-open'); };
        if ([].some.call(box.querySelectorAll('.sp-opt'), function (o) { return [].some.call(o.querySelectorAll('input, select'), function (i) { return i.value.trim() !== '' || i.classList.contains('is-invalid'); }); })) { open(); }
        var more = document.createElement('button');
        more.type = 'button';
        more.className = 'sp-more-fields';
        more.textContent = box.dataset.optBox;
        more.addEventListener('click', function () { open(); var f = box.querySelector('.sp-opt input'); if (f) f.focus(); });
        box.after(more);
    });

    /* a slow line: one tap, one send */
    window.addEventListener('submit', function (e) {
        var f = e.target;
        if (e.defaultPrevented || (f.method || '').toLowerCase() !== 'post' || f.target === '_blank') return;
        if (f.dataset.sent && Date.now() - f.dataset.sent < 8000) { e.preventDefault(); return; }
        f.dataset.sent = Date.now();
    });

    /* coming back to the dashboard shows today's figures, not those of an hour ago */
    var away = 0, touched = false, fresh = function () { if (!touched && !document.querySelector('dialog[open]') && navigator.onLine !== false) location.reload(); };
    document.addEventListener('input', function () { touched = true; });
    window.addEventListener('pageshow', function (e) {
        document.querySelectorAll('form[data-sent]').forEach(function (f) { delete f.dataset.sent; });
        if (e.persisted && body.classList.contains('sp-home')) fresh();
    });
    if (body.classList.contains('sp-home')) document.addEventListener('visibilitychange', function () {
        if (document.hidden) away = Date.now(); else if (away && Date.now() - away > 120000) fresh();
    });
})();

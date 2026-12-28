/* E-book pages (/ebooks and a book's page): suggestions while typing, shelf arrows, missing covers, buy / add to cart. */
(function () {
    'use strict';
    var $all = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    /* ── a cover that does not load gives way to the title board ── */
    function noCover(img) { if (!img.parentNode) return; var b = img.parentNode && img.parentNode.querySelector('.eb-board'); if (b) b.hidden = false; img.remove(); }
    $all('img[data-eb-cover]').forEach(function (img) {
        img.addEventListener('error', function () { noCover(img); });
        if (img.complete && !img.naturalWidth) {            // failed before this script ran, or a lazy one some browsers call "complete": ask again
            var probe = new Image();
            probe.onerror = function () { noCover(img); };
            probe.src = img.src;
        }
    });

    /* ── shelf arrows: only when there is something to scroll to ── */
    $all('[data-eb-arrows]').forEach(function (box) {
        var track = document.getElementById(box.getAttribute('data-eb-arrows'));
        if (!track) return;
        var btns = $all('.eb-arrow', box);
        function show() {
            var room = track.scrollWidth - track.clientWidth;
            btns.forEach(function (b) {
                b.hidden = room < 8;
                b.disabled = b.dataset.dir === '-1' ? track.scrollLeft < 4 : track.scrollLeft > room - 4;
            });
        }
        btns.forEach(function (b) { b.addEventListener('click', function () { track.scrollBy({ left: track.clientWidth * .8 * Number(b.dataset.dir), behavior: 'smooth' }); }); });
        track.addEventListener('scroll', show, { passive: true });
        window.addEventListener('resize', show);
        window.addEventListener('load', show);
        show();
    });

    /* ── search box ── */
    var input = document.getElementById('ebSearch'), list = document.getElementById('ebSuggest');
    if (input && list) {
        var clear = document.querySelector('[data-eb-clear]'), timer, seq = 0, at = -1;
        var close = function () { list.hidden = true; at = -1; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); };
        var mark = function (i) {
            var rows = $all('a', list);
            if (!rows.length) return;
            at = (i + rows.length) % rows.length;
            rows.forEach(function (r, n) { r.setAttribute('aria-selected', n === at ? 'true' : 'false'); });
            input.setAttribute('aria-activedescendant', rows[at].id);
            rows[at].scrollIntoView({ block: 'nearest' });
        };
        var draw = function (rows) {
            list.textContent = '';
            rows.forEach(function (r, i) {
                var a = document.createElement('a'), pic = document.createElement('span'), txt = document.createElement('span'), t = document.createElement('b'), by = document.createElement('small'), p = document.createElement('em');
                a.href = r.url; a.id = 'ebSug' + i; a.setAttribute('role', 'option'); a.tabIndex = -1; a.setAttribute('aria-selected', 'false');
                pic.className = 'eb-suggest__pic';
                if (r.cover_url) { var im = document.createElement('img'); im.src = r.cover_url; im.alt = ''; im.onerror = function () { im.remove(); }; pic.appendChild(im); }
                t.textContent = r.title; by.textContent = r.author || ''; p.textContent = r.price_text || '';
                txt.append(t, by); a.append(pic, txt, p); list.appendChild(a);
            });
            if (!rows.length) { var d = document.createElement('div'); d.className = 'eb-suggest__none'; d.textContent = 'এই নামে ই-বুক নেই'; list.appendChild(d); }
            at = -1; list.hidden = false; input.setAttribute('aria-expanded', 'true');
        };
        var ask = function () {
            var q = input.value.trim(), mine = ++seq;
            if (q.length < 2) { close(); return; }
            fetch(input.dataset.url + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw 0; return r.json(); })
                .then(function (d) { if (mine === seq && document.activeElement === input) draw(d.results || []); })
                .catch(function () { if (mine === seq) close(); });     // the search button still works
        };
        input.addEventListener('input', function () { if (clear) clear.hidden = !input.value; clearTimeout(timer); timer = setTimeout(ask, 260); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { if (!list.hidden) { e.preventDefault(); close(); } return; }
            if (list.hidden) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); mark(at + (e.key === 'ArrowDown' ? 1 : (at < 0 ? 0 : -1))); }
            else if (e.key === 'Enter' && at >= 0) { e.preventDefault(); location.href = $all('a', list)[at].href; }
        });
        document.addEventListener('click', function (e) { if (!e.target.closest('.eb-search')) close(); });
        if (clear) clear.addEventListener('click', function () {
            input.value = ''; clear.hidden = true; close(); input.focus();
            if (new URLSearchParams(location.search).get('search')) input.form.submit();     // back to the list without this search
        });
        document.addEventListener('keydown', function (e) {
            var t = e.target;
            if (e.key === '/' && !e.ctrlKey && !e.metaKey && !(t && (/^(input|textarea|select)$/i.test(t.tagName) || t.isContentEditable))) { e.preventDefault(); input.focus(); input.select(); }
        });
    }

    /* ── buy / add to cart: an e-book is in the cart once ── */
    function put(item) {
        var cart = [];
        try { cart = JSON.parse(localStorage.getItem('idea_cart') || '[]'); } catch (e) { /* storage blocked */ }
        if (!Array.isArray(cart)) cart = [];
        if (cart.some(function (c) { return String(c.id) === String(item.id); })) return true;
        if (typeof window.addToCartLive === 'function') window.addToCartLive(item);
        else { cart.push(item); try { localStorage.setItem('idea_cart', JSON.stringify(cart)); } catch (e) { /* storage blocked */ } }
        return false;
    }
    document.addEventListener('click', function (e) {
        var buy = e.target.closest('[data-eb-buy]'), add = e.target.closest('[data-eb-cart]');
        if (!buy && !add) return;
        var already = put(JSON.parse((buy || add).getAttribute(buy ? 'data-eb-buy' : 'data-eb-cart')));
        if (!buy && !already) return;
        if (typeof window.openCartDrawer === 'function') window.openCartDrawer(buy ? { checkout: true } : undefined);
        else location.href = (window.IDEA_CART || {}).cart || '/cart';
    });
})();

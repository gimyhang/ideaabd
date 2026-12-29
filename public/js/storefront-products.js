/*
 * Shop pages and product cards (home, /grocery, /stationery, /electronics, /appliances, product page).
 * Rows move only when somebody moves them. A button says "added" only after the product is really in the cart.
 */
(function () {
    'use strict';

    var KEY = 'idea_cart', SEEN = 'idea_seen';
    var $all = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };
    var bn = function (n) { return Math.abs(n % 1) > 0.004 ? n.toLocaleString('bn-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : Math.round(n).toLocaleString('bn-BD'); };
    var money = function (n) { return '৳' + bn(Number(n) || 0); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var json = function (s, or) { try { return JSON.parse(s) || or; } catch (e) { return or; } };
    var say = function (t, kind) { if (window.siteNotice) window.siteNotice(t, kind); };
    var token = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; };
    function read(k) { try { var v = JSON.parse(localStorage.getItem(k) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
    function write(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); return true; } catch (e) { return false; } }

    window.scrollIdeaSlider = window.scrollIdeaSlider || function (id, dir) {
        var el = document.getElementById(id);
        if (el) el.scrollBy({ left: el.clientWidth * 0.75 * dir, behavior: 'smooth' });
    };

    /* ── the cart ── */
    var qtyOf = function (i) { return parseInt(i.quantity || i.qty, 10) || 1; };
    // the family can change in the admin ("stationery" → "grocery"); the product's number is what counts
    var isIt = function (i, p) { return String(i.id) === String(p.id) && !!i.type && i.type !== 'bundle' && i.type !== 'ebook' && i.type !== 'book'; };
    function inCart(p) { return read(KEY).filter(function (i) { return isIt(i, p); }).reduce(function (n, i) { return n + qtyOf(i); }, 0); }

    /** Set how many of a product the cart holds; returns what it holds now, or false when nothing could be saved. */
    function setQty(p, n) {
        var min = p.min || 1, max = p.max;
        if (n > max) { n = max; say(max > 0 ? '“' + p.title + '” একবারে সর্বোচ্চ ' + bn(max) + 'টি নেওয়া যায়।' : 'এটি এখন নেই।', 'error'); }
        if (n > 0 && n < min) n = 0;
        var cart = read(KEY), at = -1;
        cart.forEach(function (i, x) { if (at < 0 && isIt(i, p)) at = x; });
        if (n <= 0) { if (at >= 0) cart.splice(at, 1); }
        else if (at >= 0) { cart[at].quantity = cart[at].qty = n; cart[at].price = p.price; }
        else cart.push({ id: p.id, title: p.title, price: p.price, image: p.image, quantity: n, qty: n, type: p.type, format: '' });
        if (!write(KEY, cart)) { say('এই ব্রাউজারে কার্ট রাখা যাচ্ছে না। প্রাইভেট মোড বন্ধ করে দেখুন।', 'error'); return false; }
        if (window.updateHeaderCartBadge) window.updateHeaderCartBadge(); else sync();
        if (window.renderCartDrawer) window.renderCartDrawer();
        return n;
    }
    window.IdeaShop = { set: setQty, count: inCart };

    /* ── cards ── */
    var card = function (el) { return el._p || (el._p = json(el.dataset.card, null)); };
    function draw(el) {
        var p = card(el);
        if (!p) return;
        var n = inCart(p), can = p.max > 0, add = el.querySelector('[data-dz-add]'), step = el.querySelector('[data-dz-step]'), tell = el.querySelector('[data-dz-tell]');
        if (!add) return;                           // the "tell me" form stands there now
        add.hidden = !can || n > 0; step.hidden = !can || n === 0; tell.hidden = can;
        el.querySelector('[data-dz-qty]').textContent = bn(n);
        el.classList.toggle('is-incart', n > 0);
    }
    function sync() { $all('[data-card]').forEach(draw); total(); }

    function choose(el, p) {                         // another size on the same card
        el._p = p;
        el.querySelector('[data-dz-now]').textContent = money(p.price);
        [['[data-dz-old]', p.old, money(p.old)], ['[data-dz-off]', p.off, bn(p.off) + '% ছাড়'], ['[data-dz-save]', p.old, money(p.old - p.price) + ' কম']].forEach(function (r) { var x = el.querySelector(r[0]); if (x) { x.hidden = !r[1]; x.textContent = r[2]; } });
        [['[data-dz-per]', p.per], ['[data-dz-pack]', p.pack], ['[data-dz-name]', p.title]].forEach(function (r) { var x = el.querySelector(r[0]); if (x) x.textContent = r[1] || ''; });
        var a = el.querySelector('[data-dz-name]'); a.href = p.url; a.title = p.title;
        var img = el.querySelector('[data-dz-img]'); if (img && p.image && p.image.indexOf('placeholder-product') < 0) img.src = p.image;
        $all('[data-dz-wish]', el).forEach(function (b) { b.dataset.dzWish = p.id; }); $all('[data-dz-view]', el).forEach(function (b) { b.dataset.dzView = p.id; });
        el.querySelector('[data-dz-addtext]').textContent = p.pre ? 'প্রি-অর্ডার' : 'কার্টে নিন';
        var sold = el.querySelector('.dz-card__sold'); if (sold && !p.pre) sold.hidden = p.max > 0;
        el.classList.toggle('is-soldout', p.max <= 0);
        draw(el);
    }

    function wish(b) {
        b.disabled = true;
        fetch('/products/' + encodeURIComponent(b.dataset.dzWish) + '/wish', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (r.status === 401 || r.status === 419) { say('পছন্দে রাখতে আগে লগইন করুন।', 'error'); return null; } return r.ok ? r.json() : Promise.reject(r); })
            .then(function (a) {
                if (!a) return;
                b.classList.toggle('is-on', a.on); b.setAttribute('aria-pressed', a.on ? 'true' : 'false');
                var i = b.querySelector('i'); if (i) i.className = (a.on ? 'fa-solid' : 'fa-regular') + ' fa-heart';
                say(a.message);
            })
            .catch(function () { say('রাখা যায়নি, আবার চেষ্টা করুন।', 'error'); })
            .then(function () { b.disabled = false; });
    }

    /** "Tell me when it is back": a small form over the card's own button. */
    function tellForm(box, p) {
        var f = document.createElement('form');
        f.className = 'dz-tell';
        f.innerHTML = '<label>মোবাইল নম্বর<input type="tel" name="phone" inputmode="numeric" maxlength="14" placeholder="01XXXXXXXXX" required></label><button class="dz-add">জানাবেন</button>';
        box.innerHTML = ''; box.appendChild(f); f.phone.focus();
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            var b = f.querySelector('button'); b.disabled = true;
            fetch('/stock-alert', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token() }, body: JSON.stringify({ item_type: 'product', item_id: p.id, phone: f.phone.value }) })
                .then(function (r) { return r.json(); })
                .then(function (a) { if (a.success) box.innerHTML = '<p class="dz-told">' + esc(a.message) + '</p>'; else { say(a.message || 'নম্বরটি আবার দেখুন।', 'error'); b.disabled = false; } })
                .catch(function () { say('পাঠানো যায়নি, আবার চেষ্টা করুন।', 'error'); b.disabled = false; });
        });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('button'), el = e.target.closest('[data-card]'), p = el && card(el);
        if (!b) return;
        if (b.dataset.dzSlide) return void window.scrollIdeaSlider(b.dataset.dzSlide, Number(b.dataset.dir));
        if (b.dataset.dzWish) return void wish(b);
        if (b.dataset.dzView) return void window.openProductQuickView(b.dataset.dzView);
        if (!el || !p) return;
        if (b.dataset.dzSize) {
            $all('[data-dz-size]', el).forEach(function (x) { x.classList.toggle('is-on', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
            return void choose(el, json(b.dataset.dzSize, p));
        }
        if (b.matches('[data-dz-add]')) { if (setQty(p, p.min || 1)) { var m = el.querySelector('[data-dz-more]'); if (m) m.focus({ preventScroll: true }); if (p.min > 1) say('এটি একসঙ্গে অন্তত ' + bn(p.min) + 'টি নিতে হয়।'); } }
        else if (b.matches('[data-dz-more]')) setQty(p, inCart(p) + 1);
        else if (b.matches('[data-dz-less]')) { setQty(p, inCart(p) - 1); var a = el.querySelector('[data-dz-add]'); if (a && !a.hidden) a.focus({ preventScroll: true }); }
        else if (b.matches('[data-dz-tell]')) tellForm(el.querySelector('[data-dz-buy]'), p);
    });
    document.addEventListener('error', function (e) {           // a picture that is gone: the name stands in for it
        var img = e.target;
        if (img.matches && img.matches('[data-dz-img]')) { img.hidden = true; var x = img.parentNode.querySelector('.dz-card__blank'); if (x) x.hidden = false; }
    }, true);

    /* ── running total at the foot of a shop page ── */
    function total() {
        var bar = document.querySelector('[data-sf-total]'), page = document.querySelector('[data-shop]');
        if (!bar || !page) return;
        var cart = read(KEY), n = cart.reduce(function (s, i) { return s + qtyOf(i); }, 0), sum = cart.reduce(function (s, i) { return s + (Number(i.price) || 0) * qtyOf(i); }, 0), free = Number(page.dataset.free) || 0;
        bar.hidden = n === 0;
        page.classList.toggle('has-total', n > 0);
        bar.querySelector('[data-sf-total-n]').textContent = 'কার্টে ' + bn(n) + 'টি';
        bar.querySelector('[data-sf-total-tk]').textContent = money(sum);
        bar.querySelector('[data-sf-total-free]').textContent = free > 0 ? (sum >= free ? 'ডেলিভারি ফ্রি' : 'আর ' + money(free - sum) + ' কিনলে ডেলিভারি ফ্রি') : '';
    }

    /* ── quick view ── */
    window.openProductQuickView = window.openProductQuickView || function (id) {
        var modalEl = document.getElementById('productQuickViewModal'), body = document.getElementById('qvContentBody');
        if (!modalEl || !window.bootstrap) return;
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl), page = document.querySelector('[data-shop]');
        if (page) modalEl.style.setProperty('--shop-theme-primary', page.style.getPropertyValue('--shop-theme-primary'));
        body.innerHTML = '<div class="text-center py-5"><div class="spinner-border" role="status"><span class="visually-hidden">আসছে</span></div></div>';
        modal.show();
        fetch((modalEl.dataset.url || '').replace(':id', encodeURIComponent(id)), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
            .then(function (a) {
                var p = a.cart, specs = Object.keys(a.specifications || {}).slice(0, 8).map(function (k) { return '<li><span>' + esc(k) + '</span><b>' + esc(a.specifications[k]) + '</b></li>'; }).join('');
                body.innerHTML = '<div class="qv"><div class="qv__img"><img src="' + esc(p.image) + '" alt="' + esc(p.title) + '"></div><div class="qv__info"><h3>' + esc(p.title) + '</h3>' +
                    '<div class="dz-card__price"><span class="dz-card__now">' + money(p.price) + '</span>' + (p.old ? '<s class="dz-card__old">' + money(p.old) + '</s><span class="dz-flag dz-flag--off">' + bn(p.off) + '% ছাড়</span>' : '') + '</div>' +
                    '<div class="dz-card__per"><span>' + esc([p.pack, p.per].filter(Boolean).join(' · ')) + '</span></div>' + (a.summary ? '<p class="qv__text">' + esc(a.summary) + '</p>' : '') + (specs ? '<ul class="pr-specs">' + specs + '</ul>' : '') +
                    '<div class="qv__act">' + (p.max > 0 ? '<div class="pd-qty"><button type="button" data-q="-1" aria-label="কমান">−</button><input value="' + bn(p.min) + '" readonly aria-label="পরিমাণ"><button type="button" data-q="1" aria-label="বাড়ান">+</button></div><button type="button" class="dz-add" id="qvAdd">' + (p.pre ? 'প্রি-অর্ডার' : 'কার্টে নিন') + '</button>' : '<span class="qv__no">' + esc(a.state) + '</span>') +
                    '</div><div class="qv__more"><a href="' + esc(p.url) + '">সব তথ্য দেখুন</a><button type="button" class="sf-link" data-compare="' + esc(p.id) + '">তুলনায় নিন</button></div></div></div>';
                var n = p.min, box = body.querySelector('.pd-qty input'), add = body.querySelector('#qvAdd');
                $all('[data-q]', body).forEach(function (b) { b.addEventListener('click', function () { n = Math.min(p.max, Math.max(p.min, n + Number(b.dataset.q))); box.value = bn(n); }); });
                if (add) add.addEventListener('click', function () { if (setQty(p, inCart(p) + n)) { modal.hide(); say('কার্টে নেওয়া হয়েছে।'); } });
            })
            .catch(function () { body.innerHTML = '<p class="sf-empty">পণ্যটি আনা যায়নি। ইন্টারনেট দেখে আবার চেষ্টা করুন।</p>'; });
    };
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-compare]');
        if (!b) return;
        var id = Number(b.dataset.compare), list = read('idea_compare').filter(function (i) { return i !== id; }).slice(-3).concat(id);
        write('idea_compare', list);
        location.href = '/products/compare?ids=' + list.join(',');
    });

    /* ── recently viewed (kept in this browser only) ── */
    window.ideaSeen = function (p) { write(SEEN, [p].concat(read(SEEN).filter(function (i) { return i.id !== p.id; })).slice(0, 12)); };
    function seen() {
        var box = document.querySelector('[data-sf-seen]');
        if (!box) return;
        var type = (document.querySelector('[data-shop]') || { dataset: {} }).dataset.shop, list = read(SEEN).filter(function (i) { return i.type === type && /^https?:\/\//.test(i.url); }).slice(0, 8);
        box.hidden = !list.length;
        box.querySelector('.sf-seen').innerHTML = list.map(function (i) { return '<a href="' + esc(i.url) + '"><img src="' + esc(i.image) + '" alt="" width="64" height="64" loading="lazy"><span>' + esc(i.title) + '</span><b>' + money(i.price) + '</b></a>'; }).join('');
        box.querySelector('[data-sf-seen-clear]').onclick = function () { write(SEEN, []); box.hidden = true; };
    }

    /* ── search inside the shop, with suggestions ── */
    function search() {
        var f = document.querySelector('[data-sf-search]');
        if (!f) return;
        var input = f.querySelector('input[type="search"]'), box = f.querySelector('.sf-suggest'), timer, turn = 0, at = -1;
        var shut = function () { box.hidden = true; at = -1; input.setAttribute('aria-expanded', 'false'); };
        input.addEventListener('input', function () {
            clearTimeout(timer);
            var q = input.value.trim(), mine = ++turn;
            if (q.length < 2) return shut();
            timer = setTimeout(function () {
                fetch(f.dataset.find + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : Promise.reject(r); }).then(function (a) {
                    if (mine !== turn) return;
                    at = -1;
                    box.innerHTML = (a.meant ? '<p>“' + esc(a.meant) + '”-এর পণ্য</p>' : '') + (a.items.length ? a.items.map(function (p) {
                        return '<a role="option" href="' + esc(p.url) + '"><img src="' + esc(p.image) + '" alt="" width="44" height="44"><span>' + esc(p.title) + '<small>' + esc(p.pack || '') + (p.max > 0 ? '' : ' এখন নেই') + '</small></span><b>' + money(p.price) + '</b></a>';
                    }).join('') + '<button type="submit">সব ফল দেখুন</button>' : '<p>এই নামে কিছু নেই</p>');
                    box.hidden = false; input.setAttribute('aria-expanded', 'true');
                }).catch(shut);
            }, 220);
        });
        input.addEventListener('keydown', function (e) {
            var rows = $all('a', box);
            if (e.key === 'Escape') return shut();
            if (box.hidden || !rows.length || (e.key !== 'ArrowDown' && e.key !== 'ArrowUp' && e.key !== 'Enter')) return;
            if (e.key === 'Enter') { if (at >= 0) { e.preventDefault(); location.href = rows[at].href; } return; }
            e.preventDefault();
            at = (at + (e.key === 'ArrowDown' ? 1 : -1) + rows.length) % rows.length;
            rows.forEach(function (r, i) { r.classList.toggle('is-on', i === at); });
        });
        document.addEventListener('click', function (e) { if (!f.contains(e.target)) shut(); });
        document.addEventListener('keydown', function (e) {
            var t = e.target, typing = t && (/^(input|textarea|select)$/i.test(t.tagName) || t.isContentEditable);
            if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey) { e.preventDefault(); input.focus(); input.select(); }
        });
    }

    /* ── filters: the button says how many products are waiting ── */
    function filters() {
        var f = document.querySelector('[data-sf-filter]');
        if (!f) return;
        var go = f.querySelector('[data-sf-go]'), timer, turn = 0;
        var ask = function () {
            clearTimeout(timer);
            var mine = ++turn;
            timer = setTimeout(function () {
                fetch(f.dataset.count + '?' + new URLSearchParams(new FormData(f)).toString(), { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
                    .then(function (a) { if (mine === turn) go.textContent = a.count ? bn(a.count) + 'টি দেখুন' : 'কিছু মেলেনি'; }).catch(function () { go.textContent = 'দেখুন'; });
            }, 250);
        };
        f.addEventListener('input', ask);
        f.addEventListener('click', function (e) {
            var s = e.target.closest('[data-min]'), r = e.target.closest('input[type="radio"]');
            if (s) { f.min_price.value = s.dataset.min; f.max_price.value = s.dataset.max; ask(); }
            if (r) { if (r._was) { r.checked = false; ask(); } $all('input[type="radio"]', f).forEach(function (x) { x._was = x.checked; }); }       // a second press takes it off
        });
        $all('input[type="radio"]', f).forEach(function (x) { x._was = x.checked; });
        f.addEventListener('submit', function () { $all('input, select', f).forEach(function (i) { if (i.name && i.value === '') i.disabled = true; }); });
        window.addEventListener('pageshow', function () { $all('input, select', f).forEach(function (i) { i.disabled = false; }); });
    }

    /* ── last order and monthly lists ── */
    function mine() {
        $all('[data-sf-addall]').forEach(function (b) {
            b.addEventListener('click', function () {
                window.IdeaCart.addAll(json(b.dataset.sfAddall, []));
                sync(); if (window.renderCartDrawer) window.renderCartDrawer();
                b.textContent = 'কার্টে নেওয়া হয়েছে'; b.disabled = true; say('সবগুলো কার্টে নেওয়া হয়েছে।');
            });
        });
        var save = document.querySelector('[data-sf-savelist]');
        if (save) save.addEventListener('submit', function (e) {
            var goods = read(KEY).filter(function (i) { return i.type && i.type !== 'bundle' && i.type !== 'ebook'; });
            if (!goods.length) { e.preventDefault(); say('কার্টে এখনো দোকানের পণ্য নেই।', 'error'); return; }
            save.items.value = JSON.stringify(goods.map(function (i) { return { id: i.id, type: i.type, quantity: qtyOf(i) }; }));
        });
        var want = new URLSearchParams(location.search).get('list'), panel = document.getElementById('sfMine');
        if (want && panel && window.bootstrap) { bootstrap.Offcanvas.getOrCreateInstance(panel).show(); var el = document.getElementById('list' + parseInt(want, 10)); if (el) setTimeout(function () { el.scrollIntoView({ block: 'start' }); }, 350); }
    }

    /* ── rows: arrows only where there is more to see, drag with the mouse ── */
    function rows() {
        $all('.dz-track').forEach(function (el) {
            var arrows = $all('[data-dz-slide="' + el.id + '"]');
            var look = function () {
                var max = el.scrollWidth - el.clientWidth;
                arrows.forEach(function (a) { a.hidden = max < 8; a.disabled = Number(a.dataset.dir) < 0 ? el.scrollLeft < 8 : el.scrollLeft > max - 8; });
            };
            look(); el.addEventListener('scroll', look, { passive: true }); window.addEventListener('resize', look);
            var down = false, sx = 0, sl = 0, moved = false;
            el.addEventListener('mousedown', function (e) { if (e.target.closest('button')) return; down = true; moved = false; sx = e.pageX; sl = el.scrollLeft; });
            window.addEventListener('mouseup', function () { if (down) { down = false; el.style.scrollBehavior = ''; el.classList.remove('is-drag'); } });
            el.addEventListener('mousemove', function (e) { if (!down) return; var d = e.pageX - sx; if (Math.abs(d) > 4) { moved = true; el.style.scrollBehavior = 'auto'; el.classList.add('is-drag'); } if (moved) el.scrollLeft = sl - d; });
            el.addEventListener('dragstart', function (e) { e.preventDefault(); });
            el.addEventListener('click', function (e) { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } }, true);
        });
        var tile = document.querySelector('.sf-tile.is-active');
        if (tile && tile.parentNode.scrollWidth > tile.parentNode.clientWidth) tile.parentNode.scrollLeft = tile.offsetLeft - 16;
    }

    function boot() { rows(); search(); filters(); mine(); seen(); sync(); }
    window.addEventListener('idea:cart', sync);
    window.addEventListener('storage', function (e) { if (e.key === KEY) sync(); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { sync(); seen(); } });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();

/* ── Toolbar dropdowns (Category / Sort): toggle, close on outside click / Esc, bottom-sheet on phones, live find ── */
(function () {
    'use strict';
    function init() {
        var dds = document.querySelectorAll('[data-sf-dd]');
        if (!dds.length) return;
        var scrim = document.querySelector('[data-sf-scrim]');

        var width = window.innerWidth;

        function closeAll(except) {
            dds.forEach(function (d) {
                if (d === except) return;
                d.classList.remove('is-open');
                var b = d.querySelector('.sf-dd__btn'); if (b) b.setAttribute('aria-expanded', 'false');
            });
            if (!except) { if (scrim) scrim.classList.remove('is-on'); document.documentElement.classList.remove('sf-dd-lock'); }
        }

        dds.forEach(function (d) {
            var btn = d.querySelector('.sf-dd__btn');
            var menu = d.querySelector('.sf-dd__menu');
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var open = !d.classList.contains('is-open');
                closeAll(open ? d : null);
                d.classList.toggle('is-open', open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                var sheet = window.matchMedia('(max-width: 767.98px)').matches;
                if (scrim) scrim.classList.toggle('is-on', open && sheet);
                document.documentElement.classList.toggle('sf-dd-lock', open && sheet);
                if (open) {
                    var box = d.querySelector('.sf-dd__list'); if (box) box.scrollTop = 0;
                    var f = d.querySelector('[data-sf-find]'); if (f && !sheet) f.focus();
                    var act = d.querySelector('.sf-dd__item.is-active');
                    if (act && act.scrollIntoView) act.scrollIntoView({ block: 'nearest' });
                }
            });
            menu.addEventListener('click', function (e) { e.stopPropagation(); });
            var x = d.querySelector('.sf-dd__close'); if (x) x.addEventListener('click', function () { closeAll(); btn.focus(); });

            // keyboard: arrows walk the list, Home / End jump, Esc goes back to the button
            d.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && d.classList.contains('is-open')) { closeAll(); btn.focus(); return; }
                if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(e.key) === -1) return;
                var typing = e.target.matches && e.target.matches('input');
                if (typing && e.key !== 'ArrowDown') return;
                e.preventDefault();
                if (!d.classList.contains('is-open')) btn.click();
                var rows = Array.prototype.filter.call(d.querySelectorAll('.sf-dd__item'), function (a) { return a.style.display !== 'none'; });
                if (!rows.length) return;
                var i = rows.indexOf(document.activeElement);
                i = e.key === 'Home' ? 0 : e.key === 'End' ? rows.length - 1 : e.key === 'ArrowDown' ? Math.min(i + 1, rows.length - 1) : Math.max(i - 1, 0);
                rows[i].focus();
            });

            // live find inside long category lists
            var find = d.querySelector('[data-sf-find]');
            if (find) find.addEventListener('input', function () {
                var q = find.value.trim().toLowerCase(), shown = 0;
                d.querySelectorAll('.sf-dd__item[data-name]').forEach(function (a) {
                    var ok = !q || a.dataset.name.indexOf(q) !== -1; a.style.display = ok ? '' : 'none'; if (ok) shown++;
                });
                var none = d.querySelector('.sf-dd__none'); if (none) none.classList.toggle('d-none', shown > 0);
            });
        });

        document.addEventListener('click', function () { closeAll(); });
        if (scrim) scrim.addEventListener('click', function () { closeAll(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(); });
        // a phone keyboard changes only the height: the sheet someone is typing in stays open
        window.addEventListener('resize', function () { if (window.innerWidth !== width) { width = window.innerWidth; closeAll(); } });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

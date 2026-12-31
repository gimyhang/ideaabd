/**
 * Stall POS (resources/views/admin/pos/index.blade.php).
 *
 * The catalogue lives in the browser (and localStorage), so search and barcode scans are instant and keep
 * working without internet. The bill is worked out here for the screen, but the server prices it again.
 * Every sale, void, sync and register change answers with today's figures and the sales list, which
 * replace what is on the page; nothing reloads.
 */
(function () {
    'use strict';

    const app = document.getElementById('posApp');
    const cfgEl = document.getElementById('posConfig');
    if (!app || !cfgEl) return;

    const cfg = JSON.parse(cfgEl.textContent || '{}');
    const R = cfg.routes || {};
    const METHODS = cfg.methods || {};
    let settings = Object.assign({ sell_without_stock: true, edit_price: true, presets: [0, 10, 15, 20, 25, 30] }, cfg.settings || {});
    const KEYS = { cart: 'pos_active_cart', held: 'pos_held_sales', queue: 'pos_offline_sales_queue', catalog: 'pos_offline_catalog', sound: 'pos_sound', print: 'pos_auto_print', pub: 'pos_shelf_pub', seller: 'pos_seller', keep: 'pos_keep_discount' };
    const GRID_LIMIT = 120;

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const fills = (name, text) => $$('[data-f="' + name + '"]').forEach(el => { el.textContent = text; });
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const bnFmt = new Intl.NumberFormat('bn-BD', { maximumFractionDigits: 2 });
    const bn = n => bnFmt.format(Number(n) || 0);
    const tk = n => '৳' + bn(n);
    const round2 = n => Math.round((Number(n) || 0) * 100) / 100;
    const toAscii = s => String(s || '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d));
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const load = (key, fallback) => { try { const v = JSON.parse(localStorage.getItem(key)); return v ?? fallback; } catch (e) { return fallback; } };
    const save = (key, value) => { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* storage full: the page still works */ } };

    function toast(message, type) {
        if (typeof window.SwalToast === 'function') { window.SwalToast(type || 'success', message); return; }
        window.alert(message);
    }

    async function api(url, method = 'GET', body = null) {
        const res = await fetch(url, {
            method,
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : null,
            credentials: 'same-origin',
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.success === false) {
            const first = data.errors ? Object.values(data.errors).flat()[0] : null;
            const err = new Error(first || data.message || 'সার্ভার থেকে উত্তর আসেনি।');
            err.server = true;
            throw err;
        }
        return data;
    }

    /* ------------------------------------------------------------------ sound */
    let sound = load(KEYS.sound, true);
    let audio = null;
    function tone(freq, type, dur) {
        if (!sound) return;
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            if (audio.state === 'suspended') audio.resume();
            const o = audio.createOscillator();
            const g = audio.createGain();
            o.type = type; o.frequency.value = freq;
            g.gain.setValueAtTime(0.12, audio.currentTime);
            g.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + dur);
            o.connect(g); g.connect(audio.destination);
            o.start(); o.stop(audio.currentTime + dur);
        } catch (e) { /* no audio */ }
    }
    const beep = () => tone(880, 'sine', 0.08);
    const buzz = () => tone(220, 'sawtooth', 0.2);
    const chime = () => { tone(587, 'triangle', 0.1); setTimeout(() => tone(880, 'triangle', 0.18), 90); };
    function paintSound() {
        const i = $('#psSoundIcon');
        if (i) i.className = sound ? 'fa-solid fa-volume-high' : 'fa-solid fa-volume-xmark';
    }

    /* ------------------------------------------------------------------ catalogue */
    const catalog = new Map();
    let catalogComplete = false;

    /**
     * One way of writing Bangla for matching (PosTerminal::fold does the same on the server): য়/ড়/ঢ় and
     * ো/ৌ as single letters, no invisible joiners, Bangla digits as 0-9, lower case, single spaces.
     */
    const fold = s => String(s || '').normalize('NFC')
        .replace(/য়/g, 'য়').replace(/ড়/g, 'ড়').replace(/ঢ়/g, 'ঢ়')
        .replace(/ো/g, 'ো').replace(/ৌ/g, 'ৌ')
        .replace(/[​-‍﻿]/g, '').replace(/ /g, ' ')
        .replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d))
        .toLowerCase().replace(/\s+/g, ' ').trim();

    function normBook(b) {
        // accepts both the current shape and the one older pages cached
        const code = (b.code || [b.isbn, b.sku]).filter(Boolean).map(c => String(c).toLowerCase());
        const n = {
            id: Number(b.id),
            title: b.title || '',
            author: b.author ?? b.author_name ?? '',
            cat: b.cat ?? b.category_id ?? null,
            own: Boolean(b.own ?? b.is_idea),
            price: Number(b.price) || 0,
            final: Number(b.final ?? b.final_price ?? b.price) || 0,
            stock: Number(b.stock ?? b.stock_quantity) || 0,
            code,
            cover: b.cover ?? b.cover_url ?? null,
            url: b.url || null,
            pub: b.pub !== undefined ? String(b.pub) : (b.own ?? b.is_idea ? 'own' : 'other'),
            pubName: b.pub_name || ((b.own ?? b.is_idea) ? 'আইডিয়া প্রকাশন' : 'অন্যান্য'),
        };
        n._q = fold(b.q || [n.title, n.author].concat(code).join(' '));
        n._t = fold(n.title);
        return n;
    }
    function putBooks(list) {
        (list || []).forEach(b => { const n = normBook(b); catalog.set(n.id, n); });
    }

    putBooks(cfg.books);
    if (!navigator.onLine) putBooks(load(KEYS.catalog, []));

    async function refreshCatalog() {
        try {
            const data = await api(R.catalog);
            catalog.clear();
            putBooks(data.books);
            catalogComplete = true;
            save(KEYS.catalog, data.books);
        } catch (e) {
            putBooks(load(KEYS.catalog, []));
        }
        renderGrid();
    }

    function applyStock(stock) {
        Object.entries(stock || {}).forEach(([id, left]) => {
            const b = catalog.get(Number(id));
            if (b) b.stock = Number(left);
            const line = cart.find(l => l.id === Number(id));
            if (line) line.stock = Number(left);
        });
        renderGrid();
    }

    /* ------------------------------------------------------------------ grid + search */
    // the shelf being browsed: a publisher ('own' = Idea Prokashon, 'all', or a publisher id) and a category
    let pub = load(KEYS.pub, 'own');
    let cat = 'all';
    let query = '';
    let searching = false;   // a server search is on its way

    /** A code typed or scanned: Idea serial, SKU or ISBN, with or without dashes. */
    const byCode = raw => {
        const c = fold(raw).replace(/\s/g, '');
        if (!c) return null;
        const bare = c.replace(/-/g, '');
        return Array.from(catalog.values()).find(b => b.code.includes(c) || b.code.includes(bare)) || null;
    };

    /** Bangla alphabet order (অ আ … ক খ … হ; ড়/য় beside ড/য), numbers first, English titles after. */
    const collator = new Intl.Collator('bn', { numeric: true, sensitivity: 'base' });
    const byTitle = (a, b) => collator.compare(a.title, b.title);

    const onShelf = b => pub === 'all' || b.pub === pub;

    /**
     * Browsing shows the chosen publisher (and category). With words in the box the whole shop is searched:
     * every word must match title, English title, author, category, publisher or a code. Either way the
     * books come in alphabetical order; only a scanned code that matches exactly goes first.
     */
    function visibleBooks() {
        const q = fold(query);
        let list = Array.from(catalog.values());
        if (!q) {
            return list.filter(b => onShelf(b) && (cat === 'all' || String(b.cat) === cat)).sort(byTitle);
        }
        const words = q.split(' ');
        list = list.filter(b => words.every(w => b._q.includes(w)));
        const exact = b => (b.code.includes(q.replace(/\s/g, '')) ? 0 : 1);
        return list.sort((a, b) => exact(a) - exact(b) || byTitle(a, b));
    }

    /**
     * Publisher chips (Idea first, then every other publisher alphabetically) and the categories found on
     * the chosen publisher's shelf, each with its number of books, all from the catalogue on the page.
     */
    function renderShelves() {
        const books = Array.from(catalog.values());
        const pubs = new Map();
        books.forEach(b => {
            const p = pubs.get(b.pub) || { key: b.pub, name: b.pubName, n: 0 };
            p.n++;
            pubs.set(b.pub, p);
        });
        if (pub !== 'all' && !pubs.has(pub)) pub = pubs.has('own') ? 'own' : 'all';
        const others = Array.from(pubs.values()).filter(p => p.key !== 'own').sort((a, b) => collator.compare(a.name, b.name));
        const chip = (key, name, n) => '<button type="button" class="ps-chip' + (pub === key ? ' is-active' : '') + '" data-pub="' + esc(key) + '">'
            + esc(name) + ' <span class="ps-chip__n">' + bn(n) + '</span></button>';
        $('#psPubs').innerHTML = (pubs.has('own') ? chip('own', pubs.get('own').name, pubs.get('own').n) : '')
            + chip('all', 'সব প্রকাশনী', books.length)
            + others.map(p => chip(p.key, p.name, p.n)).join('');

        const cats = new Map();
        books.filter(onShelf).forEach(b => { if (b.cat) cats.set(String(b.cat), (cats.get(String(b.cat)) || 0) + 1); });
        if (cat !== 'all' && !cats.has(cat)) cat = 'all';
        const names = cfg.cats || {};
        const list = Array.from(cats.entries()).map(([id, n]) => ({ id, n, name: names[id] || 'অন্যান্য' })).sort((a, b) => collator.compare(a.name, b.name));
        $('#psCats').innerHTML = list.length < 2 ? '' : '<button type="button" class="ps-chip ps-chip--sm' + (cat === 'all' ? ' is-active' : '') + '" data-cat="all">সব বিভাগ</button>'
            + list.map(c => '<button type="button" class="ps-chip ps-chip--sm' + (cat === c.id ? ' is-active' : '') + '" data-cat="' + esc(c.id) + '">' + esc(c.name) + ' <span class="ps-chip__n">' + bn(c.n) + '</span></button>').join('');
    }

    function renderGrid() {
        renderShelves();
        const grid = $('#psGrid');
        const books = visibleBooks();
        const inCart = new Map(cart.filter(l => l.id).map(l => [l.id, l.qty]));
        const q = query.trim();

        grid.innerHTML = books.slice(0, GRID_LIMIT).map(b => {
            const qty = inCart.get(b.id);
            const out = b.stock <= 0 && !settings.sell_without_stock;
            return '<button type="button" class="ps-book' + (out ? ' is-out' : '') + '" data-book="' + b.id + '"' + (out ? ' aria-disabled="true"' : '') + '>'
                + (qty ? '<span class="ps-book__qty">' + bn(qty) + '</span>' : '')
                + (b.cover ? '<img class="ps-book__cover" src="' + esc(b.cover) + '" alt="" loading="lazy">' : '<span class="ps-book__cover"><i class="fa-solid fa-book"></i></span>')
                + '<span class="ps-book__title">' + esc(b.title) + '</span>'
                + '<span class="ps-book__author">' + esc(b.author || '—') + '</span>'
                + '<span class="ps-book__foot"><span class="ps-book__price">' + tk(b.final) + (b.price > b.final ? '<s>' + tk(b.price) + '</s>' : '') + '</span>'
                + '<span class="ps-book__stock' + (b.stock <= 5 ? ' is-low' : '') + '">' + (b.stock <= 0 ? 'স্টক ০' : bn(b.stock) + ' কপি') + '</span></span>'
                + '</button>';
        }).join('');

        // what the search found, said once above the cards
        const info = $('#psSearchInfo');
        $('#psChips').classList.toggle('is-muted', q !== '');
        info.hidden = q === '';
        if (q) {
            info.innerHTML = books.length
                ? '“' + esc(q) + '” — সব বইয়ে ' + bn(books.length) + 'টি পাওয়া গেছে' + (searching ? ' <i class="fa-solid fa-spinner fa-spin"></i>' : '') + '<span class="ps-search-info__keys">Enter: ' + (books.length === 1 ? 'বিলে যোগ' : 'প্রথমটি বাছুন') + ' · Esc: মুছুন</span>'
                : (searching ? 'সার্ভারে খুঁজছি… <i class="fa-solid fa-spinner fa-spin"></i>' : '“' + esc(q) + '” নামে কোনো বই নেই।' + (navigator.onLine ? '' : ' (ইন্টারনেট নেই, এই ডিভাইসের তালিকায় খোঁজা হলো)') + ' <button type="button" class="ps-link" data-action="manual-from-search">হাতে লিখে বিলে নিন</button>');
        }
        $('#psGridEmpty').hidden = books.length > 0 || q !== '';

        const foot = $('#psGridFoot');
        foot.hidden = books.length <= GRID_LIMIT;
        foot.textContent = 'আরও ' + bn(books.length - GRID_LIMIT) + 'টি বই আছে, আরও নির্দিষ্ট করে লিখুন।';
    }

    let searchTimer = null;
    let serverTimer = null;
    let searchSeq = 0;
    function onSearch(value) {
        query = value;
        clearTimeout(searchTimer);
        clearTimeout(serverTimer);
        searchTimer = setTimeout(renderGrid, 60);
        // the shop may have a book this page has not seen yet (added after it opened): ask the server too
        const q = value.trim();
        if (q.length < 2 || !navigator.onLine) { searching = false; return; }
        serverTimer = setTimeout(async () => {
            const seq = ++searchSeq;
            searching = true;
            renderGrid();
            try {
                const hits = await fetch(R.search + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(r => r.json());
                if (seq !== searchSeq) return;
                putBooks(Array.isArray(hits) ? hits : []);
            } catch (e) { /* offline: the local list stands */ }
            if (seq === searchSeq) { searching = false; renderGrid(); }
        }, 280);
    }

    function clearSearch() {
        const box = $('#psSearch');
        box.value = '';
        onSearch('');
        box.focus();
    }

    /**
     * Enter in the box: a scanned code goes straight on the bill; a name with one match too; with several
     * matches the first card is selected so arrows and Enter can pick.
     */
    async function pickFromSearch() {
        const raw = $('#psSearch').value.trim();
        if (!raw) return;
        let book = byCode(raw);
        if (!book && navigator.onLine) {
            const list = visibleBooks();
            if (!list.length) {
                try {
                    putBooks(await fetch(R.search + '?q=' + encodeURIComponent(raw), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(r => r.json()));
                } catch (e) { /* offline */ }
                book = byCode(raw);
            }
        }
        if (!book) {
            const list = visibleBooks();
            if (list.length === 1) book = list[0];
            else if (list.length > 1) { renderGrid(); $('#psGrid .ps-book:not(.is-out)')?.focus(); return; }
        }
        if (book) {
            add(book.id);
            clearSearch();
        } else {
            buzz();
            renderGrid();
            $('#psSearch').select();
        }
    }

    /** Arrow keys move between cards; Esc goes back to the box. */
    function gridKeys(e) {
        const cards = $$('#psGrid .ps-book');
        const i = cards.indexOf(document.activeElement);
        if (i < 0) return;
        const cols = Math.max(1, cards.filter(c => c.offsetTop === cards[0].offsetTop).length);
        const go = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: cols, ArrowUp: -cols }[e.key];
        if (go !== undefined) {
            e.preventDefault();
            if (i + go < 0) { $('#psSearch').focus(); return; }
            cards[Math.min(cards.length - 1, i + go)]?.focus();
        } else if (e.key === 'Escape') {
            e.preventDefault();
            $('#psSearch').focus();
        }
    }

    /* ------------------------------------------------------------------ bill */
    /** One bill line: a book from the catalogue (id) or an item typed in at the counter (manual). */
    function normLine(l) {
        const id = l.id ? Number(l.id) : null;
        const price = Number(l.price) || 0;
        return {
            key: l.key || (id ? 'b' + id : 'm' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6)),
            id,
            title: l.title || '',
            price,
            list: l.list !== undefined ? Number(l.list) : price,
            qty: Math.max(1, Number(l.qty) || 1),
            stock: Number(l.stock ?? l.maxStock) || 0,
            manual: !id,
        };
    }
    let cart = load(KEYS.cart, []).map(normLine);
    let discMode = 'percent';
    let lastAdded = null;

    function add(id) {
        const b = catalog.get(Number(id));
        if (!b) return;
        const line = cart.find(l => l.id === b.id);
        const have = line ? line.qty : 0;
        if (have + 1 > b.stock && !settings.sell_without_stock) {
            buzz();
            toast(b.stock > 0 ? 'স্টকে আছে মাত্র ' + bn(b.stock) + ' কপি।' : 'এই বই স্টকে নেই।', 'warning');
            return;
        }
        if (line) { line.qty++; cart = [line].concat(cart.filter(l => l !== line)); }
        else cart.unshift(normLine({ id: b.id, title: b.title, price: b.final, qty: 1, stock: b.stock }));
        lastAdded = 'b' + b.id;
        beep();
        changed();
        // running out: tell the cashier while the book is still in hand
        const left = b.stock - (have + 1);
        if (b.stock > 0 && left === 0) toast('‘' + b.title + '’ — এটাই শেষ কপি।', 'warning');
        else if (left > 0 && left <= 2) toast('‘' + b.title + '’ — আর মাত্র ' + bn(left) + ' কপি বাকি।', 'info');
        const card = $('.ps-book[data-book="' + b.id + '"]');
        if (card) { card.classList.add('is-flash'); setTimeout(() => card.classList.remove('is-flash'), 500); }
    }

    function setQty(key, qty) {
        const line = cart.find(l => l.key === key);
        if (!line) return;
        if (qty <= 0) { cart = cart.filter(l => l !== line); changed(); return; }
        if (!line.manual && !settings.sell_without_stock && qty > line.stock) { buzz(); toast('স্টকে আছে মাত্র ' + bn(line.stock) + ' কপি।', 'warning'); qty = line.stock; }
        line.qty = qty;
        changed();
    }

    function totals() {
        const subtotal = round2(cart.reduce((s, l) => s + l.price * l.qty, 0));
        const value = Math.max(0, Number($('#psDiscount').value) || 0);
        const percent = discMode === 'percent' ? Math.min(100, value) : 0;
        let discount = discMode === 'percent' ? subtotal * percent / 100 : value;
        discount = round2(Math.min(subtotal, discount));
        return { subtotal, discount, percent, total: round2(subtotal - discount), copies: cart.reduce((s, l) => s + l.qty, 0) };
    }

    const method = () => $('input[name="psMethod"]:checked')?.value || 'cash';
    const kind = () => METHODS[method()]?.kind || 'cash';

    function changed() {
        save(KEYS.cart, cart);
        renderLines();
        renderGrid();
        renderTotals();
    }

    function renderLines() {
        const list = $('#psLines');
        list.innerHTML = cart.map(l => {
            const each = tk(l.price) + (l.price !== l.list ? ' <s>' + tk(l.list) + '</s>' : '') + ' × ' + bn(l.qty);
            const short = !l.manual && l.qty > l.stock;
            return '<li class="ps-line' + (l.key === lastAdded ? ' is-new' : '') + '" data-line="' + esc(l.key) + '">'
            + '<div style="min-width:0"><div class="ps-line__title" title="' + esc(l.title) + '">' + (l.manual ? '<span class="ps-tag">হাতে</span>' + esc(l.title) : (catalog.get(l.id)?.url ? '<a class="ps-line__link" href="' + esc(catalog.get(l.id).url) + '" target="_blank" rel="noopener" title="শপে দেখুন">' + esc(l.title) + '</a>' : esc(l.title))) + '</div>'
            + '<div class="ps-line__each">' + (settings.edit_price || l.manual ? '<button type="button" class="ps-line__price" data-price-edit title="দাম বদলান">' + each + '</button>' : each)
            + (short ? ' <span class="ps-line__warn">স্টকে ' + bn(Math.max(0, l.stock)) + '</span>' : '') + '</div></div>'
            + '<div class="ps-step"><button type="button" data-step="-1" aria-label="কমান">−</button>'
            + '<input type="number" min="0" value="' + l.qty + '" data-qty aria-label="কপি">'
            + '<button type="button" data-step="1" aria-label="বাড়ান">+</button></div>'
            + '<div class="ps-line__total">' + tk(l.price * l.qty) + '</div></li>';
        }).join('');
        lastAdded = null;
        $('#psLinesEmpty').hidden = cart.length > 0;
    }

    function renderTotals() {
        const t = totals();
        const summary = cart.length ? bn(cart.length) + 'টি বই · ' + bn(t.copies) + ' কপি' : 'খালি';
        fills('cart-summary', summary);
        fills('cart-count', bn(t.copies));
        fills('subtotal', tk(t.subtotal));
        fills('discount', '−' + tk(t.discount));
        fills('total', tk(t.total));
        $('.ps-sum__disc').hidden = t.discount <= 0;
        $('#psMobileBar').hidden = cart.length === 0;

        // payment panels
        const k = kind();
        $$('[data-pay]').forEach(p => { p.hidden = p.dataset.pay !== k; });
        const to = $('[data-f="pay-to"]');
        const m = METHODS[method()];
        to.hidden = !(m && m.number);
        if (m && m.number) to.innerHTML = '<span>' + esc(m.label) + ' নম্বর</span><strong>' + esc(m.number) + '</strong>';

        // cash: change, or how much is still missing
        const tendered = Number($('#psTendered').value) || 0;
        const change = $('[data-f="change"]');
        const short = k === 'cash' && tendered > 0 && tendered + 0.001 < t.total;
        change.textContent = short ? tk(t.total - tendered) : tk(Math.max(0, tendered - t.total));
        change.previousElementSibling.textContent = short ? 'আরও লাগবে' : 'ফেরত';
        change.parentElement.classList.toggle('is-short', short);
        renderNotes(t.total);

        // split: the rest goes online
        const splitCash = Math.min(t.total, Number($('#psSplitCash').value) || 0);
        fills('split-online', tk(Math.max(0, t.total - splitCash)));

        // the big button
        const btn = $('#psCheckout');
        const registerOpen = $('#psRegister').dataset.open === '1';
        let label = cart.length ? 'বিল করুন ' + tk(t.total) : 'বিল করুন';
        $('.ps-mobilebar__cash').textContent = registerOpen ? 'ক্যাশ নিয়ে বিল করুন' : 'রেজিস্টার খুলুন';
        if (!registerOpen) label = 'আগে রেজিস্টার খুলুন';
        else if (short) label = 'আরও ' + tk(t.total - tendered) + ' লাগবে';
        fills('checkout-label', label);
        btn.disabled = registerOpen && (!cart.length || short);   // with the register shut the button opens it
    }

    /** Quick buttons for what customers usually hand over: the exact bill, then the next round notes. */
    let notesFor = null;
    function renderNotes(total) {
        if (notesFor === total) return;
        notesFor = total;
        const box = $('#psNotes');
        if (!total) { box.innerHTML = ''; return; }
        const picks = [total];
        [50, 100, 500, 1000].forEach(step => {
            const v = Math.ceil(total / step) * step;
            if (v > total && !picks.includes(v)) picks.push(v);
        });
        box.innerHTML = picks.slice(0, 4).map((v, i) => '<button type="button" data-tender="' + v + '">' + (i === 0 ? 'ঠিক ' : '') + tk(v) + '</button>').join('');
    }

    function resetPayment() {
        $('#psTendered').value = '';
        $('#psSplitCash').value = '';
        $('#psTrx').value = '';
        $('#psSplitTrx').value = '';
        $('#psPhone').value = '';
        $('#psName').value = '';
        $('#psCustomerHint').hidden = true;
        const kept = Number(load(KEYS.keep, 0)) || 0;   // a fair has one discount for everybody
        $('#psDiscount').value = kept;
        $('#psKeepDiscount').checked = kept > 0;
        setDiscMode('percent');
        $$('#psPresets button').forEach(b => b.classList.toggle('is-active', Number(b.dataset.preset) === kept));
        const first = $('input[name="psMethod"]');
        if (first) first.checked = true;
    }

    function keepDiscount() {
        const value = Math.min(100, Math.max(0, Number($('#psDiscount').value) || 0));
        if (discMode !== 'percent' || !value) $('#psKeepDiscount').checked = false;   // only a percentage suits every bill
        save(KEYS.keep, $('#psKeepDiscount').checked ? value : 0);
    }

    function openRegister() { window.bootstrap?.Modal.getOrCreateInstance($('#psOpenModal')).show(); }

    /** Phone: the exact sum in cash, without opening the bill. */
    function cashSale() {
        const cash = $$('input[name="psMethod"]').find(r => r.dataset.kind === 'cash');
        if (!cash) { setView('cart'); return; }
        cash.checked = true;
        $('#psTendered').value = '';
        renderTotals();
        checkout();
    }

    function setDiscMode(mode) {
        discMode = mode;
        $$('[data-disc-mode]').forEach(b => b.classList.toggle('is-active', b.dataset.discMode === mode));
    }

    /* ------------------------------------------------------------------ checkout */
    let busy = false;

    async function checkout() {
        if (busy || $('#psCheckout').disabled) return;
        if ($('#psRegister').dataset.open !== '1') { openRegister(); return; }
        const t = totals();
        const k = kind();
        const m = method();
        const splitCash = round2(Math.min(t.total, Number($('#psSplitCash').value) || 0));
        if (k === 'split' && (splitCash <= 0 || splitCash >= t.total)) {
            buzz();
            toast('ভাগে দিলে ক্যাশে কত পেলেন লিখুন (বিলের চেয়ে কম)।', 'warning');
            $('#psSplitCash').focus();
            return;
        }
        const tendered = Number($('#psTendered').value) || null;
        const payload = {
            items: cart.map(l => l.manual
                ? { title: l.title, price: l.price, qty: l.qty }
                : Object.assign({ id: l.id, qty: l.qty }, l.price !== l.list ? { price: l.price } : {})),
            discount: discMode === 'flat' ? t.discount : 0,
            discount_percent: discMode === 'percent' ? t.percent : 0,
            payment_method: m,
            paid_cash: k === 'split' ? splitCash : null,
            tendered_amount: k === 'cash' ? tendered : null,
            trx_id: k === 'split' ? $('#psSplitTrx').value.trim() : (k === 'online' ? $('#psTrx').value.trim() : ''),
            customer_name: $('#psName').value.trim(),
            customer_phone: $('#psPhone').value.trim(),
            seller_id: sellerId(),
        };

        busy = true;
        $('#psCheckout').classList.add('is-busy');
        fills('checkout-label', 'হচ্ছে…');
        // the receipt window must open in the click itself or the browser blocks it
        const printWin = $('#psAutoPrint').checked && navigator.onLine ? window.open('', 'posReceipt', 'width=420,height=650') : null;

        try {
            if (!navigator.onLine) throw new TypeError('offline');
            const data = await api(R.checkout, 'POST', payload);
            chime();
            const change = data.sale.change > 0 ? ' · ফেরত ' + tk(data.sale.change) : '';
            toast('বিল ' + data.sale.receipt_no + ' · ' + tk(data.sale.total) + change, 'success');
            if (printWin) printWin.location.href = data.receipt_url + '?print=1';
            finishSale();
            applyStock(data.stock);
            applyLive(data, true);
        } catch (err) {
            if (printWin) printWin.close();
            if (err.server) {
                buzz();
                if (window.Swal) window.Swal.fire({ icon: 'error', title: 'বিল হয়নি', text: err.message });
                else toast(err.message, 'error');
            } else {
                queueOffline(payload, t);
            }
        } finally {
            busy = false;
            $('#psCheckout').classList.remove('is-busy');
            renderTotals();
        }
    }

    function finishSale() {
        cart = [];
        resetPayment();
        changed();
        setView('books');
        $('#psSearch').focus();
    }

    /* ------------------------------------------------------------------ offline bills */
    let queue = load(KEYS.queue, []);

    function queueOffline(payload, t) {
        const receipt = 'POS-OFF-' + Date.now().toString(36).toUpperCase();
        const k = kind();
        const paidCash = k === 'cash' ? t.total : (k === 'split' ? payload.paid_cash : 0);
        queue.push({
            receipt_no: receipt,
            items: cart.map(l => ({ id: l.id, title: l.title, price: l.price, qty: l.qty })),
            subtotal: t.subtotal, discount: t.discount, discount_percent: t.percent, total: t.total,
            paid_cash: paidCash, paid_online: round2(t.total - paidCash),
            payment_method: payload.payment_method, trx_id: payload.trx_id,
            customer_name: payload.customer_name, customer_phone: payload.customer_phone, seller_id: payload.seller_id,
            timestamp: new Date().toISOString(),
        });
        save(KEYS.queue, queue);
        // the copies left the stall: count them down here too
        cart.forEach(l => { const b = catalog.get(l.id); if (b) b.stock = Math.max(0, b.stock - l.qty); });
        chime();
        toast('ইন্টারনেট নেই। বিল ' + receipt + ' এই ডিভাইসে জমা হলো, পরে সিঙ্ক হবে।', 'warning');
        finishSale();
        paintQueue();
    }

    function paintQueue() {
        const btn = $('#psSyncBtn');
        if (btn) btn.hidden = queue.length === 0;
        fills('sync-count', bn(queue.length));
        const c = $('#psSyncCount');
        if (c) c.textContent = bn(queue.length);
        $('#psOffline').hidden = navigator.onLine;
    }

    let syncing = false;
    async function sync(quiet) {
        if (syncing || !queue.length) { if (!quiet && !queue.length) toast('সিঙ্ক করার মতো বিল নেই।', 'info'); return; }
        if (!navigator.onLine) { if (!quiet) toast('এখনো ইন্টারনেট নেই।', 'warning'); return; }
        syncing = true;
        try {
            const data = await api(R.sync, 'POST', { sales: queue });
            const done = new Set(data.done || []);
            queue = queue.filter(s => !done.has(s.receipt_no));
            save(KEYS.queue, queue);
            applyStock(data.stock);
            applyLive(data, true);
            toast(data.message, queue.length ? 'warning' : 'success');
        } catch (e) {
            if (!quiet) toast(e.message || 'সিঙ্ক হয়নি, পরে আবার চেষ্টা হবে।', 'warning');
        } finally {
            syncing = false;
            paintQueue();
        }
    }

    /* ------------------------------------------------------------------ today + sales list */
    let lastToday = null;

    function applyLive(data, flashFirst) {
        if (data.today) paintToday(data.today);
        if (typeof data.rows === 'string') {
            const body = $('#psSalesRows');
            body.innerHTML = data.rows;
            if (flashFirst) body.querySelector('tr.ps-sale')?.classList.add('is-new');
            filterSales();
        }
        if (typeof data.people === 'string') {
            $('#psPeople').innerHTML = data.people;
            $('#psPeople').hidden = !data.people.trim();
        }
    }

    function paintToday(t) {
        const words = { sales: tk(t.sales), bills: bn(t.bills), copies: bn(t.copies), online: tk(t.online), voided: bn(t.voided), drawer: t.drawer === null ? '—' : tk(t.drawer) };
        Object.entries(words).forEach(([key, text]) => {
            $$('[data-stat="' + key + '"]').forEach(el => {
                if (el.textContent !== text) {
                    el.textContent = text;
                    const tile = el.closest('.ps-stat');
                    if (tile && lastToday) { tile.classList.remove('is-bumped'); void tile.offsetWidth; tile.classList.add('is-bumped'); }
                }
            });
        });
        lastToday = t;
    }

    function filterSales() {
        const q = ($('#psSalesSearch').value || '').trim().toLowerCase();
        $$('#psSalesRows tr.ps-sale').forEach(tr => { tr.hidden = q !== '' && !(tr.dataset.search || '').includes(q); });
    }

    async function poll() {
        // a seller being chosen in the list must not be drawn over
        if (document.hidden || !navigator.onLine || document.activeElement?.matches('[data-sale-seller]')) return;
        try { applyLive(await api(R.today), false); } catch (e) { /* next time */ }
    }

    /** The seller stays chosen from one bill to the next (one person stands at the stall for a shift), and is shown in colour. */
    const sellerBox = $('#psSeller');
    const sellerId = () => (sellerBox && sellerBox.value ? Number(sellerBox.value) : null);
    const paintSeller = () => sellerBox?.classList.toggle('is-set', !!sellerBox.value);
    if (sellerBox) {
        const kept = String(load(KEYS.seller, ''));
        if ([...sellerBox.options].some(o => o.value === kept)) sellerBox.value = kept;
        paintSeller();
        sellerBox.addEventListener('change', () => { save(KEYS.seller, sellerBox.value); paintSeller(); });
    }
    $('#psSalesRows').addEventListener('change', async e => {
        const box = e.target.closest('[data-sale-seller]');
        if (!box) return;
        box.disabled = true;
        try {
            const data = await api(R.seller.replace('__ID__', box.dataset.saleSeller), 'POST', { seller_id: box.value || null });
            toast(data.message, 'success');
            applyLive(data, false);
        } catch (err) {
            toast(err.message || 'সেলার বদলানো যায়নি।', 'error');
            box.disabled = false;
            box.value = [...box.options].find(o => o.defaultSelected)?.value ?? '';
        }
    });

    async function voidSale(id, no) {
        if (!window.Swal) return;
        const res = await window.Swal.fire({
            title: 'বিল ' + no + ' বাতিল করবেন?',
            text: 'বইগুলো স্টকে ফিরবে, ক্যাশ অংশ ড্রয়ার থেকে বাদ যাবে।',
            input: 'text',
            inputPlaceholder: 'কারণ (যেমন গ্রাহক ফেরত দিয়েছেন)',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'বাতিল করুন',
            cancelButtonText: 'না',
            confirmButtonColor: '#dc2626',
        });
        if (!res.isConfirmed) return;
        try {
            const data = await api(R.void.replace('__ID__', id), 'POST', { reason: res.value || '' });
            toast(data.message, 'success');
            applyStock(data.stock);
            applyLive(data, false);
        } catch (e) {
            toast(e.message, 'error');
        }
    }

    /* ------------------------------------------------------------------ held bills */
    let held = load(KEYS.held, []);
    const paintHeld = () => { $('#psHeldCount').textContent = bn(held.length); };

    function hold(quiet) {
        if (!cart.length) { if (!quiet) { buzz(); toast('বিল খালি।', 'warning'); } return false; }
        const t = totals();
        held.push({
            id: Date.now(),
            time: new Date().toLocaleTimeString('bn-BD', { hour: '2-digit', minute: '2-digit' }),
            items: cart.slice(),
            customerName: $('#psName').value.trim() || 'গ্রাহক ' + bn(held.length + 1),
            customerPhone: $('#psPhone').value.trim(),
            total: t.subtotal,
        });
        save(KEYS.held, held);
        paintHeld();
        const name = held[held.length - 1].customerName;
        cart = [];
        resetPayment();
        changed();
        if (!quiet) { beep(); toast(name + '-এর বিল রাখা হলো।', 'info'); }
        return true;
    }

    function renderHeld() {
        const box = $('#psHeldList');
        if (!held.length) { box.innerHTML = '<p class="text-center text-muted my-4">কোনো বিল রাখা নেই।</p>'; return; }
        box.innerHTML = '<div class="ps-held">' + held.map(h => '<div class="ps-held__item">'
            + '<div class="ps-held__info"><div class="ps-held__name">' + esc(h.customerName || h.customer_name || 'গ্রাহক') + '</div>'
            + '<div class="ps-held__sub">' + esc(h.time) + ' · ' + bn((h.items || []).length) + 'টি বই · ' + esc((h.items || []).map(i => i.title).join(', ')) + '</div></div>'
            + '<div class="ps-held__amt">' + tk(h.total) + '</div>'
            + '<button type="button" class="ps-btn ps-btn--sm ps-btn--primary" data-resume="' + h.id + '">খুলুন</button>'
            + '<button type="button" class="ps-icon ps-icon--danger" data-drop="' + h.id + '" title="মুছুন"><i class="fa-solid fa-trash-can"></i></button>'
            + '</div>').join('') + '</div>';
    }

    function resume(id) {
        const h = held.find(x => String(x.id) === String(id));
        if (!h) return;
        held = held.filter(x => x !== h);
        if (cart.length) hold(true); // the bill on screen is kept, not lost
        cart = (h.items || []).map(normLine);
        save(KEYS.held, held);
        paintHeld();
        changed();
        $('#psName').value = h.customerName || '';
        $('#psPhone').value = h.customerPhone || '';
        window.bootstrap?.Modal.getInstance($('#psHeldModal'))?.hide();
        setView('cart');
        chime();
    }

    /* ------------------------------------------------------------------ customer */
    let custTimer = null;
    function lookupCustomer() {
        const phone = toAscii($('#psPhone').value).replace(/\D/g, '');
        const hint = $('#psCustomerHint');
        hint.hidden = true;
        clearTimeout(custTimer);
        if (phone.length < 5 || $('#psName').value.trim() || !navigator.onLine) return;
        custTimer = setTimeout(async () => {
            try {
                const list = await fetch(R.customer + '?q=' + encodeURIComponent(phone), { headers: { Accept: 'application/json' } }).then(r => r.json());
                const c = Array.isArray(list) ? list[0] : null;
                if (c && !$('#psName').value.trim()) {
                    hint.textContent = c.name + (c.phone ? ' · ' + c.phone : '') + ' — নাম বসান';
                    hint.dataset.name = c.name;
                    hint.hidden = false;
                }
            } catch (e) { /* offline */ }
        }, 350);
    }

    /* ------------------------------------------------------------------ register + shift */
    function paintRegister(reg) {
        const box = $('#psRegister');
        box.dataset.open = reg ? '1' : '0';
        fills('reg-name', reg ? reg.name : 'রেজিস্টার খোলা নেই');
        fills('reg-sub', reg ? ((reg.stall ? 'স্টক: ' + reg.stall : '') || reg.location || 'এইমাত্র খোলা হয়েছে') : 'বিক্রি শুরু করতে রেজিস্টার খুলুন');
        $('[data-f="reg-btn"]').hidden = Boolean(reg);
        renderTotals();
    }

    let shift = null;
    async function openShift() {
        const body = $('#psShiftBody');
        const form = $('#psCloseForm');
        body.innerHTML = '<div class="ps-loading"><i class="fa-solid fa-spinner fa-spin"></i></div>';
        form.hidden = true;
        window.bootstrap?.Modal.getOrCreateInstance($('#psShiftModal')).show();
        try {
            shift = await api(R.shift);
        } catch (e) {
            body.innerHTML = '<div class="ps-form-error">' + esc(e.message) + '</div>';
            return;
        }
        const s = shift;
        const methods = (s.methods || []).map(m => '<div><dt>' + esc(m.label) + ' <small class="text-muted">(' + bn(m.bills) + ')</small></dt><dd>' + tk(m.amount) + '</dd></div>').join('');
        body.innerHTML = '<div class="ps-shift">'
            + '<div class="ps-shift__head"><strong>' + esc(s.register ? s.register.name : 'আজকের হিসাব') + '</strong>'
            + '<span>' + esc(s.register ? 'খোলা: ' + (s.register.opened || '') : '') + ' · ' + esc(s.date) + (s.cashier ? ' · ' + esc(s.cashier) : '') + '</span></div>'
            + '<dl><div><dt>বিক্রি (ছাড়ের আগে)</dt><dd>' + tk(s.gross) + '</dd></div>'
            + '<div><dt>ছাড়</dt><dd class="text-danger">−' + tk(s.discount) + '</dd></div>'
            + '<div class="is-total"><dt>নিট বিক্রি · ' + bn(s.bills) + 'টি বিল</dt><dd>' + tk(s.net) + '</dd></div></dl>'
            + (methods ? '<dl>' + methods + '</dl>' : '')
            + ((s.sellers || []).length ? '<dl>' + s.sellers.map(p => '<div><dt>' + esc(p.name) + ' <small class="text-muted">(' + bn(p.bills) + ')</small></dt><dd>' + tk(p.amount) + '</dd></div>').join('') + '</dl>' : '')
            + '<dl><div><dt>শুরুর ক্যাশ</dt><dd>' + tk(s.opening) + '</dd></div>'
            + '<div><dt>ক্যাশে পেলাম</dt><dd>' + tk(s.cash) + '</dd></div>'
            + '<div><dt>অনলাইনে পেলাম</dt><dd>' + tk(s.online) + '</dd></div></dl>'
            + '<div class="ps-shift__drawer"><span>ড্রয়ারে থাকার কথা</span><strong>' + tk(s.expected) + '</strong></div>'
            + '</div>';
        form.hidden = !s.register;
        form.reset();
        $('[data-f="close-diff"]').textContent = '';
    }

    function paintCloseDiff() {
        if (!shift) return;
        const v = $('#psClosingCash').value;
        const out = $('[data-f="close-diff"]');
        if (v === '') { out.textContent = ''; return; }
        const diff = round2(Number(v) - shift.expected);
        out.textContent = diff === 0 ? 'মিলে গেছে' : (diff > 0 ? 'বেশি ' + tk(diff) : 'কম ' + tk(-diff));
        out.className = 'ps-close__diff ' + (diff === 0 ? 'is-ok' : 'is-bad');
    }

    function formError(form, message) {
        const box = form.querySelector('[data-f="error"]');
        if (box) { box.textContent = message || ''; box.hidden = !message; }
    }

    async function submitClose(e) {
        e.preventDefault();
        const form = e.currentTarget;
        const fd = new FormData(form);
        if (fd.get('closing_cash') === '') { formError(form, 'ড্রয়ারে গুনে পাওয়া টাকা লিখুন।'); return; }
        formError(form, '');
        try {
            const data = await api(R.close, 'POST', { closing_cash: fd.get('closing_cash'), notes: fd.get('notes') });
            window.bootstrap?.Modal.getInstance($('#psShiftModal'))?.hide();
            paintRegister(null);
            if (sellerBox) { sellerBox.value = ''; save(KEYS.seller, ''); paintSeller(); }   // the next shift chooses its own
            save(KEYS.keep, 0);
            resetPayment();
            renderTotals();
            applyLive(data, false);
            const d = Number(data.difference) || 0;
            toast('রেজিস্টার বন্ধ হয়েছে' + (d === 0 ? ', হিসাব মিলেছে।' : (d > 0 ? ', ' + tk(d) + ' বেশি।' : ', ' + tk(-d) + ' কম।')), d === 0 ? 'success' : 'warning');
        } catch (err) {
            formError(form, err.message);
        }
    }

    async function submitOpen(e) {
        e.preventDefault();
        const form = e.currentTarget;
        const fd = new FormData(form);
        formError(form, '');
        try {
            const data = await api(R.open, 'POST', Object.fromEntries(fd.entries()));
            window.bootstrap?.Modal.getInstance($('#psOpenModal'))?.hide();
            paintRegister(data.register);
            applyLive(data, false);
            toast(data.message, 'success');
            // the cards show the stock of the place this register sells from
            if (typeof refreshCatalog === 'function') refreshCatalog();
            $('#psSearch').focus();
        } catch (err) {
            formError(form, err.message);
        }
    }

    /* ------------------------------------------------------------------ camera */
    let camOn = false;
    let camCount = 0;
    let lastCode = null;
    let lastCodeAt = 0;

    function startCamera() {
        camCount = 0;
        fills('cam-count', bn(0));
        fills('cam-state', 'ক্যামেরা চালু হচ্ছে…');
        $('[data-f="cam-last"]').hidden = true;
        window.bootstrap?.Modal.getOrCreateInstance($('#psCameraModal')).show();
        if (typeof window.Quagga === 'undefined') { fills('cam-state', 'স্ক্যানার লোড হয়নি'); return; }
        window.Quagga.init({
            inputStream: { name: 'Live', type: 'LiveStream', target: $('#psCamBox'), constraints: { facingMode: 'environment' } },
            decoder: { readers: ['ean_reader', 'ean_8_reader', 'code_128_reader', 'upc_reader', 'code_39_reader'] },
        }, err => {
            if (err) { fills('cam-state', 'ক্যামেরার অনুমতি দিন'); return; }
            camOn = true;
            window.Quagga.start();
            fills('cam-state', 'স্ক্যান করুন');
        });
        window.Quagga.offDetected?.();
        window.Quagga.onDetected(r => {
            const code = r?.codeResult?.code;
            const now = Date.now();
            if (!camOn || !code || (code === lastCode && now - lastCodeAt < 1500)) return;
            lastCode = code; lastCodeAt = now;
            const book = Array.from(catalog.values()).find(b => b.code.includes(String(code).toLowerCase()));
            if (!book) { buzz(); fills('cam-state', code + ' পাওয়া যায়নি'); return; }
            add(book.id);
            camCount++;
            fills('cam-count', bn(camCount));
            const last = $('[data-f="cam-last"]');
            last.textContent = '✓ ' + book.title;
            last.hidden = false;
        });
    }

    function stopCamera() {
        camOn = false;
        try { window.Quagga?.stop(); } catch (e) { /* not started */ }
        $$('#psCamBox video').forEach(v => { v.srcObject?.getTracks().forEach(t => t.stop()); });
    }

    /* ------------------------------------------------------------------ cover photo */
    // The scan page runs in a frame; it posts {type: 'cover-scan:add', id} for the book picked.
    function openCover() {
        const frame = $('#psCoverFrame');
        if (frame && !frame.src) frame.src = frame.dataset.src;
        else frame?.contentWindow?.postMessage({ type: 'cover-scan:start' }, window.location.origin);
        window.bootstrap?.Modal.getOrCreateInstance($('#psCoverModal')).show();
    }
    $('#psCoverModal')?.addEventListener('hidden.bs.modal', () => {
        $('#psCoverFrame')?.contentWindow?.postMessage({ type: 'cover-scan:stop' }, window.location.origin);
    });
    window.addEventListener('message', e => {
        if (e.origin !== window.location.origin || e.data?.type !== 'cover-scan:add') return;
        const id = Number(e.data.id);
        if (catalog.has(id)) { add(id); toast('বিলে যোগ হয়েছে: ' + catalog.get(id).title, 'success'); }
        else toast('এই বইটা কাউন্টারের তালিকায় নেই (বন্ধ বা ই-বুক)।', 'warning');
    });

    /* ------------------------------------------------------------------ typed-in items, prices, settings */
    function toggleManual(open) {
        const form = $('#psManual');
        const show = open === undefined ? form.hidden : open;
        form.hidden = !show;
        if (show) { setView('cart'); form.elements.title.focus(); }
    }

    function addManual(e) {
        e.preventDefault();
        const form = e.currentTarget;
        const title = form.elements.title.value.trim();
        const price = Number(toAscii(form.elements.price.value));
        const qty = Math.max(1, parseInt(toAscii(form.elements.qty.value), 10) || 1);
        if (!title) { buzz(); form.elements.title.focus(); return; }
        if (!(price >= 0) || form.elements.price.value === '') { buzz(); form.elements.price.focus(); return; }
        const line = normLine({ title, price, qty });
        cart.unshift(line);
        lastAdded = line.key;
        beep();
        changed();
        form.reset();
        form.elements.qty.value = 1;
        form.elements.title.focus();
    }

    async function editPrice(key) {
        const line = cart.find(l => l.key === key);
        if (!line || !window.Swal) return;
        const res = await window.Swal.fire({
            title: line.title,
            text: line.manual ? 'দাম' : 'শপের দাম ' + tk(line.list),
            input: 'number',
            inputValue: line.price,
            inputAttributes: { min: 0, step: 'any', inputmode: 'decimal' },
            showCancelButton: true,
            confirmButtonText: 'ঠিক আছে',
            cancelButtonText: 'বাতিল',
            showDenyButton: !line.manual && line.price !== line.list,
            denyButtonText: 'শপের দাম',
            inputValidator: v => (v === '' || Number(v) < 0 ? 'সঠিক দাম লিখুন' : undefined),
        });
        if (res.isDenied) line.price = line.list;
        else if (res.isConfirmed) line.price = round2(Number(res.value));
        else return;
        if (line.manual) line.list = line.price;
        changed();
    }

    function paintPresets() {
        const box = $('#psPresets');
        box.innerHTML = settings.presets.map(p => '<button type="button" data-preset="' + p + '"' + (p === 0 ? ' class="is-active"' : '') + '>' + bn(p) + '%</button>').join('');
    }

    async function saveSettings(e) {
        e.preventDefault();
        const form = e.currentTarget;
        formError(form, '');
        try {
            const data = await api(R.settings, 'POST', {
                sell_without_stock: form.elements.sell_without_stock.checked,
                edit_price: form.elements.edit_price.checked,
                presets: form.elements.presets.value,
            });
            settings = Object.assign(settings, data.settings);
            form.elements.presets.value = settings.presets.join(', ');
            paintPresets();
            changed();
            window.bootstrap?.Modal.getInstance($('#psSettingsModal'))?.hide();
            toast(data.message, 'success');
        } catch (err) {
            formError(form, err.message);
        }
    }
    /* ------------------------------------------------------------------ views (phones) */
    function setView(view) {
        app.dataset.view = view;
        $$('.ps-tabs [data-view]').forEach(b => b.classList.toggle('is-active', b.dataset.view === view));
        if (view === 'cart' && window.matchMedia('(max-width: 1199.98px)').matches) window.scrollTo({ top: app.offsetTop - 70, behavior: 'smooth' });
    }

    /* ------------------------------------------------------------------ wiring */
    document.addEventListener('click', e => {
        const t = e.target;
        const book = t.closest('.ps-book');
        if (book && !book.classList.contains('is-out')) { add(Number(book.dataset.book)); return; }

        const step = t.closest('[data-step]');
        if (step) { const key = step.closest('[data-line]').dataset.line; const l = cart.find(x => x.key === key); if (l) setQty(key, l.qty + Number(step.dataset.step)); return; }

        const priceBtn = t.closest('[data-price-edit]');
        if (priceBtn) { editPrice(priceBtn.closest('[data-line]').dataset.line); return; }

        const view = t.closest('[data-view]');
        if (view) { setView(view.dataset.view); }

        const shelf = t.closest('[data-pub], [data-cat]');
        if (shelf) {
            if (shelf.dataset.pub !== undefined) { pub = shelf.dataset.pub; cat = 'all'; save(KEYS.pub, pub); }
            else cat = shelf.dataset.cat;
            $('#psGrid').scrollTop = 0;
            // picking a shelf means browsing it: a search still in the box would hide the choice
            if (search.value) { search.value = ""; query = ""; }
            renderGrid();
            return;
        }

        const preset = t.closest('[data-preset]');
        if (preset) {
            setDiscMode('percent');
            $('#psDiscount').value = preset.dataset.preset;
            $$('#psPresets button').forEach(b => b.classList.toggle('is-active', b === preset));
            keepDiscount();
            renderTotals();
            return;
        }

        const mode = t.closest('[data-disc-mode]');
        if (mode) { setDiscMode(mode.dataset.discMode); $$('#psPresets button').forEach(b => b.classList.remove('is-active')); keepDiscount(); renderTotals(); return; }

        const tender = t.closest('[data-tender]');
        if (tender) { $('#psTendered').value = tender.dataset.tender; renderTotals(); return; }

        if (t.closest('#psCustomerHint')) { $('#psName').value = $('#psCustomerHint').dataset.name || ''; $('#psCustomerHint').hidden = true; return; }

        const resumeBtn = t.closest('[data-resume]');
        if (resumeBtn) { resume(resumeBtn.dataset.resume); return; }
        const drop = t.closest('[data-drop]');
        if (drop) { held = held.filter(h => String(h.id) !== drop.dataset.drop); save(KEYS.held, held); paintHeld(); renderHeld(); return; }

        const action = t.closest('[data-action]');
        if (!action) return;
        switch (action.dataset.action) {
            case 'checkout': checkout(); break;
            case 'cash': cashSale(); break;
            case 'hold': hold(false); break;
            case 'manual': toggleManual(); break;
            case 'manual-from-search': {
                const name = search.value.trim();
                toggleManual(true);
                $('#psManual').elements.title.value = name;
                $('#psManual').elements.price.focus();
                clearSearch();
                $('#psManual').elements.price.focus();
                break;
            }
            case 'clear':
                if (!cart.length) break;
                cart = []; resetPayment(); changed(); toast('বিল খালি করা হলো।', 'info');
                break;
            case 'held': renderHeld(); window.bootstrap?.Modal.getOrCreateInstance($('#psHeldModal')).show(); break;
            case 'shift': openShift(); break;
            case 'open-register': openRegister(); break;
            case 'print-shift': window.print(); break;
            case 'sync': sync(false); break;
            case 'sound': sound = !sound; save(KEYS.sound, sound); paintSound(); beep(); break;
            case 'camera': startCamera(); break;
            case 'cover': openCover(); break;
            case 'void': voidSale(action.dataset.id, action.dataset.no); break;
        }
    });

    $('#psLines').addEventListener('change', e => {
        if (!e.target.matches('[data-qty]')) return;
        setQty(e.target.closest('[data-line]').dataset.line, parseInt(toAscii(e.target.value), 10) || 0);
    });

    const search = $('#psSearch');
    search.addEventListener('input', () => onSearch(search.value));
    search.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); pickFromSearch(); }
        if (e.key === 'Escape') { e.preventDefault(); clearSearch(); }
        if (e.key === 'ArrowDown') { e.preventDefault(); $('#psGrid .ps-book:not(.is-out)')?.focus(); }
    });
    // the box's own clear (×) button
    search.addEventListener('search', () => { if (!search.value) onSearch(''); });
    $('#psGrid').addEventListener('keydown', gridKeys);

    $('#psDiscount').addEventListener('input', () => { $$('#psPresets button').forEach(b => b.classList.remove('is-active')); keepDiscount(); renderTotals(); });
    $('#psKeepDiscount').addEventListener('change', () => {
        if ($('#psKeepDiscount').checked && (discMode !== 'percent' || !(Number($('#psDiscount').value) > 0))) toast('আগে শতকরা ছাড় বাছুন।', 'info');
        keepDiscount();
    });
    ['#psTendered', '#psSplitCash'].forEach(sel => $(sel).addEventListener('input', renderTotals));
    $('#psMethods').addEventListener('change', () => { renderTotals(); if (kind() === 'online') $('#psTrx').focus(); });
    $('#psTendered').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); checkout(); } });
    $('#psPhone').addEventListener('input', lookupCustomer);
    $('#psName').addEventListener('input', () => { $('#psCustomerHint').hidden = true; });
    $('#psSalesSearch').addEventListener('input', filterSales);
    $('#psClosingCash').addEventListener('input', paintCloseDiff);
    $('#psCloseForm').addEventListener('submit', submitClose);
    $('#psOpenForm').addEventListener('submit', submitOpen);
    $('#psManual').addEventListener('submit', addManual);
    $('#psSettingsForm').addEventListener('submit', saveSettings);
    $('#psCameraModal').addEventListener('hidden.bs.modal', stopCamera);

    const autoPrint = $('#psAutoPrint');
    autoPrint.checked = load(KEYS.print, window.innerWidth >= 768);   // on a phone the receipt would open a new page after every bill
    autoPrint.addEventListener('change', () => save(KEYS.print, autoPrint.checked));

    document.addEventListener('keydown', e => {
        const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '');
        if (document.querySelector('.modal.show') && e.key !== 'Escape') return;
        if (e.key === 'F2' || (e.key === '/' && !typing)) { e.preventDefault(); setView('books'); search.focus(); search.select(); }
        else if (e.key === 'F4' || (e.ctrlKey && e.key === 'Enter')) { e.preventDefault(); checkout(); }
        else if (e.key === 'F8') { e.preventDefault(); hold(false); }
        else if (e.key === 'F6') { e.preventDefault(); toggleManual(true); }
        else if (e.key === 'F9') { e.preventDefault(); renderHeld(); window.bootstrap?.Modal.getOrCreateInstance($('#psHeldModal')).show(); }
    });

    window.addEventListener('online', () => { paintQueue(); sync(true); poll(); });
    window.addEventListener('offline', paintQueue);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    // another counter's sales show up here within a minute
    setInterval(poll, 60000);
    // books added or repriced in the shop reach the counter without a reload
    setInterval(() => { if (!document.hidden && navigator.onLine && !query.trim()) refreshCatalog(); }, 10 * 60000);
    // a cart changed in another tab of this browser
    window.addEventListener('storage', e => {
        if (e.key === KEYS.cart) { cart = load(KEYS.cart, []).map(normLine); renderLines(); renderGrid(); renderTotals(); }
        if (e.key === KEYS.held) { held = load(KEYS.held, []); paintHeld(); }
        if (e.key === KEYS.queue) { queue = load(KEYS.queue, []); paintQueue(); }
    });

    /* ------------------------------------------------------------------ start */
    resetPayment();
    setView('books');
    if (app.dataset.self === '1' && $('#psRegister').dataset.open !== '1') window.addEventListener('load', openRegister);   // a seller's first step at the stall
    paintSound();
    paintHeld();
    paintQueue();
    renderLines();
    renderGrid();
    renderTotals();
    refreshCatalog();
    if (queue.length && navigator.onLine) sync(true);
})();

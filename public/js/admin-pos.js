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
    const ME = cfg.user || { id: 0, name: '' };
    const SELF = app.dataset.self === '1';
    // what belongs to the person, not to the device: nobody finds another's bill, queue or discount here
    const mine = key => key + '_u' + ME.id;
    const QUEUE = 'pos_offline_sales_queue';
    const KEYS = { cart: mine('pos_active_cart'), held: mine('pos_held_sales'), queue: mine(QUEUE), catalog: mine('pos_offline_catalog'), seller: mine('pos_seller'), keep: mine('pos_keep_discount'), uid: mine('pos_bill_uid'), reg: mine('pos_register'),
        sound: 'pos_sound', print: 'pos_auto_print', pub: mine('pos_shelf_pub'), device: 'pos_device' };
    const GRID_LIMIT = 120;
    const MAX_QTY = 999;
    const strict = Boolean(cfg.strict);   // a seller sells what lies on the stall; the rest is a pre-order
    const PRE = Boolean(cfg.ready);
    let atStall = Boolean(cfg.stall);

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
    const save = (key, value) => { try { localStorage.setItem(key, JSON.stringify(value)); return true; } catch (e) { return false; /* storage full: the page still works */ } };
    const drop = key => { try { localStorage.removeItem(key); } catch (e) { /* no storage */ } };
    const random = n => { const a = new Uint8Array(n); crypto.getRandomValues(a); return Array.from(a, b => (b % 36).toString(36)).join(''); };
    const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(new Date());

    // bills and carts kept before they had an owner: only the office sold then
    if (!SELF) {
        ['pos_active_cart', 'pos_held_sales', QUEUE].forEach(old => {
            const was = load(old, null);
            if (Array.isArray(was) && was.length) save(mine(old), load(mine(old), []).concat(was));
            drop(old);
        });
    }
    let device = load(KEYS.device, null);
    if (typeof device !== 'string') { device = 'd' + random(15); save(KEYS.device, device); }

    function toast(message, type) {
        if (typeof window.SwalToast === 'function') { window.SwalToast(type || 'success', message); return; }
        window.alert(message);
    }

    /** A page that stayed open, or came from this device's own copy, has an old token: a new one is fetched once. */
    async function freshToken() {
        const res = await fetch(R.today, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
        const data = res.redirected ? {} : await res.json().catch(() => ({}));
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (!data.token || !meta) return false;
        meta.content = data.token;
        return true;
    }

    async function api(url, method = 'GET', body = null, again = false) {
        const res = await fetch(url, {
            method,
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : null,
            credentials: 'same-origin',
        });
        if (res.status === 419 && !again && await freshToken()) return api(url, method, body, true);
        const data = await res.json().catch(() => null);
        if (res.status === 401 || res.status === 419 || (res.redirected && !data)) {
            const err = new Error('লগইনের সময় শেষ। আরেকটি ট্যাবে লগইন করে আবার চাপুন, বিল এখানেই আছে।');
            err.server = true;
            throw err;
        }
        if (!res.ok || !data || data.success === false) {
            const first = data?.errors ? Object.values(data.errors).flat()[0] : null;
            const err = new Error(first || (data?.message && res.status < 500 ? data.message : '') || 'সার্ভার থেকে উত্তর আসেনি। আবার চাপুন, একই বিল দুবার উঠবে না।');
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
            cart.filter(l => l.id === Number(id)).forEach(l => { l.stock = Number(left); });
        });
        renderGrid();
    }

    /* ------------------------------------------------------------------ grid + search */
    // the shelf being browsed: a publisher ('own' = Idea Prokashon, 'all', or a publisher id) and a category
    let pub = atStall ? 'stall' : load(KEYS.pub, 'own');   // at a stall: first what lies on it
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

    const onShelf = b => pub === 'all' || (pub === 'stall' ? b.stock > 0 : b.pub === pub);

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
        if (pub === 'stall' ? !atStall : (pub !== 'all' && !pubs.has(pub))) pub = pubs.has('own') ? 'own' : 'all';
        const others = Array.from(pubs.values()).filter(p => p.key !== 'own').sort((a, b) => collator.compare(a.name, b.name));
        const chip = (key, name, n) => '<button type="button" class="ps-chip' + (pub === key ? ' is-active' : '') + '" data-pub="' + esc(key) + '">'
            + esc(name) + ' <span class="ps-chip__n">' + bn(n) + '</span></button>';
        $('#psPubs').innerHTML = (atStall ? chip('stall', 'স্টলের বই', books.filter(b => b.stock > 0).length) : '') + (pubs.has('own') ? chip('own', pubs.get('own').name, pubs.get('own').n) : '')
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
        const inCart = new Map();
        cart.filter(l => l.id).forEach(l => inCart.set(l.id, (inCart.get(l.id) || 0) + l.qty));
        const q = query.trim();

        grid.innerHTML = books.slice(0, GRID_LIMIT).map(b => {
            const qty = inCart.get(b.id);
            const pre = strict && b.stock <= 0;
            const out = b.stock <= 0 && !settings.sell_without_stock && !strict;
            return '<button type="button" class="ps-book' + (out ? ' is-out' : '') + '" data-book="' + b.id + '"' + (out ? ' aria-disabled="true"' : '') + '>'
                + (qty ? '<span class="ps-book__qty">' + bn(qty) + '</span>' : '')
                + (b.cover ? '<img class="ps-book__cover" src="' + esc(b.cover) + '" alt="" loading="lazy">' : '<span class="ps-book__cover"><i class="fa-solid fa-book"></i></span>')
                + '<span class="ps-book__title">' + esc(b.title) + '</span>'
                + '<span class="ps-book__author">' + esc(b.author || '—') + '</span>'
                + '<span class="ps-book__foot"><span class="ps-book__price">' + tk(b.final) + (b.price > b.final ? '<s>' + tk(b.price) + '</s>' : '') + '</span>'
                + '<span class="ps-book__stock' + (pre ? ' is-pre' : b.stock <= 5 ? ' is-low' : '') + '">' + (pre ? 'প্রি-অর্ডার' : b.stock <= 0 ? 'স্টক ০' : bn(b.stock) + ' কপি') + '</span></span>'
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
        $('#psGridEmpty p').textContent = pub === 'stall' && cat === 'all' ? 'এই স্টলে এখনো কোনো বই পাঠানো হয়নি।' : 'কোনো বই মেলেনি। অন্য নাম, বারকোড বা বিভাগ দিয়ে দেখুন।';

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
        const pre = Boolean(id && l.pre);
        return {
            pre,
            key: id ? (pre ? 'p' : 'b') + id : (l.key || 'm' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6)),
            id,
            title: l.title || '',
            price,
            list: l.list !== undefined ? Number(l.list) : price,
            qty: Math.min(MAX_QTY, Math.max(1, Number(l.qty) || 1)),
            stock: Number(l.stock ?? l.maxStock) || 0,
            manual: !id,
        };
    }
    let exchange = null;     // {id, no, returns, credit}: books of an older bill coming back with this one
    let regId = cfg.register || null;
    let started = false;
    let cart = load(KEYS.cart, []).map(normLine);
    let discMode = 'percent';
    let lastAdded = null;

    const tooMany = () => toast('এক বই সর্বোচ্চ ' + bn(MAX_QTY) + ' কপি।', 'warning');

    /** Copies of a book onto the bill. $price: typed by hand, or the shop's. What the stall does not have becomes a pre-order for a seller. */
    function put(b, n, price) {
        const line = cart.find(l => l.key === 'b' + b.id);
        const have = line ? line.qty : 0;
        const free = Math.max(0, b.stock - have);
        if (strict && n > free) {
            if (free > 0) putLine(b, free, price, false);
            putLine(b, n - free, price, true);
            toast('‘' + b.title + '’ স্টলে ' + (b.stock > 0 ? 'আর নেই' : 'নেই') + ', প্রি-অর্ডারে নেওয়া হলো।', 'info');
            return true;
        }
        if (n > free && !settings.sell_without_stock) {
            buzz();
            toast(b.stock > 0 ? 'স্টকে আছে মাত্র ' + bn(b.stock) + ' কপি।' : 'এই বই স্টকে নেই।', 'warning');
            return false;
        }
        putLine(b, n, price, false);
        // running out: tell the cashier while the book is still in hand
        const left = free - n;
        if (b.stock > 0 && left === 0) toast('‘' + b.title + '’ — এটাই শেষ কপি।', 'warning');
        else if (left > 0 && left <= 2) toast('‘' + b.title + '’ — আর মাত্র ' + bn(left) + ' কপি বাকি।', 'info');
        return true;
    }
    function putLine(b, n, price, pre) {
        const key = (pre ? 'p' : 'b') + b.id;
        let line = cart.find(l => l.key === key);
        if (line) {
            if (line.qty + n > MAX_QTY) tooMany();
            line.qty = Math.min(MAX_QTY, line.qty + n);
            if (price !== undefined) line.price = price;
            cart = [line].concat(cart.filter(l => l !== line));
        } else {
            line = normLine({ id: b.id, pre, title: b.title, price: price ?? b.final, list: b.final, qty: n, stock: b.stock });
            cart.unshift(line);
        }
        lastAdded = key;
    }

    function add(id) {
        const b = catalog.get(Number(id));
        if (!b || !put(b, 1)) return;
        beep();
        changed();
        const bare = cart.find(l => l.id === b.id && !l.manual && !(l.price > 0));   // no price is written for this book yet
        if (bare && settings.edit_price) editPrice(bare.key);
        const card = $('.ps-book[data-book="' + b.id + '"]');
        if (card) { card.classList.add('is-flash'); setTimeout(() => card.classList.remove('is-flash'), 500); }
    }

    function setQty(key, qty) {
        const line = cart.find(l => l.key === key);
        if (!line) return;
        if (qty <= 0) { cart = cart.filter(l => l !== line); changed(); return; }
        if (qty > MAX_QTY) { buzz(); tooMany(); qty = MAX_QTY; }
        if (!line.manual && !line.pre && qty > line.stock) {
            if (strict) {
                const more = qty - Math.max(0, line.stock);
                line.qty = Math.max(0, line.stock);
                if (!line.qty) cart = cart.filter(l => l !== line);
                putLine(catalog.get(line.id) || { id: line.id, title: line.title, final: line.list, stock: line.stock }, more, line.price, true);
                toast('স্টলে আছে ' + bn(Math.max(0, line.stock)) + ' কপি, বাকি ' + bn(more) + ' কপি প্রি-অর্ডারে।', 'info');
                changed();
                return;
            }
            if (!settings.sell_without_stock) { buzz(); toast('স্টকে আছে মাত্র ' + bn(line.stock) + ' কপি।', 'warning'); qty = Math.max(1, line.stock); }
        }
        line.qty = qty;
        changed();
    }

    /** Handed over now, or ordered for later. */
    function togglePre(key) {
        const line = cart.find(l => l.key === key);
        if (!line) return;
        const other = cart.find(l => l.key === (line.pre ? 'b' : 'p') + line.id);
        if (line.pre && strict && line.qty + (other ? other.qty : 0) > line.stock) { buzz(); toast('স্টলে এত কপি নেই।', 'warning'); return; }
        if (other) { other.qty = Math.min(MAX_QTY, other.qty + line.qty); cart = cart.filter(l => l !== line); }
        else cart[cart.indexOf(line)] = normLine(Object.assign({}, line, { pre: !line.pre }));
        changed();
    }
    function totals() {
        const subtotal = round2(cart.reduce((s, l) => s + l.price * l.qty, 0));
        const value = Math.max(0, Number($('#psDiscount').value) || 0);
        const percent = discMode === 'percent' ? Math.min(100, value) : 0;
        let discount = discMode === 'percent' ? subtotal * percent / 100 : value;
        discount = round2(Math.min(subtotal, discount));
        const credit = exchange ? exchange.credit : 0;   // what the books given back were worth
        return { subtotal, discount, percent, credit, total: round2(subtotal - discount - credit), copies: cart.reduce((s, l) => s + l.qty, 0) };
    }

    const method = () => $('input[name="psMethod"]:checked')?.value || 'cash';
    const kind = () => METHODS[method()]?.kind || 'cash';

    /** One number for the bill on the screen: sent again after a lost answer, the server knows it and writes it only once. */
    let uid = load(KEYS.uid, null);
    function billUid() {
        if (!uid) { uid = 'b' + Date.now().toString(36) + random(14); save(KEYS.uid, uid); }
        return uid;
    }

    function changed() {
        uid = null;
        drop(KEYS.uid);
        save(KEYS.cart, cart);
        renderLines();
        renderGrid();
        renderTotals();
    }

    function renderLines() {
        const list = $('#psLines');
        list.innerHTML = cart.map(l => {
            const each = tk(l.price) + (l.price !== l.list ? ' <s>' + tk(l.list) + '</s>' : '') + ' × ' + bn(l.qty);
            const short = !l.manual && !l.pre && l.qty > l.stock;
            return '<li class="ps-line' + (l.key === lastAdded ? ' is-new' : '') + (l.pre ? ' is-pre' : '') + '" data-line="' + esc(l.key) + '">'
            + '<div style="min-width:0"><div class="ps-line__title" title="' + esc(l.title) + '">' + (l.pre ? '<span class="ps-tag">প্রি-অর্ডার</span>' : '') + (l.manual ? '<span class="ps-tag">হাতে</span>' + esc(l.title) : (catalog.get(l.id)?.url ? '<a class="ps-line__link" href="' + esc(catalog.get(l.id).url) + '" target="_blank" rel="noopener" title="শপে দেখুন">' + esc(l.title) + '</a>' : esc(l.title))) + '</div>'
            + '<div class="ps-line__each">' + (settings.edit_price || l.manual ? '<button type="button" class="ps-line__price" data-price-edit title="দাম বদলান">' + each + '</button>' : each)
            + (short ? ' <span class="ps-line__warn">স্টকে ' + bn(Math.max(0, l.stock)) + '</span>' : '')
            + (PRE && !l.manual && !(strict && l.pre && l.stock <= 0) ? '<button type="button" class="ps-link ps-line__pre" data-pre>' + (l.pre ? 'এখনই দেব' : 'প্রি-অর্ডার') + '</button>' : '') + '</div></div>'
            + '<div class="ps-step"><button type="button" data-step="-1" aria-label="কমান">−</button>'
            + '<input type="number" min="0" max="' + MAX_QTY + '" value="' + l.qty + '" data-qty aria-label="কপি">'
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
        fills('total', tk(Math.abs(t.total)));
        fills('total-word', t.total < 0 ? 'গ্রাহক ফেরত পাবেন' : 'দিতে হবে');
        fills('credit', '−' + tk(t.credit));
        $('.ps-sum__disc').hidden = t.discount <= 0;
        $('.ps-sum__back').hidden = !exchange;
        $('#psExpectedBox').hidden = !cart.some(l => l.pre);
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
        const registerOpen = $('#psRegister').dataset.open === '1' || !navigator.onLine;   // without internet the bill waits here either way
        let label = exchange ? 'বই বদল করুন' + (t.total > 0 ? ' ' + tk(t.total) : '') : cart.length ? 'বিল করুন ' + tk(t.total) : 'বিল করুন';
        $('.ps-mobilebar__cash').textContent = registerOpen ? 'ক্যাশ নিয়ে বিল করুন' : 'রেজিস্টার খুলুন';
        if (!registerOpen) label = 'আগে রেজিস্টার খুলুন';
        else if (short) label = 'আরও ' + tk(t.total - tendered) + ' লাগবে';
        fills('checkout-label', label);
        btn.disabled = registerOpen && ((!cart.length && !(exchange && !strict)) || short);   // with the register shut the button opens it
    }

    /** Quick buttons for what customers usually hand over: the exact bill, then the next round notes. */
    let notesFor = null;
    function renderNotes(total) {
        if (notesFor === total) return;
        notesFor = total;
        const box = $('#psNotes');
        if (!(total > 0)) { box.innerHTML = ''; return; }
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
        $('#psNote').value = '';
        $('#psExpected').value = '';
        setExchange(null);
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
        if ($('#psRegister').dataset.open !== '1' && navigator.onLine) { openRegister(); return; }
        const t = totals();
        const bare = cart.find(l => !l.manual && !(l.price > 0));
        if (bare) {
            buzz();
            toast('‘' + bare.title + '’ বইয়ের দাম লেখা নেই।', 'warning');
            if (settings.edit_price) editPrice(bare.key);
            return;
        }
        const k = kind();
        const m = method();
        const splitCash = round2(Math.min(t.total, Number($('#psSplitCash').value) || 0));
        if (cart.some(l => l.pre) && (!$('#psName').value.trim() || toAscii($('#psPhone').value).replace(/\D/g, '').length < 11)) {
            buzz();
            toast('প্রি-অর্ডারে গ্রাহকের নাম ও ফোন নম্বর দিন।', 'warning');
            $($('#psName').value.trim() ? '#psPhone' : '#psName').focus();
            return;
        }
        if (k === 'split' && t.total > 0 && (splitCash <= 0 || splitCash >= t.total)) {
            buzz();
            toast('ভাগে দিলে ক্যাশে কত পেলেন লিখুন (বিলের চেয়ে কম)।', 'warning');
            $('#psSplitCash').focus();
            return;
        }
        const tendered = Number($('#psTendered').value) || null;
        const payload = {
            items: cart.map(l => l.manual
                ? { title: l.title, price: l.price, qty: l.qty }
                : Object.assign({ id: l.id, qty: l.qty }, l.price !== l.list ? { price: l.price } : {}, l.pre ? { preorder: true } : {})),
            discount: discMode === 'flat' ? t.discount : 0,
            discount_percent: discMode === 'percent' ? t.percent : 0,
            payment_method: m,
            paid_cash: k === 'split' ? splitCash : null,
            tendered_amount: k === 'cash' ? tendered : null,
            trx_id: k === 'split' ? $('#psSplitTrx').value.trim() : (k === 'online' ? $('#psTrx').value.trim() : ''),
            customer_name: $('#psName').value.trim(),
            customer_phone: $('#psPhone').value.trim(),
            notes: $('#psNote').value.trim(),
            expected_on: cart.some(l => l.pre) ? $('#psExpected').value || null : null,
            seller_id: sellerId(),
            client_uid: billUid(),
            user_id: ME.id,
        };
        if (exchange) payload.exchange = { sale_id: exchange.id, returns: exchange.returns };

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
            toast(data.again ? data.message : 'বিল ' + data.sale.receipt_no + ' · ' + tk(data.sale.total) + change, 'success');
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
            } else if (exchange) {
                buzz();
                toast('ইন্টারনেট ছাড়া বই বদল হয় না। সংযোগ ফিরলে আবার চাপুন।', 'warning');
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
        const receipt = 'POS-OFF-' + (Date.now().toString(36) + random(3)).toUpperCase();
        const k = kind();
        const paidCash = k === 'cash' ? t.total : (k === 'split' ? payload.paid_cash : 0);
        queue.push({
            receipt_no: receipt,
            client_uid: payload.client_uid, user_id: ME.id, user_name: ME.name, register_id: regId, notes: payload.notes, expected_on: payload.expected_on,
            items: cart.map(l => Object.assign({ id: l.id, title: l.title, price: l.price, qty: l.qty }, l.pre ? { preorder: true } : {})),
            subtotal: t.subtotal, discount: t.discount, discount_percent: t.percent, total: t.total,
            paid_cash: paidCash, paid_online: round2(t.total - paidCash),
            payment_method: payload.payment_method, trx_id: payload.trx_id,
            customer_name: payload.customer_name, customer_phone: payload.customer_phone, seller_id: payload.seller_id,
            timestamp: new Date().toISOString(),
        });
        if (!save(KEYS.queue, queue)) {
            queue.pop();
            buzz();
            if (window.Swal) window.Swal.fire({ icon: 'error', title: 'বিল জমা রাখা যায়নি', text: 'এই যন্ত্রে জায়গা নেই। বিলটি কাগজে লিখে রাখুন।' });
            return;
        }
        // the copies left the stall: count them down here too
        cart.filter(l => !l.pre).forEach(l => { const b = catalog.get(l.id); if (b) b.stock = Math.max(0, b.stock - l.qty); });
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
        paintOthers();
        renderTotals();
    }

    const queueSum = () => round2(queue.reduce((s, b) => s + (Number(b.total) || 0), 0));

    /** Every queue on this device, one per person: [{user_id, name, count, amount, oldest}]. */
    function queues() {
        const out = [];
        try {
            for (let i = 0; i < localStorage.length; i++) {
                const m = String(localStorage.key(i)).match(/^pos_offline_sales_queue_u(\d+)$/);
                const list = m ? load(m[0], []) : [];
                if (!Array.isArray(list) || !list.length) continue;
                out.push({ user_id: Number(m[1]), name: list[0].user_name || '', count: list.length, amount: round2(list.reduce((s, b) => s + (Number(b.total) || 0), 0)), oldest: list.map(b => b.timestamp).sort()[0] || null });
            }
        } catch (e) { /* no storage */ }
        return out;
    }
    function paintOthers() {
        const box = $('#psOthers');
        const list = queues().filter(q => q.user_id !== ME.id);
        box.hidden = !list.length;
        box.textContent = list.map(q => (q.name || 'আরেকজন') + '-এর ' + bn(q.count) + 'টি বিল এই যন্ত্রে জমা আছে। তিনি এখানে লগইন করলে নিজের নামে যাবে।').join(' ');
    }

    let syncing = false;
    async function sync(quiet) {
        if (syncing || !queue.length) { if (!quiet && !queue.length) toast('সিঙ্ক করার মতো বিল নেই।', 'info'); return; }
        if (!navigator.onLine) { if (!quiet) toast('এখনো ইন্টারনেট নেই।', 'warning'); return; }
        syncing = true;
        let sent = 0;
        try {
            for (let round = 0; round < 40 && queue.length; round++) {
                const part = queue.slice(0, 25);
                const data = await api(R.sync, 'POST', { sales: part });
                const refused = data.refused || [];
                const done = new Set((data.done || []).concat(refused.map(r => r.receipt)));
                queue = load(KEYS.queue, queue).filter(s => !done.has(s.receipt_no));   // a bill may have been added meanwhile
                save(KEYS.queue, queue);
                sent += (data.done || []).length;
                applyStock(data.stock);
                applyLive(data, true);
                if (refused.length && window.Swal) {
                    window.Swal.fire({ icon: 'warning', title: bn(refused.length) + 'টি বিল নেওয়া হয়নি', text: refused.map(r => r.receipt + ': ' + r.why).join('। ') + '। অ্যাডমিনকে বিলের খবর পাঠানো হয়েছে।' });
                }
                if (!done.size) break;
            }
            if (sent) toast(bn(sent) + 'টি জমা বিল সার্ভারে গেছে।' + (queue.length ? ' ' + bn(queue.length) + 'টি বাকি।' : ''), queue.length ? 'warning' : 'success');
            else if (!quiet && queue.length) toast('বিল যায়নি, পরে আবার চেষ্টা হবে।', 'warning');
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
        if (data.register !== undefined) paintRegister(data.register);
        if (typeof data.rows === 'string') {
            if (look.day === cfg.day && !look.q && look.take === 60) paintBills(data, flashFirst);
            else loadBills();   // another day, a search or a longer list stays as it was chosen
        }
        if (typeof data.people === 'string') {
            $('#psPeople').innerHTML = data.people;
            $('#psPeople').hidden = !data.people.trim();
        }
    }

    function paintToday(t) {
        const words = { sales: tk(t.sales), bills: bn(t.bills), copies: bn(t.copies), online: tk(t.online), voided: bn(t.voided), here: bn(t.here || 0), drawer: t.drawer === null ? '—' : tk(t.drawer) };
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

    /** The list of bills: which day ('' = every day), what is looked for and how many are shown. */
    const look = { day: cfg.day, q: '', take: 60 };
    function paintBills(data, flashFirst) {
        const body = $('#psSalesRows');
        body.innerHTML = data.rows;
        if (flashFirst) body.querySelector('tr.ps-sale')?.classList.add('is-new');
        const left = Math.max(0, (data.rows_total || 0) - (data.rows_shown || 0));
        $('#psMore').hidden = !left;
        fills('bills-left', bn(left));
        fills('bills-title', look.q ? 'খুঁজে পাওয়া বিল (' + bn(data.rows_total) + ')' : look.day === cfg.day ? 'আজকের বিল' : look.day ? look.day.split('-').reverse().map(n => bn(Number(n)).replace(/,/g, '')).join('/') + ' তারিখের বিল' : 'সব দিনের বিল');
    }
    let billSeq = 0;
    async function loadBills() {
        const seq = ++billSeq;
        try {
            const data = await api(R.bills + '?' + new URLSearchParams({ day: look.day, q: look.q, take: look.take }));
            if (seq === billSeq) paintBills(data, false);
        } catch (e) { if (navigator.onLine) toast(e.message, 'warning'); }
    }
    let billTimer = null;
    function findBills() {
        const q = $('#psSalesSearch').value.trim();
        if (!navigator.onLine) {   // only what is on the page
            $$('#psSalesRows tr.ps-sale').forEach(tr => { tr.hidden = q !== '' && !(tr.dataset.search || '').includes(q.toLowerCase()); });
            return;
        }
        clearTimeout(billTimer);
        billTimer = setTimeout(() => { Object.assign(look, { q, take: 60 }); loadBills(); }, 350);
    }
    async function poll() {
        // a seller being chosen in the list must not be drawn over
        if (document.hidden || !navigator.onLine || document.activeElement?.matches('[data-sale-seller]')) return;
        const list = queues().map(({ user_id, count, amount, oldest }) => ({ user_id, count, amount, oldest }));
        try { applyLive(await api(R.beat, 'POST', { device, queues: list }), false); }
        catch (e) { try { applyLive(await api(R.today), false); } catch (x) { /* next time */ } }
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
            title: SELF ? 'বিল ' + no + ' বাতিলের আবেদন' : 'বিল ' + no + ' বাতিল করবেন?',
            text: SELF ? 'অ্যাডমিন অনুমোদন দিলে বিল বাতিল হবে।' : 'বইগুলো স্টকে ফিরবে, ক্যাশ অংশ ড্রয়ার থেকে বাদ যাবে।',
            inputValidator: v => (SELF && v.trim().length < 3 ? 'কারণ লিখুন' : undefined),
            input: 'text',
            inputPlaceholder: 'কারণ (যেমন গ্রাহক ফেরত দিয়েছেন)',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: SELF ? 'আবেদন পাঠান' : 'বাতিল করুন',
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

    /* ------------------------------------------------------------------ exchange, handing over a pre-order */
    function setExchange(x) {
        exchange = x;
        $('#psExchange').hidden = !x;
        fills('exchange', x ? x.no + ' থেকে ফেরত ' + bn(x.returns.reduce((s, r) => s + r.qty, 0)) + ' কপি, ' + tk(x.credit) : '');
    }
    let exchangeable = null;
    async function openExchange(id) {
        try { exchangeable = await api(R.exchange.replace('__ID__', id)); } catch (e) { toast(e.message, 'warning'); return; }
        const only = exchangeable.lines.length === 1;
        $('#psExchangeLines').innerHTML = exchangeable.lines.map(l => '<label class="ps-back"><span><b>' + esc(l.title) + '</b><small>' + tk(l.each) + ' করে · ' + bn(l.left) + ' কপি</small></span>'
            + '<input type="number" inputmode="numeric" min="0" max="' + l.left + '" value="' + (only ? 1 : 0) + '" data-back="' + l.i + '" aria-label="ফেরত কপি"></label>').join('');
        window.bootstrap?.Modal.getOrCreateInstance($('#psExchangeModal')).show();
    }
    function startExchange(e) {
        e.preventDefault();
        const returns = [];
        let credit = 0;
        for (const box of $$('#psExchangeLines [data-back]')) {
            const line = exchangeable.lines.find(l => l.i === Number(box.dataset.back));
            const qty = parseInt(toAscii(box.value), 10) || 0;
            if (qty < 0 || qty > line.left) { buzz(); toast('সর্বোচ্চ ' + bn(line.left) + ' কপি।', 'warning'); box.focus(); return; }
            if (qty) { returns.push({ i: line.i, qty }); credit = round2(credit + round2(line.each * qty)); }
        }
        if (!returns.length) { buzz(); toast('কোন বই ফেরত নিলেন, কপি লিখুন।', 'warning'); return; }
        setExchange({ id: exchangeable.id, no: exchangeable.receipt_no, returns, credit });
        window.bootstrap?.Modal.getInstance($('#psExchangeModal'))?.hide();
        uid = null;
        drop(KEYS.uid);
        renderTotals();
        setView('books');
        $('#psSearch').focus();
    }
    async function deliver(id, no) {
        const res = window.Swal ? await window.Swal.fire({ title: no, text: 'প্রি-অর্ডারের বই গ্রাহককে দিয়েছেন?', icon: 'question', showCancelButton: true, confirmButtonText: 'হ্যাঁ, দিয়েছি', cancelButtonText: 'না' }) : { isConfirmed: window.confirm('বই দিয়েছেন?') };
        if (!res.isConfirmed) return;
        try {
            const data = await api(R.deliver.replace('__ID__', id), 'POST', {});
            toast(data.message, 'success');
            applyStock(data.stock);
            applyLive(data, false);
        } catch (e) { toast(e.message, 'error'); }
    }

    /* ------------------------------------------------------------------ held bills */
    let held = load(KEYS.held, []);
    const paintHeld = () => { $('#psHeldCount').textContent = bn(held.length); };

    function hold(quiet) {
        if (!cart.length) { if (!quiet) { buzz(); toast('বিল খালি।', 'warning'); } return false; }
        if (exchange && !quiet) { buzz(); toast('আগে বই বদল শেষ করুন।', 'warning'); return false; }
        const t = totals();
        held.push({
            id: Date.now(),
            time: new Date().toLocaleTimeString('bn-BD', { hour: '2-digit', minute: '2-digit' }),
            items: cart.slice(),
            // the word on the list is not the customer's name: only a name really given goes on the receipt
            label: $('#psName').value.trim() || 'রাখা বিল ' + bn(held.reduce((m, h) => Math.max(m, h.n || 0), 0) + 1),
            n: held.reduce((m, h) => Math.max(m, h.n || 0), 0) + 1,
            customerName: $('#psName').value.trim(),
            customerPhone: $('#psPhone').value.trim(),
            note: $('#psNote').value.trim(), expected: $('#psExpected').value, discount: Number($('#psDiscount').value) || 0, mode: discMode,
            total: t.subtotal,
        });
        save(KEYS.held, held);
        paintHeld();
        const name = held[held.length - 1].label;
        cart = [];
        resetPayment();
        changed();
        if (!quiet) { beep(); toast(name + ' রাখা হলো।', 'info'); }
        return true;
    }

    function renderHeld() {
        const box = $('#psHeldList');
        if (!held.length) { box.innerHTML = '<p class="text-center text-muted my-4">কোনো বিল রাখা নেই।</p>'; return; }
        box.innerHTML = '<div class="ps-held">' + held.map(h => '<div class="ps-held__item">'
            + '<div class="ps-held__info"><div class="ps-held__name">' + esc(h.label || h.customerName || 'রাখা বিল') + '</div>'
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
        resetPayment();
        $('#psName').value = /^গ্রাহক [০-৯0-9]+$/.test(h.customerName || '') ? '' : h.customerName || '';
        $('#psPhone').value = h.customerPhone || '';
        $('#psNote').value = h.note || '';
        $('#psExpected').value = h.expected || '';
        if (h.discount) { setDiscMode(h.mode || 'percent'); $('#psDiscount').value = h.discount; $$('#psPresets button').forEach(b => b.classList.toggle('is-active', h.mode !== 'flat' && Number(b.dataset.preset) === h.discount)); }
        changed();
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
        const before = regId;
        regId = reg ? reg.id : null;
        box.dataset.open = reg ? '1' : '0';
        fills('reg-name', reg ? reg.name : 'রেজিস্টার খোলা নেই');
        fills('reg-sub', reg ? 'খুলেছেন ' + (reg.by || '—') + ', ' + (reg.at || '') : 'বিক্রি শুরু করতে রেজিস্টার খুলুন');
        const btn = $('[data-f="reg-btn"]');
        btn.hidden = Boolean(reg) && SELF;
        btn.textContent = reg ? 'আরেকটি' : 'খুলুন';
        const pick = $('#psCounters');
        const others = reg?.others || [];
        pick.hidden = !others.length;
        if (document.activeElement !== pick) pick.innerHTML = others.map(o => '<option value="' + o.id + '"' + (o.id === regId ? ' selected' : '') + '>' + esc(o.name) + '</option>').join('');
        save(KEYS.reg, { reg, day: today() });
        if (!SELF) atStall = Boolean(reg?.stall);
        if (before !== regId) {
            if (started) { if (!SELF) pub = atStall ? 'stall' : load(KEYS.pub, 'own'); refreshCatalog(); keepPage(); }   // another place, another shelf
        }
        renderTotals();
    }
    $('#psCounters').addEventListener('change', async e => {
        try {
            const data = await api(R.use, 'POST', { register_id: Number(e.target.value) });
            e.target.blur();
            applyLive(data, false);
            toast(data.message, 'success');
        } catch (err) { toast(err.message, 'warning'); poll(); }
    });

    /** The worker keeps this page for when it has to open without internet. */
    function keepPage() {
        if (!('serviceWorker' in navigator) || !navigator.onLine) return;
        navigator.serviceWorker.register('/pos-sw.js', { scope: '/admin/pos', updateViaCache: 'none' }).then(reg => {
            const worker = reg.active || reg.waiting || reg.installing;
            const tell = () => worker.postMessage({ keep: true });
            if (!worker) return;
            if (worker.state === 'activated') tell();
            else worker.addEventListener('statechange', () => { if (worker.state === 'activated') tell(); });
        }).catch(() => {});
    }
    let shift = null;
    async function openShift() {
        const body = $('#psShiftBody');
        const form = $('#psCloseForm');
        body.innerHTML = '<div class="ps-loading"><i class="fa-solid fa-spinner fa-spin"></i></div>';
        form.hidden = true;
        window.bootstrap?.Modal.getOrCreateInstance($('#psShiftModal')).show();
        const warn = others => {
            const waiting = (queue.length ? ['আপনার ' + bn(queue.length) + 'টি বিল (' + tk(queueSum()) + ')'] : []).concat(others.map(u => (u.name || 'আরেকজন') + '-এর ' + bn(u.count) + 'টি বিল (' + tk(u.amount) + ')'));
            $('#psUnsentWarn').hidden = !waiting.length;
            $('#psUnsentWarn').textContent = waiting.length ? waiting.join(', ') + ' যন্ত্রে জমা আছে, এই হিসাবে নেই। আগে পাঠিয়ে তারপর বন্ধ করুন।' : '';
        };
        warn([]);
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
            + '<span>' + esc(s.register ? 'খোলা: ' + (s.register.opened || '') + (s.register.by ? ' (' + s.register.by + ')' : '') : '') + ' · ' + esc(s.date) + (s.cashier ? ' · ' + esc(s.cashier) : '') + '</span></div>'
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
        warn(s.unsent || []);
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
        if (queue.length) {
            await sync(true);
            if (!queue.length) { formError(form, 'জমা বিলগুলো এইমাত্র গেছে, হিসাব বদলেছে। আবার দেখে বন্ধ করুন।'); openShift(); return; }
            const sure = window.Swal ? await window.Swal.fire({ icon: 'warning', title: bn(queue.length) + 'টি বিল এখনো যায়নি', text: tk(queueSum()) + ' এই হিসাবে নেই। তবু রেজিস্টার বন্ধ করবেন?', showCancelButton: true, confirmButtonText: 'তবু বন্ধ করুন', cancelButtonText: 'না', confirmButtonColor: '#dc2626' })
                : { isConfirmed: window.confirm(bn(queue.length) + 'টি বিল এখনো যায়নি। তবু বন্ধ করবেন?') };
            if (!sure.isConfirmed) return;
        }
        try {
            const data = await api(R.close, 'POST', { closing_cash: fd.get('closing_cash'), notes: fd.get('notes'), register_id: regId, unsent: queue.length, unsent_amount: queueSum() });
            window.bootstrap?.Modal.getInstance($('#psShiftModal'))?.hide();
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
            applyLive(data, false);   // the cards follow: they show the stock of the place this register sells from
            toast(data.message, 'success');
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
            scanned(code);
        });
    }

    /** A scanned code: from the list on the page, else asked of the server (a book added after the page opened). */
    async function scanned(code) {
            let book = byCode(code);
            if (!book && navigator.onLine) {
                fills('cam-state', code + ' খুঁজছি…');
                try { putBooks(await api(R.search + '?q=' + encodeURIComponent(code))); } catch (e) { /* not found */ }
                book = byCode(code);
            }
            if (!camOn) return;
            if (!book) { buzz(); fills('cam-state', code + ' পাওয়া যায়নি'); return; }
            fills('cam-state', 'স্ক্যান করুন');
            add(book.id);
            camCount++;
            fills('cam-count', bn(camCount));
            const last = $('[data-f="cam-last"]');
            last.textContent = '✓ ' + book.title;
            last.hidden = false;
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
        let qty = Math.max(1, parseInt(toAscii(form.elements.qty.value), 10) || 1);
        if (qty > MAX_QTY) { buzz(); tooMany(); qty = MAX_QTY; }
        if (!title) { buzz(); form.elements.title.focus(); return; }
        const known = typedBook(title);
        if (known) {   // one of our books written by hand is sold like any other, so its stock goes down
            const other = form.elements.price.value !== '' && price > 0 && price !== known.final && settings.edit_price;
            if (!put(known, qty, other ? price : undefined)) return;
            beep();
            changed();
            form.reset();
            form.elements.qty.value = 1;
            form.elements.title.focus();
            return;
        }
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

    const typedBook = title => { const t = fold(title); return t ? Array.from(catalog.values()).find(b => b._t === t) || byCode(t) : null; };
    /** While a name is being written: our books that fit, and the price of the one that matches. */
    $('#psManual').elements.title.addEventListener('input', e => {
        const q = fold(e.target.value);
        const words = q.split(' ').filter(Boolean);
        $('#psTitles').innerHTML = q.length < 2 ? '' : Array.from(catalog.values()).filter(b => words.every(w => b._q.includes(w))).sort(byTitle).slice(0, 12).map(b => '<option value="' + esc(b.title) + '">' + esc(b.author) + ' · ' + tk(b.final) + '</option>').join('');
        const b = typedBook(e.target.value);
        if (b) $('#psManual').elements.price.value = b.final;
    });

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
                alert_discount: Number(form.elements.alert_discount.value) || 0,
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

        const preBtn = t.closest('[data-pre]');
        if (preBtn) { togglePre(preBtn.closest('[data-line]').dataset.line); return; }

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
        const gone = t.closest('[data-drop]');
        if (gone) { held = held.filter(h => String(h.id) !== gone.dataset.drop); save(KEYS.held, held); paintHeld(); renderHeld(); return; }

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
                if (!cart.length && !exchange) break;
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
            case 'exchange': openExchange(action.dataset.id); break;
            case 'exchange-off': setExchange(null); uid = null; drop(KEYS.uid); renderTotals(); break;
            case 'deliver': deliver(action.dataset.id, action.dataset.no); break;
            case 'more-bills': look.take = Math.min(5000, look.take + 200); loadBills(); break;
            case 'all-days': $('#psSalesDay').value = ''; Object.assign(look, { day: '', take: 60 }); loadBills(); break;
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
    $('#psSalesSearch').addEventListener('input', findBills);
    $('#psSalesDay').addEventListener('change', e => { Object.assign(look, { day: e.target.value, take: 60 }); loadBills(); });
    $('#psExchangeForm').addEventListener('submit', startExchange);
    $('#psRegPlace')?.addEventListener('change', e => { const name = e.target.selectedOptions[0]?.dataset.name; if (name) $('#psRegName').value = name; });
    $('#psLines').addEventListener('input', e => {   // said while typing, not after the bill is sent
        if (e.target.matches('[data-qty]') && Number(e.target.value) > MAX_QTY) { buzz(); tooMany(); e.target.value = MAX_QTY; }
    });
    // the copy of this page is thrown away with the session
    document.addEventListener('submit', e => { if (/\/logout$/.test(e.target.action || '') && window.caches) caches.delete('idea-pos-1'); }, true);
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
    window.addEventListener('offline', () => { paintQueue(); renderTotals(); });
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
    // the kept copy of the page may be older than the register that was open last
    const last = load(KEYS.reg, null);
    if (!navigator.onLine && !regId && last?.reg && last.day === today()) paintRegister(last.reg);
    resetPayment();
    setView('books');
    if (SELF && navigator.onLine && $('#psRegister').dataset.open !== '1') window.addEventListener('load', openRegister);   // a seller's first step at the stall
    paintSound();
    paintHeld();
    paintQueue();
    renderLines();
    renderGrid();
    renderTotals();
    refreshCatalog();
    started = true;
    keepPage();
    if (queue.length && navigator.onLine) sync(true).then(poll);
    else poll();
})();

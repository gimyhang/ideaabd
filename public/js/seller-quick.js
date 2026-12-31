/*
 * Selling on a phone. The price list and the bills that could not be sent are kept in this browser (localStorage), under the
 * seller's own number, and sent one by one when there is a connection. The site checks every bill again; each carries its own
 * mark (client_uid), so one bill is never saved twice.
 */
(function () {
    const root = document.getElementById('quick');
    if (!root) return;
    const cfg = JSON.parse(root.dataset.cfg), $ = s => root.querySelector(s);
    const BOOKS = 'idea-seller-books', QUEUE = 'idea-seller-queue-' + cfg.user;
    const bn = v => String(v).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]);
    const taka = n => '৳' + bn((Math.round(n * 100) / 100).toLocaleString('en-IN'));
    const latin = s => String(s).replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d));
    /** One copy after its discount; an offer price that came as a rounded percent is a whole taka again (same rule on the site). */
    const unit = (p, off) => { const n = p * (1 - off / 100), w = Math.round(n); return off > 0 && Math.abs(n - w) <= Math.min(.25, p * .00005 + .0001) ? w : n; };
    const load = (k, d) => { try { return JSON.parse(localStorage.getItem(k)) || d; } catch (e) { return d; } };
    const save = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); return true; } catch (e) { return false; } };
    let books = load(BOOKS, []), cart = [], sending = false;

    const say = (t, bad) => { const n = $('#qSay'); n.textContent = t; n.className = 'alert py-2 ' + (bad ? 'alert-danger' : 'alert-success'); n.hidden = !t; };

    /* ---- finding ---- */
    const plain = s => latin(String(s).normalize('NFC')).toLowerCase().replace(/\s+/g, ' ').trim();   // য় and ড় are written in two ways
    const STEP = 30;
    let limit = STEP, trouble = '';
    function find(q) {
        const words = plain(q).split(' ').filter(Boolean);
        return books.filter(b => { const hay = plain(b.t + ' ' + b.a) + ' ' + b.c.join(' ').toLowerCase(); return words.every(w => hay.includes(w)); });
    }
    const byCode = code => { const c = latin(code).replace(/\W/g, '').toLowerCase(); return c && books.find(b => b.c.some(x => x.replace(/\W/g, '').toLowerCase() === c)); };

    /** The books under the search box: all of them until something is typed. */
    function hits() {
        const q = $('#qSearch').value.trim(), box = $('#qHits'), list = q ? find(q) : books, at = box.scrollTop;
        box.replaceChildren(...list.slice(0, limit).map(b => {
            const key = document.createElement('button'), n = cart.filter(i => i.id === b.i).reduce((s, i) => s + i.qty, 0);
            key.type = 'button'; key.className = 'q-hit' + (n ? ' is-in' : '');
            const l = document.createElement('span'), r = document.createElement('span');
            l.append(Object.assign(document.createElement('b'), { textContent: b.t }), Object.assign(document.createElement('small'), { textContent: b.a }));
            r.className = 'q-price';
            r.append(Object.assign(document.createElement('b'), { textContent: taka(unit(b.p, b.d)) }), Object.assign(document.createElement('small'), { textContent: n ? 'বিলে ' + bn(n) + ' কপি' : 'বিলে নিন' }));
            key.append(l, r);
            key.addEventListener('click', () => { if (q) { $('#qSearch').value = ''; limit = STEP; } add(b); });
            return key;
        }));
        if (list.length > limit) {
            const more = Object.assign(document.createElement('button'), { type: 'button', className: 'q-more', textContent: 'আরও বই দেখুন (' + bn(list.length - limit) + 'টি বাকি)' });
            more.addEventListener('click', () => { limit += STEP; hits(); });
            box.append(more);
        }
        if (q && books.length && !list.length) box.append(Object.assign(document.createElement('p'), { className: 'small text-muted m-2', textContent: 'কোনো বই মেলেনি। বানান বদলে বা লেখকের নাম দিয়ে দেখুন।' }));
        box.hidden = !box.childElementCount;
        box.scrollTop = q ? 0 : at;
        $('#qCount').textContent = trouble || (books.length ? (q ? bn(list.length) + 'টি বই মিলেছে' : 'মোট ' + bn(books.length) + 'টি বই। নামের ওপর চাপলে বিলে উঠবে।') : 'বইয়ের তালিকা নামছে…');
        $('#qCount').classList.toggle('text-danger', !!trouble);
        $('#qAgain').hidden = !trouble;
    }
    /** Today's prices from the site. The list already on the phone stays in use when they cannot be had. */
    async function getBooks() {
        trouble = ''; hits();
        const old = books.length ? ' আগের তালিকা দিয়ে বিক্রি চালানো যাবে।' : '';
        try {
            const r = await fetch(cfg.books, { headers: { Accept: 'application/json' } });
            if (r.redirected || r.status === 401) trouble = 'লগইনের মেয়াদ শেষ। আবার লগইন করুন।' + old;
            else if (r.status === 403) trouble = 'আপনার অ্যাকাউন্টে বইয়ের তালিকা খোলার অনুমতি নেই। অফিসকে জানান।';
            else if (!r.ok) trouble = 'বইয়ের তালিকা আসেনি (' + bn(r.status) + ')।' + old;
            else {
                const list = await r.json();
                if (list.length) { books = list; save(BOOKS, list); } else trouble = 'দাম বসানো কোনো বই এখন চালু নেই। অফিসকে জানান।';
            }
        } catch (e) { trouble = navigator.onLine ? 'বইয়ের তালিকা আসেনি।' + old : (books.length ? '' : 'ইন্টারনেট নেই, তাই বইয়ের তালিকা নামেনি।'); }
        hits();
    }

    /* ---- the bill ---- */
    function add(b) {
        const old = cart.find(i => i.id === b.i);
        old ? old.qty++ : cart.push({ id: b.i, title: b.t, author: b.a, price: b.p, off: b.d, qty: 1 });
        say(''); draw();
    }
    const net = i => Math.round(i.qty * unit(i.price, i.off) * 100) / 100;
    const total = () => {
        const sum = cart.reduce((n, i) => n + net(i), 0), off = Math.min(100, parseFloat(latin($('#qOff').value)) || 0);
        return Math.round((sum - Math.round(sum * off) / 100) * 100) / 100;
    };
    function draw() {
        $('#qCart').replaceChildren(...cart.map((i, n) => {
            const row = document.createElement('div');
            row.className = 'q-row';
            const name = document.createElement('div');
            name.append(Object.assign(document.createElement('b'), { textContent: i.title }), Object.assign(document.createElement('small'), { textContent: taka(i.price) + (i.off ? ' − ' + bn(i.off) + '%' : '') }));
            const key = (t, label, f) => { const k = Object.assign(document.createElement('button'), { type: 'button', textContent: t, className: 'q-key' }); k.setAttribute('aria-label', label); k.addEventListener('click', f); return k; };
            const keys = document.createElement('div');
            keys.className = 'q-keys';
            keys.append(key('−', 'এক কপি কম', () => { --i.qty < 1 && cart.splice(n, 1); draw(); }), Object.assign(document.createElement('b'), { textContent: bn(i.qty) }), key('+', 'এক কপি বেশি', () => { i.qty++; draw(); }));
            row.append(name, keys, Object.assign(document.createElement('b'), { className: 'q-sum', textContent: taka(net(i)) }));
            return row;
        }));
        $('#qEmpty').hidden = cart.length > 0;
        $('#qTotal').textContent = taka(total());
        const paid = $('#qPaid').value.trim(), got = parseFloat(latin(paid));
        const rest = paid === '' ? 0 : total() - (got || 0);
        $('#qRest').textContent = rest > 0.004 ? 'বাকি ' + taka(rest) : (rest < -0.004 ? 'ফেরত ' + taka(-rest) : '');
        $('#qSave').disabled = !cart.length;
        $('#qJump').hidden = !cart.length;
        $('#qJump').textContent = 'বিল দেখুন · ' + bn(cart.reduce((n, i) => n + i.qty, 0)) + ' কপি · ' + taka(total());
        hits();
    }

    /* ---- saving ---- */
    function uid() { return (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)); }
    function bill() {
        const t = total(), typed = $('#qPaid').value.trim(), paid = typed === '' ? t : Math.max(0, parseFloat(latin(typed)) || 0), d = new Date();
        const day = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        return { client_uid: uid(), type: 'invoice', bill_date: day, customer_name: $('#qName').value.trim() || 'নগদ ক্রেতা', customer_phone: latin($('#qPhone').value.trim()) || null,
            items: cart.map(i => ({ book_id: i.id, title: i.title, author: i.author, qty: i.qty, price: i.price, discount_pct: i.off })),
            special_discount_type: 'percent', special_discount_value: Math.min(100, parseFloat(latin($('#qOff').value)) || 0), tax: 0, paid_amount: paid,
            payment_method: $('#qWay').value, payment_status: paid >= t ? 'paid' : (paid > 0 ? 'partial' : 'unpaid'), fair_id: $('#qFair') ? $('#qFair').value || null : null, seller_id: cfg.seller || null, shown_total: t };
    }
    /** ok: saved. wait: no connection, keep it. Otherwise the site's own words about what is wrong. */
    async function send(b) {
        let r;
        try {
            const t = await fetch(cfg.token, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (t.redirected || t.status === 401 || t.status === 403) return { wait: true, login: true };
            if (!t.ok) return { wait: true };
            const key = await t.json();
            if (key.user !== cfg.user) return { wait: true, login: true };
            r = await fetch(cfg.store, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': key.token }, body: JSON.stringify(b) });
        } catch (e) { return { wait: true }; }
        const a = await r.json().catch(() => ({}));
        if (r.ok && a.ok) return { ok: true, answer: a };
        if (r.status === 422) return { error: Object.values(a.errors || {}).flat()[0] || a.message || 'বিলটি নেওয়া যায়নি।' };
        return { wait: true };
    }
    async function flush() {
        if (sending) return;
        sending = true;
        try {
            for (const b of load(QUEUE, []).filter(x => !x.error)) {
                const r = await send(b);
                if (r.wait) { if (r.login) say('জমা বিল পাঠাতে আবার লগইন করুন।', true); break; }
                const now = load(QUEUE, []);
                if (r.ok) say('ফোনে জমা বিল পাঠানো হলো: ' + r.answer.bill_no);
                else say('ফোনে জমা একটি বিল নেওয়া যায়নি। নিচে কারণ দেখুন।', true);
                save(QUEUE, r.ok ? now.filter(x => x.client_uid !== b.client_uid) : now.map(x => x.client_uid === b.client_uid ? { ...x, error: r.error } : x));
            }
        } finally { sending = false; waiting(); }
    }
    function waiting() {
        const q = load(QUEUE, []), box = $('#qWait');
        box.hidden = !q.length;
        $('#qWaitList').replaceChildren(...q.map(b => {
            const row = Object.assign(document.createElement('div'), { className: 'sb-line small' });
            const t = Object.assign(document.createElement('span'), { textContent: b.customer_name + ' · ' + taka(b.shown_total) + ' · ' + bn(b.items.length) + 'টি বই · ' + bn(b.bill_date) });
            if (b.error) {
                t.append(Object.assign(document.createElement('small'), { className: 'd-block text-danger', textContent: b.error }));
                const again = Object.assign(document.createElement('button'), { type: 'button', className: 's3d-btn s3d-btn--sm s3d-btn--blue', textContent: 'খুলে ঠিক করুন' });
                again.addEventListener('click', () => {
                    if (cart.length && !confirm('এখনকার তালিকা বদলে এই বিলটি খুলবে। ঠিক আছে?')) return;
                    cart = b.items.map(i => ({ id: i.book_id, title: i.title, author: i.author, price: i.price, off: i.discount_pct, qty: i.qty }));
                    $('#qName').value = b.customer_name; $('#qPhone').value = b.customer_phone || ''; $('#qOff').value = b.special_discount_value || ''; $('#qPaid').value = b.paid_amount; $('#qWay').value = b.payment_method;
                    save(QUEUE, load(QUEUE, []).filter(x => x.client_uid !== b.client_uid));
                    waiting(); draw(); scrollTo(0, 0);
                });
                row.append(t, again);
            } else row.append(t);
            return row;
        }));
    }

    $('#qSave').addEventListener('click', async () => {
        const b = bill(), key = $('#qSave');
        if (b.payment_status !== 'paid' && !b.customer_phone && b.customer_name === 'নগদ ক্রেতা') { say('বাকি রাখলে ক্রেতার নাম বা ফোন লিখুন।', true); return; }
        key.disabled = true;
        const r = await send(b);
        if (r.error) { say(r.error, true); key.disabled = false; return; }
        if (r.wait) {
            if (!save(QUEUE, load(QUEUE, []).concat(b))) { say('ফোনে জায়গা নেই, বিল রাখা যায়নি। কাগজে লিখে রাখুন।', true); key.disabled = false; return; }
            say(r.login ? 'লগইনের মেয়াদ শেষ। বিলটি ফোনে রাখা হলো, লগইন করলে পাঠানো হবে।' : 'ইন্টারনেট নেই। বিলটি ফোনে রাখা হলো, সংযোগ এলে নিজে চলে যাবে।');
        } else {
            say('বিল ' + r.answer.bill_no + ' হলো, ' + taka(r.answer.total) + (r.answer.change > 0 ? '। ফেরত দিন ' + taka(r.answer.change) : '') + (r.answer.due > 0 ? '। বাকি ' + taka(r.answer.due) : ''));
            const a = Object.assign(document.createElement('a'), { href: r.answer.url, textContent: ' বিল খুলুন', className: 'fw-bold' });
            $('#qSay').append(a);
        }
        cart = [];
        ['#qName', '#qPhone', '#qOff', '#qPaid'].forEach(s => { $(s).value = ''; });
        draw(); waiting(); scrollTo(0, 0);
    });

    $('#qSearch').addEventListener('input', () => { limit = STEP; $('#qHits').scrollTop = 0; hits(); });
    $('#qSearch').addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();   // a scanning machine types the code and presses Enter
        const b = e.target.value.trim() ? byCode(e.target.value) || find(e.target.value)[0] : null;
        if (b) { e.target.value = ''; add(b); }
    });
    $('#qScan').addEventListener('click', () => window.SellerScan(code => { const b = byCode(code); b ? add(b) : say('এই কোডের বই তালিকায় নেই: ' + code, true); }));
    ['#qOff', '#qPaid'].forEach(s => $(s).addEventListener('input', draw));
    const net_ = () => { $('#qNet').hidden = navigator.onLine; if (navigator.onLine) flush(); };
    addEventListener('online', net_); addEventListener('offline', net_);
    setInterval(() => navigator.onLine && load(QUEUE, []).some(b => !b.error) && flush(), 60000);

    $('#qAgain').addEventListener('click', getBooks);
    $('#qJump').addEventListener('click', () => $('#qBill').scrollIntoView({ behavior: 'smooth' }));

    draw(); waiting(); net_();
    // a book chosen on the list page (/seller/books) comes along in the address
    const want = Number(new URLSearchParams(location.search).get('add'));
    getBooks().then(() => {
        const b = want && books.find(x => x.i === want);
        if (!want) return;
        history.replaceState(null, '', location.pathname + (cfg.seller ? '?seller_id=' + cfg.seller : ''));
        b ? add(b) : say('বইটি বিক্রির তালিকায় নেই। দাম বসানো আছে কি না অফিসকে জিজ্ঞেস করুন।', true);
    });
    if ('serviceWorker' in navigator && cfg.keep) navigator.serviceWorker.register('/seller-sw.js', { scope: '/seller/' }).then(() => navigator.serviceWorker.ready).then(r => r.active && r.active.postMessage({ keep: true })).catch(() => {});
})();

/* Books taken from other publishers at a fair stall (admin/pos/fair-receipts): find a book of the shop or write a new one, copies, and what the giver gets. */
(function () {
    'use strict';
    const form = document.getElementById('receiveForm');
    if (!form) return;
    const $ = id => document.getElementById(id);
    const find = $('frFind'), hits = $('frHits'), body = $('frLines'), box = $('frBox'), sum = $('frSum');
    const giver = form.elements.giver_name, percent = form.elements.commission;
    const bn = n => new Intl.NumberFormat('bn-BD', { maximumFractionDigits: 2 }).format(n);
    const num = s => Number(String(s || '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,৳%\s]/g, '')) || 0;
    let n = 0;

    const el = (tag, props, ...kids) => { const e = Object.assign(document.createElement(tag), props || {}); e.append(...kids); return e; };
    const input = (line, key, label, value, more) => {
        const i = el('input', Object.assign({ className: 'form-control', name: 'items[' + line + '][' + key + ']', value: value ?? '' }, more || {}));
        i.setAttribute('aria-label', label);
        return i;
    };
    const cell = (label, cls, ...kids) => { const td = el('td', { className: cls }, ...kids); if (label) td.dataset.label = label; return td; };

    /** b: {id, title, author, publisher, price, qty}; without an id the title is new to the shop. */
    function add(b, focus) {
        const same = b.id && body.querySelector('tr[data-id="' + Number(b.id) + '"]');
        if (same) { same.querySelector('[data-qty]').focus(); return; }
        const k = n++, tr = el('tr');
        let name;
        if (b.id) {
            tr.dataset.id = b.id;
            name = cell('', '', el('b', { textContent: b.title }), el('small', { textContent: [b.author, b.publisher].filter(Boolean).join(' · ') }),
                ...['id:book_id', 'title:title', 'author:author', 'publisher:publisher'].map(p => { const [from, to] = p.split(':'); return input(k, to, to, b[from], { type: 'hidden' }); }));
        } else {
            name = cell('', '', el('div', { className: 'fr-new' }, input(k, 'title', 'বইয়ের নাম', b.title, { required: true, maxLength: 255, placeholder: 'বইয়ের নাম' }), input(k, 'author', 'লেখক', b.author, { maxLength: 150, placeholder: 'লেখক' }),
                input(k, 'publisher', 'প্রকাশনী', b.publisher, { maxLength: 150, placeholder: 'প্রকাশনী' })));
            name.querySelector('[name$="[publisher]"]').setAttribute('list', 'frPubs');
        }
        const priced = b.id && num(b.price) > 0;
        const price = input(k, 'price', 'দাম', priced ? b.price : (b.price || ''), priced ? { type: 'hidden' } : { inputMode: 'decimal', maxLength: 10, required: true });
        price.dataset.price = '';
        const qty = input(k, 'quantity', 'কপি', b.qty ?? b.quantity, { inputMode: 'numeric', maxLength: 6, required: true });
        qty.dataset.qty = '';
        const x = el('button', { type: 'button', className: 'fr-x', textContent: '×' });
        x.setAttribute('aria-label', 'বাদ দিন');
        x.addEventListener('click', () => { tr.remove(); total(); });
        tr.append(name, cell('দাম ৳', 'fs-n', ...(priced ? [bn(num(b.price)), price] : [price])), cell('কপি', 'fs-n fs-fair', qty), cell('', '', x));
        body.append(tr);
        total();
        if (focus) (b.id || b.title ? qty : name.querySelector('input')).focus();
    }

    function total() {
        const rows = [...body.children], cut = Math.min(100, num(percent.value));
        let copies = 0, gross = 0;
        rows.forEach(tr => { const q = num(tr.querySelector('[data-qty]').value); copies += q; gross += q * num(tr.querySelector('[data-price]').value); });
        box.hidden = !rows.length;
        sum.replaceChildren();
        if (rows.length) {
            [['বই', bn(rows.length) + 'টি'], ['কপি', bn(copies)], ['মোট দাম', '৳' + bn(gross)], ['সব বিক্রি হলে তাঁর পাওনা', '৳' + bn(Math.round(gross * (100 - cut)) / 100)]].forEach(([a, b]) => sum.append(el('span', {}, a + ' ', el('b', { textContent: b }))));
        }
    }

    /* the search box */
    let wait, seq = 0;
    const close = () => { hits.hidden = true; hits.replaceChildren(); };
    const fresh = () => { add({ title: find.value.trim(), publisher: giver.value.trim() }, true); find.value = ''; close(); };
    async function look() {
        const q = find.value.trim(), me = ++seq;
        if (q.length < 2) { close(); return; }
        try {
            const res = await fetch(form.dataset.books + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error();
            const books = (await res.json()).books;
            if (me !== seq) return;
            hits.replaceChildren(...books.map(b => {
                const go = el('button', { type: 'button' }, el('span', {}, el('b', { textContent: b.title }), el('small', { textContent: [b.author, b.publisher].filter(Boolean).join(' · ') })), el('span', { textContent: '৳' + bn(b.price) }));
                go.addEventListener('click', () => { add(b, true); find.value = ''; close(); });
                return el('li', {}, go);
            }));
            const other = el('button', { type: 'button' }, el('b', { textContent: '“' + q + '” নতুন বই হিসেবে যোগ' }));
            other.addEventListener('click', fresh);
            hits.append(el('li', {}, other));
            hits.hidden = false;
        } catch (e) { if (me === seq) { hits.replaceChildren(el('li', { className: 'p-2', textContent: 'খোঁজা গেল না। ইন্টারনেট দেখে আবার লিখুন।' })); hits.hidden = false; } }
    }
    find.addEventListener('input', () => { clearTimeout(wait); wait = setTimeout(look, 250); });
    find.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); hits.querySelector('button')?.click(); }
        if (e.key === 'Escape') close();
        if (e.key === 'ArrowDown') { e.preventDefault(); hits.querySelector('button')?.focus(); }
    });
    hits.addEventListener('keydown', e => {
        if (e.key === 'Escape') { close(); find.focus(); }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
        e.preventDefault();
        const all = [...hits.querySelectorAll('button')], to = all[all.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1)];
        (to || find).focus();
    });
    document.addEventListener('click', e => { if (!e.target.closest('.fr-find')) close(); });
    $('frNew').addEventListener('click', fresh);

    form.addEventListener('input', total);
    // Enter in a line goes to the search box for the next book instead of sending the form
    body.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); find.focus(); } });
    form.addEventListener('submit', e => {
        if (!body.children.length) { e.preventDefault(); find.focus(); return; }
        $('frSave').disabled = true;
    });
    window.addEventListener('pageshow', () => { $('frSave').disabled = false; });

    try { JSON.parse(form.dataset.lines || '[]').forEach(l => add({ id: l.book_id, title: l.title, author: l.author, publisher: l.publisher, price: l.price, qty: l.quantity })); } catch (e) { /* an empty list */ }
    total();
})();

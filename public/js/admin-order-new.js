/** New order by hand (admin/orders/create.blade.php): pick items, see the total the shop will charge. */
(function () {
    'use strict';
    const form = document.getElementById('newOrderForm');
    if (!form) return;
    const f = form.elements, list = document.getElementById('noFound'), body = document.getElementById('noLines');
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const taka = n => '৳' + Math.round(Number(n) || 0).toLocaleString('bn-BD');
    let lines = [];
    try { lines = JSON.parse(f.items.value || '[]'); } catch (e) { /* empty */ }

    let turn = 0, sum = 0;
    const stop = why => { const p = document.getElementById('noStop'); p.textContent = why || ''; p.hidden = !why; };
    function total() {
        const mine = ++turn;
        const goods = lines.reduce((n, l) => n + l.price * l.quantity, 0);
        const show = (discount, ship) => {
            const s = f.shipping_cost.value !== '' ? Number(f.shipping_cost.value) : ship;
            sum = Math.max(0, goods - discount - (Number(f.extra_discount.value) || 0)) + s;
            document.getElementById('noTotal').textContent = taka(sum);
        };
        if (!lines.length) { show(0, 0); return; }
        fetch('/cart/quote', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ items: lines, area: f.district.value, coupon_code: f.coupon_code.value || null, phone: f.customer_phone.value || null }),
        }).then(r => { if (!r.ok) throw new Error(); return r.json(); }).then(a => {
            if (mine !== turn) return;
            show((a.offer || 0) + (a.coupon && a.coupon.ok ? a.coupon.discount : 0), a.shipping || 0);
            stop([...(a.problems || []).filter(p => !p.login).map(p => p.message), a.coupon && !a.coupon.ok ? a.coupon.message : ''].filter(Boolean).join(' '));
        }).catch(() => { if (mine === turn) { show(0, 0); stop('ডেলিভারি খরচ ও ছাড় হিসাব করা যায়নি। এখানে শুধু পণ্যের দাম দেখাচ্ছে।'); } });
    }
    function draw() {
        f.items.value = JSON.stringify(lines);
        body.innerHTML = lines.map((l, i) => `<tr><td>${esc(l.title)}${l.left > 0 ? ` <small class="op-sub">${l.left.toLocaleString('bn-BD')}টি আছে</small>` : ''}</td><td>${taka(l.price)}</td>
            <td><input type="number" min="1" max="${l.left > 0 ? Math.min(99, l.left) : 99}" value="${l.quantity}" data-i="${i}" class="form-control form-control-sm" style="width:76px" aria-label="সংখ্যা"></td>
            <td class="text-end">${taka(l.price * l.quantity)}</td><td><button type="button" class="btn btn-sm btn-danger" data-drop="${i}">বাদ</button></td></tr>`).join('')
            || '<tr><td colspan="5" class="text-center op-sub py-4">এখনো কোনো পণ্য নেই। ওপরে খুঁজে যোগ করুন।</td></tr>';
        total();
    }
    let timer;
    document.getElementById('noSearch').addEventListener('input', e => {
        clearTimeout(timer);
        const q = e.target.value.trim();
        if (q.length < 2) { list.innerHTML = ''; return; }
        timer = setTimeout(() => fetch(form.dataset.itemsUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(r => r.json()).then(d => {
                list.innerHTML = d.items.map(i => `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between gap-2" ${i.left === 0 ? 'disabled' : ''} data-item="${esc(JSON.stringify(i))}">
                    <span>${esc(i.title)} <small class="text-muted">${esc(i.label)}</small></span><span class="text-nowrap">${taka(i.price)} · ${i.left === null ? 'প্রি-অর্ডার' : i.left === 0 ? 'স্টক নেই' : i.left.toLocaleString('bn-BD') + 'টি আছে'}</span></button>`).join('')
                    || '<div class="list-group-item text-muted">কিছু পাওয়া যায়নি</div>';
            }).catch(() => { list.innerHTML = '<div class="list-group-item text-danger">খোঁজা যায়নি। ইন্টারনেট দেখে আবার লিখুন।</div>'; }), 250);
    });
    list.addEventListener('click', e => {
        const b = e.target.closest('[data-item]');
        if (!b) return;
        const i = JSON.parse(b.dataset.item);
        const have = lines.find(l => l.id === i.id && l.type === i.type);
        if (have) have.quantity = Math.min(i.left > 0 ? i.left : 99, 99, have.quantity + 1); else lines.push({ id: i.id, type: i.type, title: i.title, price: i.price, quantity: 1, left: i.left });
        list.innerHTML = ''; document.getElementById('noSearch').value = '';
        draw();
    });
    body.addEventListener('change', e => { if (e.target.dataset.i) { const l = lines[+e.target.dataset.i]; l.quantity = Math.min(l.left > 0 ? l.left : 99, 99, Math.max(1, parseInt(e.target.value, 10) || 1)); draw(); } });
    body.addEventListener('click', e => { const b = e.target.closest('[data-drop]'); if (b) { lines.splice(+b.dataset.drop, 1); draw(); } });
    ['district', 'shipping_cost', 'coupon_code', 'extra_discount'].forEach(n => f[n].addEventListener('change', total));
    document.getElementById('noFull').addEventListener('click', () => { f.paid_amount.value = sum || ''; });
    document.getElementById('noSearch').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); list.querySelector('[data-item]:not([disabled])')?.click(); } });
    form.addEventListener('submit', e => {
        if (!lines.length) { e.preventDefault(); stop('অন্তত একটি পণ্য যোগ করুন।'); document.getElementById('noSearch').focus(); return; }
        document.getElementById('noGo').disabled = true;
    });
    window.addEventListener('pageshow', () => { document.getElementById('noGo').disabled = false; });
    draw();
})();

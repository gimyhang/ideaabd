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

    let turn = 0;
    function total() {
        const mine = ++turn;
        const goods = lines.reduce((n, l) => n + l.price * l.quantity, 0);
        const show = (discount, ship) => {
            const s = f.shipping_cost.value !== '' ? Number(f.shipping_cost.value) : ship;
            document.getElementById('noTotal').textContent = taka(Math.max(0, goods - discount - (Number(f.extra_discount.value) || 0)) + s);
        };
        if (!lines.length) { show(0, 0); return; }
        fetch('/cart/quote', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ items: lines, area: f.district.value, coupon_code: f.coupon_code.value || null, phone: f.customer_phone.value || null }),
        }).then(r => r.json()).then(a => { if (mine === turn) show((a.offer || 0) + (a.coupon && a.coupon.ok ? a.coupon.discount : 0), a.shipping || 0); }).catch(() => {});
    }
    function draw() {
        f.items.value = JSON.stringify(lines);
        body.innerHTML = lines.map((l, i) => `<tr><td>${esc(l.title)}</td><td>${taka(l.price)}</td>
            <td><input type="number" min="1" max="99" value="${l.quantity}" data-i="${i}" class="form-control form-control-sm" style="width:76px" aria-label="সংখ্যা"></td>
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
            }).catch(() => {}), 250);
    });
    list.addEventListener('click', e => {
        const b = e.target.closest('[data-item]');
        if (!b) return;
        const i = JSON.parse(b.dataset.item);
        const have = lines.find(l => l.id === i.id && l.type === i.type);
        if (have) have.quantity++; else lines.push({ id: i.id, type: i.type, title: i.title, price: i.price, quantity: 1 });
        list.innerHTML = ''; document.getElementById('noSearch').value = '';
        draw();
    });
    body.addEventListener('change', e => { if (e.target.dataset.i) { lines[+e.target.dataset.i].quantity = Math.min(99, Math.max(1, parseInt(e.target.value, 10) || 1)); draw(); } });
    body.addEventListener('click', e => { const b = e.target.closest('[data-drop]'); if (b) { lines.splice(+b.dataset.drop, 1); draw(); } });
    ['district', 'shipping_cost', 'coupon_code', 'extra_discount'].forEach(n => f[n].addEventListener('change', total));
    draw();
})();

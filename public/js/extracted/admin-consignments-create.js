(function () {
    const $ = id => document.getElementById(id);
    const rows = $('cgRows'), find = $('cgFind'), found = $('cgFound');
    let n = 0, timer = null;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function total() {
        let q = 0, v = 0;
        rows.querySelectorAll('tr').forEach(tr => {
            const qty = Number(tr.querySelector('[data-q]').value) || 0, price = Number(tr.querySelector('[data-p]').value) || 0;
            q += qty; v += qty * price;
        });
        $('cgSumQty').textContent = q ? q.toLocaleString('en-IN') + ' কপি' : '';
        $('cgSumValue').textContent = v ? '৳' + Math.round(v).toLocaleString('en-IN') : '';
        $('cgEmpty').textContent = rows.children.length ? rows.children.length + 'টি বই' : 'এখনও কোনো বই যোগ হয়নি';
    }
    function addRow(b) {
        const same = b.id ? rows.querySelector('[data-book="' + b.id + '"]') : null;
        if (same) { const q = same.querySelector('[data-q]'); q.value = Number(q.value) + 1; total(); return; }
        const i = n++;
        const tr = document.createElement('tr');
        if (b.id) tr.dataset.book = b.id;
        tr.innerHTML = '<td><input type="hidden" name="items[' + i + '][book_id]" value="' + (b.id || '') + '">'
            + '<input type="hidden" name="items[' + i + '][title]" value="' + esc(b.title) + '">'
            + '<div class="fw-semibold">' + esc(b.title) + '</div><div class="cg-sub">' + esc(b.author || '') + (b.id ? ' · স্টক ' + b.stock : '') + '</div></td>'
            + '<td><input type="number" class="form-control form-control-sm text-end" name="items[' + i + '][unit_price]" data-p min="0" step="0.01" value="' + (b.price || 0) + '" required></td>'
            + '<td><input type="number" class="form-control form-control-sm cg-qty ms-auto" name="items[' + i + '][qty]" data-q min="1" step="1" value="1" required></td>'
            + '<td class="text-end"><button type="button" class="btn btn-link text-danger p-0" data-del aria-label="সরান">&times;</button></td>';
        rows.appendChild(tr);
        total();
        tr.querySelector('[data-q]').select();
    }
    rows.addEventListener('input', total);
    rows.addEventListener('click', e => { if (e.target.closest('[data-del]')) { e.target.closest('tr').remove(); total(); } });

    find.addEventListener('input', () => {
        clearTimeout(timer);
        const q = find.value.trim();
        if (q.length < 2) { found.hidden = true; return; }
        timer = setTimeout(async () => {
            const res = await fetch(find.dataset.url + '?' + new URLSearchParams({ q }), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const books = (await res.json()).books || [];
            found.innerHTML = books.map((b, k) => '<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between" data-k="' + k + '"><span>' + esc(b.title) + ' <small class="text-muted">' + esc(b.author || '') + '</small></span><small class="text-muted">৳' + Math.round(b.price) + ' · স্টক ' + b.stock + '</small></button>').join('')
                || '<div class="list-group-item text-muted small">পাওয়া যায়নি — Enter চাপলে এই নামেই যোগ হবে</div>';
            found._books = books;
            found.hidden = false;
        }, 250);
    });
    found.addEventListener('click', e => {
        const b = e.target.closest('[data-k]');
        if (!b) return;
        addRow(found._books[b.dataset.k]);
        find.value = ''; found.hidden = true; find.focus();
    });
    find.addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const first = found._books && found._books[0];
        if (first && !found.hidden) addRow(first); else if (find.value.trim()) addRow({ title: find.value.trim(), price: 0 });
        find.value = ''; found.hidden = true;
    });

    // a known shop fills its phone, address and usual commission
    $('cgParty').addEventListener('change', e => {
        const o = Array.from(document.querySelectorAll('#cgParties option')).find(x => x.value === e.target.value);
        if (!o) return;
        if (!$('cgPhone').value) $('cgPhone').value = o.dataset.phone || '';
        if (!$('cgAddress').value) $('cgAddress').value = o.dataset.address || '';
        $('cgCommission').value = o.dataset.commission || $('cgCommission').value;
    });
    $('cgForm').addEventListener('submit', e => { if (!rows.children.length) { e.preventDefault(); find.focus(); find.placeholder = 'অন্তত একটি বই যোগ করুন'; } });
})();
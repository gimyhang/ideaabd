@extends('layouts.admin')

@section('title', 'নতুন কনসাইনমেন্ট')
@section('heading', 'নতুন কনসাইনমেন্ট')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.consignments.index') }}">কনসাইনমেন্ট</a></li>
    <li class="breadcrumb-item active" aria-current="page">নতুন</li>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2" style="max-width: 980px;">
    @if($errors->any())
        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.consignments.store') }}" id="cgForm">
        @csrf
        <div class="cg-card p-3 p-md-4 mb-3">
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small text-muted mb-1" for="cgParty">দোকান / প্রতিষ্ঠান</label>
                    <input name="party_name" id="cgParty" class="form-control" list="cgParties" value="{{ old('party_name') }}" required autocomplete="off">
                    <datalist id="cgParties">
                        @foreach($parties as $p)
                            <option value="{{ $p->party_name }}" data-phone="{{ $p->party_phone }}" data-address="{{ $p->party_address }}" data-commission="{{ $p->commission_percent }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted mb-1" for="cgPhone">ফোন</label>
                    <input name="party_phone" id="cgPhone" class="form-control" value="{{ old('party_phone') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1" for="cgDate">তারিখ</label>
                    <input type="date" name="sent_date" id="cgDate" class="form-control" value="{{ old('sent_date', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1" for="cgCommission">কমিশন %</label>
                    <input type="number" name="commission_percent" id="cgCommission" class="form-control text-end" min="0" max="90" step="0.5" value="{{ old('commission_percent', 25) }}" required>
                </div>
                <div class="col-12">
                    <input name="party_address" id="cgAddress" class="form-control" placeholder="ঠিকানা (ঐচ্ছিক)" value="{{ old('party_address') }}">
                </div>
            </div>
        </div>

        <div class="cg-card p-3 p-md-4 mb-3">
            <div class="position-relative mb-3">
                <input type="search" id="cgFind" class="form-control" placeholder="বই খুঁজে যোগ করুন — নাম, লেখক বা ISBN" autocomplete="off" data-url="{{ route('admin.books.scan.lookup') }}">
                <div id="cgFound" class="list-group position-absolute w-100 shadow-sm" style="z-index: 10;" hidden></div>
            </div>
            <table class="table cg-table">
                <thead><tr><th>বই</th><th class="text-end" style="width: 130px;">মুদ্রিত মূল্য</th><th class="text-end" style="width: 110px;">কপি</th><th style="width: 40px;"></th></tr></thead>
                <tbody id="cgRows"></tbody>
                <tfoot><tr><td class="text-muted small" id="cgEmpty">এখনও কোনো বই যোগ হয়নি</td><td class="cg-num fw-bold" id="cgSumValue"></td><td class="cg-num fw-bold" id="cgSumQty"></td><td></td></tr></tfoot>
            </table>
            <textarea name="note" class="form-control mt-2" rows="2" placeholder="নোট (ঐচ্ছিক)">{{ old('note') }}</textarea>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('admin.consignments.index') }}" class="btn btn-light border">বাতিল</a>
            <button type="submit" class="btn btn-dark px-4 fw-semibold">পাঠান (স্টক থেকে কমবে)</button>
        </div>
    </form>
</div>

<script>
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
</script>
@endsection

{{-- Wholesale / library / agent price: one pick sets the discount on every book line (PriceTier) --}}
@php $tiers = \App\Models\PriceTier::forForms(); $tierNow = old('price_tier_id', $invoice->price_tier_id ?? null); @endphp
@if($tiers->isNotEmpty())
    <div class="col-12">
        <div class="input-group input-group-sm">
            <span class="input-group-text bg-white text-muted fw-bold" style="width: 105px; font-size: 11px;">দামের স্তর:</span>
            <select name="price_tier_id" id="priceTier" class="form-select" style="height: 34px;" aria-label="দামের স্তর">
                <option value="" data-pct="">খুচরা / নিজে দাম দেব</option>
                @foreach($tiers as $t)
                    <option value="{{ $t->id }}" data-pct="{{ $t->discount_percent }}" data-min="{{ $t->min_qty }}" @selected((string) $tierNow === (string) $t->id)>
                        {{ $t->name }} — {{ rtrim(rtrim(number_format($t->discount_percent, 2), '0'), '.') }}% ছাড়{{ $t->min_qty ? ' (' . $t->min_qty . '+ কপি)' : '' }}
                    </option>
                @endforeach
            </select>
            <a class="input-group-text bg-white text-decoration-none" href="{{ route('admin.price-tiers.index') }}" target="_blank" rel="noopener" title="স্তর ঠিক করুন" aria-label="স্তর ঠিক করুন"><i class="fas fa-sliders"></i></a>
        </div>
        <div class="small mt-1" id="priceTierNote" hidden></div>
    </div>
    <script>
    document.addEventListener("DOMContentLoaded", function () {
        var sel = document.getElementById('priceTier');
        var note = document.getElementById('priceTierNote');
        var body = document.getElementById('itemsBody');
        if (!sel || !body) return;

        function isBookRow(row) {
            var type = row.querySelector('.item-type-select');
            return !type || /^book/i.test(type.value || '') || (row.querySelector('.item-book-id') || {}).value;
        }
        function pct() { var o = sel.options[sel.selectedIndex]; return o && o.dataset.pct !== '' ? parseFloat(o.dataset.pct) : null; }
        function copies() {
            var n = 0;
            body.querySelectorAll('.item-row').forEach(function (r) { if (isBookRow(r)) n += parseFloat((r.querySelector('.item-qty') || {}).value) || 0; });
            return n;
        }
        function hint() {
            var o = sel.options[sel.selectedIndex], min = o ? parseInt(o.dataset.min || '0', 10) : 0, n = copies();
            if (pct() !== null && min > 0 && n < min) {
                note.hidden = false; note.className = 'small mt-1 text-warning-emphasis';
                note.textContent = 'এই স্তরের জন্য কমপক্ষে ' + min + ' কপি লাগে; বিলে আছে ' + n + ' কপি।';
            } else { note.hidden = true; }
        }
        function applyRow(row, force) {
            var p = pct();
            if (p === null || !isBookRow(row)) return;
            var reg = row.querySelector('.item-regular-price'), disc = row.querySelector('.item-discount-percent');
            if (!reg || !disc || !(parseFloat(reg.value) > 0)) return;
            if (!force && row.dataset.tierDone === sel.value) return;
            row.dataset.tierDone = sel.value;
            disc.value = p > 0 ? p : '';
            var i = row.getAttribute('data-row');
            if (typeof window.calcRow === 'function') window.calcRow(i, 'discount_percent');
        }
        function applyAll(force) {
            body.querySelectorAll('.item-row').forEach(function (r) { applyRow(r, force); });
            if (typeof window.calcTotals === 'function') window.calcTotals();
            hint();
        }
        sel.addEventListener('change', function () {
            if (pct() === null) { hint(); return; }
            applyAll(true);
        });
        // a book added after the pick gets the tier price once its printed price is filled in
        new MutationObserver(function () { setTimeout(function () { if (pct() !== null) applyAll(false); else hint(); }, 60); })
            .observe(body, { childList: true, subtree: true, attributes: true, attributeFilter: ['value'] });
        body.addEventListener('input', function (e) {
            if (e.target.classList.contains('item-qty')) hint();
            // a printed price typed into a fresh line takes the tier too
            if (e.target.classList.contains('item-regular-price') && pct() !== null) { var row = e.target.closest('.item-row'); if (row && !row.dataset.tierDone) applyRow(row, false); }
        });
        // editing an old bill: mark its rows as already priced so nothing changes until the pick changes
        body.querySelectorAll('.item-row').forEach(function (r) { r.dataset.tierDone = sel.value; });
        hint();
    });
    </script>
@endif

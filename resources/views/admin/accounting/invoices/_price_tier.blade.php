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
    <script src="{{ asset('js/extracted/admin-accounting-invoices-_price_tier.js') }}"></script>
@endif

@php [$stKey, $stLabel, $stTone] = $prod->state(); @endphp
<tr data-pr-item="{{ $prod->id }}" class="{{ $prod->is_active ? '' : 'is-hidden' }}">
    <td class="ps-3"><input type="checkbox" data-pr-id="{{ $prod->id }}" aria-label="{{ $prod->title }} বাছুন"></td>
    <td>
        <div class="d-flex align-items-center gap-2">
            <img src="{{ $prod->image_url }}" alt="" width="46" height="46" loading="lazy" class="pr-thumb" onerror="this.onerror=null;this.src='{{ asset('assets/images/placeholder-product.svg') }}'">
            <div class="min-w-0">
                <a href="{{ route('admin.products.edit', $prod->id) }}" class="pr-t-title" title="{{ $prod->title }}">{{ $prod->title }}</a>
                <div class="pr-t-sub">{{ implode(' · ', array_filter([$prod->pack_label, $prod->brand, $prod->sku, $prod->is_featured ? 'বিশেষ' : null, $prod->is_draft ? 'খসড়া' : null])) }}</div>
            </div>
        </div>
    </td>
    <td class="text-muted">{{ $prod->category?->name ?? 'নেই' }}</td>
    <td class="text-end">
        @if($trash)<strong>{{ \App\Support\Bn::tk($prod->final_price) }}</strong>
        @else<button type="button" class="pr-edit" data-quick="price" data-value="{{ (float) $prod->price }}" title="চেপে মূল দাম বদলান"><strong>{{ \App\Support\Bn::tk($prod->final_price) }}</strong></button>@endif
        @if($prod->discount_percent)<div class="pr-t-sub"><s>{{ \App\Support\Bn::tk($prod->price) }}</s> @bn($prod->discount_percent)% ছাড়</div>@endif
    </td>
    <td class="text-center">
        @if($trash)<span class="pr-pill pr-pill--{{ $stTone }}">{{ $stLabel }}</span>
        @else<button type="button" class="pr-pill pr-pill--{{ $stTone }} pr-pill--btn pr-edit" data-quick="stock" data-value="{{ (int) $prod->stock }}" title="চেপে স্টক বদলান">{{ $stLabel }} · @bn($prod->stock)টি</button>@endif
    </td>
    <td class="text-nowrap {{ $prod->isExpired() ? 'is-bad' : ($prod->expiresSoon() ? 'is-warn' : 'text-muted') }}">{{ $prod->expires_on ? \App\Support\Bn::date($prod->expires_on) : '—' }}</td>
    <td class="text-center text-muted">@bn($prod->sales_count ?? 0)</td>
    <td class="text-center">
        @if($trash)<span class="pr-pill pr-pill--muted">ট্র্যাশে</span>
        @else<button type="button" class="pr-switch {{ $prod->is_active ? 'is-on' : '' }}" data-quick-toggle role="switch" aria-checked="{{ $prod->is_active ? 'true' : 'false' }}" aria-label="{{ $prod->title }} দোকানে দেখাবে"><i></i></button>@endif
    </td>
    <td class="text-end pe-3">
        <div class="d-inline-flex gap-1">
            @if($trash)
                @include('admin.products._trash')
            @else
                <a href="{{ route('admin.products.edit', $prod->id) }}" class="btn btn-primary pr-act">সম্পাদনা</a>
                @include('admin.products._more')
            @endif
        </div>
    </td>
</tr>

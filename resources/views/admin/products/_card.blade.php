@php
    [$stKey, $stLabel, $stTone] = $prod->state();
    $bits = array_filter([$prod->pack_label ?: $prod->variant_label, $prod->unit_price_label]);
@endphp
<article class="pr-card {{ $prod->is_active ? '' : 'is-hidden' }}" data-pr-item="{{ $prod->id }}">
    <label class="pr-tick"><input type="checkbox" data-pr-id="{{ $prod->id }}" aria-label="{{ $prod->title }} বাছুন"></label>
    <a href="{{ route('admin.products.edit', $prod->id) }}" class="pr-card__media" tabindex="-1" aria-hidden="true">
        <img src="{{ $prod->image_url }}" alt="" width="240" height="240" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='{{ asset('assets/images/placeholder-product.svg') }}'">
        @if($prod->discount_percent)<span class="pr-off">@bn($prod->discount_percent)% ছাড়</span>@endif
        <span class="pr-flags">
            @if($prod->is_draft)<span class="pr-flag">খসড়া</span>@elseif(! $prod->is_active)<span class="pr-flag">লুকানো</span>@endif
            @if($prod->is_featured)<span class="pr-flag pr-flag--star">বিশেষ</span>@endif
        </span>
    </a>
    <div class="pr-card__body">
        <div class="pr-card__meta">{{ implode(' · ', array_filter([$prod->category?->name ?? 'ক্যাটাগরি নেই', $prod->brand])) }}</div>
        <a href="{{ route('admin.products.edit', $prod->id) }}" class="pr-card__title" title="{{ $prod->title }}">{{ $prod->title }}</a>
        @if($bits)<div class="pr-t-sub">{{ implode(' · ', $bits) }}</div>@endif
        <div class="pr-card__price">
            @if($trash)<strong>{{ \App\Support\Bn::tk($prod->final_price) }}</strong>
            @else<button type="button" class="pr-edit" data-quick="price" data-value="{{ (float) $prod->price }}" title="চেপে মূল দাম বদলান"><strong>{{ \App\Support\Bn::tk($prod->final_price) }}</strong></button>@endif
            @if($prod->discount_percent)<s>{{ \App\Support\Bn::tk($prod->price) }}</s>@endif
        </div>
        @if($prod->discount_percent && $prod->offer_until)<div class="pr-t-sub">ছাড় @bnDate($prod->offer_until) পর্যন্ত</div>@endif
        <div class="pr-card__row">
            @if($trash)<span class="pr-pill pr-pill--{{ $stTone }}">{{ $stLabel }}</span>
            @else<button type="button" class="pr-pill pr-pill--{{ $stTone }} pr-pill--btn pr-edit" data-quick="stock" data-value="{{ (int) $prod->stock }}" title="চেপে স্টক বদলান">{{ $stLabel }} · @bn($prod->stock)টি</button>@endif
            @if($prod->sales_count)<span class="pr-t-sub">বিক্রি @bn($prod->sales_count)টি</span>@endif
        </div>
        @if($prod->expires_on)<div class="pr-t-sub {{ $prod->isExpired() ? 'is-bad' : ($prod->expiresSoon() ? 'is-warn' : '') }}">মেয়াদ @bnDate($prod->expires_on)</div>@endif
        @if($prod->sku)<div class="pr-sku">{{ $prod->sku }}</div>@endif
    </div>
    <div class="pr-card__foot">
        @if($trash)
            @include('admin.products._trash')
        @else
            <a href="{{ route('admin.products.edit', $prod->id) }}" class="btn btn-primary pr-act pr-flex">সম্পাদনা</a>
            @include('admin.products._more')
        @endif
    </div>
</article>

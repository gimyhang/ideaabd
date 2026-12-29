@php
    use App\Models\Product;
    use App\Support\ShopCatalog;
    $c = ShopCatalog::forCart($product);
    $can = $c['max'] > 0;
    $rating = max(0, min(5, (float) $product->rating));   // no invented 5 stars
    $sizes = $product->relationLoaded('sizes') ? $product->sizes : collect();
    $few = $can && ! $c['pre'] && $product->stock <= 5;
    $liked = ShopCatalog::wished((int) $product->id);
    $marks = array_diff($product->mark_list, ['fragile', 'cold']);
    $far = $product->area_list && count($product->area_list) < 3;
    $areaWords = ['dhaka' => 'ঢাকা', 'dhaka_sub' => 'ঢাকার আশপাশ', 'outside' => 'ঢাকার বাইরে'];
@endphp
{{-- One product. The whole card opens it (the name's link is stretched over it); buttons sit above that link. --}}
<article class="dz-card {{ $can ? '' : 'is-soldout' }}" data-card="{{ json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
    <div class="dz-card__media">
        @if($product->cover_image)
            <img src="{{ $c['image'] }}" alt="{{ $product->cover_alt ?: $product->title }}" width="400" height="400" loading="lazy" decoding="async" data-dz-img>
        @endif
        <span class="dz-card__blank" style="--h: {{ crc32((string) ($product->category_id ?: $product->type)) % 360 }}" aria-hidden="true" @if($product->cover_image) hidden @endif>{{ \Illuminate\Support\Str::limit($product->title, 26, '…') }}</span>
        <span class="dz-card__flags">
            <span class="dz-flag dz-flag--off" data-dz-off @if(! $c['off']) hidden @endif>{{ $c['off'] ? \App\Support\Bn::digits($c['off']) . '% ছাড়' : '' }}</span>
            @if($product->badge)<span class="dz-flag">{{ \Illuminate\Support\Str::limit($product->badge, 16) }}</span>@endif
        </span>
        @if(! $can)<span class="dz-card__sold">এখন নেই</span>@elseif($c['pre'])<span class="dz-card__sold dz-card__sold--pre">{{ $product->available_on ? \App\Support\Bn::date($product->available_on) . ' আসবে' : 'প্রি-অর্ডার · আসার তারিখ ফোনে জানাব' }}</span>@endif
        <span class="dz-card__tools">
            <button type="button" class="dz-tool {{ $liked ? 'is-on' : '' }}" data-dz-wish="{{ $product->id }}" aria-pressed="{{ $liked ? 'true' : 'false' }}" aria-label="পছন্দে রাখুন: {{ $product->title }}" title="পছন্দে রাখুন"><i class="{{ $liked ? 'fa-solid' : 'fa-regular' }} fa-heart" aria-hidden="true"></i></button>
            <button type="button" class="dz-tool" data-dz-view="{{ $product->id }}" aria-label="দ্রুত দেখুন: {{ $product->title }}" title="দ্রুত দেখুন"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
        </span>
    </div>

    <div class="dz-card__body">
        @if($product->brand || $c['pack'])<div class="dz-card__top"><span>{{ $product->brand }}</span><b data-dz-pack>{{ $c['pack'] }}</b></div>@endif
        <a href="{{ $c['url'] }}" class="dz-card__name" title="{{ $product->title }}" data-dz-name>{{ $product->title }}</a>

        @if($sizes->count() > 1)
            <div class="dz-card__sizes" role="group" aria-label="মাপ বাছুন">
                @foreach($sizes->take(4) as $v)
                    @php $vc = ShopCatalog::forCart($v); @endphp
                    <button type="button" class="{{ $v->id === $product->id ? 'is-on' : '' }} {{ $vc['max'] > 0 ? '' : 'is-out' }}" data-dz-size="{{ json_encode($vc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" aria-pressed="{{ $v->id === $product->id ? 'true' : 'false' }}">{{ $vc['size'] }}</button>
                @endforeach
                @if($sizes->count() > 4)<a href="{{ $c['url'] }}">আরও @bn($sizes->count() - 4)</a>@endif
            </div>
        @endif

        <div class="dz-card__price">
            <span class="dz-card__now" data-dz-now>{{ \App\Support\Bn::tk($c['price']) }}</span>
            <s class="dz-card__old" data-dz-old @if(! $c['old']) hidden @endif>{{ $c['old'] ? \App\Support\Bn::tk($c['old']) : '' }}</s>
        </div>
        <div class="dz-card__per"><span data-dz-per>{{ $c['per'] }}</span><b data-dz-save @if(! $c['old']) hidden @endif>{{ $c['old'] ? \App\Support\Bn::tk($c['old'] - $c['price']) . ' কম' : '' }}</b></div>

        @if($marks || $far || $few || $product->expiresSoon() || ($product->deal_qty > 1 && $product->deal_percent > 0))
            <div class="dz-card__notes">
                @if($few)<span class="is-warn">মাত্র @bn($product->stock)টি আছে</span>@endif
                @if($product->expiresSoon())<span class="is-warn">মেয়াদ {{ \App\Support\Bn::date($product->expires_on) }}</span>@endif
                @if($product->deal_qty > 1 && $product->deal_percent > 0)<span class="is-deal">@bn($product->deal_qty)টি নিলে @bn((float) $product->deal_percent)% ছাড়</span>@endif
                @if($far)<span class="is-warn">শুধু {{ implode(', ', array_intersect_key($areaWords, array_flip($product->area_list))) }}</span>@endif
                @foreach(array_slice($marks, 0, 2) as $m)<span>{{ Product::MARKS[$m] }}</span>@endforeach
            </div>
        @endif

        @if($rating > 0)
            <div class="dz-card__stars" role="img" aria-label="৫-এর মধ্যে {{ \App\Support\Bn::digits(number_format($rating, 1)) }}">
                @for($i = 1; $i <= 5; $i++)<i class="fa-solid fa-star {{ $i <= round($rating) ? 'on' : '' }}"></i>@endfor
                @if($product->reviews_count > 0)<span>(@bn($product->reviews_count))</span>@endif
            </div>
        @endif
    </div>

    <div class="dz-card__buy" data-dz-buy>
        <button type="button" class="dz-add" data-dz-add @if(! $can) hidden @endif><i class="fa-solid fa-cart-plus" aria-hidden="true"></i> <span data-dz-addtext>{{ $c['pre'] ? 'প্রি-অর্ডার' : 'কার্টে নিন' }}</span></button>
        <div class="dz-step" data-dz-step hidden>
            <button type="button" data-dz-less aria-label="একটি কমান">−</button>
            <output data-dz-qty aria-live="polite">১</output>
            <button type="button" data-dz-more aria-label="একটি বাড়ান">+</button>
        </div>
        <button type="button" class="dz-add dz-add--quiet" data-dz-tell @if($can) hidden @endif>এলে জানাবেন</button>
    </div>
</article>

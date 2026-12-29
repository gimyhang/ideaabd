@extends('layouts.app')

@php
    use App\Models\Product;
    use App\Support\Bn;
    use App\Support\ShopCatalog;
    use App\Support\ShopNotes;
    $names = Product::TYPE_LABELS_BN;
    $pageName = $names[$type];
    $route = Product::shopRoute($type);
    $cat = $shop->category;
    $total = $list->total();
    $pageNo = $list->currentPage();
    $keep = fn (array $except = []) => request()->except(array_merge(['page', 'list'], $except));
    $to = fn (array $set, array $except = []) => route($route, array_merge($keep(array_merge(array_keys($set), $except)), $set));
    $on = $shop->filterCount();
    $filtered = ! $shop->plain();
    $tops = $shop->categories->whereNull('parent_id')->values();
    $parent = $cat?->parent_id ? $shop->categories->firstWhere('id', $cat->parent_id) : ($cat && $cat->id ? $cat : null);
    $subs = $parent ? $shop->categories->where('parent_id', $parent->id)->values() : collect();
    $sorts = ShopCatalog::SORTS;
    if (! $facets['packs']) { unset($sorts['unit_price']); }
    $view = $shop->inRows ? 'rows' : ($f['view'] === 'list' ? 'list' : 'grid');
    $free = (float) $s['free_delivery_threshold'];
    $onlyCat = $cat && ! array_diff(array_keys(request()->query()), ['category', 'page']);
    $desc = $cat && $cat->description ? $cat->description : ($cat ? $cat->name . ': ' . $pageName . '। ' : '') . $look[0] . '।';
    $home = rtrim(url('/'), '/');
@endphp

@section('title', ($cat ? $cat->name . ' - ' : '') . $pageName . ($pageNo > 1 ? ' - পাতা ' . Bn::num($pageNo) : '') . ' | আইডিয়া প্রকাশন')
@if($onlyCat)
@section('og_url', request()->url() . '?category=' . $cat->slug . ($pageNo > 1 ? '&page=' . $pageNo : ''))
@section('own_seo', '1')
@endif
@section('meta_description', $desc . ($pageNo > 1 ? ' পাতা ' . Bn::num($pageNo) . '।' : ''))

{{-- One search box on the page: the header's own place, looking inside this shop --}}
@section('header_search')
<form action="{{ route($route) }}" method="GET" class="sf-search m-0" role="search" autocomplete="off" data-sf-search data-find="{{ route('products.find', $type) }}">
    @foreach(request()->except(['q', 'page', 'list']) as $k => $v)
        @foreach(is_array($v) ? $v : [$v] as $one)@if(is_scalar($one))<input type="hidden" name="{{ $k }}{{ is_array($v) ? '[]' : '' }}" value="{{ $one }}">@endif @endforeach
    @endforeach
    <input type="search" name="q" value="{{ $f['q'] }}" maxlength="100" placeholder="{{ $pageName }} দোকানে খুঁজুন" aria-label="{{ $pageName }} দোকানে খুঁজুন" enterkeyhint="search" id="sfSearch" role="combobox" aria-expanded="false" aria-controls="sfFound">
    <button type="submit" aria-label="খুঁজুন"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
    <div class="sf-suggest" id="sfFound" role="listbox" hidden></div>
</form>
@endsection

@section('content')
<div class="sf-page" style="--shop-theme-primary: {{ $look[1] }};" data-shop="{{ $type }}" data-free="{{ $free }}" data-cart="{{ route('cart') }}">
    <div class="container sf-crumbs">
        <nav aria-label="আপনি এখানে"><ol>
            <li><a href="{{ route('home') }}">হোম</a></li>
            <li>@if($cat)<a href="{{ route($route) }}">{{ $pageName }}</a>@else<span aria-current="page">{{ $pageName }}</span>@endif</li>
            @if($cat && $parent && $parent->id !== $cat->id)<li><a href="{{ route($route, ['category' => $parent->slug]) }}">{{ $parent->name }}</a></li>@endif
            @if($cat)<li><span aria-current="page">{{ $cat->name }}</span></li>@endif
        </ol></nav>
        <nav class="sf-shops" aria-label="অন্য দোকান">@foreach($names as $k => $n)@if($k !== $type)<a href="{{ route(Product::shopRoute($k)) }}">{{ $n }}</a>@endif @endforeach</nav>
    </div>

    <header class="sf-head container">
        <h1>{{ $cat ? $cat->name : $pageName }} <small>@bn($total)টি পণ্য</small></h1>
        <p>{{ $cat && $cat->description ? $cat->description : $look[0] }}</p>
    </header>

    @if($tops->count() > 1)
        <nav class="container sf-tiles" aria-label="ক্যাটাগরি">
            <a href="{{ route($route) }}" class="sf-tile {{ $cat ? '' : 'is-active' }}" @if(! $cat) aria-current="page" @endif><span class="sf-tile__pic"><i class="fa-solid fa-store" aria-hidden="true"></i></span><b>সব পণ্য</b></a>
            @foreach($tops as $c)
                @php $ic = $c->icon_details; $isOn = $cat && ($cat->id === $c->id || $cat->parent_id === $c->id); @endphp
                <a href="{{ route($route, ['category' => $c->slug]) }}" class="sf-tile {{ $isOn ? 'is-active' : '' }}" @if($isOn) aria-current="page" @endif>
                    <span class="sf-tile__pic">@if($ic['type'] === 'image')<img src="{{ $ic['value'] }}" alt="" width="72" height="72" loading="lazy">@else<i class="{{ $ic['value'] }}" aria-hidden="true"></i>@endif</span>
                    <b>{{ $c->name }}</b><small>@bn($c->products_count)</small>
                </a>
            @endforeach
        </nav>
    @endif
    @if($subs->isNotEmpty())
        <nav class="container sf-subs" aria-label="{{ $parent->name }}-এর ভেতরে">
            <a href="{{ route($route, ['category' => $parent->slug]) }}" class="{{ $cat->id === $parent->id ? 'is-active' : '' }}">সব {{ $parent->name }}</a>
            @foreach($subs as $c)<a href="{{ route($route, ['category' => $c->slug]) }}" class="{{ $cat->id === $c->id ? 'is-active' : '' }}">{{ $c->name }} <small>@bn($c->products_count)</small></a>@endforeach
        </nav>
    @endif

    <div class="sf-bar">
        <div class="container sf-bar__in">
            <button type="button" class="sf-filter-btn" data-bs-toggle="offcanvas" data-bs-target="#sfFilters" aria-controls="sfFilters"><i class="fa-solid fa-sliders" aria-hidden="true"></i> ফিল্টার @if($on)<b>@bn($on)</b>@endif</button>
            <div class="sf-dd" data-sf-dd>
                <button type="button" class="sf-dd__btn" aria-haspopup="true" aria-expanded="false" aria-label="সাজানো: {{ $sorts[$f['sort']] ?? $sorts['latest'] }}">
                    <span class="sf-dd__label">সাজানো</span><strong class="sf-dd__value">{{ $sorts[$f['sort']] ?? $sorts['latest'] }}</strong><i class="fa-solid fa-chevron-down sf-dd__caret" aria-hidden="true"></i>
                </button>
                <div class="sf-dd__menu sf-dd__menu--sm" role="menu">
                    <div class="sf-dd__sheet-head"><b>সাজানো</b><button type="button" class="sf-dd__close" aria-label="বন্ধ">&times;</button></div>
                    <div class="sf-dd__list">@foreach($sorts as $v => $l)<a href="{{ $to(['sort' => $v]) }}" class="sf-dd__item {{ $f['sort'] === $v ? 'is-active' : '' }}" role="menuitem"><span class="sf-dd__name">{{ $l }}</span></a>@endforeach</div>
                </div>
            </div>
            <button type="button" class="sf-filter-btn sf-mine-btn" data-bs-toggle="offcanvas" data-bs-target="#sfMine" aria-controls="sfMine"><i class="fa-solid fa-list-check" aria-hidden="true"></i> আমার বাজার</button>
            <div class="sf-view" role="group" aria-label="কীভাবে দেখাবে">
                @foreach(['rows' => 'fa-bars-staggered', 'grid' => 'fa-grip', 'list' => 'fa-list'] as $v => $i)
                    @if($v !== 'rows' || ! $filtered)<a href="{{ $to(['view' => $v], $v === 'rows' ? ['sort'] : []) }}" class="{{ $view === $v ? 'is-active' : '' }}" aria-label="{{ ShopCatalog::VIEWS[$v] }}" title="{{ ShopCatalog::VIEWS[$v] }}" @if($view === $v) aria-current="true" @endif rel="nofollow"><i class="fa-solid {{ $i }}" aria-hidden="true"></i></a>@endif
                @endforeach
            </div>
        </div>
    </div>
    <div class="sf-dd__scrim" data-sf-scrim></div>

    <main class="container sf-main">
        @if($filtered)
            <div class="sf-active" aria-label="যা বেছেছেন">
                @if($f['q'] !== '')<a href="{{ route($route, $keep(['q'])) }}">“{{ $f['q'] }}” <span aria-hidden="true">×</span></a>@endif
                @if($cat)<a href="{{ route($route, $keep(['category'])) }}">{{ $cat->name }} <span aria-hidden="true">×</span></a>@endif
                @foreach(['brand' => fn ($v) => $v, 'pack' => fn ($v) => $facets['packs'][$v]['label'] ?? Bn::digits(str_replace(['-', 'pcs'], [' ', 'পিস'], $v)), 'mark' => fn ($v) => Product::MARKS[$v]] as $k => $word)
                    @foreach($f[$k] as $v)<a href="{{ route($route, array_merge($keep([$k]), array_filter([$k => array_values(array_diff($f[$k], [$v]))]))) }}">{{ $word($v) }} <span aria-hidden="true">×</span></a>@endforeach
                @endforeach
                @if($f['min'] !== null || $f['max'] !== null)<a href="{{ route($route, $keep(['min_price', 'max_price'])) }}">{{ $f['min'] === null ? Bn::tk($f['max']) . ' পর্যন্ত' : ($f['max'] === null ? Bn::tk($f['min']) . ' থেকে' : Bn::tk($f['min']) . '–' . Bn::tk($f['max'])) }} <span aria-hidden="true">×</span></a>@endif
                @if($f['rating'])<a href="{{ route($route, $keep(['rating'])) }}">@bn($f['rating']) তারা বা বেশি <span aria-hidden="true">×</span></a>@endif
                @if($f['in_stock'])<a href="{{ route($route, $keep(['in_stock'])) }}">এখন কেনা যায় <span aria-hidden="true">×</span></a>@endif
                @if($f['discount'])<a href="{{ route($route, $keep(['discount'])) }}">ছাড়ে <span aria-hidden="true">×</span></a>@endif
                @if($f['feature'])<a href="{{ route($route, $keep(['feature'])) }}">{{ ['featured' => 'বিশেষ পণ্য', 'bestseller' => 'বেশি বিক্রি', 'hot_deal' => 'ছাড়ে', 'new_arrival' => 'নতুন এসেছে'][$f['feature']] }} <span aria-hidden="true">×</span></a>@endif
                @if($f['warranty'] !== '')<a href="{{ route($route, $keep(['warranty'])) }}">ওয়ারেন্টি <span aria-hidden="true">×</span></a>@endif
                <a href="{{ route($route) }}" class="sf-active__clear">সব মুছুন</a>
            </div>
        @endif
        @if($shop->meant)<p class="sf-meant">“{{ $f['q'] }}” পাওয়া যায়নি। <a href="{{ $to(['q' => $shop->meant]) }}">“{{ $shop->meant }}”</a>-এর পণ্য দেখানো হচ্ছে।</p>@endif

        @if(! $filtered && $pageNo === 1)
            @if(ShopNotes::banner($notes))
                @if($notes['banner_link'])<a href="{{ $notes['banner_link'] }}" class="sf-banner">@else<div class="sf-banner">@endif
                    <strong>{{ $notes['banner'] }}</strong>@if($notes['banner_text'])<span>{{ $notes['banner_text'] }}</span>@endif
                @if($notes['banner_link'])</a>@else</div>@endif
            @endif
            <ul class="sf-facts">
                @if($notes['delivery'])<li><b>কখন পাবেন</b>{{ $notes['delivery'] }}</li>@endif
                <li><b>ডেলিভারি</b>ঢাকায় {{ Bn::tk($s['delivery_dhaka']) }}, আশপাশে {{ Bn::tk($s['delivery_sub']) }}, বাইরে {{ Bn::tk($s['delivery_outside']) }}</li>
                @if($free > 0)<li><b>ফ্রি ডেলিভারি</b>{{ Bn::tk($free) }} বা বেশি কিনলে</li>@endif
                <li><b>দাম দেওয়া</b>{{ \App\Support\CartPricing::codOn() ? 'হাতে পেয়ে নগদে' : 'অর্ডারের সময় ' . \App\Support\CartPricing::payLine() }}</li>
            </ul>
        @endif

        @if($offers->isNotEmpty() && $view === 'rows')
            @include('frontend.products.partials.shop-row', ['id' => 'sfOffers', 'title' => 'আজ ছাড়ে', 'items' => $offers, 'more' => route($route, ['discount' => 1]), 'n' => $facets['offers']])
        @endif
        @foreach($rows as $r)
            @include('frontend.products.partials.shop-row', ['id' => 'sfRow' . $r['category']->id, 'title' => $r['category']->name, 'items' => $r['products'], 'more' => route($route, ['category' => $r['category']->slug]), 'n' => $r['category']->products_count])
        @endforeach
        @if($rest->isNotEmpty())
            <section class="dz-row">
                <div class="dz-row__head"><h2 class="dz-row__title">আরও পণ্য</h2></div>
                <div class="sf-grid">@foreach($rest as $p)@include('frontend.products.partials.product-card', ['product' => $p])@endforeach</div>
            </section>
        @endif

        @if($list->count())
            <div class="sf-grid {{ $view === 'list' ? 'sf-grid--list' : '' }}" id="catalogProductsContainer">
                @foreach($list as $p)@include('frontend.products.partials.product-card', ['product' => $p])@endforeach
            </div>
            <div class="sf-pager">
                @if($list->hasPages()){{ $list->onEachSide(1)->links('frontend.products.partials.shop-pages') }}@endif
                @if($total > ShopCatalog::PER[0])<div class="sf-per">প্রতি পাতায় @foreach(ShopCatalog::PER as $n)<a href="{{ $to(['per' => $n]) }}" class="{{ $f['per'] === $n ? 'is-active' : '' }}" rel="nofollow">@bn($n)</a>@endforeach</div>@endif
            </div>
        @elseif($rows->isEmpty() && $rest->isEmpty())
            <div class="sf-empty">
                @if($filtered)
                    <strong>{{ $f['q'] !== '' ? '“' . $f['q'] . '” নামে কিছু পাওয়া যায়নি' : ($cat && $on === 0 ? 'এই ক্যাটাগরিতে এখন পণ্য নেই' : 'এই ফিল্টারে কোনো পণ্য মেলেনি') }}</strong>
                    <p>{{ $f['q'] !== '' ? 'অন্য শব্দে খুঁজুন, বা আমাদের জানান, এনে দেওয়ার চেষ্টা করব।' : 'একটি-দুটি ফিল্টার তুলে দেখুন।' }}</p>
                    <div class="sf-empty__go"><a href="{{ route($route) }}" class="dz-shopall">সব পণ্য দেখুন</a><a href="{{ route('contact') }}" class="dz-shopall">আমাদের জানান</a></div>
                @else
                    <strong>{{ $pageName }} শিগগির আসছে</strong>
                    <p>এখনো পণ্য তোলা হয়নি। কিছু খুঁজে থাকলে জানান, এনে দেওয়ার চেষ্টা করব।</p>
                    <a href="{{ route('contact') }}" class="dz-shopall">আমাদের জানান</a>
                @endif
            </div>
            @if($instead->isNotEmpty())
                <section class="dz-row"><div class="dz-row__head"><h2 class="dz-row__title">এগুলো দেখতে পারেন</h2></div>
                    <div class="sf-grid">@foreach($instead as $p)@include('frontend.products.partials.product-card', ['product' => $p])@endforeach</div></section>
            @endif
        @endif

        <section class="dz-row" data-sf-seen hidden><div class="dz-row__head"><h2 class="dz-row__title">একটু আগে যা দেখেছেন</h2><button type="button" class="sf-link" data-sf-seen-clear>মুছে দিন</button></div><div class="sf-seen"></div></section>

        @if(! $filtered && $pageNo === 1)
            @if($notes['returns'])<p class="sf-returns"><b>ফেরত ও বদল:</b> {{ $notes['returns'] }}</p>@endif
            <section class="sf-faq"><h2>যা জানতে চান</h2>@foreach($faq as $q)<details><summary>{{ $q['q'] }}</summary><p>{{ $q['a'] }}</p></details>@endforeach</section>
        @endif
    </main>

    <a href="{{ route('cart') }}" class="sf-total" data-sf-total hidden><span><b data-sf-total-n></b><small data-sf-total-free></small></span><strong data-sf-total-tk></strong><em>কার্ট দেখুন</em></a>
</div>

@include('frontend.products.partials.shop-filters')
@include('frontend.products.partials.shop-mine')
@endsection

@push('scripts')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => array_values(array_filter([
    ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn ($i, $c) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], array_keys($crumbs = array_values(array_filter([
        ['হোম', $home . '/'], [$pageName, route($route)], $cat && $parent && $parent->id !== $cat->id ? [$parent->name, route($route, ['category' => $parent->slug])] : null, $cat ? [$cat->name, route($route, ['category' => $cat->slug])] : null,
    ]))), $crumbs)],
    ($cards = $list->getCollection()->concat($rows->flatMap(fn ($r) => $r['products']))->concat($rest)->unique('id')->take(30))->isEmpty() ? null
        : ['@type' => 'ItemList', 'numberOfItems' => $total, 'itemListElement' => $cards->values()->map(fn ($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1 + ($pageNo - 1) * $f['per'], 'name' => $p->title, 'url' => route('products.show', ['type' => $p->type, 'slug' => $p->slug])])->all()],
    ! $filtered && $pageNo === 1 ? ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['a']]], $faq)] : null,
]))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush

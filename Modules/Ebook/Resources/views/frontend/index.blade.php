@extends('layouts.app')

{{--
    E-book catalogue. Data: EbookController::index — $c (filters, addresses), $f, $menus, $chosen, $total, and either
    the shop front ($wide | $spotlight + $shelves, $continueReading) or a list ($ebooks, $near).
    Look: public/css/ebook-modern.css. Behaviour: public/js/ebook-shop.js, menus: public/js/storefront-products.js.
--}}

@section('title', $seo['title'])
@section('og_type', 'website')
@section('og_title', $seo['title'])
@section('og_description', $seo['desc'])
@section('og_image', asset('images/og-banner.jpg'))
@section('og_url', $seo['canonical'])
@if($seo['own'])@section('own_seo', '1')@endif
@if($seo['noindex'])@section('noindex', '1')@endif

@php
    $shown = $browsing ? ($ebooks?->getCollection() ?? collect()) : ($wide->isNotEmpty() ? $wide : collect([$spotlight])->filter()->concat(collect($shelves)->flatMap(fn ($s) => $s['books'])));
    $sort = $f['sort'] ?: 'latest';
    $cards = ['userLibraryIds' => $userLibraryIds];
@endphp

@if($shown->isNotEmpty())
@push('schema')
<script type="application/ld+json">{!! json_encode([
    '@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $seo['heading'], 'url' => $seo['canonical'], 'inLanguage' => 'bn',
    'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $total, 'itemListElement' => $shown->unique('id')->take(24)->values()->map(fn ($e, $i) => [
        '@type' => 'ListItem', 'position' => $i + 1, 'name' => $e->title, 'url' => route('ebook.show', $e->slug ?: $e->id),
    ])->all()],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@endif

@push('styles')
<link rel="stylesheet" href="{{ asset('css/ebook-modern.css') }}?v={{ @filemtime(public_path('css/ebook-modern.css')) ?: 1 }}">
@endpush

@section('content')
<div class="eb-page">

    <header class="eb-head container">
        <div class="eb-head__title"><h1>{{ $browsing && $chosen ? $seo['heading'] : 'ই-বুক' }}</h1><span>@bn($total)টি</span></div>
        <form action="{{ route('ebook.index') }}" method="GET" class="eb-search" role="search">
            @foreach($f as $k => $v)@if($k !== 'search' && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            <input type="search" name="search" value="{{ $f['search'] }}" placeholder="ই-বুক খুঁজুন: নাম, লেখক বা বিষয়" aria-label="ই-বুক খুঁজুন" autocomplete="off" enterkeyhint="search" maxlength="120" id="ebSearch" data-url="{{ route('ebook.index') }}"
                   role="combobox" aria-expanded="false" aria-controls="ebSuggest" aria-autocomplete="list">
            <button type="button" class="eb-search__x" data-eb-clear aria-label="লেখা মুছুন" @if($f['search'] === '') hidden @endif><i class="fa-solid fa-xmark"></i></button>
            <button type="submit" class="eb-search__go" aria-label="খুঁজুন"><i class="fa-solid fa-magnifying-glass"></i></button>
            <div class="eb-suggest" id="ebSuggest" role="listbox" aria-label="মিলে যাওয়া ই-বুক" hidden></div>
        </form>
        <a class="eb-btn eb-lib" href="{{ auth()->check() ? route('my-account', ['tab' => 'digitalServices']) : route('login', ['redirect_to' => route('my-account', ['tab' => 'digitalServices'])]) }}"><i class="fa-solid fa-book-bookmark" aria-hidden="true"></i> আমার লাইব্রেরি</a>
    </header>

    {{-- filters --}}
    <div class="sf-bar eb-bar">
        <div class="container sf-bar__in">
            @foreach($menus as $m)
                <div class="sf-dd {{ $f[$m['key']] !== '' ? 'is-set' : '' }}" data-sf-dd>
                    <button type="button" class="sf-dd__btn" aria-expanded="false" aria-controls="ebMenu{{ $loop->index }}">
                        <i class="fa-solid {{ $m['icon'] }} sf-dd__icon" aria-hidden="true"></i><span class="sf-dd__label">{{ $m['label'] }}</span><strong class="sf-dd__value">{{ $m['value'] }}</strong><i class="fa-solid fa-chevron-down sf-dd__caret" aria-hidden="true"></i>
                    </button>
                    <div class="sf-dd__menu {{ count($m['items']) > 9 ? 'sf-dd__menu--cols' : 'sf-dd__menu--sm' }}" id="ebMenu{{ $loop->index }}" style="--sf-cols: {{ count($m['items']) > 17 ? 3 : 2 }};">
                        <div class="sf-dd__sheet-head"><b>{{ $m['label'] }}</b><button type="button" class="sf-dd__close" aria-label="বন্ধ করুন">&times;</button></div>
                        @if($m['find'])<div class="sf-dd__find"><input type="search" placeholder="{{ $m['label'] }} খুঁজুন" data-sf-find autocomplete="off" aria-label="{{ $m['label'] }} খুঁজুন"></div>@endif
                        <div class="sf-dd__list">
                            @foreach($m['items'] as $it)
                                <a href="{{ $it['url'] }}" class="sf-dd__item {{ $it['on'] ? 'is-active' : '' }} {{ $it['child'] ? 'is-child' : '' }} {{ $it['count'] ? '' : 'is-none' }}" @if($it['on']) aria-current="true" @endif @if($it['val'] !== '') data-name="{{ mb_strtolower($it['name']) }}" @endif><span class="sf-dd__name">{{ $it['name'] }}</span><small>@bn($it['count'])</small></a>
                            @endforeach
                            <div class="sf-dd__none d-none">মিল পাওয়া যায়নি</div>
                        </div>
                    </div>
                </div>
            @endforeach
            <div class="sf-dd {{ $f['sort'] !== '' ? 'is-set' : '' }}" data-sf-dd>
                <button type="button" class="sf-dd__btn" aria-expanded="false" aria-controls="ebMenuSort">
                    <i class="fa-solid fa-arrow-down-wide-short sf-dd__icon" aria-hidden="true"></i><span class="sf-dd__label">সাজান</span><strong class="sf-dd__value">{{ $c::SORTS[$sort] }}</strong><i class="fa-solid fa-chevron-down sf-dd__caret" aria-hidden="true"></i>
                </button>
                <div class="sf-dd__menu sf-dd__menu--sm" id="ebMenuSort">
                    <div class="sf-dd__sheet-head"><b>সাজান</b><button type="button" class="sf-dd__close" aria-label="বন্ধ করুন">&times;</button></div>
                    <div class="sf-dd__list">
                        @foreach($c::SORTS as $v => $l)<a href="{{ $c->url(['sort' => $v]) }}" class="sf-dd__item {{ $sort === $v ? 'is-active' : '' }}" @if($sort === $v) aria-current="true" @endif><span class="sf-dd__name">{{ $l }}</span></a>@endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="sf-dd__scrim" data-sf-scrim></div>

    <div class="container eb-main">

        @if($browsing)
            @if($chosen)
                <div class="eb-chosen" aria-label="বাছাই করা ফিল্টার">
                    @foreach($chosen as $k => $label)<a href="{{ $c->url([$k => '']) }}" class="eb-chip" aria-label="{{ $label }} বাদ দিন">{{ $label }} <i class="fa-solid fa-xmark" aria-hidden="true"></i></a>@endforeach
                    <a href="{{ route('ebook.index') }}" class="eb-chip eb-chip--all">সব মুছুন</a>
                </div>
            @endif

            @if($ebooks && $ebooks->count())
                <div class="eb-grid">@foreach($ebooks as $eb)@include('ebook::frontend.partials.shelf-card', $cards + ['ebook' => $eb])@endforeach</div>
                @if($ebooks->hasPages())<div class="eb-pager">{{ $ebooks->links() }}</div>@endif
            @else
                <div class="eb-empty">
                    <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                    <h2>কোনো ই-বুক পাওয়া যায়নি</h2>
                    <p>{{ $f['search'] !== '' ? 'অন্য বানানে বা শুধু লেখকের নাম দিয়ে খুঁজে দেখুন।' : 'একটি ফিল্টার বাদ দিয়ে দেখুন।' }}</p>
                    <a href="{{ route('ebook.index') }}" class="eb-btn eb-btn--lg eb-btn--pri">সব ই-বুক দেখুন</a>
                </div>
                @if($near->isNotEmpty())
                    <section class="eb-row">
                        <div class="eb-row__head"><h2>{{ $nearLabel }}</h2></div>
                        <div class="eb-grid">@foreach($near as $eb)@include('ebook::frontend.partials.shelf-card', $cards + ['ebook' => $eb])@endforeach</div>
                    </section>
                @endif
            @endif
        @else
            @if($continueReading->isNotEmpty())
                <section class="eb-row">
                    <div class="eb-row__head"><h2>পড়া চালিয়ে যান</h2></div>
                    <div class="idea-book-slider dz-track eb-track" id="ebContinue">@foreach($continueReading as $eb)<div class="idea-slider-item eb-item">@include('ebook::frontend.partials.shelf-card', $cards + ['ebook' => $eb, 'progress' => $eb->reading_progress])</div>@endforeach</div>
                </section>
            @endif

            @if($wide->isNotEmpty())
                <div class="eb-wides {{ $wide->count() === 1 ? 'eb-wides--one' : '' }}">@foreach($wide as $eb)@include('ebook::frontend.partials.wide-card', $cards + ['ebook' => $eb, 'eager' => $loop->first])@endforeach</div>
            @elseif($spotlight)
                <div class="eb-wides eb-wides--one">@include('ebook::frontend.partials.wide-card', $cards + ['ebook' => $spotlight, 'eager' => true])</div>
            @endif

            <ul class="eb-how" aria-label="ই-বুক পড়ার নিয়ম">
                <li><i class="fa-solid fa-hand-pointer" aria-hidden="true"></i><span><b>বই বেছে নিন</b>ফ্রি বই সঙ্গে সঙ্গে পড়া যায়</span></li>
                <li><i class="fa-solid fa-lock-open" aria-hidden="true"></i><span><b>লগইন করে কিনুন</b>পেমেন্ট যাচাই হলে বই খুলে যায়</span></li>
                <li><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i><span><b>যেকোনো পর্দায় পড়ুন</b>ফোন, ট্যাব বা কম্পিউটারে</span></li>
            </ul>

            @php $subjects = collect(collect($menus)->firstWhere('key', 'category')['items'] ?? [])->where('val', '!=', ''); @endphp
            @if($subjects->count() > 1)
                <nav class="eb-subjects" aria-label="বিষয় অনুযায়ী ই-বুক">@foreach($subjects->take(24) as $s)<a href="{{ $s['url'] }}" class="eb-chip">{{ $s['name'] }} <small>@bn($s['count'])</small></a>@endforeach</nav>
            @endif

            @foreach($shelves as $s)
                <section class="eb-row">
                    <div class="eb-row__head">
                        <h2>{{ $s['label'] }}</h2>
                        @unless($s['grid'])
                            <div class="eb-row__tools" data-eb-arrows="{{ $s['id'] }}">
                                <button type="button" class="eb-arrow" data-dir="-1" aria-label="আগের বই" hidden><i class="fa-solid fa-chevron-left"></i></button>
                                <button type="button" class="eb-arrow" data-dir="1" aria-label="পরের বই" hidden><i class="fa-solid fa-chevron-right"></i></button>
                                <a href="{{ $s['url'] }}" class="eb-btn">সব দেখুন</a>
                            </div>
                        @endunless
                    </div>
                    @if($s['grid'])
                        <div class="eb-grid">@foreach($s['books'] as $eb)@include('ebook::frontend.partials.shelf-card', $cards + ['ebook' => $eb])@endforeach</div>
                    @else
                        <div class="idea-book-slider dz-track eb-track" id="{{ $s['id'] }}">@foreach($s['books'] as $eb)<div class="idea-slider-item eb-item">@include('ebook::frontend.partials.shelf-card', $cards + ['ebook' => $eb])</div>@endforeach</div>
                    @endif
                </section>
            @endforeach

            @if($total === 0)
                <div class="eb-empty"><i class="fa-solid fa-book-open" aria-hidden="true"></i><h2>ই-বুক শিগগিরই আসছে</h2><p>ততদিন ছাপা বই দেখুন।</p><a href="{{ route('book.index') }}" class="eb-btn eb-btn--lg eb-btn--pri">বই দেখুন</a></div>
            @endif
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/ebook-shop.js') }}?v={{ @filemtime(public_path('js/ebook-shop.js')) ?: 1 }}" defer></script>
@endpush

@extends('layouts.app')

@section('title', $seo['title'])
@section('og_type', 'website')
@section('og_title', $seo['title'])
@section('og_description', $seo['desc'])
@section('og_image', asset('images/og-banner.jpg'))
@section('og_url', $seo['canonical'])
@if($seo['own'])@section('own_seo', '1')@endif

@section('content')
<div class="site-bookstore-page bg-light py-3 py-md-4 mb-5">
    <div class="container">
        
        <!-- ══ 1. TOP BREADCRUMB & HEADER ═══════════════════════════════════════════ -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb bg-white px-3 py-1.5 rounded-pill shadow-2xs border small mb-0 d-inline-flex align-items-center">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none text-muted"><i class="fa-solid fa-house me-1"></i>হোম</a></li>
                    <li class="breadcrumb-item active text-dark fw-bold" aria-current="page">সকল বিষয় ও বই সম্ভার</li>
                    @if(isset($activeFilterTitle) && $activeFilterTitle)
                        <li class="breadcrumb-item active text-primary fw-semibold">{{ $activeFilterTitle }}</li>
                    @endif
                </ol>
            </nav>

            @if(request()->anyFilled(['category', 'author', 'publisher', 'search', 'letter', 'min_price', 'max_price', 'rating', 'format', 'in_stock', 'discount_min']))
                <a href="{{ route('book.index') }}" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-1 fw-semibold d-inline-flex align-items-center gap-1.5 shadow-2xs">
                    <i class="fa-solid fa-xmark"></i> ফিল্টার রিসেট করুন
                </a>
            @endif
        </div>

        <!-- ══ 2. TOP FILTER & DEPARTMENT QUICK PILL BAR (DYNAMIC SLIDER) ═════════ -->
        @if(empty($rawSearch))
        <div class="card p-2 p-md-2.5 border-0 shadow-2xs rounded-4 bg-white mb-4 position-relative overflow-hidden">
            <div class="position-relative d-flex align-items-center">
                
                <button type="button" class="btn btn-light border shadow-xs rounded-circle position-absolute start-0 z-3 pill-slider-btn prev-btn d-none d-md-flex align-items-center justify-content-center" 
                        style="width: 32px; height: 32px; left: -6px !important;" onclick="scrollPillSlider(-1)" aria-label="পূর্ববর্তী ফিল্টার">
                    <i class="fa-solid fa-chevron-left text-dark" style="font-size: 11px;"></i>
                </button>

                <div class="d-flex align-items-center gap-2 overflow-x-auto scrollbar-none py-1 px-1 text-nowrap w-100 pill-scroll-track" id="categoryPillTrack" style="scroll-behavior: smooth; cursor: grab;">
                    <a href="{{ route('book.index') }}" class="btn btn-sm {{ !request()->anyFilled(['category', 'filter', 'sort', 'format', 'search', 'q', 'letter', 'discount_min', 'in_stock']) ? 'btn-primary text-white' : 'btn-light border text-dark' }} rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center shadow-2xs flex-shrink-0">
                        <span>সকল বিষয়</span>
                    </a>
                    <a href="{{ route('book.index', ['sort' => 'bestselling']) }}" class="btn btn-sm {{ request('sort') === 'bestselling' ? 'btn-primary text-white' : 'btn-light border text-dark' }} rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center shadow-2xs flex-shrink-0">
                        <span>বেস্টসেলার</span>
                    </a>
                    <a href="{{ route('book.index', ['sort' => 'latest']) }}" class="btn btn-sm {{ request('sort') === 'latest' ? 'btn-primary text-white' : 'btn-light border text-dark' }} rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center shadow-2xs flex-shrink-0">
                        <span>নতুন বই</span>
                    </a>
                    <a href="{{ route('book.index', ['discount_min' => '20']) }}" class="btn btn-sm {{ request('discount_min') ? 'btn-primary text-white' : 'btn-light border text-dark' }} rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center shadow-2xs flex-shrink-0">
                        <span>বিশেষ ছাড়</span>
                    </a>
                    <a href="{{ route('book.index', ['format' => 'hardcover']) }}" class="btn btn-sm {{ request('format') === 'hardcover' ? 'btn-primary text-white' : 'btn-light border text-dark' }} rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center shadow-2xs flex-shrink-0">
                        <span>হার্ডকভার</span>
                    </a>
                    <a href="{{ route('ebook.index') }}" class="btn btn-sm btn-light border text-dark rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center shadow-2xs flex-shrink-0">
                        <span>ই-বুক</span>
                    </a>

                    {{-- Dynamic Category Quick Pills --}}
                    @if(isset($categories) && $categories->isNotEmpty())
                        @foreach($categories as $topCat)
                            <a href="{{ route('book.index', ['category' => $topCat->slug]) }}" 
                               class="btn btn-sm {{ request('category') === $topCat->slug ? 'btn-primary text-white' : 'btn-light border text-secondary' }} rounded-pill px-3 py-1.5 fw-medium d-inline-flex align-items-center shadow-2xs flex-shrink-0">
                                <span>{{ $topCat->name }}</span>
                            </a>
                        @endforeach
                    @endif
                </div>

                <button type="button" class="btn btn-light border shadow-xs rounded-circle position-absolute end-0 z-3 pill-slider-btn next-btn d-none d-md-flex align-items-center justify-content-center" 
                        style="width: 32px; height: 32px; right: -6px !important;" onclick="scrollPillSlider(1)" aria-label="পরবর্তী ফিল্টার">
                    <i class="fa-solid fa-chevron-right text-dark" style="font-size: 11px;"></i>
                </button>

            </div>
        </div>

        <!-- ══ 2.1 ALPHABETICAL FILTER CHIPS (BANGLA & ENGLISH) ═══════════════════ -->
        @php
            $alphabetLetters = ['সব', 'অ', 'আ', 'ই', 'উ', 'এ', 'ও', 'ক', 'খ', 'গ', 'ঘ', 'চ', 'ছ', 'জ', 'ট', 'ড', 'ত', 'থ', 'দ', 'ধ', 'ন', 'প', 'ফ', 'ব', 'ভ', 'ম', 'য', 'র', 'ল', 'শ', 'স', 'হ', 'A-Z'];
        @endphp
        <div class="card p-2.5 px-3 border-0 shadow-2xs rounded-4 bg-white mb-4">
            <div class="letter-row d-flex align-items-center gap-1.5 overflow-x-auto pb-1 custom-scrollbar">
                <span class="small fw-bold text-dark text-nowrap d-inline-flex align-items-center me-2" style="font-size: 0.8rem;">
                    <span>বর্ণানুক্রমিক:</span>
                </span>
                @foreach($alphabetLetters as $char)
                    @php
                        $isCharActive = ($char === 'সব' && (!request('letter') || request('letter') === 'all')) || request('letter') === $char;
                        $charParam = $char === 'সব' ? 'all' : $char;
                    @endphp
                    <a href="{{ route('book.index', array_merge(request()->except(['letter', 'page']), ['letter' => $charParam])) }}" 
                       class="badge text-decoration-none px-2.5 py-1.5 rounded-pill transition-all {{ $isCharActive ? 'bg-primary text-white shadow-xs fw-bold' : 'bg-light text-secondary hover-bg-light border' }}"
                       style="font-size: 0.8rem; min-width: 32px; text-align: center;">
                        {{ $char }}
                    </a>
                @endforeach
            </div>
        </div>

        @endif

        @unless(isset($isSearchMode) && $isSearchMode)
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h1 class="h4 fw-bold mb-0">বাংলা বই অনলাইনে কিনুন</h1>
                <form action="{{ route('book.index') }}" method="GET" class="d-flex flex-wrap align-items-center gap-2 m-0">
                    <label for="shelf-sort" class="small fw-semibold text-muted text-nowrap">সাজিয়ে দেখুন:</label>
                    <select id="shelf-sort" name="sort" class="form-select form-select-sm rounded-pill w-auto">
                        <option value="latest">নতুন বই</option>
                        <option value="bestselling">সর্বাধিক বিক্রিত</option>
                        <option value="price_low">মূল্য: কম থেকে বেশি</option>
                        <option value="price_high">মূল্য: বেশি থেকে কম</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap">দেখুন ও ফিল্টার করুন</button>
                </form>
            </div>
        @endunless

        @if(isset($isSearchMode) && $isSearchMode)
            <!-- ══ 3. CATALOG GRID VIEW (FILTERED / SEARCH / SINGLE CATEGORY MODE) ══ -->
            <div class="row g-4">
                
                <!-- Left Sidebar Filters -->
                <aside class="col-lg-3 col-12">
                    <form action="{{ route('book.index') }}" method="GET" id="filter-form" class="d-flex flex-column gap-3 sticky-top" style="top: 85px;">
                        @if(request('letter') && request('letter') !== 'all')
                            <input type="hidden" name="letter" value="{{ request('letter') }}">
                        @endif
                        {{-- a filter or sort change must keep what was searched for --}}
                        @if(!empty($rawSearch))
                            <input type="hidden" name="q" value="{{ $rawSearch }}">
                            @if($searchScope !== 'all')
                                <input type="hidden" name="type" value="{{ $searchScope }}">
                            @endif
                        @endif
                        @foreach(['publisher', 'filter', 'stock_status', 'rating', 'min_price', 'max_price'] as $keep)
                            @if(is_string(request($keep)) && request($keep) !== '')
                                <input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">
                            @endif
                        @endforeach
                        
                        <div class="card p-3 border-0 shadow-sm rounded-4 bg-white">
                            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                                <h6 class="fw-bold text-dark mb-0">ফিল্টার</h6>
                                <a href="{{ route('book.index') }}" class="btn btn-sm btn-link text-danger text-decoration-none p-0 small">রিসেট</a>
                            </div>

                            <!-- Search -->
                            @if(empty($rawSearch))
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-muted mb-1">বই অনুসন্ধান</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" name="search" value="{{ request('search') }}" placeholder="বই বা লেখকের নাম..." class="form-control rounded-start-pill">
                                    <button type="submit" class="btn btn-primary rounded-end-pill px-3"><i class="fas fa-search"></i></button>
                                </div>
                            </div>
                            @endif

                            <!-- In Stock Checkbox -->
                            <div class="form-check form-switch mb-3 p-2 bg-light rounded-3">
                                <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="in_stock" name="in_stock" value="1" 
                                       {{ request('in_stock') ? 'checked' : '' }} onchange="this.form.submit()">
                                <label class="form-check-label small fw-semibold text-dark cursor-pointer" for="in_stock">শুধুমাত্র স্টকে থাকা বই</label>
                            </div>

                            <!-- Categories Filter -->
                            @if(isset($categories) && $categories->isNotEmpty())
                            <div class="mb-3">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <label class="form-label small fw-bold text-dark text-uppercase mb-0" style="font-size: 0.8rem;">
                                        <i class="fas fa-layer-group text-primary me-1"></i> বিষয় ও ক্যাটাগরি
                                    </label>
                                    <span class="badge bg-light text-muted border" style="font-size: 10px;">{{ $categories->count() }}টি</span>
                                </div>
                                <div class="d-flex flex-column gap-1 overflow-y-auto custom-scrollbar pe-1" style="max-height: 280px;">
                                    @foreach($categories as $category)
                                        @php
                                            $isParentSelected = request('category') == $category->slug || request('category') == (string)$category->id;
                                            $hasChildren = isset($category->children) && $category->children->isNotEmpty();
                                            $isAnyChildSelected = $hasChildren && $category->children->contains(fn($ch) => request('category') == $ch->slug || request('category') == (string)$ch->id);
                                        @endphp
                                        <div class="rounded-3 p-1 {{ ($isParentSelected || $isAnyChildSelected) ? 'bg-primary-subtle border border-primary-subtle' : 'hover-bg-light' }}">
                                            <label class="form-check-label d-flex align-items-center justify-content-between p-1 cursor-pointer w-100 mb-0" style="font-size: 13px;">
                                                <span class="d-flex align-items-center gap-2">
                                                    <input type="radio" name="category" value="{{ $category->slug }}" onchange="this.form.submit()" 
                                                           {{ $isParentSelected ? 'checked' : '' }} class="form-check-input mt-0">
                                                    <span class="text-dark fw-bold text-truncate" style="max-width: 145px;" title="{{ $category->name }}">{{ $category->name }}</span>
                                                </span>
                                                <span class="badge bg-white text-muted border px-1.5 py-0.5 fw-semibold" style="font-size: 10.5px;">@bn($category->books_count)</span>
                                            </label>

                                            @if($hasChildren)
                                                <div class="d-flex flex-column gap-1 ps-3.5 pe-1 py-1 border-start border-2 border-primary-subtle ms-2 mt-0.5">
                                                    @foreach($category->children as $child)
                                                        @php $isChildSelected = request('category') == $child->slug || request('category') == (string)$child->id; @endphp
                                                        <label class="form-check-label d-flex align-items-center justify-content-between p-1 rounded-2 cursor-pointer {{ $isChildSelected ? 'bg-primary text-white' : 'hover-bg-light text-muted' }}" style="font-size: 12px;">
                                                            <span class="d-flex align-items-center gap-1.5">
                                                                <input type="radio" name="category" value="{{ $child->slug }}" onchange="this.form.submit()" 
                                                                       {{ $isChildSelected ? 'checked' : '' }} class="form-check-input mt-0" style="width: 13px; height: 13px;">
                                                                <span class="text-truncate {{ $isChildSelected ? 'text-white fw-bold' : 'text-dark' }}" style="max-width: 125px;" title="{{ $child->name }}">{{ $child->name }}</span>
                                                            </span>
                                                            @if(isset($child->books_count) && $child->books_count > 0)
                                                                <span class="badge {{ $isChildSelected ? 'bg-white text-primary' : 'bg-light text-muted border' }} px-1 py-0.5" style="font-size: 9.5px;">@bn($child->books_count)</span>
                                                            @endif
                                                        </label>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            @endif

                            <!-- Authors Filter -->
                            @if(isset($sidebarAuthors) && $sidebarAuthors->isNotEmpty())
                            <div class="mb-3 pt-2.5 border-top">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <label class="form-label small fw-bold text-dark text-uppercase mb-0" style="font-size: 0.8rem;">
                                        <i class="fas fa-feather-pointed text-info me-1"></i> লেখক
                                    </label>
                                    <span class="badge bg-light text-muted border" style="font-size: 10px;">{{ $sidebarAuthors->count() }}জন</span>
                                </div>
                                <div class="d-flex flex-column gap-1 overflow-y-auto custom-scrollbar pe-1" style="max-height: 220px;">
                                    @foreach($sidebarAuthors as $author)
                                    <label class="form-check-label d-flex align-items-center justify-content-between p-1.5 rounded-2 hover-bg-light cursor-pointer" style="font-size: 13px;">
                                        <span class="d-flex align-items-center gap-2">
                                            <input type="radio" name="author" value="{{ $author->slug }}" onchange="this.form.submit()" 
                                                   {{ request('author') == $author->slug || request('author') == $author->id ? 'checked' : '' }} class="form-check-input mt-0">
                                            <span class="text-dark fw-medium text-truncate" style="max-width: 150px;" title="{{ $author->name }}">{{ $author->name }}</span>
                                        </span>
                                        <span class="badge bg-light text-muted border px-1.5 py-0.5 fw-semibold" style="font-size: 11px;">@bn($author->books_count)</span>
                                    </label>
                                    @endforeach
                                </div>
                            </div>
                            @endif

                            <!-- Format & Binding Filter -->
                            <div class="mb-3 pt-2 border-top">
                                <label class="form-label small fw-semibold text-muted mb-2 text-uppercase" style="font-size: 0.75rem;">
                                    <i class="fa-solid fa-book-bookmark text-primary me-1"></i> বাঁধাই ও ফরম্যাট
                                </label>
                                <div class="d-flex flex-column gap-1">
                                    <label class="form-check-label d-flex align-items-center justify-content-between p-1 rounded hover-bg-light cursor-pointer small">
                                        <span class="d-flex align-items-center gap-2">
                                            <input type="radio" name="format" value="" onchange="this.form.submit()" {{ !request('format') ? 'checked' : '' }} class="form-check-input mt-0">
                                            <span class="text-secondary">সকল ফরম্যাট</span>
                                        </span>
                                    </label>
                                    <label class="form-check-label d-flex align-items-center justify-content-between p-1 rounded hover-bg-light cursor-pointer small">
                                        <span class="d-flex align-items-center gap-2">
                                            <input type="radio" name="format" value="hardcover" onchange="this.form.submit()" {{ request('format') === 'hardcover' ? 'checked' : '' }} class="form-check-input mt-0">
                                            <span class="text-secondary">হার্ডকভার</span>
                                        </span>
                                        <span class="badge bg-light text-muted border small">হার্ডকভার</span>
                                    </label>
                                    <label class="form-check-label d-flex align-items-center justify-content-between p-1 rounded hover-bg-light cursor-pointer small">
                                        <span class="d-flex align-items-center gap-2">
                                            <input type="radio" name="format" value="paperback" onchange="this.form.submit()" {{ request('format') === 'paperback' ? 'checked' : '' }} class="form-check-input mt-0">
                                            <span class="text-secondary">পেপারব্যাক</span>
                                        </span>
                                        <span class="badge bg-light text-muted border small">পেপারব্যাক</span>
                                    </label>
                                    <label class="form-check-label d-flex align-items-center justify-content-between p-1 rounded hover-bg-light cursor-pointer small">
                                        <span class="d-flex align-items-center gap-2">
                                            <input type="radio" name="format" value="ebook" onchange="this.form.submit()" {{ request('format') === 'ebook' ? 'checked' : '' }} class="form-check-input mt-0">
                                            <span class="text-secondary">ডিজিটাল ই-বুক</span>
                                        </span>
                                        <span class="badge bg-light text-muted border small">Ebook</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Discount Filter -->
                            <div class="mb-3 pt-2 border-top">
                                <label class="form-label small fw-semibold text-muted mb-2 text-uppercase" style="font-size: 0.75rem;">
                                    <i class="fa-solid fa-tags text-danger me-1"></i> বিশেষ ছাড়
                                </label>
                                <div class="d-flex flex-column gap-1">
                                    <label class="form-check-label d-flex align-items-center justify-content-between p-1 rounded hover-bg-light cursor-pointer small">
                                        <span class="d-flex align-items-center gap-2">
                                            <input type="radio" name="discount_min" value="30" onchange="this.form.submit()" {{ request('discount_min') == '30' ? 'checked' : '' }} class="form-check-input mt-0">
                                            <span class="text-danger fw-semibold">৩০% বা তদূর্ধ্ব ছাড়</span>
                                        </span>
                                    </label>
                                    <label class="form-check-label d-flex align-items-center justify-content-between p-1 rounded hover-bg-light cursor-pointer small">
                                        <span class="d-flex align-items-center gap-2">
                                            <input type="radio" name="discount_min" value="20" onchange="this.form.submit()" {{ request('discount_min') == '20' ? 'checked' : '' }} class="form-check-input mt-0">
                                            <span class="text-secondary">২০% বা তদূর্ধ্ব ছাড়</span>
                                        </span>
                                    </label>
                                </div>
                            </div>

                        </div>
                    </form>
                </aside>

                <!-- Right Books Grid -->
                <main class="col-lg-9 col-12">
                    <div class="card p-3 p-md-4 mb-4 border-0 shadow-sm rounded-4 bg-white">
                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3 pb-2 border-bottom">
                            <div class="d-flex align-items-center gap-2">
                                <h1 class="h5 fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                    
                                    {{ $activeFilterTitle ?? 'বইয়ের তালিকা' }}
                                    @if(isset($books) && $books instanceof \Illuminate\Pagination\LengthAwarePaginator)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill ms-1 px-2.5 py-1" style="font-size: 12px;">@bn($books->total())টি বই</span>
                                    @endif
                                </h1>
                            </div>

                            <div class="d-flex align-items-center gap-2">
                                <label for="sort" class="small text-muted text-nowrap fw-semibold">সাজান:</label>
                                @php $currentSort = request('sort', ''); @endphp
                                <select name="sort" id="sort" form="filter-form" onchange="document.getElementById('filter-form').submit()" 
                                        class="form-select form-select-sm rounded-pill border shadow-sm px-3">
                                    @if(!empty($rawSearch))
                                        <option value="relevance" {{ in_array($currentSort, ['', 'relevance'], true) ? 'selected' : '' }}>সবচেয়ে মিল</option>
                                    @endif
                                    <option value="latest" {{ $currentSort == 'latest' || ($currentSort == '' && empty($rawSearch)) ? 'selected' : '' }}>নতুন বই</option>
                                    <option value="bestselling" {{ $currentSort == 'bestselling' ? 'selected' : '' }}>সর্বাধিক বিক্রিত</option>
                                    <option value="price_low" {{ $currentSort == 'price_low' ? 'selected' : '' }}>মূল্য: কম থেকে বেশি</option>
                                    <option value="price_high" {{ $currentSort == 'price_high' ? 'selected' : '' }}>মূল্য: বেশি থেকে কম</option>
                                </select>
                            </div>
                        </div>

                        @if(!empty($rawSearch) && $searchScope !== 'all')
                            @php $scopeName = ['books' => 'বই', 'authors' => 'লেখক', 'publishers' => 'প্রকাশক', 'ebooks' => 'ই-বুক', 'categories' => 'ক্যাটাগরি'][$searchScope]; @endphp
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small">
                                <span class="badge bg-light text-dark border rounded-pill px-3 py-2">শুধু {{ $scopeName }} থেকে খোঁজা হয়েছে</span>
                                <a href="{{ route('search', ['q' => $rawSearch]) }}" class="fw-semibold text-decoration-none">সব জায়গায় খুঁজুন</a>
                            </div>
                        @endif

                        @if($matchedPublishers->isNotEmpty())
                            <div class="p-2.5 rounded-3 bg-light border mb-3">
                                <div class="small fw-bold text-muted mb-2">সংশ্লিষ্ট প্রকাশক:</div>
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach($matchedPublishers as $mPub)
                                        <a href="{{ route('publishers.show', $mPub->slug ?: $mPub->id) }}" class="btn btn-sm btn-white border rounded-pill px-3 py-1 fw-semibold text-dark d-inline-flex align-items-center gap-2">
                                            <span>{{ $mPub->name }}</span>
                                            <span class="badge bg-secondary-subtle text-secondary rounded-pill small">@bn($mPub->books_count)টি বই</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if($matchedProducts->isNotEmpty())
                            <section class="mb-4 p-3 rounded-4 bg-white border" id="foundProducts">
                                <h2 class="h6 fw-bold mb-3">পণ্য (@bn($matchedProducts->count())টি)</h2>
                                <div class="sf-found">@foreach($matchedProducts as $product)@include('frontend.products.partials.product-card', ['product' => $product])@endforeach</div>
                            </section>
                        @endif
                        {{-- Cross-Entity Matches: Site Pages / Categories / Authors / Ideapatra Blog --}}
                        @if((isset($matchedPages) && count($matchedPages) > 0) || (isset($matchedCategories) && $matchedCategories->isNotEmpty()) || (isset($matchedAuthors) && $matchedAuthors->isNotEmpty()) || (isset($matchedBlogPosts) && $matchedBlogPosts->isNotEmpty()))
                            <div class="mb-4 d-flex flex-column gap-3">

                                {{-- Matched Site Pages & Navigation Guides --}}
                                @if(isset($matchedPages) && count($matchedPages) > 0)
                                    <div class="p-3 rounded-4 bg-white border shadow-2xs">
                                        <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                                            <div class="fw-bold text-dark small d-flex align-items-center gap-1.5">
                                                <i class="fa-solid fa-file-lines text-primary"></i> 
                                                <span>সংশ্লিষ্ট পেজ ও নির্দেশিকা (@bn(count($matchedPages))টি)</span>
                                            </div>
                                            <span class="badge bg-light text-dark border rounded-pill px-2 py-0.5" style="font-size: 11px;">সাইট নেভিগেশন</span>
                                        </div>
                                        <div class="row g-2">
                                            @foreach(array_slice($matchedPages, 0, 4) as $mPage)
                                                <div class="col-md-6 col-12">
                                                    <a href="{{ $mPage['url'] }}" class="d-flex align-items-center gap-2.5 p-2.5 bg-light bg-opacity-75 rounded-3 border text-decoration-none shadow-2xs hover-lift h-100">
                                                        <div class="rounded-circle bg-white shadow-2xs border text-primary d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px; font-size: 14px;">
                                                            <i class="fa-solid {{ $mPage['icon'] ?? 'fa-file-lines' }}"></i>
                                                        </div>
                                                        <div class="flex-grow-1 min-w-0">
                                                            <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                                                <span class="fw-bold text-dark text-truncate small">{{ $mPage['title'] }}</span>
                                                                @if(!empty($mPage['category']))
                                                                    <span class="badge bg-white text-secondary border rounded-pill px-1.5 py-0.2" style="font-size: 9px;">{{ $mPage['category'] }}</span>
                                                                @endif
                                                            </div>
                                                            @if(!empty($mPage['description']))
                                                                <div class="text-muted text-truncate" style="font-size: 11px;">{{ $mPage['description'] }}</div>
                                                            @endif
                                                        </div>
                                                        <span class="btn btn-sm btn-primary rounded-pill px-2.5 py-1 text-white flex-shrink-0 ms-1 d-none d-sm-inline-block" style="font-size: 10.5px;">প্রবেশ করুন →</span>
                                                    </a>
                                                </div>
                                            @endforeach
                                        </div>
                                        @if(count($matchedPages) > 4)
                                            <details class="mt-2">
                                                <summary class="small fw-semibold text-primary" style="cursor: pointer;">বাকি @bn(count($matchedPages) - 4)টি পেজ দেখুন</summary>
                                                <div class="d-flex flex-wrap gap-2 mt-2">
                                                    @foreach(array_slice($matchedPages, 4) as $morePage)
                                                        <a href="{{ $morePage['url'] }}" class="btn btn-sm btn-white border rounded-pill text-dark">{{ $morePage['title'] }}</a>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endif
                                    </div>
                                @endif
                                
                                {{-- Matched Categories --}}
                                @if(isset($matchedCategories) && $matchedCategories->isNotEmpty())
                                    <div class="p-2.5 rounded-3 bg-light border">
                                        <div class="small fw-bold text-muted mb-2 d-flex align-items-center gap-1.5">
                                            <i class="fa-solid fa-folder-open text-warning"></i> সংশ্লিষ্ট বিষয় / ক্যাটাগরি:
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            @foreach($matchedCategories as $mCat)
                                                <a href="{{ route('book.index', ['category' => $mCat->slug]) }}" class="btn btn-sm btn-white border rounded-pill px-3 py-1 shadow-2xs fw-semibold text-dark text-decoration-none d-inline-flex align-items-center gap-1.5 hover-primary">
                                                    <span>{{ $mCat->name }}</span>
                                                    <span class="badge bg-secondary-subtle text-secondary rounded-pill small">{{ $mCat->books_count ?? 0 }}</span>
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                {{-- Matched Authors --}}
                                @if(isset($matchedAuthors) && $matchedAuthors->isNotEmpty())
                                    <div class="p-2.5 rounded-3 bg-light border">
                                        <div class="small fw-bold text-muted mb-2 d-flex align-items-center gap-1.5">
                                            <i class="fa-solid fa-feather text-success"></i> সংশ্লিষ্ট লেখক:
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            @foreach($matchedAuthors as $mAuth)
                                                <a href="{{ route('book.index', ['author' => $mAuth->slug]) }}" class="btn btn-sm btn-white border rounded-pill px-3 py-1 shadow-2xs fw-semibold text-dark text-decoration-none d-inline-flex align-items-center gap-1.5 hover-primary">
                                                    <i class="fa-solid fa-user small text-muted"></i>
                                                    <span>{{ $mAuth->name }}</span>
                                                    <span class="badge bg-secondary-subtle text-secondary rounded-pill small">{{ $mAuth->books_count ?? 0 }}টি বই</span>
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                {{-- Matched Published Writings, Ideapatra Articles, Webzines & Research Papers --}}
                                @php
                                    $hasWritings = (isset($matchedBlogPosts) && $matchedBlogPosts->isNotEmpty()) || 
                                                   (isset($matchedWebzineArticles) && $matchedWebzineArticles->isNotEmpty()) || 
                                                   (isset($matchedResearchPapers) && $matchedResearchPapers->isNotEmpty());
                                    $totalWritings = ($matchedBlogPosts->count() ?? 0) + ($matchedWebzineArticles->count() ?? 0) + ($matchedResearchPapers->count() ?? 0);
                                @endphp

                                @if($hasWritings)
                                    <div class="p-3 rounded-4 bg-primary-subtle bg-opacity-25 border border-primary-subtle">
                                        <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom border-primary-subtle">
                                            <div class="fw-bold text-primary small d-flex align-items-center gap-1.5">
                                                <i class="fa-solid fa-newspaper"></i> সংশ্লিষ্ট প্রকাশিত লেখা ও প্রবন্ধ (@bn($totalWritings)টি)
                                            </div>
                                            @if(Route::has('blog.index'))
                                                <a href="{{ route('blog.index', ['q' => request('q') ?: request('search')]) }}" class="small fw-semibold text-decoration-none text-primary">সকল লেখা দেখুন →</a>
                                            @endif
                                        </div>
                                        <div class="row g-2">
                                            {{-- Blog Posts / Ideapatra --}}
                                            @if(isset($matchedBlogPosts))
                                                @foreach($matchedBlogPosts as $mPost)
                                                    <div class="col-md-6 col-12">
                                                        <a href="{{ route('blog.show', $mPost->slug) }}" class="d-flex align-items-center gap-2.5 p-2 bg-white rounded-3 border text-decoration-none shadow-2xs hover-lift h-100">
                                                            <div class="rounded-2 bg-light d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; overflow: hidden;">
                                                                @if(!empty($mPost->featured_image))
                                                                    <img src="{{ asset('storage/' . $mPost->featured_image) }}" alt="{{ $mPost->title }}" style="width: 100%; height: 100%; object-fit: cover;" onerror="this.onerror=null;this.parentElement.innerHTML='<i class=\'fa-solid fa-newspaper text-muted fs-5\'></i>';">
                                                                @else
                                                                    <i class="fa-solid fa-newspaper text-muted fs-5"></i>
                                                                @endif
                                                            </div>
                                                            <div class="flex-grow-1 min-w-0">
                                                                <div class="fw-semibold text-dark text-truncate small">{{ $mPost->title }}</div>
                                                                <div class="text-muted" style="font-size: 11px;">
                                                                    <span><i class="fa-solid fa-user-pen me-0.5 opacity-75"></i> {{ $mPost->author?->name ?: ($mPost->owner_name ?: 'আইডিয়াপত্র লেখক') }}</span>
                                                                    <span class="opacity-50">•</span>
                                                                    <span class="badge bg-info bg-opacity-10 text-info px-1.5 py-0.2 rounded-pill" style="font-size: 9px;">{{ $mPost->category?->name ?: 'আইডিয়াপত্র' }}</span>
                                                                </div>
                                                            </div>
                                                            <i class="fa-solid fa-chevron-right text-muted small me-1"></i>
                                                        </a>
                                                    </div>
                                                @endforeach
                                            @endif

                                            {{-- Webzine Articles --}}
                                            @if(isset($matchedWebzineArticles))
                                                @foreach($matchedWebzineArticles as $mWArt)
                                                    @php $wSlug = $mWArt->webzine?->slug ?: $mWArt->webzine_id; @endphp
                                                    <div class="col-md-6 col-12">
                                                        <a href="{{ Route::has('webzine.read') ? route('webzine.read', $wSlug) . '#page-' . ($mWArt->page_number ?: 1) : url('/webzines/' . $wSlug) }}" class="d-flex align-items-center gap-2.5 p-2 bg-white rounded-3 border text-decoration-none shadow-2xs hover-lift h-100">
                                                            <div class="rounded-2 bg-light d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; overflow: hidden;">
                                                                <i class="fa-solid fa-book-journal-whills text-info fs-5"></i>
                                                            </div>
                                                            <div class="flex-grow-1 min-w-0">
                                                                <div class="fw-semibold text-dark text-truncate small">{{ $mWArt->title }}</div>
                                                                <div class="text-muted" style="font-size: 11px;">
                                                                    <span>{{ $mWArt->author_name ?: 'ওয়েবজিন লেখক' }}</span>
                                                                    <span class="opacity-50">•</span>
                                                                    <span class="badge bg-warning bg-opacity-15 text-dark px-1.5 py-0.2 rounded-pill" style="font-size: 9px;">ওয়েবজিন</span>
                                                                </div>
                                                            </div>
                                                            <i class="fa-solid fa-chevron-right text-muted small me-1"></i>
                                                        </a>
                                                    </div>
                                                @endforeach
                                            @endif

                                            {{-- Research Papers --}}
                                            @if(isset($matchedResearchPapers))
                                                @foreach($matchedResearchPapers as $mRPaper)
                                                    <div class="col-md-6 col-12">
                                                        <a href="{{ Route::has('research.show') ? route('research.show', $mRPaper->slug ?: $mRPaper->id) : url('/research/' . ($mRPaper->slug ?: $mRPaper->id)) }}" class="d-flex align-items-center gap-2.5 p-2 bg-white rounded-3 border text-decoration-none shadow-2xs hover-lift h-100">
                                                            <div class="rounded-2 bg-light d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; overflow: hidden;">
                                                                <i class="fa-solid fa-flask text-success fs-5"></i>
                                                            </div>
                                                            <div class="flex-grow-1 min-w-0">
                                                                <div class="fw-semibold text-dark text-truncate small">{{ $mRPaper->title }}</div>
                                                                <div class="text-muted" style="font-size: 11px;">
                                                                    <span>{{ $mRPaper->author?->name ?: 'গবেষক' }}</span>
                                                                    <span class="opacity-50">•</span>
                                                                    <span class="badge bg-success bg-opacity-10 text-success px-1.5 py-0.2 rounded-pill" style="font-size: 9px;">গবেষণাপত্র</span>
                                                                </div>
                                                            </div>
                                                            <i class="fa-solid fa-chevron-right text-muted small me-1"></i>
                                                        </a>
                                                    </div>
                                                @endforeach
                                            @endif
                                        </div>
                                    </div>
                                @endif

                            </div>
                        @endif

                        <!-- Books Grid -->
                        <div class="row row-cols-2 row-cols-sm-3 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-2.5 g-md-3">
                            @forelse($books as $book)
                                <div class="col">
                                    @include('book::frontend.partials.book-card', ['book' => $book])
                                </div>
                            @empty
                                <div class="col-12 w-100 text-center py-5">
                                    <div class="fs-1 text-muted mb-2 opacity-50"><i class="fa-solid fa-book-open"></i></div>
                                    <h5 class="fw-bold text-dark mb-1">এই ক্যাটাগরিতে কোনো বই পাওয়া যায়নি</h5>
                                    <p class="text-muted small mb-3">শীঘ্রই এই বিষয়ে নতুন বই যুক্ত হবে। আপনি অন্যান্য বিষয় বা সকল বই দেখতে পারেন।</p>
                                    <a href="{{ route('book.index') }}" class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm">সকল বই দেখুন</a>
                                </div>
                            @endforelse
                        </div>

                        <!-- Pagination -->
                        @if(isset($books) && $books instanceof \Illuminate\Pagination\LengthAwarePaginator && $books->hasPages())
                            <div class="d-flex justify-content-center mt-4 pt-3 border-top">
                                {{ $books->appends(request()->query())->links() }}
                            </div>
                        @endif
                    </div>
                </main>

            </div>

        @else
            <!-- ══ 4. SLIDING CATEGORY & COLLECTION CAROUSELS (MATCHING HOMEPAGE) ══════ -->
            <div class="d-flex flex-column gap-4">

                {{-- Shelf 1: FLASH SALES (ফ্ল্যাশ সেলস স্লাইডিং রো) --}}
                @if(isset($flashSales) && $flashSales->isNotEmpty())
                <div class="shelf card p-3 p-md-4 border-0 shadow-sm rounded-4 bg-white position-relative" style="border: 1px solid #f1f5f9 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <h4 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: clamp(1.05rem, 2.5vw, 1.35rem);">
                                <span>ফ্ল্যাশ সেলস</span>
                            </h4>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('flashSaleSlider', -1)" title="পূর্ববর্তী">
                                <i class="fa-solid fa-chevron-left text-secondary" style="font-size: 11px;"></i>
                            </button>
                            <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('flashSaleSlider', 1)" title="পরবর্তী">
                                <i class="fa-solid fa-chevron-right text-secondary" style="font-size: 11px;"></i>
                            </button>
                            <a href="{{ route('book.index', ['discount_min' => '20']) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-bold ms-1" style="font-size: 0.80rem;">
                                সব দেখুন <i class="fa-solid fa-arrow-right ms-0.5"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="idea-slider-wrapper position-relative">
                        <div class="idea-book-slider" id="flashSaleSlider">
                            @foreach($flashSales as $book)
                                <div class="idea-slider-item">
                                    @include('book::frontend.partials.book-card', ['book' => $book])
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endif

                {{-- Shelf 2: BEST SELLERS (সর্বাধিক বিক্রিত বই স্লাইডিং রো) --}}
                @if(isset($recentlySold) && $recentlySold->isNotEmpty())
                <div class="shelf card p-3 p-md-4 border-0 shadow-sm rounded-4 bg-white position-relative" style="border: 1px solid #f1f5f9 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <h4 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: clamp(1.05rem, 2.5vw, 1.35rem);">
                                <span>সর্বাধিক বিক্রিত বই</span>
                            </h4>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('bestsellerSlider', -1)" title="পূর্ববর্তী">
                                <i class="fa-solid fa-chevron-left text-secondary" style="font-size: 11px;"></i>
                            </button>
                            <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('bestsellerSlider', 1)" title="পরবর্তী">
                                <i class="fa-solid fa-chevron-right text-secondary" style="font-size: 11px;"></i>
                            </button>
                            <a href="{{ route('book.index', ['sort' => 'bestselling']) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-bold ms-1" style="font-size: 0.80rem;">
                                সব দেখুন <i class="fa-solid fa-arrow-right ms-0.5"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="idea-slider-wrapper position-relative">
                        <div class="idea-book-slider" id="bestsellerSlider">
                            @foreach($recentlySold as $book)
                                <div class="idea-slider-item">
                                    @include('book::frontend.partials.book-card', ['book' => $book])
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endif

                {{-- Shelf 3: NEW RELEASES (নতুন বই স্লাইডিং রো) --}}
                @if(isset($newArrivals) && $newArrivals->isNotEmpty())
                <div class="shelf card p-3 p-md-4 border-0 shadow-sm rounded-4 bg-white position-relative" style="border: 1px solid #f1f5f9 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <h4 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: clamp(1.05rem, 2.5vw, 1.35rem);">
                                <span>নতুন প্রকাশিত বই</span>
                            </h4>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('newArrivalsSlider', -1)" title="পূর্ববর্তী">
                                <i class="fa-solid fa-chevron-left text-secondary" style="font-size: 11px;"></i>
                            </button>
                            <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('newArrivalsSlider', 1)" title="পরবর্তী">
                                <i class="fa-solid fa-chevron-right text-secondary" style="font-size: 11px;"></i>
                            </button>
                            <a href="{{ route('book.index', ['sort' => 'latest']) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-bold ms-1" style="font-size: 0.80rem;">
                                সব দেখুন <i class="fa-solid fa-arrow-right ms-0.5"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="idea-slider-wrapper position-relative">
                        <div class="idea-book-slider" id="newArrivalsSlider">
                            @foreach($newArrivals as $book)
                                <div class="idea-slider-item">
                                    @include('book::frontend.partials.book-card', ['book' => $book])
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endif

                {{-- Shelves 4+: DYNAMIC CATEGORY SHELVES (ক্যাটাগরি অনুযায়ী স্লাইডিং রো) --}}
                @if(isset($dynamicCategories) && $dynamicCategories->isNotEmpty())
                    @php
                        $menuCount = collect($menuSubjects)->pluck('count', 'slug');
                        $allCats = \App\Support\SiteMenu::all();
                        $shelves = $dynamicCategories->groupBy(fn ($c) => \App\Support\SiteMenu::key($c->name))
                            ->map(fn ($same) => tap($same->first(fn ($c) => isset($menuCount[$c->slug])) ?? $same->first(), fn ($c) => $c->shelf_count = (int) ($menuCount[$c->slug] ?? $same->sum('books_count'))))
                            ->filter(fn ($c) => $c->shelf_count >= 4)->sortByDesc('shelf_count')->values();
                        $shelves = $shelves->take(12);
                    @endphp
                    @foreach($shelves as $cat)
                        @php
                            $allCatIds = \App\Support\SiteMenu::idsFor($cat, $allCats);
                            $catBooks = \Modules\Book\Models\Book::with(['authors', 'category'])
                                ->withAvg('reviews', 'rating')
                                ->withCount('reviews')
                                ->where('is_active', true)
                                ->whereIn('category_id', $allCatIds)
                                ->latest('id')
                                ->take(12)
                                ->get();
                            $catSliderId = 'catSlider_' . $cat->id;
                        @endphp
                        @if($catBooks->isNotEmpty())
                        <div class="shelf card p-3 p-md-4 border-0 shadow-sm rounded-4 bg-white position-relative" style="border: 1px solid #f1f5f9 !important;">
                            <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom">
                                <div class="d-flex align-items-center gap-2">
                                    <div>
                                        <h4 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: clamp(1.05rem, 2.5vw, 1.35rem);">
                                            <span>{{ $cat->name }}</span>
                                            <span class="badge bg-light text-muted border rounded-pill px-2 py-0.5 small fw-normal d-none d-sm-inline">@bn($cat->shelf_count)টি বই</span>
                                        </h4>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('{{ $catSliderId }}', -1)" title="পূর্ববর্তী">
                                        <i class="fa-solid fa-chevron-left text-secondary" style="font-size: 11px;"></i>
                                    </button>
                                    <button type="button" class="shelf-arrow btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('{{ $catSliderId }}', 1)" title="পরবর্তী">
                                        <i class="fa-solid fa-chevron-right text-secondary" style="font-size: 11px;"></i>
                                    </button>
                                    <a href="{{ route('book.index', ['category' => $cat->slug]) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-bold ms-1" style="font-size: 0.80rem;">
                                        সব দেখুন <i class="fa-solid fa-arrow-right ms-0.5"></i>
                                    </a>
                                </div>
                            </div>
                            
                            <div class="idea-slider-wrapper position-relative">
                                <div class="idea-book-slider" id="{{ $catSliderId }}">
                                    @foreach($catBooks as $book)
                                        <div class="idea-slider-item">
                                            @include('book::frontend.partials.book-card', ['book' => $book])
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @endif
                    @endforeach

                    <div class="card p-3 p-md-4 border-0 shadow-sm rounded-4 bg-white" id="all-subjects">
                        <h2 class="h5 fw-bold mb-3">সব বিষয়</h2>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($menuSubjects as $chip)
                                <a class="subject-chip" href="{{ route('book.index', ['category' => $chip['slug']]) }}">{{ $chip['name'] }} <small>@bn($chip['count'])</small></a>
                                @foreach($chip['children'] as $sub)
                                    <a class="subject-chip" href="{{ route('book.index', ['category' => $sub['slug']]) }}">{{ $sub['name'] }} <small>@bn($sub['count'])</small></a>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endif

            </div>
        @endif

    </div>
</div>

{{-- Slider Navigation & Dynamic Pill Bar Script --}}
@push('scripts')
<script>
function scrollPillSlider(direction) {
    const track = document.getElementById('categoryPillTrack');
    if (!track) return;
    const scrollAmount = (track.clientWidth * 0.65) * direction;
    track.scrollBy({ left: scrollAmount, behavior: 'smooth' });
}

function scrollIdeaSlider(sliderId, direction) {
    const slider = document.getElementById(sliderId);
    if (!slider) return;
    const scrollDistance = (slider.clientWidth * 0.75) * direction;
    slider.scrollBy({
        left: scrollDistance,
        behavior: 'smooth'
    });
}

document.addEventListener('DOMContentLoaded', function() {
    // 1. Dynamic Top Pill Slider with Drag-to-Scroll
    const pillTrack = document.getElementById('categoryPillTrack');
    if (pillTrack) {
        let isDown = false;
        let startX;
        let scrollLeft;

        pillTrack.addEventListener('mousedown', (e) => {
            isDown = true;
            pillTrack.style.cursor = 'grabbing';
            startX = e.pageX - pillTrack.offsetLeft;
            scrollLeft = pillTrack.scrollLeft;
        });

        pillTrack.addEventListener('mouseleave', () => {
            isDown = false;
            pillTrack.style.cursor = 'grab';
        });

        pillTrack.addEventListener('mouseup', () => {
            isDown = false;
            pillTrack.style.cursor = 'grab';
        });

        pillTrack.addEventListener('mousemove', (e) => {
            if (!isDown) return;
            e.preventDefault();
            const x = e.pageX - pillTrack.offsetLeft;
            const walk = (x - startX) * 1.6;
            pillTrack.scrollLeft = scrollLeft - walk;
        });

        // Wheel horizontal scroll
        pillTrack.addEventListener('wheel', (e) => {
            if (e.deltaY !== 0) {
                e.preventDefault();
                pillTrack.scrollLeft += e.deltaY;
            }
        }, { passive: false });
    }

    // 2. Mouse drag for the book shelves (they move only when the reader moves them)
    document.querySelectorAll('.idea-book-slider').forEach((slider) => {
        let isDown = false;
        let startX;
        let scrollLeft;

        slider.addEventListener('mouseleave', () => {
            isDown = false;
            slider.classList.remove('active');
        });

        slider.addEventListener('mousedown', (e) => {
            isDown = true;
            slider.classList.add('active');
            startX = e.pageX - slider.offsetLeft;
            scrollLeft = slider.scrollLeft;
        });

        slider.addEventListener('mouseup', () => {
            isDown = false;
            slider.classList.remove('active');
        });

        slider.addEventListener('mousemove', (e) => {
            if (!isDown) return;
            e.preventDefault();
            const x = e.pageX - slider.offsetLeft;
            const walk = (x - startX) * 1.5;
            slider.scrollLeft = scrollLeft - walk;
        });

        const shelf = slider.closest('.shelf');
        const fit = () => shelf && shelf.classList.toggle('shelf-fits', slider.scrollWidth - slider.clientWidth <= 15);
        fit();
        window.addEventListener('resize', fit);
    });
});
</script>
@endpush

<style>
/* ══ IDEA SLIDER STYLING (100% IDENTICAL TO HOMEPAGE) ══ */
.idea-slider-wrapper {
    position: relative;
    width: 100%;
}
.idea-book-slider {
    display: flex;
    gap: 14px;
    overflow-x: auto;
    scroll-behavior: smooth;
    scrollbar-width: none;
    -ms-overflow-style: none;
    padding: 6px 2px;
    cursor: grab;
    user-select: none;
    -webkit-user-select: none;
}
.idea-book-slider:active {
    cursor: grabbing;
}
.idea-book-slider::-webkit-scrollbar {
    display: none;
}
.idea-slider-item {
    flex: 0 0 calc(16.666% - 13.5px);
    min-width: 180px;
    max-width: 220px;
    display: flex;
}
@media (max-width: 1200px) {
    .idea-slider-item {
        flex: 0 0 calc(20% - 13px);
        min-width: 165px;
    }
}
@media (max-width: 992px) {
    .idea-slider-item {
        flex: 0 0 calc(25% - 12px);
        min-width: 155px;
    }
}
@media (max-width: 768px) {
    .idea-slider-item {
        flex: 0 0 calc(33.333% - 10px);
        min-width: 145px;
    }
}
@media (max-width: 576px) {
    .idea-book-slider {
        gap: 8px !important;
        padding: 4px 1px !important;
    }
    .idea-slider-item {
        flex: 0 0 calc(50% - 4px) !important;
        min-width: 0 !important;
        max-width: calc(50% - 4px) !important;
    }
}

.pill-scroll-track::-webkit-scrollbar {
    display: none;
}
.pill-slider-btn {
    background: #ffffff !important;
    opacity: 0.95;
    transition: all 0.2s ease;
}
.pill-slider-btn:hover {
    transform: scale(1.1);
    box-shadow: 0 3px 10px rgba(0,0,0,0.15) !important;
}
</style>
@endsection

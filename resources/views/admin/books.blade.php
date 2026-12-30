@extends('layouts.admin')

@section('title', 'বই')
@section('heading', 'বই')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-books.css') }}?v={{ @filemtime(public_path('css/admin-books.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/quick-book-editor.css') }}?v={{ @filemtime(public_path('css/quick-book-editor.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/book-form.css') }}?v={{ @filemtime(public_path('css/book-form.css')) ?: 1 }}">
@endpush

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">বইয়ের তালিকা</li>
@endsection

@section('actions')
    <div class="bk-actions">
        <a href="{{ route('admin.content.create', 'books') }}" class="btn btn-primary bk-btn-main">যোগ করুন</a>
        <button type="button" class="btn btn-outline-primary bk-btn-main" data-bs-toggle="modal" data-bs-target="#genreManagerModal" title="জনরা যোগ বা বদল">জনরা</button>
        <button type="button" class="btn btn-success bk-btn-main" onclick="openQuickAddBookModal()" title="দ্রুত বই যোগ করুন">দ্রুত</button>
        <a href="{{ route('admin.books', ['mod_status' => 'pending', 'publisher_id' => 'registered']) }}" class="btn btn-warning bk-btn-main text-dark" title="পাবলিশার রিভিউ কিউ">
            পর্যালোচনা
            @if(($stats['publisher_pending'] ?? 0) > 0)
                <span class="badge bg-danger rounded-pill ms-1">{{ $stats['publisher_pending'] }}</span>
            @endif
        </a>
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary bk-btn-main dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 bk-more-menu">
                <li><a class="dropdown-item" href="{{ route('admin.categories') }}">বিভাগ</a></li>
                <li><a class="dropdown-item" href="{{ route('admin.books.print-labels') }}" target="_blank" rel="noopener">লেবেল</a></li>
                <li><button type="button" class="dropdown-item" onclick="syncAllBookSerials()" title="অনুপস্থিত সিরিয়াল (SKU) স্বয়ংক্রিয়ভাবে বসান">মিলিয়ে নিন</button></li>
                <li><button type="button" class="dropdown-item" onclick="exportBooksToCSV()">নামান</button></li>
                <li><button type="button" class="dropdown-item" onclick="window.print()">প্রিন্ট</button></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="{{ route('book.index') }}" target="_blank" rel="noopener">দোকান</a></li>
            </ul>
        </div>
    </div>
@endsection

@section('content')
<div class="d-flex flex-column gap-3">


    {{-- ========================================================================= --}}
    {{-- ========================================================================= --}}
    {{-- 1. KPI SUMMARY STRIP (Book & Publisher Inventory Metrics)                 --}}
    {{-- ========================================================================= --}}
    <div class="bk-kpis">
        @php
            $noFilter = !request()->hasAny(['stock', 'discount_only', 'is_active', 'mod_status', 'publisher_id']);
            $kpis = [
                ['Total',     $stats['total'] ?? 0,             route('admin.books'),                                                                                                   $noFilter, 'primary'],
                ['Publisher review', $stats['publisher_pending'] ?? 0, route('admin.books', ['mod_status' => 'pending', 'publisher_id' => 'registered']),                                    request('publisher_id') === 'registered' && request('mod_status') === 'pending', 'indigo'],
                ['Pending',   $stats['pending'] ?? 0,           route('admin.books', array_merge(request()->except(['mod_status', 'page']), ['mod_status' => 'pending'])),             request('mod_status') === 'pending' && request('publisher_id') !== 'registered', 'warning'],
                ['Live',      $stats['active'] ?? 0,            route('admin.books', array_merge(request()->except(['is_active', 'mod_status', 'page']), ['is_active' => '1'])),       request('is_active') === '1', 'success'],
                ['Pre-order', $stats['pre_order'] ?? 0,         route('admin.books', array_merge(request()->except(['stock', 'page']), ['stock' => 'pre_order'])),                      request('stock') === 'pre_order', 'info'],
                ['Stock',     ($stats['low_stock'] ?? 0) + ($stats['out_stock'] ?? 0), route('admin.books', array_merge(request()->except(['stock', 'page']), ['stock' => 'attention'])), in_array(request('stock'), ['low', 'out', 'attention'], true), 'danger'],
            ];
        @endphp
        @foreach($kpis as [$kLabel, $kValue, $kUrl, $kActive, $kTone])
            <a href="{{ $kUrl }}" class="bk-kpi bk-kpi--{{ $kTone }} {{ $kActive ? 'is-active' : '' }}">
                <span class="bk-kpi__label">{{ $kLabel }}</span>
                <span class="bk-kpi__value">{{ number_format($kValue) }}</span>
            </a>
        @endforeach
    </div>

    {{-- Codes two books share (made before codes were checked): one click repairs them --}}
    @php
        $dupCodes = \App\Services\BarcodeService::duplicateCodes();
        $dupCount = count($dupCodes['sku']) + count($dupCodes['idea_serial_no']);
    @endphp
    @if($dupCount > 0)
        <div class="bk-notice" role="status" id="bkDupNotice">
            <span class="bk-dot bk-dot--bad is-pulse" aria-hidden="true"></span>
            <div class="bk-notice__text">
                <b>{{ $dupCount }}টি কোড একাধিক বইয়ে আছে</b>
                <span>{{ collect($dupCodes['sku'])->merge($dupCodes['idea_serial_no'])->take(6)->implode(', ') }}{{ $dupCount > 6 ? ' …' : '' }} — বারকোড স্ক্যানে ভুল বই আসতে পারে। পুরোনো বই কোড রাখবে, নতুনটি নতুন কোড পাবে।</span>
            </div>
            <button type="button" class="btn btn-sm btn-danger bk-notice__btn" onclick="syncAllBookSerials(this)">এখনই ঠিক করুন</button>
        </div>
    @endif


    {{-- ========================================================================= --}}
    {{-- 2. ADVANCED DYNAMIC SEARCH ENGINE & MULTI-FILTER TOOLBAR                   --}}
    {{-- ========================================================================= --}}
    <div class="adm-card p-3 shadow-sm border-0">
        <form action="{{ route('admin.books') }}" method="GET" id="booksFilterForm" class="d-flex flex-column gap-2" role="search">
            @php
                $advKeys = ['publisher_id', 'author_id', 'category_id', 'mod_status', 'stock', 'cover_type', 'is_active', 'discount_only', 'missing'];
                $advCount = collect($advKeys)->filter(fn ($k) => request()->filled($k))->count();
            @endphp

            {{-- Row 1: big search + filters toggle + sort --}}
            <div class="bk-searchrow">
                <div class="bk-search">
                    <input type="search" name="search" id="bookSearchInput" value="{{ request('search') }}"
                           class="form-control bk-search__input" enterkeyhint="search" autocomplete="off" inputmode="search"
                           placeholder="বই খুঁজুন…" aria-label="বই খুঁজুন">
                    <input type="hidden" name="letter" id="fLetter" value="{{ $letter }}">
                    <button type="button" class="bk-search__clear {{ request('search') ? '' : 'd-none' }}" id="bookSearchClear" aria-label="খোঁজা মুছুন">&times;</button>
                    <button type="submit" class="btn btn-primary bk-search__go" id="bookSearchBtn">খুঁজুন</button>
                </div>
                <button type="button" class="btn btn-outline-secondary bk-filter-toggle" data-bs-toggle="collapse" data-bs-target="#bkAdvFilters" aria-expanded="{{ $advCount ? 'true' : 'false' }}" aria-controls="bkAdvFilters">
                    বাছাই @if($advCount)<span class="badge bg-primary rounded-pill ms-1">{{ $advCount }}</span>@endif
                </button>
                @php
                    $isIdeaPub = in_array(request('publisher_id'), ['idea', '2', 'in_house'], true);
                    $sortSel = request()->filled('sort') ? $sort : (($isIdeaPub && !request()->filled('search')) ? 'idea_serial_asc' : $sort);
                @endphp
                <select name="sort" id="fSort" class="form-select bk-sort" data-explicit="{{ request()->filled('sort') ? 1 : 0 }}" onchange="this.dataset.explicit=1; submitFilterForm()" aria-label="সাজানো">
                    @foreach(\App\Support\BookSearch::SORTS as $sKey => $sLabel)
                        @continue($sKey === 'relevance' && !request()->filled('search') && $sortSel !== 'relevance')
                        <option value="{{ $sKey }}" @selected($sortSel === $sKey)>{{ $sLabel }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Row 2: one-tap quick chips --}}
            <div class="bk-chips" id="bkChips" role="group" aria-label="দ্রুত বাছাই">
                @php
                    $chips = [
                        ['All',      [],                          !request()->hasAny(['stock', 'discount_only', 'is_active', 'mod_status', 'missing'])],
                        ['Live',     ['is_active' => '1'],        request('is_active') === '1' && !request()->filled('missing')],
                        ['Draft',    ['is_active' => '0'],        request('is_active') === '0'],
                        ['Pending',  ['mod_status' => 'pending'], request('mod_status') === 'pending'],
                        ['Low',      ['stock' => 'low'],          request('stock') === 'low'],
                        ['Out',      ['stock' => 'out'],          request('stock') === 'out'],
                        ['Discount', ['discount_only' => '1'],    request()->boolean('discount_only')],
                        ['দাম নেই',  ['missing' => 'price', 'is_active' => '1'], request('missing') === 'price'],
                        ['তথ্য কম',  ['missing' => 'info', 'is_active' => '1'],  request('missing') === 'info'],
                    ];
                    $chipKeep = request()->only(['search', 'sort', 'per_page', 'category_id', 'author_id', 'publisher_id', 'genre', 'cover_type', 'letter']);
                @endphp
                @foreach($chips as [$cLabel, $cParams, $cActive])
                    <a href="{{ route('admin.books', array_merge($chipKeep, $cParams)) }}" class="bk-chip {{ $cActive ? 'is-active' : '' }}">{{ $cLabel }}</a>
                @endforeach
                <span class="bk-count" id="bkCount" aria-live="polite">{{ number_format($books->total()) }}টি বই</span>
            </div>

            {{-- Row 2b: A→Z by name, English name, author, publisher, category or subject --}}
            @php
                $abcSorts = ['title' => 'title_asc', 'en' => 'title_en', 'author' => 'author_asc', 'publisher' => 'publisher_asc', 'category' => 'category_asc', 'genre' => 'genre_asc'];
                $abcTabs  = ['title' => 'নাম', 'en' => 'English', 'author' => 'লেখক', 'publisher' => 'প্রকাশক', 'category' => 'ক্যাটাগরি', 'genre' => 'বিষয়'];
                $abcKeep  = request()->except(['letter', 'page', 'sort']);
                $abcOn    = in_array($sort, $abcSorts, true) || $sort === 'title_desc' || $letter;
                $abcSort  = in_array($sort, $abcSorts, true) || $sort === 'title_desc' ? $sort : $abcSorts[$letterField];
            @endphp
            <div class="bk-abc {{ $abcOn ? 'is-on' : '' }}" id="bkLetters" role="navigation" aria-label="বর্ণানুক্রম">
                <div class="bk-abc__tabs">
                    <span class="bk-abc__title">বর্ণানুক্রম:</span>
                    @foreach($abcTabs as $fKey => $fLabel)
                        <a href="{{ route('admin.books', array_merge($abcKeep, ['sort' => $abcSorts[$fKey]])) }}"
                           class="bk-abc__tab {{ $abcOn && $letterField === $fKey ? 'is-active' : '' }}">{{ $fLabel }}</a>
                    @endforeach
                </div>
            </div>

            {{-- Row 3: advanced filters (collapsible) --}}
            <div class="collapse {{ $advCount ? 'show' : '' }}" id="bkAdvFilters">
                <div class="row g-2 pt-2 border-top">
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fPublisher">প্রকাশক</label>
                        <select name="publisher_id" id="fPublisher" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব</option>
                            <option value="registered" @selected(request('publisher_id') === 'registered')>অন্য সব প্রকাশক</option>
                            <option value="idea" @selected(request('publisher_id') === 'idea')>আইডিয়া প্রকাশন</option>
                            <optgroup label="Publishers">
                                @foreach ($publishers as $pId => $pName)
                                    <option value="{{ $pId }}" @selected(request('publisher_id') == $pId)>{{ $pName }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fAuthor">লেখক</label>
                        <select name="author_id" id="fAuthor" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব</option>
                            @foreach ($authors as $aId => $aName)
                                <option value="{{ $aId }}" @selected(request('author_id') == $aId)>{{ $aName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fCategory">ক্যাটাগরি</label>
                        <select name="category_id" id="fCategory" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব</option>
                            @foreach ($categories as $cId => $cName)
                                <option value="{{ $cId }}" @selected(request('category_id') == $cId)>{{ $cName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fReview">পর্যালোচনা</label>
                        <select name="mod_status" id="fReview" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব</option>
                            <option value="pending" @selected(request('mod_status') === 'pending')>অপেক্ষমাণ</option>
                            <option value="approved" @selected(request('mod_status') === 'approved')>অনুমোদিত</option>
                            <option value="rejected" @selected(request('mod_status') === 'rejected')>বাতিল হয়েছে</option>
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fStock">মজুদ</label>
                        <select name="stock" id="fStock" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব</option>
                            <option value="in_stock" @selected(request('stock') === 'in_stock')>In stock (&gt;5)</option>
                            <option value="low" @selected(request('stock') === 'low')>Low (&le;5)</option>
                            <option value="out" @selected(request('stock') === 'out')>নেই (0)</option>
                            <option value="attention" @selected(request('stock') === 'attention')>Low + out (&le;5)</option>
                            <option value="pre_order" @selected(request('stock') === 'pre_order')>প্রি-অর্ডার</option>
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fCover">বাঁধাই</label>
                        <select name="cover_type" id="fCover" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব</option>
                            <option value="paperback" @selected(request('cover_type') === 'paperback')>পেপারব্যাক</option>
                            <option value="hardcover" @selected(request('cover_type') === 'hardcover')>হার্ডকভার</option>
                            <option value="both" @selected(request('cover_type') === 'both')>দুটোই</option>
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fGenre">বিষয়</label>
                        <select name="genre" id="fGenre" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব</option>
                            @foreach ($genres ?? [] as $g)
                                <option value="{{ $g['slug'] }}" @selected(request('genre') === $g['slug'])>{{ \Modules\Book\Models\Genre::label($g, 'bn') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fMissing">কী নেই</label>
                        <select name="missing" id="fMissing" class="form-select" onchange="submitFilterForm()">
                            <option value="">সব বই</option>
                            @foreach(\App\Support\ShopGaps::BOOK_FIELDS + ['info' => 'দাম বাদে যেকোনো তথ্য'] as $mKey => $mName)
                                <option value="{{ $mKey }}" @selected(request('missing') === $mKey)>{{ $mName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="fPer">প্রতি পাতায়</label>
                        <select name="per_page" id="fPer" class="form-select" onchange="submitFilterForm()">
                            @foreach([20, 50, 100, 200] as $pp)
                                <option value="{{ $pp }}" @selected((int) request('per_page', 20) === $pp)>{{ $pp }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-3 d-flex align-items-end gap-2">
                        <div class="form-check form-switch mb-0 bk-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="discountOnlySwitch" name="discount_only" value="1"
                                   @checked(request('discount_only') === '1' || request()->boolean('discount_only')) onchange="submitFilterForm()">
                            <label class="form-check-label" for="discountOnlySwitch">ছাড়ে আছে</label>
                        </div>
                        <a href="{{ route('admin.books') }}" class="btn btn-outline-secondary ms-auto">মুছে দিন</a>
                    </div>
                </div>
            </div>
        </form>


        {{-- Active Filter Badges/Chips --}}
        @php
            $hasActiveFilters = request()->hasAny(['search', 'author_id', 'publisher_id', 'category_id', 'stock', 'cover_type', 'is_active', 'min_price', 'max_price', 'discount_only', 'genre', 'letter', 'mod_status', 'missing']);
            $genreName = null;
            if (request('genre')) {
                $gRow = collect($genres ?? [])->firstWhere('slug', request('genre'));
                $genreName = $gRow ? \Modules\Book\Models\Genre::label($gRow, 'bn') : request('genre');
            }
        @endphp

        <div id="bkBadges">
        @if($hasActiveFilters)
            <div class="d-flex flex-wrap align-items-center gap-1.5 pt-2.5 mt-2 border-top">
                <span class="small fw-semibold text-muted me-1">চালু:</span>
                
                @if(request('search'))
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        Search: "{{ request('search') }}"
                        <a href="{{ route('admin.books', request()->except('search')) }}" class="text-primary text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if($letter)
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        {{ \App\Support\BookSearch::LETTER_LABELS[$letterField] }} প্রথম অক্ষর: {{ $letter === '#' ? 'সংখ্যা' : $letter }}
                        <a href="{{ route('admin.books', request()->except(['letter', 'page'])) }}" class="text-primary text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if($genreName)
                    <span class="badge bg-secondary-subtle text-dark border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        বিষয়: {{ $genreName }}
                        <a href="{{ route('admin.books', request()->except(['genre', 'page'])) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('author_id') && isset($authors[request('author_id')]))
                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        লেখক: {{ $authors[request('author_id')] }}
                        <a href="{{ route('admin.books', request()->except('author_id')) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('publisher_id'))
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        প্রকাশক: {{ in_array(request('publisher_id'), ['idea', 'in_house'], true) ? 'আইডিয়া প্রকাশন' : (request('publisher_id') === 'registered' ? 'অন্য সব প্রকাশক' : ($publishers[request('publisher_id')] ?? request('publisher_id'))) }}
                        <a href="{{ route('admin.books', request()->except('publisher_id')) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('category_id') && isset($categories[request('category_id')]))
                    <span class="badge bg-secondary-subtle text-dark border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        বিভাগ: {{ $categories[request('category_id')] }}
                        <a href="{{ route('admin.books', request()->except('category_id')) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('stock'))
                    <span class="badge bg-light text-dark border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        স্টক: {{ ['in_stock' => 'In stock', 'low' => 'Low', 'out' => 'Out', 'attention' => 'Low + out', 'pre_order' => 'Pre-order'][request('stock')] ?? request('stock') }}
                        <a href="{{ route('admin.books', request()->except('stock')) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('cover_type'))
                    <span class="badge bg-light text-dark border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        প্রচ্ছদ: {{ request('cover_type') === 'hardcover' ? 'হার্ডকভার' : (request('cover_type') === 'both' ? 'Both Formats' : 'পেপারব্যাক') }}
                        <a href="{{ route('admin.books', request()->except('cover_type')) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('is_active') !== null && request('is_active') !== '')
                    <span class="badge bg-light text-dark border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        অবস্থা: {{ request('is_active') === '1' ? 'চলছে' : 'খসড়া' }}
                        <a href="{{ route('admin.books', request()->except('is_active')) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('min_price') || request('max_price'))
                    <span class="badge bg-light text-dark border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        Price: ৳{{ request('min_price', '0') }} - ৳{{ request('max_price', '∞') }}
                        <a href="{{ route('admin.books', request()->except(['min_price', 'max_price'])) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request()->filled('missing'))
                    <span class="badge bg-warning-subtle text-warning-emphasis border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        {{ request('missing') === 'info' ? 'তথ্য কম' : (\App\Support\ShopGaps::BOOK_FIELDS[request('missing')] ?? '') . ' নেই' }}
                        <a href="{{ route('admin.books', request()->except(['missing', 'page'])) }}" class="text-dark text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                @if(request('discount_only') === '1' || request()->boolean('discount_only'))
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        শুধু ছাড়ের বই
                        <a href="{{ route('admin.books', request()->except('discount_only')) }}" class="text-success text-decoration-none bk-x" aria-label="এই বাছাই সরান">&times;</a>
                    </span>
                @endif

                <a href="{{ route('admin.books') }}" class="btn btn-link btn-xs text-danger text-decoration-none fw-bold ms-auto">
                    মুছুন
                </a>
            </div>
        @endif
        </div>

    </div>

    {{-- ========================================================================= --}}
    {{-- 3. BOOK LIST — one row per book; on phones every row becomes a card        --}}
    {{--    Price shows only the prices a book really has (paper / hard / cost).    --}}
    {{-- ========================================================================= --}}
    <svg class="d-none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <symbol id="bki-pen" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></symbol>
        <symbol id="bki-doc" viewBox="0 0 24 24"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9Z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h5"/></symbol>
        <symbol id="bki-open" viewBox="0 0 24 24"><path d="M14 3h7v7"/><path d="M10 14 21 3"/><path d="M19 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5"/></symbol>
        <symbol id="bki-link" viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></symbol>
        <symbol id="bki-trash" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m19 6-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></symbol>
        <symbol id="bki-qr" viewBox="0 0 24 24"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/><path d="M8 8.5v1M11 8.5v1M14 8.5v1M16 8.5v1M8 14.5v1M11 14.5v1M14 14.5v1M16 14.5v1"/></symbol>
        <symbol id="bki-qr-down" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M17.5 13v8M14.5 18l3 3 3-3"/></symbol>
        <symbol id="bki-bar-down" viewBox="0 0 24 24"><path d="M3 4v12M6 4v12M9.5 4v12M12.5 4v12M15.5 4v6M19 4v6"/><path d="M18 13v8M15 18l3 3 3-3"/></symbol>
        <symbol id="bki-print" viewBox="0 0 24 24"><path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/></symbol>
    </svg>

    <div class="adm-card p-0 overflow-hidden shadow-sm border-0 rounded-4 bk-list">
        <div class="adm-books-table-wrapper" id="adminBooksTableWrapper">
            <table class="table adm-books-table bk-table align-middle mb-0" id="adminBooksTable">
                <thead>
                    <tr>
                        <th class="bk-col-no"><input type="checkbox" class="form-check-input bk-check" id="bkSelectAll" aria-label="এই পাতার সব বই বাছুন"></th>
                        <th class="bk-col-book">বই</th>
                        <th class="bk-col-author">লেখক</th>
                        <th class="bk-col-cat">বিভাগ</th>
                        <th class="bk-col-price text-end">দাম · স্টক</th>
                        <th class="bk-col-status">অবস্থা</th>
                        <th class="bk-col-act">কাজ</th>
                    </tr>
                </thead>
                <tbody id="bkRows">
                    @forelse ($books as $index => $book)
                        @php
                            $firstLetter = mb_substr(trim($book->title ?? 'B'), 0, 1, 'UTF-8');
                            $fallbackSvg = "data:image/svg+xml;utf8," . rawurlencode("<svg xmlns='http://www.w3.org/2000/svg' width='100' height='150' viewBox='0 0 100 150'><rect width='100' height='150' fill='#1e293b'/><text x='50%' y='50%' dominant-baseline='middle' text-anchor='middle' fill='#38bdf8' font-weight='bold' font-size='32' font-family='sans-serif'>{$firstLetter}</text></svg>");

                            $cover = $book->cover_image;
                            $coverUrl = $fallbackSvg;
                            if ($cover) {
                                $coverUrl = str_starts_with($cover, 'http') ? $cover : (str_starts_with($cover, 'storage/') ? asset($cover) : asset('storage/' . ltrim($cover, '/')));
                            }

                            $paperPrice    = (float) ($book->price ?: 0);
                            $paperDiscount = (float) ($book->discount_price ?: 0);
                            $hardPrice     = (float) ($book->hardcover_price ?: 0);
                            $hardDiscount  = (float) ($book->hardcover_discount_price ?: 0);
                            $cost          = (float) ($book->cost_price ?: 0);

                            $hasPaperDiscount = $paperDiscount > 0 && $paperDiscount < $paperPrice;
                            $hasHardDiscount  = $hardDiscount > 0 && $hardDiscount < $hardPrice;
                            $paperSale = $hasPaperDiscount ? $paperDiscount : $paperPrice;
                            $hardSale  = $hasHardDiscount ? $hardDiscount : $hardPrice;
                            $effectivePrice = $paperSale ?: $hardSale;
                            // Margin on the selling price after the buying cost.
                            $margin = ($effectivePrice > 0 && $cost > 0) ? round((($effectivePrice - $cost) / $effectivePrice) * 100) : null;

                            $stock = (int) ($book->stock_quantity ?? 0);
                            $stockTone = $book->stock_status === 'pre_order' ? 'info' : ($stock <= 0 ? 'out' : ($stock <= ($book->reorder_level ?? $lowLevel ??= \App\Support\StockAlerts::settings()['level']) ? 'low' : 'ok'));
                            $binding = $book->cover_type === 'both' ? 'Paper + Hard' : ($book->cover_type === 'hardcover' ? 'Hardcover' : 'Paperback');

                            $authorNames = $book->authorLink ? $book->authorLink->name : ($book->authors->isNotEmpty() ? $book->authors->pluck('name')->implode(', ') : ($book->author_name ?: ''));
                            $publisherName = $book->publisher ? $book->publisher->name : 'আইডিয়া প্রকাশন';

                            $bookJsonData = [
                                'id' => $book->id,
                                'title' => $book->title,
                                'edition' => $book->edition ?: '',
                                'price' => $paperPrice,
                                'discount_price' => $paperDiscount,
                                'hardcover_price' => $hardPrice,
                                'hardcover_discount_price' => $hardDiscount,
                                'cost_price' => $cost,
                                'stock_quantity' => $stock,
                                'stock_status' => $book->stock_status ?: ($stock <= 0 ? 'out' : 'in_stock'),
                                'is_active' => $book->is_active ? 1 : 0,
                                'mod_status' => $book->mod_status ?: 'approved',
                                'cover_url' => $coverUrl,
                                'cover_type' => $book->cover_type ?: 'paperback',
                                // export only
                                'serial' => $book->idea_serial_no ?: '',
                                'sku' => $book->sku ?: '',
                                'isbn' => $book->isbn ?: '',
                                'author' => $authorNames,
                                'publisher' => $publisherName,
                                'category' => $book->category->name ?? 'বিবিধ',
                            ];
                        @endphp
                        <tr id="bookRow_{{ $book->id }}" class="book-table-row {{ $book->is_active ? '' : 'is-draft' }}" data-book='@json($bookJsonData)'>
                            <td class="bk-col-no"><input type="checkbox" class="form-check-input bk-check bk-row-check" value="{{ $book->id }}" aria-label="Select {{ $book->title }}"></td>

                            <td class="bk-col-book">
                                <div class="bk-book">
                                    <button type="button" class="bk-cover" onclick="openQuickEditModal({{ $book->id }}, 'cover')" title="প্রচ্ছদ বদলান" aria-label="Change cover of {{ $book->title }}">
                                        <img src="{{ $coverUrl }}" alt="" loading="lazy" id="bookCoverImg_{{ $book->id }}" onerror="this.onerror=null;this.src='{{ $fallbackSvg }}';">
                                        <span class="bk-cover__hint">বদল</span>
                                    </button>
                                    <div class="bk-book__text">
                                        <a href="{{ route('admin.content.edit', ['type' => 'books', 'id' => $book->id]) }}" class="bk-book__title" title="{{ $book->title }}" id="bookTitleDisplay_{{ $book->id }}">{{ $book->title }}</a>
                                        <div class="bk-meta">
                                            @if($book->idea_serial_no)<span class="bk-tag bk-tag--serial" id="bookIdeaSerialDisplay_{{ $book->id }}" title="আইডিয়ার ক্রমিক">{{ $book->idea_serial_no }}</span>@endif
                                            @if($book->sku)<span class="bk-tag" id="bookSkuDisplay_{{ $book->id }}" title="SKU">{{ $book->sku }}</span>@endif
                                            @if($book->isbn)<span class="bk-isbn" title="ISBN">{{ $book->isbn }}</span>@endif
                                        </div>
                                        <div class="bk-sub">{{ $book->edition ?: 'Standard' }} · {{ $binding }}</div>
                                        @if($lacks = \App\Support\ShopGaps::lacks($book))<a href="{{ route('admin.content.edit', ['type' => 'books', 'id' => $book->id]) }}" class="bk-pill bk-pill--warn" title="পূরণ করতে ক্লিক করুন">নেই: {{ implode(', ', $lacks) }}</a>@endif
                                    </div>
                                </div>
                            </td>

                            <td class="bk-col-author" data-label="লেখক">
                                <div class="bk-author">
                                    @if($book->authorLink)
                                        <a href="{{ route('admin.books', ['author_id' => $book->authorLink->id]) }}">{{ $book->authorLink->name }}</a>
                                    @elseif($book->authors->isNotEmpty())
                                        @foreach($book->authors as $auth)
                                            <a href="{{ route('admin.books', ['author_id' => $auth->id]) }}">{{ $auth->name }}</a>@if(!$loop->last), @endif
                                        @endforeach
                                    @else
                                        <span>{{ $book->author_name ?: '—' }}</span>
                                    @endif
                                </div>
                                <div class="bk-sub">
                                    @if($book->publisher)
                                        <a href="{{ route('admin.publishers.show', $book->publisher->id) }}" title="প্রকাশক">{{ $book->publisher->name }}</a>
                                    @else
                                        <a href="{{ route('admin.books', ['publisher_id' => 'idea']) }}">আইডিয়া প্রকাশন</a>
                                    @endif
                                </div>
                            </td>

                            <td class="bk-col-cat" data-label="বিভাগ">
                                @if($book->category)
                                    <a href="{{ route('admin.books', ['category_id' => $book->category->id]) }}" class="bk-pill">{{ $book->category->name }}</a>
                                @else
                                    <a href="{{ route('admin.books', ['category_id' => $bibidhId ?? 'bibidh']) }}" class="bk-pill bk-pill--warn" title="বিভাগ দেওয়া নেই">বিবিধ</a>
                                @endif
                                @if($book->genre_category)
                                    <a href="{{ route('admin.books', ['genre' => $book->genre_category]) }}" class="bk-pill bk-pill--soft">{{ \Modules\Book\Models\Genre::nameFor($book->genre_category, 'bn') }}</a>
                                @endif
                            </td>

                            <td class="bk-col-price text-end" data-label="দাম">
                                <button type="button" class="bk-price" onclick="openQuickEditModal({{ $book->id }}, 'pricing')" title="দাম বদলান">
                                    @if($paperPrice > 0)
                                        <span class="bk-price__line">
                                            @if($hardPrice > 0)<span class="bk-price__kind">কাগজ</span>@endif
                                            <b>৳{{ number_format($paperSale) }}</b>
                                            @if($hasPaperDiscount)<s>৳{{ number_format($paperPrice) }}</s>@endif
                                        </span>
                                    @endif
                                    @if($hardPrice > 0)
                                        <span class="bk-price__line">
                                            <span class="bk-price__kind">হার্ড</span>
                                            <b>৳{{ number_format($hardSale) }}</b>
                                            @if($hasHardDiscount)<s>৳{{ number_format($hardPrice) }}</s>@endif
                                        </span>
                                    @endif
                                    @if($paperPrice <= 0 && $hardPrice <= 0)
                                        <span class="bk-price__none">দাম ঠিক করুন</span>
                                    @endif
                                    @if($cost > 0)
                                        <span class="bk-price__cost" id="bookCostDisplay_{{ $book->id }}">Cost ৳{{ number_format($cost) }}@if($margin !== null) · <em class="{{ $margin < 0 ? 'is-neg' : '' }}">{{ $margin }}%</em>@endif</span>
                                    @endif
                                </button>
                                <button type="button" class="bk-stock bk-stock--{{ $stockTone }}" onclick="openQuickEditModal({{ $book->id }}, 'stock')" title="স্টক বদলান">
                                    <span class="bk-dot {{ in_array($stockTone, ['low', 'out'], true) ? 'is-pulse' : '' }}" aria-hidden="true"></span>{{ $book->stock_status === 'pre_order' ? 'আগাম অর্ডার' : \App\Support\Bn::num($stock) . 'টি আছে' }}
                                </button>
                            </td>

                            <td class="bk-col-status" data-label="অবস্থা">
                                <div class="bk-status">
                                    <label class="bk-live form-switch" title="দোকানে দেখান">
                                        <input class="form-check-input" type="checkbox" role="switch" id="toggleBook-{{ $book->id }}" @checked($book->is_active) onchange="toggleBookActive({{ $book->id }}, this)">
                                        <span>চলছে</span>
                                    </label>
                                    <div class="bk-review" id="bookModBadge_{{ $book->id }}">
                                        @include('admin.books._review', ['bookId' => $book->id, 'status' => $book->mod_status ?: 'approved', 'reason' => $book->rejection_reason])
                                    </div>
                                </div>
                            </td>

                            <td class="bk-col-act">
                                @php
                                    $bookShareUrl = $book->shortUrl();   // short address; the book page it opens carries the cover
                                @endphp
                                <div class="bk-act" id="bookActionBtns_{{ $book->id }}" role="toolbar" aria-label="Actions for {{ $book->title }}">
                                    <button type="button" class="bk-ic is-primary" data-tip="দ্রুত সম্পাদনা" aria-label="দ্রুত সম্পাদনা" onclick="openQuickEditModal({{ $book->id }})"><svg aria-hidden="true"><use href="#bki-pen"/></svg></button>
                                    <a class="bk-ic" data-tip="পুরো সম্পাদনা" aria-label="পুরো সম্পাদনা" href="{{ route('admin.content.edit', ['type' => 'books', 'id' => $book->id]) }}"><svg aria-hidden="true"><use href="#bki-doc"/></svg></a>
                                    @if($book->slug)
                                        <a class="bk-ic" data-tip="দোকানে দেখুন" aria-label="দোকানে দেখুন" href="{{ route('book.show', $book->slug) }}" target="_blank" rel="noopener"><svg aria-hidden="true"><use href="#bki-open"/></svg></a>
                                    @else
                                        <span class="bk-ic is-off" data-tip="এখনো দোকানে নেই" aria-hidden="true"><svg><use href="#bki-open"/></svg></span>
                                    @endif
                                    <button type="button" class="bk-ic" data-tip="শেয়ারের লিংক কপি" data-done="Link copied" aria-label="শেয়ারের লিংক কপি" onclick="copyBookShareLink(@js($bookShareUrl), this)"><svg aria-hidden="true"><use href="#bki-link"/></svg></button>
                                    <button type="button" class="bk-ic is-danger btn-delete-book" data-tip="মুছুন" aria-label="মুছুন" onclick="confirmDeleteBook({{ $book->id }})"><svg aria-hidden="true"><use href="#bki-trash"/></svg></button>
                                    <button type="button" class="bk-ic" data-tip="বারকোড ও QR" aria-label="বারকোড ও QR" onclick="openBarcodeModal({{ $book->id }})"><svg aria-hidden="true"><use href="#bki-qr"/></svg></button>
                                    <button type="button" class="bk-ic" data-tip="QR নামান (PNG)" data-done="QR saved" aria-label="QR নামান" onclick="downloadBookShortcut({{ $book->id }}, 'qr', 'png', this)"><svg aria-hidden="true"><use href="#bki-qr-down"/></svg></button>
                                    <button type="button" class="bk-ic" data-tip="বারকোড নামান (PNG)" data-done="Barcode saved" aria-label="বারকোড নামান" onclick="downloadBookShortcut({{ $book->id }}, 'barcode', 'png', this)"><svg aria-hidden="true"><use href="#bki-bar-down"/></svg></button>
                                    <a class="bk-ic" data-tip="লেবেল প্রিন্ট" aria-label="লেবেল প্রিন্ট" href="{{ route('admin.books.print-labels', ['ids' => $book->id]) }}" target="_blank" rel="noopener"><svg aria-hidden="true"><use href="#bki-print"/></svg></a>
                                    <form id="deleteBookForm_{{ $book->id }}" action="{{ route('admin.books.destroy', $book->id) }}" method="POST" class="d-none">
                                        @csrf
                                        @method('DELETE')
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr class="bk-empty-row">
                            <td colspan="7">
                                <div class="bk-empty">
                                    <h5>কোনো বই পাওয়া যায়নি</h5>
                                    <p>{{ request()->hasAny(['search', 'author_id', 'publisher_id', 'category_id', 'stock', 'cover_type', 'is_active', 'mod_status', 'discount_only', 'genre']) ? 'এই বাছাইয়ে কিছু নেই।' : 'প্রথম বইটি যোগ করুন।' }}</p>
                                    @if(request()->query())
                                        <a href="{{ route('admin.books') }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">বাছাই মুছুন</a>
                                    @else
                                        <a href="{{ route('admin.content.create', 'books') }}" class="btn btn-sm btn-primary rounded-pill px-3">বই যোগ করুন</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination (also shows the count when everything fits on one page) --}}
        <div id="bkFoot">
        @if ($books->total() > 0)
            <div class="bk-foot">
                <div class="small text-muted">দেখানো হচ্ছে {{ $books->firstItem() }}–{{ $books->lastItem() }} of {{ number_format($books->total()) }} books</div>
                @if ($books->hasPages())<div>{{ $books->onEachSide(1)->links() }}</div>@endif
            </div>
        @endif
        </div>
    </div>

</div>


{{-- Bulk actions: appear when books are ticked --}}
<div class="bk-bulkbar" id="bkBulkBar" role="region" aria-label="বাছাই করা বই" hidden>
    <span class="bk-bulkbar__count"><b id="bkBulkCount">0</b> selected</span>
    <button type="button" class="bk-bulkbar__btn" data-bulk="live">দোকানে দেখান</button>
    <button type="button" class="bk-bulkbar__btn" data-bulk="hide">লুকান</button>
    <button type="button" class="bk-bulkbar__btn" data-bulk="labels">লেবেল প্রিন্ট</button>
    <button type="button" class="bk-bulkbar__btn" data-bulk="export">নামান</button>
    <button type="button" class="bk-bulkbar__btn is-ghost" data-bulk="clear">মুছুন</button>
</div>

{{-- ========================================================================= --}}
{{-- 1-CLICK FAST QUICK BOOK ADD MODAL (বই কুইক এড)                               --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="quickAddBookModal" tabindex="-1" aria-labelledby="quickAddBookModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-fullscreen-md-down">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header text-white py-3" style="background: linear-gradient(135deg, #10b981, #059669);">
                <h5 class="modal-title fw-bold text-white mb-0 fs-6" id="quickAddBookModalLabel">
                    দ্রুত যোগ
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            
            <form id="quickAddBookForm" onsubmit="handleQuickAddBookSubmit(event)" enctype="multipart/form-data">
                @csrf
                <input type="hidden" id="qaAutoCoverBase64" name="auto_cover_base64">
                <input type="hidden" id="qaCoverTheme" name="cover_theme" value="indigo">

                <div class="modal-body p-4 bg-white">
                    <div id="qaAlertBox"></div>

                    <div class="row g-4">
                        {{-- Left Column: Cover Preview & Options --}}
                        <div class="col-12 col-md-4 border-end-md text-center">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="bf-title mb-0">প্রচ্ছদ</div>
                            </div>

                            {{-- Live Rendered Canvas for Auto-Cover --}}
                            <div class="position-relative d-inline-block shadow-sm rounded-3 overflow-hidden mb-2.5 border" style="width: 150px; height: 220px; background: #1e1b4b;">
                                <canvas id="qaCoverCanvas" width="300" height="440" style="width: 150px; height: 220px; display: block;"></canvas>
                                <img id="qaCoverFilePreview" src="" alt="Cover" class="d-none w-100 h-100" style="object-fit: cover;">
                            </div>

                            {{-- Theme Chooser --}}
                            <div id="qaCoverThemeSection" class="mb-3">
                                <label class="form-label small fw-semibold text-muted d-block mb-1.5" style="font-size: 12px;">
                                    সাজ
                                </label>
                                <div class="d-flex align-items-center justify-content-center gap-1.5 flex-wrap">
                                    <button type="button" class="btn btn-xs rounded-circle border shadow-2xs qa-theme-btn active" style="width: 22px; height: 22px; background: linear-gradient(135deg, #1e1b4b, #4338ca);" data-theme="indigo" onclick="selectQaCoverTheme('indigo')" title="নীল"></button>
                                    <button type="button" class="btn btn-xs rounded-circle border shadow-2xs qa-theme-btn" style="width: 22px; height: 22px; background: linear-gradient(135deg, #4c0519, #be123c);" data-theme="rose" onclick="selectQaCoverTheme('rose')" title="গোলাপি"></button>
                                    <button type="button" class="btn btn-xs rounded-circle border shadow-2xs qa-theme-btn" style="width: 22px; height: 22px; background: linear-gradient(135deg, #022c22, #047857);" data-theme="emerald" onclick="selectQaCoverTheme('emerald')" title="সবুজ"></button>
                                    <button type="button" class="btn btn-xs rounded-circle border shadow-2xs qa-theme-btn" style="width: 22px; height: 22px; background: linear-gradient(135deg, #451a03, #b45309);" data-theme="amber" onclick="selectQaCoverTheme('amber')" title="হলুদ"></button>
                                    <button type="button" class="btn btn-xs rounded-circle border shadow-2xs qa-theme-btn" style="width: 22px; height: 22px; background: linear-gradient(135deg, #2e1065, #7e22ce);" data-theme="purple" onclick="selectQaCoverTheme('purple')" title="বেগুনি"></button>
                                    <button type="button" class="btn btn-xs rounded-circle border shadow-2xs qa-theme-btn" style="width: 22px; height: 22px; background: linear-gradient(135deg, #090d16, #334155);" data-theme="dark" onclick="selectQaCoverTheme('dark')" title="গাঢ়"></button>
                                </div>
                            </div>

                            {{-- Manual Upload Option --}}
                            <div>
                                <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3" onclick="CoverCamera.take(document.getElementById('qaCoverInput'))">
                                    ক্যামেরা
                                </button>
                                <label for="qaCoverInput" class="btn btn-xs btn-outline-secondary rounded-pill px-3 cursor-pointer mb-0">
                                    আরও ছবি
                                </label>
                                <input type="file" id="qaCoverInput" name="cover_image_file" accept="image/*" class="d-none" data-cover-camera onchange="previewQaSelectedCover(this)">
                                <button type="button" id="qaResetAutoCoverBtn" class="btn btn-xs btn-link text-muted d-none text-decoration-none mt-1" onclick="resetToQaAutoCover()" style="font-size: 12px;">
                                    মুছে দিন
                                </button>
                            </div>
                        </div>

                        {{-- Right Column: details --}}
                        <div class="col-12 col-md-8">
                            <div class="bf-title">বিস্তারিত</div>
                            
                            {{-- 1. Title --}}
                            <div class="mb-2.5">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    শিরোনাম <span class="text-danger">*</span>
                                </label>
                                <input type="text" id="qaTitle" name="title" class="form-control form-control-sm fw-bold border-primary-subtle" required oninput="renderQaAutoCover()">
                            </div>

                            {{-- 2. Category, Author & Publisher --}}
                            <div class="row g-2 mb-2.5">
                                <div class="col-12 col-sm-4">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <label class="form-label small fw-bold text-dark mb-0">
                                            বিভাগ <span class="text-danger">*</span>
                                        </label>
                                        <button type="button" class="btn btn-link p-0 text-primary small text-decoration-none fw-semibold" onclick="toggleQaNewCategory()" style="font-size: 12px;">
                                            + New
                                        </button>
                                    </div>
                                    <select id="qaCategoryId" name="category_id" class="form-select form-select-sm fw-semibold" onchange="onQaCategoryChange(this)">
                                        @php $currentFilterCat = request('category_id'); @endphp
                                        @foreach($categories as $cId => $cName)
                                            <option value="{{ $cId }}" @selected($currentFilterCat ? ($cId == $currentFilterCat) : ($cId == ($bibidhId ?? 0)))>{{ $cName }}</option>
                                        @endforeach
                                        <option value="custom_new">+ New...</option>
                                    </select>
                                    <div id="qaNewCatWrapper" class="d-none mt-1.5 p-1.5 bg-light rounded-2 border">
                                        <div class="input-group input-group-sm">
                                            <input type="text" id="qaNewCatName" name="category_name" class="form-control form-control-sm" placeholder="" onkeydown="if(event.key==='Enter'){event.preventDefault();quickSaveNewCat();}">
                                            <button type="button" class="btn btn-primary btn-sm px-2" onclick="quickSaveNewCat()" id="qaSaveNewCatBtn">যোগ করুন</button>
                                        </div>
                                        <div id="qaNewCatErr" class="text-danger small mt-1 d-none" style="font-size: 12px;"></div>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-4">
                                    <label class="form-label small fw-bold text-dark mb-1">
                                        লেখক
                                    </label>
                                    <input type="text" id="qaAuthorName" name="author_name" class="form-control form-control-sm" oninput="renderQaAutoCover()">
                                </div>
                                <div class="col-6 col-sm-4">
                                    <label class="form-label small fw-bold text-dark mb-1">
                                        প্রকাশক
                                    </label>
                                    <select id="qaPublisherId" name="publisher_id" class="form-select form-select-sm fw-semibold" onchange="renderQaAutoCover()">
                                        @foreach($publishers as $pId => $pName)
                                            <option value="{{ $pId }}" @selected(mb_stripos($pName, 'আইডিয়া') !== false || $pId == 3)>{{ $pName }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            {{-- Binding & stock --}}
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label" for="qaCoverType">বাঁধাই</label>
                                    <select id="qaCoverType" name="cover_type" class="form-select form-select-sm">
                                        <option value="hardcover" selected>হার্ডকভার</option>
                                        <option value="paperback">পেপারব্যাক</option>
                                        <option value="both">দুটোই</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="qaStockQuantity">মজুদ</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="qaStockQuantity" name="stock_quantity" min="0" value="10" class="form-control fw-bold">
                                        <span class="input-group-text">pcs</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Pricing: the same table as the full book form --}}
                    <div class="bf-block mt-3 mb-0">
                        <div class="bf-title">দাম</div>
                        @include('admin.books.partials.price-grid', ['grid' => [
                            'binding' => 'hardcover',
                            'select' => '#qaCoverType',
                            'required' => true,
                            'rows' => [
                                'paperback' => [
                                    'mrp'  => ['qaPrice', 'price', ''],
                                    'pct'  => ['qaSaleCommission', null, ''],
                                    'sale' => ['qaDiscountPrice', 'discount_price', ''],
                                    'buy'  => ['qaBuyCommission', null, ''],
                                    'cost' => ['qaCostPrice', 'cost_price', ''],
                                ],
                                'hardcover' => [
                                    'mrp'  => ['qaHardPrice', 'hardcover_price', ''],
                                    'pct'  => ['qaHardSaleCommission', null, ''],
                                    'sale' => ['qaHardDiscountPrice', 'hardcover_discount_price', ''],
                                    'buy'  => ['qaHardBuyCommission', null, ''],
                                    'cost' => ['qaHardCostPrice', 'hardcover_cost_price', ''],
                                ],
                            ],
                        ]])
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5 d-flex align-items-center justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" id="qaSubmitBtn" class="btn btn-sm btn-success rounded-pill px-4 fw-bold">
                        প্রকাশ করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════════════════════════════ --}}
{{-- GENRE MANAGER: add a genre (Bangla and/or English) or hide/show one, without leaving the list --}}
{{-- ═══════════════════════════════════════════════════════════════════════════ --}}
@php
    $genreRows = \Modules\Book\Models\Genre::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'slug', 'name_en', 'name_bn', 'is_active']);
@endphp
<div class="modal fade" id="genreManagerModal" tabindex="-1" aria-labelledby="genreManagerLabel" aria-hidden="true"
     data-store="{{ route('admin.genres.store') }}" data-update="{{ url('admin/genres') }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow">
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold" id="genreManagerLabel">জনরা</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body">
                <form id="genreQuickAdd" class="row g-2 mb-2" autocomplete="off" novalidate>
                    <div class="col-sm-5">
                        <label class="form-label small fw-semibold mb-1" for="gmNameBn">নাম (বাংলা)</label>
                        <input id="gmNameBn" name="name_bn" type="text" class="form-control form-control-sm" maxlength="150">
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small fw-semibold mb-1" for="gmNameEn">নাম (ইংরেজি)</label>
                        <input id="gmNameEn" name="name_en" type="text" class="form-control form-control-sm" maxlength="150" placeholder="optional">
                    </div>
                    <div class="col-sm-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary btn-sm w-100" id="gmAddBtn">যোগ করুন</button>
                    </div>
                </form>
                <div class="small text-muted mb-2">One name is enough; the other and the address code are made for you.</div>
                <div id="gmAlert" role="status" aria-live="polite"></div>

                <ul class="list-group list-group-flush" id="gmList">
                    @forelse($genreRows as $gr)
                        <li class="list-group-item d-flex align-items-center justify-content-between gap-2 px-0">
                            <div class="min-w-0">
                                <div class="fw-semibold text-truncate">{{ $gr->name_bn ?: $gr->name_en }}</div>
                                <div class="small text-muted text-truncate">{{ $gr->name_en }} · <code>{{ $gr->slug }}</code></div>
                            </div>
                            <div class="form-check form-switch mb-0" title="ফরমে এই জনরা দেখান">
                                <input class="form-check-input gm-active" type="checkbox" role="switch" data-id="{{ $gr->id }}" @checked($gr->is_active) aria-label="Show {{ $gr->name_en }}">
                            </div>
                        </li>
                    @empty
                        <li class="list-group-item px-0 text-muted small">এখনো কোনো জনরা নেই।</li>
                    @endforelse
                </ul>
            </div>
            <div class="modal-footer justify-content-between">
                <a href="{{ route('admin.genres.index') }}" class="small fw-semibold text-decoration-none">সব জনরা (নাম, ক্রম)</a>
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">বন্ধ করুন</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    const modal = document.getElementById('genreManagerModal');
    if (!modal) return;
    const alertBox = document.getElementById('gmAlert');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    function say(text, ok) {
        alertBox.textContent = '';
        const d = document.createElement('div');
        d.className = 'alert py-2 small mb-2 ' + (ok ? 'alert-success' : 'alert-danger');
        d.textContent = text;   // textContent: server messages are never parsed as HTML
        alertBox.appendChild(d);
    }
    async function call(method, url, body) {
        const res = await fetch(url, {
            method, credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const first = data.errors ? Object.values(data.errors).flat()[0] : null;
            throw new Error(first || data.message || 'Could not save. Please try again.');
        }
        return data;
    }

    document.getElementById('genreQuickAdd').addEventListener('submit', async function (e) {
        e.preventDefault();
        const f = e.target, btn = document.getElementById('gmAddBtn');
        const nameBn = f.name_bn.value.trim(), nameEn = f.name_en.value.trim();
        if (!nameBn && !nameEn) { say('Enter the genre name in Bangla or English.', false); return; }
        btn.disabled = true;
        try {
            const data = await call('POST', modal.dataset.store, { name_bn: nameBn || null, name_en: nameEn || null });
            say(data.message || 'Genre added.', true);
            setTimeout(() => location.reload(), 500);   // the filter and every form pick it up on reload
        } catch (err) { say(err.message, false); }
        finally { btn.disabled = false; }
    });

    modal.addEventListener('change', async function (e) {
        const sw = e.target.closest('.gm-active');
        if (!sw) return;
        sw.disabled = true;
        try {
            await call('PUT', modal.dataset.update + '/' + sw.dataset.id, { is_active: sw.checked });
            say(sw.checked ? 'Shown in forms.' : 'Hidden from forms (books keep it).', true);
        } catch (err) { sw.checked = !sw.checked; say(err.message, false); }
        finally { sw.disabled = false; }
    });
})();
</script>

{{-- ========================================================================= --}}
{{-- UNIFIED QUICK BOOK SHORTCUT UPDATE MODAL                                   --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="quickBookEditModal" tabindex="-1" aria-labelledby="quickBookEditModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl modal-fullscreen-md-down qe-dialog">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header py-2.5">
                <h5 class="modal-title fw-bold mb-0 fs-6" id="quickBookEditModalLabel">
                    দ্রুত সম্পাদনা
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            
            <form id="quickBookEditForm" class="qe-form" onsubmit="handleQuickBookEditSubmit(event)" enctype="multipart/form-data">
                <input type="hidden" id="qeBookId" name="book_id">
                
                <div class="modal-body p-3 p-md-4">
                    <div id="qeAlertBox"></div>

                    <div class="row g-3 g-md-4">
                        {{-- Left Column: Cover Preview & Upload --}}
                        <div class="col-12 col-md-4 border-end-md text-center d-flex flex-column align-items-center justify-content-center qe-cover-col">
                            <div class="position-relative d-inline-block mb-2.5" style="width: 125px; height: 175px;">
                                <img src="https://placehold.co/120x170/e2e8f0/475569?text=Cover" 
                                     id="qeCoverPreview" 
                                     alt="Cover"
                                     class="rounded-3 border shadow-sm bg-light" 
                                     style="width: 125px; height: 175px; object-fit: cover; display: block;"
                                     onerror="this.onerror=null;this.src='https://placehold.co/120x170/e2e8f0/475569?text=Cover';">
                            </div>
                            <div class="d-flex flex-wrap justify-content-center gap-1.5" id="qeCoverButtons">
                                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" onclick="CoverCamera.take(document.getElementById('qeCoverInput'))">
                                    ক্যামেরা
                                </button>
                                <label for="qeCoverInput" class="btn btn-sm btn-outline-primary rounded-pill px-3 cursor-pointer mb-0">
                                    আরও ছবি
                                </label>
                            </div>
                            <div class="text-muted mt-1" style="font-size: 12px;">বড় ছবি নিজে নিজে ছোট হবে।</div>
                            <input type="file" id="qeCoverInput" name="cover_image_file" accept="image/*" class="d-none" data-cover-camera onchange="previewSelectedCover(this)">
                        </div>

                        {{-- Right Column: Clean Dynamic Fields & Tables --}}
                        <div class="col-12 col-md-8">
                            
                            {{-- Title & Edition --}}
                            <div class="row g-2 mb-2.5">
                                <div class="col-8">
                                    <label class="form-label small fw-bold text-dark mb-1">শিরোনাম <span class="text-danger">*</span></label>
                                    <input type="text" id="qeTitle" name="title" class="form-control form-control-sm fw-bold" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-bold text-dark mb-1">সংস্করণ</label>
                                    <input type="text" id="qeEdition" name="edition" class="form-control form-control-sm">
                                </div>
                            </div>

                            {{-- Binding Format --}}
                            <div class="mb-2.5">
                                <label class="form-label small fw-bold text-dark d-block mb-1">বাঁধাই <span class="text-danger">*</span></label>
                                <div class="btn-group w-100" role="group">
                                    <input type="radio" class="btn-check" name="cover_type" id="qeCoverType_paperback" value="paperback" onchange="onQeCoverTypeChange()">
                                    <label class="btn btn-outline-primary btn-sm py-1 fw-semibold" for="qeCoverType_paperback">পেপারব্যাক</label>

                                    <input type="radio" class="btn-check" name="cover_type" id="qeCoverType_hardcover" value="hardcover" onchange="onQeCoverTypeChange()">
                                    <label class="btn btn-outline-primary btn-sm py-1 fw-semibold" for="qeCoverType_hardcover">হার্ডকভার</label>

                                    <input type="radio" class="btn-check" name="cover_type" id="qeCoverType_both" value="both" onchange="onQeCoverTypeChange()">
                                    <label class="btn btn-outline-primary btn-sm py-1 fw-semibold" for="qeCoverType_both">দুটোই</label>
                                </div>
                            </div>

                            {{-- Pricing: the same table as the full book form and Quick Add --}}
                            <div class="mb-2.5">
                                @include('admin.books.partials.price-grid', ['grid' => [
                                    'binding' => 'paperback',
                                    'select' => '#quickBookEditForm input[name="cover_type"]',
                                    'rows' => [
                                        'paperback' => [
                                            'mrp'  => ['qePrice', 'price', ''],
                                            'pct'  => ['qeSaleCommission', null, ''],
                                            'sale' => ['qeDiscountPrice', 'discount_price', ''],
                                            'buy'  => ['qeBuyCommission', null, ''],
                                            'cost' => ['qeCostPrice', 'cost_price', ''],
                                        ],
                                        'hardcover' => [
                                            'mrp'  => ['qeHardcoverPrice', 'hardcover_price', ''],
                                            'pct'  => ['qeHardcoverSaleCommission', null, ''],
                                            'sale' => ['qeHardcoverDiscountPrice', 'hardcover_discount_price', ''],
                                            'buy'  => ['qeHardcoverBuyCommission', null, ''],
                                            'cost' => ['qeHardcoverCostPrice', 'hardcover_cost_price', ''],
                                        ],
                                    ],
                                ]])
                            </div>

                            {{-- Stock, Status, Review & Active --}}
                            <div class="row g-2 align-items-end">
                                <div class="col-6 col-sm-3">
                                    <label class="form-label small fw-bold text-dark mb-1">মজুদ <span class="text-danger">*</span></label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="qeStockQuantity" name="stock_quantity" min="0" max="100000" class="form-control fw-bold" required oninput="onQeStockQtyChange()">
                                        <span class="input-group-text">pcs</span>
                                    </div>
                                </div>

                                <div class="col-6 col-sm-3">
                                    <label class="form-label small fw-bold text-dark mb-1">অবস্থা</label>
                                    <select id="qeStockStatus" name="stock_status" class="form-select form-select-sm">
                                        <option value="in_stock">স্টকে আছে</option>
                                        <option value="low">স্টক কম</option>
                                        <option value="out_of_stock">স্টকে নেই</option>
                                        <option value="pre_order">প্রি-অর্ডার</option>
                                        <option value="upcoming">আসছে</option>
                                        <option value="backorder">পরে আসবে</option>
                                    </select>
                                </div>

                                <div class="col-6 col-sm-3">
                                    <label class="form-label small fw-bold text-dark mb-1">পর্যালোচনা</label>
                                    <select id="qeModStatus" name="mod_status" class="form-select form-select-sm">
                                        <option value="approved">অনুমোদিত</option>
                                        <option value="pending">অপেক্ষমাণ</option>
                                        <option value="rejected">বাতিল হয়েছে</option>
                                    </select>
                                </div>

                                <div class="col-6 col-sm-3 pb-1">
                                    <div class="form-check form-switch mb-0">
                                        <input type="hidden" name="is_active" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="qeIsActive" name="is_active" value="1">
                                        <label class="form-check-label small fw-bold text-dark" for="qeIsActive">চালু</label>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" id="qeSubmitBtn" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold shadow-xs">
                        সংরক্ষণ করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Universal Book Barcode & QR Code Modal --}}
<div class="modal fade" id="bookBarcodeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white py-2.5">
                <h6 class="modal-title fw-bold mb-0 text-white">বারকোড ও QR</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                {{-- Book Info Header --}}
                <div class="bg-white p-3 rounded-3 border mb-3 text-center">
                    <h6 class="fw-bold text-dark mb-1" id="barcodeModalTitle">বইয়ের নাম</h6>
                    <div class="small text-muted mb-2" id="barcodeModalAuthor">লেখকের নাম</div>
                    <div class="d-flex align-items-center justify-content-center gap-2">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 font-monospace fw-bold" id="barcodeModalSku">IP001</span>
                        <span class="badge bg-success text-white px-2.5 py-1 fw-bold fs-6 font-monospace" id="barcodeModalPrice">৳350</span>
                        <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2" id="barcodeModalCopyBtn" title="ক্রমিক কপি">
                            কপি
                        </button>
                    </div>
                </div>

                {{-- Barcode (Code 128) Container --}}
                <div class="bg-white p-3 rounded-3 border mb-3 text-center">
                    <small class="text-muted d-block mb-2 fw-semibold text-uppercase" style="font-size: 12px; letter-spacing: 0.5px;">বারকোড</small>
                    <div id="barcodeModalSvgBox" class="d-flex justify-content-center align-items-center" style="min-height: 70px;">
                        <!-- SVG injected here -->
                    </div>
                    <div class="d-flex justify-content-center gap-2 mt-2">
                        <button type="button" class="btn btn-xs btn-dark rounded-pill px-2.5" id="barcodeModalDlPng">PNG</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5" id="barcodeModalDlSvg">SVG</button>
                    </div>
                </div>

                {{-- QR Code Container --}}
                <div class="bg-white p-3 rounded-3 border text-center">
                    <small class="text-muted d-block mb-2 fw-semibold text-uppercase" style="font-size: 12px; letter-spacing: 0.5px;">QR কোড</small>
                    <div id="barcodeModalQrBox" class="d-flex justify-content-center align-items-center" style="min-height: 110px;">
                        <!-- SVG injected here -->
                    </div>
                    <div class="d-flex justify-content-center gap-2 mt-2">
                        <button type="button" class="btn btn-xs btn-dark rounded-pill px-2.5" id="qrModalDlPng">PNG</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5" id="qrModalDlSvg">SVG</button>
                        <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2.5" id="qrModalCopyUrl">লিংক</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-2.5 d-flex justify-content-between">
                <a href="#" target="_blank" rel="noopener" id="barcodeModalStoreLink" class="btn btn-sm btn-outline-dark rounded-pill px-3">
                    বই দেখুন
                </a>
                <div class="d-flex gap-2">
                    <a href="#" target="_blank" rel="noopener" id="barcodeModalPrint1x" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                        ১টি লেবেল প্রিন্ট
                    </a>
                    <a href="#" target="_blank" rel="noopener" id="barcodeModalPrint5x" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold">
                        ৫টি লেবেল প্রিন্ট
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Book Reject Modal --}}
<div class="modal fade" id="rejectBookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-danger text-white py-2.5">
                <h5 class="modal-title fs-6 fw-bold">
                    বই বাতিল
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="rejectBookId">
                <p class="small text-muted mb-2">
                    বই: <strong class="text-dark" id="rejectBookTitle"></strong>
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">কারণ:</label>
                    <textarea id="rejectBookReason" class="form-control rounded-3" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                <button type="button" class="btn btn-sm btn-danger rounded-pill px-4 fw-bold" onclick="ajaxRejectBookSubmit()">
                    বাতিল নিশ্চিত করুন
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/book-price-grid.js') }}?v={{ @filemtime(public_path('js/book-price-grid.js')) ?: 1 }}"></script>
<script src="{{ asset('js/cover-camera.js') }}?v={{ @filemtime(public_path('js/cover-camera.js')) ?: 1 }}"></script>
<script>
// ── Live search ────────────────────────────────────────────────────────────
// Typing searches the WHOLE catalogue (not just the rows on screen) once typing pauses. Only the list, count,
// alphabet bar and filter badges are swapped in; the search box itself is never rewritten or reloaded, so Bangla
// typing (Avro, phonetic and IME tools that pause between letters) can't be interrupted mid-word any more.
// Filters, sort, chips, alphabet letters and pagination load the same way, and the address bar keeps the state.
(function () {
    const form  = document.getElementById('booksFilterForm');
    const input = document.getElementById('bookSearchInput');
    const clear = document.getElementById('bookSearchClear');
    const sort  = document.getElementById('fSort');
    const list  = document.querySelector('.bk-list');
    if (!form || !input) return;

    const SWAP = ['bkRows', 'bkFoot', 'bkChips', 'bkLetters', 'bkBadges'];
    let timer = null, ctrl = null, composing = false, lastUrl = location.href;

    function syncClear() { if (clear) clear.classList.toggle('d-none', !input.value); }

    // The form as a short URL: empty fields left out; the sort only when someone picked it, so a fresh
    // search is ordered by best match and a cleared one goes back to the page's default order.
    function formUrl() {
        const p = new URLSearchParams();
        new FormData(form).forEach((v, k) => {
            v = String(v).trim();
            if (!v) return;
            if (k === 'sort' && sort && sort.dataset.explicit !== '1') return;
            p.set(k, v);
        });
        const q = p.toString();
        return form.action + (q ? '?' + q : '');
    }

    function setBusy(on) {
        if (list) list.classList.toggle('is-loading', on);
        const c = document.getElementById('bkCount');
        if (on && c) c.textContent = 'খুঁজছি…';
    }

    async function load(url, opts = {}) {
        if (ctrl) ctrl.abort();
        ctrl = new AbortController();
        setBusy(true);
        try {
            const res = await fetch(url, { signal: ctrl.signal, headers: { 'Accept': 'text/html' }, credentials: 'same-origin' });
            if (!res.ok || res.redirected) throw new Error('HTTP ' + res.status);
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            if (!doc.getElementById('bkRows')) throw new Error('no list');
            SWAP.forEach(id => {
                const now = document.getElementById(id), next = doc.getElementById(id);
                if (now && next) now.replaceWith(next);
            });
            // the controls follow what the server actually applied (e.g. the sort an alphabet tab chose)
            form.querySelectorAll('select').forEach(sel => {
                const twin = sel.id ? doc.getElementById(sel.id) : null;
                if (twin) { sel.innerHTML = twin.innerHTML; sel.value = twin.value; }
            });
            const nextSort = doc.getElementById('fSort');
            if (sort && nextSort) sort.dataset.explicit = nextSort.dataset.explicit;
            const letter = document.getElementById('fLetter'), nextLetter = doc.getElementById('fLetter');
            if (letter && nextLetter) letter.value = nextLetter.value;
            if (document.activeElement !== input && opts.fromLink) {
                input.value = doc.getElementById('bookSearchInput')?.value || ''; syncClear();
            }
            window.booksDataMap = {};               // quick edit reads the new rows' own data-book
            const all = document.getElementById('bkSelectAll');
            if (all) { all.checked = false; all.dispatchEvent(new Event('change')); }
            lastUrl = url;
            if (opts.push) history.pushState({ bk: 1 }, '', url); else history.replaceState({ bk: 1 }, '', url);
            if (opts.scroll && list) list.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (e) {
            if (e.name === 'AbortError') return;
            location.href = url;                    // anything odd: fall back to a normal page load
            return;
        } finally {
            setBusy(false);
        }
    }

    function run(now) {
        clearTimeout(timer);
        const go = () => { const url = formUrl(); if (url !== lastUrl) load(url); };
        if (now) go(); else timer = setTimeout(go, 450);
    }

    // typing
    input.addEventListener('compositionstart', () => { composing = true; });
    input.addEventListener('compositionend', () => { composing = false; run(); });
    input.addEventListener('input', (e) => {
        syncClear();
        if (composing || e.isComposing) return;
        const p = new URLSearchParams(location.search);
        if (p.has('letter') && input.value.trim()) {      // a new search looks through every letter
            const l = document.getElementById('fLetter'); if (l) l.value = '';
        }
        run();
    });
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.isComposing && e.keyCode !== 229) { e.preventDefault(); run(true); }
    });
    if (clear) clear.addEventListener('click', () => { input.value = ''; syncClear(); input.focus(); run(true); });
    document.addEventListener('keydown', (e) => {
        const t = e.target, typing = t && (/^(input|textarea|select)$/i.test(t.tagName) || t.isContentEditable);
        if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey) { e.preventDefault(); input.focus(); input.select(); }
        if (e.key === 'Escape' && document.activeElement === input && input.value) { input.value = ''; syncClear(); run(true); }
    });

    // the Search button, the selects and the switch
    form.addEventListener('submit', (e) => { e.preventDefault(); run(true); });
    window.submitFilterForm = () => run(true);

    // chips, alphabet, badges and pagination links load in place
    document.addEventListener('click', (e) => {
        const a = e.target.closest('#bkChips a, #bkLetters a, #bkBadges a, #bkFoot a, #bkRows a[href].js-bk-nav');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || url.pathname !== new URL(form.action).pathname) return;
        e.preventDefault();
        clearTimeout(timer);
        load(url.href, { push: true, fromLink: true, scroll: !!a.closest('#bkFoot') });
    });
    window.addEventListener('popstate', () => load(location.href, { fromLink: true }));

    // desktop: keep the cursor at the end of an existing search
    if (input.value && !/Mobi|Android/i.test(navigator.userAgent)) {
        input.focus(); input.setSelectionRange(input.value.length, input.value.length);
    }
})();
// In-Memory Book Store for Quick Editing
window.booksDataMap = {
    @foreach ($books as $b)
        @php
            $bCover = $b->cover_image;
            $bCoverUrl = 'https://placehold.co/120x170/e2e8f0/475569?text=Cover';
            if ($bCover) {
                if (str_starts_with($bCover, 'http')) {
                    $bCoverUrl = $bCover;
                } elseif (str_starts_with($bCover, 'storage/')) {
                    $bCoverUrl = asset($bCover);
                } else {
                    $bCoverUrl = asset('storage/' . ltrim($bCover, '/'));
                }
            }
        @endphp
        {{ $b->id }}: {
            id: {{ $b->id }},
            title: {!! json_encode($b->title) !!},
            edition: {!! json_encode($b->edition ?? '') !!},
            cover_type: {!! json_encode($b->cover_type ?: (($b->hardcover_price > 0 && !$b->price) ? 'hardcover' : 'paperback')) !!},
            price: {{ (float) ($b->price ?: 0) }},
            discount_price: {{ (float) ($b->discount_price ?: 0) }},
            cost_price: {{ (float) ($b->cost_price ?: 0) }},
            hardcover_price: {{ (float) ($b->hardcover_price ?: 0) }},
            hardcover_discount_price: {{ (float) ($b->hardcover_discount_price ?: 0) }},
            stock_quantity: {{ (int) ($b->stock_quantity ?? 0) }},
            stock_status: {!! json_encode($b->stock_status ?? 'in_stock') !!},
            is_active: {{ $b->is_active ? 1 : 0 }},
            mod_status: {!! json_encode($b->mod_status ?? 'approved') !!},
            cover_url: {!! json_encode($bCoverUrl) !!}
        },
    @endforeach
};

function onQeCoverTypeChange() {
    // the price table follows the binding radios by itself
}

function onQeStockQtyChange() {
    const qtyEl = document.getElementById('qeStockQuantity');
    const statusEl = document.getElementById('qeStockStatus');
    if (!qtyEl || !statusEl) return;
    const qty = parseInt(qtyEl.value, 10);
    if (!isNaN(qty)) {
        if (qty <= 0) {
            statusEl.value = 'out_of_stock';
        } else if (statusEl.value === 'out_of_stock') {
            statusEl.value = 'in_stock';
        }
    }
}

function openQuickEditModal(bookId, focusTab = 'all') {
    let book = null;
    if (typeof window.booksDataMap !== 'undefined' && window.booksDataMap[bookId]) {
        book = window.booksDataMap[bookId];
    }
    if (!book) {
        const row = document.getElementById('bookRow_' + bookId);
        if (row && row.dataset.book) {
            try {
                book = typeof row.dataset.book === 'string' ? JSON.parse(row.dataset.book) : row.dataset.book;
            } catch (e) {
                console.error('Error parsing row data-book:', e);
            }
        }
    }
    if (!book) {
        console.error('Book not found for ID:', bookId);
        if (typeof showBookToast === 'function') {
            showBookToast('error', 'বইটির তথ্য লোড করা যায়নি।');
        }
        return;
    }

    const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.value = val !== undefined && val !== null ? val : '';
    };

    setVal('qeBookId', book.id);
    setVal('qeTitle', book.title || '');
    setVal('qeEdition', book.edition || '');
    setVal('qePrice', book.price > 0 ? book.price : '');
    setVal('qeDiscountPrice', book.discount_price > 0 ? book.discount_price : '');
    setVal('qeCostPrice', book.cost_price > 0 ? book.cost_price : '');
    setVal('qeHardcoverPrice', book.hardcover_price > 0 ? book.hardcover_price : '');
    setVal('qeHardcoverDiscountPrice', book.hardcover_discount_price > 0 ? book.hardcover_discount_price : '');
    setVal('qeStockQuantity', book.stock_quantity !== undefined ? book.stock_quantity : 0);
    setVal('qeStockStatus', book.stock_status || (book.stock_quantity <= 0 ? 'out' : 'in_stock'));
    
    const activeSwitch = document.getElementById('qeIsActive');
    if (activeSwitch) {
        activeSwitch.checked = (book.is_active === 1 || book.is_active === true || book.is_active === '1');
    }

    const modSelect = document.getElementById('qeModStatus');
    if (modSelect) {
        modSelect.value = book.mod_status || 'approved';
    }

    const coverPreview = document.getElementById('qeCoverPreview');
    if (coverPreview) {
        coverPreview.src = book.cover_url || 'https://placehold.co/120x170/e2e8f0/475569?text=Cover';
    }

    const coverInput = document.getElementById('qeCoverInput');
    if (coverInput) coverInput.value = '';

    const alertBox = document.getElementById('qeAlertBox');
    if (alertBox) alertBox.innerHTML = '';

    // Set Binding Cover Type
    let cType = book.cover_type || 'paperback';
    if (book.hardcover_price > 0 && book.price > 0) {
        cType = 'both';
    } else if (book.hardcover_price > 0 && (!book.price || book.price <= 0)) {
        cType = 'hardcover';
    }

    const radioBoth = document.getElementById('qeCoverType_both');
    const radioHard = document.getElementById('qeCoverType_hardcover');
    const radioPaper = document.getElementById('qeCoverType_paperback');

    if (cType === 'both' && radioBoth) {
        radioBoth.checked = true;
    } else if (cType === 'hardcover' && radioHard) {
        radioHard.checked = true;
    } else if (radioPaper) {
        radioPaper.checked = true;
    }
    onQeCoverTypeChange();

    // Calculate initial commission percentages
    recalcSaleCommissionFromPrice();
    recalcHardcoverSaleCommissionFromPrice();
    recalcBuyCommissionFromPrice();

    const modalEl = document.getElementById('quickBookEditModal');
    if (modalEl) {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
        } else if (window.jQuery && jQuery(modalEl).modal) {
            jQuery(modalEl).modal('show');
        }
    }

    // Autofocus specific inputs
    setTimeout(() => {
        if (focusTab === 'edition') {
            document.getElementById('qeEdition')?.focus();
        } else if (focusTab === 'pricing') {
            if (cType === 'hardcover') {
                document.getElementById('qeHardcoverPrice')?.focus();
            } else {
                document.getElementById('qePrice')?.focus();
            }
        } else if (focusTab === 'stock') {
            document.getElementById('qeStockQuantity')?.focus();
        } else if (focusTab === 'cover') {
            // Browsers (phones especially) ignore a file/camera picker opened by code after loading,
            // so point at the buttons instead: one tap on "ছবি তুলুন" opens the camera directly.
            const btns = document.getElementById('qeCoverButtons');
            if (btns) {
                btns.scrollIntoView({ block: 'center', behavior: 'smooth' });
                btns.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.08)' }, { transform: 'scale(1)' }], { duration: 450, iterations: 2 });
                btns.querySelector('button')?.focus({ preventScroll: true });
            }
        }
    }, 400);
}

// Quick Edit pricing lives in the shared price table (public/js/book-price-grid.js). These names were the old
// per-box handlers; they now only hand over to the table so nothing writes into it behind its back.
function qeEditGrid() { return document.querySelector('#quickBookEditModal [data-bpg-grid]'); }
function qeGridLoad() {
    const g = qeEditGrid();
    if (!g || !window.BookPriceGrid) return;
    // The % boxes are not stored: clear what the last book left, the table works them out from the prices.
    ['qeSaleCommission', 'qeHardcoverSaleCommission', 'qeBuyCommission', 'qeHardcoverBuyCommission'].forEach(id => { const e = document.getElementById(id); if (e) e.value = ''; });
    // One cost per book: the hardcover row shows the same cost.
    const pbCost = document.getElementById('qeCostPrice'), hcCost = document.getElementById('qeHardcoverCostPrice');
    if (pbCost && hcCost) hcCost.value = pbCost.value;
    window.BookPriceGrid.load(g);
}
function recalcPricingFromMrp() {}
function recalcSalePriceFromCommission() {}
function recalcSaleCommissionFromPrice() {}
function recalcHardcoverPricingFromMrp() {}
function recalcHardcoverSalePriceFromCommission() {}
function recalcHardcoverSaleCommissionFromPrice() {}
function getEffectiveMrpForCost() { return parseFloat(document.getElementById('qePrice')?.value) || parseFloat(document.getElementById('qeHardcoverPrice')?.value) || 0; }
function recalcCostPriceFromCommission() {}
function recalcBuyCommissionFromPrice() { qeGridLoad(); }

function previewSelectedCover(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('qeCoverPreview').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function handleQuickBookEditSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('qeSubmitBtn');
    const alertBox = document.getElementById('qeAlertBox');
    const form = document.getElementById('quickBookEditForm');
    const formData = new FormData(form);
    // The resized camera/gallery photo (older browsers cannot put it back into the file input).
    const qeCover = document.getElementById('qeCoverInput');
    if (qeCover && qeCover._ccBlob) {
        formData.set('cover_image_file', qeCover._ccBlob, qeCover._ccBlob.name || 'cover.jpg');
    }

    if (btn) {
        btn.disabled = true;
        btn.classList.add('is-busy');
        btn.textContent = 'Saving…';
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    fetch("{{ route('admin.books.quick-update') }}", {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({ success: false, message: 'Server response error' }));
        if (res.ok && data.success) {
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-success p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(data.message || 'বইয়ের তথ্য সফলভাবে আপডেট হয়েছে!')}</div>`;
            }
            if (typeof window.SwalToast === 'function') {
                window.SwalToast('success', data.message || 'বইয়ের তথ্য সফলভাবে আপডেট হয়েছে!');
            } else if (typeof showBookToast === 'function') {
                showBookToast('success', data.message || 'বইয়ের তথ্য সফলভাবে আপডেট হয়েছে!');
            }
            setTimeout(() => {
                location.reload();
            }, 700);
        } else {
            let errorText = data.message || 'তথ্য আপডেট করতে ব্যর্থ হয়েছে।';
            if (data.errors) {
                const errorList = Object.values(data.errors).flat();
                errorText = errorList.join(' · ');
            }
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(errorText)}</div>`;
            }
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-busy');
                btn.textContent = 'Save changes';
            }
        }
    })
    .catch(err => {
        console.error('Quick edit error:', err);
        if (alertBox) {
            alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">সার্ভারের সাথে সংযোগ বিচ্ছিন্ন হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।</div>`;
        }
        if (btn) {
            btn.disabled = false;
            btn.classList.remove('is-busy');
                btn.textContent = 'Save changes';
        }
    });
}

function exportBooksToCSV(onlyIds) {
    // Built from each row's data, so the file has clean columns whatever the table layout is.
    // With onlyIds (the ticked books) only those rows are exported.
    const pick = Array.isArray(onlyIds) && onlyIds.length ? new Set(onlyIds.map(Number)) : null;
    const rows = [...document.querySelectorAll('#adminBooksTable tr.book-table-row[data-book]')]
        .filter(tr => !pick || pick.has(Number(tr.id.replace('bookRow_', ''))));
    if (!rows.length) return;
    const head = ['ID', 'Title', 'Serial', 'SKU', 'ISBN', 'Author', 'Publisher', 'Category', 'Edition', 'Binding',
        'Paper MRP', 'Paper Sale', 'Hard MRP', 'Hard Sale', 'Cost', 'Stock', 'Live', 'Review'];
    const cell = v => '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
    const lines = [head.map(cell).join(',')];
    rows.forEach(tr => {
        let b;
        try { b = JSON.parse(tr.dataset.book || '{}'); } catch (e) { return; }
        const sale = (mrp, d) => (d > 0 && d < mrp ? d : mrp) || '';
        const live = document.getElementById('toggleBook-' + b.id);
        lines.push([b.id, b.title, b.serial, b.sku, b.isbn, b.author, b.publisher, b.category, b.edition, b.cover_type,
            b.price || '', sale(b.price, b.discount_price), b.hardcover_price || '', sale(b.hardcover_price, b.hardcover_discount_price),
            b.cost_price || '', b.stock_quantity, (live ? live.checked : b.is_active) ? 'Yes' : 'No', b.mod_status].map(cell).join(','));
    });
    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `Idea_Prakashon_Books_${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(link);
    link.click();
    setTimeout(() => { URL.revokeObjectURL(link.href); link.remove(); }, 0);
}

function escapeHtml(text) {
    if (!text) return '';
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.toString().replace(/[&<>"']/g, function(m) { return map[m]; });
}

// Confirmation Dialog & Fast AJAX / Form Delete for Books
async function confirmDeleteBook(bookId) {
    let bookTitle = 'this book';
    const row = document.getElementById('bookRow_' + bookId);
    if (row) {
        const titleEl = row.querySelector('#bookTitleDisplay_' + bookId);
        if (titleEl && titleEl.textContent) {
            bookTitle = titleEl.textContent.trim();
        } else if (window.booksDataMap && window.booksDataMap[bookId]) {
            bookTitle = window.booksDataMap[bookId].title;
        }
    }

    let isConfirmed = false;
    if (typeof SwalConfirm === 'function') {
        const result = await SwalConfirm({
            title: 'Delete this book?',
            html: `Are you sure you want to delete <strong>‘${escapeHtml(bookTitle)}’</strong>?<br><span class="text-danger small">It leaves the shop at once; an admin can restore it later.</span>`,
            icon: 'warning',
            confirmButtonText: 'Yes, Delete',
            confirmButtonColor: '#ef4444',
            cancelButtonText: 'Cancel'
        });
        isConfirmed = result.isConfirmed;
    } else if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
        const result = await Swal.fire({
            title: 'Delete this book?',
            html: `Are you sure you want to delete <strong>‘${escapeHtml(bookTitle)}’</strong>?<br><span class="text-danger small">It leaves the shop at once; an admin can restore it later.</span>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            confirmButtonColor: '#ef4444',
            cancelButtonText: 'Cancel'
        });
        isConfirmed = result.isConfirmed;
    } else {
        isConfirmed = window.confirm(`Are you sure you want to delete "${bookTitle}"?`);
    }

    if (!isConfirmed) return;

    // Send AJAX DELETE request
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    try {
        const res = await fetch(`/admin/books/${bookId}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });

        if (res.ok) {
            const data = await res.json().catch(() => ({ success: true }));
            if (data.success) {
                if (row) {
                    row.style.transition = 'all 0.35s ease';
                    row.style.opacity = '0';
                    row.style.transform = 'scale(0.95)';
                    setTimeout(() => row.remove(), 350);
                }
                if (typeof SwalToast === 'function') {
                    SwalToast('success', data.message || `‘${bookTitle}’ বইটি সফলভাবে মুছে ফেলা হয়েছে।`);
                } else if (typeof showBookToast === 'function') {
                    showBookToast('success', data.message || `‘${bookTitle}’ বইটি সফলভাবে মুছে ফেলা হয়েছে।`);
                }
                return;
            }
        }
    } catch (e) {
        console.warn('AJAX delete failed, falling back to form submit:', e);
    }

    // Fallback: Submit hidden form
    const form = document.getElementById(`deleteBookForm_${bookId}`);
    if (form) {
        form.submit();
    }
}

function scrollAdminBooksTable(dx) {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    if (wrapper) {
        wrapper.scrollBy({ left: dx, behavior: 'smooth' });
    }
}

function syncTableScrollFromBar(bar) {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    if (wrapper && bar) {
        wrapper.scrollLeft = bar.scrollLeft;
    }
}

function syncAdminBooksScrollBarWidth() {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    const table = document.getElementById('adminBooksTable');
    const bar = document.getElementById('adminBooksScrollSyncBar');
    const inner = document.getElementById('adminBooksScrollSyncInner');
    if (!wrapper || !table || !bar || !inner) return;
    const needsScroll = table.scrollWidth > wrapper.clientWidth + 2;
    bar.style.display = needsScroll ? 'block' : 'none';
    inner.style.width = table.scrollWidth + 'px';
}

document.addEventListener('DOMContentLoaded', function () {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    const bar = document.getElementById('adminBooksScrollSyncBar');
    if (wrapper && bar) {
        wrapper.addEventListener('scroll', () => { bar.scrollLeft = wrapper.scrollLeft; }, { passive: true });
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(syncAdminBooksScrollBarWidth).observe(wrapper);
        }
        syncAdminBooksScrollBarWidth();
    }
});

// 1-Click Instant AJAX Book Approval
async function ajaxApproveBook(bookId) {
    let isConfirmed = false;
    if (typeof SwalConfirm === 'function') {
        const result = await SwalConfirm({
            title: 'Approve & Publish Book',
            text: 'Do you want to approve this book and make it live in the storefront?',
            icon: 'question',
            confirmButtonText: 'Yes, Approve',
            confirmButtonColor: '#10b981',
            cancelButtonText: 'Cancel'
        });
        isConfirmed = result.isConfirmed;
    } else {
        isConfirmed = window.confirm('Do you want to approve this book and make it live in the storefront?');
    }
    if (!isConfirmed) return;

    try {
        const res = await fetch(`/admin/books/${bookId}/approve`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            // Update badge to approved dropdown
            const badgeEl = document.getElementById(`bookModBadge_${bookId}`);
            if (badgeEl) {
                badgeEl.innerHTML = renderReviewState(bookId, 'approved');
            }
            // Update live toggle switch
            const toggleEl = document.getElementById(`toggleBook-${bookId}`);
            if (toggleEl) {
                toggleEl.checked = true;
            }
            if (typeof SwalToast === 'function') {
                SwalToast('success', data.message || 'Book approved and published successfully!');
            } else {
                showBookToast('success', data.message || 'Book approved and published successfully!');
            }
        } else {
            if (typeof SwalToast === 'function') {
                SwalToast('error', data.message || 'Failed to approve book.');
            } else {
                showBookToast('error', data.message || 'Failed to approve book.');
            }
        }
    } catch (err) {
        console.error(err);
        if (typeof SwalToast === 'function') {
            SwalToast('error', 'Server connection error.');
        } else {
            showBookToast('error', 'Server connection error.');
        }
    }
}

// Mark Book as Pending via AJAX
async function ajaxSetBookPending(bookId) {
    try {
        const res = await fetch(`/admin/books/quick-update`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ book_id: bookId, mod_status: 'pending', is_active: false })
        });
        const data = await res.json();
        if (data.success) {
            const badgeEl = document.getElementById(`bookModBadge_${bookId}`);
            if (badgeEl) {
                badgeEl.innerHTML = renderReviewState(bookId, 'pending');
            }
            const toggleEl = document.getElementById(`toggleBook-${bookId}`);
            if (toggleEl) toggleEl.checked = false;
            showBookToast('info', 'Book review status set to Pending.');
        }
    } catch (err) {
        console.error(err);
        showBookToast('error', 'Server connection error.');
    }
}

// Open Book Reject Modal
function openBookRejectModal(bookId) {
    let bookTitle = 'Book';
    const row = document.getElementById('bookRow_' + bookId);
    if (row) {
        const titleEl = row.querySelector('#bookTitleDisplay_' + bookId);
        if (titleEl && titleEl.textContent) {
            bookTitle = titleEl.textContent.trim();
        } else if (window.booksDataMap && window.booksDataMap[bookId]) {
            bookTitle = window.booksDataMap[bookId].title;
        }
    }

    document.getElementById('rejectBookId').value = bookId;
    document.getElementById('rejectBookTitle').textContent = bookTitle;
    document.getElementById('rejectBookReason').value = '';
    const modalEl = document.getElementById('rejectBookModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }
}

// Submit Book Rejection via AJAX
async function ajaxRejectBookSubmit() {
    const bookId = document.getElementById('rejectBookId').value;
    const reason = document.getElementById('rejectBookReason').value.trim();
    if (!reason) {
        (window.adminNotice || alert)('Please provide a specific reason for rejection.');
        return;
    }

    try {
        const res = await fetch(`/admin/books/${bookId}/reject`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ rejection_reason: reason })
        });
        const data = await res.json();
        if (data.success) {
            const modalEl = document.getElementById('rejectBookModal');
            if (modalEl) {
                bootstrap.Modal.getInstance(modalEl)?.hide();
            }
            // Update badge to rejected + approve button
            const badgeEl = document.getElementById(`bookModBadge_${bookId}`);
            if (badgeEl) {
                badgeEl.innerHTML = renderReviewState(bookId, 'rejected', reason);
            }
            // Update live toggle switch
            const toggleEl = document.getElementById(`toggleBook-${bookId}`);
            if (toggleEl) {
                toggleEl.checked = false;
            }
            showBookToast('warning', data.message || 'Book has been rejected.');
        } else {
            showBookToast('error', data.message || 'Failed to reject book.');
        }
    } catch (err) {
        console.error(err);
        showBookToast('error', 'Server connection error.');
    }
}

// Toggle Book Live Store Status
async function toggleBookActive(bookId, switchEl) {
    try {
        const res = await fetch(`/admin/books/${bookId}/toggle-status`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (data.success) {
            switchEl.checked = data.is_active;
            switchEl.closest('tr')?.classList.toggle('is-draft', !data.is_active);   // draft rows are dimmed
            showBookToast('success', data.message);
        } else {
            switchEl.checked = !switchEl.checked;
            showBookToast('error', data.message || 'Failed to toggle status.');
        }
    } catch (err) {
        switchEl.checked = !switchEl.checked;
        showBookToast('error', 'Server connection error.');
    }
}

// Small stacked notices at the top right. The text is set as text, never parsed as HTML.
function showBookToast(type, msg) {
    let stack = document.getElementById('bkToasts');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'bkToasts';
        stack.className = 'bk-toasts';
        stack.setAttribute('aria-live', 'polite');
        document.body.appendChild(stack);
    }
    const tone = type === 'error' || type === 'danger' ? 'bad' : (type === 'warning' ? 'wait' : (type === 'info' ? 'info' : 'ok'));
    const toast = document.createElement('div');
    toast.className = 'bk-toast is-' + tone;
    toast.setAttribute('role', tone === 'bad' ? 'alert' : 'status');
    const dot = document.createElement('span');
    dot.className = 'bk-dot';
    const text = document.createElement('span');
    text.className = 'bk-toast__text';
    text.textContent = String(msg || '');
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'bk-toast__x';
    close.setAttribute('aria-label', 'Close');
    close.textContent = '×';
    toast.append(dot, text, close);
    stack.appendChild(toast);
    const bye = () => { toast.classList.add('is-leaving'); setTimeout(() => toast.remove(), 220); };
    close.addEventListener('click', bye);
    setTimeout(bye, tone === 'bad' ? 6000 : 3600);
}

// Same markup as resources/views/admin/books/_review.blade.php.
function renderReviewState(bookId, status, reason) {
    const id = parseInt(bookId, 10);
    if (status === 'pending') {
        return `<span class="bk-state is-wait"><span class="bk-dot is-pulse" aria-hidden="true"></span>Pending</span>`
            + `<button type="button" class="bk-mini is-ok" onclick="ajaxApproveBook(${id})" title="অনুমোদন দিয়ে প্রকাশ">অনুমোদন</button>`
            + `<button type="button" class="bk-mini is-bad" onclick="openBookRejectModal(${id})" title="ফেরত বা সংশোধন চাওয়া">ফেরত</button>`;
    }
    if (status === 'rejected') {
        return `<span class="bk-state is-bad" title="${escapeHtml(reason || 'Rejected')}"><span class="bk-dot" aria-hidden="true"></span>Rejected</span>`
            + `<button type="button" class="bk-mini is-ok" onclick="ajaxApproveBook(${id})" title="অনুমোদন দিয়ে প্রকাশ">অনুমোদন</button>`;
    }
    return `<div class="dropdown">
        <button type="button" class="bk-state is-ok dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Review: approved"><span class="bk-dot" aria-hidden="true"></span>Approved</button>
        <ul class="dropdown-menu dropdown-menu-end bk-dd">
            <li><button type="button" class="dropdown-item" onclick="ajaxApproveBook(${id})">Approve &amp; make live</button></li>
            <li><button type="button" class="dropdown-item" onclick="ajaxSetBookPending(${id})">Mark pending</button></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item text-danger" onclick="openBookRejectModal(${id})">Reject / ask for changes</button></li>
        </ul>
    </div>`;
}

// Brief "done" state on the button that was used, then its own label again.
function flashDone(btn, text) {
    if (!btn) return;
    if (btn.classList.contains('bk-ic')) {
        const tip = btn.dataset.tip || '';
        btn.classList.add('is-done');
        btn.dataset.tip = text || btn.dataset.done || 'Done';
        if (window.bkTip) window.bkTip.refresh(btn);
        clearTimeout(btn._doneTimer);
        btn._doneTimer = setTimeout(() => { btn.classList.remove('is-done'); btn.dataset.tip = tip; if (window.bkTip) window.bkTip.refresh(btn); }, 1600);
        return;
    }
    if (!btn.dataset.label) btn.dataset.label = btn.textContent.trim();
    btn.classList.add('is-done');
    btn.textContent = text || btn.dataset.done || 'Done';
    clearTimeout(btn._doneTimer);
    btn._doneTimer = setTimeout(() => { btn.classList.remove('is-done'); btn.textContent = btn.dataset.label; }, 1600);
}

// One floating label for the row icons (shown on hover and on keyboard focus). It lives on <body>, so the
// table's scroll box never clips it, and it flips below the icon when there is no room above.
window.bkTip = (function () {
    const tip = document.createElement('div');
    tip.className = 'bk-tip';
    tip.setAttribute('role', 'tooltip');
    tip.id = 'bkTip';
    document.body.appendChild(tip);
    let current = null;

    function place(el) {
        const r = el.getBoundingClientRect();
        tip.textContent = el.dataset.tip || '';
        tip.classList.toggle('is-ok', el.classList.contains('is-done'));
        tip.classList.add('is-on');
        const w = tip.offsetWidth, h = tip.offsetHeight;
        let top = r.top - h - 8, below = false;
        if (top < 6) { top = r.bottom + 8; below = true; }
        const left = Math.min(window.innerWidth - w - 6, Math.max(6, r.left + r.width / 2 - w / 2));
        tip.style.transform = `translate(${Math.round(left)}px, ${Math.round(top)}px)`;
        tip.classList.toggle('is-below', below);
    }
    function show(el) { current = el; el.setAttribute('aria-describedby', 'bkTip'); place(el); }
    function hide() { if (current) current.removeAttribute('aria-describedby'); current = null; tip.classList.remove('is-on'); }

    document.addEventListener('mouseover', (e) => { const el = e.target.closest('.bk-ic[data-tip]'); if (el && el !== current) show(el); else if (!el && current) hide(); });
    document.addEventListener('focusin', (e) => { const el = e.target.closest('.bk-ic[data-tip]'); if (el) show(el); });
    document.addEventListener('focusout', hide);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') hide(); });
    window.addEventListener('scroll', hide, true);

    return { refresh(el) { if (el === current) place(el); } };
})();
function setBusy(btn, busy) {
    if (!btn) return;
    btn.classList.toggle('is-busy', !!busy);
    btn.disabled = !!busy;
    btn.setAttribute('aria-busy', busy ? 'true' : 'false');
}

function syncAllBookSerials(btn) {
    const text = 'যেসব বইয়ে SKU / সিরিয়াল নেই সেগুলোতে নতুন কোড বসবে, আর দুই বইয়ে একই কোড থাকলে নতুন বইটি নতুন কোড পাবে। ঠিক থাকা কোড বদলাবে না।';
    const go = () => executeSyncSerials(btn);
    if (typeof SwalConfirm === 'function') {
        SwalConfirm({ title: 'SKU ও সিরিয়াল সিঙ্ক', text, icon: 'info', confirmButtonText: 'হ্যাঁ, সিঙ্ক করুন', cancelButtonText: 'বাতিল' })
            .then(r => { if (r.isConfirmed) go(); });
    } else if (window.confirm(text)) {
        go();
    }
}

function executeSyncSerials(btn) {
    setBusy(btn, true);
    fetch('{{ route("admin.books.sync-serials") }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showBookToast('success', data.message || 'সিঙ্ক হয়েছে।');
            setTimeout(() => window.location.reload(), 1200);
        } else {
            setBusy(btn, false);
            showBookToast('error', data.message || 'সিঙ্ক করা যায়নি।');
        }
    })
    .catch(() => {
        setBusy(btn, false);
        showBookToast('error', 'সার্ভারের সাথে সংযোগ হয়নি।');
    });
}

// ── Tick books, then act on all of them at once ────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const bar = document.getElementById('bkBulkBar');
    const all = document.getElementById('bkSelectAll');
    if (!bar || !all) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    const checks = () => [...document.querySelectorAll('.bk-row-check')];
    const picked = () => checks().filter(c => c.checked).map(c => parseInt(c.value, 10));
    let last = null;

    function refresh() {
        const list = checks();
        const n = list.filter(c => c.checked).length;
        document.getElementById('bkBulkCount').textContent = n;
        bar.hidden = n === 0;
        document.body.classList.toggle('bk-has-bulk', n > 0);
        all.checked = n > 0 && n === list.length;
        all.indeterminate = n > 0 && n < list.length;
        list.forEach(c => c.closest('tr')?.classList.toggle('is-picked', c.checked));
    }

    all.addEventListener('change', () => { checks().forEach(c => { c.checked = all.checked; }); refresh(); });
    document.addEventListener('click', (e) => {
        const c = e.target;
        if (!c.classList || !c.classList.contains('bk-row-check')) return;
        if (e.shiftKey && last && last !== c) {                     // shift-click ticks the whole range
            const list = checks();
            const [a, b] = [list.indexOf(last), list.indexOf(c)].sort((x, y) => x - y);
            list.slice(a, b + 1).forEach(x => { x.checked = c.checked; });
        }
        last = c;
        refresh();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !bar.hidden && !document.querySelector('.modal.show')) {
            checks().forEach(c => { c.checked = false; });
            refresh();
        }
    });

    bar.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-bulk]');
        if (!btn) return;
        const ids = picked();
        const act = btn.dataset.bulk;
        if (act === 'clear') { checks().forEach(c => { c.checked = false; }); refresh(); return; }
        if (!ids.length) return;
        if (act === 'labels') { window.open(`{{ route('admin.books.print-labels') }}?ids=${ids.join(',')}`, '_blank', 'noopener'); return; }
        if (act === 'export') { exportBooksToCSV(ids); flashDone(btn, 'Exported'); return; }

        const live = act === 'live';
        setBusy(btn, true);
        let ok = 0;
        for (const id of ids) {
            try {
                const res = await fetch(`{{ route('admin.books.quick-update') }}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ book_id: id, is_active: live ? 1 : 0 })
                });
                const d = await res.json().catch(() => ({}));
                if (res.ok && d.success) {
                    ok++;
                    const sw = document.getElementById('toggleBook-' + id);
                    if (sw) { sw.checked = live; sw.closest('tr')?.classList.toggle('is-draft', !live); }
                }
            } catch (_) { /* counted as not done */ }
        }
        setBusy(btn, false);
        flashDone(btn, ok === ids.length ? 'Done' : `${ok}/${ids.length}`);
        showBookToast(ok === ids.length ? 'success' : 'warning', `${ok}/${ids.length}টি বই ${live ? 'এখন শপে দেখা যাচ্ছে' : 'শপ থেকে লুকানো হয়েছে'}`);
    });

    refresh();
});

const _bookCodeCache = {};

async function fetchBookCodeData(bookId) {
    if (_bookCodeCache[bookId]) return _bookCodeCache[bookId];
    const res = await fetch(`/admin/books/${bookId}/barcode-data`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error('Failed to load code');
    _bookCodeCache[bookId] = data;
    return data;
}

function triggerBlobDownload(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

// The server sends the codes ready for the page: the QR comes wrapped in a <div>, and both use width="100%".
// A file (or an <img> drawn onto a canvas) needs a bare <svg> with real pixel sizes, so cut it out and size it here.
function standaloneSvg(markup, scale) {
    const m = String(markup || '').match(/<svg[\s\S]*<\/svg>/i);
    if (!m) throw new Error('No SVG in the code data');
    let svg = m[0];
    if (!/^<svg[^>]*\sxmlns=/i.test(svg)) svg = svg.replace(/^<svg/i, '<svg xmlns="http://www.w3.org/2000/svg"');
    const vb = svg.match(/viewBox="\s*[\d.\-]+[\s,]+[\d.\-]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i);
    const w = vb ? Math.round(parseFloat(vb[1]) * (scale || 1)) : 300;
    const h = vb ? Math.round(parseFloat(vb[2]) * (scale || 1)) : 300;
    // only the opening tag is touched, so nothing inside the drawing changes
    return svg.replace(/^<svg[^>]*>/i, (open) => open
        .replace(/\s(width|height)="[^"]*"/gi, '')
        .replace(/\sstyle="[^"]*"/i, '')
        .replace(/^<svg/i, `<svg width="${w}" height="${h}"`));
}

function svgToPngBlob(svgMarkup, isQr) {
    return new Promise((resolve, reject) => {
        const clean = standaloneSvg(svgMarkup, 1);
        const svgBlob = new Blob([clean], { type: 'image/svg+xml;charset=utf-8' });
        const url = URL.createObjectURL(svgBlob);
        const img = new Image();
        img.onload = function () {
            const vb = clean.match(/viewBox="[\d.\-]+\s+[\d.\-]+\s+([\d.]+)\s+([\d.]+)"/i);
            const natW = vb ? parseFloat(vb[1]) : (img.naturalWidth || (isQr ? 300 : 420));
            const natH = vb ? parseFloat(vb[2]) : (img.naturalHeight || (isQr ? 300 : 160));
            const targetW = isQr ? 1024 : Math.max(960, Math.round(natW * 3));
            const targetH = Math.max(240, Math.round(targetW * (natH / Math.max(1, natW))));
            const pad = isQr ? 40 : 28;
            const canvas = document.createElement('canvas');
            canvas.width = targetW + pad * 2;
            canvas.height = targetH + pad * 2;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.imageSmoothingEnabled = false;
            ctx.drawImage(img, pad, pad, targetW, targetH);
            URL.revokeObjectURL(url);
            canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('PNG export failed')), 'image/png');
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            reject(new Error('SVG render failed'));
        };
        img.src = url;
    });
}

async function copyBookShareLink(url, btn) {
    if (!url) return;
    try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(url);
        } else {
            const ta = document.createElement('textarea');
            ta.value = url;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
        }
        flashDone(btn, btn?.dataset.done || 'Copied');
        showBookToast('success', 'শেয়ার লিংক কপি হয়েছে');
    } catch (e) {
        showBookToast('error', 'লিংক কপি করা যায়নি');
    }
}

async function downloadBookShortcut(bookId, kind, format, btn) {
    const isQr = kind === 'qr';
    const fmt = format === 'svg' ? 'svg' : 'png';
    setBusy(btn, true);
    try {
        const data = await fetchBookCodeData(bookId);
        const raw = isQr ? data.qr_svg : data.barcode_svg;
        if (!raw) throw new Error('Code not available');
        const svg = standaloneSvg(raw, isQr ? 10 : 2);
        const safeCode = String(data.idea_serial_no || data.sku || data.id).replace(/[^a-zA-Z0-9\-_]/g, '');
        const name = isQr ? `book-${data.id}-qr.${fmt}` : `book-${data.id}-${safeCode}-barcode.${fmt}`;
        if (fmt === 'svg') {
            triggerBlobDownload(new Blob(['<' + '?xml version="1.0" encoding="UTF-8"?' + '>\n' + svg], { type: 'image/svg+xml;charset=utf-8' }), name);
        } else {
            triggerBlobDownload(await svgToPngBlob(svg, isQr), name);
        }
        setBusy(btn, false);
        flashDone(btn, btn?.dataset.done || 'Saved');
        showBookToast('success', isQr ? `QR কোড (${fmt.toUpperCase()}) ডাউনলোড হয়েছে` : `বারকোড (${fmt.toUpperCase()}) ডাউনলোড হয়েছে`);
    } catch (e) {
        setBusy(btn, false);
        delete _bookCodeCache[bookId];   // a failed answer is not kept: the next click asks again
        console.error('Code download failed', e);
        showBookToast('error', 'ডাউনলোড করা যায়নি, আবার চেষ্টা করুন');
    }
}

function openBarcodeModal(bookId) {
    const modalEl = document.getElementById('bookBarcodeModal');
    if (!modalEl) return;

    // Reset modal content to loading state
    document.getElementById('barcodeModalTitle').textContent = 'Loading book barcode...';
    document.getElementById('barcodeModalAuthor').textContent = '';
    document.getElementById('barcodeModalSku').textContent = '...';
    document.getElementById('barcodeModalPrice').textContent = '';
    document.getElementById('barcodeModalSvgBox').innerHTML = '<div class="spinner-border text-primary" role="status"></div>';
    document.getElementById('barcodeModalQrBox').innerHTML = '<div class="spinner-border text-primary" role="status"></div>';

    const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
    bsModal.show();

    fetchBookCodeData(bookId)
        .then(data => {
            document.getElementById('barcodeModalTitle').textContent = data.title;
            document.getElementById('barcodeModalAuthor').textContent = (data.author || 'Author') + ' | ' + (data.publisher || 'IDEA');
            document.getElementById('barcodeModalSku').textContent = data.idea_serial_no || data.sku || '—';
            document.getElementById('barcodeModalPrice').textContent = '৳' + Math.round(data.effective_price || 0);

            document.getElementById('barcodeModalSvgBox').innerHTML = data.barcode_svg || '';
            document.getElementById('barcodeModalQrBox').innerHTML = data.qr_svg || '';

            // Setup print & one-click download buttons
            document.getElementById('barcodeModalPrint1x').href = `{{ route('admin.books.print-labels') }}?ids=${data.id}&copies=1`;
            document.getElementById('barcodeModalPrint5x').href = `{{ route('admin.books.print-labels') }}?ids=${data.id}&copies=5`;
            document.getElementById('barcodeModalStoreLink').href = data.store_url || `/books/${data.id}`;

            document.getElementById('barcodeModalCopyBtn').onclick = function() {
                const copyVal = data.idea_serial_no || data.sku || data.id;
                navigator.clipboard.writeText(copyVal);
                flashDone(this, 'Copied');
                showBookToast('success', `সিরিয়াল কোড '${copyVal}' কপি করা হয়েছে!`);
            };
            const dlB = document.getElementById('barcodeModalDlPng');
            const dlBs = document.getElementById('barcodeModalDlSvg');
            const dlQ = document.getElementById('qrModalDlPng');
            const dlQs = document.getElementById('qrModalDlSvg');
            const cpUrl = document.getElementById('qrModalCopyUrl');
            if (dlB) dlB.onclick = () => downloadBookShortcut(data.id, 'barcode', 'png', dlB);
            if (dlBs) dlBs.onclick = () => downloadBookShortcut(data.id, 'barcode', 'svg', dlBs);
            if (dlQ) dlQ.onclick = () => downloadBookShortcut(data.id, 'qr', 'png', dlQ);
            if (dlQs) dlQs.onclick = () => downloadBookShortcut(data.id, 'qr', 'svg', dlQs);
            if (cpUrl) cpUrl.onclick = () => copyBookShareLink(data.store_url || `${location.origin}/books/${data.id}`, cpUrl);
        })
        .catch(err => {
            document.getElementById('barcodeModalSvgBox').innerHTML = '<span class="text-danger">Failed to load barcode.</span>';
        });
}

document.addEventListener('DOMContentLoaded', function() {
    const wrapper = document.getElementById('adminBooksTableWrapper');
    const syncBar = document.getElementById('adminBooksScrollSyncBar');
    const table = document.getElementById('adminBooksTable');

    if (wrapper && syncBar && table) {
        const innerSpacer = syncBar.firstElementChild;
        if (innerSpacer) {
            innerSpacer.style.width = Math.max(table.scrollWidth, 1400) + 'px';
        }

        wrapper.addEventListener('scroll', function() {
            syncBar.scrollLeft = wrapper.scrollLeft;
        });
    }
});

/* ═════════════════════════════════════════════════════════════════════════
   FAST QUICK BOOK ADD (বই কুইক আপলোড) ENGINE & AUTO-COVER RENDERER
   ═════════════════════════════════════════════════════════════════════════ */
const QA_PALETTES = {
    indigo:  { from: '#1e1b4b', mid: '#312e81', to: '#4338ca', accent: '#38bdf8', sub: '#cbd5e1' },
    rose:    { from: '#4c0519', mid: '#881337', to: '#be123c', accent: '#f43f5e', sub: '#fecdd3' },
    emerald: { from: '#022c22', mid: '#064e3b', to: '#047857', accent: '#34d399', sub: '#a7f3d0' },
    amber:   { from: '#451a03', mid: '#78350f', to: '#b45309', accent: '#fbbf24', sub: '#fde68a' },
    purple:  { from: '#2e1065', mid: '#581c87', to: '#7e22ce', accent: '#c084fc', sub: '#e9d5ff' },
    dark:    { from: '#090d16', mid: '#1e293b', to: '#334155', accent: '#60a5fa', sub: '#94a3b8' }
};

let currentQaTheme = 'indigo';

function openQuickAddBookModal() {
    const form = document.getElementById('quickAddBookForm');
    if (form) form.reset();

    const authorInput = document.getElementById('qaAuthorName');
    if (authorInput) authorInput.value = '';

    const stockInput = document.getElementById('qaStockQuantity');
    if (stockInput) stockInput.value = '10';

    const coverTypeInput = document.getElementById('qaCoverType');
    if (coverTypeInput) coverTypeInput.value = 'hardcover';
    if (typeof qaPricingReset === 'function') qaPricingReset();   // no leftover discount / cost from the last book

    const alertBox = document.getElementById('qaAlertBox');
    if (alertBox) alertBox.innerHTML = '';

    // Dynamic pre-selection based on active page filter or URL query
    const urlParams = new URLSearchParams(window.location.search);
    const activeCatId = urlParams.get('category_id');
    const catSelect = document.getElementById('qaCategoryId');
    if (catSelect && activeCatId) {
        catSelect.value = activeCatId;
    }

    const activeAuthorId = urlParams.get('author_id');
    if (activeAuthorId && authorInput && !authorInput.value) {
        const authorFilterSelect = document.querySelector('select[name="author_id"]');
        if (authorFilterSelect && authorFilterSelect.value === activeAuthorId) {
            authorInput.value = authorFilterSelect.options[authorFilterSelect.selectedIndex]?.text.replace(/^.*?[-—]\s*/, '').trim() || '';
        }
    }

    const activePublisherId = urlParams.get('publisher_id');
    const pubSelect = document.getElementById('qaPublisherId');
    if (pubSelect && activePublisherId && activePublisherId !== 'registered' && activePublisherId !== 'idea') {
        pubSelect.value = activePublisherId;
    }

    const newCatWrap = document.getElementById('qaNewCatWrapper');
    if (newCatWrap) newCatWrap.classList.add('d-none');

    resetToQaAutoCover();
    selectQaCoverTheme('indigo');

    const modalEl = document.getElementById('quickAddBookModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }

    setTimeout(() => {
        document.getElementById('qaTitle')?.focus();
    }, 350);
}

function onQaCategoryChange(select) {
    if (select.value === 'custom_new') {
        toggleQaNewCategory(true);
    } else {
        toggleQaNewCategory(false);
    }
    renderQaAutoCover();
}

function toggleQaNewCategory(forceShow = null) {
    const wrap = document.getElementById('qaNewCatWrapper');
    if (!wrap) return;
    const isShowing = forceShow !== null ? !forceShow : !wrap.classList.contains('d-none');
    if (isShowing) {
        wrap.classList.add('d-none');
    } else {
        wrap.classList.remove('d-none');
        setTimeout(() => document.getElementById('qaNewCatName')?.focus(), 80);
    }
}

function quickSaveNewCat() {
    const input = document.getElementById('qaNewCatName');
    const errDiv = document.getElementById('qaNewCatErr');
    const btn = document.getElementById('qaSaveNewCatBtn');
    const name = input ? input.value.trim() : '';

    if (!name) {
        if (errDiv) {
            errDiv.textContent = 'Enter category name';
            errDiv.classList.remove('d-none');
        }
        return;
    }

    if (errDiv) errDiv.classList.add('d-none');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '...';
    }

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    fetch("{{ Route::has('admin.quick.category') ? route('admin.quick.category') : url('/admin/quick/category') }}", {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token
        },
        body: JSON.stringify({ name: name })
    })
    .then(res => res.json())
    .then(data => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Add';
        }
        if (data.success && data.item) {
            const select = document.getElementById('qaCategoryId');
            if (select) {
                const opt = document.createElement('option');
                opt.value = data.item.id;
                opt.textContent = data.item.name;
                opt.selected = true;
                select.insertBefore(opt, select.lastElementChild);
                select.value = data.item.id;
            }
            if (input) input.value = '';
            toggleQaNewCategory(false);
            renderQaAutoCover();
        } else {
            if (errDiv) {
                errDiv.textContent = data.message || 'Error saving category';
                errDiv.classList.remove('d-none');
            }
        }
    })
    .catch(err => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Add';
        }
        if (errDiv) {
            errDiv.textContent = 'Server connection error';
            errDiv.classList.remove('d-none');
        }
    });
}

function selectQaCoverTheme(theme) {
    currentQaTheme = QA_PALETTES[theme] ? theme : 'indigo';
    const themeInput = document.getElementById('qaCoverTheme');
    if (themeInput) themeInput.value = currentQaTheme;

    document.querySelectorAll('.qa-theme-btn').forEach(btn => {
        if (btn.dataset.theme === currentQaTheme) {
            btn.classList.add('active');
            btn.style.outline = '2px solid #2563eb';
            btn.style.outlineOffset = '2px';
        } else {
            btn.classList.remove('active');
            btn.style.outline = 'none';
        }
    });

    renderQaAutoCover();
}

function renderQaAutoCover() {
    const canvas = document.getElementById('qaCoverCanvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const pal = QA_PALETTES[currentQaTheme] || QA_PALETTES.indigo;
    const title = (document.getElementById('qaTitle')?.value || 'Book Title').trim();
    const author = (document.getElementById('qaAuthorName')?.value || '').trim();
    const firstLetter = title ? title.charAt(0) : 'B';

    const W = canvas.width;  // 300
    const H = canvas.height; // 440

    // 1. Background Gradient
    const bgGrad = ctx.createLinearGradient(0, 0, W, H);
    bgGrad.addColorStop(0, pal.from);
    bgGrad.addColorStop(0.5, pal.mid);
    bgGrad.addColorStop(1, pal.to);
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, W, H);

    // 2. Pattern Overlay
    ctx.fillStyle = 'rgba(255, 255, 255, 0.05)';
    for (let x = 10; x < W; x += 20) {
        for (let y = 10; y < H; y += 20) {
            ctx.beginPath();
            ctx.arc(x, y, 1.2, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    // 3. Ornate Golden/Accent Border
    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 1.5;
    ctx.globalAlpha = 0.4;
    ctx.strokeRect(12, 12, W - 24, H - 24);
    ctx.globalAlpha = 1.0;

    // 4. Header Brand Badge
    ctx.fillStyle = pal.accent;
    ctx.globalAlpha = 0.2;
    ctx.beginPath();
    ctx.roundRect(W / 2 - 75, 26, 150, 22, 11);
    ctx.fill();
    ctx.globalAlpha = 1.0;

    const pubSelect = document.getElementById('qaPublisherId');
    const pubNameText = (pubSelect && pubSelect.selectedIndex >= 0 ? pubSelect.options[pubSelect.selectedIndex].text : 'IDEA PUBLICATION').trim();

    ctx.fillStyle = pal.accent;
    ctx.font = 'bold 10px "Inter", "SolaimanLipi", sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(pubNameText.toUpperCase(), W / 2, 41);

    // 5. Stylized Central Letter Monogram
    ctx.fillStyle = 'rgba(0, 0, 0, 0.35)';
    ctx.beginPath();
    ctx.arc(W / 2, 140, 52, 0, Math.PI * 2);
    ctx.fill();

    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 2;
    ctx.globalAlpha = 0.6;
    ctx.beginPath();
    ctx.arc(W / 2, 140, 48, 0, Math.PI * 2);
    ctx.stroke();
    ctx.globalAlpha = 1.0;

    ctx.fillStyle = pal.accent;
    ctx.font = 'bold 56px "Noto Serif Bengali", "Kalpurush", serif';
    ctx.textBaseline = 'middle';
    ctx.fillText(firstLetter, W / 2, 142);
    ctx.textBaseline = 'alphabetic';

    // 6. Bengali Book Title with Word-Wrap
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 18px "SolaimanLipi", "Hind Siliguri", sans-serif';
    const words = title.split(' ');
    let lines = [];
    let currentLine = '';

    words.forEach(word => {
        const testLine = currentLine ? currentLine + ' ' + word : word;
        const testWidth = ctx.measureText(testLine).width;
        if (testWidth > W - 50 && currentLine) {
            lines.push(currentLine);
            currentLine = word;
        } else {
            currentLine = testLine;
        }
    });
    if (currentLine) lines.push(currentLine);

    if (lines.length > 3) {
        lines = lines.slice(0, 3);
        lines[2] += '...';
    }

    let startY = 245;
    const lineHeight = 24;
    lines.forEach((line, idx) => {
        ctx.fillText(line, W / 2, startY + (idx * lineHeight));
    });

    const dividerY = startY + (lines.length * lineHeight) + 6;

    // 7. Divider Accent Line
    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 1.5;
    ctx.globalAlpha = 0.7;
    ctx.beginPath();
    ctx.moveTo(W / 2 - 40, dividerY);
    ctx.lineTo(W / 2 + 40, dividerY);
    ctx.stroke();
    ctx.globalAlpha = 1.0;

    // 8. Author Name
    ctx.fillStyle = pal.sub;
    ctx.font = '13px "SolaimanLipi", "Hind Siliguri", sans-serif';
    ctx.fillText(author, W / 2, dividerY + 26);

    // 9. Footer Watermark
    ctx.fillStyle = 'rgba(255, 255, 255, 0.45)';
    ctx.font = '9.5px "SolaimanLipi", sans-serif';
    ctx.fillText('আইডিয়া প্রকাশন • প্রিমিয়াম সংস্করণ', W / 2, H - 22);

    // Update base64 hidden field
    const base64Input = document.getElementById('qaAutoCoverBase64');
    if (base64Input) {
        base64Input.value = canvas.toDataURL('image/png', 0.92);
    }
}

function previewQaSelectedCover(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const previewImg = document.getElementById('qaCoverFilePreview');
            const canvas = document.getElementById('qaCoverCanvas');
            const resetBtn = document.getElementById('qaResetAutoCoverBtn');

            if (previewImg) {
                previewImg.src = e.target.result;
                previewImg.classList.remove('d-none');
            }
            if (canvas) canvas.classList.add('d-none');
            if (resetBtn) resetBtn.classList.remove('d-none');

            const base64Input = document.getElementById('qaAutoCoverBase64');
            if (base64Input) base64Input.value = '';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function resetToQaAutoCover() {
    const input = document.getElementById('qaCoverInput');
    const previewImg = document.getElementById('qaCoverFilePreview');
    const canvas = document.getElementById('qaCoverCanvas');
    const resetBtn = document.getElementById('qaResetAutoCoverBtn');

    if (input) input.value = '';
    if (previewImg) {
        previewImg.src = '';
        previewImg.classList.add('d-none');
    }
    if (canvas) canvas.classList.remove('d-none');
    if (resetBtn) resetBtn.classList.add('d-none');

    renderQaAutoCover();
}

// ── Quick Add pricing: the shared price table (public/js/book-price-grid.js) does all of it ──
function qaPriceGrid() { return document.querySelector('#quickAddBookModal [data-bpg-grid]'); }
function qaPricingReset() {
    const g = qaPriceGrid();
    if (g && window.BookPriceGrid) window.BookPriceGrid.reset(g);
}
// Older inline handlers point here; the table recalculates by itself.
function qaPricing() {}
function recalcQaPricingFromMrp() {}
function recalcQaSalePriceFromCommission() {}
function recalcQaSaleCommissionFromPrice() {}
function recalcQaCostPriceFromCommission() {}
function recalcQaBuyCommissionFromPrice() {}
window.qaPricing = qaPricing;


// ── 1-Click Fast Submit Handler ──
function handleQuickAddBookSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('qaSubmitBtn');
    const alertBox = document.getElementById('qaAlertBox');
    const form = document.getElementById('quickAddBookForm');
    const formData = new FormData(form);

    const fileInput = document.getElementById('qaCoverInput');
    if (fileInput && fileInput._ccBlob) {
        formData.set('cover_image_file', fileInput._ccBlob, fileInput._ccBlob.name || 'cover.jpg');
    }
    if (!fileInput || ((!fileInput.files || fileInput.files.length === 0) && !fileInput._ccBlob)) {
        const canvas = document.getElementById('qaCoverCanvas');
        if (canvas) {
            formData.set('auto_cover_base64', canvas.toDataURL('image/png', 0.92));
        }
    }

    if (btn) {
        btn.disabled = true;
        btn.classList.add('is-busy');
        btn.textContent = 'প্রকাশ হচ্ছে…';
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    fetch("{{ route('admin.books.quick-store') }}", {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({ success: false, message: 'Server response error' }));
        if (res.ok && data.success) {
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-success p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(data.message || 'বইটি সফলভাবে ক্যাটালগে যুক্ত হয়েছে!')}</div>`;
            }
            if (typeof window.SwalToast === 'function') {
                window.SwalToast('success', data.message || 'বইটি সফলভাবে ক্যাটালগে যুক্ত হয়েছে!');
            } else if (typeof showBookToast === 'function') {
                showBookToast('success', data.message || 'বইটি সফলভাবে ক্যাটালগে যুক্ত হয়েছে!');
            }
            setTimeout(() => {
                location.reload();
            }, 750);
        } else {
            let errorText = data.message || 'বই যুক্ত করতে ব্যর্থ হয়েছে।';
            if (data.errors) {
                const errorList = Object.values(data.errors).flat();
                errorText = errorList.join(' · ');
            }
            if (alertBox) {
                alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">${admEsc(errorText)}</div>`;
            }
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-busy');
                btn.textContent = 'Publish';
            }
        }
    })
    .catch(err => {
        console.error('Quick book add error:', err);
        if (alertBox) {
            alertBox.innerHTML = `<div class="alert alert-danger p-2.5 small mb-3 rounded-3 shadow-xs">সার্ভারের সাথে সংযোগ বিচ্ছিন্ন হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।</div>`;
        }
        if (btn) {
            btn.disabled = false;
            btn.classList.remove('is-busy');
                btn.textContent = 'Publish';
        }
    });
}

/* ── Global Window Exports for Books Management ── */
window.openQuickAddBookModal = openQuickAddBookModal;
window.handleQuickAddBookSubmit = handleQuickAddBookSubmit;
window.selectQaCoverTheme = selectQaCoverTheme;
window.renderQaAutoCover = renderQaAutoCover;
window.previewQaSelectedCover = previewQaSelectedCover;
window.resetToQaAutoCover = resetToQaAutoCover;
window.recalcQaPricingFromMrp = recalcQaPricingFromMrp;
window.recalcQaSalePriceFromCommission = recalcQaSalePriceFromCommission;
window.recalcQaSaleCommissionFromPrice = recalcQaSaleCommissionFromPrice;
window.recalcQaCostPriceFromCommission = recalcQaCostPriceFromCommission;
window.recalcQaBuyCommissionFromPrice = recalcQaBuyCommissionFromPrice;
window.onQaCategoryChange = onQaCategoryChange;
window.toggleQaNewCategory = toggleQaNewCategory;
window.quickSaveNewCat = quickSaveNewCat;
window.openQuickEditModal = openQuickEditModal;
window.handleQuickBookEditSubmit = handleQuickBookEditSubmit;
window.onQeCoverTypeChange = onQeCoverTypeChange;
window.onQeStockQtyChange = onQeStockQtyChange;
window.recalcPricingFromMrp = recalcPricingFromMrp;
window.recalcSalePriceFromCommission = recalcSalePriceFromCommission;
window.recalcSaleCommissionFromPrice = recalcSaleCommissionFromPrice;
window.recalcHardcoverPricingFromMrp = recalcHardcoverPricingFromMrp;
window.recalcHardcoverSalePriceFromCommission = recalcHardcoverSalePriceFromCommission;
window.recalcHardcoverSaleCommissionFromPrice = recalcHardcoverSaleCommissionFromPrice;
window.recalcCostPriceFromCommission = recalcCostPriceFromCommission;
window.recalcBuyCommissionFromPrice = recalcBuyCommissionFromPrice;
window.previewSelectedCover = previewSelectedCover;
window.openBarcodeModal = openBarcodeModal;
window.copyBookShareLink = copyBookShareLink;
window.downloadBookShortcut = downloadBookShortcut;
window.ajaxApproveBook = ajaxApproveBook;
window.openBookRejectModal = openBookRejectModal;
window.ajaxRejectBookSubmit = ajaxRejectBookSubmit;
window.ajaxSetBookPending = ajaxSetBookPending;
window.toggleBookActive = toggleBookActive;
window.confirmDeleteBook = confirmDeleteBook;
window.syncAllBookSerials = syncAllBookSerials;
window.exportBooksToCSV = exportBooksToCSV;
window.showBookToast = showBookToast;
</script>
@endpush

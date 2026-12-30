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
                ['মোট',     $stats['total'] ?? 0,             route('admin.books'),                                                                                                   $noFilter, 'primary'],
                ['প্রকাশকের বই যাচাই', $stats['publisher_pending'] ?? 0, route('admin.books', ['mod_status' => 'pending', 'publisher_id' => 'registered']),                                    request('publisher_id') === 'registered' && request('mod_status') === 'pending', 'indigo'],
                ['অপেক্ষমাণ',   $stats['pending'] ?? 0,           route('admin.books', array_merge(request()->except(['mod_status', 'page']), ['mod_status' => 'pending'])),             request('mod_status') === 'pending' && request('publisher_id') !== 'registered', 'warning'],
                ['চালু',      $stats['active'] ?? 0,            route('admin.books', array_merge(request()->except(['is_active', 'mod_status', 'page']), ['is_active' => '1'])),       request('is_active') === '1', 'success'],
                ['প্রি-অর্ডার', $stats['pre_order'] ?? 0,         route('admin.books', array_merge(request()->except(['stock', 'page']), ['stock' => 'pre_order'])),                      request('stock') === 'pre_order', 'info'],
                ['স্টক কম বা শেষ',     ($stats['low_stock'] ?? 0) + ($stats['out_stock'] ?? 0), route('admin.books', array_merge(request()->except(['stock', 'page']), ['stock' => 'attention'])), in_array(request('stock'), ['low', 'out', 'attention'], true), 'danger'],
            ];
        @endphp
        @foreach($kpis as [$kLabel, $kValue, $kUrl, $kActive, $kTone])
            <a href="{{ $kUrl }}" class="bk-kpi bk-kpi--{{ $kTone }} {{ $kActive ? 'is-active' : '' }}">
                <span class="bk-kpi__label">{{ $kLabel }}</span>
                <span class="bk-kpi__value">{{ \App\Support\Bn::text(number_format($kValue)) }}</span>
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
                <b>{{ \App\Support\Bn::text($dupCount) }}টি কোড একাধিক বইয়ে আছে</b>
                <span>{{ collect($dupCodes['sku'])->merge($dupCodes['idea_serial_no'])->take(6)->implode(', ') }}{{ \App\Support\Bn::text($dupCount > 6 ? ' …' : '') }} — বারকোড স্ক্যানে ভুল বই আসতে পারে। পুরোনো বই কোড রাখবে, নতুনটি নতুন কোড পাবে।</span>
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
                    বাছাই @if($advCount)<span class="badge bg-primary rounded-pill ms-1">{{ \App\Support\Bn::text($advCount) }}</span>@endif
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
                        ['সব',      [],                          !request()->hasAny(['stock', 'discount_only', 'is_active', 'mod_status', 'missing'])],
                        ['চালু',     ['is_active' => '1'],        request('is_active') === '1' && !request()->filled('missing')],
                        ['খসড়া',    ['is_active' => '0'],        request('is_active') === '0'],
                        ['অপেক্ষমাণ',  ['mod_status' => 'pending'], request('mod_status') === 'pending'],
                        ['স্টক কম',      ['stock' => 'low'],          request('stock') === 'low'],
                        ['স্টক শেষ',      ['stock' => 'out'],          request('stock') === 'out'],
                        ['ছাড়ে', ['discount_only' => '1'],    request()->boolean('discount_only')],
                        ['দাম নেই',  ['missing' => 'price', 'is_active' => '1'], request('missing') === 'price'],
                        ['তথ্য কম',  ['missing' => 'info', 'is_active' => '1'],  request('missing') === 'info'],
                    ];
                    $chipKeep = request()->only(['search', 'sort', 'per_page', 'category_id', 'author_id', 'publisher_id', 'genre', 'cover_type', 'letter']);
                @endphp
                @foreach($chips as [$cLabel, $cParams, $cActive])
                    <a href="{{ route('admin.books', array_merge($chipKeep, $cParams)) }}" class="bk-chip {{ $cActive ? 'is-active' : '' }}">{{ $cLabel }}</a>
                @endforeach
                <span class="bk-count" id="bkCount" aria-live="polite">{{ \App\Support\Bn::text(number_format($books->total())) }}টি বই</span>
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
                            <option value="in_stock" @selected(request('stock') === 'in_stock')>স্টক আছে (৫-এর বেশি)</option>
                            <option value="low" @selected(request('stock') === 'low')>কম (৫ বা তার কম)</option>
                            <option value="out" @selected(request('stock') === 'out')>নেই</option>
                            <option value="attention" @selected(request('stock') === 'attention')>কম ও শেষ</option>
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
                        খোঁজা হচ্ছে: "{{ request('search') }}"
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
                        স্টক: {{ \App\Support\Bn::text(['in_stock' => 'আছে', 'low' => 'কম', 'out' => 'শেষ', 'attention' => 'কম বা শেষ', 'pre_order' => 'প্রি-অর্ডার'][request('stock')] ?? request('stock')) }}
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
                        দাম: ৳{{ request('min_price', '0') }} - ৳{{ request('max_price', '∞') }}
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
                            $binding = $book->cover_type === 'both' ? 'পেপারব্যাক ও হার্ডকভার' : ($book->cover_type === 'hardcover' ? 'হার্ডকভার' : 'পেপারব্যাক');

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
                                            <b>৳{{ \App\Support\Bn::text(number_format($paperSale)) }}</b>
                                            @if($hasPaperDiscount)<s>৳{{ \App\Support\Bn::text(number_format($paperPrice)) }}</s>@endif
                                        </span>
                                    @endif
                                    @if($hardPrice > 0)
                                        <span class="bk-price__line">
                                            <span class="bk-price__kind">হার্ড</span>
                                            <b>৳{{ \App\Support\Bn::text(number_format($hardSale)) }}</b>
                                            @if($hasHardDiscount)<s>৳{{ \App\Support\Bn::text(number_format($hardPrice)) }}</s>@endif
                                        </span>
                                    @endif
                                    @if($paperPrice <= 0 && $hardPrice <= 0)
                                        <span class="bk-price__none">দাম ঠিক করুন</span>
                                    @endif
                                    @if($cost > 0)
                                        <span class="bk-price__cost" id="bookCostDisplay_{{ $book->id }}">খরচ ৳{{ \App\Support\Bn::text(number_format($cost)) }}@if($margin !== null) · <em class="{{ $margin < 0 ? 'is-neg' : '' }}">{{ $margin }}%</em>@endif</span>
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
                <div class="small text-muted">দেখানো হচ্ছে {{ \App\Support\Bn::text($books->firstItem()) }}–{{ \App\Support\Bn::text($books->lastItem()) }} of {{ \App\Support\Bn::text(number_format($books->total())) }} টি বই</div>
                @if ($books->hasPages())<div>{{ $books->onEachSide(1)->links() }}</div>@endif
            </div>
        @endif
        </div>
    </div>

</div>


{{-- Bulk actions: appear when books are ticked --}}
<div class="bk-bulkbar" id="bkBulkBar" role="region" aria-label="বাছাই করা বই" hidden>
    <span class="bk-bulkbar__count"><b id="bkBulkCount">0</b> বাছাই করা</span>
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
                                <img id="qaCoverFilePreview" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="প্রচ্ছদ" class="d-none w-100 h-100" style="object-fit: cover;">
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
                                            নতুন যোগ
                                        </button>
                                    </div>
                                    <select id="qaCategoryId" name="category_id" class="form-select form-select-sm fw-semibold" onchange="onQaCategoryChange(this)">
                                        @php $currentFilterCat = request('category_id'); @endphp
                                        @foreach($categories as $cId => $cName)
                                            <option value="{{ $cId }}" @selected($currentFilterCat ? ($cId == $currentFilterCat) : ($cId == ($bibidhId ?? 0)))>{{ $cName }}</option>
                                        @endforeach
                                        <option value="custom_new">নতুন যোগ...</option>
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
                                        <span class="input-group-text">টি</span>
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
                        <input id="gmNameEn" name="name_en" type="text" class="form-control form-control-sm" maxlength="150" placeholder="না দিলেও চলবে">
                    </div>
                    <div class="col-sm-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary btn-sm w-100" id="gmAddBtn">যোগ করুন</button>
                    </div>
                </form>
                <div class="small text-muted mb-2">একটি নাম দিলেই হয়; অন্যটি আর ঠিকানার কোড নিজে তৈরি হবে।</div>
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
            throw new Error(first || data.message || 'সেভ হয়নি। আবার চেষ্টা করুন।');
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
                                <img src="/images/placeholder/cover.svg" 
                                     id="qeCoverPreview" 
                                     alt="প্রচ্ছদ"
                                     class="rounded-3 border shadow-sm bg-light" 
                                     style="width: 125px; height: 175px; object-fit: cover; display: block;"
                                     onerror="this.onerror=null;this.src='/images/placeholder/cover.svg';">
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
                                        <span class="input-group-text">টি</span>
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
<script>window.booksPage = {
    booksQuickUpdate: {{ Js::from(route('admin.books.quick-update')) }},
    booksSyncSerials: {{ Js::from(route("admin.books.sync-serials")) }},
    quickCategory: {{ Js::from(Route::has('admin.quick.category') ? route('admin.quick.category') : url('/admin/quick/category')) }},
    booksQuickStore: {{ Js::from(route('admin.books.quick-store')) }},
    booksPrintLabels: {{ Js::from(route('admin.books.print-labels')) }},
};</script>
<script src="{{ asset('js/admin-books.js') }}?v={{ @filemtime(public_path('js/admin-books.js')) ?: 1 }}"></script>
@endpush

@extends('layouts.admin')

@section('title', 'সব ই-বুক')
@section('heading', 'সব ই-বুক')

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">সব ই-বুক</li>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-books.css') }}?v={{ @filemtime(public_path('css/admin-books.css')) ?: 1 }}">
@endpush

@section('actions')
    <div class="bk-actions">
        <a href="{{ route('admin.content.create', 'ebooks') }}" class="btn btn-primary bk-btn-main">যোগ করুন</a>
        <a href="{{ route('admin.ebooks', ['mod_status' => 'pending']) }}" class="btn btn-warning bk-btn-main text-dark">
            পর্যালোচনা
            @if(($stats['pending'] ?? 0) > 0)<span class="badge bg-danger rounded-pill ms-1">{{ $stats['pending'] }}</span>@endif
        </a>
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary bk-btn-main dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 bk-more-menu">
                <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#ebookSettingsModal">সেটিংস</button></li>
                <li><button type="button" class="dropdown-item" onclick="exportEbooksToCSV()">নামান</button></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="{{ route('ebook.index') }}" target="_blank" rel="noopener">লাইব্রেরি</a></li>
            </ul>
        </div>
    </div>
@endsection

@section('content')
<div class="d-flex flex-column gap-3">

    {{-- Flash Notifications --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-0 shadow-xs rounded-4" role="alert">
            <i class="fa-solid fa-circle-check fs-5 me-2 text-success"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button>
        </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- 1. KPI SUMMARY STRIP                                                      --}}
    {{-- ========================================================================= --}}
    @php
        $noFilter = !request()->hasAny(['price_type', 'is_active', 'mod_status', 'category_id', 'author_id', 'search']);
        $kpis = [
            ['মোট',   $stats['total'] ?? 0,       route('admin.ebooks'), $noFilter, 'primary'],
            ['অপেক্ষমাণ', $stats['pending'] ?? 0,     route('admin.ebooks', array_merge(request()->except(['mod_status', 'page']), ['mod_status' => 'pending'])), request('mod_status') === 'pending', 'warning'],
            ['চালু',    $stats['active'] ?? 0,      route('admin.ebooks', array_merge(request()->except(['is_active', 'page']), ['is_active' => '1'])), request('is_active') === '1', 'success'],
            ['বিক্রি',    $stats['total_sales'] ?? 0, route('admin.ebooks', array_merge(request()->except(['price_type', 'page']), ['price_type' => 'paid'])), request('price_type') === 'paid', 'info'],
        ];
        $advKeys = ['category_id', 'author_id', 'price_type', 'mod_status', 'is_active'];
        $advCount = collect($advKeys)->filter(fn ($k) => request()->filled($k))->count();
    @endphp
    <div class="bk-kpis" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
        @foreach($kpis as [$kLabel, $kValue, $kUrl, $kActive, $kTone])
            <a href="{{ $kUrl }}" class="bk-kpi bk-kpi--{{ $kTone }} {{ $kActive ? 'is-active' : '' }}">
                <span class="bk-kpi__label">{{ $kLabel }}</span>
                <span class="bk-kpi__value">{{ \App\Support\Bn::text(number_format($kValue)) }}</span>
            </a>
        @endforeach
    </div>

    {{-- Reader reviews: shown on the book's page only after approval --}}
    @if($waitingReviews->isNotEmpty())
        <section class="adm-card p-3 shadow-sm border-0" id="ebookReviews">
            <h2 class="h6 fw-bold mb-3">অনুমোদনের অপেক্ষায় রিভিউ <span class="badge bg-danger rounded-pill">@bn($waitingReviews->count())</span></h2>
            <div class="d-flex flex-column gap-2">
                @foreach($waitingReviews as $rv)
                    <div class="d-flex flex-wrap align-items-start gap-3 p-3 border rounded-3">
                        <div class="flex-grow-1" style="min-width: 220px;">
                            <div class="fw-bold">{{ $reviewBooks[$rv->ebook_id]->title ?? 'মুছে ফেলা বই' }} <span class="text-warning text-nowrap ms-1" aria-label="@bn($rv->rating) তারা">@for($i = 0; $i < (int) $rv->rating; $i++)<i class="fa-solid fa-star"></i>@endfor</span></div>
                            <p class="mb-1" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $rv->comment }}</p>
                            <small class="text-muted">{{ $rv->user?->name ?: ($rv->reviewer_name ?: 'পাঠক') }}{{ $rv->user_id ? '' : ' (অতিথি)' }}{{ $rv->reviewer_phone ? ' · ' . $rv->reviewer_phone : '' }} · {{ \App\Support\Bn::date($rv->created_at) }}</small>
                        </div>
                        <form action="{{ route('admin.ebooks.review', $rv->id) }}" method="POST" class="d-flex gap-2">
                            @csrf
                            <button name="do" value="approve" class="btn btn-success"><i class="fa-solid fa-check me-1"></i> প্রকাশ করুন</button>
                            <button name="do" value="delete" class="btn btn-outline-danger" onclick="return confirm('রিভিউটি মুছে ফেলবেন?')"><i class="fa-solid fa-trash me-1"></i> মুছুন</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($noSample->isNotEmpty())
        <div class="alert alert-warning mb-0">
            <strong>@bn($noSample->count())টি পেইড ই-বুকে নমুনা নেই।</strong> PDF বইয়ের নমুনা নিজে তৈরি হয় না, তাই ক্রেতা কিছু না দেখেই কিনছেন। বই খুলে “Sample” ঘরে প্রথম কয়েক পাতার PDF দিন:
            @foreach($noSample->take(8) as $ns)<a href="{{ route('admin.content.edit', ['ebooks', $ns->id]) }}" class="alert-link">{{ $ns->title }}</a>{{ $loop->last ? '' : ', ' }}@endforeach
        </div>
    @endif

    <div class="adm-card p-3 shadow-sm border-0">
        <form action="{{ route('admin.ebooks') }}" method="GET" id="ebooksFilterForm" class="d-flex flex-column gap-2" role="search">
            <div class="bk-searchrow">
                <div class="bk-search">
                    <input type="search" name="search" id="ebookSearchInput" value="{{ request('search') }}" class="form-control bk-search__input" autocomplete="off" enterkeyhint="search" aria-label="খুঁজুন">
                    <button type="submit" class="btn btn-primary bk-search__go">খুঁজুন</button>
                </div>
                <button type="button" class="btn btn-outline-secondary bk-filter-toggle" data-bs-toggle="collapse" data-bs-target="#ebAdmFilters" aria-expanded="{{ $advCount ? 'true' : 'false' }}">
                    বাছাই @if($advCount)<span class="badge bg-primary rounded-pill ms-1">{{ \App\Support\Bn::text($advCount) }}</span>@endif
                </button>
                <select name="sort" class="form-select bk-sort" onchange="this.form.submit()" aria-label="সাজান">
                    @foreach(['latest' => 'নতুন আগে', 'oldest' => 'পুরনো আগে', 'title_asc' => 'নাম অনুসারে', 'price_low' => 'দাম: কম থেকে বেশি', 'price_high' => 'দাম: বেশি থেকে কম', 'sales_high' => 'বেশি বিক্রি'] as $v => $l)
                        <option value="{{ $v }}" @selected(request('sort', 'latest') === $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>

            <div class="bk-chips" role="group" aria-label="দ্রুত বাছাই">
                @foreach([['সব', []], ['চালু', ['is_active' => '1']], ['খসড়া', ['is_active' => '0']], ['অপেক্ষমাণ', ['mod_status' => 'pending']], ['ফ্রি', ['price_type' => 'free']], ['দাম আছে', ['price_type' => 'paid']]] as [$cl, $cp])
                    @php $on = $cp ? collect($cp)->every(fn ($v, $k) => (string) request($k) === (string) $v) : $noFilter; @endphp
                    <a href="{{ route('admin.ebooks', array_merge(request()->only(['search', 'sort', 'per_page']), $cp)) }}" class="bk-chip {{ $on ? 'is-active' : '' }}">{{ $cl }}</a>
                @endforeach
                <span class="bk-count">{{ \App\Support\Bn::text(number_format($ebooks->total())) }}</span>
            </div>

            <div class="collapse {{ $advCount ? 'show' : '' }}" id="ebAdmFilters">
                <div class="row g-2 pt-2 border-top">
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="efReview">পর্যালোচনা</label>
                        <select name="mod_status" id="efReview" class="form-select" onchange="this.form.submit()">
                            <option value="">সব</option>
                            <option value="approved" @selected(request('mod_status') === 'approved')>অনুমোদিত</option>
                            <option value="pending" @selected(request('mod_status') === 'pending')>অপেক্ষমাণ</option>
                            <option value="rejected" @selected(request('mod_status') === 'rejected')>বাতিল হয়েছে</option>
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="efCat">বিভাগ</label>
                        <select name="category_id" id="efCat" class="form-select" onchange="this.form.submit()">
                            <option value="">সব</option>
                            @foreach ($categories as $catId => $catName)
                                <option value="{{ $catId }}" @selected((string) request('category_id') === (string) $catId)>{{ $catName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="efAuthor">লেখক</label>
                        <select name="author_id" id="efAuthor" class="form-select" onchange="this.form.submit()">
                            <option value="">সব</option>
                            @foreach ($authors as $aId => $aName)
                                <option value="{{ $aId }}" @selected((string) request('author_id') === (string) $aId)>{{ $aName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="bk-label" for="efPer">সারি</label>
                        <select name="per_page" id="efPer" class="form-select" onchange="this.form.submit()">
                            @foreach([10, 20, 50, 100] as $pp)<option value="{{ $pp }}" @selected((int) request('per_page', 20) === $pp)>{{ $pp }}</option>@endforeach
                        </select>
                    </div>
                    @if(request()->hasAny(['search', 'author_id', 'category_id', 'price_type', 'is_active', 'mod_status']))
                        <div class="col-12"><a href="{{ route('admin.ebooks') }}" class="btn btn-outline-secondary">মুছে দিন</a></div>
                    @endif
                </div>
            </div>
        </form>
    </div>

    {{-- ========================================================================= --}}
    {{-- 3. DYNAMIC E-BOOKS DATA TABLE                                             --}}
    {{-- ========================================================================= --}}
    <div class="adm-card p-0 overflow-hidden shadow-sm border-0 rounded-4 bg-white">
        <div class="table-responsive">
            <table class="table adm-table align-middle mb-0" id="adminEbooksTable">
                <thead class="table-light small fw-bold text-secondary">
                    <tr>
                        <th class="ps-3" style="width: 45px;">#</th>
                        <th style="min-width: 250px;">বই</th>
                        <th style="min-width: 170px;">লেখক</th>
                        <th>বিভাগ</th>
                        <th>দাম</th>
                        <th>বিক্রি</th>
                        <th class="text-center" style="min-width: 110px;">পর্যালোচনা</th>
                        <th class="text-center" style="min-width: 90px;">চলছে</th>
                        <th class="text-end pe-3" style="min-width: 160px;">কাজ</th>
                    </tr>
                </thead>
                <tbody class="small">
                    @forelse ($ebooks as $index => $ebook)
                        @php
                            $coverUrl = $ebook->cover_url ?: '/images/placeholder/cover.svg';
                            $price = (float) $ebook->price;
                            $discount = (float) ($ebook->discount_price ?? 0);
                            $hasDiscount = $discount > 0 && $discount < $price;
                            $isFree = $price <= 0;
                            $isAuthorKdp = !empty($ebook->author_user_id) || !empty($ebook->submitted_by);
                        @endphp
                        <tr id="ebook-row-{{ $ebook->id }}">
                            {{-- Index --}}
                            <td class="ps-3 text-muted font-monospace">
                                {{ \App\Support\Bn::text(($ebooks->currentPage() - 1) * $ebooks->perPage() + $index + 1) }}
                            </td>
                            
                            {{-- Ebook Cover & Details --}}
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="position-relative flex-shrink-0" style="width: 48px; height: 68px;">
                                        <img src="{{ $coverUrl }}" alt="{{ $ebook->title }}" 
                                             class="rounded border shadow-xs" style="width: 100%; height: 100%; object-fit: cover;">
                                        <span class="badge bg-dark bg-opacity-75 text-white position-absolute bottom-0 start-0 m-0.5 p-0.5 rounded" style="font-size: 12px;">
                                            {{ $ebook->format_badge }}
                                        </span>
                                    </div>
                                    <div class="overflow-hidden" style="max-width: 260px;">
                                        <a href="{{ route('ebook.show', $ebook->slug ?? $ebook->id) }}" target="_blank" rel="noopener" 
                                           class="fw-bold text-dark text-decoration-none hover-primary d-block text-truncate mb-0.5" title="{{ $ebook->title }}">
                                            {{ $ebook->title }}
                                        </a>
                                        <div class="d-flex flex-wrap align-items-center gap-1.5 small text-muted" style="font-size: 12px;">
                                            @if($ebook->isbn)
                                                <span class="badge bg-light text-muted border font-monospace px-1.5 py-0.5">{{ $ebook->isbn }}</span>
                                            @endif
                                            @if($ebook->pages)
                                                <span><i class="fa-solid fa-file-lines me-0.5"></i>{{ \App\Support\Bn::text($ebook->pages) }}p</span>
                                            @endif
                                            @if(\App\Support\EbookShop::hasSample($ebook))
                                                <span class="badge bg-info-subtle text-info" style="font-size: 9.5px;">নমুনা দেখুন</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- Author & Submitter Source --}}
                            <td>
                                <div class="fw-semibold text-dark small mb-0.5">
                                    @if($ebook->authorLink)
                                        <a href="{{ route('admin.ebooks', ['author_id' => $ebook->authorLink->id]) }}" class="text-decoration-none text-primary hover-underline">
                                            <i class="fa-solid fa-user-pen me-1 text-muted"></i>{{ $ebook->authorLink->name }}
                                        </a>
                                    @elseif($ebook->author)
                                        <a href="{{ route('admin.ebooks', ['author_id' => $ebook->author->id]) }}" class="text-decoration-none text-primary hover-underline">
                                            <i class="fa-solid fa-user-pen me-1 text-muted"></i>{{ $ebook->author->name }}
                                        </a>
                                    @else
                                        <span class="text-dark">{{ $ebook->author_name ?? '—' }}</span>
                                    @endif
                                </div>
                                <div>
                                    @if($isAuthorKdp)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 12px;">
                                            <i class="fa-solid fa-feather-pointed me-0.5"></i> লেখক নিজে তুলেছেন
                                        </span>
                                    @else
                                        <span class="small text-muted" style="font-size: 12px;">
                                            <i class="fa-solid fa-building me-1 text-secondary"></i>{{ $ebook->publisher?->name ?? 'Idea Prakashan' }}
                                        </span>
                                    @endif
                                </div>
                            </td>

                            {{-- Category --}}
                            <td>
                                @if($ebook->category)
                                    <a href="{{ route('admin.ebooks', ['category_id' => $ebook->category->id]) }}" class="text-decoration-none">
                                        <span class="badge bg-light text-primary border rounded-pill px-2.5 py-1">
                                            {{ $ebook->category->name }}
                                        </span>
                                    </a>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>

                            {{-- Pricing & Royalty --}}
                            <td>
                                @if($isFree)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-bold">বিনামূল্যে</span>
                                @elseif($hasDiscount)
                                    <div class="fw-bold text-primary font-monospace">৳{{ \App\Support\Bn::text(number_format($discount, 2)) }}</div>
                                    <div class="small text-muted text-decoration-line-through font-monospace">৳{{ \App\Support\Bn::text(number_format($price, 2)) }}</div>
                                @else
                                    <div class="fw-bold text-dark font-monospace">৳{{ \App\Support\Bn::text(number_format($price, 2)) }}</div>
                                @endif
                                <div class="small text-success fw-semibold font-monospace mt-0.5" style="font-size: 12px;">
                                    রয়্যালটি: {{ $ebook->royalty_percentage ?: '50' }}%
                                </div>
                            </td>

                            {{-- Sales / Downloads --}}
                            <td>
                                <strong class="text-dark font-monospace fs-6">{{ \App\Support\Bn::text(number_format($ebook->sales_count ?? 0)) }}</strong>
                                <small class="text-muted d-block">টি বিক্রি • {{ \App\Support\Bn::text(number_format($ebook->read_count ?? $ebook->download_count ?? 0)) }} বার পড়া</small>
                            </td>

                            {{-- Moderation Review Status --}}
                            <td class="text-center">
                                @if($ebook->pending_changes || $ebook->mod_status === 'pending')
                                    <button type="button" class="btn btn-sm btn-warning fw-bold mb-1" data-bs-toggle="modal" data-bs-target="#checkModal{{ $ebook->id }}">{{ $ebook->pending_changes ? 'বদল দেখুন' : 'বই দেখুন' }}</button>
                                @endif
                                @if($ebook->mod_status === 'approved')
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1">
                                        <i class="fa-solid fa-circle-check me-1"></i> অনুমোদিত
                                    </span>
                                @elseif($ebook->mod_status === 'rejected')
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1" 
                                          title="{{ $ebook->rejection_reason ?? 'Needs Revision' }}" data-bs-toggle="tooltip">
                                        <i class="fa-solid fa-circle-xmark me-1"></i> বাতিল হয়েছে
                                    </span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-2.5 py-1">
                                        <i class="fa-solid fa-hourglass-half me-1"></i> অপেক্ষমাণ
                                    </span>
                                @endif
                            </td>

                            {{-- Live Store Toggle --}}
                            <td class="text-center">
                                <div class="form-check form-switch d-inline-block">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggle-{{ $ebook->id }}" 
                                           @checked($ebook->is_active) onchange="toggleEbookActive({{ $ebook->id }})">
                                </div>
                            </td>

                            {{-- Actions --}}
                            <td class="text-end pe-3">
                                <div class="d-inline-flex align-items-center gap-1" id="ebookActionBtns_{{ $ebook->id }}">
                                    {{-- If Pending: Show 1-Click Approve & Reject buttons --}}
                                    @if($ebook->mod_status === 'pending')
                                        <button type="button" class="btn btn-sm btn-success rounded-pill px-2.5 py-0.5 fw-semibold shadow-xs" 
                                                onclick="ajaxApproveEbook({{ $ebook->id }})" title="অনুমোদন করে দোকানে তুলুন">
                                            অনুমোদন
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-0.5" 
                                                data-bs-toggle="modal" data-bs-target="#rejectModal{{ $ebook->id }}" title="ফেরত দিন বা বদলাতে বলুন">
                                            <i class="fa-solid fa-xmark"></i>
                                        </button>
                                    @elseif($ebook->mod_status === 'rejected')
                                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2 py-0.5 fw-semibold" 
                                                onclick="ajaxApproveEbook({{ $ebook->id }})" title="আবার অনুমোদন">
                                            অনুমোদন
                                        </button>
                                    @endif

                                    {{-- DRM Reader Preview --}}
                                    <a href="{{ route('ebook.read', $ebook->slug ?? $ebook->id) }}" target="_blank" rel="noopener" 
                                       class="btn btn-sm btn-outline-info rounded-pill px-2 py-0.5" title="পড়ার পাতায় খুলুন">
                                        <i class="fa-solid fa-book-open"></i>
                                    </a>

                                    {{-- Edit --}}
                                    <a href="{{ route('admin.content.edit', ['type' => 'ebooks', 'id' => $ebook->id]) }}" 
                                       class="btn btn-sm btn-outline-primary rounded-pill px-2 py-0.5" title="সম্পাদনা">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>

                                    {{-- Delete --}}
                                    <form action="{{ route('admin.content.destroy', ['type' => 'ebooks', 'id' => $ebook->id]) }}" method="POST" class="d-inline"
                                          data-confirm="এই ই-বুক মুছবেন?" data-confirm-title="মুছুন">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-0.5" title="মুছুন">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>

                                @if($ebook->pending_changes || $ebook->mod_status === 'pending') @include('admin.partials.ebook-check', ['ebook' => $ebook]) @endif
                                {{-- Reject Modal --}}
                                <div class="modal fade text-start" id="rejectModal{{ $ebook->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content rounded-4 border-0 shadow">
                                            <form action="{{ route('admin.ebooks.reject', $ebook->id) }}" method="POST">
                                                @csrf
                                                <div class="modal-header border-bottom">
                                                    <h6 class="modal-title fw-bold text-dark">
                                                        বাতিল করুন
                                                    </h6>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                                                </div>
                                                <div class="modal-body p-4">
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-bold text-dark">কারণ <span class="text-danger">*</span></label>
                                                        <textarea name="rejection_reason" class="form-control form-control-sm rounded-3" rows="4" required></textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer bg-light">
                                                    <button type="button" class="btn btn-sm btn-light rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                                                    <button type="submit" class="btn btn-sm btn-danger rounded-pill px-4 fw-bold shadow-xs">পাঠান</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty-state py-5 text-center">
                                    <div class="rounded-circle bg-light d-inline-flex p-4 mb-3">
                                        <i class="fa-solid fa-tablet-screen-button fs-1 text-muted"></i>
                                    </div>
                                    <h5 class="fw-bold text-dark mb-1">কোনো ই-বুক পাওয়া যায়নি</h5>
                                    <p class="text-muted small mb-3">বাছাই বদলান বা নতুন ই-বুক তুলুন।</p>
                                    <a href="{{ route('admin.ebooks') }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                        <i class="fa-solid fa-rotate-left me-1"></i> সব বাছাই মুছুন
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($ebooks->hasPages())
            <div class="p-3 border-top d-flex flex-wrap align-items-center justify-content-between gap-2">
                <small class="text-muted">
                    দেখানো হচ্ছে {{ \App\Support\Bn::text($ebooks->firstItem()) }} to {{ \App\Support\Bn::text($ebooks->lastItem()) }} of {{ \App\Support\Bn::text($ebooks->total()) }} টি ই-বুক
                </small>
                <div>{{ $ebooks->links() }}</div>
            </div>
        @endif

        {{-- E-Book Global Settings Modal --}}
        <div class="modal fade" id="ebookSettingsModal" tabindex="-1" aria-labelledby="ebookSettingsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow-lg">
                    <div class="modal-header border-bottom py-3">
                        <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="ebookSettingsModalLabel">
                            
                            <span>সেটিংস</span>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                    </div>
                    <form action="{{ route('admin.ebooks.settings') }}" method="POST">
                        @csrf
                        <div class="modal-body p-4">
                            <div class="mb-3">
                                <label for="default_preview_pages" class="form-label fw-bold text-dark small mb-1">
                                    পাতা দেখুন
                                </label>
                                <div class="input-group">
                                    <input type="number" min="1" max="100" class="form-control rounded-start-3 font-monospace fw-bold" 
                                           id="default_preview_pages" name="default_preview_pages" 
                                           value="{{ $defaultPreviewPages ?? 16 }}" required>
                                    <span class="input-group-text bg-light text-muted small">পৃষ্ঠা</span>
                                </div>
                                <div class="d-flex gap-1.5 mt-2">
                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill py-0.5 px-2" onclick="document.getElementById('default_preview_pages').value = 5;">5</button>
                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill py-0.5 px-2" onclick="document.getElementById('default_preview_pages').value = 10;">10</button>
                                    <button type="button" class="btn btn-xs btn-outline-primary rounded-pill py-0.5 px-2 active fw-bold" onclick="document.getElementById('default_preview_pages').value = 16;">16</button>
                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill py-0.5 px-2" onclick="document.getElementById('default_preview_pages').value = 20;">20</button>
                                </div>
                            </div>

                            @php $lic = \App\Support\EbookLicense::settings(); @endphp
                            <hr>
                            <input type="hidden" name="allow_offline" value="0">
                            <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="allow_offline" name="allow_offline" value="1" @checked($lic['offline'])><label class="form-check-label fw-bold" for="allow_offline">ক্রেতা অফলাইনে রাখতে পারবেন</label></div>
                            <div class="row g-2 mb-3">
                                <div class="col-6"><label class="form-label small" for="offline_devices">প্রতি বই কয়টি ডিভাইসে</label><input type="number" min="1" max="10" class="form-control" id="offline_devices" name="offline_devices" value="{{ $lic['devices'] }}"></div>
                                <div class="col-6"><label class="form-label small" for="offline_days">নেট ছাড়া কত দিন চলবে</label><input type="number" min="1" max="365" class="form-control" id="offline_days" name="offline_days" value="{{ $lic['days'] }}"></div>
                            </div>
                            <input type="hidden" name="allow_print" value="0">
                            <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="allow_print" name="allow_print" value="1" @checked($lic['print'])><label class="form-check-label fw-bold" for="allow_print">ক্রেতা প্রিন্ট দিতে পারবেন</label></div>
                            <label class="form-label small" for="print_pages">একবারে সর্বোচ্চ কত পৃষ্ঠা (০ = সীমা নেই)</label>
                            <input type="number" min="0" max="500" class="form-control" id="print_pages" name="print_pages" value="{{ $lic['print_pages'] }}">
                            <div class="form-text">প্রিন্টের ঘর থেকে ক্রেতা চাইলে “Save as PDF” বেছে নিতে পারেন, ব্রাউজারে সেটা আটকানো যায় না। তাই প্রতি পাতায় ক্রেতার নাম ও নম্বর ছাপা হয়।</div>
                        </div>
                        <div class="modal-footer border-top py-2.5 px-4 bg-light bg-opacity-50">
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">বন্ধ করুন</button>
                            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold">
                                সংরক্ষণ
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script src="{{ asset('js/extracted/admin-ebooks.js') }}"></script>
@endpush
@endsection

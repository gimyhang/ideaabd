@extends('layouts.admin')

@section('title', 'প্রকাশক')
@section('heading', 'প্রকাশক')

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">প্রকাশকের তালিকা</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        @if(auth()->user()->isAdmin())<a href="{{ route('admin.same-names') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs">একই নাম মার্জ</a>@endif
        <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-xs" onclick="exportPublishersToCSV()" title="CSV নামান">
            <i class="fa-solid fa-file-csv me-1"></i> CSV নামান
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs" onclick="window.print()" title="তালিকা প্রিন্ট">
            প্রিন্ট
        </button>
        <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold shadow-xs" onclick="openAddPublisherModal()">
            নতুন প্রকাশক
        </button>
        <a href="{{ route('publishers.index') }}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm rounded-pill px-3 shadow-xs">
            দোকানের পাতা দেখুন
        </a>
    </div>
@endsection

@section('content')
<div class="d-flex flex-column gap-3">

    {{-- Flash Notifications --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-0 shadow-xs rounded-3" role="alert">
            <i class="fa-solid fa-circle-check fs-5 me-2 text-success"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button>
        </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- 1. FINANCIAL & INVENTORY KPI METRICS                                      --}}
    {{-- ========================================================================= --}}
    <div class="row g-2">
        <div class="col-6 col-md-2-4 col-lg">
            <a href="{{ route('admin.publishers') }}" class="text-decoration-none">
                <div class="adm-card p-3 d-flex align-items-center justify-content-between h-100 {{ !request()->hasAny(['is_active', 'has_due']) ? 'border-primary border-2' : '' }}">
                    <div>
                        <small class="text-muted d-block font-sans">মোট প্রকাশক</small>
                        <h4 class="fw-bold text-dark mb-0">{{ \App\Support\Bn::text(number_format($stats['total'] ?? 0)) }} <small class="fs-6 text-muted">টি প্রকাশক</small></h4>
                    </div>
                    <span class="p-2 bg-primary-subtle text-primary rounded-circle fs-5"><i class="fa-solid fa-building"></i></span>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-2-4 col-lg">
            <a href="{{ route('admin.publishers', array_merge(request()->except(['is_active', 'page']), ['is_active' => '1'])) }}" class="text-decoration-none">
                <div class="adm-card p-3 d-flex align-items-center justify-content-between h-100 {{ request('is_active') === '1' ? 'border-success border-2' : '' }}">
                    <div>
                        <small class="text-muted d-block font-sans">চালু প্রকাশক</small>
                        <h4 class="fw-bold text-success mb-0">{{ \App\Support\Bn::text(number_format($stats['active'] ?? 0)) }} <small class="fs-6 text-muted">চালু</small></h4>
                    </div>
                    <span class="p-2 bg-success-subtle text-success rounded-circle fs-5"><i class="fa-solid fa-circle-check"></i></span>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-2-4 col-lg">
            <div class="adm-card p-3 d-flex align-items-center justify-content-between h-100">
                <div>
                    <small class="text-muted d-block font-sans">বই ও মোট মূল্য</small>
                    <h4 class="fw-bold text-dark mb-0">{{ \App\Support\Bn::text(number_format($stats['total_books'] ?? 0)) }} <small class="fs-6 text-muted">টি বই</small></h4>
                    <div class="small text-muted font-monospace mt-0.5" style="font-size: 12px;">
                        মূল্য: <strong class="text-primary">৳{{ \App\Support\Bn::text(number_format($stats['total_catalog_sum'] ?? 0, 0)) }}</strong>
                    </div>
                </div>
                <span class="p-2 bg-info-subtle text-info rounded-circle fs-5"><i class="fa-solid fa-book-open"></i></span>
            </div>
        </div>
        <div class="col-6 col-md-2-4 col-lg">
            <div class="adm-card p-3 d-flex align-items-center justify-content-between h-100">
                <div>
                    <small class="text-muted d-block font-sans">মোট ক্রয় (চালান)</small>
                    <h4 class="fw-bold text-primary mb-0 font-monospace">৳{{ \App\Support\Bn::text(number_format($stats['total_purchase_sum'] ?? 0, 0)) }}</h4>
                </div>
                <span class="p-2 bg-primary-subtle text-primary rounded-circle fs-5"><i class="fa-solid fa-cart-flatbed"></i></span>
            </div>
        </div>
        <div class="col-12 col-md-2-4 col-lg">
            <a href="{{ route('admin.publishers', array_merge(request()->except(['has_due', 'page']), ['has_due' => '1'])) }}" class="text-decoration-none">
                <div class="adm-card p-3 d-flex align-items-center justify-content-between h-100 {{ request('has_due') === '1' ? 'border-danger border-2 bg-danger-subtle bg-opacity-25' : '' }}">
                    <div>
                        <small class="text-muted d-block font-sans">মোট বাকি</small>
                        <h4 class="fw-bold text-danger mb-0 font-monospace">৳{{ \App\Support\Bn::text(number_format($stats['total_due_sum'] ?? 0, 0)) }}</h4>
                    </div>
                    <span class="p-2 bg-danger-subtle text-danger rounded-circle fs-5"><i class="fa-solid fa-hand-holding-dollar"></i></span>
                </div>
            </a>
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- 2. DYNAMIC SEARCH ENGINE & MULTI-FILTER TOOLBAR                           --}}
    {{-- ========================================================================= --}}
    <div class="adm-card p-3 shadow-sm border-0">
        <form action="{{ route('admin.publishers') }}" method="GET" id="publishersFilterForm" class="row g-2 align-items-center">
            
            {{-- Search Bar --}}
            <div class="col-12 col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" name="search" id="publisherSearchInput" value="{{ request('search') }}" 
                           class="form-control border-start-0 border-end-0 ps-0" 
                           placeholder="নাম, ফোন, ই-মেইল বা ঠিকানা দিয়ে খুঁজুন" autocomplete="off">
                    @if(request('search'))
                        <a href="{{ route('admin.publishers', request()->except('search')) }}" class="input-group-text bg-white border-start-0 text-muted hover-danger" title="খোঁজা মুছুন">
                            <i class="fa-solid fa-times"></i>
                        </a>
                    @endif
                    <button type="submit" class="btn btn-primary px-3 fw-semibold">খুঁজুন</button>
                </div>
            </div>

            {{-- Status Filter --}}
            <div class="col-6 col-md-2">
                <select name="is_active" class="form-select form-select-sm" onchange="submitPubFilter()">
                    <option value="">সব অবস্থা</option>
                    <option value="1" @selected(request('is_active') === '1')>চালু প্রকাশক</option>
                    <option value="0" @selected(request('is_active') === '0')>বন্ধ প্রকাশক</option>
                </select>
            </div>

            {{-- Due Filter --}}
            <div class="col-6 col-md-2">
                <select name="has_due" class="form-select form-select-sm" onchange="submitPubFilter()">
                    <option value="">সব অ্যাকাউন্ট</option>
                    <option value="1" @selected(request('has_due') === '1')>বাকি আছে</option>
                </select>
            </div>

            {{-- Sort By --}}
            <div class="col-6 col-md-2">
                <select name="sort" class="form-select form-select-sm" onchange="submitPubFilter()">
                    <option value="latest" @selected(request('sort') === 'latest' || !request('sort'))>নতুন আগে</option>
                    <option value="oldest" @selected(request('sort') === 'oldest')>পুরোনো আগে</option>
                    <option value="name_asc" @selected(request('sort') === 'name_asc')>নাম: ক থেকে হ</option>
                    <option value="name_desc" @selected(request('sort') === 'name_desc')>নাম: হ থেকে ক</option>
                    <option value="books_desc" @selected(request('sort') === 'books_desc')>বেশি বই আগে</option>
                    <option value="purchase_desc" @selected(request('sort') === 'purchase_desc')>বেশি ক্রয় আগে</option>
                    <option value="due_desc" @selected(request('sort') === 'due_desc')>বেশি বাকি আগে</option>
                </select>
            </div>

            {{-- Per Page & Reset --}}
            <div class="col-6 col-md-2 d-flex gap-1">
                <select name="per_page" class="form-select form-select-sm flex-fill" onchange="submitPubFilter()">
                    <option value="20" @selected(request('per_page') == 20 || !request('per_page'))>এক পাতায় ২০টি</option>
                    <option value="50" @selected(request('per_page') == 50)>এক পাতায় ৫০টি</option>
                    <option value="100" @selected(request('per_page') == 100)>এক পাতায় ১০০টি</option>
                </select>
                <a href="{{ route('admin.publishers') }}" class="btn btn-sm btn-outline-secondary px-2.5" title="বাছাই মুছুন">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            </div>

        </form>

        {{-- Active Filter Chips --}}
        @php
            $hasActiveFilters = request()->hasAny(['search', 'is_active', 'has_due']) || (request('sort') && request('sort') !== 'latest');
        @endphp

        @if($hasActiveFilters)
            <div class="d-flex flex-wrap align-items-center gap-1.5 pt-2.5 mt-2 border-top">
                <span class="small fw-semibold text-muted me-1"><i class="fa-solid fa-sliders me-1"></i>চালু বাছাই:</span>
                
                @if(request('search'))
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        খোঁজা হচ্ছে: "{{ request('search') }}"
                        <a href="{{ route('admin.publishers', request()->except('search')) }}" class="text-primary text-decoration-none"><i class="fa-solid fa-circle-xmark"></i></a>
                    </span>
                @endif

                @if(request('is_active') !== null && request('is_active') !== '')
                    <span class="badge bg-light text-dark border rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        অবস্থা: {{ request('is_active') === '1' ? 'চালু' : 'বন্ধ' }}
                        <a href="{{ route('admin.publishers', request()->except('is_active')) }}" class="text-dark text-decoration-none"><i class="fa-solid fa-circle-xmark"></i></a>
                    </span>
                @endif

                @if(request('has_due') === '1')
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                        শুধু যাঁদের বাকি আছে
                        <a href="{{ route('admin.publishers', request()->except('has_due')) }}" class="text-danger text-decoration-none"><i class="fa-solid fa-circle-xmark"></i></a>
                    </span>
                @endif

                <a href="{{ route('admin.publishers') }}" class="btn btn-link btn-xs text-danger text-decoration-none fw-bold ms-auto">
                    সব বাছাই মুছুন
                </a>
            </div>
        @endif

    </div>

    {{-- ========================================================================= --}}
    {{-- 3. INTERACTIVE PUBLISHER DIRECTORY TABLE                                  --}}
    {{-- ========================================================================= --}}
    <div class="adm-card p-0 overflow-hidden shadow-sm border-0 rounded-4 bg-white">
        <div class="table-responsive">
            <table class="table adm-table align-middle mb-0" id="adminPublishersTable">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" style="width: 45px;">#</th>
                        <th style="min-width: 220px;">প্রকাশক ও লোগো</th>
                        <th style="min-width: 180px;">যোগাযোগ ও ঠিকানা</th>
                        <th class="text-center" style="min-width: 95px;">তালিকার বই</th>
                        <th class="text-end" style="min-width: 130px;">বইয়ের মোট মুদ্রিত মূল্য</th>
                        <th class="text-end" style="min-width: 120px;">মোট ক্রয়</th>
                        <th class="text-end" style="min-width: 130px;">বাকি টাকা</th>
                        <th class="text-center" style="min-width: 90px;">অবস্থা</th>
                        <th class="text-end pe-3" style="min-width: 150px;">কাজ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($publishers as $index => $publisher)
                        @php
                            $logoUrl = $publisher->logo_url;
                            $initials = $publisher->initials;
                            $bgColor = $publisher->logo_bg_color;
                            $catalogVal = (float) ($publisher->total_catalog_price ?? 0);
                            $purchaseSum = (float) ($publisher->total_purchase_sum ?? 0);
                            $dueSum = (float) ($publisher->total_due_sum ?? 0);
                        @endphp
                        <tr id="publisherRow_{{ $publisher->id }}" class="pub-table-row">
                            <td class="ps-3 text-muted small">
                                {{ \App\Support\Bn::text(($publishers->currentPage() - 1) * $publishers->perPage() + $index + 1) }}
                            </td>

                            {{-- Name & Logo --}}
                            <td>
                                <div class="d-flex align-items-center gap-2.5">
                                    <div class="position-relative flex-shrink-0">
                                        <a href="{{ route('admin.publishers.show', $publisher->id) }}" class="text-decoration-none">
                                            <div class="rounded-circle overflow-hidden border border-2 border-white shadow-xs position-relative" 
                                                 style="width: 44px; height: 44px; min-width: 44px; min-height: 44px; aspect-ratio: 1 / 1; background: {{ $bgColor }};">
                                                @if($logoUrl)
                                                    <img src="{{ $logoUrl }}" alt="{{ $publisher->name }}" id="pubLogoImg_{{ $publisher->id }}"
                                                         class="w-100 h-100 object-fit-cover position-absolute top-0 start-0"
                                                         onerror="this.style.display='none'; this.parentElement.querySelector('.logo-fallback').style.display='flex';">
                                                    <div class="logo-fallback w-100 h-100 align-items-center justify-content-center text-white fw-bold small position-absolute top-0 start-0" 
                                                         style="display: none; background: {{ $bgColor }}; font-size: 0.95rem;">
                                                        {{ $initials }}
                                                    </div>
                                                @else
                                                    <div class="w-100 h-100 d-flex align-items-center justify-content-center text-white fw-bold small position-absolute top-0 start-0" 
                                                         style="background: {{ $bgColor }}; font-size: 0.95rem;">
                                                        {{ $initials }}
                                                    </div>
                                                @endif
                                            </div>
                                        </a>
                                    </div>
                                    <div class="text-truncate" style="max-width: 220px;">
                                        <a href="{{ route('admin.publishers.show', $publisher->id) }}" 
                                           class="fw-bold text-dark text-decoration-none hover-primary d-block text-truncate mb-0.5" 
                                           id="pubNameDisplay_{{ $publisher->id }}" title="{{ $publisher->name }}">
                                            {{ $publisher->name }}
                                        </a>
                                        <div class="small text-muted font-monospace" style="font-size: 12px;">
                                            {{ $publisher->slug ?? '—' }}
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- Contact Details --}}
                            <td>
                                <div class="small">
                                    @if($publisher->phone)
                                        <div class="text-dark"><i class="fa-solid fa-phone me-1 text-primary" style="font-size: 12px;"></i>{{ $publisher->phone }}</div>
                                    @endif
                                    @if($publisher->email)
                                        <div class="text-muted text-truncate" style="max-width: 200px;"><i class="fa-solid fa-envelope me-1 text-secondary" style="font-size: 12px;"></i>{{ $publisher->email }}</div>
                                    @endif
                                    @if($publisher->address)
                                        <div class="text-muted text-truncate" style="max-width: 200px; font-size: 12px;"><i class="fa-solid fa-location-dot me-1 text-danger-subtle" style="font-size: 12px;"></i>{{ $publisher->address }}</div>
                                    @endif
                                    @if(!$publisher->phone && !$publisher->email && !$publisher->address)
                                        <span class="text-muted">—</span>
                                    @endif
                                </div>
                            </td>

                            {{-- Books Count --}}
                            <td class="text-center">
                                <a href="{{ route('admin.publishers.show', $publisher->id) }}" 
                                   class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 text-decoration-none fw-bold hover-primary"
                                   title="বই ও ক্রয়াদেশ">
                                    <i class="fa-solid fa-book me-1"></i>{{ \App\Support\Bn::text(number_format($publisher->books_count ?? 0)) }} টি বই
                                </a>
                            </td>

                            {{-- Total Catalog Value (MRP) --}}
                            <td class="text-end">
                                <span class="fw-bold text-dark font-monospace fs-6">৳{{ \App\Support\Bn::text(number_format($catalogVal, 0)) }}</span>
                            </td>

                            {{-- Total Purchases --}}
                            <td class="text-end">
                                <span class="fw-bold text-dark font-monospace">৳{{ \App\Support\Bn::text(number_format($purchaseSum, 0)) }}</span>
                            </td>

                            {{-- Due Payable Balance --}}
                            <td class="text-end">
                                @if($dueSum > 0)
                                    <div class="d-inline-flex align-items-center gap-1.5 justify-content-end">
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-monospace fw-bold">
                                            ৳{{ \App\Support\Bn::text(number_format($dueSum, 0)) }}
                                        </span>
                                        <button type="button" class="btn btn-xs btn-outline-danger rounded-circle" 
                                                style="width: 24px; height: 24px; padding: 0;" 
                                                onclick="openQuickPaymentModal({{ $publisher->id }}, '{{ addslashes($publisher->name) }}', {{ $dueSum }})"
                                                title="টাকা পরিশোধ লিখুন">
                                            <i class="fa-solid fa-money-bill-wave" style="font-size: 12px;"></i>
                                        </button>
                                    </div>
                                @else
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5" style="font-size: 12px;">
                                        <i class="fa-solid fa-check me-0.5"></i>পরিশোধিত
                                    </span>
                                @endif
                            </td>

                            {{-- Status Switch (Instant Ajax) --}}
                            <td class="text-center">
                                <div class="form-check form-switch d-inline-block mb-0">
                                    <input class="form-check-input cursor-pointer" type="checkbox" role="switch" 
                                           id="statusSwitch_{{ $publisher->id }}" 
                                           @checked($publisher->is_active) 
                                           onchange="togglePublisherActive({{ $publisher->id }}, this)">
                                </div>
                              {{-- Actions --}}
                            <td class="text-end pe-3">
                                <div class="d-inline-flex align-items-center gap-1.5">
                                    {{-- Primary Action: Manage Publisher Dashboard --}}
                                    <a href="{{ route('admin.publishers.show', $publisher->id) }}" 
                                       class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-bold shadow-xs d-inline-flex align-items-center gap-1.5" 
                                       style="background: linear-gradient(135deg, #2563eb, #1d4ed8); border: none; font-size: 12px;"
                                       title="বই, ক্রয় ও খতিয়ান">
                                        <i class="fa-solid fa-layer-group text-white-50"></i>
                                        <span>দেখাশোনা</span>
                                    </a>

                                    {{-- Quick Pay Action (If Due) --}}
                                    @if($dueSum > 0)
                                        <button type="button" class="btn btn-sm btn-light border border-success-subtle text-success rounded-circle shadow-xs" 
                                                style="width: 29px; height: 29px; padding: 0; display: inline-flex; align-items: center; justify-content: center;"
                                                onclick="openQuickPaymentModal({{ $publisher->id }}, '{{ addslashes($publisher->name) }}', {{ $dueSum }})" 
                                                title="টাকা পরিশোধ লিখুন">
                                            <i class="fa-solid fa-hand-holding-dollar" style="font-size: 12px;"></i>
                                        </button>
                                    @endif

                                    {{-- Edit Publisher Profile --}}
                                    <button type="button" class="btn btn-sm btn-light border rounded-circle shadow-xs" 
                                            style="width: 29px; height: 29px; padding: 0; display: inline-flex; align-items: center; justify-content: center;"
                                            onclick="openEditPublisherModal({{ $publisher->id }})" 
                                            title="প্রকাশকের প্রোফাইল সম্পাদনা">
                                        <i class="fa-solid fa-pen-to-square" style="font-size: 12px;"></i>
                                    </button>

                                    {{-- View Storefront Page --}}
                                    @if($publisher->slug)
                                        <a href="{{ route('publishers.show', $publisher->slug) }}" target="_blank" rel="noopener" 
                                           class="btn btn-sm btn-light border text-info rounded-circle shadow-xs" 
                                           style="width: 29px; height: 29px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" 
                                           title="দোকানের পাতা দেখুন">
                                            <i class="fa-solid fa-arrow-up-right-from-square" style="font-size: 12px;"></i>
                                        </a>
                                    @endif

                                    {{-- Delete Publisher --}}
                                    <form action="{{ route('admin.content.destroy', ['type' => 'publishers', 'id' => $publisher->id]) }}" method="POST" class="d-inline"
                                          data-confirm="এই প্রকাশক মুছবেন?" data-confirm-title="প্রকাশক মুছুন">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-light border text-danger rounded-circle shadow-xs" 
                                                style="width: 29px; height: 29px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" 
                                                title="প্রকাশক মুছুন">
                                            <i class="fa-solid fa-trash-can" style="font-size: 12px;"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state py-5 text-center">
                                    <div class="rounded-circle bg-light d-inline-flex p-4 mb-3">
                                        <i class="fa-solid fa-building fs-1 text-muted"></i>
                                    </div>
                                    <h5 class="fw-bold text-dark mb-1">কোনো প্রকাশক পাওয়া যায়নি</h5>
                                    <p class="text-muted small mb-3">নতুন প্রকাশক যোগ করুন বা বাছাই বদলান।</p>
                                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" onclick="openAddPublisherModal()">
                                        নতুন প্রকাশক
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($publishers->hasPages())
            <div class="p-3 border-top d-flex flex-column flex-md-row align-items-center justify-content-between gap-2 bg-light bg-opacity-50">
                <div class="small text-muted">
                    দেখানো হচ্ছে {{ \App\Support\Bn::text($publishers->firstItem()) }} - {{ \App\Support\Bn::text($publishers->lastItem()) }} of {{ \App\Support\Bn::text(number_format($publishers->total())) }} টি প্রকাশক
                </div>
                <div>{{ $publishers->links() }}</div>
            </div>
        @endif
    </div>

</div>

{{-- ========================================================================= --}}
{{-- MODAL 1: QUICK ADD NEW PUBLISHER                                          --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="quickAddPublisherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold text-white mb-0">
                    নতুন প্রকাশক
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            
            <form id="quickAddPublisherForm" onsubmit="handleAddPublisherSubmit(event)" enctype="multipart/form-data">
                <div class="modal-body p-4">
                    <div id="addPubAlertBox"></div>

                    {{-- Logo Upload with Preview --}}
                    <div class="text-center mb-3">
                        <div class="position-relative d-inline-block mb-2">
                            <img src="/images/placeholder/logo.svg" alt="নতুন প্রকাশনীর লোগো" id="addPubLogoPreview" class="rounded-circle border shadow-sm" style="width: 80px; height: 80px; object-fit: cover;">
                        </div>
                        <div>
                            <label for="addPubLogoInput" class="btn btn-xs btn-outline-primary rounded-pill px-3 cursor-pointer">
                                <i class="fa-solid fa-camera me-1"></i> লোগো তুলুন
                            </label>
                            <input type="file" id="addPubLogoInput" name="logo_file" accept="image/*" class="d-none" onchange="previewAddPubLogo(this)">
                        </div>
                    </div>

                    <div class="row g-2.5">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">প্রকাশকের নাম <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control form-control-sm fw-bold" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small text-muted">ফোন নম্বর</label>
                            <input type="text" name="phone" class="form-control form-control-sm" placeholder="017XXXXXXXX">
                        </div>
                        <div class="col-6">
                            <label class="form-label small text-muted">ই-মেইল ঠিকানা</label>
                            <input type="email" name="email" class="form-control form-control-sm" placeholder="contact@publisher.com">
                        </div>
                        <div class="col-12">
                            <label class="form-label small text-muted">ঠিকানা</label>
                            <input type="text" name="address" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small text-muted">ওয়েবসাইট</label>
                            <input type="url" name="website" class="form-control form-control-sm" placeholder="https://example.com">
                        </div>
                        <div class="col-12">
                            <label class="form-label small text-muted">পরিচিতি</label>
                            <textarea name="description" class="form-control form-control-sm" rows="2" placeholder="সংক্ষিপ্ত পরিচয়"></textarea>
                        </div>
                        <div class="col-12 pt-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="addPubIsActive" name="is_active" value="1" checked>
                                <label class="form-check-label small fw-bold text-dark" for="addPubIsActive">চালু, দোকানে দেখা যাবে</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" id="addPubSubmitBtn" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold shadow-xs">
                        প্রকাশক সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ========================================================================= --}}
{{-- MODAL 2: QUICK EDIT PUBLISHER                                             --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="quickEditPublisherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold text-white mb-0">
                    প্রকাশকের তথ্য সম্পাদনা
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            
            <form id="quickEditPublisherForm" onsubmit="handleEditPublisherSubmit(event)" enctype="multipart/form-data">
                <input type="hidden" id="editPubId" name="id">
                
                <div class="modal-body p-4">
                    <div id="editPubAlertBox"></div>

                    {{-- Logo Upload with Preview --}}
                    <div class="text-center mb-3">
                        <div class="position-relative d-inline-block mb-2">
                            <img src="/images/placeholder/logo.svg" alt="প্রকাশনীর লোগো" id="editPubLogoPreview" class="rounded-circle border shadow-sm" style="width: 80px; height: 80px; object-fit: cover;">
                        </div>
                        <div>
                            <label for="editPubLogoInput" class="btn btn-xs btn-outline-primary rounded-pill px-3 cursor-pointer">
                                <i class="fa-solid fa-camera me-1"></i> লোগো বদলান
                            </label>
                            <input type="file" id="editPubLogoInput" name="logo_file" accept="image/*" class="d-none" onchange="previewEditPubLogo(this)">
                        </div>
                    </div>

                    <div class="row g-2.5">
                        <div class="col-8">
                            <label class="form-label small fw-bold text-dark">প্রকাশকের নাম <span class="text-danger">*</span></label>
                            <input type="text" id="editPubName" name="name" class="form-control form-control-sm fw-bold" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small text-muted">পাতার ঠিকানা (slug)</label>
                            <input type="text" id="editPubSlug" name="slug" class="form-control form-control-sm font-monospace">
                        </div>
                        <div class="col-6">
                            <label class="form-label small text-muted">ফোন নম্বর</label>
                            <input type="text" id="editPubPhone" name="phone" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small text-muted">ই-মেইল ঠিকানা</label>
                            <input type="email" id="editPubEmail" name="email" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small text-muted">ঠিকানা</label>
                            <input type="text" id="editPubAddress" name="address" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small text-muted">ওয়েবসাইট</label>
                            <input type="url" id="editPubWebsite" name="website" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small text-muted">বিবরণ</label>
                            <textarea id="editPubDescription" name="description" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <div class="col-12 pt-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="editPubIsActive" name="is_active" value="1">
                                <label class="form-check-label small fw-bold text-dark" for="editPubIsActive">চালু, দোকানে দেখা যাবে</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" id="editPubSubmitBtn" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold shadow-xs">
                        প্রকাশক হালনাগাদ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ========================================================================= --}}
{{-- MODAL 3: QUICK RECORD PAYMENT VOUCHER                                     --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="quickPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fw-bold text-white mb-0">
                    প্রকাশককে টাকা দেওয়া লিখুন
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            
            <form id="quickPaymentForm" onsubmit="handleQuickPaymentSubmit(event)">
                <input type="hidden" id="payPubId" name="publisher_id">
                
                <div class="modal-body p-4">
                    <div id="payPubAlertBox"></div>

                    <div class="p-3 bg-light rounded-3 mb-3 border">
                        <span class="text-muted small d-block">প্রকাশকের নাম:</span>
                        <h5 class="fw-bold text-dark mb-1" id="payPubName">—</h5>
                        <div class="small text-muted">
                            এখন বাকি: <strong class="text-danger font-monospace fs-6" id="payPubDueAmount">৳0</strong>
                        </div>
                    </div>

                    <div class="row g-2.5">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">পরিশোধের টাকা (৳) <span class="text-danger">*</span></label>
                            <input type="number" id="payAmountInput" name="amount" min="1" step="1" class="form-control form-control-sm fw-bold text-success font-monospace fs-6" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">পরিশোধের তারিখ <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">পরিশোধের মাধ্যম <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select form-select-sm" required>
                                <option value="cash">নগদ টাকা</option>
                                <option value="bank">ব্যাংক ট্রান্সফার</option>
                                <option value="bkash">bKash</option>
                                <option value="nagad">নগদ</option>
                                <option value="cheque">চেক</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small text-muted">লেনদেন বা চেক নম্বর</label>
                            <input type="text" name="transaction_ref" class="form-control form-control-sm" placeholder="লেনদেন বা চেক নম্বর">
                        </div>
                        <div class="col-12">
                            <label class="form-label small text-muted">নোট বা মন্তব্য</label>
                            <input type="text" name="note" class="form-control form-control-sm">
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" id="payPubSubmitBtn" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-xs">
                        <i class="fa-solid fa-circle-check me-1"></i> ভাউচার সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
// Dynamic Search & Clean Form Submission Engine
const pubSearchInput = document.getElementById('publisherSearchInput');
const publishersFilterForm = document.getElementById('publishersFilterForm');

if (pubSearchInput) {
    // Instant client-side highlight & filter across loaded table rows while typing (no page reload)
    pubSearchInput.addEventListener('input', function() {
        const query = this.value.trim().toLowerCase();
        const rows = document.querySelectorAll('#adminPublishersTable tbody tr');
        
        if (!rows || rows.length === 0) return;

        rows.forEach(row => {
            if (!query) {
                row.style.display = '';
            } else {
                const text = row.innerText.toLowerCase();
                if (text.includes(query)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            }
        });
    });

    // Execute full server search on pressing Enter
    pubSearchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            submitPubFilter();
        }
    });
}

function submitPubFilter() {
    const form = document.getElementById('publishersFilterForm');
    if (!form) return;

    // Clean up all empty/blank inputs before submission so URL parameters remain short and clean
    const inputs = form.querySelectorAll('input, select');
    inputs.forEach(input => {
        if (input.type === 'checkbox' && !input.checked) {
            input.disabled = true;
        } else if (!input.value || input.value.trim() === '') {
            input.disabled = true;
        }
    });

    form.submit();
}

if (publishersFilterForm) {
    publishersFilterForm.addEventListener('submit', function(e) {
        const inputs = this.querySelectorAll('input, select');
        inputs.forEach(input => {
            if (input.type === 'checkbox' && !input.checked) {
                input.disabled = true;
            } else if (!input.value || input.value.trim() === '') {
                input.disabled = true;
            }
        });
    });
}

// In-Memory Publisher Data Store for Instant Modal Editing
const publishersDataMap = {
    @foreach ($publishers as $p)
        {{ $p->id }}: {
            id: {{ $p->id }},
            name: "{{ addslashes($p->name) }}",
            slug: "{{ addslashes($p->slug ?? '') }}",
            phone: "{{ addslashes($p->phone ?? '') }}",
            email: "{{ addslashes($p->email ?? '') }}",
            address: "{{ addslashes($p->address ?? '') }}",
            website: "{{ addslashes($p->website ?? '') }}",
            description: "{{ addslashes($p->description ?? '') }}",
            is_active: {{ $p->is_active ? 1 : 0 }},
            logo_url: "{{ $p->logo_url ? addslashes($p->logo_url) : '' }}"
        },
    @endforeach
};

// 1. Add Publisher Modal
function openAddPublisherModal() {
    document.getElementById('quickAddPublisherForm').reset();
    document.getElementById('addPubLogoPreview').src = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='90' height='90' viewBox='0 0 90 90'%3E%3Crect width='90' height='90' fill='%234f46e5'/%3E%3Ctext x='50%25' y='50%25' dominant-baseline='middle' text-anchor='middle' fill='%23ffffff' font-size='14' font-family='sans-serif'%3ELogo%3C/text%3E%3C/svg%3E";
    document.getElementById('addPubAlertBox').innerHTML = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('quickAddPublisherModal')).show();
}

function previewAddPubLogo(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('addPubLogoPreview').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function handleAddPublisherSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('addPubSubmitBtn');
    const alertBox = document.getElementById('addPubAlertBox');
    const form = document.getElementById('quickAddPublisherForm');
    const formData = new FormData(form);

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Saving...';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch("{{ route('admin.publishers.quick-store') }}", {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            alertBox.innerHTML = `<div class="alert alert-success p-2 small mb-3"><i class="fa-solid fa-circle-check me-1"></i> ${admEsc(data.message)}</div>`;
            setTimeout(() => {
                location.reload();
            }, 800);
        } else {
            alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-3">${admEsc(data.message || 'কাজটি হয়নি')}</div>`;
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-circle-plus me-1"></i> Save Publisher';
        }
    })
    .catch(err => {
        alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-3">Server error occurred.</div>`;
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-circle-plus me-1"></i> Save Publisher';
    });
}

// 2. Edit Publisher Modal
function openEditPublisherModal(pubId) {
    const pub = publishersDataMap[pubId];
    if (!pub) return;

    document.getElementById('editPubId').value = pub.id;
    document.getElementById('editPubName').value = pub.name;
    document.getElementById('editPubSlug').value = pub.slug || '';
    document.getElementById('editPubPhone').value = pub.phone || '';
    document.getElementById('editPubEmail').value = pub.email || '';
    document.getElementById('editPubAddress').value = pub.address || '';
    document.getElementById('editPubWebsite').value = pub.website || '';
    document.getElementById('editPubDescription').value = pub.description || '';
    document.getElementById('editPubIsActive').checked = (pub.is_active === 1);
    document.getElementById('editPubLogoPreview').src = pub.logo_url || ("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='90' height='90' viewBox='0 0 90 90'%3E%3Crect width='90' height='90' fill='%234f46e5'/%3E%3Ctext x='50%25' y='50%25' dominant-baseline='middle' text-anchor='middle' fill='%23ffffff' font-size='28' font-family='sans-serif'%3E" + encodeURIComponent(pub.name ? pub.name.substring(0, 1) : 'P') + "%3C/text%3E%3C/svg%3E");
    document.getElementById('editPubAlertBox').innerHTML = '';

    bootstrap.Modal.getOrCreateInstance(document.getElementById('quickEditPublisherModal')).show();
}

function previewEditPubLogo(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('editPubLogoPreview').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function handleEditPublisherSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('editPubSubmitBtn');
    const alertBox = document.getElementById('editPubAlertBox');
    const pubId = document.getElementById('editPubId').value;
    const form = document.getElementById('quickEditPublisherForm');
    const formData = new FormData(form);

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Updating...';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch(`/admin/publishers/${pubId}/quick-update`, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            alertBox.innerHTML = `<div class="alert alert-success p-2 small mb-3"><i class="fa-solid fa-circle-check me-1"></i> ${admEsc(data.message)}</div>`;
            setTimeout(() => {
                location.reload();
            }, 800);
        } else {
            alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-3">${admEsc(data.message || 'কাজটি হয়নি')}</div>`;
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Update Publisher';
        }
    })
    .catch(err => {
        alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-3">Server error occurred.</div>`;
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Update Publisher';
    });
}

// 3. Quick Payment Modal
function openQuickPaymentModal(pubId, pubName, dueAmount) {
    document.getElementById('quickPaymentForm').reset();
    document.getElementById('payPubId').value = pubId;
    document.getElementById('payPubName').textContent = pubName;
    document.getElementById('payPubDueAmount').textContent = '৳' + Number(dueAmount).toLocaleString('en-US', { minimumFractionDigits: 0 });
    document.getElementById('payAmountInput').value = dueAmount > 0 ? dueAmount : '';
    document.getElementById('payPubAlertBox').innerHTML = '';

    bootstrap.Modal.getOrCreateInstance(document.getElementById('quickPaymentModal')).show();
}

function handleQuickPaymentSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('payPubSubmitBtn');
    const alertBox = document.getElementById('payPubAlertBox');
    const pubId = document.getElementById('payPubId').value;
    const form = document.getElementById('quickPaymentForm');
    const formData = new FormData(form);

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Recording payment...';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch(`/admin/publishers/${pubId}/quick-payment`, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            alertBox.innerHTML = `<div class="alert alert-success p-2 small mb-3"><i class="fa-solid fa-circle-check me-1"></i> ${admEsc(data.message)}</div>`;
            setTimeout(() => {
                location.reload();
            }, 1000);
        } else {
            alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-3">${admEsc(data.message || 'কাজটি হয়নি')}</div>`;
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Save Payment Voucher';
        }
    })
    .catch(err => {
        alertBox.innerHTML = `<div class="alert alert-danger p-2 small mb-3">Server error occurred.</div>`;
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Save Payment Voucher';
    });
}

// 4. Live Active/Inactive Switch Toggle
function togglePublisherActive(pubId, checkbox) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch(`/admin/publishers/${pubId}/toggle-status`, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        }
    })
    .then(res => res.json())
    .then(data => {
        if (!data.success) {
            checkbox.checked = !checkbox.checked;
            (window.adminNotice || alert)(data.message || 'Status could not be updated');
        }
    })
    .catch(() => {
        checkbox.checked = !checkbox.checked;
        (window.adminNotice || alert)('Server error occurred');
    });
}

// 5. CSV Export
function exportPublishersToCSV() {
    const table = document.getElementById('adminPublishersTable');
    if (!table) return;

    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    rows.forEach(row => {
        const cols = row.querySelectorAll('th, td');
        let rowData = [];
        cols.forEach((col, idx) => {
            if (idx === 7) return; // skip action column
            let text = col.innerText.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/"/g, '""').replace(/\n/g, ' ').trim();
            rowData.push('"' + text + '"');
        });
        if (rowData.length > 0) {
            csv.push(rowData.join(','));
        }
    });

    const csvContent = "data:text/csv;charset=utf-8,\uFEFF" + csv.join("\n");
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", "Idea_Publishers_Directory_" + new Date().toISOString().slice(0, 10) + ".csv");
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>
@endpush

@endsection

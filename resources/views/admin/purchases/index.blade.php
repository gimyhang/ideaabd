@extends('layouts.admin')

@section('title', 'ক্রয়')
@section('heading', 'ক্রয়')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">ক্রয়</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        {{-- New Purchase Dropdown --}}
        <div class="dropdown">
            <button class="btn btn-primary btn-sm rounded-pill px-3.5 shadow-xs fw-semibold dropdown-toggle d-inline-flex align-items-center gap-1.5" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa-solid fa-plus"></i>
                <span>নতুন</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm rounded-3 border-0 p-1.5" style="min-width: 200px;">
                <li><h6 class="dropdown-header small text-uppercase fw-bold text-muted px-2.5 py-1">ধরন:</h6></li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.purchases.create', ['type' => 'books']) }}">
                        <i class="fa-solid fa-book text-primary"></i> বই
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.purchases.create', ['type' => 'raw_materials']) }}">
                        <i class="fa-solid fa-boxes-stacked text-warning"></i> উপকরণ
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.purchases.create', ['type' => 'other']) }}">
                        <i class="fa-solid fa-cart-shopping text-info"></i> অন্যান্য
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold" href="{{ route('admin.purchases.stationery') }}">স্টেশনারি</a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold" href="{{ route('admin.purchases.electronics') }}">ইলেকট্রনিক্স</a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold" href="{{ route('admin.purchases.grocery') }}">গ্রোসারি</a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold" href="{{ route('admin.purchases.appliance') }}">যন্ত্রপাতি</a>
                </li>
            </ul>
        </div>

        {{-- Export / Print Tools --}}
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs fw-semibold d-inline-flex align-items-center gap-1.5" title="ফিল্টার করা সব ক্রয় CSV (Excel) ফাইলে">
            <i class="fa-solid fa-file-csv text-success"></i>
            <span>নামান</span>
        </a>

        {{-- Branding / Memo Settings --}}
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs fw-semibold d-inline-flex align-items-center gap-1.5" data-bs-toggle="modal" data-bs-target="#invoiceSettingsModal" title="মেমোর সাজ">
            <i class="fa-solid fa-palette text-primary"></i>
            <span>ব্র্যান্ডের সাজ</span>
        </button>

        {{-- Payments --}}
        <a href="{{ route('admin.purchases.payments') }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-xs fw-semibold d-inline-flex align-items-center gap-1.5">
            <i class="fa-solid fa-hand-holding-dollar"></i>
            <span>পরিশোধ</span>
        </a>

        {{-- Ledgers --}}
        <a href="{{ route('admin.purchases.ledger') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 shadow-xs fw-semibold d-inline-flex align-items-center gap-1.5">
            <i class="fa-solid fa-book-bookmark"></i>
            <span>খতিয়ান</span>
        </a>

        <a href="{{ route('admin.purchases.raw.index') }}" class="btn btn-warning btn-sm rounded-pill px-3 shadow-xs fw-bold text-dark d-inline-flex align-items-center gap-1.5" title="কাঁচামাল মজুদ ও ব্যবহার হিসাব">
            <i class="fa-solid fa-warehouse"></i>
            <span>কাঁচামালের স্টক</span>
        </a>
        <a href="{{ route('admin.purchases.items.stock') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs fw-semibold">পণ্য</a>
        <a href="{{ route('admin.production.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs fw-semibold">উৎপাদন</a>

        {{-- Reports --}}
        <a href="{{ route('admin.purchases.monthly-report') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-xs fw-semibold d-inline-flex align-items-center gap-1.5">
            <i class="fa-solid fa-chart-pie"></i>
            <span>প্রতিবেদন</span>
        </a>
    </div>
@endsection

@section('content')

{{-- Category Tabs Bar --}}
<div class="card border-0 shadow-sm rounded-4 mb-3.5 bg-white">
    <div class="card-body p-2 px-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="btn-group shadow-2xs rounded-pill p-1 bg-light border" role="group">
                <a href="{{ route('admin.purchases.index') }}" 
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ empty($category) ? 'btn-white text-primary shadow-xs' : 'btn-light text-muted' }}">
                    <i class="fa-solid fa-layer-group me-1"></i> সব ({{ $stats['all_invoices'] }})
                </a>
                <a href="{{ route('admin.purchases.index', ['category' => 'books']) }}" 
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ $category === 'books' ? 'btn-white text-primary shadow-xs' : 'btn-light text-muted' }}">
                    <i class="fa-solid fa-book-open me-1"></i> বই ({{ $stats['books_count'] }})
                </a>
                <a href="{{ route('admin.purchases.index', ['category' => 'raw_materials']) }}" 
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ $category === 'raw_materials' ? 'btn-white text-warning text-dark shadow-xs' : 'btn-light text-muted' }}">
                    <i class="fa-solid fa-boxes-stacked me-1"></i> উপকরণ ({{ $stats['raw_count'] }})
                </a>
                <a href="{{ route('admin.purchases.index', ['category' => 'other']) }}" 
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ $category === 'other' ? 'btn-white text-info text-dark shadow-xs' : 'btn-light text-muted' }}">
                    <i class="fa-solid fa-cart-shopping me-1"></i> অন্যান্য ({{ $stats['other_count'] }})
                </a>
                <a href="{{ route('admin.purchases.index', ['category' => 'stationery']) }}"
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ $category === 'stationery' ? 'btn-white text-primary shadow-xs' : 'btn-light text-muted' }}">স্টেশনারি ({{ $stats['stationery_count'] }})</a>
                <a href="{{ route('admin.purchases.index', ['category' => 'electronics']) }}"
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ $category === 'electronics' ? 'btn-white text-primary shadow-xs' : 'btn-light text-muted' }}">ইলেকট্রনিক্স ({{ $stats['electronics_count'] }})</a>
                <a href="{{ route('admin.purchases.index', ['category' => 'appliance']) }}"
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ $category === 'appliance' ? 'btn-white text-primary shadow-xs' : 'btn-light text-muted' }}">যন্ত্রপাতি ({{ $stats['appliance_count'] }})</a>
                <a href="{{ route('admin.purchases.index', ['category' => 'grocery']) }}"
                   class="btn btn-sm rounded-pill px-3 py-1.5 fw-semibold {{ $category === 'grocery' ? 'btn-white text-primary shadow-xs' : 'btn-light text-muted' }}">গ্রোসারি ({{ $stats['grocery_count'] }})</a>
            </div>

            <div class="d-flex align-items-center gap-3">
                <div class="text-muted small fw-semibold">
                    মোট: <strong class="text-dark font-monospace" id="statHeaderTotal">৳{{ number_format($stats['total_purchase'], 2) }}</strong>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Metric Cards --}}
<div class="row g-3 mb-3.5">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 p-3 bg-white border-start border-4 border-primary stat-card hover-lift">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted small fw-semibold">বিল</span>
                    <h3 class="fw-bold mb-0 text-primary mt-1" id="metricTotalInvoices">{{ number_format($stats['total_invoices']) }}</h3>
                    <div class="kpi-sub">{{ $stats['due_count'] }} বকেয়া · <span class="{{ $stats['overdue_count'] ? 'text-danger fw-bold' : '' }}">{{ $stats['overdue_count'] }} মেয়াদোত্তীর্ণ</span></div>
                </div>
                <div class="rounded-circle bg-primary-subtle text-primary p-3"><i class="fa-solid fa-receipt fs-4"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 p-3 bg-white border-start border-4 border-dark stat-card hover-lift">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted small fw-semibold">ক্রয়</span>
                    <h3 class="fw-bold mb-0 text-dark mt-1 font-monospace" id="metricTotalPurchases">৳{{ number_format($stats['total_purchase'], 2) }}</h3>
                    <div class="kpi-sub">ছাড় ৳{{ number_format($stats['total_discount'], 2) }}</div>
                </div>
                <div class="rounded-circle bg-dark-subtle text-dark p-3"><i class="fa-solid fa-cart-flatbed fs-4"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 p-3 bg-white border-start border-4 border-success stat-card hover-lift">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted small fw-semibold">পরিশোধিত</span>
                    <h3 class="fw-bold mb-0 text-success mt-1 font-monospace" id="metricTotalPaid">৳{{ number_format($stats['total_paid'], 2) }}</h3>
                    <div class="kpi-bar" title="পরিশোধিত {{ $stats['paid_ratio'] }}%"><span style="width: {{ min(100, $stats['paid_ratio']) }}%"></span></div>
                    <div class="kpi-sub">{{ $stats['paid_ratio'] }}% পরিশোধিত</div>
                </div>
                <div class="rounded-circle bg-success-subtle text-success p-3"><i class="fa-solid fa-hand-holding-dollar fs-4"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 p-3 bg-white border-start border-4 border-danger stat-card hover-lift">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted small fw-semibold">বাকি</span>
                    <h3 class="fw-bold mb-0 text-danger mt-1 font-monospace" id="metricTotalDue">৳{{ number_format($stats['total_due'], 2) }}</h3>
                    <div class="kpi-sub">মেয়াদোত্তীর্ণ ৳{{ number_format($stats['overdue_due'], 2) }}</div>
                </div>
                <div class="rounded-circle bg-danger-subtle text-danger p-3"><i class="fa-solid fa-clock-rotate-left fs-4"></i></div>
            </div>
        </div>
    </div>
</div>

{{-- Due aging: how old the unpaid bills are --}}
@php $agingTotal = array_sum($stats['aging']); @endphp
@if($agingTotal > 0)
<div class="card border-0 shadow-sm rounded-4 mb-3.5 bg-white" id="dueAging">
    <div class="card-body p-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div class="fw-bold small text-dark"><i class="fa-solid fa-hourglass-half text-danger me-1"></i> বকেয়ার বয়স <span class="text-muted fw-normal">(ক্রয়ের তারিখ থেকে)</span></div>
            <a href="{{ request()->fullUrlWithQuery(['payment_status' => 'overdue', 'page' => null]) }}" class="small fw-semibold text-danger text-decoration-none">মেয়াদোত্তীর্ণগুলো দেখুন <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="aging-bar mb-2">
            @foreach($stats['aging'] as $k => $v)
                @if($v > 0)<span class="ag-{{ $loop->index }}" style="width: {{ round($v / $agingTotal * 100, 2) }}%" title="{{ $k }} দিন: ৳{{ number_format($v, 2) }}"></span>@endif
            @endforeach
        </div>
        <div class="row g-2 small">
            @foreach($stats['aging'] as $k => $v)
                <div class="col-6 col-md-3"><span class="ag-dot ag-{{ $loop->index }}"></span> {{ $k }} দিন <strong class="font-monospace ms-1">৳{{ number_format($v, 2) }}</strong></div>
            @endforeach
        </div>
    </div>
</div>
@endif

{{-- Search & Filters with Live Client Quick Filter --}}
<div class="card border-0 shadow-sm rounded-4 mb-3.5 bg-white">
    <div class="card-body p-3">
        <form action="{{ route('admin.purchases.index') }}" method="GET" class="row g-2 align-items-center" id="purchasesFilterForm">
            @if($category)
                <input type="hidden" name="category" value="{{ $category }}">
            @endif
            <div class="col-12 d-flex flex-wrap gap-1.5 align-items-center period-chips">
                <span class="small text-muted fw-semibold me-1"><i class="fa-regular fa-calendar"></i> সময়:</span>
                @foreach(['' => 'সব', 'today' => 'আজ', 'month' => 'এই মাস', 'last_month' => 'গত মাস', 'fy' => 'এই অর্থবছর', 'year' => 'এই বছর'] as $pk => $pl)
                    <a href="{{ request()->fullUrlWithQuery(['period' => $pk ?: null, 'date_from' => null, 'date_to' => null, 'page' => null]) }}"
                       class="btn btn-sm rounded-pill px-2.5 py-0.5 {{ ($period ?? '') === $pk && ($pk !== '' || (!$dateFrom && !$dateTo)) ? 'btn-dark' : 'btn-light border' }}">{{ $pl }}</a>
                @endforeach
                @if($dateFrom || $dateTo)
                    <span class="small text-muted ms-1">{{ $dateFrom ? \Carbon\Carbon::parse($dateFrom)->format('d M Y') : '…' }} – {{ $dateTo ? \Carbon\Carbon::parse($dateTo)->format('d M Y') : '…' }}</span>
                @endif
            </div>
            <div class="col-md-3 col-sm-12">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    <input type="search" name="search" id="liveSearchInput" class="form-control border-start-0" 
                           placeholder="বিল, সরবরাহকারী বা বই খুঁজুন" value="{{ request('search') }}" onkeyup="filterPurchasesTableLive()">
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <select name="publisher_id" class="form-select" onchange="this.form.submit()">
                    <option value="">সব সরবরাহকারী</option>
                    @foreach($publishers as $id => $name)
                        <option value="{{ $id }}" @selected(request('publisher_id') == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-sm-6">
                <select name="payment_status" id="paymentStatusSelect" class="form-select" onchange="this.form.submit()">
                    <option value="all">সব অবস্থা</option>
                    <option value="paid" @selected(request('payment_status') === 'paid')>পরিশোধিত</option>
                    <option value="partial" @selected(request('payment_status') === 'partial')>আংশিক</option>
                    <option value="due" @selected(request('payment_status') === 'due')>বাকি</option>
                    <option value="overdue" @selected(request('payment_status') === 'overdue')>সময় পেরিয়েছে</option>
                </select>
            </div>
            <div class="col-md-3 col-sm-12">
                <div class="input-group">
                    <input type="date" name="date_from" class="form-control" value="{{ $period ? '' : $dateFrom }}" title="থেকে" aria-label="থেকে">
                    <span class="input-group-text bg-light px-2">–</span>
                    <input type="date" name="date_to" class="form-control" value="{{ $period ? '' : $dateTo }}" title="পর্যন্ত" aria-label="পর্যন্ত">
                </div>
            </div>
            <div class="col-md-2 col-sm-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100 fw-semibold rounded-pill">বাছাই</button>
                @if(request()->hasAny(['search', 'publisher_id', 'payment_status', 'date_from', 'date_to', 'period']))
                    <a href="{{ route('admin.purchases.index', $category ? ['category' => $category] : []) }}" class="btn btn-light border rounded-pill px-3" title="মুছে দিন"><i class="fa-solid fa-rotate-left"></i></a>
                @endif
            </div>
        </form>

        {{-- Quick Client-Side Status Filter Chips --}}
        <div class="d-flex align-items-center gap-1.5 mt-2.5 pt-2 border-top flex-wrap">
            <select class="form-select form-select-sm w-auto quick-status-chip" id="quickStatus" aria-label="অবস্থা" onchange="filterPurchasesTableLive()">
                <option value="all">সব</option>
                <option value="due">বাকি</option>
                <option value="partial">আংশিক</option>
                <option value="paid">পরিশোধিত</option>
            </select>
            <span class="text-muted ms-auto small" id="liveVisibleCount"></span>
        </div>
    </div>
</div>

{{-- Invoices Table --}}
<div class="adm-card shadow-sm rounded-4 overflow-hidden bg-white">
    @if ($purchases->isEmpty())
        <div class="empty-state py-5 text-center">
            <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3 text-muted" style="width: 72px; height: 72px;">
                <i class="fa-solid fa-receipt fs-2 opacity-50"></i>
            </div>
            <h5 class="fw-bold text-dark mb-1">কোনো ক্রয় পাওয়া যায়নি</h5>
            <p class="text-muted small mb-4">নতুন ক্রয় লিখে শুরু করুন।</p>
            <div class="d-flex justify-content-center flex-wrap gap-2">
                <a href="{{ route('admin.purchases.create', ['type' => 'books']) }}" class="btn btn-primary btn-sm rounded-pill px-4 fw-semibold">
                    <i class="fa-solid fa-book me-1"></i> বই
                </a>
                <a href="{{ route('admin.purchases.create', ['type' => 'raw_materials']) }}" class="btn btn-warning btn-sm rounded-pill px-4 text-dark fw-bold">
                    <i class="fa-solid fa-boxes-stacked me-1"></i> উপকরণ
                </a>
                <a href="{{ route('admin.purchases.create', ['type' => 'other']) }}" class="btn btn-info btn-sm rounded-pill px-4 text-dark fw-semibold">
                    <i class="fa-solid fa-cart-shopping me-1"></i> অন্যান্য
                </a>
            </div>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="purchasesMainTable">
                <thead class="bg-light table-light small text-muted">
                    <tr>
                        <th class="ps-3.5">বিল</th>
                        <th>ধরন</th>
                        <th>বিক্রেতা প্রতিষ্ঠান</th>
                        <th>তারিখ</th>
                        <th class="text-center">পণ্য</th>
                        <th class="text-end">মোট</th>
                        <th class="text-end">পরিশোধিত</th>
                        <th class="text-end">বাকি</th>
                        <th class="text-center">অবস্থা</th>
                        <th class="text-end pe-3.5">কাজ</th>
                    </tr>
                </thead>
                <tbody id="purchasesTableBody">
                    @foreach ($purchases as $purchase)
                        @php 
                            $catType = $purchase->purchase_category;
                            $partyName = $purchase->party_name;
                            $partyPhone = $purchase->party_phone;
                            $searchIndex = strtolower($purchase->purchase_no . ' ' . $partyName . ' ' . ($partyPhone ?: '') . ' ' . ($purchase->publisher_memo_no ?: ''));
                        @endphp
                        <tr class="purchase-row" id="purchaseRow-{{ $purchase->id }}" data-search="{{ $searchIndex }}" data-status="{{ $purchase->payment_status }}">
                            <td class="ps-3.5">
                                <a href="#0" role="button" onclick="event.preventDefault(); openQuickInvoicePreview({{ $purchase->id }})" class="fw-bold text-primary text-decoration-none font-monospace d-inline-flex align-items-center gap-1">
                                    <span>{{ $purchase->purchase_no }}</span>
                                    <i class="fa-solid fa-circle-info text-muted opacity-50" style="font-size: 12px;"></i>
                                </a>
                            </td>
                            <td>
                                @if($catType === 'raw_materials')
                                    <span class="badge bg-warning-subtle text-dark border px-2 py-0.5 rounded-pill" style="font-size: 12px;">
                                        <i class="fa-solid fa-boxes-stacked me-1 text-warning"></i>উপকরণ
                                    </span>
                                @elseif(in_array($catType, ['stationery', 'electronics', 'appliance', 'grocery'], true))
                                    <span class="badge bg-success-subtle text-dark border px-2 py-0.5 rounded-pill" style="font-size: 12px;">{{ ucfirst($catType) }}</span>
                                @elseif($catType === 'other')
                                    <span class="badge bg-info-subtle text-dark border px-2 py-0.5 rounded-pill" style="font-size: 12px;">
                                        <i class="fa-solid fa-cart-shopping me-1 text-info"></i>অন্যান্য
                                    </span>
                                @else
                                    <span class="badge bg-primary-subtle text-primary border px-2 py-0.5 rounded-pill" style="font-size: 12px;">
                                        <i class="fa-solid fa-book me-1"></i>বই
                                    </span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                    <a href="{{ route('admin.purchases.ledger', ['party' => $purchase->publisher_id ? 'pub_' . $purchase->publisher_id : 'vendor_' . ($purchase->vendor_name ?: $purchase->supplier_name)]) }}" 
                                       class="fw-bold text-dark text-decoration-none hover-primary" title="খতিয়ান দেখুন">
                                        {{ $partyName }}
                                    </a>
                                </div>
                                @if($partyPhone)
                                    <div class="text-muted small mt-0.5" style="font-size: 12px;">
                                        <a href="tel:{{ $partyPhone }}" class="text-decoration-none text-muted">
                                            <i class="fa-solid fa-phone text-primary me-1" style="font-size: 12px;"></i>{{ $partyPhone }}
                                        </a>
                                    </div>
                                @endif
                                @if($purchase->publisher_memo_no)
                                    <div class="small text-muted font-monospace" style="font-size: 12px;">মেমো: {{ $purchase->publisher_memo_no }}</div>
                                @endif
                            </td>
                            <td class="small text-muted text-nowrap">
                                {{ $purchase->purchase_date ? $purchase->purchase_date->format('d M, Y') : '' }}
                                @if($purchase->due_amount > 0 && $purchase->due_date)
                                    <div class="{{ $purchase->due_date->isPast() && !$purchase->due_date->isToday() ? 'text-danger fw-bold' : 'text-muted' }}" style="font-size: 12px;" title="পরিশোধের শেষ তারিখ">
                                        <i class="fa-regular fa-calendar-xmark"></i> {{ $purchase->due_date->format('d M') }}{{ $purchase->due_date->isPast() && !$purchase->due_date->isToday() ? ' · মেয়াদোত্তীর্ণ' : '' }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-center small text-muted">
                                <span class="badge bg-light text-dark border rounded-pill px-2.5 py-0.5">
                                    {{ $purchase->items->count() }}
                                </span>
                            </td>
                            <td class="text-end fw-bold text-dark font-monospace" id="rowTotal-{{ $purchase->id }}">
                                ৳{{ number_format($purchase->grand_total, 2) }}
                            </td>
                            <td class="text-end fw-semibold text-success font-monospace" id="rowPaid-{{ $purchase->id }}">
                                ৳{{ number_format($purchase->paid_amount, 2) }}
                            </td>
                            <td class="text-end fw-bold font-monospace {{ $purchase->due_amount > 0 ? 'text-danger' : 'text-muted' }}" id="rowDue-{{ $purchase->id }}">
                                ৳{{ number_format($purchase->due_amount, 2) }}
                            </td>
                            <td class="text-center" id="rowStatus-{{ $purchase->id }}">
                                @if($purchase->payment_status === 'paid')
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-0.5 small">পরিশোধিত</span>
                                @elseif($purchase->payment_status === 'partial')
                                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill px-2.5 py-0.5 small">আংশিক</span>
                                @else
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-0.5 small">বাকি</span>
                                @endif
                            </td>
                            <td class="text-end pe-3.5">
                                <div class="d-flex align-items-center justify-content-end gap-1">
                                    {{-- Quick Preview Icon --}}
                                    <button type="button" title="দেখুন" class="btn btn-light btn-xs border rounded-pill px-2 py-1 text-primary shadow-2xs" 
                                            onclick="openQuickInvoicePreview({{ $purchase->id }})" title="দেখুন">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>

                                    {{-- Quick Pay Icon if Due > 0 --}}
                                    @if($purchase->due_amount > 0)
                                        <button type="button" class="btn btn-success btn-xs rounded-pill px-2 py-1 fw-bold shadow-2xs btn-quick-pay-{{ $purchase->id }}" 
                                                onclick="openQuickPayModal({{ $purchase->id }}, '{{ $purchase->purchase_no }}', '{{ addslashes($partyName) }}', {{ (float)$purchase->grand_total }}, {{ (float)$purchase->paid_amount }}, {{ (float)$purchase->due_amount }})" 
                                                title="দ্রুত জমা">
                                            <i class="fa-solid fa-hand-holding-dollar"></i>
                                        </button>
                                    @endif

                                    {{-- More Actions Dropdown --}}
                                    <div class="dropdown">
                                        <button class="btn btn-light btn-xs border rounded-pill px-2 py-1 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fa-solid fa-ellipsis-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm rounded-3 py-1 border-0">
                                            <li>
                                                <a class="dropdown-item py-1.5 small fw-semibold" href="{{ route('admin.purchases.show', $purchase->id) }}">
                                                    <i class="fa-solid fa-file-invoice text-primary me-2"></i> পুরো বিল
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item py-1.5 small fw-semibold" href="{{ route('admin.purchases.edit', $purchase->id) }}">
                                                    সম্পাদনা
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item py-1.5 small fw-semibold" href="{{ route('admin.purchases.ledger', ['party' => $purchase->publisher_id ? 'pub_' . $purchase->publisher_id : 'vendor_' . ($purchase->vendor_name ?: $purchase->supplier_name)]) }}">
                                                    <i class="fa-solid fa-book-bookmark text-info me-2"></i> খতিয়ান
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li>
                                                <form action="{{ route('admin.purchases.destroy', $purchase->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete purchase #{{ $purchase->purchase_no }}?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item py-1.5 small text-danger fw-semibold">
                                                        মুছুন
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    <tr id="noPurchasesMatchingRow" style="display: none;">
                        <td colspan="10" class="text-center py-4 text-muted">
                            <i class="fa-solid fa-magnifying-glass fs-3 mb-2 d-block opacity-50"></i>
                            এই বাছাইয়ে কোনো ক্রয় নেই।
                        </td>
                    </tr>
                </tbody>
                <tfoot class="purchases-foot small">
                    @if($purchases->hasPages())
                    <tr>
                        <td colspan="5" class="ps-3.5 text-muted fw-semibold">এই পাতা ({{ $purchases->count() }}টি)</td>
                        <td class="text-end font-monospace">৳{{ number_format($purchases->sum('grand_total'), 2) }}</td>
                        <td class="text-end font-monospace text-success">৳{{ number_format($purchases->sum('paid_amount'), 2) }}</td>
                        <td class="text-end font-monospace text-danger">৳{{ number_format($purchases->sum('due_amount'), 2) }}</td>
                        <td colspan="2"></td>
                    </tr>
                    @endif
                    <tr class="fw-bold">
                        <td colspan="5" class="ps-3.5">মোট (ফিল্টার অনুযায়ী {{ number_format($stats['total_invoices']) }}টি)</td>
                        <td class="text-end font-monospace">৳{{ number_format($stats['total_purchase'], 2) }}</td>
                        <td class="text-end font-monospace text-success">৳{{ number_format($stats['total_paid'], 2) }}</td>
                        <td class="text-end font-monospace text-danger">৳{{ number_format($stats['total_due'], 2) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($purchases->hasPages())
            <div class="adm-card__foot d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 bg-white border-top">
                <span class="text-muted small">
                    দেখানো হচ্ছে {{ $purchases->firstItem() }}–{{ $purchases->lastItem() }} of {{ number_format($purchases->total()) }} invoices
                </span>
                {{ $purchases->links() }}
            </div>
        @endif
    @endif
</div>

{{-- ========================================================================= --}}
{{-- MODAL: QUICK REPAYMENT POPUP                                               --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="quickPayModal" tabindex="-1" aria-labelledby="quickPayModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header bg-success text-white py-3 px-4">
                <h6 class="modal-title fw-bold mb-0" id="quickPayModalLabel">
                    ক্রয়ের টাকা দিন
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="quickPayForm" onsubmit="handleQuickPaySubmit(event)">
                <input type="hidden" name="purchase_id" id="qp_purchase_id">
                <div class="modal-body p-4">
                    {{-- Summary Card --}}
                    <div class="p-3 bg-light rounded-3 mb-3 border">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">বিল:</span>
                            <span class="fw-bold font-monospace text-primary" id="qp_purchase_no">—</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">সরবরাহকারী:</span>
                            <span class="fw-semibold text-dark" id="qp_vendor_name">—</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">সর্বমোট:</span>
                            <span class="fw-bold text-dark font-monospace" id="qp_grand_total">৳0.00</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">আগে দেওয়া:</span>
                            <span class="fw-semibold text-success font-monospace" id="qp_paid_amount">৳0.00</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-1 border-top">
                            <span class="fw-bold text-danger">বাকি টাকা:</span>
                            <span class="fw-bold text-danger font-monospace fs-6" id="qp_due_amount">৳0.00</span>
                        </div>
                    </div>

                    <div class="row g-2.5">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold text-dark mb-1">পরিশোধের তারিখ <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" id="qp_payment_date" class="form-control form-control-sm rounded-3" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold text-dark mb-1">পরিশোধের মাধ্যম <span class="text-danger">*</span></label>
                            <select name="payment_method" id="qp_payment_method" class="form-select form-select-sm rounded-3" required>
                                <option value="cash">Cash (নগদ)</option>
                                <option value="bank">Bank Transfer (ব্যাংক)</option>
                                <option value="bkash">bKash (বিকাশ)</option>
                                <option value="nagad">Nagad (নগদ)</option>
                                <option value="rocket">Rocket (রকেট)</option>
                                <option value="cheque">Cheque (চেক)</option>
                                <option value="other">অন্যান্য</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-dark mb-1">Pay Amount (৳) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white fw-bold">৳</span>
                                <input type="number" step="0.01" min="0.01" name="amount" id="qp_amount" class="form-control form-control-lg fw-bold text-success font-monospace" placeholder="0.00" required>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold text-dark mb-1">লেনদেন বা সূত্র নম্বর (ঐচ্ছিক)</label>
                            <input type="text" name="transaction_ref" id="qp_transaction_ref" class="form-control form-control-sm rounded-3">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold text-dark mb-1">পরের তারিখ (ঐচ্ছিক)</label>
                            <input type="date" name="due_date" id="qp_due_date" class="form-control form-control-sm rounded-3">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-dark mb-1">নোট (ঐচ্ছিক)</label>
                            <input type="text" name="note" id="qp_note" class="form-control form-control-sm rounded-3">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-4 d-flex justify-content-between">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" id="qp_submit_btn" class="btn btn-sm btn-success rounded-pill px-4 fw-bold shadow-xs">
                        <i class="fa-solid fa-circle-check me-1"></i> জমা সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ========================================================================= --}}
{{-- MODAL: QUICK INVOICE DETAILS PREVIEW                                      --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="quickInvoiceModal" tabindex="-1" aria-labelledby="quickInvoiceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header bg-dark text-white py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-receipt text-primary fs-5"></i>
                    <div>
                        <h6 class="modal-title fw-bold text-white mb-0" id="qi_modal_title">বিলের বিবরণ</h6>
                        <small class="text-white-50 font-monospace" id="qi_modal_subtitle">—</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4" id="quickInvoiceModalBody">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <div class="mt-2 text-muted small">বিলের তথ্য আসছে…</div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2.5 px-4 d-flex justify-content-between align-items-center" id="quickInvoiceModalFooter">
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">বন্ধ করুন</button>
                <div class="d-flex align-items-center gap-2" id="quickInvoiceActionLinks"></div>
            </div>
        </div>
    </div>
</div>

{{-- Unified Purchases Branding & Memo Settings Modal Partial --}}
@include('admin.purchases.partials.branding-modal')

{{-- Floating Live Toast Notification Container --}}
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;" id="purchasesToastContainer"></div>

@endsection

@push('styles')
<style>
.hover-lift {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.hover-lift:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.08) !important;
}
.stat-card {
    transition: all 0.2s ease;
}
.hover-primary:hover {
    color: #0d6efd !important;
}
/*dm*/ :where(.dark-mode body, body.dark-mode) .hover-primary:hover { color: #97c0fc !important; }
.quick-status-chip {
    font-size: 12px;
    transition: all 0.15s ease;
}
.quick-status-chip.active {
    box-shadow: 0 2px 6px rgba(0,0,0,0.12);
}
.kpi-sub { font-size: 12px; color: #55637a; margin-top: 2px; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .kpi-sub { color: #b6c6da; }
.kpi-bar { height: 4px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin-top: 6px; max-width: 160px; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .kpi-bar { background: #313841; }
.kpi-bar span { display: block; height: 100%; background: #198754; border-radius: 4px; }
.aging-bar { display: flex; height: 10px; border-radius: 6px; overflow: hidden; background: #f1f5f9; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .aging-bar { background: #202b3f; }
.aging-bar span { display: block; height: 100%; }
.ag-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; vertical-align: middle; }
.ag-0 { background: #fbbf24; } .ag-1 { background: #fb923c; } .ag-2 { background: #f87171; } .ag-3 { background: #b91c1c; }
.purchases-foot td { background: #f8fafc; border-top: 2px solid #e2e8f0; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .purchases-foot td { background: #1e293b; border-top: 2px solid #4d5a6a; }
.period-chips .btn { font-size: 12px; }
@media (max-width: 575.98px) { .stat-card h3 { font-size: 1.05rem; } .stat-card .rounded-circle { display: none; } }
</style>
@endpush

@push('scripts')
<script>
// Live Client-Side Table Filter
function filterPurchasesTableLive() {
    const term = (document.getElementById('liveSearchInput')?.value || '').trim().toLowerCase();
    const rows = document.querySelectorAll('#purchasesTableBody .purchase-row');
    const statusFilter = document.getElementById('quickStatus')?.value || 'all';
    
    let visibleCount = 0;

    rows.forEach(row => {
        const searchContent = row.getAttribute('data-search') || '';
        const rowStatus = row.getAttribute('data-status') || '';
        
        const matchesTerm = !term || searchContent.includes(term);
        const matchesStatus = (statusFilter === 'all') || (rowStatus === statusFilter);

        if (matchesTerm && matchesStatus) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const noMatchRow = document.getElementById('noPurchasesMatchingRow');
    if (noMatchRow) {
        noMatchRow.style.display = visibleCount === 0 ? '' : 'none';
    }

    const countLabel = document.getElementById('liveVisibleCount');
    if (countLabel) {
        countLabel.textContent = `Showing ${visibleCount} invoices`;
    }
}

// Toast Notification
function showPurchasesToast(message, type = 'success') {
    const container = document.getElementById('purchasesToastContainer');
    if (!container) {
        (window.adminNotice || alert)(message);
        return;
    }
    const toastId = 'p_toast_' + Date.now();
    const bgClass = type === 'success' ? 'bg-success text-white' : 'bg-danger text-white';
    const icon = type === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation';

    const html = `
        <div id="${toastId}" class="toast align-items-center ${bgClass} border-0 shadow-lg mb-2" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex align-items-center">
                <div class="toast-body d-flex align-items-center gap-2 py-2.5 px-3">
                    <i class="fa-solid ${icon} fs-5"></i>
                    <div class="fw-semibold small">${message}</div>
                </div>
                <button type="button" class="btn-close btn-close-white me-3 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    `;
    container.insertAdjacentHTML('beforeend', html);
    const toastEl = document.getElementById(toastId);
    if (toastEl && typeof bootstrap !== 'undefined') {
        const bsToast = new bootstrap.Toast(toastEl, { delay: 4000 });
        bsToast.show();
        toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    }
}

// Open Quick Pay Modal
function openQuickPayModal(purchaseId, purchaseNo, vendorName, grandTotal, paidAmount, dueAmount) {
    document.getElementById('qp_purchase_id').value = purchaseId;
    document.getElementById('qp_purchase_no').textContent = '#' + purchaseNo;
    document.getElementById('qp_vendor_name').textContent = vendorName || '—';
    document.getElementById('qp_grand_total').textContent = '৳' + Number(grandTotal).toLocaleString('en-US', { minimumFractionDigits: 2 });
    document.getElementById('qp_paid_amount').textContent = '৳' + Number(paidAmount).toLocaleString('en-US', { minimumFractionDigits: 2 });
    document.getElementById('qp_due_amount').textContent = '৳' + Number(dueAmount).toLocaleString('en-US', { minimumFractionDigits: 2 });
    
    // Default amount to exact due balance
    const amountInput = document.getElementById('qp_amount');
    amountInput.value = Number(dueAmount).toFixed(2);
    amountInput.max = Number(dueAmount).toFixed(2);

    const modalEl = document.getElementById('quickPayModal');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

// Handle Quick Pay Form Submit via AJAX
function handleQuickPaySubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('qp_submit_btn');
    const form = document.getElementById('quickPayForm');
    const formData = new FormData(form);
    const purchaseId = document.getElementById('qp_purchase_id').value;

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Saving...';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    fetch("{{ route('admin.purchases.payments.store') }}", {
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
            showPurchasesToast(data.message || 'Payment recorded successfully!', 'success');
            bootstrap.Modal.getInstance(document.getElementById('quickPayModal'))?.hide();

            // Dynamically update table row values
            if (data.paid_amount !== undefined && data.due_amount !== undefined) {
                const rowPaid = document.getElementById(`rowPaid-${purchaseId}`);
                const rowDue = document.getElementById(`rowDue-${purchaseId}`);
                const rowStatus = document.getElementById(`rowStatus-${purchaseId}`);
                const rowEl = document.getElementById(`purchaseRow-${purchaseId}`);

                if (rowPaid) rowPaid.textContent = '৳' + Number(data.paid_amount).toLocaleString('en-US', { minimumFractionDigits: 2 });
                if (rowDue) {
                    rowDue.textContent = '৳' + Number(data.due_amount).toLocaleString('en-US', { minimumFractionDigits: 2 });
                    rowDue.className = data.due_amount > 0 ? 'text-end fw-bold font-monospace text-danger' : 'text-end fw-bold font-monospace text-muted';
                }
                if (rowStatus) {
                    if (data.payment_status === 'paid') {
                        rowStatus.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-0.5 small">Paid</span>';
                    } else if (data.payment_status === 'partial') {
                        rowStatus.innerHTML = '<span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill px-2.5 py-0.5 small">Partial</span>';
                    } else {
                        rowStatus.innerHTML = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-0.5 small">Due</span>';
                    }
                }
                if (rowEl) {
                    rowEl.setAttribute('data-status', data.payment_status);
                }

                // If fully paid, hide quick pay icon
                if (data.due_amount <= 0) {
                    const payBtn = document.querySelector(`.btn-quick-pay-${purchaseId}`);
                    if (payBtn) payBtn.remove();
                }
            }
        } else {
            showPurchasesToast(data.message || 'Failed to save payment.', 'danger');
        }
    })
    .catch(err => {
        console.error(err);
        showPurchasesToast('Server error while saving payment.', 'danger');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Save Payment';
    });
}

// Open Quick Invoice Preview Modal
function openQuickInvoicePreview(purchaseId) {
    const modalEl = document.getElementById('quickInvoiceModal');
    const bodyEl = document.getElementById('quickInvoiceModalBody');
    const titleEl = document.getElementById('qi_modal_title');
    const subEl = document.getElementById('qi_modal_subtitle');
    const linksEl = document.getElementById('quickInvoiceActionLinks');

    if (!modalEl || !bodyEl) return;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    bodyEl.innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-primary" role="status"></div>
            <div class="mt-2 text-muted small">Loading invoice data...</div>
        </div>
    `;

    fetch(`{{ url('admin/purchases') }}/${purchaseId}`, {
        headers: { 'Accept': 'application/json' }
    })
    .then(res => res.json())
    .then(data => {
        if (!data.success || !data.purchase) {
            bodyEl.innerHTML = `<div class="alert alert-danger mb-0">Invoice data could not be loaded.</div>`;
            return;
        }

        const p = data.purchase;
        const items = data.items || [];
        const payments = data.payments || [];

        titleEl.textContent = `Invoice #${p.purchase_no}`;
        subEl.textContent = `Vendor: ${data.party_name || '—'} | Date: ${p.purchase_date || '—'}`;

        let itemsHtml = '';
        items.forEach((it, idx) => {
            const name = it.book_title || it.item_name || '—';
            const spec = it.size_spec || it.quality_spec || '';
            const qty = Number(it.quantity || 1).toLocaleString();
            const cost = Number(it.unit_cost_price || 0).toLocaleString('en-US', { minimumFractionDigits: 2 });
            const subtotal = Number(it.subtotal || 0).toLocaleString('en-US', { minimumFractionDigits: 2 });

            itemsHtml += `
                <tr>
                    <td class="text-center text-muted small">${idx + 1}</td>
                    <td>
                        <div class="fw-bold text-dark">${name}</div>
                        ${spec ? `<small class="text-muted">${spec}</small>` : ''}
                    </td>
                    <td class="text-center font-monospace">${qty}</td>
                    <td class="text-end font-monospace">৳${cost}</td>
                    <td class="text-end fw-bold font-monospace">৳${subtotal}</td>
                </tr>
            `;
        });

        let paymentsHtml = '';
        if (payments.length > 0) {
            paymentsHtml = `
                <div class="mt-3.5 pt-3 border-top">
                    <h6 class="fw-bold text-dark mb-2 small">Payment History:</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered small mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th>Voucher</th>
                                    <th>Date</th>
                                    <th>Method</th>
                                    <th>Trx Ref</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${payments.map(py => `
                                    <tr>
                                        <td class="font-monospace fw-semibold">${py.payment_no}</td>
                                        <td>${py.payment_date || '—'}</td>
                                        <td class="text-capitalize">${py.payment_method}</td>
                                        <td class="text-muted font-monospace">${py.transaction_ref || '—'}</td>
                                        <td class="text-end fw-bold text-success font-monospace">৳${Number(py.amount).toLocaleString('en-US', { minimumFractionDigits: 2 })}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }

        bodyEl.innerHTML = `
            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <div class="p-2.5 bg-light rounded-3">
                        <div class="small text-muted mb-0.5"><i class="fa-solid fa-building me-1 text-primary"></i>Supplier / Vendor</div>
                        <div class="fw-bold text-dark">${data.party_name || '—'}</div>
                        ${data.party_phone ? `<div class="small text-muted"><i class="fa-solid fa-phone me-1"></i>${data.party_phone}</div>` : ''}
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-2.5 bg-light rounded-3">
                        <div class="small text-muted mb-0.5"><i class="fa-solid fa-scale-balanced me-1 text-primary"></i>Payment Summary</div>
                        <div class="d-flex justify-content-between small">
                            <span>Total: <strong class="font-monospace">৳${Number(p.grand_total).toLocaleString('en-US', { minimumFractionDigits: 2 })}</strong></span>
                            <span>Paid: <strong class="text-success font-monospace">৳${Number(p.paid_amount).toLocaleString('en-US', { minimumFractionDigits: 2 })}</strong></span>
                            <span>Due: <strong class="text-danger font-monospace">৳${Number(p.due_amount).toLocaleString('en-US', { minimumFractionDigits: 2 })}</strong></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-hover table-bordered align-middle mb-0">
                    <thead class="bg-light small">
                        <tr>
                            <th class="text-center" style="width: 40px;">#</th>
                            <th>Item / Book Description</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Unit Cost</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${itemsHtml}
                    </tbody>
                    <tfoot class="bg-light fw-bold font-monospace">
                        <tr>
                            <td colspan="4" class="text-end">Grand Total:</td>
                            <td class="text-end">৳${Number(p.grand_total).toLocaleString('en-US', { minimumFractionDigits: 2 })}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            ${paymentsHtml}
        `;

        if (linksEl) {
            linksEl.innerHTML = `
                <a href="{{ url('admin/purchases') }}/${p.id}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                    Full Page
                </a>
                <a href="{{ url('admin/purchases') }}/${p.id}/edit" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-3">
                    Edit
                </a>
            `;
        }
    })
    .catch(err => {
        console.error(err);
        bodyEl.innerHTML = `<div class="alert alert-danger mb-0">Error loading invoice data.</div>`;
    });
}

// 1-Click Export Visible Table to CSV
function exportPurchasesTableToCSV() {
    const table = document.getElementById('purchasesMainTable');
    if (!table) return;

    let csv = [];
    const rows = table.querySelectorAll('tr');

    rows.forEach(row => {
        if (row.style.display === 'none' || row.id === 'noPurchasesMatchingRow') return;
        const cols = row.querySelectorAll('th, td');
        let rowData = [];
        cols.forEach((col, idx) => {
            // Exclude action column (last column)
            if (idx === cols.length - 1) return;
            let text = col.innerText.replace(/"/g, '""').trim();
            rowData.push(`"${text}"`);
        });
        if (rowData.length > 0) {
            csv.push(rowData.join(','));
        }
    });

    const csvFile = new Blob(["\uFEFF" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
    const downloadLink = document.createElement("a");
    downloadLink.download = `purchases_export_${new Date().toISOString().slice(0, 10)}.csv`;
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.style.display = "none";
    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
    showPurchasesToast('Purchases list exported to CSV successfully!', 'success');
}
</script>
@endpush

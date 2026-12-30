@extends('layouts.admin')

@push('styles')
@include('admin.accounting._modern')
@endpush

@php
    $role = $employee->getRoleConfig();
    $roleCat = $employee->getRoleCategory();
@endphp

@section('heading', 'কর্মীর খতিয়ান')
@section('title', $employee->name . ' — ' . $role['title_bn'] . ' — Idea Prakashan')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/extracted/admin-accounting-employees-ledger.css') }}">
@endpush

@section('content')
<div class="container-fluid px-3 px-md-4 py-3">

    <!-- Print-Only Letterhead Header -->
    <div class="print-only-block print-letterhead">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <div class="print-company-name">{{ $invoiceSettings['company_name'] ?? 'IDEA PRAKASHAN' }}</div>
                <div style="font-size: 8pt; color: #334155;">
                    {{ $invoiceSettings['company_address'] ?? 'Banglabazar, Dhaka — Book Publication & Press Management' }}
                    @if(!empty($invoiceSettings['company_phone'])) · Phone: {{ $invoiceSettings['company_phone'] }} @endif
                    @if(!empty($invoiceSettings['company_email'])) · Email: {{ $invoiceSettings['company_email'] }} @endif
                </div>
            </div>
            <div class="text-end">
                <div class="print-doc-title">{{ $role['title_en'] ?? $role['title_bn'] }} (হিসাব)</div>
                <div style="font-size: 7.5pt; color: #475569; margin-top: 2px;">
                    তারিখ: <strong>{{ \App\Support\Bn::text(date('d M, Y — h:i A')) }}</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Print-Only Staff Info & Financial Summary Grid -->
    <div class="print-only-block print-artisan-grid">
        <div>
            <div><strong>কর্মীর নাম:</strong> {{ $employee->name }} ({{ $employee->designation }})</div>
            <div><strong>বিভাগ:</strong> {{ $employee->department }} @if($employee->skill_category) · {{ $employee->skill_category }} @endif · Phone: {{ $employee->phone ?: 'N/A' }}</div>
            <div><strong>কাজের দর:</strong> {{ $employee->formatted_rate }}</div>
        </div>
        <div class="text-end">
            <div><strong>মোট আয়:</strong> ৳{{ \App\Support\Bn::text(number_format($totalEarned, 2)) }} ({{ \App\Support\Bn::text(number_format($totalWorkQuantity)) }} {{ $role['unit_default'] }})</div>
            <div><strong>মোট নেওয়া:</strong> ৳{{ \App\Support\Bn::text(number_format($totalPaid, 2)) }}</div>
            <div><strong>এখন স্থিতি:</strong> <span style="font-weight: 800;">৳{{ \App\Support\Bn::text(number_format(abs($balanceDue), 2)) }}</span> ({{ \App\Support\Bn::text($balanceDue >= 0 ? 'কর্মী পাবেন' : 'অগ্রিম') }})</div>
        </div>
    </div>

    <!-- Screen Profile & Quick Action Header (No Print) -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white no-print">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-xl-row align-items-start align-items-xl-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle fw-bold d-flex align-items-center justify-content-center flex-shrink-0 shadow-sm" 
                         style="width: 58px; height: 58px; background-color: {{ $role['bg_color'] }}; color: {{ $role['text_color'] }}; border: 2px solid {{ $role['border_color'] }}; font-size: 22px;">
                        <i class="{{ $role['icon'] }}"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-0.5 flex-wrap">
                            <h4 class="fw-bold text-dark mb-0">{{ $employee->name }}</h4>
                            <span class="badge border px-2.5 py-1 rounded-pill small fw-bold" style="background-color: {{ $role['bg_color'] }}; color: {{ $role['text_color'] }}; border-color: {{ $role['border_color'] }};">
                                {{ $employee->designation }}
                            </span>
                            <span class="badge bg-light text-secondary border rounded-pill px-2.5 py-0.5 small">
                                আইডি: #EMP-{{ str_pad($employee->id, 3, '0', STR_PAD_LEFT) }}
                            </span>
                        </div>
                        <p class="text-muted small mb-0">
                            <strong>{{ $role['title_bn'] }}</strong>
                            · শাখা: <span class="text-dark fw-semibold">{{ $employee->department }}</span>
                            @if($employee->skill_category) · <span class="text-secondary">{{ $employee->skill_category }}</span> @endif
                            · হার: <strong class="text-primary font-monospace">{{ $employee->formatted_rate }}</strong>
                            · Phone: <strong class="text-dark font-monospace">{{ $employee->phone ?: 'N/A' }}</strong>
                        </p>
                    </div>
                </div>

                <!-- Right Action Buttons & Quick Staff Switcher -->
                <div class="d-flex align-items-center gap-2 flex-wrap ms-xl-auto">
                    <!-- Quick Staff Switcher Dropdown -->
                    @if(isset($allEmployees) && $allEmployees->count() > 1)
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary dropdown-toggle rounded-pill px-3 py-2 fw-semibold shadow-2xs" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fa-solid fa-users me-1 text-primary"></i> অন্য কর্মী
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 py-2" style="max-height: 320px; overflow-y: auto; width: 280px;">
                                <li class="dropdown-header small text-muted text-uppercase fw-bold">কর্মী বা কারিগর বাছুন</li>
                                @foreach($allEmployees as $emp)
                                    <li>
                                        <a class="dropdown-item py-2 d-flex align-items-center justify-content-between {{ $emp->id == $employee->id ? 'active fw-bold' : '' }}" href="{{ route('admin.accounting.employees.ledger', $emp->id) }}">
                                            <div>
                                                <div class="text-truncate" style="max-width: 170px;">{{ $emp->name }}</div>
                                                <small class="opacity-75 d-block" style="font-size: 12px;">{{ $emp->designation }}</small>
                                            </div>
                                            @if($emp->id == $employee->id)
                                                <i class="fa-solid fa-check"></i>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <a href="{{ route('admin.accounting.employees.index') }}" class="btn btn-outline-secondary rounded-pill px-3 py-2 fw-semibold">
                        কর্মীর তালিকা
                    </a>

                    <!-- Add Work / Task Log Button -->
                    <button type="button" class="btn text-white rounded-pill px-3.5 py-2 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#addWorkModal" style="background-color: {{ $role['accent_color'] }}; border-color: {{ $role['accent_color'] }};">
                        কাজ লিখুন
                    </button>

                    <!-- Record Cash Payout Button -->
                    <button type="button" class="btn btn-success rounded-pill px-3.5 py-2 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#addWithdrawalModal">
                        <i class="fa-solid fa-hand-holding-dollar me-1.5"></i> টাকা দেওয়া লিখুন
                    </button>

                    <!-- Print Button -->
                    <button onclick="window.print()" class="btn btn-dark rounded-pill px-3 py-2 fw-bold shadow-sm">
                        A4 প্রিন্ট
                    </button>
                </div>
            </div>

            <hr class="my-3 opacity-25">

            <!-- Summary KPI Badges (4 Cards) -->
            <div class="row g-3">
                <div class="col-sm-6 col-lg-3">
                    <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between h-100" style="border-left: 4px solid {{ $role['accent_color'] }} !important;">
                        <div>
                            <span class="small text-muted fw-semibold">কাজের মোট আয়</span>
                            <h4 class="fw-bold mb-0 font-monospace" style="color: {{ $role['accent_color'] }};">৳{{ \App\Support\Bn::text(number_format($totalEarned, 2)) }}</h4>
                            <span class="text-muted" style="font-size: 12px;">শেষ: <strong class="text-dark font-monospace">{{ \App\Support\Bn::text(number_format($totalWorkQuantity)) }}</strong> {{ $role['unit_default'] }}</span>
                        </div>
                        <span class="badge bg-white border p-2.5 rounded-circle fs-4" style="color: {{ $role['accent_color'] }};">
                            <i class="{{ $role['icon'] }}"></i>
                        </span>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between h-100" style="border-left: 4px solid #0284c7 !important;">
                        <div>
                            <span class="small text-muted fw-semibold">মোট নেওয়া</span>
                            <h4 class="fw-bold text-primary mb-0 font-monospace">৳{{ \App\Support\Bn::text(number_format($totalPaid, 2)) }}</h4>
                            <span class="text-muted" style="font-size: 12px;">নগদ / বিকাশ / ব্যাংকে তোলা</span>
                        </div>
                        <span class="badge bg-white text-primary border p-2.5 rounded-circle fs-4"><i class="fa-solid fa-hand-holding-dollar"></i></span>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="p-3 rounded-3 border d-flex align-items-center justify-content-between h-100" 
                         style="background-color: {{ $balanceDue > 0 ? '#fef2f2' : '#f0fdf4' }}; border-color: {{ $balanceDue > 0 ? '#fca5a5' : '#86efac' }} !important; border-left: 4px solid {{ $balanceDue > 0 ? '#dc2626' : '#16a34a' }} !important;">
                        <div>
                            <span class="small fw-semibold {{ $balanceDue > 0 ? 'text-danger' : 'text-success' }}">
                                {{ \App\Support\Bn::text($balanceDue >= 0 ? 'এখন মোট বাকি' : 'অগ্রিম স্থিতি') }}
                            </span>
                            <h4 class="fw-bold mb-0 font-monospace {{ $balanceDue > 0 ? 'text-danger' : 'text-success' }}">
                                ৳{{ \App\Support\Bn::text(number_format(abs($balanceDue), 2)) }}
                            </h4>
                            <span class="text-muted" style="font-size: 12px;">{{ \App\Support\Bn::text($balanceDue > 0 ? 'কর্মী পাবেন' : 'অগ্রিম নেওয়া') }}</span>
                        </div>
                        <span class="badge bg-white border p-2.5 rounded-circle fs-4 {{ $balanceDue > 0 ? 'text-danger' : 'text-success' }}">
                            <i class="fa-solid fa-scale-balanced"></i>
                        </span>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between h-100" style="border-left: 4px solid #64748b !important;">
                        <div>
                            <span class="small text-muted fw-semibold">মজুরি ও দর</span>
                            <h6 class="fw-bold text-dark mb-0 font-monospace text-truncate" style="max-width: 160px;" title="{{ $employee->formatted_rate }}">{{ $employee->formatted_rate }}</h6>
                            <span class="text-muted" style="font-size: 12px;">ধরন: <strong class="text-dark">{{ ucfirst($employee->salary_rate_type ?? 'Monthly') }}</strong></span>
                        </div>
                        <span class="badge bg-white text-secondary border p-2.5 rounded-circle fs-4"><i class="fa-solid fa-tags"></i></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Screen Filter Toolbar (No Print) -->
    <div class="card border-0 shadow-sm rounded-4 bg-white mb-4 no-print filter-card">
        <div class="card-body p-3">
            <form action="{{ route('admin.accounting.employees.ledger', $employee->id) }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-3">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="text" name="search" value="{{ request('search') ?: request('book_title') }}" class="form-control" placeholder="বই, কাজ বা নোট খুঁজুন">
                    </div>
                </div>
                <div class="col-md-2">
                    <select name="entry_type" class="form-select form-select-sm">
                        <option value="">সব লেনদেন</option>
                        <option value="work" {{ request('entry_type') === 'work' ? 'selected' : '' }}>শুধু কাজ</option>
                        <option value="payment" {{ request('entry_type') === 'payment' ? 'selected' : '' }}>দেওয়া টাকা</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light">থেকে</span>
                        <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control">
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light">পর্যন্ত</span>
                        <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control">
                    </div>
                </div>
                <div class="col-md-2">
                    <select name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="25" {{ request('per_page', 25) == 25 ? 'selected' : '' }}>এক পাতায় ২৫টি</option>
                        <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>এক পাতায় ৫০টি</option>
                        <option value="100" {{ request('per_page') == 100 ? 'selected' : '' }}>এক পাতায় ১০০টি</option>
                        <option value="all" {{ request('per_page') == 'all' ? 'selected' : '' }}>সব (পুরো প্রিন্ট)</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold" style="background-color: {{ $role['accent_color'] }}; border-color: {{ $role['accent_color'] }};">
                        <i class="fa-solid fa-filter"></i>
                    </button>
                    @if(request()->hasAny(['search', 'book_title', 'entry_type', 'date_from', 'date_to', 'per_page']))
                        <a href="{{ route('admin.accounting.employees.ledger', $employee->id) }}" class="btn btn-sm btn-outline-secondary" title="বাছাই মুছুন">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <!-- Dynamic Work Summary Breakdown (Grouped by Book or Task) -->
    @if(isset($bookSummaries) && $bookSummaries->isNotEmpty())
        <!-- Book Binding / Press Artisan Multi-Day Summary -->
        <div class="card border-0 shadow-sm rounded-4 bg-white mb-4 overflow-hidden">
            <div class="card-header bg-light border-bottom p-2.5 p-md-3 d-flex align-items-center justify-content-between">
                <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: 13.5px;">
                    <i class="fa-solid fa-book-open-reader" style="color: {{ $role['accent_color'] }};"></i> বই ধরে বাঁধাইয়ের অগ্রগতি ও মোট
                </h6>
                <span class="badge bg-white text-dark border px-2.5 py-1 small">
                    {{ \App\Support\Bn::text($bookSummaries->count()) }} টি বই
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 print-table">
                        <thead class="bg-white table-light small text-muted">
                            <tr>
                                <th class="ps-3" style="width: 30%;">বইয়ের নাম ও ছাপার তারিখ</th>
                                <th class="text-center" style="width: 12%;">মোট ছাপা</th>
                                <th class="text-center" style="width: 12%;">পাওয়া গেছে</th>
                                <th class="text-center" style="width: 16%;">মোট বাঁধাই ও দেওয়া</th>
                                <th class="text-center" style="width: 12%;">অসমাপ্ত বাকি</th>
                                <th class="text-center" style="width: 18%;">অগ্রগতি</th>
                                <th class="text-end pe-3" style="width: 14%;">মোট আয় (৳)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($bookSummaries as $book)
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-bold text-dark">{{ $book['book_title'] }}</div>
                                        <div class="small text-muted d-flex align-items-center gap-2 mt-0.5" style="font-size: 12px;">
                                            @if($book['print_date'])
                                                <span><i class="fa-solid fa-print me-1 text-secondary"></i>প্রিন্ট: <strong>{{ $book['print_date'] }}</strong></span>
                                            @endif
                                            <span><i class="fa-solid fa-calendar-days me-1 text-primary"></i>{{ \App\Support\Bn::text($book['days_count']) }} দিন ({{ \App\Support\Bn::text($book['entries_count']) }} টি)</span>
                                            @if($book['last_log_date'])
                                                <span>· শেষ কাজ: {{ $book['last_log_date'] }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-center font-monospace fw-bold text-dark">
                                        {{ \App\Support\Bn::text((float)$book['printed_qty'] > 0 ? number_format((float)$book['printed_qty']) : '—') }}
                                    </td>
                                    <td class="text-center font-monospace fw-bold text-dark">
                                        {{ \App\Support\Bn::text((float)$book['received_qty'] > 0 ? number_format((float)$book['received_qty']) : '—') }}
                                    </td>
                                    <td class="text-center font-monospace">
                                        <span class="badge px-2 py-1 fw-bold rounded-pill" style="background-color: {{ $role['bg_color'] }}; color: {{ $role['text_color'] }}; border: 1px solid {{ $role['border_color'] }};">
                                            {{ \App\Support\Bn::text(number_format((float)$book['total_delivered'])) }} টি
                                        </span>
                                    </td>
                                    <td class="text-center font-monospace">
                                        @if($book['incomplete_qty'] > 0)
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-0.5 fw-bold rounded-pill">
                                                {{ \App\Support\Bn::text(number_format((float)$book['incomplete_qty'])) }} বাকি আছে
                                            </span>
                                        @else
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5 rounded-pill">
                                                <i class="fa-solid fa-check-double me-1"></i> শেষ
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex align-items-center gap-1.5 justify-content-center">
                                            <div class="progress flex-grow-1" style="height: 6px; max-width: 80px;">
                                                <div class="progress-bar bg-success" 
                                                     role="progressbar" 
                                                     style="width: {{ $book['progress'] }}%;" 
                                                     aria-valuenow="{{ $book['progress'] }}" aria-valuemin="0" aria-valuemax="100">
                                                </div>
                                            </div>
                                            <span class="small font-monospace fw-bold text-dark" style="font-size: 12px;">{{ $book['progress'] }}%</span>
                                        </div>
                                    </td>
                                    <td class="text-end pe-3 fw-bold font-monospace" style="color: {{ $role['accent_color'] }};">
                                        ৳{{ \App\Support\Bn::text(number_format($book['total_earned'], 2)) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif(isset($taskSummaries) && $taskSummaries->isNotEmpty())
        <!-- Task-Wise Summary for Computer Operators, Proofreaders, Peons, Marketing & Designers -->
        <div class="card border-0 shadow-sm rounded-4 bg-white mb-4 overflow-hidden">
            <div class="card-header bg-light border-bottom p-2.5 p-md-3 d-flex align-items-center justify-content-between">
                <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: 13.5px;">
                    <i class="{{ $role['icon'] }}" style="color: {{ $role['accent_color'] }};"></i> {{ $role['work_label'] }} (কাজ ও বইয়ের সারাংশ)
                </h6>
                <span class="badge bg-white text-dark border px-2.5 py-1 small">
                    {{ \App\Support\Bn::text($taskSummaries->count()) }} টি কাজ
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 print-table">
                        <thead class="bg-white table-light small text-muted">
                            <tr>
                                <th class="ps-3" style="width: 45%;">বই বা কাজের নাম</th>
                                <th class="text-center" style="width: 15%;">মোট শেষ করা</th>
                                <th class="text-center" style="width: 12%;">একক দর</th>
                                <th class="text-center" style="width: 14%;">এন্ট্রি / দিন</th>
                                <th class="text-end pe-3" style="width: 14%;">মোট আয় (৳)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($taskSummaries as $task)
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-bold text-dark">{{ $task['task_title'] }}</div>
                                        @if($task['last_log_date'])
                                            <div class="small text-muted mt-0.5" style="font-size: 12px;">
                                                <i class="fa-solid fa-clock-rotate-left me-1 text-primary"></i>শেষ হালনাগাদ: {{ $task['last_log_date'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-center font-monospace fw-bold text-dark">
                                        <span class="badge px-2.5 py-1 rounded-pill" style="background-color: {{ $role['bg_color'] }}; color: {{ $role['text_color'] }}; border: 1px solid {{ $role['border_color'] }};">
                                            {{ \App\Support\Bn::text(number_format($task['total_qty'])) }} {{ $task['unit_name'] }}
                                        </span>
                                    </td>
                                    <td class="text-center font-monospace text-dark">
                                        ৳{{ \App\Support\Bn::text(number_format($task['unit_rate'], 2)) }}
                                    </td>
                                    <td class="text-center text-muted small">
                                        {{ \App\Support\Bn::text($task['entries_count']) }} টি কাজ
                                    </td>
                                    <td class="text-end pe-3 fw-bold font-monospace" style="color: {{ $role['accent_color'] }};">
                                        ৳{{ \App\Support\Bn::text(number_format($task['total_earned'], 2)) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- Daily Date-Wise Ledger Table with Running Balance (A4 Formatted) -->
    <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden mb-3">
        <div class="card-header bg-white border-bottom p-2.5 p-md-3 d-flex align-items-center justify-content-between">
            <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" style="font-size: 13.5px;">
                তারিখ ধরে খতিয়ান ও চলতি স্থিতি
            </h6>
            <span class="badge bg-light text-dark border px-2.5 py-1 small">
                দেখানো হচ্ছে {{ \App\Support\Bn::text($workLogs->count()) }} of {{ \App\Support\Bn::text($workLogs->total()) }} রেকর্ড
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 print-table">
                    <thead class="bg-light table-light small text-muted">
                        <tr>
                            <th class="ps-2.5" style="width: 13%;">তারিখ ও ভাউচার</th>
                            <th style="width: 10%;">ধরন</th>
                            <th style="width: 25%;">কাজ / বইয়ের নাম / উদ্দেশ্য</th>
                            <th class="text-center" style="width: 12%;">কাজের পরিমাণ</th>
                            <th class="text-center" style="width: 8%;">হার (৳)</th>
                            <th class="text-end" style="width: 10%;">আয় (+)</th>
                            <th class="text-end" style="width: 10%;">দেওয়া (-)</th>
                            <th class="text-end" style="width: 12%;">চলতি স্থিতি</th>
                            <th class="no-print text-end pe-2.5" style="width: 4%;">কাজ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($workLogs as $log)
                            <tr>
                                <td class="ps-2.5 fw-semibold font-monospace text-dark" style="font-size: 9.5pt;">
                                    <div>{{ \App\Support\Bn::text($log->log_date ? $log->log_date->format('d M, Y') : '—') }}</div>
                                    <span class="text-muted" style="font-size: 8pt;">{{ $log->voucher_no }}</span>
                                </td>
                                <td>
                                    @if($log->entry_type === 'work')
                                        <span class="badge border px-2 py-0.5 rounded-pill fw-bold" style="background-color: {{ $role['bg_color'] }}; color: {{ $role['text_color'] }}; border-color: {{ $role['border_color'] }}; font-size: 8pt;">
                                            <i class="{{ $role['icon'] }} me-0.5"></i> কাজ
                                        </span>
                                    @else
                                        <span class="badge border px-2 py-0.5 rounded-pill fw-bold" style="background-color: #e0f2fe; color: #0284c7; border-color: #bae6fd; font-size: 8pt;">
                                            <i class="fa-solid fa-money-bill-transfer me-0.5"></i> টাকা পরিশোধ
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-bold text-dark" style="font-size: 9.5pt;">
                                        {{ $log->book_title ?: ($log->entry_type === 'work' ? 'General Staff Work / Task' : 'Cash Withdrawal / Payout') }}
                                    </div>
                                    @if($log->print_date)
                                        <div class="text-muted" style="font-size: 8pt;">
                                            <i class="fa-solid fa-print me-1 text-secondary"></i>ছাপার তারিখ: <strong>{{ \App\Support\Bn::text($log->print_date->format('d M, Y')) }}</strong>
                                        </div>
                                    @endif
                                    @if($log->notes)
                                        <div class="text-muted" style="font-size: 8pt;"><i class="fa-solid fa-circle-info me-1 text-primary"></i>{{ $log->notes }}</div>
                                    @endif
                                </td>
                                <td class="text-center font-monospace">
                                    @if($log->entry_type === 'work')
                                        <span class="badge px-2 py-0.5 fw-bold rounded-pill text-dark border" style="background-color: #f8fafc; font-size: 9pt;">
                                            {{ \App\Support\Bn::text(number_format((float)($log->quantity ?: 1))) }} {{ $log->unit_name ?: $role['unit_default'] }}
                                        </span>
                                    @else
                                        <span class="text-muted" style="font-size: 8pt;">
                                            <i class="fa-solid fa-wallet text-secondary me-0.5"></i> {{ ucfirst($log->payment_method ?? 'Cash') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-center font-monospace text-dark" style="font-size: 9pt;">
                                    {{ \App\Support\Bn::text((float)$log->unit_rate > 0 ? '৳' . number_format((float)$log->unit_rate, 2) : '—') }}
                                </td>
                                <td class="text-end fw-bold font-monospace" style="color: {{ $role['accent_color'] }}; font-size: 9.5pt;">
                                    {{ \App\Support\Bn::text((float)$log->earned_amount > 0 ? '৳' . number_format((float)$log->earned_amount, 2) : '—') }}
                                </td>
                                <td class="text-end fw-bold text-primary font-monospace" style="font-size: 9.5pt;">
                                    {{ \App\Support\Bn::text((float)$log->paid_amount > 0 ? '৳' . number_format((float)$log->paid_amount, 2) : '—') }}
                                </td>
                                <td class="text-end font-monospace pe-2" style="font-size: 9.5pt;">
                                    @php $rBal = (float)($log->running_balance ?? 0); @endphp
                                    <span class="{{ $rBal > 0 ? 'running-bal-pos' : ($rBal < 0 ? 'running-bal-neg' : 'running-bal-zero') }}">
                                        ৳{{ \App\Support\Bn::text(number_format(abs($rBal), 2)) }}
                                        <small style="font-size: 7.5pt; font-weight: normal;">{{ $rBal > 0 ? '(Due)' : ($rBal < 0 ? '(Adv)' : '') }}</small>
                                    </span>
                                </td>
                                <td class="no-print text-end pe-2.5">
                                    <form action="{{ route('admin.accounting.employees.work-logs.destroy', $log->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete this log entry?');" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-link text-danger p-0 text-decoration-none" title="এই লেখা মুছুন">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <div class="py-4">
                                        <i class="{{ $role['icon'] }} fs-1 opacity-25 d-block mb-2"></i>
                                        <h6 class="fw-bold text-dark">খতিয়ানে কিছু নেই</h6>
                                        <p class="small text-muted mb-3">দিনের কাজ বা টাকা তোলা লিখলে খতিয়ান শুরু হবে।</p>
                                        <button type="button" class="btn btn-sm text-white rounded-pill px-3 py-1.5 fw-semibold" data-bs-toggle="modal" data-bs-target="#addWorkModal" style="background-color: {{ $role['accent_color'] }};">
                                            প্রথম কাজ লিখুন
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($workLogs->isNotEmpty())
                        <tfoot class="bg-light table-light fw-bold">
                            <tr>
                                <td colspan="5" class="ps-2.5 text-uppercase small text-dark">
                                    সর্বমোট ({{ \App\Support\Bn::text($workLogs->total()) }} রেকর্ড)
                                </td>
                                <td class="text-end font-monospace" style="color: {{ $role['accent_color'] }}; font-size: 10pt;">
                                    ৳{{ \App\Support\Bn::text(number_format($totalEarned, 2)) }}
                                </td>
                                <td class="text-end text-primary font-monospace" style="font-size: 10pt;">
                                    ৳{{ \App\Support\Bn::text(number_format($totalPaid, 2)) }}
                                </td>
                                <td class="text-end font-monospace pe-2" style="font-size: 10pt;">
                                    <span class="{{ $balanceDue > 0 ? 'text-danger' : 'text-success' }}">
                                        ৳{{ \App\Support\Bn::text(number_format(abs($balanceDue), 2)) }}
                                    </span>
                                </td>
                                <td class="no-print"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        @if($workLogs->hasPages())
            <div class="card-footer bg-white border-top p-3 no-print d-flex justify-content-between align-items-center">
                <span class="text-muted small">দেখানো হচ্ছে {{ \App\Support\Bn::text($workLogs->firstItem()) }} - {{ \App\Support\Bn::text($workLogs->lastItem()) }} of {{ \App\Support\Bn::text($workLogs->total()) }} টি</span>
                {{ $workLogs->links() }}
            </div>
        @endif
    </div>

    {{-- Salary slips of the same person: paid through the salary form, not part of the balance above --}}
    @if($salaryRows->isNotEmpty())
        <div class="card border-0 shadow-sm rounded-4 bg-white mt-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <h6 class="fw-bold mb-0">বেতন হিসেবে দেওয়া</h6>
                    <span class="small text-muted">মোট ৳{{ \App\Support\Bn::text(number_format($salaryPaid, 2)) }} · উপরের কাজের স্থিতিতে ধরা নেই</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="small text-muted"><tr><th>তারিখ</th><th>মাস</th><th>স্লিপ</th><th>মাধ্যম</th><th class="text-end">টাকা</th></tr></thead>
                        <tbody>
                            @foreach($salaryRows->take(60) as $s)
                                <tr>
                                    <td>{{ \App\Support\Bn::text($s->payment_date?->format('d M, Y')) }}</td>
                                    <td>{{ $s->salary_month }}</td>
                                    <td><a href="{{ route('admin.accounting.salary.slip', $s->id) }}" target="_blank" rel="noopener" class="font-monospace">{{ $s->slip_no }}</a></td>
                                    <td>{{ strtoupper((string) $s->payment_method) }}</td>
                                    <td class="text-end font-monospace">৳{{ \App\Support\Bn::text(number_format((float) $s->net_paid, 2)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- Print Signatures Block -->
    <div class="print-only-block print-signatures">
        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 30px; margin-top: 35px;">
            <div class="sig-line">কর্মীর স্বাক্ষর</div>
            <div class="sig-line">হিসাবরক্ষকের যাচাই</div>
            <div class="sig-line">আইডিয়া প্রকাশন কর্তৃপক্ষ</div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 1: ADD WORK / TASK LOG ENTRY                                        -->
<!-- ========================================================================= -->
<div class="modal fade" id="addWorkModal" tabindex="-1" aria-labelledby="addWorkModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white border-0 py-3 px-4" style="background-color: {{ $role['accent_color'] }};">
                <h5 class="modal-title fw-bold text-white mb-0" id="addWorkModalLabel">
                    <i class="{{ $role['icon'] }} me-2"></i> {{ $role['title'] ?? 'Staff' }} : কাজ লিখুন
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form action="{{ route('admin.accounting.employees.work-logs.store', $employee->id) }}" method="POST" id="workLogForm">
                @csrf
                <input type="hidden" name="entry_type" value="work">

                <div class="modal-body p-4">
                    <!-- Staff Info Card Inside Modal -->
                    <div class="p-2.5 rounded-3 mb-3 d-flex align-items-center justify-content-between" style="background-color: {{ $role['bg_color'] }}; border: 1px solid {{ $role['border_color'] }};">
                        <div>
                            <span class="fw-bold text-dark">{{ $employee->name }}</span> ({{ $employee->designation }})
                            <div class="small text-muted">তৈরি দর: <strong class="text-primary font-monospace">{{ $employee->formatted_rate }}</strong></div>
                        </div>
                        <span class="badge rounded-pill px-3 py-1 font-monospace" style="background-color: #ffffff; color: {{ $role['text_color'] }}; border: 1px solid {{ $role['border_color'] }};">
                            এখন বাকি: ৳{{ \App\Support\Bn::text(number_format($balanceDue, 2)) }}
                        </span>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">তারিখ <span class="text-danger">*</span></label>
                            <input type="date" name="log_date" value="{{ date('Y-m-d') }}" class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">বই বা কাজের নাম <span class="text-danger">*</span></label>
                            <input type="text" name="book_title" class="form-control" required>
                        </div>

                        <!-- Unit & Quantity Section -->
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">কাজের একক <span class="text-danger">*</span></label>
                            <select name="unit_name" id="workUnitSelect" class="form-select" onchange="calculateWorkTotal()">
                                @foreach($role['units'] as $u)
                                    <option value="{{ $u }}" {{ str_contains($u, $role['unit_default']) ? 'selected' : '' }}>{{ $u }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">শেষ হওয়া সংখ্যা <span class="text-danger">*</span></label>
                            <input type="number" step="any" name="quantity" id="workQuantityInput" value="1" class="form-control font-monospace fw-bold" required oninput="calculateWorkTotal()">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">প্রতিটির হার (৳) <span class="text-danger">*</span></label>
                            <input type="number" step="any" name="unit_rate" id="workUnitRateInput" value="{{ $employee->basic_salary ?: 0 }}" class="form-control font-monospace fw-bold text-primary" required oninput="calculateWorkTotal()">
                        </div>

                        <div class="col-12">
                            <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between">
                                <div>
                                    <span class="small text-muted d-block">হিসাবে মোট আয়:</span>
                                    <h4 class="fw-bold mb-0 font-monospace" id="displayEarnedAmount" style="color: {{ $role['accent_color'] }};">
                                        ৳{{ \App\Support\Bn::text(number_format($employee->basic_salary ?: 0, 2)) }}
                                    </h4>
                                </div>
                                <div class="w-50">
                                    <label class="form-label small text-muted mb-1">মোট আয় নিজে লিখুন (৳)</label>
                                    <input type="number" step="any" name="earned_amount" id="workEarnedAmountInput" value="{{ $employee->basic_salary ?: 0 }}" class="form-control form-control-sm font-monospace fw-bold text-end">
                                </div>
                            </div>
                        </div>

                        <!-- Press / Binding Advanced Details (Collapsible) -->
                        @if($roleCat === 'artisan')
                            <div class="col-12">
                                <div class="accordion" id="pressDetailsAccordion">
                                    <div class="accordion-item border rounded-3">
                                        <h2 class="accordion-header">
                                            <button class="accordion-button collapsed py-2 px-3 small fw-bold text-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#pressDetailsCollapse">
                                                <i class="fa-solid fa-sliders me-2"></i> প্রেস ও কয়েক দিনের কাজের পরিমাণ (বাঁধাই)
                                            </button>
                                        </h2>
                                        <div id="pressDetailsCollapse" class="accordion-collapse collapse" data-bs-parent="#pressDetailsAccordion">
                                            <div class="accordion-body p-3 bg-light">
                                                <div class="row g-2">
                                                    <div class="col-md-4">
                                                        <label class="form-label small text-muted">ছাপার তারিখ</label>
                                                        <input type="date" name="print_date" class="form-control form-control-sm">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small text-muted">মোট ছাপা</label>
                                                        <input type="number" step="any" name="printed_quantity" class="form-control form-control-sm font-monospace">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small text-muted">বাঁধাইয়ে পাওয়া</label>
                                                        <input type="number" step="any" name="received_quantity" class="form-control form-control-sm font-monospace">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small text-muted">গুদামে দেওয়া</label>
                                                        <input type="number" step="any" name="delivered_quantity" class="form-control form-control-sm font-monospace">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small text-muted">নষ্ট / ত্রুটি</label>
                                                        <input type="number" step="any" name="wastage_quantity" class="form-control form-control-sm font-monospace">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label small text-muted">অসমাপ্ত বাকি</label>
                                                        <input type="number" step="any" name="incomplete_quantity" class="form-control form-control-sm font-monospace">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">নোট বা মন্তব্য</label>
                            <textarea name="notes" rows="2" class="form-control rounded-3"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light border-0 py-3 px-4">
                    <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn text-white rounded-pill px-4 fw-bold shadow-sm" style="background-color: {{ $role['accent_color'] }};">
                        কাজ সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 2: RECORD CASH PAYOUT / SALARY DRAW                                  -->
<!-- ========================================================================= -->
<div class="modal fade" id="addWithdrawalModal" tabindex="-1" aria-labelledby="addWithdrawalModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-success text-white border-0 py-3 px-4">
                <h5 class="modal-title fw-bold text-white mb-0" id="addWithdrawalModalLabel">
                    টাকা দেওয়া লিখুন
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form action="{{ route('admin.accounting.employees.work-logs.store', $employee->id) }}" method="POST">
                @csrf
                <input type="hidden" name="entry_type" value="payment">

                <div class="modal-body p-4">
                    <div class="p-2.5 rounded-3 mb-3 bg-success-subtle border border-success-subtle d-flex align-items-center justify-content-between">
                        <div>
                            <span class="fw-bold text-dark">{{ $employee->name }}</span> ({{ $employee->designation }})
                            <div class="small text-muted">বিভাগ: {{ $employee->department }}</div>
                        </div>
                        <div class="text-end">
                            <span class="small text-muted d-block">এখন বাকি:</span>
                            <strong class="text-danger font-monospace fs-6">৳{{ \App\Support\Bn::text(number_format($balanceDue, 2)) }}</strong>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">পরিশোধের তারিখ <span class="text-danger">*</span></label>
                            <input type="date" name="log_date" value="{{ date('Y-m-d') }}" class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">দেওয়া টাকা (৳) <span class="text-danger">*</span></label>
                            <input type="number" step="any" name="paid_amount" class="form-control font-monospace fw-bold fs-5 text-success" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">পরিশোধের মাধ্যম <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select" required>
                                <option value="cash" selected>নগদ টাকা</option>
                                <option value="bkash">bKash</option>
                                <option value="nagad">নগদ</option>
                                <option value="rocket">রকেট</option>
                                <option value="bank">ব্যাংক ট্রান্সফার</option>
                                <option value="cheque">চেক</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">উদ্দেশ্য / খরচের খাত</label>
                            <select name="expense_category" class="form-select">
                                <option value="">পদ অনুযায়ী নিজে নিজে</option>
                                <option value="Computer Typesetting & Makeup Wages">টাইপসেটিং ও মেকআপ মজুরি</option>
                                <option value="Proofreading & Editorial Wages">প্রুফ ও সম্পাদনার মজুরি</option>
                                <option value="Contract & Book Binding Wages (Piece-rate)">চুক্তি ও বাঁধাইয়ের মজুরি</option>
                                <option value="Office Support & Staff Wages">অফিস কর্মীর মজুরি</option>
                                <option value="Marketing & Sales Commission/TA">বিপণন ও বিক্রির কমিশন/ভাতা</option>
                                <option value="Graphics & Cover Design Fees">গ্রাফিক্স ও প্রচ্ছদের ফি</option>
                                <option value="Staff Advance Salary/Wage">অগ্রিম বেতন</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">নোট / সূত্র</label>
                            <textarea name="notes" rows="2" class="form-control rounded-3"></textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="allow_advance" value="1" id="allowAdvance">
                                <label class="form-check-label" for="allowAdvance">পাওনার চেয়ে বেশি, অগ্রিম দিচ্ছি</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light border-0 py-3 px-4">
                    <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold shadow-sm">
                        <i class="fa-solid fa-hand-holding-dollar me-1"></i> টাকা দেওয়া নিশ্চিত করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script src="{{ asset('js/extracted/admin-accounting-employees-ledger.js') }}"></script>
@endpush
@endsection

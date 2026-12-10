@extends('layouts.admin')

@push('styles')
@include('admin.accounting._modern')
@endpush

@php
    $settings = $invoiceSettings ?? \App\Http\Controllers\Admin\IdeaAccountingController::getInvoiceSettings();
    $bizLogo = $settings['logo'] ?? '/images/logo.png';
    $logoSrc = \App\Support\SiteSetting::billLogoUrl($bizLogo);

    $totalCustomersCount = count($allSummaries);
    $totalBilledAll = collect($allSummaries)->sum('total_billed');
    $totalPaidAll = collect($allSummaries)->sum('total_paid');
    $totalDueAll = collect($allSummaries)->sum('current_due');
    $totalOverdueCount = collect($allSummaries)->sum('overdue_count');

    // Aging sums
    $agingCurrent = collect($allSummaries)->sum(fn($c) => $c['aging']['current'] ?? 0);
    $aging30 = collect($allSummaries)->sum(fn($c) => $c['aging']['days_30'] ?? 0);
    $aging60 = collect($allSummaries)->sum(fn($c) => $c['aging']['days_60'] ?? 0);
    $aging90p = collect($allSummaries)->sum(fn($c) => $c['aging']['days_90p'] ?? 0);

    // ৳1,250 / ৳1,250.50: paisa only when there is some
    $tk = fn ($v) => '৳' . number_format((float) $v, abs((float) $v - round((float) $v)) > 0.004 ? 2 : 0);

    $pageTitle = $activeCustomer ? "{$activeCustomer['name']} — কাস্টমার লেজার" : "কাস্টমার লেজার";
@endphp

@section('title', $pageTitle)
@section('heading')
    <span class="fs-5 fw-bold text-dark">{{ $activeCustomer ? $activeCustomer['name'] : 'কাস্টমার লেজার' }}</span>
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.accounting.index') }}">Accounting</a></li>
    @if($activeCustomer)
        <li class="breadcrumb-item"><a href="{{ route('admin.accounting.customer-ledger.index') }}">কাস্টমার লেজার</a></li>
        <li class="breadcrumb-item active" aria-current="page">স্টেটমেন্ট</li>
    @else
        <li class="breadcrumb-item active" aria-current="page">কাস্টমার লেজার</li>
    @endif
@endsection

@section('actions')
    <div class="d-flex gap-2 align-items-center">
        @if($statement && $activeCustomer)
            <button type="button" class="btn btn-light border btn-sm px-3" onclick="window.print()">
                <i class="fa-solid fa-print me-1"></i> প্রিন্ট
            </button>
        @endif
        <button type="button" class="btn btn-dark btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#collectLedgerPaymentModal"
                @if($activeCustomer) onclick="setPaymentCustomer('{{ addslashes($activeCustomer['name']) }}', '{{ $activeCustomer['phone'] !== '—' ? $activeCustomer['phone'] : '' }}')" @endif>
            টাকা জমা নিন
        </button>
        <div class="dropdown">
            <button class="btn btn-light border btn-sm px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="আরও">
                <i class="fa-solid fa-ellipsis"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border p-1" style="min-width: 200px;">
                @if($statement && $activeCustomer)
                    <li><button type="button" class="dropdown-item rounded-2" onclick="shareViaWhatsApp()">WhatsApp-এ পাঠান</button></li>
                    <li><button type="button" class="dropdown-item rounded-2" onclick="copyCustomerStatementSummary()">সারাংশ কপি</button></li>
                    <li><hr class="dropdown-divider my-1"></li>
                @endif
                <li><button type="button" class="dropdown-item rounded-2" onclick="exportTableToCSV('customer-ledger.csv')">Excel (CSV) ডাউনলোড</button></li>
                <li><button type="button" class="dropdown-item rounded-2" onclick="copyTableToClipboard()">টেবিল কপি</button></li>
                <li><hr class="dropdown-divider my-1"></li>
                <li><a class="dropdown-item rounded-2" href="{{ route('admin.accounting.invoices.create') }}">নতুন ইনভয়েস / চালান</a></li>
                <li><button type="button" class="dropdown-item rounded-2" data-bs-toggle="modal" data-bs-target="#ledgerBrandingSettingsModal">স্টেটমেন্টের লোগো ও তথ্য</button></li>
            </ul>
        </div>
    </div>
@endsection

@section('content')
<style>
    .stat-card-clean {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        padding: 16px 20px;
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .stat-card-clean:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
    }
    .table-ledger th,
    .table-ledger td,
    .table th,
    .table td {
        padding: 10px 14px !important;
        vertical-align: middle !important;
        line-height: 1.45;
    }
    .table-ledger thead th,
    .table thead th {
        font-size: 11px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.5px !important;
        background-color: #f8fafc !important;
        border-bottom: 2px solid #e2e8f0 !important;
        padding: 11px 14px !important;
    }
    .badge-debit {
        background-color: #fee2e2;
        color: #991b1b;
        border: 1px solid #fca5a5;
    }
    .badge-credit {
        background-color: #dcfce7;
        color: #166534;
        border: 1px solid #86efac;
    }
    .statement-printable-sheet {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 4px 20px rgba(0,0,0,0.03);
    }
    .aging-pill {
        font-size: 11px;
        padding: 4px 10px;
        border-radius: 999px;
        font-weight: 600;
    }
    .quick-preset-btn {
        font-size: 12px;
        padding: 4px 12px;
        border-radius: 999px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        font-weight: 600;
        transition: all 0.2s;
        text-decoration: none;
    }
    .quick-preset-btn:hover, .quick-preset-btn.active {
        background: #0ea5e9;
        border-color: #0ea5e9;
        color: #ffffff;
    }
    /* ── Customer list: quiet, one accent per meaning ── */
    .lg-summary { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px 40px; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px 24px; margin-bottom: 16px; }
    .lg-label { font-size: 13px; color: #6b7280; }
    .lg-amount { font-size: 32px; font-weight: 700; line-height: 1.15; letter-spacing: -0.5px; font-variant-numeric: tabular-nums; }
    .lg-meta { font-size: 13px; color: #6b7280; margin-top: 4px; }
    .lg-aging { flex: 1 1 340px; max-width: 520px; }
    .lg-bar { display: flex; height: 8px; border-radius: 99px; overflow: hidden; background: #f3f4f6; gap: 2px; }
    .lg-legend { display: flex; flex-wrap: wrap; gap: 4px 16px; margin-top: 8px; font-size: 12px; color: #6b7280; }
    .lg-legend b { color: #111827; font-weight: 600; font-variant-numeric: tabular-nums; }
    .lg-legend i { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 6px; }
    .lg-a1 { background: #a3b8cc; } .lg-a2 { background: #f5b971; } .lg-a3 { background: #ef8a5a; } .lg-a4 { background: #dc3545; }

    .lg-filter { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 12px; }
    .lg-search { position: relative; flex: 1 1 280px; }
    .lg-search > i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 13px; }
    .lg-search .form-control { padding: 8px 32px 8px 34px; border-radius: 8px; }
    .lg-search input::-webkit-search-cancel-button { display: none; }
    .lg-clear { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); border: 0; background: none; color: #9ca3af; font-size: 20px; line-height: 1; padding: 0 6px; }
    .lg-clear:hover { color: #111827; }
    .lg-seg { display: inline-flex; background: #f3f4f6; border-radius: 8px; padding: 3px; }
    .lg-seg label { padding: 5px 12px; border-radius: 6px; font-size: 13px; color: #4b5563; cursor: pointer; margin: 0; }
    .lg-seg .btn-check:checked + label { background: #fff; color: #111827; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.08); }
    .lg-period { width: auto; border-radius: 8px; font-size: 13px; }
    .lg-dates { display: flex; align-items: center; gap: 6px; }
    .lg-dates .form-control { width: 140px; font-size: 13px; border-radius: 8px; }
    .lg-reset { font-size: 13px; color: #6b7280; }

    .lg-list { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; margin-bottom: 24px; }
    .lg-list .table thead th { background: #fff !important; border-bottom: 1px solid #e5e7eb !important; color: #6b7280; font-size: 12px !important; font-weight: 500 !important; text-transform: none !important; letter-spacing: 0 !important; padding: 10px 16px !important; }
    .lg-list .table td { padding: 12px 16px !important; border-color: #f1f3f5; }
    .lg-row { cursor: pointer; }
    .lg-row td:first-child { box-shadow: inset 3px 0 0 transparent; }
    .lg-r-90 td:first-child { box-shadow: inset 3px 0 0 #dc3545; }
    .lg-r-60 td:first-child { box-shadow: inset 3px 0 0 #ef8a5a; }
    .lg-r-30 td:first-child { box-shadow: inset 3px 0 0 #f5b971; }
    .lg-row:hover td { background: #f9fafb; }
    .lg-name { color: #111827; font-weight: 600; text-decoration: none; }
    .lg-sub { font-size: 12px; color: #6b7280; margin-top: 2px; }
    .lg-r-90 .lg-age { color: #dc3545; }
    .lg-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .lg-act { width: 76px; text-align: right; white-space: nowrap; }
    .lg-pay { border: 1px solid #e5e7eb; background: #fff; border-radius: 6px; width: 28px; height: 28px; font-weight: 700; color: #198754; opacity: 0; transition: opacity .15s; }
    .lg-row:hover .lg-pay, .lg-pay:focus { opacity: 1; }
    .lg-go { color: #d1d5db; font-size: 12px; margin-left: 8px; }
    @media (hover: none) { .lg-pay { opacity: 1; } }
    @media (max-width: 576px) { .lg-amount { font-size: 26px; } .lg-summary { padding: 16px; } }

    @media print {
        body {
            background: #ffffff !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        .main-header, .sidebar, .breadcrumb, .btn, .no-print, footer, nav, .alert, .nav-tabs, .filter-box {
            display: none !important;
        }
        .content-wrapper, .container-fluid, .content {
            padding: 0 !important;
            margin: 0 !important;
            background: #ffffff !important;
        }
        .statement-printable-sheet {
            box-shadow: none !important;
            border: none !important;
            padding: 0 !important;
            width: 100% !important;
        }
        .print-header {
            display: block !important;
        }
    }
</style>

<div class="container-fluid py-2">

    {{-- Summary: one big figure (total due) and one aging bar --}}
    <div id="ledgerStats">
    @unless($statement && $activeCustomer)
        @php
            $agingParts = [
                ['০–৩০ দিন', $agingCurrent, 'lg-a1'],
                ['৩১–৬০ দিন', $aging30, 'lg-a2'],
                ['৬১–৯০ দিন', $aging60, 'lg-a3'],
                ['৯০+ দিন', $aging90p, 'lg-a4'],
            ];
            $agingTotal = max(0.01, $agingCurrent + $aging30 + $aging60 + $aging90p);
        @endphp
        <section class="lg-summary no-print">
            <div class="lg-due">
                <div class="lg-label">মোট বাকি</div>
                <div class="lg-amount {{ $totalDueAll > 0 ? 'text-danger' : 'text-success' }}">{{ $tk($totalDueAll) }}</div>
                <div class="lg-meta">
                    {{ number_format($totalCustomersCount) }} কাস্টমার · বিল {{ $tk($totalBilledAll) }} · জমা {{ $tk($totalPaidAll) }}
                    @if($totalOverdueCount > 0)
                        · <span class="text-danger">{{ $totalOverdueCount }} মেয়াদোত্তীর্ণ</span>
                    @endif
                </div>
            </div>
            @if($totalDueAll > 0)
                <div class="lg-aging">
                    <div class="lg-bar" role="img" aria-label="বাকির বয়স">
                        @foreach($agingParts as [$label, $amt, $cls])
                            @if($amt > 0)
                                <span class="{{ $cls }}" style="width: {{ round($amt / $agingTotal * 100, 2) }}%" title="{{ $label }}: {{ $tk($amt) }}"></span>
                            @endif
                        @endforeach
                    </div>
                    <div class="lg-legend">
                        @foreach($agingParts as [$label, $amt, $cls])
                            @if($amt > 0)
                                <span><i class="{{ $cls }}"></i>{{ $label }} <b>{{ $tk($amt) }}</b></span>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    @endunless
    </div>

    {{-- Search and filters: one line --}}
    @php
        $presetLabels = ['' => 'সব সময়', 'this_month' => 'এই মাস', 'last_month' => 'গত মাস', 'last_30' => 'শেষ ৩০ দিন', 'last_90' => 'শেষ ৯০ দিন', 'this_year' => 'এই বছর', 'custom' => 'নির্দিষ্ট তারিখ…'];
        $hasDates = !empty($dateFrom) || !empty($dateTo);
    @endphp
    <form action="{{ route('admin.accounting.customer-ledger.index') }}" method="GET" id="ledgerFilterForm" class="lg-filter no-print filter-box">
        <div class="lg-search">
            <i class="fa-solid fa-magnifying-glass" id="ledgerSearchIcon"></i>
            <input type="search" name="search" id="ledgerSearch" class="form-control" placeholder="নাম, ফোন বা ইনভয়েস নম্বর" value="{{ $search }}" autocomplete="off" aria-label="খুঁজুন">
            <button type="button" id="ledgerSearchClear" class="lg-clear" aria-label="সার্চ মুছুন" @if($search === '') hidden @endif>&times;</button>
        </div>

        <div class="lg-seg" role="group" aria-label="কাস্টমার">
            <input type="radio" class="btn-check" name="has_due" id="lgAll" value="" {{ $hasDue ? '' : 'checked' }} onchange="this.form.submit()">
            <label for="lgAll">সব</label>
            <input type="radio" class="btn-check" name="has_due" id="hasDueSwitch" value="1" {{ $hasDue ? 'checked' : '' }} onchange="this.form.submit()">
            <label for="hasDueSwitch">বাকি আছে</label>
        </div>

        <select id="quickDatePresetSelect" class="form-select lg-period" aria-label="সময়" onchange="this.value === 'custom' ? document.getElementById('lgDates').hidden = false : setDatePreset(this.value || 'all_time')">
            @foreach($presetLabels as $v => $l)
                <option value="{{ $v }}" {{ ($v === 'custom' && $hasDates) || ($v === '' && !$hasDates) ? 'selected' : '' }}>{{ $l }}</option>
            @endforeach
        </select>

        <div class="lg-dates" id="lgDates" @unless($hasDates) hidden @endunless>
            <input type="date" name="date_from" id="filterDateFrom" class="form-control" value="{{ $dateFrom }}" aria-label="থেকে">
            <span>–</span>
            <input type="date" name="date_to" id="filterDateTo" class="form-control" value="{{ $dateTo }}" aria-label="পর্যন্ত">
            <button type="submit" class="btn btn-dark btn-sm">দেখুন</button>
        </div>

        @if($search !== '' || $hasDue || $hasDates)
            <a href="{{ route('admin.accounting.customer-ledger.index') }}" class="lg-reset">ফিল্টার মুছুন</a>
        @endif
    </form>

    <div id="ledgerMain">
    @if($statement && $activeCustomer)
        {{-- ========================================================================= --}}
        {{-- SINGLE CUSTOMER DETAILED RUNNING STATEMENT VIEW                           --}}
        {{-- ========================================================================= --}}
        
        <div class="statement-printable-sheet p-4 p-md-5 mb-4">
            {{-- Printable Memo Header --}}
            <div class="row align-items-center pb-4 mb-4 border-bottom">
                <div class="col-8">
                    <div class="d-flex align-items-center gap-3">
                        @if(!empty($logoSrc))
                            <img src="{{ $logoSrc }}" alt="Logo" style="height: 52px; max-width: 160px; object-fit: contain;">
                        @endif
                        <div>
                            <h4 class="fw-bold mb-0 text-dark">{{ $settings['business_name'] ?? 'Idea Prakashan' }}</h4>
                            @if(!empty($settings['tagline']))
                                <div class="text-muted small fw-medium">{{ $settings['tagline'] }}</div>
                            @endif
                            <div class="text-secondary small mt-0.5" style="font-size: 12px;">
                                {{ $settings['address'] ?? '' }}
                                @if(!empty($settings['phone'])) | Phone: {{ $settings['phone'] }} @endif
                                @if(!empty($settings['email'])) | Email: {{ $settings['email'] }} @endif
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-4 text-end">
                    <div class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill fw-bold fs-6 mb-1">
                        <i class="fa-solid fa-book-bookmark me-1"></i> Statement
                    </div>
                    <div class="text-muted small">Date: <strong class="text-dark">{{ date('d M, Y') }}</strong></div>
                </div>
            </div>

            {{-- Customer Information & Metrics Header --}}
            <div class="row g-3 mb-4">
                <div class="col-md-7">
                    <div class="bg-light p-3.5 rounded-3 border h-100 position-relative">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="badge bg-primary px-2.5 py-1 rounded-pill text-uppercase" style="font-size: 11px;">
                                <i class="fa-solid fa-user-check me-1"></i> Profile
                            </span>
                            @if($statement['net_due'] <= 0)
                                <span class="badge bg-success text-white px-2.5 py-1 rounded-pill">
                                    <i class="fa-solid fa-circle-check me-1"></i>Full Paid
                                </span>
                            @else
                                <span class="badge bg-danger text-white px-2.5 py-1 rounded-pill">
                                    <i class="fa-solid fa-clock me-1"></i>Due Balance
                                </span>
                            @endif
                        </div>
                        <h4 class="fw-bold text-dark mb-1">{{ $activeCustomer['name'] }}</h4>
                        @if($activeCustomer['org'] !== '—')
                            <div class="text-secondary fw-medium mb-1"><i class="fa-solid fa-building me-1.5 text-muted"></i>{{ $activeCustomer['org'] }}</div>
                        @endif
                        <div class="small text-muted d-flex flex-wrap gap-3 mt-2">
                            @if($activeCustomer['phone'] !== '—')
                                <span>
                                    <a href="tel:{{ $activeCustomer['phone'] }}" class="text-decoration-none text-dark fw-bold font-monospace">
                                        <i class="fa-solid fa-phone me-1 text-success"></i>{{ $activeCustomer['phone'] }}
                                    </a>
                                </span>
                            @endif
                            @if($activeCustomer['email'] !== '—')
                                <span><i class="fa-solid fa-envelope me-1 text-primary"></i>{{ $activeCustomer['email'] }}</span>
                            @endif
                            @if($activeCustomer['address'] !== '—')
                                <span><i class="fa-solid fa-location-dot me-1 text-danger"></i>{{ $activeCustomer['address'] }}</span>
                            @endif
                        </div>

                        {{-- Direct Share Buttons --}}
                        <div class="mt-3 pt-2 border-top d-flex gap-2 no-print">
                            @if($activeCustomer['phone'] !== '—')
                                <button type="button" class="btn btn-xs btn-outline-success rounded-pill px-3 py-1 fw-bold" onclick="shareViaWhatsApp()">
                                    <i class="fab fa-whatsapp me-1"></i> WhatsApp
                                </button>
                                <a href="tel:{{ $activeCustomer['phone'] }}" class="btn btn-xs btn-outline-secondary rounded-pill px-3 py-1">
                                    <i class="fa-solid fa-phone-flip me-1"></i> Call
                                </a>
                            @endif
                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3 py-1 fw-bold" onclick="copyCustomerStatementSummary()">
                                <i class="fa-solid fa-copy me-1"></i> Copy
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-md-5">
                    <div class="bg-light p-3.5 rounded-3 border h-100">
                        <div class="text-muted small fw-bold text-uppercase mb-2 text-primary" style="font-size: 11px;">
                            <i class="fa-solid fa-chart-pie me-1"></i> Summary
                        </div>
                        <div class="d-flex justify-content-between py-1 border-bottom small">
                            <span class="text-muted">Billed:</span>
                            <span class="fw-bold font-monospace text-dark">৳{{ number_format($statement['total_debit'], 2) }}</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-bottom small">
                            <span class="text-muted">Paid:</span>
                            <span class="fw-bold font-monospace text-success">৳{{ number_format($statement['total_credit'], 2) }}</span>
                        </div>
                        <div class="d-flex justify-content-between py-2 fw-bold fs-6 {{ $statement['net_due'] > 0 ? 'text-danger' : 'text-success' }}">
                            <span>Due:</span>
                            <span class="font-monospace">৳{{ number_format($statement['net_due'], 2) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Due Invoices Quick Settle Bar --}}
            @if(count($statement['due_invoices']) > 0)
                <div class="alert alert-warning border-warning-subtle rounded-3 p-3 mb-4 no-print">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <strong class="text-dark"><i class="fa-solid fa-triangle-exclamation text-warning me-1.5"></i>Pending Invoices ({{ count($statement['due_invoices']) }}):</strong>
                            <div class="small text-muted mt-1 d-flex flex-wrap gap-1.5">
                                @foreach($statement['due_invoices'] as $di)
                                    <span class="badge bg-white text-dark border p-1.5 font-monospace">
                                        Bill #{{ $di->invoice_no }} (Due: ৳{{ number_format($di->due_amount, 2) }})
                                        @if($di->due_date)
                                            <span class="{{ $di->is_overdue ? 'text-danger fw-bold' : 'text-primary' }} ms-1">
                                                | Exp: {{ $di->due_date->format('d/m/y') }}
                                            </span>
                                        @endif
                                    </span>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <button type="button" class="btn btn-warning text-dark btn-sm rounded-pill px-3 fw-bold shadow-xs" 
                                    data-bs-toggle="modal" data-bs-target="#collectLedgerPaymentModal"
                                    onclick="setPaymentCustomer('{{ addslashes($activeCustomer['name']) }}', '{{ $activeCustomer['phone'] }}')">
                                <i class="fa-solid fa-hand-holding-dollar me-1"></i> Collect Payment
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Chronological Running Ledger Statement Table --}}
            <div class="table-responsive mb-4">
                <table class="table table-bordered table-hover align-middle table-ledger mb-0" id="statementTable">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 45px;">#</th>
                            <th style="width: 105px;">Date</th>
                            <th style="width: 110px;">Type</th>
                            <th style="width: 120px;">Ref</th>
                            <th>Description</th>
                            <th class="text-end" style="width: 120px;">Debit</th>
                            <th class="text-end" style="width: 120px;">Credit</th>
                            <th class="text-end" style="width: 130px;">Balance</th>
                            <th class="text-center no-print" style="width: 90px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($statement['opening_balance'] != 0)
                            <tr class="table-light">
                                <td colspan="7" class="text-end fw-bold">Opening Balance:</td>
                                <td class="text-end fw-bold font-monospace text-danger">৳{{ number_format($statement['opening_balance'], 2) }}</td>
                                <td class="no-print"></td>
                            </tr>
                        @endif

                        @forelse($statement['entries'] as $idx => $entry)
                            <tr>
                                <td class="text-center small text-muted">{{ $idx + 1 }}</td>
                                <td class="font-monospace small text-dark fw-medium">
                                    {{ date('d M, Y', strtotime($entry['date'])) }}
                                </td>
                                <td>
                                    @if($entry['type'] === 'invoice')
                                        <span class="badge badge-debit rounded-pill px-2.5 py-1 small">
                                            <i class="fa-solid fa-file-invoice me-1"></i>Invoice
                                        </span>
                                    @else
                                        <span class="badge badge-credit rounded-pill px-2.5 py-1 small">
                                            <i class="fa-solid fa-hand-holding-dollar me-1"></i>Payment
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    @if($entry['type'] === 'invoice')
                                        <a href="{{ route('admin.accounting.invoices.show', $entry['invoice_id']) }}" class="text-primary fw-bold font-monospace text-decoration-none">
                                            #{{ $entry['ref_no'] }}
                                        </a>
                                    @else
                                        <span class="font-monospace fw-semibold text-dark">#{{ $entry['ref_no'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark small">{{ $entry['description'] }}</div>
                                    @if(!empty($entry['notes']))
                                        <div class="text-muted small" style="font-size: 11.5px;">Note: {{ $entry['notes'] }}</div>
                                    @endif
                                    @if(!empty($entry['due_date']))
                                        <div class="badge bg-danger-subtle text-danger border-danger-subtle mt-0.5" style="font-size: 10.5px;">
                                            <i class="fa-solid fa-calendar-day me-1"></i>Due Date: {{ $entry['due_date'] }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-end font-monospace fw-semibold {{ $entry['debit'] > 0 ? 'text-danger' : 'text-muted' }}">
                                    {{ $entry['debit'] > 0 ? '৳' . number_format($entry['debit'], 2) : '—' }}
                                </td>
                                <td class="text-end font-monospace fw-bold {{ $entry['credit'] > 0 ? 'text-success' : 'text-muted' }}">
                                    {{ $entry['credit'] > 0 ? '৳' . number_format($entry['credit'], 2) : '—' }}
                                </td>
                                <td class="text-end font-monospace fw-bold {{ $entry['balance'] > 0 ? 'text-danger' : 'text-success' }}">
                                    ৳{{ number_format($entry['balance'], 2) }}
                                </td>
                                <td class="text-center no-print">
                                    @if($entry['type'] === 'invoice')
                                        <a href="{{ route('admin.accounting.invoices.show', $entry['invoice_id']) }}" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0.5" title="View Bill">
                                            <i class="fa-solid fa-eye"></i>
                                        </a>
                                    @else
                                        @if(!empty($entry['payment_id']))
                                            <a href="{{ route('admin.accounting.invoices.payments.receipt', $entry['payment_id']) }}" class="btn btn-xs btn-outline-success rounded-pill px-2 py-0.5" title="View Receipt">
                                                <i class="fa-solid fa-receipt"></i>
                                            </a>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">
                                    <i class="fa-solid fa-inbox fs-3 mb-2 d-block text-secondary"></i>
                                    No transactions found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="table-light">
                        <tr class="fw-bold">
                            <td colspan="5" class="text-end">Total:</td>
                            <td class="text-end font-monospace text-danger">৳{{ number_format($statement['total_debit'], 2) }}</td>
                            <td class="text-end font-monospace text-success">৳{{ number_format($statement['total_credit'], 2) }}</td>
                            <td class="text-end font-monospace fs-6 {{ $statement['net_due'] > 0 ? 'text-danger' : 'text-success' }}">
                                ৳{{ number_format($statement['net_due'], 2) }}
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Settlement & Banking Instructions Box --}}
            <div class="p-3 bg-light rounded-3 border mb-4" style="font-size: 11px; line-height: 1.4;">
                <div class="row g-2">
                    <div class="col-md-8">
                        <strong class="text-dark"><i class="fa-solid fa-building-columns text-primary me-1"></i>Terms & Payment Info:</strong>
                        <div class="text-muted mt-1">
                            Please make payments via bank transfer, official bKash/Nagad merchant, or office cash receipt. Report any discrepancies within 7 business days.
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end text-muted font-monospace">
                        <div>{{ $settings['business_name'] ?? 'Idea Publication' }}</div>
                        <div>Official Customer Statement</div>
                    </div>
                </div>
            </div>

            {{-- Signature Block for Print --}}
            <div class="pt-4 mt-3 border-top">
                <div class="row align-items-end text-center">
                    <div class="col-4">
                        <div class="border-top border-dark pt-1 mx-auto" style="width: 170px;">
                            <div class="small fw-semibold text-dark">Customer Signature</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="text-muted small" style="font-size: 11.5px;">
                            Printed: {{ date('d/m/Y h:i A') }}<br>
                            Computer Generated Statement
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="border-top border-dark pt-1 mx-auto" style="width: 180px;">
                            <div class="small fw-bold text-dark">Authorized Signature</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    @else
        {{-- Customer list: name + one quiet detail line, three amounts, a coloured edge for how old the due is --}}
        <div class="lg-list">
            <table class="table mb-0" id="statementTable">
                <thead>
                    <tr>
                        <th>কাস্টমার</th>
                        <th class="text-end d-none d-md-table-cell">বিল</th>
                        <th class="text-end d-none d-md-table-cell">জমা</th>
                        <th class="text-end">বাকি</th>
                        <th class="lg-act"><span class="visually-hidden">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($allSummaries as $row)
                        @php
                            $href = route('admin.accounting.customer-ledger.index', ['customer_name' => $row['name'], 'customer_phone' => ($row['phone'] !== '—' ? $row['phone'] : '')]);
                            $due = $row['current_due'];
                            $age = $due <= 0 ? '' : ($row['aging']['days_90p'] > 0 ? '90' : ($row['aging']['days_60'] > 0 ? '60' : ($row['aging']['days_30'] > 0 ? '30' : 'due')));
                            $ageText = ['90' => '৯০+ দিন', '60' => '৬১–৯০ দিন', '30' => '৩১–৬০ দিন'][$age] ?? '';
                            $detail = array_filter([
                                $row['phone'] !== '—' ? $row['phone'] : null,
                                $row['org'] !== '—' ? $row['org'] : null,
                            ]);
                        @endphp
                        <tr class="lg-row {{ $age ? 'lg-r-' . $age : '' }}" data-href="{{ $href }}">
                            <td>
                                <a href="{{ $href }}" class="lg-name">{{ $row['name'] }}</a>
                                <div class="lg-sub">
                                    {{ implode(' · ', $detail) }}
                                    @if($ageText)
                                        <span class="lg-age">{{ $detail ? '· ' : '' }}{{ $ageText }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-end lg-num d-none d-md-table-cell">{{ $tk($row['total_billed']) }}</td>
                            <td class="text-end lg-num d-none d-md-table-cell text-muted">{{ $tk($row['total_paid']) }}</td>
                            <td class="text-end lg-num fw-bold {{ $due > 0 ? 'text-danger' : 'text-muted' }}">{{ $due > 0 ? $tk($due) : '—' }}</td>
                            <td class="lg-act">
                                @if($due > 0)
                                    <button type="button" class="lg-pay" title="টাকা জমা নিন" aria-label="টাকা জমা নিন"
                                            data-bs-toggle="modal" data-bs-target="#collectLedgerPaymentModal"
                                            onclick="setPaymentCustomer('{{ addslashes($row['name']) }}', '{{ $row['phone'] !== '—' ? $row['phone'] : '' }}')">৳</button>
                                @endif
                                <i class="fa-solid fa-chevron-right lg-go" aria-hidden="true"></i>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-5">কোনো কাস্টমার পাওয়া যায়নি</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
    </div>
</div>

{{-- ========================================================================= --}}
{{-- COLLECT PAYMENT MODAL (Record Payment)                                     --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="collectLedgerPaymentModal" tabindex="-1" aria-labelledby="collectLedgerPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <form action="{{ route('admin.accounting.customer-ledger.payments.store') }}" method="POST">
                @csrf
                <div class="modal-header bg-success text-white py-3">
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2" id="collectLedgerPaymentModalLabel">
                        
                        <span>Record Payment</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Customer: <span class="text-danger">*</span></label>
                            <input type="text" name="customer_name" id="modalCustomerName" class="form-control" required placeholder="Customer name" value="{{ $activeCustomer ? $activeCustomer['name'] : '' }}">
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Phone:</label>
                            <input type="text" name="customer_phone" id="modalCustomerPhone" class="form-control" placeholder="017XXXXXXXX" value="{{ $activeCustomer && $activeCustomer['phone'] !== '—' ? $activeCustomer['phone'] : '' }}">
                        </div>
                    </div>

                    @if($statement && count($statement['due_invoices']) > 0)
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Invoice (Optional):</label>
                            <select name="invoice_id" id="ledgerInvoiceSelect" class="form-select" onchange="onLedgerInvoiceChange(this)">
                                <option value="" data-due="{{ $statement['net_due'] }}">— Auto FIFO settlement (Total Due: ৳{{ number_format($statement['net_due'], 2) }}) —</option>
                                @foreach($statement['due_invoices'] as $di)
                                    <option value="{{ $di->id }}" data-due="{{ $di->due_amount }}">
                                        Invoice #{{ $di->invoice_no }} (Due: ৳{{ number_format($di->due_amount, 2) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    {{-- VAT & Tax Deduction Adjustment Calculator --}}
                    <div class="card border border-warning-subtle bg-warning-subtle bg-opacity-10 rounded-3 p-3 mb-3" id="ledgerVatTaxAdjustmentCard">
                        <div class="d-flex align-items-center justify-content-between">
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="toggleLedgerVatTax" onchange="toggleLedgerVatTaxSection(this.checked)">
                                <label class="form-check-label fw-bold text-dark small" for="toggleLedgerVatTax">
                                    <i class="fa-solid fa-calculator text-warning-emphasis me-1"></i> TDS & VDS Adjustment Calculator
                                </label>
                            </div>
                            <span class="badge bg-warning text-dark border font-monospace" style="font-size: 11px;">TDS / VDS</span>
                        </div>
                        
                        <div id="ledgerVatTaxCalculatorPanel" class="mt-3 pt-3 border-top border-warning-subtle d-none">
                            <div class="d-flex align-items-center justify-content-between mb-2.5 flex-wrap gap-2">
                                <span class="text-muted small fw-bold"><i class="fa-solid fa-arrow-right-arrow-left text-primary me-1"></i>Calculation Mode:</span>
                                <div class="btn-group btn-group-sm" role="group">
                                    <input type="radio" class="btn-check" name="ledger_calc_mode" id="ledgerCalcModeGross" value="gross" checked onchange="switchLedgerCalcMode('gross')">
                                    <label class="btn btn-outline-primary btn-sm py-0.5 px-2.5 font-monospace" for="ledgerCalcModeGross" style="font-size: 11.5px;">1. Gross (From Due)</label>
                                    
                                    <input type="radio" class="btn-check" name="ledger_calc_mode" id="ledgerCalcModeNet" value="net" onchange="switchLedgerCalcMode('net')">
                                    <label class="btn btn-outline-primary btn-sm py-0.5 px-2.5 font-monospace" for="ledgerCalcModeNet" style="font-size: 11.5px;">2. Net (From Received)</label>
                                </div>
                            </div>

                            <div class="row g-2.5 mb-2.5">
                                {{-- VAT / VDS --}}
                                <div class="col-md-6 col-12">
                                    <div class="p-2.5 bg-white rounded-3 border">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label class="form-label small fw-bold text-dark mb-0">VDS (VAT):</label>
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerVatRate(0)">0%</button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerVatRate(5)">5%</button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerVatRate(7.5)">7.5%</button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerVatRate(15)">15%</button>
                                            </div>
                                        </div>
                                        <div class="input-group input-group-sm mb-1">
                                            <input type="number" step="0.01" min="0" max="100" name="vat_deduction_rate" id="ledgerVatDeductionRate" class="form-control font-monospace" placeholder="Rate %" value="" oninput="calculateLedgerVatTaxDeductions()">
                                            <span class="input-group-text">%</span>
                                            <input type="number" step="0.01" min="0" name="vat_deduction_amount" id="ledgerVatDeductionAmount" class="form-control font-monospace text-danger fw-bold" placeholder="Amount" value="" oninput="onLedgerDirectDeductionChange()">
                                            <span class="input-group-text">৳</span>
                                        </div>
                                    </div>
                                </div>

                                {{-- Tax / TDS / AIT --}}
                                <div class="col-md-6 col-12">
                                    <div class="p-2.5 bg-white rounded-3 border">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label class="form-label small fw-bold text-dark mb-0">TDS (Tax):</label>
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerTaxRate(0)">0%</button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerTaxRate(2)">2%</button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerTaxRate(3)">3%</button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerTaxRate(5)">5%</button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" onclick="setLedgerTaxRate(7)">7%</button>
                                            </div>
                                        </div>
                                        <div class="input-group input-group-sm mb-1">
                                            <input type="number" step="0.01" min="0" max="100" name="tax_deduction_rate" id="ledgerTaxDeductionRate" class="form-control font-monospace" placeholder="Rate %" value="" oninput="calculateLedgerVatTaxDeductions()">
                                            <span class="input-group-text">%</span>
                                            <input type="number" step="0.01" min="0" name="tax_deduction_amount" id="ledgerTaxDeductionAmount" class="form-control font-monospace text-danger fw-bold" placeholder="Amount" value="" oninput="onLedgerDirectDeductionChange()">
                                            <span class="input-group-text">৳</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-2.5 mb-2.5">
                                {{-- Net Received (Cheque/Cash in hand) --}}
                                <div class="col-md-6 col-12">
                                    <div class="p-2.5 bg-white rounded-3 border">
                                        <label class="form-label small fw-bold text-dark mb-1">
                                            <i class="fa-solid fa-money-bill-wave text-success me-1"></i>Net Received:
                                        </label>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">৳</span>
                                            <input type="number" step="0.01" min="0" name="net_amount" id="ledgerNetAmountInput" class="form-control font-monospace fw-bold text-success" placeholder="0.00" oninput="onLedgerNetChequeChange()">
                                        </div>
                                    </div>
                                </div>

                                {{-- Other Deductions / Security --}}
                                <div class="col-md-6 col-12">
                                    <div class="p-2.5 bg-white rounded-3 border">
                                        <label class="form-label small fw-bold text-dark mb-1">Other Deduction:</label>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">৳</span>
                                            <input type="number" step="0.01" min="0" name="other_deduction_amount" id="ledgerOtherDeductionAmount" class="form-control font-monospace text-danger fw-bold" placeholder="0.00" oninput="calculateLedgerVatTaxDeductions()">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Deduction Challan & Certificate Info --}}
                            <div class="row g-2.5 mb-2.5">
                                <div class="col-md-6 col-12">
                                    <label class="form-label small fw-semibold text-dark mb-1">Challan / Mushak Ref:</label>
                                    <input type="text" name="deduction_challan_no" id="ledgerDeductionChallanNo" class="form-control form-control-sm font-monospace" placeholder="e.g. TR-12345 / Mushak 6.6">
                                </div>
                                <div class="col-md-6 col-12">
                                    <label class="form-label small fw-semibold text-dark mb-1">Deduction Note:</label>
                                    <input type="text" name="deduction_notes" id="ledgerDeductionNotes" class="form-control form-control-sm" placeholder="Notes on TDS/VDS deductions">
                                </div>
                            </div>

                            {{-- Live Settlement Summary Pill Bar --}}
                            <div class="p-2.5 bg-success-subtle bg-opacity-25 rounded-3 border border-success-subtle">
                                <div class="row g-2 text-center" style="font-size: 12px;">
                                    <div class="col-4 border-end border-success-subtle">
                                        <span class="text-muted d-block" style="font-size: 11px;">Net Received</span>
                                        <strong class="text-success font-monospace fs-7" id="displayLedgerCalcNet">৳0.00</strong>
                                    </div>
                                    <div class="col-4 border-end border-success-subtle">
                                        <span class="text-muted d-block" style="font-size: 11px;">Total Deductions</span>
                                        <strong class="text-danger font-monospace fs-7" id="displayLedgerCalcDeductions">৳0.00</strong>
                                    </div>
                                    <div class="col-4">
                                        <span class="text-muted d-block" style="font-size: 11px;">Total Credit</span>
                                        <strong class="text-primary font-monospace fs-7" id="displayLedgerCalcGross">৳0.00</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Date: <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control" required value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Amount: <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">৳</span>
                                <input type="number" step="0.01" min="0.01" name="amount" id="ledgerPaymentAmountInput" class="form-control fw-bold font-monospace text-success fs-5" required placeholder="0.00" value="{{ $statement && $statement['net_due'] > 0 ? $statement['net_due'] : '' }}" oninput="onLedgerGrossChange()">
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Method: <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select" required>
                                @foreach($paymentMethods as $code => $lbl)
                                    <option value="{{ $code }}" {{ $code === 'cheque' ? 'selected' : ($code === 'cash' ? 'selected' : '') }}>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Trx / Ref:</label>
                            <input type="text" name="transaction_ref" class="form-control font-monospace" placeholder="Ref / Cheque number">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Next Due:</label>
                            <input type="date" name="due_date" class="form-control">
                        </div>
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-bold text-dark">Note:</label>
                            <input type="text" name="note" class="form-control" placeholder="Installment / settlement note">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light p-3">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">
                        <i class="fa-solid fa-check me-1.5"></i> Confirm Payment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('admin.partials.branding-modal')

<script>
    // Live search: the list, totals and customer picker follow the search box as you type
    // (the server does the matching, so Bangla / English digits and phone formats all work).
    (function () {
        const input = document.getElementById('ledgerSearch');
        const form = document.getElementById('ledgerFilterForm');
        if (!input || !form) return;
        const clearBtn = document.getElementById('ledgerSearchClear');
        const icon = document.getElementById('ledgerSearchIcon');
        let timer = null, ctrl = null, last = input.value.trim();

        function busy(on) {
            if (!icon) return;
            icon.classList.toggle('fa-magnifying-glass', !on);
            icon.classList.toggle('fa-spinner', on);
            icon.classList.toggle('fa-spin', on);
        }

        function run() {
            const term = input.value.trim();
            if (clearBtn) clearBtn.hidden = term === '';
            if (term === last) return;
            last = term;
            const params = new URLSearchParams(new FormData(form));
            // a search goes back to the customer list
            ['customer', 'customer_name', 'customer_phone'].forEach(k => params.delete(k));
            for (const [k, v] of [...params.entries()]) { if (v === '') params.delete(k); }
            const url = form.action + (params.toString() ? '?' + params.toString() : '');
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            busy(true);
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal })
                .then(r => { if (!r.ok) throw new Error(r.status); return r.text(); })
                .then(html => {
                    const page = new DOMParser().parseFromString(html, 'text/html');
                    ['ledgerStats', 'ledgerMain'].forEach(id => {
                        const now = document.getElementById(id), fresh = page.getElementById(id);
                        if (now && fresh) now.replaceWith(fresh);
                    });
                    try { history.replaceState(null, '', url); } catch (e) { }
                })
                .catch(e => { if (e.name !== 'AbortError') { form.submit(); } })
                .finally(() => busy(false));
        }

        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 300); });
        input.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); run(); }
            if (e.key === 'Escape' && input.value !== '') { e.preventDefault(); input.value = ''; clearTimeout(timer); run(); }
        });
        // the browser's own "x" in a search box
        input.addEventListener('search', () => { clearTimeout(timer); run(); });
        if (clearBtn) clearBtn.addEventListener('click', () => { input.value = ''; clearTimeout(timer); run(); input.focus(); });
    })();

    // A customer row opens the statement (links and buttons inside keep their own action).
    document.addEventListener('click', function (e) {
        const row = e.target.closest('.lg-row[data-href]');
        if (!row || e.target.closest('a, button, input, label')) return;
        window.location.href = row.dataset.href;
    });

    let currentLedgerCalcMode = 'gross';

    function setPaymentCustomer(name, phone) {
        const nameInput = document.getElementById('modalCustomerName');
        const phoneInput = document.getElementById('modalCustomerPhone');
        if (nameInput) nameInput.value = name;
        if (phoneInput) phoneInput.value = phone || '';
    }

    function onLedgerInvoiceChange(selectEl) {
        const selected = selectEl.options[selectEl.selectedIndex];
        const due = parseFloat(selected.getAttribute('data-due')) || 0;
        const amountInput = document.getElementById('ledgerPaymentAmountInput');
        if (amountInput && due > 0) {
            amountInput.value = due.toFixed(2);
            calculateLedgerVatTaxDeductions();
        }
    }

    // Ledger VAT / Tax Calculator
    function toggleLedgerVatTaxSection(isChecked) {
        const panel = document.getElementById('ledgerVatTaxCalculatorPanel');
        if (!panel) return;
        if (isChecked) {
            panel.classList.remove('d-none');
            calculateLedgerVatTaxDeductions();
        } else {
            panel.classList.add('d-none');
            document.getElementById('ledgerVatDeductionRate').value = '';
            document.getElementById('ledgerVatDeductionAmount').value = '';
            document.getElementById('ledgerTaxDeductionRate').value = '';
            document.getElementById('ledgerTaxDeductionAmount').value = '';
            document.getElementById('ledgerOtherDeductionAmount').value = '';
            document.getElementById('ledgerNetAmountInput').value = '';
            document.getElementById('ledgerDeductionChallanNo').value = '';
            document.getElementById('ledgerDeductionNotes').value = '';
        }
    }

    function switchLedgerCalcMode(mode) {
        currentLedgerCalcMode = mode;
        calculateLedgerVatTaxDeductions();
    }

    function setLedgerVatRate(rate) {
        const input = document.getElementById('ledgerVatDeductionRate');
        if (input) {
            input.value = rate > 0 ? rate : '';
            calculateLedgerVatTaxDeductions();
        }
    }

    function setLedgerTaxRate(rate) {
        const input = document.getElementById('ledgerTaxDeductionRate');
        if (input) {
            input.value = rate > 0 ? rate : '';
            calculateLedgerVatTaxDeductions();
        }
    }

    function onLedgerGrossChange() {
        if (currentLedgerCalcMode === 'gross') {
            calculateLedgerVatTaxDeductions();
        }
    }

    function onLedgerNetChequeChange() {
        const radioNet = document.getElementById('ledgerCalcModeNet');
        if (radioNet && !radioNet.checked) {
            radioNet.checked = true;
            currentLedgerCalcMode = 'net';
        }
        calculateLedgerVatTaxDeductions();
    }

    function onLedgerDirectDeductionChange() {
        const grossInput = document.getElementById('ledgerPaymentAmountInput');
        const vatAmtInput = document.getElementById('ledgerVatDeductionAmount');
        const taxAmtInput = document.getElementById('ledgerTaxDeductionAmount');
        const otherInput = document.getElementById('ledgerOtherDeductionAmount');
        const netInput = document.getElementById('ledgerNetAmountInput');
        const vatRateInput = document.getElementById('ledgerVatDeductionRate');
        const taxRateInput = document.getElementById('ledgerTaxDeductionRate');

        const gross = parseFloat(grossInput?.value) || 0;
        const vatAmt = parseFloat(vatAmtInput?.value) || 0;
        const taxAmt = parseFloat(taxAmtInput?.value) || 0;
        const other = parseFloat(otherInput?.value) || 0;

        if (gross > 0) {
            if (vatRateInput) vatRateInput.value = vatAmt > 0 ? ((vatAmt / gross) * 100).toFixed(2) : '';
            if (taxRateInput) taxRateInput.value = taxAmt > 0 ? ((taxAmt / gross) * 100).toFixed(2) : '';
            const net = Math.max(0, gross - (vatAmt + taxAmt + other));
            if (netInput) netInput.value = net.toFixed(2);
        }

        updateLedgerCalcDisplays(
            parseFloat(netInput?.value) || 0,
            vatAmt + taxAmt + other,
            gross
        );
    }

    function calculateLedgerVatTaxDeductions() {
        const toggle = document.getElementById('toggleLedgerVatTax');
        if (!toggle || !toggle.checked) return;

        const grossInput = document.getElementById('ledgerPaymentAmountInput');
        const netInput = document.getElementById('ledgerNetAmountInput');
        const vatRateInput = document.getElementById('ledgerVatDeductionRate');
        const vatAmtInput = document.getElementById('ledgerVatDeductionAmount');
        const taxRateInput = document.getElementById('ledgerTaxDeductionRate');
        const taxAmtInput = document.getElementById('ledgerTaxDeductionAmount');
        const otherInput = document.getElementById('ledgerOtherDeductionAmount');

        const vatRate = parseFloat(vatRateInput?.value) || 0;
        const taxRate = parseFloat(taxRateInput?.value) || 0;
        const other = parseFloat(otherInput?.value) || 0;

        let gross = 0;
        let net = 0;
        let vatAmt = 0;
        let taxAmt = 0;

        if (currentLedgerCalcMode === 'gross') {
            gross = parseFloat(grossInput?.value) || 0;
            vatAmt = gross * (vatRate / 100);
            taxAmt = gross * (taxRate / 100);
            net = Math.max(0, gross - (vatAmt + taxAmt + other));

            if (vatAmtInput) vatAmtInput.value = vatAmt > 0 ? vatAmt.toFixed(2) : '';
            if (taxAmtInput) taxAmtInput.value = taxAmt > 0 ? taxAmt.toFixed(2) : '';
            if (netInput) netInput.value = net.toFixed(2);
        } else {
            net = parseFloat(netInput?.value) || 0;
            const totalDeductionPercent = (vatRate + taxRate) / 100;
            if (totalDeductionPercent < 0.999) {
                gross = (net + other) / (1 - totalDeductionPercent);
            } else {
                gross = net + other;
            }
            vatAmt = gross * (vatRate / 100);
            taxAmt = gross * (taxRate / 100);

            if (grossInput) grossInput.value = gross.toFixed(2);
            if (vatAmtInput) vatAmtInput.value = vatAmt > 0 ? vatAmt.toFixed(2) : '';
            if (taxAmtInput) taxAmtInput.value = taxAmt > 0 ? taxAmt.toFixed(2) : '';
        }

        const totalDeductions = vatAmt + taxAmt + other;
        updateLedgerCalcDisplays(net, totalDeductions, gross);
    }

    function updateLedgerCalcDisplays(net, deductions, gross) {
        const dNet = document.getElementById('displayLedgerCalcNet');
        const dDed = document.getElementById('displayLedgerCalcDeductions');
        const dGross = document.getElementById('displayLedgerCalcGross');

        if (dNet) dNet.textContent = '৳' + Number(net || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        if (dDed) dDed.textContent = '৳' + Number(deductions || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        if (dGross) dGross.textContent = '৳' + Number(gross || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Quick Date Preset Handler
    function setDatePreset(type) {
        const fromInput = document.getElementById('filterDateFrom');
        const toInput = document.getElementById('filterDateTo');
        const form = document.getElementById('ledgerFilterForm');
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        const d = String(now.getDate()).padStart(2, '0');
        const todayStr = `${y}-${m}-${d}`;

        if (type === 'today') {
            fromInput.value = todayStr;
            toInput.value = todayStr;
        } else if (type === 'yesterday') {
            const yday = new Date();
            yday.setDate(yday.getDate() - 1);
            const ydayStr = yday.toISOString().split('T')[0];
            fromInput.value = ydayStr;
            toInput.value = ydayStr;
        } else if (type === 'this_week') {
            const firstDay = new Date(now.setDate(now.getDate() - now.getDay()));
            fromInput.value = firstDay.toISOString().split('T')[0];
            toInput.value = todayStr;
        } else if (type === 'this_month') {
            fromInput.value = `${y}-${m}-01`;
            toInput.value = todayStr;
        } else if (type === 'last_month') {
            const prevMonth = new Date(y, now.getMonth() - 1, 1);
            const prevMonthEnd = new Date(y, now.getMonth(), 0);
            fromInput.value = prevMonth.toISOString().split('T')[0];
            toInput.value = prevMonthEnd.toISOString().split('T')[0];
        } else if (type === 'last_30') {
            const d30 = new Date();
            d30.setDate(d30.getDate() - 30);
            fromInput.value = d30.toISOString().split('T')[0];
            toInput.value = todayStr;
        } else if (type === 'last_90') {
            const d90 = new Date();
            d90.setDate(d90.getDate() - 90);
            fromInput.value = d90.toISOString().split('T')[0];
            toInput.value = todayStr;
        } else if (type === 'this_year') {
            fromInput.value = `${y}-01-01`;
            toInput.value = todayStr;
        } else if (type === 'all_time') {
            fromInput.value = '';
            toInput.value = '';
        }
        if (form && type) form.submit();
    }

    // Export Table to UTF-8 CSV with BOM for Excel Bangla Support
    function exportTableToCSV(filename) {
        const table = document.getElementById('statementTable');
        if (!table) return;

        let csv = [];
        const rows = table.querySelectorAll('tr');

        for (let i = 0; i < rows.length; i++) {
            const row = [];
            const cols = rows[i].querySelectorAll('td, th');
            
            // Skip action column (last column)
            const len = cols.length > 1 ? cols.length - 1 : cols.length;
            for (let j = 0; j < len; j++) {
                let text = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, ' ').replace(/\s+/g, ' ').trim();
                text = text.replace(/"/g, '""');
                row.push('"' + text + '"');
            }
            csv.push(row.join(','));
        }

        const csvContent = '\uFEFF' + csv.join('\r\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', filename || 'ledger-export.csv');
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    // Copy Table Data to Clipboard as TSV
    function copyTableToClipboard() {
        const table = document.getElementById('statementTable');
        if (!table) return;

        let text = [];
        const rows = table.querySelectorAll('tr');

        for (let i = 0; i < rows.length; i++) {
            const row = [];
            const cols = rows[i].querySelectorAll('td, th');
            const len = cols.length > 1 ? cols.length - 1 : cols.length;
            for (let j = 0; j < len; j++) {
                row.push(cols[j].innerText.replace(/(\r\n|\n|\r)/gm, ' ').replace(/\s+/g, ' ').trim());
            }
            text.push(row.join('\t'));
        }

        navigator.clipboard.writeText(text.join('\n')).then(() => {
            (window.adminNotice || alert)('Table data copied to clipboard successfully! You can paste it into Excel or Google Sheets.');
        });
    }

    // WhatsApp Statement Share
    function shareViaWhatsApp() {
        @if($statement && $activeCustomer)
            const name = "{{ addslashes($activeCustomer['name']) }}";
            const phone = "{{ $activeCustomer['phone'] !== '—' ? preg_replace('/[^0-9]/', '', $activeCustomer['phone']) : '' }}";
            const billed = "৳{{ number_format($statement['total_debit'], 2) }}";
            const paid = "৳{{ number_format($statement['total_credit'], 2) }}";
            const due = "৳{{ number_format($statement['net_due'], 2) }}";
            const biz = "{{ addslashes($settings['business_name'] ?? 'Idea Prakashan') }}";

            const msg = `Dear ${name},\nUpdated running ledger statement from ${biz}:\n\n` +
                        `• Total Invoiced / Billed: ${billed}\n` +
                        `• Total Received / Paid: ${paid}\n` +
                        `• Outstanding Due Balance: ${due}\n\n` +
                        `Thank you,\n${biz}`;

            const waPhone = phone.startsWith('88') ? phone : (phone.startsWith('0') ? '88' + phone : phone);
            const waUrl = waPhone ? `https://wa.me/${waPhone}?text=${encodeURIComponent(msg)}` : `https://wa.me/?text=${encodeURIComponent(msg)}`;
            window.open(waUrl, '_blank');
        @endif
    }

    // Copy Customer Statement Summary
    function copyCustomerStatementSummary() {
        @if($statement && $activeCustomer)
            const text = `Customer: {{ $activeCustomer['name'] }}\nTotal Billed: ৳{{ number_format($statement['total_debit'], 2) }}\nTotal Received: ৳{{ number_format($statement['total_credit'], 2) }}\nNet Due: ৳{{ number_format($statement['net_due'], 2) }}`;
            navigator.clipboard.writeText(text).then(() => {
                (window.adminNotice || alert)('Customer statement summary copied to clipboard!');
            });
        @endif
    }
</script>
@endsection

@extends('layouts.admin')

@push('styles')
@include('admin.accounting._modern')
@endpush

@php
    $hubName = request('stream') !== 'invoices' ? 'লেনদেন' : (request('calculator') || request('calc') ? 'ক্যালকুলেটর' : (request('type') === 'quotation' ? 'কোটেশন' : 'বিল ও চালান'));
@endphp
@section('title', $hubName)
@section('heading', $hubName)
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">{{ $hubName }}</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3.5 shadow-sm fw-semibold text-white d-inline-flex align-items-center gap-1.5" data-bs-toggle="modal" data-bs-target="#newIncomeModal">
            <i class="fa-solid fa-circle-plus"></i>
            <span>আয়</span>
        </button>
        <button type="button" class="btn btn-rose btn-sm rounded-pill px-3.5 shadow-sm fw-semibold text-white d-inline-flex align-items-center gap-1.5" data-bs-toggle="modal" data-bs-target="#newExpenseModal">
            <i class="fa-solid fa-cart-shopping"></i>
            <span>খরচ</span>
        </button>
        <a href="{{ route('admin.accounting.invoices.create', ['type' => 'invoice']) }}" class="btn btn-primary btn-sm rounded-pill px-3.5 shadow-xs fw-semibold d-inline-flex align-items-center gap-1.5">
            <i class="fa-solid fa-file-invoice-dollar"></i>
            <span>বিল</span>
        </a>
        <button type="button" class="btn btn-warning btn-sm rounded-pill px-3.5 shadow-xs fw-semibold text-dark d-inline-flex align-items-center gap-1.5" data-bs-toggle="modal" data-bs-target="#quickQuotationModal">
            <i class="fa-solid fa-file-lines"></i>
            <span>কোটেশন</span>
        </button>
        <a href="{{ route('admin.accounting.invoices.export', array_merge(request()->query(), ['format' => 'csv'], array_filter(['date_from' => $dateFrom, 'date_to' => $dateTo, 'sales_category' => $category]))) }}" class="btn btn-outline-dark btn-sm rounded-pill px-3 shadow-2xs fw-semibold d-inline-flex align-items-center gap-1.5" title="CSV নামান" style="border: 1px solid #cbd5e1;">
            <i class="fa-solid fa-file-csv text-success"></i>
            <span>নামান</span>
        </a>
    </div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/extracted/admin-accounting-index.css') }}">
@endpush

@section('content')

@if($streamErrors)
    <div class="alert alert-danger rounded-4" role="alert">{{ implode(', ', $streamErrors) }}: এই হিসাব এখন পড়া যায়নি, তাই তালিকা ও অঙ্ক অসম্পূর্ণ। পাতাটি আবার খুলুন; একই থাকলে ড্যাশবোর্ডের ডাটাবেস আপডেট চালান।</div>
@endif

{{-- 1. Stream Selection & Central Hub Header --}}
<div class="card border shadow-sm rounded-4 mb-4 bg-white overflow-hidden" style="border: 1px solid #e2e8f0;">
    <div class="card-body p-3.5 px-md-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            {{-- Dynamic Tabs --}}
            <div class="d-flex flex-wrap align-items-center gap-2.5 flex-grow-1" id="streamTabsContainer">
                <a href="{{ route('admin.accounting.index', array_merge(request()->except('stream', 'page'), ['stream' => 'all'])) }}" 
                   class="stream-tab-btn {{ ($stream === 'all' || empty($stream)) ? 'active' : '' }}" data-stream="all">
                    <i class="fa-solid fa-layer-group text-warning"></i>
                    <span>সব</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format($stats['all_count'])) }}</span>
                </a>

                <a href="{{ route('admin.accounting.index', array_merge(request()->except('stream', 'page'), ['stream' => 'online'])) }}" 
                   class="stream-tab-btn {{ $stream === 'online' ? 'active' : '' }}" data-stream="online">
                    <i class="fa-solid fa-cart-shopping text-success"></i>
                    <span>অনলাইন</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format($stats['online_count'])) }}</span>
                </a>

                <a href="{{ route('admin.accounting.index', array_merge(request()->except('stream', 'page'), ['stream' => 'offline'])) }}" 
                   class="stream-tab-btn {{ $stream === 'offline' ? 'active' : '' }}" data-stream="offline">
                    <i class="fa-solid fa-store text-info"></i>
                    <span>অফলাইন</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format($stats['offline_count'])) }}</span>
                </a>

                <a href="{{ route('admin.accounting.index', array_merge(request()->except('stream', 'page', 'type'), ['stream' => 'invoices'])) }}" 
                   class="stream-tab-btn {{ $stream === 'invoices' && request('type') !== 'quotation' ? 'active' : '' }}" data-stream="invoices">
                    <i class="fa-solid fa-file-invoice-dollar text-primary"></i>
                    <span>বিল</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format($stats['invoices_count'])) }}</span>
                </a>

                <a href="{{ route('admin.accounting.index', ['stream' => 'invoices', 'type' => 'quotation']) }}" class="stream-tab-btn {{ $stream === 'invoices' && request('type') === 'quotation' ? 'active' : '' }}" data-stream="quotations">
                    <span>কোটেশন</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format(\App\Models\IdeaInvoice::where('type', 'quotation')->count())) }}</span>
                </a>

                <a href="{{ route('admin.accounting.index', array_merge(request()->except('stream', 'page'), ['stream' => 'income'])) }}" 
                   class="stream-tab-btn {{ $stream === 'income' ? 'active' : '' }}" data-stream="income">
                    <i class="fa-solid fa-arrow-trend-up text-success"></i>
                    <span>আয়</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format($stats['income_count'])) }}</span>
                </a>

                <a href="{{ route('admin.accounting.index', array_merge(request()->except('stream', 'page'), ['stream' => 'expense'])) }}" 
                   class="stream-tab-btn {{ $stream === 'expense' ? 'active' : '' }}" data-stream="expense">
                    <i class="fa-solid fa-arrow-trend-down text-danger"></i>
                    <span>খরচ</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format($stats['expense_count'])) }}</span>
                </a>

                <a href="{{ route('admin.accounting.index', array_merge(request()->except('stream', 'page'), ['stream' => 'purchases'])) }}" 
                   class="stream-tab-btn {{ $stream === 'purchases' ? 'active' : '' }}" data-stream="purchases">
                    <i class="fa-solid fa-boxes-packing text-purple" style="color: #8b5cf6;"></i>
                    <span>ক্রয়</span>
                    <span class="badge bg-light text-dark border rounded-pill">{{ \App\Support\Bn::text(number_format($stats['purchases_count'])) }}</span>
                </a>

                <a href="{{ route('admin.accounting.pre-orders.index') }}" class="stream-tab-btn">
                    <span>প্রি-অর্ডার</span>
                    @if($preOrders)<span class="badge {{ $preOrders['late'] ? 'bg-danger' : 'bg-light text-dark border' }} rounded-pill">{{ \App\Support\Bn::num($preOrders['open']) }}</span>@endif
                </a>
            </div>

            {{-- Sub-Modules Quick Links --}}
            <div class="d-none d-xl-flex align-items-center gap-2 border-start ps-3" style="border-left: 1px solid #e2e8f0;">
                <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1.5 text-dark fw-semibold" onclick="openPrintCostCalculator()" title="খরচের হিসাব" style="border: 1px solid #cbd5e1;">
                    <i class="fa-solid fa-calculator me-1 text-warning"></i>ক্যালকুলেটর
                </button>
                <a href="{{ route('admin.accounting.customer-ledger.index') }}" class="btn btn-sm btn-light border rounded-pill px-3 py-1.5 text-muted fw-semibold" title="গ্রাহক খতিয়ান" style="border: 1px solid #cbd5e1;">
                    <i class="fa-solid fa-users me-1 text-primary"></i>খতিয়ান
                </a>
                <a href="{{ route('admin.accounting.tax-vat-deductions.index') }}" class="btn btn-sm btn-light border rounded-pill px-3 py-1.5 text-muted fw-semibold" title="কর ও ভ্যাটের খাতা" style="border: 1px solid #cbd5e1;">
                    <i class="fa-solid fa-landmark me-1 text-warning"></i>কর
                </a>
                <a href="{{ route('admin.accounting.reports.index') }}" class="btn btn-sm btn-light border rounded-pill px-3 py-1.5 text-muted fw-semibold" title="টাকার প্রতিবেদন" style="border: 1px solid #cbd5e1;">
                    <i class="fa-solid fa-chart-pie me-1 text-success"></i>প্রতিবেদন
                </a>
            </div>
        </div>
    </div>
</div>

@if($preOrders && ($preOrders['open'] || $preOrders['owed'] > 0 || $preOrders['refund'] > 0))
    {{-- part of the figures below: money that has come in for goods still to be given --}}
    <div class="pre-strip">
        <span><strong>প্রি-অর্ডার (এ পর্যন্ত):</strong> “আদায়”-এর মধ্যে {{ \App\Support\Bn::tk($preOrders['held']) }} অগ্রিম, যার বই এখনও দেওয়া হয়নি। “বাকি”-র মধ্যে {{ \App\Support\Bn::tk($preOrders['collect']) }} ডেলিভারির সময় পাওয়া যাবে।@if($preOrders['late']) <strong class="text-danger">{{ \App\Support\Bn::num($preOrders['late']) }} জনের দেরি হয়েছে।</strong>@endif</span>
        <a class="btn btn-primary btn-sm" href="{{ route('admin.accounting.pre-orders.index') }}">কারা, দেখুন</a>
    </div>
@endif

{{-- Document types of the invoices stream (invoice, challan, quotation, tender) --}}
@if ($stream === 'invoices')
    @php
        $docTypes = ['' => 'সব', 'invoice' => 'বিল', 'challan' => 'চালান', 'quotation' => 'কোটেশন', 'tender' => 'টেন্ডার'];
        $typeCounts = \App\Models\IdeaInvoice::selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type');
    @endphp
    <div class="doc-type-bar" role="tablist" aria-label="কাগজের ধরন">
        @foreach ($docTypes as $key => $label)
            <a href="{{ route('admin.accounting.index', array_filter(array_merge(request()->except('type', 'page', 'calculator', 'calc'), ['stream' => 'invoices', 'type' => $key]))) }}"
               class="doc-type-pill {{ (string) request('type', '') === (string) $key ? 'active' : '' }}">
                {{ $label }}
                <span>{{ \App\Support\Bn::text(number_format($key === '' ? $typeCounts->sum() : ($typeCounts[$key] ?? 0))) }}</span>
            </a>
        @endforeach
        @if (request('type') === 'quotation')
            <div class="d-flex align-items-center gap-2 ms-auto">
                <button type="button" class="btn btn-outline-warning btn-sm fw-semibold text-dark rounded-pill px-3" onclick="openPrintCostCalculator()" title="খরচের হিসাব">
                    <i class="fa-solid fa-calculator me-1"></i>ক্যালকুলেটর
                </button>
                <button type="button" class="btn btn-warning btn-sm fw-semibold text-dark rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#quickQuotationModal">
                    তৈরি করুন
                </button>
            </div>
        @endif
    </div>
@endif

{{-- 2. Financial KPI Metric Cards (Deduplicated & Accurate) --}}
<div class="row g-3 g-xl-3.5 mb-4">
    {{-- Total Turnover / Sales Card --}}
    <div class="col-12 col-sm-6 col-xl-2-4" style="flex: 0 0 20%; max-width: 20%;">
        <div class="card acc-card p-3.5 p-xl-4 h-100 d-flex flex-column justify-content-between position-relative overflow-hidden" 
             style="border: 1px solid #bfdbfe; border-top: 2px solid #2563eb !important; background: linear-gradient(135deg, #f0f7ff 0%, #ffffff 100%);">
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div>
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 12px; letter-spacing: 0.5px;">মোট বিক্রি</span>
                    <h4 class="fw-bold text-primary mb-0 mt-1.5 font-monospace" id="kpiTurnover">৳{{ \App\Support\Bn::text(number_format($stats['total_turnover'], 2)) }}</h4>
                </div>
                <div class="acc-stat-icon bg-primary-subtle text-primary flex-shrink-0" style="border: 1px solid #bfdbfe;">
                    <i class="fa-solid fa-chart-line"></i>
                </div>
            </div>
            <div class="d-flex align-items-center justify-content-between pt-2.5 mt-auto border-top small text-muted" style="font-size: 12px; border-top: 1px solid rgba(37, 99, 235, 0.12) !important;">
                <span>বিল: <strong class="text-dark" id="kpiTurnoverInvoices">৳{{ \App\Support\Bn::text(number_format($stats['invoices_total'])) }}</strong></span>
                <span>অনলাইন: <strong class="text-dark" id="kpiTurnoverOnline">৳{{ \App\Support\Bn::text(number_format($stats['orders_total'])) }}</strong></span>
            </div>
        </div>
    </div>

    {{-- Total Collected Card --}}
    <div class="col-12 col-sm-6 col-xl-2-4" style="flex: 0 0 20%; max-width: 20%;">
        <div class="card acc-card p-3.5 p-xl-4 h-100 d-flex flex-column justify-content-between position-relative overflow-hidden" 
             style="border: 1px solid #bbf7d0; border-top: 2px solid #16a34a !important; background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 100%);">
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div>
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 12px; letter-spacing: 0.5px;">আদায়</span>
                    <h4 class="fw-bold text-success mb-0 mt-1.5 font-monospace" id="kpiCollected">৳{{ \App\Support\Bn::text(number_format($stats['total_collected'], 2)) }}</h4>
                </div>
                <div class="acc-stat-icon bg-success-subtle text-success flex-shrink-0" style="border: 1px solid #bbf7d0;">
                    <i class="fa-solid fa-hand-holding-dollar"></i>
                </div>
            </div>
            <div class="d-flex align-items-center justify-content-between pt-2.5 mt-auto border-top small text-muted" style="font-size: 12px; border-top: 1px solid rgba(22, 163, 74, 0.15) !important;">
                <span>আজ: <strong class="text-success" id="kpiCollectedToday">৳{{ \App\Support\Bn::text(number_format($stats['today_income'])) }}</strong></span>
                <span>মাস: <strong class="text-dark" id="kpiCollectedMonth">৳{{ \App\Support\Bn::text(number_format($stats['this_month_income'])) }}</strong></span>
            </div>
            <div class="small text-muted mt-1 {{ abs($stats['bills_waiting']) < 0.01 ? 'd-none' : '' }}" style="font-size: 12px;" id="kpiWaitingRow">সেলারদের হাতে, অফিসে আসেনি: <a href="{{ route('admin.seller-ledger.index') }}" class="fw-bold text-danger" id="kpiWaiting">৳{{ \App\Support\Bn::text(number_format($stats['bills_waiting'])) }}</a></div>
        </div>
    </div>

    {{-- Total Running Due Card --}}
    <div class="col-12 col-sm-6 col-xl-2-4" style="flex: 0 0 20%; max-width: 20%;">
        <div class="card acc-card p-3.5 p-xl-4 h-100 d-flex flex-column justify-content-between position-relative overflow-hidden" 
             style="border: 1px solid #fed7aa; border-top: 2px solid #ea580c !important; background: linear-gradient(135deg, #fff7ed 0%, #ffffff 100%);">
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div>
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 12px; letter-spacing: 0.5px;">বাকি</span>
                    <h4 class="fw-bold text-warning mb-0 mt-1.5 font-monospace" id="kpiDue" style="color: #ea580c !important;">৳{{ \App\Support\Bn::text(number_format($stats['total_due'], 2)) }}</h4>
                </div>
                <div class="acc-stat-icon bg-warning-subtle text-warning flex-shrink-0" style="border: 1px solid #fed7aa; color: #ea580c !important;">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
            </div>
            <div class="d-flex align-items-center justify-content-between pt-2.5 mt-auto border-top small text-muted" style="font-size: 12px; border-top: 1px solid rgba(234, 88, 12, 0.15) !important;">
                <span>অর্ডার: <strong class="text-dark">৳{{ \App\Support\Bn::text(number_format($stats['orders_due'])) }}</strong></span>
                <span>বিল: <strong class="text-dark" id="kpiDueInvoice">৳{{ \App\Support\Bn::text(number_format($stats['invoices_due'])) }}</strong></span>
                <span>সেলার বিল: <strong class="text-dark" id="kpiDueSeller">৳{{ \App\Support\Bn::text(number_format($stats['bills_due'])) }}</strong></span>
            </div>
        </div>
    </div>

    {{-- Total Expenses Card --}}
    <div class="col-12 col-sm-6 col-xl-2-4" style="flex: 0 0 20%; max-width: 20%;">
        <div class="card acc-card p-3.5 p-xl-4 h-100 d-flex flex-column justify-content-between position-relative overflow-hidden" 
             style="border: 1px solid #fecdd3 !important; border-top: 2px solid #e11d48 !important; background: linear-gradient(135deg, #fff1f2 0%, #ffffff 100%);">
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div>
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 12px; letter-spacing: 0.5px;">খরচ</span>
                    <h4 class="fw-bold text-danger mb-0 mt-1.5 font-monospace" id="kpiExpenses">৳{{ \App\Support\Bn::text(number_format($stats['total_expenses'], 2)) }}</h4>
                </div>
                <div class="acc-stat-icon bg-danger-subtle text-danger flex-shrink-0" style="border: 1px solid #fecdd3;">
                    <i class="fa-solid fa-cart-arrow-down"></i>
                </div>
            </div>
            <div class="d-flex align-items-center justify-content-between pt-2.5 mt-auto border-top small text-muted" style="font-size: 12px; border-top: 1px solid rgba(225, 29, 72, 0.15) !important;">
                <span>আজ: <strong class="text-danger" id="kpiExpenseToday">৳{{ \App\Support\Bn::text(number_format($stats['today_expense'])) }}</strong></span>
                <span>মাস: <strong class="text-dark" id="kpiExpenseMonth">৳{{ \App\Support\Bn::text(number_format($stats['this_month_expense'])) }}</strong></span>
            </div>
        </div>
    </div>

    {{-- Net Cash Balance Card --}}
    <div class="col-12 col-sm-6 col-xl-2-4" style="flex: 0 0 20%; max-width: 20%;">
        <div class="card acc-card p-3.5 p-xl-4 h-100 d-flex flex-column justify-content-between position-relative overflow-hidden" 
             style="border: 1px solid #cffafe !important; border-top: 2px solid #0891b2 !important; background: linear-gradient(135deg, #ecfeff 0%, #ffffff 100%);">
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div>
                    <span class="text-uppercase text-muted fw-bold" style="font-size: 12px; letter-spacing: 0.5px;">স্থিতি</span>
                    <h4 class="fw-bold {{ $stats['net_balance'] >= 0 ? 'text-info' : 'text-danger' }} mb-0 mt-1.5 font-monospace" id="kpiBalance" style="{{ $stats['net_balance'] >= 0 ? 'color: #0891b2 !important;' : '' }}">৳{{ \App\Support\Bn::text(number_format($stats['net_balance'], 2)) }}</h4>
                </div>
                <div class="acc-stat-icon bg-info-subtle text-info flex-shrink-0" style="border: 1px solid #cffafe; color: #0891b2 !important;">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>
            <div class="d-flex align-items-center justify-content-between pt-2.5 mt-auto border-top small text-muted" style="font-size: 12px; border-top: 1px solid rgba(8, 145, 178, 0.15) !important;">
                <span>মাস: <strong class="{{ $stats['this_month_net'] >= 0 ? 'text-success' : 'text-danger' }}" id="kpiBalanceMonth">৳{{ \App\Support\Bn::text(number_format($stats['this_month_net'])) }}</strong></span>
                <span class="badge {{ $stats['net_balance'] >= 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle' }} rounded-pill px-2 py-0.5" id="kpiBalanceBadge" style="font-size: 12px;">
                    {{ $stats['net_balance'] >= 0 ? 'উদ্বৃত্ত' : 'ঘাটতি' }}
                </span>
            </div>
        </div>
    </div>
</div>

{{-- Responsive Fallback Styles for 5 columns --}}
<link rel="stylesheet" href="{{ asset('css/extracted/admin-accounting-index-2.css') }}">

{{-- 3. Visual Charts (Collapsible Section) --}}
<div class="collapse mb-4" id="accountingChartsCollapse">
    <div class="row g-3 g-xl-4">
        <div class="col-12 col-lg-8">
            <div class="card acc-card p-4 h-100" style="border: 1px solid #e2e8f0;">
                <div class="d-flex align-items-center justify-content-between mb-3 pb-2.5 border-bottom" style="border-bottom: 1px solid #f1f5f9;">
                    <div>
                        <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                            
                            <span>টাকা আসা-যাওয়া</span>
                        </h6>
                    </div>
                </div>
                <div style="position: relative; height: 240px; width: 100%;">
                    <canvas id="cashflowTrendChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="card acc-card p-4 h-100" style="border: 1px solid #e2e8f0;">
                <div class="d-flex align-items-center justify-content-between mb-3 pb-2.5 border-bottom" style="border-bottom: 1px solid #f1f5f9;">
                    <div>
                        <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                            
                            <span>খরচ</span>
                        </h6>
                    </div>
                </div>
                <div style="position: relative; height: 250px; width: 100%;" class="mb-2">
                    <canvas id="expenseDonutChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- 4. Unified Interactive Filters & Real-Time Search Bar --}}
<div class="card border shadow-sm rounded-4 mb-4 bg-white" style="border: 1px solid #e2e8f0;">
    <div class="card-body p-3.5 p-md-4">
        {{-- Quick Date Presets & Toggle Section --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2.5 mb-3.5 pb-3 border-bottom" style="border-bottom: 1px solid #f1f5f9;">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="small fw-bold text-muted text-uppercase me-1"><i class="fa-solid fa-calendar-days me-1"></i> বাছাই:</span>
                <a href="{{ route('admin.accounting.index', array_merge(request()->except('page'), ['date_preset' => 'today', 'date_from' => date('Y-m-d'), 'date_to' => date('Y-m-d')])) }}" 
                   class="filter-preset-pill {{ request('date_preset') === 'today' || (request('date_from') == date('Y-m-d') && request('date_to') == date('Y-m-d')) ? 'active' : '' }}">আজ</a>
                <a href="{{ route('admin.accounting.index', array_merge(request()->except('page'), ['date_preset' => 'yesterday', 'date_from' => date('Y-m-d', strtotime('-1 day')), 'date_to' => date('Y-m-d', strtotime('-1 day'))])) }}" 
                   class="filter-preset-pill {{ request('date_preset') === 'yesterday' ? 'active' : '' }}">গতকাল</a>
                <a href="{{ route('admin.accounting.index', array_merge(request()->except('page'), ['date_preset' => 'this_week', 'date_from' => date('Y-m-d', strtotime('monday this week')), 'date_to' => date('Y-m-d')])) }}" 
                   class="filter-preset-pill {{ request('date_preset') === 'this_week' ? 'active' : '' }}">সপ্তাহ</a>
                <a href="{{ route('admin.accounting.index', array_merge(request()->except('page'), ['date_preset' => 'this_month', 'date_from' => date('Y-m-01'), 'date_to' => date('Y-m-t')])) }}" 
                   class="filter-preset-pill {{ request('date_preset') === 'this_month' || request('date_from') == date('Y-m-01') ? 'active' : '' }}">মাস</a>
                <a href="{{ route('admin.accounting.index', array_merge(request()->except('page'), ['date_preset' => 'this_year', 'date_from' => date('Y-01-01'), 'date_to' => date('Y-12-31')])) }}" 
                   class="filter-preset-pill {{ request('date_preset') === 'this_year' ? 'active' : '' }}">বছর</a>
                <a href="{{ route('admin.accounting.index', request()->only('stream')) }}" 
                   class="filter-preset-pill {{ !request()->hasAny(['date_from', 'date_to', 'date_preset', 'payment_status', 'payment_method', 'search', 'category']) ? 'active' : '' }}">সব</a>
            </div>

            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1.5 fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#accountingChartsCollapse" aria-expanded="false" style="border: 1px solid #cbd5e1;">
                    <i class="fa-solid fa-chart-simple me-1"></i> চার্ট
                </button>
                <div class="small text-muted font-monospace ps-2">
                    মোট: <strong class="text-primary">{{ \App\Support\Bn::text($paginatedRecords->total()) }}</strong>টি রেকর্ড
                </div>
            </div>
        </div>

        {{-- Filter & Search Form --}}
        <form action="{{ route('admin.accounting.index') }}" method="GET" class="acc-filter" id="accountingFilterForm" data-fold="আরও বাছাই">
            <input type="hidden" name="stream" id="filterStreamInput" value="{{ $stream }}">
            @if($stream === 'invoices' && in_array(request('type'), ['quotation', 'tender'], true))
                <input type="hidden" name="type" value="{{ request('type') }}">
            @endif

            {{-- 1. Unified Search Input --}}
            <div class="acc-filter__q">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0 text-muted" style="border: 1px solid #cbd5e1; border-right: none;"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" name="search" id="liveSearchInput" class="form-control form-control-sm border-start-0 ps-0" 
                           placeholder="খুঁজুন" value="{{ $search }}" autocomplete="off" style="border: 1px solid #cbd5e1; border-left: none;">
                    @if($search)
                        <button type="button" class="btn btn-sm btn-outline-secondary border-start-0" onclick="clearSearchInput()" title="মুছুন" style="border: 1px solid #cbd5e1; border-left: none;">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    @endif
                </div>
            </div>

            {{-- 2. Stream Filter --}}
            <div class="fold-x">
                <select name="stream" class="form-select form-select-sm" onchange="this.form.submit()" style="border: 1px solid #cbd5e1;">
                    <option value="all" @selected($stream === 'all' || empty($stream))>সব</option>
                    <option value="online" @selected($stream === 'online')>অনলাইন</option>
                    <option value="offline" @selected($stream === 'offline')>অফলাইন</option>
                    <option value="invoices" @selected($stream === 'invoices')>বিল</option>
                    <option value="income" @selected($stream === 'income')>আয়</option>
                    <option value="expense" @selected($stream === 'expense')>খরচ</option>
                    <option value="purchases" @selected($stream === 'purchases')>ক্রয়</option>
                </select>
            </div>

            <div class="fold-x">
                <select name="category" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="কীসের বিক্রি" style="border: 1px solid #cbd5e1;">
                    <option value="">সব ধরন</option>
                    @foreach(\App\Support\OrderGoods::LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            {{-- 3. Payment Status Filter --}}
            @if($stream === 'invoices' && in_array(request('type'), ['quotation', 'tender'], true))
            <div class="fold-x">
                <select name="proposal_status" class="form-select form-select-sm" onchange="this.form.submit()" style="border: 1px solid #cbd5e1;">
                    <option value="">সব</option>
                    @foreach(['draft' => 'খসড়া', 'sent' => 'পাঠানো', 'accepted' => 'গৃহীত', 'rejected' => 'বাতিল', 'expired' => 'মেয়াদ শেষ'] as $status => $label)
                        <option value="{{ $status }}" @selected($proposalStatus === $status)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            @unless($stream === 'invoices' && in_array(request('type'), ['quotation', 'tender'], true))
                <div class="fold-x">
                    <select name="payment_status" class="form-select form-select-sm" onchange="this.form.submit()" style="border: 1px solid #cbd5e1;">
                        <option value="">অবস্থা</option>
                        <option value="paid" @selected($paymentStatus === 'paid')>পরিশোধিত</option>
                        <option value="partial" @selected($paymentStatus === 'partial')>আংশিক</option>
                        <option value="unpaid" @selected($paymentStatus === 'unpaid')>অপরিশোধিত</option>
                    </select>
                </div>
            @endunless

            {{-- 4. Payment Method Filter --}}
            @unless($stream === 'invoices' && in_array(request('type'), ['quotation', 'tender'], true))
                <div class="fold-x">
                    <select name="payment_method" class="form-select form-select-sm" onchange="this.form.submit()" style="border: 1px solid #cbd5e1;">
                        <option value="">মাধ্যম</option>
                        <option value="Cash" @selected($paymentMethod === 'Cash')>নগদ টাকা</option>
                        <option value="bKash" @selected($paymentMethod === 'bKash')>bKash</option>
                        <option value="Nagad" @selected($paymentMethod === 'Nagad')>নগদ</option>
                        <option value="Bank" @selected($paymentMethod === 'Bank' || $paymentMethod === 'Bank Transfer')>ব্যাংক</option>
                        <option value="cod" @selected($paymentMethod === 'cod')>হাতে পেয়ে টাকা</option>
                        <option value="Cheque" @selected($paymentMethod === 'Cheque')>চেক</option>
                    </select>
                </div>
            @endunless

            {{-- 5. Date From & To --}}
            <div class="fold-x">
                <input type="date" name="date_from" class="form-control form-control-sm" value="{{ $dateFrom }}" title="যে তারিখ থেকে" aria-label="যে তারিখ থেকে" style="border: 1px solid #cbd5e1;">
            </div>
            <div class="fold-x">
                <input type="date" name="date_to" class="form-control form-control-sm" value="{{ $dateTo }}" title="যে তারিখ পর্যন্ত" aria-label="যে তারিখ পর্যন্ত" style="border: 1px solid #cbd5e1;">
            </div>

            {{-- 6. Submit & Reset --}}
            <div class="d-flex gap-1.5">
                <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                    <i class="fa-solid fa-filter"></i> বাছুন
                </button>
                @if(request()->hasAny(['search', 'payment_status', 'payment_method', 'date_from', 'date_to', 'date_preset', 'category']))
                    <a href="{{ route('admin.accounting.index', ['stream' => $stream]) }}" class="btn btn-light btn-sm border text-muted" title="মুছে দিন" style="border: 1px solid #cbd5e1;">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>
</div>

{{-- 5. Unified Transactions & Billing Table --}}
<div class="card border shadow-sm rounded-4 overflow-hidden mb-4 bg-white" style="border: 1px solid #e2e8f0;">
    <div class="card-header bg-white border-bottom py-3.5 px-4 d-flex align-items-center justify-content-between flex-wrap gap-3" style="border-bottom: 1px solid #e2e8f0;">
        <div class="d-flex align-items-center gap-2.5">
            <span class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 36px; height: 36px; border: 1px solid #bfdbfe;">
                <i class="fa-solid fa-list-check fs-6"></i>
            </span>
            <div>
                <h6 class="fw-bold text-dark mb-0 fs-6">
                    @if(request('type') === 'quotation')
                        কোটেশন
                    @elseif(request('type') === 'challan')
                        চালান
                    @elseif(request('type') === 'tender')
                        টেন্ডার
                    @elseif($stream === 'online')
                        অনলাইন
                    @elseif($stream === 'offline')
                        অফলাইন
                    @elseif($stream === 'invoices')
                        বিল
                    @elseif($stream === 'income')
                        আয়
                    @elseif($stream === 'expense')
                        খরচ
                    @elseif($stream === 'purchases')
                        ক্রয়
                    @else
                        সব লেনদেন
                    @endif
                </h6>
                <small class="text-muted" style="font-size: 12px;">রেকর্ড</small>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-dark border rounded-pill px-3 py-1.5 font-monospace" style="font-size: 12px; border: 1px solid #cbd5e1;">
                পৃষ্ঠা {{ \App\Support\Bn::text($paginatedRecords->currentPage()) }} / {{ \App\Support\Bn::text($paginatedRecords->lastPage()) }}
            </span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="unifiedAccountingTable" style="min-width: 980px;" data-keep-last>
            <thead class="table-light text-muted small text-uppercase" style="font-size: 12px; border-bottom: 1px solid #e2e8f0;">
                <tr>
                    <th class="ps-4 py-3.5" style="width: 140px;">তারিখ</th>
                    <th class="py-3.5 px-3" style="width: 175px;">নথি</th>
                    <th class="py-3.5 px-3" style="min-width: 200px;">গ্রাহক</th>
                    <th class="py-3.5 px-3" style="min-width: 180px;">পণ্য</th>
                    <th class="py-3.5 px-3 text-end" style="width: 120px;">মোট</th>
                    <th class="py-3.5 px-3 text-end" style="width: 115px;">পরিশোধিত</th>
                    <th class="py-3.5 px-3 text-end" style="width: 115px;">বাকি</th>
                    <th class="py-3.5 px-3 text-center" style="width: 130px;">অবস্থা</th>
                    <th class="pe-4 py-3.5 text-center" style="width: 140px;">কাজ</th>
                </tr>
            </thead>
                </tr>
            </thead>
            <tbody id="accountingTableBody">
                @include('admin.accounting.partials.table_rows', ['records' => $paginatedRecords])
            </tbody>
        </table>
    </div>

    {{-- Pagination Footer --}}
    @if ($paginatedRecords->hasPages())
        <div class="card-footer bg-white border-top py-3.5 px-4 d-flex align-items-center justify-content-between flex-wrap gap-2" id="tablePaginationFooter" style="border-top: 1px solid #e2e8f0;">
            <div class="small text-muted">
                দেখানো হচ্ছে <strong>{{ \App\Support\Bn::text($paginatedRecords->firstItem() ?? 0) }}</strong> থেকে <strong>{{ \App\Support\Bn::text($paginatedRecords->lastItem() ?? 0) }}</strong>, মোট {{ \App\Support\Bn::text($paginatedRecords->total()) }}টি
            </div>
            <div>
                {{ $paginatedRecords->links('pagination::bootstrap-5') }}
            </div>
        </div>
    @endif
</div>

{{-- 6. Universal Quick Payment Modal --}}
<div class="modal fade" id="universalQuickPayModal" tabindex="-1" aria-labelledby="universalQuickPayModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom py-3 bg-success text-white">
                <div class="d-flex align-items-center gap-2">
                    <span class="rounded-circle bg-white text-success d-inline-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                        <i class="fa-solid fa-hand-holding-dollar fs-6"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="universalQuickPayModalLabel">টাকা জমা নিন</h5>
                        <span id="quickPayDocSubtitle" class="d-none"></span>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>

            <form action="{{ route('admin.accounting.quick-pay-universal') }}" method="POST" id="universalQuickPayForm" onsubmit="handleQuickPaySubmit(event)">
                @csrf
                <input type="hidden" name="target_type" id="quickPayTargetType" value="invoice">
                <input type="hidden" name="target_id" id="quickPayTargetId" value="">

                <div class="modal-body p-4">
                    <div class="alert alert-light border rounded-3 p-3 mb-3 d-flex align-items-center justify-content-between">
                        <div>
                            <span class="small text-muted d-block">গ্রাহক:</span>
                            <strong class="text-dark" id="quickPayCustomerName">—</strong>
                        </div>
                        <div class="text-end">
                            <span class="small text-muted d-block">বাকি:</span>
                            <strong class="text-danger font-monospace fs-5" id="quickPayDueText">৳0.00</strong>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">টাকা (৳) *</label>
                        <div class="input-group">
                            <span class="input-group-text bg-success text-white fw-bold">৳</span>
                            <input type="number" step="0.01" name="amount" id="quickPayAmountInput" class="form-control fw-bold text-success fs-5 rounded-end-3" placeholder="0.00" min="0.01" required>
                        </div>
                    </div>

                    <div class="row g-2.5 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">তারিখ *</label>
                            <input type="date" name="payment_date" class="form-control rounded-3" value="{{ date('Y-m-d') }}" required style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold text-dark">মাধ্যম *</label>
                            <select name="payment_method" class="form-select rounded-3" required style="border: 1px solid #cbd5e1;">
                                <option value="Cash">নগদ টাকা</option>
                                <option value="bKash">bKash</option>
                                <option value="Nagad">নগদ</option>
                                <option value="Bank Transfer">ব্যাংক ট্রান্সফার</option>
                                <option value="Cheque">চেক</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-muted">সূত্র নম্বর</label>
                        <input type="text" name="transaction_ref" class="form-control rounded-3" placeholder="সূত্র নম্বর বা TrxID" style="border: 1px solid #cbd5e1;">
                    </div>

                    <div class="mb-1">
                        <label class="form-label small fw-semibold text-muted">নোট</label>
                        <input type="text" name="note" class="form-control rounded-3" placeholder="পরিশোধের নোট" style="border: 1px solid #cbd5e1;">
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5 px-4 d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-success rounded-pill px-5 fw-bold shadow-sm" id="quickPaySubmitBtn">
                        নিশ্চিত করুন
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- 7. Record Income Modal --}}
@include('admin.accounting.partials.quick-quotation')

<div class="modal fade" id="newIncomeModal" tabindex="-1" aria-labelledby="newIncomeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom py-3 bg-success text-white">
                <div class="d-flex align-items-center gap-2.5">
                    <span class="rounded-circle bg-white text-success d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="fa-solid fa-circle-plus fs-6"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="newIncomeModalLabel">আয় লিখুন</h5>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>

            <form action="{{ route('admin.accounting.entries.store') }}" method="POST" id="incomeEntryForm">
                @csrf
                <input type="hidden" name="type" value="income">

                <div class="modal-body p-4">
                    <div class="mb-3.5">
                        <label class="form-label small fw-bold text-dark mb-1.5 d-flex align-items-center gap-1.5">
                            <i class="fa-solid fa-tags text-success"></i>
                            <span>বিভাগ *</span>
                        </label>
                        <div class="d-flex flex-wrap gap-1.5 mb-2" id="quickIncomeCategoryChips">
                            <button type="button" class="category-chip" onclick="selectIncCat('বই বিক্রয়', this)">বই বিক্রি</button>
                            <button type="button" class="category-chip" onclick="selectIncCat('পাইকারি বিক্রয়', this)">পাইকারি</button>
                            <button type="button" class="category-chip" onclick="selectIncCat('ই-বুক ও ডিজিটাল', this)">E-Book & Digital</button>
                            <button type="button" class="category-chip" onclick="selectIncCat('প্রকাশনা সার্ভিস', this)">প্রকাশনা সেবা</button>
                            <button type="button" class="category-chip" onclick="selectIncCat('বিজ্ঞাপন ও স্পন্সর', this)">বিজ্ঞাপন ও স্পনসর</button>
                            <button type="button" class="category-chip" onclick="selectIncCat('বিবিধ আয়', this)">বিবিধ</button>
                        </div>
                        <select name="category" id="incCategorySelect" class="form-select rounded-3" required style="border: 1px solid #cbd5e1;">
                            <option value="">বিভাগ বাছুন</option>
                            @foreach($categories['income'] as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">তারিখ *</label>
                            <input type="date" name="entry_date" class="form-control rounded-3" value="{{ date('Y-m-d') }}" required style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">গ্রাহক</label>
                            <input type="text" name="party_name" class="form-control rounded-3" placeholder="গ্রাহক বা যিনি দিয়েছেন" style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">বিবরণ *</label>
                            <input type="text" name="title" class="form-control rounded-3" placeholder="আয়ের ছোট বিবরণ" required style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">টাকা (৳) *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-success text-white fw-bold">৳</span>
                                <input type="number" step="0.01" name="amount" class="form-control rounded-end-3 fw-bold text-success fs-5" placeholder="0.00" min="0.01" required style="border: 1px solid #cbd5e1;">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">মাধ্যম *</label>
                            <select name="payment_method" class="form-select rounded-3" required style="border: 1px solid #cbd5e1;">
                                <option value="Cash">নগদ টাকা</option>
                                <option value="bKash">bKash</option>
                                <option value="Nagad">নগদ</option>
                                <option value="Bank Transfer">ব্যাংক ট্রান্সফার</option>
                                <option value="Cheque">চেক</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">রসিদ</label>
                            <input type="text" name="voucher_no" class="form-control rounded-3" placeholder="রসিদ বা ভাউচার নম্বর" style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">নোট</label>
                            <input type="text" name="notes" class="form-control rounded-3" placeholder="বাড়তি নোট" style="border: 1px solid #cbd5e1;">
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5 px-4 d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-success rounded-pill px-5 fw-bold shadow-sm">
                        সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- 8. Record Expense Modal --}}
<div class="modal fade" id="newExpenseModal" tabindex="-1" aria-labelledby="newExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom py-3 bg-danger text-white">
                <div class="d-flex align-items-center gap-2.5">
                    <span class="rounded-circle bg-white text-danger d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="fa-solid fa-cart-shopping fs-6"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="newExpenseModalLabel">খরচ</h5>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>

            <form action="{{ route('admin.accounting.entries.store') }}" method="POST" id="expenseEntryForm">
                @csrf
                <input type="hidden" name="type" value="expense">

                <div class="modal-body p-4">
                    <div class="mb-3.5">
                        <label class="form-label small fw-bold text-dark mb-1.5 d-flex align-items-center gap-1.5">
                            <i class="fa-solid fa-tags text-danger"></i>
                            <span>বিভাগ *</span>
                        </label>
                        <div class="d-flex flex-wrap gap-1.5 mb-2" id="quickExpenseCategoryChips">
                            <button type="button" class="category-chip" onclick="selectExpCat('কাগজ ক্রয়', this)">কাগজ</button>
                            <button type="button" class="category-chip" onclick="selectExpCat('মুদ্রণ ও প্রেস', this)">ছাপা</button>
                            <button type="button" class="category-chip" onclick="selectExpCat('বাঁধাই ও লেমিনেশন', this)">বাঁধাই</button>
                            <button type="button" class="category-chip" onclick="selectExpCat('ডিজাইন ও প্রুফ', this)">নকশা</button>
                            <button type="button" class="category-chip" onclick="selectExpCat('অফিস ভাড়া ও ইউটিলিটি', this)">অফিস</button>
                            <button type="button" class="category-chip" onclick="selectExpCat('পরিবহন ও কুরিয়ার', this)">পরিবহন</button>
                        </div>
                        <select name="category" id="expCategorySelect" class="form-select rounded-3" required style="border: 1px solid #cbd5e1;">
                            <option value="">বিভাগ বাছুন</option>
                            @foreach($categories['expense'] as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">তারিখ *</label>
                            <input type="date" name="entry_date" class="form-control rounded-3" value="{{ date('Y-m-d') }}" required style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">বিক্রেতা প্রতিষ্ঠান</label>
                            <input type="text" name="party_name" class="form-control rounded-3" placeholder="সরবরাহকারী বা যিনি পেয়েছেন" style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark">বিবরণ *</label>
                            <input type="text" name="title" class="form-control rounded-3" placeholder="খরচের ছোট বিবরণ" required style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">টাকা (৳) *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-danger text-white fw-bold">৳</span>
                                <input type="number" step="0.01" name="amount" class="form-control rounded-end-3 fw-bold text-danger fs-5" placeholder="0.00" min="0.01" required style="border: 1px solid #cbd5e1;">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">মাধ্যম *</label>
                            <select name="payment_method" class="form-select rounded-3" required style="border: 1px solid #cbd5e1;">
                                <option value="Cash">নগদ টাকা</option>
                                <option value="bKash">bKash</option>
                                <option value="Nagad">নগদ</option>
                                <option value="Bank Transfer">ব্যাংক ট্রান্সফার</option>
                                <option value="Cheque">চেক</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">ভাউচার</label>
                            <input type="text" name="voucher_no" class="form-control rounded-3" placeholder="ভাউচার বা বিল নম্বর" style="border: 1px solid #cbd5e1;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted">নোট</label>
                            <input type="text" name="notes" class="form-control rounded-3" placeholder="বাড়তি নোট" style="border: 1px solid #cbd5e1;">
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2.5 px-4 d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-5 fw-bold shadow-sm">
                        সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('styles')
<style>
.pre-strip { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px; margin-bottom: 24px; padding: 14px 18px; border: 1px solid #93c5fd; border-left: 4px solid #2563eb; border-radius: 14px; background: #eff6ff; color: #0f172a; }
:where(.dark-mode body, body.dark-mode) .pre-strip { background: #172554; border-color: #1d4ed8; color: #f1f5f9; }
[data-keep-last] th, [data-keep-last] td { width: auto !important; min-width: 0 !important; padding-left: 9px !important; padding-right: 9px !important; }
[data-keep-last] tr > :first-child { padding-left: 18px !important; }
[data-keep-last] td .text-truncate { max-width: 190px !important; }
/* the buttons of a row stay in sight while the wide table is moved sideways */
[data-keep-last] tr > :last-child:not([colspan]) { position: sticky; right: 0; z-index: 1; background: #fff; box-shadow: -8px 0 10px -9px rgba(15, 23, 42, .35); }
[data-keep-last] thead tr > :last-child { background: #f8f9fa; }
:where(.dark-mode body, body.dark-mode) [data-keep-last] tr > :last-child:not([colspan]) { background: #1e293b; }
@media (max-width: 767.98px) { [data-keep-last] tr > :last-child:not([colspan]) { position: static; box-shadow: none; } }
</style>
@endpush

@push('scripts')
{{-- Chart.js CDN for Interactive Financial Visualizations --}}
<script src="{{ asset('vendor/chart.js-4.4.1/chart.umd.min.js') }}"></script>

<script>
// --- 1. Universal Quick Pay Modal Trigger & Form Submit ---
function openUniversalQuickPayModal(targetType, targetId, docNo, dueAmount, customerName) {
    document.getElementById('quickPayTargetType').value = targetType;
    document.getElementById('quickPayTargetId').value = targetId;
    const sub = document.getElementById('quickPayDocSubtitle');
    if (sub) sub.textContent = '#' + docNo;
    document.getElementById('quickPayCustomerName').textContent = customerName || 'Client';
    document.getElementById('quickPayDueText').textContent = '৳' + bnNum(Number(dueAmount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    
    const amountInput = document.getElementById('quickPayAmountInput');
    amountInput.value = dueAmount > 0 ? dueAmount.toFixed(2) : '';
    amountInput.max = dueAmount.toFixed(2);

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('universalQuickPayModal'));
    modal.show();
}

function handleQuickPaySubmit(event) {
    event.preventDefault();
    const form = event.target;
    const submitBtn = document.getElementById('quickPaySubmitBtn');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> জমা হচ্ছে…';

    const formData = new FormData(form);

    fetch(form.action, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fa-solid fa-check me-1"></i> জমা করুন';

        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('universalQuickPayModal'))?.hide();
            if (typeof window.showToast === 'function') {
                window.showToast(data.message, 'success');
            } else {
                (window.adminNotice || alert)(data.message);
            }
            triggerLiveSearch();
        } else {
            (window.adminNotice || alert)(data.message || 'টাকা জমা হয়নি। আবার চেষ্টা করুন।');
        }
    })
    .catch(err => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fa-solid fa-check me-1"></i> জমা করুন';
        console.error('Quick pay error:', err);
        (window.adminNotice || alert)('সংযোগ পাওয়া যায়নি। টাকা জমা হয়েছে কি না পাতাটি আবার খুলে দেখুন।');
    });
}

// --- 2. Live Instant Debounced Search ---
let searchDebounceTimer = null;
const liveSearchInput = document.getElementById('liveSearchInput');

if (liveSearchInput) {
    liveSearchInput.addEventListener('input', function() {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(triggerLiveSearch, 300);
    });
}

function clearSearchInput() {
    if (liveSearchInput) {
        liveSearchInput.value = '';
        triggerLiveSearch();
    }
}

let searchNo = 0;
function triggerLiveSearch() {
    const mine = ++searchNo;    // an older, slower answer must not replace a newer one
    const form = document.getElementById('accountingFilterForm');
    if (!form) return;

    const formData = new FormData(form);
    const params = new URLSearchParams(formData);
    const url = form.action + '?' + params.toString();

    window.history.replaceState({}, '', url);

    fetch(url, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success && mine === searchNo) {
            if (data.html) {
                const tbody = document.getElementById('accountingTableBody');
                if (tbody) tbody.innerHTML = data.html;
            }

            const footer = document.getElementById('tablePaginationFooter');
            if (footer) {
                const paginWrap = footer.querySelector('div:last-child');
                if (paginWrap) paginWrap.innerHTML = data.pagination || '';
            }

            if (data.stats) {
                updateKpiCards(data.stats);
            }
        }
    })
    .catch(err => {
        console.warn('Live search fallback to form submission:', err);
    });
}

function updateKpiCards(s) {
    if (!s) return;
    const fmt = (v) => '৳' + Number(v || 0).toLocaleString('bn-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fmtShort = (v) => '৳' + Math.round(Number(v || 0)).toLocaleString('bn-BD');

    const elTurn = document.getElementById('kpiTurnover');
    if (elTurn) elTurn.textContent = fmt(s.total_turnover);
    const elTurnInv = document.getElementById('kpiTurnoverInvoices');
    if (elTurnInv) elTurnInv.textContent = fmtShort(s.invoices_total);
    const elTurnOnl = document.getElementById('kpiTurnoverOnline');
    if (elTurnOnl) elTurnOnl.textContent = fmtShort(s.orders_total);

    const elColl = document.getElementById('kpiCollected');
    if (elColl) elColl.textContent = fmt(s.total_collected);
    const elCollTod = document.getElementById('kpiCollectedToday');
    if (elCollTod) elCollTod.textContent = fmtShort(s.today_income);
    const elCollMon = document.getElementById('kpiCollectedMonth');
    if (elCollMon) elCollMon.textContent = fmtShort(s.this_month_income);

    const elWait = document.getElementById('kpiWaiting');
    if (elWait) {
        elWait.textContent = fmtShort(s.bills_waiting);
        document.getElementById('kpiWaitingRow').classList.toggle('d-none', Math.abs(Number(s.bills_waiting || 0)) < 0.01);
    }

    const elDue = document.getElementById('kpiDue');
    if (elDue) elDue.textContent = fmt(s.total_due);
    const elDueInv = document.getElementById('kpiDueInvoice');
    if (elDueInv) elDueInv.textContent = fmtShort(s.invoices_due);
    const elDueSel = document.getElementById('kpiDueSeller');
    if (elDueSel) elDueSel.textContent = fmtShort(s.bills_due);

    const elExp = document.getElementById('kpiExpenses');
    if (elExp) elExp.textContent = fmt(s.total_expenses);
    const elExpTod = document.getElementById('kpiExpenseToday');
    if (elExpTod) elExpTod.textContent = fmtShort(s.today_expense);
    const elExpMon = document.getElementById('kpiExpenseMonth');
    if (elExpMon) elExpMon.textContent = fmtShort(s.this_month_expense);

    const elBal = document.getElementById('kpiBalance');
    if (elBal) {
        elBal.textContent = fmt(s.net_balance);
        elBal.className = 'fw-bold mb-0 mt-1.5 font-monospace ' + (s.net_balance >= 0 ? 'text-info' : 'text-danger');
        elBal.style.color = s.net_balance >= 0 ? '#0891b2 !important' : '';
    }
    const elBalMon = document.getElementById('kpiBalanceMonth');
    if (elBalMon) {
        elBalMon.textContent = fmtShort(s.this_month_net);
        elBalMon.className = s.this_month_net >= 0 ? 'text-success' : 'text-danger';
    }
    const elBalBdg = document.getElementById('kpiBalanceBadge');
    if (elBalBdg) {
        elBalBdg.textContent = s.net_balance >= 0 ? 'উদ্বৃত্ত' : 'ঘাটতি';
        elBalBdg.className = 'badge rounded-pill px-2 py-0.5 ' + (s.net_balance >= 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle');
    }
}

// --- 3. Category Chip Helpers ---
function selectIncCat(catName, btn) {
    const sel = document.getElementById('incCategorySelect');
    document.querySelectorAll('#quickIncomeCategoryChips .category-chip').forEach(b => b.classList.remove('active-cat'));
    if (btn) btn.classList.add('active-cat');
    if (sel) sel.value = catName;
}

function selectExpCat(catName, btn) {
    const sel = document.getElementById('expCategorySelect');
    document.querySelectorAll('#quickExpenseCategoryChips .category-chip').forEach(b => b.classList.remove('active-cat'));
    if (btn) btn.classList.add('active-cat');
    if (sel) sel.value = catName;
}

// --- 4. Chart Visualizations ---
document.addEventListener('DOMContentLoaded', function () {
    const trendCtx = document.getElementById('cashflowTrendChart');
    if (trendCtx) {
        const trendLabels = @json($trendMonths);
        const incomeData = @json($trendIncome);
        const expenseData = @json($trendExpense);

        const g = (ctx, rgb) => {
            const grad = ctx.createLinearGradient(0, 0, 0, trendCtx.clientHeight || 240);
            grad.addColorStop(0, `rgba(${rgb}, .32)`);
            grad.addColorStop(1, `rgba(${rgb}, 0)`);
            return grad;
        };
        const ctx2d = trendCtx.getContext('2d');
        const money = v => '৳' + Number(v).toLocaleString('bn-BD', { maximumFractionDigits: 0 });

        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: trendLabels,
                datasets: [
                    { label: 'আয়', data: incomeData, borderColor: '#059669', backgroundColor: g(ctx2d, '16,185,129'), fill: true, tension: .38, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 6, pointHoverBackgroundColor: '#059669', pointHoverBorderColor: '#fff', pointHoverBorderWidth: 2 },
                    { label: 'খরচ', data: expenseData, borderColor: '#e11d48', backgroundColor: g(ctx2d, '244,63,94'), fill: true, tension: .38, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 6, pointHoverBackgroundColor: '#e11d48', pointHoverBorderColor: '#fff', pointHoverBorderWidth: 2 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'top', align: 'end', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, font: { weight: 700 } } },
                    tooltip: { backgroundColor: '#0f172a', padding: 12, cornerRadius: 12, titleFont: { weight: 700 }, callbacks: { label: c => ` ${c.dataset.label}: ${money(c.parsed.y)}` } }
                },
                scales: {
                    y: { beginAtZero: true, border: { display: false }, grid: { color: 'rgba(148,163,184,.18)' }, ticks: { callback: v => money(v), maxTicksLimit: 5 } },
                    x: { grid: { display: false }, border: { display: false } }
                }
            }
        });
    }

    const donutCtx = document.getElementById('expenseDonutChart');
    if (donutCtx) {
        const breakdownData = @json($expenseBreakdown);
        if (breakdownData && breakdownData.length > 0) {
            new Chart(donutCtx, {
                type: 'doughnut',
                data: {
                    labels: breakdownData.map(i => i.category),
                    datasets: [{
                        data: breakdownData.map(i => parseFloat(i.total)),
                        backgroundColor: ['#f43f5e', '#3b82f6', '#10b981', '#f59e0b', '#8b5cf6', '#06b6d4', '#ec4899', '#64748b'],
                        borderWidth: 3,
                        borderColor: '#ffffff',
                        hoverOffset: 8,
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, font: { size: 11, weight: 600 } } }, tooltip: { backgroundColor: '#0f172a', padding: 10, cornerRadius: 10 } },
                    cutout: '72%'
                }
            });
        }
    }

    @if(request('calculator') || request('calc'))
        setTimeout(function () {
            if (typeof openPrintCostCalculator === 'function') {
                openPrintCostCalculator();
            }
        }, 150);
    @endif
});
</script>
@endpush
@endsection

@extends('layouts.admin')

@push('styles')
@include('admin.accounting._modern')
@endpush

@php
    $settings = $invoiceSettings ?? \App\Http\Controllers\Admin\IdeaAccountingController::getInvoiceSettings();
    $bizLogo = $settings['logo'] ?? '/images/logo.png';
    $logoSrc = \App\Support\SiteSetting::billLogoUrl($bizLogo);

    $currentType = request('type');
    $currentTypeLabel = match($currentType) {
        'invoice'   => 'Invoices / Bills',
        'challan'   => 'Delivery Challans',
        'quotation' => 'Quotations',
        'tender'    => 'Tender Documents',
        default     => 'All Documents'
    };
    $currentCount = match($currentType) {
        'invoice'   => $stats['total_bills'],
        'challan'   => $stats['total_challans'],
        'quotation' => $stats['total_quotations'],
        'tender'    => $stats['total_tenders'],
        default     => $stats['total_invoices']
    };

    $currentCategory = request('sales_category');
    $currentCategoryLabel = match($currentCategory) {
        'books'          => 'Books & Publications',
        'stationery'     => 'Stationery Materials',
        'printing_goods' => 'Printing & Press Works',
        'pvc_banner'     => 'পিভিসি ও ব্যানার (PVC & Banner)',
        'other'          => 'Other Goods & Services',
        default          => 'All Categories'
    };
    $currentCategoryCount = match($currentCategory) {
        'books'          => $stats['books_count'],
        'stationery'     => $stats['stationery_count'],
        'printing_goods' => $stats['printing_count'],
        'pvc_banner'     => ($stats['pvc_banner_count'] ?? 0),
        'other'          => $stats['other_count'],
        default          => $stats['total_invoices']
    };

    $collectionRate = ($stats['total_amount'] > 0) ? round(($stats['total_paid'] / $stats['total_amount']) * 100, 1) : 0;
@endphp

@section('title', 'ইনভয়েস ও ডকুমেন্ট')

@section('heading')
    <div class="d-flex align-items-center gap-2 flex-wrap">
        {{-- Filter Document Type Dropdown --}}
        <div class="dropdown">
            <button class="btn btn-white border shadow-2xs dropdown-toggle fw-bold text-dark rounded-pill px-3 py-1.5 fs-6 d-inline-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                
                <span>{{ $currentTypeLabel }}</span>
                <span class="badge bg-primary-subtle text-primary border rounded-pill fs-7 px-2.5 py-0.5">{{ \App\Support\Bn::text(number_format($currentCount)) }}</span>
            </button>
            <ul class="dropdown-menu shadow-lg rounded-4 border-0 p-2" style="min-width: 270px; z-index: 1060;">
                <li><h6 class="dropdown-header small text-uppercase fw-bold text-muted px-2 py-1">কাগজের ধরন বাছুন:</h6></li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ empty($currentType) ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'))) }}">
                        <span><i class="fa-solid fa-layer-group me-2 {{ empty($currentType) ? 'text-white' : 'text-primary' }}"></i>সব কাগজ</span>
                        <span class="badge {{ empty($currentType) ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ $stats['total_invoices'] }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentType === 'invoice' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'invoice'])) }}">
                        <span><i class="fa-solid fa-receipt me-2 {{ $currentType === 'invoice' ? 'text-white' : 'text-primary' }}"></i>বিল</span>
                        <span class="badge {{ $currentType === 'invoice' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ $stats['total_bills'] }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentType === 'challan' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'challan'])) }}">
                        <span><i class="fa-solid fa-truck me-2 {{ $currentType === 'challan' ? 'text-white' : 'text-success' }}"></i>ডেলিভারি চালান</span>
                        <span class="badge {{ $currentType === 'challan' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ $stats['total_challans'] }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentType === 'quotation' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'quotation'])) }}">
                        <span><i class="fa-solid fa-file-lines me-2 {{ $currentType === 'quotation' ? 'text-white' : 'text-warning' }}"></i>কোটেশন</span>
                        <span class="badge {{ $currentType === 'quotation' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ $stats['total_quotations'] }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentType === 'tender' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'tender'])) }}">
                        <span><i class="fa-solid fa-landmark me-2 {{ $currentType === 'tender' ? 'text-white' : 'text-purple' }}" style="color: #6f42c1;"></i>টেন্ডারের কাগজ</span>
                        <span class="badge {{ $currentType === 'tender' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ $stats['total_tenders'] }}</span>
                    </a>
                </li>
            </ul>
        </div>

        {{-- Sales Category Dropdown --}}
        <div class="dropdown">
            <button class="btn btn-white border shadow-2xs dropdown-toggle fw-bold text-dark rounded-pill px-3 py-1.5 fs-6 d-inline-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                
                <span>{{ $currentCategoryLabel }}</span>
                <span class="badge bg-light text-dark border rounded-pill fs-7 px-2 py-0.5">{{ \App\Support\Bn::text(number_format($currentCategoryCount)) }}</span>
            </button>
            <ul class="dropdown-menu shadow-lg rounded-4 border-0 p-2" style="min-width: 250px; z-index: 1060;">
                <li><h6 class="dropdown-header small text-uppercase fw-bold text-muted px-2 py-1">বিক্রির ধরন:</h6></li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ empty($currentCategory) ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('sales_category', 'page'))) }}">
                        <span><i class="fa-solid fa-layer-group me-2 {{ empty($currentCategory) ? 'text-white' : 'text-primary' }}"></i>সব বিভাগ</span>
                        <span class="badge {{ empty($currentCategory) ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ $stats['total_invoices'] }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentCategory === 'books' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('sales_category', 'page'), ['sales_category' => 'books'])) }}">
                        <span><i class="fa-solid fa-book me-2 {{ $currentCategory === 'books' ? 'text-white' : 'text-primary' }}"></i>বই ও প্রকাশনা</span>
                        <span class="badge {{ $currentCategory === 'books' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ \App\Support\Bn::text($stats['books_count']) }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentCategory === 'stationery' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('sales_category', 'page'), ['sales_category' => 'stationery'])) }}">
                        <span><i class="fa-solid fa-pen-ruler me-2 {{ $currentCategory === 'stationery' ? 'text-white' : 'text-info' }}"></i>স্টেশনারি উপকরণ</span>
                        <span class="badge {{ $currentCategory === 'stationery' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ \App\Support\Bn::text($stats['stationery_count']) }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentCategory === 'printing_goods' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('sales_category', 'page'), ['sales_category' => 'printing_goods'])) }}">
                        <span><i class="fa-solid fa-print me-2 {{ $currentCategory === 'printing_goods' ? 'text-white' : 'text-warning' }}"></i>ছাপা ও প্রেসের কাজ</span>
                        <span class="badge {{ $currentCategory === 'printing_goods' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ \App\Support\Bn::text($stats['printing_count']) }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentCategory === 'pvc_banner' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('sales_category', 'page'), ['sales_category' => 'pvc_banner'])) }}">
                        <span><i class="fa-solid fa-flag me-2 {{ $currentCategory === 'pvc_banner' ? 'text-white' : 'text-danger' }}"></i>পিভিসি ও ব্যানার</span>
                        <span class="badge {{ $currentCategory === 'pvc_banner' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ \App\Support\Bn::text($stats['pvc_banner_count'] ?? 0) }}</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold d-flex align-items-center justify-content-between {{ $currentCategory === 'other' ? 'active bg-primary text-white' : '' }}" href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('sales_category', 'page'), ['sales_category' => 'other'])) }}">
                        <span><i class="fa-solid fa-cart-plus me-2 {{ $currentCategory === 'other' ? 'text-white' : 'text-secondary' }}"></i>অন্যান্য পণ্য ও সেবা</span>
                        <span class="badge {{ $currentCategory === 'other' ? 'bg-white text-primary' : 'bg-light text-dark' }} rounded-pill">{{ \App\Support\Bn::text($stats['other_count']) }}</span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.accounting.index') }}">হিসাব</a></li>
    <li class="breadcrumb-item active" aria-current="page">বিল</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="dropdown">
            <button class="btn btn-primary btn-sm rounded-pill px-3.5 fw-semibold shadow-xs dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                নতুন কাগজ
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow rounded-3 border-0 p-2" style="min-width: 220px;">
                <li><h6 class="dropdown-header small text-uppercase fw-bold text-muted px-2 py-1">কাগজের ধরন:</h6></li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.accounting.invoices.create', ['type' => 'invoice', 'sales_category' => 'books']) }}">
                        <i class="fa-solid fa-receipt text-primary"></i> বিক্রির বিল
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.accounting.invoices.create', ['type' => 'challan', 'sales_category' => 'books']) }}">
                        <i class="fa-solid fa-truck text-success"></i> ডেলিভারি চালান
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.accounting.invoices.create', ['type' => 'quotation']) }}">
                        <i class="fa-solid fa-file-lines text-warning"></i> কোটেশন
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.accounting.invoices.create', ['type' => 'tender']) }}">
                        <i class="fa-solid fa-landmark" style="color: #6f42c1;"></i> টেন্ডার প্রস্তাব
                    </a>
                </li>
            </ul>
        </div>

        {{-- Export / Print Menu --}}
        <div class="dropdown">
            <button class="btn btn-outline-dark btn-sm rounded-pill px-3 fw-semibold shadow-xs dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa-solid fa-file-export me-1 text-primary"></i> নামান / প্রিন্ট
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow rounded-3 border-0 p-2" style="min-width: 210px;">
                <li><h6 class="dropdown-header small text-uppercase fw-bold text-muted px-2 py-1">তথ্য নামান:</h6></li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.accounting.invoices.export', array_merge(request()->all(), ['format' => 'csv'])) }}">
                        <i class="fa-solid fa-file-csv text-success fs-6"></i> এক্সেলের জন্য নামান (CSV)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.accounting.invoices.export', array_merge(request()->all(), ['format' => 'json'])) }}" target="_blank" rel="noopener">
                        <i class="fa-solid fa-code text-info fs-6"></i> তথ্য নামান (JSON)
                    </a>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <a class="dropdown-item rounded-2 py-2 fw-semibold d-flex align-items-center gap-2" href="#0" role="button" onclick="event.preventDefault(); window.print()">
                        <i class="fa-solid fa-print text-primary fs-6"></i> এই তালিকা প্রিন্ট
                    </a>
                </li>
            </ul>
        </div>

        <a href="{{ route('admin.accounting.customer-ledger.index') }}" class="btn btn-outline-info text-dark btn-sm rounded-pill px-3 fw-semibold shadow-xs" title="গ্রাহক খতিয়ান ও চলতি হিসাব">
            <i class="fa-solid fa-book-bookmark me-1 text-primary"></i> গ্রাহক খতিয়ান
        </a>
        <a href="{{ route('admin.accounting.tax-vat-deductions.index') }}" class="btn btn-outline-warning text-dark btn-sm rounded-pill px-3 fw-semibold shadow-xs" title="কর ও ভ্যাট কর্তনের খাতা (TDS ও VDS)">
            <i class="fa-solid fa-receipt me-1 text-warning"></i> TDS ও VDS খাতা
        </a>
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-semibold shadow-xs" data-bs-toggle="modal" data-bs-target="#invoiceSettingsModal" title="সাজ ও লেখার ধরন">
            <i class="fa-solid fa-palette me-1 text-primary"></i> সাজের সেটিংস
        </button>
        <a href="{{ route('subadmin.bills.index') }}" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold shadow-xs" title="বিক্রেতাদের সব বিল ও চালান দেখুন">
            <i class="fa-solid fa-store me-1"></i> বিক্রেতার বিল ও চালান
        </a>
        <a href="{{ route('admin.accounting.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold shadow-xs">
            <i class="fa-solid fa-scale-balanced me-1"></i> নগদান বই
        </a>
    </div>
@endsection

@section('content')

{{-- 1. Dedicated Document Folder Tabs --}}
<div class="mb-4">
    <div class="row row-cols-2 row-cols-md-3 row-cols-lg-5 g-2.5">
        {{-- Folder 1: Invoices / Bills --}}
        <div class="col">
            <a href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'invoice'])) }}" 
               class="card h-100 border text-decoration-none transition-all rounded-4 p-3 shadow-2xs position-relative overflow-hidden {{ $currentType === 'invoice' ? 'bg-primary-subtle border-primary shadow-sm ring-2 ring-primary' : 'bg-white hover-shadow-md border-light-subtle' }}"
               style="{{ $currentType === 'invoice' ? 'border-width: 2px !important; background: linear-gradient(135deg, rgba(13,110,253,0.06) 0%, #ffffff 100%);' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; background: rgba(13, 110, 253, 0.12); color: #0d6efd;">
                        <i class="fa-solid fa-receipt fs-5"></i>
                    </div>
                    <span class="badge {{ $currentType === 'invoice' ? 'bg-primary text-white' : 'bg-primary-subtle text-primary border border-primary-subtle' }} rounded-pill px-2.5 py-1 fw-bold fs-7 font-monospace">
                        {{ \App\Support\Bn::text(number_format($stats['total_bills'])) }}
                    </span>
                </div>
                <h6 class="fw-bold text-dark mb-0.5 d-flex align-items-center gap-1.5" style="font-size: 14.5px;">
                    <span>বিল</span>
                </h6>
                <p class="text-muted small mb-2" style="font-size: 12px;">বিক্রি ও বিলের মেমো</p>
                <div class="pt-1.5 border-top d-flex justify-content-between align-items-center">
                    <span class="text-muted" style="font-size: 12px;">মোট বিল:</span>
                    <span class="fw-bold text-primary font-monospace" style="font-size: 12px;">৳{{ \App\Support\Bn::text(number_format($stats['bills_amount'])) }}</span>
                </div>
                @if($currentType === 'invoice')
                    <div class="position-absolute bottom-0 start-0 w-100 bg-primary" style="height: 3.5px;"></div>
                @endif
            </a>
        </div>

        {{-- Folder 2: Delivery Challans --}}
        <div class="col">
            <a href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'challan'])) }}" 
               class="card h-100 border text-decoration-none transition-all rounded-4 p-3 shadow-2xs position-relative overflow-hidden {{ $currentType === 'challan' ? 'bg-info-subtle border-info shadow-sm' : 'bg-white hover-shadow-md border-light-subtle' }}"
               style="{{ $currentType === 'challan' ? 'border-width: 2px !important; background: linear-gradient(135deg, rgba(13,202,240,0.08) 0%, #ffffff 100%);' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; background: rgba(13, 202, 240, 0.15); color: #087990;">
                        <i class="fa-solid fa-truck-fast fs-5"></i>
                    </div>
                    <span class="badge {{ $currentType === 'challan' ? 'bg-info text-white' : 'bg-info-subtle text-info-emphasis border border-info-subtle' }} rounded-pill px-2.5 py-1 fw-bold fs-7 font-monospace">
                        {{ \App\Support\Bn::text(number_format($stats['total_challans'])) }}
                    </span>
                </div>
                <h6 class="fw-bold text-dark mb-0.5 d-flex align-items-center gap-1.5" style="font-size: 14.5px;">
                    <span>ডেলিভারি চালান</span>
                </h6>
                <p class="text-muted small mb-2" style="font-size: 12px;">পাঠানো পার্সেল</p>
                <div class="pt-1.5 border-top d-flex justify-content-between align-items-center">
                    <span class="text-muted" style="font-size: 12px;">বইয়ের চালান:</span>
                    <span class="fw-bold text-info-emphasis font-monospace" style="font-size: 12px;">{{ \App\Support\Bn::text($stats['challans_books_count']) }} টি</span>
                </div>
                @if($currentType === 'challan')
                    <div class="position-absolute bottom-0 start-0 w-100 bg-info" style="height: 3.5px;"></div>
                @endif
            </a>
        </div>

        {{-- Folder 3: Price Quotations --}}
        <div class="col">
            <a href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'quotation'])) }}" 
               class="card h-100 border text-decoration-none transition-all rounded-4 p-3 shadow-2xs position-relative overflow-hidden {{ $currentType === 'quotation' ? 'bg-warning-subtle border-warning shadow-sm' : 'bg-white hover-shadow-md border-light-subtle' }}"
               style="{{ $currentType === 'quotation' ? 'border-width: 2px !important; background: linear-gradient(135deg, rgba(255,193,7,0.12) 0%, #ffffff 100%);' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; background: rgba(255, 193, 7, 0.2); color: #997404;">
                        <i class="fa-solid fa-file-lines fs-5"></i>
                    </div>
                    <span class="badge {{ $currentType === 'quotation' ? 'bg-warning text-dark' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' }} rounded-pill px-2.5 py-1 fw-bold fs-7 font-monospace">
                        {{ \App\Support\Bn::text(number_format($stats['total_quotations'])) }}
                    </span>
                </div>
                <h6 class="fw-bold text-dark mb-0.5 d-flex align-items-center gap-1.5" style="font-size: 14.5px;">
                    <span>কোটেশন ও অফার</span>
                </h6>
                <p class="text-muted small mb-2" style="font-size: 12px;">দামের প্রস্তাব</p>
                <div class="pt-1.5 border-top d-flex justify-content-between align-items-center">
                    <span class="text-muted" style="font-size: 12px;">আনুমানিক দাম:</span>
                    <span class="fw-bold text-warning-emphasis font-monospace" style="font-size: 12px;">৳{{ \App\Support\Bn::text(number_format($stats['quotations_amount'])) }}</span>
                </div>
                @if($currentType === 'quotation')
                    <div class="position-absolute bottom-0 start-0 w-100 bg-warning" style="height: 3.5px;"></div>
                @endif
            </a>
        </div>

        {{-- Folder 4: Tender Documents --}}
        <div class="col">
            <a href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'), ['type' => 'tender'])) }}" 
               class="card h-100 border text-decoration-none transition-all rounded-4 p-3 shadow-2xs position-relative overflow-hidden {{ $currentType === 'tender' ? 'border-purple shadow-sm' : 'bg-white hover-shadow-md border-light-subtle' }}"
               style="{{ $currentType === 'tender' ? 'border-color: #9333ea !important; border-width: 2px !important; background: linear-gradient(135deg, rgba(147,51,234,0.08) 0%, #ffffff 100%);' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; background: rgba(147, 51, 234, 0.12); color: #7e22ce;">
                        <i class="fa-solid fa-landmark fs-5"></i>
                    </div>
                    <span class="badge {{ $currentType === 'tender' ? 'bg-purple text-white' : 'border' }} rounded-pill px-2.5 py-1 fw-bold fs-7 font-monospace" style="{{ $currentType === 'tender' ? 'background-color: #9333ea;' : 'background-color: #f3e8ff; color: #7e22ce; border-color: #d8b4fe;' }}">
                        {{ \App\Support\Bn::text(number_format($stats['total_tenders'])) }}
                    </span>
                </div>
                <h6 class="fw-bold text-dark mb-0.5 d-flex align-items-center gap-1.5" style="font-size: 14.5px;">
                    <span>টেন্ডার প্রস্তাব</span>
                </h6>
                <p class="text-muted small mb-2" style="font-size: 12px;">প্রতিষ্ঠানের টেন্ডার ও ফাইল</p>
                <div class="pt-1.5 border-top d-flex justify-content-between align-items-center">
                    <span class="text-muted" style="font-size: 12px;">টেন্ডারের মূল্য:</span>
                    <span class="fw-bold font-monospace" style="font-size: 12px; color: #7e22ce;">৳{{ \App\Support\Bn::text(number_format($stats['tenders_amount'])) }}</span>
                </div>
                @if($currentType === 'tender')
                    <div class="position-absolute bottom-0 start-0 w-100" style="height: 3.5px; background-color: #9333ea;"></div>
                @endif
            </a>
        </div>

        {{-- Folder 5: All Documents Archive --}}
        <div class="col">
            <a href="{{ route('admin.accounting.invoices.index', array_merge(request()->except('type', 'page'))) }}" 
               class="card h-100 border text-decoration-none transition-all rounded-4 p-3 shadow-2xs position-relative overflow-hidden {{ empty($currentType) ? 'bg-secondary-subtle border-secondary shadow-sm' : 'bg-white hover-shadow-md border-light-subtle' }}"
               style="{{ empty($currentType) ? 'border-width: 2px !important; background: linear-gradient(135deg, rgba(108,117,125,0.08) 0%, #ffffff 100%);' : '' }}">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; background: rgba(108, 117, 125, 0.15); color: #495057;">
                        <i class="fa-solid fa-folder-tree fs-5"></i>
                    </div>
                    <span class="badge {{ empty($currentType) ? 'bg-dark text-white' : 'bg-secondary-subtle text-dark border border-secondary-subtle' }} rounded-pill px-2.5 py-1 fw-bold fs-7 font-monospace">
                        {{ \App\Support\Bn::text(number_format($stats['total_invoices'])) }}
                    </span>
                </div>
                <h6 class="fw-bold text-dark mb-0.5 d-flex align-items-center gap-1.5" style="font-size: 14.5px;">
                    <span>সব কাগজ</span>
                </h6>
                <p class="text-muted small mb-2" style="font-size: 12px;">সব ফাইল</p>
                <div class="pt-1.5 border-top d-flex justify-content-between align-items-center">
                    <span class="text-muted" style="font-size: 12px;">বিভাগ:</span>
                    <span class="fw-bold text-dark" style="font-size: 12px;">৪ ভাগ</span>
                </div>
                @if(empty($currentType))
                    <div class="position-absolute bottom-0 start-0 w-100 bg-secondary" style="height: 3.5px;"></div>
                @endif
            </a>
        </div>
    </div>
</div>

{{-- 2. Financial Collection Visualizer & Summary Metrics --}}
<div class="card border-0 shadow-sm rounded-4 p-3 mb-4 bg-white">
    <div class="row g-3 align-items-center">
        <div class="col-lg-8">
            <div class="d-flex align-items-center justify-content-between mb-1.5">
                <span class="small fw-bold text-dark d-flex align-items-center gap-1.5">
                    <i class="fa-solid fa-chart-pie text-primary"></i>
                    <span>আদায়ের হার:</span>
                </span>
                <span class="badge bg-primary text-white font-monospace fs-7 px-2.5 py-1 rounded-pill">
                    {{ $collectionRate }}% আদায়
                </span>
            </div>
            <div class="progress rounded-pill overflow-hidden shadow-inner" style="height: 12px; background-color: #fee2e2;">
                <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" role="progressbar" 
                     style="width: {{ $collectionRate }}%;" 
                     aria-valuenow="{{ $collectionRate }}" aria-valuemin="0" aria-valuemax="100" 
                     title="Collected: {{ $collectionRate }}%"></div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-2 small text-muted">
                <div><i class="fa-solid fa-circle text-success me-1" style="font-size: 12px;"></i>আদায়: <strong class="text-success font-monospace">৳{{ \App\Support\Bn::text(number_format($stats['total_paid'], 2)) }}</strong></div>
                <div><i class="fa-solid fa-circle text-danger me-1" style="font-size: 12px;"></i>মোট বাকি: <strong class="text-danger font-monospace">৳{{ \App\Support\Bn::text(number_format($stats['total_due'], 2)) }}</strong></div>
                <div><i class="fa-solid fa-circle text-primary me-1" style="font-size: 12px;"></i>মোট বিক্রি: <strong class="text-dark font-monospace">৳{{ \App\Support\Bn::text(number_format($stats['total_amount'], 2)) }}</strong></div>
            </div>
        </div>
        <div class="col-lg-4 border-start-lg ps-lg-4">
            <div class="d-flex justify-content-between align-items-center p-2 rounded-3 bg-light">
                <span class="small text-muted fw-semibold">বই ও প্রকাশনা:</span>
                <span class="badge bg-white text-primary border rounded-pill font-monospace fw-bold">{{ \App\Support\Bn::text(number_format($stats['books_count'])) }} টি পণ্য</span>
            </div>
            <div class="d-flex justify-content-between align-items-center p-2 rounded-3 bg-light mt-1.5">
                <span class="small text-muted fw-semibold">স্টেশনারি ও ছাপা:</span>
                <span class="badge bg-white text-info-emphasis border rounded-pill font-monospace fw-bold">{{ \App\Support\Bn::text(number_format($stats['stationery_count'] + $stats['printing_count'])) }} টি পণ্য</span>
            </div>
        </div>
    </div>
</div>

{{-- 3. Filter & Search Toolbar --}}
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3">
        <form action="{{ route('admin.accounting.invoices.index') }}" method="GET" class="row g-2 align-items-center" id="invoiceFilterForm">
            @if($type)
                <input type="hidden" name="type" value="{{ $type }}">
            @endif

            <div class="col-md-4">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    <input type="text" name="search" id="liveSearchInput" class="form-control border-start-0 ps-1" placeholder="নম্বর, গ্রাহক, প্রতিষ্ঠান বা বিষয়" value="{{ $search }}">
                </div>
            </div>
            
            <div class="col-md-3">
                <select name="sales_category" class="form-select" onchange="this.form.submit()">
                    <option value="">সব বিভাগ</option>
                    <option value="books" @selected($salesCategory === 'books')>বই ও প্রকাশনা</option>
                    <option value="stationery" @selected($salesCategory === 'stationery')>স্টেশনারি উপকরণ</option>
                    <option value="printing_goods" @selected($salesCategory === 'printing_goods')>ছাপা ও প্রেসের কাজ</option>
                    <option value="pvc_banner" @selected($salesCategory === 'pvc_banner')>পিভিসি ও ব্যানার ছাপা</option>
                    <option value="other" @selected($salesCategory === 'other')>অন্যান্য পণ্য ও সেবা</option>
                </select>
            </div>

            @if(in_array($currentType, ['invoice', 'challan', null, '']))
                <div class="col-md-2">
                    <select name="payment_status" class="form-select" onchange="this.form.submit()">
                        <option value="">পরিশোধের অবস্থা (সব)</option>
                        <option value="paid" @selected($status === 'paid')>পরিশোধিত</option>
                        <option value="partial" @selected($status === 'partial')>আংশিক</option>
                        <option value="unpaid" @selected($status === 'unpaid')>বাকি</option>
                    </select>
                </div>
            @endif

            <div class="col-md-2">
                <input type="date" name="date_from" class="form-control" value="{{ $dateFrom }}" title="কবে থেকে">
            </div>

            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary w-100 fw-semibold" title="বাছাই করুন"><i class="fa-solid fa-filter"></i></button>
                @if(request()->hasAny(['search', 'sales_category', 'payment_status', 'date_from', 'date_to']))
                    <a href="{{ route('admin.accounting.invoices.index', $type ? ['type' => $type] : []) }}" class="btn btn-light border" title="মুছে দিন"><i class="fa-solid fa-rotate-left"></i></a>
                @endif
            </div>
        </form>
    </div>
</div>

{{-- 4. Documents Data Table --}}
<div class="adm-card shadow-sm rounded-4 overflow-hidden mb-4 bg-white position-relative">
    <div class="card-header bg-white border-bottom py-3 px-3.5 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            @if($currentType === 'invoice')
                <i class="fa-solid fa-receipt text-primary fs-5"></i>
                <h5 class="fw-bold mb-0 text-dark">বিল ও ক্যাশ মেমো</h5>
            @elseif($currentType === 'challan')
                <i class="fa-solid fa-truck-fast text-info fs-5"></i>
                <h5 class="fw-bold mb-0 text-dark">ডেলিভারি চালান</h5>
            @elseif($currentType === 'quotation')
                <i class="fa-solid fa-file-lines text-warning fs-5"></i>
                <h5 class="fw-bold mb-0 text-dark">কোটেশন ও দামের প্রস্তাব</h5>
            @elseif($currentType === 'tender')
                <i class="fa-solid fa-landmark text-purple fs-5" style="color: #7e22ce;"></i>
                <h5 class="fw-bold mb-0 text-dark">টেন্ডার প্রস্তাব ও দরের তালিকা</h5>
            @else
                <i class="fa-solid fa-folder-tree text-secondary fs-5"></i>
                <h5 class="fw-bold mb-0 text-dark">সব কাগজ ও ফাইল</h5>
            @endif
            <span class="badge bg-light text-muted border rounded-pill font-monospace">{{ \App\Support\Bn::text($invoices->total()) }} ফাইল</span>
        </div>

        <div class="d-flex align-items-center gap-2">
            @if($currentType === 'quotation')
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'quotation']) }}" class="btn btn-warning btn-sm rounded-pill px-3 fw-semibold shadow-xs">
                    নতুন কোটেশন
                </a>
            @elseif($currentType === 'tender')
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'tender']) }}" class="btn btn-sm rounded-pill px-3 fw-semibold text-white shadow-xs" style="background-color: #9333ea;">
                    নতুন টেন্ডার প্রস্তাব
                </a>
            @elseif($currentType === 'challan')
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'challan']) }}" class="btn btn-info btn-sm rounded-pill px-3 fw-semibold text-white shadow-xs">
                    নতুন চালান
                </a>
            @else
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'invoice']) }}" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold shadow-xs">
                    নতুন বিল
                </a>
            @endif
        </div>
    </div>

    @if ($invoices->isEmpty())
        <div class="empty-state py-5 text-center">
            <div class="mb-3">
                <i class="fa-solid fa-folder-open fs-1 text-muted opacity-50"></i>
            </div>
            <h5 class="fw-bold text-muted">কোনো কাগজ পাওয়া যায়নি</h5>
            <p class="text-muted small">উপরের বাটনে চাপ দিয়ে নতুন কাগজ বানান।</p>
            @if($currentType === 'quotation')
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'quotation']) }}" class="btn btn-warning btn-sm rounded-pill px-3.5 fw-semibold mt-2">
                    নতুন কোটেশন
                </a>
            @elseif($currentType === 'tender')
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'tender']) }}" class="btn btn-sm rounded-pill px-3.5 fw-semibold text-white mt-2" style="background-color: #9333ea;">
                    নতুন টেন্ডার প্রস্তাব
                </a>
            @elseif($currentType === 'challan')
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'challan']) }}" class="btn btn-info btn-sm rounded-pill px-3.5 fw-semibold text-white mt-2">
                    নতুন চালান
                </a>
            @else
                <a href="{{ route('admin.accounting.invoices.create', ['type' => 'invoice']) }}" class="btn btn-primary btn-sm rounded-pill px-3.5 fw-semibold mt-2">
                    নতুন বিল
                </a>
            @endif
        </div>
    @else
        <div class="table-responsive">
            <table class="table adm-table align-middle mb-0 doc-main-table" style="min-width: 1100px;">
                <thead>
                    <tr>
                        <th class="ps-3 py-3" style="width: 40px;">
                            <input type="checkbox" class="form-check-input select-all-docs" id="selectAllDocsCheckbox" title="সব কাগজ বাছুন">
                        </th>
                        <th class="py-3" style="width: 170px;">কাগজ নম্বর</th>
                        <th class="py-3" style="width: 115px;">ধরন</th>
                        <th class="py-3" style="width: 115px;">তারিখ</th>
                        <th class="py-3" style="min-width: 220px;">গ্রাহক ও খতিয়ান</th>
                        <th class="py-3" style="width: 90px;">পণ্য</th>
                        <th class="py-3 text-end" style="width: 120px;">সর্বমোট</th>
                        <th class="py-3 text-end" style="width: 115px;">পরিশোধিত</th>
                        <th class="py-3 text-end" style="width: 115px;">বাকি</th>
                        <th class="py-3 text-center" style="width: 125px;">অবস্থা</th>
                        <th class="text-center pe-3 py-3" style="width: 170px;">কাজ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoices as $inv)
                        @php
                            $isExpired = $inv->valid_until && $inv->valid_until->isPast() && !$inv->valid_until->isToday();
                            $hasDue = (float)$inv->due_amount > 0;
                            $waMessage = urlencode("Idea Publication: Dear {$inv->customer_name}, your invoice #{$inv->invoice_no} (Total: ৳" . number_format($inv->grand_total, 2) . ", Due: ৳" . number_format($inv->due_amount, 2) . ") is ready. View: " . $inv->public_url);
                        @endphp
                        <tr class="{{ $inv->is_overdue ? 'table-danger-subtle' : ($isExpired ? 'table-warning-subtle' : '') }} doc-row" id="docRow-{{ $inv->id }}">
                            <td class="ps-3">
                                <input type="checkbox" class="form-check-input doc-checkbox" value="{{ $inv->id }}" data-invoice-no="{{ $inv->invoice_no }}">
                            </td>
                            <td class="fw-bold text-primary font-monospace">
                                <a href="{{ route('admin.accounting.invoices.show', $inv->id) }}" class="text-decoration-none text-primary fw-bold">
                                    {{ $inv->invoice_no }}
                                </a>
                                @if($inv->reference_no)
                                    <div class="text-muted small fw-normal" style="font-size: 12px;">সূত্র: {{ $inv->reference_no }}</div>
                                @endif
                                <div class="mt-1">
                                    <span class="badge border {{ $inv->category_badge['bg'] }} px-2 py-0.5 fw-semibold" style="font-size: 12px;">
                                        {{ $inv->category_badge['label'] }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                @if($inv->type === 'tender')
                                    <span class="badge border px-2.5 py-1 rounded-pill" style="background-color: #f3e8ff; color: #7e22ce; border-color: #d8b4fe;">
                                        <i class="fa-solid fa-landmark me-1"></i>টেন্ডার
                                    </span>
                                @elseif($inv->type === 'quotation')
                                    <span class="badge border px-2.5 py-1 rounded-pill" style="background-color: #fef3c7; color: #b45309; border-color: #fcd34d;">
                                        <i class="fa-solid fa-file-lines me-1"></i>কোটেশন
                                    </span>
                                @elseif($inv->type === 'challan')
                                    <span class="badge bg-info-subtle text-dark border border-info-subtle px-2.5 py-1 rounded-pill">
                                        <i class="fa-solid fa-truck me-1"></i>চালান
                                    </span>
                                @else
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill">
                                        <i class="fa-solid fa-receipt me-1"></i>বিল / মেমো
                                    </span>
                                @endif
                            </td>
                            <td class="text-muted small">
                                <div class="fw-medium text-dark">{{ \App\Support\Bn::text($inv->invoice_date ? $inv->invoice_date->format('d M, Y') : '—') }}</div>
                                @if($inv->valid_until)
                                    <div class="text-danger" style="font-size: 12px;">মেয়াদ: {{ \App\Support\Bn::text($inv->valid_until->format('d M, Y')) }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex align-items-start justify-content-between">
                                    <div>
                                        @if($inv->customer_org)
                                            <div class="fw-bold text-primary">
                                                <i class="fa-solid fa-building me-1 text-primary opacity-75" style="font-size: 12px;"></i>{{ $inv->customer_org }}
                                            </div>
                                            <div class="text-dark small">
                                                <i class="fa-solid fa-user me-1 text-muted" style="font-size: 12px;"></i>{{ $inv->customer_name }}
                                            </div>
                                        @else
                                            <div class="fw-bold text-dark">
                                                <i class="fa-solid fa-user me-1 text-primary opacity-75" style="font-size: 12px;"></i>{{ $inv->customer_name }}
                                            </div>
                                        @endif

                                        @if($inv->customer_phone)
                                            <div class="text-muted small font-monospace" style="font-size: 12px;"><i class="fa-solid fa-phone me-1 text-success"></i>{{ $inv->customer_phone }}</div>
                                        @endif

                                        @if($inv->subject)
                                            <div class="text-primary-emphasis fw-medium mt-1 d-flex align-items-center gap-1.5" style="font-size: 12px; max-width: 250px;" title="{{ $inv->subject }}">
                                                <i class="fa-solid fa-heading text-primary opacity-75" style="font-size: 12px;"></i>
                                                <span class="text-truncate">{{ $inv->subject }}</span>
                                            </div>
                                        @endif
                                    </div>
                                    <a href="{{ route('admin.accounting.customer-ledger.index', ['customer_name' => $inv->customer_name, 'customer_phone' => $inv->customer_phone]) }}" class="badge bg-light text-primary border text-decoration-none px-2 py-1 ms-1 shadow-2xs" title="গ্রাহকের খতিয়ান">
                                        <i class="fa-solid fa-book-bookmark me-0.5"></i>খতিয়ান
                                    </a>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">{{ \App\Support\Bn::text(count($inv->items ?? [])) }} টি পণ্য</span>
                            </td>
                            <td class="fw-bold text-dark font-monospace text-end" id="grandTotal-{{ $inv->id }}">৳{{ \App\Support\Bn::text(number_format($inv->grand_total, 2)) }}</td>
                            <td class="fw-bold text-success font-monospace text-end" id="paidAmount-{{ $inv->id }}">
                                @if(in_array($inv->type, ['invoice', 'challan']))
                                    ৳{{ \App\Support\Bn::text(number_format($inv->paid_amount, 2)) }}
                                    @if($inv->payments->count() > 1)
                                        <div class="text-muted" style="font-size: 12px;">({{ \App\Support\Bn::text($inv->payments->count()) }} টি পরিশোধ)</div>
                                    @endif
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td class="fw-bold font-monospace text-end {{ $hasDue ? 'text-danger' : 'text-muted' }}" id="dueAmount-{{ $inv->id }}">
                                @if(in_array($inv->type, ['invoice', 'challan']))
                                    ৳{{ \App\Support\Bn::text(number_format($inv->due_amount, 2)) }}
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td class="text-center" id="statusBadge-{{ $inv->id }}">
                                @if(in_array($inv->type, ['quotation', 'tender']))
                                    @if($isExpired)
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill">মেয়াদ শেষ</span>
                                    @else
                                        <span class="badge bg-light text-dark border px-2 py-1 rounded-pill">প্রস্তাবিত</span>
                                    @endif
                                @elseif($inv->payment_status === 'paid')
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill">
                                        <i class="fa-solid fa-circle-check me-1"></i>পরিশোধিত
                                    </span>
                                @elseif($inv->payment_status === 'partial')
                                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle px-2.5 py-1 rounded-pill">
                                        আংশিক
                                    </span>
                                    @if($inv->due_date)
                                        <div class="small mt-1 {{ $inv->is_overdue ? 'text-danger fw-bold' : 'text-muted' }}" style="font-size: 12px;">
                                            {{ \App\Support\Bn::text($inv->due_date->format('d M')) }}
                                            @if($inv->is_overdue)<span class="badge bg-danger text-white px-1 py-0 ms-0.5">সময় পেরিয়েছে</span>@endif
                                        </div>
                                    @endif
                                @else
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1 rounded-pill">
                                        বাকি
                                    </span>
                                    @if($inv->due_date)
                                        <div class="small mt-1 {{ $inv->is_overdue ? 'text-danger fw-bold' : 'text-muted' }}" style="font-size: 12px;">
                                            {{ \App\Support\Bn::text($inv->due_date->format('d M')) }}
                                            @if($inv->is_overdue)<span class="badge bg-danger text-white px-1 py-0 ms-0.5">সময় পেরিয়েছে</span>@endif
                                        </div>
                                    @endif
                                @endif
                            </td>
                            <td class="text-center pe-3">
                                <div class="btn-group btn-group-sm shadow-2xs">
                                    {{-- 1. Quick Pay Button (if due > 0) --}}
                                    @if(in_array($inv->type, ['invoice', 'challan']) && $hasDue)
                                        <button type="button" class="btn btn-outline-success" 
                                                onclick="openQuickPaymentModal({{ $inv->id }}, '{{ $inv->invoice_no }}', {{ $inv->due_amount }}, '{{ $inv->customer_name }}')" 
                                                title="টাকা জমা লিখুন">
                                            <i class="fa-solid fa-hand-holding-dollar"></i>
                                        </button>
                                    @endif

                                    {{-- 2. View --}}
                                    <a href="{{ route('admin.accounting.invoices.show', $inv->id) }}" class="btn btn-outline-primary" title="দেখুন ও প্রিন্ট">
                                        <i class="fa-solid fa-eye"></i>
                                    </a>

                                    {{-- 3. More Actions Dropdown --}}
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"></button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-lg rounded-3 border-0 p-2" style="min-width: 220px; font-size: 13px;">
                                            <li><h6 class="dropdown-header small text-uppercase fw-bold text-muted px-2 py-1">দ্রুত কাজ:</h6></li>
                                            
                                            {{-- Copy Link --}}
                                            <li>
                                                <a class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2" href="#0" role="button" onclick="event.preventDefault(); copyInvoiceLink('{{ $inv->public_url }}', '{{ $inv->invoice_no }}')">
                                                    <i class="fa-solid fa-link text-primary"></i> গ্রাহকের লিংক কপি
                                                </a>
                                            </li>

                                            {{-- WhatsApp Share --}}
                                            @if($inv->customer_phone)
                                                <li>
                                                    <a class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2" href="https://wa.me/{{ preg_replace('/[^\d]/', '', $inv->customer_phone) }}?text={{ $waMessage }}" target="_blank" rel="noopener">
                                                        <i class="fa-brands fa-whatsapp text-success"></i> হোয়াটসঅ্যাপ বার্তা
                                                    </a>
                                                </li>
                                                {{-- Quick SMS --}}
                                                <li>
                                                    <a class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2" href="#0" role="button" onclick="event.preventDefault(); openQuickSmsModal({{ $inv->id }}, '{{ $inv->invoice_no }}', '{{ $inv->customer_phone }}', '{{ $inv->customer_name }}', {{ $inv->grand_total }}, {{ $inv->due_amount }}, '{{ $inv->public_url }}')">
                                                        <i class="fa-solid fa-comment-sms text-info"></i> ইংরেজি এসএমএস পাঠান
                                                    </a>
                                                </li>
                                            @endif

                                            <li><hr class="dropdown-divider my-1"></li>

                                            {{-- Convert option for quotation/tender --}}
                                            @if(in_array($inv->type, ['quotation', 'tender']))
                                                <li>
                                                    <form action="{{ route('admin.accounting.invoices.convert', $inv->id) }}" method="POST">
                                                        @csrf
                                                        <input type="hidden" name="target_type" value="invoice">
                                                        <button type="submit" class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2 text-primary">
                                                            <i class="fa-solid fa-receipt"></i> চূড়ান্ত বিল বানান
                                                        </button>
                                                    </form>
                                                </li>
                                                <li>
                                                    <form action="{{ route('admin.accounting.invoices.convert', $inv->id) }}" method="POST">
                                                        @csrf
                                                        <input type="hidden" name="target_type" value="challan">
                                                        <button type="submit" class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2 text-info">
                                                            <i class="fa-solid fa-truck"></i> চালান বানান
                                                        </button>
                                                    </form>
                                                </li>
                                            @endif

                                            <li><a class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2 text-dark" target="_blank" rel="noopener" href="{{ route('admin.accounting.paper', ['source' => 'invoice', 'id' => $inv->id]) }}">কপি ছাপুন (মূল ও ডুপ্লিকেট)</a></li>

                                            {{-- Duplicate / Clone --}}
                                            <li>
                                                <form action="{{ route('admin.accounting.invoices.duplicate', $inv->id) }}" method="POST" data-confirm="নতুন নম্বরে আরেকটি বিক্রি তৈরি হবে এবং হিসাবে যোগ হবে। শুধু বাড়তি কপি লাগলে “কপি ছাপুন” ব্যবহার করুন।" data-confirm-title="নতুন বিল বানাবেন?">
                                                    @csrf
                                                    <button type="submit" class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2 text-dark">
                                                        <i class="fa-solid fa-clone text-secondary"></i> এটি দেখে নতুন বিল
                                                    </button>
                                                </form>
                                            </li>

                                            {{-- Edit --}}
                                            <li>
                                                <a class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2 text-dark" href="{{ route('admin.accounting.invoices.edit', $inv->id) }}">
                                                    কাগজ সম্পাদনা
                                                </a>
                                            </li>

                                            <li><hr class="dropdown-divider my-1"></li>

                                            {{-- Delete --}}
                                            <li>
                                                <form action="{{ route('admin.accounting.invoices.destroy', $inv->id) }}" method="POST" data-confirm="Are you sure you want to delete invoice #{{ $inv->invoice_no }}?" data-confirm-title="বিল মুছুন">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item rounded-2 py-1.5 fw-semibold d-flex align-items-center gap-2 text-danger">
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
                </tbody>
            </table>
        </div>

        @if($invoices->hasPages())
            <div class="p-3 border-top d-flex justify-content-end bg-white">
                {{ $invoices->links() }}
            </div>
        @endif
    @endif
</div>

{{-- 5. Floating Bulk Action Dock --}}
<div id="bulkActionDock" class="position-fixed bottom-0 start-50 translate-middle-x mb-4 p-2 bg-dark bg-opacity-95 text-white rounded-pill shadow-lg border border-secondary d-none z-3" style="min-width: 320px; max-width: 90vw; backdrop-filter: blur(8px);">
    <div class="d-flex align-items-center justify-content-between gap-3 px-3 py-1">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary text-white rounded-pill font-monospace" id="selectedDocsCount">0</span>
            <span class="small fw-semibold">বাছাই করা</span>
        </div>
        <div class="d-flex align-items-center gap-1.5">
            <button type="button" class="btn btn-sm btn-success rounded-pill px-2.5 py-1" onclick="executeBulkAction('mark_paid')" title="বাছাইগুলো পরিশোধিত করুন">
                <i class="fa-solid fa-circle-check me-1"></i> পরিশোধিত
            </button>
            <button type="button" class="btn btn-sm btn-warning text-dark rounded-pill px-2.5 py-1" onclick="executeBulkAction('mark_unpaid')" title="বাছাইগুলো বাকি হিসেবে চিহ্নিত করুন">
                <i class="fa-solid fa-clock me-1"></i> বাকি
            </button>
            <button type="button" class="btn btn-sm btn-info text-white rounded-pill px-2.5 py-1" onclick="executeBulkAction('convert_to_invoice')" title="সবগুলোর বিল বানান">
                <i class="fa-solid fa-receipt me-1"></i> বিলে নিন
            </button>
            <button type="button" class="btn btn-sm btn-danger rounded-pill px-2.5 py-1" onclick="confirmBulkDelete()" title="বাছাই করাগুলো মুছুন">
                <i class="fa-solid fa-trash-can"></i>
            </button>
            <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-2 py-1 ms-1" onclick="deselectAllDocs()" title="বাছাই তুলে নিন">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>
</div>

{{-- 6. Quick Payment AJAX Modal --}}
<div class="modal fade" id="quickPaymentModal" tabindex="-1" aria-labelledby="quickPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fw-bold" id="quickPaymentModalLabel">
                    দ্রুত জমার রসিদ
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="quickPaymentForm" onsubmit="submitQuickPayment(event)">
                @csrf
                <input type="hidden" id="quickPayInvoiceId" value="">

                <div class="modal-body p-3.5">
                    <div class="p-2.5 bg-light rounded-3 mb-3 d-flex align-items-center justify-content-between">
                        <div>
                            <span class="small text-muted d-block" style="font-size: 12px;">বিল / গ্রাহক</span>
                            <strong class="text-dark" id="quickPayCustomerName">—</strong>
                            <div class="small text-primary font-monospace" id="quickPayInvoiceNo">—</div>
                        </div>
                        <div class="text-end">
                            <span class="small text-muted d-block" style="font-size: 12px;">বাকি আছে</span>
                            <strong class="text-danger font-monospace fs-5" id="quickPayDueDisplay">৳0.00</strong>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark mb-1">পরিশোধের টাকা (৳) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light fw-bold">৳</span>
                            <input type="number" step="0.01" class="form-control font-monospace fw-bold fs-5 text-success" id="quickPayAmountInput" required min="0.01">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-dark mb-1">পরিশোধের তারিখ</label>
                            <input type="date" class="form-control form-control-sm" id="quickPayDateInput" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-dark mb-1">পরিশোধের মাধ্যম</label>
                            <select class="form-select form-select-sm" id="quickPayMethodInput" required>
                                <option value="cash">নগদ টাকা</option>
                                <option value="bkash">bKash</option>
                                <option value="nagad">নগদ</option>
                                <option value="rocket">রকেট</option>
                                <option value="bank">ব্যাংক ট্রান্সফার</option>
                                <option value="cheque">চেক</option>
                                <option value="other">অন্যান্য</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold text-dark mb-1">লেনদেন নম্বর (না দিলেও চলে)</label>
                        <input type="text" class="form-control form-control-sm font-monospace" id="quickPayRefInput">
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold text-dark mb-1">নোট বা মন্তব্য</label>
                        <input type="text" class="form-control form-control-sm" id="quickPayNoteInput" placeholder="দ্রুত জমা লিখুন">
                    </div>
                </div>

                <div class="modal-footer border-top py-2.5 d-flex justify-content-between bg-light">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-semibold shadow-xs" id="quickPaySubmitBtn">
                        <i class="fa-solid fa-check me-1"></i> জমা সংরক্ষণ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- 7. Quick SMS Dispatch Modal --}}
<div class="modal fade" id="quickSmsModal" tabindex="-1" aria-labelledby="quickSmsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold" id="quickSmsModalLabel">
                    বিলের এসএমএস পাঠান
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">যে মোবাইলে যাবে</label>
                    <input type="text" id="quickSmsPhoneInput" class="form-control font-monospace fw-semibold" placeholder="017XXXXXXXX">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">এসএমএস যেমন যাবে (ইংরেজি)</label>
                    <div class="p-3 bg-light rounded-3 border text-dark font-monospace small" id="quickSmsPreviewText" style="line-height: 1.5;"></div>
                    <small class="text-muted mt-1 d-block" style="font-size: 12px;">
                        <i class="fa-solid fa-circle-info me-1 text-primary"></i>এক অংশের এসএমএস (১৬০ অক্ষরের কম)।
                    </small>
                </div>
            </div>
            <div class="modal-footer border-top py-2.5 d-flex justify-content-between bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-4 fw-semibold shadow-xs" id="quickSmsSendBtn" onclick="submitQuickSms()">
                    <i class="fa-solid fa-paper-plane me-1"></i> এখনই পাঠান
                </button>
            </div>
        </div>
    </div>
</div>

{{-- 8. Bulk Delete Confirmation Modal --}}
<div class="modal fade" id="bulkDeleteConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title fw-bold">
                    একসঙ্গে মোছা নিশ্চিত করুন
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="mb-3">
                    <i class="fa-solid fa-trash-can fs-1 text-danger opacity-75"></i>
                </div>
                <h5 class="fw-bold text-dark">নিশ্চিত তো?</h5>
                <p class="text-muted small">চিরতরে মুছতে যাচ্ছেন <strong id="bulkDeleteCountText" class="text-danger">0</strong> টি বাছাই করা কাগজ ও তার পরিশোধের ইতিহাস।</p>
            </div>
            <div class="modal-footer border-top py-2.5 d-flex justify-content-between bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                <button type="button" class="btn btn-danger btn-sm rounded-pill px-4 fw-semibold shadow-xs" onclick="executeBulkAction('delete')">
                    হ্যাঁ, মুছুন
                </button>
            </div>
        </div>
    </div>
</div>

{{-- 9. Invoice & Memo Header Settings / Design Modal with 2:1 Cropper --}}
<div class="modal fade" id="invoiceSettingsModal" tabindex="-1" aria-labelledby="invoiceSettingsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('admin.accounting.settings.update') }}" method="POST" enctype="multipart/form-data" id="indexSettingsForm">
                @csrf
                <input type="hidden" name="logo_base64" id="indexLogoCroppedBase64">

                <div class="modal-header border-bottom py-3">
                    <h5 class="modal-title fw-bold text-primary" id="invoiceSettingsModalLabel">
                        বিল ও মেমোর সেটিংস
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body p-4">
                    
                    {{-- 1. Live Header Preview --}}
                    <div class="card border rounded-3 p-3 mb-3 bg-light">
                        <span class="small fw-bold text-muted text-uppercase mb-2 d-block">
                            <i class="fa-solid fa-eye me-1 text-primary"></i>উপরের অংশ দেখুন
                        </span>
                        <div class="d-flex align-items-center gap-3 p-2.5 bg-white rounded border">
                            <img src="{{ $logoSrc }}" id="indexPreviewHeaderLogo" alt="লোগো" style="height: 50px; width: 100px; aspect-ratio: 2/1; object-fit: contain;">
                            <div>
                                <h5 class="fw-bold text-primary mb-0" id="indexPreviewHeaderTitle">{{ $settings['business_name'] ?? 'Idea Publication' }}</h5>
                                <p class="text-muted small mb-0" id="indexPreviewHeaderTagline">{{ $settings['tagline'] ?? 'Book Publication, Printing & Distribution' }}</p>
                                <div class="text-muted small mt-0.5" id="indexPreviewHeaderMeta" style="font-size: 12px;">
                                    {{ $settings['address'] ?? 'Dhaka, Bangladesh' }} · Phone: {{ $settings['phone'] ?? '018XXXXXXXX' }} · Email: {{ $settings['email'] ?? 'info@ideaabd.com' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 2. Logo Upload & 2:1 Cropper Tool --}}
                    <div class="card border border-primary-subtle rounded-3 p-3 mb-3 bg-primary-subtle bg-opacity-10">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold text-primary mb-0">
                                <i class="fa-solid fa-image me-1"></i>প্রতিষ্ঠানের লোগো (২:১ মাপ)
                            </label>
                            <span class="badge bg-primary text-white">২:১ অনুপাত</span>
                        </div>
                        
                        <input type="file" id="indexLogoFileInput" class="form-control mb-2" accept="image/*">
                        
                        <div id="indexCropperContainer" class="d-none">
                            <div class="row g-3 align-items-center">
                                <div class="col-md-7">
                                    <div class="position-relative bg-dark rounded-3 overflow-hidden d-flex align-items-center justify-content-center" 
                                         style="height: 180px; width: 100%; border: 2px dashed #0d6efd; cursor: grab;" id="indexCropDragArea">
                                        <canvas id="indexCropCanvas" width="360" height="180" class="w-100 h-100" style="object-fit: contain;"></canvas>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 mt-2">
                                        <i class="fa-solid fa-magnifying-glass-minus text-muted small"></i>
                                        <input type="range" class="form-range" id="indexCropZoomSlider" min="0.3" max="3.5" step="0.02" value="1">
                                        <i class="fa-solid fa-magnifying-glass-plus text-muted small"></i>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="indexResetCrop()" title="মুছে দিন">
                                            <i class="fa-solid fa-rotate-left"></i>
                                        </button>
                                    </div>
                                    <small class="text-muted d-block mt-1" style="font-size: 12px;">
                                        <i class="fa-solid fa-hand me-1"></i>টেনে সরান, স্লাইডারে বড় করুন।
                                    </small>
                                </div>
                                <div class="col-md-5 text-center">
                                    <span class="small fw-semibold text-muted d-block mb-1">ছাঁটার পরে:</span>
                                    <div class="p-2 bg-white rounded border d-inline-block shadow-xs">
                                        <img id="indexCroppedResultThumb" src="{{ $logoSrc }}" style="height: 50px; width: 100px; aspect-ratio: 2/1; object-fit: contain;" class="rounded">
                                    </div>
                                    <div class="text-success small fw-bold mt-1.5"><i class="fa-solid fa-circle-check me-1"></i>তৈরি</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 3. Payment QR Codes --}}
                    <div class="card border border-success-subtle rounded-3 p-3 mb-3 bg-success-subtle bg-opacity-10">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold text-success mb-0">
                                <i class="fa-solid fa-qrcode me-1"></i>টাকা নেওয়ার QR কোড
                            </label>
                            <span class="badge bg-success text-white">বিল</span>
                        </div>
                        
                        <div class="row g-3">
                            <div class="col-md-6 border-end">
                                <div class="p-2.5 bg-white rounded-3 border h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="small fw-bold text-dark"><i class="fa-solid fa-mobile-screen-button text-primary me-1"></i>bKash / Nagad / Rocket QR</span>
                                        </div>
                                        <input type="file" name="mfs_qr_file" id="mfsQrFileInput" class="form-control form-control-sm mb-2" accept="image/*" onchange="previewQr(this, 'mfsQrPreviewImg', 'mfsQrStatusText')">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold text-muted mb-0.5" style="font-size: 12px;">নোট:</label>
                                            <input type="text" name="mfs_qr_note" class="form-control form-control-sm font-monospace" 
                                                   value="{{ $settings['mfs_qr_note'] ?? 'bkash/nagad/rocket' }}" 
                                                   placeholder="bkash/nagad/rocket">
                                        </div>
                                        @if(!empty($settings['mfs_qr_image']))
                                            <div class="form-check mb-2">
                                                <input class="form-check-input" type="checkbox" name="remove_mfs_qr" value="1" id="removeMfsQrCheck">
                                                <label class="form-check-label small text-danger" for="removeMfsQrCheck" style="font-size: 12px;">
                                                    QR সরান
                                                </label>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="text-center pt-2 border-top">
                                        <div class="p-1 border rounded bg-light d-inline-block shadow-2xs">
                                            <img id="mfsQrPreviewImg" 
                                                 src="{{ !empty($settings['mfs_qr_image']) ? \App\Support\SiteSetting::resolveImageUrl($settings['mfs_qr_image']) : asset('images/logo.png') }}" 
                                                 alt="মোবাইল পেমেন্টের কিউআর" 
                                                 style="width: 50px; height: 50px; object-fit: contain; {{ empty($settings['mfs_qr_image']) ? 'opacity: 0.35; filter: grayscale(1);' : '' }}">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="p-2.5 bg-white rounded-3 border h-100 d-flex flex-column justify-content-between">
                                    <div>
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="small fw-bold text-dark"><i class="fa-solid fa-building-columns text-success me-1"></i>ব্যাংক অ্যাকাউন্টের QR</span>
                                        </div>
                                        <input type="file" name="bank_qr_file" id="bankQrFileInput" class="form-control form-control-sm mb-2" accept="image/*" onchange="previewQr(this, 'bankQrPreviewImg', 'bankQrStatusText')">
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold text-muted mb-0.5" style="font-size: 12px;">নোট:</label>
                                            <input type="text" name="bank_qr_note" class="form-control form-control-sm font-monospace" 
                                                   value="{{ $settings['bank_qr_note'] ?? 'bank payment' }}" 
                                                   placeholder="bank payment">
                                        </div>
                                        @if(!empty($settings['bank_qr_image']))
                                            <div class="form-check mb-2">
                                                <input class="form-check-input" type="checkbox" name="remove_bank_qr" value="1" id="removeBankQrCheck">
                                                <label class="form-check-label small text-danger" for="removeBankQrCheck" style="font-size: 12px;">
                                                    QR সরান
                                                </label>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="text-center pt-2 border-top">
                                        <div class="p-1 border rounded bg-light d-inline-block shadow-2xs">
                                            <img id="bankQrPreviewImg" 
                                                 src="{{ !empty($settings['bank_qr_image']) ? \App\Support\SiteSetting::resolveImageUrl($settings['bank_qr_image']) : asset('images/logo.png') }}" 
                                                 alt="ব্যাংকের কিউআর" 
                                                 style="width: 50px; height: 50px; object-fit: contain; {{ empty($settings['bank_qr_image']) ? 'opacity: 0.35; filter: grayscale(1);' : '' }}">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 mt-2 pt-2 border-top">
                                <div class="row align-items-center">
                                    <div class="col-md-5">
                                        <label class="form-label small fw-bold text-dark mb-0">
                                            <i class="fa-solid fa-expand me-1 text-success"></i>QR কোডের মাপ:
                                        </label>
                                    </div>
                                    <div class="col-md-7">
                                        @php $qrCodeSize = $settings['qr_code_size'] ?? '60px'; @endphp
                                        <select name="qr_code_size" id="indexInputQrCodeSize" class="form-select form-select-sm font-monospace fw-bold">
                                            @foreach(['45px'=>'45px (Compact)', '55px'=>'55px (Small)', '60px'=>'60px (Standard / Recommended)', '70px'=>'70px (Medium)', '80px'=>'80px (Large)', '95px'=>'95px (Extra Large)'] as $qVal => $qLbl)
                                                <option value="{{ $qVal }}" {{ ($qrCodeSize === $qVal) ? 'selected' : '' }}>{{ $qLbl }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 4. Delivery Challan Typography --}}
                    <div class="card border border-primary-subtle rounded-3 p-3 mb-3 bg-primary bg-opacity-10">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold text-primary mb-0">
                                <i class="fa-solid fa-truck-ramp-box me-1"></i>চালানের লেখার ধরন
                            </label>
                            <span class="badge bg-primary text-white">চালানের ফন্ট</span>
                        </div>

                        <div class="row g-2.5">
                            <div class="col-md-4 col-sm-6">
                                <label class="form-label small fw-semibold text-dark mb-1">প্রাপকের নাম</label>
                                <select name="challan_recipient_name_size" class="form-select form-select-sm font-monospace">
                                    @php $recNameSize = $settings['challan_recipient_name_size'] ?? '13px'; @endphp
                                    @foreach(['11px'=>'11px', '12px'=>'12px', '13px'=>'13px (Default)', '14px'=>'14px', '15px'=>'15px', '16px'=>'16px', '18px'=>'18px'] as $val => $lbl)
                                        <option value="{{ $val }}" {{ ($recNameSize === $val) ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4 col-sm-6">
                                <label class="form-label small fw-semibold text-dark mb-1">ফোন নম্বর</label>
                                <select name="challan_recipient_phone_size" class="form-select form-select-sm font-monospace">
                                    @php $recPhoneSize = $settings['challan_recipient_phone_size'] ?? '12px'; @endphp
                                    @foreach(['10.5px'=>'10.5px', '11.5px'=>'11.5px', '12px'=>'12px (Default)', '13px'=>'13px', '14px'=>'14px', '15px'=>'15px'] as $val => $lbl)
                                        <option value="{{ $val }}" {{ ($recPhoneSize === $val) ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4 col-sm-6">
                                <label class="form-label small fw-semibold text-dark mb-1">ঠিকানা</label>
                                <select name="challan_recipient_address_size" class="form-select form-select-sm font-monospace">
                                    @php $recAddrSize = $settings['challan_recipient_address_size'] ?? '11.5px'; @endphp
                                    @foreach(['10px'=>'10px', '11px'=>'11px', '11.5px'=>'11.5px (Default)', '12px'=>'12px', '13px'=>'13px', '14px'=>'14px'] as $val => $lbl)
                                        <option value="{{ $val }}" {{ ($recAddrSize === $val) ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6 col-sm-6">
                                <label class="form-label small fw-semibold text-dark mb-1">পদবি বা প্রতিষ্ঠান</label>
                                <select name="challan_recipient_desig_size" class="form-select form-select-sm font-monospace">
                                    @php $recDesigSize = $settings['challan_recipient_desig_size'] ?? '11.5px'; @endphp
                                    @foreach(['10px'=>'10px', '11px'=>'11px', '11.5px'=>'11.5px (Default)', '12px'=>'12px', '13px'=>'13px'] as $val => $lbl)
                                        <option value="{{ $val }}" {{ ($recDesigSize === $val) ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6 col-sm-12">
                                <label class="form-label small fw-semibold text-dark mb-1">স্বাক্ষরকারীর পদ</label>
                                <input type="text" name="default_creator_designation" class="form-control form-control-sm" 
                                       value="{{ $settings['default_creator_designation'] ?? '' }}" placeholder="স্বাক্ষরকারী / বিল কর্মকর্তা">
                            </div>
                        </div>
                    </div>

                    {{-- 5. Quotation & Tender Defaults --}}
                    <div class="card border border-warning-subtle rounded-3 p-3 mb-3 bg-warning-subtle bg-opacity-15">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold text-dark mb-0">
                                <i class="fa-solid fa-file-contract me-1 text-warning"></i>কোটেশন ও টেন্ডারের নমুনা
                            </label>
                            <span class="badge bg-warning text-dark">কোটেশন বা টেন্ডার</span>
                        </div>
                        
                        <div class="row g-2.5">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-dark mb-1">কোটেশনের শিরোনাম</label>
                                <input type="text" name="quotation_title_bn" class="form-control form-control-sm" 
                                       value="{{ $settings['quotation_title_bn'] ?? 'PRICE QUOTATION' }}" 
                                       placeholder="PRICE QUOTATION">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-dark mb-1">টেন্ডারের শিরোনাম</label>
                                <input type="text" name="tender_title_bn" class="form-control form-control-sm" 
                                       value="{{ $settings['tender_title_bn'] ?? 'TENDER PROPOSAL' }}" 
                                       placeholder="TENDER PROPOSAL">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-dark mb-1">সাধারণ মেয়াদ</label>
                                <select name="quotation_default_validity_days" class="form-select form-select-sm">
                                    @php $qValDays = (int)($settings['quotation_default_validity_days'] ?? 30); @endphp
                                    @foreach([7=>'7 Days', 15=>'15 Days', 30=>'30 Days (Default)', 45=>'45 Days', 60=>'60 Days', 90=>'90 Days'] as $dKey => $dLbl)
                                        <option value="{{ $dKey }}" {{ ($qValDays === $dKey) ? 'selected' : '' }}>{{ $dLbl }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-dark mb-1">সংখ্যার ধরন</label>
                                <select name="digit_language" class="form-select form-select-sm">
                                    @php $dLang = $settings['digit_language'] ?? 'bn'; @endphp
                                    <option value="en" {{ ($dLang === 'en') ? 'selected' : '' }}>ইংরেজি সংখ্যা (1, 2, 3)</option>
                                    <option value="bn" {{ ($dLang === 'bn') ? 'selected' : '' }}>বাংলা সংখ্যা</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-dark mb-1">সাধারণ বিষয়</label>
                                <input type="text" name="quotation_default_subject" class="form-control form-control-sm" 
                                       value="{{ $settings['quotation_default_subject'] ?? 'Book Publishing, Printing & Supply' }}" 
                                       placeholder="বই প্রকাশ, ছাপা ও সরবরাহ">
                            </div>

                            <div class="col-md-12">
                                <label class="form-label small fw-semibold text-dark mb-1">কোটেশনের সাধারণ নোট</label>
                                <input type="text" name="quotation_default_notes" class="form-control form-control-sm" 
                                       value="{{ $settings['quotation_default_notes'] ?? '1. VAT not included. 2. Quotation valid for 30 days.' }}" 
                                       placeholder="1. VAT not included. 2. Quotation valid for 30 days.">
                            </div>

                            <div class="col-md-12">
                                <label class="form-label small fw-semibold text-dark mb-1">সাধারণ শর্তাবলি</label>
                                <textarea name="quotation_default_terms" class="form-control form-control-sm rounded-2" rows="2" 
                                          placeholder="কোটেশনে যে শর্ত সব সময় থাকবে">{{ $settings['quotation_default_terms'] ?? "1. Delivery will be provided within scheduled timeline upon purchase order.\n2. Price is adjustable upon changes in specifications." }}</textarea>
                            </div>
                        </div>
                    </div>

                    {{-- 6. Tax & VAT Deduction Defaults (TDS & VDS) --}}
                    <div class="card border border-danger-subtle rounded-3 p-3 mb-3 bg-danger-subtle bg-opacity-10">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold text-dark mb-0">
                                <i class="fa-solid fa-percent me-1 text-danger"></i>কর ও ভ্যাট কর্তনের সাধারণ মান (TDS ও VDS)
                            </label>
                            <span class="badge bg-danger text-white font-monospace">TDS & VDS</span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-dark mb-1">সাধারণ ভ্যাট কর্তন (VDS %)</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" step="0.01" name="default_vat_rate" class="form-control font-monospace fw-bold" 
                                           value="{{ $settings['default_vat_rate'] ?? '7.5' }}" placeholder="7.5">
                                    <span class="input-group-text bg-light fw-bold">%</span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-dark mb-1">সাধারণ কর কর্তন (TDS %)</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" step="0.01" name="default_tax_rate" class="form-control font-monospace fw-bold" 
                                           value="{{ $settings['default_tax_rate'] ?? '5.0' }}" placeholder="5.0">
                                    <span class="input-group-text bg-light fw-bold">%</span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-dark mb-1">নিজের ভ্যাটের হার (%)</label>
                                <input type="text" name="vat_presets" class="form-control form-control-sm font-monospace" 
                                       value="{{ is_array($settings['vat_presets'] ?? null) ? implode(', ', $settings['vat_presets']) : ($settings['vat_presets'] ?? '0, 2.5, 5, 7.5, 10, 15') }}" 
                                       placeholder="0, 2.5, 5, 7.5, 10, 15">
                                <small class="text-muted d-block mt-0.5" style="font-size: 12px;">কমা দিয়ে লিখুন: 0, 2.5, 5, 7.5, 10, 15</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-dark mb-1">নিজের করের হার (%)</label>
                                <input type="text" name="tax_presets" class="form-control form-control-sm font-monospace" 
                                       value="{{ is_array($settings['tax_presets'] ?? null) ? implode(', ', $settings['tax_presets']) : ($settings['tax_presets'] ?? '0, 2, 3, 5, 7, 10') }}" 
                                       placeholder="0, 2, 3, 5, 7, 10">
                                <small class="text-muted d-block mt-0.5" style="font-size: 12px;">কমা দিয়ে লিখুন: 0, 2, 3, 5, 7, 10</small>
                            </div>
                        </div>
                    </div>

                    {{-- 7. Company Details --}}
                    <div class="card border rounded-3 p-3 mb-2 bg-light">
                        <span class="small fw-bold text-muted text-uppercase mb-2 d-block">
                            <i class="fa-solid fa-building me-1 text-primary"></i>প্রতিষ্ঠানের তথ্য
                        </span>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">প্রতিষ্ঠানের নাম <span class="text-danger">*</span></label>
                                <input type="text" name="business_name" id="indexInputBusinessName" class="form-control" value="{{ $settings['business_name'] ?? 'Idea Publication' }}" required oninput="updateIndexLivePreview()">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">স্লোগান</label>
                                <input type="text" name="tagline" id="indexInputTagline" class="form-control" value="{{ $settings['tagline'] ?? 'Book Publication, Printing & Distribution' }}" placeholder="বই প্রকাশ, ছাপা…" oninput="updateIndexLivePreview()">
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-semibold">ঠিকানা</label>
                                <input type="text" name="address" id="indexInputAddress" class="form-control" value="{{ $settings['address'] ?? 'Dhaka, Bangladesh' }}" oninput="updateIndexLivePreview()">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">ফোন</label>
                                <input type="text" name="phone" id="indexInputPhone" class="form-control" value="{{ $settings['phone'] ?? '018XXXXXXXX' }}" placeholder="017XXXXXXXX, 018XXXXXXXX" oninput="updateIndexLivePreview()">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">ই-মেইল</label>
                                <input type="email" name="email" id="indexInputEmail" class="form-control" value="{{ $settings['email'] ?? 'info@ideaabd.com' }}" placeholder="info@ideaabd.com" oninput="updateIndexLivePreview()">
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-semibold d-flex justify-content-between align-items-center">
                                    <span><i class="fa-solid fa-file-contract text-primary me-1"></i>সাধারণ শর্তাবলি</span>
                                    <small class="text-muted">নতুন বিল ও কোটেশনে নিজে নিজে বসবে</small>
                                </label>
                                <textarea name="terms_and_conditions" id="indexInputTerms" class="form-control rounded-3" rows="3" placeholder="বিলে যে শর্ত সব সময় থাকবে">{{ $settings['terms_and_conditions'] ?? "1. Payment is due within 15 days of invoice date via Cash, Bank Transfer, or MFS (bKash/Nagad).\n2. Goods once sold in good condition are non-returnable without prior written consent.\n3. Quotations and price schedules remain valid for 30 days from date of issuance.\n4. All disputes are subject to the exclusive jurisdiction of competent courts in Bangladesh." }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top py-2.5 d-flex justify-content-between">
                    <a href="{{ route('admin.payments.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                        <i class="fa-solid fa-credit-card me-1 text-primary"></i> গেটওয়ের API
                    </a>
                    <div>
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button>
                        <button type="submit" class="btn btn-primary fw-semibold px-4 shadow-sm">
                            সেটিংস সংরক্ষণ
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Custom Floating Toast Container --}}
<div class="toast-container position-fixed bottom-0 end-0 p-3 z-3">
    <div id="liveActionToast" class="toast align-items-center text-white bg-dark border-0 shadow-lg rounded-4" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2" id="liveActionToastBody">
                <i class="fa-solid fa-circle-check text-success fs-5"></i>
                <span id="liveActionToastText">কাজটি হয়েছে!</span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="বন্ধ করুন"></button>
        </div>
    </div>
</div>

<script>window.__INV_IDX_CFG__={bulkActionUrl:@json(route("admin.accounting.invoices.bulk-action"))};</script>
<script src="{{ asset('js/extracted/admin-accounting-invoices-index.js') }}"></script>

@endsection

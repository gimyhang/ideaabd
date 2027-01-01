{{-- One form for a new bill and for editing. $bill: Bill|null, $sellers, $maxDiscount: float|null (null = no limit) --}}
@extends('layouts.app')

@section('title', $bill ? 'সম্পাদনা ' . $bill->bill_no : 'নতুন বিল')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1440px;">

    @include('seller.partials.header')

    <div style="max-width: 1180px;" class="mx-auto">

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible rounded-4 mb-4 shadow-sm border-0">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fas fa-circle-exclamation text-danger fs-5"></i>
                    <strong class="text-danger">নিচের ভুলগুলো ঠিক করুন:</strong>
                </div>
                <ul class="mb-0 ps-3 mt-1 small">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="বন্ধ করুন"></button>
            </div>
        @endif

        @php
            $currentType = old('type', $bill->type ?? $selectedType ?? 'invoice');
            $received = (float) ($bill->paid_amount ?? 0);
            // after an error the typed lines come back; an old bill without its own special discount keeps the difference as a fixed one
            $rows = old('items') ?: ($bill?->items ?: [[]]);
            $ownDiscount = collect($bill?->items ?? [])->sum(fn ($i) => (float) ($i['discount_amount'] ?? 0));
            $specialType = old('special_discount_type', $bill ? ($bill->special_discount_type ?? 'fixed') : 'percent');
            $specialValue = old('special_discount_value', $bill ? ($bill->special_discount_value ?? max(0, round((float) $bill->discount - $ownDiscount, 2))) : 0);
            $val = fn (string $key, $new = '') => old($key, $bill->{$key} ?? $new);
        @endphp

        @if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
        @if($drafts->isNotEmpty())
            <details class="s3d-card" style="--c:#475569">
                <summary class="fw-bold">খসড়া ({{ \App\Support\Bn::num($drafts->count()) }})</summary>
                @foreach($drafts as $d)
                    <div class="sb-line small"><span>{{ $d->title }} <span class="text-muted">· {{ \App\Support\Bn::date($d->created_at) }}</span></span>
                        <span class="d-flex gap-2"><a class="s3d-btn s3d-btn--blue s3d-btn--sm" href="{{ route('subadmin.bills.create', ['draft' => $d->id] + ($isAdmin && request()->integer('seller_id') ? ['seller_id' => request()->integer('seller_id')] : [])) }}">খুলুন</a>
                        <form method="POST" action="{{ route('subadmin.drafts.destroy', $d) }}" onsubmit="return confirm('খসড়াটি মুছবেন?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger">মুছুন</button></form></span></div>
                @endforeach
            </details>
        @endif
        @if($grant)<p class="alert alert-success py-2 small">অ্যাডমিন একটি বিলে {{ \App\Support\Bn::num($grant->data['percent'] ?? 0) }}% পর্যন্ত ছাড়ের অনুমতি দিয়েছেন। পরের যে বিলে বেশি ছাড় দেবেন, সেখানেই এটি শেষ হবে।</p>@endif

        <form method="POST" action="{{ $bill ? route('subadmin.bills.update', $bill) : route('subadmin.bills.store') }}" id="billForm">
            @csrf
            @if($bill) @method('PUT') @else<input type="hidden" name="draft_id" value="{{ old('draft_id', request()->integer('draft') ?: '') }}">@endif

            {{-- ══ Top Section: Document Type & Subject Header ══ --}}
            <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white overflow-hidden">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                            <i class="fas fa-file-invoice fs-6"></i>
                        </div>
                        <div>
                            <h1 class="h5 fw-bold mb-0 text-dark">{{ $bill ? 'সম্পাদনা ' . $bill->bill_no : 'নতুন বিল' }}</h1>
                        </div>
                    </div>

                    {{-- Document Type Selector --}}
                    <div class="btn-group btn-group-sm p-1 bg-light rounded-pill border" role="group">
                        <input type="radio" class="btn-check" name="type" id="typeInvoice" value="invoice" 
                               @checked($currentType === 'invoice') onchange="updateDocType('invoice')">
                        <label class="btn btn-outline-primary rounded-pill px-3 fw-semibold border-0" for="typeInvoice">
                            <i class="fas fa-receipt me-1"></i> বিল
                        </label>

                        <input type="radio" class="btn-check" name="type" id="typeChallan" value="challan" 
                               @checked($currentType === 'challan') onchange="updateDocType('challan')">
                        <label class="btn btn-outline-primary rounded-pill px-3 fw-semibold border-0" for="typeChallan">
                            <i class="fas fa-truck me-1"></i> চালান
                        </label>

                        <input type="radio" class="btn-check" name="type" id="typeQuotation" value="quotation" 
                               @checked($currentType === 'quotation') onchange="updateDocType('quotation')">
                        <label class="btn btn-outline-primary rounded-pill px-3 fw-semibold border-0" for="typeQuotation">
                            <i class="fas fa-file-lines me-1"></i> কোটেশন
                        </label>
                    </div>
                </div>

                <div class="card-body p-3 p-md-4">
                    {{-- Subject / Memo Scope Banner --}}
                    <div id="docTypeNotice" class="p-3 rounded-3 border mb-3 {{ $currentType === 'challan' ? 'bg-info-subtle border-info-subtle' : ($currentType === 'quotation' ? 'bg-warning-subtle border-warning-subtle' : 'bg-light border-primary-subtle') }}">
                        <div class="row g-2 align-items-center" data-opt-box="রেফারেন্স ও বিষয় লিখুন">
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-hashtag text-primary me-1"></i>বিল নং:
                                </label>
                                <input type="text" name="bill_no" id="billNoInput" class="form-control form-control-sm fw-bold font-monospace bg-white" 
                                       maxlength="60" value="{{ old('bill_no', $bill->bill_no ?? $suggestedNo) }}" @readonly($bill)>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-calendar-alt text-primary me-1"></i>তারিখ:
                                </label>
                                <input type="date" name="bill_date" class="form-control form-control-sm bg-white" 
                                       max="{{ date('Y-m-d') }}" value="{{ old('bill_date', ($bill?->bill_date ?? now())->format('Y-m-d')) }}">
                            </div>
                            <div class="sp-opt col-12 col-md-4">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-bookmark text-primary me-1"></i>রেফারেন্স নং:
                                </label>
                                <input type="text" name="reference_no" class="form-control form-control-sm bg-white" 
                                       placeholder="REF-2026-01" value="{{ $val('reference_no') }}">
                            </div>
                            <div class="sp-opt col-12 mt-2">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-heading text-primary me-1"></i>বিষয়:
                                </label>
                                <input type="text" name="subject" id="docSubjectInput" class="form-control form-control-sm bg-white" 
                                       placeholder="বই সরবরাহ…" value="{{ $val('subject') }}">
                            </div>
                        </div>
                    </div>

                    @if($sellers)
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark mb-1" for="billSeller">যে সেলারের বিল</label>
                            <select name="seller_id" id="billSeller" class="form-select form-select-sm">
                                @foreach($sellers as $id => $name)<option value="{{ $id }}" @selected((int) old('seller_id', request('seller_id', auth()->id())) === $id)>{{ $name }}{{ $id === auth()->id() ? ' (আমি)' : '' }}</option>@endforeach
                            </select>
                        </div>
                    @endif

                    @if(!$bill && $fairs->isNotEmpty())
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark mb-1" for="billFair">মেলার স্টল</label>
                            <select name="fair_id" id="billFair" class="form-select form-select-sm"><option value="">মেলার বিক্রি নয়</option>@foreach($fairs as $fair)<option value="{{ $fair->id }}" @selected((int) old('fair_id') === $fair->id)>{{ $fair->name }}</option>@endforeach</select>
                        </div>
                    @endif
                    {{-- Customer & Client Details --}}
                    <div class="p-3 bg-white rounded-3 border">
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2 border-bottom pb-2">
                            
                            <span>গ্রাহকের তথ্য</span>
                        </h6>
                        <div class="row g-3" data-opt-box="প্রতিষ্ঠান, ইমেইল ও ঠিকানা লিখুন">
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">গ্রাহকের নাম <span class="text-danger">*</span></label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-user text-muted"></i></span>
                                    <input type="text" name="customer_name" class="form-control" value="{{ $val('customer_name') }}" required placeholder="গ্রাহকের নাম">
                                </div>
                            </div>
                            <div class="sp-opt col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">প্রতিষ্ঠান (ঐচ্ছিক)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-building text-muted"></i></span>
                                    <input type="text" name="customer_org" class="form-control" value="{{ $val('customer_org') }}" placeholder="প্রতিষ্ঠান / পাঠাগার">
                                </div>
                            </div>
                            <div class="sp-opt col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">পদবি (ঐচ্ছিক)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-id-badge text-muted"></i></span>
                                    <input type="text" name="customer_designation" class="form-control" value="{{ $val('customer_designation') }}" placeholder="পদবি">
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">ফোন</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-phone text-muted"></i></span>
                                    <input type="tel" name="customer_phone" class="form-control" value="{{ $val('customer_phone') }}" placeholder="01XXXXXXXXX">
                                </div>
                            </div>
                            <div class="sp-opt col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">ইমেইল (ঐচ্ছিক)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-envelope text-muted"></i></span>
                                    <input type="email" name="customer_email" class="form-control" value="{{ $val('customer_email') }}" placeholder="customer@mail.com">
                                </div>
                            </div>
                            <div class="sp-opt col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">ডেলিভারির ঠিকানা</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-map-marker-alt text-muted"></i></span>
                                    <input type="text" name="customer_address" class="form-control" value="{{ $val('customer_address') }}" placeholder="ঠিকানা, শহর">
                                </div>
                            </div>
                        </div>
                        <p class="small mb-0 mt-2" id="customerSay" hidden></p>
                    </div>
                </div>
            </div>

            {{-- ══ Items Section: Books Table & Live Search ══ --}}
            <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="fw-bold mb-0 text-dark">
                            বইয়ের তালিকা
                        </h5>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if($bundles)
                            <select class="form-select form-select-sm" id="bundlePick" style="width: auto; max-width: 230px" aria-label="বইয়ের সেট"><option value="">বইয়ের সেট যোগ করুন</option>@foreach($bundles as $n => $set)<option value="{{ $n }}">{{ $set['title'] }} (৳{{ \App\Support\Bn::num($set['price']) }})</option>@endforeach</select>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="scanBtn">বারকোড স্ক্যান</button>
                        @if($bill)<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="refreshPricesBtn" title="তালিকার সব বইয়ে আজকের দাম ও ছাড় বসান">আজকের দাম</button>@endif
                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" id="addItemBtn"><i class="fas fa-plus me-1"></i> বই যোগ করুন</button>
                    </div>
                </div>

                <div class="card-body p-3 p-md-4">
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0 sb-items" id="itemsTable" data-no-wrap data-rsp="off">
                            <thead class="table-light text-center small text-muted text-uppercase">
                                <tr>
                                    <th style="width: 45px;">#</th>
                                    <th style="min-width: 280px;" class="text-start">বইয়ের নাম ও বিবরণ <span class="text-danger">*</span></th>
                                    <th style="width: 170px;" class="text-start">লেখক</th>
                                    <th style="width: 100px;">সংখ্যা <span class="text-danger">*</span></th>
                                    <th style="width: 125px;">একক দাম (৳) <span class="text-danger">*</span></th>
                                    <th style="width: 110px;">ছাড় (%)</th>
                                    <th style="width: 135px;" class="text-end">মোট (৳)</th>
                                    <th style="width: 50px;"></th>
                                </tr>
                            </thead>
                            <tbody id="itemsBody">
                                @foreach(array_values($rows) as $n => $item)
                                    @include('subadmin.billing.partials.item-row', ['i' => $n, 'item' => $item])
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ══ Bottom Financial Calculation & Payment Card ══ --}}
            <div class="row g-4 mb-4">
                {{-- Left: Notes, Terms & Conditions --}}
                <div class="col-12 col-lg-6">
                    <div class="card border-0 shadow-sm rounded-4 h-100 p-3 p-md-4 bg-white">
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2 border-bottom pb-2">
                            
                            <span>নোট ও শর্ত</span>
                        </h6>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">নোট (ঐচ্ছিক):</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="3" 
                                      placeholder="বাড়তি কথা…">{{ $val('notes') }}</textarea>
                        </div>
                        <div>
                            <label class="form-label small fw-semibold">শর্ত (ঐচ্ছিক):</label>
                            <textarea name="terms_conditions" class="form-control form-control-sm" rows="3" 
                                      placeholder="শর্ত…">{{ $val('terms_conditions', '1. Sold books are non-refundable. Defective books are exchangeable within 7 days.') }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Right: Pricing, Discount, Advance Paid & Due Calculation --}}
                <div class="col-12 col-lg-6">
                    <div class="card border-0 shadow-sm rounded-4 p-3 p-md-4 bg-white">
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center justify-content-between border-bottom pb-2">
                            <span>টাকার হিসাব</span>
                            <span class="badge bg-success-subtle text-success border">সারসংক্ষেপ</span>
                        </h6>

                        {{-- Calculation Rows --}}
                        <div class="d-flex flex-column gap-2 mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted small">উপমোট:</span>
                                <span class="fw-bold text-dark font-monospace" id="subtotalDisplay">৳ 0.00</span>
                            </div>

                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted small">বইয়ের ছাড়:</span>
                                <span class="fw-bold text-danger font-monospace" id="itemDiscountDisplay">- ৳ 0.00</span>
                            </div>

                            {{-- Overall / Special Discount Box --}}
                            <div class="p-2.5 bg-light rounded-3 border">
                                <div class="d-flex justify-content-between align-items-center mb-1.5">
                                    <label class="form-label small fw-bold text-dark mb-0">বিশেষ ছাড়:</label>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <input type="radio" class="btn-check" name="special_discount_type" id="spec_type_percent" value="percent" @checked($specialType === 'percent') onchange="recalc()">
                                        <label class="btn btn-outline-primary py-0 px-2" for="spec_type_percent" style="font-size: 11px;">শতাংশ (%)</label>

                                        <input type="radio" class="btn-check" name="special_discount_type" id="spec_type_fixed" value="fixed" @checked($specialType === 'fixed') onchange="recalc()">
                                        <label class="btn btn-outline-primary py-0 px-2" for="spec_type_fixed" style="font-size: 11px;">টাকা (৳)</label>
                                    </div>
                                </div>
                                <div class="input-group input-group-sm mb-1.5">
                                    <input type="number" step="0.01" min="0" id="specialDiscountInput" name="special_discount_value" 
                                           class="form-control fw-bold" value="{{ $specialValue + 0 }}" placeholder="0" oninput="recalc()">
                                    <span class="input-group-text bg-white fw-bold" id="specialDiscountUnit">%</span>
                                </div>
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <span class="small text-muted me-1" style="font-size: 10.5px;">চটজলদি %:</span>
                                    @foreach(array_filter([5, 10, 15, 20, 25, 30, 40, 50], fn ($p) => $maxDiscount === null || $p <= $maxDiscount) as $preset)
                                        <button type="button" class="btn btn-outline-secondary btn-xs sb-pct" 
                                                style="font-size: 10px;" onclick="applySpecialDiscount({{ $preset }})">
                                            {{ $preset }}%
                                        </button>
                                    @endforeach
                                    <button type="button" class="btn btn-outline-danger btn-xs sb-pct ms-auto" 
                                            style="font-size: 10px;" onclick="applySpecialDiscount(0)">ছাড় নেই</button>
                                </div>
                            </div>

                            @if($maxDiscount !== null)<p class="small text-muted mb-0">সর্বোচ্চ {{ $maxDiscount + 0 }}% (মুদ্রিত দামের ওপর)।</p>@endif

                            <div class="d-flex justify-content-between align-items-center">
                                <label class="text-muted small" for="taxInput">ভ্যাট (৳):</label>
                                <input type="number" step="0.01" min="0" name="tax" id="taxInput" class="form-control form-control-sm text-end" style="max-width: 130px" value="{{ old('tax', (float) ($bill->tax ?? 0)) }}" oninput="recalc()">
                            </div>

                            @if(!$bill)
                                <div data-pay>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <label class="text-muted small" for="couponInput">কুপন:</label>
                                        <input type="text" name="coupon_code" id="couponInput" class="form-control form-control-sm text-end" style="max-width: 130px" maxlength="50" value="{{ old('coupon_code') }}" autocomplete="off">
                                    </div>
                                    <p class="small mb-0 text-end" id="couponSay" hidden></p>
                                    <div class="form-check" id="pointsBox" hidden><input type="checkbox" class="form-check-input" id="usePoints" name="use_points" value="1" @checked(old('use_points'))><label class="small" for="usePoints"></label></div>
                                </div>
                            @endif

                            <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                <span class="fw-bold text-dark fs-6">সর্বমোট:</span>
                                <span class="fw-bold text-primary fs-5 font-monospace" id="grandTotalDisplay">৳ 0.00</span>
                            </div>

                            @if($received > 0)
                                {{-- money already received is changed from the payment list on the bill, not here --}}
                                <input type="hidden" name="payment_method" value="{{ $bill->payment_method ?: 'cash' }}">
                                <input type="hidden" name="payment_status" value="partial">
                                <div class="d-flex justify-content-between pt-2 border-top"><span class="text-success small fw-bold">পাওয়া গেছে</span><b class="text-success">৳ {{ number_format($received, 2) }}</b></div>
                                <p class="small text-muted mb-0">পেমেন্ট যোগ বা বাতিল হয় বিলের পাতায়।</p>
                            @else
                            @php
                                $payMethod = old('payment_method', $bill->payment_method ?? 'cash');
                                $payStatus = old('payment_status', $bill ? 'unpaid' : 'paid');
                            @endphp
                            {{-- Payment Details --}}
                            <div class="row g-2 pt-2 border-top" data-pay>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">পরিশোধের মাধ্যম</label>
                                    <select name="payment_method" class="form-select form-select-sm" required>
                                        <option value="cash" @selected($payMethod==='cash')>নগদ টাকা</option>
                                        <option value="bkash" @selected($payMethod==='bkash')>bKash</option>
                                        <option value="nagad" @selected($payMethod==='nagad')>নগদ</option>
                                        <option value="card" @selected($payMethod==='card')>ব্যাংক / কার্ড</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">পরিশোধের অবস্থা</label>
                                    <select name="payment_status" id="paymentStatusSelect" class="form-select form-select-sm" required onchange="handleStatusChange()">
                                        <option value="paid" @selected($payStatus==='paid')>পরিশোধিত</option>
                                        <option value="unpaid" @selected($payStatus==='unpaid')>অপরিশোধিত</option>
                                        <option value="partial" @selected($payStatus==='partial')>আংশিক</option>
                                    </select>
                                </div>
                            </div>

                            {{-- Paid & Due Amount Inputs --}}
                            <div class="row g-2 pt-1" data-pay>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-success mb-1">পাওয়া গেছে (৳):</label>
                                    <input type="number" step="0.01" min="0" name="paid_amount" id="paidAmountInput" 
                                           class="form-control form-control-sm fw-bold border-success text-success" 
                                           value="{{ old('paid_amount', $bill ? 0 : '') }}" placeholder="0.00" oninput="handlePaidInput()">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-danger mb-1">বাকি (৳):</label>
                                    <input type="number" step="0.01" min="0" name="due_amount" id="dueAmountInput" 
                                           class="form-control form-control-sm fw-bold border-danger text-danger bg-light" 
                                           value="{{ old('due_amount', 0) }}" readonly>
                                </div>
                            </div>
                            @if(!$bill)
                                <details data-pay @if(array_filter((array) old('split'))) open @endif>
                                    <summary class="small fw-semibold">একাধিক মাধ্যমে টাকা দিয়েছেন</summary>
                                    <div class="row g-2 pt-2" id="splitBox">
                                        @foreach(\App\Models\SellerCollection::WORDS as $k => $w)<div class="col-6"><label class="form-label small mb-1 w-100">{{ $w }} (৳)<input type="number" step="0.01" min="0" name="split[{{ $k }}]" class="form-control form-control-sm" value="{{ old('split.' . $k) }}" inputmode="decimal"></label></div>@endforeach
                                    </div>
                                    <p class="small text-muted mb-0">এখানে লিখলে উপরের মাধ্যম ও অঙ্কের বদলে এগুলোই ধরা হবে।</p>
                                </details>
                            @endif
                            @endif
                            <p class="small text-success mb-0" id="commissionSay" hidden></p>
                        </div>
                    </div>
                </div>
            </div>

            @if($maxDiscount !== null && !$bill)
                <details class="s3d-card" style="--c:#d97706" @if($errors->has('ask_percent') || $errors->has('ask_reason')) open @endif>
                    <summary class="fw-bold">{{ \App\Support\Bn::num($maxDiscount, fmod($maxDiscount, 1) ? 1 : 0) }}%-এর বেশি ছাড় দিতে হবে?</summary>
                    <div class="sb-form mt-2">
                        <label>কত শতাংশ<input type="number" name="ask_percent" class="form-control" min="1" max="100" step="0.1" value="{{ old('ask_percent') }}"></label>
                        <label>কেন<input name="ask_reason" class="form-control" maxlength="500" value="{{ old('ask_reason') }}"></label>
                        <button class="s3d-btn s3d-btn--amber s3d-btn--sm" formaction="{{ route('subadmin.bills.ask-discount') }}" formnovalidate data-aside>অনুমতি চান</button>
                    </div>
                    <p class="small text-muted mb-0">বিলটি খসড়ায় থাকবে। অনুমতি এলে সেখান থেকে শেষ করবেন।</p>
                </details>
            @endif

            {{-- ══ Submit Action Bar ══ --}}
            <div class="card border-0 shadow-sm rounded-4 bg-white mb-5">
                <div class="card-body p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <a href="{{ $bill ? route('subadmin.bills.show', $bill) : route('subadmin.bills.index', $isAdmin && request()->integer('seller_id') ? ['seller_id' => request()->integer('seller_id')] : []) }}" class="btn btn-outline-secondary rounded-pill px-4">
                        <i class="fas fa-arrow-left me-1"></i> ফিরুন
                    </a>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="s3d-btn s3d-btn--green" id="submitBillBtn">
                            বিল সংরক্ষণ
                        </button>
                        @if(!$bill)<button type="submit" class="s3d-btn s3d-btn--slate" formaction="{{ route('subadmin.drafts.store') }}" formnovalidate data-aside>খসড়া রাখুন</button>@endif
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Dynamic Row Template --}}
<template id="rowTemplate">
    @include('subadmin.billing.partials.item-row', ['i' => '__INDEX__', 'item' => []])
</template>

@push('scripts')
<script src="{{ asset('js/seller-tools.js') }}?v={{ @filemtime(public_path('js/seller-tools.js')) ?: 1 }}"></script>
<script>
let rowIndex = document.querySelectorAll('#itemsBody .item-row').length;
const searchUrl = "{{ route('subadmin.books.search') }}";
const $id = id => document.getElementById(id);
const taka = n => '৳ ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = el => parseFloat(el.value) || 0;
/** one copy after its discount: the same rule as BillingController::unitNet() */
const unitNet = (p, off) => { const n = p * (1 - off / 100), w = Math.round(n); return off > 0 && Math.abs(n - w) <= Math.min(.25, p * .00005 + .0001) ? w : n; };
let grandTotal = 0, goodsTotal = 0, couponOff = 0, points = null;
const bn = (n, d) => n.toLocaleString('bn-BD', { minimumFractionDigits: d || 0, maximumFractionDigits: 2 });

function updateDocType(type, start) {
    const look = { challan: ['CH', 'bg-info-subtle border-info-subtle'], quotation: ['QUO', 'bg-warning-subtle border-warning-subtle'], invoice: ['BILL', 'bg-light border-primary-subtle'] }[type];
    $id('docTypeNotice').className = 'p-3 rounded-3 border mb-3 ' + look[1];
    if (!start && !$id('billNoInput').readOnly) $id('billNoInput').value = $id('billNoInput').value.replace(/^(BILL|CH|QUO)-/, look[0] + '-');
    // a challan or a quotation takes no money
    document.querySelectorAll('[data-pay]').forEach(el => { el.hidden = type !== 'invoice'; });
    if (!start) { if (type !== 'invoice') couponOff = 0; recalc(); }
}

function applySpecialDiscount(val) {
    $id('spec_type_percent').checked = true;
    $id('specialDiscountInput').value = val;
    recalc();
}

function recalc() {
    let subtotal = 0, net = 0;
    document.querySelectorAll('#itemsBody .item-row').forEach((row, i) => {
        row.querySelector('.row-index').textContent = i + 1;
        const raw = num(row.querySelector('.item-qty-input')) * num(row.querySelector('.item-price-input'));
        const line = Math.round(num(row.querySelector('.item-qty-input')) * unitNet(num(row.querySelector('.item-price-input')), Math.min(100, num(row.querySelector('.item-disc-input')))) * 100) / 100;
        subtotal += raw;
        net += line;
        row.querySelector('.item-line-total').textContent = taka(line);
    });
    const isPercent = $id('spec_type_percent').checked;
    $id('specialDiscountUnit').textContent = isPercent ? '%' : '৳';
    const special = num($id('specialDiscountInput'));
    const off = isPercent ? Math.round(net * Math.min(100, special)) / 100 : Math.min(net, special);
    goodsTotal = Math.max(0, net - off);
    let extra = Math.min(goodsTotal, couponOff);
    if (points && $id('usePoints') && $id('usePoints').checked && document.querySelector('input[name="type"]:checked').value === 'invoice') {
        extra += Math.min(points.left, Math.floor((goodsTotal - extra) / points.value)) * points.value;
    }
    grandTotal = Math.round(Math.max(0, goodsTotal - extra + num($id('taxInput'))) * 100) / 100;
    ask();

    $id('subtotalDisplay').textContent = taka(subtotal);
    $id('itemDiscountDisplay').textContent = '- ' + taka(subtotal - net + off + extra);
    $id('grandTotalDisplay').textContent = taka(grandTotal);
    handleStatusChange(true);
}

/** keep: the amount typed for a part payment stays */
function handleStatusChange(keep) {
    const status = $id('paymentStatusSelect'), paid = $id('paidAmountInput');
    if (!status) return;
    const parts = [...document.querySelectorAll('#splitBox input')].reduce((s, i) => s + num(i), 0);
    if (parts > 0) {
        paid.value = parts.toFixed(2);
        status.value = parts >= grandTotal ? 'paid' : 'partial';
    }
    else if (status.value === 'paid') paid.value = grandTotal.toFixed(2);
    else if (status.value === 'unpaid') paid.value = '0.00';
    else if (keep !== true) { paid.value = ''; paid.focus(); }
    $id('dueAmountInput').value = Math.max(0, grandTotal - num(paid)).toFixed(2);
}

function handlePaidInput() {
    const paid = num($id('paidAmountInput'));
    $id('dueAmountInput').value = Math.max(0, grandTotal - paid).toFixed(2);
    $id('paymentStatusSelect').value = grandTotal > 0 && paid >= grandTotal ? 'paid' : (paid > 0 ? 'partial' : 'unpaid');
}

function attachAutocomplete(row) {
    const title = row.querySelector('.item-title-input');
    const menu = row.querySelector('.search-suggestions-menu');
    const bookId = row.querySelector('.item-book-id');
    let timer, asked = 0;

    const note = text => { menu.replaceChildren(Object.assign(document.createElement('div'), { className: 'dropdown-item text-muted small py-2', textContent: text })); menu.classList.add('show'); };
    const pick = b => {
        bookId.value = b.id;
        title.value = b.title;
        row.querySelector('.item-author-input').value = b.author_name || '';
        row.querySelector('.item-price-input').value = b.regular_price;
        row.querySelector('.item-disc-input').value = b.discount_pct || 0;
        menu.classList.remove('show');
        recalc();
    };
    const look = (query, wait) => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const mine = ++asked;
            fetch(searchUrl + '?q=' + encodeURIComponent(query), { headers: { Accept: 'application/json' } })
                .then(r => { if (!r.ok || r.redirected) throw 0; return r.json(); })
                .then(list => {
                    if (mine !== asked) return;
                    if (!list.length) { note('তালিকায় নেই। যা লিখেছেন সেভাবেই বিলে উঠবে।'); return; }
                    menu.replaceChildren(...list.map(b => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'dropdown-item sb-hit';
                        const left = document.createElement('span'), right = document.createElement('span');
                        left.append(Object.assign(document.createElement('b'), { textContent: b.title }), Object.assign(document.createElement('small'), { textContent: (b.author_name || 'আইডিয়া প্রকাশন') + ' · স্টক ' + b.stock_quantity }));
                        right.append(Object.assign(document.createElement('b'), { textContent: '৳' + b.selling_price }), Object.assign(document.createElement('small'), { textContent: b.discount_pct > 0 ? b.discount_pct + '% ছাড়' : '' }));
                        btn.append(left, right);
                        btn.addEventListener('click', () => pick(b));
                        return btn;
                    }));
                    menu.classList.add('show');
                })
                .catch(() => note('বইয়ের তালিকা আসেনি। আবার চেষ্টা করুন।'));
        }, wait);
    };
    title.addEventListener('input', () => { bookId.value = ''; look(title.value.trim(), 250); });   // typed over: no longer the book that was picked
    title.addEventListener('focus', () => { if (!title.value.trim()) look('', 0); });   // the list opens before anything is typed
    document.addEventListener('click', e => { if (!row.contains(e.target)) menu.classList.remove('show'); });
}

function newRow() {
    $id('itemsBody').insertAdjacentHTML('beforeend', $id('rowTemplate').innerHTML.replace(/__INDEX__/g, rowIndex++));
    const row = $id('itemsBody').lastElementChild;
    attachAutocomplete(row);
    return row;
}
$id('addItemBtn').addEventListener('click', () => { const row = newRow(); recalc(); row.querySelector('.item-title-input').focus(); });

/** A whole book put on the bill: one copy more when it is already there, else the first empty line or a new one. */
function putBook(b) {
    const rows = [...document.querySelectorAll('#itemsBody .item-row')];
    const same = rows.find(r => r.querySelector('.item-book-id').value === String(b.id) && num(r.querySelector('.item-disc-input')) === Number(b.discount_pct || 0));
    if (same) { const q = same.querySelector('.item-qty-input'); q.value = num(q) + 1; return recalc(); }
    const row = rows.find(r => !r.querySelector('.item-title-input').value.trim()) || newRow();
    row.querySelector('.item-book-id').value = b.id;
    row.querySelector('.item-title-input').value = b.title;
    row.querySelector('.item-author-input').value = b.author_name || '';
    row.querySelector('.item-price-input').value = b.regular_price;
    row.querySelector('.item-disc-input').value = b.discount_pct || 0;
    recalc();
}
$id('scanBtn').addEventListener('click', () => window.SellerScan(code => {
    fetch(searchUrl + '?q=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } }).then(r => r.json())
        .then(list => list.length ? putBook(list[0]) : alert('এই কোডের বই তালিকায় নেই: ' + code)).catch(() => alert('বইটি আনা যায়নি। আবার চেষ্টা করুন।'));
}));
const bundles = @json($bundles);
$id('bundlePick') && $id('bundlePick').addEventListener('change', function () {
    if (this.value !== '') bundles[this.value].books.forEach(putBook);
    this.value = '';
});

/* ---- while the bill is written: commission, what the customer owes, coupon, points ---- */
let askTimer, askNo = 0, askedFor = '';
function ask() {
    clearTimeout(askTimer);
    askTimer = setTimeout(() => {
        const type = document.querySelector('input[name="type"]:checked').value, form = $id('billForm'), seller = $id('billSeller');
        const items = [...document.querySelectorAll('#itemsBody .item-row')].filter(r => r.querySelector('.item-title-input').value.trim()).map(r => {
            const raw = num(r.querySelector('.item-qty-input')) * num(r.querySelector('.item-price-input'));
            return { book_id: r.querySelector('.item-book-id').value || null, line_total: Math.max(0, raw - Math.round(raw * num(r.querySelector('.item-disc-input'))) / 100) };
        });
        const body = JSON.stringify({ items, goods: goodsTotal, phone: form.customer_phone.value, name: form.customer_name.value, coupon: type === 'invoice' && $id('couponInput') ? $id('couponInput').value : '', seller_id: seller ? Number(seller.value) : {{ $isAdmin ? (int) ($bill?->seller_id ?: request()->integer('seller_id')) ?: 'null' : 'null' }} });
        if (body === askedFor || type !== 'invoice') return;
        askedFor = body;
        const mine = ++askNo;
        fetch(@json(route('subadmin.bills.estimate')), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form._token.value }, body })
            .then(r => { if (!r.ok) throw 0; return r.json(); }).then(a => {
                if (mine !== askNo) return;
                const say = (id, text, bad) => { const n = $id(id); if (!n) return; n.hidden = !text; n.textContent = text || ''; if (bad !== undefined) { n.classList.toggle('text-danger', bad); n.classList.toggle('text-success', !bad); } };
                say('commissionSay', a.commission ? (a.commission.waits ? 'টার্গেট পূরণ ও ' : '') + 'টাকা আদায় হলে আপনার কমিশন প্রায় ৳' + bn(a.commission.amount) + ' (' + bn(a.commission.percent) + '%)' : '');
                const c = a.customer, over = c && c.limit !== null && c.due >= c.limit;
                say('customerSay', c ? (c.due > 0 ? 'আগের বাকি ৳' + bn(c.due) : 'আগের কোনো বাকি নেই') + (c.limit !== null ? ' · বাকির সীমা ৳' + bn(Number(c.limit)) : '') : '', !!(over || (c && c.due > 0)));
                if (c) { if (!form.customer_org.value && c.org) form.customer_org.value = c.org; if (!form.customer_address.value && c.address) form.customer_address.value = c.address; if (!form.customer_name.value) form.customer_name.value = c.name; }
                const was = couponOff;
                couponOff = a.coupon && a.coupon.ok ? Number(a.coupon.discount) : 0;
                say('couponSay', a.coupon ? (a.coupon.ok ? 'কুপনে ছাড় ৳' + bn(couponOff) : a.coupon.message) : '', !!(a.coupon && !a.coupon.ok));
                points = a.points && a.points.value > 0 && a.points.left > 0 ? a.points : null;
                if ($id('pointsBox')) { $id('pointsBox').hidden = !points; if (points) $id('pointsBox').querySelector('label').textContent = bn(points.left) + ' পয়েন্ট আছে, ব্যবহার করুন (৳' + bn(points.left * points.value) + ' পর্যন্ত)'; }
                if (was !== couponOff || points) recalc();
            }).catch(() => { askedFor = ''; });
    }, 500);
}
['customer_phone', 'customer_name', 'coupon_code'].forEach(n => { const f = $id('billForm').elements[n]; f && f.addEventListener('change', ask); });
$id('billSeller') && $id('billSeller').addEventListener('change', ask);
$id('usePoints') && $id('usePoints').addEventListener('change', recalc);
$id('splitBox') && $id('splitBox').addEventListener('input', () => handleStatusChange(true));

$id('itemsBody').addEventListener('click', function (e) {
    const btn = e.target.closest('.remove-row-btn');
    if (!btn) return;
    if (this.querySelectorAll('.item-row').length <= 1) { alert('অন্তত একটি বই রাখুন।'); return; }
    btn.closest('.item-row').remove();
    recalc();
});

@if($bill)
// Today's price and offer for every catalogue line (rows typed by hand are left alone). Nothing is saved until "Save Bill".
$id('refreshPricesBtn').addEventListener('click', function () {
    const btn = this;
    const rows = [...document.querySelectorAll('#itemsBody .item-row')].filter(r => r.querySelector('.item-book-id').value);
    if (!rows.length) { alert('এই বিলে তালিকার কোনো বই নেই।'); return; }
    btn.disabled = true;
    fetch(searchUrl + '?ids=' + encodeURIComponent([...new Set(rows.map(r => r.querySelector('.item-book-id').value))].join(',')), { headers: { Accept: 'application/json' } })
        .then(r => r.json())
        .then(list => {
            const byId = Object.fromEntries(list.map(b => [String(b.id), b]));
            let changed = 0;
            rows.forEach(r => {
                const b = byId[r.querySelector('.item-book-id').value];
                if (!b) return;
                const p = r.querySelector('.item-price-input'), d = r.querySelector('.item-disc-input');
                const diff = num(p) !== Number(b.regular_price) || num(d) !== Number(b.discount_pct || 0);
                if (diff) { p.value = b.regular_price; d.value = b.discount_pct || 0; changed++; }
                r.classList.toggle('table-warning', diff);
            });
            recalc();
            alert(changed ? changed + 'টি দাম বদলেছে (হলুদ)। দেখে নিয়ে “বিল সংরক্ষণ” চাপুন।' : 'সব দাম হালনাগাদ আছে।');
        })
        .catch(() => alert('দাম আনা যায়নি। আবার চেষ্টা করুন।'))
        .finally(() => { btn.disabled = false; });
});
@endif

// one press, one bill
$id('billForm').addEventListener('submit', () => { setTimeout(() => { $id('submitBillBtn').disabled = true; }); });
window.addEventListener('pageshow', () => { $id('submitBillBtn').disabled = false; });

document.querySelectorAll('#itemsBody .item-row').forEach(attachAutocomplete);
updateDocType(document.querySelector('input[name="type"]:checked').value, true);
recalc();
</script>
@endpush
@endsection

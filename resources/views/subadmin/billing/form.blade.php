{{-- One form for a new bill and for editing. $bill: Bill|null, $sellers, $maxDiscount: float|null (null = no limit) --}}
@extends('layouts.app')

@section('title', $bill ? 'Edit ' . $bill->bill_no : 'New Bill')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1440px;">

    @include('seller.partials.header')

    <div style="max-width: 1180px;" class="mx-auto">

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible rounded-4 mb-4 shadow-sm border-0">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fas fa-circle-exclamation text-danger fs-5"></i>
                    <strong class="text-danger">Please fix the following errors:</strong>
                </div>
                <ul class="mb-0 ps-3 mt-1 small">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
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
        <form method="POST" action="{{ $bill ? route('subadmin.bills.update', $bill) : route('subadmin.bills.store') }}" id="billForm">
            @csrf
            @if($bill) @method('PUT') @endif

            {{-- ══ Top Section: Document Type & Subject Header ══ --}}
            <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white overflow-hidden">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                            <i class="fas fa-file-invoice fs-6"></i>
                        </div>
                        <div>
                            <h1 class="h5 fw-bold mb-0 text-dark">{{ $bill ? 'Edit ' . $bill->bill_no : 'New Bill' }}</h1>
                        </div>
                    </div>

                    {{-- Document Type Selector --}}
                    <div class="btn-group btn-group-sm p-1 bg-light rounded-pill border" role="group">
                        <input type="radio" class="btn-check" name="type" id="typeInvoice" value="invoice" 
                               @checked($currentType === 'invoice') onchange="updateDocType('invoice')">
                        <label class="btn btn-outline-primary rounded-pill px-3 fw-semibold border-0" for="typeInvoice">
                            <i class="fas fa-receipt me-1"></i> Invoice
                        </label>

                        <input type="radio" class="btn-check" name="type" id="typeChallan" value="challan" 
                               @checked($currentType === 'challan') onchange="updateDocType('challan')">
                        <label class="btn btn-outline-primary rounded-pill px-3 fw-semibold border-0" for="typeChallan">
                            <i class="fas fa-truck me-1"></i> Challan
                        </label>

                        <input type="radio" class="btn-check" name="type" id="typeQuotation" value="quotation" 
                               @checked($currentType === 'quotation') onchange="updateDocType('quotation')">
                        <label class="btn btn-outline-primary rounded-pill px-3 fw-semibold border-0" for="typeQuotation">
                            <i class="fas fa-file-lines me-1"></i> Quotation
                        </label>
                    </div>
                </div>

                <div class="card-body p-3 p-md-4">
                    {{-- Subject / Memo Scope Banner --}}
                    <div id="docTypeNotice" class="p-3 rounded-3 border mb-3 {{ $currentType === 'challan' ? 'bg-info-subtle border-info-subtle' : ($currentType === 'quotation' ? 'bg-warning-subtle border-warning-subtle' : 'bg-light border-primary-subtle') }}">
                        <div class="row g-2 align-items-center">
                            <div class="col-12 col-md-4">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-hashtag text-primary me-1"></i>Bill / Ref No:
                                </label>
                                <input type="text" name="bill_no" id="billNoInput" class="form-control form-control-sm fw-bold font-monospace bg-white" 
                                       maxlength="60" value="{{ old('bill_no', $bill->bill_no ?? $suggestedNo) }}" @readonly($bill)>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-calendar-alt text-primary me-1"></i>Date:
                                </label>
                                <input type="date" name="bill_date" class="form-control form-control-sm bg-white" 
                                       max="{{ date('Y-m-d') }}" value="{{ old('bill_date', ($bill?->bill_date ?? now())->format('Y-m-d')) }}">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-bookmark text-primary me-1"></i>Reference No:
                                </label>
                                <input type="text" name="reference_no" class="form-control form-control-sm bg-white" 
                                       placeholder="REF-2026-01" value="{{ $val('reference_no') }}">
                            </div>
                            <div class="col-12 mt-2">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    <i class="fas fa-heading text-primary me-1"></i>Subject / Description:
                                </label>
                                <input type="text" name="subject" id="docSubjectInput" class="form-control form-control-sm bg-white" 
                                       placeholder="Book supply and delivery..." value="{{ $val('subject') }}">
                            </div>
                        </div>
                    </div>

                    @if($sellers)
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark mb-1" for="billSeller">Bill for seller</label>
                            <select name="seller_id" id="billSeller" class="form-select form-select-sm">
                                @foreach($sellers as $id => $name)<option value="{{ $id }}" @selected((int) old('seller_id', request('seller_id', auth()->id())) === $id)>{{ $name }}{{ $id === auth()->id() ? ' (me)' : '' }}</option>@endforeach
                            </select>
                        </div>
                    @endif

                    {{-- Customer & Client Details --}}
                    <div class="p-3 bg-white rounded-3 border">
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2 border-bottom pb-2">
                            
                            <span>Customer Information</span>
                        </h6>
                        <div class="row g-3">
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">Customer Name <span class="text-danger">*</span></label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-user text-muted"></i></span>
                                    <input type="text" name="customer_name" class="form-control" value="{{ $val('customer_name') }}" required placeholder="Customer Name">
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">Organization (Optional)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-building text-muted"></i></span>
                                    <input type="text" name="customer_org" class="form-control" value="{{ $val('customer_org') }}" placeholder="Organization / Library">
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">Designation (Optional)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-id-badge text-muted"></i></span>
                                    <input type="text" name="customer_designation" class="form-control" value="{{ $val('customer_designation') }}" placeholder="Designation">
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">Phone</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-phone text-muted"></i></span>
                                    <input type="tel" name="customer_phone" class="form-control" value="{{ $val('customer_phone') }}" placeholder="01XXXXXXXXX">
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">Email (Optional)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-envelope text-muted"></i></span>
                                    <input type="email" name="customer_email" class="form-control" value="{{ $val('customer_email') }}" placeholder="customer@mail.com">
                                </div>
                            </div>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <label class="form-label small fw-semibold">Delivery Address</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-map-marker-alt text-muted"></i></span>
                                    <input type="text" name="customer_address" class="form-control" value="{{ $val('customer_address') }}" placeholder="Address, City">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ══ Items Section: Books Table & Live Search ══ --}}
            <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="fw-bold mb-0 text-dark">
                            Items Table
                        </h5>
                    </div>
                    <div class="d-flex gap-2">
                        @if($bill)<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="refreshPricesBtn" title="Put today's price and offer on every catalogue book">Today's prices</button>@endif
                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" id="addItemBtn"><i class="fas fa-plus me-1"></i> Add Item</button>
                    </div>
                </div>

                <div class="card-body p-3 p-md-4">
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0 sb-items" id="itemsTable" data-no-wrap data-rsp="off">
                            <thead class="table-light text-center small text-muted text-uppercase">
                                <tr>
                                    <th style="width: 45px;">#</th>
                                    <th style="min-width: 280px;" class="text-start">Book Title & Details <span class="text-danger">*</span></th>
                                    <th style="width: 170px;" class="text-start">Author</th>
                                    <th style="width: 100px;">Qty <span class="text-danger">*</span></th>
                                    <th style="width: 125px;">Unit Price (৳) <span class="text-danger">*</span></th>
                                    <th style="width: 110px;">Discount (%)</th>
                                    <th style="width: 135px;" class="text-end">Total (৳)</th>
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
                            
                            <span>Notes & Terms</span>
                        </h6>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Notes (Optional):</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="3" 
                                      placeholder="Additional notes...">{{ $val('notes') }}</textarea>
                        </div>
                        <div>
                            <label class="form-label small fw-semibold">Terms & Conditions (Optional):</label>
                            <textarea name="terms_conditions" class="form-control form-control-sm" rows="3" 
                                      placeholder="Terms & Conditions...">{{ $val('terms_conditions', '1. Sold books are non-refundable. Defective books are exchangeable within 7 days.') }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Right: Pricing, Discount, Advance Paid & Due Calculation --}}
                <div class="col-12 col-lg-6">
                    <div class="card border-0 shadow-sm rounded-4 p-3 p-md-4 bg-white">
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center justify-content-between border-bottom pb-2">
                            <span>Financial Summary</span>
                            <span class="badge bg-success-subtle text-success border">Summary</span>
                        </h6>

                        {{-- Calculation Rows --}}
                        <div class="d-flex flex-column gap-2 mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted small">Subtotal:</span>
                                <span class="fw-bold text-dark font-monospace" id="subtotalDisplay">৳ 0.00</span>
                            </div>

                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted small">Item Discounts:</span>
                                <span class="fw-bold text-danger font-monospace" id="itemDiscountDisplay">- ৳ 0.00</span>
                            </div>

                            {{-- Overall / Special Discount Box --}}
                            <div class="p-2.5 bg-light rounded-3 border">
                                <div class="d-flex justify-content-between align-items-center mb-1.5">
                                    <label class="form-label small fw-bold text-dark mb-0">Special Discount:</label>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <input type="radio" class="btn-check" name="special_discount_type" id="spec_type_percent" value="percent" @checked($specialType === 'percent') onchange="recalc()">
                                        <label class="btn btn-outline-primary py-0 px-2" for="spec_type_percent" style="font-size: 11px;">Percent (%)</label>

                                        <input type="radio" class="btn-check" name="special_discount_type" id="spec_type_fixed" value="fixed" @checked($specialType === 'fixed') onchange="recalc()">
                                        <label class="btn btn-outline-primary py-0 px-2" for="spec_type_fixed" style="font-size: 11px;">Fixed (৳)</label>
                                    </div>
                                </div>
                                <div class="input-group input-group-sm mb-1.5">
                                    <input type="number" step="0.01" min="0" id="specialDiscountInput" name="special_discount_value" 
                                           class="form-control fw-bold" value="{{ $specialValue + 0 }}" placeholder="0" oninput="recalc()">
                                    <span class="input-group-text bg-white fw-bold" id="specialDiscountUnit">%</span>
                                </div>
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <span class="small text-muted me-1" style="font-size: 10.5px;">Quick %:</span>
                                    @foreach(array_filter([5, 10, 15, 20, 25, 30, 40, 50], fn ($p) => $maxDiscount === null || $p <= $maxDiscount) as $preset)
                                        <button type="button" class="btn btn-outline-secondary btn-xs py-0 px-1.5" 
                                                style="font-size: 10px;" onclick="applySpecialDiscount({{ $preset }})">
                                            {{ $preset }}%
                                        </button>
                                    @endforeach
                                    <button type="button" class="btn btn-outline-danger btn-xs py-0 px-1.5 ms-auto" 
                                            style="font-size: 10px;" onclick="applySpecialDiscount(0)">0%</button>
                                </div>
                            </div>

                            @if($maxDiscount !== null)<p class="small text-muted mb-0">Up to {{ $maxDiscount + 0 }}% off the printed price.</p>@endif

                            <div class="d-flex justify-content-between align-items-center">
                                <label class="text-muted small" for="taxInput">VAT (৳):</label>
                                <input type="number" step="0.01" min="0" name="tax" id="taxInput" class="form-control form-control-sm text-end" style="max-width: 130px" value="{{ old('tax', (float) ($bill->tax ?? 0)) }}" oninput="recalc()">
                            </div>

                            <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                <span class="fw-bold text-dark fs-6">Grand Total:</span>
                                <span class="fw-bold text-primary fs-5 font-monospace" id="grandTotalDisplay">৳ 0.00</span>
                            </div>

                            @if($received > 0)
                                {{-- money already received is changed from the payment list on the bill, not here --}}
                                <input type="hidden" name="payment_method" value="{{ $bill->payment_method ?: 'cash' }}">
                                <input type="hidden" name="payment_status" value="partial">
                                <div class="d-flex justify-content-between pt-2 border-top"><span class="text-success small fw-bold">Received</span><b class="text-success">৳ {{ number_format($received, 2) }}</b></div>
                                <p class="small text-muted mb-0">Payments are added or undone on the bill page.</p>
                            @else
                            @php
                                $payMethod = old('payment_method', $bill->payment_method ?? 'cash');
                                $payStatus = old('payment_status', $bill ? 'unpaid' : 'paid');
                            @endphp
                            {{-- Payment Details --}}
                            <div class="row g-2 pt-2 border-top" data-pay>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Payment Method</label>
                                    <select name="payment_method" class="form-select form-select-sm" required>
                                        <option value="cash" @selected($payMethod==='cash')>Cash</option>
                                        <option value="bkash" @selected($payMethod==='bkash')>bKash</option>
                                        <option value="nagad" @selected($payMethod==='nagad')>Nagad</option>
                                        <option value="card" @selected($payMethod==='card')>Bank / Card</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Payment Status</label>
                                    <select name="payment_status" id="paymentStatusSelect" class="form-select form-select-sm" required onchange="handleStatusChange()">
                                        <option value="paid" @selected($payStatus==='paid')>Paid</option>
                                        <option value="unpaid" @selected($payStatus==='unpaid')>Unpaid</option>
                                        <option value="partial" @selected($payStatus==='partial')>Partial</option>
                                    </select>
                                </div>
                            </div>

                            {{-- Paid & Due Amount Inputs --}}
                            <div class="row g-2 pt-1" data-pay>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-success mb-1">Paid Amount (৳):</label>
                                    <input type="number" step="0.01" min="0" name="paid_amount" id="paidAmountInput" 
                                           class="form-control form-control-sm fw-bold border-success text-success" 
                                           value="{{ old('paid_amount', $bill ? 0 : '') }}" placeholder="0.00" oninput="handlePaidInput()">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-danger mb-1">Due Amount (৳):</label>
                                    <input type="number" step="0.01" min="0" name="due_amount" id="dueAmountInput" 
                                           class="form-control form-control-sm fw-bold border-danger text-danger bg-light" 
                                           value="{{ old('due_amount', 0) }}" readonly>
                                </div>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- ══ Submit Action Bar ══ --}}
            <div class="card border-0 shadow-sm rounded-4 bg-white mb-5">
                <div class="card-body p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <a href="{{ $bill ? route('subadmin.bills.show', $bill) : route('subadmin.bills.index') }}" class="btn btn-outline-secondary rounded-pill px-4">
                        <i class="fas fa-arrow-left me-1"></i> Back
                    </a>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="s3d-btn s3d-btn--green" id="submitBillBtn">
                            Save Bill
                        </button>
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
<script>
let rowIndex = document.querySelectorAll('#itemsBody .item-row').length;
const searchUrl = "{{ route('subadmin.books.search') }}";
const $id = id => document.getElementById(id);
const taka = n => '৳ ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = el => parseFloat(el.value) || 0;
let grandTotal = 0;

function updateDocType(type, start) {
    const look = { challan: ['CH', 'bg-info-subtle border-info-subtle'], quotation: ['QUO', 'bg-warning-subtle border-warning-subtle'], invoice: ['BILL', 'bg-light border-primary-subtle'] }[type];
    $id('docTypeNotice').className = 'p-3 rounded-3 border mb-3 ' + look[1];
    if (!start && !$id('billNoInput').readOnly) $id('billNoInput').value = $id('billNoInput').value.replace(/^(BILL|CH|QUO)-/, look[0] + '-');
    // a challan or a quotation takes no money
    document.querySelectorAll('[data-pay]').forEach(el => { el.hidden = type !== 'invoice'; });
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
        const line = Math.max(0, raw - Math.round(raw * num(row.querySelector('.item-disc-input'))) / 100);
        subtotal += raw;
        net += line;
        row.querySelector('.item-line-total').textContent = taka(line);
    });
    const isPercent = $id('spec_type_percent').checked;
    $id('specialDiscountUnit').textContent = isPercent ? '%' : '৳';
    const special = num($id('specialDiscountInput'));
    const off = isPercent ? Math.round(net * Math.min(100, special)) / 100 : Math.min(net, special);
    grandTotal = Math.round(Math.max(0, net - off + num($id('taxInput'))) * 100) / 100;

    $id('subtotalDisplay').textContent = taka(subtotal);
    $id('itemDiscountDisplay').textContent = '- ' + taka(subtotal - net + off);
    $id('grandTotalDisplay').textContent = taka(grandTotal);
    handleStatusChange(true);
}

/** keep: the amount typed for a part payment stays */
function handleStatusChange(keep) {
    const status = $id('paymentStatusSelect'), paid = $id('paidAmountInput');
    if (!status) return;
    if (status.value === 'paid') paid.value = grandTotal.toFixed(2);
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
    title.addEventListener('input', function () {
        clearTimeout(timer);
        bookId.value = '';   // typed over: no longer the book that was picked
        const query = this.value.trim();
        if (!query) { menu.classList.remove('show'); return; }
        timer = setTimeout(() => {
            const mine = ++asked;
            fetch(searchUrl + '?q=' + encodeURIComponent(query), { headers: { Accept: 'application/json' } })
                .then(r => r.json())
                .then(list => {
                    if (mine !== asked) return;
                    if (!list.length) { note('No match. It will be added as typed.'); return; }
                    menu.replaceChildren(...list.map(b => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'dropdown-item sb-hit';
                        const left = document.createElement('span'), right = document.createElement('span');
                        left.append(Object.assign(document.createElement('b'), { textContent: b.title }), Object.assign(document.createElement('small'), { textContent: (b.author_name || 'আইডিয়া প্রকাশন') + ' · Stock ' + b.stock_quantity }));
                        right.append(Object.assign(document.createElement('b'), { textContent: '৳' + b.selling_price }), Object.assign(document.createElement('small'), { textContent: b.discount_pct > 0 ? b.discount_pct + '% off' : '' }));
                        btn.append(left, right);
                        btn.addEventListener('click', () => pick(b));
                        return btn;
                    }));
                    menu.classList.add('show');
                })
                .catch(() => note('Could not load the books. Try again.'));
        }, 250);
    });
    document.addEventListener('click', e => { if (!row.contains(e.target)) menu.classList.remove('show'); });
}

$id('addItemBtn').addEventListener('click', function () {
    $id('itemsBody').insertAdjacentHTML('beforeend', $id('rowTemplate').innerHTML.replace(/__INDEX__/g, rowIndex++));
    const row = $id('itemsBody').lastElementChild;
    attachAutocomplete(row);
    recalc();
    row.querySelector('.item-title-input').focus();
});

$id('itemsBody').addEventListener('click', function (e) {
    const btn = e.target.closest('.remove-row-btn');
    if (!btn) return;
    if (this.querySelectorAll('.item-row').length <= 1) { alert('Keep at least one item.'); return; }
    btn.closest('.item-row').remove();
    recalc();
});

@if($bill)
// Today's price and offer for every catalogue line (rows typed by hand are left alone). Nothing is saved until "Save Bill".
$id('refreshPricesBtn').addEventListener('click', function () {
    const btn = this;
    const rows = [...document.querySelectorAll('#itemsBody .item-row')].filter(r => r.querySelector('.item-book-id').value);
    if (!rows.length) { alert('There is no catalogue book on this bill.'); return; }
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
            alert(changed ? changed + ' line(s) changed (yellow). Check them, then press Save Bill.' : 'All prices are up to date.');
        })
        .catch(() => alert('Could not load the prices. Try again.'))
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

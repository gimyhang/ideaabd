@extends('layouts.admin')

{{-- An order taken by phone. Data: OrderToolsController::create; the picker asks admin.ecommerce-orders.items. --}}

@section('title', 'নতুন অর্ডার')
@section('heading', 'নতুন অর্ডার লিখুন')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.ecommerce-orders') }}">অনলাইন অর্ডার</a></li>
    <li class="breadcrumb-item active">নতুন</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-orders.css') }}?v={{ @filemtime(public_path('css/admin-orders.css')) }}">
@endpush

@section('content')
<form method="POST" action="{{ route('admin.ecommerce-orders.store') }}" class="op row g-3" id="newOrderForm" data-items-url="{{ route('admin.ecommerce-orders.items') }}">
    @csrf
    <input type="hidden" name="items" value="{{ old('items', '[]') }}">
    <div class="col-lg-7">
        <div class="op-card p-3">
            <label class="op-label" for="noSearch">পণ্য খুঁজুন</label>
            <input type="search" id="noSearch" class="form-control" placeholder="বই বা পণ্যের নাম, কোড, ISBN" autocomplete="off">
            <div class="list-group mt-1" id="noFound" aria-live="polite"></div>
            <div class="table-responsive mt-3"><table class="op-table"><thead><tr><th>পণ্য</th><th>দাম</th><th>সংখ্যা</th><th class="text-end">মোট</th><th></th></tr></thead><tbody id="noLines"></tbody></table></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="op-card p-3">
            <div class="row g-2">
                <div class="col-sm-6"><label class="op-label" for="noName">নাম</label><input id="noName" name="customer_name" class="form-control" value="{{ old('customer_name') }}" maxlength="255" required></div>
                <div class="col-sm-6"><label class="op-label" for="noPhone">মোবাইল</label><input id="noPhone" name="customer_phone" class="form-control" inputmode="numeric" value="{{ old('customer_phone') }}" maxlength="20" required></div>
                <div class="col-12"><label class="op-label" for="noAddress">ঠিকানা</label><textarea id="noAddress" name="customer_address" class="form-control" rows="2" required>{{ old('customer_address') }}</textarea></div>
                <div class="col-sm-6"><label class="op-label" for="noArea">এলাকা</label>
                    <select id="noArea" name="district" class="form-select">@foreach(\App\Support\OrderFilters::AREAS as $k => $w)<option value="{{ $k }}" @selected(old('district', 'outside') === $k)>{{ $w }}</option>@endforeach</select></div>
                <div class="col-sm-6"><label class="op-label" for="noShip">ডেলিভারি খরচ</label><input id="noShip" name="shipping_cost" type="number" min="0" step="1" class="form-control" value="{{ old('shipping_cost') }}" placeholder="নিয়ম মতো"></div>
                <div class="col-sm-6"><label class="op-label" for="noCoupon">কুপন</label><input id="noCoupon" name="coupon_code" class="form-control text-uppercase" value="{{ old('coupon_code') }}" maxlength="50"></div>
                <div class="col-sm-6"><label class="op-label" for="noOff">বাড়তি ছাড় (৳)</label><input id="noOff" name="extra_discount" type="number" min="0" step="1" class="form-control" value="{{ old('extra_discount') }}"></div>
                <div class="col-sm-6"><label class="op-label" for="noPay">পেমেন্ট</label><select id="noPay" name="payment_method" class="form-select">@foreach($methods as $k => $w)<option value="{{ $k }}" @selected(old('payment_method') === $k)>{{ $w }}</option>@endforeach</select></div>
                <div class="col-sm-6"><label class="op-label" for="noTrx">লেনদেন নম্বর</label><input id="noTrx" name="transaction_id" class="form-control text-uppercase" value="{{ old('transaction_id') }}" maxlength="100"></div>
                <div class="col-sm-6"><label class="op-label" for="noPaid">এখন পাওয়া টাকা</label><div class="op-amount"><input id="noPaid" name="paid_amount" type="number" min="0" step="0.01" class="form-control mb-0" value="{{ old('paid_amount') }}"><button type="button" class="btn btn-outline-success" id="noFull">পুরো</button></div></div>
                <div class="col-sm-6"><label class="op-label" for="noMail">ই-মেইল</label><input id="noMail" name="customer_email" type="email" class="form-control" value="{{ old('customer_email') }}"></div>
                <div class="col-12"><label class="op-label" for="noNote">নোট</label><input id="noNote" name="note" class="form-control" value="{{ old('note') }}" maxlength="500"></div>
            </div>
            <p class="op-error" id="noStop" role="alert" hidden></p>
            <label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="notify_customer" value="1" checked> <span class="form-check-label">গ্রাহককে এসএমএসে অর্ডার নম্বর পাঠান</span></label>
            <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top"><span>মোট <strong class="fs-5" id="noTotal">৳০</strong></span><button class="btn btn-primary px-4" id="noGo">অর্ডার তৈরি করুন</button></div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-order-new.js') }}?v={{ @filemtime(public_path('js/admin-order-new.js')) }}" defer></script>
@endpush

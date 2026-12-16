@extends('layouts.admin')

@section('title', 'নতুন কনসাইনমেন্ট')
@section('heading', 'নতুন কনসাইনমেন্ট')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.consignments.index') }}">কনসাইনমেন্ট</a></li>
    <li class="breadcrumb-item active" aria-current="page">নতুন</li>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2" style="max-width: 980px;">
    @if($errors->any())
        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.consignments.store') }}" id="cgForm">
        @csrf
        <div class="cg-card p-3 p-md-4 mb-3">
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small text-muted mb-1" for="cgParty">দোকান / প্রতিষ্ঠান</label>
                    <input name="party_name" id="cgParty" class="form-control" list="cgParties" value="{{ old('party_name') }}" required autocomplete="off">
                    <datalist id="cgParties">
                        @foreach($parties as $p)
                            <option value="{{ $p->party_name }}" data-phone="{{ $p->party_phone }}" data-address="{{ $p->party_address }}" data-commission="{{ $p->commission_percent }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted mb-1" for="cgPhone">ফোন</label>
                    <input name="party_phone" id="cgPhone" class="form-control" value="{{ old('party_phone') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1" for="cgDate">তারিখ</label>
                    <input type="date" name="sent_date" id="cgDate" class="form-control" value="{{ old('sent_date', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted mb-1" for="cgCommission">কমিশন %</label>
                    <input type="number" name="commission_percent" id="cgCommission" class="form-control text-end" min="0" max="90" step="0.5" value="{{ old('commission_percent', 25) }}" required>
                </div>
                <div class="col-12">
                    <input name="party_address" id="cgAddress" class="form-control" placeholder="ঠিকানা (ঐচ্ছিক)" value="{{ old('party_address') }}">
                </div>
            </div>
        </div>

        <div class="cg-card p-3 p-md-4 mb-3">
            <div class="position-relative mb-3">
                <input type="search" id="cgFind" class="form-control" placeholder="বই খুঁজে যোগ করুন — নাম, লেখক বা ISBN" autocomplete="off" data-url="{{ route('admin.books.scan.lookup') }}">
                <div id="cgFound" class="list-group position-absolute w-100 shadow-sm" style="z-index: 10;" hidden></div>
            </div>
            <table class="table cg-table">
                <thead><tr><th>বই</th><th class="text-end" style="width: 130px;">মুদ্রিত মূল্য</th><th class="text-end" style="width: 110px;">কপি</th><th style="width: 40px;"></th></tr></thead>
                <tbody id="cgRows"></tbody>
                <tfoot><tr><td class="text-muted small" id="cgEmpty">এখনও কোনো বই যোগ হয়নি</td><td class="cg-num fw-bold" id="cgSumValue"></td><td class="cg-num fw-bold" id="cgSumQty"></td><td></td></tr></tfoot>
            </table>
            <textarea name="note" class="form-control mt-2" rows="2" placeholder="নোট (ঐচ্ছিক)">{{ old('note') }}</textarea>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('admin.consignments.index') }}" class="btn btn-light border">বাতিল</a>
            <button type="submit" class="btn btn-dark px-4 fw-semibold">পাঠান (স্টক থেকে কমবে)</button>
        </div>
    </form>
</div>

<script src="{{ asset('js/extracted/admin-consignments-create.js') }}"></script>
@endsection

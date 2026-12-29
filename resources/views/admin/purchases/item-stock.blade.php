@extends('layouts.admin')

@push('styles')
@include('admin.accounting._modern')
<link rel="stylesheet" href="{{ asset('css/purchases-items.css') }}?v={{ @filemtime(public_path('css/purchases-items.css')) ?: 1 }}">
<script src="{{ asset('js/purchases-items.js') }}?v={{ @filemtime(public_path('js/purchases-items.js')) ?: 1 }}" defer></script>
@endpush

@section('title', 'পণ্য ক্রয়')
@section('heading', 'পণ্য ক্রয়')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">ক্রয়</a></li>
    <li class="breadcrumb-item active" aria-current="page">পণ্য ক্রয়</li>
@endsection

@section('actions')
    <a href="{{ route('admin.purchases.stationery') }}" class="btn btn-primary btn-sm">স্টেশনারি</a>
    <a href="{{ route('admin.purchases.electronics') }}" class="btn btn-primary btn-sm">ইলেকট্রনিক্স</a>
    <a href="{{ route('admin.purchases.appliance') }}" class="btn btn-primary btn-sm">যন্ত্রপাতি</a>
    <a href="{{ route('admin.purchases.grocery') }}" class="btn btn-primary btn-sm">গ্রোসারি</a>
@endsection

@section('content')
<section class="card pi-card p-0 pi-stock" id="piStock" data-url="{{ route('admin.purchases.items.stock-list') }}" data-merge="{{ route('admin.purchases.items.merge') }}" data-type="{{ $type }}" data-csrf="{{ csrf_token() }}">
    <div class="pi-toolbar">
        <h3 class="pi-h">মজুদ <span class="pi-live"><span class="pi-dot"></span> <span id="piStockAt">live</span></span></h3>
        <form class="pi-filter" id="piStockFilter" onsubmit="return false">
            <input type="hidden" name="category_id" value="{{ request('category_id') }}">
            <select name="type" class="form-select" aria-label="ধরন">
                <option value="">সব ধরন</option>
                @foreach ($types as $k => $label)<option value="{{ $k }}" @selected($type === $k)>{{ $label }}</option>@endforeach
            </select>
            <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="নাম / SKU / ব্র্যান্ড" aria-label="স্টক খুঁজুন">
            <label class="iv-check"><input type="checkbox" name="low" value="1" @checked(request()->boolean('low'))> কম</label>
        </form>
    </div>
    <div id="piStockBody">@include('admin.purchases.partials.item-stock-list')</div>
</section>
@endsection

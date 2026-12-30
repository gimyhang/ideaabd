@extends('layouts.admin')

@section('title', 'পণ্য স্টক')
@section('heading', 'পণ্য স্টক')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">ক্রয়</a></li>
    <li class="breadcrumb-item active" aria-current="page">পণ্য স্টক</li>
@endsection

@section('actions')
    @include('admin.purchases.partials.new-bill', ['shop' => true])
    <div class="dropdown">
        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
        <ul class="dropdown-menu dropdown-menu-end">
            @foreach($types as $k => $v)<li><a class="dropdown-item" href="{{ route('admin.purchases.' . $k, ['low' => 1]) }}">কমে যাওয়া {{ $v }} কিনুন</a></li>@endforeach
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="{{ route('admin.products.index') }}">দোকানের সব পণ্য</a></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.items.stock') }}" data-pi-link="all=1&print=1">তালিকা প্রিন্ট</a></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.items.stock', ['export' => 'csv']) }}" data-pi-link="export=csv">CSV ডাউনলোড</a></li>
            <li><button type="button" class="dropdown-item" data-sl-copy-table="#itemTable">তালিকা কপি</button></li>
        </ul>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/supplier-ledger.css') }}?v={{ @filemtime(public_path('css/supplier-ledger.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('css/purchases-items.css') }}?v={{ @filemtime(public_path('css/purchases-items.css')) ?: 1 }}">
@endpush

@section('content')
<div class="sl">
    @include('admin.purchases.partials.menu')
    <div class="sl-print-head"><strong>পণ্য স্টক{{ $type ? ': ' . $types[$type] : '' }}</strong><span>{{ \App\Support\Bn::date(now()) }}</span></div>
    <div id="piStock" data-url="{{ route('admin.purchases.items.stock-list') }}" data-page="{{ route('admin.purchases.items.stock') }}">
        @include('admin.purchases.partials.item-stock-filter', ['one' => false])
        <div id="piStockBody" aria-live="polite">@include('admin.purchases.partials.item-stock-list')</div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/supplier-ledger.js') }}?v={{ @filemtime(public_path('js/supplier-ledger.js')) ?: 1 }}" defer></script>
    <script src="{{ asset('js/purchases-items.js') }}?v={{ @filemtime(public_path('js/purchases-items.js')) ?: 1 }}" defer></script>
@endpush

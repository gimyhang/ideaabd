@extends('layouts.admin')

@section('title', $seller->name . ' — আয়-ব্যয়')
@section('heading', $seller->name . ' — আয়-ব্যয়')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.seller-ledger.index') }}" class="text-decoration-none">সেলার আয়-ব্যয়</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $seller->name }}</li>
@endsection

@section('content')
    <p class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary btn-sm rounded-pill" href="{{ route('admin.seller-ledger.index') }}">সব সেলার</a>
        <a class="btn btn-success btn-sm rounded-pill" href="{{ route('admin.registrations.pay', [$seller, 'month' => $month ?? now()->format('Y-m')]) }}">বেতন ও পরিশোধ</a>
        @if(!$seller->trashed())<a class="btn btn-outline-secondary btn-sm rounded-pill" href="{{ route('admin.registrations.show', $seller) }}">আবেদন ও তথ্য</a>@endif
        <a class="btn btn-outline-primary btn-sm rounded-pill" href="{{ route('subadmin.dashboard', ['seller_id' => $seller->id]) }}">সেলার ড্যাশবোর্ড</a>
    </p>
    @include('partials.seller-ledger', ['admin' => true])
@endsection

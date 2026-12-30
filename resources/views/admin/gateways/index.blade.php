@extends('layouts.admin')

{{-- Money by the way it came. Data: GatewayReportController::index. Look: public/css/admin-orders.css --}}

@section('title', 'কোন পথে কত টাকা')
@section('heading', 'কোন পথে কত টাকা')

@section('breadcrumb')
    <li class="breadcrumb-item active">কোন পথে কত টাকা</li>
@endsection

@section('actions')
    <a href="{{ route('admin.gateway-reports', ['export' => 1] + request()->except('page')) }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">এক্সেলে নামান</a>
    @if(auth()->user()->isAdmin())<a href="{{ route('admin.payments.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">পেমেন্ট গেটওয়ে</a>@endif
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-orders.css') }}?v={{ @filemtime(public_path('css/admin-orders.css')) }}">
@endpush

@php
    $taka = fn ($v) => '৳' . \App\Support\Bn::num(round((float) $v));
    $num = fn ($v) => \App\Support\Bn::num((int) $v);
    $link = fn (array $q) => route('admin.gateway-reports', array_filter(array_merge(request()->only(['from_date', 'to_date']), $q)));
    $filtered = request()->hasAny(['search', 'gateway', 'status', 'from_date', 'to_date']);
@endphp

@section('content')
<div class="op">
    <div class="op-stats">
        <a class="op-stat" href="{{ $link([]) }}"><span>মোট পাওয়া</span><strong class="text-success">{{ \App\Support\Bn::text($taka(array_sum(array_column($ways, 'got')))) }}</strong><span>বাকি {{ \App\Support\Bn::text($taka(array_sum(array_column($ways, 'due')))) }}</span></a>
        @foreach($ways as $k => $w)
            <a class="op-stat" href="{{ $link(['gateway' => $k]) }}"><span>{{ \App\Support\OrderPayment::word($k) }}</span><strong>{{ $taka($w['got']) }}</strong><span>{{ $num($w['n']) }}টি অর্ডার{{ $w['due'] > 0 ? ', বাকি ' . $taka($w['due']) : '' }}</span></a>
        @endforeach
    </div>
    <p class="op-sub mb-3">বাতিল, ফেরত ও টাকা ফেরত দেওয়া অর্ডার এই যোগফলে নেই। আংশিক পাওয়া টাকাও ধরা হয়েছে।</p>

    <div class="op-card">
        <form action="{{ route('admin.gateway-reports') }}" method="GET" class="op-filters">
            <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="অর্ডার নম্বর, TrxID, নাম বা ফোন" aria-label="খুঁজুন">
            <select name="gateway" class="form-select" aria-label="কোন পথে" onchange="this.form.submit()">
                <option value="">সব পথ</option>
                @foreach(\App\Support\OrderPayment::ALL_METHODS as $k => $w)<option value="{{ $k }}" @selected($gateway === $k)>{{ $w }}</option>@endforeach
            </select>
            <select name="status" class="form-select" aria-label="টাকার অবস্থা" onchange="this.form.submit()">
                <option value="">সব অবস্থা</option>
                @foreach(\App\Support\OrderPayment::STATES as $k => $w)<option value="{{ $k }}" @selected($state === $k)>{{ $w }}</option>@endforeach
            </select>
            <span class="op-range"><input type="date" name="from_date" value="{{ request('from_date') }}" class="form-control" aria-label="যে তারিখ থেকে"><span>থেকে</span><input type="date" name="to_date" value="{{ request('to_date') }}" class="form-control" aria-label="যে তারিখ পর্যন্ত"></span>
            <button class="btn btn-primary">খুঁজুন</button>
            @if($filtered)<a href="{{ route('admin.gateway-reports') }}" class="btn btn-link text-decoration-none px-1">মুছুন</a>@endif
        </form>
        <div class="table-responsive">
            <table class="op-table">
                <thead><tr><th>অর্ডার</th><th>গ্রাহক</th><th>কোন পথে</th><th class="text-end">টাকা</th><th>টাকার অবস্থা</th></tr></thead>
                <tbody>
                @forelse($orders as $o)
                    @php
                        $st = \App\Support\OrderPayment::state($o);
                        $off = $st === 'due' && in_array($o->status, \App\Support\OrderEffects::DEAD, true);
                    @endphp
                    <tr class="op-row">
                        <td data-label="অর্ডার"><a class="op-no" href="{{ route('admin.ecommerce-orders', ['search' => $o->order_number]) }}">#{{ $o->order_number ?: $o->id }}</a><div class="op-sub">@bn($o->created_at?->format('d/m/Y')) · {{ $o->statusWord() }}</div></td>
                        <td data-label="গ্রাহক">{{ $o->customer_name }}<div class="op-sub">{{ $o->customer_phone }}</div></td>
                        <td data-label="পেমেন্ট">{{ \App\Support\OrderPayment::word($o->payment_method) }}@if($o->transaction_id)<div class="op-trx">{{ $o->transaction_id }}</div>@endif</td>
                        <td class="op-money"><strong>{{ \App\Support\Bn::text($taka($o->total_amount)) }}</strong>@if($st === 'partial')<div class="op-sub">পেয়েছি {{ $taka($o->amountPaid()) }}</div>@endif</td>
                        <td data-label="অবস্থা"><span class="op-pay op-pay--{{ $st }}" style="cursor:default">{{ $off ? 'নিতে হবে না' : \App\Support\OrderPayment::STATES[$st] }}</span></td>
                    </tr>
                @empty
                    <tr class="op-empty"><td colspan="5"><strong>কিছু পাওয়া যায়নি</strong>@if($filtered)<a href="{{ route('admin.gateway-reports') }}">সব দেখুন</a>@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($orders->hasPages())<div class="op-foot"><span>{{ \App\Support\Bn::text($num($orders->firstItem())) }}–{{ \App\Support\Bn::text($num($orders->lastItem())) }} / {{ \App\Support\Bn::text($num($orders->total())) }}</span>{{ $orders->links('pagination::bootstrap-5') }}</div>@endif
    </div>
</div>
@endsection

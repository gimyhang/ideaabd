@extends('layouts.admin')

{{-- Two tabs: how the shop takes money (App\Support\PayGateways) and the list of payments. Each is its own form. --}}

@section('title', 'পেমেন্ট গেটওয়ে')
@section('heading', $list ? 'টাকার তালিকা' : 'পেমেন্ট গেটওয়ে')

@section('breadcrumb')
    <li class="breadcrumb-item active">পেমেন্ট গেটওয়ে</li>
@endsection

@section('actions')
    <a href="{{ route('admin.gateway-reports') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">কোন পথে কত টাকা</a>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-orders.css') }}?v={{ @filemtime(public_path('css/admin-orders.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-payments.css') }}?v={{ @filemtime(public_path('css/admin-payments.css')) }}">
@endpush

@php
    $taka = fn ($v) => '৳' . \App\Support\Bn::num(round((float) $v));
    $num = fn ($v) => \App\Support\Bn::num((int) $v);
    $url = fn (array $q = []) => route('admin.payments.index', ['tab' => 'trx'] + $q);
    $was = fn (string $gw, string $k) => old("g.$gw.$k", $g[$gw][$k] ?? '');
    $kinds = array_map(fn ($a) => $a[0] . ' (' . $a[1] . ')', \App\Support\CartPricing::ACCOUNTS);
@endphp

@section('content')
<div class="op pg">
    <div class="op-stats pg-stats">
        <a class="op-stat" href="{{ $url(['payment' => 'paid']) }}"><span>টাকা পাওয়া গেছে</span><strong class="text-success">{{ $taka($stats['got']) }}</strong></a>
        <a class="op-stat {{ $stats['verify'] ? 'is-warn' : '' }}" href="{{ $url(['payment' => 'verify']) }}"><span>TrxID মেলানো বাকি</span><strong>{{ $num($stats['verify']) }}টি</strong></a>
        <a class="op-stat" href="{{ $url(['payment' => 'verify']) }}"><span>মেলানো বাকি টাকা</span><strong>{{ $taka($stats['verifySum']) }}</strong></a>
        <a class="op-stat" href="{{ $url(['payment' => 'due']) }}"><span>ক্রেতার কাছে বাকি</span><strong>{{ $taka($stats['due']) }}</strong></a>
    </div>

    <nav class="op-tabs pg-tabs" aria-label="পাতার ভাগ">
        <a class="op-tab {{ $list ? '' : 'is-active' }}" href="{{ route('admin.payments.index') }}" @if(! $list) aria-current="page" @endif>টাকা নেওয়ার উপায়</a>
        <a class="op-tab {{ $list ? 'is-active' : '' }}" href="{{ $url() }}" @if($list) aria-current="page" @endif>টাকার তালিকা</a>
    </nav>

@if($list)
    <div class="op-card">
        <form method="GET" action="{{ route('admin.payments.index') }}" class="op-filters">
            <input type="hidden" name="tab" value="trx">
            <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="TrxID, অর্ডার নম্বর, নাম বা ফোন" aria-label="খুঁজুন">
            <select name="method" class="form-select" aria-label="কোন পথে" onchange="this.form.submit()">
                <option value="">সব পথ</option>
                @foreach(\App\Support\OrderPayment::ALL_METHODS as $k => $w)<option value="{{ $k }}" @selected(request('method') === $k)>{{ $w }}</option>@endforeach
            </select>
            <select name="payment" class="form-select" aria-label="টাকার অবস্থা" onchange="this.form.submit()">
                <option value="">সব অবস্থা</option>
                @foreach(\App\Support\OrderPayment::STATES as $k => $w)<option value="{{ $k }}" @selected(request('payment') === $k)>{{ $w }}</option>@endforeach
            </select>
            <button class="btn btn-primary">খুঁজুন</button>
            @if(request()->hasAny(['search', 'method', 'payment']))<a href="{{ $url() }}" class="btn btn-link text-decoration-none px-1">মুছুন</a>@endif
        </form>
        <div class="table-responsive">
            <table class="op-table pg-table">
                <thead><tr><th>অর্ডার</th><th>গ্রাহক</th><th>কোন পথে</th><th class="text-end">টাকা</th><th>অবস্থা</th><th>মিলিয়ে দেখুন</th></tr></thead>
                <tbody>
                @forelse($orders as $o)
                    @php
                        $state = \App\Support\OrderPayment::state($o);
                        $dead = in_array($o->status, \App\Support\OrderEffects::DEAD, true);
                    @endphp
                    <tr class="op-row">
                        <td><a class="op-no" href="{{ route('admin.ecommerce-orders', ['search' => $o->order_number]) }}">#{{ $o->order_number }}</a><div class="op-sub">@bn($o->created_at?->format('d/m/Y')) · {{ $o->statusWord() }}</div></td>
                        <td data-label="গ্রাহক">{{ $o->customer_name }}<div class="op-sub"><a class="op-phone" href="tel:{{ $o->customer_phone }}">{{ $o->customer_phone }}</a></div></td>
                        <td>{{ \App\Support\OrderPayment::word($o->payment_method) }}
                            @if($o->transaction_id)<div class="op-trx">{{ $o->transaction_id }} <button type="button" class="pg-copy" data-copy="{{ $o->transaction_id }}">কপি</button></div>@endif
                            @if($o->payment_phone)<div class="op-sub">{{ $o->payment_phone }} থেকে</div>@endif</td>
                        <td class="op-money"><strong>{{ \App\Support\Bn::text($taka($o->total_amount)) }}</strong>@if($state === 'partial')<div class="op-sub">পেয়েছি {{ $taka($o->amountPaid()) }}</div><div class="op-sub op-due">বাকি {{ $taka($o->amountDue()) }}</div>@endif</td>
                        <td data-label="পেমেন্ট"><span class="op-pay op-pay--{{ $state }} pg-still">{{ $dead && $state === 'due' ? 'নিতে হবে না' : \App\Support\OrderPayment::STATES[$state] }}</span></td>
                        <td data-label="অবস্থা">
                            @if((! $dead && in_array($state, ['verify', 'due', 'partial'], true)) || in_array($state, ['paid', 'partial'], true))
                            <form method="POST" action="{{ route('admin.payments.status', $o) }}" class="pg-do" data-no="{{ $o->order_number }}" data-sum="{{ $taka($state === 'paid' ? $o->amountPaid() : $o->amountDue()) }}">
                                @csrf @method('PATCH')
                                @if(! $dead && $state !== 'paid')<button name="payment_status" value="paid" class="btn btn-sm btn-success" data-ask="টাকা পাওয়া গেছে লেখা হবে">{{ $state === 'partial' ? 'বাকিটা পেয়েছি' : 'টাকা পেয়েছি' }}</button>@endif
                                @if(! $dead && $state === 'verify')<button name="payment_status" value="failed" class="btn btn-sm btn-outline-danger" data-ask="TrxID মেলেনি লেখা হবে, ক্রেতা আবার TrxID দিতে পারবেন">মেলেনি</button>@endif
                                @if(in_array($state, ['paid', 'partial'], true))<button name="payment_status" value="refunded" class="btn btn-sm btn-outline-secondary" data-ask="জমা থাকা টাকা ফেরত দেওয়া হয়েছে লেখা হবে">টাকা ফেরত</button>@endif
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="op-empty"><td colspan="6"><strong>কিছু পাওয়া যায়নি</strong>@if(request()->hasAny(['search', 'method', 'payment']))<a href="{{ $url() }}">সব দেখুন</a>@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($orders->hasPages())<div class="op-foot"><span>{{ \App\Support\Bn::text($num($orders->firstItem())) }}–{{ \App\Support\Bn::text($num($orders->lastItem())) }} / {{ \App\Support\Bn::text($num($orders->total())) }}</span>{{ $orders->links('pagination::bootstrap-5') }}</div>@endif
    </div>
@else
    <form method="POST" action="{{ route('admin.payments.update') }}" enctype="multipart/form-data" id="payForm" class="pg-form" autocomplete="off">
        @csrf @method('PUT')

        <section class="op-card pg-way" style="--way:#16a34a">
            <header><h2>ক্যাশ অন ডেলিভারি</h2>@include('admin.payments.switch', ['gw' => 'cod', 'name' => 'ক্যাশ অন ডেলিভারি'])</header>
            <p>পণ্য হাতে পেয়ে টাকা। বন্ধ থাকলে ক্রেতার জন্য বিকাশ আগে থেকে বাছা থাকবে।</p>
        </section>

        @foreach(\App\Support\PayGateways::WALLETS as $gw => [$name, $color])
        <section class="op-card pg-way" style="--way:{{ $color }}">
            <header><h2>{{ $name }}</h2>@include('admin.payments.switch', ['gw' => $gw, 'name' => $name])</header>
            <div class="pg-grid">
                <div><label class="op-label" for="n_{{ $gw }}">যে নম্বরে টাকা আসবে</label><input id="n_{{ $gw }}" name="g[{{ $gw }}][number]" value="{{ $was($gw, 'number') }}" class="form-control op-mono @error("g.$gw.number") is-invalid @enderror" inputmode="tel" maxlength="16" placeholder="01XXXXXXXXX"></div>
                <div><label class="op-label" for="t_{{ $gw }}">অ্যাকাউন্টের ধরন</label><select id="t_{{ $gw }}" name="g[{{ $gw }}][type]" class="form-select">@foreach($kinds as $k => $w)<option value="{{ $k }}" @selected($was($gw, 'type') === $k)>{{ $w }}</option>@endforeach</select></div>
                @include('admin.payments.qr', ['gw' => $gw, 'name' => $name])
                <div class="pg-wide"><label class="op-label" for="i_{{ $gw }}">ক্রেতাকে বাড়তি কথা (না দিলেও চলবে)</label><input id="i_{{ $gw }}" name="g[{{ $gw }}][instructions]" value="{{ $was($gw, 'instructions') }}" class="form-control" maxlength="300"></div>
            </div>
            @if($gw === 'bkash')
                <fieldset class="pg-mode">
                    <legend class="op-label">ক্রেতা যেভাবে টাকা দেবেন</legend>
                    <label><input type="radio" name="g[bkash][mode]" value="manual" @checked($was('bkash', 'mode') !== 'automated')> নম্বরে টাকা পাঠিয়ে TrxID লিখবেন</label>
                    <label><input type="radio" name="g[bkash][mode]" value="automated" @checked($was('bkash', 'mode') === 'automated')> বিকাশের নিজের পাতায় (মার্চেন্ট API লাগে)</label>
                </fieldset>
                <div class="pg-grid" id="bkashKeys" @if($was('bkash', 'mode') !== 'automated') hidden @endif>
                    <div><label class="op-label" for="bk_u">ইউজার নাম</label><input id="bk_u" name="g[bkash][username]" value="{{ $was('bkash', 'username') }}" class="form-control op-mono" maxlength="200" autocomplete="off"></div>
                    @foreach(['password' => 'পাসওয়ার্ড (Password)', 'app_key' => 'অ্যাপ কী (App Key)', 'app_secret' => 'গোপন কী (App Secret)'] as $k => $w)
                        @include('admin.payments.secret', ['gw' => 'bkash', 'k' => $k, 'w' => $w])
                    @endforeach
                    @include('admin.payments.sandbox', ['gw' => 'bkash'])
                </div>
            @endif
        </section>
        @endforeach

        <section class="op-card pg-way" style="--way:#1d4ed8">
            <header><h2>কার্ড ও অনলাইন ব্যাংকিং (SSLCommerz)</h2>@include('admin.payments.switch', ['gw' => 'sslcommerz', 'name' => 'কার্ড'])</header>
            <div class="pg-grid">
                <div><label class="op-label" for="ssl_id">দোকানের আইডি</label><input id="ssl_id" name="g[sslcommerz][store_id]" value="{{ $was('sslcommerz', 'store_id') }}" class="form-control op-mono" maxlength="200" autocomplete="off"></div>
                @include('admin.payments.secret', ['gw' => 'sslcommerz', 'k' => 'store_passwd', 'w' => 'স্টোর পাসওয়ার্ড (Store Password)'])
                @include('admin.payments.sandbox', ['gw' => 'sslcommerz'])
            </div>
        </section>

        <section class="op-card pg-way" style="--way:#475569">
            <header><h2>ব্যাংকে জমা</h2>@include('admin.payments.switch', ['gw' => 'bank', 'name' => 'ব্যাংক'])</header>
            <div class="pg-grid">
                @foreach(['bank_name' => 'ব্যাংকের নাম', 'account_name' => 'হিসাবের নাম', 'account_no' => 'হিসাব নম্বর', 'branch' => 'শাখা', 'routing' => 'রাউটিং নম্বর'] as $k => $w)
                    <div><label class="op-label" for="b_{{ $k }}">{{ $w }}</label><input id="b_{{ $k }}" name="g[bank][{{ $k }}]" value="{{ $was('bank', $k) }}" class="form-control @error("g.bank.$k") is-invalid @enderror" maxlength="120"></div>
                @endforeach
                <div class="pg-wide"><label class="op-label" for="b_i">ক্রেতাকে বাড়তি কথা (না দিলেও চলবে)</label><input id="b_i" name="g[bank][instructions]" value="{{ $was('bank', 'instructions') }}" class="form-control" maxlength="300"></div>
            </div>
        </section>

        <section class="op-card pg-way">
            <header><h2>কার্ট পাতার নোটিশ</h2></header>
            <label class="op-label" for="pg_notice">অর্ডার বোতামের নিচে দেখাবে। খালি রাখলে কিছু দেখাবে না।</label>
            <textarea id="pg_notice" name="g[global_scripts][checkout_notice]" class="form-control" rows="2" maxlength="300">{{ $was('global_scripts', 'checkout_notice') }}</textarea>
        </section>

        <p class="op-sub">সূর্যপে ও আমারপে সাইটে যুক্ত নেই, তাই এখানে রাখা হয়নি। আগে লেখা তথ্য মোছা হয়নি।</p>
        <div class="pg-save"><span id="pgDirty" hidden>সংরক্ষণ করা হয়নি</span><button class="btn btn-primary px-4">সংরক্ষণ করুন</button></div>
    </form>
@endif
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin-payments.js') }}?v={{ @filemtime(public_path('js/admin-payments.js')) }}" defer></script>
@endpush

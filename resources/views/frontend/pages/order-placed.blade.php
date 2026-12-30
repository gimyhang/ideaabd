@extends('layouts.app')

@section('title', 'অর্ডার হয়েছে')
@section('meta_robots', 'noindex, nofollow')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/cart-page.css') }}?v={{ @filemtime(public_path('css/cart-page.css')) }}">
@endpush

@php
    $tk = fn ($n) => '৳' . \App\Support\Bn::num(rtrim(rtrim(number_format((float) $n, 2), '0'), '.'));
    $dead = in_array($order->status, \App\Support\OrderEffects::DEAD, true);
    $state = \App\Support\OrderPayment::state($order);
    $call = \App\Support\SiteSetting::helplinePhone();
    $goods = (float) $order->total_amount - $order->shipping_cost - $order->gift_wrap_fee + $order->discount_amount;
    $onlyEbooks = collect($lines)->every(fn ($l) => $l['type'] === 'ebook');
    $hasEbook = collect($lines)->contains(fn ($l) => $l['type'] === 'ebook');
@endphp

@section('content')
<div class="container ct py-4 py-md-5" style="max-width: 760px">
    <div class="ct-box ct-pad op-top">
        <h1>{{ $order->status === 'returned' ? 'অর্ডারটি ফেরত এসেছে' : ($dead ? 'অর্ডারটি বাতিল হয়েছে' : 'আপনার অর্ডার পেয়েছি') }}</h1>
        <p class="op-no"><span>অর্ডার নম্বর</span><strong class="font-monospace" id="opNo">{{ $order->order_number }}</strong><button type="button" class="ct-mini-btn" id="opCopy">কপি</button></p>
        @if(! $dead)
            <p class="text-body-secondary mb-0">
                @if($onlyEbooks)
                    {{ $state === 'paid' ? 'ই-বুকটি আপনার লাইব্রেরিতে আছে, এখনই পড়তে পারেন।' : 'পেমেন্ট মিলিয়ে দেখার পর ই-বুকটি আপনার লাইব্রেরিতে খুলে যাবে।' }}
                @else
                    {{ $state === 'paid' ? 'টাকা পেয়েছি, এবার পণ্য গুছিয়ে পাঠাব।' : ($order->status === 'pending' ? 'আমরা ফোন করে অর্ডারটি নিশ্চিত করব।' : 'অর্ডারের কাজ চলছে।') }} নম্বরটি রেখে দিন, এটি দিয়ে অর্ডার কোথায় আছে দেখা যায়।
                    @if($hasEbook) পেমেন্ট মিললে ই-বুকটি আপনার লাইব্রেরিতে খুলে যাবে। @endif
                @endif
            </p>
        @endif
    </div>

    <div class="ct-box">
        <ul class="ct-items">
            @foreach($lines as $l)
                <li class="ct-item">
                    @if($l['cover'])<img class="ct-item__img" src="{{ $l['cover'] }}" alt="" loading="lazy">@else<span class="ct-item__img"></span>@endif
                    <div>
                        <p class="ct-item__title">@if($l['url'])<a href="{{ $l['url'] }}" class="text-reset text-decoration-none">{{ $l['title'] }}</a>@else{{ $l['title'] }}@endif</p>
                        <div class="ct-item__meta">{{ $l['format'] === 'hardcover' ? 'হার্ডকভার · ' : '' }}@bn($l['qty'])টি{{ $l['price'] !== null ? ' × ' . $tk($l['price']) : '' }}</div>
                        @if(! empty($l['arrives']))<div class="ct-item__meta"><strong>আসবে: {{ $l['arrives'] }}</strong></div>@endif
                    </div>
                    <span class="ct-item__total">{{ $l['price'] !== null ? $tk($l['price'] * $l['qty']) : '' }}</span>
                </li>
            @endforeach
        </ul>
        <div class="ct-pad pt-3">
            <dl class="ct-rows">
                <div><dt>পণ্যের দাম</dt><dd>{{ $tk($goods) }}</dd></div>
                @if($order->discount_amount > 0)<div class="is-save"><dt>ছাড়</dt><dd>−{{ $tk($order->discount_amount) }}</dd></div>@endif
                @unless($onlyEbooks)<div><dt>ডেলিভারি</dt><dd>{{ $order->shipping_cost > 0 ? $tk($order->shipping_cost) : 'ফ্রি' }}</dd></div>@endunless
                @if($order->gift_wrap_fee > 0)<div><dt>উপহার র‍্যাপিং</dt><dd>{{ $tk($order->gift_wrap_fee) }}</dd></div>@endif
            </dl>
            <div class="ct-total"><span>মোট</span><strong>{{ $tk($order->total_amount) }}</strong></div>
            <p class="small text-body-secondary mt-3 mb-0">
                {{ $order->customer_name }} · {{ $order->customer_phone }}@unless($onlyEbooks)<br>{{ $order->full_address }}@endunless
                @if($order->substitute)<br>কোনোটি না থাকলে: {{ \App\Models\Order::SUBSTITUTE[$order->substitute] ?? '' }}@endif
                @if($order->delivery_slot)<br>ডেলিভারির সময়: {{ $order->delivery_slot }}@endif
            </p>
            @include('partials.order-money')
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-3 op-buttons">
        @if($hasEbook && auth()->check())<a class="btn btn-primary" href="{{ route('my-account', ['tab' => 'digitalServices']) }}">ই-বুক লাইব্রেরি</a>@endif
        <a class="btn {{ $onlyEbooks ? 'btn-outline-primary' : 'btn-primary' }}" href="{{ route('order.track', ['order_number' => $order->order_number]) }}">{{ $state === 'due' && \App\Support\OrderPayment::isMobileBanking($order->payment_method) ? 'TrxID জানান' : 'অর্ডার কোথায় দেখুন' }}</a>
        <a class="btn btn-outline-primary" href="{{ route('home') }}">আরও কেনাকাটা</a>
        <button type="button" class="btn btn-outline-primary" onclick="window.print()">প্রিন্ট</button>
    </div>
    <p class="ct-fine mt-3">কোনো কিছু বদলাতে বা জানতে চাইলে ফোন করুন: <a href="tel:{{ $call }}">{{ $call }}</a></p>

    @if($order->canBeCancelledByBuyer())
        <details class="op-more mt-4">
            <summary>অর্ডারটি বাতিল করতে চাই</summary>
            <form method="POST" action="{{ route('order.cancel', $order->order_number) }}" class="mt-2">
                @csrf
                <label class="ct-label" for="opReason">কারণ (না লিখলেও চলবে)</label>
                <input id="opReason" name="reason" class="form-control mb-2" maxlength="300">
                <button class="btn btn-danger" onclick="this.disabled=true;this.form.submit()">অর্ডার বাতিল করুন</button>
            </form>
        </details>
    @endif
</div>
@include('partials.cart-sent')
<script>
    document.getElementById('opCopy').addEventListener('click', function () {
        var no = document.getElementById('opNo').textContent, b = this;
        (navigator.clipboard ? navigator.clipboard.writeText(no) : Promise.reject()).then(function () { b.textContent = 'কপি হয়েছে'; setTimeout(function () { b.textContent = 'কপি'; }, 2000); }, function () { getSelection().selectAllChildren(document.getElementById('opNo')); });
    });
</script>
@endsection

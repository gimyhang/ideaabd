@extends('layouts.app')

@section('title', 'অর্ডার হয়েছে')
@section('meta_robots', 'noindex, nofollow')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/cart-page.css') }}?v={{ @filemtime(public_path('css/cart-page.css')) }}">
@endpush

@php
    $tk = fn ($n) => '৳' . \App\Support\Bn::num(number_format((float) $n));
    $goods = (float) $order->total_amount - $order->shipping_cost - $order->gift_wrap_fee + $order->discount_amount;
    $onlyEbooks = collect($lines)->every(fn ($l) => $l['type'] === 'ebook');
    $hasEbook = collect($lines)->contains(fn ($l) => $l['type'] === 'ebook');
@endphp

@section('content')
<div class="container ct py-4 py-md-5" style="max-width: 760px">
    <div class="ct-box ct-pad op-top">
        <h1>{{ $order->status === 'cancelled' ? 'অর্ডারটি বাতিল হয়েছে' : 'আপনার অর্ডার পেয়েছি' }}</h1>
        <p class="mb-2">অর্ডার নম্বর <strong class="font-monospace">#{{ $order->order_number }}</strong></p>
        @if($order->status !== 'cancelled')
            <p class="text-body-secondary mb-0">
                @if($onlyEbooks)
                    {{ $order->payment_status === 'paid' ? 'ই-বুকটি আপনার লাইব্রেরিতে আছে, এখনই পড়তে পারেন।' : 'পেমেন্ট মিলিয়ে দেখার পর ই-বুকটি আপনার লাইব্রেরিতে খুলে যাবে।' }}
                @else
                    আমরা ফোন করে অর্ডারটি নিশ্চিত করব। নম্বরটি রেখে দিন, এসএমএসেও পাঠিয়েছি।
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
                <br>পেমেন্ট: {{ $order->payment_method_label }}
            </p>
        </div>
    </div>

    @if($order->payment_method === 'card' && $order->amountDue() > 0 && \App\Http\Controllers\PaymentController::cardReady())
        <form method="post" action="{{ route('sslcommerz.create') }}" class="mt-3">
            @csrf
            <input type="hidden" name="order_id" value="{{ $order->id }}">
            <button class="btn btn-primary">কার্ডে {{ $tk($order->amountDue()) }} দিন</button>
        </form>
    @endif

    <div class="d-flex flex-wrap gap-2 mt-3">
        @if($hasEbook && auth()->check())<a class="btn btn-primary" href="{{ route('my-account', ['tab' => 'digitalServices']) }}">ই-বুক লাইব্রেরি</a>@endif
        <a class="btn {{ $onlyEbooks ? 'btn-outline-primary' : 'btn-primary' }}" href="{{ route('order.track', ['order_number' => $order->order_number]) }}">অর্ডার কোথায় দেখুন</a>
        <a class="btn btn-outline-primary" href="{{ route('home') }}">আরও কেনাকাটা</a>
    </div>

    @if($order->canBeCancelledByBuyer())
        <details class="op-more mt-4">
            <summary>অর্ডারটি বাতিল করতে চাই</summary>
            <form method="POST" action="{{ route('order.cancel', $order->order_number) }}" class="mt-2">
                @csrf
                <label class="ct-label" for="opReason">কারণ (না লিখলেও চলবে)</label>
                <input id="opReason" name="reason" class="form-control mb-2" maxlength="300">
                <button class="btn btn-danger">অর্ডার বাতিল করুন</button>
            </form>
        </details>
    @endif
</div>
@if(session('success'))
<script>try { localStorage.removeItem('idea_cart'); if (window.updateHeaderCartBadge) window.updateHeaderCartBadge(); } catch (e) {}</script>
@endif
@endsection

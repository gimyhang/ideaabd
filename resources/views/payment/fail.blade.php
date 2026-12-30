@extends('layouts.app')

@section('title', 'টাকা দেওয়া হয়নি')
@section('meta_robots', 'noindex, nofollow')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/cart-page.css') }}?v={{ @filemtime(public_path('css/cart-page.css')) }}">
@endpush

@php($call = \App\Support\SiteSetting::helplinePhone())
@section('content')
<div class="container ct py-4 py-md-5" style="max-width: 620px">
    <div class="ct-box ct-pad op-top">
        <h1>পেমেন্ট সম্পন্ন হয়নি</h1>
        <p>{{ $why ?? 'পেমেন্টটি শেষ করা যায়নি।' }}</p>
        @if($order)
            <p class="op-no"><span>অর্ডার নম্বর</span><strong class="font-monospace">{{ $order->order_number }}</strong></p>
            @if($order->amountDue() > 0)<p class="text-body-secondary">অর্ডারটি আমাদের কাছে আছে, নতুন করে অর্ডার করতে হবে না। এখান থেকেই আবার টাকা দিতে পারেন।</p>@endif
            @include('partials.order-money')
        @endif
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
        @if($order)
                <a class="btn btn-primary" href="{{ route('order.placed', $order->order_number) }}">পুরো অর্ডার দেখুন</a>
        @else
        <a class="btn btn-primary" href="{{ route('order.track') }}">অর্ডার খুঁজুন</a>
        <a class="btn btn-outline-primary" href="{{ route('cart') }}">কার্টে ফিরুন</a>
        @endif
    </div>
    <p class="ct-fine mt-3">টাকা কেটে থাকলে বা অন্যভাবে দিতে চাইলে ফোন করুন: <a href="tel:{{ $call }}">{{ $call }}</a></p>
</div>
@include('partials.cart-sent')
@endsection

@extends('layouts.app')

@section('title', 'পেমেন্টের খবর')
@section('meta_robots', 'noindex, nofollow')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/cart-page.css') }}?v={{ @filemtime(public_path('css/cart-page.css')) }}">
@endpush

@php($call = \App\Support\SiteSetting::helplinePhone())
@section('content')
<div class="container ct py-4 py-md-5" style="max-width: 620px">
    {{-- only an address signed by us names an order; anybody else who opens this page is told nothing about money --}}
    <div class="ct-box ct-pad op-top">
        @if($order)
            <h1>{{ $order->amountDue() > 0 ? 'আংশিক টাকা পেয়েছি' : 'টাকা পেয়েছি, ধন্যবাদ' }}</h1>
            <p class="op-no"><span>অর্ডার নম্বর</span><strong class="font-monospace">{{ $order->order_number }}</strong></p>
            @if($mine)@include('partials.order-money')@endif
        @else
            <h1>পেমেন্টের খবর</h1>
            <p class="mb-0">কোনো অর্ডারের টাকা জমা হয়েছে কি না, তা অর্ডার নম্বর ও মোবাইল নম্বর দিয়ে দেখা যায়।</p>
        @endif
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
        @if($order)
                <a class="btn btn-primary" href="{{ route('order.placed', $order->order_number) }}">পুরো অর্ডার দেখুন</a>
        @else
        <a class="btn btn-primary" href="{{ route('order.track') }}">অর্ডার খুঁজুন</a>
        @endif
        <a class="btn btn-outline-primary" href="{{ route('home') }}">আরও কেনাকাটা</a>
    </div>
    <p class="ct-fine mt-3">দরকার হলে ফোন করুন: <a href="tel:{{ $call }}">{{ $call }}</a></p>
</div>
@include('partials.cart-sent')
@endsection

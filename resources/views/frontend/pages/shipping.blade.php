@extends('layouts.app')
@section('title', 'ডেলিভারির নিয়ম ও খরচ | ' . (\App\Support\SiteSetting::name() ?: 'আইডিয়া প্রকাশন'))
@section('meta_description', 'কোথায় ডেলিভারি খরচ কত, কখন ফ্রি, আর পার্সেল কীভাবে পৌঁছায়।')
@push('styles')<link rel="stylesheet" href="{{ asset('css/service-pages.css') }}?v={{ @filemtime(public_path('css/service-pages.css')) }}">@endpush
@section('content')
@php $t = fn ($k) => \App\Support\Bn::num(rtrim(rtrim(number_format((float) $s[$k], 2), '0'), '.')); $slots = \App\Support\CartPricing::grocerySlots($s); @endphp
<main class="container sp-page sp-page--narrow">
    <header class="sp-head"><h1>ডেলিভারির নিয়ম ও খরচ</h1><p>অর্ডারের সময় ঠিক যে খরচ ধরা হয়, এখানে তা-ই লেখা আছে।</p></header>
    <section class="sp-card"><h2>খরচ</h2>
        <ul class="sp-list">
            <li><span>ঢাকা শহরের ভেতরে</span><strong>৳{{ $t('delivery_dhaka') }}</strong></li>
            <li><span>ঢাকার আশপাশে</span><strong>৳{{ $t('delivery_sub') }}</strong></li>
            <li><span>ঢাকার বাইরে সারা দেশে</span><strong>৳{{ $t('delivery_outside') }}</strong></li>
        </ul>
        @if((float) $s['free_delivery_threshold'] > 0)<p>ছাড় বাদ দিয়ে পণ্যের দাম ৳{{ $t('free_delivery_threshold') }} বা বেশি হলে ডেলিভারি ফ্রি।</p>@endif
        @if((float) $s['weight_fee_per_kg'] > 0)<p>পার্সেলের ওজন {{ $t('weight_free_kg') }} কেজির বেশি হলে বাড়তি প্রতি কেজিতে ৳{{ $t('weight_fee_per_kg') }} যোগ হয়।</p>@endif
        <p>ই-বুকের কোনো ডেলিভারি খরচ নেই। টাকা মিলিয়ে দেখার পর বইটি আপনার লাইব্রেরিতে খুলে যায়।</p>
    </section>
    @if($slots)<section class="sp-card"><h2>গ্রোসারি পৌঁছানোর সময়</h2><ul class="sp-list">@foreach($slots as $x)<li><span>{{ $x }}</span></li>@endforeach</ul></section>@endif
    <section class="sp-card"><h2>পার্সেল হাতে নেওয়ার আগে</h2>
        <p>প্যাকেট খুলে পণ্য ও সংখ্যা মিলিয়ে নিন। কিছু ভাঙা, ছেঁড়া বা ভুল থাকলে তখনই জানান। ফেরতের নিয়ম <a href="{{ route('refund.policy') }}">এখানে</a>।</p>
        <p>অর্ডার কোথায় আছে দেখতে <a href="{{ url('/track-order') }}">অর্ডার ট্র্যাক করুন</a>।</p>
    </section>
</main>
@endsection

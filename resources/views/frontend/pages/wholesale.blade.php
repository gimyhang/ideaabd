@extends('layouts.app')
@section('title', 'পাইকারি ও লাইব্রেরি অর্ডার | ' . (\App\Support\SiteSetting::name() ?: 'আইডিয়া প্রকাশন'))
@section('meta_description', 'লাইব্রেরি, স্কুল-কলেজ ও বইয়ের দোকানের জন্য একসঙ্গে অনেক বইয়ের অর্ডার।')
@push('styles')<link rel="stylesheet" href="{{ asset('css/service-pages.css') }}?v={{ @filemtime(public_path('css/service-pages.css')) }}">@endpush
@section('content')
<main class="container sp-page sp-page--narrow">
    <header class="sp-head"><h1>পাইকারি ও লাইব্রেরি অর্ডার</h1><p>লাইব্রেরি, স্কুল-কলেজ বা বইয়ের দোকানের জন্য অনেক বই একসঙ্গে নিলে তালিকা পাঠান। দাম হিসাব করে জানাব।</p></header>
    @if($tiers->isNotEmpty())
        <section class="sp-card"><h2>কারা কত ছাড় পান</h2>
            <ul class="sp-list">@foreach($tiers as $t)<li><span>{{ $t->name }}@if($t->min_qty) <small>কমপক্ষে @bn($t->min_qty) কপি</small>@endif</span><strong>@bn(rtrim(rtrim(number_format($t->discount_percent, 2), '0'), '.'))%</strong></li>@endforeach</ul>
            <p class="sp-hint">অ্যাকাউন্ট যাচাই হয়ে গেলে সাইটে লগইন করেই এই দামে অর্ডার করা যায়।</p>
        </section>
    @endif
    <form class="sp-card" method="POST" action="{{ route('contact.submit') }}">
        @csrf <x-bot-trap />
        <input type="hidden" name="subject" value="পাইকারি অর্ডার">
        @if($errors->any())<p class="sp-error" role="alert">{{ $errors->first() }}</p>@endif
        <div class="sp-row">
            <div><label for="wsName">প্রতিষ্ঠান ও আপনার নাম</label><input id="wsName" name="name" class="form-control" maxlength="100" value="{{ old('name') }}" required></div>
            <div><label for="wsPhone">মোবাইল নম্বর</label><input id="wsPhone" name="phone" type="tel" class="form-control" maxlength="25" autocomplete="tel" value="{{ old('phone') }}" required></div>
            <div class="sp-wide"><label for="wsEmail">ই-মেইল (থাকলে)</label><input id="wsEmail" name="email" type="email" class="form-control" maxlength="100" autocomplete="email" value="{{ old('email') }}"></div>
            <div class="sp-wide"><label for="wsList">কোন বই কত কপি, আর কোথায় পাঠাতে হবে</label><textarea id="wsList" name="message" class="form-control" rows="7" maxlength="3000" required>{{ old('message') }}</textarea></div>
        </div>
        <button class="sp-btn">তালিকা পাঠান</button>
    </form>
</main>
@endsection

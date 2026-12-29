@extends('layouts.app')
@section('title', 'পাঠক ক্লাব | ' . (\App\Support\SiteSetting::name() ?: 'আইডিয়া প্রকাশন'))
@section('meta_description', 'পাঠক ক্লাবের সদস্য হয়ে মেয়াদ থাকা পর্যন্ত ই-বুক অনলাইনে পড়ুন।')
@push('styles')<link rel="stylesheet" href="{{ asset('css/service-pages.css') }}?v={{ @filemtime(public_path('css/service-pages.css')) }}">@endpush
@section('content')
<main class="container sp-page">
    <header class="sp-head"><h1>পাঠক ক্লাব</h1><p>একবার সদস্য হলে মেয়াদ থাকা পর্যন্ত ক্লাবের ই-বুকগুলো অনলাইনে পড়তে পারবেন।</p></header>
    @if($mine)
        <div class="sp-note">
            @if($mine->status === 'pending')<strong>আপনার আবেদন দেখা হচ্ছে।</strong> {{ $mine->plan?->name }} · TrxID {{ $mine->transaction_id }}
            @else<strong>আপনি সদস্য।</strong> {{ $mine->plan?->name }} · মেয়াদ @bn($mine->expires_at->format('d/m/Y')) পর্যন্ত। <a href="{{ route('ebook.index') }}">ই-বুক পড়ুন</a>@endif
        </div>
    @endif
    @if($plans->isEmpty())
        <div class="sp-card"><strong>এখন কোনো প্ল্যান চালু নেই।</strong> <a href="{{ route('ebook.index') }}">ই-বুক দেখুন</a></div>
    @else
    <form method="POST" action="{{ route('club.join') }}">
        @csrf
        <div class="sp-grid">
            @foreach($plans as $p)
                <label class="sp-card sp-plan">
                    <input type="radio" name="plan_id" value="{{ $p->id }}" required @checked((int) old('plan_id', $plans->firstWhere('is_featured', true)?->id ?? $plans->first()->id) === $p->id)>
                    <strong class="sp-plan__name">{{ $p->name }}</strong>
                    <span class="sp-plan__price">৳@bn(number_format((float) $p->price_bdt))</span>
                    <span>@bn($p->duration_days) দিনের জন্য</span>
                    @if($p->description)<small>{{ $p->description }}</small>@endif
                </label>
            @endforeach
        </div>
        @if($mine?->status !== 'pending')
        <section class="sp-card">
            @auth
                <h2>টাকা পাঠিয়ে TrxID দিন</h2>
                @if($errors->any())<p class="sp-error" role="alert">{{ $errors->first() }}</p>@endif
                <div class="sp-row">
                    <div><label for="clubMethod">কোন মাধ্যমে পাঠিয়েছেন</label>
                        <select id="clubMethod" name="payment_method" class="form-select" required>
                            @foreach($wallets as $k => $w)<option value="{{ $k }}" @selected(old('payment_method') === $k)>{{ $w['label'] }} — {{ $w['number'] }}</option>@endforeach
                        </select></div>
                    <div><label for="clubTrx">TrxID</label><input id="clubTrx" name="transaction_id" class="form-control" value="{{ old('transaction_id') }}" maxlength="30" autocomplete="off" required></div>
                </div>
                <button class="sp-btn" @disabled(!$wallets)>সদস্য হতে আবেদন করুন</button>
                <p class="sp-hint">টাকা মিলিয়ে দেখার পর সদস্যপদ চালু হয়। সদস্য হিসেবে বই অনলাইনে পড়া যায়; অফলাইনে রাখা বা প্রিন্টের জন্য বইটি কিনতে হবে।</p>
            @else
                <h2>আগে লগইন করুন</h2><p>সদস্যপদ আপনার অ্যাকাউন্টে যোগ হয়।</p>
                <a class="sp-btn" href="{{ route('login') }}">লগইন করুন</a>
            @endauth
        </section>
        @endif
    </form>
    @endif
</main>
@endsection

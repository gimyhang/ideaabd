@extends('layouts.app')
@section('title', 'বইয়ের অনুরোধ | ' . (\App\Support\SiteSetting::name() ?: 'আইডিয়া প্রকাশন'))
@section('meta_description', 'যে বইটি খুঁজে পাচ্ছেন না তার নাম জানান, আমরা সংগ্রহের চেষ্টা করব।')
@push('styles')<link rel="stylesheet" href="{{ asset('css/service-pages.css') }}?v={{ @filemtime(public_path('css/service-pages.css')) }}">@endpush
@section('content')
<main class="container sp-page sp-page--narrow">
    <header class="sp-head"><h1>বই খুঁজে পাচ্ছেন না?</h1><p>নামটা জানান। সংগ্রহ করা গেলে ফোন করে দাম ও সময় বলব।</p></header>
    <form class="sp-card" method="POST" action="{{ route('book-requests.store') }}">
        @csrf <x-bot-trap />
        @if($errors->any())<p class="sp-error" role="alert">{{ $errors->first() }}</p>@endif
        <div class="sp-row">
            <div class="sp-wide"><label for="brTitle">বইয়ের নাম</label><input id="brTitle" name="book_title" class="form-control" maxlength="255" value="{{ old('book_title', request('title')) }}" required></div>
            <div><label for="brAuthor">লেখক (জানা থাকলে)</label><input id="brAuthor" name="author_name" class="form-control" maxlength="255" value="{{ old('author_name') }}"></div>
            <div><label for="brEdition">সংস্করণ বা প্রকাশনী (জানা থাকলে)</label><input id="brEdition" name="edition" class="form-control" maxlength="100" value="{{ old('edition') }}"></div>
            <div><label for="brName">আপনার নাম</label><input id="brName" name="customer_name" class="form-control" maxlength="255" autocomplete="name" value="{{ old('customer_name') }}"></div>
            <div><label for="brPhone">মোবাইল নম্বর</label><input id="brPhone" name="customer_phone" type="tel" class="form-control" maxlength="25" autocomplete="tel" value="{{ old('customer_phone') }}" required></div>
            <div class="sp-wide"><label for="brInfo">আর কিছু বলার থাকলে</label><textarea id="brInfo" name="additional_info" class="form-control" rows="3" maxlength="1000">{{ old('additional_info') }}</textarea></div>
        </div>
        <button class="sp-btn">অনুরোধ পাঠান</button>
    </form>
</main>
@endsection

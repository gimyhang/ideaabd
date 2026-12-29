@extends('layouts.admin')
@php $bn = \App\Models\Product::TYPE_LABELS_BN; @endphp
@section('title', $bn[$type] . ': দোকানের ব্যানার ও কথা')
@section('heading', $bn[$type] . ': দোকানের ব্যানার ও কথা')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.' . $type) }}">{{ $bn[$type] }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">দোকানের ব্যানার ও কথা</li>
@endsection
@push('styles')<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">@endpush
@section('actions')<a href="{{ route('products.' . $type) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary pr-btn">দোকানের পাতা দেখুন</a>@endsection
@section('content')
<div class="d-flex flex-column gap-3">
    <nav class="pr-chips" aria-label="পণ্যের ধরন">@foreach($bn as $k => $l)<a class="pr-chip {{ $type === $k ? 'is-active' : '' }}" href="{{ route('admin.products.shop-text', $k) }}">{{ $l }}</a>@endforeach</nav>
    <form method="POST" action="{{ route('admin.products.shop-text.save', $type) }}" class="adm-card p-3 pr-shoptext">
        @csrf
        <fieldset>
            <legend>ব্যানার</legend>
            <label>বড় লেখা<input type="text" name="banner" class="form-control" maxlength="120" value="{{ old('banner', $n['banner']) }}" placeholder="যেমন রমজানের বাজারে ছাড়"></label>
            <label>নিচের ছোট লেখা<input type="text" name="banner_text" class="form-control" maxlength="200" value="{{ old('banner_text', $n['banner_text']) }}"></label>
            <label>চাপলে কোথায় যাবে<input type="text" name="banner_link" class="form-control" maxlength="300" value="{{ old('banner_link', $n['banner_link']) }}" placeholder="/{{ $type }}?discount=1"></label>
            <label>কত তারিখ পর্যন্ত<input type="date" name="banner_until" class="form-control" value="{{ old('banner_until', $n['banner_until']) }}"></label>
            <p class="pf-hint">বড় লেখা ফাঁকা থাকলে ব্যানার দেখানো হয় না। তারিখ পেরোলে নিজে থেকেই উঠে যায়।</p>
        </fieldset>
        <fieldset>
            <legend>ডেলিভারি ও ফেরত</legend>
            <label>কত সময়ে পৌঁছায়<input type="text" name="delivery" class="form-control" maxlength="200" value="{{ old('delivery', $n['delivery']) }}" placeholder="যেমন ঢাকায় ২৪ ঘণ্টা, বাইরে ২-৩ দিন"></label>
            <label>ফেরত বা বদলের নিয়ম<textarea name="returns" class="form-control" rows="3" maxlength="600" placeholder="যেমন পচনশীল পণ্য নেওয়ার সময় দেখে নিন; সমস্যা থাকলে তখনই ফেরত দিন">{{ old('returns', $n['returns']) }}</textarea></label>
            <p class="pf-hint">না লিখলে ক্রেতাকে কিছু দেখানো হয় না। ডেলিভারি খরচ ও ফ্রি ডেলিভারির সীমা দোকানের সেটিংস থেকে আসে।</p>
        </fieldset>
        <fieldset>
            <legend>প্রশ্ন ও উত্তর</legend>
            @for($i = 0; $i < 6; $i++)
                <div class="pr-faqrow">
                    <input type="text" name="faq[{{ $i }}][q]" class="form-control" maxlength="150" aria-label="প্রশ্ন @bn($i + 1)" placeholder="প্রশ্ন" value="{{ old("faq.$i.q", $n['faq'][$i]['q'] ?? '') }}">
                    <textarea name="faq[{{ $i }}][a]" class="form-control" rows="2" maxlength="600" aria-label="উত্তর @bn($i + 1)" placeholder="উত্তর">{{ old("faq.$i.a", $n['faq'][$i]['a'] ?? '') }}</textarea>
                </div>
            @endfor
            <p class="pf-hint">সব ফাঁকা থাকলে ডেলিভারি খরচ, সময় ও টাকা দেওয়ার প্রশ্ন সেটিংস থেকে নিজে তৈরি হয়।</p>
        </fieldset>
        <div><button class="btn btn-primary pr-btn">সেভ করুন</button></div>
    </form>
</div>
@endsection

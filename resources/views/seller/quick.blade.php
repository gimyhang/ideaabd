@extends('seller.layout')
@section('title', 'দ্রুত বিক্রি')
@php
    $fairs = \App\Models\SellerFair::where('user_id', $seller->id)->where('from_on', '<=', today()->toDateString() . ' 23:59:59')->where('to_on', '>=', today()->toDateString())->get();
    $admin = auth()->user()->isAdmin();
@endphp
@section('page')
<div id="quick" data-cfg="{{ json_encode(['user' => auth()->id(), 'seller' => $admin ? $seller->id : null, 'keep' => !$admin, 'token' => route('subadmin.token', [], false), 'books' => route('subadmin.books.offline', [], false), 'store' => route('subadmin.bills.store', [], false)]) }}">
    <div id="qSay" class="alert" role="status" hidden></div>
    <div id="qNet" class="alert alert-warning py-2" hidden>ইন্টারনেট নেই। বিক্রি চালিয়ে যান, বিল ফোনে জমা থাকবে।</div>

    <section class="s3d-card" style="--c:#d97706" id="qWait" hidden>
        <h3>পাঠানো বাকি</h3>
        <div id="qWaitList"></div>
        <p class="sb-none mt-2">পাঠানো শেষ না হওয়া পর্যন্ত ব্রাউজারের ডাটা মুছবেন না।</p>
    </section>

    <section class="s3d-card" style="--c:#2563eb">
        <h1 class="h5 fw-bold mb-3">দ্রুত বিক্রি</h1>
        <div class="d-flex gap-2">
            <input type="search" id="qSearch" class="form-control form-control-lg" placeholder="বই, লেখক বা ISBN" aria-label="বই খুঁজুন" autocomplete="off">
            <button type="button" id="qScan" class="s3d-btn s3d-btn--blue">স্ক্যান</button>
        </div>
        <div class="d-flex align-items-center gap-2 my-2"><small class="text-muted" id="qCount" role="status">বইয়ের তালিকা নামছে…</small><button type="button" id="qAgain" class="s3d-btn s3d-btn--sm s3d-btn--blue" hidden>আবার আনুন</button></div>
        <div id="qHits" hidden></div>
        <noscript><a href="{{ route('subadmin.books') }}">বইয়ের তালিকা খুলুন</a></noscript>
        <button type="button" id="qJump" class="s3d-btn s3d-btn--green w-100 mt-3" hidden></button>
    </section>

    <section class="s3d-card" style="--c:#059669" id="qBill">
        <h3>বিল</h3>
        <p class="sb-none" id="qEmpty">এখনো কোনো বই নেওয়া হয়নি।</p>
        <div id="qCart"></div>
        <div class="q-total"><span>মোট</span><b id="qTotal">৳০</b></div>
        <div class="sb-form">
            <label>বাড়তি ছাড় (%)<input type="number" id="qOff" class="form-control" min="0" max="100" step="0.5" inputmode="decimal"></label>
            <label>কত টাকা দিলেন<input type="number" id="qPaid" class="form-control" min="0" step="0.01" inputmode="decimal" placeholder="খালি = পুরো টাকা"></label>
            <label>মাধ্যম<select id="qWay" class="form-select">@foreach(array_diff_key(\App\Models\SellerCollection::WORDS, ['bank' => 1]) as $k => $w)<option value="{{ $k }}">{{ $w }}</option>@endforeach</select></label>
            <label>ক্রেতার নাম<input type="text" id="qName" class="form-control" maxlength="191" placeholder="নগদ ক্রেতা"></label>
            <label>ফোন<input type="tel" id="qPhone" class="form-control" maxlength="20"></label>
            @if($fairs->isNotEmpty())<label>মেলা<select id="qFair" class="form-select"><option value="">মেলার বাইরে</option>@foreach($fairs as $f)<option value="{{ $f->id }}" @selected($loop->first)>{{ $f->name }}</option>@endforeach</select></label>@endif
        </div>
        <p class="fw-bold text-danger my-2" id="qRest" role="status"></p>
        <button type="button" id="qSave" class="s3d-btn s3d-btn--green w-100 py-3" disabled>বিল করুন</button>
        <small class="text-muted d-block mt-2">মুদ্রিত দামের ওপর সর্বোচ্চ {{ \App\Support\Bn::num($maxDiscount, fmod($maxDiscount, 1) ? 1 : 0) }}% ছাড় দেওয়া যায়।</small>
    </section>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/seller-quick.js') }}?v={{ @filemtime(public_path('js/seller-quick.js')) ?: 1 }}"></script>@endpush

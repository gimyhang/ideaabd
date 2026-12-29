{{-- A bill as its customer sees it, opened with the secret link. No account, nothing for search engines. --}}
@extends('layouts.app')
@section('title', 'বিল ' . $bill->bill_no)
@section('noindex', '1')
@php
    use App\Support\Bn;
    $due = $bill->isSale() ? (float) $bill->due_amount : 0;
    $words = ['bkash' => 'বিকাশ', 'nagad' => 'নগদ (Nagad)', 'bank' => 'ব্যাংক'];
@endphp
@section('content')
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">
<div class="container py-4" style="max-width: 720px">
    @include('seller.partials.flash')
    <section class="s3d-card" style="--c:#4338ca">
        <div class="d-flex justify-content-between flex-wrap gap-2"><div><h1 class="h5 fw-bold mb-1">{{ $bill->isSale() ? 'বিল' : ($bill->type === 'challan' ? 'চালান' : 'কোটেশন') }} {{ $bill->bill_no }}</h1><small class="text-muted">{{ Bn::date($bill->bill_date) }} · {{ $bill->customer_name }}</small></div>
            @if($bill->isSale())<span class="badge align-self-start {{ $due > 0 ? 'bg-warning text-dark' : 'bg-success' }}">{{ $due > 0 ? 'বাকি আছে' : 'পরিশোধিত' }}</span>@endif</div>
        <div class="mt-3">
            @foreach((array) $bill->items as $i)
                @php $qty = (int) ($i['qty'] ?? $i['quantity'] ?? 1); @endphp
                @if($qty > 0)<div class="sb-line"><span>{{ $i['title'] ?? 'বই' }} <small class="text-muted">× {{ Bn::num($qty) }}</small></span><b>{{ Bn::tk($i['line_total'] ?? $qty * (float) ($i['price'] ?? 0)) }}</b></div>@endif
            @endforeach
        </div>
        <div class="sb-line fs-5"><span>মোট</span><b>{{ Bn::tk($bill->total) }}</b></div>
        @if($bill->isSale())<div class="sb-line"><span>দেওয়া হয়েছে</span><b>{{ Bn::tk($bill->paid_amount) }}</b></div>@endif
        @if($due > 0)<div class="sb-line text-danger"><span>বাকি</span><b>{{ Bn::tk($due) }}</b></div>@endif
        <p class="small text-muted mt-3 mb-0">বিক্রেতা: {{ $bill->seller?->name }}@if($bill->seller?->phone) · <a href="tel:{{ $bill->seller->phone }}">{{ $bill->seller->phone }}</a>@endif</p>
    </section>

    @if($due > 0 && $payTo)
        <section class="s3d-card" style="--c:#059669">
            <h3>টাকা দিন</h3>
            @foreach($payTo as [$method, $number])<div class="sb-line"><span>{{ $words[$method] ?? $method }}<b class="d-block fs-5">{{ $number }}</b></span><button type="button" class="s3d-btn s3d-btn--blue s3d-btn--sm" data-copy="{{ $number }}">নম্বর কপি</button></div>@endforeach
            <p class="small my-2">টাকা পাঠিয়ে লেনদেন নম্বর (TrxID) লিখুন। বিক্রেতা মিলিয়ে দেখে বিলে লিখবেন।</p>
            <form method="POST" action="{{ route('bill.public.claim', $bill->public_token) }}" class="sb-form">
                @csrf
                <label>মাধ্যম<select name="method" class="form-select">@foreach($payTo as [$method])<option value="{{ $method }}">{{ $words[$method] ?? $method }}</option>@endforeach</select></label>
                <label>কত টাকা<input type="number" name="amount" min="1" step="0.01" class="form-control" value="{{ old('amount', $due) }}" inputmode="decimal" required></label>
                <label>TrxID<input name="trx" class="form-control" maxlength="30" value="{{ old('trx') }}" autocomplete="off" required></label>
                <button class="s3d-btn s3d-btn--green s3d-btn--sm">জানিয়ে দিন</button>
            </form>
        </section>
    @endif

    <section class="s3d-card" style="--c:#d97706">
        <h3>কেমন লাগল?</h3>
        <form method="POST" action="{{ route('bill.public.feedback', $bill->public_token) }}">
            @csrf
            <div class="d-flex flex-wrap gap-3 mb-2" role="radiogroup" aria-label="কত তারা">@foreach([5 => 'খুব ভালো', 4 => 'ভালো', 3 => 'মোটামুটি', 2 => 'ভালো না', 1 => 'খারাপ'] as $n => $w)<label><input type="radio" class="form-check-input" name="rating" value="{{ $n }}" @checked((int) old('rating', $feedback?->rating) === $n) required> {{ $w }}</label>@endforeach</div>
            <textarea name="comment" class="form-control mb-2" rows="2" maxlength="1000" placeholder="কিছু বলতে চাইলে লিখুন" aria-label="মতামত">{{ old('comment', $feedback?->comment) }}</textarea>
            <button class="s3d-btn s3d-btn--amber s3d-btn--sm">{{ $feedback ? 'মতামত বদলান' : 'মতামত দিন' }}</button>
        </form>
    </section>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/seller-tools.js') }}?v={{ @filemtime(public_path('js/seller-tools.js')) ?: 1 }}"></script>@endpush

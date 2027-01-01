@extends('layouts.admin')
@php
    use App\Support\Bn;
    $sum = fn ($k) => $receipts->sum('sum.' . $k);
    $lines = collect((array) old('items', []))->filter(fn ($i) => is_array($i))->values();
@endphp

@section('title', 'অন্য প্রকাশনীর জমা বই')
@section('heading', 'অন্য প্রকাশনীর জমা বই')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.stalls.index') }}">স্টল</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.stalls.show', $stall) }}">{{ $stall->name }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">জমা বই</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fair-stalls.css') }}?v={{ @filemtime(public_path('css/fair-stalls.css')) }}">
@endpush

@section('content')
<div class="fs">
    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $tone)
        @if(session($k))<div class="alert alert-{{ $tone }} py-2"{{ $k === 'error' ? ' data-keep' : '' }}>{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger py-2" data-keep>{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.pos.stalls.receipts.store', $stall) }}" class="s3d-card" style="--c: #047857" id="receiveForm" data-books="{{ route('admin.pos.stalls.receipts.books', $stall) }}" data-lines="{{ $lines->toJson() }}" autocomplete="off">
        @csrf
        <input type="hidden" name="submit_key" value="{{ $key }}">
        <h3>{{ $stall->name }}: বই নিন</h3>
        <div class="fr-form">
            <label class="fs-f">কে দিলেন<input class="form-control" name="giver_name" list="frGivers" required maxlength="150" value="{{ old('giver_name') }}" placeholder="প্রকাশনী বা ব্যক্তি"></label>
            <label class="fs-f">মোবাইল<input class="form-control" name="giver_phone" inputmode="tel" maxlength="20" value="{{ old('giver_phone') }}"></label>
            <label class="fs-f">আমাদের কমিশন %<input class="form-control" name="commission" inputmode="decimal" required maxlength="6" value="{{ old('commission') }}"></label>
            <label class="fs-f">তারিখ<input type="date" class="form-control" name="received_on" required max="{{ today()->toDateString() }}" value="{{ old('received_on', today()->toDateString()) }}"></label>
        </div>
        <datalist id="frGivers">@foreach($givers as $g)<option value="{{ $g }}"></option>@endforeach</datalist>
        <datalist id="frPubs">@foreach($publishers as $p)<option value="{{ $p }}"></option>@endforeach</datalist>

        <div class="fr-find">
            <input type="search" class="form-control" id="frFind" placeholder="বইয়ের নাম, লেখক বা কোড" aria-label="বই খুঁজুন" aria-controls="frHits">
            <button type="button" class="s3d-btn s3d-btn--blue s3d-btn--sm" id="frNew">নতুন বই যোগ</button>
            <ul class="fr-hits" id="frHits" hidden></ul>
        </div>
        <div class="fr-scroll" id="frBox" hidden>
            <table class="fs-table fr-lines fr-stack">
                <thead><tr><th>বই</th><th class="fs-n">দাম ৳</th><th class="fs-n">কপি</th><th><span class="visually-hidden">বাদ</span></th></tr></thead>
                <tbody id="frLines"></tbody>
            </table>
        </div>
        <div class="fr-sum" id="frSum" role="status"></div>
        <label class="fs-f">নোট<input class="form-control" name="note" maxlength="250" value="{{ old('note') }}"></label>
        <button class="s3d-btn s3d-btn--green" id="frSave">স্টলে যোগ করুন</button>
    </form>

    @if($receipts->isNotEmpty())
        <section class="s3d-card" style="--c: #1d4fc4" id="receipts">
            <h3>চালান</h3>
            <div class="fr-scroll"><table class="fs-table fr-stack">
                <thead><tr><th>কে দিলেন</th><th class="fs-n">নিয়েছি</th><th class="fs-n">বিক্রি</th><th class="fs-n">ফেরত</th><th class="fs-n">বাকি</th><th class="fs-n">পাওনা</th></tr></thead>
                <tbody>
                    @foreach($receipts as $r)
                        <tr>
                            <td><a class="fr-row" href="{{ route('admin.pos.stalls.receipts.show', $r) }}"><b>{{ $r->giver_name }}</b><small>{{ Bn::date($r->received_on) }} · {{ $r->receipt_no }}</small></a></td>
                            <td class="fs-n" data-label="নিয়েছি">@bn($r->sum['copies'])</td><td class="fs-n" data-label="বিক্রি">@bn($r->sum['sold'])</td><td class="fs-n" data-label="ফেরত">@bn($r->sum['returned'])</td><td class="fs-n" data-label="বাকি">@bn($r->sum['left'])</td>
                            <td class="fs-n" data-label="পাওনা">{{ Bn::tk($r->sum['owed'] + $r->sum['due']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>মোট</th><th class="fs-n">@bn($sum('copies'))</th><th class="fs-n">@bn($sum('sold'))</th><th class="fs-n">@bn($sum('returned'))</th><th class="fs-n">@bn($sum('left'))</th><th class="fs-n">{{ Bn::tk($sum('owed') + $sum('due')) }}</th></tr></tfoot>
            </table></div>
        </section>
    @endif
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/fair-receive.js') }}?v={{ @filemtime(public_path('js/fair-receive.js')) }}" defer></script>
@endpush

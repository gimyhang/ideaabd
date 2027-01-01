@extends('seller.layout')
@section('title', 'ক্রেতা')
@php
    use App\Models\SellerCustomer; use App\Support\Bn;
    $of = auth()->user()->isAdmin() ? ['seller_id' => $seller->id] : [];
    $keep = $of + array_filter(['search' => $search, 'group' => $group]);
    $may = \App\Http\Middleware\SellerDesk::open('subadmin.customers.save');
    $pick = $may && (!$smsNo || auth()->user()->isAdmin());   // the ticks are for the SMS only
@endphp
@section('page')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h1 class="h4 fw-bold mb-0">ক্রেতা <small class="text-muted fs-6">{{ Bn::num($rows->total()) }} জন</small></h1>
        <a class="btn btn-sm btn-outline-success rounded-pill" data-no-loading href="{{ route('subadmin.customers', $keep + ['view' => $view, 'export' => 'csv']) }}">CSV নামান</a>
    </div>
    <div class="sb-pills" role="group" aria-label="কারা">
        @foreach(\App\Http\Controllers\Seller\CustomerController::VIEWS as $k => $label)<a href="{{ route('subadmin.customers', $keep + array_filter(['view' => $k])) }}" @class(['active' => $view === $k])>{{ $label }}</a>@endforeach
    </div>
    <form method="GET" action="{{ route('subadmin.customers') }}" class="d-flex flex-wrap gap-2 sp-search-line">
        @foreach($of + array_filter(['view' => $view]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <input type="search" name="search" value="{{ $search }}" class="form-control w-auto flex-grow-1" style="max-width: 320px" placeholder="নাম, ফোন বা প্রতিষ্ঠান" aria-label="খুঁজুন">
        <select name="group" class="form-select w-auto" aria-label="গ্রুপ"><option value="">সব গ্রুপ</option>@foreach(SellerCustomer::GROUPS as $k => $g)<option value="{{ $k }}" @selected($group === $k)>{{ $g }}</option>@endforeach</select>
        <button class="s3d-btn s3d-btn--blue s3d-btn--sm">খুঁজুন</button>
    </form>

    <section class="s3d-card" style="--c:#0891b2">
        @if($rows->isEmpty())
            <p class="sb-none">এই তালিকায় কেউ নেই।</p>
        @else
            <table class="sb-table sb-stack" data-no-wrap data-rsp="off">
                <thead><tr>@if($pick)<th><input type="checkbox" class="form-check-input" id="allRows" aria-label="সবাইকে বাছুন"></th>@endif<th>ক্রেতা</th><th>গ্রুপ</th><th class="text-end">বিল</th><th class="text-end">মোট</th><th class="text-end">বাকি</th><th>শেষ কেনা</th><th></th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    <tr>
                        @if($pick)<td class="sp-tick"><input type="checkbox" class="form-check-input" name="keys[]" value="{{ $r->key }}" form="smsForm" aria-label="{{ $r->name }}"></td>@endif
                        <td class="full"><a class="fw-bold" href="{{ route('subadmin.customers', $of + ($r->phone ? ['phone' => $r->phone] : ['name' => $r->name])) }}">{{ $r->name }}</a>
                            <small class="d-block text-muted">{{ implode(' · ', array_filter([$r->phone, $r->org, $r->info?->area])) }}</small>
                            @if($r->info?->contact_on)<small class="d-block">যোগাযোগ: {{ Bn::date($r->info->contact_on) }}</small>@endif
                            @if($r->due > 0 && $r->info?->promise_on)<small @class(['d-block', 'text-danger fw-bold' => $r->info->promise_on->lt(today())])>দেওয়ার কথা: {{ Bn::date($r->info->promise_on) }}</small>@endif</td>
                        <td data-label="গ্রুপ">{{ SellerCustomer::GROUPS[$r->info?->group ?? 'person'] ?? '' }}</td>
                        <td data-label="বিল" class="text-end">{{ Bn::num($r->bills) }}</td>
                        <td data-label="মোট" class="text-end">{{ Bn::tk($r->total) }}</td>
                        <td data-label="বাকি" @class(['text-end', 'text-danger fw-bold' => $r->due > 0])>{{ Bn::tk($r->due) }}</td>
                        <td data-label="শেষ কেনা">{{ $r->last ? Bn::date($r->last) : '—' }}</td>
                        <td class="full">@include('seller.partials.remind', ['name' => $r->name, 'phone' => $r->phone, 'due' => $r->due])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="mt-3">{{ $rows->links() }}</div>
        @endif
    </section>

    @if($may)
    <div class="sb-two">
        @if($pick)
        <section class="s3d-card" style="--c:#7c3aed">
            <h3>বাছাই করা ক্রেতাদের SMS</h3>
            @if($smsNo)<p class="sb-none">{{ $smsNo }}</p>
            @else
                <form method="POST" action="{{ route('subadmin.customers.sms') }}" id="smsForm" onsubmit="return confirm('বাছাই করা ক্রেতাদের SMS যাবে। ঠিক আছে?')">
                    @include('seller.partials.own')
                    <textarea name="message" class="form-control" rows="3" maxlength="500" required aria-label="বার্তা">{{ old('message', '{নাম}, আপনার বইয়ের {বাকি} বাকি আছে। সুবিধামতো পরিশোধ করুন।') }}</textarea>
                    <p class="small text-muted my-2">{নাম} ও {বাকি} লিখলে প্রত্যেকের নিজের নাম ও টাকা বসে। আজ আর {{ Bn::num($smsLeft) }}টি পাঠানো যাবে।</p>
                    <button class="s3d-btn s3d-btn--sm">SMS পাঠান</button>
                </form>
            @endif
        </section>
        @endif
        <section class="s3d-card" style="--c:#059669">
            <details @if($errors->any() && old('name') !== null) open @endif><summary>নতুন ক্রেতা</summary>
                <form method="POST" action="{{ route('subadmin.customers.save') }}" class="sb-form">
                    @include('seller.partials.own')
                    <label>নাম<input name="name" class="form-control" maxlength="191" value="{{ old('name') }}" required></label>
                    <label>ফোন<input type="tel" name="phone" class="form-control" maxlength="20" value="{{ old('phone') }}"></label>
                    <label>প্রতিষ্ঠান<input name="org" class="form-control" maxlength="191" value="{{ old('org') }}"></label>
                    <label>গ্রুপ<select name="group" class="form-select">@foreach(SellerCustomer::GROUPS as $k => $g)<option value="{{ $k }}" @selected(old('group') === $k)>{{ $g }}</option>@endforeach</select></label>
                    <label class="wide">ঠিকানা<input name="address" class="form-control" maxlength="500" value="{{ old('address') }}"></label>
                    <button class="s3d-btn s3d-btn--green s3d-btn--sm">যোগ করুন</button>
                </form>
            </details>
            <hr>
            <details><summary>Excel থেকে আনুন</summary>
                <p class="small text-muted">প্রথম সারিতে কলামের নাম দিন: নাম, ফোন, প্রতিষ্ঠান, গ্রুপ, এলাকা, ঠিকানা। .xlsx বা .csv, সর্বোচ্চ ৩ MB। যাদের ফোন আগেই আছে তারা বাদ যাবে।</p>
                <form method="POST" action="{{ route('subadmin.customers.import') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
                    @include('seller.partials.own')
                    <input type="file" name="file" accept=".xlsx,.csv" class="form-control form-control-sm w-auto" aria-label="ফাইল" required>
                    <button class="s3d-btn s3d-btn--green s3d-btn--sm">আপলোড</button>
                </form>
            </details>
        </section>
    </div>
    <script>
        document.getElementById('allRows')?.addEventListener('change', e => document.querySelectorAll('input[name="keys[]"]').forEach(b => { b.checked = e.target.checked; }));
    </script>
    @endif
@endsection

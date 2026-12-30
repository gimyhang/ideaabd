@extends('seller.layout')
@section('title', $info->name)
@php
    use App\Models\SellerCustomer; use App\Support\Bn;
    $of = auth()->user()->isAdmin() ? ['seller_id' => $seller->id] : [];
    $may = \App\Http\Middleware\SellerDesk::open('subadmin.customers.save');
    $who = $info->phone ? ['phone' => $info->phone, 'name' => $info->name] : ['name' => $info->name];
@endphp
@section('page')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div><h1 class="h4 fw-bold mb-0">{{ $info->name }}</h1>
            <small class="text-muted">{{ implode(' · ', array_filter([$info->phone, $info->org, SellerCustomer::GROUPS[$info->group] ?? null, $info->area, $info->address])) }}</small></div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            @include('seller.partials.remind', ['name' => $info->name, 'phone' => (string) $info->phone, 'due' => (float) $sums->due])
            @if(\App\Http\Middleware\SellerDesk::open('subadmin.bills.create'))<a class="s3d-btn s3d-btn--green s3d-btn--sm" href="{{ route('subadmin.bills.create', $of + $who) }}">নতুন বিল</a>@endif
            <a class="btn btn-sm btn-outline-secondary rounded-pill" href="{{ route('subadmin.customers', $of) }}">সব ক্রেতা</a>
        </div>
    </div>
    <div class="s3d-stats">
        <div class="s3d-stat"><small>{{ Bn::num($sums->bills) }}টি বিলে মোট</small><b>{{ Bn::tk($sums->total) }}</b></div>
        <div class="s3d-stat s3d-stat--green"><small>দিয়েছেন</small><b>{{ Bn::tk($sums->paid) }}</b></div>
        <div class="s3d-stat s3d-stat--rose"><small>বাকি{{ $limit !== null ? ' (সীমা ' . Bn::tk($limit) . ')' : '' }}</small><b>{{ Bn::tk($sums->due) }}</b></div>
        @if($points['earned'] || $points['used'])<div class="s3d-stat s3d-stat--violet"><small>পয়েন্ট জমা</small><b>{{ Bn::num($points['left']) }}</b></div>@endif
    </div>

    <section class="s3d-card" style="--c:#2563eb">
        <h3>বিল</h3>
        @forelse($bills as $b)
            <div class="sb-line">
                <span>@if(\App\Http\Middleware\SellerDesk::open('subadmin.bills.show'))<a class="fw-bold" href="{{ route('subadmin.bills.show', $b) }}">{{ $b->bill_no }}</a>@else<b>{{ $b->bill_no }}</b>@endif <small class="text-muted">· {{ Bn::date($b->bill_date) }}</small></span>
                <span>{{ Bn::tk($b->total) }}@if($b->due_amount > 0) <b class="text-danger">বাকি {{ Bn::tk($b->due_amount) }}</b>@endif</span>
                @if($b->due_amount > 0 && \App\Http\Middleware\SellerDesk::open('subadmin.bills.quick-pay'))<button type="button" class="s3d-btn s3d-btn--green s3d-btn--sm" data-pay-bill="{{ route('subadmin.bills.quick-pay', $b) }}" data-no="{{ $b->bill_no }}" data-due="{{ (float) $b->due_amount }}" data-method="{{ $b->payment_method }}" data-since="{{ $b->bill_date->toDateString() }}">টাকা নিন</button>@endif
            </div>
        @empty
            <p class="sb-none">এখনো কোনো বিল নেই।</p>
        @endforelse
        <div class="mt-3">{{ $bills->links() }}</div>
        @if($sums->bills > 0 && $may)
            <form method="GET" action="{{ route('subadmin.customers.statement') }}" target="_blank" rel="noopener" class="sb-form mt-3">
                @foreach($of + ['key' => $key] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <label>কবে থেকে<input type="date" name="from" class="form-control" max="{{ today()->toDateString() }}"></label>
                <label>কবে পর্যন্ত<input type="date" name="to" class="form-control" max="{{ today()->toDateString() }}"></label>
                <button class="s3d-btn s3d-btn--slate s3d-btn--sm">খতিয়ান প্রিন্ট</button>
            </form>
        @endif
    </section>

    @if($may)
    <div class="sb-two">
        <section class="s3d-card" style="--c:#059669">
            <h3>ক্রেতার তথ্য</h3>
            <form method="POST" action="{{ route('subadmin.customers.save') }}" class="sb-form">
                @include('seller.partials.own')
                <input type="hidden" name="key" value="{{ $key }}">
                <label>নাম<input name="name" class="form-control" maxlength="191" value="{{ old('name', $info->name) }}" required></label>
                <label>ফোন<input type="tel" name="phone" class="form-control" maxlength="20" value="{{ old('phone', $info->phone) }}"></label>
                <label>প্রতিষ্ঠান<input name="org" class="form-control" maxlength="191" value="{{ old('org', $info->org) }}"></label>
                <label>গ্রুপ<select name="group" class="form-select">@foreach(SellerCustomer::GROUPS as $k => $g)<option value="{{ $k }}" @selected(old('group', $info->group) === $k)>{{ $g }}</option>@endforeach</select></label>
                <label>এলাকা<input name="area" class="form-control" maxlength="60" list="districts" value="{{ old('area', $info->area) }}"><datalist id="districts">@foreach($districts as $d)<option value="{{ $d }}">@endforeach</datalist></label>
                <label>সর্বোচ্চ কত বাকি রাখা যাবে (৳)<input type="number" name="credit_limit" min="0" step="0.01" class="form-control" value="{{ old('credit_limit', $info->credit_limit) }}" placeholder="সাধারণ নিয়ম"></label>
                <label>বাকি দেওয়ার তারিখ<input type="date" name="promise_on" class="form-control" value="{{ old('promise_on', $info->promise_on?->toDateString()) }}"></label>
                <label>পরের যোগাযোগ<input type="date" name="contact_on" class="form-control" value="{{ old('contact_on', $info->contact_on?->toDateString()) }}"></label>
                <label class="wide">ঠিকানা<input name="address" class="form-control" maxlength="500" value="{{ old('address', $info->address) }}"></label>
                <label class="wide">নোট<textarea name="note" rows="3" class="form-control" maxlength="3000">{{ old('note', $info->note) }}</textarea></label>
                <div class="form-check wide"><input type="hidden" name="auto_remind" value="0"><input type="checkbox" class="form-check-input" id="autoRemind" name="auto_remind" value="1" @checked(old('auto_remind', $info->auto_remind))>
                    <label for="autoRemind">কথা দেওয়া তারিখ পার হলে নিজে নিজে তাগাদার SMS যাবে</label>@if($smsNo)<small class="d-block text-muted">{{ $smsNo }}</small>@endif</div>
                <button class="s3d-btn s3d-btn--green s3d-btn--sm">সংরক্ষণ</button>
            </form>
        </section>
        <div class="sb-page">
            <section class="s3d-card" style="--c:#d97706">
                <h3>মতামত</h3>
                @forelse($views as $v)
                    <div class="sb-line small"><span><b>{{ Bn::num($v->rating) }}/৫</b> · {{ $v->bill?->bill_no }}@if($v->comment)<span class="d-block">{{ $v->comment }}</span>@endif</span></div>
                @empty<p class="sb-none">এখনো মতামত আসেনি। বিলের লিংক পাঠালে ক্রেতা সেখানেই মতামত দিতে পারেন।</p>@endforelse
            </section>
            @if($others->isNotEmpty())
            <section class="s3d-card" style="--c:#e11d48">
                <details><summary>একই মানুষ দুই নামে আছেন?</summary>
                    <form method="POST" action="{{ route('subadmin.customers.merge') }}" class="sb-form" onsubmit="return confirm('{{ e(addslashes($info->name)) }}-এর সব বিল বেছে নেওয়া ক্রেতার নামে যাবে। এটি ফেরানো যায় না।')">
                        @include('seller.partials.own')
                        <input type="hidden" name="from" value="{{ $key }}">
                        <label class="wide">কোন নামটি থাকবে<select name="to" class="form-select" required><option value="">বেছে নিন</option>@foreach($others as $k => $n)<option value="{{ $k }}">{{ $n }}{{ (string) $k !== (string) $n ? ' · ' . $k : '' }}</option>@endforeach</select></label>
                        <button class="s3d-btn s3d-btn--rose s3d-btn--sm">এক করুন</button>
                    </form>
                </details>
            </section>
            @endif
        </div>
    </div>
    @endif
    @include('seller.partials.pay-dialog')
@endsection

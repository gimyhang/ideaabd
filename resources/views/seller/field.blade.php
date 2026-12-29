@extends('seller.layout')
@section('title', 'মাঠের কাজ')
@php
    use App\Support\Bn; use App\Models\SellerVisit; use App\Models\SellerAttendance;
    $of = auth()->user()->isAdmin() ? ['seller_id' => $seller->id] : [];
    $map = fn ($p) => 'https://www.google.com/maps?q=' . rawurlencode($p);
    $time = fn ($t) => Bn::digits($t->format('h:i')) . ($t->format('A') === 'AM' ? ' সকাল' : ' বিকেল');
@endphp
@section('page')
    <div class="sb-two">
        <section class="s3d-card" style="--c:#059669">
            <h3>আজকের হাজিরা</h3>
            @if($today)
                <p class="mb-0"><b>{{ SellerAttendance::STATUSES[$today->status] ?? $today->status }}</b>@if($today->checked_at) · {{ $time($today->checked_at) }}@endif @if($today->place) · <a target="_blank" rel="noopener noreferrer" href="{{ $map($today->place) }}">জায়গা দেখুন</a>@endif</p>
            @else
                <form method="POST" action="{{ route('subadmin.field.check-in') }}" data-place>@include('seller.partials.own')<input type="hidden" name="place"><button class="s3d-btn s3d-btn--green w-100 py-3">হাজিরা দিন</button></form>
                <small class="text-muted">সময়ের সঙ্গে আপনি কোথায় আছেন সেটিও অফিস দেখবে। ফোন অনুমতি চাইলে দিন।</small>
            @endif
            <p class="small mt-3 mb-0">এ মাসে উপস্থিত {{ Bn::num($attendance['present']) }}, দেরি {{ Bn::num($attendance['late']) }}, অনুপস্থিত {{ Bn::num($attendance['absent']) }} দিন</p>
        </section>
        <section class="s3d-card" style="--c:#d97706">
            <h3>ছুটি চাই</h3>
            <form method="POST" action="{{ route('subadmin.field.leave') }}" class="sb-form">
                @include('seller.partials.own')
                <label>কবে থেকে<input type="date" name="from" class="form-control" value="{{ old('from') }}" min="{{ today()->subDays(7)->toDateString() }}" required></label>
                <label>কবে পর্যন্ত<input type="date" name="to" class="form-control" value="{{ old('to') }}" min="{{ today()->subDays(7)->toDateString() }}" required></label>
                <label class="wide">কারণ<input name="message" class="form-control" maxlength="500" value="{{ old('message') }}" required></label>
                <button class="s3d-btn s3d-btn--amber s3d-btn--sm">আবেদন করুন</button>
            </form>
            @if($leaves->isNotEmpty())<div class="mt-3">@include('seller.partials.asks', ['asks' => $leaves])</div>@endif
        </section>
    </div>

    <section class="s3d-card" style="--c:#2563eb">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h3 class="mb-0">{{ $day->isToday() ? 'আজ' : Bn::date($day) }} কোথায় যাব</h3>
            <form method="GET" action="{{ route('subadmin.field') }}" class="d-flex gap-2">@foreach($of as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="date" name="day" value="{{ $day->toDateString() }}" class="form-control form-control-sm" aria-label="দিন" onchange="this.form.submit()"></form>
        </div>
        @forelse($visits as $v)
            <div class="sb-line">
                <span><b>{{ Bn::num($loop->iteration) }}. {{ $v->place }}</b> <span class="badge {{ ['planned' => 'bg-primary', 'done' => 'bg-success', 'missed' => 'bg-secondary'][$v->status] }}">{{ SellerVisit::STATUSES[$v->status] }}</span>
                    <small class="d-block text-muted">{{ implode(' · ', array_filter([$v->address, $v->phone, $v->note])) }}</small>
                    @if($v->photo_path || $v->location)<small class="d-block">@if($v->photo_path)<a target="_blank" rel="noopener" href="{{ route('subadmin.field.photo', $v) }}">ছবি</a>@endif @if($v->location) <a target="_blank" rel="noopener noreferrer" href="{{ $map($v->location) }}">জায়গা</a>@endif</small>@endif</span>
                @if($v->status === 'planned')
                    <details class="w-100"><summary class="small">কাজ শেষ করুন</summary>
                        <form method="POST" action="{{ route('subadmin.field.visit-update', $v) }}" enctype="multipart/form-data" class="sb-form" data-place>
                            @include('seller.partials.own')<input type="hidden" name="location">
                            <label>ছবি<input type="file" name="photo" accept="image/*" capture="environment" class="form-control form-control-sm"></label>
                            <label>কী হলো<input name="note" class="form-control form-control-sm" maxlength="1000" value="{{ $v->note }}"></label>
                            <div class="d-flex flex-wrap gap-2 wide">
                                <button name="action" value="done" class="s3d-btn s3d-btn--green s3d-btn--sm">গিয়েছি</button>
                                <button name="action" value="missed" class="s3d-btn s3d-btn--slate s3d-btn--sm" data-no-place>হয়নি</button>
                                @unless($loop->first)<button name="action" value="up" class="s3d-btn s3d-btn--blue s3d-btn--sm" data-no-place>আগে যাব</button>@endunless
                                <button name="action" value="delete" class="s3d-btn s3d-btn--rose s3d-btn--sm" data-no-place onclick="return confirm('তালিকা থেকে সরাবেন?')">সরান</button>
                            </div>
                        </form>
                    </details>
                @endif
            </div>
        @empty<p class="sb-none">এই দিনে কোনো ভিজিট নেই।</p>@endforelse
        @if($route)<a class="s3d-btn s3d-btn--blue s3d-btn--sm mt-3" target="_blank" rel="noopener noreferrer" href="{{ $route }}">পথ দেখুন (Google Maps)</a>@endif
        <details class="mt-3" @if($errors->has('place')) open @endif><summary>নতুন ভিজিট</summary>
            <form method="POST" action="{{ route('subadmin.field.visit') }}" class="sb-form">
                @include('seller.partials.own')
                <label>কোথায়<input name="place" class="form-control" maxlength="191" placeholder="স্কুল, দোকান বা ক্রেতা" required></label>
                <label>ঠিকানা<input name="address" class="form-control" maxlength="255"></label>
                <label>ফোন<input type="tel" name="phone" class="form-control" maxlength="20"></label>
                <label>দিন<input type="date" name="visit_on" class="form-control" value="{{ $day->toDateString() }}" required></label>
                <label class="wide">কেন যাব<input name="note" class="form-control" maxlength="1000"></label>
                <button class="s3d-btn s3d-btn--blue s3d-btn--sm">যোগ করুন</button>
            </form>
        </details>
    </section>

    <div class="sb-two">
        <section class="s3d-card" style="--c:#7c3aed">
            <h3>কাজের তালিকা</h3>
            @forelse($tasks as $t)
                <div class="sb-line">
                    <span @class(['text-decoration-line-through text-muted' => $t->done_at])>{{ $t->title }}@if($t->due_on)<small @class(['d-block', 'text-danger fw-bold' => !$t->done_at && $t->due_on->lte(today())])>{{ Bn::date($t->due_on) }}</small>@endif</span>
                    <form method="POST" action="{{ route('subadmin.field.task-update', $t) }}" class="d-flex gap-2">@include('seller.partials.own')
                        <button name="action" value="toggle" class="s3d-btn s3d-btn--green s3d-btn--sm">{{ $t->done_at ? 'আবার খুলুন' : 'শেষ' }}</button><button name="action" value="delete" class="btn btn-sm btn-link text-danger">মুছুন</button></form>
                </div>
            @empty<p class="sb-none">কোনো কাজ বাকি নেই।</p>@endforelse
            <form method="POST" action="{{ route('subadmin.field.task') }}" class="d-flex flex-wrap gap-2 mt-3">
                @include('seller.partials.own')
                <input name="title" class="form-control flex-grow-1 w-auto" maxlength="255" placeholder="নতুন কাজ" aria-label="কাজ" required><input type="date" name="due_on" class="form-control w-auto" aria-label="কবে">
                <button class="s3d-btn s3d-btn--sm">যোগ</button>
            </form>
        </section>
        <section class="s3d-card" style="--c:#e11d48">
            <h3>বইমেলা ও স্টল</h3>
            @forelse($fairs as $f)
                <div class="mb-3">
                    <b>{{ $f['fair']->name }}</b> <small class="text-muted">{{ implode(' · ', array_filter([$f['fair']->place, $f['fair']->stall ? 'স্টল ' . $f['fair']->stall : null, Bn::date($f['fair']->from_on) . ' – ' . Bn::date($f['fair']->to_on)])) }}</small>
                    <div class="sb-line small"><span>বিক্রি {{ Bn::tk($f['sales']) }} ({{ Bn::num($f['bills']) }}টি বিল)</span><span>ভাড়া {{ Bn::tk($f['fair']->rent) }} · খরচ {{ Bn::tk($f['spent']) }}</span><b @class([$f['left'] < 0 ? 'text-danger' : 'text-success'])>থাকল {{ Bn::tk($f['left']) }}</b></div>
                    <details><summary class="small">খরচ লিখুন</summary>
                        <form method="POST" action="{{ route('subadmin.field.fair-expense', $f['fair']) }}" class="sb-form">
                            @include('seller.partials.own')
                            <label>টাকা<input type="number" name="amount" min="1" step="0.01" class="form-control form-control-sm" required></label>
                            <label>কোথা থেকে<select name="source" class="form-select form-select-sm"><option value="sales">বিক্রির টাকা থেকে</option><option value="own">নিজের পকেট থেকে</option></select></label>
                            <label>কিসে<input name="note" class="form-control form-control-sm" maxlength="255" required></label>
                            <button class="s3d-btn s3d-btn--rose s3d-btn--sm">লিখুন</button>
                        </form></details>
                </div>
            @empty<p class="sb-none">কোনো মেলা যোগ করা হয়নি।</p>@endforelse
            <details><summary>নতুন মেলা</summary>
                <form method="POST" action="{{ route('subadmin.field.fair') }}" class="sb-form">
                    @include('seller.partials.own')
                    <label class="wide">মেলার নাম<input name="name" class="form-control" maxlength="191" required></label>
                    <label>জায়গা<input name="place" class="form-control" maxlength="191"></label>
                    <label>স্টল নম্বর<input name="stall" class="form-control" maxlength="60"></label>
                    <label>শুরু<input type="date" name="from_on" class="form-control" required></label>
                    <label>শেষ<input type="date" name="to_on" class="form-control" required></label>
                    <label>স্টলের ভাড়া (৳)<input type="number" name="rent" min="0" class="form-control"></label>
                    <button class="s3d-btn s3d-btn--rose s3d-btn--sm">যোগ করুন</button>
                </form></details>
        </section>
    </div>

    @if($recent->isNotEmpty())
        <section class="s3d-card" style="--c:#475569"><details><summary>শেষ ভিজিটগুলো</summary>
            @foreach($recent as $v)<div class="sb-line small"><span><b>{{ $v->place }}</b> · {{ Bn::date($v->visit_on) }}@if($v->note)<span class="d-block text-muted">{{ $v->note }}</span>@endif</span>@if($v->photo_path)<a target="_blank" rel="noopener" href="{{ route('subadmin.field.photo', $v) }}">ছবি</a>@endif @if($v->location)<a target="_blank" rel="noopener noreferrer" href="{{ $map($v->location) }}">জায়গা</a>@endif</div>@endforeach
        </details></section>
    @endif
@endsection

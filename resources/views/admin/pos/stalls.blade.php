@extends('layouts.admin')
@php use App\Support\Bn; $admin = auth()->user()->isAdmin(); @endphp

@section('title', 'বইমেলার স্টল ও সেলার')
@section('heading', 'বইমেলার স্টল ও সেলার')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.index') }}">কাউন্টার</a></li>
    <li class="breadcrumb-item active" aria-current="page">স্টল</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fair-stalls.css') }}?v={{ @filemtime(public_path('css/fair-stalls.css')) }}">
@endpush

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.pos.stall-report') }}" class="s3d-btn s3d-btn--slate s3d-btn--sm">সব হিসাব</a>
        <a href="{{ route('admin.pos.index') }}" class="s3d-btn s3d-btn--blue s3d-btn--sm">কাউন্টার</a>
    </div>
@endsection

@section('content')
<div class="fs">
    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $tone)
        @if(session($k))<div class="alert alert-{{ $tone }} py-2">{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger py-2" data-keep>{{ $errors->first() }}</div>@endif

    @if($stalls->isNotEmpty())
    <div class="fs-grid">
        @foreach($stalls as $s)
            @php $r = $open[$s->id] ?? null; $t = $sales[$s->id] ?? null; @endphp
            <a class="fs-stall{{ $s->is_active ? '' : ' is-off' }}" href="{{ route('admin.pos.stalls.show', $s) }}">
                <span class="fs-stall__top"><strong>{{ $s->name }}</strong><em class="{{ $r ? 'is-open' : '' }}">{{ !$s->is_active ? 'বন্ধ' : ($r ? 'রেজিস্টার খোলা' : 'রেজিস্টার খোলা নেই') }}</em></span>
                <span class="fs-stall__sub">{{ $s->address ?: '' }}@if($s->open_from){{ $s->address ? ' · ' : '' }}{{ Bn::date($s->open_from) }}@if($s->open_to) – {{ Bn::date($s->open_to) }}@endif @endif</span>
                <span class="fs-stall__nums"><span><b>৳@bn($t->net ?? 0)</b>আজ বিক্রি</span><span><b>@bn($t->bills ?? 0)</b>বিল</span><span><b>@bn((int) $s->units)</b>কপি আছে</span></span>
                @if($g = $teams[$s->id] ?? null)<span class="fs-stall__who">টার্গেট ৳@bn($g['target']) · <b>@bn($g['progress'])%</b> হয়েছে</span>@endif
                <span class="fs-stall__who">{{ ($people[$s->id] ?? collect())->map(fn ($p) => $p->user?->name)->implode(', ') ?: 'আজ কেউ বসানো নেই' }}</span>
                @if($r)<span class="fs-stall__who">খুলেছেন {{ $r->user?->name ?? '—' }}, {{ Bn::text($r->created_at->format('h:i')) }} · ড্রয়ারে ৳@bn((float) $r->current_cash)</span>@endif
            </a>
        @endforeach
    </div>
    @endif

    <div class="fs-two">
        <div>
            @if($unsent->isNotEmpty())
                <section class="s3d-card" style="--c: #a84a08" id="unsent">
                    <h3>যন্ত্রে জমা বিল</h3>
                    @foreach($unsent as $d)
                        <div class="sb-line"><span><b>{{ $d->user?->name }}</b><small class="d-block text-muted">শেষ যোগাযোগ {{ $d->seen_at ? Bn::text($d->seen_at->format('d/m h:i A')) : '—' }}@if($d->oldest_at) · পুরোনোটি {{ Bn::text($d->oldest_at->format('d/m h:i A')) }}@endif</small></span><b>@bn($d->unsent)টি · ৳@bn($d->amount)</b></div>
                    @endforeach
                </section>
            @endif
            @if($waiting->isNotEmpty())
                <section class="s3d-card" style="--c: #b45309">
                    <h3>অনুমোদন বাকি</h3>
                    <p class="mb-0">@foreach($waiting as $u)<a href="{{ route('subadmin.dashboard', ['seller_id' => $u->id]) }}">{{ $u->name }}</a>@if(!$loop->last), @endif @endforeach</p>
                </section>
            @endif
            @if($admin && $homeless->isNotEmpty() && $stalls->isNotEmpty())
                <section class="s3d-card" style="--c: #be123c">
                    <h3>কোনো স্টলে বসানো নেই</h3>
                    <p class="mb-0">{{ $homeless->pluck('name')->implode(', ') }}</p>
                </section>
            @endif
            @if($admin)
                <section class="s3d-card" id="notices">
                    <div class="d-flex justify-content-between align-items-center"><h3>কাউন্টারের খবর</h3>
                        @if($notices->whereNull('read_at')->isNotEmpty())<form method="POST" action="{{ route('admin.pos.stalls.notices.read') }}">@csrf<button class="s3d-btn s3d-btn--slate s3d-btn--sm">সব পড়েছি</button></form>@endif</div>
                    @forelse($notices as $n)
                        <div class="sb-line"><a class="fs-news{{ $n->read_at ? '' : ' is-new' }}" href="{{ route('admin.pos.stalls.notice', $n) }}">{{ $n->message }}</a><small class="text-muted">{{ Bn::text($n->created_at->format('d/m h:i A')) }}</small></div>
                    @empty
                        <p class="text-muted mb-0">এখনো কোনো খবর নেই।</p>
                    @endforelse
                </section>
            @endif
        </div>
        @if($admin)
        <form method="POST" action="{{ route('admin.pos.stalls.store') }}" class="s3d-card" style="--c: #047857" id="newStall">
            @csrf
            <h3>নতুন স্টল</h3>
            <label class="fs-f">নাম<input class="form-control" name="name" required maxlength="150" value="{{ old('name') }}" placeholder="বইমেলা স্টল ২৪১"></label>
            <label class="fs-f">জায়গা<input class="form-control" name="address" maxlength="255" value="{{ old('address') }}"></label>
            <div class="fs-pair">
                <label class="fs-f">শুরু<input type="date" class="form-control" name="open_from" value="{{ old('open_from') }}"></label>
                <label class="fs-f">শেষ<input type="date" class="form-control" name="open_to" value="{{ old('open_to') }}"></label>
            </div>
            <button class="s3d-btn s3d-btn--green w-100">স্টল তৈরি করুন</button>
        </form>
        @endif
    </div>
</div>
@endsection

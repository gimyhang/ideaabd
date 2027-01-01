@extends('layouts.admin')
@php use App\Support\Bn; $pubs = $books->pluck('pub')->unique()->sort()->values(); @endphp

@section('title', $stall->name)
@section('heading', $stall->name)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.stalls.index') }}">স্টল</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $stall->name }}</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/fair-stalls.css') }}?v={{ @filemtime(public_path('css/fair-stalls.css')) }}">
@endpush

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.pos.stall-report', ['stall' => $registers->first()?->name]) }}" class="s3d-btn s3d-btn--slate s3d-btn--sm">স্টলের হিসাব</a>
        <a href="{{ route('admin.pos.index') }}" class="s3d-btn s3d-btn--blue s3d-btn--sm">কাউন্টার</a>
    </div>
@endsection

@section('content')
<div class="fs">
    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $tone)
        @if(session($k))<div class="alert alert-{{ $tone }} py-2"{{ $k === 'error' ? ' data-keep' : '' }}>{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger py-2" data-keep>{{ $errors->first() }}</div>@endif

    <div class="fs-two fs-two--even">
        <section class="s3d-card" style="--c: #6d32d6" id="postings">
            <h3>কে কবে বসবেন</h3>
            @if($canPost)
                <form method="POST" action="{{ route('admin.pos.stalls.postings', $stall) }}" class="mb-2">
                    @csrf
                    @if($sellers->isEmpty())
                        <p class="text-muted">অনুমোদিত কোনো সেলার নেই।</p>
                    @else
                        <div class="fs-picks">
                            @foreach($sellers as $u)
                                <label><input type="checkbox" name="user_ids[]" value="{{ $u->id }}" @checked(in_array($u->id, (array) old('user_ids', [])))><span>{{ $u->name }}</span></label>
                            @endforeach
                        </div>
                        <div class="fs-pair">
                            <label class="fs-f">থেকে<input type="date" class="form-control" name="from_on" required value="{{ old('from_on', max(today()->toDateString(), $stall->open_from ? substr((string) $stall->open_from, 0, 10) : '')) }}"></label>
                            <label class="fs-f">পর্যন্ত<input type="date" class="form-control" name="to_on" required value="{{ old('to_on', $stall->open_to ? substr((string) $stall->open_to, 0, 10) : today()->toDateString()) }}"></label>
                        </div>
                        <button class="s3d-btn s3d-btn--green w-100">স্টলে বসান</button>
                    @endif
                </form>
            @endif
            @forelse($postings as $p)
                @php $now = $p->from_on->lte(today()) && $p->to_on->gte(today()); $past = $p->to_on->lt(today()); @endphp
                <div class="sb-line{{ $past ? ' opacity-50' : '' }}"><span><b>{{ $p->user?->name }}</b>@if($now) <em class="fs-now">আজ আছেন</em>@endif<small class="d-block text-muted">{{ Bn::date($p->from_on) }}@if(!$p->from_on->isSameDay($p->to_on)) – {{ Bn::date($p->to_on) }}@endif</small></span>
                    @if($canPost && !$past)<form method="POST" action="{{ route('admin.pos.stalls.postings.destroy', $p) }}" onsubmit="return confirm('স্টল থেকে সরাবেন?')">@csrf @method('DELETE')<button class="s3d-btn s3d-btn--rose s3d-btn--sm">সরান</button></form>@endif</div>
            @empty
                <p class="text-muted mb-0">এখনো কাউকে বসানো হয়নি।</p>
            @endforelse
        </section>

        <div>
            <section class="s3d-card" style="--c: #1d4fc4" id="registers">
                <h3>রেজিস্টার</h3>
                @forelse($registers as $r)
                    <div class="sb-line">
                        <span><b>{{ Bn::date($r->created_at) }}</b> · {{ $r->user?->name ?? '—' }}
                            <small class="d-block text-muted">{{ Bn::text($r->created_at->format('h:i A')) }} – {{ $r->isOpen() ? 'খোলা আছে' : Bn::text($r->closed_at?->format($r->closed_at?->isSameDay($r->created_at) ? 'h:i A' : 'd/m h:i A') ?? '') }}@if($r->auto_closed) · নিজে বন্ধ হয়েছে@elseif(!$r->isOpen()) · বন্ধ করেছেন {{ $r->closedByUser?->name ?? '—' }}@endif</small></span>
                        <span class="text-end">থাকার কথা ৳@bn((float) $r->current_cash)
                            @if($r->closing_cash !== null)
                                @php $diff = round((float) $r->closing_cash - (float) $r->current_cash, 2); @endphp
                                <small class="d-block {{ $diff == 0 ? 'text-success' : 'text-danger' }}">{{ $diff == 0 ? 'মিলেছে' : ($diff > 0 ? '৳' . Bn::num($diff) . ' বেশি' : '৳' . Bn::num(-$diff) . ' কম') }}</small>
                            @elseif(!$r->isOpen() && $canPost)
                                <form method="POST" action="{{ route('admin.pos.stalls.count', $r) }}" class="fs-count">@csrf<input type="number" name="closing_cash" min="0" step="any" required class="form-control form-control-sm" placeholder="গুনে পেলাম" aria-label="গুনে পাওয়া টাকা"><button class="s3d-btn s3d-btn--green s3d-btn--sm">লিখুন</button></form>
                            @endif</span>
                    </div>
                @empty
                    <p class="text-muted mb-0">এখনো খোলা হয়নি।</p>
                @endforelse
            </section>
            @if($devices->isNotEmpty())
                <section class="s3d-card" style="--c: #a84a08">
                    <h3>যন্ত্র</h3>
                    @foreach($devices as $d)
                        <div class="sb-line"><span>{{ $d->user?->name }}<small class="d-block text-muted">শেষ যোগাযোগ {{ $d->seen_at ? Bn::text($d->seen_at->format('d/m h:i A')) : '—' }}</small></span>
                            <b class="{{ $d->unsent ? 'text-danger' : '' }}">{{ $d->unsent ? Bn::num($d->unsent) . 'টি বিল জমা' : ($d->seen_at?->lt(now()->subMinutes(10)) ? 'যোগাযোগ নেই, বিল জমা থাকতে পারে' : 'সব বিল এসেছে') }}</b></div>
                    @endforeach
                </section>
            @endif
            @if($canPost)
                <form method="POST" action="{{ route('admin.pos.stalls.update', $stall) }}" class="s3d-card" style="--c: #475569">
                    @csrf
                    <h3>স্টলের তথ্য</h3>
                    <label class="fs-f">নাম<input class="form-control" name="name" required maxlength="150" value="{{ old('name', $stall->name) }}"></label>
                    <label class="fs-f">জায়গা<input class="form-control" name="address" maxlength="255" value="{{ old('address', $stall->address) }}"></label>
                    <div class="fs-pair">
                        <label class="fs-f">শুরু<input type="date" class="form-control" name="open_from" value="{{ old('open_from', substr((string) $stall->open_from, 0, 10)) }}"></label>
                        <label class="fs-f">শেষ<input type="date" class="form-control" name="open_to" value="{{ old('open_to', substr((string) $stall->open_to, 0, 10)) }}"></label>
                    </div>
                    <label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($stall->is_active)> স্টল চালু</label>
                    <button class="s3d-btn s3d-btn--slate s3d-btn--sm">সংরক্ষণ</button>
                </form>
            @endif
        </div>
    </div>

    <section class="s3d-card" style="--c: #1d4fc4" id="ownBooks" data-fs-list>
        <div class="fs-bar">
            <h3>আইডিয়া প্রকাশন <small class="text-muted">@bn($own->sum(fn ($b) => $b->store + $b->here)) কপি</small> <em class="fs-now">নিজে থেকে আসে</em></h3>
            <input type="search" class="form-control" data-fs-find placeholder="বই, লেখক বা কোড" aria-label="আইডিয়া প্রকাশনের বই খুঁজুন" autocomplete="off">
        </div>
        <div class="table-responsive fs-scroll fs-scroll--half">
            <table class="table align-middle mb-0">
                <thead><tr><th>বই</th><th class="text-end">কপি</th></tr></thead>
                <tbody>
                    @forelse($own as $b)
                        <tr data-q="{{ $b->q }}">
                            <td><b>{{ $b->title }}</b><small class="d-block text-muted">{{ $b->author }}@if($b->code) · {{ $b->code }}@endif</small></td>
                            <td class="text-end fw-bold{{ $b->store + $b->here > 0 ? '' : ' text-danger' }}">@bn($b->store + $b->here)</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="text-muted">কোনো বই নেই।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <form method="POST" action="{{ route('admin.pos.stalls.books', $stall) }}" class="s3d-card" style="--c: #047857" id="stallBooks" data-fs-list>
        @csrf
        <div class="fs-bar">
            <h3>অন্য প্রকাশনী <small class="text-muted">@bn($books->sum('here')) কপি</small></h3>
            <input type="search" class="form-control" data-fs-find placeholder="বই, লেখক বা কোড" aria-label="অন্য প্রকাশনীর বই খুঁজুন" autocomplete="off">
            @if($pubs->count() > 1)
                <select class="form-select" id="fsPub" aria-label="প্রকাশনী"><option value="">সব প্রকাশনী</option>@foreach($pubs as $p)<option>{{ $p }}</option>@endforeach</select>
            @endif
            <label class="form-check mb-0"><input type="checkbox" class="form-check-input" id="fsHere"> শুধু স্টলে আছে</label>
        </div>
        <div class="table-responsive fs-scroll">
            <table class="table align-middle mb-0">
                <thead><tr><th>বই</th><th class="text-end">গুদামে</th><th class="text-end">স্টলে</th><th style="width: 110px">কপি</th></tr></thead>
                <tbody>
                    @forelse($books as $b)
                        <tr data-q="{{ $b->q }}" data-here="{{ $b->here }}" data-pub="{{ $b->pub }}">
                            <td><b>{{ $b->title }}</b><small class="d-block text-muted">{{ implode(' · ', array_filter([$b->pub, $b->author, $b->code])) }}</small></td>
                            <td class="text-end">@bn($b->store)</td><td class="text-end fw-bold">@bn($b->here)</td>
                            <td><input type="number" min="0" max="100000" inputmode="numeric" class="form-control form-control-sm" name="qty[{{ $b->id }}]" value="{{ old('qty.' . $b->id) }}" aria-label="{{ $b->title }} কপি"></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">অন্য প্রকাশনীর কোনো বই নেই।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($books->isNotEmpty())
        <div class="fs-foot">
            <span id="fsSum">কপি লিখুন</span>
            <button name="way" value="back" class="s3d-btn s3d-btn--amber">গুদামে ফেরত</button>
            <button name="way" value="send" class="s3d-btn s3d-btn--green">স্টলে পাঠান</button>
        </div>
        @endif
    </form>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/fair-stall.js') }}?v={{ @filemtime(public_path('js/fair-stall.js')) }}" defer></script>
@endpush

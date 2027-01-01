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
        <a href="#stallBooks" class="s3d-btn s3d-btn--violet s3d-btn--sm">কপি পাঠান</a>
        @if($canPost && $stall->open_from && $stall->open_to)<a href="{{ route('admin.pos.stalls.settlement', $stall) }}" class="s3d-btn s3d-btn--green s3d-btn--sm">মেলার চূড়ান্ত হিসাব</a>@endif
        <a href="{{ route('admin.pos.stall-report', ['stall' => $registers->isNotEmpty() ? 'L' . $stall->id : null]) }}" class="s3d-btn s3d-btn--slate s3d-btn--sm">স্টলের হিসাব</a>
        <a href="{{ route('admin.pos.index') }}" class="s3d-btn s3d-btn--blue s3d-btn--sm">কাউন্টার</a>
    </div>
@endsection

@section('content')
<div class="fs">
    @foreach(['success' => 'success', 'error' => 'danger'] as $k => $tone)
        @if(session($k))<div class="alert alert-{{ $tone }} py-2"{{ $k === 'error' ? ' data-keep' : '' }}>{{ session($k) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger py-2" data-keep>{{ $errors->first() }}</div>@endif

    @include('admin.pos.partials.stall-copies')
    @if($handovers->isNotEmpty())@include('admin.pos.partials.handover-admin')@endif

    @if($team)
        <section class="s3d-card fs-team" style="--c: #b91c1c" id="team">
            <div class="fs-team__top"><h3>সবার মিলে টার্গেট{{ $team['place'] !== $stall->id || str_contains($team['name'], ' ও ') ? ': ' . $team['name'] : '' }}</h3><b>{{ Bn::num($team['progress']) }}%</b></div>
            <div class="s3d-progress" role="progressbar" aria-valuenow="{{ $team['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="টার্গেটের অগ্রগতি"><i style="width: {{ $team['progress'] }}%"></i></div>
            <p class="mb-2">৳{{ Bn::num($team['target']) }}-এর মধ্যে বিক্রি <b>৳{{ Bn::num($team['sales']) }}</b> · {{ $team['reached'] ? Bn::date($team['reached']) . ' তারিখে পূরণ হয়েছে' : 'বাকি ৳' . Bn::num($team['left']) }}</p>
            @foreach($shares as $who => $sum)<div class="sb-line"><span>{{ $who ? ($names[$who] ?? '#' . $who) : 'অফিসের বিক্রি' }}</span><b>৳{{ Bn::num($sum) }} <small class="text-muted fw-normal">{{ $team['sales'] > 0 ? Bn::num(round($sum / $team['sales'] * 100)) . '%' : '' }}</small></b></div>@endforeach
        </section>
    @endif

    @if($online->isNotEmpty())
        <form method="POST" action="{{ route('admin.pos.stalls.match', $stall) }}" class="s3d-card fs-team" style="--c: #a84a08" id="match">
            @csrf
            <div class="fs-team__top"><h3>অনলাইন টাকা মেলানো</h3><b>৳{{ Bn::num($online->sum('paid_online')) }}</b></div>
            <p class="small text-muted mb-2">বিকাশ, নগদ বা কার্ডের হিসাবে টাকা পেয়েছেন দেখে টিক দিন। মেলানোর পর কমিশন জমা হয়।</p>
            <div class="fs-match">
                <label class="fs-match__all"><input type="checkbox" class="form-check-input" onclick="this.closest('form').querySelectorAll('[name=\'sale_ids[]\']').forEach(c => c.checked = this.checked)"> সব বাছুন</label>
                @foreach($online as $s)<label><input type="checkbox" class="form-check-input" name="sale_ids[]" value="{{ $s->id }}"><span><b>{{ $s->receipt_no }}</b> · {{ \App\Support\PosTerminal::methodLabel($s->payment_method) }}@if($s->trx_id) · {{ $s->trx_id }}@endif<small>{{ Bn::text($s->created_at->format('d/m h:i A')) }} · {{ $s->seller?->name ?? 'অফিস' }}</small></span><b>৳{{ Bn::num($s->paid_online) }}</b></label>@endforeach
            </div>
            <button class="s3d-btn s3d-btn--green mt-2">টাকা পেয়েছি</button>
        </form>
    @endif

    <div class="fs-two fs-two--even">
        <section class="s3d-card" style="--c: #6d32d6" id="postings">
            <h3>কে কবে বসবেন</h3>
            @if($waiting->isNotEmpty())<p class="fs-wait">অনুমোদন বাকি, তাই বসানো যাচ্ছে না: @foreach($waiting as $u)<a href="{{ route('subadmin.dashboard', ['seller_id' => $u->id]) }}">{{ $u->name }}</a>@if(!$loop->last), @endif @endforeach</p>@endif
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
                <div class="sb-line{{ $past ? ' opacity-50' : '' }}"><span><b>{{ $p->user?->name }}</b>@if($now) <em class="fs-now">আজ আছেন</em>@elseif(!$past) <em class="fs-now is-later">{{ Bn::date($p->from_on) }} থেকে বিক্রি</em>@endif<small class="d-block text-muted">{{ Bn::date($p->from_on) }}@if(!$p->from_on->isSameDay($p->to_on)) – {{ Bn::date($p->to_on) }}@endif</small></span>
                    @if($canPost && !$past && !$now)<form method="POST" action="{{ route('admin.pos.stalls.postings.start', $p) }}" class="ms-auto me-2" onsubmit="return confirm('আজ থেকেই বিক্রি শুরু করবেন?')">@csrf<button class="s3d-btn s3d-btn--green s3d-btn--sm">আজ থেকে</button></form>@endif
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
                    @if($teamReady)<label class="fs-f">সবার মিলে টার্গেট (৳), মেলার সব দিনের<input type="text" inputmode="decimal" autocomplete="off" class="form-control" name="team_target" value="{{ old('team_target', $stall->team_target > 0 ? Bn::num($stall->team_target) : '') }}" placeholder="না থাকলে ফাঁকা"></label>
                        @if($others->isNotEmpty())<label class="fs-f">অথবা অন্য স্টলের সঙ্গে এক টার্গেট<select class="form-select" name="team_with"><option value="">না, এই স্টলের আলাদা</option>@foreach($others as $id => $name)<option value="{{ $id }}" @selected((string) old('team_with', $stall->team_with) === (string) $id)>{{ $name }}</option>@endforeach</select></label>@endif
                    @endif
                    <label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($stall->is_active)> স্টল চালু</label>
                    <button class="s3d-btn s3d-btn--slate s3d-btn--sm">সংরক্ষণ</button>
                </form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('admin.pos.stalls.books', $stall) }}" id="stallBooks">
        @csrf
        @if($copies['all']['here'] === 0)<div class="alert alert-warning py-2" data-keep>স্টলে কোনো কপি নেই। সবুজ ঘরে কপি লিখে সংরক্ষণ করুন।</div>@endif
        @foreach(['own' => [$own, 'আইডিয়া প্রকাশন', '#1d4fc4'], 'other' => [$books, 'অন্য প্রকাশনী', '#047857']] as $kind => [$list, $name, $tone])
            <section class="s3d-card fs-list" style="--c: {{ $tone }}" id="{{ $kind }}Books" data-fs-list>
                <div class="fs-bar">
                    <h3>{{ $name }} <small class="text-muted">@bn($list->count())টি বই</small></h3>
                    <input type="search" class="form-control" data-fs-find placeholder="বই, লেখক বা কোড" aria-label="{{ $name }}: বই খুঁজুন" autocomplete="off">
                    @if($kind === 'other' && $pubs->count() > 1)
                        <select class="form-select" data-fs-pub aria-label="প্রকাশনী"><option value="">সব প্রকাশনী</option>@foreach($pubs as $p)<option>{{ $p }}</option>@endforeach</select>
                    @endif
                    <label class="form-check mb-0"><input type="checkbox" class="form-check-input" data-fs-here> শুধু মেলায় আছে</label>
                    @if($kind === 'other' && $receives)<a href="{{ route('admin.pos.stalls.receipts', $stall) }}" class="s3d-btn s3d-btn--green s3d-btn--sm">পরিবেশক হিসেবে বই নিন</a>@endif
                </div>
                @if($kind === 'own' && $unlisted->isNotEmpty())<details class="fs-gone"><summary>তালিকায় নেই @bn($unlisted->count())টি বই</summary>@foreach($unlisted as $u)<div><a href="{{ route('admin.content.edit', ['type' => 'books', 'id' => $u->id]) }}">{{ $u->title }}</a> · {{ $u->why }}</div>@endforeach</details>@endif
                <div class="fs-scroll">
                    <table class="fs-table">
                        <thead><tr><th>বই</th><th class="fs-n">অনলাইন স্টক</th><th class="fs-n fs-fair">বইমেলায় স্টক</th><th class="fs-n">মেলায় বিক্রি</th></tr></thead>
                        <tbody>
                            @forelse($list as $b)
                                <tr data-q="{{ $b->q }}" data-pub="{{ $b->pub }}" data-all="{{ $b->store + $b->here }}">
                                    <td><div class="fs-book">@if($b->cover)<img src="{{ $b->cover }}" alt="" width="34" height="48" loading="lazy" decoding="async" onerror="this.remove()">@endif<span><b>{{ $b->title }}</b><small>{{ implode(' · ', array_filter([$kind === 'other' ? $b->pub : null, $b->author, $b->code])) }}</small></span></div></td>
                                    <td class="fs-n" data-fs-online>@bn($b->store)</td>
                                    <td class="fs-n fs-fair"><input type="hidden" name="was[{{ $b->id }}]" value="{{ $b->here }}"><input type="text" inputmode="numeric" maxlength="6" autocomplete="off" class="form-control" name="set[{{ $b->id }}]" value="{{ Bn::text((string) old('set.' . $b->id, $b->here)) }}" aria-label="{{ $b->title }}: বইমেলায় স্টক"></td>
                                    <td class="fs-n">@bn($b->sold)</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">কোনো বই নেই।</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot><tr><th>মোট</th><th class="fs-n" data-fs-sum="online">@bn($list->sum('store'))</th><th class="fs-n fs-fair" data-fs-sum="fair">@bn($list->sum('here'))</th><th class="fs-n">@bn($list->sum('sold'))</th></tr></tfoot>
                    </table>
                </div>
            </section>
        @endforeach
        <div class="fs-foot"><span id="fsSum" role="status">বইমেলায় কত কপি পাঠালেন, লিখুন</span><button class="s3d-btn s3d-btn--green">সংরক্ষণ করুন</button></div>
    </form>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/fair-stall.js') }}?v={{ @filemtime(public_path('js/fair-stall.js')) }}" defer></script>
@endpush

@extends('layouts.admin')

@php $tk = fn ($v) => '৳' . \App\Support\Bn::text(number_format((float) $v, abs((float) $v - round((float) $v)) > 0.004 ? 2 : 0)); @endphp

@section('title', $mine ? 'আমার স্টলের হিসাব' : 'বইমেলা ও স্টলের হিসাব')
@section('heading', $mine ? 'আমার স্টলের হিসাব' : 'বইমেলা ও স্টলের হিসাব')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.index') }}">POS</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $mine ? $stall : 'স্টলের হিসাব' }}</li>
@endsection

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        @php $file = ['stall' => $mine ? null : $stall, 'from' => $from->toDateString(), 'to' => $to->toDateString()]; $self = $mine ? 'admin.pos.my-stall' : 'admin.pos.stall-report'; @endphp
        <a href="{{ route($self, $file + ['export' => 'bills']) }}" class="btn btn-success btn-sm px-3">এক্সেল: বিল</a>
        <a href="{{ route($self, $file + ['export' => 'books']) }}" class="btn btn-success btn-sm px-3">এক্সেল: বই</a>
        <button type="button" class="btn btn-light border btn-sm px-3" onclick="window.print()">প্রিন্ট</button>
        <a href="{{ route('admin.pos.index') }}" class="btn btn-dark btn-sm px-3 fw-semibold">POS খুলুন</a>
    </div>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2">
    @if(session('success'))<div class="alert alert-success py-2 no-print">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger py-2 no-print">{{ session('error') }}</div>@endif
    <form class="cg-filter no-print" method="GET" action="{{ route($mine ? 'admin.pos.my-stall' : 'admin.pos.stall-report') }}">
        @unless($mine)
        <select name="stall" class="form-select" style="max-width: 360px;" onchange="this.form.from.value=''; this.form.to.value=''; this.form.submit()" aria-label="স্টল">
            <option value="">সব স্টল ও কাউন্টার</option>
            @foreach($stalls as $s)
                <option value="{{ $s->key }}" {{ $stall === $s->key ? 'selected' : '' }}>{{ $s->name }} ({{ \App\Support\Bn::num($s->days) }} বার খোলা)</option>
            @endforeach
        </select>
        @endunless
        <input type="date" name="from" class="form-control" style="max-width: 160px;" value="{{ $from->toDateString() }}" aria-label="থেকে">
        <input type="date" name="to" class="form-control" style="max-width: 160px;" value="{{ $to->toDateString() }}" aria-label="পর্যন্ত">
        <button class="btn btn-dark btn-sm px-3">দেখুন</button>
    </form>

    @if($errors->any())<div class="alert alert-danger py-2 no-print" data-keep>{{ $errors->first() }}</div>@endif
    @if($copies)@include('admin.pos.partials.stall-copies')@endif
    @if($arrived)@include('admin.pos.partials.handover-seller')@endif
    <section class="cg-card cg-summary">
        <div><div class="lbl">মোট বিক্রি</div><div class="val">{{ \App\Support\Bn::text($tk($totals['net'])) }}</div><div class="cg-sub">ছাড় {{ \App\Support\Bn::text($tk($totals['discount'])) }}</div></div>
        <div><div class="lbl">বই</div><div class="val">{{ \App\Support\Bn::text(number_format($totals['copies'])) }} কপি</div><div class="cg-sub">{{ \App\Support\Bn::text(number_format($totals['bills'])) }} বিল · {{ \App\Support\Bn::text($totals['days']) }} দিন</div></div>
        <div><div class="lbl">নগদ / অনলাইন</div><div class="val" style="font-size: 18px;">{{ \App\Support\Bn::text($tk($totals['cash'])) }} <span class="cg-sub">/</span> {{ \App\Support\Bn::text($tk($totals['online'])) }}</div></div>
        @if($team)<div><div class="lbl">সবার মিলে টার্গেট</div><div class="val">@bn($team['progress'])%</div><div class="cg-sub">{{ $tk($team['target']) }}-এর মধ্যে {{ $tk($team['sales']) }}{{ $team['reached'] ? ', পূরণ হয়েছে' : '' }}</div></div>@endif
        @if($voids['bills'])<div><div class="lbl">বাতিল</div><div class="val" style="font-size: 18px;">@bn($voids['bills'])টি</div><div class="cg-sub">{{ $tk($voids['net']) }}</div></div>@endif
        @if($best)
            <div><div class="lbl">সেরা দিন</div><div class="val" style="font-size: 18px;">{{ \App\Support\Bn::text($best['date']->format('d M')) }}</div><div class="cg-sub">{{ $tk($best['net']) }}</div></div>
        @endif
    </section>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="cg-card overflow-hidden">
                <table class="table cg-table">
                    <thead><tr><th>দিন</th><th class="text-end">বিল</th><th class="text-end">কপি</th><th class="text-end d-none d-md-table-cell">নগদ</th><th class="text-end d-none d-md-table-cell">অনলাইন</th><th class="text-end">বিক্রি</th></tr></thead>
                    <tbody>
                        @forelse($days as $d)
                            <tr>
                                <td>{{ \App\Support\Bn::text($d['date']->format('d M Y')) }} <span class="cg-sub">{{ \App\Support\Bn::text($d['date']->locale('bn')->isoFormat('dddd')) }}</span></td>
                                <td class="cg-num">@bn($d['bills'])</td>
                                <td class="cg-num">{{ \App\Support\Bn::text($d['copies']) }}</td>
                                <td class="cg-num d-none d-md-table-cell">{{ $tk($d['cash']) }}</td>
                                <td class="cg-num d-none d-md-table-cell">{{ $tk($d['online']) }}</td>
                                <td class="cg-num fw-bold">{{ $tk($d['net']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-5">এই সময়ে কোনো বিক্রি নেই</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($drawers->isNotEmpty())
            <div class="cg-card overflow-hidden mt-3" id="stallDrawers">
                <style>
                    @media screen and (max-width: 575.98px) {
                        #stallDrawers table, #stallDrawers tbody { display: block; width: 100%; min-width: 0; }
                        #stallDrawers thead { display: none; }
                        #stallDrawers tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .4rem .9rem; padding: .8rem 1rem; border-bottom: 1px solid var(--bs-border-color, #dbe2ea); }
                        #stallDrawers td { display: block; padding: 0 !important; background: none !important; box-shadow: none !important; border: 0 !important; text-align: left !important; }
                        #stallDrawers td::before { content: attr(data-label); display: block; font-size: .76rem; font-weight: 600; opacity: .7; }
                    }
                </style>
                <table class="table cg-table">
                    <thead><tr><th>রেজিস্টার</th><th>খুলেছেন</th><th>বন্ধ করেছেন</th><th class="text-end">থাকার কথা</th><th class="text-end">গুনে পেলাম</th><th class="text-end">কম-বেশি</th></tr></thead>
                    <tbody>
                        @foreach($drawers as $w)
                            <tr>
                                <td data-label="রেজিস্টার">@unless($mine){{ $w->name }}<br>@endunless<span class="cg-sub">{{ \App\Support\Bn::text($w->opened->format('d/m/Y h:i A')) }}</span></td>
                                <td data-label="খুলেছেন">{{ $w->by ?? '—' }}</td><td data-label="বন্ধ করেছেন">{{ $w->open ? 'খোলা আছে' : ($w->closer ?? '—') }}</td>
                                <td class="cg-num" data-label="থাকার কথা">{{ $tk($w->expected) }}</td><td class="cg-num" data-label="গুনে পেলাম">{{ $w->counted === null ? '—' : $tk($w->counted) }}</td>
                                <td class="cg-num {{ $w->diff ? 'text-danger fw-bold' : '' }}" data-label="কম-বেশি">{{ $w->diff === null ? '—' : ($w->diff == 0 ? 'মিলেছে' : ($w->diff > 0 ? '+' : '−') . $tk(abs($w->diff))) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
        <div class="col-lg-5">
            @if($people->isNotEmpty())
            <div class="cg-card overflow-hidden mb-3" id="stallPeople">
                <table class="table cg-table">
                    <thead><tr><th>{{ $mine ? 'আমার বিক্রি' : 'সেলার' }}</th><th class="text-end">বিল</th><th class="text-end">কপি</th><th class="text-end">টাকা</th></tr></thead>
                    <tbody>
                        @foreach($people as $p)
                            <tr><td>{{ $p['name'] }}</td><td class="cg-num">@bn($p['bills'])</td><td class="cg-num">@bn($p['copies'])</td><td class="cg-num fw-bold">{{ $tk($p['net']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
            <div class="cg-card overflow-hidden">
                <table class="table cg-table">
                    <thead><tr><th>সবচেয়ে বেশি বিক্রি</th><th class="text-end">কপি</th><th class="text-end">টাকা</th></tr></thead>
                    <tbody>
                        @forelse($books as $b)
                            <tr><td>{{ $b['title'] }}</td><td class="cg-num">{{ \App\Support\Bn::text($b['copies']) }}</td><td class="cg-num">{{ \App\Support\Bn::text($tk($b['amount'])) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">—</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($place)
                <div class="cg-card overflow-hidden mt-3">
                    <div class="cg-head">
                        <div>
                            <h2 class="cg-section-title">স্টলে বাকি বই</h2>
                            <div class="cg-sub">{{ $place->name }} · {{ \App\Support\Bn::text(number_format($shelf->sum('quantity'))) }} কপি · মুদ্রিত মূল্যে {{ \App\Support\Bn::text($tk($shelf->sum(fn ($i) => $i->quantity * (float) ($i->book->price ?? 0)))) }}</div>
                        </div>
                        @unless($mine)
                        <div class="d-flex gap-2 no-print">
                            <a href="{{ \App\Support\FairStall::ready() && $place->type !== 'warehouse' ? route('admin.pos.stalls.show', $place) : route('admin.inventory.transfers') }}" class="btn btn-light border btn-sm text-nowrap">বই পাঠান</a>
                            @if($sent)
                                <form method="POST" action="{{ route('admin.pos.stall-report.return') }}" onsubmit="return confirm('স্টলে পাঠানো সব বাকি বই মূল গুদামে ফেরত যাবে। ঠিক আছে?')">
                                    @csrf
                                    <input type="hidden" name="stall" value="{{ $stall }}">
                                    <button class="btn btn-dark btn-sm text-nowrap">সব গুদামে ফেরত</button>
                                </form>
                            @endif
                        </div>
                        @endunless
                    </div>
                    <table class="table cg-table">
                        <tbody>
                            @forelse($shelf->take($mine ? 1000 : 15) as $i)
                                <tr><td>{{ $i->book->title ?? ('#' . $i->book_id) }}</td><td class="cg-num fw-semibold">{{ \App\Support\Bn::text($i->quantity) }}</td></tr>
                            @empty
                                <tr><td class="cg-empty">স্টলের তাকে আর কোনো বই নেই।</td></tr>
                            @endforelse
                            @if(!$mine && $shelf->count() > 15)
                                <tr><td colspan="2" class="cg-sub">আরও {{ \App\Support\Bn::text($shelf->count() - 15) }}টি বই…</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

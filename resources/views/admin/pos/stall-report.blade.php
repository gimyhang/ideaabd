@extends('layouts.admin')

@php $tk = fn ($v) => '৳' . number_format((float) $v, abs((float) $v - round((float) $v)) > 0.004 ? 2 : 0); @endphp

@section('title', 'বইমেলা ও স্টলের হিসাব')
@section('heading', 'বইমেলা ও স্টলের হিসাব')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.pos.index') }}">POS</a></li>
    <li class="breadcrumb-item active" aria-current="page">স্টলের হিসাব</li>
@endsection

@section('actions')
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-light border btn-sm px-3" onclick="window.print()">প্রিন্ট</button>
        <a href="{{ route('admin.pos.index') }}" class="btn btn-dark btn-sm px-3 fw-semibold">POS খুলুন</a>
    </div>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2">
    @if(session('success'))<div class="alert alert-success py-2 no-print">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger py-2 no-print">{{ session('error') }}</div>@endif
    <form class="cg-filter no-print" method="GET" action="{{ route('admin.pos.stall-report') }}">
        <select name="stall" class="form-select" style="max-width: 360px;" onchange="this.form.from.value=''; this.form.to.value=''; this.form.submit()" aria-label="স্টল">
            <option value="">সব স্টল ও কাউন্টার</option>
            @foreach($stalls as $s)
                <option value="{{ $s->name }}" {{ $stall === $s->name ? 'selected' : '' }}>{{ $s->name }} ({{ $s->days }} বার খোলা)</option>
            @endforeach
        </select>
        <input type="date" name="from" class="form-control" style="max-width: 160px;" value="{{ $from->toDateString() }}" aria-label="থেকে">
        <input type="date" name="to" class="form-control" style="max-width: 160px;" value="{{ $to->toDateString() }}" aria-label="পর্যন্ত">
        <button class="btn btn-dark btn-sm px-3">দেখুন</button>
    </form>

    <section class="cg-card cg-summary">
        <div><div class="lbl">মোট বিক্রি</div><div class="val">{{ $tk($totals['net']) }}</div><div class="cg-sub">ছাড় {{ $tk($totals['discount']) }}</div></div>
        <div><div class="lbl">বই</div><div class="val">{{ number_format($totals['copies']) }} কপি</div><div class="cg-sub">{{ number_format($totals['bills']) }} বিল · {{ $totals['days'] }} দিন</div></div>
        <div><div class="lbl">নগদ / অনলাইন</div><div class="val" style="font-size: 18px;">{{ $tk($totals['cash']) }} <span class="cg-sub">/</span> {{ $tk($totals['online']) }}</div></div>
        @if($best)
            <div><div class="lbl">সেরা দিন</div><div class="val" style="font-size: 18px;">{{ $best['date']->format('d M') }}</div><div class="cg-sub">{{ $tk($best['net']) }}</div></div>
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
                                <td>{{ $d['date']->format('d M Y') }} <span class="cg-sub">{{ $d['date']->locale('bn')->isoFormat('dddd') }}</span></td>
                                <td class="cg-num">{{ $d['bills'] }}</td>
                                <td class="cg-num">{{ $d['copies'] }}</td>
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
        </div>
        <div class="col-lg-5">
            <div class="cg-card overflow-hidden">
                <table class="table cg-table">
                    <thead><tr><th>সবচেয়ে বেশি বিক্রি</th><th class="text-end">কপি</th><th class="text-end">টাকা</th></tr></thead>
                    <tbody>
                        @forelse($books as $b)
                            <tr><td>{{ $b['title'] }}</td><td class="cg-num">{{ $b['copies'] }}</td><td class="cg-num">{{ $tk($b['amount']) }}</td></tr>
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
                            <div class="cg-sub">{{ $place->name }} · {{ number_format($shelf->sum('quantity')) }} কপি · মুদ্রিত মূল্যে {{ $tk($shelf->sum(fn ($i) => $i->quantity * (float) ($i->book->price ?? 0))) }}</div>
                        </div>
                        <div class="d-flex gap-2 no-print">
                            <a href="{{ route('admin.inventory.transfers') }}" class="btn btn-light border btn-sm text-nowrap">বই পাঠান</a>
                            @if($shelf->isNotEmpty())
                                <form method="POST" action="{{ route('admin.pos.stall-report.return') }}" onsubmit="return confirm('স্টলের সব বাকি বই মূল গুদামে ফেরত যাবে। ঠিক আছে?')">
                                    @csrf
                                    <input type="hidden" name="stall" value="{{ $stall }}">
                                    <button class="btn btn-dark btn-sm text-nowrap">সব গুদামে ফেরত</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <table class="table cg-table">
                        <tbody>
                            @forelse($shelf->take(15) as $i)
                                <tr><td>{{ $i->book->title ?? ('#' . $i->book_id) }}</td><td class="cg-num fw-semibold">{{ $i->quantity }}</td></tr>
                            @empty
                                <tr><td class="cg-empty">স্টলের তাকে আর কোনো বই নেই।</td></tr>
                            @endforelse
                            @if($shelf->count() > 15)
                                <tr><td colspan="2" class="cg-sub">আরও {{ $shelf->count() - 15 }}টি বই…</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            @endif
            <p class="cg-sub mt-2">মেলার প্রতিদিন POS-এ রেজিস্টার একই নামে খুলুন, তাহলে পুরো মেলার হিসাব এখানে একসাথে আসবে। স্টলের নিজের স্টক রাখতে ইনভেন্টরিতে একটি লোকেশন বানিয়ে গুদাম থেকে বই ট্রান্সফার করুন, আর রেজিস্টার খোলার সময় সেই লোকেশন বাছুন।</p>
        </div>
    </div>
</div>
@endsection

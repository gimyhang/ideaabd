@extends('layouts.admin')

@section('title', 'স্টক সতর্কতা')
@section('heading', 'স্টক সতর্কতা')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.books') }}">বই</a></li>
    <li class="breadcrumb-item active" aria-current="page">স্টক সতর্কতা</li>
@endsection

@section('actions')
    <div class="d-flex gap-2 no-print">
        <button type="button" class="btn btn-light border btn-sm px-3" data-bs-toggle="collapse" data-bs-target="#saRules" aria-expanded="false">নিয়ম</button>
        <button type="button" class="btn btn-dark btn-sm px-3 fw-semibold" onclick="window.print()">অর্ডারের তালিকা প্রিন্ট</button>
    </div>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2">
    @if(session('success'))
        <div class="alert alert-success py-2 no-print">{{ session('success') }}</div>
    @endif

    <div class="collapse no-print" id="saRules">
        <form method="POST" action="{{ route('admin.stock-alerts.settings') }}" class="cg-card p-3 mb-3 d-flex flex-wrap align-items-end gap-3">
            @csrf
            <div>
                <label class="form-label small mb-1" for="saLevel">কত কপিতে নামলে সতর্ক করবে</label>
                <input id="saLevel" type="number" name="level" min="0" class="form-control" style="width: 140px" value="{{ $settings['level'] }}">
            </div>
            <div>
                <label class="form-label small mb-1" for="saDays">অথবা বিক্রির গতিতে কত দিনে শেষ হলে</label>
                <input id="saDays" type="number" name="cover_days" min="1" class="form-control" style="width: 140px" value="{{ $settings['cover_days'] }}">
            </div>
            <button class="btn btn-dark btn-sm px-3">সংরক্ষণ</button>
            <div class="cg-sub w-100">কোনো বইয়ের আলাদা সীমা দিতে চাইলে নিচের তালিকায় সেই বইয়ের “সীমা” ঘরে লিখুন। খালি রাখলে এই নিয়ম চলবে।</div>
        </form>
    </div>

    <section class="cg-card cg-summary">
        <div><div class="lbl">স্টক শেষ</div><div class="val {{ $counts['out'] ? 'text-danger' : '' }}">{{ \App\Support\Bn::text(number_format($counts['out'])) }}</div><div class="cg-sub">টি বই, সম্প্রতি বিক্রি হয়েছে</div></div>
        <div><div class="lbl">কমে এসেছে</div><div class="val">{{ \App\Support\Bn::text(number_format($counts['low'])) }}</div><div class="cg-sub">{{ \App\Support\Bn::text($settings['level']) }} কপি বা তার কম, অথবা {{ \App\Support\Bn::text($settings['cover_days']) }} দিনের মধ্যে শেষ</div></div>
        <div><div class="lbl">ছাপাতে / আনাতে হবে</div><div class="val">{{ \App\Support\Bn::text(number_format($toOrder)) }} কপি</div><div class="cg-sub">প্রায় দুই মাসের বিক্রির হিসাবে</div></div>
    </section>

    <form class="cg-filter no-print" method="GET" action="{{ route('admin.stock-alerts.index') }}">
        <input type="search" name="q" class="form-control" value="{{ $q }}" placeholder="বইয়ের নাম" aria-label="বই খুঁজুন">
        <div class="cg-seg">
            @foreach(['' => 'সব (' . \App\Support\Bn::text($counts['all']) . ')', 'out' => 'শেষ (' . \App\Support\Bn::text($counts['out']) . ')', 'low' => 'কম (' . \App\Support\Bn::text($counts['low']) . ')'] as $k => $label)
                <a href="{{ route('admin.stock-alerts.index', array_filter(['state' => $k, 'q' => $q])) }}" class="{{ $state === $k ? 'on' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
    </form>

    <section class="cg-card">
        @if($rows->isEmpty())
            <div class="cg-empty"><i class="fas fa-circle-check text-success fs-3 d-block mb-2"></i>কোনো বই শেষ হওয়ার পথে নেই।</div>
        @else
            <div class="table-responsive">
                <table class="table cg-table">
                    <thead>
                        <tr>
                            <th>বই</th>
                            <th class="cg-num">স্টক</th>
                            <th class="cg-num">৩০ দিনে বিক্রি</th>
                            <th class="cg-num">শেষ হবে</th>
                            <th class="cg-num">অর্ডার</th>
                            @if($hasLevel)<th class="no-print">সীমা</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $r)
                            <tr class="{{ $r['state'] === 'out' ? 'cg-edge-bad' : 'cg-edge-warn' }}">
                                <td>
                                    <a href="{{ route('admin.inventory.book', $r['book']->id) }}" class="cg-name">{{ $r['book']->title }}</a>
                                    <div class="cg-sub">মূল্য ৳{{ \App\Support\Bn::text(number_format((float) $r['book']->price)) }}</div>
                                </td>
                                <td class="cg-num">
                                    @if($r['state'] === 'out')<span class="cg-pill bad">শেষ</span>@else<b>{{ \App\Support\Bn::text(number_format($r['stock'])) }}</b>@endif
                                </td>
                                <td class="cg-num">{{ \App\Support\Bn::text($r['sold30'] ? number_format($r['sold30']) : '—') }}</td>
                                <td class="cg-num">
                                    @if($r['state'] === 'out')
                                        <span class="cg-sub">—</span>
                                    @elseif($r['days_left'] !== null)
                                        <span class="cg-pill {{ $r['days_left'] <= 7 ? 'bad' : 'warn' }}">{{ $r['days_left'] < 1 ? 'আজকালের মধ্যে' : '~' . $r['days_left'] . ' দিনে' }}</span>
                                    @else
                                        <span class="cg-sub">সীমার নিচে</span>
                                    @endif
                                </td>
                                <td class="cg-num fw-semibold">{{ \App\Support\Bn::text($r['order'] ? number_format($r['order']) : '—') }}</td>
                                @if($hasLevel)
                                    <td class="no-print">
                                        <form method="POST" action="{{ route('admin.stock-alerts.level', $r['book']->id) }}" class="cg-inline">
                                            @csrf @method('PUT')
                                            <input type="number" name="reorder_level" min="0" class="form-control form-control-sm" value="{{ $r['book']->reorder_level }}" placeholder="{{ $settings['level'] }}" aria-label="সতর্কতার সীমা">
                                            <button class="btn btn-sm btn-light border" title="সংরক্ষণ" aria-label="সংরক্ষণ"><i class="fas fa-check"></i></button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    @if($products->isNotEmpty() && $state === '')
        <h2 class="h6 fw-bold mt-4 mb-2">দোকানের অন্য পণ্য (@bn($products->count()))</h2>
        <section class="cg-card"><div class="table-responsive"><table class="table cg-table">
            <thead><tr><th>পণ্য</th><th class="cg-num">স্টক</th><th class="cg-num">এ পর্যন্ত বিক্রি</th><th class="cg-num">মেয়াদ</th><th class="no-print">সীমা</th></tr></thead>
            <tbody>
                @foreach($products as $p)
                    <tr class="{{ $p->stock <= 0 || $p->isExpired() ? 'cg-edge-bad' : 'cg-edge-warn' }}">
                        <td><a class="cg-name" href="{{ route('admin.products.stock', $p->id) }}">{{ $p->title }}</a><div class="cg-sub">{{ $p->type_label_bn }} · {{ $p->sku }}</div></td>
                        <td class="cg-num">@if($p->stock <= 0)<span class="cg-pill bad">শেষ</span>@else<b>@bn($p->stock)</b>@endif</td>
                        <td class="cg-num">@bn($p->sales_count)</td>
                        <td class="cg-num">@if($p->expires_on)<span class="cg-pill {{ $p->isExpired() ? 'bad' : 'warn' }}">{{ $p->isExpired() ? 'মেয়াদ শেষ: ' : '' }}@bnDate($p->expires_on)</span>@else<span class="cg-sub">—</span>@endif</td>
                        <td class="no-print"><form method="POST" action="{{ route('admin.stock-alerts.product-level', $p->id) }}" class="cg-inline">@csrf @method('PUT')
                            <input type="number" name="reorder_level" min="0" class="form-control form-control-sm" value="{{ $p->reorder_level }}" placeholder="{{ $settings['level'] }}" aria-label="সতর্কতার সীমা"><button class="btn btn-sm btn-light border">সেভ</button></form></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div></section>
    @endif
    <p class="cg-sub mt-2 no-print">গতি আসে POS, বিল/চালান ও কনসাইনমেন্ট থেকে। লোকেশনের সীমা: <a href="{{ route('admin.inventory.alerts') }}">লোকেশনভিত্তিক সতর্কতা</a>।</p>
</div>
@endsection

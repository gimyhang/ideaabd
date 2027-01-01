@extends('layouts.admin')

@php
    use App\Models\SellerEntry;
    use App\Support\Bn;
@endphp

@section('title', 'সেলার আয়-ব্যয়')
@section('heading', 'সেলার আয়-ব্যয়')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">সেলার আয়-ব্যয়</li>
@endsection

@section('content')
@if(!$ready)
    <div class="alert alert-warning" data-keep data-no-brief>এই পাতার জন্য ডাটাবেস আপডেট দরকার। অ্যাডমিন ড্যাশবোর্ডের "ডাটাবেস আপডেট" চালান।</div>
@else
    @php

        $money = fn ($v) => ($v < 0 ? '−' : '') . '৳' . Bn::num(abs($v), fmod(round(abs($v), 2), 1) ? 2 : 0);
        $monthName = fn (string $m) => Bn::text(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->format('F Y'));
        $now = now()->format('Y-m');
        $fair = (now()->month >= 2 ? now()->year : now()->year - 1) . '-02';
        $columns = ['sales' => 'বিক্রি', 'online' => 'অনলাইন', 'pos' => 'কাউন্টার', 'collected' => 'আদায়', 'due' => 'ক্রেতার বকেয়া', 'expense' => 'খরচ', 'earned' => 'বেতন-কমিশন',
            'advance' => 'অগ্রিম', 'deduction' => 'কর্তন', 'paid' => 'পরিশোধ', 'payable' => 'সেলার পাবেন', 'cash' => 'হাতে নগদ', 'profit' => 'নিট লাভ'];
        $uncosted = $totals['uncosted'] ?? 0;
    @endphp
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">
    <style>
        #admGlobalSearchForm { display: none !important; }
        .sl-scroll { overflow: auto; max-height: 70vh; }
        .sl-sheet { font-size: 13px; white-space: nowrap; }
        .sl-sheet thead th { position: sticky; top: 0; background: var(--bs-body-bg, #fff); z-index: 2; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .sl-sheet thead th { background: var(--bs-body-bg, #1c2738); }
        .sl-sheet td:first-child, .sl-sheet th:first-child { position: sticky; left: 0; background: var(--bs-body-bg, #fff); z-index: 1; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .sl-sheet td:first-child, :where(.dark-mode body, body.dark-mode) .sl-sheet th:first-child { background: var(--bs-body-bg, #1c2738); }
        .sl-sheet thead th:first-child { z-index: 3; }
        .sl-bad { color: #dc2626; font-weight: 800; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .sl-bad { color: #f0a3a3; }
    </style>

    <div data-no-brief>
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

        <form method="GET" action="{{ route('admin.seller-ledger.index') }}" class="d-flex flex-wrap gap-2 align-items-end mb-3">
            <div><label class="form-label small fw-semibold mb-1" for="from">মাস থেকে</label><input type="month" class="form-control" id="from" name="from" value="{{ $from }}" max="{{ $now }}"></div>
            <div><label class="form-label small fw-semibold mb-1" for="to">মাস পর্যন্ত</label><input type="month" class="form-control" id="to" name="to" value="{{ $to }}" max="{{ $now }}"></div>
            <button class="s3d-btn s3d-btn--blue" type="submit">দেখুন</button>
            <a class="btn btn-outline-secondary btn-sm rounded-pill" href="{{ route('admin.seller-ledger.index') }}">এ মাস</a>
            <a class="btn btn-outline-secondary btn-sm rounded-pill" href="{{ route('admin.seller-ledger.index', ['from' => $fair, 'to' => $fair]) }}">বইমেলা (ফেব্রুয়ারি)</a>
            <a class="btn btn-outline-success btn-sm rounded-pill" data-no-loading href="{{ route('admin.seller-ledger.index', ['from' => $from, 'to' => $to, 'export' => 'csv']) }}">CSV নামান</a>
            <button type="button" class="btn btn-outline-dark btn-sm rounded-pill d-print-none" onclick="window.print()">প্রিন্ট</button>
        </form>

        <div class="s3d-stats mb-3">
            <div class="s3d-stat"><small>মোট বিক্রি</small><b>{{ $money($totals['sales']) }}</b></div>
            <div class="s3d-stat s3d-stat--green"><small>মোট আদায়</small><b>{{ $money($totals['collected']) }}</b></div>
            <div class="s3d-stat s3d-stat--amber"><small>মোট খরচ</small><b>{{ $money($totals['expense']) }}</b></div>
            <div class="s3d-stat s3d-stat--violet"><small>সেলারদের বাকি পাওনা</small><b>{{ $money($totals['payable']) }}</b></div>
            <div class="s3d-stat"><small>সেলারদের হাতে নগদ</small><b>{{ $money($totals['cash']) }}</b></div>
            <div class="s3d-stat s3d-stat--{{ $totals['profit'] < 0 ? 'rose' : 'green' }}"><small>{{ $totals['profit'] < 0 ? 'নিট ক্ষতি' : 'নিট লাভ' }}</small><b>{{ $money(abs($totals['profit'])) }}</b></div>
        </div>
        @if($uncosted > 0)<p class="small sl-bad">{{ Bn::num($uncosted) }} কপি বিক্রীত বইয়ের ক্রয়মূল্য দেওয়া নেই, তাই লাভ বেশি দেখাচ্ছে।</p>@endif

        <section class="s3d-card" style="--c:#be123c">
            <h3>অপেক্ষমাণ কাজ</h3>
            @php
                $toPay = collect($rows)->where('payable', '>', 0);
                $held = collect($rows)->where('held', '>', 0);
            @endphp
            @foreach($requests as $ask)
                @include('seller.partials.request-row', ['ask' => $ask, 'admin' => true])
            @endforeach
            @if($requests->isEmpty() && $pending->isEmpty() && $unverified->isEmpty() && $toPay->isEmpty() && $held->isEmpty())
                <p class="mb-0 small text-muted">কোনো কাজ বাকি নেই।</p>
            @endif
            @foreach($pending as $e)
                <div class="d-flex flex-wrap gap-2 align-items-center border-bottom py-1">
                    <span class="badge bg-warning text-dark">{{ SellerEntry::KINDS[$e->kind] }}</span>
                    <span><b>{{ $e->user?->name ?? '#' . $e->user_id }}</b> · {{ $money($e->amount) }} · {{ Bn::date($e->entry_date) }}</span>
                    <a class="btn btn-sm btn-warning rounded-pill ms-auto" href="{{ route('admin.seller-ledger.show', [$e->user_id, 'month' => $e->month]) }}">দেখে অনুমোদন দিন</a>
                </div>
            @endforeach
            @foreach($rows as $row)
                @php $id = $row['seller']->id; @endphp
                @if(($unverified[$id] ?? 0) || $row['held'] > 0 || $row['payable'] > 0)
                    <div class="d-flex flex-wrap gap-2 align-items-center border-bottom py-1 small">
                        <b>{{ $row['seller']->name }}</b>
                        @if($unverified[$id] ?? 0)<a href="{{ route('admin.registrations.pay', $id) }}">{{ Bn::num($unverified[$id]) }}টি বিলের টাকা মিলিয়ে দেখা বাকি</a>@endif
                        @if($row['payable'] > 0)<a href="{{ route('admin.registrations.pay', [$id, 'month' => $to]) }}">পরিশোধ বাকি {{ $money($row['payable']) }}</a>@endif
                        @if($row['held'] > 0)<span class="sl-bad">গতকাল পর্যন্ত {{ $money($row['held']) }} নগদ জমা হয়নি</span>@endif
                    </div>
                @endif
            @endforeach
        </section>

        <section class="s3d-card" style="--c:#0369a1">
            <h3>সব সেলার — {{ $from === $to ? $monthName($from) : $monthName($from) . ' থেকে ' . $monthName($to) }}</h3>
            @if(!$rows)
                <p class="mb-0 small text-muted">এখনো কোনো সেলার নেই।</p>
            @else
                <div class="sl-scroll">
                    <table class="table table-sm align-middle table-hover sl-sheet mb-0" data-no-wrap data-rsp="off">
                        <thead><tr><th>সেলার</th>@foreach($columns as $label)<th class="text-end">{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td>@if($row['office'])<b>{{ $row['seller']->name }}</b> <span class="badge bg-secondary">অফিস</span>@else<a class="fw-bold" href="{{ route('admin.seller-ledger.show', [$row['seller'], 'month' => $to]) }}">{{ $row['seller']->name }}</a>@if($row['seller']->trashed()) <span class="badge bg-secondary">মুছে ফেলা</span>@endif @endif</td>
                                    @foreach($columns as $key => $label)
                                        <td class="text-end {{ in_array($key, ['payable', 'cash', 'profit']) && $row[$key] < 0 ? 'sl-bad' : '' }}">{{ $money($row[$key]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="fw-bold"><td>মোট</td>@foreach($columns as $key => $label)<td class="text-end">{{ $money($totals[$key]) }}</td>@endforeach</tr></tfoot>
                    </table>
                </div>
            @endif
        </section>

        <section class="s3d-card" style="--c:#047857" id="main">
            <h3>মূল হিসাবের সঙ্গে মিল — {{ $from === $to ? $monthName($from) : $monthName($from) . ' থেকে ' . $monthName($to) }}</h3>
            <p class="small">প্রত্যেক সেলারের বিলের টাকা আলাদা থাকে, আর অফিসে যা এসেছে তা যোগ হয়ে মূল হিসাবে বসে। সেলারের লিংকের অনলাইন অর্ডার মূল হিসাবে “অনলাইন অর্ডার” ঘরে আগেই ধরা, তাই এখানে আবার যোগ হয় না।</p>
            @if($main['same'])<p class="fw-bold text-success">মিলেছে: সেলারদের যোগফল আর মূল হিসাব একই।</p>
            @else<p class="sl-bad">মেলেনি। নিচের শেষ দুই সারি মিলিয়ে দেখুন।</p>@endif
            <div class="sl-scroll">
                <table class="table table-sm align-middle sl-sheet mb-0" data-no-wrap data-rsp="off">
                    @php $mainCols = ['sales' => 'বিক্রি', 'received' => 'ক্রেতার কাছ থেকে আদায়', 'office' => 'অফিসে এসেছে', 'waiting' => 'সেলারের কাছে / যাচাই বাকি', 'paid' => 'সেলারকে দেওয়া (অগ্রিমসহ)', 'costs' => 'বিক্রির টাকা থেকে খরচ']; @endphp
                    <thead><tr><th>সেলার</th>@foreach($mainCols as $label)<th class="text-end">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>@forelse($main['rows'] as $r)<tr><td>{{ $r['name'] }}</td>@foreach($mainCols as $k => $label)<td class="text-end">{{ $money($r[$k]) }}</td>@endforeach</tr>@empty<tr><td colspan="7" class="text-muted">এই সময়ে কোনো টাকা আসেনি বা যায়নি।</td></tr>@endforelse</tbody>
                    <tfoot><tr class="fw-bold"><td>সেলারদের যোগফল</td>@foreach($mainCols as $k => $label)<td class="text-end">{{ $money($main['sum'][$k]) }}</td>@endforeach</tr>
                        <tr class="fw-bold"><td><a href="{{ route('admin.accounting.index') }}">মূল হিসাব</a></td>@foreach($mainCols as $k => $label)<td class="text-end">{{ isset($main['main'][$k]) ? $money($main['main'][$k]) : '—' }}</td>@endforeach</tr></tfoot>
                </table>
            </div>
            @if($main['twice']->isNotEmpty())
                <p class="sl-bad mt-3 mb-1">এই বিলগুলোর বিক্রি অনলাইন অর্ডার বা অফিসের বিলে আগেই আছে। মূল হিসাবে দ্বিতীয়বার ধরা হয়নি:</p>
                @foreach($main['twice'] as $b)<div class="small"><a href="{{ route('subadmin.bills.show', $b) }}">{{ $b->bill_no }}</a> · {{ $b->seller?->name }} · {{ $money($b->total) }} · সূত্র {{ $b->reference_no }}</div>@endforeach
            @endif
            @if($main['both']->isNotEmpty())<p class="small mt-3 mb-0"><b>সেলার আর কর্মচারী, দুই তালিকাতেই আছেন:</b> {{ $main['both']->implode(', ') }}। এক মাসের বেতন দুই জায়গা থেকে যেন না যায়; লেখার সময় সাইট সতর্ক করবে।</p>@endif
        </section>

        <section class="s3d-card d-print-none" style="--c:#0e7490">
            <h3>সেলারদের সর্বোচ্চ ছাড়</h3>
            <p class="small">সেলার বইয়ের গায়ের দামের ওপর এর বেশি ছাড় দিয়ে বিল করতে পারবেন না। সাইটের নিজের অফার দাম সবসময় চলবে। আপনার করা বিলে এই সীমা নেই।</p>
            <form method="POST" action="{{ route('admin.seller-ledger.discount-limit') }}" class="d-flex flex-wrap gap-2 align-items-center">
                @csrf
                <input type="number" step="0.5" min="0" max="100" name="seller_max_discount" class="form-control" style="width: 110px" value="{{ $maxDiscount }}" aria-label="সর্বোচ্চ ছাড় (%)" required> <b>%</b>
                <button class="s3d-btn s3d-btn--blue">সংরক্ষণ করুন</button>
            </form>
        </section>

        <section class="s3d-card d-print-none" style="--c:#475569">
            <h3>মাস বন্ধ করা</h3>
            <p class="small">বন্ধ করলে ওই মাসের অঙ্ক স্থির হয়ে যায় এবং নতুন খরচ, জমা, অগ্রিম, কর্তন, বই বা হাজিরা তোলা যায় না। বাকি পাওনা পরিশোধ করা যায়।</p>
            <form method="POST" action="{{ route('admin.seller-ledger.close') }}" class="d-flex flex-wrap gap-2 align-items-end mb-3" onsubmit="return confirm('মাসটির হিসাব বন্ধ করবেন?')">
                @csrf
                <div><label class="form-label small fw-semibold mb-1" for="close_month">মাস</label>
                    <input type="month" class="form-control" id="close_month" name="month" value="{{ now()->subMonthNoOverflow()->format('Y-m') }}" max="{{ now()->subMonthNoOverflow()->format('Y-m') }}" required></div>
                @if(session('attendance_left'))<label class="small fw-semibold"><input type="checkbox" class="form-check-input" name="skip_attendance" value="1"> হাজিরার কর্তন/ভাতা বাদ দিয়ে বন্ধ করুন</label>@endif
                @if(session('held_left'))<label class="small fw-semibold"><input type="checkbox" class="form-check-input" name="skip_held" value="1"> আটকে থাকা কমিশনসহ বন্ধ করুন</label>@if(old('skip_attendance'))<input type="hidden" name="skip_attendance" value="1">@endif @endif
                <button class="s3d-btn s3d-btn--slate" type="submit">হিসাব বন্ধ করুন</button>
            </form>
            @foreach($closes as $close)
                <form method="POST" action="{{ route('admin.seller-ledger.reopen') }}" class="d-flex flex-wrap gap-2 align-items-center border-bottom py-1">
                    @csrf
                    <input type="hidden" name="month" value="{{ $close->month }}">
                    <b>{{ $monthName($close->month) }}</b><span class="badge bg-dark">বন্ধ</span>
                    <input type="text" name="reason" class="form-control form-control-sm ms-auto w-auto" placeholder="আবার খোলার কারণ" aria-label="আবার খোলার কারণ" maxlength="255" required>
                    <button class="btn btn-sm btn-outline-danger">আবার খুলুন</button>
                </form>
            @endforeach
        </section>
    </div>
@endif
@endsection

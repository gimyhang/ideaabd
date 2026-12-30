@extends('layouts.admin')
@php
    use App\Support\Bn;
    use App\Support\SupplierLedger;
    $on = count(array_filter([$f['method'], $f['type'], $f['party'], $f['kind'], $f['by'], $f['period']]));
    $to = fn (array $q) => request()->fullUrlWithQuery($q + ['page' => null]);
    $partyKey = $f['party']['key'] ?? null;
@endphp

@section('title', 'সরবরাহকারীকে পরিশোধ')
@section('heading', 'পরিশোধ')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">ক্রয়</a></li>
    <li class="breadcrumb-item active" aria-current="page">পরিশোধ</li>
@endsection

@section('actions')
    @if($canPay)<button type="button" class="btn btn-success" @if($partyKey && $partyKey !== 'none') data-sl-pay="{{ $partyKey }}" data-name="{{ $f['party']['name'] }}" @else data-sl-pay @endif>পরিশোধ লিখুন</button>@endif
    <div class="dropdown">
        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="{{ $to(['all' => 1, 'print' => 1]) }}">তালিকা প্রিন্ট</a></li>
            <li><a class="dropdown-item" href="{{ $to(['export' => 'csv']) }}">CSV ডাউনলোড</a></li>
            <li><button type="button" class="dropdown-item" data-sl-copy-table="#payTable">তালিকা কপি</button></li>
            <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#invoiceSettingsModal">প্রিন্টের লোগো ও ঠিকানা</button></li>
        </ul>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/supplier-ledger.css') }}?v={{ @filemtime(public_path('css/supplier-ledger.css')) ?: 1 }}">
@endpush

@section('content')
<div class="sl">
    @include('admin.purchases.partials.menu')
    @include('admin.purchases.partials.ledger-notice')

    <div class="sl-print-head">
        <strong>{{ $settings['business_name'] ?? '' }}</strong>
        <span>{{ $f['party'] ? $f['party']['name'] . '-কে পরিশোধ' : 'সরবরাহকারীকে পরিশোধ' }}, {{ $periodText }}</span>
    </div>

    <div class="sl-sums sl-sums-4">
        <a href="{{ $to(['kind' => null]) }}" class="sl-sum"><span>দেওয়া হয়েছে</span><strong>{{ Bn::tk($t->total) }}</strong><small>{{ Bn::num($t->n) }}টি ভাউচার</small></a>
        <a href="{{ $to(['period' => 'month', 'date_from' => null, 'date_to' => null]) }}" class="sl-sum"><span>এই মাসে</span><strong>{{ Bn::tk($month->total) }}</strong><small>{{ Bn::num($month->n) }}টি ভাউচার</small></a>
        <a href="{{ $to(['kind' => 'loose']) }}" class="sl-sum"><span>বিলে বসেনি</span><strong>{{ Bn::tk($t->loose) }}</strong><small>পরের বিলে কাটা যাবে</small></a>
        <a href="{{ route('admin.purchases.ledger', $partyKey ? ['party' => $partyKey] : ['state' => 'due']) }}" class="sl-sum"><span>এখন বাকি</span><strong>{{ Bn::tk($due) }}</strong><small>খতিয়ান অনুযায়ী</small></a>
    </div>

    <form method="GET" action="{{ route('admin.purchases.payments') }}" class="sl-filter no-print" data-sl-auto>
        <div class="sl-find">
            <input type="search" name="search" class="form-control" value="{{ $f['search'] }}" placeholder="ভাউচার, বিল, সরবরাহকারী বা লেনদেন নম্বর" aria-label="পরিশোধ খুঁজুন">
            <button type="submit" class="btn btn-primary">খুঁজুন</button>
            <button type="button" class="btn btn-light sl-fold" data-bs-toggle="collapse" data-bs-target="#slMore" aria-expanded="false" aria-controls="slMore">ফিল্টার{{ $on ? ' (' . Bn::num($on) . ')' : '' }}</button>
        </div>
        <div class="collapse sl-more" id="slMore">
            <select name="party" class="form-select" aria-label="সরবরাহকারী">
                <option value="">সব সরবরাহকারী</option>
                @foreach($choices as $k => $v)<option value="{{ $k }}" @selected($partyKey === $k)>{{ $v }}</option>@endforeach
                <option value="none" @selected($partyKey === 'none')>নাম লেখা নেই</option>
            </select>
            <select name="payment_method" class="form-select" aria-label="মাধ্যম">
                <option value="">সব মাধ্যম</option>
                @foreach($methods as $k => $v)<option value="{{ $k }}" @selected($f['method'] === $k)>{{ $v }}{{ isset($byMethod[$k]) ? ' · ' . Bn::tk($byMethod[$k]) : '' }}</option>@endforeach
            </select>
            <select name="category" class="form-select" aria-label="কেনার ধরন">
                <option value="">সব ধরন</option>
                @foreach(SupplierLedger::TYPES as $k => $v)<option value="{{ $k }}" @selected($f['type'] === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="kind" class="form-select" aria-label="কিসের টাকা">
                @foreach($kinds as $k => $v)<option value="{{ $k }}" @selected($f['kind'] === $k)>{{ $v }}</option>@endforeach
            </select>
            @if(count($writers) > 1)
                <select name="by" class="form-select" aria-label="কে লিখেছেন">
                    <option value="">যে কেউ লিখেছেন</option>
                    @foreach($writers as $k => $v)<option value="{{ $k }}" @selected((string) $f['by'] === (string) $k)>{{ $v }}</option>@endforeach
                </select>
            @endif
            @include('admin.purchases.partials.ledger-period')
            @foreach(['sort', 'dir'] as $k)@if($f[$k])<input type="hidden" name="{{ $k }}" value="{{ $f[$k] }}">@endif @endforeach
            @if($on || $f['search'] !== '')<a href="{{ route('admin.purchases.payments') }}" class="btn btn-light">সব দেখুন</a>@endif
        </div>
    </form>

    <div class="sl-card">
        @if($vouchers->isEmpty())
            <p class="sl-empty">{{ $on || $f['search'] !== '' ? 'এই ফিল্টারে কোনো পরিশোধ নেই।' : 'এখনো কোনো পরিশোধ লেখা হয়নি।' }}</p>
        @else
            @php
                $now = $f['sort'] ?: 'date'; $dir = $f['dir'] ?: 'desc';
                $aria = fn ($k) => $now === $k ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
                $head = fn ($k, $label) => '<a href="' . e($to(['sort' => $k, 'dir' => $now === $k && $dir === 'desc' ? 'asc' : 'desc'])) . '">' . e($label) . ($now === $k ? ($dir === 'asc' ? ' ↑' : ' ↓') : '') . '</a>';
            @endphp
            <table class="sl-table" id="payTable">
                <thead>
                    <tr>
                        <th aria-sort="{{ $aria('date') }}">{!! $head('date', 'ভাউচার ও তারিখ') !!}</th>
                        <th>সরবরাহকারী</th>
                        <th>কোন বিল</th>
                        <th>মাধ্যম</th>
                        <th class="n" aria-sort="{{ $aria('amount') }}">{!! $head('amount', 'টাকা') !!}</th>
                        <th class="no-print"><span class="visually-hidden">কাজ</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($vouchers as $v)
                        @php
                            $g = $parts[$v->v]; $p = $g->first(); $bill = $g->first(fn ($r) => $r->purchase)?->purchase;
                            $pub = $p->publisher_id ?: $bill?->publisher_id;
                            $name = trim((string) ($p->vendor_name ?: ($bill?->vendor_name ?: $bill?->supplier_name)));
                            $key = $pub ? 'pub_' . $pub : ($name !== '' ? 'vendor_' . $name : 'none');
                            $label = $key === 'none' ? 'নাম লেখা নেই' : $p->party_name;
                            $loose = (float) $g->whereNull('purchase_id')->sum('amount');
                            $file = $g->first(fn ($r) => $r->attachment);
                        @endphp
                        <tr>
                            <td class="sl-who">
                                <a href="{{ route('admin.purchases.payments.voucher', $p->id) }}">{{ $v->v }}</a>
                                <small>{{ Bn::date($v->paid_on) }}@if($p->recorder), {{ $p->recorder->name }}@endif</small>
                            </td>
                            <td class="sl-what">
                                <a href="{{ route('admin.purchases.ledger', ['party' => $key]) }}">{{ $label }}</a>
                                @if($p->note)<small>{{ $p->note }}</small>@endif
                            </td>
                            <td class="sl-of" data-label="কোন বিল">
                                @foreach($g->filter(fn ($r) => $r->purchase)->unique('purchase_id') as $r)<a href="{{ route('admin.purchases.show', $r->purchase_id) }}" data-sl-peek="{{ route('admin.purchases.show', ['purchase' => $r->purchase_id, 'peek' => 1]) }}">{{ $r->purchase->purchase_no }}</a>@if(! $loop->last), @endif @endforeach
                                @if($loose > 0)<small>{{ $loose < (float) $v->amount ? Bn::tk($loose) . ' ' : '' }}বিলে বসেনি</small>@endif
                            </td>
                            <td data-label="মাধ্যম">{{ $methods[$p->payment_method] ?? $p->payment_method }}@if($p->transaction_ref)<small>{{ $p->transaction_ref }}</small>@endif</td>
                            <td class="n sl-due" data-label="টাকা">{{ Bn::tk($v->amount) }}</td>
                            <td class="sl-act no-print">
                                <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.purchases.payments.voucher', $p->id) }}" aria-label="ভাউচার {{ $v->v }} দেখুন">ভাউচার</a>
                                <span class="dropdown">
                                    <button class="btn btn-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="ভাউচার {{ $v->v }}: আরও কাজ">আরও</button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="{{ route('admin.purchases.payments', ['party' => $key]) }}">এই সরবরাহকারীর সব পরিশোধ</a></li>
                                        <li><a class="dropdown-item" href="{{ route('admin.purchases.ledger', ['party' => $key]) }}">সরবরাহকারীর খতিয়ান</a></li>
                                        @if($file)<li><a class="dropdown-item" href="{{ route('admin.purchases.payments.receipt', $file->id) }}" target="_blank" rel="noopener">রসিদ দেখুন</a></li>@endif
                                        <li><button type="button" class="dropdown-item" data-sl-copy="{{ $v->v }}">ভাউচার নম্বর কপি</button></li>
                                        @if($canDelete)
                                            <li><hr class="dropdown-divider"></li>
                                            <li><button type="button" class="dropdown-item text-danger" data-sl-void="{{ route('admin.purchases.payments.destroy', $p->id) }}" data-what="{{ $label }}: {{ $v->v }}, {{ Bn::tk($v->amount) }}">মুছুন</button></li>
                                        @endif
                                    </ul>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>মোট {{ Bn::num($t->n) }}টি ভাউচার</th>
                        <td class="sl-blank"></td><td class="sl-blank"></td><td class="sl-blank"></td>
                        <td class="n sl-due" data-label="টাকা">{{ Bn::tk($t->total) }}</td>
                        <td class="sl-blank no-print"></td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </div>
    @if($vouchers->hasPages())<div class="sl-pages no-print">{{ $vouchers->links() }}</div>@endif

    @if($voids->isNotEmpty())
        <details class="sl-voids no-print">
            <summary>মোছা পরিশোধ ({{ Bn::num($voids->count()) }})</summary>
            <ul>
                @foreach($voids as $v)
                    <li><strong>{{ $v->payment_no }}</strong> {{ $v->vendor_name }}, {{ Bn::tk($v->amount) }}, পরিশোধ {{ Bn::date($v->payment_date) }}. মুছেছেন {{ $v->who }}, {{ Bn::date($v->created_at, true) }}. কারণ: {{ $v->reason ?: '—' }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</div>

@include('admin.purchases.partials.peek-dialog')
@if($canPay)@include('admin.purchases.partials.ledger-pay', ['party' => null])@endif
@if($canDelete)@include('admin.purchases.partials.void-dialog')@endif
@include('admin.purchases.partials.branding-modal')
@endsection

@push('scripts')
    <script src="{{ asset('js/supplier-ledger.js') }}?v={{ @filemtime(public_path('js/supplier-ledger.js')) ?: 1 }}" defer></script>
@endpush

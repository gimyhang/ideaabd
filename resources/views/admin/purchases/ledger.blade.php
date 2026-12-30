@extends('layouts.admin')
@php use App\Support\Bn; use App\Support\SupplierLedger; @endphp

@section('title', 'সরবরাহকারী খতিয়ান')
@section('heading', 'সরবরাহকারী খতিয়ান')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">ক্রয়</a></li>
    <li class="breadcrumb-item active" aria-current="page">সরবরাহকারী খতিয়ান</li>
@endsection

@section('actions')
    @if($canPay)
        <button type="button" class="btn btn-success" data-sl-pay>পরিশোধ লিখুন</button>
    @endif
    <div class="dropdown">
        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="{{ route('admin.purchases.create') }}">নতুন ক্রয় বিল</a></li>
            <li><a class="dropdown-item" href="{{ request()->fullUrlWithQuery(['all' => 1, 'print' => 1, 'page' => null]) }}">তালিকা প্রিন্ট</a></li>
            <li><a class="dropdown-item" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}">CSV ডাউনলোড</a></li>
            <li><button type="button" class="dropdown-item" data-sl-copy-table="#supplierTable">তালিকা কপি</button></li>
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
        <span>সরবরাহকারী তালিকা, {{ $periodText }}</span>
    </div>

    <div class="sl-sums">
        <a href="{{ route('admin.purchases.ledger', ['state' => 'due']) }}" class="sl-sum"><span>মোট বাকি</span><strong>{{ Bn::tk($totals['due']) }}</strong><small>{{ Bn::num($totals['owed_to']) }} সরবরাহকারী পাবেন</small></a>
        <a href="{{ route('admin.purchases.ledger', ['state' => 'overdue']) }}" class="sl-sum {{ $totals['overdue'] > 0 ? 'is-late' : '' }}"><span>তারিখ পেরিয়েছে</span><strong>{{ Bn::tk($totals['overdue']) }}</strong><small>{{ Bn::num($totals['overdue_count']) }}টি বিল</small></a>
        <a href="{{ route('admin.purchases.ledger', ['state' => 'advance']) }}" class="sl-sum"><span>অগ্রিম দেওয়া</span><strong>{{ Bn::tk($totals['advance']) }}</strong><small>পরের বিলে বসবে</small></a>
    </div>

    <form method="GET" action="{{ route('admin.purchases.ledger') }}" class="sl-filter no-print" id="slFilter" data-sl-auto>
        <div class="sl-find">
            <input type="search" name="search" class="form-control" value="{{ $f['search'] }}" placeholder="নাম, মোবাইল, বিল বা ভাউচার নম্বর" aria-label="সরবরাহকারী খুঁজুন">
            <button type="submit" class="btn btn-primary">খুঁজুন</button>
            <button type="button" class="btn btn-light sl-fold" data-bs-toggle="collapse" data-bs-target="#slMore" aria-expanded="false" aria-controls="slMore">ফিল্টার{{ ($on = count(array_filter([$f['state'], $f['type'], $f['age'], $f['period']]))) ? ' (' . Bn::num($on) . ')' : '' }}</button>
        </div>
        <div class="collapse sl-more" id="slMore">
            <select name="state" class="form-select" aria-label="অবস্থা">
                @foreach($states as $k => $v)<option value="{{ $k }}" @selected($f['state'] === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="type" class="form-select" aria-label="কেনার ধরন">
                <option value="">সব ধরন</option>
                @foreach(SupplierLedger::TYPES as $k => $v)<option value="{{ $k }}" @selected($f['type'] === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="age" class="form-select" aria-label="বাকির বয়স">
                <option value="">বাকির বয়স: সব</option>
                @foreach(SupplierLedger::AGES as $k => $v)<option value="{{ $k }}" @selected($f['age'] === $k)>{{ $v }} · {{ Bn::tk($totals['aging'][$k]) }}</option>@endforeach
            </select>
            @include('admin.purchases.partials.ledger-period')
            @foreach(['sort', 'dir'] as $k)@if($f[$k])<input type="hidden" name="{{ $k }}" value="{{ $f[$k] }}">@endif @endforeach
            @if($f['search'] !== '' || $f['state'] || $f['type'] || $f['age'] || $f['period'])
                <a href="{{ route('admin.purchases.ledger') }}" class="btn btn-light">সব দেখুন</a>
            @endif
        </div>
    </form>

    <div class="sl-card">
        @if($rows->isEmpty())
            <p class="sl-empty">{{ $f['search'] !== '' || $f['state'] || $f['type'] || $f['age'] || $f['period'] ? 'এই ফিল্টারে কেউ নেই।' : 'এখনো কোনো ক্রয় বিল নেই। বিল লিখলে সরবরাহকারী এখানে আসবে।' }}</p>
        @else
            @php
                $head = function (string $key, string $label) use ($f) {
                    $on = ($f['sort'] ?: 'due') === $key;
                    $now = $on ? ($f['dir'] ?: ($key === 'name' ? 'asc' : 'desc')) : null;
                    $next = $on ? ($now === 'asc' ? 'desc' : 'asc') : ($key === 'name' ? 'asc' : 'desc');
                    return '<a href="' . e(request()->fullUrlWithQuery(['sort' => $key, 'dir' => $next, 'page' => null])) . '">' . e($label) . ($on ? ($now === 'asc' ? ' ↑' : ' ↓') : '') . '</a>';
                };
                $aria = fn ($key) => ($f['sort'] ?: 'due') === $key ? (($f['dir'] ?: ($key === 'name' ? 'asc' : 'desc')) === 'asc' ? 'ascending' : 'descending') : 'none';
            @endphp
            <table class="sl-table" id="supplierTable">
                <thead>
                    <tr>
                        <th aria-sort="{{ $aria('name') }}">{!! $head('name', 'সরবরাহকারী') !!}</th>
                        <th aria-sort="{{ $aria('last') }}">{!! $head('last', 'শেষ লেনদেন') !!}</th>
                        @if($f['from'])<th class="n">আগের জের</th>@endif
                        <th class="n" aria-sort="{{ $aria('billed') }}">{!! $head('billed', 'বিল') !!}</th>
                        <th class="n" aria-sort="{{ $aria('paid') }}">{!! $head('paid', 'পরিশোধ') !!}</th>
                        <th class="n" aria-sort="{{ $aria('due') }}">{!! $head('due', 'বাকি') !!}</th>
                        <th class="no-print"><span class="visually-hidden">কাজ</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $r)
                        @php $oldest = collect($r['aging'])->filter()->keys()->last(); @endphp
                        <tr>
                            <td class="sl-who">
                                <a href="{{ route('admin.purchases.ledger', array_filter(['party' => $r['key'], 'period' => $f['period'], 'date_from' => $f['period'] === 'custom' ? $f['from'] : null, 'date_to' => $f['period'] === 'custom' ? $f['to'] : null])) }}">{{ $r['name'] }}</a>
                                <small>{{ $r['party_type'] === 'publisher' ? 'প্রকাশনী' : 'প্রেস ও অন্যান্য' }}@if($r['phone'] !== '—') · {{ Bn::digits($r['phone']) }}@endif</small>
                                @if($r['address'] !== '—')<small class="sl-addr">{{ $r['address'] }}</small>@endif
                            </td>
                            <td data-label="শেষ লেনদেন">{{ Bn::date($r['last_transaction']) }}</td>
                            @if($f['from'])<td class="n" data-label="আগের জের">{{ Bn::tk($r['opening']) }}</td>@endif
                            <td class="n" data-label="বিল">{{ Bn::tk($r['total_billed']) }}<small>{{ Bn::num($r['invoice_count']) }}টি</small></td>
                            <td class="n" data-label="পরিশোধ">{{ Bn::tk($r['total_paid']) }}</td>
                            <td class="n sl-due" data-label="{{ $r['advance'] > 0 ? 'অগ্রিম' : 'বাকি' }}">
                                @if($r['advance'] > 0)
                                    {{ Bn::tk($r['advance']) }}<small>অগ্রিম আছে</small>
                                @elseif($r['current_due'] > 0)
                                    {{ Bn::tk($r['current_due']) }}
                                    @if($r['overdue_count'])<small class="is-late">{{ Bn::num($r['overdue_count']) }}টির তারিখ পেরিয়েছে</small>@else<small>{{ SupplierLedger::AGES[$oldest] ?? '' }}</small>@endif
                                @else
                                    <small>শোধ</small>
                                @endif
                            </td>
                            <td class="sl-act no-print">
                                @if($canPay && $r['key'] !== 'none')
                                    <button type="button" class="btn btn-light btn-sm" data-sl-pay="{{ $r['key'] }}" data-name="{{ $r['name'] }}" aria-label="{{ $r['name'] }}-কে পরিশোধ">পরিশোধ</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>মোট {{ Bn::num($rows->total()) }} সরবরাহকারী</th>
                        <td class="sl-blank"></td>
                        @if($f['from'])<td class="n" data-label="আগের জের">{{ Bn::tk($totals['opening']) }}</td>@endif
                        <td class="n" data-label="বিল">{{ Bn::tk($totals['billed']) }}</td>
                        <td class="n" data-label="পরিশোধ">{{ Bn::tk($totals['paid']) }}</td>
                        <td class="n sl-due" data-label="বাকি">{{ Bn::tk($totals['due']) }}@if($totals['advance'] > 0)<small>অগ্রিম {{ Bn::tk($totals['advance']) }}</small>@endif</td>
                        <td class="sl-blank no-print"></td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </div>
    @if($rows->hasPages())<div class="sl-pages no-print">{{ $rows->links() }}</div>@endif
</div>

@if($canPay)@include('admin.purchases.partials.ledger-pay', ['party' => null])@endif
@endsection

@push('scripts')
    <script src="{{ asset('js/supplier-ledger.js') }}?v={{ @filemtime(public_path('js/supplier-ledger.js')) ?: 1 }}" defer></script>
@endpush

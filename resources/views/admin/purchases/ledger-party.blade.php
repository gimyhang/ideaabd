@extends('layouts.admin')
@php
    use App\Support\Bn;
    $isPub = $party['type'] === 'publisher';
    $named = $party['key'] !== 'none';
    $keep = array_filter(['party' => $party['key'], 'period' => $f['period'], 'date_from' => $f['period'] === 'custom' ? $f['from'] : null, 'date_to' => $f['period'] === 'custom' ? $f['to'] : null]);
@endphp

@section('title', $party['name'] . ' — খতিয়ান')
@section('heading', $party['name'])
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">ক্রয়</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.ledger') }}">সরবরাহকারী খতিয়ান</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ Str::limit($party['name'], 30) }}</li>
@endsection

@section('actions')
    @if($canPay && $named)
        <button type="button" class="btn btn-success" data-sl-pay="{{ $party['key'] }}" data-name="{{ $party['name'] }}">পরিশোধ লিখুন</button>
    @endif
    <button type="button" class="btn btn-light" data-sl-print>প্রিন্ট</button>
    <div class="dropdown">
        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
        <ul class="dropdown-menu dropdown-menu-end">
            @if($share['phone'])<li><a class="dropdown-item" href="{{ $share['url'] }}" target="_blank" rel="noopener noreferrer">WhatsApp-এ হিসাব পাঠান</a></li>@endif
            <li><button type="button" class="dropdown-item" data-sl-copy="{{ $share['text'] }}">হিসাব কপি</button></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.ledger', $keep + ['export' => 'csv']) }}">CSV ডাউনলোড</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.create') }}">নতুন ক্রয় বিল</a></li>
            @unless($isPub)<li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#slRename">{{ $named ? 'নাম ঠিক করুন' : 'নাম বসান' }}</button></li>@endunless
            <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#invoiceSettingsModal">প্রিন্টের লোগো ও ঠিকানা</button></li>
        </ul>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/supplier-ledger.css') }}?v={{ @filemtime(public_path('css/supplier-ledger.css')) ?: 1 }}">
@endpush

@section('content')
<div class="sl sl-one">
    @include('admin.purchases.partials.menu')
    @include('admin.purchases.partials.ledger-notice')

    {{-- only on paper --}}
    <div class="sl-letter">
        <div>
            @if($logo = \App\Support\SiteSetting::billLogoUrl($settings['logo'] ?? '/images/logo.png'))<img src="{{ $logo }}" alt="">@endif
            <div>
                <strong>{{ $settings['business_name'] ?? 'আইডিয়া প্রকাশন' }}</strong>
                <span>{{ $settings['address'] ?? '' }}</span>
                <span>{{ implode(' · ', array_filter([$settings['phone'] ?? null, $settings['email'] ?? null])) }}</span>
            </div>
        </div>
        <div class="sl-letter-r">
            <strong>সরবরাহকারী খতিয়ান</strong>
            <span>{{ $periodText }}</span>
            <span>ছাপা: {{ Bn::date(now()) }}</span>
        </div>
    </div>

    <p class="sl-contact">
        <strong class="sl-paper">{{ $party['name'] }}</strong>
        <span>{{ $isPub ? 'প্রকাশনী' : 'প্রেস ও অন্যান্য' }}</span>
        @if($party['phone'])<a href="tel:{{ $share['phone'] ? '+' . $share['phone'] : preg_replace('/[^0-9+]/', '', Bn::latin($party['phone'])) }}">{{ Bn::digits($party['phone']) }}</a>@endif
        @if($party['address'])<span>{{ $party['address'] }}</span>@endif
    </p>

    <div class="sl-sums">
        <div class="sl-sum"><span>বিল</span><strong>{{ Bn::tk($s['billed']) }}</strong>@if($s['opening'] != 0.0)<small>আগের জের {{ Bn::tk($s['opening']) }}</small>@endif</div>
        <div class="sl-sum"><span>পরিশোধ</span><strong>{{ Bn::tk($s['paid']) }}</strong></div>
        @if($s['advance'] > 0)
            <div class="sl-sum"><span>অগ্রিম</span><strong>{{ Bn::tk($s['advance']) }}</strong><small>পরের বিলে বসবে</small></div>
        @else
            <div class="sl-sum {{ $s['overdue_count'] ? 'is-late' : '' }}"><span>বাকি</span><strong>{{ Bn::tk($s['due']) }}</strong>@if($s['overdue_count'])<small>{{ Bn::num($s['overdue_count']) }}টি বিলের তারিখ পেরিয়েছে</small>@endif</div>
        @endif
    </div>

    <form method="GET" action="{{ route('admin.purchases.ledger') }}" class="sl-filter no-print" id="slFilter">
        <input type="hidden" name="party" value="{{ $party['key'] }}">
        <div class="sl-more is-open">
            @include('admin.purchases.partials.ledger-period')
            <button type="submit" class="btn btn-primary">দেখুন</button>
            <a href="{{ route('admin.purchases.ledger') }}" class="btn btn-light">সব সরবরাহকারী</a>
        </div>
    </form>

    <div class="sl-card">
        @if(! $s['entries'] && $s['opening'] == 0.0)
            <p class="sl-empty">{{ $f['period'] ? 'এই সময়ে কোনো লেনদেন নেই।' : 'এখনো কোনো লেনদেন নেই।' }}</p>
        @else
            <table class="sl-table sl-lines">
                <thead><tr><th>তারিখ</th><th>বিবরণ</th><th class="n">বিল</th><th class="n">পরিশোধ</th><th class="n">জের</th>@if($canDelete)<th class="no-print"><span class="visually-hidden">কাজ</span></th>@endif</tr></thead>
                <tbody>
                    @if($s['opening'] != 0.0)
                        <tr class="sl-open"><td>{{ Bn::date($f['from']) }}</td><td>আগের জের</td><td class="n sl-blank"></td><td class="n sl-blank"></td><td class="n" data-label="জের">{{ Bn::tk($s['opening']) }}</td>@if($canDelete)<td class="no-print sl-blank"></td>@endif</tr>
                    @endif
                    @foreach($s['entries'] as $e)
                        <tr>
                            <td class="sl-date">{{ Bn::date($e['date']) }}</td>
                            <td class="sl-what">
                                @if($e['type'] === 'bill')
                                    <a href="{{ route('admin.purchases.show', $e['bill_id']) }}">বিল {{ $e['no'] }}</a>
                                    @if($e['items'] !== '')<small>{{ $e['items'] }}</small>@endif
                                    @if($e['left'] > 0)<small class="{{ $e['late'] ? 'is-late' : '' }}">বাকি {{ Bn::tk($e['left']) }}@if($e['due_on']), {{ $e['late'] ? 'তারিখ ছিল' : 'দিতে হবে' }} {{ Bn::date($e['due_on']) }}@endif</small>@endif
                                @elseif($e['payment_id'])
                                    <a href="{{ route('admin.purchases.payments.voucher', $e['payment_id']) }}">পরিশোধ {{ $e['no'] }}</a>
                                    <small>{{ implode(' · ', array_filter([$e['method'], $e['ref'], $e['bills'] ? 'বিল ' . implode(', ', $e['bills']) : 'অগ্রিম', $e['by'] ? 'লিখেছেন ' . $e['by'] : null])) }}</small>
                                    @if($e['note'])<small>{{ $e['note'] }}</small>@endif
                                    @if($e['file'])<small class="no-print"><a href="{{ route('admin.purchases.payments.receipt', $e['payment_id']) }}" target="_blank" rel="noopener">রসিদ দেখুন</a></small>@endif
                                @else
                                    বিল {{ $e['no'] }}-এর সঙ্গে দেওয়া
                                @endif
                            </td>
                            <td class="n {{ $e['debit'] > 0 ? '' : 'sl-blank' }}" data-label="বিল">{{ $e['debit'] > 0 ? Bn::tk($e['debit']) : '' }}</td>
                            <td class="n {{ $e['credit'] > 0 ? '' : 'sl-blank' }}" data-label="পরিশোধ">{{ $e['credit'] > 0 ? Bn::tk($e['credit']) : '' }}</td>
                            <td class="n" data-label="জের">{{ Bn::tk($e['balance']) }}</td>
                            @if($canDelete)
                                <td class="sl-act no-print {{ $e['payment_id'] ? '' : 'sl-blank' }}">@if($e['payment_id'])<button type="button" class="btn btn-outline-danger btn-sm" data-sl-void="{{ route('admin.purchases.payments.destroy', $e['payment_id']) }}" data-what="{{ $e['no'] }}, {{ Bn::tk($e['credit']) }}">মুছুন</button>@endif</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th colspan="2">{{ $f['period'] ? 'এই সময়ের মোট' : 'মোট' }}</th><td class="n" data-label="বিল">{{ Bn::tk($s['billed']) }}</td><td class="n" data-label="পরিশোধ">{{ Bn::tk($s['paid']) }}</td><td class="n sl-due" data-label="{{ $s['advance'] > 0 ? 'অগ্রিম' : 'বাকি' }}">{{ Bn::tk($s['balance']) }}</td>@if($canDelete)<td class="no-print sl-blank"></td>@endif</tr></tfoot>
            </table>
        @endif
    </div>

    <div class="sl-sign"><span>সরবরাহকারীর স্বাক্ষর</span><span>হিসাব বিভাগ</span></div>

    @if($s['voids']->isNotEmpty())
        <details class="sl-voids no-print">
            <summary>মোছা পরিশোধ ({{ Bn::num($s['voids']->count()) }})</summary>
            <ul>
                @foreach($s['voids'] as $v)
                    <li><strong>{{ $v->payment_no }}</strong> {{ Bn::tk($v->amount) }}, পরিশোধ {{ Bn::date($v->payment_date) }}. মুছেছেন {{ $v->who }}, {{ Bn::date($v->created_at, true) }}. কারণ: {{ $v->reason ?: '—' }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</div>

@if($canPay && $named)@include('admin.purchases.partials.ledger-pay')@endif

@if($canDelete)@include('admin.purchases.partials.void-dialog')@endif

@unless($isPub)
<div class="modal fade" id="slRename" tabindex="-1" aria-labelledby="slRenameTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form method="POST" action="{{ route('admin.purchases.ledger.rename') }}" class="modal-content sl-modal">
        @csrf
        <input type="hidden" name="party" value="{{ $party['key'] }}">
        <div class="modal-header"><h2 class="modal-title" id="slRenameTitle">সরবরাহকারীর নাম</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
        <div class="modal-body">
            <label class="form-label" for="slNewName">সঠিক নাম</label>
            <input type="text" id="slNewName" name="name" class="form-control" required minlength="2" maxlength="255" value="{{ old('name', $named ? $party['name'] : '') }}">
            <p class="sl-hint">সব বিল ও পরিশোধে নাম বদলাবে।@unless($named) নাম ছাড়া সব বিলে এই নাম বসবে।@endunless</p>
            <label class="form-check"><input type="checkbox" class="form-check-input" name="merge" value="1"> <span>এই নামে আরেকজন থাকলে দুজনের হিসাব এক করুন (ফেরানো যায় না)</span></label>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary">নাম বদলান</button></div>
    </form></div>
</div>
@endunless

@include('admin.purchases.partials.branding-modal')
@endsection

@push('scripts')
    <script src="{{ asset('js/supplier-ledger.js') }}?v={{ @filemtime(public_path('js/supplier-ledger.js')) ?: 1 }}" defer></script>
@endpush

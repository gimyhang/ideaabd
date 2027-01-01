@extends('layouts.admin')
@php
    use App\Support\Bn;
    use App\Support\SupplierLedger;
    $on = count(array_filter([$f['type'], $f['state'], $f['age'], $f['party'], $f['period']]));
    $to = fn (array $q) => request()->fullUrlWithQuery($q + ['page' => null]);
@endphp

@section('title', 'ক্রয় বিল')
@section('heading', 'ক্রয় বিল')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">ক্রয়</li>
@endsection

@section('actions')
    @include('admin.purchases.partials.new-bill')
    <div class="dropdown">
        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
        <ul class="dropdown-menu dropdown-menu-end">
            @if($canPay)<li><button type="button" class="dropdown-item" data-sl-pay>সরবরাহকারীকে পরিশোধ</button></li><li><hr class="dropdown-divider"></li>@endif
            <li><a class="dropdown-item" href="{{ $to(['all' => 1, 'print' => 1]) }}">তালিকা প্রিন্ট</a></li>
            <li><a class="dropdown-item" href="{{ $to(['export' => 'csv']) }}">CSV ডাউনলোড</a></li>
            <li><button type="button" class="dropdown-item" data-sl-copy-table="#billTable">তালিকা কপি</button></li>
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
        <span>ক্রয় বিলের তালিকা, {{ $periodText }}</span>
    </div>

    <div class="sl-sums sl-sums-4">
        <a href="{{ $to(['payment_status' => null, 'age' => null]) }}" class="sl-sum"><span>মোট কেনা</span><strong>{{ Bn::tk($t->total) }}</strong><small>{{ Bn::num($t->n) }}টি বিল@if($t->discount > 0), ছাড় {{ Bn::tk($t->discount) }}@endif</small></a>
        <a href="{{ $to(['payment_status' => 'paid', 'age' => null]) }}" class="sl-sum"><span>দেওয়া হয়েছে</span><strong>{{ Bn::tk($t->paid) }}</strong><small>{{ $t->total > 0 ? 'মোটের ' . Bn::num($t->paid / $t->total * 100) . '%' : '' }}</small></a>
        <a href="{{ $to(['payment_status' => 'open', 'age' => null]) }}" class="sl-sum"><span>বাকি</span><strong>{{ Bn::tk($t->due) }}</strong><small>{{ Bn::num($t->due_count) }}টি বিল</small></a>
        <a href="{{ $to(['payment_status' => 'overdue', 'age' => null]) }}" class="sl-sum {{ $t->overdue_due > 0 ? 'is-late' : '' }}"><span>তারিখ পেরিয়েছে</span><strong>{{ Bn::tk($t->overdue_due) }}</strong><small>{{ Bn::num($t->overdue_count) }}টি বিল</small></a>
    </div>

    <form method="GET" action="{{ route('admin.purchases.index') }}" class="sl-filter no-print" id="slFilter" data-sl-auto>
        <div class="sl-find">
            <input type="search" name="search" class="form-control" value="{{ $f['search'] }}" placeholder="বিল, সরবরাহকারী, মোবাইল বা পণ্য" aria-label="বিল খুঁজুন">
            <button type="submit" class="btn btn-primary">খুঁজুন</button>
            <button type="button" class="btn btn-light sl-fold" data-bs-toggle="collapse" data-bs-target="#slMore" aria-expanded="false" aria-controls="slMore">ফিল্টার{{ $on ? ' (' . Bn::num($on) . ')' : '' }}</button>
        </div>
        <div class="collapse sl-more" id="slMore">
            <select name="category" class="form-select" aria-label="কেনার ধরন">
                <option value="">সব ধরন ({{ Bn::num($counts->sum()) }})</option>
                @foreach(SupplierLedger::TYPES as $k => $v)<option value="{{ $k }}" @selected($f['type'] === $k)>{{ $v }} ({{ Bn::num($counts[$k] ?? 0) }})</option>@endforeach
            </select>
            <select name="payment_status" class="form-select" aria-label="টাকার অবস্থা">
                @foreach($states as $k => $v)<option value="{{ $k }}" @selected($f['state'] === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="party" class="form-select" aria-label="সরবরাহকারী">
                <option value="">সব সরবরাহকারী</option>
                @foreach($choices as $k => $v)<option value="{{ $k }}" @selected(($f['party']['key'] ?? '') === $k)>{{ $v }}</option>@endforeach
                <option value="none" @selected(($f['party']['key'] ?? '') === 'none')>নাম লেখা নেই</option>
            </select>
            <select name="age" class="form-select" aria-label="বাকির বয়স">
                <option value="">বাকির বয়স: সব</option>
                @foreach(SupplierLedger::AGES as $k => $v)<option value="{{ $k }}" @selected($f['age'] === $k)>{{ $v }} · {{ Bn::tk($aging[$k]) }}</option>@endforeach
            </select>
            @include('admin.purchases.partials.ledger-period')
            @foreach(['sort', 'dir'] as $k)@if($f[$k])<input type="hidden" name="{{ $k }}" value="{{ $f[$k] }}">@endif @endforeach
            @if($on || $f['search'] !== '')<a href="{{ route('admin.purchases.index') }}" class="btn btn-light">সব দেখুন</a>@endif
        </div>
    </form>

    <div class="sl-card">
        @if($purchases->isEmpty())
            <p class="sl-empty">{{ $on || $f['search'] !== '' ? 'এই ফিল্টারে কোনো বিল নেই।' : 'এখনো কোনো ক্রয় বিল নেই। উপরে “নতুন ক্রয়” থেকে শুরু করুন।' }}</p>
        @else
            @php
                $now = $f['sort'] ?: 'date'; $dir = $f['dir'] ?: 'desc';
                $aria = fn ($k) => $now === $k ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
                $head = fn ($k, $label) => '<a href="' . e($to(['sort' => $k, 'dir' => $now === $k && $dir === 'desc' ? 'asc' : 'desc'])) . '">' . e($label) . ($now === $k ? ($dir === 'asc' ? ' ↑' : ' ↓') : '') . '</a>';
            @endphp
            <table class="sl-table" id="billTable">
                <thead>
                    <tr>
                        <th aria-sort="{{ $aria('date') }}">{!! $head('date', 'বিল ও তারিখ') !!}</th>
                        <th>সরবরাহকারী</th>
                        <th>ধরন</th>
                        <th class="n" aria-sort="{{ $aria('total') }}">{!! $head('total', 'মোট') !!}</th>
                        <th class="n" aria-sort="{{ $aria('paid') }}">{!! $head('paid', 'পরিশোধ') !!}</th>
                        <th class="n" aria-sort="{{ $aria('due') }}">{!! $head('due', 'বাকি') !!}</th>
                        <th class="no-print"><span class="visually-hidden">কাজ</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($purchases as $p)
                        @php $named = $p->publisher_id || trim((string) ($p->vendor_name ?: $p->supplier_name)) !== ''; $key = $p->publisher_id ? 'pub_' . $p->publisher_id : ($named ? 'vendor_' . ($p->vendor_name ?: $p->supplier_name) : 'none'); @endphp
                        <tr>
                            <td class="sl-who">
                                <a href="{{ route('admin.purchases.show', $p->id) }}" data-sl-peek="{{ route('admin.purchases.show', ['purchase' => $p->id, 'peek' => 1]) }}">{{ $p->purchase_no }}</a>
                                <small>{{ $p->purchase_date ? Bn::date($p->purchase_date) : 'তারিখ নেই' }}@if($p->publisher_memo_no), মেমো {{ $p->publisher_memo_no }}@endif</small>
                            </td>
                            <td class="sl-what">
                                <a href="{{ route('admin.purchases.ledger', ['party' => $key]) }}">{{ $named ? $p->party_name : 'নাম লেখা নেই' }}</a>
                                @if($p->party_phone && $p->party_phone !== '—')<small>{{ Bn::digits($p->party_phone) }}</small>@endif
                            </td>
                            <td data-label="ধরন">{{ SupplierLedger::TYPES[$p->purchase_category ?: 'books'] ?? 'অন্যান্য' }}<small>{{ Bn::num($p->items_count) }} পদ</small></td>
                            <td class="n" data-label="মোট">{{ Bn::tk($p->grand_total) }}</td>
                            <td class="n" data-label="পরিশোধ">{{ Bn::tk($p->paid_amount) }}</td>
                            <td class="n sl-due" data-label="বাকি">
                                @if($p->due_amount > 0)
                                    {{ Bn::tk($p->due_amount) }}@if($p->due_date)<small class="{{ $p->is_overdue ? 'is-late' : '' }}">{{ Bn::date($p->due_date) }}{{ $p->is_overdue ? ', পেরিয়েছে' : '' }}</small>@endif
                                @else
                                    <small>শোধ</small>
                                @endif
                            </td>
                            <td class="sl-act no-print">
                                @if($canPay && $named && $p->due_amount > 0)
                                    <button type="button" class="btn btn-outline-success btn-sm" data-sl-pay="{{ $key }}" data-name="{{ $p->party_name }}" data-bill="{{ $p->id }}" aria-label="বিল {{ $p->purchase_no }}-এ পরিশোধ">পরিশোধ</button>
                                @endif
                                <span class="dropdown">
                                    <button class="btn btn-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="বিল {{ $p->purchase_no }}: আরও কাজ">আরও</button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="{{ route('admin.purchases.show', $p->id) }}">পুরো বিল ও প্রিন্ট</a></li>
                                        @unless($p->fair_receipt_id || isset(\App\Http\Controllers\Admin\ItemPurchaseController::TYPES[$p->purchase_category]))<li><a class="dropdown-item" href="{{ route('admin.purchases.edit', $p->id) }}">সংশোধন</a></li>@endunless
                                        <li><a class="dropdown-item" href="{{ route('admin.purchases.ledger', ['party' => $key]) }}">সরবরাহকারীর খতিয়ান</a></li>
                                        <li><button type="button" class="dropdown-item" data-sl-copy="{{ $p->purchase_no }}">বিল নম্বর কপি</button></li>
                                        @if($canDelete)
                                            <li><hr class="dropdown-divider"></li>
                                            <li><form method="POST" action="{{ route('admin.purchases.destroy', $p->id) }}" data-confirm="বিল {{ $p->purchase_no }} ({{ Bn::tk($p->grand_total) }}) মুছলে {{ $p->fair_receipt_id ? 'স্টক বদলাবে না।' : 'এই বিলে আসা মাল স্টক থেকে বাদ যাবে।' }} দেওয়া টাকা থাকলে সরবরাহকারীর অগ্রিম হবে।" data-confirm-title="বিলটি মুছবেন?" data-confirm-btn="হ্যাঁ, মুছুন">@csrf @method('DELETE')<button type="submit" class="dropdown-item text-danger">মুছুন</button></form></li>
                                        @endif
                                    </ul>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>মোট {{ Bn::num($t->n) }}টি বিল</th>
                        <td class="sl-blank"></td><td class="sl-blank"></td>
                        <td class="n" data-label="মোট">{{ Bn::tk($t->total) }}</td>
                        <td class="n" data-label="পরিশোধ">{{ Bn::tk($t->paid) }}</td>
                        <td class="n sl-due" data-label="বাকি">{{ Bn::tk($t->due) }}</td>
                        <td class="sl-blank no-print"></td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </div>
    @if($purchases->hasPages())<div class="sl-pages no-print">{{ $purchases->links() }}</div>@endif
</div>

@include('admin.purchases.partials.peek-dialog')
@if($canPay)@include('admin.purchases.partials.ledger-pay', ['party' => null])@endif
@include('admin.purchases.partials.branding-modal')
@endsection

@push('scripts')
    <script src="{{ asset('js/supplier-ledger.js') }}?v={{ @filemtime(public_path('js/supplier-ledger.js')) ?: 1 }}" defer></script>
@endpush

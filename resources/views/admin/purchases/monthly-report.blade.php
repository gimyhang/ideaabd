@extends('layouts.admin')
@php
    use App\Support\Bn;
    use App\Support\SupplierLedger;
    $name = fn ($d) => Bn::MONTHS[$d->month] . ' ' . Bn::digits($d->year);
    $link = fn ($d, array $q = []) => route('admin.purchases.monthly-report', ['month' => $d->month, 'year' => $d->year] + $q);
    $to = fn (array $q) => request()->fullUrlWithQuery($q + ['page' => null]);
    $days = ['date_from' => $from, 'date_to' => $until];
    $next = $start->copy()->addMonth(); $prev = $start->copy()->subMonth();
    $books = ['orders' => 'অনলাইন অর্ডার', 'pos' => 'কাউন্টার', 'bills' => 'সেলার বিল', 'invoices' => 'অফিসের বিল ও চালান'];
    $isNow = $start->isSameMonth(now());
@endphp

@section('title', 'মাসিক হিসাব, ' . $name($start))
@section('heading', 'মাসিক হিসাব')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">ক্রয়</a></li>
    <li class="breadcrumb-item active" aria-current="page">মাসিক হিসাব</li>
@endsection

@section('actions')
    <a class="btn btn-success" href="{{ $to(['all' => 1, 'print' => 1]) }}">প্রিন্ট</a>
    <div class="dropdown">
        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="{{ route('admin.purchases.index', $days) }}">এ মাসের ক্রয় বিল</a></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.payments', $days) }}">এ মাসের পরিশোধ</a></li>
            @if($canBooks)<li><a class="dropdown-item" href="{{ route('admin.accounting.index') }}">আয়-ব্যয়ের হিসাব</a></li>@endif
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.index', $days + ['export' => 'csv']) }}">ক্রয় বিলের CSV</a></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.payments', $days + ['export' => 'csv']) }}">পরিশোধের CSV</a></li>
            <li><button type="button" class="dropdown-item" data-sl-copy-table="#monthTable">ছয় মাসের হিসাব কপি</button></li>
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

    <div class="sl-print-head">
        <strong>{{ $settings['business_name'] ?? '' }}</strong>
        <span>মাসিক হিসাব, {{ $name($start) }}</span>
    </div>

    <form method="GET" action="{{ route('admin.purchases.monthly-report') }}" class="sl-month no-print" data-sl-auto>
        @if($prev->year >= 2020)<a href="{{ $link($prev) }}" class="btn btn-light">আগের মাস</a>@endif
        <select name="month" class="form-select" aria-label="মাস">
            @foreach(Bn::MONTHS as $k => $v)<option value="{{ $k }}" @selected($month === $k)>{{ $v }}</option>@endforeach
        </select>
        <select name="year" class="form-select" aria-label="বছর">
            @for($y = max(now()->year, $year); $y >= 2020; $y--)<option value="{{ $y }}" @selected($year === $y)>{{ Bn::digits($y) }}</option>@endfor
        </select>
        @if($next->lte(now()))<a href="{{ $link($next) }}" class="btn btn-light">পরের মাস</a>@endif
        @unless($isNow)<a href="{{ route('admin.purchases.monthly-report') }}" class="btn btn-light">এই মাস</a>@endunless
        <noscript><button type="submit" class="btn btn-primary">দেখুন</button></noscript>
    </form>

    <div class="sl-sums sl-sums-4">
        <div class="sl-sum"><span>বিক্রি</span><strong>{{ Bn::tk($now['sold']) }}</strong><small>আগের মাসে {{ Bn::tk($before['sold']) }}</small></div>
        <a href="{{ route('admin.purchases.index', $days) }}" class="sl-sum"><span>কেনা</span><strong>{{ Bn::tk($now['bought']) }}</strong><small>আগের মাসে {{ Bn::tk($before['bought']) }}</small></a>
        <div class="sl-sum {{ $now['left'] < 0 ? 'is-late' : '' }}"><span>বিক্রি থেকে কেনা বাদে</span><strong>{{ Bn::tk($now['left']) }}</strong><small>আগের মাসে {{ Bn::tk($before['left']) }}</small></div>
        <a href="{{ route('admin.purchases.payments', $days) }}" class="sl-sum"><span>সরবরাহকারীকে দেওয়া</span><strong>{{ Bn::tk($now['paid']) }}</strong><small>আগের মাসে {{ Bn::tk($before['paid']) }}</small></a>
    </div>
    <p class="sl-hint">“কেনা বাদে” টাকা লাভ নয়। বেতন, ভাড়া ও অন্য খরচ এতে ধরা হয়নি।{{ $isNow ? ' এই মাস এখনো চলছে।' : '' }}</p>

    <div class="sl-pair">
        <section>
            <h2 class="sl-h">কোথা থেকে বিক্রি</h2>
            <div class="sl-card">
                <table class="sl-table">
                    <thead><tr><th>খাত</th><th class="n">কয়টি</th><th class="n">টাকা</th><th class="n">আগের মাস</th></tr></thead>
                    <tbody>
                        @foreach($books as $k => $label)
                            <tr>
                                <td class="sl-what">{{ $label }}</td>
                                <td class="n" data-label="কয়টি">{{ Bn::num($now['sales'][$k]['n']) }}</td>
                                <td class="n" data-label="টাকা">{{ Bn::tk($now['sales'][$k]['total']) }}</td>
                                <td class="n" data-label="আগের মাস">{{ Bn::tk($before['sales'][$k]['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th>মোট</th><td class="n" data-label="কয়টি">{{ Bn::num(array_sum(array_column($now['sales'], 'n'))) }}</td><td class="n" data-label="টাকা">{{ Bn::tk($now['sold']) }}</td><td class="n" data-label="আগের মাস">{{ Bn::tk($before['sold']) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
        <section>
            <h2 class="sl-h">কী কেনা হয়েছে</h2>
            <div class="sl-card">
                @if($byType->isEmpty())
                    <p class="sl-empty">এ মাসে কোনো ক্রয় বিল নেই।</p>
                @else
                    <table class="sl-table">
                        <thead><tr><th>ধরন</th><th class="n">বিল</th><th class="n">টাকা</th><th class="n">বাকি</th></tr></thead>
                        <tbody>
                            @foreach($byType as $k => $x)
                                <tr>
                                    <td class="sl-what"><a href="{{ route('admin.purchases.index', $days + ['category' => $k]) }}">{{ SupplierLedger::TYPES[$k] }}</a>
                                        @if($k === 'raw_materials' && $press)<small>{{ collect($press)->map(fn ($v, $n) => $n . ' ' . Bn::tk($v))->implode(', ') }}</small>@endif</td>
                                    <td class="n" data-label="বিল">{{ Bn::num($x['n']) }}</td>
                                    <td class="n" data-label="টাকা">{{ Bn::tk($x['total']) }}</td>
                                    <td class="n" data-label="বাকি">{{ Bn::tk($x['due']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr><th>মোট</th><td class="n" data-label="বিল">{{ Bn::num($bills['n']) }}</td><td class="n" data-label="টাকা">{{ Bn::tk($bills['total']) }}</td><td class="n" data-label="বাকি">{{ Bn::tk($bills['due']) }}</td></tr></tfoot>
                    </table>
                @endif
            </div>
        </section>
        <section>
            <h2 class="sl-h">ছয় মাস পাশাপাশি</h2>
            <div class="sl-card">
                <table class="sl-table" id="monthTable">
                    <thead><tr><th>মাস</th><th class="n">বিক্রি</th><th class="n">কেনা</th><th class="n">কেনা বাদে</th></tr></thead>
                    <tbody>
                        @foreach($months as $m)
                            <tr>
                                <td class="sl-what">@if($loop->first)<strong>{{ $name($m['start']) }}</strong>@else<a href="{{ $link($m['start']) }}">{{ $name($m['start']) }}</a>@endif</td>
                                <td class="n" data-label="বিক্রি">{{ Bn::tk($m['sold']) }}</td>
                                <td class="n" data-label="কেনা">{{ Bn::tk($m['bought']) }}</td>
                                <td class="n {{ $m['left'] < 0 ? 'is-late' : '' }}" data-label="কেনা বাদে">{{ Bn::tk($m['left']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <section>
            <h2 class="sl-h">কার কাছ থেকে কেনা</h2>
            <div class="sl-card">
                @if($bySupplier->isEmpty())
                    <p class="sl-empty">এ মাসে কোনো ক্রয় বিল নেই।</p>
                @else
                    <table class="sl-table">
                        <thead><tr><th>সরবরাহকারী</th><th class="n">বিল</th><th class="n">টাকা</th><th class="n">বাকি</th></tr></thead>
                        <tbody>
                            @foreach($bySupplier->take(6) as $x)
                                <tr>
                                    <td class="sl-what"><a href="{{ route('admin.purchases.ledger', ['party' => $x['key']] + $days) }}">{{ $x['name'] }}</a></td>
                                    <td class="n" data-label="বিল">{{ Bn::num($x['n']) }}</td>
                                    <td class="n" data-label="টাকা">{{ Bn::tk($x['total']) }}</td>
                                    <td class="n" data-label="বাকি">{{ Bn::tk($x['due']) }}</td>
                                </tr>
                            @endforeach
                            @if($bySupplier->count() > 6)
                                @php $rest = $bySupplier->slice(6); @endphp
                                <tr>
                                    <td class="sl-what"><a href="{{ route('admin.purchases.ledger', $days) }}">আরও {{ Bn::num($rest->count()) }} জন</a></td>
                                    <td class="n" data-label="বিল">{{ Bn::num($rest->sum('n')) }}</td><td class="n" data-label="টাকা">{{ Bn::tk($rest->sum('total')) }}</td><td class="n" data-label="বাকি">{{ Bn::tk($rest->sum('due')) }}</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                @endif
            </div>
        </section>
    </div>

    <div class="sl-tabs" id="list">
        <a href="{{ $to(['list' => null]) }}#list" class="btn {{ $show === 'bills' ? 'btn-primary' : 'btn-light no-print' }}" @if($show === 'bills') aria-current="true" @endif>ক্রয় বিল ({{ Bn::num($bills['n']) }})</a>
        @if($canOrders)<a href="{{ $to(['list' => 'orders']) }}#list" class="btn {{ $show === 'orders' ? 'btn-primary' : 'btn-light no-print' }}" @if($show === 'orders') aria-current="true" @endif>অনলাইন অর্ডার ({{ Bn::num($now['sales']['orders']['n']) }})</a>@endif
    </div>
    <div class="sl-card">
        @if($rows->isEmpty())
            <p class="sl-empty">{{ $show === 'orders' ? 'এ মাসে কোনো অনলাইন অর্ডার নেই।' : 'এ মাসে কোনো ক্রয় বিল নেই।' }}</p>
        @elseif($show === 'orders')
            <table class="sl-table">
                <thead><tr><th>অর্ডার ও তারিখ</th><th>ক্রেতা</th><th>মাধ্যম</th><th>অবস্থা</th><th class="n">টাকা</th></tr></thead>
                <tbody>
                    @foreach($rows as $o)
                        <tr>
                            <td class="sl-who"><a href="{{ route('admin.ecommerce-orders.show', $o->id) }}">{{ $o->order_number }}</a><small>{{ Bn::date($o->created_at) }}</small></td>
                            <td class="sl-what">{{ $o->customer_name }}<small>{{ Bn::digits($o->customer_phone) }}</small></td>
                            <td data-label="মাধ্যম">{{ trim(preg_replace('/\s*\([^)]*\)/', '', $o->payment_method_label)) }}</td>
                            <td data-label="অবস্থা">{{ \App\Support\OrderPayment::STATUS_WORDS[$o->status] ?? $o->status }}</td>
                            <td class="n sl-due" data-label="টাকা">{{ Bn::tk($o->total_amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>মোট {{ Bn::num($now['sales']['orders']['n']) }}টি</th><td class="sl-blank"></td><td class="sl-blank"></td><td class="sl-blank"></td><td class="n sl-due" data-label="টাকা">{{ Bn::tk($now['sales']['orders']['total']) }}</td></tr></tfoot>
            </table>
        @else
            <table class="sl-table">
                <thead><tr><th>বিল ও তারিখ</th><th>সরবরাহকারী</th><th>ধরন</th><th class="n">টাকা</th><th class="n">পরিশোধ</th><th class="n">বাকি</th></tr></thead>
                <tbody>
                    @foreach($rows as $p)
                        <tr>
                            <td class="sl-who"><a href="{{ route('admin.purchases.show', $p->id) }}" data-sl-peek="{{ route('admin.purchases.show', ['purchase' => $p->id, 'peek' => 1]) }}">{{ $p->purchase_no }}</a><small>{{ Bn::date($p->purchase_date) }}@if($p->publisher_memo_no), মেমো {{ $p->publisher_memo_no }}@endif</small></td>
                            <td class="sl-what">{{ in_array(trim((string) $p->party_name), ['', '—'], true) ? 'নাম লেখা নেই' : $p->party_name }}</td>
                            <td data-label="ধরন">{{ SupplierLedger::TYPES[$p->purchase_category ?: 'books'] ?? 'অন্যান্য' }}<small>{{ Bn::num($p->items_count) }} পদ</small></td>
                            <td class="n" data-label="টাকা">{{ Bn::tk($p->grand_total) }}</td>
                            <td class="n" data-label="পরিশোধ">{{ Bn::tk($p->paid_amount) }}</td>
                            <td class="n sl-due" data-label="বাকি">{{ $p->due_amount > 0 ? Bn::tk($p->due_amount) : 'শোধ' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>মোট {{ Bn::num($bills['n']) }}টি</th><td class="sl-blank"></td><td class="sl-blank"></td><td class="n" data-label="টাকা">{{ Bn::tk($bills['total']) }}</td><td class="n" data-label="পরিশোধ">{{ Bn::tk($bills['paid']) }}</td><td class="n sl-due" data-label="বাকি">{{ Bn::tk($bills['due']) }}</td></tr></tfoot>
            </table>
        @endif
    </div>
    @if($rows->hasPages())<div class="sl-pages no-print">{{ $rows->fragment('list')->links() }}</div>@endif
</div>

@include('admin.purchases.partials.peek-dialog')
@include('admin.purchases.partials.branding-modal')
@endsection

@push('scripts')
    <script src="{{ asset('js/supplier-ledger.js') }}?v={{ @filemtime(public_path('js/supplier-ledger.js')) ?: 1 }}" defer></script>
@endpush

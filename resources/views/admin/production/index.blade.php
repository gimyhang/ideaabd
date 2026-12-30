@extends('layouts.admin')

@push('styles')
@include('admin.accounting._modern')
<link rel="stylesheet" href="{{ asset('css/production.css') }}?v={{ @filemtime(public_path('css/production.css')) ?: 1 }}">
<script src="{{ asset('js/production.js') }}?v={{ @filemtime(public_path('js/production.js')) ?: 1 }}" defer></script>
@endpush

@section('title', 'উৎপাদন')
@section('heading', 'উৎপাদন')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">উৎপাদন</li>
@endsection

@section('actions')
    @foreach ($stages as $key => $label)
        <button type="button" class="btn {{ $key === 'printed' ? 'btn-primary' : (str_ends_with($key, '_waste') ? 'btn-outline-danger' : 'btn-outline-primary') }} btn-sm" data-stage="{{ $key }}" data-bs-toggle="modal" data-bs-target="#stageModal">{{ $label }}</button>
    @endforeach
    <a href="{{ route('admin.inventory.index') }}" class="btn btn-light btn-sm">কোন পর্যায়ে</a>
@endsection

@section('content')
<div class="pd-livebar" id="pdLive" data-url="{{ route('admin.production.live') }}">
    <span class="pd-dot"></span> চালু · <span id="pdUpdated">এখন</span> · গুদাম <b id="pdStore">—</b> (ওয়্যারহাউস <b id="pdWh">—</b> · শোরুম <b id="pdSr">—</b>) · ভেতরে (প্রেস ও বাঁধাই) <b id="pdIn">—</b>
    <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" id="pdCsv">CSV</button>
</div>
<div class="pd-kpis">
    @foreach ([
        ['ছাপা', $totals['printed'], 'is-blue', 'printed'],
        ['বাঁধাই', $totals['bound'], 'is-violet', 'bound'],
        ['পাওয়া', $totals['received'], 'is-green', 'received'],
        ['প্রেসে', $totals['at_press'], $totals['at_press'] > 0 ? 'is-amber' : '', 'press'],
        ['বাঁধাইকারীর কাছে', $totals['at_binder'], $totals['at_binder'] > 0 ? 'is-amber' : '', 'binder'],
    ] as $k)
        <article class="card pd-kpi {{ $k[2] }}"><span>{{ $k[0] }}</span><strong data-kpi="{{ $k[3] }}">{{ \App\Support\Bn::text(number_format($k[1])) }}</strong></article>
    @endforeach
</div>

<section class="card pd-card p-0">
    <div class="pd-toolbar">
        <form method="GET" class="pd-filter">
            <input type="search" name="q" value="{{ $search }}" class="form-control" aria-label="খুঁজুন">
            <input type="date" name="date_from" value="{{ $from }}" class="form-control" aria-label="থেকে">
            <input type="date" name="date_to" value="{{ $to }}" class="form-control" aria-label="পর্যন্ত">
            <label class="iv-check"><input type="checkbox" name="open" value="1" @checked($openOnly) onchange="this.form.submit()"> খুলুন</label>
            <button class="btn btn-primary btn-sm">বাছাই</button>
            @if ($search || $from || $to || $openOnly)<a href="{{ route('admin.production.index') }}" class="btn btn-light btn-sm">মুছে দিন</a>@endif
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>বই</th>
                    <th class="text-end">ছাপা হয়েছে</th><th class="text-end">বাঁধাই হয়েছে</th><th class="text-end">পাওয়া গেছে</th>
                    <th class="text-end">প্রেস</th><th class="text-end">বাঁধাইকারী</th><th class="text-end">মজুদ</th><th class="text-end">গুদাম</th><th class="text-end">বিক্রয়কেন্দ্র</th><th></th>
                </tr>
            </thead>
            <tbody id="pdSummaryBody">
                @forelse ($summary->groupBy(fn ($r) => $r->book->category?->name ?: 'Uncategorized')->sortKeys() as $cat => $group)
                    <tr class="pd-cat"><td colspan="10"><strong>{{ $cat }}</strong> <span class="pd-sub">{{ \App\Support\Bn::text($group->count()) }} · স্টক {{ \App\Support\Bn::text(number_format($group->sum(fn ($r) => $r->book->stock_quantity))) }}</span></td></tr>
                    @foreach ($group as $row)
                    <tr data-book="{{ $row->book->id }}">
                        <td><div class="fw-semibold">{{ $row->book->title }}</div><div class="pd-sub">{{ $row->book->author_name }}@if ($row->book->isbn) · {{ $row->book->isbn }}@endif</div>
                            @php $lp = max(1, $row->life['printed']); @endphp
                            <div class="pd-bar" title="Printed {{ $row->life['printed'] }} · Bound {{ $row->life['bound'] }} · Received {{ $row->life['received'] }}"><i class="is-rec" style="width:{{ round($row->life['received'] / $lp * 100) }}%"></i><i class="is-bnd" style="width:{{ round(max(0, $row->life['bound'] - $row->life['received']) / $lp * 100) }}%"></i><i class="is-prt" style="width:{{ round(max(0, $row->life['printed'] - $row->life['bound']) / $lp * 100) }}%"></i></div></td>
                        <td class="text-end">{{ \App\Support\Bn::text(number_format($row->printed)) }}</td>
                        <td class="text-end">{{ \App\Support\Bn::text(number_format($row->bound)) }}</td>
                        <td class="text-end">{{ \App\Support\Bn::text(number_format($row->received)) }}</td>
                        <td class="text-end">@if ($row->at_press)<span class="pd-chip is-amber">{{ \App\Support\Bn::text(number_format($row->at_press)) }}</span>@else<span class="text-muted">0</span>@endif</td>
                        <td class="text-end">@if ($row->at_binder)<span class="pd-chip is-amber">{{ \App\Support\Bn::text(number_format($row->at_binder)) }}</span>@else<span class="text-muted">0</span>@endif</td>
                        <td class="text-end fw-bold">{{ \App\Support\Bn::text(number_format($row->book->stock_quantity)) }}</td>
                        <td class="text-end text-muted">…</td><td class="text-end text-muted">…</td>
                        <td class="text-end"><a href="{{ route('admin.production.index', ['book_id' => $row->book->id]) }}" class="btn btn-outline-secondary btn-sm">আগের কাজ</a></td>
                    </tr>
                    @endforeach
                @empty
                    <tr><td colspan="10" class="pd-empty">কিছু না</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="card pd-card p-0">
    <div class="pd-toolbar">
        <h3 class="pd-h">আগের কাজ</h3>
        <form method="GET" class="pd-filter">
            @foreach (['q', 'date_from', 'date_to'] as $keep)@if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif @endforeach
            @if (request('book_id'))<input type="hidden" name="book_id" value="{{ request('book_id') }}">@endif
            <select name="stage" class="form-select" aria-label="ধাপ" onchange="this.form.submit()">
                <option value="">সব</option>
                @foreach ($stages as $key => $label)<option value="{{ $key }}" @selected(request('stage') === $key)>{{ $label }}</option>@endforeach
            </select>
            @if (request('book_id'))<a href="{{ route('admin.production.index') }}" class="btn btn-light btn-sm">সব বই</a>@endif
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>তারিখ</th><th>বই</th><th>ধাপ</th><th class="text-end">সংখ্যা</th><th>লট</th><th>বিক্রেতা প্রতিষ্ঠান</th><th>কার মাধ্যমে</th><th></th></tr></thead>
            <tbody>
                @forelse ($events as $e)
                    <tr>
                        <td class="text-nowrap">{{ \App\Support\Bn::text($e->event_date->format('d M Y')) }}</td>
                        <td class="fw-semibold">{{ $e->book?->title ?? '—' }}@if ($e->notes)<div class="pd-sub">{{ $e->notes }}</div>@endif</td>
                        <td><span class="pd-chip is-{{ ['printed' => 'blue', 'bound' => 'violet', 'received' => 'green', 'press_waste' => 'red', 'binder_waste' => 'red'][$e->stage] ?? 'gray' }}">{{ $stages[$e->stage] ?? $e->stage }}</span></td>
                        <td class="text-end fw-bold">{{ \App\Support\Bn::text(number_format($e->quantity)) }}</td>
                        <td class="text-muted">{{ $e->batch_no ?: '—' }}</td>
                        <td class="text-muted">{{ $e->vendor ?: '—' }}</td>
                        <td class="text-muted">{{ $e->creator?->name ?? '—' }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('admin.production.destroy', $e->id) }}" onsubmit="return confirm('Remove this entry?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm">সরান</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="pd-empty">কিছু না</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($events->hasPages())<div class="card-footer">{{ $events->links() }}</div>@endif
</section>

<div class="modal fade" id="stageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.production.store') }}" class="modal-content" id="stageForm" data-books="{{ route('admin.production.books') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" id="stageTitle">ছাপা হয়েছে</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body">
                <input type="hidden" name="stage" id="stageInput" value="printed">
                <div class="row">
                    <div class="col-12 pd-pick">
                        <label class="form-label">বই</label>
                        <input type="search" class="form-control" id="bookSearch" autocomplete="off" aria-label="বই" placeholder="বই / লেখক / ISBN">
                        <input type="hidden" name="book_id" id="bookId">
                        <div class="pd-list" id="bookList" hidden></div>
                        <div class="pd-hint" id="bookHint" hidden></div>
                    </div>
                    <div class="col-6"><label class="form-label">সংখ্যা</label><input type="number" name="quantity" min="1" class="form-control" required></div>
                    <div class="col-6"><label class="form-label">তারিখ</label><input type="date" name="event_date" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}" class="form-control" required></div>
                    <div class="col-6"><label class="form-label">লট</label><input name="batch_no" class="form-control" maxlength="100"></div>
                    <div class="col-6"><label class="form-label" id="vendorLabel">প্রেস</label><input name="vendor" class="form-control" maxlength="255"></div>
                    <div class="col-12"><label class="form-label">নোট</label><input name="notes" class="form-control" maxlength="1000"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button class="btn btn-primary">সংরক্ষণ</button></div>
        </form>
    </div>
</div>
@endsection

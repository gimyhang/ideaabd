@extends('layouts.admin')

@php $tk = fn ($v) => '৳' . \App\Support\Bn::text(number_format((float) $v, abs((float) $v - round((float) $v)) > 0.004 ? 2 : 0)); @endphp

@section('title', $c->party_name . ' — কনসাইনমেন্ট')
@section('heading', $c->party_name)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.consignments.index') }}">কনসাইনমেন্ট</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $c->consignment_no }}</li>
@endsection

@section('actions')
    <div class="d-flex gap-2">
        @if($s['left'] > 0)
            <button type="button" class="btn btn-dark btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#cgSold">বিক্রির হিসাব</button>
            <button type="button" class="btn btn-light border btn-sm px-3" data-bs-toggle="modal" data-bs-target="#cgReturned">ফেরত</button>
        @endif
        <form method="POST" action="{{ route('admin.consignments.toggle', $c) }}">
            @csrf
            <button class="btn btn-light border btn-sm px-3">{{ $c->status === 'open' ? 'বন্ধ করুন' : 'আবার খুলুন' }}</button>
        </form>
    </div>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2">
    @if(session('success')) <div class="alert alert-success py-2">{{ session('success') }}</div> @endif
    @if($errors->any()) <div class="alert alert-danger py-2">{{ $errors->first() }}</div> @endif

    <section class="cg-card cg-summary">
        <div><div class="lbl">দোকানে আছে</div><div class="val">{{ \App\Support\Bn::text(number_format($s['left'])) }} কপি</div><div class="cg-sub">{{ $tk($s['left_value']) }} মুদ্রিত মূল্যে</div></div>
        <div><div class="lbl">বিক্রি হয়েছে</div><div class="val">{{ \App\Support\Bn::text(number_format($s['sold'])) }}</div><div class="cg-sub">বিল {{ $tk($s['sold_net']) }}</div></div>
        <div><div class="lbl">ফেরত</div><div class="val">{{ \App\Support\Bn::text(number_format($s['returned'])) }}</div></div>
        <div class="ms-md-auto text-md-end">
            <div class="lbl">{{ $c->consignment_no }} · {{ \App\Support\Bn::text($c->sent_date->format('d M Y')) }}</div>
            <div class="cg-sub">{{ collect([$c->party_phone, $c->party_address])->filter()->implode(' · ') }}</div>
            <div class="cg-sub">কমিশন {{ \App\Support\Bn::text(rtrim(rtrim(number_format($c->commission_percent, 2), '0'), '.')) }}% · <span class="cg-pill {{ $c->status }}">{{ $c->status === 'open' ? 'চলমান' : 'শেষ' }}</span></div>
        </div>
    </section>

    <div class="cg-card overflow-hidden mb-3">
        <table class="table cg-table">
            <thead><tr><th>বই</th><th class="text-end">মূল্য</th><th class="text-end">পাঠানো</th><th class="text-end">বিক্রি</th><th class="text-end">ফেরত</th><th class="text-end">দোকানে</th></tr></thead>
            <tbody>
                @foreach($c->items as $i)
                    <tr>
                        <td><div class="fw-semibold">{{ $i->title }}</div></td>
                        <td class="cg-num">{{ $tk($i->unit_price) }}</td>
                        <td class="cg-num">{{ $i->qty_sent }}</td>
                        <td class="cg-num">{{ \App\Support\Bn::text($i->qty_sold) }}</td>
                        <td class="cg-num">{{ $i->qty_returned }}</td>
                        <td class="cg-num fw-bold">{{ $i->left() ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h3 class="cg-section-title mb-2">ইতিহাস</h3>
    <div class="cg-card overflow-hidden">
        <table class="table cg-table">
            <tbody>
                @foreach($c->events as $e)
                    <tr>
                        <td style="width: 120px;" class="cg-sub">{{ \App\Support\Bn::text($e->event_date->format('d M Y')) }}</td>
                        <td>
                            <span class="fw-semibold">{{ $e->label() }}</span>
                            <span class="cg-sub">· {{ \App\Support\Bn::text(collect($e->lines)->sum('qty')) }} কপি{{ $e->note ? ' · ' . $e->note : '' }}</span>
                        </td>
                        <td class="cg-num">{{ $tk($e->amount) }}</td>
                        <td class="text-end" style="width: 160px;">
                            @if($e->invoice)
                                <a href="{{ route('admin.accounting.invoices.show', $e->invoice) }}" class="small">বিল #{{ $e->invoice->invoice_no }}</a>
                                <div class="cg-sub">{{ \App\Support\Bn::text($e->invoice->due_amount > 0 ? 'বাকি ' . $tk($e->invoice->due_amount) : 'পরিশোধিত') }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@foreach(['sold' => 'বিক্রির হিসাব', 'returned' => 'অবিক্রিত বই ফেরত'] as $kind => $title)
    <div class="modal fade" id="cg{{ ucfirst($kind) }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content" method="POST" action="{{ route('admin.consignments.' . $kind, $c) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">{{ $title }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
                </div>
                <div class="modal-body">
                    <table class="table cg-table">
                        <thead><tr><th>বই</th><th class="text-end">দোকানে</th><th class="text-end">{{ $kind === 'sold' ? 'বিক্রি' : 'ফেরত' }}</th></tr></thead>
                        <tbody>
                            @foreach($c->items as $i)
                                @continue($i->left() === 0)
                                <tr>
                                    <td>{{ $i->title }} @if($kind === 'sold')<div class="cg-sub">প্রতি কপি {{ $tk($c->netPrice($i->unit_price)) }} (কমিশন বাদে)</div>@endif</td>
                                    <td class="cg-num">{{ $i->left() }}</td>
                                    <td class="text-end">
                                        <input type="number" name="qty[{{ $i->id }}]" class="form-control form-control-sm cg-qty ms-auto" min="0" max="{{ $i->left() }}" placeholder="0">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="row g-2">
                        <div class="col-md-4"><label class="form-label small text-muted mb-1">তারিখ</label><input type="date" name="date" class="form-control" value="{{ now()->toDateString() }}" required></div>
                        @if($kind === 'sold')
                            <div class="col-md-4"><label class="form-label small text-muted mb-1">এখন টাকা পেলাম (ঐচ্ছিক)</label><input type="number" name="paid" class="form-control text-end" min="0" step="0.01" placeholder="0"></div>
                            <div class="col-md-4"><label class="form-label small text-muted mb-1">মাধ্যম</label>
                                <select name="method" class="form-select">
                                    @foreach(\App\Models\IdeaInvoicePayment::paymentMethods() as $code => $lbl)
                                        <option value="{{ $code }}">{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-12"><input name="note" class="form-control" placeholder="নোট (ঐচ্ছিক)"></div>
                    </div>
                    @if($kind === 'sold')
                        <p class="cg-sub mt-2 mb-0">বিক্রির বিল তৈরি হবে; বাকি টাকা কাস্টমার লেজারে দেখাবে।</p>
                    @else
                        <p class="cg-sub mt-2 mb-0">ফেরত বই স্টকে যোগ হবে।</p>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">বাতিল</button>
                    <button class="btn btn-dark px-4">{{ $kind === 'sold' ? 'বিল তৈরি করুন' : 'স্টকে ফেরত নিন' }}</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
@endsection

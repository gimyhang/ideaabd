@extends('layouts.admin')
@use('App\Support\Bn')

@push('styles')
@include('inventory::admin._nav')
@endpush

@section('title', 'চালান ' . $transfer->challan_no)
@section('heading', 'চালান ' . $transfer->challan_no)
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.inventory.transfers') }}">ট্রান্সফার</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $transfer->challan_no }}</li>
@endsection

@php
    $received = $transfer->isReceived();
    $sent = (int) $transfer->items->sum('quantity_sent');
    $got = (int) $transfer->items->sum(fn ($it) => $it->quantity_received ?? $it->quantity_sent);
    $value = (float) $transfer->items->sum(fn ($it) => (float) $it->unit_cost * $it->quantity_sent);
@endphp

@section('actions')
    @if ($transfer->isOpen())
        <form method="POST" action="{{ route('admin.inventory.transfers.receive', $transfer->id) }}">
            @csrf
            <button class="btn btn-success btn-sm"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>গ্রহণ করুন</button>
        </form>
        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#cancelModal">বাতিল</button>
    @endif
    <button type="button" class="btn btn-light btn-sm" onclick="window.print()"><i class="fa-solid fa-print me-1" aria-hidden="true"></i>প্রিন্ট</button>
@endsection

@section('content')
@include('inventory::admin._tabs')

<article class="card iv-card iv-challan">
    <header class="iv-challan-head">
        <div class="iv-route is-big">
            <span><small>যেখান থেকে</small>{{ $transfer->fromLocation?->name ?? '—' }}</span>
            <i class="fa-solid fa-arrow-right-long" aria-hidden="true"></i>
            <span><small>যেখানে</small>{{ $transfer->toLocation?->name ?? '—' }}</span>
        </div>
        <span class="iv-pill is-{{ $transfer->statusTone() }}">{{ $transfer->statusLabel() }}</span>
    </header>

    <ol class="iv-timeline">
        <li class="is-done">
            <b>চালান তৈরি</b>
            <span>{{ Bn::date($transfer->created_at, true) }}{{ $transfer->creator ? ' · ' . $transfer->creator->name : '' }}</span>
        </li>
        @if ($transfer->isCancelled())
            <li class="is-bad"><b>বাতিল</b></li>
        @else
            <li class="{{ $received ? 'is-done' : 'is-wait' }}">
                <b>{{ $received ? 'গ্রহণ হয়েছে' : 'গ্রহণের অপেক্ষায়' }}</b>
                <span>
                    @if ($received)
                        {{ Bn::date($transfer->received_date, true) }}{{ $transfer->receiver ? ' · ' . $transfer->receiver->name : '' }}
                    @else
                        বই পৌঁছালে গ্রহণ করুন
                    @endif
                </span>
            </li>
        @endif
    </ol>

    @if ($transfer->notes)
        <p class="iv-challan-note"><i class="fa-regular fa-note-sticky" aria-hidden="true"></i>{{ $transfer->notes }}</p>
    @endif

    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr><th>#</th><th>বই</th><th class="text-end">পাঠানো</th><th class="text-end">গ্রহণ</th></tr>
            </thead>
            <tbody>
                @foreach ($transfer->items as $it)
                    @php $in = $it->quantity_received ?? $it->quantity_sent; @endphp
                    <tr>
                        <td class="text-muted">{{ Bn::num($loop->iteration) }}</td>
                        <td class="fw-semibold">{{ $it->book?->title ?? '—' }}</td>
                        <td class="text-end">{{ Bn::num($it->quantity_sent) }}</td>
                        <td class="text-end {{ $received && $in < $it->quantity_sent ? 'text-danger fw-bold' : '' }}">{{ $received ? Bn::num($in) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th></th>
                    <th>মোট {{ Bn::num($transfer->items->count()) }} টি বই @if ($value > 0)<span class="text-muted fw-normal">· মূল্য ৳{{ Bn::num(round($value)) }}</span>@endif</th>
                    <th class="text-end">{{ Bn::num($sent) }}</th>
                    <th class="text-end">{{ $received ? Bn::num($got) : '—' }}</th>
                </tr>
            </tfoot>
        </table>
    </div>

    <footer class="iv-sign d-none d-print-flex">
        <span>পাঠিয়েছেন</span>
        <span>গ্রহণ করেছেন</span>
    </footer>
</article>

@if ($transfer->isOpen())
<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.inventory.transfers.cancel', $transfer->id) }}" class="modal-content iv-modal">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="cancelTitle">চালান বাতিল</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                
                <label class="form-label" for="cancelReason">কারণ <span class="text-muted fw-normal">(ঐচ্ছিক)</span></label>
                <input id="cancelReason" name="reason" class="form-control" maxlength="500">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ফিরে যান</button>
                <button class="btn btn-danger">বাতিল করুন</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

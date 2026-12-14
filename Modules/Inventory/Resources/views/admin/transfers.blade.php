@extends('layouts.admin')
@use('App\Support\Bn')
@use('Modules\Inventory\Models\StockTransfer')

@push('styles')
@include('inventory::admin._nav')
@endpush

@section('title', 'ট্রান্সফার')
@section('heading', 'ট্রান্সফার')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.inventory.index') }}">ইনভেন্টরি</a></li>
    <li class="breadcrumb-item active" aria-current="page">ট্রান্সফার</li>
@endsection

@section('actions')
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#transferModal">
        <i class="fa-solid fa-truck-arrow-right me-1" aria-hidden="true"></i>নতুন ট্রান্সফার
    </button>
@endsection

@php
    $filtered = request()->hasAny(['challan_no', 'from_location_id', 'to_location_id', 'date_from', 'date_to']);
    $statusUrl = fn ($st) => route('admin.inventory.transfers', array_filter(array_merge(request()->except(['status', 'page', 'to', 'from']), ['status' => $st])));
    $unitsLabel = fn ($l) => $l->name . ' · ' . Bn::num((int) $l->units) . ' কপি';
@endphp

@section('content')
@include('inventory::admin._tabs')
@include('inventory::admin._flow')

<div class="card iv-card">
    <div class="iv-card-head">
        <nav class="iv-seg" aria-label="অবস্থা">
            <a href="{{ $statusUrl(null) }}" class="{{ request('status') ? '' : 'is-active' }}">সব <b>{{ Bn::num($counts->sum()) }}</b></a>
            @foreach (StockTransfer::STATUSES as $st => [$label, $tone])
                @continue($st === 'in_transit' && empty($counts[$st]))
                <a href="{{ $statusUrl($st) }}" class="{{ request('status') === $st ? 'is-active' : '' }}">{{ $label }} <b class="tone-{{ $tone }}">{{ Bn::num($counts[$st] ?? 0) }}</b></a>
            @endforeach
        </nav>
        <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#trFilter" aria-expanded="{{ $filtered ? 'true' : 'false' }}" aria-controls="trFilter">
            <i class="fa-solid fa-filter me-1" aria-hidden="true"></i>খুঁজুন
        </button>
    </div>
    <form method="GET" id="trFilter" class="iv-filter collapse {{ $filtered ? 'show' : '' }}">
        @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <input type="search" name="challan_no" value="{{ request('challan_no') }}" class="form-control" placeholder="চালান নম্বর" aria-label="চালান নম্বর">
        <select name="from_location_id" class="form-select" aria-label="যেখান থেকে"><option value="">যেখান থেকে: সব</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('from_location_id') == $l->id)>{{ $l->name }}</option>@endforeach</select>
        <select name="to_location_id" class="form-select" aria-label="যেখানে"><option value="">যেখানে: সব</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('to_location_id') == $l->id)>{{ $l->name }}</option>@endforeach</select>
        <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control" aria-label="শুরুর তারিখ">
        <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control" aria-label="শেষ তারিখ">
        <button class="btn btn-primary btn-sm">দেখান</button>
        @if ($filtered)<a href="{{ route('admin.inventory.transfers') }}" class="btn btn-light btn-sm">মুছুন</a>@endif
    </form>

    <ul class="iv-trlist">
        @forelse ($transfers as $t)
            <li class="iv-tr is-{{ $t->statusTone() }}">
                <a href="{{ route('admin.inventory.transfers.show', $t->id) }}" class="iv-tr-main">
                    <span class="iv-route">
                        <span>{{ $t->fromLocation?->name ?? '—' }}</span>
                        <i class="fa-solid fa-arrow-right-long" aria-label="থেকে"></i>
                        <span>{{ $t->toLocation?->name ?? '—' }}</span>
                    </span>
                    <span class="iv-tr-meta">
                        {{ $t->challan_no }} · {{ Bn::date($t->transfer_date) }}
                        · {{ Bn::num($t->items->count()) }} টি বই, {{ Bn::num($t->items->sum('quantity_sent')) }} কপি
                    </span>
                </a>
                <span class="iv-pill is-{{ $t->statusTone() }}">{{ $t->statusLabel() }}</span>
                @if ($t->isOpen())
                    <form method="POST" action="{{ route('admin.inventory.transfers.receive', $t->id) }}" class="iv-tr-act">
                        @csrf
                        <button class="btn btn-sm btn-success" title="বই পৌঁছেছে: স্টক বদলান"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>গ্রহণ</button>
                    </form>
                @endif
            </li>
        @empty
            <li class="iv-empty">
                <i class="fa-solid fa-truck-ramp-box" aria-hidden="true"></i>
                <p>{{ $filtered || request('status') ? 'এই খোঁজে কোনো চালান নেই।' : 'এখনো কোনো ট্রান্সফার হয়নি।' }}</p>
            </li>
        @endforelse
    </ul>
    @if ($transfers->hasPages())<div class="card-footer">{{ $transfers->links() }}</div>@endif
</div>

<div class="modal fade" id="transferModal" tabindex="-1" aria-labelledby="transferTitle" aria-hidden="true" @if ($openForm) data-iv-autoshow @endif>
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.inventory.transfers.store') }}" class="modal-content iv-modal" id="trForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="transferTitle">বই পাঠান</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                @if ($locations->count() < 2)
                    <div class="iv-empty">
                        <i class="fa-solid fa-store" aria-hidden="true"></i>
                        <p>পাঠানোর জন্য অন্তত দুটি লোকেশন লাগে। আগে <a href="{{ route('admin.inventory.locations') }}">একটা স্টল বানান</a>।</p>
                    </div>
                @else
                    <div class="iv-routebox">
                        <div>
                            <label class="form-label" for="trFrom">যেখান থেকে</label>
                            <select name="from_location_id" id="trFrom" class="form-select" required>
                                @foreach ($locations as $l)<option value="{{ $l->id }}" @selected((int) old('from_location_id', $from?->id) === $l->id)>{{ $unitsLabel($l) }}</option>@endforeach
                            </select>
                        </div>
                        <button type="button" class="iv-swap" id="trSwap" aria-label="উল্টে দিন"><i class="fa-solid fa-right-left" aria-hidden="true"></i></button>
                        <div>
                            <label class="form-label" for="trTo">যেখানে</label>
                            <select name="to_location_id" id="trTo" class="form-select" required>
                                @foreach ($locations as $l)<option value="{{ $l->id }}" @selected((int) old('to_location_id', $to?->id) === $l->id)>{{ $unitsLabel($l) }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <p class="iv-same" id="trSame" hidden><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>যেখান থেকে আর যেখানে একই লোকেশন হতে পারে না।</p>

                    <div class="iv-rows-head"><span>বই</span><span>পাঠাবেন</span></div>
                    <div class="iv-rows" id="trRows" data-template="trRow"></div>
                    <button type="button" class="btn btn-outline-primary btn-sm" data-iv-add="trRows"><i class="fa-solid fa-plus me-1" aria-hidden="true"></i>আরেকটি বই</button>

                    <div class="iv-trfoot">
                        <span id="trTotal" aria-live="polite">কোনো বই বাছা হয়নি</span>
                        <label class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="receive_now" value="1" @checked(session()->hasOldInput() ? old('receive_now') : true)>
                            <span class="form-check-label">এখনই গ্রহণ করুন</span>
                        </label>
                    </div>
                    <div class="mt-3">
                        <label class="form-label" for="trNotes">নোট <span class="text-muted fw-normal">(ঐচ্ছিক)</span></label>
                        <input id="trNotes" name="notes" class="form-control" maxlength="1000" value="{{ old('notes') }}">
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button>
                @if ($locations->count() >= 2)<button class="btn btn-primary" id="trSubmit">চালান তৈরি করুন</button>@endif
            </div>
        </form>
    </div>
</div>

<template id="trRow">
    <div class="iv-row">
        <div class="iv-row-book">@include('inventory::admin._picker', ['name' => 'items[__i__][book_id]', 'locationSelector' => '#trFrom', 'stocked' => true, 'placeholder' => 'বইয়ের নাম বা ISBN লিখুন'])</div>
        <div class="iv-row-qty">
            <input type="number" name="items[__i__][quantity]" min="1" class="form-control" aria-label="কপি" inputmode="numeric" required>
            <small class="iv-avail" hidden></small>
        </div>
        <button type="button" class="iv-row-rm" data-iv-remove aria-label="এই লাইন বাদ দিন"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
</template>
@endsection

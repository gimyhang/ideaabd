@extends('layouts.admin')
@use('App\Support\Bn')

@push('styles')
@include('inventory::admin._nav')
@endpush

@section('title', 'লোকেশন')
@section('heading', 'লোকেশন')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.inventory.index') }}">ইনভেন্টরি</a></li>
    <li class="breadcrumb-item active" aria-current="page">লোকেশন</li>
@endsection

@php
    $locFields = ['id', 'name', 'code', 'type', 'is_central', 'is_active', 'contact_person', 'phone', 'email', 'address'];
    $blank = fn (string $type, string $name = '') => json_encode(['id' => null, 'type' => $type, 'name' => $name, 'is_active' => true]);
@endphp

@section('actions')
    <button type="button" class="btn btn-primary btn-sm" data-iv-location="{{ $blank('showroom', 'বইমেলা স্টল') }}" data-bs-toggle="modal" data-bs-target="#locationModal">
        <i class="fa-solid fa-store me-1" aria-hidden="true"></i>নতুন স্টল
    </button>
    <button type="button" class="btn btn-outline-secondary btn-sm" data-iv-location="{{ $blank('warehouse') }}" data-bs-toggle="modal" data-bs-target="#locationModal">
        <i class="fa-solid fa-warehouse me-1" aria-hidden="true"></i>নতুন গুদাম
    </button>
@endsection

@section('content')
@include('inventory::admin._tabs')
@include('inventory::admin._flow')

<div class="iv-locs">
    @forelse ($locations as $loc)
        @php
            $units = (int) $loc->units;
            $share = $loc->is_active ? min(100, round($units / $totalUnits * 100)) : 0;
        @endphp
        <article class="iv-loc {{ $loc->is_active ? '' : 'is-off' }} {{ $loc->is_central ? 'is-central' : '' }} {{ $loc->isShowroom() ? 'is-stall' : '' }}">
            <header class="iv-loc-head">
                <span class="iv-loc-icon" aria-hidden="true"><i class="fa-solid {{ $loc->kindIcon() }}"></i></span>
                <div class="iv-loc-name">
                    <h2>{{ $loc->name }}</h2>
                    <span>{{ $loc->kindLabel() }} · {{ $loc->code }}</span>
                </div>
                @unless ($loc->is_active)<span class="iv-pill is-mute">বন্ধ</span>@endunless
            </header>

            <div class="iv-loc-units">
                <strong>{{ Bn::num($units) }}</strong> <span>কপি</span>
                <small>{{ Bn::num($loc->titles) }} টি বই</small>
            </div>
            <div class="iv-bar" role="img" aria-label="মোট স্টকের {{ Bn::num($share) }}% এখানে"><span style="width: {{ $share }}%"></span></div>
            <p class="iv-loc-note">
                মোট স্টকের {{ Bn::num($share) }}%
                @if ($loc->waiting)
                    · <a href="{{ route('admin.inventory.transfers', ['to_location_id' => $loc->id, 'status' => 'pending']) }}" class="iv-wait">{{ Bn::num($loc->waiting) }}টি চালান গ্রহণের অপেক্ষায়</a>
                @endif
            </p>

            @if ($loc->contact_person || $loc->phone || $loc->address)
                <p class="iv-loc-contact">
                    @if ($loc->contact_person)<span><i class="fa-regular fa-user" aria-hidden="true"></i>{{ $loc->contact_person }}</span>@endif
                    @if ($loc->phone)<a href="tel:{{ $loc->phone }}"><i class="fa-solid fa-phone" aria-hidden="true"></i>{{ $loc->phone }}</a>@endif
                    @if ($loc->address)<span><i class="fa-solid fa-location-dot" aria-hidden="true"></i>{{ $loc->address }}</span>@endif
                </p>
            @endif

            <footer class="iv-loc-actions">
                @if ($loc->is_active)
                    @if ($loc->is_central)
                        <a href="{{ route('admin.inventory.transfers', ['from' => $loc->id]) }}" class="btn btn-sm btn-primary"><i class="fa-solid fa-truck-arrow-right me-1" aria-hidden="true"></i>বই পাঠান</a>
                    @else
                        <a href="{{ route('admin.inventory.transfers', ['to' => $loc->id]) }}" class="btn btn-sm btn-primary"><i class="fa-solid fa-truck-arrow-right me-1" aria-hidden="true"></i>এখানে বই পাঠান</a>
                        @if ($units > 0)
                            <a href="{{ route('admin.inventory.transfers', ['from' => $loc->id]) }}" class="btn btn-sm btn-outline-secondary">ফেরত পাঠান</a>
                        @endif
                    @endif
                @endif
                <button type="button" class="btn btn-sm btn-light ms-auto" data-iv-location="{{ json_encode($loc->only($locFields)) }}" data-bs-toggle="modal" data-bs-target="#locationModal" aria-label="{{ $loc->name }} সম্পাদনা">
                    <i class="fa-solid fa-pen" aria-hidden="true"></i>
                </button>
            </footer>
        </article>
    @empty
        <div class="iv-empty">
            <i class="fa-solid fa-warehouse" aria-hidden="true"></i>
            <p>এখনো কোনো লোকেশন নেই। প্রথমে মূল গুদাম বানান।</p>
        </div>
    @endforelse
</div>

<div class="modal fade" id="locationModal" tabindex="-1" aria-labelledby="locationTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content iv-modal" id="locationForm"
              data-store="{{ route('admin.inventory.locations.store') }}"
              data-update="{{ url('admin/inventory/locations') }}"
              data-codes='@json($codes)'>
            @csrf
            <input type="hidden" name="_method" value="POST" id="locationMethod">
            <div class="modal-header">
                <h5 class="modal-title" id="locationTitle">নতুন লোকেশন</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button>
            </div>
            <div class="modal-body">
                <fieldset class="iv-kind">
                    <legend class="form-label">ধরন</legend>
                    <label class="iv-kind-opt">
                        <input type="radio" name="type" value="showroom">
                        <span><i class="fa-solid fa-store" aria-hidden="true"></i><b>স্টল / শোরুম</b></span>
                    </label>
                    <label class="iv-kind-opt">
                        <input type="radio" name="type" value="warehouse">
                        <span><i class="fa-solid fa-warehouse" aria-hidden="true"></i><b>গুদাম</b></span>
                    </label>
                </fieldset>

                <div class="row g-3">
                    <div class="col-8">
                        <label class="form-label" for="locName">নাম</label>
                        <input id="locName" name="name" class="form-control" maxlength="255" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label" for="locCode">কোড</label>
                        <input id="locCode" name="code" class="form-control" maxlength="50" placeholder="নিজে থেকে">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="locContact">দায়িত্বে</label>
                        <input id="locContact" name="contact_person" class="form-control" maxlength="255">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="locPhone">ফোন</label>
                        <input id="locPhone" name="phone" class="form-control" maxlength="30" inputmode="tel">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="locAddress">ঠিকানা</label>
                        <input id="locAddress" name="address" class="form-control" maxlength="500">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="locEmail">ইমেইল <span class="text-muted fw-normal">(ঐচ্ছিক)</span></label>
                        <input id="locEmail" type="email" name="email" class="form-control" maxlength="255">
                    </div>
                </div>

                <div class="iv-switches">
                    <label class="form-check form-switch" data-central-only>
                        <input class="form-check-input" type="checkbox" role="switch" name="is_central" value="1">
                        <span class="form-check-label">মূল গুদাম</span>
                    </label>
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" checked>
                        <span class="form-check-label">চালু</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button>
                <button class="btn btn-primary">সংরক্ষণ</button>
            </div>
        </form>
    </div>
</div>
@endsection

@extends('layouts.admin')
@section('title', 'কুপন')
@section('heading', 'কুপন')
@section('breadcrumb')<li class="breadcrumb-item active" aria-current="page">কুপন</li>@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">
@endpush
@section('content')
@php $c = $edit; $v = fn (string $k, $d = '') => old($k, $c?->{$k} ?? $d); @endphp
<div class="pf-wrap">
    <section class="adm-card p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table align-middle mb-0 pr-table">
                <thead><tr><th class="ps-3">কোড</th><th>ছাড়</th><th>কোথায় চলবে</th><th>মেয়াদ</th><th class="text-end">ব্যবহার</th><th class="text-center">অবস্থা</th><th class="text-end pe-3">কাজ</th></tr></thead>
                <tbody>
                    @forelse($coupons as $k)
                        @php $u = $used[$k->code] ?? null; $over = $k->ends_at?->isPast(); @endphp
                        <tr>
                            <td class="ps-3"><b class="font-monospace">{{ $k->code }}</b><div class="pr-t-sub">{{ $k->note }}</div></td>
                            <td>{{ $k->type === 'fixed' ? '৳' . \App\Support\Bn::num($k->value) : \App\Support\Bn::num($k->value) . '%' }}@if($k->max_discount)<div class="pr-t-sub">সর্বোচ্চ ৳@bn($k->max_discount)</div>@endif</td>
                            <td>{{ \App\Models\Coupon::APPLIES[$k->applies_to] ?? $k->applies_to }}
                                <div class="pr-t-sub">@if($k->item_ids)আইডি {{ implode(', ', $k->item_ids) }} · @endif @if($k->min_order > 0)অন্তত ৳@bn($k->min_order)@endif @if($k->customer_phone)· {{ $k->customer_phone }}@endif</div></td>
                            <td class="text-nowrap">@if($k->ends_at)@bnDate($k->ends_at) পর্যন্ত@elseসীমা নেই@endif</td>
                            <td class="text-end">@bn($u->n ?? 0)@if($k->usage_limit) / @bn($k->usage_limit)@endif<div class="pr-t-sub">৳@bn($u->off ?? 0) ছাড়</div></td>
                            <td class="text-center"><span class="pr-pill pr-pill--{{ $over ? 'danger' : ($k->is_active ? 'success' : 'muted') }}">{{ $over ? 'মেয়াদ শেষ' : ($k->is_active ? 'চালু' : 'বন্ধ') }}</span></td>
                            <td class="text-end pe-3 text-nowrap">
                                <a class="btn btn-primary pr-act" href="{{ route('admin.coupons.index', ['edit' => $k->id]) }}">বদলান</a>
                                <form class="d-inline" method="POST" action="{{ route('admin.coupons.destroy', $k) }}" data-confirm="{{ $k->code }} কুপনটি মুছবেন?">@csrf @method('DELETE')<button class="btn btn-outline-danger pr-act">মুছুন</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-5">এখনো কোনো কুপন নেই। পাশের ঘরগুলো পূরণ করে প্রথমটি বানান।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($coupons->hasPages())<div class="p-3">{{ $coupons->links() }}</div>@endif
    </section>

    <form class="pf-card pf-side" method="POST" action="{{ $c ? route('admin.coupons.update', $c) : route('admin.coupons.store') }}">
        @csrf @if($c) @method('PUT') @endif
        <h2>{{ $c ? 'কুপন বদলান' : 'নতুন কুপন' }}</h2>
        <div class="pf-grid pf-grid--2">
            <div class="pf-field"><label for="cCode">কোড *</label><input id="cCode" name="code" class="form-control text-uppercase" value="{{ $v('code') }}" maxlength="50" placeholder="EID25" required></div>
            <div class="pf-field"><label for="cType">ছাড়ের ধরন</label><select id="cType" name="type" class="form-select"><option value="percent">শতকরা (%)</option><option value="fixed" @selected($v('type') === 'fixed')>টাকা (৳)</option></select></div>
            <div class="pf-field"><label for="cVal">কত *</label><input id="cVal" type="number" step="any" min="0" name="value" class="form-control" value="{{ $v('value') }}" required></div>
            <div class="pf-field"><label for="cMax">সর্বোচ্চ ছাড় (৳)</label><input id="cMax" type="number" step="any" min="0" name="max_discount" class="form-control" value="{{ $v('max_discount') }}"></div>
            <div class="pf-field"><label for="cMin">অন্তত কত টাকার অর্ডার</label><input id="cMin" type="number" step="any" min="0" name="min_order" class="form-control" value="{{ $v('min_order') }}"></div>
            <div class="pf-field"><label for="cApp">কোথায় চলবে</label><select id="cApp" name="applies_to" class="form-select">@foreach(\App\Models\Coupon::APPLIES as $k => $l)<option value="{{ $k }}" @selected($v('applies_to') === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="pf-field"><label for="cFrom">শুরু</label><input id="cFrom" type="date" name="starts_at" class="form-control" value="{{ old('starts_at', $c?->starts_at?->toDateString()) }}"></div>
            <div class="pf-field"><label for="cTo">শেষ</label><input id="cTo" type="date" name="ends_at" class="form-control" value="{{ old('ends_at', $c?->ends_at?->toDateString()) }}"></div>
            <div class="pf-field"><label for="cLim">মোট কতবার</label><input id="cLim" type="number" min="1" name="usage_limit" class="form-control" value="{{ $v('usage_limit') }}"></div>
            <div class="pf-field"><label for="cPer">একজন কতবার</label><input id="cPer" type="number" min="1" name="per_customer" class="form-control" value="{{ $v('per_customer') }}"></div>
        </div>
        <div class="pf-field mt-3"><label for="cIds">শুধু এই পণ্যগুলোতে <small>(আইডি, কমা দিয়ে; খালি = সবগুলো)</small></label><input id="cIds" name="item_ids" class="form-control" value="{{ old('item_ids', implode(', ', $c?->item_ids ?? [])) }}"></div>
        <div class="pf-field mt-3"><label for="cPh">শুধু একজন গ্রাহকের জন্য <small>(তার ফোন নম্বর)</small></label><input id="cPh" name="customer_phone" class="form-control" value="{{ $v('customer_phone') }}" inputmode="tel"></div>
        <div class="pf-field mt-3"><label for="cNote">নিজের জন্য নোট</label><input id="cNote" name="note" maxlength="200" class="form-control" value="{{ $v('note') }}"></div>
        <div class="form-check form-switch my-3"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="cOn" @checked(old('_token') ? old('is_active') : ($c->is_active ?? true))><label class="form-check-label fw-semibold" for="cOn">চালু</label></div>
        <div class="pf-savebar">@if($c)<a class="btn btn-outline-secondary" href="{{ route('admin.coupons.index') }}">বাতিল</a>@endif<button class="btn btn-primary">{{ $c ? 'হালনাগাদ করুন' : 'কুপন বানান' }}</button></div>
    </form>
</div>
@endsection

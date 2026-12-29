@extends('layouts.app')

@section('title', 'গ্রাহক')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1280px;">
    @include('seller.partials.header')

    <form method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-3">
        @if($sellerId && $isAdmin)<input type="hidden" name="seller_id" value="{{ $sellerId }}">@endif
        <input type="search" name="search" class="form-control" style="max-width: 320px" value="{{ $search }}" placeholder="নাম, প্রতিষ্ঠান বা ফোন" aria-label="ক্রেতা খুঁজুন">
        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="due" value="1" @checked(request()->boolean('due')) onchange="this.form.submit()"> <span class="form-check-label">শুধু বাকি আছে</span></label>
        <button class="s3d-btn s3d-btn--blue s3d-btn--sm">খুঁজুন</button>
    </form>

    <section class="s3d-card" style="--c:#0891b2">
        <h2 class="h6 fw-bold">ক্রেতা ({{ number_format($rows->total()) }})</h2>
        @forelse($rows as $row)
            @php $query = array_filter(['seller_id' => $isAdmin ? $sellerId : null]) + ($row->phone !== '' ? ['phone' => $row->phone] : ['name' => $row->name]); @endphp
            <div class="sb-line">
                <a href="{{ route('subadmin.customers', $query) }}" class="text-decoration-none flex-grow-1 min-w-0">
                    <b class="d-block text-truncate">{{ $row->name ?: 'নগদ ক্রেতা' }}</b>
                    <small class="text-muted">{{ $row->org ? $row->org . ' · ' : '' }}{{ $row->phone ?: 'ফোন নেই' }} · {{ \App\Support\Bn::num($row->bills) }}টি বিল · শেষ {{ \App\Support\Bn::date($row->last_day) }}</small>
                </a>
                <span class="text-end"><b>৳{{ number_format($row->total) }}</b>@if($row->due > 0)<small class="d-block text-danger fw-semibold">বাকি ৳{{ number_format($row->due) }}</small>@endif</span>
            </div>
        @empty
            <p class="mb-0 text-muted">কোনো ক্রেতা নেই।</p>
        @endforelse
        @if($rows->hasPages())<div class="mt-3">{{ $rows->links() }}</div>@endif
    </section>
</div>
@endsection

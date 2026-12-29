@extends('layouts.app')

@section('title', $latest->customer_name ?: 'ক্রেতা')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1280px;">
    @include('seller.partials.header')
    @include('seller.partials.flash')

    <section class="s3d-card" style="--c:#0891b2">
        <div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
            <div class="min-w-0">
                <h2 class="h5 fw-bold mb-1">{{ $latest->customer_name ?: 'নগদ ক্রেতা' }}</h2>
                <div class="small text-muted">{{ collect([$latest->customer_org, $latest->customer_phone, $latest->customer_address])->filter()->implode(' · ') }}</div>
                <div class="small text-muted">শুরু {{ \Illuminate\Support\Carbon::parse($sums->since)->format('d/m/Y') }}</div>
            </div>
            @include('seller.partials.remind', ['name' => $latest->customer_name, 'phone' => $latest->customer_phone, 'due' => (float) $sums->due])
        </div>
        <div class="s3d-stats">
            <div class="s3d-stat"><small>যা কিনেছেন ({{ \App\Support\Bn::num($sums->bills) }}টি বিল)</small><b>৳{{ number_format($sums->total) }}</b></div>
            <div class="s3d-stat s3d-stat--green"><small>পরিশোধিত</small><b>৳{{ number_format($sums->paid) }}</b></div>
            <div class="s3d-stat {{ $sums->due > 0 ? 's3d-stat--rose' : '' }}"><small>বাকি</small><b>৳{{ number_format($sums->due) }}</b></div>
        </div>
    </section>

    <section class="s3d-card" style="--c:#6366f1">
        <h3>বিল</h3>
        @foreach($bills as $bill)
            <div class="sb-line">
                <a href="{{ route('subadmin.bills.show', $bill) }}" class="text-decoration-none flex-grow-1 min-w-0">
                    <b class="d-block">{{ $bill->bill_no }}</b>
                    <small class="text-muted">{{ $bill->bill_date?->format('d/m/Y') }} · {{ collect($bill->items)->pluck('title')->filter()->implode(', ') }}</small>
                </a>
                <span class="text-end"><b>৳{{ number_format($bill->total, 2) }}</b>@if($bill->due_amount > 0)<small class="d-block text-danger fw-semibold">বাকি ৳{{ number_format($bill->due_amount, 2) }}</small>@endif</span>
                @if($bill->due_amount > 0)
                    <button type="button" class="s3d-btn s3d-btn--green s3d-btn--sm" data-pay-bill="{{ route('subadmin.bills.quick-pay', $bill) }}" data-no="{{ $bill->bill_no }}" data-due="{{ round((float) $bill->due_amount, 2) }}" data-method="{{ $bill->payment_method }}" data-since="{{ $bill->bill_date?->toDateString() }}">টাকা নিন</button>
                @endif
            </div>
        @endforeach
        @if($bills->hasPages())<div class="mt-3">{{ $bills->links() }}</div>@endif
    </section>
    @include('seller.partials.pay-dialog')
</div>
@endsection

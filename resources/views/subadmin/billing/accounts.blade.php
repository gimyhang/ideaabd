@extends('layouts.app')

@section('title', 'হিসাব ও খতিয়ান')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1440px;">

    @include('seller.partials.header')
    @include('seller.partials.flash')

    <div class="d-flex flex-column gap-3 pb-4">

        <div class="card border-0 shadow-sm rounded-4 bg-white p-3 p-md-3">
            <form action="{{ route('subadmin.accounts') }}" method="GET" class="row g-2 align-items-center justify-content-between">
                @if($isAdmin)
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold text-muted mb-1 d-flex align-items-center gap-1">
                        <i class="fas fa-user-check text-primary"></i> <span>বিক্রেতা</span>
                    </label>
                    <select name="seller_id" class="form-select form-select-sm rounded-3 fw-semibold" onchange="this.form.submit()">
                        <option value="">সব সেলার</option>
                        @foreach($allSellers as $s)
                            <option value="{{ $s->id }}" {{ ($targetSellerId ?? 0) == $s->id ? 'selected' : '' }}>
                                {{ $s->name }} — {{ $s->phone ?? $s->email }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1 d-flex align-items-center gap-1">
                        <span>থেকে</span>
                    </label>
                    <input type="date" name="start_date" value="{{ request('start_date') }}" class="form-control form-control-sm rounded-3 font-monospace">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1 d-flex align-items-center gap-1">
                        <span>পর্যন্ত</span>
                    </label>
                    <input type="date" name="end_date" value="{{ request('end_date') }}" class="form-control form-control-sm rounded-3 font-monospace">
                </div>
                <div class="col-12 col-md-2 d-flex flex-wrap gap-1 align-self-end">
                    <button type="submit" class="s3d-btn s3d-btn--blue s3d-btn--sm flex-fill">
                        বাছাই
                    </button>
                    <a href="{{ route('subadmin.accounts', $isAdmin && $targetSellerId ? ['seller_id' => $targetSellerId] : []) }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3 shadow-xs" title="মুছে দিন">
                        <i class="fas fa-rotate-left"></i>
                    </a>
                </div>
            </form>
        </div>

        @if($isAdmin)<h1 class="h5 fw-bold mb-0">{{ $seller?->name ?? 'সব সেলার' }}</h1>@endif
        <div class="s3d-stats">
            <div class="s3d-stat s3d-stat--green"><small>হাতে নগদ</small><b>৳{{ number_format($cashInHand, 2) }}</b></div>
            <div class="s3d-stat"><small>মোট বিক্রি</small><b>৳{{ number_format($totalSales, 2) }}</b></div>
            <div class="s3d-stat s3d-stat--green"><small>আদায়</small><b>৳{{ number_format($paidSales, 2) }}</b></div>
            <div class="s3d-stat s3d-stat--rose"><small>বাকি</small><b>৳{{ number_format($unpaidDue, 2) }}</b></div>
            @php $ways = $byMethod->except('cash')->mapWithKeys(fn ($sum, $way) => [\App\Models\SellerCollection::METHODS[$way] ?? $way => $sum]); @endphp
            <div class="s3d-stat s3d-stat--violet"><small>{{ $ways->count() > 1 ? $ways->map(fn ($sum, $way) => $way . ' ৳' . number_format($sum))->implode(' · ') : ($ways->keys()->first() ?? 'মোবাইল ব্যাংকিং ও কার্ড') }}</small><b>৳{{ number_format($ways->sum(), 2) }}</b></div>
        </div>
        <!-- Recent Seller Invoices Ledger Table -->
        <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex align-items-center justify-content-between gap-2">
                <h2 class="h6 fw-bold mb-0">শেষ ২৫টি বিল</h2>
                <a href="{{ route('subadmin.bills.index', $isAdmin && ($targetSellerId ?? null) ? ['seller_id' => $targetSellerId] : []) }}" class="s3d-btn s3d-btn--blue s3d-btn--sm">সব বিল</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 sb-bills sb-short" style="font-size: 13.5px;" data-no-wrap data-rsp="off">
                        <thead class="table-light text-secondary">
                            <tr>
                                <th class="ps-4 text-start">গ্রাহক</th>
                                <th class="text-center">অবস্থা</th>
                                <th class="text-end">মোট</th>
                                <th class="text-center pe-4">রসিদ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentBills as $bill)
                                <tr>
                                    <td class="ps-4 text-start sb-who">
                                        <a href="{{ route('subadmin.bills.show', $bill) }}" class="fw-bold text-decoration-none">{{ $bill->customer_name ?: 'নগদ গ্রাহক' }}</a>
                                        <div class="small text-muted">{{ $bill->bill_no }} · {{ \App\Support\Bn::date($bill->bill_date) }}</div>
                                    </td>
                                    <td class="text-center">
                                        @if(!$bill->isSale())
                                            <span class="text-muted small">{{ $bill->type_label }}</span>
                                        @elseif($bill->payment_status === 'paid')
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 fw-semibold">
                                                <i class="fas fa-circle-check me-1"></i>পরিশোধিত
                                            </span>
                                        @elseif($bill->payment_status === 'partial')
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-2.5 py-1 fw-semibold">
                                                <i class="fas fa-hourglass-half me-1"></i>আংশিক
                                            </span>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1 fw-semibold">
                                                <i class="fas fa-circle-xmark me-1"></i>বাকি
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold text-dark sb-sum">৳{{ number_format($bill->total, 2) }}</td>
                                    <td class="text-center pe-4 sb-print">
                                        <a href="{{ route('subadmin.bills.receipt', $bill) }}" target="_blank" rel="noopener" class="sd-icon" title="রসিদ" aria-label="রসিদ"><i class="fas fa-print"></i></a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center py-5 text-muted">
                                        <i class="fas fa-receipt fs-2 mb-2 text-secondary opacity-50"></i>
                                        <div class="fw-semibold">কোনো বিক্রি নেই।</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection

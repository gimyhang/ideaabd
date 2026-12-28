@extends('layouts.app')

@section('title', 'Bills & Invoices — POS')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1440px;">

    @include('seller.partials.header')

    @include('seller.partials.flash')

    <div class="s3d-stats mb-3">
        <div class="s3d-stat"><small>Total Bills</small><b>{{ number_format($stats['total']) }}</b></div>
        <div class="s3d-stat s3d-stat--green"><small>Paid Bills</small><b>{{ number_format($stats['paid']) }}</b></div>
        <div class="s3d-stat s3d-stat--amber"><small>Bills with due</small><b>{{ number_format($stats['owing']) }}</b></div>
        <div class="s3d-stat s3d-stat--violet"><small>Challans</small><b>{{ number_format($stats['challans']) }}</b></div>
        <div class="s3d-stat s3d-stat--green"><small>Collected</small><b>৳{{ number_format($stats['revenue']) }}</b></div>
        <div class="s3d-stat s3d-stat--rose"><small>Total Due</small><b>৳{{ number_format($stats['due']) }}</b></div>
    </div>

    {{-- the date keys change the date only; every other filter stays --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="sb-pills" role="group" aria-label="Date">
            @foreach(['' => 'All', 'today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This Week', 'this_month' => 'This Month', 'last_month' => 'Last Month'] as $key => $label)
                <a href="{{ route('subadmin.bills.index', request()->except('date_preset', 'from_date', 'to_date', 'page') + ($key ? ['date_preset' => $key] : [])) }}" @class(['active' => (string) request('date_preset') === $key && ($key || !request('from_date'))])>{{ $label }}</a>
            @endforeach
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('subadmin.bills.create', ['type' => 'challan']) }}" class="s3d-btn s3d-btn--blue s3d-btn--sm">New Challan</a>
            <a href="{{ route('subadmin.bills.export', request()->query()) }}" class="s3d-btn s3d-btn--slate s3d-btn--sm" data-no-loading>Export CSV</a>
        </div>
    </div>

    {{-- 3. Detailed Filter Search Form --}}
    <div class="card border-0 shadow-sm rounded-4 bg-white p-3 mb-4">
        <form method="GET" action="{{ route('subadmin.bills.index') }}" class="row g-2 align-items-center">
            @if(request('date_preset'))
                <input type="hidden" name="date_preset" value="{{ request('date_preset') }}">
            @endif
            <div class="col-6 col-md-2"><label class="visually-hidden" for="fromDate">From</label><input type="date" id="fromDate" name="from_date" class="form-control form-control-sm" title="From" value="{{ request('from_date') }}"></div>
            <div class="col-6 col-md-2"><label class="visually-hidden" for="toDate">To</label><input type="date" id="toDate" name="to_date" class="form-control form-control-sm" title="To" value="{{ request('to_date') }}"></div>

            <div class="col-12 col-md-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search memo, customer, phone..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="col-6 col-md-2">
                <select name="type" class="form-select form-select-sm">
                    <option value="">— All Document Types —</option>
                    <option value="invoice" @selected(request('type') === 'invoice')>Invoice / Cash Memo</option>
                    <option value="challan" @selected(request('type') === 'challan')>Delivery Challan</option>
                    <option value="quotation" @selected(request('type') === 'quotation')>Quotation / Proforma</option>
                </select>
            </div>
            
            @if($isAdmin && count($sellers) > 0)
                <div class="col-6 col-md-2">
                    <select name="seller_id" class="form-select form-select-sm">
                        <option value="">— All Sellers / Staff —</option>
                        @foreach ($sellers as $sId => $sName)
                            <option value="{{ $sId }}" @selected((string)request('seller_id') === (string)$sId)>
                                {{ $sName }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="col-6 col-md-2">
                <select name="payment_status" class="form-select form-select-sm">
                    <option value="">— All Payment Statuses —</option>
                    <option value="due" @selected(request('payment_status') === 'due')>Anything due</option>
                    <option value="paid" @selected(request('payment_status') === 'paid')>Paid</option>
                    <option value="unpaid" @selected(request('payment_status') === 'unpaid')>Unpaid</option>
                    <option value="partial" @selected(request('payment_status') === 'partial')>Partial</option>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">— All Methods —</option>
                    <option value="cash" @selected(request('payment_method') === 'cash')>Cash</option>
                    <option value="bkash" @selected(request('payment_method') === 'bkash')>bKash</option>
                    <option value="nagad" @selected(request('payment_method') === 'nagad')>Nagad</option>
                    <option value="card" @selected(request('payment_method') === 'card')>Card</option>
                </select>
            </div>

            <div class="col-12 col-md-auto">
                <button type="submit" class="s3d-btn s3d-btn--blue s3d-btn--sm w-100">
                    Filter
                </button>
            </div>
        </form>
    </div>

    {{-- 4. Bills Table & Bulk Actions --}}
    <form method="POST" action="{{ route('subadmin.bills.bulk-action') }}" id="bulkActionForm">
        @csrf

        <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden">
            <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <input type="checkbox" id="selectAllCheckbox" class="form-check-input mt-0" title="Select All">
                    <label for="selectAllCheckbox" class="small fw-bold text-dark mb-0 cursor-pointer">Select All</label>
                    <span class="text-muted small">| Total: <strong>{{ $bills->total() }}</strong></span>
                </div>

                {{-- Bulk Action Dropdown --}}
                <div class="d-flex align-items-center gap-2">
                    <select name="bulk_action" id="bulkActionSelect" class="form-select form-select-sm" style="width: 170px;">
                        <option value="">— Bulk Actions —</option>
                        <option value="mark_paid">Mark as Paid</option>
                        <option value="delete">Delete</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="return confirmBulkAction()">
                        Apply
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sb-bills" data-no-wrap data-rsp="off">
                    <thead class="table-light text-muted small text-uppercase">
                        <tr>
                            <th style="width: 40px;"></th>
                            <th style="width: 160px;">Bill No & Type</th>
                            <th>Customer & Organization</th>
                            @if($isAdmin)
                                <th>Seller</th>
                            @endif
                            <th>Date</th>
                            <th class="text-end">Total (৳)</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Due</th>
                            <th class="text-center">Status</th>
                            <th class="text-center" style="width: 140px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($bills as $bill)
                            @php
                                $isCh = ($bill->type === 'challan');
                            @endphp
                            <tr>
                                <td class="text-center sb-tick">
                                    <input type="checkbox" aria-label="{{ $bill->bill_no }}" name="bill_ids[]" value="{{ $bill->id }}" class="form-check-input bill-checkbox mt-0">
                                </td>
                                <td>
                                    <div class="d-flex flex-column gap-1">
                                        <a href="{{ route('subadmin.bills.show', $bill) }}" class="fw-bold text-primary text-decoration-none font-monospace">
                                            #{{ $bill->bill_no }}
                                        </a>
                                        <span class="badge {{ $bill->type_badge_class }} px-2 py-0.5" style="font-size: 10px; width: fit-content;">
                                            {{ $bill->type_label }}
                                        </span>
                                    </div>
                                </td>
                                <td class="sb-who">
                                    <div class="fw-bold text-dark">{{ $bill->customer_name }}</div>
                                    @if($bill->customer_org)
                                        <div class="small text-dark fw-semibold"><i class="fas fa-building text-muted me-1"></i>{{ $bill->customer_org }}</div>
                                    @endif
                                    @if($bill->customer_phone)
                                        <div class="small text-muted"><i class="fas fa-phone text-muted me-1"></i>{{ $bill->customer_phone }}</div>
                                    @endif
                                </td>
                                @if($isAdmin)
                                    <td data-label="Seller">
                                        <span class="badge bg-light text-dark border">{{ $bill->seller->name ?? 'Seller' }}</span>
                                    </td>
                                @endif
                                <td class="small text-muted" data-label="Date">
                                    {{ ($bill->bill_date ?? $bill->created_at)->format('d M, Y') }}
                                </td>
                                <td class="text-end fw-bold text-dark" data-label="Total">
                                    ৳{{ number_format($bill->total, 2) }}
                                </td>
                                <td class="text-end fw-bold text-success" data-label="Paid">
                                    {{ $bill->isSale() ? '৳' . number_format($bill->paid_amount, 2) : '—' }}
                                </td>
                                <td class="text-end fw-bold {{ $bill->due_amount > 0 ? 'text-danger' : 'text-muted' }}" data-label="Due">
                                    {{ $bill->isSale() ? '৳' . number_format($bill->due_amount, 2) : '—' }}
                                </td>
                                <td class="text-center" data-label="Status">
                                    @if(!$bill->isSale())
                                        <span class="text-muted">—</span>
                                    @elseif($bill->payment_status === 'paid')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill">
                                            <i class="fas fa-check-circle me-1"></i>Paid
                                        </span>
                                    @elseif($bill->payment_status === 'partial')
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1 rounded-pill">
                                            <i class="fas fa-clock me-1"></i>Partial
                                        </span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1 rounded-pill">
                                            <i class="fas fa-triangle-exclamation me-1"></i>Unpaid
                                        </span>
                                    @endif
                                    @if($bill->verified_at || $bill->confirmed_count)<div class="small text-success">Verified</div>@endif
                                </td>
                                <td class="text-center sb-act">
                                    <div class="btn-group btn-group-sm">
                                        @if($bill->isSale() && $bill->due_amount > 0)
                                            <button type="button" class="btn btn-success" title="Receive payment" data-pay-bill="{{ route('subadmin.bills.quick-pay', $bill) }}" data-no="{{ $bill->bill_no }}" data-due="{{ round((float) $bill->due_amount, 2) }}" data-method="{{ $bill->payment_method }}" data-since="{{ $bill->bill_date?->toDateString() }}">Pay</button>
                                        @endif
                                        <a href="{{ route('subadmin.bills.show', $bill) }}" class="btn btn-outline-primary" title="Open" aria-label="Open">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="{{ route('subadmin.bills.receipt', $bill) }}" target="_blank" class="btn btn-outline-secondary" title="Receipt" aria-label="Receipt">
                                            <i class="fas fa-receipt"></i>
                                        </a>
                                        <a href="{{ route('subadmin.bills.edit', $bill) }}" class="btn btn-outline-warning text-dark" title="Edit" aria-label="Edit">
                                            <i class="fas fa-pen-to-square"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isAdmin ? 10 : 9 }}" class="text-center py-5 text-muted">
                                    <i class="fas fa-file-invoice-dollar fs-1 text-muted mb-2 d-block opacity-50"></i>
                                    No bills or challans found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($bills->hasPages())
                <div class="card-footer bg-white py-3 border-top d-flex justify-content-center">
                    {{ $bills->links() }}
                </div>
            @endif
        </div>
    </form>
    @include('seller.partials.pay-dialog')
</div>

@push('scripts')
<script>
document.getElementById('selectAllCheckbox').addEventListener('change', function() {
    document.querySelectorAll('.bill-checkbox').forEach(cb => cb.checked = this.checked);
});

function confirmBulkAction() {
    const action = document.getElementById('bulkActionSelect').value;
    if (!action) {
        alert('Please select an action.');
        return false;
    }
    const checkedCount = document.querySelectorAll('.bill-checkbox:checked').length;
    if (checkedCount === 0) {
        alert('Please select at least one bill.');
        return false;
    }
    if (action === 'delete') {
        return confirm(`Are you sure you want to delete ${checkedCount} selected bills?`);
    }
    return confirm(`Apply action to ${checkedCount} selected bills?`);
}
</script>
@endpush
@endsection

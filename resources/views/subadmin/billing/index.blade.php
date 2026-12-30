@extends('layouts.app')

@section('title', 'বিল ও চালান')

@section('content')
<div class="container-fluid py-4 px-md-4" style="max-width: 1440px;">

    @include('seller.partials.header')

    @include('seller.partials.flash')

    <div class="s3d-stats mb-3">
        <div class="s3d-stat"><small>মোট বিল</small><b>{{ number_format($stats['total']) }}</b></div>
        <div class="s3d-stat s3d-stat--green"><small>পরিশোধিত বিল</small><b>{{ number_format($stats['paid']) }}</b></div>
        <div class="s3d-stat s3d-stat--amber"><small>বাকি আছে এমন বিল</small><b>{{ number_format($stats['owing']) }}</b></div>
        <div class="s3d-stat s3d-stat--violet"><small>চালান</small><b>{{ number_format($stats['challans']) }}</b></div>
        <div class="s3d-stat s3d-stat--green"><small>আদায়</small><b>৳{{ number_format($stats['revenue']) }}</b></div>
        <div class="s3d-stat s3d-stat--rose"><small>মোট বাকি</small><b>৳{{ number_format($stats['due']) }}</b></div>
    </div>

    {{-- the date keys change the date only; every other filter stays --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="sb-pills" role="group" aria-label="তারিখ">
            @foreach(['' => 'সব', 'today' => 'আজ', 'yesterday' => 'গতকাল', 'this_week' => 'এ সপ্তাহ', 'this_month' => 'এ মাস', 'last_month' => 'গত মাস'] as $key => $label)
                <a href="{{ route('subadmin.bills.index', request()->except('date_preset', 'from_date', 'to_date', 'page') + ($key ? ['date_preset' => $key] : [])) }}" @class(['active' => (string) request('date_preset') === $key && ($key || !request('from_date'))])>{{ $label }}</a>
            @endforeach
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('subadmin.bills.create', ['type' => 'challan'] + ($isAdmin && request()->integer('seller_id') ? ['seller_id' => request()->integer('seller_id')] : [])) }}" class="s3d-btn s3d-btn--blue s3d-btn--sm">নতুন চালান</a>
            <a href="{{ route('subadmin.bills.export', request()->query()) }}" class="s3d-btn s3d-btn--slate s3d-btn--sm" data-no-loading>CSV নামান</a>
        </div>
    </div>

    {{-- 3. Detailed Filter Search Form --}}
    <div class="card border-0 shadow-sm rounded-4 bg-white p-3 mb-4">
        <form method="GET" action="{{ route('subadmin.bills.index') }}" class="row g-2 align-items-center">
            @if(request('date_preset'))
                <input type="hidden" name="date_preset" value="{{ request('date_preset') }}">
            @endif
            <div class="col-6 col-md-2"><label class="visually-hidden" for="fromDate">থেকে</label><input type="date" id="fromDate" name="from_date" class="form-control form-control-sm" title="থেকে" value="{{ request('from_date') }}"></div>
            <div class="col-6 col-md-2"><label class="visually-hidden" for="toDate">পর্যন্ত</label><input type="date" id="toDate" name="to_date" class="form-control form-control-sm" title="পর্যন্ত" value="{{ request('to_date') }}"></div>

            <div class="col-12 col-md-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="মেমো, ক্রেতা বা ফোন…" value="{{ request('search') }}">
                </div>
            </div>

            <div class="col-6 col-md-2">
                <select name="type" class="form-select form-select-sm">
                    <option value="">সব ধরনের বিল</option>
                    <option value="invoice" @selected(request('type') === 'invoice')>ইনভয়েস / ক্যাশ মেমো</option>
                    <option value="challan" @selected(request('type') === 'challan')>ডেলিভারি চালান</option>
                    <option value="quotation" @selected(request('type') === 'quotation')>কোটেশন</option>
                </select>
            </div>
            
            @if($isAdmin && count($sellers) > 0)
                <div class="col-6 col-md-2">
                    <select name="seller_id" class="form-select form-select-sm">
                        <option value="">সব সেলার</option>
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
                    <option value="">সব অবস্থা</option>
                    <option value="due" @selected(request('payment_status') === 'due')>কিছু বাকি</option>
                    <option value="paid" @selected(request('payment_status') === 'paid')>পরিশোধিত</option>
                    <option value="unpaid" @selected(request('payment_status') === 'unpaid')>অপরিশোধিত</option>
                    <option value="partial" @selected(request('payment_status') === 'partial')>আংশিক</option>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">সব মাধ্যম</option>
                    <option value="cash" @selected(request('payment_method') === 'cash')>নগদ টাকা</option>
                    <option value="bkash" @selected(request('payment_method') === 'bkash')>bKash</option>
                    <option value="nagad" @selected(request('payment_method') === 'nagad')>নগদ</option>
                    <option value="card" @selected(request('payment_method') === 'card')>কার্ড</option>
                </select>
            </div>

            <div class="col-12 col-md-auto">
                <button type="submit" class="s3d-btn s3d-btn--blue s3d-btn--sm w-100">
                    বাছাই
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
                    <input type="checkbox" id="selectAllCheckbox" class="form-check-input mt-0" title="সব বাছুন">
                    <label for="selectAllCheckbox" class="small fw-bold text-dark mb-0 cursor-pointer">সব বাছুন</label>
                    <span class="text-muted small">| মোট: <strong>{{ \App\Support\Bn::num($bills->total()) }}</strong></span>
                </div>

                {{-- Bulk Action Dropdown --}}
                <div class="d-flex align-items-center gap-2">
                    <select name="bulk_action" id="bulkActionSelect" class="form-select form-select-sm" style="width: 170px;">
                        <option value="">বাছাই করা বিলে…</option>
                        <option value="mark_paid">পরিশোধিত চিহ্নিত করুন</option>
                        <option value="delete">মুছুন</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="return confirmBulkAction()">
                        প্রয়োগ করুন
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 sb-bills" data-no-wrap data-rsp="off">
                    <thead class="table-light text-muted small text-uppercase">
                        <tr>
                            <th style="width: 40px;"></th>
                            <th style="width: 160px;">বিল নং ও ধরন</th>
                            <th>ক্রেতা ও প্রতিষ্ঠান</th>
                            @if($isAdmin)
                                <th>বিক্রেতা</th>
                            @endif
                            <th>তারিখ</th>
                            <th class="text-end">মোট (৳)</th>
                            <th class="text-end">পরিশোধিত</th>
                            <th class="text-end">বাকি</th>
                            <th class="text-center">অবস্থা</th>
                            <th class="text-center" style="width: 140px;">কাজ</th>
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
                                            {{ ['challan' => 'চালান', 'quotation' => 'কোটেশন'][$bill->type] ?? 'বিল' }}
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
                                    <td data-label="বিক্রেতা">
                                        <span class="badge bg-light text-dark border">{{ $bill->seller->name ?? 'বিক্রেতা' }}</span>
                                    </td>
                                @endif
                                <td class="small text-muted" data-label="তারিখ">
                                    {{ ($bill->bill_date ?? $bill->created_at)->format('d M, Y') }}
                                </td>
                                <td class="text-end fw-bold text-dark" data-label="মোট">
                                    ৳{{ number_format($bill->total, 2) }}
                                </td>
                                <td class="text-end fw-bold text-success" data-label="পরিশোধিত">
                                    {{ $bill->isSale() ? '৳' . number_format($bill->paid_amount, 2) : '—' }}
                                </td>
                                <td class="text-end fw-bold {{ $bill->due_amount > 0 ? 'text-danger' : 'text-muted' }}" data-label="বাকি">
                                    {{ $bill->isSale() ? '৳' . number_format($bill->due_amount, 2) : '—' }}
                                </td>
                                <td class="text-center" data-label="অবস্থা">
                                    @if(!$bill->isSale())
                                        <span class="text-muted">—</span>
                                    @elseif($bill->payment_status === 'paid')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill">
                                            <i class="fas fa-check-circle me-1"></i>পরিশোধিত
                                        </span>
                                    @elseif($bill->payment_status === 'partial')
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1 rounded-pill">
                                            <i class="fas fa-clock me-1"></i>আংশিক
                                        </span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1 rounded-pill">
                                            <i class="fas fa-triangle-exclamation me-1"></i>অপরিশোধিত
                                        </span>
                                    @endif
                                    @if($bill->verified_at || $bill->confirmed_count)<div class="small text-success">যাচাই করা</div>@endif
                                </td>
                                <td class="text-center sb-act">
                                    <div class="btn-group btn-group-sm">
                                        @if($bill->isSale() && $bill->due_amount > 0)
                                            <button type="button" class="btn btn-success" title="টাকা জমা নিন" data-pay-bill="{{ route('subadmin.bills.quick-pay', $bill) }}" data-no="{{ $bill->bill_no }}" data-due="{{ round((float) $bill->due_amount, 2) }}" data-method="{{ $bill->payment_method }}" data-since="{{ $bill->bill_date?->toDateString() }}">টাকা দিন</button>
                                        @endif
                                        <a href="{{ route('subadmin.bills.show', $bill) }}" class="btn btn-outline-primary" title="খুলুন" aria-label="খুলুন">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="{{ route('subadmin.bills.receipt', $bill) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="রসিদ" aria-label="রসিদ">
                                            <i class="fas fa-receipt"></i>
                                        </a>
                                        <a href="{{ route('subadmin.bills.edit', $bill) }}" class="btn btn-outline-warning text-dark" title="সম্পাদনা" aria-label="সম্পাদনা">
                                            <i class="fas fa-pen-to-square"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isAdmin ? 10 : 9 }}" class="text-center py-5 text-muted">
                                    <i class="fas fa-file-invoice-dollar fs-1 text-muted mb-2 d-block opacity-50"></i>
                                    কোনো বিল বা চালান নেই।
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
        alert('কী করবেন বেছে নিন।');
        return false;
    }
    const checkedCount = document.querySelectorAll('.bill-checkbox:checked').length;
    if (checkedCount === 0) {
        alert('অন্তত একটি বিল বাছুন।');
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

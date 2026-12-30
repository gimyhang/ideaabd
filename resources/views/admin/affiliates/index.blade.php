@extends('layouts.admin')

@section('title', 'অ্যাফিলিয়েট')
@section('heading', 'অ্যাফিলিয়েট')

@section('breadcrumb')
    <li class="breadcrumb-item active">অ্যাফিলিয়েট</li>
@endsection

@section('actions')
    <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addAffiliateModal">
        নতুন পার্টনার
    </button>
@endsection

@section('content')
<div class="d-flex flex-column gap-4">

    <!-- KPI Summary Hero Cards -->
    <div class="row g-3">
        <div class="col-12 col-sm-6 col-xl-4">
            <div class="kpi" style="--bar: #0066cc;">
                <div class="kpi__icon bg-primary-subtle text-primary"><i class="fa-solid fa-bullhorn"></i></div>
                <p class="kpi__label">মোট পার্টনার</p>
                <h3 class="kpi__value text-dark">{{ \App\Support\Bn::text(number_format($totalAffiliatesCount)) }}</h3>
                <p class="kpi__foot text-muted">যাঁরা লিংক দিয়ে বিক্রি আনেন</p>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-4">
            <div class="kpi" style="--bar: #16a34a;">
                <div class="kpi__icon bg-success-subtle text-success"><i class="fa-solid fa-hand-holding-dollar"></i></div>
                <p class="kpi__label">দেওয়া কমিশন</p>
                <h3 class="kpi__value text-dark">৳{{ \App\Support\Bn::text(number_format($totalCommissionPaid, 2)) }}</h3>
                <p class="kpi__foot text-muted">এ পর্যন্ত পরিশোধ</p>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-4">
            <div class="kpi" style="--bar: #ff6b35;">
                <div class="kpi__icon bg-warning-subtle text-warning"><i class="fa-solid fa-wallet"></i></div>
                <p class="kpi__label">বাকি কমিশন</p>
                <h3 class="kpi__value text-dark">৳{{ \App\Support\Bn::text(number_format($totalPendingBalance, 2)) }}</h3>
                <p class="kpi__foot text-muted">এখনো দিতে হবে</p>
            </div>
        </div>
    </div>

    <!-- Affiliates Table -->
    <div class="adm-card bg-white">
        <div class="adm-card__head">
            <h6 class="mb-0 fw-bold">পার্টনারদের তালিকা</h6>
        </div>
        <div class="adm-card__body p-0">
            <div class="table-responsive">
                <table class="table adm-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">পার্টনার</th>
                            <th>কোড</th>
                            <th>হার</th>
                            <th>মোট আয়</th>
                            <th>বাকি</th>
                            <th>কোথায় যাবে</th>
                            <th class="text-end pe-3">কাজ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($affiliates as $aff)
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold text-dark">{{ $aff->user->name ?? 'পার্টনার' }} @if($aff->status !== 'active')<span class="badge bg-secondary">বন্ধ</span>@endif</div>
                                    <small class="text-muted">{{ $aff->user->email ?? $aff->user->phone }}</small>
                                </td>
                                <td>
                                    <span class="badge bg-primary-subtle text-primary border font-monospace px-2.5 py-1 fw-bold">
                                        {{ $aff->affiliate_code }}
                                    </span>
                                </td>
                                <td class="fw-bold">{{ $aff->commission_rate }}%</td>
                                <td class="fw-bold text-success">৳{{ \App\Support\Bn::text(number_format($aff->total_earned, 2)) }}</td>
                                <td class="fw-bold text-primary font-monospace">৳{{ \App\Support\Bn::text(number_format($aff->balance, 2)) }}</td>
                                <td class="small">
                                    <span class="badge bg-light text-dark border text-uppercase">{{ $aff->payout_method ?? 'bKash' }}</span>
                                    <div class="text-muted">{{ $aff->payout_details ?? '—' }}</div>
                                </td>
                                <td class="text-end pe-3">
                                    @if($aff->balance > 0)
                                        <button type="button" class="btn btn-sm btn-success px-3"
                                                onclick="openPayoutModal({{ $aff->id }}, {{ \Illuminate\Support\Js::from($aff->user->name ?? '') }}, {{ $aff->balance }})">পরিশোধ</button>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-aff-edit="{{ json_encode(['id' => $aff->id, 'rate' => (float) $aff->commission_rate, 'method' => $aff->payout_method, 'details' => $aff->payout_details, 'status' => $aff->status, 'name' => $aff->user->name ?? '']) }}">বদলান</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-4 text-muted small">এখনো কোনো পার্টনার নেই।</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- Modal: Add Affiliate -->
<div class="modal fade" id="addAffiliateModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white py-2.5">
                <h6 class="modal-title fw-bold text-white mb-0">নতুন পার্টনার</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form action="{{ route('admin.affiliates.store') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">সদস্যের ফোন, ই-মেইল বা আইডি</label>
                        <input type="text" name="member" class="form-control" placeholder="01XXXXXXXXX" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">লিংকের কোড</label>
                        <input type="text" name="affiliate_code" class="form-control text-uppercase" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">কমিশন (%)</label>
                        <input type="number" step="0.1" name="commission_rate" value="5.0" class="form-control fw-bold" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">টাকা যাবে</label>
                            <select name="payout_method" class="form-select">
                                <option value="bkash">bKash</option>
                                <option value="nagad">নগদ</option>
                                <option value="bank">ব্যাংক</option>
                                <option value="paypal">PayPal</option>
                                <option value="wise">Wise</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">নম্বর বা অ্যাকাউন্ট</label>
                            <input type="text" name="payout_details" class="form-control" >
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-sm btn-primary">সেভ করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: change / pause a partner -->
<div class="modal fade" id="affEdit" tabindex="-1" aria-labelledby="affEditT" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content rounded-4 border-0" data-base="{{ url('/admin/affiliates') }}">
            @csrf @method('PUT')
            <div class="modal-header"><h5 class="modal-title fw-bold" id="affEditT"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button></div>
            <div class="modal-body d-grid gap-3">
                <div><label class="form-label" for="aeRate">কমিশন (%)</label><input id="aeRate" type="number" step="0.1" min="0.5" max="50" name="commission_rate" class="form-control" required></div>
                <div><label class="form-label" for="aeMethod">টাকা যাবে</label><select id="aeMethod" name="payout_method" class="form-select"><option value="bkash">বিকাশ</option><option value="nagad">নগদ</option><option value="bank">ব্যাংক</option><option value="paypal">PayPal</option><option value="wise">Wise</option></select></div>
                <div><label class="form-label" for="aeDet">নম্বর বা অ্যাকাউন্ট</label><input id="aeDet" name="payout_details" maxlength="255" class="form-control"></div>
                <div><label class="form-label" for="aeOn">অবস্থা</label><select id="aeOn" name="status" class="form-select"><option value="active">চালু</option><option value="inactive">বন্ধ: নতুন কমিশন হবে না</option></select></div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">হালনাগাদ করুন</button></div>
        </form>
    </div>
</div>

<!-- Modal: Record Payout -->
<div class="modal fade" id="payoutModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-success text-white py-2.5">
                <h6 class="modal-title fw-bold text-white mb-0">কমিশন পরিশোধ</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="payoutForm" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-muted">পার্টনার</label>
                        <h6 class="fw-bold text-dark" id="payoutPartnerName">—</h6>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">কত টাকা (৳)</label>
                        <input type="number" step="0.01" id="payoutAmount" name="amount" class="form-control form-control-lg fw-bold" required>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-sm btn-success">পরিশোধ করেছি</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script src="{{ asset('js/extracted/admin-affiliates-index.js') }}?v={{ @filemtime(public_path('js/extracted/admin-affiliates-index.js')) ?: 1 }}"></script>
@endpush
@endsection

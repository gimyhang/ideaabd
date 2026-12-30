@extends('layouts.admin')

@section('title', $staff->name)
@section('heading', $staff->name)
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.sub-admins.index') }}" class="text-decoration-none">কর্মকর্তা</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $staff->name }}</li>
@endsection

@section('actions')
    <form method="POST" action="{{ route('admin.sub-admins.toggle', $staff) }}" class="d-inline">
        @csrf @method('PATCH')
        <button class="btn btn-sm rounded-pill px-3 {{ $staff->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}">
            <i class="fa-solid fa-{{ $staff->is_active ? 'ban' : 'circle-check' }} me-1"></i>
            {{ $staff->is_active ? 'বন্ধ করুন' : 'চালু করুন' }}
        </button>
    </form>
    <a href="{{ route('admin.sub-admins.index') }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
        তালিকা
    </a>
@endsection

@section('content')

<div class="row g-3">
    {{-- Profile --}}
    <div class="col-lg-4">
        <div class="adm-card bg-white rounded-4 shadow-sm border-0 h-100">
            <div class="adm-card__body p-4 text-center">
                <span class="adm-avatar adm-avatar--lg bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold mx-auto mb-3" style="width: 64px; height: 64px; font-size: 24px;">{{ mb_substr($staff->name, 0, 1) }}</span>
                <h5 class="fw-bold mb-1 text-dark">{{ $staff->name }}</h5>
                <div class="d-flex justify-content-center gap-1 mb-3">
                    <span class="badge bg-{{ $staff->role === 'sub_admin' ? 'primary' : 'secondary' }}-subtle text-{{ $staff->role === 'sub_admin' ? 'primary' : 'dark' }} border rounded-pill px-2.5 py-1">
                        {{ $staff->role === 'sub_admin' ? 'কর্মকর্তা' : 'বিক্রেতা' }}
                    </span>
                    <span class="badge bg-{{ $staff->is_active ? 'success' : 'danger' }}-subtle text-{{ $staff->is_active ? 'success' : 'danger' }} border rounded-pill px-2.5 py-1">
                        {{ $staff->is_active ? 'চালু' : 'বন্ধ' }}
                    </span>
                </div>

                <hr class="my-3">

                <dl class="text-start small mb-0">
                    <dt class="text-muted fw-normal">ই-মেইল ঠিকানা</dt>
                    <dd class="fw-semibold text-dark">{{ $staff->email }}</dd>

                    <dt class="text-muted fw-normal">ফোন নম্বর</dt>
                    <dd class="fw-semibold text-dark">{{ $staff->phone ?: '—' }}</dd>

                    <dt class="text-muted fw-normal">যোগদানের তারিখ</dt>
                    <dd class="fw-semibold text-dark mb-0">{{ \App\Support\Bn::text($staff->created_at->format('d M, Y')) }}</dd>
                </dl>
            </div>
        </div>
    </div>

    {{-- Billing summary + recent bills --}}
    <div class="col-lg-8">
        {!! \App\Support\SellerOffice::html($staff) !!}
        <div class="row g-3 mb-3">
            <div class="col-6">
                <div class="kpi bg-white rounded-4 shadow-sm border-0 p-3" style="--bar:#0066cc">
                    <p class="kpi__label small text-muted fw-semibold mb-1">মোট বিল</p>
                    <p class="kpi__value fs-4 fw-bold mb-0" style="color:#0066cc">{{ \App\Support\Bn::text(number_format($totals['bills'])) }}</p>
                    <span class="kpi__icon" style="background:#0066cc1a;color:#0066cc"><i class="fa-solid fa-receipt"></i></span>
                </div>
            </div>
            <div class="col-6">
                <div class="kpi bg-white rounded-4 shadow-sm border-0 p-3" style="--bar:#2a9d8f">
                    <p class="kpi__label small text-muted fw-semibold mb-1">মোট আয়</p>
                    <p class="kpi__value fs-4 fw-bold mb-0" style="color:#2a9d8f">৳{{ \App\Support\Bn::text(number_format($totals['revenue'], 2)) }}</p>
                    <span class="kpi__icon" style="background:#2a9d8f1a;color:#2a9d8f"><i class="fa-solid fa-sack-dollar"></i></span>
                </div>
            </div>
        </div>

        <div class="adm-card bg-white rounded-4 shadow-sm border-0 overflow-hidden">
            <div class="adm-card__head p-3 border-bottom">
                <h6 class="mb-0 fw-bold text-dark">শেষ বিলগুলো</h6>
            </div>

            @if ($bills->isEmpty())
                <div class="empty-state py-5 text-center text-muted"><i class="fa-solid fa-inbox fs-2 mb-2 d-block opacity-50"></i>এই অ্যাকাউন্টে কোনো বিল নেই</div>
            @else
                <div class="table-responsive">
                    <table class="table adm-table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">বিল নম্বর</th>
                                <th>গ্রাহক</th>
                                <th class="text-end">মোট</th>
                                <th>অবস্থা</th>
                                <th class="pe-3">তারিখ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($bills as $bill)
                                <tr>
                                    <td class="ps-3 fw-semibold small"><a href="{{ route('subadmin.bills.show', $bill) }}">{{ $bill->bill_no }}</a></td>
                                    <td>
                                        <div class="small fw-semibold text-dark">{{ $bill->customer_name ?: 'Unnamed' }}</div>
                                        <div class="text-muted font-monospace" style="font-size:.75rem">{{ $bill->customer_phone }}</div>
                                    </td>
                                    <td class="text-end fw-semibold">৳{{ \App\Support\Bn::text(number_format($bill->total, 2)) }}</td>
                                    <td>
                                        <span class="badge bg-{{ $bill->payment_status === 'paid' ? 'success' : 'warning' }}-subtle text-{{ $bill->payment_status === 'paid' ? 'success' : 'dark' }} border rounded-pill px-2 py-0.5" style="font-size: 12px;">
                                            {{ $bill->payment_status === 'paid' ? 'পরিশোধিত' : 'বাকি' }}
                                        </span>
                                    </td>
                                    <td class="pe-3 text-muted small">{{ \App\Support\Bn::text($bill->created_at->format('d M, Y')) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>

@endsection

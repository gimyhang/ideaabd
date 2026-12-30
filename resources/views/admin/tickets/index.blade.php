@extends('layouts.admin')

@section('title', 'সহায়তার টিকিট')
@section('heading', 'টিকিট')

@section('breadcrumb')
    <li class="breadcrumb-item active">সহায়তার টিকিট</li>
@endsection

@section('content')
<div class="d-flex flex-column gap-4">

    <!-- KPI Summary Hero Cards -->
    <div class="row g-3">
        <div class="col-12 col-sm-4">
            <div class="kpi" style="--bar: #e63946;">
                <div class="kpi__icon bg-danger-subtle text-danger"><i class="fa-solid fa-envelope-open-text"></i></div>
                <p class="kpi__label">খোলা টিকিট</p>
                <h3 class="kpi__value text-dark">{{ \App\Support\Bn::text(number_format($openTicketsCount)) }}</h3>
                <p class="kpi__foot text-muted">উত্তর দেওয়া বাকি</p>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="kpi" style="--bar: #f4a261;">
                <div class="kpi__icon bg-warning-subtle text-warning"><i class="fa-solid fa-spinner"></i></div>
                <p class="kpi__label">কাজ চলছে</p>
                <h3 class="kpi__value text-dark">{{ \App\Support\Bn::text(number_format($inProgressCount)) }}</h3>
                <p class="kpi__foot text-muted">দেখা হচ্ছে</p>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="kpi" style="--bar: #2a9d8f;">
                <div class="kpi__icon bg-success-subtle text-success"><i class="fa-solid fa-circle-check"></i></div>
                <p class="kpi__label">সমাধান হওয়া টিকিট</p>
                <h3 class="kpi__value text-dark">{{ \App\Support\Bn::text(number_format($resolvedCount)) }}</h3>
                <p class="kpi__foot text-muted">সমাধান হওয়া সমস্যা</p>
            </div>
        </div>
    </div>

    <!-- Tickets Table -->
    <div class="adm-card bg-white">
        <div class="adm-card__head d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">গ্রাহকের সমস্যা ও প্রশ্ন</h6>
            <div class="btn-group btn-group-sm">
                <a href="{{ route('admin.tickets.index') }}" class="btn {{ empty($status) ? 'btn-primary' : 'btn-outline-secondary' }}">সব</a>
                <a href="{{ route('admin.tickets.index', ['status' => 'open']) }}" class="btn {{ $status === 'open' ? 'btn-primary' : 'btn-outline-secondary' }}">খুলুন</a>
                <a href="{{ route('admin.tickets.index', ['status' => 'in_progress']) }}" class="btn {{ $status === 'in_progress' ? 'btn-primary' : 'btn-outline-secondary' }}">কাজ চলছে</a>
                <a href="{{ route('admin.tickets.index', ['status' => 'resolved']) }}" class="btn {{ $status === 'resolved' ? 'btn-primary' : 'btn-outline-secondary' }}">সমাধান হয়েছে</a>
            </div>
        </div>
        <div class="adm-card__body p-0">
            <div class="table-responsive">
                <table class="table adm-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">টিকিট নম্বর</th>
                            <th>গ্রাহক</th>
                            <th>বিষয়</th>
                            <th>বিভাগ</th>
                            <th>গুরুত্ব</th>
                            <th>অবস্থা</th>
                            <th>তারিখ</th>
                            <th class="text-end pe-3">কাজ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tickets as $t)
                            <tr>
                                <td class="ps-3 fw-bold font-monospace text-primary">
                                    <a href="{{ route('admin.tickets.show', $t->id) }}" class="text-decoration-none">
                                        #{{ $t->ticket_number }}
                                    </a>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $t->customer_name }}</div>
                                    <small class="text-muted">{{ $t->customer_email }}</small>
                                </td>
                                <td class="fw-semibold text-dark">{{ $t->subject }}</td>
                                <td><span class="badge bg-light text-dark border text-uppercase">{{ $t->department }}</span></td>
                                <td>
                                    <span class="badge {{ $t->priority === 'urgent' ? 'bg-danger' : ($t->priority === 'high' ? 'bg-warning text-dark' : 'bg-secondary') }} rounded-pill">
                                        {{ ucfirst($t->priority) }}
                                    </span>
                                </td>
                                <td>
                                    <span class="pill {{ $t->status === 'open' ? 'pill--pending' : ($t->status === 'resolved' ? 'pill--ok' : 'pill--info') }}">
                                        {{ ucfirst(str_replace('_', ' ', $t->status)) }}
                                    </span>
                                </td>
                                <td class="small text-muted">{{ \App\Support\Bn::text($t->created_at->format('M d, Y')) }}</td>
                                <td class="text-end pe-3">
                                    <a href="{{ route('admin.tickets.show', $t->id) }}" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 py-0.5">
                                        উত্তর <i class="fa-solid fa-arrow-right ms-1"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center py-4 text-muted small">কোনো টিকিট নেই।</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
@endsection

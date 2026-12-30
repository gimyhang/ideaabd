@extends('layouts.admin')

@push('styles')
@include('admin.accounting._modern')
@endpush

@section('heading', 'বেতন ও মজুরি')
@section('title', 'বেতন ও মজুরি')

@section('content')
<div class="container-fluid px-3 px-md-4 py-3">

    <!-- Top Action & Month Filter Header -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1 small fw-bold">
                            <i class="fa-solid fa-money-check-dollar me-1"></i> বেতন ও মজুরি দেওয়া
                        </span>
                        <span class="text-muted small">
                            <i class="fa-solid fa-calendar me-1"></i> মাস: <strong>{{ \App\Support\Bn::text(\Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y')) }}</strong>
                        </span>
                    </div>
                    <h4 class="fw-bold text-dark mb-0">কর্মী ও কারিগরের বেতনের খাতা</h4>
                    <p class="text-muted small mb-0">বেতন, বাঁধাই ও মজুরি নিজে নিজে খতিয়ানে ওঠে।</p>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap ms-md-auto">
                    <a href="{{ route('admin.accounting.employees.index') }}" class="btn btn-outline-secondary rounded-pill px-3 py-2 fw-semibold shadow-2xs">
                        <i class="fa-solid fa-users me-1"></i> কর্মী ও কারিগর
                    </a>
                    <button type="button" class="btn btn-success rounded-pill px-4 py-2 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#paySalaryModal">
                        <i class="fa-solid fa-hand-holding-dollar me-1.5"></i> বেতন বা মজুরি দিন
                    </button>
                </div>
            </div>

            <hr class="my-3 opacity-25">

            <!-- Summary KPI Badges -->
            <div class="row g-3">
                <div class="col-sm-6">
                    <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between">
                        <div>
                            <span class="small text-muted fw-semibold">মোট দেওয়া হয়েছে: {{ \App\Support\Bn::text(\Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y')) }}</span>
                            <h4 class="fw-bold text-success mb-0 font-monospace">৳{{ \App\Support\Bn::text(number_format($totalPaidInMonth, 2)) }}</h4>
                        </div>
                        <span class="badge bg-white text-success border p-2.5 rounded-circle fs-5"><i class="fa-solid fa-calendar-check"></i></span>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between">
                        <div>
                            <span class="small text-muted fw-semibold">এ পর্যন্ত মোট বেতন</span>
                            <h4 class="fw-bold text-primary mb-0 font-monospace">৳{{ \App\Support\Bn::text(number_format($totalPaidAllTime, 2)) }}</h4>
                        </div>
                        <span class="badge bg-white text-primary border p-2.5 rounded-circle fs-5"><i class="fa-solid fa-vault"></i></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Month & Search Filter -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white">
        <div class="card-body p-3">
            <form action="{{ route('admin.accounting.salary.index') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-end-0"><i class="fa-solid fa-calendar-days text-muted"></i></span>
                        <input type="month" name="month" value="{{ $month }}" class="form-control rounded-end-3" onchange="this.form.submit()">
                    </div>
                </div>
                <div class="col-md-4">
                    <select name="employee_id" class="form-select form-select-sm rounded-3" onchange="this.form.submit()">
                        <option value="">সব কর্মী ও কারিগর</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}" @selected($employeeId == $emp->id)>
                                {{ $emp->name }} ({{ $emp->designation }} — {{ $emp->formatted_rate }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <div class="input-group input-group-sm">
                        <input type="text" name="search" value="{{ $search }}" class="form-control rounded-start-3" placeholder="ভাউচার নম্বর, নাম বা বিবরণ">
                        <button type="submit" class="btn btn-primary fw-semibold" aria-label="খুঁজুন"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </div>
                <div class="col-md-1">
                    @if($search || $employeeId)
                        <a href="{{ route('admin.accounting.salary.index', ['month' => $month]) }}" class="btn btn-sm btn-outline-secondary rounded-pill w-100" title="মুছে দিন"><i class="fa-solid fa-xmark"></i></a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <!-- Salary Payments Table -->
    <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light table-light small text-muted">
                        <tr>
                            <th class="ps-3.5" style="min-width: 150px;">ভাউচার ও তারিখ</th>
                            <th style="min-width: 220px;">কর্মী ও পদবি</th>
                            <th style="min-width: 200px;">কাজের বিবরণ</th>
                            <th class="text-end" style="min-width: 120px;">মূল বেতন</th>
                            <th class="text-end" style="min-width: 100px;">বোনাস / ভাতা</th>
                            <th class="text-end" style="min-width: 90px;">কর্তন</th>
                            <th class="text-end" style="min-width: 130px;">নিট দিতে হবে</th>
                            <th class="text-center" style="width: 100px;">মাধ্যম</th>
                            <th class="text-end pe-3.5" style="width: 120px;">বেতন স্লিপ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($payments as $pay)
                            @php
                                $empType = $pay->employment_type ?? ($pay->employee->employment_type ?? 'monthly');
                            @endphp
                            <tr>
                                <td class="ps-3.5">
                                    <div class="fw-bold text-dark font-monospace small">{{ $pay->slip_no }}</div>
                                    <span class="small text-muted">{{ \App\Support\Bn::text($pay->payment_date ? $pay->payment_date->format('d M, Y') : '') }}</span>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">{{ $pay->employee->name ?? '—' }}</div>
                                    <div class="d-flex align-items-center gap-1.5 mt-0.5">
                                        <span class="small text-muted">{{ $pay->employee->designation ?? '' }}</span>
                                        @if($empType === 'contract_piece')
                                            <span class="badge border px-1.5 py-0" style="font-size: 12px; background-color: #f3e8ff; color: #7e22ce; border-color: #d8b4fe;">কাজ অনুযায়ী</span>
                                        @elseif($empType === 'daily')
                                            <span class="badge border px-1.5 py-0" style="font-size: 12px; background-color: #fef3c7; color: #b45309; border-color: #fde68a;">দৈনিক মজুরি</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @if($pay->work_details)
                                        <div class="small fw-semibold text-dark">{{ $pay->work_details }}</div>
                                    @endif
                                    @if($pay->job_quantity && $pay->rate_per_unit)
                                        <div class="text-muted" style="font-size: 12px;">
                                            {{ (float)$pay->job_quantity }} {{ $pay->rate_unit_name ?: 'Unit' }} × ৳{{ \App\Support\Bn::text(number_format($pay->rate_per_unit, 2)) }}
                                        </div>
                                    @else
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-0.5" style="font-size: 12px;">
                                            {{ \App\Support\Bn::text(\Carbon\Carbon::createFromFormat('Y-m', $pay->salary_month)->format('M Y')) }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end fw-semibold text-muted font-monospace">৳{{ \App\Support\Bn::text(number_format($pay->basic_amount, 2)) }}</td>
                                <td class="text-end fw-semibold text-success font-monospace">
                                    @if(($pay->bonus_amount + $pay->overtime_amount) > 0)
                                        +৳{{ \App\Support\Bn::text(number_format($pay->bonus_amount + $pay->overtime_amount, 2)) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-end fw-semibold text-danger font-monospace">
                                    @if($pay->deduction_amount > 0)
                                        -৳{{ \App\Support\Bn::text(number_format($pay->deduction_amount, 2)) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-end fw-bold text-dark font-monospace fs-6">
                                    ৳{{ \App\Support\Bn::text(number_format($pay->net_paid, 2)) }}
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-light text-muted border px-2 py-0.5 small">
                                        {{ strtoupper($pay->payment_method) }}
                                    </span>
                                </td>
                                <td class="text-end pe-3.5">
                                    <a href="{{ route('admin.accounting.salary.slip', $pay->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 fw-semibold d-inline-flex align-items-center gap-1">
                                        <i class="fa-solid fa-receipt"></i>
                                        <span>স্লিপ</span>
                                    </a>
                                    <div class="d-flex justify-content-end gap-1 mt-1">
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-0" data-salary="{{ json_encode($pay->only(['id', 'employee_id', 'salary_month', 'work_details', 'job_quantity', 'rate_per_unit', 'rate_unit_name', 'basic_amount', 'bonus_amount', 'overtime_amount', 'deduction_amount', 'payment_method', 'trx_reference', 'notes']) + ['payment_date' => $pay->payment_date?->format('Y-m-d')]) }}">সংশোধন</button>
                                        <form method="POST" action="{{ route('admin.accounting.salary.destroy', $pay->id) }}" data-confirm="স্লিপ {{ $pay->slip_no }} মুছবেন? খরচের খাতা থেকেও বাদ যাবে।" onsubmit="return confirm(this.dataset.confirm)">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-0">মুছুন</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-hand-holding-dollar text-muted opacity-50 fs-2 mb-2"></i>
                                    <p class="small mb-0">এ মাসে বেতন বা মজুরি দেওয়ার রেকর্ড নেই।</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($payments->hasPages())
                <div class="p-3 border-top d-flex justify-content-center">
                    {{ $payments->links() }}
                </div>
            @endif
        </div>
    </div>

</div>

<!-- Modal: Pay Salary / Wages -->
<div class="modal fade" id="paySalaryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form action="{{ route('admin.accounting.salary.store') }}" method="POST" class="modal-content rounded-4 border-0 shadow-lg" id="salaryForm">
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="overtime_amount" value="0">
            <div class="modal-header bg-dark text-white border-0 py-3">
                <h5 class="modal-title fw-bold fs-6 d-flex align-items-center gap-2">
                    কর্মী ও কারিগরের বেতন ভাউচার
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-dark">কর্মী বা কারিগর বাছুন *</label>
                        <select name="employee_id" id="modal_employee_id" class="form-select rounded-3 fw-semibold border-primary" required onchange="onEmployeeSelect(this)">
                            <option value="">কর্মী বা কারিগর বাছুন</option>
                            @foreach($employees as $emp)
                                <option value="{{ $emp->id }}" 
                                        data-type="{{ $emp->employment_type ?? 'monthly' }}"
                                        data-rate-type="{{ $emp->salary_rate_type ?? 'monthly' }}"
                                        data-salary="{{ $emp->basic_salary }}"
                                        data-paid="{{ (float) ($paidByEmployee[$emp->id] ?? 0) }}"
                                        data-unit="{{ $emp->rate_unit_name ?: 'Unit' }}">
                                    {{ $emp->name }} ({{ $emp->designation }} — {{ $emp->formatted_rate }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark">কোন মাসের বেতন *</label>
                        <input type="month" name="salary_month" value="{{ $month }}" class="form-control rounded-3" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark">পরিশোধের তারিখ *</label>
                        <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" class="form-control rounded-3" required>
                    </div>

                    <!-- Dynamic Job / Piece-rate / Daily Work Calculation Section -->
                    <div class="col-12" id="pieceRateWorkBox" style="display: none;">
                        <div class="p-3 rounded-4 border" style="background-color: #faf5ff; border-color: #d8b4fe !important;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge" style="background-color: #7e22ce; color: white;">
                                    <i class="fa-solid fa-book-bookmark me-1"></i> প্রেস ও কাজ অনুযায়ী হিসাব
                                </span>
                                <span class="small text-muted" id="pieceRateBoxTitle">বইয়ের নাম ও শেষ হওয়া সংখ্যা লিখুন</span>
                            </div>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-dark">কাজ বা বইয়ের নাম</label>
                                    <input type="text" name="work_details" id="modal_work_details" class="form-control rounded-3">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark" id="modal_qty_label">সংখ্যা</label>
                                    <input type="number" step="0.01" name="job_quantity" id="modal_job_qty" class="form-control rounded-3 font-monospace" oninput="calcPieceRateSubtotal()">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark" id="modal_rate_label">প্রতিটির হার (৳)</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white">৳</span>
                                        <input type="number" step="0.01" name="rate_per_unit" id="modal_rate_per_unit" class="form-control font-monospace" oninput="calcPieceRateSubtotal()">
                                    </div>
                                </div>
                                <input type="hidden" name="rate_unit_name" id="modal_rate_unit_name" value="">
                            </div>
                        </div>
                    </div>

                    <!-- Salary Breakdown Calculation Box -->
                    <div class="col-12">
                        <div class="p-3 bg-light rounded-4 border">
                            <div class="row g-2 align-items-center">
                                <div class="col-sm-3">
                                    <label class="form-label small fw-semibold text-muted mb-1" id="lblBasicSalaryTitle">মূল বেতন বা মজুরি (৳)</label>
                                    <input type="number" step="0.01" name="basic_amount" id="modal_basic_salary" class="form-control rounded-3 font-monospace fw-bold" required oninput="calcNetSalary()">
                                </div>
                                <div class="col-sm-3">
                                    <label class="form-label small fw-semibold text-success mb-1">+ বোনাস বা বাড়তি সময় (৳)</label>
                                    <input type="number" step="0.01" name="bonus_amount" id="modal_bonus" value="0" class="form-control rounded-3 font-monospace" oninput="calcNetSalary()">
                                </div>
                                <div class="col-sm-3">
                                    <label class="form-label small fw-semibold text-danger mb-1">- কাটা বা অগ্রিম (৳)</label>
                                    <input type="number" step="0.01" name="deduction_amount" id="modal_deduction" value="0" class="form-control rounded-3 font-monospace" oninput="calcNetSalary()">
                                </div>
                                <div class="col-sm-3">
                                    <label class="form-label small fw-bold text-dark mb-1">= হাতে পাবেন (৳)</label>
                                    <div class="p-2 bg-white rounded-3 border fw-bold text-success fs-5 text-end font-monospace" id="lblNetSalary">
                                        ৳0.00
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-dark">মাধ্যম *</label>
                        <select name="payment_method" class="form-select rounded-3" required>
                            <option value="cash">নগদ টাকা</option>
                            <option value="bkash">bKash</option>
                            <option value="nagad">নগদ</option>
                            <option value="rocket">রকেট</option>
                            <option value="bank">ব্যাংক ট্রান্সফার</option>
                            <option value="cheque">চেক</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">লেনদেন বা চেক নম্বর</label>
                        <input type="text" name="trx_reference" class="form-control rounded-3" placeholder="TrxID বা চেক নম্বর">
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold text-muted">বিশেষ নোট / সূত্র</label>
                        <textarea name="notes" class="form-control rounded-3" rows="2"></textarea>
                    </div>
                    <div class="col-12" id="salaryAgain" hidden>
                        <div class="alert alert-warning rounded-3 mb-0 py-2">
                            <div id="salaryAgainText" class="small"></div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="confirm_again" value="1" id="confirmAgain">
                                <label class="form-check-label fw-semibold" for="confirmAgain">একই মাসে আবার দিচ্ছি</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-top p-3">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">বাতিল</button>
                <button type="submit" class="btn btn-success rounded-pill px-5 fw-bold shadow-sm">
                    বেতন দেওয়া নিশ্চিত করুন
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script src="{{ asset('js/extracted/admin-accounting-salary-index.js') }}"></script>
@php $salaryOld = session('error') || $errors->any() ? collect(session()->getOldInput())->except(['_token', '_method'])->all() : null; @endphp
<script>
(function () {
    const form = document.getElementById('salaryForm'), modalEl = document.getElementById('paySalaryModal');
    if (!form || !modalEl) return;
    const storeUrl = form.action, pick = form.elements.employee_id, again = document.getElementById('salaryAgain'), month = @json($month);
    const title = modalEl.querySelector('.modal-title'), titleText = title.textContent;
    function warn() {
        const paid = Number(pick.selectedOptions[0]?.dataset.paid || 0);
        const show = form.elements._method.value === 'POST' && paid > 0 && form.elements.salary_month.value === month;
        again.hidden = !show && !@json((bool) session('salary_again'));
        document.getElementById('salaryAgainText').textContent = paid > 0 ? 'এই মাসে আগেই ৳' + paid.toLocaleString('en-IN') + ' দেওয়া হয়েছে।' : 'এই মাসে আগেই টাকা দেওয়া হয়েছে।';
    }
    function fill(d) {
        Object.keys(d).forEach(k => { const el = form.elements[k]; if (el && k !== '_method' && k !== '_token' && el.type !== 'checkbox') el.value = d[k] ?? ''; });
        if (typeof calcNetSalary === 'function') calcNetSalary();
        warn();
    }
    pick.addEventListener('change', warn);
    form.elements.salary_month.addEventListener('change', warn);
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-salary]');
        if (!b) return;
        const d = JSON.parse(b.dataset.salary);
        if (![...pick.options].some(o => o.value === String(d.employee_id))) pick.add(new Option('কর্মী #' + d.employee_id, d.employee_id));
        pick.value = d.employee_id;
        if (typeof onEmployeeSelect === 'function') onEmployeeSelect(pick);
        form.action = @json(url('/admin/accounting/salary')) + '/' + d.id;
        form.elements._method.value = 'PUT';
        title.textContent = 'বেতনের স্লিপ সংশোধন';
        fill(d);
        pick.disabled = true;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
    modalEl.addEventListener('hidden.bs.modal', () => { form.action = storeUrl; form.elements._method.value = 'POST'; pick.disabled = false; title.textContent = titleText; form.reset(); warn(); });
    const old = {!! \Illuminate\Support\Js::from($salaryOld) !!};
    if (old && old.salary_month) { fill(old); bootstrap.Modal.getOrCreateInstance(modalEl).show(); }
})();
</script>
@endpush
@endsection

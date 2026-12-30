@extends('layouts.admin')

@section('title', 'মুদ্রা')
@section('heading', 'মুদ্রা')

@section('breadcrumb')
    <li class="breadcrumb-item active">মুদ্রা</li>
@endsection

@section('actions')
    <form action="{{ route('admin.currencies.sync') }}" method="POST">
        @csrf
        <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold">
            আজকের দর আনুন
        </button>
    </form>
@endsection

@section('content')
<div class="d-flex flex-column gap-4">

    <!-- Overview Hero Banner -->
    <div class="card border-0 shadow-sm rounded-4 bg-white">
        <div class="card-body p-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1">বিদেশি ক্রেতার জন্য দাম</h5>
                <p class="text-muted small mb-0">ক্রেতা সাইটের নিচে মুদ্রা বাছলে পাশে আনুমানিক দাম দেখেন। টাকা কাটা হয় সব সময় বাংলাদেশি টাকায়।</p>
            </div>
            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#addCurrencyModal">
                নতুন মুদ্রা
            </button>
        </div>
    </div>

    <!-- Currency Rates Table -->
    <div class="adm-card bg-white">
        <div class="adm-card__head">
            <h6 class="mb-0 fw-bold">চালু মুদ্রা</h6>
        </div>
        <div class="adm-card__body p-0">
            <div class="table-responsive">
                <table class="table adm-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">কোড</th>
                            <th>নাম</th>
                            <th>চিহ্ন</th>
                            <th>১ এককে কত টাকা</th>
                            <th>অবস্থা</th>
                            <th>শেষ দর</th>
                            <th class="text-end pe-3">কাজ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($currencies as $curr)
                            <tr>
                                <td class="ps-3">
                                    <span class="badge {{ $curr->is_default ? 'bg-primary' : 'bg-light text-dark border' }} fw-bold font-monospace px-2.5 py-1">
                                        {{ $curr->code }}
                                        @if($curr->is_default) (মূল) @endif
                                    </span>
                                </td>
                                <td class="fw-semibold text-dark">{{ $curr->name }}</td>
                                <td class="fs-5 fw-bold text-primary">{{ $curr->symbol }}</td>
                                <td class="font-monospace fw-bold">{{ $curr->exchange_rate_to_bdt }}</td>
                                <td>
                                    @if($curr->is_active)
                                        <span class="pill pill--ok">চালু</span>
                                    @else
                                        <span class="pill pill--pending">বন্ধ</span>
                                    @endif
                                </td>
                                <td class="small text-muted">
                                    {{ \App\Support\Bn::text($curr->last_synced_at ? $curr->last_synced_at->locale('bn')->diffForHumans() : '—') }}
                                </td>
                                <td class="text-end pe-3">
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-1"
                                            onclick="openEditCurrencyModal({{ $curr->id }}, '{{ $curr->code }}', '{{ addslashes($curr->name) }}', '{{ $curr->symbol }}', {{ $curr->exchange_rate_to_bdt }}, {{ $curr->is_active ? 1 : 0 }})">
                                        বদলান
                                    </button>
                                    @unless($curr->is_default || $curr->code === 'BDT')
                                        <form method="POST" action="{{ route('admin.currencies.destroy', $curr) }}" class="d-inline" data-confirm="{{ $curr->code }} মুছবেন?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger rounded-pill px-2.5 py-1">মুছুন</button></form>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- Modal: Add Currency -->
<div class="modal fade" id="addCurrencyModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white py-2.5">
                <h6 class="modal-title fw-bold text-white mb-0">নতুন মুদ্রা</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form action="{{ route('admin.currencies.store') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">কোড (যেমন USD)</label>
                        <input type="text" name="code" aria-label="কোড" class="form-control text-uppercase" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">নাম</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">চিহ্ন</label>
                            <input type="text" name="symbol" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">১ এককে কত টাকা</label>
                            <input type="number" step="0.0001" name="exchange_rate_to_bdt" class="form-control" required>
                        </div>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="addIsActive" checked>
                        <label class="form-check-label small" for="addIsActive">সাইটে দেখাবে</label>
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

<!-- Modal: Edit Currency -->
<div class="modal fade" id="editCurrencyModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white py-2.5">
                <h6 class="modal-title fw-bold text-white mb-0">মুদ্রা বদলান</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="editCurrencyForm" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">কোড</label>
                        <input type="text" id="editCode" class="form-control text-uppercase bg-light" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">নাম</label>
                        <input type="text" id="editName" name="name" class="form-control" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">চিহ্ন</label>
                            <input type="text" id="editSymbol" name="symbol" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">১ এককে কত টাকা</label>
                            <input type="number" step="0.0001" id="editRate" name="exchange_rate_to_bdt" class="form-control fw-bold" required>
                        </div>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editIsActive">
                        <label class="form-check-label small" for="editIsActive">সাইটে দেখাবে</label>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-sm btn-primary">হালনাগাদ করুন</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function openEditCurrencyModal(id, code, name, symbol, rate, isActive) {
    document.getElementById('editCurrencyForm').action = "/admin/currencies/" + id;
    document.getElementById('editCode').value = code;
    document.getElementById('editName').value = name;
    document.getElementById('editSymbol').value = symbol;
    document.getElementById('editRate').value = rate;
    document.getElementById('editIsActive').checked = isActive === 1;

    bootstrap.Modal.getOrCreateInstance(document.getElementById('editCurrencyModal')).show();
}
</script>
@endpush
@endsection

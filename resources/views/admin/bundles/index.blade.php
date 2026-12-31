@extends('layouts.admin')

@section('title', 'প্যাকেজ ও প্রি-অর্ডার')
@section('heading', 'প্যাকেজ')

@section('breadcrumb')
    <li class="breadcrumb-item active">প্যাকেজ</li>
@endsection

@section('actions')
    <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#createBundleModal">
        নতুন প্যাকেজ
    </button>
@endsection

@section('content')
<div class="d-flex flex-column gap-4">

    <!-- KPI Summary Hero Cards -->
    <div class="row g-3">
        <div class="col-12 col-sm-6">
            <div class="kpi" style="--bar: #0066cc;">
                <div class="kpi__icon bg-primary-subtle text-primary"><i class="fa-solid fa-boxes-stacked"></i></div>
                <p class="kpi__label">চালু প্যাকেজ</p>
                <h3 class="kpi__value text-dark">{{ \App\Support\Bn::text(number_format($activeBundlesCount)) }}</h3>
                <p class="kpi__foot text-muted">সাইটের “প্যাকেজ” পাতায় দেখা যায়</p>
            </div>
        </div>
        <div class="col-12 col-sm-6">
            <div class="kpi" style="--bar: #ff6b35;">
                <div class="kpi__icon bg-warning-subtle text-warning"><i class="fa-solid fa-hourglass-half"></i></div>
                <p class="kpi__label">ডেলিভারি বাকি প্রি-অর্ডার</p>
                <h3 class="kpi__value text-dark">{{ \App\Support\Bn::text(number_format($totalPreOrdersCount + \App\Support\PreOrders::money()['open'])) }}</h3>
                <p class="kpi__foot text-muted"><a href="{{ route('admin.accounting.pre-orders.index') }}">কারা অপেক্ষায়, দেখুন</a></p>
            </div>
        </div>
    </div>

    <!-- Book Bundles Grid -->
    <div class="adm-card bg-white">
        <div class="adm-card__head">
            <h6 class="mb-0 fw-bold">বইয়ের প্যাকেজ</h6>
        </div>
        <div class="adm-card__body">
            <div class="row g-3">
                @forelse($bundles as $bundle)
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="p-3.5 border rounded-4 bg-light h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h6 class="fw-bold text-dark mb-0">{{ $bundle->title }}</h6>
                                    <span class="badge bg-danger rounded-pill">@bn($bundle->discount_percent)% ছাড়</span>
                                </div>
                                <p class="text-muted small mb-2">{{ $bundle->description }}</p>
                                
                                <!-- Included Books -->
                                <div class="mb-3">
                                    <div class="small fw-semibold text-muted mb-1">যা আছে</div>
                                    <ul class="list-unstyled small mb-0 ps-1">
                                        @foreach($bundle->items as $bi)
                                            <li>{{ $bi->book->title ?? 'মুছে ফেলা বই' }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                <div>
                                    <span class="text-decoration-line-through text-muted small">৳{{ \App\Support\Bn::text(number_format($bundle->regular_price, 0)) }}</span>
                                    <h5 class="fw-bold text-primary mb-0">৳{{ \App\Support\Bn::text(number_format($bundle->bundle_price, 0)) }}</h5>
                                </div>
                                <span class="badge {{ $bundle->is_active ? 'bg-success' : 'bg-secondary' }} rounded-pill">
                                    {{ $bundle->is_active ? 'চালু' : 'বন্ধ' }}
                                </span>
                            </div>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <a class="btn btn-sm btn-primary" href="{{ route('admin.bundles.index', ['edit' => $bundle->id]) }}">বদলান</a>
                                <form method="POST" action="{{ route('admin.bundles.toggle', $bundle->id) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $bundle->is_active ? 'বন্ধ করুন' : 'চালু করুন' }}</button></form>
                                <form method="POST" action="{{ route('admin.bundles.destroy', $bundle->id) }}" data-confirm="প্যাকেজটি মুছবেন?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">মুছুন</button></form>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-center py-4 text-muted small">এখনো কোনো প্যাকেজ নেই।</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- An old list that the shop no longer writes to: shown only while something is left in it. --}}
    @if($preOrders->isNotEmpty())
    <div class="adm-card bg-white">
        <div class="adm-card__head">
            <h6 class="mb-0 fw-bold">আগের প্রি-অর্ডার তালিকা</h6>
        </div>
        <div class="adm-card__body p-0">
            <div class="table-responsive">
                <table class="table adm-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">বই</th>
                            <th>ক্রেতা</th>
                            <th>কপি</th>
                            <th>অবস্থা</th>
                            <th class="text-end pe-3">বদলান</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($preOrders as $po)
                            <tr>
                                <td class="ps-3 fw-semibold text-dark">{{ $po->book->title ?? 'Book' }}</td>
                                <td>
                                    <div>{{ $po->customer_name }}</div>
                                    <small class="text-muted">{{ $po->customer_phone }}</small>
                                </td>
                                <td class="fw-bold">{{ \App\Support\Bn::text($po->quantity) }}</td>
                                <td>
                                    <span class="pill {{ $po->status === 'confirmed' ? 'pill--ok' : 'pill--pending' }}">
                                        {{ ['registered' => 'নতুন', 'confirmed' => 'নিশ্চিত', 'converted_to_order' => 'অর্ডার হয়েছে', 'cancelled' => 'বাতিল'][$po->status] ?? $po->status }}
                                    </span>
                                </td>
                                <td class="text-end pe-3">
                                    <form action="{{ route('admin.bundles.pre-orders.status', $po->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" aria-label="অবস্থা" class="form-select form-select-sm d-inline-block w-auto" onchange="this.form.submit()">
                                            <option value="registered" {{ $po->status === 'registered' ? 'selected' : '' }}>নতুন</option>
                                            <option value="confirmed" {{ $po->status === 'confirmed' ? 'selected' : '' }}>নিশ্চিত</option>
                                            <option value="converted_to_order" {{ $po->status === 'converted_to_order' ? 'selected' : '' }}>অর্ডার হয়েছে</option>
                                            <option value="cancelled" {{ $po->status === 'cancelled' ? 'selected' : '' }}>বাতিল</option>
                                        </select>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

</div>

<!-- Modal: Create Bundle -->
<div class="modal fade" id="createBundleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-primary text-white py-2.5">
                <h6 class="modal-title fw-bold text-white mb-0">{{ $edit ? 'প্যাকেজ বদলান' : 'নতুন প্যাকেজ' }}</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form action="{{ $edit ? route('admin.bundles.update', $edit->id) : route('admin.bundles.store') }}" method="POST">
                @csrf @if($edit) @method('PUT') @endif
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="bnT">নাম</label>
                        <input type="text" id="bnT" name="title" class="form-control" value="{{ old('title', $edit?->title) }}" required>
                    </div>
                    <div class="mb-3">
                        @php $picked = array_map('intval', (array) old('book_ids', $edit?->items->pluck('book_id')->all() ?? [])); @endphp
                        <label class="form-label small fw-semibold" for="bnFind">বই বাছুন (অন্তত ২টি)</label>
                        <input type="search" id="bnFind" class="form-control mb-2" placeholder="নাম লিখে খুঁজুন" autocomplete="off">
                        <div class="border rounded-3 p-2" id="bnBooks" style="max-height:240px;overflow:auto">
                            @foreach($books->sortByDesc(fn ($b) => in_array($b->id, $picked, true)) as $b)
                                <label class="d-flex align-items-center gap-2 py-1" data-t="{{ mb_strtolower($b->title) }}"><input type="checkbox" name="book_ids[]" value="{{ $b->id }}" data-price="{{ \App\Support\CartQuote::bookPrice($b) }}" @checked(in_array($b->id, $picked, true))><span class="flex-fill">{{ $b->title }}</span><small>৳@bn(\App\Support\CartQuote::bookPrice($b))</small></label>
                            @endforeach
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <span class="form-label small fw-semibold d-block">আলাদা কিনলে</span>
                            <div class="form-control bg-light fw-bold" id="bnSum">৳০</div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold" for="bnP">প্যাকেজের দাম (৳)</label>
                            <input type="number" step="0.01" min="1" id="bnP" name="bundle_price" class="form-control fw-bold" value="{{ old('bundle_price', $edit?->bundle_price) }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="bnD">কথা</label>
                        <textarea name="description" id="bnD" rows="2" class="form-control">{{ old('description', $edit?->description) }}</textarea>
                        <label class="d-flex align-items-center gap-2 mt-3"><input type="checkbox" name="is_active" value="1" @checked($edit?->is_active ?? true)> সাইটে দেখাবে</label>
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
@endsection
@push('scripts')
<script>
(function () {
    var box = document.getElementById('bnBooks'), sum = document.getElementById('bnSum');
    function bn(n) { return String(Math.round(n)).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); }
    function add() { var t = 0; box.querySelectorAll('input:checked').forEach(function (i) { t += parseFloat(i.dataset.price) || 0; }); sum.textContent = '৳' + bn(t); }
    box.addEventListener('change', add); add();
    document.getElementById('bnFind').addEventListener('input', function () { var q = this.value.trim().toLowerCase(); box.querySelectorAll('label').forEach(function (l) { l.classList.toggle('d-none', q !== '' && l.dataset.t.indexOf(q) < 0); }); });
    @if($edit || $errors->any()) window.addEventListener('load', function () { bootstrap.Modal.getOrCreateInstance(document.getElementById('createBundleModal')).show(); }); @endif
})();
</script>
@endpush

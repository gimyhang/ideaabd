@extends('layouts.admin')

@php
    $types = \App\Models\Product::TYPES;
    $typeLabel = $types[$type] ?? ucfirst($type);
    $typeTone = ['electronics' => 'info', 'stationery' => 'success', 'appliance' => 'warning', 'grocery' => 'fresh'];
    $bn = \App\Models\Product::TYPE_LABELS_BN;
    $trash = request('status') === 'trash';
@endphp

@section('title', $bn[$type])
@section('heading', $bn[$type])
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.index') }}">পণ্য</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $bn[$type] }}</li>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">
@endpush

@section('actions')
    <div class="pr-actions">
        <a href="{{ route('admin.products.create', ['type' => $type]) }}" class="btn btn-primary pr-btn">নতুন পণ্য</a>
        <button type="button" class="btn btn-outline-secondary pr-btn" data-bs-toggle="modal" data-bs-target="#categoryManageModal">ক্যাটাগরি</button>
        <a href="{{ route('admin.products.export', ['type' => $type]) }}" class="btn btn-outline-secondary pr-btn" data-no-loading>CSV নামান</a>
        <button type="button" class="btn btn-outline-secondary pr-btn" data-bs-toggle="modal" data-bs-target="#prImport">CSV তুলুন</button>
    </div>
@endsection

@section('content')
@php
    $base = route('admin.products.' . $type);
    $kpis = [
        ['মোট',      $counts['total'],      $base,                              !request()->hasAny(['status', 'stock', 'category_id']), 'primary'],
        ['দোকানে আছে',     $counts['active'],     $base . '?status=active',           request('status') === 'active', 'success'],
        ['স্টক কম',        $counts['low_stock'],  $base . '?stock=low',               request('stock') === 'low', 'danger'],
        ['ক্যাটাগরি', $counts['categories'], '#',                                false, 'warning'],
    ];
    $advActive = request()->filled('status') || request()->filled('stock');
@endphp

<div class="d-flex flex-column gap-3">

    {{-- Type switch: each family has its own page --}}
    <nav class="pr-chips" aria-label="পণ্যের ধরন">
        <a class="pr-chip" href="{{ route('admin.products.index') }}">সব ধরন</a>
        @foreach($bn as $tKey => $tLabel)
            <a class="pr-chip {{ $type === $tKey ? 'is-active' : '' }}" href="{{ route('admin.products.' . $tKey) }}">{{ $tLabel }}</a>
        @endforeach
    </nav>

    {{-- KPI strip --}}
    <div class="pr-kpis pr-kpis--4">
        @foreach($kpis as [$kLabel, $kValue, $kUrl, $kActive, $kTone])
            <a href="{{ $kUrl }}" @if($kUrl === '#') data-bs-toggle="modal" data-bs-target="#categoryManageModal" @endif class="pr-kpi pr-kpi--{{ $kTone }} {{ $kActive ? 'is-active' : '' }}">
                <span class="pr-kpi__label">{{ $kLabel }}</span>
                <span class="pr-kpi__value">@bn($kValue)</span>
            </a>
        @endforeach
    </div>

    {{-- Toolbar --}}
    <div class="adm-card p-3">
        <form action="{{ $base }}" method="GET" id="prFilterForm" role="search" class="d-flex flex-column gap-2">
            @if(request('category_id'))<input type="hidden" name="category_id" value="{{ request('category_id') }}">@endif
            <div class="pr-searchrow">
                <div class="pr-search">
                    <input type="search" name="q" id="prSearch" value="{{ request('q') }}" class="form-control pr-search__input"
                           placeholder="নাম, ব্র্যান্ড, মডেল বা SKU" autocomplete="off" enterkeyhint="search" aria-label="পণ্য খুঁজুন">
                    <button type="submit" class="btn btn-primary pr-search__go">খুঁজুন</button>
                </div>
                <select name="status" class="form-select pr-tool pr-tool--select" onchange="this.form.submit()" aria-label="অবস্থা">
                    <option value="">সব অবস্থা</option>
                    <option value="active" @selected(request('status') === 'active')>দোকানে আছে</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>লুকানো</option>
                    <option value="trash" @selected($trash)>ট্র্যাশ ({{ $counts['trash'] }})</option>
                </select>
                <select name="stock" class="form-select pr-tool pr-tool--select" onchange="this.form.submit()" aria-label="স্টক">
                    <option value="">সব স্টক</option>
                    <option value="low" @selected(request('stock') === 'low')>স্টক কম</option>
                    <option value="expiring" @selected(request('stock') === 'expiring')>মেয়াদ শেষের পথে ({{ $counts['expiring'] }})</option>
                </select>
                <div class="pr-view" role="group" aria-label="দেখার ধরন">
                    <button type="button" class="pr-view__btn" data-view="grid">কার্ড</button>
                    <button type="button" class="pr-view__btn" data-view="table">তালিকা</button>
                </div>
            </div>

            {{-- Category: filter within this family --}}
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <select class="form-select pr-tool pr-tool--select w-auto" aria-label="ক্যাটাগরি" onchange="window.location = this.value">
                    <option value="{{ $base . (request('q') ? '?q=' . urlencode(request('q')) : '') }}">সব ক্যাটাগরি</option>
                    @foreach($categories as $cat)
                        <option value="{{ $base . '?category_id=' . $cat->id . (request('q') ? '&q=' . urlencode(request('q')) : '') }}" @selected((string) request('category_id') === (string) $cat->id)>{{ $cat->name }} ({{ $cat->products_count }})</option>
                    @endforeach
                </select>
                <span class="pr-count">@bn($products->total())টি পণ্য</span>
            </div>
        </form>
    </div>

    {{-- Products --}}
    @if($products->isEmpty())
        <div class="adm-card pr-empty">
            <div class="pr-empty__title">কোনো পণ্য নেই</div>
            <p class="text-muted mb-3">এই ভাগে বা এই খোঁজে কিছু পাওয়া যায়নি।</p>
            <a href="{{ route('admin.products.create', ['type' => $type]) }}" class="btn btn-primary pr-btn">নতুন পণ্য</a>
        </div>
    @else
        @php
            $statusQ = fn ($p) => $p->stock <= 0 ? ['স্টক শেষ', 'danger'] : ($p->isLow() ? ['কম', 'warning'] : ['আছে', 'success']);
        @endphp

        {{-- the same change for every ticked product --}}
        <form method="POST" action="{{ route('admin.products.bulk') }}" class="pr-bulk adm-card" id="prBulk" hidden>
            @csrf
            <b><span id="prBulkCount">০</span>টি বাছা হয়েছে</b>
            <select name="action" class="form-select pr-tool--select w-auto" aria-label="কী করবেন" required>
                @if($trash)
                    <option value="restore">ফিরিয়ে আনুন</option>
                @else
                    <option value="show">দোকানে দেখান</option>
                    <option value="hide">লুকান</option>
                    <option value="feature">বিশেষ পণ্য করুন</option>
                    <option value="unfeature">বিশেষ থেকে নামান</option>
                    <option value="price" data-value="দাম কত % বাড়বে (কমাতে −)">দাম % বদলান</option>
                    <option value="offer" data-value="ছাড় কত %">ছাড় দিন</option>
                    <option value="offer_off">ছাড় তুলে নিন</option>
                    <option value="stock" data-value="স্টক কতটি">স্টক বসান</option>
                    <option value="category" data-value="cat">ক্যাটাগরি বদলান</option>
                    <option value="delete">ট্র্যাশে দিন</option>
                @endif
            </select>
            <input type="number" step="any" name="value" class="form-control w-auto" id="prBulkNum" hidden disabled aria-label="সংখ্যা">
            <select name="value" class="form-select w-auto" id="prBulkCat" hidden disabled aria-label="নতুন ক্যাটাগরি">
                @foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
            </select>
            <button type="submit" class="btn btn-primary pr-btn">করুন</button>
            <button type="button" class="btn btn-outline-secondary pr-btn" id="prBulkNone">বাছাই মুছুন</button>
        </form>

        {{-- Grid view --}}
        <div class="pr-grid" id="prGrid">
            @foreach($products as $prod)
                @php [$sLabel, $sTone] = $statusQ($prod); $specs = collect($prod->specifications ?? [])->take(3); @endphp
                <article class="pr-card {{ $prod->is_active ? '' : 'is-hidden' }}">
                    <label class="pr-tick"><input type="checkbox" data-pr-id="{{ $prod->id }}" aria-label="{{ $prod->title }} বাছুন"></label>
                    <a href="{{ route('admin.products.edit', $prod->id) }}" class="pr-card__media" aria-label="{{ $prod->title }} সম্পাদনা">
                        <img src="{{ $prod->image_url }}" alt="" loading="lazy" decoding="async"
                             onerror="this.onerror=null;this.src='https://placehold.co/400x400/f1f5f9/64748b?text={{ rawurlencode(mb_substr($prod->title, 0, 1)) }}';">
                        @if($prod->category)<span class="pr-tag pr-tag--{{ $typeTone[$prod->type] ?? 'info' }}">{{ $prod->category->name }}</span>@endif
                        @if($prod->discount_percent)<span class="pr-off">-@bn($prod->discount_percent)%</span>@endif
                        @unless($prod->is_active)<span class="pr-hidden">লুকানো</span>@endunless
                    </a>
                    <div class="pr-card__body">
                        <div class="pr-card__meta">{{ $prod->brand ?: ($prod->category?->name ?? '—') }}@if($prod->model) · {{ $prod->model }}@endif</div>
                        <a href="{{ route('admin.products.edit', $prod->id) }}" class="pr-card__title" title="{{ $prod->title }}">{{ $prod->title }}</a>
                        @if($specs->isNotEmpty())
                            <ul class="pr-specs">
                                @foreach($specs as $sk => $sv)
                                    <li><span>{{ $sk }}</span><b>{{ $sv }}</b></li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="pr-card__price">
                            <strong>৳@bn($prod->final_price)</strong>
                            @if($prod->discount_percent)<s>৳@bn($prod->price)</s>@endif
                        </div>
                        <div class="pr-card__row">
                            <span class="pr-pill pr-pill--{{ $sTone }}">{{ $sLabel }}@if($prod->stock > 0) · @bn($prod->stock)@endif</span>
                            @if($prod->sku)<span class="pr-sku">{{ $prod->sku }}</span>@endif
                        </div>
                    </div>
                    <div class="pr-card__foot">
                    @if($trash)
                        @include('admin.products._trash', ['prod' => $prod])
                    @else
                        <a href="{{ route('admin.products.edit', $prod->id) }}" class="btn btn-primary pr-act">সম্পাদনা</a>
                        <a href="{{ route('admin.products.stock', $prod->id) }}" class="btn btn-outline-secondary pr-act">স্টক</a>
                        <form action="{{ route('admin.products.toggle-status', $prod->id) }}" method="POST" class="pr-flex">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary pr-act w-100">{{ $prod->is_active ? 'লুকান' : 'দেখান' }}</button>
                        </form>
                        <form action="{{ route('admin.products.destroy', $prod->id) }}" method="POST" data-confirm="পণ্যটি ট্র্যাশে রাখবেন? পরে ফেরানো যাবে।">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger pr-act">মুছুন</button>
                        </form>
                    @endif
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Table view --}}
        <div class="adm-card p-0 overflow-hidden d-none" id="prTableWrap">
            <div class="table-responsive">
                <table class="table align-middle mb-0 pr-table">
                    <thead>
                        <tr>
                            <th class="ps-3"><input type="checkbox" id="prAll" aria-label="সব বাছুন"></th>
                            <th>পণ্য</th>
                            <th>ক্যাটাগরি</th>
                            <th class="text-end">দাম</th>
                            <th class="text-center">স্টক</th>
                            <th class="text-center">অবস্থা</th>
                            <th class="text-end pe-3">কাজ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($products as $prod)
                            @php [$sLabel, $sTone] = $statusQ($prod); @endphp
                            <tr>
                                <td class="ps-3"><input type="checkbox" data-pr-id="{{ $prod->id }}" aria-label="{{ $prod->title }} বাছুন"></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="{{ $prod->image_url }}" alt="" width="46" height="46" loading="lazy" class="pr-thumb"
                                             onerror="this.onerror=null;this.src='https://placehold.co/100x100/f1f5f9/64748b?text=%20';">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.products.edit', $prod->id) }}" class="pr-t-title">{{ $prod->title }}</a>
                                            <div class="pr-t-sub">{{ $prod->brand }}@if($prod->brand && $prod->sku) · @endif{{ $prod->sku }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-muted">{{ $prod->category?->name ?? '—' }}</td>
                                <td class="text-end">
                                    <strong>৳@bn($prod->final_price)</strong>
                                    @if($prod->discount_percent)<div class="pr-t-sub"><s>৳@bn($prod->price)</s> -@bn($prod->discount_percent)%</div>@endif
                                </td>
                                <td class="text-center"><span class="pr-pill pr-pill--{{ $sTone }}">{{ $sLabel }}@if($prod->stock > 0) · @bn($prod->stock)@endif</span></td>
                                <td class="text-center">
                                    <form action="{{ route('admin.products.toggle-status', $prod->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="pr-pill pr-pill--{{ $prod->is_active ? 'success' : 'muted' }} pr-pill--btn" title="চাপলে বদলাবে">{{ $prod->is_active ? 'দোকানে আছে' : 'লুকানো' }}</button>
                                    </form>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-inline-flex gap-1">
                                    @if($trash)
                                        @include('admin.products._trash', ['prod' => $prod])
                                    @else
                                        <a href="{{ route('admin.products.edit', $prod->id) }}" class="btn btn-primary pr-act">সম্পাদনা</a>
                                        <a href="{{ route('admin.products.stock', $prod->id) }}" class="btn btn-outline-secondary pr-act">স্টক</a>
                                        <form action="{{ route('admin.products.destroy', $prod->id) }}" method="POST" data-confirm="পণ্যটি ট্র্যাশে রাখবেন? পরে ফেরানো যাবে।">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger pr-act">মুছুন</button>
                                        </form>
                                    @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($products->hasPages())
            <div class="d-flex justify-content-center">{{ $products->links() }}</div>
        @endif
    @endif
</div>

{{-- Categories modal --}}
<div class="modal fade" id="categoryManageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">ক্যাটাগরি</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body">
                <form action="{{ route('admin.products.categories.store') }}" method="POST" class="row g-2 p-3 rounded-3 bg-light border mb-3">
                    @csrf
                    <input type="hidden" name="type" value="{{ $type }}">
                    <div class="col-12 col-md-3">
                        <label class="pr-label">ধরন</label>
                        <div class="form-control bg-white fw-bold">{{ $bn[$type] }}</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="pr-label" for="prCatName">নাম</label>
                        <input type="text" name="name" id="prCatName" class="form-control" required>
                    </div>
                    <div class="col-12 col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary pr-btn w-100">যোগ করুন</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>নাম</th><th class="text-center">পণ্য</th><th class="text-end">কাজ</th></tr></thead>
                        <tbody>
                            @foreach($categories as $cat)
                                <tr>
                                    <td class="fw-semibold">{{ $cat->name }}</td>
                                    <td class="text-center">{{ $cat->products_count }}</td>
                                    <td class="text-end">
                                        <form action="{{ route('admin.products.categories.destroy', $cat->id) }}" method="POST" class="d-inline" data-confirm="এই ক্যাটাগরি মুছে ফেলবেন?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger pr-act">মুছুন</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- CSV upload --}}
<div class="modal fade" id="prImport" tabindex="-1" aria-labelledby="prImportT" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content rounded-4 border-0" method="POST" action="{{ route('admin.products.import') }}" enctype="multipart/form-data">
            @csrf
            <div class="modal-header"><h5 class="modal-title fw-bold" id="prImportT">CSV থেকে পণ্য তুলুন</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button></div>
            <div class="modal-body">
                <p>আগে “CSV নামান” থেকে তালিকাটি নিন, Excel-এ বদলান, তারপর “CSV UTF-8” হিসেবে সেভ করে এখানে দিন।</p>
                <ul class="small text-muted"><li>id বা SKU মিললে পুরনো পণ্যটি বদলাবে; খালি ঘরে হাত পড়বে না।</li><li>না মিললে নতুন পণ্য হবে। তখন type, title ও price লাগবে।</li></ul>
                <input type="file" name="sheet" class="form-control" accept=".csv,text/csv" required aria-label="CSV ফাইল">
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary pr-btn">তুলুন</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // tick products, then one change for all of them (a product is on the page twice: as a card and as a row)
    var bulk = document.getElementById('prBulk'), picked = {};
    if (bulk) {
        var bn = function (n) { return String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
        var boxes = [].slice.call(document.querySelectorAll('[data-pr-id]')), all = document.getElementById('prAll');
        var num = document.getElementById('prBulkNum'), cat = document.getElementById('prBulkCat'), act = bulk.elements.action;
        var draw = function () {
            var n = Object.keys(picked).length;
            bulk.hidden = n === 0;
            document.getElementById('prBulkCount').textContent = bn(n);
            boxes.forEach(function (b) { b.checked = !!picked[b.dataset.prId]; });
            if (all) all.checked = n > 0 && boxes.every(function (b) { return picked[b.dataset.prId]; });
        };
        var set = function (id, on) { if (on) picked[id] = 1; else delete picked[id]; };
        boxes.forEach(function (b) { b.addEventListener('change', function () { set(b.dataset.prId, b.checked); draw(); }); });
        if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { set(b.dataset.prId, all.checked); }); draw(); });
        document.getElementById('prBulkNone').addEventListener('click', function () { picked = {}; draw(); });
        var ask = function () {
            var v = act.selectedOptions[0].dataset.value || '';
            cat.hidden = cat.disabled = v !== 'cat';
            num.hidden = num.disabled = !v || v === 'cat';
            num.required = !num.disabled; num.placeholder = v;
        };
        act.addEventListener('change', ask); ask();
        bulk.addEventListener('submit', function () {
            bulk.querySelectorAll('[name="ids[]"]').forEach(function (i) { i.remove(); });
            Object.keys(picked).forEach(function (id) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = id; bulk.appendChild(i); });
        });
    }

    // Grid / Table toggle (remembered per browser; defaults to grid on phones, table on desktop)
    var grid = document.getElementById('prGrid'), table = document.getElementById('prTableWrap');
    var btns = document.querySelectorAll('.pr-view__btn');
    function apply(v) {
        if (grid) grid.classList.toggle('d-none', v !== 'grid');
        if (table) table.classList.toggle('d-none', v !== 'table');
        btns.forEach(function (b) { b.classList.toggle('is-active', b.dataset.view === v); });
        try { localStorage.setItem('pr-view', v); } catch (e) {}
    }
    var saved = null; try { saved = localStorage.getItem('pr-view'); } catch (e) {}
    apply(saved || 'grid');
    btns.forEach(function (b) { b.addEventListener('click', function () { apply(b.dataset.view); }); });

    // Search: "/" focuses, auto-search after typing stops
    var input = document.getElementById('prSearch'), form = document.getElementById('prFilterForm');
    if (input && form) {
        var t, initial = input.value;
        input.addEventListener('input', function () {
            clearTimeout(t);
            if (input.value.trim() === initial.trim()) return;
            t = setTimeout(function () { form.submit(); }, 700);
        });
        document.addEventListener('keydown', function (e) {
            var el = e.target, typing = el && (/^(input|textarea|select)$/i.test(el.tagName) || el.isContentEditable);
            if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey) { e.preventDefault(); input.focus(); input.select(); }
        });
    }
})();
</script>
@endpush

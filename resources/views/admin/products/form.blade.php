@extends('layouts.admin')

@php
    $types       = \App\Models\Product::TYPES;
    $currentType = old('type', $selectedType ?? $product->type ?? 'electronics');
    if (!isset($types[$currentType])) { $currentType = 'electronics'; }
    $rawSpecs    = is_array($product->specifications) ? $product->specifications : [];
    $schema      = \App\Models\Product::SPEC_FIELDS;

    // Labels already covered by the type-specific inputs; everything else is a custom spec row
    $knownLabels = collect($schema[$currentType])->map(fn ($f) => $f[0])
        ->merge(collect(\App\Models\Product::extraFields($currentType))->map(fn ($f) => $f[0]))->unique()->all();
    $customSpecs = [];
    if (is_array(old('spec_keys'))) {
        foreach (old('spec_keys') as $i => $k) {
            if ($k !== null && $k !== '') { $customSpecs[$k] = old('spec_vals')[$i] ?? ''; }
        }
    } else {
        foreach ($rawSpecs as $k => $v) {
            if (!in_array($k, $knownLabels, true)) { $customSpecs[$k] = $v; }
        }
    }
    $allPresets = [
        'electronics' => ['Processor', 'RAM', 'Storage', 'Display', 'Connectivity', 'Weight'],
        'stationery'  => ['Material', 'Weight', 'Quantity', 'Origin'],
        'appliance'   => ['Frequency', 'Cord length', 'Programs', 'Speed settings', 'Material', 'Safety', 'Origin', 'Package'],
        'grocery'     => ['Weight', 'Flavour', 'Calories', 'Allergens', 'How to use', 'Packed on'],
    ];
    $presets = $allPresets[$currentType] ?? [];
    $bnType = \App\Models\Product::TYPE_LABELS_BN[$currentType];
    $coverUrl = $product->cover_image ? $product->image_url : null;
@endphp

@section('title', $isEdit ? 'পণ্য সম্পাদনা' : 'নতুন পণ্য')
@section('heading', $isEdit ? 'পণ্য সম্পাদনা' : 'নতুন ' . $bnType)
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.index') }}">পণ্য</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.products.' . $currentType) }}">{{ $bnType }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $isEdit ? 'সম্পাদনা' : 'নতুন' }}</li>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">
@endpush

@section('actions')
    <a href="{{ route('admin.products.' . $currentType) }}" class="btn btn-outline-secondary pr-btn">তালিকায় ফিরুন</a>
@endsection

@section('content')
<form action="{{ $isEdit ? route('admin.products.update', $product->id) : route('admin.products.store') }}"
      method="POST" enctype="multipart/form-data" id="productEntryForm" novalidate>
    @csrf
    @if($isEdit) @method('PUT') @endif
    <input type="hidden" name="type" id="hiddenProductType" value="{{ $currentType }}">

    <div class="pf-wrap">
        {{-- ───────── Main column ───────── --}}
        <div>
            {{-- Family + category (drives which spec inputs appear) --}}
            <section class="pf-card">
                <h2>ক্যাটাগরি</h2>
                <div class="pf-cats" role="radiogroup" aria-label="ক্যাটাগরি">
                    @foreach($allCategories as $cat)
                        <label class="pf-cat">
                            <input type="radio" name="category_id" value="{{ $cat->id }}" data-name-text="{{ $cat->name }}" @checked((string) old('category_id', $product->category_id) === (string) $cat->id)>
                            <span>{{ $cat->name }}</span>
                        </label>
                    @endforeach
                    <label class="pf-cat">
                        <input type="radio" name="category_id" value="" data-name-text="" @checked(!old('category_id', $product->category_id))>
                        <span>অন্যান্য</span>
                    </label>
                </div>
                @error('category_id')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                <div class="pf-hint mt-2">ক্যাটাগরি বাছলে তার নিজের তথ্যের ঘরগুলো নিচে আসবে।</div>
            </section>

            {{-- Basics --}}
            <section class="pf-card">
                <h2>মূল তথ্য</h2>
                <div class="pf-field mb-3">
                    <label for="fTitle">পণ্যের নাম *</label>
                    <input type="text" name="title" id="fTitle" value="{{ old('title', $product->title) }}" class="form-control @error('title') is-invalid @enderror" required>
                    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="pf-grid pf-grid--2 mb-3">
                    <div class="pf-field">
                        <label for="fBrand">ব্র্যান্ড</label>
                        <input type="text" name="brand" id="fBrand" value="{{ old('brand', $product->brand) }}" class="form-control" list="brandList">
                        <datalist id="brandList">
                                            @foreach($currentType === 'grocery' ? ['Pran','Radhuni','Aarong Dairy','Teer','Rupchanda','Fresh','ACI Pure','Ispahani','Nestlé'] : ['Walton','Samsung','LG','Philips','Panasonic','Sharp','Singer','Miyako','Vision','Jamuna','Xiaomi','Havells','Prestige','Faber-Castell','Pentel','Dollar'] as $b)<option value="{{ $b }}">@endforeach
                        </datalist>
                    </div>
                    <div class="pf-field">
                        <label for="fModel">মডেল</label>
                        <input type="text" name="model" id="fModel" value="{{ old('model', $product->model) }}" class="form-control">
                    </div>
                </div>
                <div class="pf-grid pf-grid--2 mb-3">
                    <div class="pf-field">
                        <label for="fSku">SKU <small>(খালি রাখলে নিজে বসবে)</small></label>
                        <input type="text" name="sku" id="fSku" value="{{ old('sku', $product->sku) }}" class="form-control font-monospace @error('sku') is-invalid @enderror">
                        @error('sku')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="pf-field">
                        <label for="fSlug">লিংকের নাম <small>(ইংরেজিতে; খালি রাখলে নিজে বসবে)</small></label>
                        <input type="text" name="slug" id="fSlug" value="{{ old('slug', $product->slug) }}" class="form-control font-monospace @error('slug') is-invalid @enderror">
                        @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="pf-field mb-3">
                    <label for="fSummary">সংক্ষেপে</label>
                    <textarea name="summary" id="fSummary" rows="2" maxlength="1000" class="form-control" placeholder="এক-দুই লাইনে পণ্যটির কথা">{{ old('summary', $product->summary) }}</textarea>
                </div>
                <div class="pf-field">
                    <label for="fDesc">বিস্তারিত</label>
                    <textarea name="description" id="fDesc" rows="5" class="form-control" placeholder="ব্যবহার, প্যাকেটে কী কী আছে, আর যা জানা দরকার">{{ old('description', $product->description) }}</textarea>
                </div>
            </section>

            {{-- Family specs (always shown for this family) --}}
            <section class="pf-card">
                <h2>পণ্যের তথ্য</h2>
                <div class="pf-grid">
                    @foreach($schema[$currentType] as $field => [$label, $placeholder])
                        <div class="pf-field">
                            <label for="spec_{{ $field }}">{{ \App\Models\Product::specLabel($label) }}</label>
                            <input type="text" id="spec_{{ $field }}" name="spec_{{ $field }}"
                                   value="{{ old('spec_' . $field, $rawSpecs[$label] ?? '') }}" class="form-control" placeholder="{{ $placeholder }}">
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Category-specific specs (shown when the chosen category matches) --}}
            @foreach(\App\Models\Product::CATEGORY_SPECS[$currentType] ?? [] as $keywords => $fields)
                <section class="pf-card pf-extra" data-keywords="{{ $keywords }}" hidden>
                    <h2><span class="pf-extra-name">ক্যাটাগরি</span>-এর তথ্য</h2>
                    <div class="pf-grid">
                        @foreach($fields as $field => [$label, $placeholder])
                            <div class="pf-field">
                                <label>{{ \App\Models\Product::specLabel($label) }}</label>
                                <input type="text" aria-label="{{ \App\Models\Product::specLabel($label) }}" data-name="spec_x_{{ $field }}" value="{{ old('spec_x_' . $field, $rawSpecs[$label] ?? '') }}" class="form-control" placeholder="{{ $placeholder }}">
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
            {{-- Custom specs --}}
            <section class="pf-card">
                <h2>আরও তথ্য</h2>
                <div class="pf-quick" id="presetPills"></div>
                <div class="pf-rows" id="specRows">
                    @foreach($customSpecs as $k => $v)
                        <div class="pf-row">
                            <input type="text" name="spec_keys[]" value="{{ $k }}" class="form-control" placeholder="কী" aria-label="তথ্যের নাম">
                            <input type="text" name="spec_vals[]" value="{{ $v }}" class="form-control" placeholder="কত / কেমন" aria-label="তথ্য">
                            <button type="button" class="pf-del" aria-label="সারিটি বাদ দিন">&times;</button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-outline-primary pr-act mt-2" id="addSpecBtn">আরেক সারি</button>
            </section>
        </div>

        {{-- ───────── Side column ───────── --}}
        <aside class="pf-side">
            <section class="pf-card">
                <h2>দাম</h2>
                <div class="pf-field mb-3">
                    <label for="fPrice">দাম (৳) *</label>
                    <input type="number" step="0.01" min="0" name="price" id="fPrice" value="{{ old('price', $product->price) }}" class="form-control fw-bold @error('price') is-invalid @enderror" inputmode="decimal" required>
                    @error('price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="pf-field mb-2">
                    <label for="fDisc">ছাড়ের দাম (৳)</label>
                    <input type="number" step="0.01" min="0" name="discount_price" id="fDisc" value="{{ old('discount_price', $product->discount_price) }}" class="form-control @error('discount_price') is-invalid @enderror" inputmode="decimal">
                    @error('discount_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="small fw-bold text-success" id="discHint"></div>
            </section>

            <section class="pf-card">
                <h2>স্টক</h2>
                <div class="pf-grid pf-grid--2">
                    <div class="pf-field">
                        <label for="fStock">কতটি আছে *</label>
                        <input type="number" min="0" name="stock" id="fStock" value="{{ old('stock', $product->stock ?? 0) }}" class="form-control" inputmode="numeric" required>
                    </div>
                    <div class="pf-field">
                        <label for="fStockStatus">অবস্থা</label>
                        <select name="stock_status" id="fStockStatus" class="form-select">
                            @foreach(['in_stock' => 'আছে', 'out_of_stock' => 'নেই', 'pre_order' => 'প্রি-অর্ডার'] as $v => $l)
                                <option value="{{ $v }}" @selected(old('stock_status', $product->stock_status ?? 'in_stock') === $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pf-field">
                        <label for="fLow">কতটিতে নামলে জানাবে</label>
                        <input type="number" min="0" name="reorder_level" id="fLow" value="{{ old('reorder_level', $product->reorder_level) }}" class="form-control" inputmode="numeric" placeholder="{{ \App\Support\StockAlerts::settings()['level'] }}">
                    </div>
                    <div class="pf-field">
                        <label for="fExp">মেয়াদ শেষ</label>
                        <input type="date" name="expires_on" id="fExp" value="{{ old('expires_on', $product->expires_on?->toDateString()) }}" class="form-control @error('expires_on') is-invalid @enderror">
                    </div>
                    <div class="pf-field">
                        <label for="fGram">ওজন (গ্রাম)</label>
                        <input type="number" min="0" name="weight_grams" id="fGram" value="{{ old('weight_grams', $product->weight_grams) }}" class="form-control" inputmode="numeric">
                    </div>
                </div>
                @if($isEdit)<a class="small" href="{{ route('admin.products.stock', $product->id) }}">স্টকের ইতিহাস দেখুন</a>@endif
            </section>

            <section class="pf-card">
                <h2>মাপ বা রঙের ধরন</h2>
                <p class="pf-hint">একই জিনিসের কয়েকটি মাপ বা রঙ থাকলে প্রতিটি আলাদা পণ্য হিসেবে তুলুন, আর সবগুলোতে একই দলের নাম দিন। ক্রেতা এক পাতা থেকেই বেছে নিতে পারবেন।</p>
                <div class="pf-grid pf-grid--2">
                    <div class="pf-field"><label for="fVg">দলের নাম</label><input type="text" name="variant_group" id="fVg" maxlength="60" value="{{ old('variant_group', $product->variant_group) }}" class="form-control" placeholder="miniket-rice"></div>
                    <div class="pf-field"><label for="fVl">এটি কোনটি</label><input type="text" name="variant_label" id="fVl" maxlength="60" value="{{ old('variant_label', $product->variant_label) }}" class="form-control @error('variant_label') is-invalid @enderror" placeholder="৫ কেজি">@error('variant_label')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
            </section>

            <section class="pf-card">
                <h2>অন্যান্য</h2>
                <div class="pf-field mb-3">
                    <label for="fWarranty">{{ $currentType === 'grocery' ? 'ফেরতের শর্ত' : 'ওয়ারেন্টি' }}</label>
                    <input type="text" name="warranty" id="fWarranty" value="{{ old('warranty', $product->warranty) }}" class="form-control">
                </div>
                <div class="pf-grid pf-grid--2 mb-3">
                    <div class="pf-field">
                        <label for="fBadge">ব্যাজ</label>
                        <input type="text" name="badge" id="fBadge" value="{{ old('badge', $product->badge) }}" class="form-control" maxlength="50" placeholder="নতুন, হট ডিল">
                    </div>
                    <div class="pf-field">
                        <label for="fSort">ক্রম</label>
                        <input type="number" name="sort_order" id="fSort" value="{{ old('sort_order', $product->sort_order ?? 0) }}" class="form-control" inputmode="numeric">
                    </div>
                </div>
                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="fActive" @checked(old('is_active', $product->is_active ?? true))>
                    <label class="form-check-label fw-semibold" for="fActive">দোকানে দেখাবে</label>
                </div>
                <div class="form-check form-switch">
                    <input type="hidden" name="is_featured" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" name="is_featured" value="1" id="fFeatured" @checked(old('is_featured', $product->is_featured))>
                    <label class="form-check-label fw-semibold" for="fFeatured">বিশেষ পণ্য</label>
                </div>
            </section>

            <section class="pf-card">
                <h2>ছবি</h2>
                <div class="pf-preview mb-2" id="imgPreview">
                    @if($coverUrl)<img src="{{ $coverUrl }}" alt="">@else<span>ছবি নেই</span>@endif
                </div>
                <input type="file" name="cover_image_file" id="fFile" class="form-control mb-2" accept="image/*" aria-label="মূল ছবি">
                <input type="url" name="cover_image_url" id="fUrl" value="{{ old('cover_image_url', str_starts_with($product->cover_image ?? '', 'http') ? $product->cover_image : '') }}" class="form-control" placeholder="অথবা ছবির লিংক" aria-label="ছবির লিংক">
                <h2 class="mt-3">আরও ছবি</h2>
                <input type="hidden" name="gallery_shown" value="1">
                @if($product->gallery_images)
                    <div class="pf-gallery">
                        @foreach(array_values(array_filter((array) $product->gallery_images)) as $i => $g)
                            <label title="টিক তুলে দিলে ছবিটি বাদ যাবে"><input type="checkbox" name="gallery_keep[]" value="{{ $g }}" checked aria-label="ছবি {{ $i + 1 }} রাখুন"><img src="{{ $product->gallery_list[$i] ?? '' }}" alt=""></label>
                        @endforeach
                    </div>
                @endif
                <input type="file" name="gallery_files[]" multiple accept="image/*" class="form-control @error('gallery_files.*') is-invalid @enderror" aria-label="আরও ছবি">
                <div class="pf-hint mt-1">সব মিলিয়ে ৮টি, প্রতিটি ৩ MB পর্যন্ত।</div>
            </section>

            <div class="pf-savebar">
                <a href="{{ route('admin.products.' . $currentType) }}" class="btn btn-outline-secondary">বাতিল</a>
                <button type="submit" class="btn btn-primary">{{ $isEdit ? 'হালনাগাদ করুন' : 'সেভ করুন' }}</button>
            </div>
        </aside>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    var presets = @json($presets);
    var cats = document.querySelectorAll('input[name="category_id"]');
    var extras = document.querySelectorAll('.pf-extra');
    var rows = document.getElementById('specRows');

    // Show only the spec group whose keywords match the chosen category; only visible inputs are submitted
    function matches(group, name) {
        name = (name || '').toLowerCase();
        return name && group.dataset.keywords.split(',').some(function (k) { return name.indexOf(k.trim()) !== -1; });
    }
    function syncExtras() {
        var sel = document.querySelector('input[name="category_id"]:checked');
        var name = sel ? sel.dataset.nameText : '';
        extras.forEach(function (g) {
            var on = matches(g, name);
            g.hidden = !on;
            var title = g.querySelector('.pf-extra-name'); if (title && on) title.textContent = name;
            g.querySelectorAll('input[data-name]').forEach(function (i) {
                if (on) i.name = i.dataset.name; else i.removeAttribute('name');
            });
        });
    }
    cats.forEach(function (c) { c.addEventListener('change', syncExtras); });
    syncExtras();

    // Custom spec rows
    function addRow(k, v) {
        var d = document.createElement('div'); d.className = 'pf-row';
        d.innerHTML = '<input type="text" name="spec_keys[]" class="form-control" placeholder="কী" aria-label="তথ্যের নাম">' +
            '<input type="text" name="spec_vals[]" class="form-control" placeholder="কত / কেমন" aria-label="তথ্য">' +
            '<button type="button" class="pf-del" aria-label="সারিটি বাদ দিন">&times;</button>';
        d.children[0].value = k || ''; d.children[1].value = v || '';
        rows.appendChild(d); (k ? d.children[1] : d.children[0]).focus();
    }
    document.getElementById('addSpecBtn').addEventListener('click', function () { addRow(); });
    rows.addEventListener('click', function (e) { var b = e.target.closest('.pf-del'); if (b) b.parentNode.remove(); });
    var box = document.getElementById('presetPills');
    presets.forEach(function (name) {
        var b = document.createElement('button'); b.type = 'button'; b.textContent = '+ ' + name;
        b.addEventListener('click', function () { addRow(name, ''); });
        box.appendChild(b);
    });

    // Offer-price hint + live image preview
    var price = document.getElementById('fPrice'), disc = document.getElementById('fDisc'), hint = document.getElementById('discHint');
    function calc() {
        var p = parseFloat(price.value), d = parseFloat(disc.value);
        if (p > 0 && d > 0 && d < p) { hint.textContent = Math.round((p - d) / p * 100) + '% ছাড় · কমছে ৳' + (p - d).toFixed(0); hint.className = 'small fw-bold text-success'; }
        else if (d >= p && d > 0) { hint.textContent = 'ছাড়ের দাম মূল দামের চেয়ে কম হতে হবে'; hint.className = 'small fw-bold text-danger'; }
        else hint.textContent = '';
    }
    price.addEventListener('input', calc); disc.addEventListener('input', calc); calc();

    var prev = document.getElementById('imgPreview');
    function showImg(src) { prev.innerHTML = src ? '<img alt="" src="' + src.replace(/"/g, '&quot;') + '">' : '<span>ছবি নেই</span>'; }
    document.getElementById('fFile').addEventListener('change', function () {
        var f = this.files && this.files[0]; if (!f) return;
        var r = new FileReader(); r.onload = function (e) { showImg(e.target.result); }; r.readAsDataURL(f);
    });
    document.getElementById('fUrl').addEventListener('change', function () { if (this.value) showImg(this.value); });
})();</script>
@endpush

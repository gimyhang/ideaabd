@extends('layouts.admin')

@php
    use App\Support\Bn;
    use App\Models\Product;
    $type = $selectedType;
    $food = $type === 'grocery';
    $bnType = Product::TYPE_LABELS_BN[$type];
    $list = route('admin.products.' . $type);
    $rawSpecs = is_array($product->specifications) ? $product->specifications : [];
    $schema = Product::SPEC_FIELDS[$type];
    $extras = Product::CATEGORY_SPECS[$type] ?? [];

    // what the boxes above do not cover comes as free rows; the pack size has boxes of its own
    $known = collect($schema)->merge(Product::extraFields($type))->map(fn ($f) => $f[0])->unique()->all();
    if ($product->unit) { $known[] = 'Net weight'; }
    $custom = [];
    if (is_array(old('spec_keys'))) {
        foreach (old('spec_keys') as $i => $k) { if (is_string($k) && $k !== '') { $custom[] = [$k, is_string(old('spec_vals')[$i] ?? '') ? (old('spec_vals')[$i] ?? '') : '']; } }
    } else {
        foreach ($rawSpecs as $k => $v) { if (! in_array($k, $known, true) && is_scalar($v)) { $custom[] = [Product::specLabel((string) $k), $v]; } }
    }
    $presets = [
        'electronics' => ['প্রসেসর', 'র‍্যাম', 'ডিসপ্লে', 'সংযোগ', 'ওজন'], 'stationery' => ['কী দিয়ে তৈরি', 'ওজন', 'পরিমাণ', 'কোথাকার'],
        'appliance' => ['ফ্রিকোয়েন্সি', 'তারের দৈর্ঘ্য', 'গতির ধাপ', 'কী দিয়ে তৈরি', 'বাক্সে যা আছে'], 'grocery' => ['স্বাদ', 'ক্যালরি', 'অ্যালার্জির উপাদান', 'রান্নার নিয়ম', 'প্যাকেট করা'],
    ][$type];
    // a plain value for a box: what was typed last, or what is saved
    $val = fn (string $f, $saved = null) => is_scalar($o = old($f, $saved ?? $product->{$f})) ? $o : '';
    $day = fn (string $f) => is_scalar($o = old($f)) && $o !== '' ? $o : ($product->{$f} ? Bn::digits($product->{$f}->format('d/m/Y')) : '');
    $n = fn ($v) => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') : $v;
    $marks = is_array(old('marks')) ? old('marks') : $product->mark_list;
    $areas = is_array(old('areas')) ? old('areas') : $product->area_list;
    $url = fn (string $p) => str_starts_with($p, 'http') ? $p : asset(str_starts_with($p, 'assets/') || str_starts_with($p, 'storage/') ? $p : 'storage/' . ltrim($p, '/'));
    $pics = collect([$product->cover_image, ...((array) $product->gallery_images)])->filter()->unique()->values()->map(fn ($p) => ['token' => $p, 'src' => $url($p)])->all();
    $sections = ['s-basic' => 'মূল তথ্য', 's-pics' => 'ছবি', 's-price' => 'দাম ও ছাড়', 's-stock' => 'স্টক ও মেয়াদ', 's-size' => 'মাপ বা রঙ', 's-specs' => 'পণ্যের তথ্য', 's-text' => 'লেখা', 's-shop' => 'দোকানে ও ডেলিভারি', 's-seo' => 'গুগলের জন্য'];
    $canStock = \App\Http\Middleware\RoleMiddleware::canOpen(auth()->user(), 'admin.products.stock');
@endphp

@section('title', $isEdit ? $product->title : 'নতুন ' . $bnType)
@section('heading', $isEdit ? \Illuminate\Support\Str::limit($product->title, 60) : 'নতুন ' . $bnType . ' পণ্য')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.index') }}">পণ্য</a></li>
    <li class="breadcrumb-item"><a href="{{ $list }}">{{ $bnType }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $isEdit ? 'সম্পাদনা' : 'নতুন' }}</li>
@endsection

@push('styles')<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">@endpush

@section('actions')
    <div class="pr-actions">
        @if($isEdit)
            @if($product->is_active)<a href="{{ route('products.show', [$type, $product->slug]) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary pr-btn">দোকানে দেখুন</a>@endif
            <div class="dropdown">
                <button type="button" class="btn btn-outline-secondary pr-btn" data-bs-toggle="dropdown" aria-expanded="false">আরও কাজ</button>
                <ul class="dropdown-menu dropdown-menu-end pr-menu">
                    <li><form method="POST" action="{{ route('admin.products.copy', $product->id) }}">@csrf<button class="dropdown-item">কপি করে নতুন</button></form></li>
                    <li><a class="dropdown-item" href="{{ route('admin.products.stock', $product->id) }}">স্টকের ইতিহাস ও চালান</a></li>
                    <li><a class="dropdown-item" href="{{ route('admin.products.history', $product->id) }}">কে কী বদলেছেন</a></li>
                    <li><a class="dropdown-item" href="{{ route('admin.products.labels', ['ids' => $product->id]) }}" target="_blank" rel="noopener">লেবেল প্রিন্ট</a></li>
                    @if(auth()->user()->hasPermission('catalog.delete'))
                        <li><hr class="dropdown-divider"></li>
                        <li><form method="POST" action="{{ route('admin.products.destroy', $product->id) }}" data-confirm="“{{ $product->title }}” ট্র্যাশে রাখবেন? পরে ফেরানো যাবে।">@csrf @method('DELETE')<button class="dropdown-item text-danger">ট্র্যাশে রাখুন</button></form></li>
                    @endif
                </ul>
            </div>
        @endif
        <a href="{{ $list }}" class="btn btn-outline-secondary pr-btn">তালিকায় ফিরুন</a>
    </div>
@endsection

@section('content')
<form action="{{ $isEdit ? route('admin.products.update', $product->id) : route('admin.products.store') }}" method="POST" enctype="multipart/form-data" id="pf" class="pf-wrap" data-no-loading data-pics="{{ json_encode($pics) }}">
    @csrf
    @if($isEdit)
        @method('PUT')
        <input type="hidden" name="revision" value="{{ (int) $product->revision }}">
        <input type="hidden" name="stock_was" value="{{ (int) $product->stock }}">
    @endif
    <input type="hidden" name="type" value="{{ $type }}">

    <div class="pf-main">
        <div class="pf-errors" id="pfErrors" role="alert" tabindex="-1" @unless($errors->any()) hidden @endunless>
            <b>{{ $errors->has('warn') ? 'সেভ করার আগে দেখুন' : 'সেভ হয়নি। এই ঘরগুলো ঠিক করুন:' }}</b>
            <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            @if($errors->has('warn'))<label><input type="checkbox" name="sure" value="1"> জেনেই সেভ করছি</label>@endif
        </div>

        <details class="pf-card" id="s-basic" open>
            <summary><h2>মূল তথ্য</h2></summary>
            <div class="pf-field mb-3">
                <label for="fTitle">পণ্যের নাম <em>লাগবেই</em></label>
                <input type="text" name="title" id="fTitle" value="{{ $val('title') }}" class="form-control pf-title" maxlength="255" required placeholder="{{ $food ? 'যেমন মিনিকেট চাল ৫ কেজি' : '' }}">
            </div>
            <div class="pf-field mb-3">
                <div class="pf-cathead"><span class="pf-lab">ক্যাটাগরি</span>@if($categories->count() > 8)<input type="search" id="catFind" class="form-control form-control-sm" placeholder="ক্যাটাগরি খুঁজুন" aria-label="ক্যাটাগরি খুঁজুন">@endif<a class="small" href="{{ route('admin.products.categories', $type) }}">ক্যাটাগরি সাজান</a></div>
                <div class="pf-cats" role="radiogroup" aria-label="ক্যাটাগরি" id="fCategory" data-field="category_id">
                    @foreach($categories as $cat)
                        <label class="pf-cat {{ $cat->parent_id ? 'is-sub' : '' }}"><input type="radio" name="category_id" value="{{ $cat->id }}" data-words="{{ mb_strtolower($cat->name . ' ' . $cat->slug) }}" data-label="{{ $cat->name }}" @checked((string) $val('category_id') === (string) $cat->id)><span>{{ $cat->name }}{{ $cat->is_active ? '' : ' (লুকানো)' }}</span></label>
                    @endforeach
                    <label class="pf-cat is-none"><input type="radio" name="category_id" value="" data-words="" @checked(! $val('category_id'))><span>ক্যাটাগরি ছাড়া</span></label>
                </div>
            </div>
            <div class="pf-grid">
                <div class="pf-field">
                    <label for="fBrand">ব্র্যান্ড</label>
                    <input type="text" name="brand" id="fBrand" value="{{ $val('brand') }}" maxlength="150" class="form-control" list="brandList" autocomplete="off">
                    <datalist id="brandList">@foreach($brands as $b)<option value="{{ $b }}">@endforeach</datalist>
                </div>
                @if($food)<input type="hidden" name="model" value="{{ $val('model') }}">
                @else<div class="pf-field"><label for="fModel">মডেল</label><input type="text" name="model" id="fModel" value="{{ $val('model') }}" maxlength="150" class="form-control"></div>@endif
                <div class="pf-field">
                    <label for="fAmount">এক প্যাকে কতটুকু</label>
                    <div class="pf-join"><input type="text" name="unit_amount" id="fAmount" value="{{ $n($val('unit_amount')) }}" class="form-control" inputmode="decimal" placeholder="৫"><select name="unit" id="fUnit" class="form-select" aria-label="একক"><option value="">একক</option>@foreach(Product::UNITS as $k => [$w])<option value="{{ $k }}" @selected($val('unit') === $k)>{{ $w }}</option>@endforeach</select></div>
                    <div class="pf-hint" id="unitHint"></div>
                </div>
            </div>
        </details>

        <details class="pf-card" id="s-pics" open>
            <summary><h2>ছবি</h2></summary>
            <div class="pf-pics" id="pfPics" data-field="gallery_files">
                <label class="pf-drop" id="pfDrop"><input type="file" id="pfAdd" multiple accept="image/jpeg,image/png,image/webp,image/gif"><b>ছবি বাছুন</b><span>বা এখানে টেনে ছাড়ুন</span></label>
            </div>
            <noscript>
                <label class="pf-lab">মূল ছবি</label><input type="file" name="cover_image_file" class="form-control mb-2" accept="image/*">
                <label class="pf-lab">আরও ছবি</label><input type="file" name="gallery_files[]" multiple class="form-control mb-2" accept="image/*">
            </noscript>
            <p class="pf-hint" data-no-brief>প্রথমটি মূল ছবি। টেনে বা তীর চেপে সাজান। মোট ৯টি। ১০০০×১০০০ পিক্সেলের চারকোনা ছবি সবচেয়ে ভালো দেখায়; বড় ছবি নিজে থেকেই ছোট হয়ে উঠবে।</p>
            <div class="pf-grid">
                <div class="pf-field"><label for="fUrl">অথবা ছবির লিংক</label><input type="text" inputmode="url" name="cover_image_url" id="fUrl" value="{{ $val('cover_image_url', '') }}" class="form-control" placeholder="https://" maxlength="1000"><div class="pf-hint">সেভ করলে ছবিটি আমাদের সাইটে নামিয়ে মূল ছবি করা হবে।</div></div>
                <div class="pf-field"><label for="fAlt">ছবিতে কী আছে</label><input type="text" name="cover_alt" id="fAlt" value="{{ $val('cover_alt') }}" class="form-control" maxlength="200" placeholder="যেমন ৫ কেজির চালের বস্তা"><div class="pf-hint">চোখে কম দেখেন এমন ক্রেতা ও গুগল এটি পড়ে।</div></div>
            </div>
        </details>

        <details class="pf-card" id="s-price" open>
            <summary><h2>দাম ও ছাড়</h2></summary>
            <div class="pf-grid">
                <div class="pf-field"><label for="fPrice">দাম (৳) <em>লাগবেই</em></label><input type="text" name="price" id="fPrice" value="{{ $n($val('price')) }}" class="form-control fw-bold" inputmode="decimal"></div>
                <div class="pf-field"><label for="fDisc">ছাড়ের দাম (৳)</label><input type="text" name="discount_price" id="fDisc" value="{{ $n($val('discount_price')) }}" class="form-control" inputmode="decimal"></div>
                @if($seeCost)<div class="pf-field"><label for="fCost">কেনা দাম (৳) <small>ক্রেতা দেখেন না</small></label><input type="text" name="cost_price" id="fCost" value="{{ $n($val('cost_price')) }}" class="form-control" inputmode="decimal"></div>@endif
                <div class="pf-field"><label for="fVat">ভ্যাট % <small>দামের ভেতরে ধরা</small></label><input type="text" name="vat_percent" id="fVat" value="{{ $n($val('vat_percent')) }}" class="form-control" inputmode="decimal"></div>
            </div>
            <div class="pf-say" id="priceSay" aria-live="polite"></div>
            <div class="pf-grid mt-3">
                <div class="pf-field"><label for="fFrom">ছাড় শুরু</label>@include('admin.products._day', ['name' => 'offer_from', 'id' => 'fFrom', 'value' => $day('offer_from')])</div>
                <div class="pf-field"><label for="fUntil">ছাড় শেষ</label>@include('admin.products._day', ['name' => 'offer_until', 'id' => 'fUntil', 'value' => $day('offer_until')])</div>
                <div class="pf-field"><label for="fDealQ">বেশি কিনলে ছাড়: কয়টি</label><input type="text" name="deal_qty" id="fDealQ" value="{{ $val('deal_qty') }}" class="form-control" inputmode="numeric" placeholder="৩"></div>
                <div class="pf-field"><label for="fDealP">সেগুলোতে কত % কম</label><input type="text" name="deal_percent" id="fDealP" value="{{ $n($val('deal_percent')) }}" class="form-control" inputmode="decimal" placeholder="৫"></div>
            </div>
            <p class="pf-hint mt-1 mb-0">তারিখ না দিলে নিজে না তোলা পর্যন্ত ছাড় চলবে।</p>
        </details>

        <details class="pf-card" id="s-stock" open>
            <summary><h2>স্টক ও মেয়াদ</h2></summary>
            <div class="pf-grid">
                <div class="pf-field"><label for="fStock">কতটি আছে <em>লাগবেই</em></label><input type="text" name="stock" id="fStock" value="{{ $val('stock', $product->stock ?? 0) }}" class="form-control" inputmode="numeric"></div>
                <div class="pf-field"><label for="fState">অবস্থা</label><select name="stock_status" id="fState" class="form-select">@foreach(['in_stock' => 'আছে', 'out_of_stock' => 'বিক্রি বন্ধ', 'pre_order' => 'প্রি-অর্ডার'] as $v => $l)<option value="{{ $v }}" @selected($val('stock_status', $product->stock_status ?? 'in_stock') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div class="pf-field" id="wAvail"><label for="fLeadMin">অর্ডারের কত দিন পর আসবে</label>
                    <div class="d-flex align-items-center gap-2"><input type="text" name="lead_min" id="fLeadMin" value="{{ $val('lead_min') }}" class="form-control" inputmode="numeric" placeholder="৩"><span>থেকে</span><input type="text" name="lead_max" value="{{ $val('lead_max') }}" class="form-control" inputmode="numeric" placeholder="৪" aria-label="সর্বোচ্চ কত দিন পর"><span>দিন</span></div>
                    <label for="fAvail" class="mt-2">অথবা নির্দিষ্ট তারিখ</label>@include('admin.products._day', ['name' => 'available_on', 'id' => 'fAvail', 'value' => $day('available_on')])</div>
                <div class="pf-field"><label for="fLow">কতটিতে নামলে জানাবে</label><input type="text" name="reorder_level" id="fLow" value="{{ $val('reorder_level') }}" class="form-control" inputmode="numeric" placeholder="{{ Bn::num(\App\Support\StockAlerts::settings()['level']) }}"></div>
                <div class="pf-field"><label for="fExp">এই স্টকের মেয়াদ শেষ</label>@include('admin.products._day', ['name' => 'expires_on', 'id' => 'fExp', 'value' => $day('expires_on')])<div class="pf-hint">প্যাকেটে ছাপা তারিখ। পার হলে দোকানে আর বিক্রি হবে না।</div></div>
                @if($food)
                    <div class="pf-field"><label for="fBest">খোলার আগে কত দিন ভালো থাকে</label><input type="text" name="spec_best_before" id="fBest" value="{{ $val('spec_best_before', $rawSpecs['Best before'] ?? '') }}" class="form-control" maxlength="100" placeholder="৬ মাস"><div class="pf-words" data-add-to="fBest"><button type="button">দিন</button><button type="button">মাস</button><button type="button">বছর</button></div><div class="pf-hint">এটি শুধু লেখা হিসেবে দেখায়, বিক্রি থামায় না।</div></div>
                @endif
            </div>
            @if($isEdit)
                @if($batches->isNotEmpty())
                    <div class="pf-batches">@foreach($batches as $b)<span class="{{ $b->expires_on && $b->expires_on < now()->toDateString() ? 'is-bad' : '' }}"><b>@bn($b->left_qty)টি</b> {{ $b->expires_on ? 'মেয়াদ ' . Bn::date($b->expires_on) : 'মেয়াদ নেই' }}</span>@endforeach</div>
                @endif
                @if($canStock)<p class="mb-0 mt-2"><a href="{{ route('admin.products.stock', $product->id) }}">নতুন চালান তুলুন, নষ্ট মাল বাদ দিন, বা স্টকের ইতিহাস দেখুন</a></p>@endif
            @endif
        </details>

        <details class="pf-card" id="s-size" @if($product->variant_group || $errors->has('variant_group') || $errors->has('variant_label')) open @endif>
            <summary><h2>মাপ বা রঙ</h2><span class="pf-sub">{{ $product->variant_group ? 'দল: ' . $product->variant_group : 'একই জিনিসের কয়েক মাপ থাকলে' }}</span></summary>
            <p class="pf-hint">প্রতিটি মাপ আলাদা পণ্য, সবগুলোর দলের নাম এক। দোকানে একটি কার্ডেই সব মাপ দেখা যায়।</p>
            <div class="pf-grid">
                <div class="pf-field"><label for="fVg">দলের নাম</label><input type="text" name="variant_group" id="fVg" maxlength="60" value="{{ $val('variant_group') }}" class="form-control" placeholder="মিনিকেট চাল"></div>
                <div class="pf-field"><label for="fVl">এটি কোনটি</label><input type="text" name="variant_label" id="fVl" maxlength="60" value="{{ $val('variant_label') }}" class="form-control" placeholder="৫ কেজি"></div>
            </div>
            @if($isEdit && $sizes->count() > 1)
                <div class="pf-sizes">@foreach($sizes as $s)<a class="pr-chip {{ $s->id === $product->id ? 'is-active' : '' }}" href="{{ route('admin.products.edit', $s->id) }}">{{ $s->variant_label ?: $s->title }} · {{ Bn::tk($s->final_price) }}</a>@endforeach</div>
            @endif
            @if($isEdit)<button type="button" class="btn btn-outline-secondary pr-act mt-3" data-bs-toggle="modal" data-bs-target="#pfSizes">আরও মাপ একসঙ্গে বানান</button>@else<p class="pf-hint mb-0 mt-2">পণ্যটি একবার সেভ হলে এখান থেকে সব মাপ একসঙ্গে বানানো যাবে।</p>@endif
        </details>

        <details class="pf-card" id="s-specs" @if($rawSpecs || ! $isEdit || is_array(old('spec_keys'))) open @endif>
            <summary><h2>পণ্যের তথ্য</h2></summary>
            <div class="pf-grid">
                @foreach($schema as $field => [$label, $hint])
                    @continue($field === 'best_before')
                    <div class="pf-field"><label for="spec_{{ $field }}">{{ Product::specLabel($label) }}</label><input type="text" id="spec_{{ $field }}" name="spec_{{ $field }}" maxlength="500" value="{{ $val('spec_' . $field, $rawSpecs[$label] ?? '') }}" class="form-control" placeholder="{{ $hint }}"></div>
                @endforeach
            </div>
            @foreach($extras as $keywords => $fields)
                <div class="pf-extra" data-keywords="{{ $keywords }}" hidden>
                    <h3><span class="pf-extra-name"></span>: বাড়তি তথ্য</h3>
                    <div class="pf-grid">
                        @foreach($fields as $field => [$label, $hint])
                            <div class="pf-field"><label for="x_{{ $loop->parent->index }}_{{ $field }}">{{ Product::specLabel($label) }}</label><input type="text" id="x_{{ $loop->parent->index }}_{{ $field }}" data-name="spec_x_{{ $field }}" maxlength="500" value="{{ $val('spec_x_' . $field, $rawSpecs[$label] ?? '') }}" class="form-control" placeholder="{{ $food ? '' : $hint }}"></div>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <h3>আরও তথ্য</h3>
            <div class="pf-rows" id="specRows" data-field="spec_keys">
                @foreach($custom as [$k, $v])
                    <div class="pf-row"><input type="text" name="spec_keys[]" value="{{ $k }}" maxlength="80" class="form-control" placeholder="কীসের তথ্য" aria-label="তথ্যের নাম"><input type="text" name="spec_vals[]" value="{{ $v }}" maxlength="500" class="form-control" placeholder="কত বা কেমন" aria-label="তথ্য"><button type="button" class="pf-del" aria-label="সারিটি বাদ দিন">&times;</button></div>
                @endforeach
            </div>
            <div class="pf-quick" id="presetPills">@foreach($presets as $p)<button type="button" data-preset="{{ $p }}">{{ $p }}</button>@endforeach<button type="button" data-preset="">অন্য কিছু</button></div>
        </details>

        <details class="pf-card" id="s-text" open>
            <summary><h2>লেখা</h2></summary>
            <div class="pf-field mb-3"><label for="fSummary">সংক্ষেপে</label><textarea name="summary" id="fSummary" rows="2" maxlength="1000" class="form-control" placeholder="এক-দুই লাইনে পণ্যটির কথা">{{ $val('summary') }}</textarea></div>
            <div class="pf-field mb-3"><label for="fDesc">বিস্তারিত</label><textarea name="description" id="fDesc" rows="6" maxlength="20000" class="form-control" placeholder="ব্যবহার, প্যাকেটে কী কী আছে, আর যা জানা দরকার">{{ $val('description') }}</textarea></div>
            <div class="pf-grid">
                <div class="pf-field"><label for="fWarranty">{{ $food ? 'ফেরতের শর্ত' : 'ওয়ারেন্টি' }}</label><input type="text" name="warranty" id="fWarranty" value="{{ $val('warranty') }}" maxlength="150" class="form-control" placeholder="{{ $food ? 'যেমন প্যাকেট না খুললে ৩ দিনের মধ্যে' : 'যেমন ১ বছর' }}"></div>
                <div class="pf-field"><label for="fBadge">কার্ডের উপরে ছোট লেখা</label><input type="text" name="badge" id="fBadge" value="{{ $val('badge') }}" class="form-control" maxlength="50" placeholder="যেমন নতুন"></div>
            </div>
        </details>

        <details class="pf-card" id="s-shop" open>
            <summary><h2>দোকানে ও ডেলিভারি</h2></summary>
            <div class="pf-toggles">
                <label class="pf-toggle"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" id="fActive" @checked($val('is_active', $product->is_draft ? true : ($product->is_active ?? true)))><span><b>দোকানে দেখাবে</b><small>বন্ধ থাকলে শুধু এডমিন দেখেন</small></span></label>
                <label class="pf-toggle"><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" id="fFeatured" @checked($val('is_featured'))><span><b>বিশেষ পণ্য</b><small>“বাছাই করা” সারিতে সবার আগে আসে</small></span></label>
            </div>
            <span class="pf-lab">যা সত্যি, শুধু তাতে টিক দিন</span>
            <input type="hidden" name="marks_shown" value="1">
            <div class="pf-cats mb-3" data-field="marks">@foreach(Product::MARKS as $k => $l)<label class="pf-cat"><input type="checkbox" name="marks[]" value="{{ $k }}" @checked(in_array($k, $marks, true))><span>{{ $l }}</span></label>@endforeach</div>
            <span class="pf-lab">কোথায় পাঠানো যায় <small>কিছু না বাছলে সারা দেশে</small></span>
            <input type="hidden" name="areas_shown" value="1">
            <div class="pf-cats mb-3" data-field="areas">@foreach(['dhaka' => 'ঢাকা শহর', 'dhaka_sub' => 'ঢাকার আশপাশ', 'outside' => 'ঢাকার বাইরে'] as $k => $l)<label class="pf-cat"><input type="checkbox" name="areas[]" value="{{ $k }}" @checked(in_array($k, $areas, true))><span>{{ $l }}</span></label>@endforeach</div>
            <div class="pf-grid">
                <div class="pf-field"><label for="fGram">ডেলিভারির ওজন (গ্রাম)</label><input type="text" name="weight_grams" id="fGram" value="{{ $val('weight_grams') }}" class="form-control" inputmode="numeric"><div class="pf-hint">মোড়কসহ। খালি রাখলে প্যাকের মাপ থেকে বসবে।</div></div>
                <div class="pf-field"><label for="fMin">একবারে কমপক্ষে কয়টি</label><input type="text" name="min_qty" id="fMin" value="{{ $val('min_qty') }}" class="form-control" inputmode="numeric" placeholder="১"></div>
                <div class="pf-field"><label for="fMax">একজন সর্বোচ্চ কয়টি</label><input type="text" name="max_qty" id="fMax" value="{{ $val('max_qty') }}" class="form-control" inputmode="numeric" placeholder="সীমা নেই"></div>
                <div class="pf-field"><label for="fSort">তালিকায় কত নম্বরে</label><input type="text" name="sort_order" id="fSort" value="{{ $val('sort_order', $product->sort_order ?? 0) }}" class="form-control" inputmode="numeric"><div class="pf-hint">ছোট সংখ্যা আগে। তালিকায় টেনেও সাজানো যায়।</div></div>
                <div class="pf-field"><label for="fSku">SKU</label><input type="text" name="sku" id="fSku" value="{{ $val('sku') }}" maxlength="100" class="form-control font-monospace" placeholder="খালি রাখলে নিজে বসবে"></div>
                <div class="pf-field"><label for="fBar">বারকোড</label><input type="text" name="barcode" id="fBar" value="{{ $val('barcode') }}" maxlength="60" class="form-control font-monospace" placeholder="স্ক্যানার দিয়ে পড়ুন বা লিখুন"></div>
                @if($seeCost)<div class="pf-field"><label for="fSup">কার কাছ থেকে কেনা <small>ক্রেতা দেখেন না</small></label><input type="text" name="supplier" id="fSup" value="{{ $val('supplier') }}" maxlength="150" class="form-control"></div>@endif
            </div>
        </details>

        <details class="pf-card" id="s-seo" @if($product->meta_title || $product->meta_description) open @endif>
            <summary><h2>গুগলের জন্য</h2><span class="pf-sub">না দিলে নাম ও সংক্ষেপ থেকে বসবে</span></summary>
            <div class="pf-field mb-3"><label for="fMt">শিরোনাম</label><input type="text" name="meta_title" id="fMt" value="{{ $val('meta_title') }}" maxlength="160" class="form-control"></div>
            <div class="pf-field mb-3"><label for="fMd">বর্ণনা</label><textarea name="meta_description" id="fMd" rows="2" maxlength="300" class="form-control">{{ $val('meta_description') }}</textarea></div>
            <div class="pf-field"><label for="fSlug">লিংকের নাম</label><input type="text" name="slug" id="fSlug" value="{{ $val('slug') }}" maxlength="200" class="form-control font-monospace" placeholder="ইংরেজিতে; খালি রাখলে নিজে বসবে"><div class="pf-hint">বদলালে পুরনো লিংক নিজে থেকেই নতুনটিতে যাবে।</div></div>
        </details>
    </div>

    <aside class="pf-side">
        <nav class="pf-card pf-index" aria-label="ফর্মের ভাগ"><h2>ভাগগুলো</h2>@foreach($sections as $id => $l)<a href="#{{ $id }}">{{ $l }}</a>@endforeach</nav>
        @if($isEdit)
            <section class="pf-card">
                <h2>বিক্রি</h2>
                <dl class="pf-facts">
                    <dt>মোট</dt><dd>@bn($product->sales_count ?? 0)টি</dd>
                    <dt>৩০ দিনে</dt><dd>@bn($sold30)টি</dd>
                    <dt>শেষ অর্ডার</dt><dd>@if($lastSale){{ Bn::date($lastSale->created_at) }} @if($lastOrder && \App\Http\Middleware\RoleMiddleware::canOpen(auth()->user(), 'admin.ecommerce-orders'))<a href="{{ route('admin.ecommerce-orders', ['search' => $lastOrder]) }}">দেখুন</a>@endif @else এখনো নেই @endif</dd>
                </dl>
            </section>
            <section class="pf-card">
                <h2>শেষ বদল</h2>
                <ul class="pr-logs">@forelse($logs as $l)@include('admin.products._changes')@empty<li class="text-muted">এখনো কোনো বদল নেই</li>@endforelse</ul>
                @if($logs->count() >= 8)<a href="{{ route('admin.products.history', $product->id) }}">সব দেখুন</a>@endif
            </section>
        @endif
    </aside>

    <div class="pf-savebar">
        <span class="pf-state" id="pfState" aria-live="polite">{{ $product->is_draft ? 'এটি খসড়া। দোকানে দেখাচ্ছে না।' : '' }}</span>
        <button type="submit" name="draft" value="1" class="btn btn-outline-secondary" title="দাম না জানলেও রাখা যায়, দোকানে দেখাবে না">খসড়া রাখুন</button>
        @if($isEdit && $nextId)<button type="submit" name="then" value="next" class="btn btn-outline-secondary">সেভ করে পরেরটা</button>@endif
        @unless($isEdit)<button type="submit" name="then" value="another" class="btn btn-outline-secondary">সেভ করে আরেকটি</button>@endunless
        <button type="submit" name="then" value="stay" id="pfSave" class="btn btn-primary" title="Ctrl + S">{{ $isEdit ? 'সেভ করুন' : 'পণ্য তুলুন' }}</button>
    </div>
</form>

@if($isEdit)
<div class="modal fade" id="pfSizes" tabindex="-1" aria-labelledby="pfSizesT" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('admin.products.sizes', $product->id) }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title fw-bold" id="pfSizesT">আরও মাপ বানান</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
        <div class="modal-body">
            <p class="pf-hint">ছবি, লেখা ও ক্যাটাগরি এই পণ্য থেকে যাবে। খালি সারি বাদ পড়বে। ফর্মে না-সেভ করা বদল থাকলে আগে সেভ করুন।</p>
            @for($i = 0; $i < 4; $i++)
                <div class="pf-sizerow"><input name="rows[{{ $i }}][amount]" class="form-control" inputmode="decimal" placeholder="{{ ['১', '২', '৫', '১০'][$i] }}" aria-label="মাপ"><select name="rows[{{ $i }}][unit]" class="form-select" aria-label="একক">@foreach(Product::UNITS as $k => [$w])<option value="{{ $k }}" @selected(($product->unit ?: 'kg') === $k)>{{ $w }}</option>@endforeach</select><input name="rows[{{ $i }}][price]" class="form-control" inputmode="decimal" placeholder="দাম ৳" aria-label="দাম"><input name="rows[{{ $i }}][stock]" class="form-control" inputmode="numeric" placeholder="স্টক" aria-label="স্টক"></div>
            @endfor
        </div>
        <div class="modal-footer"><button class="btn btn-primary pr-btn">মাপগুলো বানান</button></div>
    </form></div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('js/admin-product-form.js') }}?v={{ @filemtime(public_path('js/admin-product-form.js')) ?: 1 }}"></script>
@endpush

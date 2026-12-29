@extends('layouts.admin')

@php
    use App\Support\Bn;
    use App\Support\ProductFilters as PF;
    $bn = \App\Models\Product::TYPE_LABELS_BN;
    $trash = $f['status'] === 'trash';
    $base = route('admin.products.' . $type);
    // a link that changes one thing and keeps the rest of what is being looked at
    $now = array_filter(request()->only(['q', 'category_id', 'status', 'stock', 'more', 'brand', 'min', 'max', 'sort', 'dir', 'per']), fn ($v) => is_scalar($v) && $v !== '');
    $link = fn (array $set) => $base . (($q = http_build_query(array_filter(array_merge($now, $set), fn ($v) => $v !== null && $v !== ''))) ? '?' . $q : '');
    $on = PF::on($f);
    $hidden = array_diff_key($on, ['q' => 1]);
    $canDelete = auth()->user()->hasPermission('catalog.delete');
    $sortLink = fn (string $k) => $link(['sort' => $k, 'dir' => $f['sort'] === $k && $f['dir'] === 'asc' ? 'desc' : 'asc']);
    $arrow = fn (string $k) => $f['sort'] === $k ? ($f['dir'] === 'asc' ? ' ▲' : ' ▼') : '';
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
        <a href="{{ route('admin.products.categories', $type) }}" class="btn btn-outline-secondary pr-btn">ক্যাটাগরি</a>
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary pr-btn" data-bs-toggle="dropdown" aria-expanded="false">আরও কাজ</button>
            <ul class="dropdown-menu dropdown-menu-end pr-menu">
                <li><a class="dropdown-item" href="{{ route('admin.products.export', ['type' => $type] + $now) }}" data-no-loading>এক্সেলে নামান ({{ $on ? 'যা দেখছেন' : 'সব' }}, @bn($products->total())টি)</a></li>
                <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#prImport">এক্সেল থেকে তুলুন</button></li>
                <li><a class="dropdown-item" href="{{ route('products.' . $type) }}" target="_blank" rel="noopener">দোকানের পাতা দেখুন</a></li>
                @if(\App\Http\Middleware\RoleMiddleware::canOpen(auth()->user(), 'admin.purchases.' . $type))
                    <li><a class="dropdown-item" href="{{ route('admin.purchases.' . $type, ['low' => 1]) }}">কম থাকা পণ্য কিনতে মেমো করুন</a></li>
                @endif
                @if(\App\Http\Middleware\RoleMiddleware::canOpen(auth()->user(), 'admin.products.shop-text'))
                    <li><a class="dropdown-item" href="{{ route('admin.products.shop-text', $type) }}">দোকানের ব্যানার ও কথা</a></li>
                @endif
            </ul>
        </div>
    </div>
@endsection

@section('content')
<div class="d-flex flex-column gap-3" id="prPage" data-type="{{ $type }}" data-quick="{{ url('/admin/products') }}" data-order="{{ route('admin.products.order') }}" data-total="{{ $products->total() }}" @if(session('pr_clear')) data-clear @endif>

    <nav class="pr-chips" aria-label="পণ্যের ধরন">
        <a class="pr-chip" href="{{ route('admin.products.index') }}">সব ধরন</a>
        @foreach($bn as $tKey => $tLabel)
            <a class="pr-chip {{ $type === $tKey ? 'is-active' : '' }}" @if($type === $tKey) aria-current="page" @endif href="{{ route('admin.products.' . $tKey) }}">{{ $tLabel }}</a>
        @endforeach
    </nav>

    @include('admin.products._undo')

    {{-- each number is the rows behind it --}}
    <div class="pr-kpis">
        @foreach([
            ['মোট পণ্য', $counts['total'], ['status' => null, 'stock' => null, 'more' => null], ! $f['status'] && ! $f['stock'] && ! $f['more'], 'primary'],
            ['দোকানে দেখাচ্ছে', $counts['active'], ['status' => 'active'], $f['status'] === 'active', 'success'],
            ['কম আছে', $counts['low'], ['stock' => 'low'], $f['stock'] === 'low', 'warning'],
            ['স্টক নেই', $counts['out'], ['stock' => 'out'], $f['stock'] === 'out', 'danger'],
            ['মেয়াদ শেষের পথে', $counts['expiring'], ['stock' => 'expiring'], $f['stock'] === 'expiring', 'warning'],
            ['মেয়াদ শেষ', $counts['expired'], ['stock' => 'expired'], $f['stock'] === 'expired', 'danger'],
        ] as [$kLabel, $kValue, $kSet, $kOn, $kTone])
            <a href="{{ $link($kOn && $kLabel !== 'মোট পণ্য' ? array_map(fn () => null, $kSet) : $kSet) }}" class="pr-kpi pr-kpi--{{ $kTone }} {{ $kOn ? 'is-active' : '' }}" @if($kOn) aria-current="true" @endif>
                <span class="pr-kpi__label">{{ $kLabel }}</span>
                <span class="pr-kpi__value">@bn($kValue)</span>
            </a>
        @endforeach
    </div>
    <div class="pr-money">
        <span>আজ বিক্রি <b>{{ Bn::tk($money['today']) }}</b></span>
        <span>এ মাসে বিক্রি <b>{{ Bn::tk($money['month']) }}</b></span>
        <span>স্টকের দাম (বিক্রির দরে) <b>{{ Bn::tk($money['sale']) }}</b></span>
        @if($money['cost'] !== null)<span>কেনা দরে <b>{{ Bn::tk($money['cost']) }}</b>@if($money['unknown']) <a href="{{ $link(['more' => 'nocost']) }}">(@bn($money['unknown'])টির কেনা দাম লেখা নেই)</a>@endif</span>@endif
    </div>

    <form action="{{ $base }}" method="GET" id="prFilterForm" role="search" class="adm-card p-3 pr-filter" data-no-loading>
        <div class="pr-searchrow">
            <div class="pr-search">
                <input type="search" name="q" id="prSearch" value="{{ $f['q'] }}" maxlength="100" class="form-control pr-search__input" placeholder="নাম, ব্র্যান্ড, ক্যাটাগরি, SKU বা বারকোড" autocomplete="off" enterkeyhint="search" aria-label="পণ্য খুঁজুন">
                <button type="submit" class="btn btn-primary pr-search__go">খুঁজুন</button>
            </div>
            <button type="button" class="btn btn-outline-secondary pr-btn" id="prScan" hidden>বারকোড স্ক্যান</button>
            <button type="button" class="btn btn-outline-secondary pr-btn" id="prMoreBtn" aria-expanded="{{ $hidden ? 'true' : 'false' }}" aria-controls="prMore">ছাঁকনি{{ $hidden ? ' (' . Bn::num(count($hidden)) . ')' : '' }}</button>
            <div class="pr-view" role="group" aria-label="দেখার ধরন">
                <button type="button" class="pr-view__btn" data-view="grid">কার্ড</button>
                <button type="button" class="pr-view__btn" data-view="table">তালিকা</button>
            </div>
        </div>
        <div class="pr-more" id="prMore" @unless($hidden) hidden @endunless>
            <label>ক্যাটাগরি
                <select name="category_id" class="form-select"><option value="">সব</option>
                    @foreach($categories as $cat)<option value="{{ $cat->id }}" @selected($f['category_id'] === $cat->id)>{{ $cat->parent_id ? '— ' : '' }}{{ $cat->name }} ({{ Bn::num($cat->products_count) }})</option>@endforeach
                </select></label>
            <label>দেখানো
                <select name="status" class="form-select"><option value="">সব</option>
                    @foreach(PF::STATUS as $k => $l)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $l }} ({{ Bn::num($counts[$k] ?? 0) }})</option>@endforeach
                </select></label>
            <label>স্টক ও মেয়াদ
                <select name="stock" class="form-select"><option value="">সব</option>
                    @foreach(PF::STOCK as $k => $l)<option value="{{ $k }}" @selected($f['stock'] === $k)>{{ $l }} ({{ Bn::num($counts[$k]) }})</option>@endforeach
                </select></label>
            <label>আরও
                <select name="more" class="form-select"><option value="">সব</option>
                    @foreach(PF::MORE as $k => $l)<option value="{{ $k }}" @selected($f['more'] === $k)>{{ $l }}</option>@endforeach
                </select></label>
            <label>ব্র্যান্ড
                <select name="brand" class="form-select"><option value="">সব</option>
                    @foreach($brands as $b)<option value="{{ $b }}" @selected($f['brand'] === $b)>{{ $b }}</option>@endforeach
                </select></label>
            <label>দাম থেকে<input type="text" inputmode="decimal" name="min" value="{{ $f['min'] !== null ? Bn::digits($f['min']) : '' }}" class="form-control"></label>
            <label>দাম পর্যন্ত<input type="text" inputmode="decimal" name="max" value="{{ $f['max'] !== null ? Bn::digits($f['max']) : '' }}" class="form-control"></label>
            <label>সাজানো
                <select name="sort" class="form-select">@foreach(PF::SORT as $k => $l)<option value="{{ $k }}" @selected($f['sort'] === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>প্রতি পাতায়
                <select name="per" class="form-select">@foreach(PF::PER as $n)<option value="{{ $n }}" @selected($f['per'] === $n)>{{ Bn::num($n) }}টি</option>@endforeach</select></label>
            <button type="submit" class="btn btn-primary pr-btn">দেখান</button>
        </div>
        <div class="pr-chips pr-cats" aria-label="ক্যাটাগরি">
            <a class="pr-chip {{ ! $f['category_id'] ? 'is-active' : '' }}" href="{{ $link(['category_id' => null]) }}">সব ক্যাটাগরি</a>
            @foreach($categories->filter(fn ($c) => $c->products_count > 0 || $c->id === $f['category_id']) as $cat)
                <a class="pr-chip {{ $f['category_id'] === $cat->id ? 'is-active' : '' }}" href="{{ $link(['category_id' => $cat->id]) }}">{{ $cat->name }}<span class="pr-chip__n">@bn($cat->products_count)</span></a>
            @endforeach
        </div>
        <div class="pr-found">
            <b>@bn($products->total())টি পণ্য</b>
            @foreach($on as $k => $words)<a class="pr-onchip" href="{{ $link([$k => null]) }}" aria-label="{{ $words }} বাদ দিন">{{ $words }} <span aria-hidden="true">×</span></a>@endforeach
            @if($on)<a class="pr-clear" href="{{ $base }}">সব ছাঁকনি মুছুন</a>@endif
            @if(! $on && $f['sort'] === '' && $products->count() > 1)<button type="button" class="btn btn-outline-secondary pr-act ms-auto" id="prSortBtn">ক্রম সাজান</button>@endif
        </div>
    </form>

    @if($trash && $counts['trash'] && $canDelete)
        <form method="POST" action="{{ route('admin.products.trash.empty') }}" class="pr-undo" data-confirm="ট্র্যাশের {{ Bn::num($counts['trash']) }}টি পণ্য চিরতরে মুছে যাবে। আর ফেরানো যাবে না। মুছবেন?">
            @csrf<input type="hidden" name="type" value="{{ $type }}">
            <span>ট্র্যাশের পণ্য দোকানে দেখায় না।</span><button class="btn btn-outline-danger pr-act">ট্র্যাশ খালি করুন</button>
        </form>
    @endif

    @if($products->isEmpty())
        <div class="adm-card pr-empty">
            @if($on)
                <div class="pr-empty__title">এই ছাঁকনিতে কিছু মেলেনি</div>
                <p class="text-muted mb-3">একটি ছাঁকনি বাদ দিয়ে দেখুন, বা বানানটি মিলিয়ে নিন।</p>
                <a href="{{ $base }}" class="btn btn-primary pr-btn">সব পণ্য দেখুন</a>
            @else
                <div class="pr-empty__title">এখনো কোনো পণ্য নেই</div>
                <p class="text-muted mb-3">একটি একটি করে তুলতে পারেন, অথবা অনেকগুলো একসঙ্গে এক্সেল থেকে।</p>
                <a href="{{ route('admin.products.create', ['type' => $type]) }}" class="btn btn-primary pr-btn">প্রথম পণ্য তুলুন</a>
                <button type="button" class="btn btn-outline-secondary pr-btn" data-bs-toggle="modal" data-bs-target="#prImport">এক্সেল থেকে তুলুন</button>
            @endif
        </div>
    @else
        <form method="POST" action="{{ route('admin.products.bulk') }}" class="pr-bulk adm-card" id="prBulk" hidden>
            @csrf
            <input type="hidden" name="preview" value="1"><input type="hidden" name="type" value="{{ $type }}"><input type="hidden" name="back" value="{{ request()->fullUrl() }}">
            <input type="hidden" name="all" value="1" id="prAllFlag" disabled>
            @foreach($now as $k => $v)<input type="hidden" name="f[{{ $k }}]" value="{{ $v }}">@endforeach
            <b><span id="prBulkCount">০</span>টি বাছা হয়েছে</b>
            @if($products->total() > $products->count())<button type="button" class="btn btn-outline-secondary pr-act" id="prBulkAll">এই ছাঁকনির সব @bn($products->total())টি বাছুন</button>@endif
            <select name="action" class="form-select w-auto" aria-label="কী করবেন" required>
                @if($trash)
                    <option value="restore">ফিরিয়ে আনুন</option>
                @else
                    <option value="show">দোকানে দেখান</option>
                    <option value="hide">লুকান</option>
                    <option value="price" data-ask="কত % বাড়বে (কমাতে −)">দাম % বদলান</option>
                    <option value="offer" data-ask="ছাড় কত %" data-until="1">ছাড় দিন</option>
                    <option value="offer_off">ছাড় তুলে নিন</option>
                    <option value="stock" data-ask="স্টক কতটি">স্টক বসান</option>
                    <option value="category" data-ask="cat">ক্যাটাগরি বদলান</option>
                    <option value="brand" data-ask="ব্র্যান্ডের নাম">ব্র্যান্ড বসান</option>
                    <option value="badge" data-ask="ব্যাজ (খালি = তুলে নিন)" data-may="1">ব্যাজ বসান</option>
                    <option value="expiry" data-ask="মেয়াদ, দিন/মাস/বছর" data-may="1">মেয়াদ বসান</option>
                    <option value="reorder" data-ask="কতটিতে নামলে জানাবে" data-may="1">সতর্কসীমা বসান</option>
                    <option value="feature">বিশেষ পণ্য করুন</option>
                    <option value="unfeature">বিশেষ থেকে নামান</option>
                    @if($canDelete)<option value="delete">ট্র্যাশে দিন</option>@endif
                @endif
            </select>
            <input type="text" name="value" class="form-control w-auto" id="prBulkNum" maxlength="150" hidden disabled aria-label="কত">
            <select name="value" class="form-select w-auto" id="prBulkCat" hidden disabled aria-label="নতুন ক্যাটাগরি">
                @foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
                <option value="">ক্যাটাগরি ছাড়া</option>
            </select>
            <input type="text" name="until" class="form-control w-auto" id="prBulkUntil" maxlength="20" hidden disabled placeholder="ছাড় কবে শেষ (না দিলেও চলে)" aria-label="ছাড় শেষের তারিখ">
            <button type="submit" class="btn btn-primary pr-btn">করুন</button>
            <button type="button" class="btn btn-outline-secondary pr-btn" id="prBulkCsv" data-href="{{ route('admin.products.export') }}">এক্সেলে নামান</button>
            <button type="button" class="btn btn-outline-secondary pr-btn" id="prBulkLabels" data-href="{{ route('admin.products.labels') }}">লেবেল প্রিন্ট</button>
            <button type="button" class="btn btn-outline-secondary pr-btn" id="prBulkNone">বাছাই মুছুন</button>
        </form>

        <div class="pr-legend">
            <label class="pr-allpick"><input type="checkbox" data-pr-all> এই পাতার সব বাছুন</label>
            <span><i class="pr-dot pr-dot--success"></i>আছে</span><span><i class="pr-dot pr-dot--warning"></i>কম আছে</span><span><i class="pr-dot pr-dot--danger"></i>নেই বা মেয়াদ শেষ</span><span><i class="pr-dot pr-dot--info"></i>প্রি-অর্ডার</span>
            @unless($trash)<span class="text-muted">দাম বা স্টকের উপর চাপলে এখানেই বদলানো যায়।</span>@endunless
        </div>

        <div class="pr-grid" id="prGrid">
            @foreach($products as $prod)@include('admin.products._card')@endforeach
        </div>

        <div class="adm-card p-0 pr-tablewrap d-none" id="prTableWrap">
            <div class="table-responsive">
                <table class="table align-middle mb-0 pr-table">
                    <thead>
                        <tr>
                            <th class="ps-3"><input type="checkbox" data-pr-all aria-label="এই পাতার সব বাছুন"></th>
                            <th><a href="{{ $sortLink('title') }}">পণ্য{{ $arrow('title') }}</a></th>
                            <th>ক্যাটাগরি</th>
                            <th class="text-end"><a href="{{ $sortLink('price') }}">দাম{{ $arrow('price') }}</a></th>
                            <th class="text-center"><a href="{{ $sortLink('stock') }}">স্টক{{ $arrow('stock') }}</a></th>
                            <th><a href="{{ $sortLink('expires') }}">মেয়াদ{{ $arrow('expires') }}</a></th>
                            <th class="text-center"><a href="{{ $sortLink('sold') }}">বিক্রি{{ $arrow('sold') }}</a></th>
                            <th class="text-center">দোকানে</th>
                            <th class="text-end pe-3">কাজ</th>
                        </tr>
                    </thead>
                    <tbody>@foreach($products as $prod)@include('admin.products._row')@endforeach</tbody>
                </table>
            </div>
        </div>

        @if($products->hasPages())<div class="d-flex justify-content-center">{{ $products->links() }}</div>@endif
    @endif
</div>

<div class="modal fade" id="prImport" tabindex="-1" aria-labelledby="prImportT" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('admin.products.import') }}" enctype="multipart/form-data">
            @csrf<input type="hidden" name="preview" value="1">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="prImportT">এক্সেল থেকে তুলুন</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body">
                <ol class="pr-steps">
                    <li>আগে “এক্সেলে নামান” চেপে ফাইলটি নিন।</li>
                    <li>Excel-এ দাম, স্টক বা অন্য ঘর বদলান। নতুন সারিতে নতুন পণ্য লেখা যায়।</li>
                    <li>“CSV UTF-8” নামে সেভ করে এখানে দিন।</li>
                </ol>
                <input type="file" name="sheet" class="form-control" accept=".csv,text/csv" required aria-label="ফাইল">
                <p class="pf-hint mt-2 mb-0">পরের পাতায় কী কী বদলাবে দেখানো হবে। আপনি হ্যাঁ বলার আগে কিছু সেভ হবে না।</p>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary pr-btn">দেখে নিন</button></div>
        </form>
    </div>
</div>
<dialog class="pr-scan" id="prScanBox"><video playsinline muted></video><button type="button" class="btn btn-outline-secondary pr-btn">বন্ধ করুন</button></dialog>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-products.js') }}?v={{ @filemtime(public_path('js/admin-products.js')) ?: 1 }}"></script>
@endpush

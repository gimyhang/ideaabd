@extends('layouts.app')

@section('title', ($product->meta_title ?: $product->title) . ' | আইডিয়া প্রকাশন')
@php
    // link preview (WhatsApp / Facebook / Messenger): the product picture, its price and a short summary
    $productShareImage = $product->image_url;
    $productPriceLine  = $product->final_price > 0 ? 'মূল্য ৳' . \App\Support\Bn::num(round($product->final_price)) : '';
    $productSummary    = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($product->summary ?: $product->description)))), 160);
    $productPageUrl    = route('products.show', ['type' => $product->type, 'slug' => $product->slug]);
@endphp
@section('og_type', 'product')
@section('og_image', $productShareImage)
@section('og_url', $productPageUrl)
@section('og_description', $product->meta_description ?: trim($productPriceLine . ($productPriceLine && $productSummary ? ' — ' : '') . $productSummary) ?: $product->title)

@section('content')
<div class="product-detail-wrapper bg-light min-vh-100 py-3 py-md-4" style="--shop-theme-primary: {{ $color }}">
    <div class="container">

        <!-- ═══ BREADCRUMB ═══ -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none text-muted">হোম</a></li>
                <li class="breadcrumb-item">
                    <a href="{{ route($product->shop_route) }}" class="text-decoration-none text-muted">
                        {{ $product->type_label_bn }}
                    </a>
                </li>
                @if($product->category)
                    <li class="breadcrumb-item">
                        <a href="{{ route($product->shop_route, ['category' => $product->category->slug]) }}" class="text-decoration-none text-muted">
                            {{ $product->category->name }}
                        </a>
                    </li>
                @endif
                <li class="breadcrumb-item active text-primary fw-semibold text-truncate" aria-current="page" style="max-width: 250px;">
                    {{ $product->title }}
                </li>
            </ol>
        </nav>

        <!-- ═══ MAIN PRODUCT CONTAINER ═══ -->
        <div class="bg-white rounded-4 border shadow-sm p-3 p-md-4 mb-4">
            <div class="row g-4 g-lg-5">
                
                <!-- Left: Product Image Gallery -->
                <div class="col-lg-5">
                    <div class="product-gallery-sticky sticky-top" style="top: 80px;">
                        <div class="position-relative overflow-hidden rounded-4 bg-light border p-2 mb-3 text-center" 
                             style="aspect-ratio: 1 / 1.1; max-height: 440px;">
                            <img id="mainProductImage" 
                                 src="{{ $product->image_url }}" 
                                 alt="{{ $product->cover_alt ?: $product->title }}" 
                                 class="w-100 h-100 object-fit-contain d-block rounded-3 transition-all"
                                 onerror="this.onerror=null; this.src='{{ asset('assets/images/placeholder-product.svg') }}';">
                            
                            @if($product->onOffer())
                                <span class="position-absolute top-0 start-0 m-2.5 badge bg-danger text-white rounded-pill shadow-xs fw-bold px-2.5 py-1" style="font-size: 13px; z-index: 3;">
                                    {{ \App\Support\Bn::digits($product->discount_percent) }}% ছাড়
                                </span>
                            @endif

                            @if(!empty($product->badge))
                                <span class="position-absolute top-0 end-0 m-2.5 badge bg-primary text-white rounded-pill shadow-xs fw-bold px-2.5 py-1">
                                    {{ $product->badge }}
                                </span>
                            @endif
                        </div>

                        <!-- Gallery Thumbnails if any -->
                        @php
                            $galleryList = $product->gallery_list;
                            if (empty($galleryList) && !empty($product->cover_image)) {
                                $galleryList = [$product->image_url];
                            }
                        @endphp
                        @if(count($galleryList) > 1)
                            <div class="d-flex align-items-center gap-2 overflow-x-auto no-scrollbar py-1">
                                @foreach($galleryList as $gImg)
                                    <button type="button" class="btn p-1 border rounded-3 bg-light flex-shrink-0" 
                                            style="width: 64px; height: 64px;" 
                                            onclick="document.getElementById('mainProductImage').src='{{ $gImg }}'">
                                        <img src="{{ $gImg }}" alt="Thumbnail" class="w-100 h-100 object-fit-cover rounded-2">
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Right: Product Info & Purchase Actions -->
                <div class="col-lg-7">
                    <div class="d-flex flex-column h-100">
                        
                        <!-- Category & Brand Badge -->
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-1 fw-bold" style="font-size: 11px;">
                                <i class="{{ ['stationery' => 'fas fa-pen-nib', 'grocery' => 'fas fa-basket-shopping'][$product->type] ?? 'fas fa-blender' }} me-1"></i>
                                {{ $product->category?->name ?? $product->type_label_bn }}
                            </span>
                            @if(!empty($product->brand))
                                <span class="badge bg-secondary-subtle text-dark rounded-pill px-2.5 py-1 small fw-semibold">
                                    ব্র্যান্ড: {{ $product->brand }}
                                </span>
                            @endif
                            @if($product->isExpired())
                                <span class="badge bg-danger-subtle text-danger rounded-pill px-2.5 py-1 small fw-semibold">এখন বিক্রি হচ্ছে না</span>
                            @elseif($product->stock_status === 'pre_order')
                                <span class="badge bg-warning-subtle text-dark rounded-pill px-2.5 py-1 small fw-semibold">প্রি-অর্ডার চলছে{{ ($when = $product->arrivalText()) ? ' · ' . $when . ' আসবে' : '' }}</span>
                            @elseif($product->isBuyable())
                                <span class="badge bg-success-subtle text-success rounded-pill px-2.5 py-1 small fw-semibold">স্টকে আছে@if($product->isLow()), মাত্র @bn($product->stock)টি @endif</span>
                            @else
                                <span class="badge bg-danger-subtle text-danger rounded-pill px-2.5 py-1 small fw-semibold">স্টক শেষ</span>
                            @endif
                        </div>

                        <!-- 1. প্রোডাক্ট নাম -->
                        <h1 class="fw-bold text-dark mb-2.5 fs-3" style="line-height: 1.35;">
                            {{ $product->title }}
                        </h1>

                        <!-- 2. মূল্য (ছাড় ব্যাজ প্রোডাক্টের মাথায় স্থানান্তরিত) -->
                        <div class="d-flex flex-wrap align-items-center gap-3 mb-2.5 p-3 bg-light rounded-4 border">
                            <div class="d-flex align-items-baseline gap-2">
                                <span class="fs-2 fw-black text-primary" style="line-height: 1;">
                                    ৳@bn(round($product->final_price))
                                </span>
                                @if($product->onOffer())
                                    <span class="fs-5 text-muted text-decoration-line-through">
                                        ৳@bn(round($product->price))
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-3 pb-3 mb-3 border-bottom text-muted small">
                            @if($product->reviews_count > 0)
                                <a href="#pdReviews" class="pd-stars" aria-label="{{ number_format($product->rating, 1) }} / 5">@for($i = 1; $i <= 5; $i++)<i class="fa-solid fa-star {{ $i <= round($product->rating) ? 'on' : '' }}"></i>@endfor <span>@bn($product->reviews_count)টি রিভিউ</span></a>
                            @endif
                            @if(!empty($product->sku))
                                <span>SKU: <strong class="text-dark font-monospace">{{ $product->sku }}</strong></span>
                            @endif
                            @if(!empty($product->warranty))
                                <span class="text-success fw-semibold"><i class="fa-solid fa-shield-halved me-1"></i>{{ $product->warranty }}</span>
                            @endif
                        </div>

                        <!-- Summary -->
                        @if(!empty($product->summary))
                            <p class="text-muted small mb-4" style="line-height: 1.6; font-size: 14px;">
                                {{ $product->summary }}
                            </p>
                        @endif

                        @if($variants->count() > 1)
                            <div class="mb-4">
                                <div class="fw-bold small mb-2">কোন মাপ নেবেন</div>
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach($variants as $v)
                                        <a href="{{ route('products.show', ['type' => $v->type, 'slug' => $v->slug]) }}" class="pd-variant {{ $v->id === $product->id ? 'is-on' : '' }} {{ $v->isBuyable() ? '' : 'is-out' }}" @if($v->id === $product->id) aria-current="true" @endif><b>{{ $v->variant_label ?: $v->title }}</b><span>৳@bn(round($v->final_price))</span></a>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <!-- Quantity & Purchase Buttons -->
                        @php $can = $product->isBuyable(); $pd = \App\Support\ShopCatalog::forCart($product); $maxQty = max(1, $pd['max']); @endphp
                        <div class="mb-4">
                            @if($can)<label class="form-label fw-bold text-dark small mb-2" for="itemQty">পরিমাণ</label>@endif
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                @if($can)
                                <div class="pd-qty">
                                    <button type="button" data-qty="-1" aria-label="একটি কমান">−</button>
                                    <input type="text" id="itemQty" value="@bn($pd['min'])" data-n="{{ $pd['min'] }}" data-min="{{ $pd['min'] }}" data-max="{{ $maxQty }}" readonly>
                                    <button type="button" data-qty="1" aria-label="একটি বাড়ান">+</button>
                                </div>
                                <button type="button" class="btn btn-primary px-4 py-2.5 fw-bold" data-pd-add>
                                    {{ $product->stock_status === 'pre_order' ? 'প্রি-অর্ডার করুন' : 'কার্টে যোগ করুন' }}
                                </button>
                                <button type="button" class="btn btn-outline-dark px-4 py-2.5 fw-bold" data-pd-add data-go="{{ route('cart') }}">এখনই কিনুন</button>
                                @else
                                <form method="POST" action="{{ route('stock.alert') }}" class="pd-notify">
                                    @csrf
                                    <input type="hidden" name="item_type" value="product"><input type="hidden" name="item_id" value="{{ $product->id }}">
                                    <label for="pdPhone">আবার এলে জানাব। মোবাইল নম্বর দিন:</label>
                                    <div class="d-flex gap-2"><input id="pdPhone" type="tel" name="phone" class="form-control" value="{{ auth()->user()?->phone }}" placeholder="01XXXXXXXXX" required><button class="btn btn-primary fw-bold text-nowrap">জানিয়ে দিন</button></div>
                                </form>
                                @endif
                                <form method="POST" action="{{ route('products.wish', $product->id) }}">@csrf<button class="btn btn-outline-secondary py-2.5" aria-pressed="{{ $wished ? 'true' : 'false' }}"><i class="{{ $wished ? 'fa-solid' : 'fa-regular' }} fa-heart" aria-hidden="true"></i> {{ $wished ? 'পছন্দে আছে' : 'পছন্দে রাখুন' }}</button></form>
                                <button type="button" class="btn btn-outline-secondary py-2.5" data-pd-compare="{{ $product->id }}">তুলনায় নিন</button>

                                <x-share type="product" :id="$product->id" :url="$productPageUrl" :title="$product->title" :text="$product->title . ($productPriceLine ? ' — ' . $productPriceLine : '') . ' | আইডিয়া প্রকাশন'" :image="$productShareImage" :subtitle="$product->type_label_bn" heading="পণ্যটি শেয়ার করুন" />
                            </div>
                        </div>

                        @php
                            $areaList = $product->area_list;
                            $areas = ['dhaka' => 'ঢাকার ভেতরে', 'dhaka_sub' => 'ঢাকার আশপাশে', 'outside' => 'ঢাকার বাইরে'];
                            $free = (float) $s['free_delivery_threshold'];
                        @endphp
                        @if($product->mark_list)<p class="dz-card__notes mb-3">@foreach($product->mark_list as $m)<span>{{ \App\Models\Product::MARKS[$m] }}</span>@endforeach</p>@endif
                        <ul class="pd-facts mt-auto">
                            @if($pd['pack'] || $pd['per'])<li><b>মাপ</b>{{ implode(' · ', array_filter([$pd['pack'], $pd['per']])) }}</li>@endif
                            @if($product->expires_on && ! $product->isExpired())<li><b>মেয়াদ</b>@bnDate($product->expires_on) পর্যন্ত</li>@endif
                            @if($pd['pre'] && ($when = $product->arrivalText()))<li><b>কবে আসবে</b>{{ $when }}</li>@endif
                            @if($product->deal_qty > 1 && $product->deal_percent > 0)<li><b>বেশি নিলে কম</b>@bn($product->deal_qty)টি বা বেশি নিলে @bn((float) $product->deal_percent)% ছাড়</li>@endif
                            @if($product->min_qty > 1 || $product->max_qty)<li><b>কতটি নেওয়া যায়</b>{{ implode(', ', array_filter([$product->min_qty > 1 ? 'অন্তত ' . \App\Support\Bn::num($product->min_qty) . 'টি' : '', $product->max_qty ? 'সর্বোচ্চ ' . \App\Support\Bn::num($product->max_qty) . 'টি' : ''])) }}</li>@endif
                            <li class="pd-area"><b>আপনার এলাকায় যায়?</b>
                                <select id="pdArea" class="form-select" aria-label="আপনার এলাকা"><option value="">এলাকা বাছুন</option>
                                    @foreach($areas as $k => $w)
                                        @php $goes = ! $areaList || in_array($k, $areaList, true); @endphp
                                        <option @if(! $goes) data-no="1" @endif data-say="{{ $goes ? 'হ্যাঁ, যায়। ডেলিভারি ' . \App\Support\Bn::tk($s[\App\Support\CartPricing::AREAS[$k]]) . ($free > 0 ? '; ' . \App\Support\Bn::tk($free) . ' বা বেশি কিনলে ফ্রি।' : '।') : 'না, এই পণ্য এখানে পাঠানো যায় না।' }}">{{ $w }}</option>
                                    @endforeach
                                </select><p id="pdAreaSay" role="status"></p></li>
                            @if($notes['delivery'])<li><b>কখন পাবেন</b>{{ $notes['delivery'] }}</li>@endif
                            <li><b>ফেরত ও বদল</b>{{ $notes['returns'] ?: ($product->type === 'grocery' ? 'নেওয়ার সময় প্যাকেট ও মেয়াদ দেখে নিন' : 'নেওয়ার সময় দেখে নিন') }}</li>
                        </ul>
                    </div>
                </div>

            </div>
        </div>

        @if($product->specifications || trim((string) $product->description) !== '' || trim((string) $product->summary) !== '')
        <!-- ═══ SPECIFICATIONS & DESCRIPTION TABS ═══ -->
        <div class="bg-white rounded-4 border shadow-sm p-3 p-md-4 mb-4">
            <ul class="nav nav-pills mb-3 border-bottom pb-2 gap-2" id="prodTabs" role="tablist">
                @if(!empty($product->specifications) && count($product->specifications) > 0)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active rounded-pill fw-bold px-4" id="specs-tab" data-bs-toggle="pill" data-bs-target="#specs-pane" type="button" role="tab">
                            <i class="fa-solid fa-list-check me-1"></i>পণ্যের তথ্য
                        </button>
                    </li>
                @endif
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ empty($product->specifications) ? 'active' : '' }} rounded-pill fw-bold px-4" id="desc-tab" data-bs-toggle="pill" data-bs-target="#desc-pane" type="button" role="tab">
                        <i class="fa-solid fa-circle-info me-1"></i>বিস্তারিত বিবরণ
                    </button>
                </li>
            </ul>
            <div class="tab-content" id="prodTabsContent">
                @if(!empty($product->specifications) && count($product->specifications) > 0)
                    <div class="tab-pane fade show active py-2" id="specs-pane" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered rounded-3 overflow-hidden mb-0" style="font-size: 13.5px;">
                                <tbody>
                                    @foreach($product->specifications as $key => $val)
                                        <tr>
                                            <th class="bg-light text-dark fw-bold w-25 py-2.5 px-3">{{ \App\Models\Product::specLabel((string) $key) }}</th>
                                            <td class="text-secondary py-2.5 px-3">{{ $val }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
                <div class="tab-pane fade {{ empty($product->specifications) ? 'show active' : '' }} py-2" id="desc-pane" role="tabpanel">
                    <div class="prose text-dark lh-base" style="font-size: 14.5px;">
                        {!! nl2br(e($product->description ?: $product->summary)) !!}
                    </div>
                </div>
            </div>
        </div>
        @endif

        <!-- ═══ REVIEWS ═══ -->
        <section class="bg-white rounded-4 border shadow-sm p-3 p-md-4 mb-4" id="pdReviews">
            <h2 class="h5 fw-bold mb-3">ক্রেতাদের মতামত @if($reviews->isNotEmpty())<small class="text-muted">(@bn($product->reviews_count))</small>@endif</h2>
            <div class="row g-4">
                <div class="col-lg-7">
                    @forelse($reviews as $r)
                        <article class="pd-review"><b>{{ $r->user?->name ?: ($r->reviewer_name ?: 'ক্রেতা') }}</b> <span class="pd-stars" aria-label="{{ $r->rating }} / 5">@for($i = 1; $i <= 5; $i++)<i class="fa-solid fa-star {{ $i <= $r->rating ? 'on' : '' }}"></i>@endfor</span><p>{{ $r->comment }}</p><small class="text-muted">@bnDate($r->created_at)</small></article>
                    @empty
                        <p class="text-muted mb-0">এখনো কেউ মতামত দেননি। ব্যবহার করে থাকলে প্রথমটি আপনিই লিখুন।</p>
                    @endforelse
                </div>
                <form class="col-lg-5" method="POST" action="{{ route('reviews.store') }}">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}"><input type="text" name="review_hp_field" tabindex="-1" autocomplete="off" class="d-none" aria-hidden="true">
                    <label class="form-label fw-bold small" for="pdRate">কত তারা দেবেন</label>
                    <select id="pdRate" name="rating" class="form-select mb-2" required><option value="">বাছুন</option>@foreach([5 => 'খুব ভালো', 4 => 'ভালো', 3 => 'চলে', 2 => 'ভালো না', 1 => 'খারাপ'] as $n => $w)<option value="{{ $n }}">@bn($n) — {{ $w }}</option>@endforeach</select>
                    @guest<label class="form-label fw-bold small" for="pdName">আপনার নাম</label><input id="pdName" name="reviewer_name" class="form-control mb-2" maxlength="100" required>@endguest
                    <label class="form-label fw-bold small" for="pdText">কেমন লাগল</label><textarea id="pdText" name="comment" rows="3" class="form-control mb-2" minlength="3" maxlength="2000" required></textarea>
                    <button class="btn btn-primary fw-bold">মতামত দিন</button><small class="text-muted d-block mt-1">দেখে নিয়ে সাইটে দেখানো হবে।</small>
                </form>
            </div>
        </section>

        @if($together->isNotEmpty())
            <section class="mt-4"><h2 class="h4 fw-bold mb-3">একসঙ্গে কেনা হয়</h2><div class="sf-grid">@foreach($together as $rel)@include('frontend.products.partials.product-card', ['product' => $rel])@endforeach</div></section>
        @endif

        <!-- ═══ RELATED PRODUCTS ═══ -->
        @if($relatedProducts->count() > 0)
            <div class="mt-5">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h4 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        
                        <span>একই ধরনের আরও পণ্য</span>
                    </h4>
                    <a href="{{ route($product->shop_route) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold">
                        সব দেখুন →
                    </a>
                </div>
                <div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3">
                    @foreach($relatedProducts as $rel)
                        <div class="col d-flex">
                            @include('frontend.products.partials.product-card', ['product' => $rel])
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

    </div>
</div>

<!-- Mobile Sticky Purchase Bar (Device Friendly UX) -->
<div class="d-md-none fixed-bottom bg-white border-top shadow-lg p-2.5 z-3 d-flex align-items-center justify-content-between gap-2" style="z-index: 1050;">
    <div class="d-flex align-items-center gap-2 overflow-hidden">
        <img src="{{ $product->image_url }}" alt="{{ $product->title }}" class="rounded-2 object-fit-contain border bg-light" style="width: 42px; height: 42px;">
        <div class="overflow-hidden">
            <div class="fw-bold text-dark text-truncate small" style="max-width: 155px;">{{ $product->title }}</div>
            <div class="fw-black text-primary small">৳@bn(round($product->final_price))</div>
        </div>
    </div>
    @if($product->isBuyable())<button type="button" class="btn btn-primary px-3 py-2 fw-bold text-nowrap" data-pd-add>কার্টে নিন</button>@else<span class="fw-bold text-danger small">{{ $product->state()[1] }}</span>@endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var item = {!! json_encode(\App\Support\ShopCatalog::forCart($product), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
    var qty = document.getElementById('itemQty');
    window.addEventListener('load', function () { if (window.ideaSeen) window.ideaSeen({ id: item.id, title: item.title, price: item.price, image: item.image, type: item.type, url: item.url }); });
    var area = document.getElementById('pdArea');
    if (area) area.addEventListener('change', function () { var o = area.selectedOptions[0], p = document.getElementById('pdAreaSay'); p.textContent = o.dataset.say || ''; p.className = o.dataset.no ? 'is-no' : ''; });
    document.addEventListener('click', function (e) {
        var step = e.target.closest('[data-qty]'), add = e.target.closest('[data-pd-add]'), cmp = e.target.closest('[data-pd-compare]');
        if (step && qty) { qty.dataset.n = Math.min(+qty.dataset.max, Math.max(+qty.dataset.min, (+qty.dataset.n) + (+step.dataset.qty))); qty.value = (+qty.dataset.n).toLocaleString('bn-BD'); }
        if (add) {
            var n = qty ? +qty.dataset.n : item.min;
            if (window.IdeaShop.set(item, window.IdeaShop.count(item) + n)) {
                if (add.dataset.go) location.href = add.dataset.go;
                else if (window.siteNotice) window.siteNotice('কার্টে নেওয়া হয়েছে।');
            }
        }
        if (cmp) {
            var list = [];
            try { list = JSON.parse(localStorage.getItem('idea_compare') || '[]'); } catch (x) {}
            list = list.filter(function (i) { return i !== item.id; }).slice(-3).concat(item.id);
            try { localStorage.setItem('idea_compare', JSON.stringify(list)); } catch (x) {}
            location.href = @json(route('products.compare')) + '?ids=' + list.join(',');
        }
    });
})();
</script>
@endpush

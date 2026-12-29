{{-- One sliding row of shop products on the home page. $products, $id, $title, $route, $tone (Bootstrap colour) --}}
@if(isset($products) && $products->isNotEmpty())
<section class="mb-4">
    <div class="container">
        <div class="card p-3 p-md-4 border-0 shadow-sm rounded-4 bg-white position-relative" style="border: 1px solid #f1f5f9 !important;">
            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                <h4 class="fw-bold text-dark mb-0" style="font-size: clamp(1.05rem, 2.5vw, 1.35rem);">{{ $title }}</h4>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('{{ $id }}', -1)" title="পূর্ববর্তী" aria-label="পূর্ববর্তী">
                        <i class="fa-solid fa-chevron-left text-secondary" style="font-size: 11px;"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-light rounded-circle shadow-2xs border d-none d-md-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" onclick="scrollIdeaSlider('{{ $id }}', 1)" title="পরবর্তী" aria-label="পরবর্তী">
                        <i class="fa-solid fa-chevron-right text-secondary" style="font-size: 11px;"></i>
                    </button>
                    <a href="{{ route($route) }}" class="btn btn-outline-{{ $tone }} btn-sm rounded-pill px-3 fw-bold ms-1" style="font-size: 0.80rem;">
                        সব দেখুন <i class="fa-solid fa-arrow-right ms-0.5"></i>
                    </a>
                </div>
            </div>
            <div class="idea-slider-wrapper position-relative">
                <div class="idea-book-slider dz-track" id="{{ $id }}">
                    @foreach($products as $prod)
                        <div class="idea-slider-item idea-product-slider-item">@include('frontend.products.partials.product-card', ['product' => $prod])</div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>
@endif

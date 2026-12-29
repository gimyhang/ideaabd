{{-- One category as a row that slides under the finger or with the arrows. It never moves by itself. $id, $title, $items, $more, $n --}}
<section class="dz-row">
    <div class="dz-row__head">
        <h2 class="dz-row__title"><a href="{{ $more }}">{{ $title }}</a> <small>@bn($n)টি</small></h2>
        <div class="dz-row__tools">
            <button type="button" class="dz-arrow" data-dz-slide="{{ $id }}" data-dir="-1" aria-label="{{ $title }}: আগেরগুলো" hidden><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
            <button type="button" class="dz-arrow" data-dz-slide="{{ $id }}" data-dir="1" aria-label="{{ $title }}: পরেরগুলো" hidden><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
            <a href="{{ $more }}" class="dz-shopall" aria-label="{{ $title }}: সব দেখুন">সব দেখুন</a>
        </div>
    </div>
    <div class="idea-book-slider dz-track" id="{{ $id }}">
        @foreach($items as $p)<div class="idea-slider-item idea-product-slider-item">@include('frontend.products.partials.product-card', ['product' => $p])</div>@endforeach
    </div>
</section>

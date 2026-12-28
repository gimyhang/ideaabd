@php $pay = \App\Support\EbookShop::price($ebook); $full = (float) $ebook->price; @endphp
<div class="eb-price">
    @if($ebook->is_free)<b>ফ্রি</b>@if($full > 0)<s>৳@bn(round($full))</s>@endif
    @else<b>৳@bn(round($pay))</b>@if($pay < $full)<s>৳@bn(round($full))</s>@endif
    @endif
</div>

{{-- What a reader can do with an e-book, from a card: read, buy, look inside. Needs $ebook and $owned; $big = larger buttons with words. --}}
@php
    $shop = \App\Support\EbookShop::class;
    $slugOrId = $ebook->slug ?: $ebook->id;
    $out = $shop::released($ebook);
    $file = (bool) $shop::fullFile($ebook);
    $gratis = (bool) $ebook->is_free;
    $size = empty($big) ? 'eb-btn' : 'eb-btn eb-btn--lg';
    $item = ['id' => 'ebook_' . $ebook->id, 'title' => $ebook->title, 'price' => $shop::price($ebook), 'image' => $ebook->cover_url, 'quantity' => 1, 'type' => 'ebook'];
@endphp
<div class="eb-acts">
    @if(!$out && ($gratis || $owned))
        <span class="{{ $size }} eb-btn--off"><i class="fa-regular fa-clock" aria-hidden="true"></i> {{ $ebook->preorder_release_date ? \App\Support\Bn::date($ebook->preorder_release_date) : 'শিগগিরই' }}</span>
    @elseif($out && !$file)
        <span class="{{ $size }} eb-btn--off">শিগগিরই আসছে</span>
    @elseif($gratis || $owned)
        <a href="{{ route('ebook.read', $slugOrId) }}" class="{{ $size }} eb-btn--pri" rel="nofollow"><i class="fa-solid fa-book-open" aria-hidden="true"></i> পড়ুন</a>
    @else
        <button type="button" class="{{ $size }} eb-btn--pri" data-eb-buy='@json($item)'><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> {{ $out ? 'কিনুন' : 'প্রি-অর্ডার' }}</button>
        @if($file && $shop::hasSample($ebook))
            <a href="{{ route('ebook.preview', $slugOrId) }}" class="{{ $size }}" rel="nofollow"><i class="fa-regular fa-eye" aria-hidden="true"></i> নমুনা</a>
        @endif
    @endif
    @if(!empty($big))<a href="{{ route('ebook.show', $slugOrId) }}" class="{{ $size }} eb-btn--more">বিস্তারিত</a>@endif
</div>

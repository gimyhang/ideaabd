{{-- One e-book on a shelf or in the list. Needs $ebook, $userLibraryIds; $progress (percent) on the "continue" shelf. --}}
@php
    $eb = $ebook;
    $url = route('ebook.show', $eb->slug ?: $eb->id);
    $owned = in_array($eb->id, $userLibraryIds ?? []);
    $pay = \App\Support\EbookShop::price($eb);
    $off = !$eb->is_free && $pay < (float) $eb->price ? (int) round(((float) $eb->price - $pay) / (float) $eb->price * 100) : 0;
    $reviews = (int) ($eb->reviews_count ?? 0);
    $rating = $reviews ? max(0, min(5, (float) $eb->reviews_avg_rating)) : 0;
    $progress = isset($progress) ? (int) $progress : null;
@endphp
<article class="eb-card">
    <a href="{{ $url }}" class="eb-card__cover" tabindex="-1" aria-hidden="true">
        @include('ebook::frontend.partials.cover', ['ebook' => $eb])
        @if(!\App\Support\EbookShop::released($eb))<span class="eb-flag eb-flag--pre">প্রি-অর্ডার</span>
        @elseif($owned)<span class="eb-flag eb-flag--own">আমার বই</span>
        @elseif($eb->is_free)<span class="eb-flag eb-flag--free">ফ্রি</span>
        @elseif($off)<span class="eb-flag eb-flag--off">@bn($off)% ছাড়</span>@endif
        @if($eb->format_badge)<span class="eb-fmt">{{ $eb->format_badge }}</span>@endif
    </a>
    <div class="eb-card__body">
        <a href="{{ $url }}" class="eb-card__title" title="{{ $eb->title }}">{{ $eb->title }}</a>
        <span class="eb-card__by">{{ $eb->author?->name ?: ($eb->author_name ?: 'আইডিয়া প্রকাশন') }}</span>
        @if($reviews)
            <div class="eb-stars" role="img" aria-label="৫-এর মধ্যে @bn($rating, 1), @bn($reviews)টি রিভিউ">
                @for($i = 1; $i <= 5; $i++)<i class="fa-solid fa-star {{ $i <= round($rating) ? 'on' : '' }}"></i>@endfor
                <small>(@bn($reviews))</small>
            </div>
        @endif
        @if($progress !== null)
            <div class="eb-progress" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="পড়া হয়েছে"><span style="width: {{ $progress }}%"></span></div>
            <small class="eb-card__by">@bn($progress)% পড়া হয়েছে</small>
        @else
            @include('ebook::frontend.partials.price', ['ebook' => $eb])
        @endif
        @include('ebook::frontend.partials.actions', ['ebook' => $eb, 'owned' => $owned])
    </div>
</article>

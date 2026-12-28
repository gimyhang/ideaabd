{{-- One e-book shown large: cover, a few lines about it and the main buttons. Needs $ebook, $userLibraryIds; $eager for the first one. --}}
@php
    $about = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br', '</p>'], [' <br', '</p> '], (string) $ebook->description)), ENT_QUOTES, 'UTF-8')));
    $link = route('ebook.show', $ebook->slug ?: $ebook->id);
    $mine = in_array($ebook->id, $userLibraryIds ?? []);
@endphp
<article class="eb-wide">
    <a href="{{ $link }}" class="eb-wide__cover" tabindex="-1" aria-hidden="true">@include('ebook::frontend.partials.cover', ['ebook' => $ebook, 'eager' => $eager ?? false])</a>
    <div class="eb-wide__info">
        <div class="eb-tags">
            @if($ebook->category)<span>{{ $ebook->category->name }}</span>@endif
            @if($ebook->format_badge)<span>{{ $ebook->format_badge }}</span>@endif
            @if(!\App\Support\EbookShop::released($ebook))<span class="is-pre">প্রি-অর্ডার</span>@elseif($mine)<span class="is-own">আমার বই</span>@endif
        </div>
        <h2><a href="{{ $link }}">{{ $ebook->title }}</a></h2>
        <p class="eb-wide__by">{{ $ebook->author?->name ?: ($ebook->author_name ?: 'আইডিয়া প্রকাশন') }}</p>
        @if($about !== '')<p class="eb-wide__about">{{ \Illuminate\Support\Str::limit($about, 170, '…', preserveWords: true) }}</p>@endif
        @include('ebook::frontend.partials.price', ['ebook' => $ebook])
        @include('ebook::frontend.partials.actions', ['ebook' => $ebook, 'owned' => $mine, 'big' => true])
    </div>
</article>

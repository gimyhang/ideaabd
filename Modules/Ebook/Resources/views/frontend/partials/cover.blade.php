{{-- Cover of an e-book. Without a picture the title and author are set on a coloured board. --}}
@php $picture = $ebook->cover_url; @endphp
@if($picture)
    <img src="{{ $picture }}" alt="{{ $alt ?? '' }}" width="300" height="450" decoding="async" {!! empty($eager) ? 'loading="lazy"' : 'fetchpriority="high"' !!} data-eb-cover>
@endif
<span class="eb-board" @if($picture) hidden @endif aria-hidden="true"><b>{{ $ebook->title }}</b><small>{{ $ebook->author?->name ?: ($ebook->author_name ?: 'আইডিয়া প্রকাশন') }}</small></span>

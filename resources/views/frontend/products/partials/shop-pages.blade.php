<nav class="sf-pages" aria-label="পাতা">
    @if(! $paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}" rel="prev">আগের</a>@endif
    @foreach($elements as $e)
        @if(is_string($e))<span>…</span>@else @foreach($e as $n => $url)@if($n === $paginator->currentPage())<span class="is-active" aria-current="page">@bn($n)</span>@else<a href="{{ $url }}" aria-label="পাতা @bn($n)">@bn($n)</a>@endif @endforeach @endif
    @endforeach
    @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">পরের</a>@endif
</nav>

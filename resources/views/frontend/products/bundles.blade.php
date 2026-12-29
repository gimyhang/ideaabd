@extends('layouts.app')
@section('title', 'বইয়ের প্যাকেজ | আইডিয়া প্রকাশন')
@section('meta_description', 'কয়েকটি বই একসঙ্গে, আলাদা কেনার চেয়ে কম দামে।')
@section('content')
<main class="container py-4">
    <header class="mb-4"><h1 class="h3 fw-bold mb-1">বইয়ের প্যাকেজ</h1><p class="text-muted mb-0">কয়েকটি বই একসঙ্গে নিলে আলাদা কেনার চেয়ে কম দাম।</p></header>
    <div class="row g-4">
        @forelse($bundles as $b)
            @php $books = $b->items->pluck('book'); $ready = $books->every(fn ($x) => \App\Support\CartQuote::left($x) !== 0); $sum = $books->sum(fn ($x) => \App\Support\CartQuote::bookPrice($x)); @endphp
            <div class="col-md-6 col-xl-4">
                <article class="pk-card h-100">
                    <div class="pk-covers">@foreach($books->take(4) as $x)<img src="{{ $x->cover_url }}" alt="{{ $x->title }}" loading="lazy" width="90" height="130">@endforeach</div>
                    <h2 class="h5 fw-bold">{{ $b->title }}</h2>
                    @if($b->description)<p class="text-muted small">{{ $b->description }}</p>@endif
                    <ul class="pk-books">@foreach($books as $x)<li><a href="{{ route('book.show', $x->slug) }}">{{ $x->title }}</a><span>৳@bn(round(\App\Support\CartQuote::bookPrice($x)))</span></li>@endforeach</ul>
                    <div class="d-flex align-items-center justify-content-between gap-2 mt-auto">
                        <div><strong class="fs-4">৳@bn(round($b->bundle_price))</strong> @if($sum > $b->bundle_price)<s class="text-muted">৳@bn(round($sum))</s>@endif</div>
                        @if($ready)<button type="button" class="btn btn-primary fw-bold" onclick="window.addToCartLive(this, 'bundle_{{ $b->id }}', {{ \Illuminate\Support\Js::from($b->title . ' (প্যাকেজ)') }}, {{ (float) $b->bundle_price }}, {{ \Illuminate\Support\Js::from($books->first()->cover_url) }}, 1, 'bundle')">কার্টে নিন</button>@else<span class="text-danger fw-bold small">এখন নেই</span>@endif
                    </div>
                </article>
            </div>
        @empty
            <div class="col-12"><div class="sf-empty"><strong>এখন কোনো প্যাকেজ চলছে না</strong><a class="dz-shopall" href="{{ route('book.index') }}">বই দেখুন</a></div></div>
        @endforelse
    </div>
</main>
@endsection
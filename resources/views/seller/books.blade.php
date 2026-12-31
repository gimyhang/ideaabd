@extends('seller.layout')
@section('title', 'বইয়ের তালিকা')
@php
    use App\Support\Bn;
    $of = auth()->user()->isAdmin() ? ['seller_id' => $seller->id] : [];
@endphp
@section('page')
<section class="s3d-card" style="--c:#2563eb">
    <h1 class="h5 fw-bold mb-3">বইয়ের তালিকা <small class="text-muted fw-normal">{{ Bn::num($books->total()) }}টি</small></h1>
    <form method="GET" action="{{ route('subadmin.books') }}" class="bk-find mb-3">
        @foreach($of as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <input type="search" name="q" value="{{ $q }}" maxlength="100" class="form-control" placeholder="বই, লেখক বা ISBN" aria-label="বই খুঁজুন">
        <select name="category" class="form-select" aria-label="ক্যাটাগরি" onchange="this.form.submit()">
            <option value="">সব ক্যাটাগরি</option>
            @foreach($categories as $id => $name)<option value="{{ $id }}" @selected($category === $id)>{{ $name }}</option>@endforeach
        </select>
        <button class="s3d-btn s3d-btn--blue">খুঁজুন</button>
    </form>

    @if($books->isEmpty())
        <p class="sb-none">কোনো বই মেলেনি।@if($q !== '' || $category) <a href="{{ route('subadmin.books', $of) }}" class="fw-bold">সব বই দেখুন</a>@endif</p>
    @else
        <div class="bk-list">
            @foreach($books as $b)
                @php
                    $hard = $b->cover_type === 'hardcover' && (float) $b->hardcover_price > 0;
                    $list = (float) ($hard ? $b->hardcover_price : ($b->price ?: $b->hardcover_price ?: 0));
                    $offer = (float) ($hard ? $b->hardcover_discount_price : $b->discount_price);
                    $sale = $offer > 0 && $offer < $list ? $offer : $list;
                    $hand = (int) ($mine[$b->id] ?? 0);
                @endphp
                <article class="bk">
                    @if($b->cover_url)<img src="{{ $b->cover_url }}" alt="" width="56" height="80" loading="lazy">@else<span class="bk-none" aria-hidden="true"></span>@endif
                    <div>
                        <b>{{ $b->title }}</b>
                        <small>{{ $b->author_name ?: $b->authors->pluck('name')->first() }}</small>
                        @if($list > 0)<span class="fw-bold">{{ Bn::tk($sale) }}</span>@if($sale < $list) <del class="small text-muted">{{ Bn::tk($list) }}</del>@endif
                        @else<small class="text-danger">দাম বসানো হয়নি, অফিসকে জানান</small>@endif
                        <small>অফিসে {{ Bn::num(max(0, (int) $b->stock_quantity)) }} কপি{{ $hand > 0 ? ' · আপনার হাতে ' . Bn::num($hand) . ' কপি' : '' }}</small>
                    </div>
                    @if($list > 0)<a href="{{ route('subadmin.quick', $of + ['add' => $b->id]) }}" class="s3d-btn s3d-btn--green s3d-btn--sm" aria-label="{{ $b->title }} বিক্রি করুন">বিক্রি</a>@endif
                </article>
            @endforeach
        </div>
        <div class="mt-3">{{ $books->links() }}</div>
    @endif
</section>
@endsection

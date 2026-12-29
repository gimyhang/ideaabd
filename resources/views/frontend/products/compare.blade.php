@extends('layouts.app')
@section('title', 'পণ্যের তুলনা | আইডিয়া প্রকাশন')
@push('meta')<meta name="robots" content="noindex">@endpush
@section('content')
<main class="container py-4">
    <h1 class="h4 fw-bold mb-3">পাশাপাশি তুলনা</h1>
    @if($products->isEmpty())
        <div class="sf-empty"><strong>তুলনায় কিছু নেই</strong><p>কোনো পণ্যের পাতায় গিয়ে “তুলনায় নিন” চাপুন।</p><a class="dz-shopall" href="{{ route('products.electronics') }}">পণ্য দেখুন</a></div>
    @else
        <div class="table-responsive bg-white rounded-4 border">
            <table class="table align-top mb-0 pd-compare">
                <thead><tr><th scope="col"><span class="visually-hidden">তথ্য</span></th>
                    @foreach($products as $p)
                        <th scope="col"><a href="{{ route('products.show', ['type' => $p->type, 'slug' => $p->slug]) }}"><img src="{{ $p->image_url }}" alt="" width="140" height="140" loading="lazy">{{ $p->title }}</a>
                            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-drop="{{ $p->id }}">বাদ দিন</button></th>
                    @endforeach</tr></thead>
                <tbody>
                    <tr><th scope="row">দাম</th>@foreach($products as $p)<td class="fw-bold">৳@bn(round($p->final_price))@if($p->discount_percent) <s class="text-muted small">৳@bn(round($p->price))</s>@endif</td>@endforeach</tr>
                    <tr><th scope="row">স্টক</th>@foreach($products as $p)<td>{{ $p->isBuyable() ? ($p->stock_status === 'pre_order' ? 'প্রি-অর্ডার' : 'আছে') : 'নেই' }}</td>@endforeach</tr>
                    <tr><th scope="row">ব্র্যান্ড</th>@foreach($products as $p)<td>{{ $p->brand ?: '—' }}</td>@endforeach</tr>
                    <tr><th scope="row">ওয়ারেন্টি</th>@foreach($products as $p)<td>{{ $p->warranty ?: '—' }}</td>@endforeach</tr>
                    <tr><th scope="row">রেটিং</th>@foreach($products as $p)<td>@if($p->reviews_count > 0)@bn($p->rating, 1) / ৫ (@bn($p->reviews_count))@else এখনো নেই @endif</td>@endforeach</tr>
                    @foreach($specs as $s)<tr><th scope="row">{{ \App\Models\Product::specLabel((string) $s) }}</th>@foreach($products as $p)<td>{{ $p->specifications[$s] ?? '—' }}</td>@endforeach</tr>@endforeach
                </tbody>
            </table>
        </div>
        @if($products->count() < 2)<p class="text-muted mt-3">আরেকটি পণ্যের পাতায় গিয়ে “তুলনায় নিন” চাপলে পাশে আসবে।</p>@endif
    @endif
</main>
@endsection
@push('scripts')
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-drop]'); if (!b) return;
    var ids = (new URLSearchParams(location.search).get('ids') || '').split(',').map(Number).filter(function (i) { return i && i !== +b.dataset.drop; });
    try { localStorage.setItem('idea_compare', JSON.stringify(ids)); } catch (x) {}
    location.search = '?ids=' + ids.join(',');
});
</script>
@endpush
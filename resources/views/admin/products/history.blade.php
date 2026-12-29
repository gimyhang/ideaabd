@extends('layouts.admin')
@section('title', 'কে কী বদলেছেন')
@section('heading', 'কে কী বদলেছেন')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.products.' . $product->type) }}">{{ $product->type_label_bn }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">ইতিহাস</li>
@endsection
@push('styles')<link rel="stylesheet" href="{{ asset('css/admin-products.css') }}?v={{ @filemtime(public_path('css/admin-products.css')) ?: 1 }}">@endpush
@section('content')
<section class="adm-card p-3">
    <div class="pr-stockhead mb-3"><img src="{{ $product->image_url }}" alt="" class="pr-thumb"><div class="flex-grow-1 min-w-0"><b>{{ $product->title }}</b><div class="pr-t-sub">{{ $product->sku }}</div></div>
        @unless($product->trashed())<a class="btn btn-outline-secondary pr-act" href="{{ route('admin.products.edit', $product->id) }}">সম্পাদনায় ফিরুন</a>@endunless</div>
    <ul class="pr-logs">@forelse($logs as $l)@include('admin.products._changes')@empty<li class="text-muted">এখনো কোনো বদল লেখা হয়নি। হিসাব শুরু হয়েছে নতুন হালনাগাদের পর থেকে।</li>@endforelse</ul>
    {{ $logs->links() }}
</section>
@endsection

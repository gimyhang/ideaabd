{{-- One seller's page on the site. Opening it puts the seller's mark on the visitor for thirty days, like the seller's link. --}}
@extends('layouts.app')
@php $title = ($shop['title'] ?? '') ?: $seller->name . '-এর বইয়ের দোকান'; @endphp
@section('title', $title)
@section('content')
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">
<div class="container py-4">
    <section class="s3d-card" style="--c:#2563eb">
        <h1 class="h3 fw-bold mb-1">{{ $title }}</h1>
        <p class="text-muted mb-2">{{ $seller->name }}, {{ \App\Support\SiteSetting::name() }}-এর বিক্রয় প্রতিনিধি</p>
        @if(!empty($shop['about']))<p style="white-space: pre-line">{{ $shop['about'] }}</p>@endif
        <div class="d-flex flex-wrap gap-2">
            @if(!empty($shop['show_phone']) && $seller->phone)<a class="s3d-btn s3d-btn--green s3d-btn--sm" href="tel:{{ $seller->phone }}">কল করুন: {{ $seller->phone }}</a>@endif
            <a class="s3d-btn s3d-btn--blue s3d-btn--sm" href="{{ route('book.index') }}">সব বই দেখুন</a>
        </div>
    </section>
    <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-3">
        @forelse($books as $book)<div class="col">@include('book::frontend.partials.book-card', ['book' => $book])</div>
        @empty<p class="text-muted">এখন কোনো বই সাজানো নেই।</p>@endforelse
    </div>
</div>
@endsection

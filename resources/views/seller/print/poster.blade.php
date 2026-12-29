@extends('seller.print.sheet')
@php use App\Support\Bn; $title = ($shop['title'] ?? '') ?: $seller->name . '-এর বইয়ের দোকান'; @endphp
@section('title', 'পোস্টার — ' . $title)
@section('style')<style>.sheet { text-align: center; padding: 40px 30px; border-top-width: 14px; } .sheet h1 { font-size: 40px; } .big { font-size: 24px; margin: 10px 0 24px; } .qr svg, .qr img { display: block; margin: 0 auto; width: 320px; height: 320px; max-width: 80%; } .cover { max-height: 300px; border-radius: 6px; box-shadow: 0 10px 22px rgba(15,23,42,.35); } .link { font-size: 15px; overflow-wrap: anywhere; }</style>@endsection
@section('sheet')
    <h1>{{ $book?->title ?? $title }}</h1>
    @if($book)<p class="big">{{ $book->author_name }}@if($p = \App\Support\CartQuote::bookPrice($book)) · {{ Bn::tk($p) }}@endif</p>@if($book->cover_url)<p><img class="cover" src="{{ $book->cover_url }}" alt=""></p>@endif
    @else<p class="big">ফোনের ক্যামেরা ধরুন, ঘরে বসে বই কিনুন</p>@endif
    <div class="qr">{!! $qr !!}</div>
    <p class="big">স্ক্যান করে অর্ডার করুন</p>
    <p class="link">{{ $link }}</p>
    <p><b>{{ $title }}</b>@if(!empty($shop['show_phone']) && $seller->phone) · {{ $seller->phone }}@endif<br>{{ \App\Support\SiteSetting::name() }}</p>
@endsection

@extends('seller.print.sheet', ['wide' => true])
@php use App\Support\Bn; $when = preg_match('/^\d{4}-\d{2}$/', (string) $badge->period) ? Bn::digits(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $badge->period)->locale('bn')->translatedFormat('F Y')) : Bn::date($badge->created_at); @endphp
@section('title', 'সনদ — ' . $badge->user?->name)
@section('style')<style>.sheet { text-align: center; padding: 50px 40px; border: 10px double #b45309; border-radius: 0; } .sheet h1 { font-size: 26px; } .who { font-size: 42px; font-weight: 700; margin: 26px 0 6px; color: #78350f; } .what { font-size: 26px; font-weight: 700; } @media print { .sheet { padding: 40px; height: 180mm; } }</style>@endsection
@section('sheet')
    <h1>{{ \App\Support\SiteSetting::name() }}</h1>
    <h2>সম্মাননা সনদ</h2>
    <p class="who">{{ $badge->user?->name }}</p>
    <p class="what">{{ $badge->title }}</p>
    <p>{{ $when }}@if($badge->reason) · {{ $badge->reason }}@endif</p>
    <p>আপনার পরিশ্রম ও সাফল্যের স্বীকৃতি হিসেবে এই সনদ দেওয়া হলো।</p>
    <div class="signs"><span>তারিখ</span><span>কর্তৃপক্ষের স্বাক্ষর</span></div>
@endsection

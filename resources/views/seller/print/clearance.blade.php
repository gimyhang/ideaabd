@extends('seller.print.sheet')
@php use App\Support\Bn; $f = (array) $clearance->figures; @endphp
@section('title', 'ছাড়পত্র ' . $clearance->number)
@section('sheet')
    <h1>{{ \App\Support\SiteSetting::name() }}</h1>
    <h2>চূড়ান্ত হিসাব ও ছাড়পত্র · {{ $clearance->number }}</h2>
    <p><b>{{ $clearance->user?->name }}</b>{{ $clearance->user?->phone ? ' · ' . $clearance->user->phone : '' }}</p>
    <p>{{ Bn::date($clearance->left_on) }} তারিখে তিনি বিক্রয় প্রতিনিধির দায়িত্ব শেষ করেছেন। ওই দিনের হিসাব:</p>
    <table>
        <tr><th>মোট বিক্রি</th><td class="r">{{ Bn::tk($f['sales'] ?? 0) }}</td></tr>
        <tr><th>মোট বেতন, কমিশন ও বোনাস</th><td class="r">{{ Bn::tk($f['earned'] ?? 0) }}</td></tr>
        <tr><th>পরিশোধ করা হয়েছে</th><td class="r">{{ Bn::tk($f['paid'] ?? 0) }}</td></tr>
        <tr><th>হাতে থাকা অফিসের নগদ</th><td class="r">{{ Bn::tk($f['cash'] ?? 0) }}</td></tr>
        <tr><th>হাতে থাকা অফিসের বই</th><td class="r">{{ Bn::num($f['copies'] ?? 0) }} কপি</td></tr>
        <tr><th>অফিস যে ক্রেতা-বাকি বুঝে নিয়েছে</th><td class="r">{{ Bn::tk($f['customers_due'] ?? 0) }}</td></tr>
    </table>
    @if($clearance->note)<p>{{ $clearance->note }}</p>@endif
    <p>তার কাছে প্রতিষ্ঠানের এবং প্রতিষ্ঠানের কাছে তার আর কোনো পাওনা নেই।</p>
    <p class="muted">তৈরি {{ Bn::date($clearance->created_at) }}</p>
    <div class="signs"><span>প্রতিনিধির স্বাক্ষর</span><span>কর্তৃপক্ষের স্বাক্ষর ও সিল</span></div>
@endsection

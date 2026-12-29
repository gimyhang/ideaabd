@extends('seller.print.sheet')
@php use App\Support\Bn; @endphp
@section('title', 'খতিয়ান — ' . $latest->customer_name)
@section('sheet')
    <h1>{{ \App\Support\SiteSetting::name() }}</h1>
    <h2>ক্রেতার খতিয়ান</h2>
    <p><b>{{ $latest->customer_name }}</b>@if($latest->customer_org)<br>{{ $latest->customer_org }}@endif @if($latest->customer_phone)<br>{{ $latest->customer_phone }}@endif @if($latest->customer_address)<br>{{ $latest->customer_address }}@endif</p>
    <p class="muted">{{ $from ? Bn::date($from) . ' থেকে ' : 'শুরু থেকে ' }}{{ Bn::date($to) }} পর্যন্ত · বিক্রয় প্রতিনিধি {{ $seller->name }}{{ $seller->phone ? ', ' . $seller->phone : '' }}</p>
    <table>
        <thead><tr><th>তারিখ</th><th>বিবরণ</th><th class="r">বিল</th><th class="r">জমা / ফেরত</th><th class="r">বাকি</th></tr></thead>
        <tbody>
            @if($from)<tr><td></td><td>আগের জের</td><td></td><td></td><td class="r">{{ Bn::tk($open) }}</td></tr>@endif
            @foreach($lines as [$day, $text, $in, $out, $left])<tr><td>{{ Bn::date($day) }}</td><td>{{ $text }}</td><td class="r">{{ $in ? Bn::tk($in) : '' }}</td><td class="r">{{ $out ? Bn::tk($out) : '' }}</td><td class="r">{{ Bn::tk($left) }}</td></tr>@endforeach
            <tr class="total"><td colspan="4">{{ $balance < 0 ? 'ক্রেতা পাবেন' : 'মোট বাকি' }}</td><td class="r">{{ Bn::tk(abs($balance)) }}</td></tr>
        </tbody>
    </table>
    <div class="signs"><span>ক্রেতার স্বাক্ষর</span><span>প্রতিনিধির স্বাক্ষর</span></div>
@endsection

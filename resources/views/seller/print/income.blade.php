@extends('seller.print.sheet')
@php use App\Support\Bn; $all = collect($months); @endphp
@section('title', 'আয়ের সনদ ' . Bn::digits($year))
@section('sheet')
    <h1>{{ \App\Support\SiteSetting::name() }}</h1>
    <h2>আয়ের সনদ · {{ Bn::digits($year) }} সাল</h2>
    <p>এই মর্মে জানানো যাচ্ছে যে <b>{{ $seller->name }}</b> আমাদের বিক্রয় প্রতিনিধি। {{ Bn::digits($year) }} সালে তার আয়ের হিসাব নিচে দেওয়া হলো।</p>
    <table>
        <thead><tr><th>মাস</th><th class="r">বেতন</th><th class="r">কমিশন</th><th class="r">বোনাস</th><th class="r">মোট</th></tr></thead>
        <tbody>
            @foreach($months as $m => $r)<tr><td>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->locale('bn')->translatedFormat('F') }}</td><td class="r">{{ Bn::tk($r['salary']) }}</td><td class="r">{{ Bn::tk($r['commission']) }}</td><td class="r">{{ Bn::tk($r['bonus']) }}</td><td class="r">{{ Bn::tk($r['total']) }}</td></tr>@endforeach
            <tr class="total"><td>মোট</td><td class="r">{{ Bn::tk($all->sum('salary')) }}</td><td class="r">{{ Bn::tk($all->sum('commission')) }}</td><td class="r">{{ Bn::tk($all->sum('bonus')) }}</td><td class="r">{{ Bn::tk($all->sum('total')) }}</td></tr>
        </tbody>
    </table>
    <p>এ বছর হাতে পরিশোধ করা হয়েছে <b>{{ Bn::tk($paid) }}</b> ({{ Bn::inWords($paid) }})।</p>
    <p class="muted">তৈরির তারিখ {{ Bn::date(today()) }}।{{ $year === now()->year ? ' বছর এখনো শেষ হয়নি।' : '' }} কর্তৃপক্ষের স্বাক্ষর ও সিল ছাড়া সনদটি কার্যকর নয়।</p>
    <div class="signs"><span>তারিখ</span><span>কর্তৃপক্ষের স্বাক্ষর ও সিল</span></div>
@endsection

@extends('seller.print.sheet')
@php use App\Support\Bn; $name = Bn::digits(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->locale('bn')->translatedFormat('F Y')); ksort($days); @endphp
@section('title', 'মাসের রিপোর্ট ' . $name . ' — ' . $seller->name)
@section('sheet')
    <h1>{{ \App\Support\SiteSetting::name() }}</h1>
    <h2>{{ $seller->name }} · {{ $name }}-এর বিক্রির রিপোর্ট</h2>
    <table><tr><th>বিল</th><th class="r">বিক্রি</th><th class="r">আদায়</th><th class="r">বাকি</th><th class="r">ছাড়</th><th class="r">খরচ</th></tr>
        <tr><td>{{ Bn::num($sums['bills']) }}টি</td><td class="r">{{ Bn::tk($sums['sales']) }}</td><td class="r">{{ Bn::tk($sums['collected']) }}</td><td class="r">{{ Bn::tk($sums['due']) }}</td><td class="r">{{ Bn::tk($sums['discount']) }}</td><td class="r">{{ Bn::tk($sums['expense']) }}</td></tr></table>
    <h3>দিনের হিসাব</h3>
    <table><thead><tr><th>দিন</th><th class="r">বিল</th><th class="r">বিক্রি</th><th class="r">আদায়</th><th class="r">বাকি</th></tr></thead>
        <tbody>@forelse($days as $d => $r)<tr><td>{{ Bn::date($d) }}</td><td class="r">{{ Bn::num($r['bills']) }}</td><td class="r">{{ Bn::tk($r['sales']) }}</td><td class="r">{{ Bn::tk($r['collected']) }}</td><td class="r">{{ Bn::tk($r['due']) }}</td></tr>@empty<tr><td colspan="5">এ মাসে কোনো বিক্রি নেই।</td></tr>@endforelse</tbody></table>
    <div class="two">
        <div><h3>বেশি বিক্রি হওয়া বই</h3><table><tr><th>বই</th><th class="r">কপি</th></tr>@foreach($books as $b)<tr><td>{{ $b['title'] }}</td><td class="r">{{ Bn::num($b['qty']) }}</td></tr>@endforeach</table></div>
        <div><h3>কোন মাধ্যমে টাকা এল</h3><table><tr><th>মাধ্যম</th><th class="r">টাকা</th></tr>@foreach($methods as $m)<tr><td>{{ $m[0] }}</td><td class="r">{{ Bn::tk($m[2]) }}</td></tr>@endforeach</table>
            <h3>আজ পর্যন্ত বাকি কত দিনের</h3><table>@foreach($ages as $k => $r)<tr><td>{{ $k }}</td><td class="r">{{ Bn::tk($r['due']) }}</td></tr>@endforeach</table></div>
    </div>
@endsection

@extends('seller.print.sheet')
@php
    use App\Support\Bn;
    $name = Bn::digits(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->locale('bn')->translatedFormat('F Y'));
    $plus = ['বেতন' => $row['salary'], 'কমিশন (' . Bn::tk($row['base']) . '-এর ' . Bn::num($row['percent'], fmod($row['percent'], 1) ? 2 : 0) . '%)' => $row['commission'], 'লক্ষ্য পূরণের বোনাস' => $row['bonus'], 'নিজের পকেট থেকে করা খরচ' => $row['reimburse']];
    $minus = ['অগ্রিম' => $row['advance'], 'কর্তন' => $row['deduction'], 'আগের মাসে বেশি নেওয়া' => -$row['carry']];
    $net = $row['total'] + $row['net'] + $row['carry'];
    $account = (array) ($rules['account'] ?? []);
@endphp
@section('title', 'পে-স্লিপ ' . $name)
@section('sheet')
    <h1>{{ \App\Support\SiteSetting::name() }}</h1>
    <h2>পে-স্লিপ · {{ $name }}</h2>
    <p><b>{{ $seller->name }}</b>{{ $seller->phone ? ' · ' . $seller->phone : '' }}@if($account)<br><span class="muted">{{ \App\Models\SellerPayout::METHODS[$account['method'] ?? ''] ?? '' }} · {{ $account['number'] ?? '' }} · {{ $account['name'] ?? '' }}</span>@endif</p>
    <div class="two">
        <table><tr><th>পাওনা</th><th class="r">টাকা</th></tr>@foreach($plus as $k => $v)@if($v > 0 || $loop->index < 2)<tr><td>{{ $k }}</td><td class="r">{{ Bn::tk($v) }}</td></tr>@endif @endforeach</table>
        <table><tr><th>বাদ</th><th class="r">টাকা</th></tr>@foreach($minus as $k => $v)@if($v > 0 || $loop->index < 2)<tr><td>{{ $k }}</td><td class="r">{{ Bn::tk($v) }}</td></tr>@endif @endforeach</table>
    </div>
    <table><tr class="total"><td>নিট পাওনা</td><td class="r">{{ Bn::tk($net) }}</td></tr>
        @foreach($payouts as $p)<tr><td>দেওয়া হয়েছে · {{ Bn::date($p->paid_on) }} · {{ \App\Models\SellerPayout::METHODS[$p->method] ?? $p->method }} · {{ $p->receipt_no }}</td><td class="r">{{ Bn::tk($p->amount) }}</td></tr>@endforeach
        <tr class="total"><td>বাকি</td><td class="r">{{ Bn::tk($net - $row['paid']) }}</td></tr></table>
    @if($month === now()->format('Y-m') && !$row['closed'])<p class="muted">মাস চলছে। শেষ হলে অঙ্ক বদলাতে পারে।</p>@endif
    <div class="signs"><span>গ্রহীতার স্বাক্ষর</span><span>কর্তৃপক্ষের স্বাক্ষর</span></div>
@endsection

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>রসিদ {{ $payout->receipt_no }}</title>
    <style>
        body { font-family: "Noto Sans Bengali", "SolaimanLipi", "Nirmala UI", sans-serif; margin: 0; padding: 24px; background: #eef2f7; color: #0f172a; }
        .sheet { max-width: 640px; margin: 0 auto; background: #fff; border-top: 6px solid #4338ca; border-radius: 10px; padding: 28px; position: relative; box-shadow: 0 10px 24px rgba(15, 23, 42, .12); }
        h1 { font-size: 20px; margin: 0; } h2 { font-size: 15px; margin: 4px 0 18px; color: #4338ca; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; } th, td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; }
        th { width: 40%; background: #f8fafc; font-weight: 600; }
        .signs { display: flex; justify-content: space-between; margin-top: 56px; font-size: 13px; } .signs span { border-top: 1px solid #334155; padding-top: 4px; min-width: 170px; text-align: center; }
        .void { position: absolute; top: 90px; right: 30px; border: 3px solid #be123c; color: #be123c; font-weight: 800; padding: 4px 14px; transform: rotate(-12deg); }
        button { display: block; margin: 18px auto 0; padding: 10px 26px; border: 0; border-radius: 10px; color: #fff; font-weight: 700; background: linear-gradient(180deg, #6366f1, #4338ca); box-shadow: 0 4px 0 #312e81; cursor: pointer; }
        @media print { body { background: #fff; padding: 0; } .sheet { box-shadow: none; } button { display: none; } }
    </style>
</head>
<body>
    @php use App\Support\Bn; @endphp
    <div class="sheet">
        @if($payout->voided_at)<div class="void">বাতিল</div>@endif
        <h1>{{ \App\Support\SiteSetting::name() }}</h1>
        <h2>বেতন / কমিশন পরিশোধের রসিদ</h2>
        <table>
            <tr><th>রসিদ নম্বর</th><td>{{ $payout->receipt_no }}</td></tr>
            <tr><th>তারিখ</th><td>{{ Bn::date($payout->paid_on) }}</td></tr>
            <tr><th>প্রাপক</th><td>{{ $payout->seller_name }}@if($seller->phone) · {{ $seller->phone }}@endif</td></tr>
            <tr><th>কোন মাসের</th><td>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $payout->month)->locale('bn')->translatedFormat('F Y') }}</td></tr>
            <tr><th>পরিশোধিত টাকা</th><td><b>{{ Bn::money($payout->amount) }}</b></td></tr>
            <tr><th>কথায়</th><td>{{ Bn::inWords($payout->amount) }}</td></tr>
            <tr><th>ওই মাসের মোট প্রাপ্য (পরিশোধের সময়)</th><td>{{ Bn::money($payout->earned) }}</td></tr>
            <tr><th>মাধ্যম</th><td>{{ \App\Models\SellerPayout::METHODS[$payout->method] ?? $payout->method }}{{ $payout->reference ? ' · ' . $payout->reference : '' }}</td></tr>
            <tr><th>যিনি দিয়েছেন</th><td>{{ $payout->creator?->name ?? 'অফিস' }}</td></tr>
            @if($payout->note)<tr><th>মন্তব্য</th><td>{{ $payout->note }}</td></tr>@endif
            @if($payout->voided_at)<tr><th>বাতিলের কারণ</th><td>{{ $payout->void_reason }}</td></tr>@endif
        </table>
        <div class="signs"><span>গ্রহীতার স্বাক্ষর</span><span>কর্তৃপক্ষের স্বাক্ষর</span></div>
    </div>
    <button type="button" onclick="window.print()">প্রিন্ট করুন</button>
</body>
</html>

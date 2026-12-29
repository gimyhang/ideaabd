@php use App\Support\Bn; @endphp
<!DOCTYPE html>
<html lang="bn">
<head><meta charset="UTF-8"><title>বিক্রির রিপোর্ট</title></head>
<body style="font-family: 'Noto Sans Bengali', Arial, sans-serif; background: #f1f5f9; margin: 0; padding: 20px; color: #0f172a">
<div style="max-width: 560px; margin: 0 auto; background: #fff; border-top: 6px solid #4338ca; border-radius: 10px; padding: 24px">
    <h1 style="font-size: 19px; margin: 0">{{ $seller->name }}, আপনার বিক্রির রিপোর্ট</h1>
    <p style="color: #64748b">{{ Bn::date($from) }} – {{ Bn::date($to) }}</p>
    <table width="100%" cellpadding="7" style="border-collapse: collapse; font-size: 14px">
        @foreach(['বিল' => Bn::num($sums['bills']) . 'টি', 'বিক্রি' => Bn::tk($sums['sales']), 'আদায়' => Bn::tk($sums['collected']), 'বাকি' => Bn::tk($sums['due']), 'খরচ' => Bn::tk($sums['expense'])] as $k => $v)<tr><td style="border-bottom: 1px solid #e2e8f0">{{ $k }}</td><td align="right" style="border-bottom: 1px solid #e2e8f0"><b>{{ $v }}</b></td></tr>@endforeach
    </table>
    @if($books)<h2 style="font-size: 15px">বেশি বিক্রি হওয়া বই</h2><ul>@foreach($books as $b)<li>{{ $b['title'] }} · {{ Bn::num($b['qty']) }} কপি</li>@endforeach</ul>@endif
    @if(array_sum(array_column($ages, 'due')) > 0)<h2 style="font-size: 15px">বাকি কত দিনের</h2><ul>@foreach($ages as $k => $a)@if($a['due'] > 0)<li>{{ $k }}: {{ Bn::tk($a['due']) }}</li>@endif @endforeach</ul>@endif
    <p><a href="{{ route('subadmin.reports') }}">পুরো রিপোর্ট দেখুন</a></p>
    <p style="color: #64748b; font-size: 12px">এই ইমেইল আর না চাইলে সেলার প্যানেলের “রিপোর্ট” পাতায় বন্ধ করুন।</p>
</div>
</body>
</html>

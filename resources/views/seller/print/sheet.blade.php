{{-- A page to print. Sections: title, sheet; $wide for a landscape page --}}
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title')</title>
    <link href="{{ asset('css/kalpurush-font.css') }}" rel="stylesheet">
    <style>
        @page { size: A4 {{ ($wide ?? false) ? 'landscape' : 'portrait' }}; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Kalpurush, "Noto Sans Bengali", "Nirmala UI", sans-serif; margin: 0; padding: 24px 12px; background: #eef2f7; color: #0f172a; font-size: 14px; }
        .sheet { max-width: {{ ($wide ?? false) ? '1040px' : '760px' }}; margin: 0 auto; background: #fff; border-top: 6px solid #4338ca; border-radius: 10px; padding: 28px; box-shadow: 0 10px 24px rgba(15, 23, 42, .12); }
        h1 { font-size: 21px; margin: 0; } h2 { font-size: 15px; margin: 4px 0 16px; color: #4338ca; } h3 { font-size: 14px; margin: 20px 0 6px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; } th, td { border: 1px solid #cbd5e1; padding: 6px 9px; text-align: left; } th { background: #f8fafc; font-weight: 600; }
        thead { display: table-header-group; } tr { break-inside: avoid; } .r { text-align: right; } .total th, .total td { font-weight: 700; background: #eef2ff; }
        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 0 18px; }
        .signs { display: flex; justify-content: space-between; gap: 20px; margin-top: 60px; font-size: 13px; } .signs span { border-top: 1px solid #334155; padding-top: 4px; min-width: 170px; text-align: center; }
        .muted { color: #64748b; font-size: 12.5px; }
        button { display: block; margin: 18px auto 0; padding: 10px 26px; border: 0; border-radius: 10px; color: #fff; font: inherit; font-weight: 700; background: linear-gradient(180deg, #6366f1, #4338ca); box-shadow: 0 4px 0 #312e81; cursor: pointer; }
        @media screen and (max-width: 560px) { .sheet { padding: 16px 12px; overflow-x: auto; } .signs span { min-width: 0; flex: 1; } .sheet table { font-size: 13px; } .sheet :is(th, td) { padding: 6px 5px; } .two { grid-template-columns: 1fr; } }
        @media print { body { background: #fff; padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; } .sheet { box-shadow: none; border-radius: 0; max-width: none; padding: 0; } button { display: none; } }
    </style>
    @yield('style')
</head>
<body>
    <div class="sheet">@yield('sheet')</div>
    <button type="button" onclick="window.print()">প্রিন্ট করুন</button>
</body>
</html>

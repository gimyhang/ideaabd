<!doctype html>
<html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>লেবেল</title>
<style>
    body { font-family: 'Hind Siliguri', 'Noto Sans Bengali', sans-serif; margin: 0; background: #e8edf3; color: #111; }
    .bar { display: flex; gap: 10px; align-items: center; justify-content: center; padding: 14px; flex-wrap: wrap; }
    .bar button { min-height: 42px; padding: 0 20px; border: 0; border-radius: 10px; font: 700 15px inherit; font-family: inherit; color: #fff; background: linear-gradient(180deg, #3b82f6, #1d4ed8); box-shadow: 0 4px 0 #1e3a8a; cursor: pointer; }
    .bar button:active { transform: translateY(3px); box-shadow: 0 1px 0 #1e3a8a; }
    .bar input { width: 80px; min-height: 40px; border: 1.5px solid #94a3b8; border-radius: 10px; padding: 0 10px; font: inherit; }
    .sheet { width: 200mm; margin: 0 auto; background: #fff; display: grid; grid-template-columns: repeat(4, 1fr); padding: 5mm; box-sizing: border-box; }
    .label { border: 1px dashed #94a3b8; padding: 2mm; text-align: center; height: 36mm; box-sizing: border-box; overflow: hidden; break-inside: avoid; display: flex; flex-direction: column; justify-content: space-between; }
    .label b { font-size: 9.5pt; line-height: 1.25; max-height: 2.5em; overflow: hidden; } .label .p { font-size: 13pt; font-weight: 700; } .label small { font-size: 7.5pt; } .label .code { height: 13mm; } .label .code svg { height: 100%; width: 100%; }
    @media print { .bar { display: none; } body { background: #fff; } .sheet { margin: 0; } @page { size: A4; margin: 5mm; } }
</style></head><body>
<form class="bar" method="GET"><input type="hidden" name="ids" value="{{ $ids }}"><label>প্রতিটির কয়টি <input type="number" name="n" min="1" max="100" value="{{ $copies }}" onchange="this.form.submit()"></label><button type="button" onclick="window.print()">প্রিন্ট</button></form>
<div class="sheet">
    @foreach($products as $p)
        @php
            $code = $p->barcode ?: $p->sku;
            $svg = \App\Services\BarcodeService::isValidEan13((string) $code) ? \App\Services\BarcodeService::buildEan13Svg((string) $code) : \App\Services\BarcodeService::buildCode128Svg((string) $code, ['height' => 40]);
        @endphp
        @for($i = 0; $i < $copies; $i++)
            <div class="label"><b>{{ $p->title }}</b><div class="p">{{ \App\Support\Bn::tk($p->final_price) }}@if($p->unit_price_label) <small>({{ $p->unit_price_label }})</small>@endif</div><div class="code">{!! $svg !!}</div>@if($p->expires_on)<small>মেয়াদ @bnDate($p->expires_on)</small>@endif</div>
        @endfor
    @endforeach
</div></body></html>

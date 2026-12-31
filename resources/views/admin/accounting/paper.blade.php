@php
    use App\Support\Paper;

    // Printed papers are in English; names and book titles stay as they were written.
    $n = fn ($v, int $d = 2) => number_format((float) $v, $d);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $day = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d M Y') : '';
    $method = fn ($m) => ['cod' => 'Cash on delivery', 'cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'cellfin' => 'CellFin', 'upay' => 'Upay', 'bank' => 'Bank', 'card' => 'Card', 'sslcommerz' => 'Card'][strtolower((string) $m)] ?? $m;
    $names = Paper::DOCS + ['quotation' => 'Quotation', 'tender' => 'Tender'];
    $sheets = [];
    foreach ($doc === 'set' ? ['bill', 'challan'] : [$doc] as $kind) {
        for ($c = 0; $c < $copies; $c++) {
            $sheets[] = [$kind, $c];
        }
    }
    $to = $paper['to'];
    $logo = \App\Support\SiteSetting::billLogoUrl($biz['logo'] ?? null);
    $here = fn (array $with) => '?' . http_build_query(array_filter($with + ['doc' => $doc, 'copies' => $copies, 'half' => $half ? 1 : null, 'collect' => $collect ? 1 : null], fn ($v) => $v !== null));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $paper['no'] }} — {{ $doc === 'set' ? 'Bill and challan' : $names[$doc] }}</title>
    <link rel="stylesheet" href="{{ asset('css/kalpurush-font.css') }}">
    <link rel="stylesheet" href="{{ asset('css/paper.css') }}?v={{ @filemtime(public_path('css/paper.css')) ?: 1 }}">
</head>
<body class="{{ $half ? 'is-half' : '' }}">
    <nav class="bar" aria-label="ছাপার নিয়ন্ত্রণ" lang="bn">
        <a href="{{ $back }}">ফিরে যান</a>
        @unless ($proposal)
            <span class="set">@foreach (['bill' => 'বিল', 'invoice' => 'ইনভয়েস', 'challan' => 'চালান', 'set' => 'বিল + চালান'] as $k => $w)<a href="{{ $here(['doc' => $k]) }}" @if ($doc === $k) class="on" aria-current="true" @endif>{{ $w }}</a>@endforeach</span>
        @endunless
        <span class="set">@foreach ([1 => 'শুধু মূল কপি', 2 => 'মূল + ডুপ্লিকেট', 3 => 'তিন কপি'] as $k => $w)<a href="{{ $here(['copies' => $k]) }}" @if ($copies === $k) class="on" aria-current="true" @endif>{{ $w }}</a>@endforeach</span>
        <a href="{{ $here(['half' => $half ? null : 1]) }}" @if ($half) class="on" @endif>এক কাগজে দুটি</a>
        @if (in_array($doc, ['challan', 'set'], true) && $paper['due'] > 0)<a href="{{ $here(['collect' => $collect ? null : 1]) }}" @if ($collect) class="on" @endif>চালানে বাকি টাকা দেখান</a>@endif
        <button type="button" class="go" onclick="window.print()">ছাপুন / PDF</button>
    </nav>
    @unless ($paper['live'])<p class="stop" lang="bn">এই অর্ডারটি বাতিল বা ফেরত হয়েছে। ছাপা কাগজে “CANCELLED” থাকবে।</p>@endunless

    <main>
    @foreach ($sheets as [$kind, $c])
        @php
            $challan = $kind === 'challan';
            $lines = $challan ? array_filter($paper['lines'], fn ($l) => !$l['fee']) : $paper['lines'];
        @endphp
        <section class="page" aria-label="{{ $names[$kind] }}, {{ Paper::COPIES[$c] }}">
            <header>
                @if ($logo)<img src="{{ $logo }}" alt="">@endif
                <div class="org"><strong>{{ $biz['business_name'] ?? '' }}</strong>
                    <span>{{ $biz['address'] ?? '' }}</span>
                    <span>{{ collect([$biz['phone'] ?? null, $biz['email'] ?? null])->filter()->implode(' · ') }}</span></div>
                <div class="doc"><h1>{{ $names[$kind] }}</h1>
                    @unless ($proposal)<b class="copy">{{ Paper::COPIES[$c] }}</b><span>{{ Paper::FOR[$kind][$c] }}</span>@endunless</div>
            </header>

            <div class="meta">
                <div><h2>{{ $challan ? 'Deliver to' : 'Bill to' }}</h2>
                    <strong>{{ $to['name'] }}</strong>
                    @if ($to['role'] || $to['org'])<span>{{ collect([$to['role'], $to['org']])->filter()->implode(', ') }}</span>@endif
                    @if ($to['address'])<span>{{ $to['address'] }}</span>@endif
                    @if ($to['phone'])<span>{{ $to['phone'] }}</span>@endif</div>
                <dl>
                    <div><dt>No.</dt><dd>{{ $paper['no'] }}</dd></div>
                    <div><dt>Date</dt><dd>{{ $day($paper['date']) }}</dd></div>
                    @if ($paper['reference'])<div><dt>Reference</dt><dd>{{ $paper['reference'] }}</dd></div>@endif
                    @if ($paper['preorder'])<div><dt>Pre-order</dt><dd>{{ $paper['delivered'] ? 'Delivered ' . $day($paper['delivered']) : ($paper['expected'] ? 'Delivery by ' . $day($paper['expected']) : 'Yes') }}</dd></div>@endif
                </dl>
            </div>
            @if ($paper['subject'])<p class="subject"><b>Subject:</b> {{ $paper['subject'] }}</p>@endif

            <table>
                <thead><tr><th class="sl">SL</th><th>Description</th><th class="r">Qty</th><th>Unit</th>
                    @if ($challan)<th class="remark">Remarks</th>@else<th class="r">Rate</th>@if ($paper['discounts'])<th class="r">Disc.</th>@endif<th class="r">Amount (Tk)</th>@endif</tr></thead>
                <tbody>
                @foreach (array_values($lines) as $i => $l)
                    <tr><td class="sl">{{ $i + 1 }}</td><td>{{ $l['title'] }}@if ($l['more'])<small>{{ $l['more'] }}</small>@endif</td><td class="r">{{ $q($l['qty']) }}</td><td>{{ $l['unit'] }}</td>
                        @if ($challan)<td></td>@else<td class="r">{{ $n($l['rate']) }}</td>@if ($paper['discounts'])<td class="r">{{ $l['off'] > 0 ? $q($l['off']) . '%' : '' }}</td>@endif<td class="r">{{ $n($l['amount']) }}</td>@endif</tr>
                @endforeach
                </tbody>
                @if ($challan)<tfoot><tr><td></td><td>Total</td><td class="r">{{ $q($paper['copies']) }}</td><td colspan="2"></td></tr></tfoot>@endif
            </table>

            @if ($challan)
                @if ($collect && $paper['due'] > 0)<p class="collect">Collect on delivery: Tk {{ $n($paper['due']) }}</p>@endif
            @else
                <div class="end">
                    <div class="words"><h2>In words</h2><p>{{ \App\Support\Bn::inWordsEn($paper['total']) }}</p>
                        @if ($paper['payments'] && !$proposal)
                            <h2>{{ $paper['preorder'] && !$paper['delivered'] ? 'Advance received' : 'Payments received' }}</h2>
                            <ul>@foreach ($paper['payments'] as $p)<li>{{ $day($p['date']) }} · {{ $method($p['method']) }}{{ $p['ref'] ? ' ' . $p['ref'] : '' }} · Tk {{ $n($p['amount']) }}</li>@endforeach</ul>
                        @endif</div>
                    <dl class="sum">
                        <div><dt>Subtotal</dt><dd>{{ $n($paper['subtotal']) }}</dd></div>
                        @if ($paper['discount'] > 0)<div><dt>Discount</dt><dd>− {{ $n($paper['discount']) }}</dd></div>@endif
                        @if ($paper['tax'] > 0)<div><dt>VAT / Tax</dt><dd>{{ $n($paper['tax']) }}</dd></div>@endif
                        @foreach ($paper['fees'] as $label => $fee)<div><dt>{{ $label }}</dt><dd>{{ $n($fee) }}</dd></div>@endforeach
                        @if ($paper['before'] > 0)<div><dt>Previous due</dt><dd>{{ $n($paper['before']) }}</dd></div>@endif
                        <div class="total"><dt>Total</dt><dd>Tk {{ $n($paper['total']) }}</dd></div>
                        @unless ($proposal)
                            <div><dt>{{ $paper['preorder'] && !$paper['delivered'] ? 'Advance paid' : 'Paid' }}</dt><dd>{{ $n($paper['paid']) }}</dd></div>
                            <div class="due"><dt>{{ $paper['due'] > 0 ? 'Due' : 'Due (paid in full)' }}</dt><dd>{{ $n($paper['due']) }}</dd></div>
                        @endunless
                    </dl>
                </div>
            @endif
            @if (!$challan && ($paper['note'] || $paper['terms']))<p class="note">{{ trim($paper['note'] . "\n" . $paper['terms']) }}</p>@endif

            <footer><div>{{ $challan ? 'Received in good condition' : 'Customer signature' }}</div>@if ($challan)<div>Delivered by</div>@endif<div>For {{ $biz['business_name'] ?? '' }}</div></footer>
            @unless ($paper['live'])<b class="void">CANCELLED</b>@endunless
        </section>
    @endforeach
    </main>
</body>
</html>

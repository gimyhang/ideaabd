<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Barcode & QR Code Labels — আইডিয়া প্রকাশন</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/extracted/admin-books-labels-print.css') }}">
</head>
<body>

    <div class="no-print-bar">
        <div>
            <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 2px;">বইমেলা ও শপ বারকোড / কিউআর স্টিকার লেবেল</h3>
            <p style="font-size: 12px; color: #64748b;">মোট {{ count($books) }}টি বইয়ের লেবেল (প্রতি বই {{ $copies }} কপি)। থার্মাল রোল বা A4-এ প্রিন্ট করুন।</p>
        </div>
        <div style="display: flex; gap: 10px; align-items: center;">
            <a href="{{ route('admin.books') }}" class="btn-back">← ফিরে যান</a>
            <button onclick="window.print()" class="btn-print">প্রিন্ট লেবেল</button>
        </div>
    </div>

    <div class="labels-grid">
        @foreach($books as $book)
            @php
                $isIdea = $book->is_idea_prokashon;
                $serial = $book->idea_serial_no ?: ($book->sku ?: ($isIdea ? sprintf('IP%03d', $book->id) : 'BK-' . $book->id));
                $price = (float)($book->discount_price > 0 && $book->discount_price < $book->price ? $book->discount_price : $book->price);
                $hasDiscount = $book->discount_price > 0 && $book->discount_price < $book->price;
                $barcodeSvg = \App\Services\BarcodeService::generateCode128Svg($serial, 36, 1.5, false);
                $qrSvg = \App\Services\BarcodeService::generateQrCodeSvg($book->shortUrl(), 46);
            @endphp

            @for($c = 0; $c < $copies; $c++)
                <div class="book-sticker-label">
                    <div class="label-header">
                        <div style="overflow: hidden; flex: 1;">
                            <div class="label-title">{{ $book->title }}</div>
                            <div class="label-author">{{ $book->author_name ?: ($book->authorLink?->name ?? 'আইডিয়া লেখক') }}</div>
                        </div>
                        <div class="label-price-tag">
                            @if($hasDiscount)
                                <div class="label-price-mrp">৳{{ number_format($book->price, 0) }}</div>
                            @endif
                            <div class="label-price-net">৳{{ number_format($price, 0) }}</div>
                        </div>
                    </div>

                    <div class="label-body">
                        <div class="label-barcode-wrap">
                            {!! $barcodeSvg !!}
                        </div>
                        <div class="label-qr-wrap">
                            {!! $qrSvg !!}
                        </div>
                    </div>

                    <div class="label-footer">
                        <span class="label-brand">{{ $isIdea ? '⭐ আইডিয়া প্রকাশন' : ($book->publisher?->name ?? 'বইমেলা স্টল') }}</span>
                        <span class="label-sku">{{ $serial }}</span>
                    </div>
                </div>
            @endfor
        @endforeach
    </div>

</body>
</html>

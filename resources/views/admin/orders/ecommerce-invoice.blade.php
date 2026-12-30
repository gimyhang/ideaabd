<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>বিল নম্বর{{ $order->order_number ?? $order->id }} — {{ \App\Support\SiteSetting::name() ?: 'IDEA PROKASHON' }}</title>
    
    <!-- Google Fonts & FontAwesome -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('css/kalpurush-font.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    @php
        $siteLogo    = \App\Support\SiteSetting::logoUrl() ?: asset('images/logo.png');
        $siteName    = 'IDEA PROKASHON';
        $siteAddress = 'CENTRAL ROAD, RANGPUR-5400';
        $sitePhone   = '+8801726976982';
        $siteEmail   = 'ideapbd@gmail.com';
        $siteWebsite = 'www.ideaabd.com';
        
        $invoiceTerms = 'Please check the package upon receipt. In case of any issue or defect, please contact our support helpline immediately.';
        if (!empty($invoiceSettings['invoice_terms']) && !str_contains($invoiceSettings['invoice_terms'], 'পণ্য')) {
            $invoiceTerms = $invoiceSettings['invoice_terms'];
        }
        
        $invoiceFooter = 'Spreading the joy of reading books to everyone. Thank you for choosing IDEA PROKASHON!';
        if (!empty($invoiceSettings['invoice_footer']) && !str_contains($invoiceSettings['invoice_footer'], 'বই')) {
            $invoiceFooter = $invoiceSettings['invoice_footer'];
        }

        // Money: one line per item and totals that always add up (App\Support\OrderBill)
        $bill = \App\Support\OrderBill::for($order);
        $orderNote = \App\Support\OrderBill::noteWithoutItems($order->admin_notes);
        // Order prices against today's prices (the "update prices" panel; never printed)
        $reprice = \App\Services\OrderRepricer::preview($order);
        $priceUpdates = \App\Support\OrderBill::priceUpdates($order->admin_notes);
        $fmtTk = fn ($v) => 'Tk ' . number_format((float) $v, 2);

        // Digital signature
        $userSignature = auth()->user()?->reg_data['signature'] ?? null;
        $hasSignature = !empty($userSignature) && \Illuminate\Support\Facades\Storage::disk('public')->exists($userSignature);

        // Tracking URL & QR Code
        $trackUrl = url('/track-order?order_no=' . ($order->order_number ?? $order->id));
        $qrUrl = \App\Services\BarcodeService::generateQrCodeDataUri($trackUrl, 80);

        // WhatsApp Memo Link
        $cleanPhone = preg_replace('/[^0-9]/', '', $order->customer_phone);
        if (str_starts_with($cleanPhone, '01')) {
            $cleanPhone = '88' . $cleanPhone;
        }
        $whatsappMessage = "Dear {$order->customer_name}!\nYour order has been confirmed at IDEA PROKASHON.\n\nInvoice: #{$order->order_number}\nTotal: Tk " . number_format($bill['total'], 2) . "\nPayment: " . ($order->payment_status === 'paid' ? 'PAID' : 'Cash on Delivery (COD)') . "\n\nOnline Invoice & Tracking:\n{$trackUrl}\n\nThank you,\n{$siteName}";
        $whatsappUrl = "https://api.whatsapp.com/send?phone={$cleanPhone}&text=" . urlencode($whatsappMessage);
    @endphp

    <style>
        /* ══════════════════════════════════════════════════════════════════
           MINIMALIST MONOCHROME COMMERCIAL INVOICE STYLESHEET
           ══════════════════════════════════════════════════════════════════ */
        @font-face {
            font-family: 'Kalpurush';
            src: url('{{ asset("fonts/kalpurush/kalpurush.woff2") }}') format('woff2'),
                 url('{{ asset("fonts/kalpurush/kalpurush.ttf") }}') format('truetype');
            font-weight: normal;
            font-style: normal;
            font-display: swap;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }
        /* Page padding belongs to <body> only. It used to be set on table/input/button/select/textarea too,
           which padded every form field and button in the edit panels. */
        body, table, input, button, select, textarea {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, 'Kalpurush', 'Hind Siliguri', sans-serif !important;
            -webkit-font-smoothing: antialiased;
        }
        body {
            background-color: #ffffff;
            color: #000000;
            font-size: 12.5px;
            line-height: 1.4;
            margin: 0;
            padding: 20px 12px;
        }

        /* Top Action Bar (Screen Only - Hidden on Print) */
        .inv-action-bar {
            max-width: 800px;
            margin: 0 auto 12px auto;
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            padding: 8px;
            background: #ffffff;
            border: 1px solid #000000;
            border-radius: 6px;
        }
        .inv-action-bar .inv-btn-primary { margin-left: auto; }   /* print sits at the far end */
        .inv-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            text-decoration: none;
            border: 1px solid #000000;
            background: #ffffff;
            color: #000000;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .inv-btn i { font-size: 12px; }
        .inv-btn:hover {
            background: #000000;
            color: #ffffff;
        }
        .inv-btn-primary {
            background: #000000;
            color: #ffffff;
        }
        .inv-btn-primary:hover {
            background: #222222;
            color: #ffffff;
        }

        /* Main Printable Document Container */
        .inv-container {
            max-width: 800px;
            margin: 0 auto;
            background: #ffffff;
            border: 1.5px solid #000000;
            padding: 26px 30px;
        }

        /* Header: 3 Columns (Left: Brand, Middle: Invoice, Right: Order Meta) */
        .inv-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            position: relative;
            padding-bottom: 14px;
            border-bottom: 2px solid #000000;
            margin-bottom: 16px;
        }
        .inv-header-left {
            text-align: left;
        }
        .inv-brand-top {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 5px;
        }
        .inv-logo {
            max-height: 40px;
            max-width: 60px;
            width: auto;
            object-fit: contain;
            display: block;
            flex-shrink: 0;
            filter: grayscale(100%);
        }
        .inv-brand-details {
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .inv-brand-name {
            font-size: 16.5px;
            font-weight: 800;
            color: #000000;
            line-height: 1.2;
            letter-spacing: 0.5px;
            margin: 0 0 2px 0;
            white-space: nowrap;
        }
        .inv-brand-address {
            font-size: 11px;
            font-weight: 600;
            color: #222222;
            line-height: 1.25;
            margin: 0;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .inv-brand-contact-line {
            font-size: 10.5px;
            color: #222222;
            display: flex;
            align-items: center;
            gap: 10px;
            line-height: 1.3;
            flex-wrap: nowrap;
        }
        .inv-brand-contact-line span {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .inv-brand-contact-line i {
            font-size: 10px;
            color: #000000;
        }

        .inv-header-center {
            position: absolute;
            left: 50%;
            top: 0;
            transform: translateX(-50%);
            text-align: center;
        }
        .inv-doc-shape {
            display: inline-block;
            border: 1.2px solid #000000;
            color: #000000;
            background: #ffffff;
            font-size: 9.5px;
            font-weight: 800;
            padding: 2px 10px;
            letter-spacing: 1px;
            text-transform: uppercase;
            border-radius: 3px;
            line-height: 1.2;
        }

        .inv-header-right {
            text-align: right;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 3px;
            padding-top: 2px;
        }
        .inv-header-right .inv-number {
            font-family: 'Courier New', Courier, monospace;
            font-size: 14.5px;
            font-weight: 800;
            color: #000000;
            line-height: 1.2;
        }
        .inv-header-right .inv-date {
            font-size: 11.5px;
            font-weight: 600;
            color: #222222;
            line-height: 1.2;
        }
        .inv-badge-monochrome {
            display: inline-block;
            border: 1.5px solid #000000;
            color: #000000;
            background: #ffffff;
            font-size: 10.5px;
            font-weight: 800;
            padding: 2px 9px;
            letter-spacing: 0.5px;
            border-radius: 3px;
            line-height: 1.2;
            margin-top: 2px;
        }
        .inv-badge-monochrome.is-paid {
            background: #000000;
            color: #ffffff;
        }

        /* Recipient / Delivery Address Section */
        .inv-customer-box {
            padding: 10px 14px;
            border: 1px solid #000000;
            margin-bottom: 16px;
            font-size: 12px;
            background: #ffffff;
        }
        .inv-customer-heading {
            font-size: 10.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #000000;
            border-bottom: 1px solid #000000;
            padding-bottom: 3px;
            margin-bottom: 6px;
        }
        .inv-customer-name {
            font-size: 14px;
            font-weight: 800;
            color: #000000;
            margin-bottom: 2px;
        }
        .inv-customer-phone {
            font-weight: 700;
            color: #000000;
            font-family: 'Courier New', Courier, monospace;
            font-size: 12.5px;
            margin-bottom: 3px;
        }
        .inv-customer-addr {
            color: #111111;
            line-height: 1.4;
        }
        .inv-customer-meta {
            margin-top: 5px;
            padding-top: 4px;
            border-top: 1px dashed #cccccc;
            font-size: 11px;
            color: #333333;
        }

        /* Items Table */
        .inv-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .inv-table th {
            background: #ffffff;
            color: #000000;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 6px 8px;
            border-top: 1.5px solid #000000;
            border-bottom: 1.5px solid #000000;
        }
        .inv-table td {
            padding: 8px 8px;
            border-bottom: 1px solid #cccccc;
            vertical-align: middle;
            font-size: 12px;
            color: #000000;
        }
        .inv-table tbody tr:last-child td {
            border-bottom: 1.5px solid #000000;
        }

        /* Bottom Section: Policy & Financial Summary */
        .inv-bottom-grid {
            display: grid;
            grid-template-columns: 1.1fr 0.9fr;
            gap: 20px;
            align-items: start;
            margin-bottom: 16px;
        }
        .inv-policy-box {
            font-size: 10.5px;
            color: #222222;
            border: 1px solid #000000;
            padding: 8px 10px;
            margin-bottom: 10px;
            line-height: 1.35;
        }
        .inv-policy-title {
            font-weight: 800;
            color: #000000;
            margin-bottom: 2px;
            text-transform: uppercase;
            font-size: 10px;
            letter-spacing: 0.5px;
        }
        .inv-qr-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .inv-qr-img {
            width: 48px;
            height: 48px;
            border: 1px solid #000000;
            padding: 1px;
            background: #ffffff;
            flex-shrink: 0;
        }
        .inv-qr-info {
            font-size: 10px;
            color: #333333;
            line-height: 1.3;
        }
        .inv-qr-info strong {
            color: #000000;
            display: block;
            margin-bottom: 1px;
            font-size: 10.5px;
        }

        /* Totals Table */
        .inv-totals-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11.5px;
        }
        .inv-totals-table td {
            padding: 3px 0;
            color: #000000;
        }
        .inv-totals-label {
            color: #333333;
        }
        .inv-totals-val {
            text-align: right;
            font-family: 'Courier New', Courier, monospace;
            font-weight: 700;
            color: #000000;
            font-size: 12px;
        }
        /* item lines */
        .inv-format { display: inline-block; margin-left: 6px; padding: 0 6px; border: 1px solid #000000; border-radius: 3px; font-size: 9px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; vertical-align: 1px; }
        .inv-mrp { font-size: 10px; color: #666666; text-decoration: line-through; }
        .inv-est { font-size: 10px; margin-left: 1px; }
        .inv-adjust-row td { font-size: 11px; font-style: italic; }
        .inv-due-row td { padding-top: 4px; font-weight: 800; font-size: 13px; color: #000000; }
        .inv-table tbody tr { page-break-inside: avoid; break-inside: avoid; }
        .inv-table thead { display: table-header-group; }
        @media screen {
            .inv-row-flag td { background: #fff7ed; }
            .inv-price-banner { max-width: 800px; margin: 0 auto 12px; padding: 10px 14px; border-radius: 6px; font-size: 13px; line-height: 1.55; }
            .inv-price-banner.is-warn { background: #fff7ed; border: 1px solid #fdba74; color: #7c2d12; }
            .inv-price-banner.is-info { background: #f0f9ff; border: 1px solid #bae6fd; color: #0c4a6e; }
            .rp-table td, .rp-table th { vertical-align: middle; font-size: 12.5px; }
            .rp-table input { max-width: 110px; margin-left: auto; text-align: right; }
            .rp-table tr.is-changed td { background: #fffbeb; }
            .inv-flag-note { margin-top: 3px; font-size: 10.5px; font-weight: 600; color: #b45309; }
        }

        .inv-grand-total td {
            border-top: 1.5px solid #000000;
            border-bottom: 1.5px solid #000000;
            padding: 6px 0;
            font-size: 13.5px;
            font-weight: 800;
            color: #000000;
        }
        .inv-grand-total .inv-totals-val {
            font-size: 14.5px;
        }
        .inv-words {
            font-size: 10.5px;
            color: #222222;
            text-align: right;
            margin-top: 4px;
            line-height: 1.3;
        }

        /* Footer & Signature Line */
        .inv-footer {
            border-top: 1px solid #000000;
            padding-top: 12px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            font-size: 10.5px;
            color: #333333;
        }
        .inv-sig-box {
            text-align: center;
            min-width: 130px;
        }
        .inv-sig-img {
            max-height: 32px;
            max-width: 110px;
            object-fit: contain;
            margin-bottom: 2px;
            filter: grayscale(100%);
        }
        .inv-sig-line {
            border-top: 1px solid #000000;
            padding-top: 3px;
            font-weight: 700;
            color: #000000;
            font-size: 10.5px;
        }

        /* Print Media */
        @media print {
            html, body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
                color: #000000 !important;
                font-size: 11px !important;
                line-height: 1.3 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .inv-action-bar, .modal, .d-print-none {
                display: none !important;
            }
            .inv-container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 4mm 6mm !important;
                border: none !important;
                box-shadow: none !important;
            }
            .inv-header {
                display: flex !important;
                justify-content: space-between !important;
                align-items: flex-start !important;
                position: relative !important;
            }
            .inv-header-center {
                position: absolute !important;
                left: 50% !important;
                top: 0 !important;
                transform: translateX(-50%) !important;
                text-align: center !important;
            }
            .inv-header, .inv-customer-box, .inv-table, .inv-bottom-grid, .inv-footer, tr {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            @page {
                size: A4 portrait;
                margin: 6mm 8mm;
            }
        }

        /* Money never splits "Tk" from the number */
        .inv-money, .inv-totals-val, .inv-mrp { white-space: nowrap; }

        /* Tablets: the centred INVOICE tag could run into the contact line */
        @media screen and (max-width: 820px) {
            .inv-brand-contact-line { flex-wrap: wrap; row-gap: 2px; }
            .inv-header-center { position: static; transform: none; align-self: flex-start; }
            .inv-header { gap: 12px; }
        }

        /* Phones */
        @media screen and (max-width: 600px) {
            body { padding: 8px; font-size: 13px; }
            .inv-action-bar { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; padding: 6px; }
            .inv-action-bar .inv-btn { flex-direction: column; gap: 3px; padding: 8px 2px; font-size: 12px; min-height: 52px; }
            .inv-action-bar .inv-btn i { font-size: 15px; }
            .inv-action-bar .inv-btn-primary { margin-left: 0; }
            .inv-price-banner { font-size: 12.5px; padding: 10px; }
            .inv-price-banner .inv-btn { width: 100%; }

            .inv-container { padding: 14px 12px; border-width: 1px; }
            .inv-header { flex-direction: column; gap: 10px; }
            .inv-header-right { align-items: flex-start; text-align: left; }
            .inv-brand-name, .inv-brand-address { white-space: normal; }

            /* items: drop the SL column, tighter cells */
            .inv-table th:first-child, .inv-table td:first-child { display: none; }
            .inv-table th { font-size: 10px; padding: 6px 4px; letter-spacing: 0; }
            .inv-table td { padding: 8px 4px; font-size: 12px; }
            .inv-table td:nth-child(3), .inv-table td:nth-child(5) { font-size: 11.5px; }

            .inv-bottom-grid { grid-template-columns: 1fr; gap: 12px; }
            .inv-words { text-align: left; }
            .inv-footer { flex-direction: column; align-items: stretch; gap: 14px; }
            .inv-sig-box { align-self: flex-end; }
        }
    </style>
</head>
<body>

    <!-- Top Action Bar (Hidden on Print) -->
    <nav class="inv-action-bar d-print-none" aria-label="ইনভয়েসের কাজ">
        <a href="{{ route('admin.ecommerce-orders') }}" class="inv-btn" title="অর্ডারের তালিকায় ফিরুন">
            তালিকা
        </a>
        <a href="{{ route('admin.ecommerce-orders.slip', $order) }}" target="_blank" rel="noopener" class="inv-btn" title="পার্সেল স্লিপ ও লেবেল">
            <i class="fa-solid fa-tag"></i> স্লিপ
        </a>
        <button type="button" class="inv-btn" data-bs-toggle="modal" data-bs-target="#modalQuickEdit" title="পেমেন্ট, কুরিয়ার ও নোট সম্পাদনা">
            সম্পাদনা
        </button>
        <button type="button" class="inv-btn" data-bs-toggle="modal" data-bs-target="#modalReprice" title="অর্ডারের দাম বর্তমান দামে হালনাগাদ">
            <i class="fa-solid fa-rotate"></i> হালনাগাদ
        </button>
        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="inv-btn" title="গ্রাহককে হোয়াটসঅ্যাপে মেমো পাঠান">
            <i class="fa-brands fa-whatsapp"></i> হোয়াটসঅ্যাপ
        </a>
        <button type="button" class="inv-btn" onclick="copyInvoiceLink(this)" title="ট্র্যাকিং লিংক কপি করুন">
            <i class="fa-solid fa-link"></i> <span>লিংক</span>
        </button>
        <button type="button" onclick="window.print()" class="inv-btn inv-btn-primary" title="ইনভয়েস প্রিন্ট করুন">
            প্রিন্ট
        </button>
    </nav>

    {{-- Order prices vs today's prices (screen only) --}}
    @if($reprice['changed'] > 0 || $priceUpdates)
    <div class="inv-price-banner d-print-none {{ $reprice['changed'] > 0 ? 'is-warn' : 'is-info' }}">
        @if($reprice['changed'] > 0)
            <div>
                <strong><i class="fa-solid fa-triangle-exclamation me-1"></i>অর্ডারের দাম আর বইয়ের বর্তমান দাম মিলছে না ({{ $reprice['changed'] }}টি লাইনে)।</strong>
                অর্ডারে মোট <strong>{{ $fmtTk($reprice['old_total']) }}</strong>, বর্তমান দামে হয় <strong>{{ $fmtTk($reprice['new_total']) }}</strong>।
                গ্রাহক অর্ডারের সময় যে দাম দেখেছেন অর্ডারে সেটাই রাখা থাকে; বইয়ের দাম পরে বদলালে অর্ডার নিজে বদলায় না।
            </div>
            @if($reprice['blocked'])
                <div class="small mt-1">{{ $reprice['blocked'] }}</div>
            @else
                <button type="button" class="inv-btn inv-btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#modalReprice">
                    <i class="fa-solid fa-rotate"></i> হালনাগাদ
                </button>
            @endif
        @endif
        @foreach($priceUpdates as $pu)
            <div class="small mt-1"><i class="fa-solid fa-clock-rotate-left me-1"></i>{{ $pu }}</div>
        @endforeach
    </div>
    @endif

    <!-- Printable Invoice Document (Pure Monochrome) -->
    <div class="inv-container">

        <!-- Header: 3-Column Layout -->
        <div class="inv-header">
            <!-- Left Column: Brand Info (Logo level with name/address, contact in single line below) -->
            <div class="inv-header-left">
                <div class="inv-brand-top">
                    @if($siteLogo)
                        <img src="{{ $siteLogo }}" alt="IDEA" class="inv-logo" onerror="this.style.display='none';">
                    @endif
                    <div class="inv-brand-details">
                        <div class="inv-brand-name">আইডিয়া প্রকাশন</div>
                        <div class="inv-brand-address">সেন্ট্রাল রোড, রংপুর-৫৪০০</div>
                    </div>
                </div>
                <div class="inv-brand-contact-line">
                    <span><i class="fa-solid fa-phone"></i> +8801726976982</span>
                    <span><i class="fa-solid fa-envelope"></i> ideapbd@gmail.com</span>
                    <span><i class="fa-solid fa-globe"></i> www.ideaabd.com</span>
                </div>
            </div>

            <!-- Middle Column: Invoice Title (Top, 50% smaller, inside a shape) -->
            <div class="inv-header-center">
                <span class="inv-doc-shape">বিল</span>
            </div>

            <!-- Right Column: Order Meta -->
            <div class="inv-header-right">
                <div class="inv-number">#{{ $order->order_number ?? $order->id }}</div>
                <div class="inv-date">তারিখ: {{ $order->created_at ? $order->created_at->format('d M, Y') : date('d M, Y') }}</div>
                <div>
                    @if($order->payment_status === 'paid')
                        <span class="inv-badge-monochrome is-paid">পরিশোধিত</span>
                    @else
                        <span class="inv-badge-monochrome">হাতে পেয়ে টাকা</span>
                    @endif
                </div>
            </div>
        </div>

        <!-- Recipient & Delivery Address (English) -->
        <div class="inv-customer-box">
            <div class="inv-customer-heading">যাঁর নামে বিল / ঠিকানা:</div>
            <div class="inv-customer-name">{{ $order->customer_name }}</div>
            <div class="inv-customer-phone">{{ $order->customer_phone }}</div>
            <div class="inv-customer-addr">
                @if($order->house_road){{ $order->house_road }}, @endif
                {{ $order->customer_address }}
                @if($order->thana) &bull; Thana: {{ $order->thana }}@endif
                @if($order->district || $order->district_label) &bull; District: {{ $order->district ?? $order->district_label }}@endif
                @if($order->post_code) ({{ $order->post_code }})@endif
            </div>

            @if($order->is_gift)
                <div class="inv-customer-meta">
                    <strong>[Gift Order]</strong> প্রাপক: {{ $order->gift_recipient_name }} ({{ $order->gift_recipient_phone }})
                    @if($order->gift_message) &mdash; "{{ $order->gift_message }}"@endif
                </div>
            @endif

            @if($order->courier_name || $order->tracking_code)
                <div class="inv-customer-meta">
                    @if($order->courier_name)<strong>কুরিয়ার:</strong> {{ $order->courier_name }}@endif
                    @if($order->tracking_code) &bull; <strong>ট্র্যাকিং নম্বর:</strong> {{ $order->tracking_code }}@endif
                </div>
            @endif
        </div>

        <!-- Items Table -->
        <table class="inv-table">
            <thead>
                <tr>
                    <th style="width: 6%; text-align: center;">ক্রম</th>
                    <th style="width: 52%;">পণ্যের বিবরণ</th>
                    <th style="width: 15%; text-align: right;">একক দাম</th>
                    <th style="width: 10%; text-align: center;">সংখ্যা</th>
                    <th style="width: 17%; text-align: right;">মোট টাকা</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bill['lines'] as $line)
                <tr class="{{ $line['suspicious'] ? 'inv-row-flag' : '' }}">
                    <td style="text-align: center; color: #444444;">{{ $line['sl'] }}</td>
                    <td>
                        <strong style="color: #000000; font-size: 12.5px;">{{ $line['title'] }}</strong>
                        @if($line['format'])<span class="inv-format">{{ $line['format'] === 'hardcover' ? 'হার্ডকভার' : 'পেপারব্যাক' }}</span>@endif
                        @if($line['author'] || $line['code'])
                            <div style="font-size: 10.5px; color: #444444;">
                                @if($line['author'])Author: {{ $line['author'] }}@endif
                                @if($line['author'] && $line['code']) &middot; @endif
                                @if($line['code']){{ $line['code'] }}@endif
                            </div>
                        @endif
                        @if($line['suspicious'])
                            <div class="inv-flag-note d-print-none">দাম বইয়ের বর্তমান দামের চেয়ে অনেক কম, অর্ডারের সময় দাম ভুল ছিল কিনা দেখুন</div>
                        @endif
                    </td>
                    <td class="inv-money" style="text-align: right; font-family: 'Courier New', Courier, monospace;">
                        @if($line['mrp'])<div class="inv-mrp">{{ $fmtTk($line['mrp']) }}</div>@endif
                        {{ $fmtTk($line['unit']) }}@if($line['estimated'])<sup class="inv-est">*</sup>@endif
                    </td>
                    <td style="text-align: center; font-weight: 700;">{{ $line['qty'] }}</td>
                    <td class="inv-money" style="text-align: right; font-weight: 700; font-family: 'Courier New', Courier, monospace;">{{ $fmtTk($line['amount']) }}</td>
                </tr>
                @empty
                <tr><td colspan="5" style="text-align: center; color: #666666;">এই অর্ডারে কোনো পণ্য নেই।</td></tr>
                @endforelse
                @if($bill['adjustment'] != 0)
                <tr class="inv-adjust-row">
                    <td></td>
                    <td colspan="3">দামের সমন্বয় <span style="font-size: 10px; color: #555555;">(difference between the listed prices above and the amount charged for this order)</span></td>
                    <td class="inv-money" style="text-align: right; font-weight: 700; font-family: 'Courier New', Courier, monospace;">{{ $bill['adjustment'] < 0 ? '- ' : '' }}{{ $fmtTk(abs($bill['adjustment'])) }}</td>
                </tr>
                @endif
            </tbody>
        </table>

        <!-- Summary & Verification Row -->
        <div class="inv-bottom-grid">
            
            <!-- Left: Terms & QR -->
            <div>
                <div class="inv-policy-box">
                    <div class="inv-policy-title">শর্ত ও সহায়তা:</div>
                    <div>{{ $invoiceTerms }}</div>
                    @if($orderNote)
                        <div style="margin-top: 3px; padding-top: 3px; border-top: 1px dashed #000000;">
                            <strong>নোট:</strong> {{ $orderNote }}
                        </div>
                    @endif
                    @if($bill['estimated'])
                        <div style="margin-top: 3px; font-size: 10px; color: #555555;">* Price per item was not stored with this older order; the book's listed price is shown.</div>
                    @endif
                </div>

                <div class="inv-qr-wrap">
                    <img src="{{ $qrUrl }}" alt="QR" class="inv-qr-img">
                    <div class="inv-qr-info">
                        <strong>যাচাই ও অর্ডারের খোঁজ</strong>
                        মোবাইলে QR স্ক্যান করলে বিল যাচাই ও অর্ডারের খোঁজ পাবেন।
                    </div>
                </div>
            </div>

            <!-- Right: Totals -->
            <div>
                <table class="inv-totals-table">
                    <tr>
                        <td class="inv-totals-label">পণ্য ({{ count($bill['lines']) }} {{ count($bill['lines']) === 1 ? 'title' : 'titles' }}, {{ $bill['pieces'] }} {{ $bill['pieces'] === 1 ? 'pc' : 'pcs' }}):</td>
                        <td class="inv-totals-val">{{ $fmtTk($bill['subtotal'] + $bill['adjustment']) }}</td>
                    </tr>
                    @if($bill['discount'] > 0)
                    <tr>
                        <td class="inv-totals-label">ছাড়{{ $bill['discount_notes'] ? '' : '' }}:
                            @foreach($bill['discount_notes'] as $dn)<div style="font-size: 9.5px; font-weight: 400; color: #555555;">{{ $dn }}</div>@endforeach
                        </td>
                        <td class="inv-totals-val">- {{ $fmtTk($bill['discount']) }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td class="inv-totals-label">ডেলিভারি খরচ:</td>
                        <td class="inv-totals-val">{{ $bill['shipping'] > 0 ? $fmtTk($bill['shipping']) : 'Free' }}</td>
                    </tr>
                    @if($bill['gift'] > 0)
                    <tr>
                        <td class="inv-totals-label">উপহারের মোড়ক:</td>
                        <td class="inv-totals-val">{{ $fmtTk($bill['gift']) }}</td>
                    </tr>
                    @endif
                    <tr class="inv-grand-total">
                        <td>মোট টাকা:</td>
                        <td class="inv-totals-val">{{ $fmtTk($bill['total']) }}</td>
                    </tr>
                    <tr>
                        <td class="inv-totals-label">পরিশোধ:</td>
                        <td class="inv-totals-val">{{ $fmtTk($bill['paid']) }}</td>
                    </tr>
                    <tr class="inv-due-row">
                        <td>{{ $order->payment_method === 'cod' || $order->payment_status !== 'paid' ? 'বাকি (হাতে পেয়ে):' : 'বাকি:' }}</td>
                        <td class="inv-totals-val">{{ $fmtTk($bill['due']) }}</td>
                    </tr>
                </table>
                <div class="inv-words">
                    <strong>কথায়:</strong> {{ $bill['words'] }}
                </div>
            </div>

        </div>

        <!-- Footer & Signature -->
        <div class="inv-footer">
            <div>
                <div style="font-weight: 700; color: #000000;">{{ $invoiceFooter }}</div>
                <div style="font-size: 9.5px; color: #555555; margin-top: 1px;">
                    কম্পিউটারে তৈরি বিল
                </div>
            </div>

            <div class="inv-sig-box">
                @if($hasSignature)
                    <img src="{{ asset('storage/' . $userSignature) }}" alt="Signature" class="inv-sig-img">
                @else
                    <div style="height: 26px;"></div>
                @endif
                <div class="inv-sig-line">অনুমোদিত স্বাক্ষর</div>
            </div>
        </div>

    </div>

    <!-- Quick In-Place Edit Modal (Hidden on Print) -->
    <div class="modal fade d-print-none" id="modalQuickEdit" tabindex="-1" aria-labelledby="modalQuickEditLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content border-0 shadow-lg rounded-3">
                <div class="modal-header border-bottom p-3">
                    <h6 class="modal-title fw-bold text-dark" id="modalQuickEditLabel">
                        সম্পাদনা — #{{ $order->order_number ?? $order->id }}
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <form id="formQuickEdit" onsubmit="handleQuickEditSubmit(event)">
                    <div class="modal-body p-3.5 space-y-3">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-muted">পেমেন্ট <span class="text-danger">*</span></label>
                            <select name="payment_status" id="editPaymentStatus" class="form-select form-select-sm">
                                <option value="pending" @selected($order->payment_status === 'pending')>বাকি (COD)</option>
                                <option value="paid" @selected($order->payment_status === 'paid')>পরিশোধিত</option>
                                <option value="unpaid" @selected($order->payment_status === 'unpaid')>অপরিশোধিত</option>
                                <option value="partial" @selected($order->payment_status === 'partial')>আংশিক</option>
                                <option value="refunded" @selected($order->payment_status === 'refunded')>টাকা ফেরত দেওয়া</option>
                            </select>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small text-muted">কুরিয়ার</label>
                                <input type="text" name="courier_name" id="editCourierName" class="form-control form-control-sm" value="{{ $order->courier_name }}">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small text-muted">ট্র্যাকিং</label>
                                <input type="text" name="tracking_code" id="editTrackingCode" class="form-control form-control-sm" value="{{ $order->tracking_code }}">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-muted">লেনদেন <span class="fw-normal">(TrxID)</span></label>
                            <input type="text" name="transaction_id" id="editTrxId" class="form-control form-control-sm font-monospace" value="{{ $order->transaction_id }}" placeholder="bKash / Nagad TrxID">
                        </div>

                        @if(auth()->user()?->isAdmin() && \App\Support\SellerMoney::ready())
                            <div class="mb-3">
                                <label class="form-label fw-semibold small text-muted" for="editSeller">সেলার <span class="fw-normal">(ডেলিভারি ও পরিশোধের পর কমিশন পাবেন)</span></label>
                                <select name="seller_id" id="editSeller" class="form-select form-select-sm">
                                    <option value="">কেউ না</option>
                                    @foreach(\App\Models\User::where('role', 'seller')->orderBy('name')->pluck('name', 'id') as $id => $name)<option value="{{ $id }}" @selected((int) $order->seller_id === $id)>{{ $name }}</option>@endforeach
                                </select>
                            </div>
                        @endif

                        <div class="mb-0">
                            <label class="form-label fw-semibold small text-muted">নোট</label>
                            <textarea name="admin_notes" id="editAdminNotes" rows="2" class="form-control form-control-sm" placeholder="ভেতরের নোট…">{{ $order->admin_notes }}</textarea>
                        </div>
                    </div>
                    <div class="modal-footer border-top p-2.5">
                        <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">বাতিল</button>
                        <button type="submit" id="btnSaveQuickEdit" class="btn btn-sm btn-dark px-3 fw-bold">
                            সংরক্ষণ
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Update the order to today's prices (or typed ones) --}}
    <div class="modal fade d-print-none" id="modalReprice" tabindex="-1" aria-labelledby="modalRepriceLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content border-0 shadow-lg rounded-3">
                <div class="modal-header p-3">
                    <h6 class="modal-title fw-bold" id="modalRepriceLabel">অর্ডারের দাম হালনাগাদ — #{{ $order->order_number }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body p-3">
                    @if($reprice['blocked'])
                        <div class="alert alert-secondary small mb-3">{{ $reprice['blocked'] }}</div>
                    @else
                        <p class="small text-muted mb-2">"নতুন দাম" ঘরে বইয়ের বর্তমান দাম বসানো আছে; চাইলে যেকোনো লাইনের দাম বদলে দিন। সেভ করলে অর্ডারের লাইন, মোট টাকা, পয়েন্ট ও অ্যাফিলিয়েট কমিশন একসাথে হালনাগাদ হবে, আর আগের-পরের হিসাব অর্ডারের নোটে থেকে যাবে।</p>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-sm rp-table mb-2" id="rpTable">
                            <thead class="table-light"><tr><th>বই</th><th class="text-center">পরিমাণ</th><th class="text-end">অর্ডারে</th><th class="text-end">বর্তমান</th><th class="text-end">নতুন দাম</th><th class="text-end">মোট</th></tr></thead>
                            <tbody>
                            @foreach($reprice['lines'] as $l)
                                <tr data-qty="{{ $l['qty'] }}" data-old="{{ $l['old'] }}">
                                    <td>{{ $l['title'] }} @if($l['format'])<span class="badge text-bg-light border">{{ $l['format'] === 'hardcover' ? 'হার্ডকভার' : 'পেপারব্যাক' }}</span>@endif</td>
                                    <td class="text-center">{{ $l['qty'] }}</td>
                                    <td class="text-end font-monospace">{{ number_format($l['old'], 2) }}</td>
                                    <td class="text-end font-monospace">{{ $l['current'] !== null ? number_format($l['current'], 2) : '—' }}</td>
                                    <td class="text-end"><input type="number" min="0" step="0.01" class="form-control form-control-sm rp-price" data-index="{{ $l['index'] }}" value="{{ $l['new'] }}" @disabled($reprice['blocked'])></td>
                                    <td class="text-end font-monospace rp-line">{{ number_format($l['new'] * $l['qty'], 2) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="row g-2 justify-content-end">
                        <div class="col-6 col-md-3"><label class="form-label small mb-0">ছাড় (৳)</label><input type="number" min="0" step="0.01" id="rpDiscount" class="form-control form-control-sm text-end" value="{{ $reprice['discount'] }}" @disabled($reprice['blocked'])></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-0">ডেলিভারি (৳)</label><input type="number" min="0" step="0.01" id="rpShipping" class="form-control form-control-sm text-end" value="{{ $reprice['shipping'] }}" @disabled($reprice['blocked'])></div>
                    </div>
                    <div class="d-flex justify-content-end gap-4 mt-3 small">
                        <div>আগের মোট: <strong class="font-monospace">{{ number_format($reprice['old_total'], 2) }}</strong></div>
                        <div>নতুন মোট: <strong class="font-monospace fs-6" id="rpTotal">{{ number_format($reprice['new_total'], 2) }}</strong></div>
                    </div>
                    <div id="rpMsg" class="small mt-2"></div>
                </div>
                <div class="modal-footer p-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">বাতিল</button>
                    @unless($reprice['blocked'])
                        <button type="button" class="btn btn-sm btn-dark fw-bold" id="rpSave">হালনাগাদ</button>
                    @endunless
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        const table = document.getElementById('rpTable');
        if (!table) return;
        const gift = {{ (float) $reprice['gift'] }};
        const paisa = v => Math.round((parseFloat(v) || 0) * 100);
        const fmt = p => (p / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function total() {
            let sum = 0;
            table.querySelectorAll('tbody tr').forEach(tr => {
                const inp = tr.querySelector('.rp-price');
                const line = paisa(inp.value) * parseInt(tr.dataset.qty, 10);
                sum += line;
                tr.querySelector('.rp-line').textContent = fmt(line);
                tr.classList.toggle('is-changed', paisa(inp.value) !== paisa(tr.dataset.old));
            });
            const disc = Math.min(paisa(document.getElementById('rpDiscount').value), sum);
            const t = Math.max(0, sum - disc) + paisa(document.getElementById('rpShipping').value) + paisa(gift);
            document.getElementById('rpTotal').textContent = fmt(t);
        }
        document.getElementById('modalReprice').addEventListener('input', total);
        total();
        const save = document.getElementById('rpSave');
        if (!save) return;
        save.addEventListener('click', function () {
            const msg = document.getElementById('rpMsg');
            const prices = {};
            table.querySelectorAll('.rp-price').forEach(i => { prices[i.dataset.index] = i.value; });
            save.disabled = true;
            fetch('{{ route('admin.ecommerce-orders.reprice', $order) }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                           'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                body: JSON.stringify({ prices, discount: document.getElementById('rpDiscount').value, shipping: document.getElementById('rpShipping').value })
            }).then(r => r.json().then(d => ({ ok: r.ok, d }))).then(({ ok, d }) => {
                msg.className = 'small mt-2 ' + (ok && d.success ? 'text-success' : 'text-danger');
                msg.textContent = d.message || (ok ? '' : 'সেভ করা যায়নি।');
                if (ok && d.success) setTimeout(() => location.reload(), 900); else save.disabled = false;
            }).catch(e => { msg.className = 'small mt-2 text-danger'; msg.textContent = 'সার্ভারে পৌঁছানো যায়নি: ' + e.message; save.disabled = false; });
        });
    })();
    </script>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

    <script>
        // Copy Invoice Track Link
        function copyInvoiceLink(btn) {
            const done = () => {
                const label = btn && btn.querySelector('span');
                const icon = btn && btn.querySelector('i');
                if (!label || !icon) return;
                label.textContent = 'কপি হয়েছে'; icon.className = 'fa-solid fa-check';
                setTimeout(() => { label.textContent = 'লিংক'; icon.className = 'fa-solid fa-link'; }, 2000);
            };
            const url = @json($trackUrl);
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url).then(done, () => window.prompt('লিংকটি কপি করুন', url));
            } else {
                window.prompt('লিংকটি কপি করুন', url);   // http or old browsers: no clipboard API
            }
        }

        // Edit panel (payment / courier / note): save without leaving the page
        function handleQuickEditSubmit(e) {
            e.preventDefault();
            const btn = document.getElementById('btnSaveQuickEdit');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> সংরক্ষণ হচ্ছে…';

            const payload = {
                _token: document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                _method: 'PUT',
                payment_status: document.getElementById('editPaymentStatus').value,
                courier_name: document.getElementById('editCourierName').value,
                tracking_code: document.getElementById('editTrackingCode').value,
                transaction_id: document.getElementById('editTrxId').value,
                admin_notes: document.getElementById('editAdminNotes').value,
            };
            const editSeller = document.getElementById('editSeller');
            if (editSeller) payload.seller_id = editSeller.value || null;

            fetch('{{ route("admin.ecommerce-orders.update", $order) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-floppy-disk me-1"></i> সংরক্ষণ';

                if (data.success) {
                    const modalEl = document.getElementById('modalQuickEdit');
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    window.location.reload();
                } else {
                    (window.adminNotice || alert)(data.message || 'সংরক্ষণ করা যায়নি।');
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-floppy-disk me-1"></i> সংরক্ষণ';
                (window.adminNotice || alert)('সার্ভারে পৌঁছানো যায়নি: ' + err.message);
            });
        }
    </script>

</body>
</html>

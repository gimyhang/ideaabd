@php
    $formData = $registration->form_data ?? [];
    $campaign = $registration->campaign;
    $isPdf = $isPdf ?? false;

    // Card Design Customizer Settings
    $cardDesign = $campaign->form_settings['card_design'] ?? [];
    
    // 1. Background Settings
    $bgImage        = $cardDesign['bg_image'] ?? null;
    $bgColor        = $cardDesign['bg_color'] ?? '#c98c21';
    
    // Convert local storage assets to base64 Data URIs to completely avoid CORS canvas tainting
    $bgDataUri = null;
    if (!empty($bgImage)) {
        try {
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($bgImage)) {
                $m = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($bgImage) ?: 'image/jpeg';
                $c = \Illuminate\Support\Facades\Storage::disk('public')->get($bgImage);
                $bgDataUri = 'data:' . $m . ';base64,' . base64_encode($c);
            }
        } catch (\Throwable $e) {}
    }

    // Photo path resolution & base64 conversion
    $photoPath = $formData['student_photo'] ?? ($formData['author_photo'] ?? null);
    $photoDataUri = null;
    if (!empty($photoPath)) {
        try {
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($photoPath)) {
                $m = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($photoPath) ?: 'image/jpeg';
                $c = \Illuminate\Support\Facades\Storage::disk('public')->get($photoPath);
                $photoDataUri = 'data:' . $m . ';base64,' . base64_encode($c);
            }
        } catch (\Throwable $e) {}
    }

    // 2. Element Visibility Toggles (লোগো, নেমপ্লেট শেড ও বই আর্টওয়ার্ক বাদ)
    $showHeader       = !empty($cardDesign['show_header']);
    $showLogo         = false; // প্রতিষ্ঠান লোগো বাদ
    // Event logo: the card designer's event logo, else the form header logo. Shown unless the admin switched it
    // off in the designer (older saves always stored "off" by mistake, so those count as not chosen).
    $eventLogo        = $campaign->eventLogoDataUri();
    $showEventLogo    = $eventLogo && (empty($cardDesign['event_logo_set']) || !empty($cardDesign['show_event_logo']));
    $eventLogoSize    = max(28, min(120, intval($cardDesign['event_logo_size'] ?? 54)));
    $eventLogoX       = max(-120, min(120, intval($cardDesign['event_logo_offset_x'] ?? 0)));
    $eventLogoY       = max(-60, min(120, intval($cardDesign['event_logo_offset_y'] ?? 0)));
    $showBadge        = false;
    $showPhoto        = $cardDesign['show_photo'] ?? true;
    $showNamePlate    = false; // নামের শেড / নেমপ্লেট বক্স বাদ (সরাসরি কার্ডে ক্লিন টাইপোগ্রাফি)
    $showQuote        = $cardDesign['show_quote'] ?? true;
    $showArtwork      = false; // বই আর্টওয়ার্ক বাদ
    $headerHeight     = intval($cardDesign['header_height'] ?? 75);

    // 3. Sizing & Typography Controls (ছোট বড়ো করার সেটিংস)
    $photoSize          = intval($cardDesign['photo_size'] ?? 86);
    $photoOffsetX       = intval($cardDesign['photo_offset_x'] ?? 0);
    $photoOffsetY       = intval($cardDesign['photo_offset_y'] ?? 0);
    $photoScale         = intval($cardDesign['photo_scale'] ?? 100);
    $photoBorderRadius  = $cardDesign['photo_border_radius'] ?? '50%';
    $photoBorderWidth   = intval($cardDesign['photo_border_width'] ?? 3);
    $photoBorderColor   = $cardDesign['photo_border_color'] ?? '#ffffff';
    $photoShadow        = $cardDesign['photo_shadow'] ?? 'soft';
    $photoBrightness    = intval($cardDesign['photo_brightness'] ?? 100);
    $photoContrast      = intval($cardDesign['photo_contrast'] ?? 100);
    $photoGrayscale     = intval($cardDesign['photo_grayscale'] ?? 0);
    $photoSepia         = intval($cardDesign['photo_sepia'] ?? 0);
    $photoNameGap       = intval($cardDesign['photo_name_gap'] ?? 6);

    $nameFontSize       = intval($cardDesign['name_font_size'] ?? 18);
    $designationFontSize = intval($cardDesign['designation_font_size'] ?? 11);
    $locationFontSize    = intval($cardDesign['location_font_size'] ?? 10);
    $nameLineHeight     = floatval($cardDesign['name_line_height'] ?? 1.25);
    $nameSpacing        = intval($cardDesign['name_spacing'] ?? 2);
    $nameOffsetX        = intval($cardDesign['name_offset_x'] ?? 0);
    $nameOffsetY        = intval($cardDesign['name_offset_y'] ?? 0);
    $designationColor   = $cardDesign['designation_color'] ?? ($cardDesign['meta_color'] ?? '#f1f5f9');
    $locationColor      = $cardDesign['location_color'] ?? ($cardDesign['meta_color'] ?? '#e2e8f0');

    $fontFamily         = $cardDesign['font_family'] ?? 'Hind Siliguri';
    $textShadow         = $cardDesign['text_shadow'] ?? 'white';
    if ($textShadow === 'dark') {
        $textShadow = 'white';
    }
    $nameShadowStyle    = match($textShadow) {
        'none' => 'none',
        default => '0 0 4px #ffffff, 0 0 2px #ffffff, 0 1px 2px rgba(255, 255, 255, 0.95)',
    };
    $metaShadowStyle    = match($textShadow) {
        'none' => 'none',
        default => '0 0 3px #ffffff, 0 1px 2px rgba(255, 255, 255, 0.95)',
    };

    // 3.1 Detailed Text Colors & Background Effects
    $annivColor         = $cardDesign['anniv_color'] ?? '#fef08a';
    $titleColor         = $cardDesign['title_color'] ?? '#ffffff';
    $subtitleColor      = $cardDesign['subtitle_color'] ?? '#fde047';
    $nameColor          = $cardDesign['name_color'] ?? '#ffffff';
    $metaColor          = $cardDesign['meta_color'] ?? '#f8fafc';
    $rawQuoteColor      = $cardDesign['quote_color'] ?? null;
    if (empty($rawQuoteColor)) {
        $isNameDark = !empty($nameColor) && !in_array(strtolower($nameColor), ['#ffffff', '#fff', '#f8fafc', '#f1f5f9', '#fef08a']);
        $quoteColor = $isNameDark ? $nameColor : '#ffffff';
    } else {
        $quoteColor = $rawQuoteColor;
    }
    $bgOverlayOpacity   = intval($cardDesign['bg_overlay_opacity'] ?? 0);
    $bgOverlayColor     = $cardDesign['bg_overlay_color'] ?? '#000000';
    $bgBlur             = intval($cardDesign['bg_blur'] ?? 0);

    // 4. Customizable Texts
    $anniversaryText = $cardDesign['anniversary_text'] ?? '২০ অক্টোবর ১৩তম প্রতিষ্ঠাবার্ষিকী উপলক্ষে';
    $titleText       = $cardDesign['title_text'] ?? 'রংপুর সাহিত্য উৎসব';
    $subtitleText    = $cardDesign['subtitle_text'] ?? 'ও ৩য় লিটিলম্যাগ মেলা';
    $quoteText       = $cardDesign['quote_text'] ?? "সাহিত্য উৎসব ও লিটিলম্যাগমেলায়\nআপনার উপস্থিতি ও অংশগ্রহণ\nআমাদের সম্মানিত করবে ।";
    $quoteOffsetX    = intval($cardDesign['quote_offset_x'] ?? 0);
    $quoteOffsetY    = intval($cardDesign['quote_offset_y'] ?? 0);
    $quoteSize       = intval($cardDesign['quote_font_size'] ?? 11);

    // 5. Verification QR Code & Attendance Settings (BaconQrCode Base64 SVG Data URI — 100% Offline & Zero-CORS)
    $showQrCode     = $cardDesign['show_qr_code'] ?? ($cardDesign['show_organizers'] ?? true);
    $qrCodeSize     = max(45, min(70, intval($cardDesign['qr_code_size'] ?? 60)));
    $qrOffsetX      = max(-80, min(80, intval($cardDesign['qr_offset_x'] ?? 0)));
    $qrOffsetY      = max(-35, min(60, intval($cardDesign['qr_offset_y'] ?? 0)));
    $qrCaptionText  = $cardDesign['qr_caption_text'] ?? 'উপস্থিতি যাচাই ও নিশ্চিতকরণ QR কোড';
    $qrSubtext      = $cardDesign['qr_subtext'] ?? 'ক্লিক বা স্ক্যান করলেই অনুষ্ঠানে উপস্থিতি নিশ্চিত হবে';
    $verifyUrl      = $registration->securedUrl('verify');
    $qrApiUrl       = \App\Services\BarcodeService::generateQrCodeDataUri($verifyUrl, $qrCodeSize);

    // Extract dynamic Card Number
    $regNumber = $registration->registration_number;
    $cardNo = preg_replace('/[^0-9]/', '', $regNumber);
    if (empty($cardNo)) {
        $cardNo = str_pad($registration->id, 3, '0', STR_PAD_LEFT);
    } else {
        $cardNo = ltrim($cardNo, '0') ?: $registration->id;
    }

    // Author Category / Designation
    if (!empty($formData['magazine_name'])) {
        $mag = trim($formData['magazine_name']);
        $designation = 'সম্পাদক • ' . $mag;
    } else {
        $catList = $formData['author_categories'] ?? (!empty($formData['author_category']) ? (is_array($formData['author_category']) ? $formData['author_category'] : explode(', ', $formData['author_category'])) : []);
        if (!empty($catList) && is_array($catList)) {
            $designation = implode(' • ', array_slice($catList, 0, 2));
        } elseif (!empty($registration->designation_or_class)) {
            $designation = $registration->designation_or_class;
        } else {
            $designation = $registration->resolved_category ?: ($formData['author_category'] ?? 'কবি, লেখক ও সাহিত্যিক');
        }
    }

    // Location
    $locationParts = array_filter([$registration->thana, $registration->district]);
    $location = count($locationParts) > 0 ? implode(', ', $locationParts) : 'রংপুর';
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>আমন্ত্রণ কার্ড — {{ $registration->name }} (কার্ড নং- {{ $cardNo }})</title>
    
    <!-- Google Fonts for Bengali Typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&family=Noto+Serif+Bengali:wght@600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <!-- html2canvas, html2pdf and FileSaver for robust Bengali Card Image & PDF Export across all mobile and desktop devices -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" integrity="sha384-ZZ1pncU3bQe8y31yfZdMFdSpttDoPmOZg2wguVK9almUodir1PghgT0eY7Mrty8H" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" integrity="sha384-Yv5O+t3uE3hunW8uyrbpPW3iw6/5/Y7HitWJBLgqfMoA36NogMmy+8wWZMpn3HWc" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.5/FileSaver.min.js"></script>
    <script src="{{ asset('js/print-fit.js') }}?v={{ @filemtime(public_path('js/print-fit.js')) }}" defer></script>

    <style>
        @page {
            size: 3.8in 5.4in;
            margin: 0;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        html, body {
            font-family: 'Hind Siliguri', 'SolaimanLipi', Arial, sans-serif;
            background-color: #0f172a;
            color: #1e1b4b;
            margin: 0;
            padding: 20px 10px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .no-print {
            display: block;
            margin-bottom: 16px;
        }

        /* Suppress any intrusive third-party ads or offerwall overlay conflicts */
        ins.adsbygoogle, .google-auto-placed, #monetag-overlay, .ad-banner, .rewarded-ad-overlay, .adsense-slot {
            display: none !important;
        }

        @media print {
            html, body {
                background: none !important;
                background-color: transparent !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 3.8in !important;
                height: 5.4in !important;
                min-height: auto !important;
                display: block !important;
            }
            .no-print, .action-bar {
                display: none !important;
            }
            .card-wrapper {
                margin: 0 !important;
                padding: 0 !important;
                width: 3.8in !important;
                height: 5.4in !important;
                page-break-inside: avoid !important;
                page-break-after: avoid !important;
            }
            .rsu-invitation-card {
                width: 3.8in !important;
                height: 5.4in !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                margin: 0 !important;
                page-break-inside: avoid !important;
                page-break-after: avoid !important;
            }
        }

        /* Mobile Device Optimization */
        @media screen and (max-width: 480px) {
            html, body {
                padding: 10px 4px 28px 4px;
                overflow-x: hidden;
                justify-content: flex-start;
            }
            .action-bar {
                gap: 5px;
                margin-bottom: 12px;
            }
            body .action-bar {
                display: grid;
                grid-template-columns: 1fr 1fr;
                width: 100%;
                max-width: 380px;
            }
            body .action-bar .status-badge-pill { grid-column: 1 / -1; justify-content: center; }
            body .btn-action {
                justify-content: center;
                padding: 9px 8px;
                font-size: 11.5px;
                border-radius: 12px;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .status-badge-pill {
                padding: 4px 10px;
                font-size: 10.5px;
            }
        }

        .action-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-bottom: 18px;
            z-index: 100;
        }
        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 18px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: none;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25);
            transition: all 0.2s ease;
        }
        .btn-image { background: linear-gradient(135deg, #10b981, #059669); color: #ffffff; }
        .btn-pdf { background: linear-gradient(135deg, #dc2626, #b91c1c); color: #ffffff; }
        .btn-print { background: #334155; color: #ffffff; }
        .btn-back { background: #ffffff; color: #0f172a; }
        .btn-action:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35); }
        .status-badge-pill {
            background: #fef08a;
            color: #854d0e;
            padding: 6px 14px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #facc15;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        /* ==========================================================================
           RSU OFFICIAL INVITATION CARD (3.8 x 5.4 inch Exact Layout / Mobile-Safe)
           ========================================================================== */
        .card-stage-container {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            overflow: visible;
        }

        .card-wrapper {
            width: 365px;
            min-width: 365px;
            max-width: 365px;
            margin: 0 auto;
            flex-shrink: 0;
            transform-origin: top center;
        }

        .rsu-invitation-card {
            width: 365px;
            min-width: 365px;
            max-width: 365px;
            height: 518px;
            min-height: 518px;
            max-height: 518px;
            box-sizing: border-box;
            position: relative;
            overflow: hidden;
            border-radius: 12px;
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.25);
            @if(!empty($bgDataUri))
                background: url('{{ $bgDataUri }}') no-repeat center center / cover;
            @elseif($bgImage)
                background: url('{{ $isPdf ? public_path("storage/" . $bgImage) : asset("storage/" . $bgImage) }}') no-repeat center center / cover;
            @else
                background: {{ $bgColor }} linear-gradient(145deg, #c4871e 0%, #db9e2a 45%, #b57a15 100%);
            @endif
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 14px 14px 10px 14px;
            border: 1.5px solid rgba(255, 255, 255, 0.25);
            font-family: '{{ $fontFamily }}', 'Hind Siliguri', 'Noto Serif Bengali', serif;
        }

        /* Subtle textured background paper effect */
        .rsu-invitation-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: radial-gradient(circle at 50% 30%, rgba(255, 255, 255, 0.12) 0%, rgba(0, 0, 0, 0.08) 100%);
            pointer-events: none;
        }

        /* 0. EVENT LOGO */
        .card-event-logo { position: relative; z-index: 3; display: flex; justify-content: center; margin: 0 0 4px; transform: translate({{ $eventLogoX ?? 0 }}px, {{ $eventLogoY ?? 0 }}px); flex-shrink: 0; }
        .card-event-logo img { height: {{ $eventLogoSize ?? 54 }}px; width: auto; max-width: 70%; object-fit: contain; display: block; filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.35)); }

        /* 1. TOP HEADER SECTION (Clean Typography) */
        .card-top-section {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            width: 100%;
            padding: 2px 4px;
        }
        .festival-anniversary {
            color: {{ $annivColor }};
            font-size: 8.5px;
            font-weight: 700;
            letter-spacing: 0.3px;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.6);
            margin-bottom: 2px;
        }
        .festival-main-title {
            color: {{ $titleColor }};
            font-family: '{{ $fontFamily }}', 'Noto Serif Bengali', 'Hind Siliguri', serif;
            font-size: 16px;
            font-weight: 900;
            line-height: 1.2;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.6);
            letter-spacing: -0.2px;
        }
        .festival-subtitle {
            color: {{ $subtitleColor }};
            font-family: '{{ $fontFamily }}', 'Noto Serif Bengali', 'Hind Siliguri', serif;
            font-size: 12.5px;
            font-weight: 800;
            line-height: 1.2;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.6);
            margin-top: 1px;
        }

        /* 2. MIDDLE SECTION: PHOTO & CLEAN TYPOGRAPHY (No Box / Shade) */
        .card-middle-section {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            margin: 4px 0;
            width: 100%;
        }

        .author-photo-wrapper {
            margin-bottom: {{ $photoNameGap }}px;
            transform: translate({{ $photoOffsetX }}px, {{ $photoOffsetY }}px) scale({{ $photoScale / 100 }});
            position: relative;
            z-index: 4;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .author-photo-frame {
            width: {{ $photoSize }}px;
            height: {{ $photoSize }}px;
            border-radius: {{ $photoBorderRadius }};
            border: {{ $photoBorderWidth }}px solid {{ $photoBorderColor }};
            @if($photoShadow === 'glow')
                box-shadow: 0 0 16px rgba(250, 204, 21, 0.6);
            @elseif($photoShadow === 'deep')
                box-shadow: 0 10px 25px rgba(0, 0, 0, 0.45);
            @elseif($photoShadow === 'none')
                box-shadow: none;
            @else
                box-shadow: 0 6px 16px rgba(0, 0, 0, 0.25);
            @endif
            background-color: #f8fafc;
            position: relative;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            box-sizing: border-box;
            overflow: hidden;
        }
        .author-photo-frame .photo-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            color: #94a3b8;
            font-size: 32px;
            border-radius: inherit;
        }

        /* Clean Direct Author Typography */
        .author-text-container {
            width: 100%;
            text-align: center;
            position: relative;
            z-index: 3;
            padding: 0 6px;
            transform: translate({{ $nameOffsetX }}px, {{ $nameOffsetY }}px);
        }
        .author-text-container .author-name {
            font-family: '{{ $fontFamily }}', 'Noto Serif Bengali', 'Hind Siliguri', serif;
            font-size: {{ $nameFontSize }}px;
            font-weight: 800;
            color: {{ $nameColor }};
            line-height: {{ $nameLineHeight }};
            margin-bottom: {{ $nameSpacing }}px;
            text-shadow: {{ $nameShadowStyle }} !important;
            letter-spacing: 0.2px;
        }
        .author-text-container .author-designation {
            font-size: {{ $designationFontSize }}px;
            font-weight: 700;
            color: {{ $designationColor }};
            line-height: 1.25;
            margin-bottom: 2px;
            text-shadow: {{ $metaShadowStyle }} !important;
        }
        .author-text-container .author-location {
            font-size: {{ $locationFontSize }}px;
            font-weight: 600;
            color: {{ $locationColor }};
            opacity: 0.95;
            line-height: 1.2;
            text-shadow: {{ $metaShadowStyle }} !important;
        }

        /* ==========================================================================
           DYNAMIC VERIFICATION QR CODE SECTION (ডিজিটাল ভেরিফাই কিউ আর কোড)
           ========================================================================== */
        .card-verify-qr-section {
            position: relative;
            z-index: 5;
            border-top: 1px solid rgba(255, 255, 255, 0.35);
            padding-top: 5px;
            margin-top: auto;
            margin-bottom: 2px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            flex-shrink: 0;
            transform: translate({{ $qrOffsetX }}px, {{ $qrOffsetY }}px);
        }

        /* ==========================================================================
           INVITATION MESSAGE SECTION (Clean bottom greeting slogan)
           ========================================================================== */
        .card-message-section {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 3px 10px 2px 10px;
            transform: translate({{ $quoteOffsetX }}px, {{ $quoteOffsetY }}px);
            flex-shrink: 0;
        }
        .invitation-quote-text {
            color: {{ $quoteColor }};
            font-size: {{ $quoteSize }}px;
            font-weight: 700;
            line-height: 1.4;
            text-shadow: {{ $metaShadowStyle }} !important;
            width: 100%;
        }
        .verify-qr-anchor {
            text-decoration: none;
            display: inline-flex !important;
            flex-direction: row !important;
            flex-wrap: nowrap !important;
            align-items: center !important;
            gap: 9px;
            background: rgba(15, 23, 42, 0.65);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            padding: 5px 12px 5px 6px;
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, 0.35);
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.28);
            transition: all 0.2s ease;
            max-width: 96%;
            box-sizing: border-box;
        }
        .verify-qr-anchor:hover {
            transform: translateY(-1px) scale(1.02);
            background: rgba(15, 23, 42, 0.78);
            border-color: rgba(255, 255, 255, 0.6);
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
        }
        .qr-code-box {
            background: #ffffff;
            padding: 3.5px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0 !important;
            box-sizing: border-box;
        }
        .qr-info-box {
            text-align: left;
            display: flex;
            flex-direction: column;
            justify-content: center;
            flex: 1 1 auto;
            min-width: 0;
            overflow: hidden;
        }
        .qr-verify-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 7.5px;
            font-weight: 800;
            background: #10b981;
            color: #ffffff;
            padding: 1.5px 7px;
            border-radius: 20px;
            width: fit-content;
            letter-spacing: 0.3px;
            margin-bottom: 2px;
        }
        .qr-title {
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 800;
            line-height: 1.25;
            text-shadow: 0 1px 3px rgba(0, 0, 0, 0.5);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 220px;
        }
        .qr-subtitle {
            color: rgba(255, 255, 255, 0.92);
            font-size: 7.5px;
            font-weight: 600;
            line-height: 1.3;
            margin-top: 1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 220px;
        }
        .qr-url-text {
            color: #fef08a;
            font-size: 7.2px;
            font-family: monospace;
            font-weight: 700;
            margin-top: 1.5px;
            opacity: 0.95;
            letter-spacing: 0.2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 220px;
        }
    </style>
</head>
<body>

    {{-- Top Action Bar (Hidden on Print / PDF) --}}
    @if(!$isPdf)
        <div class="action-bar no-print">
            <div class="status-badge-pill">
                <i class="fa-solid fa-feather-pointed"></i> আমন্ত্রণ কার্ড • লেখক কপি
            </div>
            <button type="button" id="btnDownloadImage" onclick="downloadCardImage()" class="btn-action btn-image">
                <i class="fa-solid fa-image"></i> কার্ড ছবি ডাউনলোড (PNG)
            </button>
            @if(auth()->check())
            <a href="{{ route('admin.event-campaigns.cards.download-all', $campaign->id) }}?status=confirmed" class="btn-action" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: #ffffff;" title="সকল কার্ড এক ক্লিকে ডাউনলোড ও প্রিন্ট করুন">
                <i class="fa-solid fa-cloud-arrow-down"></i> অল কার্ড ডাউনলোড
            </a>
            @endif
            <button type="button" id="btnDownloadPdf" onclick="downloadCardPdf()" class="btn-action btn-pdf">
                <i class="fa-solid fa-file-pdf"></i> PDF ডাউনলোড
            </button>
            <button type="button" onclick="window.print()" class="btn-action btn-print">
                <i class="fa-solid fa-print"></i> প্রিন্ট করুন
            </button>
            <a href="{{ $registration->securedUrl('coupon') }}" target="_blank" rel="noopener" class="btn-action" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff;" title="খাবার ও র‍্যাফেল ড্র কুপন স্লিপ (৮x২ ইঞ্চি)">
                <i class="fa-solid fa-ticket"></i> খাবার ও ড্র কুপন
            </a>
            <a href="{{ url('/') }}" class="btn-action btn-back">
                <i class="fa-solid fa-house"></i> হোমপেজ
            </a>
        </div>
    @endif

    {{-- 3.8 x 5.4 INCH INVITATION CARD --}}
    <div class="card-stage-container">
        <div class="card-wrapper" data-print-fit="365" data-print-gutter="16">
            <div class="rsu-invitation-card" id="printableCard">
            
            {{-- Background Overlay Tint --}}
            @if($bgOverlayOpacity > 0 || $bgBlur > 0)
                <div style="position: absolute; inset: 0; background: {{ $bgOverlayColor }}; opacity: {{ $bgOverlayOpacity / 100 }}; @if($bgBlur > 0) backdrop-filter: blur({{ $bgBlur }}px); -webkit-backdrop-filter: blur({{ $bgBlur }}px); @endif pointer-events: none; border-radius: 12px; z-index: 1;"></div>
            @endif

            {{-- 0. EVENT LOGO --}}
            @if($showEventLogo)
                <div class="card-event-logo"><img src="{{ $eventLogo }}" alt="{{ $campaign->title }}"></div>
            @endif

            {{-- 1. TOP HEADER SECTION (Clean Typography, Dynamic) --}}
            @if($showHeader && (!empty($anniversaryText) || !empty($titleText) || !empty($subtitleText)))
            <div class="card-top-section">
                @if(!empty($anniversaryText))
                    <div class="festival-anniversary">{{ $anniversaryText }}</div>
                @endif
                @if(!empty($titleText))
                    <div class="festival-main-title">{{ $titleText }}</div>
                @endif
                @if(!empty($subtitleText))
                    <div class="festival-subtitle">{{ $subtitleText }}</div>
                @endif
            </div>
            @endif

            {{-- 2. CENTER SECTION: AUTHOR PHOTO & CLEAN TYPOGRAPHY (No Box / Shade) --}}
            <div class="card-middle-section">
                {{-- Circular Author Portrait --}}
                @if($showPhoto)
                    @php
                        $photoBgUrl = null;
                        if (!empty($photoDataUri)) {
                            $photoBgUrl = $photoDataUri;
                        } elseif (!empty($photoPath)) {
                            $photoBgUrl = asset('storage/' . $photoPath);
                        }
                    @endphp
                    <div class="author-photo-wrapper">
                        <div class="author-photo-frame">
                            @if($photoBgUrl)
                                <img src="{{ $photoBgUrl }}" alt="{{ $registration->name }}" class="author-actual-photo" style="width: 100%; height: 100%; object-fit: cover; border-radius: inherit; display: block; filter: brightness({{ $photoBrightness }}%) contrast({{ $photoContrast }}%) grayscale({{ $photoGrayscale }}%) sepia({{ $photoSepia }}%);" crossorigin="anonymous">
                            @else
                                <div class="photo-placeholder">
                                    <i class="fa-solid fa-user-pen"></i>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Author Info (Clean, Directly on Card, Without Box/Plate) --}}
                <div class="author-text-container">
                    <div class="author-name" style="text-shadow: {{ $nameShadowStyle }} !important;">{{ $registration->name }}</div>
                    @if(!empty($designation))
                        <div class="author-designation" style="text-shadow: {{ $metaShadowStyle }} !important;">{{ $designation }}</div>
                    @endif
                    @if(!empty($location))
                        <div class="author-location" style="text-shadow: {{ $metaShadowStyle }} !important;">
                            <i class="fa-solid fa-location-dot" style="font-size: 8.5px; opacity: 0.85; margin-right: 2px;"></i>{{ $location }}
                        </div>
                    @endif
                </div>
            </div>

            {{-- 3. DYNAMIC VERIFICATION QR CODE SECTION (উপস্থিতি যাচাই কিউ আর কোড) --}}
            @if($showQrCode)
                <div class="card-verify-qr-section">
                    <a href="{{ $verifyUrl }}" target="_blank" rel="noopener" class="verify-qr-anchor" title="ক্লিক করলেই অনুষ্ঠানে উপস্থিতি নিশ্চিত হবে" style="text-decoration: none; display: inline-flex !important; flex-direction: row !important; flex-wrap: nowrap !important; align-items: center !important; gap: 9px !important; background: rgba(15, 23, 42, 0.65) !important; backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); padding: 5px 12px 5px 6px !important; border-radius: 12px !important; border: 1px solid rgba(255, 255, 255, 0.35) !important; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.28) !important; max-width: 96% !important; box-sizing: border-box !important;">
                        <div class="qr-code-box" style="width: {{ $qrCodeSize }}px; height: {{ $qrCodeSize }}px; min-width: {{ $qrCodeSize }}px; background: #ffffff; padding: 3.5px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25); display: flex; align-items: center; justify-content: center; flex-shrink: 0 !important; box-sizing: border-box;">
                            <img src="{{ $qrApiUrl }}" alt="Verify QR Code" style="width: 100%; height: 100%; object-fit: contain; display: block;" crossorigin="anonymous">
                        </div>
                        <div class="qr-info-box" style="text-align: left; display: flex; flex-direction: column; justify-content: center; flex: 1 1 auto; min-width: 0; overflow: hidden;">
                            <div class="qr-verify-badge" style="display: inline-flex; align-items: center; gap: 4px; font-size: 7.5px; font-weight: 800; background: #10b981; color: #ffffff; padding: 1.5px 7px; border-radius: 20px; width: fit-content; letter-spacing: 0.3px; margin-bottom: 2px;">
                                <i class="fa-solid fa-circle-check" style="font-size: 7px;"></i> LIVE VERIFIED
                            </div>
                            <div class="qr-title" style="color: #ffffff; font-size: 9.5px; font-weight: 800; line-height: 1.25; text-shadow: 0 1px 3px rgba(0, 0, 0, 0.5); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px;">
                                {{ $qrCaptionText }}
                            </div>
                            <div class="qr-subtitle" style="color: rgba(255, 255, 255, 0.92); font-size: 7.5px; font-weight: 600; line-height: 1.3; margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px;">
                                <i class="fa-solid fa-arrow-pointer" style="font-size: 6.5px; color: #facc15; margin-right: 2px;"></i> {{ $qrSubtext }}
                            </div>
                            <div class="qr-url-text" style="color: #fef08a; font-size: 7.2px; font-family: monospace; font-weight: 700; margin-top: 1.5px; opacity: 0.95; letter-spacing: 0.2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px;">
                                {{ url('/v/' . $registration->registration_number) }}
                            </div>
                        </div>
                    </a>
                </div>
            @endif

            {{-- 4. BOTTOM INVITATION MESSAGE SECTION (শুভেচ্ছা বার্তা / স্লোগান) --}}
            @if($showQuote)
                <div class="card-message-section">
                    <div class="invitation-quote-text" style="color: {{ $quoteColor }}; text-shadow: {{ $metaShadowStyle }} !important;">
                        {!! nl2br(e($quoteText)) !!}
                    </div>
                </div>
            @endif

            {{-- 5. FLOATING CUSTOM OBJECTS / STICKERS / WATERMARK LAYER --}}
            @php
                $printCustomObjects = $cardDesign['custom_objects'] ?? [];
            @endphp
            @if(is_array($printCustomObjects) && count($printCustomObjects) > 0)
                <div class="card-custom-objects-layer" style="position: absolute; inset: 0; pointer-events: none; z-index: 10; overflow: hidden; border-radius: 12px;">
                    @foreach($printCustomObjects as $pObj)
                        @php
                            $pOUrl = $pObj['url'] ?? '';
                            $pOX = floatval($pObj['x'] ?? 50);
                            $pOY = floatval($pObj['y'] ?? 50);
                            $pOW = intval($pObj['width'] ?? 60);
                            $pOOp = floatval($pObj['opacity'] ?? 1);
                            $pORot = floatval($pObj['rotation'] ?? 0);
                        @endphp
                        @if(!empty($pOUrl))
                            <img src="{{ $pOUrl }}" alt="Object" style="position: absolute; left: {{ $pOX }}%; top: {{ $pOY }}%; transform: translate(-50%, -50%) rotate({{ $pORot }}deg); width: {{ $pOW }}px; height: auto; opacity: {{ $pOOp }}; pointer-events: none;" crossorigin="anonymous">
                        @endif
                    @endforeach
                </div>
            @endif

        </div>
    </div>
    </div>

    <script>
        // Phone scaling: public/js/print-fit.js (keeps the 365 x 518 px card exact, scales the preview only)

        // Robust Mobile & Desktop High-Resolution PNG Downloader
        function downloadCardImage() {
            const btn = document.getElementById('btnDownloadImage');
            let originalHtml = '';
            if (btn) {
                originalHtml = btn.innerHTML;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> কার্ড তৈরি হচ্ছে...';
                btn.disabled = true;
            }

            const element = document.getElementById('printableCard');
            @php
                $cleanCardName = trim(preg_replace('/[^a-zA-Z0-9_\-]/', '_', $registration->name), '_');
                $cardBaseFilename = "Invitation_Card_{$registration->registration_number}" . ($cleanCardName ? "_{$cleanCardName}" : "");
            @endphp
            const filename = "{{ $cardBaseFilename }}.png";

            const readyPromise = document.fonts ? document.fonts.ready : Promise.resolve();

            readyPromise.then(() => {
                return html2canvas(element, {
                    scale: 3, // Razor-sharp 1095x1554px studio export
                    windowWidth: 1200, // Forces full desktop layout viewport in html2canvas iframe to prevent mobile wrapping
                    windowHeight: 900,
                    width: 365,
                    height: 518,
                    useCORS: true,
                    allowTaint: false,
                    logging: false,
                    backgroundColor: null,
                    scrollX: 0,
                    scrollY: 0,
                    onclone: (clonedDoc) => {
                        const card = clonedDoc.getElementById('printableCard');
                        if (card) {
                            card.style.transform = 'none';
                            card.style.width = '365px';
                            card.style.minWidth = '365px';
                            card.style.maxWidth = '365px';
                            card.style.height = '518px';
                            card.style.minHeight = '518px';
                            card.style.maxHeight = '518px';
                            card.style.boxShadow = 'none';
                            card.style.margin = '0 auto';
                        }
                        const wrap = clonedDoc.querySelector('.card-wrapper');
                        if (wrap) {
                            wrap.style.transform = 'none';
                            wrap.style.width = '365px';
                            wrap.style.minWidth = '365px';
                            wrap.style.maxWidth = '365px';
                            wrap.style.marginBottom = '0';
                        }
                    }
                });
            }).then(canvas => {
                canvas.toBlob(blob => {
                    if (!blob) {
                        throw new Error('Canvas blob generation failed');
                    }

                    if (window.saveAs) {
                        saveAs(blob, filename);
                    } else {
                        const blobUrl = URL.createObjectURL(blob);
                        const link = document.createElement('a');
                        link.download = filename;
                        link.href = blobUrl;
                        document.body.appendChild(link);
                        link.click();
                        setTimeout(() => {
                            document.body.removeChild(link);
                            URL.revokeObjectURL(blobUrl);
                        }, 2000);
                    }

                    if (btn) {
                        btn.innerHTML = originalHtml;
                        btn.disabled = false;
                    }
                }, 'image/png', 1.0);
            }).catch(err => {
                console.error('Image Generation Error:', err);
                if (btn) {
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                }
                // Fallback to PDF download
                downloadCardPdf();
            });
        }

        // Mobile-Safe Multi-Format PDF Downloader
        function downloadCardPdf() {
            const btn = document.getElementById('btnDownloadPdf');
            let originalHtml = '';
            if (btn) {
                originalHtml = btn.innerHTML;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> PDF তৈরি হচ্ছে...';
                btn.disabled = true;
            }

            const element = document.getElementById('printableCard');
            const filename = "{{ $cardBaseFilename }}.pdf";

            const opt = {
                margin:       0,
                filename:     filename,
                image:        { type: 'jpeg', quality: 0.98 },
                html2canvas:  { 
                    scale: 3, 
                    windowWidth: 1200,
                    width: 365,
                    height: 518,
                    useCORS: true, 
                    allowTaint: false, 
                    logging: false,
                    letterRendering: true,
                    scrollY: 0,
                    onclone: (clonedDoc) => {
                        const card = clonedDoc.getElementById('printableCard');
                        if (card) {
                            card.style.transform = 'none';
                            card.style.width = '365px';
                            card.style.minWidth = '365px';
                            card.style.maxWidth = '365px';
                            card.style.height = '518px';
                            card.style.minHeight = '518px';
                            card.style.maxHeight = '518px';
                            card.style.boxShadow = 'none';
                            card.style.margin = '0 auto';
                        }
                        const wrap = clonedDoc.querySelector('.card-wrapper');
                        if (wrap) {
                            wrap.style.transform = 'none';
                            wrap.style.width = '365px';
                            wrap.style.minWidth = '365px';
                            wrap.style.maxWidth = '365px';
                            wrap.style.marginBottom = '0';
                        }
                    }
                },
                jsPDF:        { unit: 'in', format: [3.8, 5.4], orientation: 'portrait' }
            };

            // Ensure fonts are loaded before generating canvas
            const readyPromise = document.fonts ? document.fonts.ready : Promise.resolve();

            readyPromise.then(() => {
                return html2pdf().set(opt).from(element).save();
            }).then(() => {
                if (btn) {
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                }
            }).catch(err => {
                console.error('PDF Generation Error:', err);
                if (btn) {
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                }
                // Fallback to browser print dialog
                window.print();
            });
        }

        // Auto trigger download if URL has ?download=1 or ?pdf=1 or ?image=1
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('image') === '1') {
                setTimeout(downloadCardImage, 600);
            } else if (urlParams.get('download') === '1' || urlParams.get('pdf') === '1') {
                setTimeout(downloadCardPdf, 600);
            }
        });
    </script>

</body>
</html>

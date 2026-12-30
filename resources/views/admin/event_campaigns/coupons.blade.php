@php
    $eventTitle = $campaign->title ?: 'রংপুর সাহিত্য উৎসব ও লেখক সমাবেশ ২০২৬';
    $eventDate = $campaign->event_date ? date('d M Y', strtotime($campaign->event_date)) : '৭ মার্চ ২০২৬';
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>খাবার ও র‍্যাফেল ড্র কুপন — {{ $eventTitle }} (মোট {{ $totalCount }} টি)</title>

    <!-- Google Fonts for Bengali Typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&family=Noto+Serif+Bengali:wght@600;700;800;900&family=Libre+Barcode+39+Text&family=Fira+Code:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- Libraries for Client-Side Batch & Single PNG / ZIP Download -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" integrity="sha384-ZZ1pncU3bQe8y31yfZdMFdSpttDoPmOZg2wguVK9almUodir1PghgT0eY7Mrty8H" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js" integrity="sha384-+mbV2IY1Zk/X1p/nWllGySJSUN8uMs+gUAN10Or95UBH0fpj6GfKgPmgC5EXieXG" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.5/FileSaver.min.js"></script>

    <link rel="stylesheet" href="{{ asset('css/extracted/admin-event_campaigns-coupons.css') }}">
</head>
<body>

    {{-- Top Action Bar (Hidden on Print) --}}
    <div class="coupon-topbar no-print">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
            {{-- Left Title & Event info --}}
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span style="font-size: 15px; font-weight: 800; color: #facc15;">
                    <i class="fa-solid fa-utensils me-1"></i> {{ !empty($isGuest) ? 'গেস্টদের জন্য নামহীন খাবার কুপন' : 'খাবার ও র‍্যাফেল ড্র কুপন স্লিপ' }}
                </span>
                <span style="background: #334155; color: #f8fafc; font-size: 11px; padding: 3px 9px; border-radius: 12px; font-family: monospace; font-weight: 700;">
                    মোট {{ $totalCount }} টি স্লিপ
                </span>
                <span style="font-size: 11px; color: #cbd5e1; border-left: 1px solid #475569; padding-left: 10px;">
                    সাইজ: <strong>৮" × ২"</strong> (৫ কলাম)
                </span>
            </div>

            {{-- Mode Switcher Tabs (নিবন্ধিত বনাম গেস্ট কুপন) --}}
            <div style="display: flex; align-items: center; gap: 6px; background: rgba(0,0,0,0.35); padding: 3px 6px; border-radius: 24px; border: 1px solid rgba(255,255,255,0.15);">
                <a href="{{ route('admin.event-campaigns.coupons', $campaign->id) }}?status=approved" 
                   class="btn-status-filter {{ empty($isGuest) ? 'active-approved' : '' }}" 
                   style="text-decoration: none; padding: 4px 12px; font-size: 11.5px; border-radius: 20px; font-weight: 700; {{ empty($isGuest) ? 'background: #10b981; color: #fff;' : 'color: #cbd5e1; border: none;' }}">
                    <i class="fa-solid fa-users me-1"></i> নিবন্ধিত অংশগ্রহণকারী ({{ $approvedCount ?? 0 }})
                </a>
                <a href="{{ route('admin.event-campaigns.coupons', $campaign->id) }}?guest=1&count={{ $guestCount ?? 25 }}" 
                   class="btn-status-filter {{ !empty($isGuest) ? 'active' : '' }}" 
                   style="text-decoration: none; padding: 4px 12px; font-size: 11.5px; border-radius: 20px; font-weight: 800; {{ !empty($isGuest) ? 'background: #f59e0b; color: #0f172a;' : 'color: #cbd5e1; border: none;' }}">
                    <i class="fa-solid fa-user-tag me-1"></i> গেস্টদের নামহীন কুপন
                </a>
            </div>

            {{-- Middle Controls: Guest Count OR Search Filter --}}
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                @if(!empty($isGuest))
                    <div style="display: flex; align-items: center; gap: 4px; background: rgba(255,255,255,0.08); padding: 3px 8px; border-radius: 20px; border: 1px solid rgba(255,255,255,0.15);">
                        <span style="font-size: 11px; color: #cbd5e1; font-weight: 600; margin-right: 4px;">স্লিপ সংখ্যা:</span>
                        @foreach([10 => '১০টি (২ পাতা)', 20 => '২০টি (৪ পাতা)', 25 => '২৫টি (৫ পাতা)', 50 => '৫০টি (১০ পাতা)', 100 => '১০০টি'] as $cCount => $cLabel)
                            <a href="{{ route('admin.event-campaigns.coupons', $campaign->id) }}?guest=1&count={{ $cCount }}" 
                               class="badge-pill-link" 
                               style="font-size: 11px; padding: 2px 7px; border-radius: 12px; text-decoration: none; {{ ($guestCount ?? 25) == $cCount ? 'background: #facc15; color: #0f172a; font-weight: 800;' : 'background: rgba(255,255,255,0.12); color: #f8fafc;' }}">
                                {{ $cLabel }}
                            </a>
                        @endforeach
                        <form action="{{ route('admin.event-campaigns.coupons', $campaign->id) }}" method="GET" style="display: inline-flex; align-items: center; gap: 3px; margin: 0 0 0 4px;">
                            <input type="hidden" name="guest" value="1">
                            <input type="number" name="count" min="1" max="500" value="{{ $guestCount ?? 25 }}" style="width: 50px; background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: #fff; border-radius: 6px; font-size: 10.5px; padding: 2px 4px; text-align: center;">
                            <button type="submit" style="background: #3b82f6; border: none; color: #fff; font-size: 10px; padding: 2.5px 7px; border-radius: 6px; cursor: pointer; font-weight: 700;">সেট</button>
                        </form>
                    </div>
                @else
                    {{-- Exclusively Approved Indicator --}}
                    <div style="display: flex; align-items: center; gap: 6px; background: rgba(16, 185, 129, 0.2); border: 1px solid #10b981; padding: 4px 12px; border-radius: 20px;">
                        <i class="fa-solid fa-circle-check" style="color: #34d399;"></i>
                        <span style="font-size: 11.5px; font-weight: 700; color: #6ee7b7;">অনুমোদিত কুপন</span>
                    </div>

                    {{-- Live Search Filter --}}
                    <input type="text" id="couponSearchBox" class="coupon-search-input" placeholder="কার্ড নং, নাম বা ফোন..." onkeyup="filterCouponsRealtime(this.value)">
                @endif
            </div>

            {{-- Right Buttons: Batch ZIP, Print, Close --}}
            <div style="display: flex; align-items: center; gap: 8px;">
                <button type="button" onclick="downloadAllCouponsZip()" class="btn-status-filter" style="background: linear-gradient(135deg, #2563eb, #1d4ed8); border: none; color: #ffffff;" title="সকল কুপন স্লিপ একসাথে জিপ ফাইলে ডাউনলোড করুন">
                    <i class="fa-solid fa-file-zipper"></i> সব স্লিপ জিপ
                </button>
                <button type="button" onclick="window.print()" class="btn-status-filter" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #ffffff; font-weight: 700;" title="এক ক্লিকে সকল কুপন প্রিন্ট করুন (Ctrl + P)">
                    এক ক্লিকে সব প্রিন্ট (Ctrl + P)
                </button>
                <a href="{{ route('admin.event-campaigns.show', $campaign->id) }}" class="btn-status-filter" style="background: #334155; border: none; color: #ffffff;">
                    ব্যাক
                </a>
            </div>
        </div>
    </div>

    {{-- Main Printable Coupons Stage --}}
    <div class="coupons-screen-stage">
        <div class="mobile-swipe-notice no-print">
            <i class="fa-solid fa-arrows-left-right me-1"></i> মোবাইলে পুরো ৫টি কুপন স্পষ্ট দেখতে ডানে-বামে সোয়াইপ করুন
        </div>

        @if($totalCount === 0)
            <div style="text-align: center; color: #94a3b8; padding: 60px 20px;">
                <i class="fa-solid fa-ticket" style="font-size: 48px; margin-bottom: 16px; opacity: 0.5;"></i>
                <h4 style="color: #f8fafc; font-weight: 700;">কোনো অনুমোদিত কুপন স্লিপ পাওয়া যায়নি</h4>
                <p>বর্তমান তালিকায় কোনো অনুমোদিত অংশগ্রহণকারী নেই।</p>
                <a href="{{ route('admin.event-campaigns.show', $campaign->id) }}" class="btn-status-filter" style="background: #3b82f6; color: #fff; margin-top: 10px;">ক্যাম্পেইনে ফিরে যান</a>
            </div>
        @else
            @foreach($registrationChunks as $pageIndex => $pageRegistrations)
                <div class="coupon-page-block" style="width: 100%; display: flex; flex-direction: column; align-items: center; gap: 14px;">
                    @foreach($pageRegistrations as $reg)
                        @php
                            $isGuestItem = !empty($isGuest) || !empty($reg->is_guest);
                            if ($isGuestItem) {
                                $cardNoFormatted = $reg->card_no_formatted ?? ('G-' . ($reg->card_display ?? sprintf('%03d', $loop->iteration)));
                                $cardDisplay = $reg->card_display ?? sprintf('%03d', $loop->iteration);
                                $pName = $reg->name ?? 'সম্মানিত অতিথি';
                                $pCat = $reg->resolved_category ?? 'আমন্ত্রিত অতিথি';
                                $pPhone = '';
                                $stripDomId = 'coupon_strip_' . ($reg->id ?? $loop->iteration);
                                $pngFileName = 'Guest_Coupon_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $cardNoFormatted) . '.png';
                            } else {
                                $rawRegNo = $reg->registration_number ?: ('ID-' . $reg->id);
                                $cleanCardNo = preg_replace('/^RSU-?(?:2026-?)?/i', '', $rawRegNo);
                                $cardDisplay = !empty($cleanCardNo) ? (is_numeric($cleanCardNo) ? sprintf('%03d', (int)$cleanCardNo) : $cleanCardNo) : $rawRegNo;
                                $cardNoFormatted = 'RSU-' . $cardDisplay;

                                $pName = $reg->name ?: 'অংশগ্রহণকারী';
                                $pCat = $reg->resolved_category ?: ($reg->designation_or_class ?: 'কবি ও প্রতিনিধি');
                                $pPhone = $reg->phone ?: '';
                                $stripDomId = 'coupon_strip_' . $reg->id;
                                $pngFileName = 'Coupon_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $cardNoFormatted) . '.png';
                            }
                        @endphp

                        <div class="coupon-strip-row" data-card="{{ strtolower($cardNoFormatted) }}" data-name="{{ strtolower($pName) }}" data-phone="{{ $pPhone }}">
                            <div class="coupon-scroll-wrapper">
                                {{-- THE 8in x 2in 5-COLUMN COUPON STRIP --}}
                                <div class="coupon-strip" id="{{ $stripDomId }}">
                                
                                {{-- =========================================================================
                                     COLUMN 1: সকালের নাস্তা (BREAKFAST)
                                     ========================================================================= --}}
                                <div class="coupon-col coupon-col-breakfast">
                                    <span class="cut-guide-icon"><i class="fa-solid fa-scissors"></i></span>
                                    <div>
                                        <div class="coupon-badge">
                                            <i class="fa-solid fa-mug-hot"></i> সকালের নাস্তা
                                        </div>
                                        <div class="coupon-event-name">
                                            {{ $eventTitle }}
                                        </div>
                                        <div class="coupon-card-badge">
                                            {{ !empty($isGuestItem) ? 'গেস্ট নং' : 'কার্ড নং' }}: {{ $cardNoFormatted }}
                                        </div>
                                        <div class="coupon-participant-info">
                                            <span class="coupon-participant-name" title="{{ $pName }}">{{ $pName }}</span>
                                            <span class="coupon-participant-category">{{ $pCat }}</span>
                                            @if(!empty($isGuestItem))
                                                <div class="guest-write-in-line">
                                                    <span>নাম:</span><span class="dotted-line"></span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="coupon-footer">
                                        <span class="coupon-serial">#BKF-{{ $cardDisplay }}</span>
                                        <span class="coupon-barcode-graphic">|||| | ||</span>
                                        <span>নাস্তা কুপন</span>
                                    </div>
                                </div>

                                {{-- =========================================================================
                                     COLUMN 2: সকালের স্নাকস (MORNING SNACKS)
                                     ========================================================================= --}}
                                <div class="coupon-col coupon-col-snacks1">
                                    <span class="cut-guide-icon"><i class="fa-solid fa-scissors"></i></span>
                                    <div>
                                        <div class="coupon-badge">
                                            <i class="fa-solid fa-cookie-bite"></i> স্নাকস (সকাল)
                                        </div>
                                        <div class="coupon-event-name">
                                            {{ $eventTitle }}
                                        </div>
                                        <div class="coupon-card-badge">
                                            {{ !empty($isGuestItem) ? 'গেস্ট নং' : 'কার্ড নং' }}: {{ $cardNoFormatted }}
                                        </div>
                                        <div class="coupon-participant-info">
                                            <span class="coupon-participant-name" title="{{ $pName }}">{{ $pName }}</span>
                                            <span class="coupon-participant-category">{{ $pCat }}</span>
                                            @if(!empty($isGuestItem))
                                                <div class="guest-write-in-line">
                                                    <span>নাম:</span><span class="dotted-line"></span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="coupon-footer">
                                        <span class="coupon-serial">#SN1-{{ $cardDisplay }}</span>
                                        <span class="coupon-barcode-graphic">|| ||| |</span>
                                        <span>স্নাকস কুপন</span>
                                    </div>
                                </div>

                                {{-- =========================================================================
                                     COLUMN 3: দুপুরের খাবার (LUNCH)
                                     ========================================================================= --}}
                                <div class="coupon-col coupon-col-lunch">
                                    <span class="cut-guide-icon"><i class="fa-solid fa-scissors"></i></span>
                                    <div>
                                        <div class="coupon-badge">
                                            <i class="fa-solid fa-bowl-rice"></i> দুপুরের খাবার
                                        </div>
                                        <div class="coupon-event-name">
                                            {{ $eventTitle }}
                                        </div>
                                        <div class="coupon-card-badge">
                                            {{ !empty($isGuestItem) ? 'গেস্ট নং' : 'কার্ড নং' }}: {{ $cardNoFormatted }}
                                        </div>
                                        <div class="coupon-participant-info">
                                            <span class="coupon-participant-name" title="{{ $pName }}">{{ $pName }}</span>
                                            <span class="coupon-participant-category">{{ $pCat }}</span>
                                            @if(!empty($isGuestItem))
                                                <div class="guest-write-in-line">
                                                    <span>নাম:</span><span class="dotted-line"></span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="coupon-footer">
                                        <span class="coupon-serial">#LUN-{{ $cardDisplay }}</span>
                                        <span class="coupon-barcode-graphic">|||| ||||</span>
                                        <span>খাবার কুপন</span>
                                    </div>
                                </div>

                                {{-- =========================================================================
                                     COLUMN 4: বিকেলের স্নাকস (AFTERNOON SNACKS)
                                     ========================================================================= --}}
                                <div class="coupon-col coupon-col-snacks2">
                                    <span class="cut-guide-icon"><i class="fa-solid fa-scissors"></i></span>
                                    <div>
                                        <div class="coupon-badge">
                                            <i class="fa-solid fa-mug-saucer"></i> বিকেলের স্নাকস
                                        </div>
                                        <div class="coupon-event-name">
                                            {{ $eventTitle }}
                                        </div>
                                        <div class="coupon-card-badge">
                                            {{ !empty($isGuestItem) ? 'গেস্ট নং' : 'কার্ড নং' }}: {{ $cardNoFormatted }}
                                        </div>
                                        <div class="coupon-participant-info">
                                            <span class="coupon-participant-name" title="{{ $pName }}">{{ $pName }}</span>
                                            <span class="coupon-participant-category">{{ $pCat }}</span>
                                            @if(!empty($isGuestItem))
                                                <div class="guest-write-in-line">
                                                    <span>নাম:</span><span class="dotted-line"></span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="coupon-footer">
                                        <span class="coupon-serial">#SN2-{{ $cardDisplay }}</span>
                                        <span class="coupon-barcode-graphic">|| |||| |</span>
                                        <span>স্নাকস কুপন</span>
                                    </div>
                                </div>

                                {{-- =========================================================================
                                     COLUMN 5: র‍্যাফেল ড্র কুপন (RAFFLE DRAW)
                                     ========================================================================= --}}
                                <div class="coupon-col coupon-col-raffle">
                                    <div>
                                        <div class="coupon-badge">
                                            <i class="fa-solid fa-ticket"></i> {{ !empty($isGuestItem) ? 'র‍্যাফেল ড্র (গেস্ট)' : 'র‍্যাফেল ড্র' }}
                                        </div>
                                        <div class="coupon-event-name">
                                            {{ $eventTitle }}
                                        </div>
                                        <div class="coupon-card-badge coupon-card-raffle">
                                            ড্র নং: {{ $cardNoFormatted }}
                                        </div>
                                        <div class="coupon-participant-info">
                                            @if(!empty($isGuestItem))
                                                <div class="raffle-guest-fill">
                                                    <div class="raffle-fill-row">
                                                        <span class="raffle-fill-label">নাম:</span>
                                                        <span class="raffle-fill-line"></span>
                                                    </div>
                                                    <div class="raffle-fill-row">
                                                        <span class="raffle-fill-label">মোবাইল:</span>
                                                        <span class="raffle-fill-line"></span>
                                                    </div>
                                                </div>
                                            @else
                                                <span class="coupon-participant-name" title="{{ $pName }}">{{ $pName }}</span>
                                                @if(!empty($pPhone))
                                                    <span class="raffle-phone" title="মোবাইল">{{ $pPhone }}</span>
                                                @else
                                                    <span class="coupon-participant-category">{{ $pCat }}</span>
                                                @endif
                                            @endif
                                        </div>
                                        <div class="raffle-box-drop">
                                            (ড্র বক্সে ফেলুন)
                                        </div>
                                    </div>
                                    <div class="coupon-footer">
                                        <span class="coupon-serial">#DRW-{{ $cardDisplay }}</span>
                                        <span class="coupon-barcode-graphic">|||| ||</span>
                                        <span>{{ !empty($isGuestItem) ? 'গেস্ট ড্র কুপন' : 'ড্র কুপন' }}</span>
                                    </div>
                                </div>

                            </div>
                        </div>

                        {{-- Side Action Buttons on Screen (Hidden on Print) --}}
                        <div class="strip-side-actions no-print">
                            <button type="button" class="btn-strip-download" onclick="downloadSingleStripPng('{{ $stripDomId }}', '{{ $pngFileName }}')" title="এই ৮x২ ইঞ্চি স্লিপটি PNG ছবি হিসেবে ডাউনলোড করুন">
                                <i class="fa-solid fa-download"></i> স্লিপ ডাউনলোড
                            </button>
                            @if(empty($isGuestItem) && !empty($reg->id) && is_numeric($reg->id))
                                <a href="{{ route('admin.event-campaigns.registrations.coupon', $reg->id) }}" target="_blank" rel="noopener" class="btn-strip-download" style="color: #facc15;" title="সিঙ্গেল ভিউ পেজে খুলুন">
                                    <i class="fa-solid fa-expand"></i> সিঙ্গেল ভিউ
                                </a>
                            @endif
                            <span style="font-size: 10.5px; color: #cbd5e1; font-family: monospace; font-weight: 700; text-align: center;">
                                {{ $cardNoFormatted }}
                            </span>
                        </div>
                    </div>
                            <span style="font-size: 10.5px; color: #cbd5e1; font-family: monospace; font-weight: 700; text-align: center;">
                                {{ $cardNoFormatted }}
                            </span>
                        </div>
                    </div>
                    @endforeach
                </div>
            @endforeach
        @endif
    </div>

    {{-- Batch Progress Overlay (Hidden by default) --}}
    <div id="batchProgressOverlay">
        <div class="progress-box">
            <i class="fa-solid fa-circle-notch fa-spin" style="font-size: 36px; color: #38bdf8; margin-bottom: 12px;"></i>
            <h5 style="margin: 0 0 6px 0; font-weight: 700;">সকল কুপন জিপ তৈরি হচ্ছে...</h5>
            <p id="progressStatusText" style="font-size: 13px; color: #cbd5e1; margin: 0;">অপেক্ষা করুন...</p>
            <div class="progress-bar-bg">
                <div class="progress-bar-fill" id="progressBarFill"></div>
            </div>
            <span id="progressCountText" style="font-size: 11px; color: #94a3b8; font-family: monospace;">0 / {{ $totalCount }}</span>
        </div>
    </div>

    <script>
        // Real-time Instant Search
        function filterCouponsRealtime(query) {
            const q = query.trim().toLowerCase();
            const rows = document.querySelectorAll('.coupon-strip-row');
            rows.forEach(row => {
                const card = row.getAttribute('data-card') || '';
                const name = row.getAttribute('data-name') || '';
                const phone = row.getAttribute('data-phone') || '';
                if (!q || card.includes(q) || name.includes(q) || phone.includes(q)) {
                    row.style.display = 'flex';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        // Single 8x2 inch Coupon Strip PNG Download (Mobile & Desktop Conflict-Free)
        async function downloadSingleStripPng(elementId, filename) {
            const el = document.getElementById(elementId);
            if (!el) return;

            try {
                const canvas = await html2canvas(el, {
                    scale: 3, // 300 DPI equivalent for sharp print quality
                    useCORS: true,
                    allowTaint: false,
                    backgroundColor: '#ffffff',
                    logging: false,
                    scrollX: 0,
                    scrollY: 0,
                    x: 0,
                    y: 0,
                    width: el.offsetWidth,
                    height: el.offsetHeight,
                    onclone: (clonedDoc) => {
                        const clonedEl = clonedDoc.getElementById(elementId);
                        if (clonedEl) {
                            clonedEl.style.transform = 'none';
                            clonedEl.style.margin = '0 auto';
                        }
                    }
                });

                canvas.toBlob(blob => {
                    if (!blob) {
                        throw new Error('Canvas blob generation failed');
                    }
                    if (window.saveAs) {
                        saveAs(blob, filename);
                    } else {
                        const url = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        setTimeout(() => {
                            document.body.removeChild(a);
                            URL.revokeObjectURL(url);
                        }, 1000);
                    }
                }, 'image/png');
            } catch (err) {
                console.error(err);
                (window.adminNotice || alert)('স্লিপ ডাউনলোড করতে সমস্যা হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।');
            }
        }

        // 1-Click Batch Download All Visible Coupon Strips into a ZIP Archive
        async function downloadAllCouponsZip() {
            const rows = Array.from(document.querySelectorAll('.coupon-strip-row')).filter(r => r.style.display !== 'none');
            if (rows.length === 0) {
                (window.adminNotice || alert)('কোনো কুপন স্লিপ পাওয়া যায়নি!');
                return;
            }

            const overlay = document.getElementById('batchProgressOverlay');
            const progressFill = document.getElementById('progressBarFill');
            const statusText = document.getElementById('progressStatusText');
            const countText = document.getElementById('progressCountText');

            overlay.style.display = 'flex';
            const zip = new JSZip();
            const folder = zip.folder("RSU_Coupons_8x2");

            let processed = 0;
            const total = rows.length;

            for (const row of rows) {
                const strip = row.querySelector('.coupon-strip');
                const cardNo = row.getAttribute('data-card') || `item_${processed + 1}`;
                const safeName = `Coupon_${cardNo.toUpperCase().replace(/[^A-Z0-9_\-]/g, '_')}.png`;

                if (strip) {
                    try {
                        const canvas = await html2canvas(strip, {
                            scale: 2.5,
                            useCORS: true,
                            backgroundColor: '#ffffff',
                            logging: false,
                            scrollX: 0,
                            scrollY: 0,
                            x: 0,
                            y: 0,
                            width: strip.offsetWidth,
                            height: strip.offsetHeight,
                            onclone: (clonedDoc) => {
                                const s = clonedDoc.getElementById(strip.id);
                                if (s) {
                                    s.style.transform = 'none';
                                    s.style.margin = '0 auto';
                                }
                            }
                        });

                        const dataUrl = canvas.toDataURL('image/png');
                        const base64Data = dataUrl.replace(/^data:image\/png;base64,/, "");
                        folder.file(safeName, base64Data, { base64: true });
                    } catch (e) {
                        console.error('Failed to capture:', safeName, e);
                    }
                }

                processed++;
                const pct = Math.round((processed / total) * 100);
                progressFill.style.width = pct + '%';
                statusText.innerText = `কুপন ইমেজ তৈরি হচ্ছে (${processed} / ${total})...`;
                countText.innerText = `${processed} / ${total} (${pct}%)`;

                // Give the UI thread a breather
                await new Promise(r => setTimeout(r, 20));
            }

            statusText.innerText = 'জিপ আর্কাইভ কম্প্রেস করা হচ্ছে, অপেক্ষা করুন...';
            zip.generateAsync({ type: "blob" }, (metadata) => {
                progressFill.style.width = metadata.percent.toFixed(0) + '%';
            }).then(content => {
                overlay.style.display = 'none';
                saveAs(content, "RSU_Food_and_Raffle_Coupons_8x2.zip");
            }).catch(err => {
                console.error(err);
                overlay.style.display = 'none';
                (window.adminNotice || alert)('জিপ ফাইল তৈরিতে সমস্যা হয়েছে।');
            });
        }
    </script>
</body>
</html>


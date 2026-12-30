{{-- The invitation card's designer. Fetched the first time "কার্ড ডিজাইন" is pressed, together with its script. --}}
{{-- MODAL: DELEGATE CARD BACKGROUND & CUSTOMIZER STUDIO --}}
@php
$cCardDesign     = $campaign->form_settings['card_design'] ?? [];
$rawBgImg        = $cCardDesign['bg_image'] ?? null;
$rawLogoImg      = $cCardDesign['logo_image'] ?? null;
$rawEventLogoImg = $cCardDesign['event_logo_image'] ?? null;

$cleanCardImgHelper = function($path) {
    if (!$path) return null;
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) return $path;
    $clean = ltrim(preg_replace('#^(public/|storage/)+#', '', $path), '/');
    if (file_exists(public_path('storage/' . $clean)) || \Illuminate\Support\Facades\Storage::disk('public')->exists($clean)) {
        return $clean;
    }
    return null;
};

$cBgImg          = $cleanCardImgHelper($rawBgImg);
$cLogoImg        = $cleanCardImgHelper($rawLogoImg);
$cEventLogoImg   = $cleanCardImgHelper($rawEventLogoImg);
$cBgColor        = $cCardDesign['bg_color'] ?? '#c98c21';
$cPlateBg        = $cCardDesign['plate_bg_color'] ?? '#ecd8b4';
$cTheme          = $cCardDesign['theme_color'] ?? ($campaign->theme_color ?: '#7f1d1d');
$cBadge          = $cCardDesign['badge_text'] ?? ($campaign->badge_text ?: 'আমন্ত্রণ কার্ড');

// Toggles
$cShowHeader     = !empty($cCardDesign['show_header']);
$cShowLogo       = !empty($cCardDesign['show_logo']);
$cShowEventLogo  = !empty($cCardDesign['show_event_logo']);
$cShowBadge      = false;
$cShowPhoto      = $cCardDesign['show_photo'] ?? true;
$cShowNamePlate  = $cCardDesign['show_name_plate'] ?? true;
$cShowQuote      = $cCardDesign['show_quote'] ?? true;
$cShowArtwork    = $cCardDesign['show_artwork'] ?? true;
$cShowOrganizers = $cCardDesign['show_organizers'] ?? true;

// Sizes & Typography
$cEventLogoSize      = intval($cCardDesign['event_logo_size'] ?? 54);
// the event logo shown on the card: designer upload, else the form header logo (EventCampaign::eventLogoPath)
$cEventLogoPath      = $campaign->eventLogoPath();
$cEventLogoUrl       = $cEventLogoPath ? (preg_match('#^(https?:|data:)#', $cEventLogoPath) ? $cEventLogoPath : asset('storage/' . ltrim(preg_replace('#^/?(public/)?storage/#', '', $cEventLogoPath), '/'))) : null;
$cEventLogoOn        = $cEventLogoUrl && (empty($cCardDesign['event_logo_set']) || !empty($cCardDesign['show_event_logo']));
$cEventLogoOwn       = !empty($cCardDesign['event_logo_image']);
$cEventLogoOffsetX   = intval($cCardDesign['event_logo_offset_x'] ?? 0);
$cEventLogoOffsetY   = intval($cCardDesign['event_logo_offset_y'] ?? 0);
$cPhotoSize          = intval($cCardDesign['photo_size'] ?? 82);
$cPhotoOffsetX       = intval($cCardDesign['photo_offset_x'] ?? 0);
$cPhotoOffsetY       = intval($cCardDesign['photo_offset_y'] ?? 0);
$cPhotoScale         = intval($cCardDesign['photo_scale'] ?? 100);
$cPhotoBorderRadius  = $cCardDesign['photo_border_radius'] ?? '50%';
$cPhotoBorderWidth   = intval($cCardDesign['photo_border_width'] ?? 3);
$cPhotoBorderColor   = $cCardDesign['photo_border_color'] ?? '#ffffff';
$cPhotoShadow        = $cCardDesign['photo_shadow'] ?? 'soft';
$cPhotoBrightness    = intval($cCardDesign['photo_brightness'] ?? 100);
$cPhotoContrast      = intval($cCardDesign['photo_contrast'] ?? 100);
$cPhotoGrayscale     = intval($cCardDesign['photo_grayscale'] ?? 0);
$cPhotoSepia         = intval($cCardDesign['photo_sepia'] ?? 0);
$cPhotoNameGap       = intval($cCardDesign['photo_name_gap'] ?? 10);

$cNameSize           = intval($cCardDesign['name_font_size'] ?? 16);
$cDesigSize          = intval($cCardDesign['designation_font_size'] ?? 10);
$cLocSize            = intval($cCardDesign['location_font_size'] ?? 9);
$cNameLineHeight     = floatval($cCardDesign['name_line_height'] ?? 1.25);
$cNameSpacing        = intval($cCardDesign['name_spacing'] ?? 2);
$cNameOffsetX        = intval($cCardDesign['name_offset_x'] ?? 0);
$cNameOffsetY        = intval($cCardDesign['name_offset_y'] ?? 0);
$cQuoteOffsetX       = intval($cCardDesign['quote_offset_x'] ?? 0);
$cQuoteOffsetY       = intval($cCardDesign['quote_offset_y'] ?? 0);
$cQuoteSize          = intval($cCardDesign['quote_font_size'] ?? 11);
$cQrOffsetX          = max(-80, min(80, intval($cCardDesign['qr_offset_x'] ?? 0)));
$cQrOffsetY          = max(-35, min(60, intval($cCardDesign['qr_offset_y'] ?? 0)));
$cPlatePadding       = intval($cCardDesign['plate_padding'] ?? 14);
$cShowPlateBg        = isset($cCardDesign['show_plate_bg']) ? !empty($cCardDesign['show_plate_bg']) : true;
$cPlateBg            = $cCardDesign['plate_bg_color'] ?? '#ecd8b4';
$cPlateBgOpacity     = intval($cCardDesign['plate_bg_opacity'] ?? 100);
$cPlateBorderWidth   = intval($cCardDesign['plate_border_width'] ?? 1);
$cPlateBorderColor   = $cCardDesign['plate_border_color'] ?? '#d8be92';
$cPlateBorderRadius  = intval($cCardDesign['plate_border_radius'] ?? 12);
$cDesigColor         = $cCardDesign['designation_color'] ?? ($cCardDesign['meta_color'] ?? '#334155');
$cLocColor           = $cCardDesign['location_color'] ?? ($cCardDesign['meta_color'] ?? '#475569');
$cTextShadow         = $cCardDesign['text_shadow'] ?? 'white';
if ($cTextShadow === 'dark') {
    $cTextShadow = 'white';
}
$nameShadowStyle     = match($cTextShadow) {
    'none' => 'none',
    default => '0 0 5px #ffffff, 0 0 2px #ffffff, 0 1px 2px rgba(255, 255, 255, 0.95)',
};
$metaShadowStyle     = match($cTextShadow) {
    'none' => 'none',
    default => '0 0 4px #ffffff, 0 1px 2px rgba(255, 255, 255, 0.95)',
};

// Calculate RGBA for plate background
$cPlateAlpha = ($cPlateBgOpacity / 100);
$cHexClean = ltrim($cPlateBg, '#');
if (strlen($cHexClean) === 3) {
    $cPRed = hexdec(substr($cHexClean, 0, 1) . substr($cHexClean, 0, 1));
    $cPGreen = hexdec(substr($cHexClean, 1, 1) . substr($cHexClean, 1, 1));
    $cPBlue = hexdec(substr($cHexClean, 2, 1) . substr($cHexClean, 2, 1));
} elseif (strlen($cHexClean) >= 6) {
    $cPRed = hexdec(substr($cHexClean, 0, 2));
    $cPGreen = hexdec(substr($cHexClean, 2, 2));
    $cPBlue = hexdec(substr($cHexClean, 4, 2));
} else {
    $cPRed = 236; $cPGreen = 216; $cPBlue = 180;
}
$cEffectivePlateBg = $cShowPlateBg ? "rgba({$cPRed}, {$cPGreen}, {$cPBlue}, {$cPlateAlpha})" : 'transparent';
$cEffectivePlateBorder = ($cShowPlateBg && $cPlateBorderWidth > 0) ? "{$cPlateBorderWidth}px solid {$cPlateBorderColor}" : 'none';
$cEffectivePlateShadow = $cShowPlateBg ? '0 3px 10px rgba(0, 0, 0, 0.12)' : 'none';

$cLogoSize           = intval($cCardDesign['logo_size'] ?? 58);
$cLogoOffsetX        = intval($cCardDesign['logo_offset_x'] ?? 0);
$cLogoOffsetY        = intval($cCardDesign['logo_offset_y'] ?? 0);
$cFontFamily         = $cCardDesign['font_family'] ?? 'Hind Siliguri';

// Detailed Text Colors & Background Effects
$cAnnivColor         = $cCardDesign['anniv_color'] ?? '#ffffff';
$cTitleColor         = $cCardDesign['title_color'] ?? '#ffffff';
$cSubtitleColor      = $cCardDesign['subtitle_color'] ?? '#ffffff';
$cNameColor          = $cCardDesign['name_color'] ?? '#0f172a';
$cMetaColor          = $cCardDesign['meta_color'] ?? '#334155';
$cQuoteColor         = $cCardDesign['quote_color'] ?? '#ffffff';
$cOrgColor           = $cCardDesign['org_color'] ?? '#ffffff';
$cBgOverlayOpacity   = intval($cCardDesign['bg_overlay_opacity'] ?? 0);
$cBgOverlayColor     = $cCardDesign['bg_overlay_color'] ?? '#000000';
$cBgBlur             = intval($cCardDesign['bg_blur'] ?? 0);

// Texts
$cAnniv          = $cCardDesign['anniversary_text'] ?? '২০ অক্টোবর ১৩তম প্রতিষ্ঠাবার্ষিকী উপলক্ষে';
$cTitle          = $cCardDesign['title_text'] ?? 'রংপুর সাহিত্য উৎসব';
$cSub            = $cCardDesign['subtitle_text'] ?? 'ও ৩য় লিটিলম্যাগ মেলা';
$cQuote          = $cCardDesign['quote_text'] ?? "সাহিত্য উৎসব ও লিটিলম্যাগমেলায়\nআপনার উপস্থিতি ও অংশগ্রহণ\nআমাদের সম্মানিত করবে ।";

// Organizers
$cOrg1Name  = $cCardDesign['org_1_name'] ?? 'সাকিল মাসুদ';
$cOrg1Role  = $cCardDesign['org_1_role'] ?? "সদস্যসচিব, প্রতিষ্ঠাবার্ষিকী আয়োজক কমিটি ২০২৬\nও সাধারণ সম্পাদক, ফিরেদেখা";
$cOrg1Phone = $cCardDesign['org_1_phone'] ?? '০১৭২৬৯৭৬৯৮২';

$cOrg2Name  = $cCardDesign['org_2_name'] ?? 'বাবুল সরকার';
$cOrg2Role  = $cCardDesign['org_2_role'] ?? "আহ্বায়ক, প্রতিষ্ঠাবার্ষিকী আয়োজক কমিটি ২০২৬\nও সাহিত্য সম্পাদক, ফিরেদেখা";
$cOrg2Phone = $cCardDesign['org_2_phone'] ?? '01763170342';

$cOrg3Name  = $cCardDesign['org_3_name'] ?? 'তাপস মাহমুদ';
$cOrg3Role  = $cCardDesign['org_3_role'] ?? "সভাপতি,\nফিরেদেখা";
$cOrg3Phone = $cCardDesign['org_3_phone'] ?? '01820-547307';
$cCustomObjects = $cCardDesign['custom_objects'] ?? [];

// Elements explicitly removed as requested for a clean photocard:
$cShowLogo      = false;
$cShowEventLogo = false;
$cShowNamePlate = false;
$cShowPlateBg   = false;
$cShowArtwork   = false;

// Dynamic Demo Participant from Campaign Registrations (or elegant fallback)
$cFirstReg      = $campaign->registrations()->oldest('id')->first();
$cDemoRegNo     = $cFirstReg ? $cFirstReg->registration_number : 'RSU-2026-001';
$cDemoName      = $cFirstReg ? $cFirstReg->name : 'লেখক / অতিথির নাম';
$cDemoDesig     = $cFirstReg ? ($cFirstReg->designation_or_class ?: 'কবি, কথাসাহিত্যিক ও প্রাবন্ধিক') : 'কবি, কথাসাহিত্যিক ও প্রাবন্ধিক';
$cDemoLoc       = $cFirstReg ? ($cFirstReg->district ?: 'রংপুর') : 'রংপুর';
$cDemoPhotoUrl  = $cFirstReg?->photoUrl();

// Verification QR Code & Attendance Settings (BaconQrCode Base64 SVG Data URI — 100% Offline & Zero-CORS)
$cShowQrCode    = $cCardDesign['show_qr_code'] ?? ($cCardDesign['show_organizers'] ?? true);
$cQrSize        = max(45, min(70, intval($cCardDesign['qr_code_size'] ?? 60)));
$cQrCaption     = $cCardDesign['qr_caption_text'] ?? 'উপস্থিতি যাচাই ও নিশ্চিতকরণ QR কোড';
$cQrSub         = $cCardDesign['qr_subtext'] ?? 'ক্লিক বা স্ক্যান করলেই অনুষ্ঠানে উপস্থিতি নিশ্চিত হবে';
$cDemoVerifyUrl = route('event.attendance.verify', $cDemoRegNo);
$cDemoQrApiUrl  = \App\Services\BarcodeService::generateQrCodeDataUri($cDemoVerifyUrl, $cQrSize);
@endphp
<div class="modal fade" id="cardDesignModal" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl text-start">
    <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
        <form action="{{ route('admin.event-campaigns.card-design', $campaign->id) }}" method="POST" enctype="multipart/form-data" id="cardDesignCustomizerForm" data-upload-object-url="{{ route('admin.event-campaigns.upload-object', $campaign->id) }}">
            @csrf
            <input type="hidden" name="custom_objects_json" id="customObjectsJsonInput" value="{{ json_encode($cCustomObjects) }}">
            <div class="modal-header border-bottom py-2.5 px-3 px-lg-4 bg-light d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2 text-dark mb-0 fs-6">
                        কার্ড ডিজাইন স্টুডিও ও ফটো এডিটর
                    </h5>
                    <small class="text-muted" style="font-size: 12px;">ডানে নমুনা কার্ড: যা বদলাবেন, সঙ্গে সঙ্গে দেখা যাবে</small>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="submit" form="cardDesignCustomizerForm" class="btn btn-primary rounded-pill btn-sm px-3.5 py-1.5 fw-bold shadow-sm" id="btnSaveCardCustomizerHeader">
                        সংরক্ষণ
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1.5 fw-bold" id="btnResetCardDefaults" title="ডিফল্ট ডিজাইনে ফিরিয়ে আনুন">
                        <i class="fa-solid fa-rotate-left me-1"></i> রিসেট
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
            </div>
            
            <div class="modal-body p-3 p-lg-4">
                <div class="row g-4 align-items-start">
                    
                    {{-- LEFT COLUMN: CUSTOMIZER TABS & CONTROLS (col-lg-7) --}}
                    <div class="col-lg-7" style="max-height: calc(85vh - 120px); overflow-y: auto; padding-right: 12px;">
                        
                        {{-- Nav Tabs for Customizer (4 Clean & Modern Tabs) --}}
                        <ul class="nav nav-pills studio-nav-pills nav-fill mb-3 p-1.5 bg-light rounded-3 border" id="cardCustomizerTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="tab-bg-btn" data-bs-toggle="pill" data-bs-target="#tab-bg-pane" type="button" role="tab">
                                    <i class="fa-solid fa-palette me-1"></i> পেছনের রঙ
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-photo-btn" data-bs-toggle="pill" data-bs-target="#tab-photo-pane" type="button" role="tab">
                                    <i class="fa-solid fa-image-portrait me-1"></i> ছবি
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-text-btn" data-bs-toggle="pill" data-bs-target="#tab-text-pane" type="button" role="tab">
                                    <i class="fa-solid fa-pen-fancy me-1"></i> লেখা
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-qr-btn" data-bs-toggle="pill" data-bs-target="#tab-qr-pane" type="button" role="tab">
                                    <i class="fa-solid fa-qrcode me-1"></i> QR
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content" id="cardCustomizerTabContent">
                            
                            {{-- 1. BACKGROUND & COLORS TAB --}}
                            <div class="tab-pane fade show active" id="tab-bg-pane" role="tabpanel">
                                
                                {{-- Preset Themes Grid --}}
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <label class="form-label small fw-bold text-dark mb-0">
                                        <i class="fa-solid fa-swatchbook text-primary me-1"></i> প্যালেট
                                    </label>
                                    <span class="badge bg-light text-muted border">প্রিসেট</span>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6 col-md-4">
                                        <button type="button" class="theme-preset-btn active" data-bg="#c98c21" data-plate="#ecd8b4" title="গোল্ডেন ওচার">
                                            <div class="theme-color-chip" style="background: linear-gradient(135deg, #c98c21, #ecd8b4);"></div>
                                            <div class="fw-bold small text-dark">গোল্ডেন ওচার</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <button type="button" class="theme-preset-btn" data-bg="#831843" data-plate="#fce7f3" title="রয়্যাল মেরুন">
                                            <div class="theme-color-chip" style="background: linear-gradient(135deg, #831843, #fce7f3);"></div>
                                            <div class="fw-bold small text-dark">রয়্যাল মেরুন</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <button type="button" class="theme-preset-btn" data-bg="#065f46" data-plate="#d1fae5" title="এমারেল্ড সবুজ">
                                            <div class="theme-color-chip" style="background: linear-gradient(135deg, #065f46, #d1fae5);"></div>
                                            <div class="fw-bold small text-dark">এমারেল্ড সবুজ</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <button type="button" class="theme-preset-btn" data-bg="#1e293b" data-plate="#e2e8f0" title="মিডনাইট নেভি">
                                            <div class="theme-color-chip" style="background: linear-gradient(135deg, #1e293b, #e2e8f0);"></div>
                                            <div class="fw-bold small text-dark">মিডনাইট নেভি</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <button type="button" class="theme-preset-btn" data-bg="#78350f" data-plate="#fef3c7" title="ভিন্টেজ ব্রাউন">
                                            <div class="theme-color-chip" style="background: linear-gradient(135deg, #78350f, #fef3c7);"></div>
                                            <div class="fw-bold small text-dark">ভিন্টেজ ব্রাউন</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <button type="button" class="theme-preset-btn" data-bg="#4c1d95" data-plate="#ede9fe" title="ইম্পেরিয়াল পার্পল">
                                            <div class="theme-color-chip" style="background: linear-gradient(135deg, #4c1d95, #ede9fe);"></div>
                                            <div class="fw-bold small text-dark">ইম্পেরিয়াল পার্পল</div>
                                        </button>
                                    </div>
                                </div>

                                {{-- Active Custom Background Notice --}}
                                @if($cBgImg)
                                    <div class="mb-3 p-2.5 border rounded-3 bg-light d-flex align-items-center justify-content-between" id="activeBgNoticeBox">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <img src="{{ asset('storage/' . $cBgImg) }}" alt="কার্ডের পেছনের ছবি" style="height: 48px; width: 48px; border-radius: 8px; object-fit: cover; border: 2px solid #cbd5e1;" id="activeBgThumb" onerror="this.style.display='none'; document.getElementById('activeBgFallbackIcon').style.display='flex';">
                                            <div id="activeBgFallbackIcon" class="align-items-center justify-content-center bg-primary-subtle text-primary rounded-2" style="height: 48px; width: 48px; display: none;">
                                                <i class="fa-solid fa-image"></i>
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark small">কাস্টম ব্যাকগ্রাউন্ড সক্রিয়</div>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 12px;">সংরক্ষিত ইমেজ</span>
                                            </div>
                                        </div>
                                        <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                            <input class="form-check-input" type="checkbox" name="remove_bg_image" id="removeBgCheck" value="1">
                                            <label class="form-check-label text-danger small fw-bold" for="removeBgCheck">ইমেজ বাদ</label>
                                        </div>
                                    </div>
                                @endif

                                {{-- Upload Custom Background Image (Dropzone Style with Auto-Optimize) --}}
                                <div class="mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <label class="form-label small fw-bold text-dark mb-0">
                                            <i class="fa-solid fa-cloud-arrow-up text-primary me-1"></i> ইমেজ
                                        </label>
                                        <span class="badge bg-primary-subtle text-primary" style="font-size: 12px;">
                                            <i class="fa-solid fa-compress me-1"></i> অটো-অপটিমাইজেশন সক্রিয়
                                        </span>
                                    </div>
                                    <div class="custom-dropzone-box" id="dropzoneBox">
                                        <i class="fa-solid fa-image fa-2x text-muted mb-1.5"></i>
                                        <div class="fw-bold small text-dark" id="dropzoneText">ইমেজ নির্বাচন বা ড্রপ করুন</div>
                                        <small class="text-muted d-block" style="font-size: 12px;">অনুপাত ৩.৮ : ৫.৪ ইঞ্চি</small>
                                        <div id="bgOptimizeBadge" class="mt-1" style="display: none;"></div>
                                        <input type="file" name="card_bg_image" id="liveInputBgImage" accept="image/*">
                                    </div>
                                </div>

                                {{-- Custom Color Inputs --}}
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold text-dark mb-1">বেস কালার</label>
                                        <div class="studio-color-picker-group">
                                            <input type="color" name="card_bg_color" id="liveInputBgColor" class="studio-color-swatch" value="{{ $cBgColor }}" title="কালার প্যালেট থেকে পছন্দ করুন">
                                            <input type="text" id="liveInputBgColorText" class="form-control form-control-sm border-0 font-monospace text-uppercase fw-bold" value="{{ $cBgColor }}" placeholder="#c98c21" style="font-size: 12px;">
                                        </div>
                                    </div>

                                    <div class="col-6">
                                        <label class="form-label small fw-bold text-dark mb-1">প্লেট কালার</label>
                                        <div class="studio-color-picker-group">
                                            <input type="color" name="plate_bg_color" id="liveInputPlateColor" class="studio-color-swatch" value="{{ $cPlateBg }}" title="প্লেট কালার পছন্দ করুন">
                                            <input type="text" id="liveInputPlateColorText" class="form-control form-control-sm border-0 font-monospace text-uppercase fw-bold" value="{{ $cPlateBg }}" placeholder="#ecd8b4" style="font-size: 12px;">
                                        </div>
                                    </div>
                                </div>

                                {{-- Background Overlay & Blur Box --}}
                                <div class="range-slider-box p-3 bg-light rounded-3 border">
                                    <div class="fw-bold small text-dark mb-2">
                                        <i class="fa-solid fa-layer-group text-primary me-1"></i> ব্যাকগ্রাউন্ড ফিল্টার ও ওভারলে
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">ওভারলে অস্বচ্ছতা</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="bgOverlayOpacityBadge" style="font-size: 12px;">{{ $cBgOverlayOpacity }}%</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="bgOverlayOpacitySlider" name="bg_overlay_opacity" min="0" max="90" step="5" value="{{ $cBgOverlayOpacity }}">
                                        </div>
                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">ব্যাকগ্রাউন্ড ব্লার</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="bgBlurBadge" style="font-size: 12px;">{{ $cBgBlur }} px</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="bgBlurSlider" name="bg_blur" min="0" max="15" step="1" value="{{ $cBgBlur }}">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- 2. PHOTO & FRAME TAB (ফটো ও ফ্রেম) --}}
                            <div class="tab-pane fade" id="tab-photo-pane" role="tabpanel">
                                {{-- Photo Visibility & Live Demo Switches --}}
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <div class="d-flex align-items-center justify-content-between p-2.5 bg-white rounded-3 border h-100 shadow-xs">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                                    <i class="fa-solid fa-circle-user"></i>
                                                </div>
                                                <div>
                                                    <div class="small fw-bold text-dark">লেখক ছবি ফ্রেম</div>
                                                    <small class="text-muted" style="font-size: 12px;">কার্ডে ছবি প্রদর্শন সক্রিয়</small>
                                                </div>
                                            </div>
                                            <div class="form-check form-switch m-0">
                                                <input class="form-check-input live-toggle-input" type="checkbox" name="show_photo" id="toggleShowPhoto" value="1" {{ $cShowPhoto ? 'checked' : '' }} data-target="livePhotoWrapper" style="width: 2.3em; height: 1.2em;">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="d-flex align-items-center justify-content-between p-2.5 bg-white rounded-3 border h-100 shadow-xs">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="bg-info-subtle text-info rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                                    <i class="fa-solid fa-camera-retro"></i>
                                                </div>
                                                <div>
                                                    <div class="small fw-bold text-dark">নমুনা পোর্ট্রেট প্রিভিউ</div>
                                                    <small class="text-muted" style="font-size: 12px;">ডেমো মুখমণ্ডলের ছবি দেখুন</small>
                                                </div>
                                            </div>
                                            <div class="form-check form-switch m-0">
                                                <input class="form-check-input" type="checkbox" id="toggleSamplePhotoPreview" style="width: 2.3em; height: 1.2em;">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Photo Size Slider Box --}}
                                <div class="range-slider-box mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-1.5">
                                        <label class="form-label fw-bold text-dark small mb-0">
                                            <i class="fa-solid fa-arrows-up-down-left-right text-info me-1"></i> ছবির আকার
                                        </label>
                                        <span class="slider-val-badge" id="photoSizeBadge">{{ $cPhotoSize }} px</span>
                                    </div>
                                    <input type="range" class="custom-range-slider mb-2.5" id="photoSizeSlider" name="photo_size" min="40" max="140" step="2" value="{{ $cPhotoSize }}">
                                    
                                    <div class="row g-2 mb-1">
                                        @php
                                            $photoSizes = [
                                                60  => 'ছোট (60px)',
                                                82  => 'মাঝারি (82px)',
                                                100 => 'বড় (100px)',
                                                120 => 'হিরো (120px)',
                                            ];
                                        @endphp
                                        @foreach($photoSizes as $pPx => $pLabel)
                                            <div class="col-6 col-md-3">
                                                <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-photo" data-size="{{ $pPx }}" style="font-size: 12px;">
                                                    {{ $pLabel }}
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                {{-- Photo Arrow / Nudge Position Controls (ডান-বাম-উপর-নিচ পজিশন ও জুম) --}}
                                <div class="p-2.5 bg-white rounded-3 border mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <label class="form-label small fw-bold text-dark mb-0" style="font-size: 12px;">
                                            <i class="fa-solid fa-arrows-up-down-left-right text-primary me-1"></i> পজিশন ও জুম অ্যাডজাস্ট
                                        </label>
                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-pill" id="btnResetPhotoPos" style="font-size: 12px;">
                                            <i class="fa-solid fa-rotate-left me-1"></i> রিসেট সেন্টার
                                        </button>
                                    </div>

                                    <div class="row g-2 align-items-center">
                                        {{-- D-Pad Navigation Buttons --}}
                                        <div class="col-12 col-md-5 d-flex justify-content-center">
                                            <div class="d-flex flex-column align-items-center gap-1 p-1 bg-light rounded-3 border shadow-sm">
                                                <button type="button" class="btn btn-sm btn-light border shadow-xs px-2.5 py-1 text-primary fw-bold" id="btnNudgePhotoUp" title="উপরে তুলুন">
                                                    <i class="fa-solid fa-arrow-up"></i>
                                                </button>
                                                <div class="d-flex align-items-center gap-1">
                                                    <button type="button" class="btn btn-sm btn-light border shadow-xs px-2.5 py-1 text-primary fw-bold" id="btnNudgePhotoLeft" title="বামে সরান">
                                                        <i class="fa-solid fa-arrow-left"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-primary px-2 py-1 text-white fw-bold shadow-xs" id="btnNudgePhotoCenter" title="সেন্টার করুন">
                                                        <i class="fa-solid fa-bullseye"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-light border shadow-xs px-2.5 py-1 text-primary fw-bold" id="btnNudgePhotoRight" title="ডানে সরান">
                                                        <i class="fa-solid fa-arrow-right"></i>
                                                    </button>
                                                </div>
                                                <button type="button" class="btn btn-sm btn-light border shadow-xs px-2.5 py-1 text-primary fw-bold" id="btnNudgePhotoDown" title="নিচে নামান">
                                                    <i class="fa-solid fa-arrow-down"></i>
                                                </button>
                                            </div>
                                        </div>

                                        {{-- Fine Sliders for Photo Offset X, Y & Scale --}}
                                        <div class="col-12 col-md-7">
                                            <div class="mb-2">
                                                <div class="d-flex align-items-center justify-content-between mb-1">
                                                    <span class="small fw-bold text-muted" style="font-size: 12px;">ডানে ↔ বামে</span>
                                                    <span class="badge bg-secondary-subtle text-secondary" id="photoOffsetXBadge" style="font-size: 12px;">{{ $cPhotoOffsetX }} px</span>
                                                </div>
                                                <input type="range" class="custom-range-slider" id="photoOffsetXSlider" name="photo_offset_x" min="-220" max="220" step="1" value="{{ $cPhotoOffsetX }}">
                                            </div>
                                            <div class="mb-2">
                                                <div class="d-flex align-items-center justify-content-between mb-1">
                                                    <span class="small fw-bold text-muted" style="font-size: 12px;">উপরে ↕ নিচে</span>
                                                    <span class="badge bg-secondary-subtle text-secondary" id="photoOffsetYBadge" style="font-size: 12px;">{{ $cPhotoOffsetY }} px</span>
                                                </div>
                                                <input type="range" class="custom-range-slider" id="photoOffsetYSlider" name="photo_offset_y" min="-260" max="260" step="1" value="{{ $cPhotoOffsetY }}">
                                            </div>
                                            <div>
                                                <div class="d-flex align-items-center justify-content-between mb-1">
                                                    <span class="small fw-bold text-muted" style="font-size: 12px;">ছবির জুম</span>
                                                    <span class="badge bg-primary-subtle text-primary" id="photoScaleBadge" style="font-size: 12px;">{{ $cPhotoScale }}%</span>
                                                </div>
                                                <input type="range" class="custom-range-slider" id="photoScaleSlider" name="photo_scale" min="60" max="160" step="2" value="{{ $cPhotoScale }}">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Photo Shape, Shadow, Border Width & Color --}}
                                <div class="p-2.5 bg-white rounded-3 border mb-3">
                                    <div class="row g-2.5 mb-2.5">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-dark mb-1">
                                                <i class="fa-solid fa-shapes text-primary me-1"></i> ফ্রেমের আকার
                                            </label>
                                            <select class="form-select form-select-sm" name="photo_border_radius" id="photoBorderRadiusSelect">
                                                <option value="50%" {{ $cPhotoBorderRadius == '50%' ? 'selected' : '' }}>বৃত্তাকার (Circular 50%)</option>
                                                <option value="20px" {{ $cPhotoBorderRadius == '20px' ? 'selected' : '' }}>গোলাকার চারকোনা</option>
                                                <option value="10px" {{ $cPhotoBorderRadius == '10px' ? 'selected' : '' }}>মৃদু কোণ</option>
                                                <option value="0px" {{ $cPhotoBorderRadius == '0px' ? 'selected' : '' }}>চারকোনা</option>
                                            </select>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-dark mb-1">
                                                <i class="fa-solid fa-wand-magic-sparkles text-warning me-1"></i> শ্যাডো ও এলিভেশন
                                            </label>
                                            <select class="form-select form-select-sm" name="photo_shadow" id="photoShadowSelect">
                                                <option value="soft" {{ $cPhotoShadow == 'soft' ? 'selected' : '' }}>নরম ছায়া</option>
                                                <option value="deep" {{ $cPhotoShadow == 'deep' ? 'selected' : '' }}>গভীর ছায়া</option>
                                                <option value="glow" {{ $cPhotoShadow == 'glow' ? 'selected' : '' }}>গোল্ডেন গ্লো</option>
                                                <option value="none" {{ $cPhotoShadow == 'none' ? 'selected' : '' }}>ছায়াহীন</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="row g-2.5">
                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">বর্ডার পুরুত্ব</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="photoBorderWidthBadge" style="font-size: 12px;">{{ $cPhotoBorderWidth }} px</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="photoBorderWidthSlider" name="photo_border_width" min="0" max="8" step="0.5" value="{{ $cPhotoBorderWidth }}">
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold text-dark mb-1">বর্ডার কালার</label>
                                            <div class="d-flex align-items-center gap-2">
                                                <input type="color" name="photo_border_color" id="liveInputPhotoBorderColor" class="form-control form-control-color" value="{{ $cPhotoBorderColor }}" style="width: 44px; height: 32px;">
                                                <input type="text" id="liveInputPhotoBorderColorText" class="form-control form-control-sm font-monospace" value="{{ $cPhotoBorderColor }}" placeholder="#ffffff">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Sample Portrait Preview Toggle --}}
                                <div class="p-3 bg-white rounded-3 border mb-3 d-flex align-items-center justify-content-between">
                                    <div>
                                        <label class="form-label small fw-bold text-dark mb-0">নমুনা পোর্ট্রেট প্রিভিউ</label>
                                        <small class="text-muted d-block" style="font-size: 12px;">বাস্তব মুখের ছবিতে ফ্রেম ও প্লেস পরীক্ষা করুন</small>
                                    </div>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="toggleSamplePortrait" checked style="width: 2.4em; height: 1.25em;">
                                    </div>
                                </div>

                                {{-- Photo Studio Filters (Brightness, Contrast, Grayscale, Sepia) --}}
                                <div class="range-slider-box p-3 bg-light rounded-3 border">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <span class="fw-bold small text-dark"><i class="fa-solid fa-sliders text-info me-1"></i> ফটো ফিল্টার ও কালার এডজাস্টমেন্ট</span>
                                        <span class="text-muted small" style="font-size: 12px;">১-ক্লিকে টোন</span>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-filter" data-brightness="100" data-contrast="100" data-grayscale="0" data-sepia="0" style="font-size: 12px;">
                                                স্বাভাবিক
                                            </button>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-filter" data-brightness="95" data-contrast="105" data-grayscale="0" data-sepia="75" style="font-size: 12px;">
                                                ভিন্টেজ সেপিয়া
                                            </button>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-filter" data-brightness="105" data-contrast="125" data-grayscale="100" data-sepia="0" style="font-size: 12px;">
                                                সাদাকালো
                                            </button>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-filter" data-brightness="112" data-contrast="110" data-grayscale="0" data-sepia="0" style="font-size: 12px;">
                                                উজ্জ্বল
                                            </button>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">উজ্জ্বলতা</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="photoBrightnessBadge" style="font-size: 12px;">{{ $cPhotoBrightness }}%</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="photoBrightnessSlider" name="photo_brightness" min="60" max="140" step="2" value="{{ $cPhotoBrightness }}">
                                        </div>

                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">কনট্রাস্ট</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="photoContrastBadge" style="font-size: 12px;">{{ $cPhotoContrast }}%</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="photoContrastSlider" name="photo_contrast" min="60" max="140" step="2" value="{{ $cPhotoContrast }}">
                                        </div>

                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">গ্রেস্কেল / সাদাকালো</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="photoGrayscaleBadge" style="font-size: 12px;">{{ $cPhotoGrayscale }}%</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="photoGrayscaleSlider" name="photo_grayscale" min="0" max="100" step="5" value="{{ $cPhotoGrayscale }}">
                                        </div>

                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">সেপিয়া ভিন্টেজ</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="photoSepiaBadge" style="font-size: 12px;">{{ $cPhotoSepia }}%</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="photoSepiaSlider" name="photo_sepia" min="0" max="100" step="5" value="{{ $cPhotoSepia }}">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Preserved hidden inputs for removed features --}}
                            <input type="hidden" name="show_logo" id="toggleShowLogo" value="0">
                            <input type="hidden" name="show_badge" id="toggleShowBadge" value="0">
                            <input type="hidden" name="show_name_plate" id="toggleShowNamePlate" value="0">
                            <input type="hidden" name="show_plate_bg" id="toggleShowPlateBg" value="0">
                            <input type="hidden" name="show_artwork" id="toggleShowArtwork" value="0">
                            <input type="hidden" name="plate_padding" value="0">
                            <input type="hidden" name="plate_bg_color" value="#ffffff">
                            <input type="hidden" name="plate_bg_opacity" value="0">
                            <input type="hidden" name="plate_border_width" value="0">
                            <input type="hidden" name="plate_border_color" value="transparent">
                            <input type="hidden" name="plate_border_radius" value="0">

                            {{-- 3. TYPOGRAPHY & CONTENT TAB (টাইপোগ্রাফি ও তথ্য) --}}
                            <div class="tab-pane fade" id="tab-text-pane" role="tabpanel">

                                {{-- 0. Event logo --}}
                                <div class="p-3 bg-white rounded-3 border mb-3" id="eventLogoPanel">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <div>
                                            <div class="fw-bold small text-dark"><i class="fa-solid fa-certificate text-primary me-1"></i> ইভেন্ট লোগো</div>
                                            <small class="text-muted" style="font-size: 12px;">কার্ডের উপরে মাঝখানে দেখায়। নিজস্ব লোগো না দিলে ফর্মের হেডার লোগো ব্যবহার হয়।</small>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input type="hidden" name="show_event_logo" value="0">
                                            <input class="form-check-input" type="checkbox" name="show_event_logo" id="toggleShowEventLogo" value="1" {{ $cEventLogoOn || (!$cEventLogoUrl && !empty($cCardDesign['show_event_logo'])) ? 'checked' : '' }} style="width: 2.4em; height: 1.25em;" aria-label="কার্ডে ইভেন্ট লোগো দেখান">
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="border rounded-3 d-grid flex-shrink-0" style="width: 64px; height: 64px; place-items: center; background: #f8fafc;">
                                            <img id="eventLogoThumb" @if($cEventLogoUrl) src="{{ $cEventLogoUrl }}" @endif alt="অনুষ্ঠানের লোগো" style="max-width: 56px; max-height: 56px; object-fit: contain; {{ $cEventLogoUrl ? '' : 'display: none;' }}">
                                            <i class="fa-regular fa-image text-muted" id="eventLogoEmpty" style="{{ $cEventLogoUrl ? 'display: none;' : '' }}"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <input type="file" name="card_event_logo_image" id="eventLogoFile" class="form-control form-control-sm mb-1" accept="image/png,image/jpeg,image/webp,image/svg+xml">
                                            @if($cEventLogoOwn)
                                                <label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="remove_event_logo_image" value="1"> কার্ডের নিজস্ব লোগো মুছুন</label>
                                            @elseif($cEventLogoUrl)
                                                <small class="text-muted" style="font-size: 12px;">এখন ফর্মের হেডার লোগো দেখানো হচ্ছে</small>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <label class="form-label small fw-bold text-dark mb-0" for="eventLogoSizeSlider">লোগোর উচ্চতা</label>
                                            <span class="slider-val-badge py-0.5 px-2" id="eventLogoSizeBadge" style="font-size: 12px;">{{ $cEventLogoSize }}px</span>
                                        </div>
                                        <input type="range" class="custom-range-slider" id="eventLogoSizeSlider" name="event_logo_size" min="28" max="120" step="2" value="{{ $cEventLogoSize }}">
                                    </div>
                                </div>

                                {{-- 1. Card Main Header / Title Section --}}
                                <div class="p-3 bg-white rounded-3 border mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <div>
                                            <div class="fw-bold small text-dark">
                                                <i class="fa-solid fa-heading text-primary me-1"></i> কার্ডের মূল শিরোনাম
                                            </div>
                                            <small class="text-muted" style="font-size: 12px;">কাস্টম ব্যাকগ্রাউন্ড ইমেজে লেখা আঁকা থাকলে এটি বন্ধ রাখুন</small>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input live-toggle-input" type="checkbox" name="show_header" id="toggleShowHeader" value="1" {{ $cShowHeader ? 'checked' : '' }} data-target="liveHeadingsWrap" style="width: 2.4em; height: 1.25em;">
                                        </div>
                                    </div>
                                    <div id="headerInputsWrapper" style="{{ $cShowHeader ? '' : 'display: none;' }}">
                                        <div class="mb-2">
                                            <label class="form-label small fw-bold text-dark mb-1">প্রতিষ্ঠাবার্ষিকী</label>
                                            <div class="d-flex align-items-center gap-1.5">
                                                <input type="text" name="anniversary_text" id="liveInputAnniversary" class="form-control form-control-sm" value="{{ $cAnniv }}" placeholder="প্রতিষ্ঠাবার্ষিকী বার্তা">
                                                <input type="color" name="anniv_color" id="liveInputAnnivColor" class="form-control form-control-color flex-shrink-0" value="{{ $cAnnivColor }}" style="width: 38px; height: 32px;" title="লেখার রঙ">
                                            </div>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label small fw-bold text-dark mb-1">মূল শিরোনাম</label>
                                            <div class="d-flex align-items-center gap-1.5">
                                                <input type="text" name="title_text" id="liveInputTitle" class="form-control form-control-sm" value="{{ $cTitle }}" placeholder="উৎসবের নাম">
                                                <input type="color" name="title_color" id="liveInputTitleColor" class="form-control form-control-color flex-shrink-0" value="{{ $cTitleColor }}" style="width: 38px; height: 32px;" title="লেখার রঙ">
                                            </div>
                                        </div>
                                        <div class="mb-1">
                                            <label class="form-label small fw-bold text-dark mb-1">উপ-শিরোনাম</label>
                                            <div class="d-flex align-items-center gap-1.5">
                                                <input type="text" name="subtitle_text" id="liveInputSubtitle" class="form-control form-control-sm" value="{{ $cSub }}" placeholder="উপ-শিরোনাম">
                                                <input type="color" name="subtitle_color" id="liveInputSubColor" class="form-control form-control-color flex-shrink-0" value="{{ $cSubtitleColor }}" style="width: 38px; height: 32px;" title="লেখার রঙ">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- 2. Participant Info (Name, Designation & Location) --}}
                                <div class="p-3 bg-white rounded-3 border mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom">
                                        <div class="fw-bold small text-dark">
                                            <i class="fa-solid fa-address-card text-success me-1"></i> অংশগ্রহণকারীর নাম, পদবি ও জেলা
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="d-flex align-items-center gap-1">
                                                <label class="form-label small text-muted mb-0 me-1" style="font-size: 12px;">ফন্ট:</label>
                                                <select class="form-select form-select-sm py-0.5 px-2" name="font_family" id="fontFamilySelect" style="width: auto; font-size: 12px;">
                                                    <option value="Hind Siliguri" {{ $cFontFamily == 'Hind Siliguri' ? 'selected' : '' }}>হিন্দ শিলিগুড়ি</option>
                                                    <option value="Noto Serif Bengali" {{ $cFontFamily == 'Noto Serif Bengali' ? 'selected' : '' }}>নোটো সেরিফ বাংলা</option>
                                                    <option value="Tiro Bangla" {{ $cFontFamily == 'Tiro Bangla' ? 'selected' : '' }}>তিরো বাংলা</option>
                                                    <option value="SolaimanLipi" {{ $cFontFamily == 'SolaimanLipi' ? 'selected' : '' }}>সোলায়মান লিপি</option>
                                                    <option value="Kalpurush" {{ $cFontFamily == 'Kalpurush' ? 'selected' : '' }}>কালপুরুষ</option>
                                                </select>
                                            </div>
                                            <div class="d-flex align-items-center gap-1">
                                                <label class="form-label small text-muted mb-0 me-1" style="font-size: 12px;">শেড:</label>
                                                <select class="form-select form-select-sm py-0.5 px-2" name="text_shadow" id="textShadowSelect" style="width: auto; font-size: 12px;">
                                                    <option value="white" {{ $cTextShadow == 'white' ? 'selected' : '' }}>সাদা শেড (সফট হোয়াইট গ্লো)</option>
                                                    <option value="none" {{ $cTextShadow == 'none' ? 'selected' : '' }}>শেডহীন (সম্পূর্ণ ক্লিন টাইপ)</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Name Size & Color --}}
                                    <div class="range-slider-box mb-2.5">
                                        <div class="d-flex align-items-center justify-content-between mb-1.5">
                                            <label class="form-label fw-bold text-dark small mb-0">নামের সাইজ ও রঙ</label>
                                            <div class="d-flex align-items-center gap-1.5">
                                                <input type="color" name="name_color" id="liveInputNameColor" class="form-control form-control-color p-0 border-0" value="{{ $cNameColor }}" style="width: 24px; height: 24px;" title="নামের রঙ">
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1" id="btnNameSizeDec" style="font-size: 12px;"><i class="fa-solid fa-minus"></i></button>
                                                <span class="slider-val-badge" id="nameSizeBadge">{{ $cNameSize }} px</span>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1" id="btnNameSizeInc" style="font-size: 12px;"><i class="fa-solid fa-plus"></i></button>
                                            </div>
                                        </div>
                                        <input type="range" class="custom-range-slider mb-1.5" id="nameSizeSlider" name="name_font_size" min="11" max="32" step="1" value="{{ $cNameSize }}">
                                        <div class="row g-1.5">
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-name" data-size="13" style="font-size: 12px;">১৩ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-name" data-size="16" style="font-size: 12px;">১৬ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-name" data-size="20" style="font-size: 12px;">২০ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-name" data-size="24" style="font-size: 12px;">২৪ px</button></div>
                                        </div>
                                    </div>

                                    {{-- Designation Size & Color --}}
                                    <div class="range-slider-box mb-2.5">
                                        <div class="d-flex align-items-center justify-content-between mb-1.5">
                                            <label class="form-label fw-bold text-dark small mb-0">পদবির সাইজ ও রঙ</label>
                                            <div class="d-flex align-items-center gap-1.5">
                                                <input type="color" name="designation_color" id="liveInputDesigColor" class="form-control form-control-color p-0 border-0" value="{{ $cDesigColor }}" style="width: 24px; height: 24px;" title="পদবির রঙ">
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1" id="btnDesigSizeDec" style="font-size: 12px;"><i class="fa-solid fa-minus"></i></button>
                                                <span class="slider-val-badge bg-primary text-white" id="designationSizeBadge">{{ $cDesigSize }} px</span>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1" id="btnDesigSizeInc" style="font-size: 12px;"><i class="fa-solid fa-plus"></i></button>
                                            </div>
                                        </div>
                                        <input type="range" class="custom-range-slider mb-1.5" id="designationSizeSlider" name="designation_font_size" min="7" max="22" step="0.5" value="{{ $cDesigSize }}">
                                        <div class="row g-1.5">
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-desig" data-size="8" style="font-size: 12px;">৮ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-desig" data-size="10" style="font-size: 12px;">১০ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-desig" data-size="12" style="font-size: 12px;">১২ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-desig" data-size="14" style="font-size: 12px;">১৪ px</button></div>
                                        </div>
                                    </div>

                                    {{-- Location Size & Color --}}
                                    <div class="range-slider-box mb-2.5">
                                        <div class="d-flex align-items-center justify-content-between mb-1.5">
                                            <label class="form-label fw-bold text-dark small mb-0">জেলার সাইজ ও রঙ</label>
                                            <div class="d-flex align-items-center gap-1.5">
                                                <input type="color" name="location_color" id="liveInputLocColor" class="form-control form-control-color p-0 border-0" value="{{ $cLocColor }}" style="width: 24px; height: 24px;" title="জেলার রঙ">
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1" id="btnLocSizeDec" style="font-size: 12px;"><i class="fa-solid fa-minus"></i></button>
                                                <span class="slider-val-badge bg-danger text-white" id="locationSizeBadge">{{ $cLocSize }} px</span>
                                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1" id="btnLocSizeInc" style="font-size: 12px;"><i class="fa-solid fa-plus"></i></button>
                                            </div>
                                        </div>
                                        <input type="range" class="custom-range-slider mb-1.5" id="locationSizeSlider" name="location_font_size" min="6" max="20" step="0.5" value="{{ $cLocSize }}">
                                        <div class="row g-1.5">
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-loc" data-size="7" style="font-size: 12px;">৭ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-loc" data-size="9" style="font-size: 12px;">৯ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-loc" data-size="11" style="font-size: 12px;">১১ px</button></div>
                                            <div class="col-3"><button type="button" class="btn btn-outline-secondary btn-sm w-100 py-0.5 rounded-2 btn-preset-loc" data-size="13" style="font-size: 12px;">১৩ px</button></div>
                                        </div>
                                    </div>

                                    {{-- Name & Text Position Offset Controls --}}
                                    <div class="p-2.5 bg-light rounded-3 border mt-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <div>
                                                <label class="form-label small fw-bold text-dark mb-0" style="font-size: 12px;">
                                                    <i class="fa-solid fa-arrows-up-down-left-right text-primary me-1"></i> নাম ও তথ্যের অবস্থান
                                                </label>
                                                <small class="text-muted d-block" style="font-size: 12px;">কার্ডের লেখার ওপর সরাসরি মাউস দিয়ে টেনেও যেকোনো স্থানে বসানো যাবে</small>
                                            </div>
                                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-pill" id="btnResetNamePos" style="font-size: 12px;">
                                                <i class="fa-solid fa-rotate-left me-1"></i> রিসেট
                                            </button>
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <div class="d-flex align-items-center justify-content-between mb-1">
                                                    <span class="small fw-bold text-muted" style="font-size: 12px;">ডানে ↔ বামে</span>
                                                    <span class="badge bg-secondary-subtle text-secondary" id="nameOffsetXBadge" style="font-size: 12px;">{{ $cNameOffsetX }} px</span>
                                                </div>
                                                <input type="range" class="custom-range-slider" id="nameOffsetXSlider" name="name_offset_x" min="-200" max="200" step="1" value="{{ $cNameOffsetX }}">
                                            </div>
                                            <div class="col-6">
                                                <div class="d-flex align-items-center justify-content-between mb-1">
                                                    <span class="small fw-bold text-muted" style="font-size: 12px;">উপরে ↕ নিচে</span>
                                                    <span class="badge bg-secondary-subtle text-secondary" id="nameOffsetYBadge" style="font-size: 12px;">{{ $cNameOffsetY }} px</span>
                                                </div>
                                                <input type="range" class="custom-range-slider" id="nameOffsetYSlider" name="name_offset_y" min="-250" max="250" step="1" value="{{ $cNameOffsetY }}">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- 3. Spacing & Gaps --}}
                                <div class="p-3 bg-white rounded-3 border mb-3">
                                    <div class="fw-bold small text-dark mb-2 pb-1.5 border-bottom">
                                        <i class="fa-solid fa-arrows-up-down text-info me-1"></i> দূরত্ব ও স্পেসিং
                                    </div>
                                    
                                    {{-- Photo to Name Gap --}}
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <label class="form-label small fw-bold text-dark mb-0">ছবি ও নামের ব্যবধান</label>
                                            <span class="slider-val-badge bg-primary text-white py-0.5 px-2" id="photoNameGapBadge">{{ $cPhotoNameGap }} px</span>
                                        </div>
                                        <input type="range" class="custom-range-slider mb-1" id="photoNameGapSlider" name="photo_name_gap" min="0" max="50" step="1" value="{{ $cPhotoNameGap }}">
                                        <div class="d-flex justify-content-between text-muted" style="font-size: 12px;">
                                            <span>০ px (কাছে)</span>
                                            <span>১০ px (স্বাভাবিক)</span>
                                            <span>২৫ px (ফাঁক)</span>
                                            <span>৫০ px (সর্বোচ্চ)</span>
                                        </div>
                                    </div>

                                    {{-- Line Height & Name Spacing --}}
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label fw-bold text-dark small mb-0">লাইন স্পেস</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="nameLineHeightBadge" style="font-size: 12px;">{{ $cNameLineHeight }}</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="nameLineHeightSlider" name="name_line_height" min="0.9" max="2.2" step="0.05" value="{{ $cNameLineHeight }}">
                                        </div>

                                        <div class="col-md-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label fw-bold text-dark small mb-0">নিচ স্পেস</label>
                                                <span class="slider-val-badge py-0.5 px-2" id="nameSpacingBadge" style="font-size: 12px;">{{ $cNameSpacing }} px</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="nameSpacingSlider" name="name_spacing" min="0" max="16" step="1" value="{{ $cNameSpacing }}">
                                        </div>
                                    </div>
                                </div>

                                {{-- 4. Invitation Quote --}}
                                <div class="p-3 bg-white rounded-3 border mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <div>
                                            <div class="fw-bold small text-dark">
                                                <i class="fa-solid fa-quote-left text-warning me-1"></i> আমন্ত্রণ বার্তা / উক্তি
                                            </div>
                                            <small class="text-muted" style="font-size: 12px;">সাহিত্য উৎসবের শুভেচ্ছা বার্তা</small>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input live-toggle-input" type="checkbox" name="show_quote" id="toggleShowQuote" value="1" {{ $cShowQuote ? 'checked' : '' }} data-target="liveMessageSection" style="width: 2.4em; height: 1.25em;">
                                        </div>
                                    </div>
                                    <div id="quoteInputsWrapper" style="{{ $cShowQuote ? '' : 'display: none;' }}">
                                        <div class="mb-3">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0">উক্তির লেখা</label>
                                                <div class="d-flex align-items-center gap-1">
                                                    <label class="form-label small text-muted mb-0" style="font-size: 12px;">রঙ:</label>
                                                    <input type="color" name="quote_color" id="liveInputQuoteColor" class="form-control form-control-color p-0 border-0" value="{{ $cQuoteColor }}" style="width: 22px; height: 22px;" title="উক্তির রঙ">
                                                </div>
                                            </div>
                                            <textarea name="quote_text" id="liveInputQuote" rows="3" class="form-control form-control-sm" placeholder="শুভেচ্ছা বার্তা">{!! $cQuote !!}</textarea>
                                        </div>

                                        {{-- Quote Font Size Slider --}}
                                        <div class="mb-3">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <label class="form-label small fw-bold text-dark mb-0" style="font-size: 12px;">
                                                    <i class="fa-solid fa-text-height text-primary me-1"></i> উক্তির লেখার সাইজ
                                                </label>
                                                <span class="badge bg-secondary-subtle text-secondary" id="quoteSizeBadge" style="font-size: 12px;">{{ $cQuoteSize }} px</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="quoteSizeSlider" name="quote_font_size" min="8" max="24" step="1" value="{{ $cQuoteSize }}">
                                            <div class="d-flex justify-content-between text-muted mt-1" style="font-size: 9.5px;">
                                                <span class="cursor-pointer" onclick="document.getElementById('quoteSizeSlider').value=9;document.getElementById('quoteSizeSlider').dispatchEvent(new Event('input'));">৯ px (ছোট)</span>
                                                <span class="cursor-pointer" onclick="document.getElementById('quoteSizeSlider').value=11;document.getElementById('quoteSizeSlider').dispatchEvent(new Event('input'));">১১ px (স্বাভাবিক)</span>
                                                <span class="cursor-pointer" onclick="document.getElementById('quoteSizeSlider').value=14;document.getElementById('quoteSizeSlider').dispatchEvent(new Event('input'));">১৪ px (মাঝারি)</span>
                                                <span class="cursor-pointer" onclick="document.getElementById('quoteSizeSlider').value=18;document.getElementById('quoteSizeSlider').dispatchEvent(new Event('input'));">১৮ px (বড়)</span>
                                            </div>
                                        </div>

                                        {{-- Quote Position Offset (আপ-ডাউন ও ডানে-বামে অবস্থান) --}}
                                        <div class="p-2.5 bg-light rounded-2 border">
                                            <div class="d-flex align-items-center justify-content-between mb-1.5 pb-1 border-bottom">
                                                <div>
                                                    <label class="form-label small fw-bold text-dark mb-0" style="font-size: 12px;">
                                                        <i class="fa-solid fa-arrows-up-down-left-right text-success me-1"></i> উক্তির অবস্থান
                                                    </label>
                                                    <small class="text-muted d-block" style="font-size: 12px;">সরাসরি কার্ডের লেখায় ধরে টেনেও যেকোনো স্থানে বসানো যাবে</small>
                                                </div>
                                                <div class="d-flex align-items-center gap-1">
                                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1.5 rounded" id="btnQuoteNudgeUp" title="৫ px উপরে তুলুন" style="font-size: 12px;">
                                                        <i class="fa-solid fa-arrow-up"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1.5 rounded" id="btnQuoteNudgeDown" title="৫ px নিচে নামান" style="font-size: 12px;">
                                                        <i class="fa-solid fa-arrow-down"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-pill" id="btnResetQuotePos" style="font-size: 12px;">
                                                        <i class="fa-solid fa-rotate-left me-1"></i> রিসেট
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                                        <span class="small fw-bold text-muted" style="font-size: 12px;">উপরে ↕ নিচে</span>
                                                        <span class="badge bg-secondary-subtle text-secondary" id="quoteOffsetYBadge" style="font-size: 12px;">{{ $cQuoteOffsetY }} px</span>
                                                    </div>
                                                    <input type="range" class="custom-range-slider" id="quoteOffsetYSlider" name="quote_offset_y" min="-250" max="250" step="1" value="{{ $cQuoteOffsetY }}">
                                                </div>
                                                <div class="col-6">
                                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                                        <span class="small fw-bold text-muted" style="font-size: 12px;">ডানে ↔ বামে</span>
                                                        <span class="badge bg-secondary-subtle text-secondary" id="quoteOffsetXBadge" style="font-size: 12px;">{{ $cQuoteOffsetX }} px</span>
                                                    </div>
                                                    <input type="range" class="custom-range-slider" id="quoteOffsetXSlider" name="quote_offset_x" min="-200" max="200" step="1" value="{{ $cQuoteOffsetX }}">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- 4. VERIFICATION QR CODE TAB (ভেরিফাই QR) --}}
                            <div class="tab-pane fade" id="tab-qr-pane" role="tabpanel">
                                {{-- Info banner --}}
                                <div class="p-3 bg-success-subtle text-success-emphasis border border-success-subtle rounded-3 mb-3 d-flex align-items-start gap-2.5">
                                    <i class="fa-solid fa-circle-check text-success fs-5 mt-0.5"></i>
                                    <div class="small" style="line-height: 1.55;">
                                        <strong class="d-block mb-1 text-success-emphasis">স্বয়ংক্রিয় উপস্থিতি যাচাই কিউআর কোড ও ডিজিটাল চেক-ইন</strong>
                                        কার্ডের QR কোড স্ক্যান করলে বা কার্ডে ক্লিক করলেই সিস্টেমে অংশগ্রহণকারীর উপস্থিতি সরাসরি নিশ্চিত হবে।
                                    </div>
                                </div>

                                {{-- QR Code Visibility Switch --}}
                                <div class="p-3 bg-white rounded-3 border mb-3 d-flex align-items-center justify-content-between">
                                    <div>
                                        <div class="small fw-bold text-dark">ভেরিফিকেশন কিউআর কোড প্রদর্শন</div>
                                        <small class="text-muted" style="font-size: 12px;">কার্ডের নিচে কিউআর কোড ও লিংক সক্রিয় রাখুন</small>
                                    </div>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input live-toggle-input" type="checkbox" name="show_qr_code" id="toggleShowQrCode" value="1" {{ $cShowQrCode ? 'checked' : '' }} data-target="liveQrSection" style="width: 2.4em; height: 1.25em;">
                                    </div>
                                </div>

                                {{-- QR Code Size Slider --}}
                                <div class="range-slider-box p-3 bg-light rounded-3 border mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-1.5">
                                        <label class="form-label small fw-bold text-dark mb-0">
                                            <i class="fa-solid fa-qrcode text-primary me-1"></i> QR কোডের সাইজ / আকার
                                        </label>
                                        <span class="slider-val-badge" id="qrCodeSizeBadge">{{ $cQrSize }} px</span>
                                    </div>
                                    <input type="range" class="custom-range-slider mb-2" id="qrCodeSizeSlider" name="qr_code_size" min="50" max="130" step="2" value="{{ $cQrSize }}">
                                    
                                    <div class="row g-2">
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-qr" data-size="65" style="font-size: 12px;">
                                                কমপ্যাক্ট (65px)
                                            </button>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-qr" data-size="78" style="font-size: 12px;">
                                                স্ট্যান্ডার্ড (78px)
                                            </button>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-qr" data-size="92" style="font-size: 12px;">
                                                মাঝারি (92px)
                                            </button>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100 py-1 rounded-3 btn-preset-qr" data-size="110" style="font-size: 12px;">
                                                লার্জ (110px)
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                {{-- QR Code Position Offset Controls --}}
                                <div class="range-slider-box p-3 bg-white rounded-3 border mb-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <div>
                                            <label class="form-label small fw-bold text-dark mb-0">
                                                <i class="fa-solid fa-arrows-up-down-left-right text-success me-1"></i> কিউআর কোডের অবস্থান
                                            </label>
                                            <small class="text-muted d-block" style="font-size: 12px;">কার্ডের QR কোড সরাসরি মাউস দিয়ে ড্র্যাগ করে সরানো যাবে</small>
                                        </div>
                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-pill" id="btnResetQrPos" style="font-size: 12px;">
                                            <i class="fa-solid fa-rotate-left me-1"></i> রিসেট
                                        </button>
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <span class="small fw-bold text-muted" style="font-size: 12px;">ডানে ↔ বামে</span>
                                                <span class="badge bg-secondary-subtle text-secondary" id="qrOffsetXBadge" style="font-size: 12px;">{{ $cQrOffsetX }} px</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="qrOffsetXSlider" name="qr_offset_x" min="-80" max="80" step="1" value="{{ $cQrOffsetX }}">
                                        </div>
                                        <div class="col-6">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <span class="small fw-bold text-muted" style="font-size: 12px;">উপরে ↕ নিচে</span>
                                                <span class="badge bg-secondary-subtle text-secondary" id="qrOffsetYBadge" style="font-size: 12px;">{{ $cQrOffsetY }} px</span>
                                            </div>
                                            <input type="range" class="custom-range-slider" id="qrOffsetYSlider" name="qr_offset_y" min="-35" max="60" step="1" value="{{ $cQrOffsetY }}">
                                        </div>
                                    </div>
                                </div>

                                {{-- QR Captions & Text Settings --}}
                                <div class="p-3 bg-white rounded-3 border mb-3">
                                    <div class="fw-bold small text-dark mb-2.5">
                                        <i class="fa-solid fa-pen text-primary me-1"></i> কিউআর কোড ক্যাপশন ও লিংক টেক্সট
                                    </div>
                                    <div class="mb-2.5">
                                        <label class="form-label small fw-bold text-dark mb-1">মূল ক্যাপশন</label>
                                        <input type="text" name="qr_caption_text" id="liveInputQrCaption" class="form-control form-control-sm" value="{{ $cQrCaption }}" placeholder="উপস্থিতি যাচাই ও নিশ্চিতকরণ QR কোড">
                                    </div>
                                    <div class="mb-2.5">
                                        <label class="form-label small fw-bold text-dark mb-1">সহায়ক লেখা</label>
                                        <input type="text" name="qr_subtext" id="liveInputQrSubtext" class="form-control form-control-sm" value="{{ $cQrSub }}" placeholder="ক্লিক বা স্ক্যান করলেই অনুষ্ঠানে উপস্থিতি নিশ্চিত হবে">
                                    </div>
                                </div>

                                {{-- Test & Live Verification Action Preview --}}
                                <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between">
                                    <div>
                                        <div class="fw-bold small text-dark">লাইভ টেস্ট প্রিভিউ</div>
                                        <small class="text-muted" style="font-size: 12px;">ক্লিক করে দেখুন চেক-ইন পেজ কেমন দেখায়</small>
                                    </div>
                                    <a href="{{ $cDemoVerifyUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success rounded-pill fw-bold px-3">
                                        টেস্ট লিংক খুলুন
                                    </a>
                                </div>
                            </div>

                        </div>

                    </div>

                    {{-- RIGHT COLUMN: REAL-TIME LIVE CARD PREVIEW (col-lg-5) --}}
                    <div class="col-lg-5">
                        <div class="card-preview-sticky">
                            <div class="d-flex align-items-center justify-content-between w-100 mb-2 pb-1.5 border-bottom">
                                <div class="d-flex align-items-center gap-1.5">
                                    <span class="pulse-dot"></span>
                                    <span class="fw-bold text-dark small">লাইভ এডিটর ও প্রিভিউ</span>
                                </div>
                                <div class="d-flex align-items-center gap-1.5">
                                    <a href="{{ route('admin.event-campaigns.cards.download-all', $campaign->id) }}?status=approved" target="_blank" rel="noopener" class="btn btn-success btn-sm rounded-pill py-0.5 px-2.5 text-white" title="সকল অনুমোদিত কার্ড সিঙ্গেল স্টাইলে একসাথে জিপ ডাউনলোড করুন" style="font-size: 12px;">
                                        <i class="fa-solid fa-file-zipper me-1"></i> এপ্রুভড কার্ড জিপ
                                    </a>
                                    <button type="button" class="btn btn-outline-dark btn-sm rounded-pill py-0.5 px-2.5" id="btnDownloadCardPng" title="উচ্চ রেজোলিউশনে ডেমো কার্ড ইমেজ ডাউনলোড করুন" style="font-size: 12px;">
                                        <i class="fa-solid fa-download me-1 text-primary"></i> ডেমো PNG
                                    </button>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5" style="font-size: 12px;">
                                        <i class="fa-solid fa-bolt me-1"></i> লাইভ
                                    </span>
                                </div>
                            </div>

                            <div class="admin-live-card-container position-relative">
                                <div class="rsu-invitation-card live-card-target" id="adminLiveCard"
                                     style="@if($cBgImg) background: url('{{ asset('storage/' . $cBgImg) }}') no-repeat center center / cover; @else background: {{ $cBgColor }} linear-gradient(145deg, #c4871e 0%, #db9e2a 45%, #b57a15 100%); @endif font-family: '{{ $cFontFamily }}', 'Hind Siliguri', 'SolaimanLipi', sans-serif;">
                                    
                                    {{-- Background Overlay Tint --}}
                                    <div id="liveBgOverlay" style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: {{ $cBgOverlayColor }}; opacity: {{ $cBgOverlayOpacity > 0 ? ($cBgOverlayOpacity / 100) : 0 }}; @if($cBgBlur > 0) backdrop-filter: blur({{ $cBgBlur }}px); -webkit-backdrop-filter: blur({{ $cBgBlur }}px); @endif pointer-events: none; border-radius: 12px; z-index: 1;"></div>

                                    {{-- 1. TOP HEADER SECTION (Clean Typography, Dynamic Toggle) --}}
                                    <div id="liveEventLogoWrap" style="display: {{ $cEventLogoOn ? 'flex' : 'none' }}; justify-content: center; position: relative; z-index: 3; margin: 2px 0 4px; flex-shrink: 0;">
                                        <img id="liveEventLogoImg" @if($cEventLogoUrl) src="{{ $cEventLogoUrl }}" @endif alt="অনুষ্ঠানের লোগো" style="height: {{ $cEventLogoSize }}px; width: auto; max-width: 70%; object-fit: contain; filter: drop-shadow(0 2px 4px rgba(0,0,0,.35));">
                                    </div>
                                    <div class="card-top-section card-interactive-node" id="liveHeadingsWrap" data-node="header" data-tab="tab-text-pane" style="text-align: center; display: {{ $cShowHeader ? 'flex' : 'none' }}; flex-direction: column; align-items: center; justify-content: center; position: relative; z-index: 2; padding: 6px 8px 4px 8px;">
                                        <div class="festival-anniversary live-editable-text" id="liveAnnivText" contenteditable="true" data-bind="liveInputAnniversary" title="ক্লিক করে সরাসরি এডিট করুন" style="font-size: 12px; font-weight: 700; color: {{ $cAnnivColor }}; margin-bottom: 2px; text-shadow: 0 1px 3px rgba(0,0,0,0.5); letter-spacing: 0.3px;">
                                            {{ $cAnniv }}
                                        </div>
                                        <div class="festival-main-title live-editable-text" id="liveTitleText" contenteditable="true" data-bind="liveInputTitle" title="ক্লিক করে সরাসরি এডিট করুন" style="font-size: 18px; font-weight: 800; color: {{ $cTitleColor }}; line-height: 1.25; text-shadow: 0 2px 4px rgba(0,0,0,0.6);">
                                            {{ $cTitle }}
                                        </div>
                                        <div class="festival-subtitle live-editable-text" id="liveSubText" contenteditable="true" data-bind="liveInputSubtitle" title="ক্লিক করে সরাসরি এডিট করুন" style="font-size: 12px; font-weight: 600; color: {{ $cSubtitleColor }}; margin-top: 1px; text-shadow: 0 1px 3px rgba(0,0,0,0.5);">
                                            {{ $cSub }}
                                        </div>
                                    </div>

                                    {{-- 2. MIDDLE SECTION: PHOTO & CLEAN TYPOGRAPHY (No Box / Shade) --}}
                                    <div class="card-middle-section" id="liveMiddleSection" style="position: relative; z-index: 2; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                        <div class="author-photo-wrapper" id="livePhotoWrapper" style="margin-bottom: {{ $cPhotoNameGap }}px; transform: translate({{ $cPhotoOffsetX }}px, {{ $cPhotoOffsetY }}px) scale({{ $cPhotoScale / 100 }}); transition: transform 0.05s ease-out; {{ $cShowPhoto ? '' : 'display: none !important;' }}; display: flex; align-items: center; justify-content: center;">
                                            <div class="author-photo-frame card-interactive-node" id="livePhotoFrame" data-node="photo" data-tab="tab-photo-pane" 
                                                 style="width: {{ $cPhotoSize }}px; height: {{ $cPhotoSize }}px; border-radius: {{ $cPhotoBorderRadius }}; border: {{ $cPhotoBorderWidth }}px solid {{ $cPhotoBorderColor }}; filter: brightness({{ $cPhotoBrightness }}%) contrast({{ $cPhotoContrast }}%) grayscale({{ $cPhotoGrayscale }}%) sepia({{ $cPhotoSepia }}%); @if($cPhotoShadow === 'glow') box-shadow: 0 0 16px rgba(250, 204, 21, 0.6); @elseif($cPhotoShadow === 'deep') box-shadow: 0 10px 25px rgba(0, 0, 0, 0.45); @elseif($cPhotoShadow === 'none') box-shadow: none; @else box-shadow: 0 6px 16px rgba(0, 0, 0, 0.25); @endif cursor: grab; user-select: none; touch-action: none; background-color: #f8fafc; overflow: hidden; position: relative; display: flex; align-items: center; justify-content: center; box-sizing: border-box;">
                                                <img id="liveCardAuthorPhotoImg" src="{{ $cDemoPhotoUrl ?: "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 160 160'><rect width='160' height='160' fill='%23e2e8f0'/><circle cx='80' cy='62' r='30' fill='%2394a3b8'/><path d='M80 102 C50 102 24 125 20 160 L140 160 C136 125 110 102 80 102 Z' fill='%2364748b'/></svg>" }}" alt="অংশগ্রহণকারীর ছবি" style="width: 100%; height: 100%; object-fit: cover; border-radius: inherit; display: block; pointer-events: none;" crossorigin="anonymous">
                                                <div class="photo-placeholder" id="liveCardAuthorPhotoPlaceholder" style="width: 100%; height: 100%; display: none; align-items: center; justify-content: center; background: rgba(0, 0, 0, 0.18); color: #ffffff; font-size: 32px; border-radius: inherit;">
                                                    <i class="fa-solid fa-user-pen"></i>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="author-text-container card-interactive-node" id="liveNamePlate" data-node="nameplate" data-tab="tab-text-pane" style="text-align: center; width: 100%; padding: 0 10px; transform: translate({{ $cNameOffsetX }}px, {{ $cNameOffsetY }}px); cursor: grab; user-select: none; touch-action: none; transition: transform 0.05s ease-out;">
                                            <div class="author-name live-editable-text" id="liveAuthorName" contenteditable="true" title="ক্লিক করে সরাসরি এডিট করুন" style="font-size: {{ $cNameSize }}px; font-weight: 800; line-height: {{ $cNameLineHeight }}; margin-bottom: {{ $cNameSpacing }}px; color: {{ $cNameColor }}; font-family: '{{ $cFontFamily }}', 'Noto Serif Bengali', serif; text-shadow: {{ $nameShadowStyle }};">{{ $cDemoName }}</div>
                                            <div class="author-designation live-editable-text" id="liveAuthorDesignation" contenteditable="true" title="ক্লিক করে সরাসরি এডিট করুন" style="font-size: {{ $cDesigSize }}px; font-weight: 600; color: {{ $cDesigColor }}; line-height: 1.25; margin-bottom: 2px; text-shadow: {{ $metaShadowStyle }};">{{ $cDemoDesig }}</div>
                                            <div class="author-location live-editable-text" id="liveAuthorLocation" contenteditable="true" title="ক্লিক করে সরাসরি এডিট করুন" style="font-size: {{ $cLocSize }}px; font-weight: 500; color: {{ $cLocColor }}; opacity: 0.95; line-height: 1.2; text-shadow: {{ $metaShadowStyle }};">{{ $cDemoLoc }}</div>
                                        </div>
                                    </div>

                                    {{-- 3. DYNAMIC VERIFICATION QR CODE SECTION (স্বাক্ষর বাদ হয়ে অটোমেটিক ভেরিফাই কিউ আর কোড) --}}
                                    <div class="card-verify-qr-section card-interactive-node" id="liveQrSection" data-node="qr" data-tab="tab-qr-pane" style="position: relative; z-index: 5; border-top: 1px solid rgba(255, 255, 255, 0.35); padding-top: 5px; margin-top: auto; margin-bottom: 2px; display: {{ $cShowQrCode ? 'flex' : 'none !important' }}; align-items: center; justify-content: center; text-align: center; flex-shrink: 0; transform: translate({{ $cQrOffsetX }}px, {{ $cQrOffsetY }}px); cursor: grab; user-select: none; touch-action: none; transition: transform 0.05s ease-out;">
                                        <a href="{{ $cDemoVerifyUrl }}" target="_blank" rel="noopener" class="verify-qr-anchor" title="ক্লিক করলেই লাইভ ভেরিফিকেশন ও উপস্থিতি নিশ্চিত হবে" style="text-decoration: none; display: inline-flex !important; flex-direction: row !important; flex-wrap: nowrap !important; align-items: center !important; gap: 9px !important; background: rgba(15, 23, 42, 0.65) !important; backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); padding: 5px 12px 5px 6px !important; border-radius: 12px !important; border: 1px solid rgba(255, 255, 255, 0.35) !important; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.28) !important; transition: all 0.2s ease; max-width: 96% !important; box-sizing: border-box !important;">
                                            <div class="qr-code-box" id="liveQrCodeBox" style="width: {{ $cQrSize }}px; height: {{ $cQrSize }}px; min-width: {{ $cQrSize }}px; background: #ffffff; padding: 3.5px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25); display: flex; align-items: center; justify-content: center; flex-shrink: 0 !important; box-sizing: border-box;">
                                                <img loading="lazy" src="{{ $cDemoQrApiUrl }}" alt="যাচাইয়ের কিউআর কোড" id="liveQrCodeImg" style="width: 100%; height: 100%; object-fit: contain; display: block;" crossorigin="anonymous">
                                            </div>
                                            <div class="qr-info-box" style="text-align: left; display: flex; flex-direction: column; justify-content: center; flex: 1 1 auto; min-width: 0; overflow: hidden;">
                                                <div class="qr-verify-badge" style="display: inline-flex; align-items: center; gap: 4px; font-size: 7.5px; font-weight: 800; background: #10b981; color: #ffffff; padding: 1.5px 7px; border-radius: 20px; width: fit-content; letter-spacing: 0.3px; margin-bottom: 2px;">
                                                    <i class="fa-solid fa-circle-check" style="font-size: 12px;"></i> LIVE VERIFIED
                                                </div>
                                                <div class="qr-title live-editable-text" id="liveQrTitleText" contenteditable="true" data-bind="liveInputQrCaption" title="ক্লিক করে সরাসরি এডিট করুন" style="color: #ffffff; font-size: 9.5px; font-weight: 800; line-height: 1.25; text-shadow: 0 1px 3px rgba(0, 0, 0, 0.5); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px;">
                                                    {{ $cQrCaption }}
                                                </div>
                                                <div class="qr-subtitle live-editable-text" id="liveQrSubText" contenteditable="true" data-bind="liveInputQrSubtext" title="ক্লিক করে সরাসরি এডিট করুন" style="color: rgba(255, 255, 255, 0.92); font-size: 7.5px; font-weight: 600; line-height: 1.3; margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px;">
                                                    <i class="fa-solid fa-arrow-pointer" style="font-size: 6.5px; color: #facc15; margin-right: 2px;"></i> {{ $cQrSub }}
                                                </div>
                                                <div class="qr-url-text" style="color: #fef08a; font-size: 7.2px; font-family: monospace; font-weight: 700; margin-top: 1.5px; opacity: 0.95; letter-spacing: 0.2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px;">
                                                    {{ url('/v/' . $cDemoRegNo) }}
                                                </div>
                                            </div>
                                        </a>
                                    </div>

                                    {{-- 4. INVITATION MESSAGE SECTION (শুভেচ্ছা বার্তা / স্লোগান) --}}
                                    <div class="card-message-section card-interactive-node" id="liveMessageSection" data-node="quote" data-tab="tab-text-pane" style="{{ $cShowQuote ? '' : 'display: none;' }}; justify-content: center; text-align: center; padding: 3px 10px 2px 10px; transform: translate({{ $cQuoteOffsetX }}px, {{ $cQuoteOffsetY }}px); cursor: grab; user-select: none; touch-action: none; transition: transform 0.05s ease-out;">
                                        <div class="invitation-quote-text live-editable-text" id="liveQuoteText" contenteditable="true" data-bind="liveInputQuote" title="ক্লিক করে সরাসরি এডিট করুন" style="white-space: pre-line; color: {{ $cQuoteColor }}; font-size: {{ $cQuoteSize }}px; line-height: 1.4; text-align: center; width: 100%; text-shadow: {{ $metaShadowStyle }} !important;">{!! nl2br(e($cQuote)) !!}</div>
                                    </div>

                                    {{-- 5. FLOATING CUSTOM OBJECTS / STICKERS / WATERMARK LAYER --}}
                                    <div id="adminCardObjectsLayer" style="position: absolute; inset: 0; pointer-events: none; z-index: 15; overflow: hidden; border-radius: 12px;"></div>

                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer border-top py-2.5 bg-light d-flex align-items-center justify-content-between">
                <button type="button" class="btn btn-light border rounded-pill btn-sm px-3" data-bs-dismiss="modal">
                    বাতিল
                </button>
                <button type="submit" class="btn btn-primary rounded-pill btn-sm px-4 fw-bold shadow-sm" id="btnSaveCardCustomizer">
                    সংরক্ষণ
                </button>
            </div>
        </form>
    </div>
</div>
</div>

<script>
(function () {
    var on = document.getElementById('toggleShowEventLogo'), file = document.getElementById('eventLogoFile'), size = document.getElementById('eventLogoSizeSlider');
    var wrap = document.getElementById('liveEventLogoWrap'), img = document.getElementById('liveEventLogoImg'), thumb = document.getElementById('eventLogoThumb'), empty = document.getElementById('eventLogoEmpty'), badge = document.getElementById('eventLogoSizeBadge');
    if (!on || !wrap) return;
    function paint() { wrap.style.display = on.checked && img.getAttribute('src') ? 'flex' : 'none'; }
    on.addEventListener('change', paint);
    if (size) size.addEventListener('input', function () { img.style.height = size.value + 'px'; if (badge) badge.textContent = size.value + 'px'; });
    if (file) file.addEventListener('change', function () {
        var f = file.files && file.files[0];
        if (!f) return;
        var url = URL.createObjectURL(f);
        img.src = url; thumb.src = url; thumb.style.display = ''; if (empty) empty.style.display = 'none';
        on.checked = true; paint();
    });
})();
</script>

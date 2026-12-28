{{-- The e-book reader's page parts. On /my-ebooks (no $ebook) the script fills in the title and buyer from the copy kept in the browser. --}}
@php
    $ebook ??= null;
    $shell = !$ebook;
    $isSample ??= false;
    $canPrint ??= false;
    $canKeep ??= false;
    $watermarkText ??= '';
    $author = $ebook ? ($ebook->author?->name ?: ($ebook->author_name ?: 'আইডিয়া প্রকাশন')) : '';
@endphp
    <header class="reader-head">
        <div class="reader-head-left">
            <a href="{{ $shell ? '#' : $backUrl }}" class="reader-btn" data-rd-back title="ফিরে যান" aria-label="ফিরে যান"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span class="d-none d-lg-inline">ফিরে যান</span></a>
            <button type="button" class="reader-btn" id="btn-toggle-toc" title="সূচিপত্র (T)" aria-label="সূচিপত্র"><i class="fa-solid fa-list-ul" aria-hidden="true"></i><span class="d-none d-lg-inline">সূচিপত্র</span></button>
            <button type="button" class="reader-btn head-search" data-epub-only id="btn-toggle-search" title="বইয়ে খুঁজুন (S)" aria-label="বইয়ে খুঁজুন"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="d-none d-xl-inline">খুঁজুন</span></button>
        </div>

        <div class="reader-head-center">
            <h1 class="reader-title" data-rd-title>{{ $ebook?->title }}</h1>
            <small class="reader-author" data-rd-author>{{ $author }}</small>
        </div>

        <div class="reader-head-right">
            <div class="d-none d-lg-inline-flex align-items-center gap-1">
                <button type="button" class="reader-btn" id="btn-font-dec" title="লেখা ছোট (-)" aria-label="লেখা ছোট করুন">অ-</button>
                <span id="font-scale-display" class="reader-scale" aria-live="polite">১০০%</span>
                <button type="button" class="reader-btn" id="btn-font-inc" title="লেখা বড় (+)" aria-label="লেখা বড় করুন">অ+</button>
            </div>
            <button type="button" class="reader-btn" id="btn-add-bookmark" title="এই পাতায় বুকমার্ক (B)" aria-label="এই পাতায় বুকমার্ক" aria-pressed="false"><i class="fa-regular fa-bookmark" aria-hidden="true"></i></button>
            @if($canKeep)
                <button type="button" class="reader-btn d-none d-md-inline-flex" data-vault="{{ $ebook->id }}"><i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i><span data-vault-text>অফলাইনে রাখুন</span></button>
            @endif
            @if($shell || $canPrint)
                <button type="button" class="reader-btn d-none d-md-inline-flex" data-rd-print title="প্রিন্ট (Ctrl+P)" @if($shell) hidden @endif><i class="fa-solid fa-print" aria-hidden="true"></i><span class="d-none d-lg-inline">প্রিন্ট</span></button>
            @endif
            <button type="button" class="reader-btn reader-btn-primary" id="btn-toggle-menu" title="সব মেনু (M)" aria-label="সব মেনু"><i class="fa-solid fa-bars" aria-hidden="true"></i><span class="d-none d-sm-inline">মেনু</span></button>
        </div>
    </header>

    <div class="reader-note" id="readerNote" role="status" hidden></div>

    @if($isSample)
        <div class="reader-sample">
            <span>আপনি <strong>{{ $ebook->title }}</strong> বইটির নমুনা অংশ পড়ছেন।</span>
            <a href="{{ route('ebook.show', $ebook->slug ?: $ebook->id) }}" class="reader-btn reader-btn-primary">{{ (float) ($price ?? 0) <= 0 ? 'পুরো বই পড়ুন' : 'পুরো বই কিনুন ৳' . \App\Support\Bn::num(round($price)) }}</a>
        </div>
    @endif

    <!-- Main Container -->
    <main class="reader-main">
        <!-- Menu: every tool in one place (the whole toolbar on a phone) -->
        <div class="reader-drawer reader-drawer-right" id="menu-drawer" role="dialog" aria-label="মেনু">
            <div class="drawer-header">
                <span>মেনু</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-menu"></button>
            </div>
            <div class="drawer-body reader-menu">
                @if($canKeep)
                    <button type="button" class="reader-btn" data-vault="{{ $ebook->id }}"><i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i><span data-vault-text>অফলাইনে রাখুন</span></button>
                @endif
                @if($shell || $canPrint)
                    <button type="button" class="reader-btn" data-rd-print @if($shell) hidden @endif><i class="fa-solid fa-print" aria-hidden="true"></i>প্রিন্ট করুন</button>
                @endif
                <button type="button" class="reader-btn menu-search" data-press="btn-toggle-search" data-epub-only><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>বইয়ে খুঁজুন</button>
                <button type="button" class="reader-btn" id="btn-toggle-bookmarks"><i class="fa-solid fa-bookmark" aria-hidden="true"></i>আমার বুকমার্ক<span class="bm-count" data-bm-count hidden></span></button>
                <button type="button" class="reader-btn" id="btn-toggle-highlights" data-epub-only><i class="fa-solid fa-highlighter" aria-hidden="true"></i>দাগানো লেখা ও নোট<span class="bm-count" data-hl-count hidden></span></button>
                <button type="button" class="reader-btn" id="btn-toggle-settings"><i class="fa-solid fa-sliders" aria-hidden="true"></i>লেখা ও রঙের সেটিংস</button>
                @unless($shell)
                    <button type="button" class="reader-btn" id="btn-toggle-audiobook" data-epub-only><i class="fa-solid fa-headphones" aria-hidden="true"></i>বইটি শুনুন</button>
                @endunless
                <button type="button" class="reader-btn" id="btn-open-jump-modal"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i>পৃষ্ঠায় যান</button>
                <button type="button" class="reader-btn" id="btn-fullscreen"><i class="fa-solid fa-expand" aria-hidden="true"></i>পুরো পর্দা</button>
                <button type="button" class="reader-btn" id="btn-zen-mode"><i class="fa-solid fa-feather" aria-hidden="true"></i>শুধু লেখা (বার লুকান)</button>
                <a href="{{ route('ebook.offline', [], false) }}" class="reader-btn" data-rd-shelf><i class="fa-solid fa-book" aria-hidden="true"></i>অফলাইন তাক</a>
            </div>
        </div>

        <!-- 1. Table of Contents Drawer -->
        <div class="reader-drawer" id="toc-drawer" role="dialog" aria-label="সূচিপত্র">
            <div class="drawer-header">
                <span><i class="fa-solid fa-list-ul me-2" aria-hidden="true"></i>বইয়ের সূচিপত্র</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-toc"></button>
            </div>
            <div class="drawer-body">
                <ul class="drawer-list" id="toc-list">
                    <li class="p-3 text-center text-muted small"><span class="spinner-border spinner-border-sm me-1"></span> সূচিপত্র প্রস্তুত হচ্ছে...</li>
                </ul>
            </div>
        </div>

        <!-- 2. In-Book Search Drawer -->
        <div class="reader-drawer" id="search-drawer" role="dialog" aria-label="বইয়ে খুঁজুন">
            <div class="drawer-header">
                <span><i class="fa-solid fa-magnifying-glass me-2" aria-hidden="true"></i>বইয়ের ভেতরে খুঁজুন</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-search"></button>
            </div>
            <div class="p-3 border-bottom">
                <div class="find-box">
                    <input type="search" class="form-control" id="inbook-search-input" placeholder="শব্দ বা বাক্য লিখুন" aria-label="বইয়ে খুঁজুন" autocomplete="off" enterkeyhint="search">
                    <button class="reader-btn reader-btn-primary" type="button" id="inbook-search-btn"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>খুঁজুন</button>
                </div>
                <div id="search-status" class="find-say" role="status"></div>
            </div>
            <div class="drawer-body">
                <ul class="drawer-list" id="search-results-list"></ul>
            </div>
        </div>

        <!-- 3. Bookmarks Drawer -->
        <div class="reader-drawer" id="bookmarks-drawer" role="dialog" aria-label="বুকমার্ক">
            <div class="drawer-header">
                <span><i class="fa-solid fa-bookmark me-2" aria-hidden="true"></i>সংরক্ষিত বুকমার্ক</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-bookmarks"></button>
            </div>
            <div class="bm-tools">
                <div class="bm-row2">
                    <button type="button" class="reader-btn" id="bm-prev" title="আগের বুকমার্ক ([)"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>আগেরটি</button>
                    <button type="button" class="reader-btn" id="bm-next" title="পরের বুকমার্ক (])">পরেরটি<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
                </div>
                <input type="search" class="form-control" id="bm-find" placeholder="নাম, নোট বা লেখা দিয়ে খুঁজুন" aria-label="বুকমার্কে খুঁজুন" autocomplete="off">
                <div class="bm-row2">
                    <select class="form-select" id="bm-sort" aria-label="কোন ক্রমে দেখাবে">
                        <option value="new">নতুন আগে</option>
                        <option value="book">বইয়ের ক্রমে</option>
                    </select>
                    <button type="button" class="reader-btn" id="bm-clear"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span>সব মুছুন</span></button>
                </div>
            </div>
            <ul class="drawer-body drawer-list" id="bookmarks-list" aria-live="polite"></ul>
        </div>

        <!-- 4. Highlights & Notes Drawer -->
        <div class="reader-drawer" id="highlights-drawer" role="dialog" aria-label="দাগানো লেখা ও নোট">
            <div class="drawer-header">
                <span><i class="fa-solid fa-highlighter me-2" aria-hidden="true"></i>হাইলাইট ও ব্যক্তিগত নোটস</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-highlights"></button>
            </div>
            <div class="bm-tools" id="hl-tools" hidden>
                <input type="search" class="form-control" id="hl-find" placeholder="লেখা বা নোট দিয়ে খুঁজুন" aria-label="দাগানো লেখায় খুঁজুন" autocomplete="off">
                <select class="form-select" id="hl-sort" aria-label="কোন ক্রমে দেখাবে">
                    <option value="new">নতুন আগে</option>
                    <option value="book">বইয়ের ক্রমে</option>
                </select>
            </div>
            <ul class="drawer-body drawer-list" id="highlights-list" aria-live="polite"></ul>
        </div>

        <!-- 5. Display & Typography Settings Drawer (World-Class, Complete & Responsive) -->
        <div class="reader-drawer reader-drawer-right" id="settings-drawer" role="dialog" aria-label="লেখা ও রঙের সেটিংস">
            <div class="drawer-header">
                <span><i class="fa-solid fa-sliders me-2" aria-hidden="true"></i>ফন্ট ও রিডিং সেটিংস</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-settings"></button>
            </div>
            <div class="drawer-body p-3">
                <!-- Theme Selector Cards -->
                <div class="mb-3">
                    <div class="set-name" id="set-1">রিডিং থিম নির্বাচন করুন:</div>
                    <div class="theme-grid" role="group" aria-labelledby="set-1">
                        <button type="button" class="theme-card-option active" data-theme="light">
                            <span class="theme-dot" style="background: #ffffff; border-color: #cbd5e1;"></span>
                            <span>সাদা</span>
                        </button>
                        <button type="button" class="theme-card-option" data-theme="sepia">
                            <span class="theme-dot" style="background: #fdf6ec; border-color: #e2d1bc;"></span>
                            <span>সেপিয়া</span>
                        </button>
                        <button type="button" class="theme-card-option" data-theme="dark">
                            <span class="theme-dot" style="background: #111827; border-color: #374151;"></span>
                            <span>কালো</span>
                        </button>
                        <button type="button" class="theme-card-option" data-theme="sand">
                            <span class="theme-dot" style="background: #fdf6e3; border-color: #dcd4be;"></span>
                            <span>বালু</span>
                        </button>
                        <button type="button" class="theme-card-option" data-theme="mint" style="grid-column: span 2;">
                            <span class="theme-dot" style="background: #f0fdf4; border-color: #bbf7d0;"></span>
                            <span>হালকা সবুজ</span>
                        </button>
                    </div>
                </div>

                <hr class="my-3 text-muted opacity-25">

                <!-- Font Family Selection -->
                <div class="mb-3" data-epub-only>
                    <label class="set-name" for="select-font-family">বাংলা ও ইংরেজি ফন্ট:</label>
                    <select class="form-select" id="select-font-family">
                        <option value="Kalpurush" selected>কালপুরুষ</option>
                        <option value="Hind Siliguri">হিন্দ শিলিগুড়ি</option>
                        <option value="Tiro Bangla">তিরো বাংলা</option>
                        <option value="Noto Serif Bengali">নোটো সেরিফ</option>
                        <option value="Inter">ইন্টার</option>
                        <option value="Merriweather">মেরিওয়েদার</option>
                    </select>
                </div>

                <!-- Font Size Scaling in Drawer -->
                <div class="mb-3">
                    <div class="set-name" id="set-2">লেখার আকার:</div>
                    <div class="set-size" role="group" aria-labelledby="set-2">
                        <button type="button" class="reader-btn" id="drawer-font-dec"><i class="fa-solid fa-minus" aria-hidden="true"></i> ছোট</button>
                        <span class="reader-scale" id="drawer-font-scale-display" aria-live="polite">১০০%</span>
                        <button type="button" class="reader-btn" id="drawer-font-inc"><i class="fa-solid fa-plus" aria-hidden="true"></i> বড়</button>
                    </div>
                </div>

                <!-- Page Layout / Spread Controls -->
                <div class="mb-3" data-epub-only>
                    <div class="set-name" id="set-3">পাতার সাজ:</div>
                    <div class="set-pair" role="group" aria-labelledby="set-3">
                        <button type="button" class="reader-btn flex-fill btn-spread-choice" data-spread="none">
                            <i class="fa-solid fa-book me-1" aria-hidden="true"></i> ১ পাতা মোড
                        </button>
                        <button type="button" class="reader-btn flex-fill btn-spread-choice" data-spread="always">
                            <i class="fa-solid fa-book-open me-1" aria-hidden="true"></i> ২ পাতা
                        </button>
                    </div>
                </div>

                <!-- Scroll vs Flip Mode -->
                <div class="mb-3" data-epub-only>
                    <div class="set-name" id="set-4">পাতা ওল্টানো:</div>
                    <div class="set-pair" role="group" aria-labelledby="set-4">
                        <button type="button" class="reader-btn flex-fill btn-flow-choice" data-flow="paginated">
                            <i class="fa-solid fa-file-lines me-1" aria-hidden="true"></i> পৃষ্ঠা মোড
                        </button>
                        <button type="button" class="reader-btn flex-fill btn-flow-choice" data-flow="scrolled-doc">
                            <i class="fa-solid fa-table-columns me-1" aria-hidden="true"></i> স্ক্রোল মোড
                        </button>
                    </div>
                </div>

                <!-- Line Height -->
                <div class="mb-3" data-epub-only>
                    <label class="set-name" for="select-line-height">লাইনের ফাঁক:</label>
                    <select class="form-select" id="select-line-height">
                        <option value="1.5">কম</option>
                        <option value="1.85" selected>স্বাভাবিক</option>
                        <option value="2.2">বেশি</option>
                    </select>
                </div>

                <!-- Margins -->
                <div class="mb-3" data-epub-only>
                    <label class="set-name" for="select-margins">পাশের ফাঁক:</label>
                    <select class="form-select" id="select-margins">
                        <option value="narrow">কম</option>
                        <option value="normal" selected>স্বাভাবিক</option>
                        <option value="wide">বেশি</option>
                    </select>
                </div>

                <!-- Text Alignment -->
                <div class="mb-3" data-epub-only>
                    <div class="set-name" id="set-5">লেখার প্রান্ত:</div>
                    <div class="set-pair" role="group" aria-labelledby="set-5">
                        <input type="radio" class="btn-check" name="text-align-option" id="align-justify" value="justify" checked>
                        <label class="reader-btn flex-fill" for="align-justify"><i class="fa-solid fa-align-justify" aria-hidden="true"></i> জাস্টিফাই</label>

                        <input type="radio" class="btn-check" name="text-align-option" id="align-left" value="left">
                        <label class="reader-btn flex-fill" for="align-left"><i class="fa-solid fa-align-left" aria-hidden="true"></i> বামে</label>
                    </div>
                </div>

            </div>
        </div>

        <!-- Floating Highlight Toolbar -->
        <div id="highlight-toolbar" role="toolbar" aria-label="বেছে নেওয়া লেখা">
            <button type="button" class="hl-color-btn" style="background: #fef08a;" data-color="#fef08a" title="হলুদ হাইলাইট" aria-label="হলুদ হাইলাইট"></button>
            <button type="button" class="hl-color-btn" style="background: #a7f3d0;" data-color="#a7f3d0" title="সবুজ হাইলাইট" aria-label="সবুজ হাইলাইট"></button>
            <button type="button" class="hl-color-btn" style="background: #fbcfe8;" data-color="#fbcfe8" title="গোলাপী হাইলাইট" aria-label="গোলাপী হাইলাইট"></button>
            <button type="button" class="hl-color-btn" style="background: #bae6fd;" data-color="#bae6fd" title="নীল হাইলাইট" aria-label="নীল হাইলাইট"></button>
            <button type="button" class="hl-color-btn" style="background: #e9d5ff;" data-color="#e9d5ff" title="বেগুনি হাইলাইট" aria-label="বেগুনি হাইলাইট"></button>
            <button type="button" class="hl-tool" id="hl-note-btn" title="নোট দিন" aria-label="নোট দিন">
                <i class="fa-solid fa-note-sticky" aria-hidden="true"></i>
            </button>
            <button type="button" class="hl-tool is-bad" id="hl-remove-btn" title="দাগ মুছুন" aria-label="দাগ মুছুন">
                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Loading Spinner -->
        <div id="reader-loader">
            <div class="spinner-border text-primary mb-2" role="status" style="width: 2.5rem; height: 2.5rem;"></div>
            <div class="fw-bold text-dark mb-1" id="loader-title">ই-বুক প্রস্তুত হচ্ছে...</div>
            <small class="text-muted" id="loader-subtitle">পাতা সাজানো হচ্ছে</small>
        </div>

        <!-- EPUB Mode Container -->
        <div id="epub-viewer-wrapper">
            <div id="epub-viewer"></div>
            <!-- Dynamic Anti-Piracy Watermark Layer -->
            <div class="drm-watermark-layer" id="watermarkOverlay">
                @for($i = 0; $i < 9; $i++)
                    <div class="watermark-unit" data-rd-mark>{{ $watermarkText }}</div>
                @endfor
            </div>
        </div>

        <!-- PDF Mode Container (Fallback) -->
        <div class="reader-pdf-container d-none" id="pdf-viewer-wrapper">
            <div class="pdf-viewport">
                <canvas id="pdfCanvas"></canvas>
            </div>
            <div class="drm-watermark-layer">
                @for($i = 0; $i < 9; $i++)
                    <div class="watermark-unit" data-rd-mark>{{ $watermarkText }}</div>
                @endfor
            </div>
        </div>

        <!-- Side Flip Navigation Arrows -->
        <button type="button" aria-label="আগের পাতা" class="nav-arrow nav-prev" id="nav-prev" title="আগের পাতা (←)">
            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
        </button>
        <button type="button" aria-label="পরের পাতা" class="nav-arrow nav-next" id="nav-next" title="পরের পাতা (→)">
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </button>
    <button type="button" class="reader-btn zen-out" id="zen-out" aria-label="বার ফিরিয়ে আনুন" title="বার ফিরিয়ে আনুন"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
        <div class="hit-bar" id="hit-bar" role="group" aria-label="খোঁজার ফল" hidden>
            <button type="button" class="reader-btn" id="hit-prev" aria-label="আগের ফল"><i class="fa-solid fa-chevron-up" aria-hidden="true"></i></button>
            <span id="hit-count" role="status"></span>
            <button type="button" class="reader-btn" id="hit-next" aria-label="পরের ফল"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>
            <button type="button" class="reader-btn" id="hit-close" aria-label="খোঁজা বন্ধ করুন"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
    </main>

    <footer class="reader-foot">
        <button type="button" class="reader-btn foot-turn" data-press="nav-prev" aria-label="আগের পাতা"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
        <button type="button" class="reader-btn foot-back" id="btn-back-jump" hidden><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span></span></button>
        <div class="reader-track"><input type="range" id="page-scrubber" class="reader-scrubber" min="1" max="100" value="1" aria-label="বইয়ের কোথায় আছেন"><div class="bm-marks" id="bm-marks" aria-hidden="true"></div><div class="page-tip" id="page-tip" aria-hidden="true" hidden></div></div>
        <span class="d-none d-md-inline" id="reading-timer-display" title="এবার পড়েছেন">০ মিনিট</span>
        <div id="progress-info">পৃষ্ঠা <span id="current-page-num">১</span> / <span id="total-pages-num">…</span></div>
        <button type="button" class="reader-btn foot-turn" data-press="nav-next" aria-label="পরের পাতা"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
    </footer>

    <div class="bm-bar" id="bm-bar" role="status" hidden><span></span><button type="button" class="reader-btn"></button></div>

    <!-- Bookmark: name, note, colour -->
    <div class="modal fade reader-modal" id="bookmarkModal" tabindex="-1" aria-labelledby="bmTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="bmForm">
                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold" id="bmTitle">বুকমার্ক সাজান</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body">
                    <p class="bm-about" id="bmAbout"></p>
                    <label class="fw-bold" for="bmName">নাম</label>
                    <input type="text" class="form-control mb-3" id="bmName" maxlength="120" autocomplete="off">
                    <label class="fw-bold" for="bmNote">নোট</label>
                    <textarea class="form-control mb-3" id="bmNote" rows="3" maxlength="1000"></textarea>
                    <fieldset class="bm-colors">
                        <legend>রং</legend>
                        @foreach(['blue' => 'নীল', 'red' => 'লাল', 'green' => 'সবুজ', 'yellow' => 'হলুদ', 'purple' => 'বেগুনি'] as $ck => $cn)
                            <label data-color="{{ $ck }}"><input type="radio" name="bmColor" value="{{ $ck }}"><span>{{ $cn }}</span></label>
                        @endforeach
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button type="button" class="reader-btn" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="reader-btn reader-btn-primary">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Go to page -->
    <div class="modal fade reader-modal" id="goToPageModal" tabindex="-1" aria-labelledby="jumpTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <form class="modal-content" id="jumpForm" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold" id="jumpTitle">পৃষ্ঠায় যান</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body">
                    <label for="jump-page-input" class="fw-bold mb-1" id="jumpAll">পৃষ্ঠা নম্বর</label>
                    <div class="find-box">
                        <input type="text" inputmode="numeric" id="jump-page-input" class="form-control" autocomplete="off" aria-describedby="jumpSay">
                        <button type="submit" class="reader-btn reader-btn-primary">যান</button>
                    </div>
                    <p class="find-say is-bad" id="jumpSay" role="alert"></p>
                </div>
            </form>
        </div>
    </div>

    <!-- After the last page -->
    <div class="modal fade reader-modal" id="endModal" tabindex="-1" aria-labelledby="endTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold" id="endTitle">{{ $isSample ? 'নমুনা অংশ শেষ' : 'বইটি শেষ হলো' }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body end-acts">
                    @if($ebook && $isSample)
                        <a class="reader-btn reader-btn-primary" href="{{ route('ebook.show', $ebook->slug ?: $ebook->id) }}">{{ (float) ($price ?? 0) <= 0 ? 'পুরো বই পড়ুন' : 'পুরো বই কিনুন' }}</a>
                    @elseif($ebook)
                        <a class="reader-btn reader-btn-primary" href="{{ route('ebook.show', $ebook->slug ?: $ebook->id) }}#reviews"><i class="fa-solid fa-pen" aria-hidden="true"></i>রিভিউ লিখুন</a>
                    @endif
                    <button type="button" class="reader-btn" id="endAgain" data-bs-dismiss="modal"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>শুরু থেকে পড়ুন</button>
                    @if($shell)
                        <a class="reader-btn" href="{{ route('ebook.offline', [], false) }}" data-rd-shelf><i class="fa-solid fa-book" aria-hidden="true"></i>অফলাইন তাক</a>
                    @endif
                    @if(($nextBooks ?? collect())->isNotEmpty())
                        <h3 class="end-more">এরপর পড়তে পারেন</h3>
                        <div class="end-books">
                            @foreach($nextBooks as $nb)
                                <a href="{{ route('ebook.show', $nb->slug ?: $nb->id) }}">
                                    <span class="end-cover">@if($nb->cover_url)<img src="{{ $nb->cover_url }}" alt="" loading="lazy" onerror="this.remove()">@endif<b aria-hidden="true">{{ $nb->title }}</b></span>
                                    {{ $nb->title }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    <!-- Note and colour of marked text -->
    <div class="modal fade reader-modal" id="noteModal" tabindex="-1" aria-labelledby="noteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="noteForm">
                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold" id="noteTitle">নোট ও রং</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body">
                    <blockquote class="note-quote" id="note-selected-quote"></blockquote>
                    <label for="note-text-input" class="fw-bold">নোট</label>
                    <textarea id="note-text-input" class="form-control mb-3" rows="3" maxlength="2000"></textarea>
                    <fieldset class="bm-colors">
                        <legend>রং</legend>
                        @foreach(['#fef08a' => 'হলুদ', '#a7f3d0' => 'সবুজ', '#fbcfe8' => 'গোলাপি', '#bae6fd' => 'নীল', '#e9d5ff' => 'বেগুনি'] as $ck => $cn)
                            <label style="--bm: {{ $ck }}"><input type="radio" name="hlColor" value="{{ $ck }}"><span>{{ $cn }}</span></label>
                        @endforeach
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button type="button" class="reader-btn" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="reader-btn reader-btn-primary">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>
    <!-- Print -->
    <div class="modal fade reader-modal" id="printModal" tabindex="-1" aria-labelledby="printTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="printForm">
                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold" id="printTitle">প্রিন্ট করুন</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body">
                    <div data-print="pdf" class="row g-2" hidden>
                        <div class="col-6"><label class="form-label small fw-bold" for="printFrom">কোন পৃষ্ঠা থেকে</label><input type="number" min="1" class="form-control" id="printFrom" inputmode="numeric"></div>
                        <div class="col-6"><label class="form-label small fw-bold" for="printTo">কোন পৃষ্ঠা পর্যন্ত</label><input type="number" min="1" class="form-control" id="printTo" inputmode="numeric"></div>
                    </div>
                    <div data-print="epub" hidden>
                        <label class="form-label small fw-bold" for="printChapter">কোন অধ্যায়</label>
                        <select class="form-select" id="printChapter"></select>
                        <div id="printPartBox" class="mt-2" hidden><label class="form-label small fw-bold" for="printPart">অধ্যায়টি বড়, কোন অংশ</label><select class="form-select" id="printPart"></select></div>
                    </div>
                    <p class="small mt-3 mb-0" id="printNote"></p>
                    <p class="small fw-bold mt-2 mb-0" id="printStatus" role="status"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="reader-btn" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="reader-btn reader-btn-primary" id="printGo"><i class="fa-solid fa-print" aria-hidden="true"></i>প্রিন্ট দিন</button>
                </div>
            </form>
        </div>
    </div>

    <div id="drm-toast" role="status" aria-live="polite"></div>

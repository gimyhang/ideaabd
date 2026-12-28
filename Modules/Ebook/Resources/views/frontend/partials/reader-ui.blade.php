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
            <button type="button" class="reader-btn d-none d-md-inline-flex" data-epub-only id="btn-toggle-search" title="বইয়ে খুঁজুন (S)" aria-label="বইয়ে খুঁজুন"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="d-none d-xl-inline">খুঁজুন</span></button>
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
            <a href="{{ route('ebook.show', $ebook->slug ?: $ebook->id) }}" class="reader-btn reader-btn-primary">{{ $ebook->is_free ? 'পুরো বই পড়ুন' : 'পুরো বই কিনুন ৳' . \App\Support\Bn::num(round($price)) }}</a>
        </div>
    @endif

    <!-- Main Container -->
    <main class="reader-main">
        <!-- Menu: every tool in one place (the whole toolbar on a phone) -->
        <div class="reader-drawer reader-drawer-right" id="menu-drawer" aria-label="মেনু">
            <div class="drawer-header">
                <span>মেনু</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-menu" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="drawer-body reader-menu">
                @if($canKeep)
                    <button type="button" class="reader-btn" data-vault="{{ $ebook->id }}"><i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i><span data-vault-text>অফলাইনে রাখুন</span></button>
                @endif
                @if($shell || $canPrint)
                    <button type="button" class="reader-btn" data-rd-print @if($shell) hidden @endif><i class="fa-solid fa-print" aria-hidden="true"></i>প্রিন্ট করুন</button>
                @endif
                <button type="button" class="reader-btn" data-press="btn-toggle-search" data-epub-only><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>বইয়ে খুঁজুন</button>
                <button type="button" class="reader-btn" id="btn-toggle-bookmarks"><i class="fa-solid fa-bookmark" aria-hidden="true"></i>আমার বুকমার্ক<span class="bm-count" data-bm-count hidden></span></button>
                <button type="button" class="reader-btn" id="btn-toggle-highlights" data-epub-only><i class="fa-solid fa-highlighter" aria-hidden="true"></i>দাগানো লেখা ও নোট</button>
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
        <div class="reader-drawer" id="toc-drawer">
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
        <div class="reader-drawer" id="search-drawer">
            <div class="drawer-header">
                <span><i class="fa-solid fa-magnifying-glass me-2" aria-hidden="true"></i>বইয়ের ভেতরে খুঁজুন</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-search"></button>
            </div>
            <div class="p-3 border-bottom">
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" id="inbook-search-input" placeholder="বাংলা শব্দ বা বাক্য লিখুন..." autocomplete="off">
                    <button class="btn btn-primary" type="button" id="inbook-search-btn">
                        <i class="fa-solid fa-search" aria-hidden="true"></i>
                    </button>
                </div>
                <div id="search-status" class="small text-muted mt-2" style="font-size: 0.78rem;">যেকোনো বাংলা শব্দ লিখে এন্টার চাপুন</div>
            </div>
            <div class="drawer-body">
                <ul class="drawer-list" id="search-results-list"></ul>
            </div>
        </div>

        <!-- 3. Bookmarks Drawer -->
        <div class="reader-drawer" id="bookmarks-drawer">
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
        <div class="reader-drawer" id="highlights-drawer">
            <div class="drawer-header">
                <span><i class="fa-solid fa-highlighter me-2" aria-hidden="true"></i>হাইলাইট ও ব্যক্তিগত নোটস</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-highlights"></button>
            </div>
            <ul class="drawer-body drawer-list" id="highlights-list"></ul>
        </div>

        <!-- 5. Display & Typography Settings Drawer (World-Class, Complete & Responsive) -->
        <div class="reader-drawer reader-drawer-right" id="settings-drawer">
            <div class="drawer-header">
                <span><i class="fa-solid fa-sliders me-2" aria-hidden="true"></i>ফন্ট ও রিডিং সেটিংস</span>
                <button type="button" aria-label="বন্ধ করুন" class="btn-close btn-sm" id="btn-close-settings"></button>
            </div>
            <div class="drawer-body p-3">
                <!-- Theme Selector Cards -->
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">রিডিং থিম নির্বাচন করুন:</label>
                    <div class="theme-grid">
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
                    <label class="form-label small fw-bold text-muted mb-1">বাংলা ও ইংরেজি ফন্ট:</label>
                    <select class="form-select form-select-sm fw-semibold" id="select-font-family">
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
                    <label class="form-label small fw-bold text-muted mb-1">লেখার আকার:</label>
                    <div class="d-flex align-items-center justify-content-between p-2 rounded bg-light border">
                        <button type="button" class="btn btn-sm btn-outline-secondary px-3" id="drawer-font-dec"><i class="fa-solid fa-minus" aria-hidden="true"></i> ছোট</button>
                        <span class="fw-bold font-monospace text-primary fs-6" id="drawer-font-scale-display">১০০%</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary px-3" id="drawer-font-inc"><i class="fa-solid fa-plus" aria-hidden="true"></i> বড়</button>
                    </div>
                </div>

                <!-- Page Layout / Spread Controls -->
                <div class="mb-3" data-epub-only>
                    <label class="form-label small fw-bold text-muted mb-1">পাতার সাজ:</label>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-primary text-white flex-fill btn-spread-choice" data-spread="none">
                            <i class="fa-solid fa-book me-1" aria-hidden="true"></i> ১ পাতা মোড
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary flex-fill btn-spread-choice" data-spread="always">
                            <i class="fa-solid fa-book-open me-1" aria-hidden="true"></i> ২ পাতা
                        </button>
                    </div>
                </div>

                <!-- Scroll vs Flip Mode -->
                <div class="mb-3" data-epub-only>
                    <label class="form-label small fw-bold text-muted mb-1">পাতা ওল্টানো:</label>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-primary text-white flex-fill btn-flow-choice" data-flow="paginated">
                            <i class="fa-solid fa-file-lines me-1" aria-hidden="true"></i> পৃষ্ঠা মোড
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary flex-fill btn-flow-choice" data-flow="scrolled-doc">
                            <i class="fa-solid fa-table-columns me-1" aria-hidden="true"></i> স্ক্রোল মোড
                        </button>
                    </div>
                </div>

                <!-- Line Height -->
                <div class="mb-3" data-epub-only>
                    <label class="form-label small fw-bold text-muted mb-1">লাইনের ফাঁক:</label>
                    <select class="form-select form-select-sm" id="select-line-height">
                        <option value="1.5">কম</option>
                        <option value="1.85" selected>স্বাভাবিক</option>
                        <option value="2.2">বেশি</option>
                    </select>
                </div>

                <!-- Margins -->
                <div class="mb-3" data-epub-only>
                    <label class="form-label small fw-bold text-muted mb-1">পাশের ফাঁক:</label>
                    <select class="form-select form-select-sm" id="select-margins">
                        <option value="narrow">কম</option>
                        <option value="normal" selected>স্বাভাবিক</option>
                        <option value="wide">বেশি</option>
                    </select>
                </div>

                <!-- Text Alignment -->
                <div class="mb-3" data-epub-only>
                    <label class="form-label small fw-bold text-muted mb-1">লেখার প্রান্ত:</label>
                    <div class="btn-group btn-group-sm w-100" role="group">
                        <input type="radio" class="btn-check" name="text-align-option" id="align-justify" value="justify" checked>
                        <label class="btn btn-outline-secondary" for="align-justify"><i class="fa-solid fa-align-justify" aria-hidden="true"></i> জাস্টিফাই</label>

                        <input type="radio" class="btn-check" name="text-align-option" id="align-left" value="left">
                        <label class="btn btn-outline-secondary" for="align-left"><i class="fa-solid fa-align-left" aria-hidden="true"></i> বামে</label>
                    </div>
                </div>

            </div>
        </div>

        <!-- Floating Highlight Toolbar -->
        <div id="highlight-toolbar">
            <div class="hl-color-btn" style="background: #fef08a;" data-color="#fef08a" title="হলুদ হাইলাইট"></div>
            <div class="hl-color-btn" style="background: #a7f3d0;" data-color="#a7f3d0" title="সবুজ হাইলাইট"></div>
            <div class="hl-color-btn" style="background: #fbcfe8;" data-color="#fbcfe8" title="গোলাপী হাইলাইট"></div>
            <div class="hl-color-btn" style="background: #bae6fd;" data-color="#bae6fd" title="নীল হাইলাইট"></div>
            <div class="hl-color-btn" style="background: #e9d5ff;" data-color="#e9d5ff" title="বেগুনি হাইলাইট"></div>
            <button type="button" class="btn btn-sm btn-link text-primary p-0 ms-1 small" id="hl-note-btn" title="নোট যুক্ত করুন">
                <i class="fa-solid fa-note-sticky" aria-hidden="true"></i>
            </button>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 small" id="hl-remove-btn" title="মুছুন">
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
        <button aria-label="আগের পাতা" class="nav-arrow nav-prev" id="nav-prev" title="পূর্ববর্তী পৃষ্ঠা (Left Arrow)">
            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
        </button>
        <button aria-label="পরের পাতা" class="nav-arrow nav-next" id="nav-next" title="পরবর্তী পৃষ্ঠা (Right Arrow)">
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </button>
    </main>

    <footer class="reader-foot">
        <div class="reader-track"><input type="range" id="page-scrubber" class="reader-scrubber" min="1" max="100" value="1" aria-label="বইয়ের কোথায় আছেন"><div class="bm-marks" id="bm-marks" aria-hidden="true"></div></div>
        <span class="d-none d-md-inline" id="reading-timer-display" title="এবার পড়েছেন">০ মিনিট</span>
        <div id="progress-info">পৃষ্ঠা <span id="current-page-num">১</span> / <span id="total-pages-num">…</span></div>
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

    <!-- Go To Page Modal -->
    <div class="modal fade reader-modal" id="goToPageModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0" style="font-size: 0.9rem;">
                        পৃষ্ঠায় জাম্প করুন
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body p-3">
                    <label for="jump-page-input" class="form-label small fw-bold text-dark mb-1">পৃষ্ঠা নম্বর লিখুন:</label>
                    <div class="input-group input-group-sm mb-1">
                        <input type="number" id="jump-page-input" class="form-control font-monospace fw-bold" min="1" max="5000" placeholder="1">
                        <button type="button" class="btn btn-primary fw-bold" id="btn-do-jump">যান</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Note Modal -->
    <div class="modal fade reader-modal" id="noteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0" style="font-size: 0.9rem;">
                        নোট যুক্ত করুন
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="small p-2.5 rounded bg-warning bg-opacity-10 text-dark mb-2 border border-warning border-opacity-25" id="note-selected-quote" style="max-height: 80px; overflow-y: auto;">
                        "নির্বাচিত উদ্ধৃতি"
                    </div>
                    <label for="note-text-input" class="form-label small fw-bold text-dark mb-1">আপনার ব্যক্তিগত নোট বা মন্তব্য:</label>
                    <textarea id="note-text-input" class="form-control" rows="3" placeholder="এখানে আপনার মন্তব্য লিখুন..."></textarea>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">বাতিল</button>
                    <button type="button" class="btn btn-sm btn-primary fw-bold" id="btn-save-note">নোট সংরক্ষণ করুন</button>
                </div>
            </div>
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

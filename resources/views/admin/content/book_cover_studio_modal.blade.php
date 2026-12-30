{{-- ═══════════════════════════════════════════════════════════════════════════ --}}
{{-- ADVANCED BOOK COVER STUDIO MODAL (Cover Design & Generator Studio)         --}}
{{-- ═══════════════════════════════════════════════════════════════════════════ --}}
<div class="modal fade" id="bookCoverStudioModal" tabindex="-1" aria-labelledby="bookCoverStudioModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-fullscreen-lg-down modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow-lg border-0 rounded-4 overflow-hidden">
            {{-- Modal Header --}}
            <div class="modal-header bg-dark text-white px-4 py-3 border-0 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle bg-primary bg-opacity-25 text-primary p-2 d-inline-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="fa-solid fa-wand-magic-sparkles text-info fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-white" id="bookCoverStudioModalLabel">
                            প্রচ্ছদ বানান
                        </h5>
                        <p class="text-white-50 small mb-0" style="font-size: 12px;">
                            প্রচ্ছদ বানান
                        </p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3 py-1.5" onclick="randomizeStudioDesign()" title="অন্য নকশা দেখুন">
                        <i class="fa-solid fa-dice me-1.5"></i> এলোমেলো করুন
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary text-white rounded-pill px-3 py-1.5" onclick="resetStudioDesign()" title="আগের মতো করুন">
                        <i class="fa-solid fa-arrow-rotate-left me-1"></i> মুছে দিন
                    </button>
                    <button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
            </div>

            {{-- Modal Body --}}
            <div class="modal-body p-0 bg-light">
                <div class="row g-0 h-100">
                    {{-- Left Controls Panel --}}
                    <div class="col-12 col-lg-7 p-4 bg-white border-end overflow-y-auto" style="max-height: 78vh;">
                        {{-- Tab Pills --}}
                        <ul class="nav nav-pills nav-fill bg-light p-1 rounded-3 mb-3" id="studioTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active py-2 fw-semibold" id="tab-templates-btn" data-bs-toggle="pill" data-bs-target="#studio-tab-templates" type="button" role="tab" style="font-size: 12.5px;">
                                    <i class="fa-solid fa-layer-group me-1"></i> নমুনা
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link py-2 fw-semibold" id="tab-bg-btn" data-bs-toggle="pill" data-bs-target="#studio-tab-bg" type="button" role="tab" style="font-size: 12.5px;">
                                    <i class="fa-solid fa-image me-1"></i> পেছনের রঙ
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link py-2 fw-semibold" id="tab-typography-btn" data-bs-toggle="pill" data-bs-target="#studio-tab-typography" type="button" role="tab" style="font-size: 12.5px;">
                                    <i class="fa-solid fa-font me-1"></i> লেখার ধরন
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link py-2 fw-semibold" id="tab-elements-btn" data-bs-toggle="pill" data-bs-target="#studio-tab-elements" type="button" role="tab" style="font-size: 12.5px;">
                                    <i class="fa-solid fa-shapes me-1"></i> উপাদান
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content" id="studioTabContent">
                            {{-- TAB 1: TEMPLATES & PRESETS --}}
                            <div class="tab-pane fade show active" id="studio-tab-templates" role="tabpanel">
                                <label class="fw-bold text-dark small mb-2 d-block">তৈরি সাজ বাছুন</label>
                                <div class="row g-2.5 mb-3" id="studioThemeGrid">
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card active w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('royal_blue')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">গাঢ় নীল</div>
                                            <div class="text-muted" style="font-size: 12px;">চিরায়ত</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('deep_emerald')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #064e3b 0%, #065f46 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">সবুজ</div>
                                            <div class="text-muted" style="font-size: 12px;">ইসলামি নকশা</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('crimson_ruby')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #450a0a 0%, #7f1d1d 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">গাঢ় লাল</div>
                                            <div class="text-muted" style="font-size: 12px;">সাহিত্য ও উপন্যাস</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('regal_purple')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #2e1065 0%, #4c1d95 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">বেগুনি</div>
                                            <div class="text-muted" style="font-size: 12px;">কবিতা ও দর্শন</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('midnight_slate')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #18181b 0%, #27272a 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">গাঢ় ছাই</div>
                                            <div class="text-muted" style="font-size: 12px;">আধুনিক, সাদামাটা</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('warm_brown')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #3b1d11 0%, #78350f 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">চামড়ার মতো</div>
                                            <div class="text-muted" style="font-size: 12px;">পুরোনো দিনের</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('dark_teal')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #042f2e 0%, #115e59 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">গাঢ় ফিরোজা</div>
                                            <div class="text-muted" style="font-size: 12px;">বিজ্ঞান ও থ্রিলার</div>
                                        </button>
                                    </div>
                                    <div class="col-6 col-sm-3">
                                        <button type="button" class="studio-preset-card w-100 text-start p-2 rounded-3 border bg-white shadow-2xs" onclick="selectStudioTheme('aurora_sunset')">
                                            <div class="rounded-2 mb-1.5" style="height: 48px; background: linear-gradient(135deg, #1e1b4b 0%, #831843 100%);"></div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 12px;">গোধূলি</div>
                                            <div class="text-muted" style="font-size: 12px;">নাটক ও অনুপ্রেরণা</div>
                                        </button>
                                    </div>
                                </div>

                                {{-- Layout Structure --}}
                                <div class="p-3 bg-light rounded-3 border mb-3">
                                    <label class="fw-bold text-dark small mb-2 d-block">সাজানোর ধরন</label>
                                    <div class="d-flex flex-wrap gap-2">
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="studio_layout_style" id="layout_classic" value="classic" checked onchange="renderStudioCanvas()">
                                            <label class="form-check-label small" for="layout_classic">চিরায়ত, মাঝখানে</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="studio_layout_style" id="layout_minimal" value="minimal" onchange="renderStudioCanvas()">
                                            <label class="form-check-label small" for="layout_minimal">আধুনিক, সাদামাটা</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="studio_layout_style" id="layout_ornate" value="ornate" onchange="renderStudioCanvas()">
                                            <label class="form-check-label small" for="layout_ornate">রাজকীয় নকশা</label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- TAB 2: BACKGROUND & ART --}}
                            <div class="tab-pane fade" id="studio-tab-bg" role="tabpanel">
                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">পেছনের মূল রঙ</label>
                                        <div class="input-group input-group-sm">
                                            <input type="color" id="studio-bg-color" class="form-control form-control-color" value="#0f172a" oninput="renderStudioCanvas()">
                                            <input type="text" id="studio-bg-color-hex" class="form-control font-monospace" value="#0f172a" oninput="document.getElementById('studio-bg-color').value=this.value; renderStudioCanvas();">
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">পেছনের দ্বিতীয় রঙ</label>
                                        <div class="input-group input-group-sm">
                                            <input type="color" id="studio-bg-color2" class="form-control form-control-color" value="#1e3a8a" oninput="renderStudioCanvas()">
                                            <input type="text" id="studio-bg-color2-hex" class="form-control font-monospace" value="#1e3a8a" oninput="document.getElementById('studio-bg-color2').value=this.value; renderStudioCanvas();">
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="studio-use-gradient" checked onchange="renderStudioCanvas()">
                                            <label class="form-check-label small fw-semibold" for="studio-use-gradient">দুই রঙ মিশিয়ে দিন</label>
                                        </div>
                                    </div>
                                </div>

                                {{-- Custom Art Upload --}}
                                <div class="p-3 bg-light rounded-3 border mb-3">
                                    <label class="form-label small fw-bold text-dark d-flex align-items-center justify-content-between">
                                        <span>পেছনে নিজের ছবি</span>
                                        <button type="button" class="btn btn-link btn-xs text-danger text-decoration-none p-0 d-none" id="studioClearBgArtBtn" onclick="clearStudioCustomBgArt()">সরান</button>
                                    </label>
                                    <input type="file" id="studio-bg-image-upload" accept="image/*" class="form-control form-control-sm mb-2" onchange="handleStudioBgImageUpload(this)">
                                    <div class="row g-2 align-items-center">
                                        <div class="col-8">
                                            <label class="small text-muted" style="font-size: 12px;">ছবির ওপরের ছায়া:</label>
                                            <input type="range" class="form-range" id="studio-bg-opacity" min="5" max="100" value="45" oninput="renderStudioCanvas()">
                                        </div>
                                        <div class="col-4 text-end">
                                            <span class="badge bg-secondary font-monospace" id="studio-bg-opacity-val">45%</span>
                                        </div>
                                    </div>
                                </div>

                                {{-- Background Texture & Patterns --}}
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold text-dark">পেছনের নকশা</label>
                                        <select id="studio-texture-pattern" class="form-select form-select-sm" onchange="renderStudioCanvas()">
                                            <option value="dots" selected>ফোঁটা</option>
                                            <option value="diagonal">কোনাকুনি দাগ</option>
                                            <option value="parchment">পুরোনো কাগজ</option>
                                            <option value="geometric">তারা</option>
                                            <option value="none">কিছু না</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold text-dark">কোনায় ছায়া</label>
                                        <select id="studio-vignette" class="form-select form-select-sm" onchange="renderStudioCanvas()">
                                            <option value="subtle" selected>হালকা (৩০%)</option>
                                            <option value="strong">গাঢ়</option>
                                            <option value="none">কিছু না</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            {{-- TAB 3: TYPOGRAPHY --}}
                            <div class="tab-pane fade" id="studio-tab-typography" role="tabpanel">
                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">ফন্ট</label>
                                        <select id="studio-font-family" class="form-select form-select-sm" onchange="renderStudioCanvas()">
                                            <option value="Hind Siliguri" selected>Hind Siliguri</option>
                                            <option value="SolaimanLipi">SolaimanLipi</option>
                                            <option value="Kalpurush">Kalpurush</option>
                                            <option value="Noto Serif Bengali">Noto Serif Bengali</option>
                                            <option value="Tiro Bangla">Tiro Bangla</option>
                                            <option value="Inter">Inter (Modern Sans)</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">নামের রঙ</label>
                                        <div class="input-group input-group-sm">
                                            <input type="color" id="studio-title-color" class="form-control form-control-color" value="#ffffff" oninput="renderStudioCanvas()">
                                            <input type="text" id="studio-title-color-hex" class="form-control font-monospace" value="#ffffff" oninput="document.getElementById('studio-title-color').value=this.value; renderStudioCanvas();">
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">লেখকের নামের রঙ</label>
                                        <div class="input-group input-group-sm">
                                            <input type="color" id="studio-author-color" class="form-control form-control-color" value="#fde047" oninput="renderStudioCanvas()">
                                            <input type="text" id="studio-author-color-hex" class="form-control font-monospace" value="#fde047" oninput="document.getElementById('studio-author-color').value=this.value; renderStudioCanvas();">
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">মূল রঙ</label>
                                        <div class="input-group input-group-sm">
                                            <input type="color" id="studio-accent-color" class="form-control form-control-color" value="#fbbf24" oninput="renderStudioCanvas()">
                                            <input type="text" id="studio-accent-color-hex" class="form-control font-monospace" value="#fbbf24" oninput="document.getElementById('studio-accent-color').value=this.value; renderStudioCanvas();">
                                        </div>
                                    </div>
                                </div>

                                {{-- Text Sizing Sliders --}}
                                <div class="p-3 bg-light rounded-3 border">
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-8">
                                            <label class="small text-dark fw-bold" style="font-size: 12px;">নামের মাপ:</label>
                                            <input type="range" class="form-range" id="studio-title-size" min="32" max="68" value="48" oninput="renderStudioCanvas()">
                                        </div>
                                        <div class="col-4 text-end">
                                            <span class="badge bg-secondary font-monospace" id="studio-title-size-val">48px</span>
                                        </div>
                                    </div>
                                    <div class="row g-2 align-items-center">
                                        <div class="col-8">
                                            <label class="small text-dark fw-bold" style="font-size: 12px;">লেখকের নামের মাপ:</label>
                                            <input type="range" class="form-range" id="studio-author-size" min="18" max="36" value="26" oninput="renderStudioCanvas()">
                                        </div>
                                        <div class="col-4 text-end">
                                            <span class="badge bg-secondary font-monospace" id="studio-author-size-val">26px</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- TAB 4: FRAMES, EMBLEMS & MOTIFS --}}
                            <div class="tab-pane fade" id="studio-tab-elements" role="tabpanel">
                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">বর্ডারের ধরন</label>
                                        <select id="studio-border-style" class="form-select form-select-sm" onchange="renderStudioCanvas()">
                                            <option value="double_gold" selected>জোড়া সোনালি দাগ</option>
                                            <option value="single_thin">এক দাগ (2px)</option>
                                            <option value="corner_ornate">কোণের নকশা</option>
                                            <option value="none">বর্ডার নেই</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-bold text-dark">মাঝের চিহ্ন</label>
                                        <select id="studio-center-emblem" class="form-select form-select-sm" onchange="renderStudioCanvas()">
                                            <option value="monogram" selected>নামের প্রথম অক্ষর</option>
                                            <option value="open_book">খোলা বই</option>
                                            <option value="feather_quill">পালকের কলম</option>
                                            <option value="geometric_star">আট কোণা তারা</option>
                                            <option value="none">কিছু না</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <div class="form-check form-switch mt-2">
                                            <input class="form-check-input" type="checkbox" id="studio-show-publisher-badge" checked onchange="renderStudioCanvas()">
                                            <label class="form-check-label small fw-semibold" for="studio-show-publisher-badge">প্রকাশনীর চিহ্ন দেখান</label>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <div class="form-check form-switch mt-2">
                                            <input class="form-check-input" type="checkbox" id="studio-show-footer-brand" checked onchange="renderStudioCanvas()">
                                            <label class="form-check-label small fw-semibold" for="studio-show-footer-brand">নিচে প্রকাশনীর নাম দেখান</label>
                                        </div>
                                    </div>
                                </div>

                                {{-- Custom Text Override (Optional) --}}
                                <div class="p-3 bg-light rounded-3 border">
                                    <label class="fw-bold text-dark small mb-2 d-block">অন্য নাম ও লেখক (ঐচ্ছিক)</label>
                                    <div class="row g-2">
                                        <div class="col-12">
                                            <input type="text" id="studio-custom-title" class="form-control form-control-sm" placeholder="অন্য নাম (খালি থাকলে ফরমেরটাই)" oninput="renderStudioCanvas()">
                                        </div>
                                        <div class="col-12">
                                            <input type="text" id="studio-custom-author" class="form-control form-control-sm" placeholder="অন্য লেখকের নাম (খালি থাকলে ফরমেরটাই)" oninput="renderStudioCanvas()">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Right Live Preview & Action Panel --}}
                    <div class="col-12 col-lg-5 p-4 bg-light d-flex flex-column align-items-center justify-content-between overflow-y-auto" style="max-height: 78vh;">
                        <div class="w-100 text-center mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="badge bg-dark px-2.5 py-1 text-uppercase fw-semibold" style="font-size: 12px; letter-spacing: 0.5px;">প্রচ্ছদ (২:৩ মাপ)</span>
                                <div class="btn-group btn-group-sm" role="group">
                                    <button type="button" class="btn btn-outline-secondary active btn-xs px-2.5 py-0.5" id="studioView2dBtn" onclick="switchStudioPreviewMode('2d')">সমতল</button>
                                    <button type="button" class="btn btn-outline-secondary btn-xs px-2.5 py-0.5" id="studioView3dBtn" onclick="switchStudioPreviewMode('3d')">বইয়ের মতো</button>
                                </div>
                            </div>

                            {{-- 2D Canvas Container --}}
                            <div id="studio2dPreviewWrap" class="d-flex justify-content-center">
                                <div class="shadow-lg rounded-3 overflow-hidden border border-2 border-white" style="width: 250px; height: 375px; position: relative;">
                                    <canvas id="studioCoverCanvas" width="600" height="900" style="width: 100%; height: 100%; object-fit: cover; display: block;"></canvas>
                                </div>
                            </div>

                            {{-- 3D Mockup Container --}}
                            <div id="studio3dPreviewWrap" class="d-none justify-content-center py-2">
                                <div class="book-mockup-3d-wrap">
                                    <div class="book-mockup-3d position-relative mx-auto" style="width: 190px; height: 285px;">
                                        <img id="studio3dMockupImg" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="3D Cover" class="w-100 h-100 object-fit-cover rounded-end shadow-lg">
                                    </div>
                                </div>
                            </div>

                            <div class="text-muted small mt-2" style="font-size: 12px;">
                                কোন ধরনের ফাইল: <strong>WebP (600 × 900 px)</strong> • পরিষ্কার ছাপা
                            </div>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="w-100 pt-3 border-top">
                            <div class="d-grid gap-2">
                                <button type="button" class="btn btn-success btn-md rounded-pill fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2 py-2" onclick="applyStudioCoverToForm()">
                                    <i class="fa-solid fa-check"></i>
                                    <span>এই প্রচ্ছদ বসান</span>
                                </button>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-dark btn-sm rounded-pill fw-semibold flex-grow-1" onclick="downloadStudioCover()">
                                        <i class="fa-solid fa-download me-1"></i> প্রচ্ছদ নামান (WebP)
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">
                                        বাতিল
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<link rel="stylesheet" href="{{ asset('css/extracted/admin-content-book_cover_studio_modal.css') }}">

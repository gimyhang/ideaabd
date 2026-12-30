@extends('layouts.admin')

@section('title', 'মিডিয়া')
@section('heading', 'মিডিয়া')

@section('breadcrumb')
    <li class="breadcrumb-item active">মিডিয়া</li>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-media.css') }}?v={{ @filemtime(public_path('css/admin-media.css')) }}">
@endpush

@section('content')
<div class="md" id="mdApp"
     data-items="{{ route('admin.media.items') }}"
     data-unused="{{ route('admin.media.unused') }}"
     data-cards="{{ route('admin.media.refresh-cards') }}"
     data-upload="{{ route('admin.media.upload') }}"
     data-bulk="{{ route('admin.media.bulk-action') }}"
     data-save="{{ route('admin.media.save-customized') }}"
     data-rename="{{ route('admin.media.rename') }}"
     data-zip="{{ route('admin.media.download-zip') }}"
     data-replace="{{ route('admin.media.replace') }}"
     data-gd="{{ $gd ? 1 : 0 }}" data-zip-ok="{{ $zip ? 1 : 0 }}">

    {{-- Overview --}}
    <section class="md-hero">
        <div class="md-hero-main">
            <div class="md-hero-title">
                <div>
                    <h2>ছবি ও ফাইল</h2>
                    <p><span data-stat="count">—</span> টি ছবি · <span data-stat="bytes">—</span></p>
                </div>
            </div>
            <div class="md-actions">
                <div class="dropdown">
                    <button type="button" class="md-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-wand-magic-sparkles"></i><span>সরঞ্জাম</span><i class="fa-solid fa-chevron-down md-caret"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end md-menu">
                        <li><button type="button" class="dropdown-item" data-tool="webp" @unless($gd) disabled @endunless><i class="fa-solid fa-bolt"></i><span><b>WebP</b><small>JPG/PNG হালকা করুন</small></span></button></li>
                        <li><button type="button" class="dropdown-item" data-tool="optimize" @unless($gd) disabled @endunless><i class="fa-solid fa-gauge-high"></i><span><b>ছোট করুন</b><small>ভারী ছবি হালকা করুন</small></span></button></li>
                        <li><button type="button" class="dropdown-item" data-tool="unused"><i class="fa-solid fa-broom"></i><span><b>ব্যবহার হয়নি</b><small>যে ফাইল কোথাও লাগে না খুঁজুন</small></span></button></li>
                    </ul>
                </div>
                <button type="button" class="md-btn is-primary" data-open-upload><i class="fa-solid fa-cloud-arrow-up"></i><span>আপলোড</span></button>
            </div>
        </div>

        <div class="md-kpis">
            <div class="md-kpi">
                <div class="md-ring" data-webp-ring style="--p: 0">
                    <svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="18" class="md-ring-track"/><circle cx="22" cy="22" r="18" class="md-ring-value" pathLength="100" stroke-dasharray="0 100"/></svg>
                    <b data-stat="webp_pct">0</b>
                </div>
                <div><strong>WebP</strong><span>of JPG/PNG/WebP</span></div>
            </div>
            <button type="button" class="md-kpi is-link" data-quick-usage="heavy">
                <i class="fa-solid fa-weight-hanging is-amber"></i>
                <div><strong data-stat="heavy">0</strong><span>ভারী (200 KB+)</span></div>
            </button>
            <button type="button" class="md-kpi is-link" data-quick-usage="unused">
                <i class="fa-solid fa-link-slash is-red"></i>
                <div><strong data-stat="unused">0</strong><span>ব্যবহার হয়নি</span></div>
            </button>
            <div class="md-kpi">
                <i class="fa-solid fa-shapes is-blue"></i>
                <div><strong data-stat="formats">—</strong><span>ফাইলের ধরন</span></div>
            </div>
        </div>

        <div class="md-storage" aria-label="ফোল্ডার ধরে জায়গা">
            <div class="md-storage-bar" id="mdStorageBar"></div>
        </div>
    </section>

    {{-- Folders --}}
    <nav class="md-folders" id="mdFolders" aria-label="ফোল্ডার">
        <button type="button" class="md-folder is-on" data-folder="all" style="--c:#0f172a"><i class="fa-solid fa-layer-group"></i><span>সব</span><b data-folder-count="all">0</b></button>
        @foreach($folders as $f)
            <button type="button" class="md-folder" data-folder="{{ $f['key'] }}" style="--c: {{ $f['color'] }}"><i class="fa-solid {{ $f['icon'] }}"></i><span>{{ $f['label'] }}</span><b data-folder-count="{{ $f['key'] }}">0</b></button>
        @endforeach
    </nav>

    {{-- Toolbar --}}
    <div class="md-toolbar">
        <label class="md-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" id="mdSearch" placeholder="নাম, বই বা লেখক দিয়ে খুঁজুন…" autocomplete="off">
            <kbd>/</kbd>
        </label>
        <div class="md-selects">
            <select id="mdFormat" class="md-select" aria-label="ধরন">
                <option value="all">সব ধরন</option>
                @foreach(['webp' => 'WebP', 'jpg' => 'JPG', 'png' => 'PNG', 'svg' => 'SVG', 'gif' => 'GIF', 'avif' => 'AVIF', 'ico' => 'ICO'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
            <select id="mdShape" class="md-select" aria-label="আকার">
                <option value="all">সব আকার</option>
                <option value="portrait">খাড়া</option>
                <option value="square">চারকোনা</option>
                <option value="wide">চওড়া</option>
                <option value="small">ছোট</option>
            </select>
            <select id="mdUsage" class="md-select" aria-label="ব্যবহার করুন">
                <option value="all">সব ব্যবহার</option>
                <option value="used">ব্যবহারে আছে</option>
                <option value="unused">ব্যবহার হয়নি</option>
                <option value="heavy">ভারী</option>
            </select>
            <select id="mdSort" class="md-select" aria-label="সাজান">
                <option value="latest">নতুন আগে</option>
                <option value="oldest">পুরোনো আগে</option>
                <option value="largest">সবচেয়ে বড়</option>
                <option value="smallest">সবচেয়ে ছোট</option>
                <option value="name">নাম</option>
            </select>
        </div>
        <div class="md-seg" role="group" aria-label="দেখুন">
            <button type="button" data-view="grid" class="is-on" title="ছক"><i class="fa-solid fa-grip"></i></button>
            <button type="button" data-view="list" title="তালিকা"><i class="fa-solid fa-list"></i></button>
        </div>
    </div>

    <div class="md-resultbar">
        <label class="md-check"><input type="checkbox" id="mdCheckPage"><span></span></label>
        <span id="mdResultText">আসছে…</span>
        <button type="button" class="md-linkbtn" id="mdClearFilters" hidden>বাছাই মুছুন</button>
    </div>

    <div class="md-grid" id="mdGrid" aria-live="polite"></div>
    <div class="md-more" id="mdMore" hidden><button type="button" class="md-btn" id="mdMoreBtn"><span>আরও দেখুন</span></button></div>

    {{-- Selection bar --}}
    <div class="md-selbar" id="mdSelbar" hidden>
        <div class="md-selbar-info">
            <b id="mdSelCount">0</b> বাছাই করা
            <button type="button" class="md-linkbtn" id="mdSelAll">সব বাছুন <span id="mdSelAllCount"></span></button>
        </div>
        <div class="md-selbar-acts">
            <button type="button" class="md-icon" data-bulk="copy" title="লিংকগুলো কপি"><i class="fa-regular fa-copy"></i></button>
            <button type="button" class="md-icon" data-bulk="zip" title="ZIP নামান" @unless($zip) hidden @endunless><i class="fa-solid fa-file-zipper"></i></button>
            @if($gd)
                <button type="button" class="md-icon" data-bulk="webp" title="WebP বানান"><i class="fa-solid fa-bolt"></i></button>
                <button type="button" class="md-icon" data-bulk="optimize" title="ছোট করুন"><i class="fa-solid fa-gauge-high"></i></button>
            @endif
            <div class="dropup">
                <button type="button" class="md-icon" data-bs-toggle="dropdown" title="অন্য ফোল্ডারে নিন"><i class="fa-solid fa-folder-tree"></i></button>
                <ul class="dropdown-menu md-menu">
                    @foreach($folders as $f)<li><button type="button" class="dropdown-item" data-move="{{ $f['key'] }}"><i class="fa-solid {{ $f['icon'] }}" style="color: {{ $f['color'] }}"></i><span>{{ $f['label'] }}</span></button></li>@endforeach
                </ul>
            </div>
            <button type="button" class="md-icon is-danger" data-bulk="delete" title="মুছুন"><i class="fa-regular fa-trash-can"></i></button>
            <span class="md-selbar-sep"></span>
            <button type="button" class="md-icon" data-bulk="clear" title="বাছাই তুলে নিন"><i class="fa-solid fa-xmark"></i></button>
        </div>
    </div>
</div>

{{-- Details drawer --}}
<div class="offcanvas offcanvas-end md-drawer" tabindex="-1" id="mdDrawer" aria-labelledby="mdDrawerTitle">
    <div class="md-drawer-head">
        <button type="button" class="md-icon" data-nav="-1" title="আগের (←)"><i class="fa-solid fa-chevron-left"></i></button>
        <button type="button" class="md-icon" data-nav="1" title="পরের (→)"><i class="fa-solid fa-chevron-right"></i></button>
        <h5 id="mdDrawerTitle" class="md-drawer-title">বিস্তারিত</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="বন্ধ করুন"></button>
    </div>
    <div class="md-drawer-body" id="mdDrawerBody"></div>
</div>

{{-- Upload --}}
<div class="modal fade" id="mdUpload" tabindex="-1" aria-labelledby="mdUploadTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content md-modal">
            <div class="md-modal-head">
                <div><h5 id="mdUploadTitle">আপলোড</h5><p>ছবি ছাড়ুন, বাছুন বা পেস্ট করুন। নিজে নিজে ছোট ও হালকা হবে।</p></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="md-modal-body">
                <label class="md-drop" id="mdDrop">
                    <input type="file" id="mdFiles" multiple accept="image/*" hidden>
                    <i class="fa-solid fa-images"></i>
                    <strong>ছবি এখানে ছাড়ুন অথবা <u>বাছুন</u></strong>
                    <span>JPG, PNG, WebP, SVG বা GIF, প্রতিটি সর্বোচ্চ ১০ এমবি। Ctrl+V দিয়েও ছবি বসানো যায়।</span>
                </label>
                <div class="md-upload-opts">
                    <label class="md-field"><span>ফোল্ডার</span>
                        <select id="mdUpFolder" class="md-select">
                            @foreach($folders as $f)<option value="{{ $f['key'] }}" data-max="{{ $f['max'] }}" @selected($f['key'] === 'uploads')>{{ $f['label'] }}</option>@endforeach
                        </select>
                    </label>
                    <label class="md-field"><span>সর্বোচ্চ মাপ</span>
                        <select id="mdUpMax" class="md-select">
                            <option value="">ফোল্ডারের সাধারণ মাপ</option>
                            @foreach([400, 600, 800, 1000, 1200, 1600, 1920] as $px)<option value="{{ $px }}">{{ $px }} px</option>@endforeach
                            <option value="0">আসলটি রাখুন</option>
                        </select>
                    </label>
                    <label class="md-switch"><input type="checkbox" id="mdUpWebp" @checked($gd) @disabled(!$gd)><span></span><b>WebP হিসেবে রাখুন</b></label>
                </div>
                <div class="md-queue" id="mdQueue"></div>
            </div>
            <div class="md-modal-foot">
                <span class="md-foot-note" id="mdQueueNote"></span>
                <button type="button" class="md-btn" data-bs-dismiss="modal">বন্ধ করুন</button>
                <button type="button" class="md-btn is-primary" id="mdUpStart" disabled><i class="fa-solid fa-upload"></i><span>আপলোড</span></button>
            </div>
        </div>
    </div>
</div>

{{-- Editor --}}
<div class="modal fade" id="mdEditor" tabindex="-1" aria-labelledby="mdEditorTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content md-modal">
            <div class="md-modal-head">
                <div><h5 id="mdEditorTitle">সম্পাদনা</h5><p id="mdEdMeta">—</p></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="md-editor">
                <div class="md-stage"><canvas id="mdCanvas"></canvas></div>
                <div class="md-panel">
                    <div class="md-group">
                        <h6>ছাঁটুন</h6>
                        <div class="md-chips" id="mdEdRatio">
                            @foreach(['0' => 'মূল লেখা', '1' => '1:1', '0.6667' => '2:3', '0.75' => '3:4', '1.3333' => '4:3', '1.7778' => '16:9', '3' => '3:1'] as $v => $l)
                                <button type="button" data-ratio="{{ $v }}" class="{{ $v === '0' ? 'is-on' : '' }}">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="md-group">
                        <h6>ঘোরান</h6>
                        <div class="md-chips">
                            <button type="button" data-turn="-90" title="বাঁয়ে ঘোরান"><i class="fa-solid fa-rotate-left"></i></button>
                            <button type="button" data-turn="90" title="ডানে ঘোরান"><i class="fa-solid fa-rotate-right"></i></button>
                            <button type="button" data-flip="x" title="আড়াআড়ি উল্টান"><i class="fa-solid fa-left-right"></i></button>
                            <button type="button" data-flip="y" title="খাড়াখাড়ি উল্টান"><i class="fa-solid fa-up-down"></i></button>
                        </div>
                    </div>
                    <div class="md-group">
                        <h6>আলো-রঙ <button type="button" class="md-linkbtn" id="mdEdResetTone">মুছে দিন</button></h6>
                        @foreach(['brightness' => 'Brightness', 'contrast' => 'Contrast', 'saturate' => 'রঙ'] as $k => $l)
                            <label class="md-range"><span>{{ $l }}</span><input type="range" min="40" max="160" value="100" data-tone="{{ $k }}"><b>100%</b></label>
                        @endforeach
                    </div>
                    <div class="md-group">
                        <h6>মাপ</h6>
                        <div class="md-size">
                            <label class="md-field"><span>প্রস্থ</span><input type="number" id="mdEdW" min="16" max="4000"></label>
                            <i class="fa-solid fa-xmark"></i>
                            <label class="md-field"><span>উচ্চতা</span><input type="number" id="mdEdH" readonly></label>
                        </div>
                    </div>
                    <div class="md-group">
                        <h6>জলছাপ</h6>
                        <input type="text" id="mdEdMark" class="md-input" maxlength="60" placeholder="© ideaabd.com">
                        <div class="md-size">
                            <select id="mdEdMarkPos" class="md-select">
                                <option value="br">নিচে ডানে</option><option value="bl">নিচে বাঁয়ে</option><option value="c">মাঝখানে</option><option value="tr">উপরে ডানে</option>
                            </select>
                            <label class="md-range is-compact"><input type="range" min="15" max="100" value="60" id="mdEdMarkOp"><b>60%</b></label>
                        </div>
                    </div>
                    <div class="md-group">
                        <h6>সংরক্ষণ</h6>
                        <div class="md-size">
                            <select id="mdEdFormat" class="md-select"><option value="webp">WebP</option><option value="jpg">JPG</option><option value="png">PNG</option></select>
                            <label class="md-range is-compact"><input type="range" min="40" max="100" value="85" id="mdEdQuality"><b>85</b></label>
                        </div>
                        <div class="md-size">
                            <input type="text" id="mdEdName" class="md-input" maxlength="80" placeholder="file-name">
                            <select id="mdEdFolder" class="md-select">@foreach($folders as $f)<option value="{{ $f['key'] }}">{{ $f['label'] }}</option>@endforeach</select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="md-modal-foot">
                <span class="md-foot-note" id="mdEdOut"></span>
                <button type="button" class="md-btn is-danger-soft" id="mdEdOverwrite" title="আসলটা বদলান — লিংক একই থাকবে"><i class="fa-solid fa-floppy-disk"></i><span>আগেরটার ওপর লিখুন</span></button>
                <button type="button" class="md-btn is-primary" id="mdEdCopy"><i class="fa-solid fa-copy"></i><span>কপি রাখুন</span></button>
            </div>
        </div>
    </div>
</div>

{{-- Tools (WebP / Optimize / Unused) --}}
<div class="modal fade" id="mdTool" tabindex="-1" aria-labelledby="mdToolTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content md-modal">
            <div class="md-modal-head">
                <span class="md-modal-icon" id="mdToolIcon"><i class="fa-solid fa-bolt"></i></span>
                <div><h5 id="mdToolTitle">কাজ</h5><p id="mdToolSub"></p></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="md-modal-body" id="mdToolBody"></div>
            <div class="md-modal-foot">
                <span class="md-foot-note" id="mdToolNote"></span>
                <button type="button" class="md-btn" data-bs-dismiss="modal">বন্ধ করুন</button>
                <button type="button" class="md-btn is-primary" id="mdToolRun"><span>শুরু</span></button>
            </div>
        </div>
    </div>
</div>

<input type="file" id="mdReplaceInput" accept="image/*" hidden>
<div class="md-dropzone-overlay" id="mdOverlay" hidden><div><i class="fa-solid fa-cloud-arrow-up"></i><strong>ছেড়ে দিলেই উঠবে</strong></div></div>
<div class="md-toast" id="mdToast" role="status" hidden></div>

<script type="application/json" id="mdFoldersData">@json($folders)</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin-media.js') }}?v={{ @filemtime(public_path('js/admin-media.js')) }}" defer></script>
@endpush

{{-- ═══════════════════════════════════════════════════════════════════════════ --}}
{{-- ULTRA-MODERN DYNAMIC BOOK SPECIFICATION & CATALOG FORM                     --}}
{{-- ═══════════════════════════════════════════════════════════════════════════ --}}

{{-- STYLES: DEDICATED MODERN AESTHETICS & RESPONSIVE BEHAVIOR --}}
{{-- shared book-form design (cards, tables, price table) — also used by Quick Add --}}
<script src="{{ asset('js/book-price-grid.js') }}?v={{ @filemtime(public_path('js/book-price-grid.js')) ?: 1 }}" defer></script>
<style>
/* Modern Document Sheet */
.a4-doc-sheet {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.05), 0 2px 6px -1px rgba(0, 0, 0, 0.03);
    position: relative;
    overflow: hidden;
    transition: box-shadow 0.2s ease;
}
.a4-doc-sheet:hover {
    box-shadow: 0 8px 30px -4px rgba(0, 0, 0, 0.07);
}
.a4-doc-header {
    background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
    border-bottom: 1px solid #e2e8f0;
    padding: 14px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.a4-doc-section {
    border-bottom: 1px solid #f1f5f9;
    padding: 20px;
    scroll-margin-top: 75px;
}
.a4-doc-section:last-child {
    border-bottom: none;
}
.a4-doc-section-title {
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    color: #1e293b;
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.a4-field-label {
    font-size: 11.5px;
    font-weight: 700;
    color: #475569;
    margin-bottom: 5px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    letter-spacing: 0.2px;
}

/* Quick Jump Horizontal Navigation Bar */
.a4-section-nav {
    background: #ffffff;
    border-bottom: 1px solid #e2e8f0;
    padding: 8px 16px;
    overflow-x: auto;
    white-space: nowrap;
    scrollbar-width: thin;
    display: flex;
    align-items: center;
    gap: 6px;
}
.a4-section-nav::-webkit-scrollbar {
    height: 4px;
}
.a4-section-nav::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 4px;
}
.a4-nav-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    font-size: 11.5px;
    font-weight: 600;
    color: #64748b;
    border-radius: 20px;
    text-decoration: none;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    transition: all 0.2s ease;
}
.a4-nav-tab:hover, .a4-nav-tab.active {
    background: #eff6ff;
    color: #2563eb;
    border-color: #bfdbfe;
    box-shadow: 0 1px 3px rgba(37, 99, 235, 0.1);
}

/* Contributor Studio */
.contributor-toolbar {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 8px 12px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 12px;
}
/* Sharp, Modern Contributor Matrix Table */
.contributor-matrix-table {
    border-radius: 12px;
    overflow: hidden;
    border: 1.5px solid #cbd5e1;
    background: #ffffff;
    box-shadow: 0 2px 8px -2px rgba(0, 0, 0, 0.05);
}
.contributor-matrix-table table {
    border-collapse: separate;
    border-spacing: 0;
    width: 100%;
}
.contributor-matrix-table thead th {
    background: #f1f5f9;
    color: #1e293b;
    font-weight: 700;
    font-size: 11.5px;
    letter-spacing: 0.5px;
    padding: 11px 14px;
    border-bottom: 2px solid #cbd5e1;
    border-right: 1px solid #e2e8f0;
}
.contributor-matrix-table thead th:last-child {
    border-right: none;
}
.contributor-matrix-row {
    transition: background-color 0.15s ease;
}
.contributor-matrix-row:hover {
    background-color: #f8fafc;
}
.contributor-matrix-row td {
    padding: 10px 12px;
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #f1f5f9;
    vertical-align: middle;
}
.contributor-matrix-row td:last-child {
    border-right: none;
}
.contributor-matrix-row:last-child td {
    border-bottom: none;
}

/* Spacious, High-Comfort Inputs */
.contributor-input {
    height: 40px !important;
    border-radius: 8px !important;
    border: 1.5px solid #cbd5e1 !important;
    font-size: 13px !important;
    font-weight: 500 !important;
    padding: 8px 12px !important;
    background-color: #ffffff;
    transition: all 0.15s ease;
}
.contributor-input:focus {
    border-color: #2563eb !important;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15) !important;
    outline: none;
}
.contributor-select {
    height: 40px !important;
    border-radius: 8px !important;
    border: 1.5px solid #cbd5e1 !important;
    font-size: 12.5px !important;
    font-weight: 500 !important;
    padding: 8px 12px !important;
    background-color: #f8fafc;
    transition: all 0.15s ease;
}
.contributor-select:focus {
    border-color: #2563eb !important;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15) !important;
    background-color: #ffffff;
    outline: none;
}

.role-badge-author { background: #eff6ff; color: #1d4ed8; border: 1.5px solid #bfdbfe; font-weight: 700; }
.role-badge-translator { background: #ecfeff; color: #0e7490; border: 1.5px solid #a5f3fc; font-weight: 700; }
.role-badge-editor { background: #f5f3ff; color: #6d28d9; border: 1.5px solid #ddd6fe; font-weight: 700; }
.role-badge-rewriter { background: #fffbeb; color: #b45309; border: 1.5px solid #fde68a; font-weight: 700; }
.role-badge-cover { background: #fdf2f8; color: #be185d; border: 1.5px solid #fbcfe8; font-weight: 700; }

.contributor-byline-strip {
    background: linear-gradient(90deg, #f8fafc 0%, #f1f5f9 100%);
    border: 1.5px dashed #cbd5e1;
    border-radius: 10px;
    padding: 10px 14px;
}

/* Pricing Matrix Engine */
.a4-pricing-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px;
}
.pricing-metric-pill {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 6px 10px;
}
.btn-xs {
    font-size: 11px !important;
    padding: 4px 10px !important;
    line-height: 1.35 !important;
    border-radius: 20px !important;
    font-weight: 600 !important;
    transition: all 0.16s cubic-bezier(0.16, 1, 0.3, 1) !important;
}
.btn-xs:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
}
.quick-disc-btn {
    font-size: 10.5px !important;
    padding: 3px 8px !important;
    border-radius: 20px !important;
    font-weight: 600 !important;
    transition: all 0.15s ease !important;
}
.quick-disc-btn:hover {
    background-color: #0f172a !important;
    color: #ffffff !important;
    border-color: #0f172a !important;
    transform: translateY(-1px);
}

/* Clean Modern Book Mockup */
.book-mockup-3d-wrap {
    perspective: none !important;
}
.book-mockup-3d {
    width: 142px;
    height: 213px;
    background: #ffffff;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08) !important;
    position: relative;
    transform: none !important;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    overflow: hidden;
}
.book-mockup-3d:hover {
    transform: translateY(-2px) !important;
    box-shadow: 0 8px 22px rgba(15, 23, 42, 0.12) !important;
}
.book-mockup-3d::before,
.book-mockup-3d::after {
    display: none !important;
    content: none !important;
    width: 0 !important;
}

/* Word Counter */
.word-counter-badge {
    font-size: 11px;
    font-weight: 600;
    padding: 3px 9px;
    border-radius: 12px;
    border: 1px solid transparent;
}
.word-counter-badge.safe { background: #dcfce7; color: #15803d; border-color: #86efac; }
.word-counter-badge.warning { background: #fef9c3; color: #a16207; border-color: #fde047; }
.word-counter-badge.danger { background: #fee2e2; color: #b91c1c; border-color: #fca5a5; }
.word-counter-progress {
    height: 4px;
    background: #e2e8f0;
    border-radius: 4px;
    overflow: hidden;
}
.word-counter-progress__bar {
    height: 100%;
    width: 0%;
    background: #22c55e;
    transition: width 0.2s ease, background-color 0.2s ease;
}

/* Dropzone */
.adm-dropzone {
    border: 2px dashed #cbd5e1;
    border-radius: 12px;
    background: #f8fafc;
    padding: 20px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
}
.adm-dropzone:hover, .adm-dropzone.dragover {
    border-color: #3b82f6;
    background: #eff6ff;
}

/* Mobile Sticky Action Bar */
.adm-mobile-sticky-bar {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: rgba(255, 255, 255, 0.94);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-top: 1px solid #e2e8f0;
    padding: 10px 16px;
    z-index: 1040;
    box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.08);
}

/* Responsive Multi-Device & Mobile Cards */
@media (max-width: 767.98px) {
    .a4-doc-sheet {
        border-radius: 12px;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.05);
    }
    .a4-doc-header {
        padding: 12px 14px;
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }
    .a4-doc-section {
        padding: 14px;
    }
    .a4-section-nav {
        padding: 6px 10px;
        -webkit-overflow-scrolling: touch;
    }
    .a4-nav-tab {
        padding: 5px 10px;
        font-size: 11px;
    }
    .contributor-matrix-table {
        border: none !important;
        background: transparent !important;
        box-shadow: none !important;
        overflow: visible !important;
    }
    .contributor-matrix-table .table-responsive {
        overflow: visible !important;
    }
    #authorshipCreditsTable thead {
        display: none !important;
    }
    #authorshipCreditsTable, 
    #authorshipCreditsTable tbody, 
    #authorshipCreditsTable tr.contributor-matrix-row {
        display: block !important;
        width: 100% !important;
    }
    #authorshipCreditsTable tr.contributor-matrix-row {
        background: #ffffff !important;
        border: 1.5px solid #cbd5e1 !important;
        border-radius: 12px !important;
        padding: 14px !important;
        margin-bottom: 12px !important;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04) !important;
        position: relative !important;
    }
    #authorshipCreditsTable tr.contributor-matrix-row td {
        display: block !important;
        width: 100% !important;
        padding: 5px 0 !important;
        border: none !important;
    }
    #authorshipCreditsTable tr.contributor-matrix-row td.contributor-col-role {
        display: flex !important;
        align-items: center !important;
        justify-content: flex-start !important;
        margin-bottom: 6px !important;
        padding-right: 44px !important;
    }
    #authorshipCreditsTable tr.contributor-matrix-row td.contributor-col-action {
        position: absolute !important;
        top: 12px !important;
        right: 12px !important;
        width: auto !important;
        padding: 0 !important;
    }
    .contributor-toolbar {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }
    .contributor-toolbar .contributor-role-btns {
        width: 100%;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }
    .contributor-toolbar .contributor-role-btns button {
        flex: 1 1 calc(50% - 6px);
        text-align: center;
        justify-content: center;
    }
    .contributor-input, .contributor-select {
        height: 42px !important;
        font-size: 13.5px !important;
    }
}

@media (min-width: 768px) and (max-width: 991.98px) {
    .a4-doc-section {
        padding: 18px;
    }
    .contributor-matrix-table thead th {
        font-size: 11px;
        padding: 9px 10px;
    }
    .contributor-matrix-row td {
        padding: 8px 10px;
    }
}

/* Dark Mode Support */
body.dark-mode .a4-doc-sheet {
    background: #111827;
    border-color: #1f2937;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.4);
}
body.dark-mode .a4-doc-header {
    background: #1a2234;
    border-bottom-color: #1f2937;
}
body.dark-mode .a4-section-nav {
    background: #111827;
    border-bottom-color: #1f2937;
}
body.dark-mode .a4-nav-tab {
    background: #1f2937;
    border-color: #374151;
    color: #94a3b8;
}
body.dark-mode .a4-nav-tab:hover, body.dark-mode .a4-nav-tab.active {
    background: #1e3a8a;
    color: #93c5fd;
    border-color: #3b82f6;
}
body.dark-mode .a4-doc-section {
    border-bottom-color: #1f2937;
}
body.dark-mode .a4-doc-section-title {
    color: #cbd5e1;
}
body.dark-mode .a4-field-label {
    color: #cbd5e1;
}
body.dark-mode .contributor-toolbar {
    background: #1a2234;
    border-color: #1f2937;
}
body.dark-mode .contributor-matrix-table {
    background: #111827;
    border-color: #374151;
}
body.dark-mode .contributor-matrix-table thead th {
    background: #1e293b;
    color: #cbd5e1;
    border-bottom-color: #374151;
    border-right-color: #374151;
}
body.dark-mode .contributor-matrix-row td {
    border-bottom-color: #1f2937;
    border-right-color: #1f2937;
}
body.dark-mode .contributor-matrix-row:hover {
    background-color: #1a2234;
}
body.dark-mode .contributor-input {
    background-color: #1f2937 !important;
    border-color: #374151 !important;
    color: #f8fafc !important;
}
body.dark-mode .contributor-input:focus {
    border-color: #3b82f6 !important;
    background-color: #111827 !important;
}
body.dark-mode .contributor-select {
    background-color: #1e293b !important;
    border-color: #374151 !important;
    color: #f8fafc !important;
}
body.dark-mode .contributor-select:focus {
    border-color: #3b82f6 !important;
    background-color: #111827 !important;
}
body.dark-mode .contributor-byline-strip {
    background: #1a2234;
    border-color: #374151;
}
body.dark-mode .a4-pricing-card {
    background: #1a2234;
    border-color: #1f2937;
}
body.dark-mode .pricing-metric-pill {
    background: #111827;
    border-color: #1f2937;
}
body.dark-mode .adm-dropzone {
    background: #1a2234;
    border-color: #374151;
}
body.dark-mode .adm-mobile-sticky-bar {
    background: rgba(17, 24, 39, 0.94);
    border-top-color: #1f2937;
}

/* ═══ Uniform fields: every box on the form has the same height, border, radius and text size ═══
   One set of tokens; overrides the mixed -sm / -md / theme sizes and the older contributor sizes. */
.a4-doc-sheet {
    --f-h: 38px;          /* one height for every input, select, date and input-group */
    --f-fs: 13.5px;       /* one text size inside boxes */
    --f-px: 11px;         /* inner left/right padding */
    --f-radius: 8px;
    --f-border: #d5dbe5;
    --f-focus: #2563eb;
    --f-bg: #ffffff;
    --f-addon-bg: #f6f8fb;
    --f-ink: #0f172a;
    --f-mute: #64748b;
}
body.dark-mode .a4-doc-sheet {
    --f-border: #334155;
    --f-bg: #0f172a;
    --f-addon-bg: #1e293b;
    --f-ink: #e2e8f0;
    --f-mute: #94a3b8;
}

/* Boxes */
.a4-doc-sheet .form-control:not(textarea):not([type="file"]):not([type="color"]):not([type="range"]),
.a4-doc-sheet .form-select,
.a4-doc-sheet .contributor-input,
.a4-doc-sheet .contributor-select {
    height: var(--f-h) !important;
    min-height: var(--f-h) !important;
    padding: 0 var(--f-px) !important;
    font-size: var(--f-fs) !important;
    font-weight: 500 !important;
    line-height: calc(var(--f-h) - 2px) !important;
    color: var(--f-ink) !important;
    background-color: var(--f-bg) !important;
    border: 1px solid var(--f-border) !important;
    border-radius: var(--f-radius) !important;
    box-shadow: none !important;
}
.a4-doc-sheet .form-select,
.a4-doc-sheet .contributor-select {
    padding-right: 30px !important;
    background-position: right 10px center !important;
    background-size: 12px 9px !important;
}
.a4-doc-sheet textarea.form-control {
    padding: 8px var(--f-px) !important;
    font-size: var(--f-fs) !important;
    line-height: 1.55 !important;
    color: var(--f-ink) !important;
    background-color: var(--f-bg) !important;
    border: 1px solid var(--f-border) !important;
    border-radius: var(--f-radius) !important;
    box-shadow: none !important;
}
.a4-doc-sheet .form-control:focus,
.a4-doc-sheet .form-select:focus,
.a4-doc-sheet .contributor-input:focus,
.a4-doc-sheet .contributor-select:focus {
    border-color: var(--f-focus) !important;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .14) !important;
    outline: 0;
}
.a4-doc-sheet .form-control::placeholder { color: #a0aec0; font-weight: 400; }
.a4-doc-sheet .form-control[readonly],
.a4-doc-sheet .form-control:disabled,
.a4-doc-sheet .form-select:disabled { background-color: var(--f-addon-bg) !important; }
.a4-doc-sheet .is-invalid { border-color: #e11d48 !important; }

/* Input groups (৳ … %, gm, cm, × …): same height, joined edges, quiet add-ons */
.a4-doc-sheet .input-group { flex-wrap: nowrap; }
.a4-doc-sheet .input-group > .form-control,
.a4-doc-sheet .input-group > .form-select { min-width: 0; }
.a4-doc-sheet .input-group-text {
    height: var(--f-h) !important;
    padding: 0 10px !important;
    font-size: 12.5px !important;
    font-weight: 600 !important;
    color: var(--f-mute) !important;
    background: var(--f-addon-bg) !important;
    border: 1px solid var(--f-border) !important;
    border-radius: var(--f-radius);
}
.a4-doc-sheet .input-group > :not(:first-child):not(.dropdown-menu) { border-top-left-radius: 0 !important; border-bottom-left-radius: 0 !important; margin-left: -1px; }
.a4-doc-sheet .input-group > :not(:last-child):not(.dropdown-toggle):not(.dropdown-menu) { border-top-right-radius: 0 !important; border-bottom-right-radius: 0 !important; }
.a4-doc-sheet .input-group > .btn { height: var(--f-h); display: inline-flex; align-items: center; font-size: 12.5px; }

/* Labels: one size, one height, so boxes in a row always line up — even when a label carries a button */
.a4-doc-sheet .a4-field-label,
.a4-doc-sheet .form-label {
    min-height: 22px;
    margin-bottom: 4px !important;
    font-size: 12px !important;
    font-weight: 600 !important;
    color: var(--f-mute);
    letter-spacing: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
}
.a4-doc-sheet .a4-field-label > span:first-child { color: #334155; }
body.dark-mode .a4-doc-sheet .a4-field-label > span:first-child { color: #cbd5e1; }
.a4-doc-sheet .a4-field-label .btn,
.a4-doc-sheet .a4-field-label .badge {
    font-size: 10.5px !important;
    line-height: 1 !important;
    padding: 4px 8px !important;
    height: 20px;
    display: inline-flex;
    align-items: center;
    transform: none !important;
}

/* A label row that also holds a small button (+ Category, New, Auto …) keeps the plain label height */
.a4-doc-sheet .a4-doc-section div:has(> .a4-field-label):not(.row):not([class*="col"]) {
    height: 22px;
    margin-bottom: 4px !important;
    align-items: center;
}
.a4-doc-sheet .a4-doc-section div:has(> .a4-field-label):not(.row):not([class*="col"]) > .a4-field-label { margin-bottom: 0 !important; }
.a4-doc-sheet .a4-doc-section div:has(> .a4-field-label):not(.row):not([class*="col"]) > .btn,
.a4-doc-sheet .a4-doc-section div:has(> .a4-field-label):not(.row):not([class*="col"]) > .badge {
    height: 20px !important;
    padding: 0 8px !important;
    font-size: 10.5px !important;
    line-height: 1 !important;
    display: inline-flex !important;
    align-items: center;
    box-shadow: none !important;
    transform: none !important;
}

/* Grid: the same gap everywhere */
.a4-doc-sheet .a4-doc-section .row { --bs-gutter-x: 14px; --bs-gutter-y: 12px; }

/* Sub-panels (pre-order, pricing): neutral, no colour fill */
.a4-doc-sheet .a4-subpanel,
.a4-doc-sheet .a4-pricing-card {
    padding: 12px;
    background: var(--f-addon-bg);
    border: 1px solid var(--f-border);
    border-radius: 10px;
}

/* Contributor table cells follow the same rhythm */
.a4-doc-sheet .contributor-matrix-table { border: 1px solid var(--f-border); box-shadow: none; border-radius: 10px; }
.a4-doc-sheet .contributor-matrix-table thead th { font-size: 11.5px; padding: 9px 12px; border-bottom: 1px solid var(--f-border); }
.a4-doc-sheet .contributor-matrix-row td { padding: 8px 10px; }

@media (max-width: 767.98px) {
    .a4-doc-sheet { --f-h: 40px; --f-fs: 14px; } /* a little taller for thumbs; still one size */
    .a4-doc-sheet .contributor-input, .a4-doc-sheet .contributor-select { height: var(--f-h) !important; }
}

/* ── One save bar (replaces the second and third Save buttons) ── */
.bf-savebar {
    position: fixed; left: 50%; bottom: 16px; z-index: 1040;
    display: flex; align-items: center; gap: 8px;
    width: min(560px, calc(100vw - 24px)); padding: 8px 8px 8px 16px;
    border: 1px solid #e2e8f0; border-radius: 14px; background: rgba(255, 255, 255, .96);
    backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
    box-shadow: 0 18px 40px -14px rgba(15, 23, 42, .35);
    transform: translate(-50%, calc(100% + 30px)); opacity: 0; pointer-events: none;
    transition: transform .25s cubic-bezier(.2, .8, .2, 1), opacity .2s;
}
.bf-savebar.is-shown { transform: translate(-50%, 0); opacity: 1; pointer-events: auto; }
.bf-savebar__state { display: inline-flex; align-items: center; gap: 8px; min-width: 0; margin-right: auto; font-size: 13px; font-weight: 600; color: #475569; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bf-savebar__dot { flex: 0 0 auto; width: 8px; height: 8px; border-radius: 50%; background: #10b981; position: relative; }
.bf-savebar[data-state="dirty"] .bf-savebar__dot { background: #f59e0b; }
.bf-savebar[data-state="dirty"] .bf-savebar__dot::after { content: ""; position: absolute; inset: -4px; border-radius: 50%; border: 2px solid #f59e0b; animation: bf-pulse 1.6s ease-out infinite; }
.bf-savebar[data-state="dirty"] .bf-savebar__state { color: #92400e; }
.bf-savebar[data-state="saving"] .bf-savebar__dot { background: #3b82f6; }
.bf-savebar__back { display: inline-flex; align-items: center; height: 38px; padding: 0 14px; border-radius: 10px; font-size: 13px; font-weight: 700; color: #334155; text-decoration: none; border: 1px solid #e2e8f0; background: #fff; transition: background .15s; }
.bf-savebar__back:hover { background: #f1f5f9; color: #0f172a; }
.bf-savebar__save { position: relative; height: 38px; padding: 0 22px; border: 0; border-radius: 10px; font-size: 13.5px; font-weight: 800; color: #fff; background: linear-gradient(180deg, #10b981, #059669); box-shadow: 0 1px 2px rgba(5, 150, 105, .4), inset 0 1px 0 rgba(255, 255, 255, .2); cursor: pointer; transition: transform .12s, box-shadow .15s; }
.bf-savebar__save:hover { transform: translateY(-1px); box-shadow: 0 8px 18px -6px rgba(5, 150, 105, .6); }
.bf-savebar__save:active { transform: scale(.97); }
.bf-savebar__save:focus-visible, .bf-savebar__back:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(37, 99, 235, .3); }
.bf-savebar__save.is-busy { color: transparent; pointer-events: none; }
.bf-savebar__save.is-busy::after { content: ""; position: absolute; inset: 0; margin: auto; width: 16px; height: 16px; border-radius: 50%; border: 2px solid rgba(255, 255, 255, .4); border-top-color: #fff; animation: bf-spin .7s linear infinite; }
/* the Save at the top shows the same "unsaved" dot */
.bf-head-save { position: relative; }
.bf-head-save.is-dirty::after { content: ""; position: absolute; top: -3px; right: -3px; width: 10px; height: 10px; border-radius: 50%; background: #f59e0b; border: 2px solid #fff; }
@keyframes bf-pulse { 0% { transform: scale(.5); opacity: .8; } 100% { transform: scale(1.5); opacity: 0; } }
@keyframes bf-spin { to { transform: rotate(360deg); } }
@media (max-width: 991.98px) {
    .bf-savebar { left: 0; right: 0; bottom: 0; width: auto; border-radius: 0; border-width: 1px 0 0; transform: none; opacity: 1; pointer-events: auto; padding-bottom: max(8px, env(safe-area-inset-bottom)); }
    .bf-head-save { display: none !important; }                     /* the bar is the one Save on phones */
    #contentMainForm { padding-bottom: 76px; }
}
body.dark-mode .bf-savebar { background: rgba(17, 24, 39, .96); border-color: #334155; }
body.dark-mode .bf-savebar__state { color: #cbd5e1; }
body.dark-mode .bf-savebar__back { background: #111827; border-color: #334155; color: #e2e8f0; }

/* ── Live check under SKU / Serial ── */
.bf-code-check { display: flex; align-items: center; gap: 6px; min-height: 18px; margin-top: 4px; font-size: 11.5px; font-weight: 600; color: #64748b; }
.bf-code-check:empty { display: none; }
.bf-code-check::before { content: ""; flex: 0 0 auto; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.bf-code-check.is-ok { color: #059669; }
.bf-code-check.is-bad { color: #dc2626; }
.bf-code-check.is-wait { color: #94a3b8; }
.bf-code-check a { color: inherit; text-decoration: underline; }
.bf-code-check button { border: 0; padding: 1px 8px; border-radius: 999px; background: #dc2626; color: #fff; font-size: 11px; font-weight: 700; cursor: pointer; }
.bf-code-check button:hover { background: #b91c1c; }
.bf-code-check button.is-keep { background: #0f766e; }
.bf-code-check button.is-keep:hover { background: #115e59; }
@media (prefers-reduced-motion: reduce) { .bf-savebar, .bf-savebar__save { transition: none; } .bf-savebar__dot::after, .bf-savebar__save.is-busy::after { animation: none !important; } }
</style>
<link rel="stylesheet" href="{{ asset('css/book-form.css') }}?v={{ @filemtime(public_path('css/book-form.css')) ?: 1 }}">

{{-- LEFT COLUMN: A4 SHEET FORM GRID & SPECIFICATIONS --}}
<div class="col-12 col-lg-8">
    <div class="a4-doc-sheet mb-4">
        {{-- A4 Sheet Header --}}
        <div class="a4-doc-header">
            <div class="d-flex align-items-center gap-2">
                <div>
                    <h6 class="fw-bold mb-0 text-dark">Book</h6>
                </div>
            </div>
        </div>

        {{-- QUICK JUMP SECTION NAVIGATION TABS --}}
        <div class="a4-section-nav" id="a4FormNav">
            <a href="#sec-general" class="a4-nav-tab active">General</a>
            <a href="#sec-authorship" class="a4-nav-tab">Authors</a>
            <a href="#sec-format" class="a4-nav-tab">Format</a>
            <a href="#sec-pricing" class="a4-nav-tab">Pricing</a>
            <a href="#sec-classification" class="a4-nav-tab">Classification</a>
            <a href="#sec-barcode" class="a4-nav-tab">Barcode</a>
            <a href="#sec-summary" class="a4-nav-tab">Summary</a>
        </div>

        {{-- SECTION 1: GENERAL SPECIFICATIONS --}}
        <div class="a4-doc-section" id="sec-general">
            <div class="a4-doc-section-title">
                General
            </div>

            <div class="row g-2.5">
                {{-- Product Type * & Order Status * --}}
                <div class="col-12 col-md-6">
                    <label for="f-product_type" class="a4-field-label">
                        <span>Product <span class="text-danger">*</span></span>
                    </label>
                    <select id="f-product_type" name="product_type" class="form-select form-select-sm fw-semibold @error('product_type') is-invalid @enderror">
                        <option value="book" @selected($val('product_type', 'book') === 'book')>Book</option>
                        <option value="stationery" @selected($val('product_type') === 'stationery')>Stationery</option>
                        <option value="islamic_gift" @selected($val('product_type') === 'islamic_gift')>Gift</option>
                        <option value="other" @selected($val('product_type') === 'other')>Other</option>
                    </select>
                    @error('product_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-6 col-md-3">
                    <label for="f-stock_status" class="a4-field-label">
                        <span>Stock <span class="text-danger">*</span></span>
                    </label>
                    @php $rawStock = (string) $val('stock_status', 'in_stock'); $currentStock = \Modules\Book\Models\Book::STOCK_STATUS_ALIASES[$rawStock] ?? $rawStock; @endphp
                    <select id="f-stock_status" name="stock_status" class="form-select form-select-sm fw-semibold @error('stock_status') is-invalid @enderror" onchange="toggleAdminPreOrderFields(this.value)">
                        @foreach(\Modules\Book\Models\Book::STOCK_STATUSES as $statusValue => $statusLabel)
                            <option value="{{ $statusValue }}" @selected($currentStock === $statusValue)>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                    @error('stock_status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-6 col-md-3">
                    <label for="f-stock_quantity" class="a4-field-label">
                        <span>Quantity</span>
                    </label>
                    <input type="number" min="0" step="1" id="f-stock_quantity" name="stock_quantity" inputmode="numeric"
                           value="{{ $val('stock_quantity', $record ? null : 0) }}"
                           class="form-control form-control-sm text-end font-monospace @error('stock_quantity') is-invalid @enderror">
                    @error('stock_quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                {{-- Dynamic Pre-Order Fields --}}
                <div id="adminPreOrderContainer" class="col-12 {{ $val('stock_status') === 'pre_order' ? '' : 'd-none' }}">
                    <div class="a4-subpanel">
                        <div class="row g-2">
                            <div class="col-12 col-md-6">
                                <label for="f-pre_order_release_date" class="a4-field-label">
                                    <span>Delivery</span>
                                </label>
                                <input type="date" id="f-pre_order_release_date" name="pre_order_release_date" 
                                       value="{{ $val('pre_order_release_date') }}" class="form-control form-control-sm">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="f-pre_order_note" class="a4-field-label">
                                    <span>Offer</span>
                                </label>
                                <input type="text" id="f-pre_order_note" name="pre_order_note" 
                                       value="{{ $val('pre_order_note') }}" class="form-control form-control-sm">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Title (BN) * & Title (EN) --}}
                <div class="col-12 col-md-6">
                    <label for="f-title" class="a4-field-label">
                        <span>Title <span class="text-danger">*</span></span>
                    </label>
                    <input type="text" id="f-title" name="title" value="{{ $val('title') }}" required
                           class="form-control form-control-sm fw-semibold @error('title') is-invalid @enderror"
                           oninput="updateLiveMockupCard(); if (typeof generateAutoBookCoverLive === 'function') generateAutoBookCoverLive();">
                    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="f-title_en" class="a4-field-label">
                        <span>English</span>
                    </label>
                    <input type="text" id="f-title_en" name="title_en" value="{{ old('title_en', $record->title_en ?? '') }}"
                           class="form-control form-control-sm @error('title_en') is-invalid @enderror"
                           oninput="updateLiveMockupCard(); if (typeof generateAutoBookCoverLive === 'function') generateAutoBookCoverLive();">
                    @error('title_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                {{-- Subtitle / Tagline --}}
                <div class="col-12">
                    <label for="f-subtitle" class="a4-field-label">
                        <span>Subtitle</span>
                    </label>
                    <input type="text" id="f-subtitle" name="subtitle" value="{{ $val('subtitle') }}"
                           class="form-control form-control-sm @error('subtitle') is-invalid @enderror"
                           oninput="updateLiveMockupCard(); if (typeof generateAutoBookCoverLive === 'function') generateAutoBookCoverLive();">
                    @error('subtitle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- SECTION 2: AUTHORSHIP & CREDITS --}}
        <div class="a4-doc-section" id="sec-authorship">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2.5">
                <div class="d-flex align-items-center gap-2">
                    <div class="a4-doc-section-title mb-0">
                        Authors
                    </div>
                    <span id="contributorLiveCountBadge">
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill small px-3 py-1 fw-bold">
                            Required
                        </span>
                    </span>
                </div>
            </div>

            @php
                $existingAuthors = old('author_names');
                $existingAuthorsEn = old('author_names_en', []);
                $existingAuthorIds = old('author_ids', []);
                if (!is_array($existingAuthors) || empty(array_filter($existingAuthors))) {
                    $existingAuthors = [];
                    $existingAuthorsEn = [];
                    $existingAuthorIds = [];
                    if (isset($record) && $record && method_exists($record, 'authors') && $record->authors && $record->authors->isNotEmpty()) {
                        foreach ($record->authors as $ra) {
                            $existingAuthors[] = $ra->name_bn ?: $ra->name;
                            $existingAuthorsEn[] = $ra->name_en ?: '';
                            $existingAuthorIds[] = $ra->id;
                        }
                    } elseif ($val('author_name')) {
                        $existingAuthors = array_map('trim', explode(',', (string)$val('author_name')));
                        $existingAuthorIds = [(string)($record->author_link_id ?? '')];
                        if (!empty($record->author_link_id)) {
                            $aRec = DB::table('authors')->where('id', $record->author_link_id)->first();
                            $existingAuthorsEn = [$aRec->name_en ?? ''];
                        } else {
                            $existingAuthorsEn = [''];
                        }
                    }
                }
                $primaryAuthId = (string)($existingAuthorIds[0] ?? old('author_link_id', $record->author_link_id ?? ''));
                $primaryAuthName = (string)($existingAuthors[0] ?? ($val('author_name') ?? ''));
                $primaryAuthEn = (string)($existingAuthorsEn[0] ?? '');
                if (empty($primaryAuthName) && !empty($primaryAuthId) && isset($lookups['authors_details'][$primaryAuthId])) {
                    $primaryAuthName = $lookups['authors_details'][$primaryAuthId]['name_bn'] ?: $lookups['authors_details'][$primaryAuthId]['name'];
                    $primaryAuthEn = $lookups['authors_details'][$primaryAuthId]['name_en'] ?? '';
                }
            @endphp

            @php
                $primaryAuthorRole = old('author_role', $record->author_role ?? 'author');
                if (!in_array($primaryAuthorRole, ['author', 'editor', 'translator'], true)) {
                    $primaryAuthorRole = 'author';
                }
            @endphp
            {{-- 1. PRIMARY CONTRIBUTOR (ROLE + DIRECTORY DROPDOWN) --}}
            <div class="p-3 bg-light rounded-3 border mb-3">
                <div class="d-flex align-items-center justify-content-between mb-1.5">
                    <label for="f-author_link_id" class="a4-field-label mb-0">
                        <span class="text-dark fw-bold">Main author <span class="text-danger">*</span></span>
                    </label>
                    <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3 py-1 fw-bold shadow-2xs" data-bs-toggle="modal" data-bs-target="#quickAddAuthorModal" title="Add author into directory">
                        + New Author
                    </button>
                </div>
                <div class="row g-2">
                    <div class="col-12 col-md-4">
                        <select id="f-author_role" name="author_role" class="form-select form-select-sm fw-semibold" onchange="onPrimaryRoleChange(this)">
                            <option value="author" @selected($primaryAuthorRole === 'author')>Author (লেখক)</option>
                            <option value="editor" @selected($primaryAuthorRole === 'editor')>Editor (সম্পাদক)</option>
                            <option value="translator" @selected($primaryAuthorRole === 'translator')>Translator (অনুবাদক)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-8">
                        <select id="f-author_link_id" @if($primaryAuthorRole === 'author') name="author_ids[]" @endif required 
                                class="form-select form-select-sm fw-semibold @error('author_names') is-invalid @enderror" 
                                onchange="onPrimaryAuthorDropdownChange(this)">
                            <option value="">— Select Author / Editor * —</option>
                            @foreach (($lookups['authors_details'] ?? []) as $aId => $aDet)
                                <option value="{{ $aId }}" 
                                        data-name-bn="{{ $aDet['name_bn'] ?: $aDet['name'] }}" 
                                        data-name-en="{{ $aDet['name_en'] ?? '' }}"
                                        @selected((string)$primaryAuthId === (string)$aId)>
                                    {{ $aDet['name'] }} @if(!empty($aDet['name_en'])) ({{ $aDet['name_en'] }}) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <input type="hidden" name="{{ $primaryAuthorRole === 'editor' ? 'editor_names[]' : ($primaryAuthorRole === 'translator' ? 'translator_names[]' : 'author_names[]') }}" id="f-primary_author_name" value="{{ $primaryAuthName }}">
                <input type="hidden" @if($primaryAuthorRole === 'author') name="author_names_en[]" @endif id="f-primary_author_name_en" value="{{ $primaryAuthEn }}">
                <input type="hidden" @if($primaryAuthorRole === 'author') name="author_link_id" @endif id="f-author_link_id_backup" value="{{ $primaryAuthId }}">
                @error('author_names')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                @error('author_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            {{-- Contributor Action Toolbar --}}
            <div class="contributor-toolbar">
                <div class="d-flex flex-wrap align-items-center gap-1.5 contributor-role-btns">
                    <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-3 py-1 fw-semibold shadow-2xs" onclick="addAuthorField()" title="Add co-author">
                        + Co-Author
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-info rounded-pill px-3 py-1 fw-semibold shadow-2xs" onclick="addTranslatorField()" title="Add translator">
                        + Translator
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-3 py-1 fw-semibold shadow-2xs" onclick="addEditorField()" title="Add editor">
                        + Editor
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-warning text-dark rounded-pill px-3 py-1 fw-semibold shadow-2xs" onclick="addRewriterField()" title="Add adapter">
                        + Adapter
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-purple rounded-pill px-3 py-1 fw-semibold shadow-2xs" onclick="addCoverArtistField()" title="Add cover artist" style="color: #7e22ce; border-color: #d8b4fe;">
                        + Artist
                    </button>
                </div>
            </div>

            {{-- Responsive Contributor Table with Sharp Borders & Spacious Inputs --}}
            <div class="table-responsive contributor-matrix-table shadow-xs mb-2">
                <table class="table align-middle mb-0" id="authorshipCreditsTable">
                    <thead>
                        <tr>
                            <th style="width: 14%; min-width: 110px;" class="ps-3">Role</th>
                            <th style="width: 28%; min-width: 160px;">Directory</th>
                            <th style="width: 28%; min-width: 180px;">Name <span class="text-danger">*</span></th>
                            <th style="width: 25%; min-width: 160px;">English</th>
                            <th style="width: 5%; min-width: 44px;" class="text-center pe-3">Action</th>
                        </tr>
                    </thead>
                    <tbody id="authorshipCreditsTableBody">
                        {{-- Additional Co-Authors (Index >= 1) --}}
                        @if(count($existingAuthors) > 1)
                            @foreach(array_slice($existingAuthors, 1, null, true) as $aIdx => $aName)
                                @if(filled($aName))
                                @php 
                                    $aIdVal = $existingAuthorIds[$aIdx] ?? ''; 
                                    $aNameEn = $existingAuthorsEn[$aIdx] ?? '';
                                @endphp
                                <tr class="author-field-row contributor-matrix-row">
                                    <td class="contributor-col-role ps-3 align-middle">
                                        <span class="badge role-badge-author px-2 py-1 rounded-pill small fw-semibold">
                                            Co-Author
                                        </span>
                                    </td>
                                    <td class="contributor-col-dir align-middle">
                                        <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                                        <select name="author_ids[]" class="form-select form-select-sm contributor-select author-directory-select" onchange="onAuthorSelectRowChange(this)">
                                            <option value="">— Directory —</option>
                                            @foreach (($lookups['authors_details'] ?? []) as $aId => $aDet)
                                                <option value="{{ $aId }}" 
                                                        data-name-bn="{{ $aDet['name_bn'] }}" 
                                                        data-name-en="{{ $aDet['name_en'] }}"
                                                        @selected((string)$aIdVal === (string)$aId)>
                                                    {{ $aDet['name'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="contributor-col-bn align-middle">
                                        <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                                        <input type="text" name="author_names[]" class="form-control form-control-sm contributor-input author-name-input" 
                                               value="{{ $aName }}" placeholder="" oninput="onAuthorNameTyped(this)">
                                    </td>
                                    <td class="contributor-col-en align-middle">
                                        <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                                        <input type="text" name="author_names_en[]" class="form-control form-control-sm contributor-input author-name-en-input" 
                                               value="{{ $aNameEn }}" placeholder="" oninput="onAuthorNameTyped(this)">
                                    </td>
                                    <td class="contributor-col-action text-center align-middle pe-3">
                                        <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this); updateLiveMockupCard();" title="Remove">
                                            &times;
                                        </button>
                                    </td>
                                </tr>
                                @endif
                            @endforeach
                        @endif

                        {{-- 2. TRANSLATORS --}}
                        @php
                            $existingTranslators = old('translator_names');
                            if (!is_array($existingTranslators) || empty(array_filter($existingTranslators))) {
                                $existingTranslators = [];
                                if ($val('translator_name')) {
                                    $existingTranslators = array_map('trim', explode(',', (string)$val('translator_name')));
                                }
                            }
                        @endphp
                        @foreach($existingTranslators as $tIdx => $tName)
                            @if(filled($tName))
                            <tr class="translator-field-row contributor-matrix-row">
                                <td class="contributor-col-role ps-3 align-middle">
                                    <span class="badge role-badge-translator px-2 py-1 rounded-pill small fw-semibold">
                                        Translator
                                    </span>
                                </td>
                                <td class="contributor-col-dir align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                                    <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                                        <option value="">— Directory —</option>
                                        @foreach (($lookups['authors_details'] ?? []) as $aId => $aDet)
                                            <option value="{{ $aId }}" data-name-bn="{{ $aDet['name_bn'] }}" data-name-en="{{ $aDet['name_en'] }}">{{ $aDet['name'] }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="contributor-col-bn align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                                    <input type="text" name="translator_names[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                                           value="{{ $tName }}" placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-en align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                                    <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                                           placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-action text-center align-middle pe-3">
                                    <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)" title="Remove">
                                        &times;
                                    </button>
                                </td>
                            </tr>
                            @endif
                        @endforeach

                        {{-- 3. EDITORS --}}
                        @php
                            $existingEditors = old('editor_names');
                            if (!is_array($existingEditors) || empty(array_filter($existingEditors))) {
                                $existingEditors = [];
                                if ($val('editor_name')) {
                                    $existingEditors = array_map('trim', explode(',', (string)$val('editor_name')));
                                }
                            }
                        @endphp
                        @foreach($existingEditors as $eIdx => $eName)
                            @if(filled($eName))
                            <tr class="editor-field-row contributor-matrix-row">
                                <td class="contributor-col-role ps-3 align-middle">
                                    <span class="badge role-badge-editor px-2 py-1 rounded-pill small fw-semibold">
                                        Editor
                                    </span>
                                </td>
                                <td class="contributor-col-dir align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                                    <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                                        <option value="">— Directory —</option>
                                        @foreach (($lookups['authors_details'] ?? []) as $aId => $aDet)
                                            <option value="{{ $aId }}" data-name-bn="{{ $aDet['name_bn'] }}" data-name-en="{{ $aDet['name_en'] }}">{{ $aDet['name'] }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="contributor-col-bn align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                                    <input type="text" name="editor_names[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                                           value="{{ $eName }}" placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-en align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                                    <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                                           placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-action text-center align-middle pe-3">
                                    <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)" title="Remove">
                                        &times;
                                    </button>
                                </td>
                            </tr>
                            @endif
                        @endforeach

                        {{-- 4. ADAPTERS / REWRITERS --}}
                        @php
                            $existingRewriters = old('rewriter_names');
                            if (!is_array($existingRewriters) || empty(array_filter($existingRewriters))) {
                                $existingRewriters = [];
                                if ($val('rewriter_name')) {
                                    $existingRewriters = array_map('trim', explode(',', (string)$val('rewriter_name')));
                                }
                            }
                        @endphp
                        @foreach($existingRewriters as $rIdx => $rName)
                            @if(filled($rName))
                            <tr class="rewriter-field-row contributor-matrix-row">
                                <td class="contributor-col-role ps-3 align-middle">
                                    <span class="badge role-badge-rewriter px-2 py-1 rounded-pill small fw-semibold">
                                        Adapter
                                    </span>
                                </td>
                                <td class="contributor-col-dir align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                                    <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                                        <option value="">— Directory —</option>
                                        @foreach (($lookups['authors_details'] ?? []) as $aId => $aDet)
                                            <option value="{{ $aId }}" data-name-bn="{{ $aDet['name_bn'] }}" data-name-en="{{ $aDet['name_en'] }}">{{ $aDet['name'] }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="contributor-col-bn align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                                    <input type="text" name="rewriter_names[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                                           value="{{ $rName }}" placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-en align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                                    <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                                           placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-action text-center align-middle pe-3">
                                    <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)" title="Remove">
                                        &times;
                                    </button>
                                </td>
                            </tr>
                            @endif
                        @endforeach

                        {{-- 5. COVER ARTISTS --}}
                        @php
                            $existingCovers = old('cover_artists');
                            if (!is_array($existingCovers) || empty(array_filter($existingCovers))) {
                                $existingCovers = [];
                                if ($val('cover_artist')) {
                                    $existingCovers = array_map('trim', explode(',', (string)$val('cover_artist')));
                                }
                            }
                        @endphp
                        @foreach($existingCovers as $cIdx => $cName)
                            @if(filled($cName))
                            <tr class="cover-artist-field-row contributor-matrix-row">
                                <td class="contributor-col-role ps-3 align-middle">
                                    <span class="badge role-badge-cover px-2 py-1 rounded-pill small fw-semibold">
                                        Artist
                                    </span>
                                </td>
                                <td class="contributor-col-dir align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                                    <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                                        <option value="">— Directory —</option>
                                        @foreach (($lookups['authors_details'] ?? []) as $aId => $aDet)
                                            <option value="{{ $aId }}" data-name-bn="{{ $aDet['name_bn'] }}" data-name-en="{{ $aDet['name_en'] }}">{{ $aDet['name'] }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="contributor-col-bn align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                                    <input type="text" name="cover_artists[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                                           value="{{ $cName }}" placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-en align-middle">
                                    <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                                    <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                                           placeholder="" oninput="updateContributorSummary()">
                                </td>
                                <td class="contributor-col-action text-center align-middle pe-3">
                                    <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)">
                                        &times;
                                    </button>
                                </td>
                            </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>

            @error('author_names')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('author_names.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('author_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('translator_names')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('editor_names')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('rewriter_names')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('cover_artists')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        {{-- SECTION 3: FORMAT, BINDING & EDITION --}}
        <div class="a4-doc-section" id="sec-format">
            <div class="a4-doc-section-title">
                Format
            </div>

            <div class="row g-2.5">
                {{-- Language * & Country --}}
                <div class="col-12 col-md-6">
                    <label for="f-language" class="a4-field-label">
                        <span>Language <span class="text-danger">*</span></span>
                    </label>
                    <select id="f-language" name="language" class="form-select form-select-sm @error('language') is-invalid @enderror">
                        @foreach (['Bengali' => 'Bengali', 'English' => 'English', 'Arabic' => 'Arabic', 'Urdu' => 'Urdu', 'Hindi' => 'Hindi', 'Persian' => 'Persian', 'Other' => 'Other'] as $langKey => $langLabel)
                            <option value="{{ $langKey }}" @selected($val('language', 'Bengali') === $langKey)>{{ $langLabel }}</option>
                        @endforeach
                    </select>
                    @error('language')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="f-country" class="a4-field-label">
                        <span>Country</span>
                    </label>
                    <select id="f-country" name="country" class="form-select form-select-sm @error('country') is-invalid @enderror">
                        @foreach (['Bangladesh' => 'Bangladesh', 'India' => 'India', 'Saudi Arabia' => 'Saudi Arabia', 'Egypt' => 'Egypt', 'United Kingdom' => 'United Kingdom', 'United States' => 'United States', 'Other' => 'Other'] as $cKey => $cLabel)
                            <option value="{{ $cKey }}" @selected($val('country', 'Bangladesh') === $cKey)>{{ $cLabel }}</option>
                        @endforeach
                    </select>
                    @error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                {{-- Binding * / Paper Quality / Edition * --}}
                <div class="col-12 col-md-4">
                    <label for="f-cover_type" class="a4-field-label">
                        <span>Binding <span class="text-danger">*</span></span>
                    </label>
                    <select id="f-cover_type" name="cover_type" class="form-select form-select-sm @error('cover_type') is-invalid @enderror" onchange="onCoverTypeDropdownChange(this.value)">
                        <option value="hardcover" @selected($val('cover_type', 'hardcover') === 'hardcover')>Hardcover</option>
                        <option value="paperback" @selected($val('cover_type', 'hardcover') === 'paperback')>Paperback</option>
                        <option value="board_book" @selected($val('cover_type', 'hardcover') === 'board_book')>Board Book</option>
                        <option value="spiral" @selected($val('cover_type', 'hardcover') === 'spiral')>Spiral</option>
                        <option value="both" @selected($val('cover_type', 'hardcover') === 'both')>Both</option>
                    </select>
                    @error('cover_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-4">
                    <label for="f-paper_type" class="a4-field-label">
                        <span>Paper</span>
                    </label>
                    @php
                        $paperNow = trim((string) $val('paper_type', ''));
                        // "NN GSM Offset" is the old name of "NN GSM Off-white" and is matched below; anything else
                        // that is not in the list is kept as its own option instead of silently becoming another paper.
                        $paperKnown = $paperNow === ''
                            || preg_match('/^(50|55|60|65|70|80|100|120) GSM (Off-white|Offset)$/', $paperNow)
                            || preg_match('/^(50|55|60|70) GSM Newsprint$/', $paperNow)
                            || preg_match('/^(100|120|130|150|170|200|250|300) GSM Glossy Paper$/', $paperNow)
                            || in_array($paperNow, ['100 GSM Cream Paper', 'Other'], true);
                    @endphp
                    <select id="f-paper_type" name="paper_type" class="form-select form-select-sm @error('paper_type') is-invalid @enderror">
                        @if (!$paperKnown)
                            <option value="{{ $paperNow }}" selected>{{ $paperNow }}</option>
                        @endif
                        <optgroup label="── Off-white ──">
                            <option value="50 GSM Off-white" @selected($val('paper_type') === '50 GSM Off-white' || $val('paper_type') === '50 GSM Offset')>50 GSM Off-white</option>
                            <option value="55 GSM Off-white" @selected($val('paper_type') === '55 GSM Off-white' || $val('paper_type') === '55 GSM Offset')>55 GSM Off-white</option>
                            <option value="60 GSM Off-white" @selected($val('paper_type') === '60 GSM Off-white' || $val('paper_type') === '60 GSM Offset')>60 GSM Off-white</option>
                            <option value="65 GSM Off-white" @selected($val('paper_type') === '65 GSM Off-white' || $val('paper_type') === '65 GSM Offset')>65 GSM Off-white</option>
                            <option value="70 GSM Off-white" @selected($val('paper_type') === '70 GSM Off-white' || $val('paper_type') === '70 GSM Offset')>70 GSM Off-white</option>
                            <option value="80 GSM Off-white" @selected($val('paper_type', '80 GSM Off-white') === '80 GSM Off-white' || $val('paper_type') === '80 GSM Offset')>80 GSM Off-white</option>
                            <option value="100 GSM Off-white" @selected($val('paper_type') === '100 GSM Off-white' || $val('paper_type') === '100 GSM Offset')>100 GSM Off-white</option>
                            <option value="120 GSM Off-white" @selected($val('paper_type') === '120 GSM Off-white' || $val('paper_type') === '120 GSM Offset')>120 GSM Off-white</option>
                        </optgroup>
                        <optgroup label="── Newsprint ──">
                            <option value="50 GSM Newsprint" @selected($val('paper_type') === '50 GSM Newsprint')>50 GSM Newsprint</option>
                            <option value="55 GSM Newsprint" @selected($val('paper_type') === '55 GSM Newsprint')>55 GSM Newsprint</option>
                            <option value="60 GSM Newsprint" @selected($val('paper_type') === '60 GSM Newsprint')>60 GSM Newsprint</option>
                            <option value="70 GSM Newsprint" @selected($val('paper_type') === '70 GSM Newsprint')>70 GSM Newsprint</option>
                        </optgroup>
                        <optgroup label="── Glossy ──">
                            <option value="100 GSM Glossy Paper" @selected($val('paper_type') === '100 GSM Glossy Paper')>100 GSM Glossy</option>
                            <option value="120 GSM Glossy Paper" @selected($val('paper_type') === '120 GSM Glossy Paper')>120 GSM Glossy</option>
                            <option value="130 GSM Glossy Paper" @selected($val('paper_type') === '130 GSM Glossy Paper')>130 GSM Glossy</option>
                            <option value="150 GSM Glossy Paper" @selected($val('paper_type') === '150 GSM Glossy Paper')>150 GSM Glossy</option>
                            <option value="170 GSM Glossy Paper" @selected($val('paper_type') === '170 GSM Glossy Paper')>170 GSM Glossy</option>
                            <option value="200 GSM Glossy Paper" @selected($val('paper_type') === '200 GSM Glossy Paper')>200 GSM Glossy</option>
                            <option value="250 GSM Glossy Paper" @selected($val('paper_type') === '250 GSM Glossy Paper')>250 GSM Glossy</option>
                            <option value="300 GSM Glossy Paper" @selected($val('paper_type') === '300 GSM Glossy Paper')>300 GSM Glossy</option>
                        </optgroup>
                        <optgroup label="── Other ──">
                            <option value="100 GSM Cream Paper" @selected($val('paper_type') === '100 GSM Cream Paper')>100 GSM Cream Paper</option>
                            <option value="Other" @selected($val('paper_type') === 'Other')>Other</option>
                        </optgroup>
                    </select>
                    @error('paper_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-4">
                    <label for="f-edition" class="a4-field-label">
                        <span>Edition</span>
                    </label>
                    <input type="text" id="f-edition" name="edition" value="{{ $val('edition', '1st Edition ' . date('Y')) }}"
                           class="form-control form-control-sm @error('edition') is-invalid @enderror">
                    <div class="d-flex gap-1 mt-1">
                        <button type="button" class="btn btn-xs btn-light border py-0 px-2 rounded-pill small text-muted" onclick="document.getElementById('f-edition').value = '1st Edition {{ date('Y') }}'">1st</button>
                        <button type="button" class="btn btn-xs btn-light border py-0 px-2 rounded-pill small text-muted" onclick="document.getElementById('f-edition').value = '2nd Edition {{ date('Y') }}'">2nd</button>
                        <button type="button" class="btn btn-xs btn-light border py-0 px-2 rounded-pill small text-muted" onclick="document.getElementById('f-edition').value = 'Revised {{ date('Y') }}'">Revised</button>
                    </div>
                    @error('edition')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- SECTION 4: PRICING — one table, same as Quick Add (admin/books/partials/price-grid) --}}
        @php
            $bindingNow = $val('cover_type', 'hardcover');
            // A hardcover-only book saved before hardcover prices had their own columns keeps its price in `price`.
            $hcFromPb = $bindingNow === 'hardcover' && !(float) $val('hardcover_price');
            $pricingGrid = [
                'binding' => $bindingNow,
                'select' => '#f-cover_type',
                'required' => true,
                'rows' => [
                    'paperback' => [
                        'mrp'  => ['f-price', 'price', $val('price')],
                        'pct'  => ['f-sold_percent', 'sold_percent', ''],
                        'sale' => ['f-discount_price', 'discount_price', $val('discount_price')],
                        'buy'  => ['f-purchase_discount_percent', 'purchase_discount_percent', ''],
                        'cost' => ['f-cost_price', 'cost_price', $bindingNow === 'hardcover' ? '' : $val('cost_price')],
                    ],
                    'hardcover' => [
                        'mrp'  => ['f-hardcover_price', 'hardcover_price', $hcFromPb ? $val('price') : $val('hardcover_price')],
                        'pct'  => ['f-hardcover_sold_percent', 'hardcover_sold_percent', ''],
                        'sale' => ['f-hardcover_discount_price', 'hardcover_discount_price', $hcFromPb ? $val('discount_price') : $val('hardcover_discount_price')],
                        'buy'  => ['f-hardcover_purchase_discount_percent', 'hardcover_purchase_discount_percent', ''],
                        'cost' => ['f-hardcover_cost_price', 'hardcover_cost_price', $val('hardcover_cost_price') ?: ($bindingNow === 'hardcover' ? $val('cost_price') : '')],
                    ],
                ],
            ];
        @endphp
        <div class="a4-doc-section" id="sec-pricing">
            <div class="a4-doc-section-title">Pricing</div>
            @include('admin.books.partials.price-grid', ['grid' => $pricingGrid])
        </div>

        @php
    $currentBoimelaVal = (string)old('ekushey_category', $record->ekushey_category ?? '');
    $curYear = (int)date('Y');
    $boimelaYears = range($curYear + 4, 2020);
    $standardBoimelaKeys = array_map(fn($y) => "boimela_{$y}", $boimelaYears);
    $standardBoimelaKeys[] = 'boimela_pavilion';
    $standardBoimelaKeys[] = 'boimela_previous';
    $isCustomBoimela = !empty($currentBoimelaVal) && !in_array($currentBoimelaVal, $standardBoimelaKeys, true);
@endphp

        {{-- SECTION 5: CLASSIFICATION & IDENTIFIERS --}}
        <div class="a4-doc-section" id="sec-classification">
            <div class="a4-doc-section-title">
                Classification
            </div>

            <div class="row g-2.5">
                {{-- 1. Primary Category * & Subcategory --}}
                <div class="col-12 col-md-6">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="f-category_id" class="a4-field-label mb-0">
                            <span>Category <span class="text-danger">*</span></span>
                        </label>
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill fw-semibold shadow-2xs" 
                                data-bs-toggle="modal" data-bs-target="#quickAddCategoryModal" style="font-size: 11px;">
                            + Category
                        </button>
                    </div>
                    <select id="f-category_id" name="category_id" required 
                            class="form-select form-select-sm fw-semibold @error('category_id') is-invalid @enderror" 
                            onchange="syncCategorySelects(this.value); updateLiveMockupCard();">
                        <option value="">— Select Category —</option>
                        @foreach (($lookups['categories'] ?? []) as $catId => $catLabel)
                            <option value="{{ $catId }}" @selected((string)$val('category_id') === (string)$catId)>{{ $catLabel }}</option>
                        @endforeach
                    </select>
                    @error('category_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="f-sub_category_name" class="a4-field-label mb-1">
                        <span>Subcategory</span>
                    </label>
                    <input type="text" id="f-sub_category_name" name="sub_category_name" 
                           value="{{ old('sub_category_name', $record->sub_category_name ?? '') }}"
                           placeholder="Subcategory"
                           class="form-control form-control-sm"
                           oninput="syncSubCategory(this.value)">
                </div>

                {{-- 2. Genre, Event, Audience Classifications --}}
                <div class="col-12 col-md-4">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="f-genre_category" class="a4-field-label mb-0">
                            <span>Genre</span>
                        </label>
                        <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0 fw-semibold" style="font-size: 10px;" onclick="toggleNewGenre()" aria-controls="newGenreBox" aria-expanded="false" id="newGenreToggle">New</button>
                    </div>
                    <select id="f-genre_category" name="genre_category" class="form-select form-select-sm" onchange="syncGenre(this.value)">
                        <option value="">— Genre —</option>
                        @include('partials.genre-options', ['selected' => old('genre_category', $record->genre_category ?? ''), 'lang' => 'both'])
                    </select>
                    <div id="newGenreBox" class="mt-1" hidden data-url="{{ route('admin.genres.store') }}">
                        <div class="input-group input-group-sm">
                            <input type="text" id="newGenreName" class="form-control" maxlength="150" placeholder="New genre name (Bangla or English)" autocomplete="off" onkeydown="if (event.key === 'Enter') { event.preventDefault(); saveNewGenre(); }">
                            <button type="button" class="btn btn-primary" id="newGenreSave" onclick="saveNewGenre()">Add</button>
                        </div>
                        <div class="small mt-1" id="newGenreMsg" role="status" aria-live="polite"></div>
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <label for="f-ekushey_category" class="a4-field-label mb-1">
                        <span>Event</span>
                    </label>
                    <select id="f-ekushey_category" name="ekushey_category" class="form-select form-select-sm">
                        <option value="">— Event —</option>
                        @if ($isCustomBoimela)
                            {{-- A value saved earlier that is not in the list below: keep it instead of clearing it on save. --}}
                            <option value="{{ $currentBoimelaVal }}" selected>{{ $currentBoimelaVal }}</option>
                        @endif
                        <optgroup label="── Boimela ──">
                            @foreach($boimelaYears as $bYear)
                                <option value="boimela_{{ $bYear }}" @selected($currentBoimelaVal === "boimela_{$bYear}")>Boimela {{ $bYear }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="── Special ──">
                            <option value="boimela_pavilion" @selected($currentBoimelaVal === 'boimela_pavilion')>Pavilion</option>
                            <option value="boimela_previous" @selected($currentBoimelaVal === 'boimela_previous')>Previous</option>
                        </optgroup>
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label for="f-audience_category" class="a4-field-label mb-1">
                        <span>Audience</span>
                    </label>
                    <select id="f-audience_category" name="audience_category" class="form-select form-select-sm" onchange="syncAudience(this.value)">
                        @php
                            $audienceOptions = ['general' => 'General', 'children_5_12' => 'Children (5-12 yrs)', 'teen_13_18' => 'Youth (13-18 yrs)', 'adult' => 'Adult', 'academic' => 'Academic'];
                            $audienceNow = trim((string) old('audience_category', $record->audience_category ?? ''));
                            // Older entries were saved as "General", "Adult" …: match key or label, ignoring case.
                            $audienceKey = collect($audienceOptions)->search(fn ($label, $key) => strcasecmp($key, $audienceNow) === 0 || strcasecmp($label, $audienceNow) === 0);
                        @endphp
                        <option value="">— Audience —</option>
                        @foreach ($audienceOptions as $key => $label)
                            <option value="{{ $key }}" @selected($audienceKey === $key)>{{ $label }}</option>
                        @endforeach
                        @if ($audienceNow !== '' && $audienceKey === false)
                            <option value="{{ $audienceNow }}" selected>{{ $audienceNow }}</option>
                        @endif
                    </select>
                </div>

                {{-- 3. Publisher --}}
                <div class="col-12 col-md-12">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="f-publisher_id" class="a4-field-label mb-0">
                            <span>Publisher <span class="text-danger">*</span></span>
                        </label>
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill fw-semibold shadow-2xs" 
                                data-bs-toggle="modal" data-bs-target="#quickAddPublisherModal" style="font-size: 11px;">
                            + Publisher
                        </button>
                    </div>
                    <select id="f-publisher_id" name="publisher_id" class="form-select form-select-sm @error('publisher_id') is-invalid @enderror" onchange="handlePublisherChange(this.value)">
                        <option value="">— Select Publisher —</option>
                        @foreach (($lookups['publishers'] ?? []) as $pId => $pName)
                            <option value="{{ $pId }}" @selected((string)$val('publisher_id') === (string)$pId)>{{ $pName }}</option>
                        @endforeach
                    </select>
                    @error('publisher_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                {{-- Pages, Weight, Dimensions, Serial --}}
                <div class="col-6 col-md-3">
                    <label for="f-page_count" class="a4-field-label">
                        <span>Pages</span>
                    </label>
                    <input type="number" id="f-page_count" name="page_count" value="{{ $val('page_count') }}" min="0"
                           class="form-control form-control-sm @error('page_count') is-invalid @enderror">
                    @error('page_count')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-6 col-md-3">
                    <label for="f-weight" class="a4-field-label">
                        <span>Weight</span>
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="number" id="f-weight" name="weight" value="{{ $val('weight') }}" min="0"
                               class="form-control @error('weight') is-invalid @enderror">
                        <span class="input-group-text bg-white text-muted">gm</span>
                    </div>
                    @error('weight')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="col-6 col-md-3">
                    <label class="a4-field-label">
                        <span>Dimensions</span>
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="0.1" min="0" id="f-book_height_cm" name="book_height_cm" 
                               value="{{ $val('book_height_cm') }}" class="form-control text-center" title="Height (cm)" oninput="syncBookSizeCombined()">
                        <span class="input-group-text bg-light px-1.5 text-muted">&times;</span>
                        <input type="number" step="0.1" min="0" id="f-book_width_cm" name="book_width_cm" 
                               value="{{ $val('book_width_cm') }}" class="form-control text-center" title="Width (cm)" oninput="syncBookSizeCombined()">
                        <span class="input-group-text bg-white px-1.5 text-muted">cm</span>
                    </div>
                    <input type="hidden" id="f-book_size" name="book_size" value="{{ $val('book_size') }}">
                </div>

                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="f-idea_serial_no" class="a4-field-label mb-0">
                            <span>Serial</span>
                        </label>
                        <button type="button" class="btn btn-xs btn-outline-warning text-dark rounded-pill px-2 py-0 fw-bold shadow-2xs" onclick="generateAutoIdeaSerialForForm()" style="font-size: 10px;" title="Auto generate Idea serial">
                            Auto
                        </button>
                    </div>
                    <input type="text" id="f-idea_serial_no" name="idea_serial_no" value="{{ $val('idea_serial_no') }}" 
                           class="form-control form-control-sm font-monospace fw-semibold @error('idea_serial_no') is-invalid @enderror"
                           oninput="updateLiveBarcodePreview(); updateLiveQrCodePreview();">
                    @error('idea_serial_no')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="bf-code-check" data-code-check="idea_serial_no" aria-live="polite"></div>
                </div>

                <div class="col-12 col-md-4">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label for="f-sku" class="a4-field-label mb-0">
                            <span>SKU</span>
                        </label>
                        <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0 fw-semibold shadow-2xs" onclick="generateAutoGeneralSkuForForm()" style="font-size: 10px;" title="Auto generate SKU">
                            Auto
                        </button>
                    </div>
                    <input type="text" id="f-sku" name="sku" value="{{ $val('sku') }}" 
                           class="form-control form-control-sm font-monospace fw-semibold @error('sku') is-invalid @enderror"
                           oninput="updateLiveBarcodePreview(); updateLiveQrCodePreview();">
                    @error('sku')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="bf-code-check" data-code-check="sku" aria-live="polite"></div>
                </div>

                <div class="col-6 col-md-4">
                    <label for="f-isbn" class="a4-field-label">
                        <span>ISBN</span>
                    </label>
                    <input type="text" id="f-isbn" name="isbn" value="{{ $val('isbn') }}"
                           class="form-control form-control-sm @error('isbn') is-invalid @enderror"
                           oninput="updateLiveBarcodePreview(); updateLiveQrCodePreview();">
                    @error('isbn')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-6 col-md-4">
                    <label for="f-published_at" class="a4-field-label">
                        <span>Date</span>
                    </label>
                    <input type="date" id="f-published_at" name="published_at" value="{{ $val('published_at') ? date('Y-m-d', strtotime((string)$val('published_at'))) : '' }}"
                           class="form-control form-control-sm @error('published_at') is-invalid @enderror">
                    @error('published_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- SECTION 6: BARCODE & QR CODE --}}
        @php
            $bcIn = [
                'sku'     => $val('sku'),
                'isbn'    => $val('isbn'),
                'serial'  => $val('idea_serial_no'),
                'slug'    => $val('slug') ?: ($record->slug ?? ''),
                'book_id' => $record->id ?? null,
            ];
            $bc = \App\Services\BarcodeService::buildCodes($bcIn);
            $bcFormatNames = ['code128' => 'Code 128', 'ean13' => 'EAN-13'];
        @endphp
        <style>
            #sec-barcode .bc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
            @media (max-width: 991.98px) { #sec-barcode .bc-grid { grid-template-columns: minmax(0, 1fr); } }
            #sec-barcode .bc-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; display: flex; flex-direction: column; gap: 10px; min-width: 0; }
            #sec-barcode .bc-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-bottom: 8px; border-bottom: 1px solid #f1f5f9; }
            #sec-barcode .bc-title { font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #334155; }
            #sec-barcode .bc-pill { font-size: 11px; font-weight: 600; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 999px; padding: 1px 9px; }
            #sec-barcode .bc-pill:empty { display: none; }
            #sec-barcode .bc-controls { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
            #sec-barcode .bc-controls label { font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .04em; margin: 0; }
            #sec-barcode .bc-controls select { width: auto; min-width: 210px; max-width: 100%; padding-right: 2rem; font-size: 12px; }
            #sec-barcode .bc-stage { background: #fff; border: 1px dashed #cbd5e1; border-radius: 10px; min-height: 150px; display: flex; align-items: center; justify-content: center; padding: 10px; transition: opacity .15s ease; }
            #sec-barcode .bc-stage svg { display: block; width: 100%; height: auto; max-height: 190px; }
            #sec-barcode .bc-stage.is-qr svg { width: auto; height: 100%; max-width: 100%; max-height: 190px; aspect-ratio: 1; }
            #sec-barcode .bc-stage.is-loading { opacity: .55; }
            #sec-barcode .bc-stage:empty::before { content: 'Nothing to show yet'; font-size: 12px; color: #94a3b8; }
            #sec-barcode .bc-value { font-family: Consolas, Menlo, Monaco, monospace; font-size: 12px; font-weight: 700; color: #0f172a; overflow-wrap: anywhere; }
            #sec-barcode .bc-sub { font-size: 11px; color: #64748b; overflow-wrap: anywhere; }
            #sec-barcode .bc-warn { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; }
            #sec-barcode .bc-warn:empty { display: none; }
            #sec-barcode .bc-warn li { font-size: 11px; line-height: 1.4; color: #92400e; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 4px 8px; }
            #sec-barcode .bc-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: auto; }
            #sec-barcode .bc-actions .btn { font-size: 12px; font-weight: 600; padding: 4px 12px; border-radius: 8px; }
            #sec-barcode .bc-status { font-size: 11px; color: #64748b; min-height: 16px; }
            #sec-barcode .bc-status.is-error { color: #b91c1c; }
        </style>
        <div class="a4-doc-section" id="sec-barcode"
             data-codes-url="{{ route('admin.books.code-preview') }}"
             data-book-id="{{ $record->id ?? '' }}">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="a4-doc-section-title mb-0">Barcode &amp; QR</div>
                <span class="bc-status" id="bcStatus" role="status" aria-live="polite"></span>
            </div>

            <div class="bc-grid">
                {{-- 1. Barcode (Code 128, or EAN-13 when the ISBN is chosen) --}}
                <div class="bc-card" id="bcBarcodeCard" data-value="{{ $bc['barcode']['value'] }}" data-format="{{ $bc['barcode']['format'] }}">
                    <div class="bc-head">
                        <span class="bc-title">Barcode</span>
                        <span class="bc-pill" id="bcFormatPill">{{ $bcFormatNames[$bc['barcode']['format']] ?? '' }}</span>
                    </div>
                    <div class="bc-controls">
                        <label for="bc-source">Encode</label>
                        <select id="bc-source" class="form-select form-select-sm" onchange="refreshBookCodes(true)">
                            <option value="auto">Auto (SKU, ISBN, Serial)</option>
                            <option value="sku">SKU</option>
                            <option value="isbn">ISBN (EAN-13)</option>
                            <option value="serial">Serial</option>
                        </select>
                    </div>
                    <div class="bc-stage" id="barcodeSvgContainer">{!! $bc['barcode']['svg'] !!}</div>
                    <div class="bc-value" id="barcodeValueLabel">{{ $bc['barcode']['value'] }}</div>
                    <ul class="bc-warn" id="bcBarcodeWarnings">
                        @foreach ($bc['barcode']['warnings'] as $w)<li>{{ $w }}</li>@endforeach
                    </ul>
                    <div class="bc-actions">
                        <button type="button" class="btn btn-sm btn-dark" id="bcBarcodePng" onclick="downloadBookCode('barcode', 'png')" @disabled(!$bc['barcode']['svg'])>Download PNG</button>
                        <button type="button" class="btn btn-sm btn-outline-dark" id="bcBarcodeSvg" onclick="downloadBookCode('barcode', 'svg')" @disabled(!$bc['barcode']['svg'])>Download SVG</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="bcBarcodeCopy" onclick="copyBookCode('barcode', this)" @disabled(!$bc['barcode']['svg'])>Copy value</button>
                    </div>
                </div>

                {{-- 2. QR code (always a real, scannable symbol rendered on the server) --}}
                <div class="bc-card" id="bcQrCard" data-payload="{{ $bc['qr']['payload'] }}">
                    <div class="bc-head">
                        <span class="bc-title">QR Code</span>
                        <span class="bc-pill" id="bcQrPill">{{ $bc['qr']['modules'] ? $bc['qr']['modules'] . '×' . $bc['qr']['modules'] : '' }}</span>
                    </div>
                    <div class="bc-controls">
                        <label for="bc-ecc">Error correction</label>
                        <select id="bc-ecc" class="form-select form-select-sm" onchange="refreshBookCodes(true)">
                            <option value="L">Low (7%)</option>
                            <option value="M" selected>Medium (15%)</option>
                            <option value="Q">Quartile (25%)</option>
                            <option value="H">High (30%)</option>
                        </select>
                    </div>
                    <div class="bc-stage is-qr" id="qrSvgContainer">{!! $bc['qr']['svg'] !!}</div>
                    <div>
                        <div class="bc-value" id="qrCodeLabel">{{ $bc['qr']['provisional'] ? 'Expected Book No. ' : 'Book No. ' }}{{ $bc['qr']['number'] }}</div>
                        <div class="bc-sub" id="qrIsbnLabel">ISBN: {{ trim((string) $val('isbn')) ?: '—' }}</div>
                        <div class="bc-sub" id="qrTargetUrlText" title="{{ $bc['qr']['payload'] }}">{{ $bc['qr']['payload'] }}</div>
                    </div>
                    <ul class="bc-warn" id="bcQrWarnings">
                        @foreach ($bc['qr']['warnings'] as $w)<li>{{ $w }}</li>@endforeach
                    </ul>
                    <div class="bc-actions">
                        <button type="button" class="btn btn-sm btn-dark" id="bcQrPng" onclick="downloadBookCode('qr', 'png')" @disabled(!$bc['qr']['svg'] || $bc['qr']['provisional'])>Download PNG</button>
                        <button type="button" class="btn btn-sm btn-outline-dark" id="bcQrSvg" onclick="downloadBookCode('qr', 'svg')" @disabled(!$bc['qr']['svg'] || $bc['qr']['provisional'])>Download SVG</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="bcQrCopy" onclick="copyBookCode('qr', this)">Copy link</button>
                        <a id="qrTestLink" href="{{ $bc['qr']['payload'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary{{ $bc['qr']['provisional'] ? ' disabled' : '' }}" @if($bc['qr']['provisional']) aria-disabled="true" tabindex="-1" @endif>Open link</a>
                    </div>
                </div>
            </div>
        </div>

        {{-- SECTION 7: SUMMARY --}}
        <div class="a4-doc-section" id="sec-summary">
            <div class="d-flex align-items-center justify-content-between mb-1.5">
                <div class="a4-doc-section-title mb-0">
                    Summary
                </div>
                <div class="word-counter-badge safe" id="summaryWordBadge">
                    Words: <span id="summaryWordCount">0</span> / 1000
                </div>
            </div>
            <textarea id="f-summary" name="summary" rows="3"
                      class="form-control @error('summary') is-invalid @enderror"
                      style="min-height: 92px; resize: vertical; overflow-y: hidden;"
                      oninput="updateGenericWordCount(this, 1000, 'summaryWordCount', 'summaryWordBadge', 'summaryProgressBar', 'summaryWarning'); this.style.height='auto'; this.style.height=Math.max(92, this.scrollHeight)+'px';">{{ $val('summary') }}</textarea>
            <div class="word-counter-progress mt-1.5">
                <div class="word-counter-progress__bar" id="summaryProgressBar"></div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-1">
                <div id="summaryWarning" class="text-danger small fw-bold d-none"></div>
            </div>
            @error('summary')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

            {{-- Optional Detailed Description (Up to 5,000 words) --}}
            <div class="mt-3 pt-2.5 border-top">
                <div class="d-flex align-items-center justify-content-between mb-1.5">
                    <label for="f-description" class="a4-field-label mb-0">
                        <span>Description</span>
                    </label>
                    <div class="word-counter-badge safe" id="descWordBadge">
                        Words: <span id="descWordCount">0</span> / 5000
                    </div>
                </div>
                <textarea id="f-description" name="description" rows="6"
                          class="form-control form-control-sm @error('description') is-invalid @enderror"
                          oninput="updateGenericWordCount(this, 5000, 'descWordCount', 'descWordBadge', 'descProgressBar', 'descWarning')">{{ $val('description') }}</textarea>
                <div class="word-counter-progress mt-1.5">
                    <div class="word-counter-progress__bar" id="descProgressBar"></div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-1">
                    <div id="descWarning" class="text-danger small fw-bold d-none"></div>
                </div>
                @error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>

    {{-- PUBLISHING RIGHTS CONFIRMATION --}}
    <div class="a4-doc-sheet p-3 mb-4 border-start border-4 border-success shadow-xs">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="adminComplianceCheck" name="compliance_agreed" value="1" checked>
            <label class="form-check-label small text-dark fw-bold" for="adminComplianceCheck">
                Confirmed
            </label>
        </div>
    </div>
</div>

{{-- RIGHT COLUMN: STICKY SIDEBAR (COVER UPLOAD, LOOK INSIDE, MODERATION & URL) --}}
<div class="col-12 col-lg-4">
    <div style="position: sticky; top: 20px; z-index: 1020;">

        {{-- 1. COVER IMAGE & 3D MOCKUP --}}
        <div class="a4-doc-sheet p-3 mb-3 border rounded-3 shadow-xs">
            <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom border-light-subtle">
                <span class="fw-bold text-dark small">Cover</span>
                <div class="d-flex align-items-center gap-1">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle small px-2 py-0.5 rounded-pill" style="font-size: 10px;">2:3</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle small px-2 py-0.5 rounded-pill" style="font-size: 10px;">Auto</span>
                </div>
            </div>
            
            {{-- Realistic 3D Mockup Preview --}}
            <div class="p-3 bg-light bg-opacity-75 rounded-3 border border-light-subtle text-center mb-3">
                <div class="book-mockup-3d-wrap mb-2">
                    <div class="book-mockup-3d position-relative mx-auto">
                        @php
                            $currCoverUrl = ($editing && !empty($record->cover_image))
                                ? (str_starts_with($record->cover_image, 'http') ? $record->cover_image : asset('storage/' . ltrim($record->cover_image, '/')))
                                : '';
                        @endphp
                        <img id="mockupCoverImg" src="{{ $currCoverUrl }}" 
                             alt="Cover" class="w-100 h-100 object-fit-cover {{ empty($currCoverUrl) ? 'd-none' : '' }}">
                        <div id="mockupCoverPlaceholder" class="w-100 h-100 d-flex flex-column align-items-center justify-content-center p-2 text-muted {{ !empty($currCoverUrl) ? 'd-none' : '' }}" style="background: #f1f5f9;">
                            <span class="small fw-semibold" style="font-size: 11px;">Preview</span>
                        </div>
                        <span id="mockupDiscountBadge" class="badge bg-danger position-absolute top-0 start-0 m-1 shadow-xs d-none" style="font-size: 10px;">
                            -0%
                        </span>
                    </div>
                </div>
                <div id="mockupTitle" class="fw-bold text-dark text-truncate mb-0.5" style="font-size: 0.95rem;">
                    {{ $editing ? ($record->title ?? 'Title') : 'Title' }}
                </div>
                <div id="mockupAuthor" class="small text-muted mb-1 text-truncate" style="font-size: 0.8rem;">
                    {{ $editing ? ($record->author_name ?? 'Author') : 'Author' }}
                </div>
                <div class="d-flex align-items-center justify-content-center gap-1.5">
                    <span id="mockupFinalPrice" class="fw-bold text-primary small">৳0.00</span>
                </div>
            </div>

            {{-- 1. Auto-Generate Cover Studio Launcher --}}
            <div class="mb-3">
                <button type="button" class="btn btn-primary btn-sm w-100 rounded-pill fw-bold py-2 px-3 shadow-xs d-flex align-items-center justify-content-center gap-2" 
                        onclick="openBookCoverStudioModal()" 
                        style="background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%); border: none;">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>Cover Studio</span>
                </button>
                
                <input type="hidden" name="generated_cover_data" id="f-generated_cover_data">
                <input type="hidden" name="regenerate_cover" id="f-regenerate_cover" value="0">
                <input type="hidden" name="auto_cover_theme" id="f-auto_cover_theme" value="royal_blue">
            </div>

            <div class="text-center my-2"><hr class="my-0 text-muted opacity-25"></div>

            {{-- 2. Clean Optimized Cover Upload Dropzone --}}
            <div class="adm-dropzone position-relative mb-2 p-3 text-center border-dashed rounded-3" id="dropzone-cover_image"
                 ondragover="handleDropzoneDragOver(event, this)"
                 ondragleave="handleDropzoneDragLeave(event, this)"
                 ondrop="handleDropzoneDrop(event, this, 'f-cover_image')">
                <input type="file" id="f-cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp"
                       class="adm-dropzone__file-input"
                       onchange="previewAdminCoverInput(this)">
                <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                    <div class="rounded-circle bg-primary-subtle text-primary p-2 d-inline-flex align-items-center justify-content-center shadow-2xs" style="width: 38px; height: 38px;">
                        <i class="fa-solid fa-cloud-arrow-up fs-6"></i>
                    </div>
                    <div class="fw-bold text-dark small mt-1">Upload Cover</div>
                    <div class="text-muted small" style="font-size: 10.5px;">JPG, PNG, WebP • 2:3</div>
                </div>
            </div>

            {{-- Cover Upload Status --}}
            <div id="preview-container-cover_image" class="mt-2 p-2 bg-light rounded-3 border d-none">
                <div class="d-flex align-items-center gap-2">
                    <img id="preview-img-cover_image" src="" class="rounded border shadow-xs" style="width: 42px; height: 58px; object-fit: cover;">
                    <div class="flex-grow-1 overflow-hidden" style="min-width: 0;">
                        <div class="d-flex align-items-center gap-1 mb-0.5">
                            <span class="badge bg-success text-white py-0.5 px-1.5" style="font-size: 9.5px;">Ready</span>
                            <span id="preview-filesize-cover_image" class="text-muted small fw-semibold" style="font-size: 10.5px;"></span>
                        </div>
                        <div id="preview-filename-cover_image" class="text-dark small fw-bold text-truncate" style="font-size: 11.5px;"></div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 rounded-pill shadow-xs" onclick="clearAdminFileInput('f-cover_image', 'preview-container-cover_image', 'mockupCoverImg')" title="Remove">
                        Remove
                    </button>
                </div>
            </div>
            @error('cover_image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        {{-- 3. LOOK INSIDE PREVIEW & SAMPLE READER --}}
        <div class="a4-doc-sheet p-3 mb-3 border-start border-4 border-info shadow-xs">
            <div class="d-flex align-items-center justify-content-between mb-2 pb-1.5 border-bottom border-light-subtle">
                <span class="fw-bold text-dark small">Sample</span>
                <span class="badge bg-info-subtle text-info small">Reader</span>
            </div>

            {{-- Format Selector --}}
            <div class="mb-2.5">
                <label for="f-look_inside_type" class="a4-field-label mb-1">
                    <span>Format</span>
                </label>
                <select id="f-look_inside_type" name="look_inside_type" class="form-select form-select-sm" onchange="toggleLookInsideFormat(this.value)">
                    <option value="pdf" @selected(old('look_inside_type', $record->look_inside_type ?? 'pdf') === 'pdf')>PDF</option>
                    <option value="images" @selected(old('look_inside_type', $record->look_inside_type ?? '') === 'images')>Images</option>
                </select>
            </div>

            @php
                $savedPdfUrl = '';
                if ($editing && !empty($record->sample_pdf_path)) {
                    $savedPdfUrl = str_starts_with($record->sample_pdf_path, 'http') 
                        ? $record->sample_pdf_path 
                        : (str_starts_with($record->sample_pdf_path, '/storage/') ? asset(ltrim($record->sample_pdf_path, '/')) : asset('storage/' . $record->sample_pdf_path));
                }
                $savedImages = [];
                if ($editing && !empty($record->look_inside_images)) {
                    $rawImgs = is_array($record->look_inside_images) ? $record->look_inside_images : json_decode((string)$record->look_inside_images, true);
                    if (is_array($rawImgs)) {
                        foreach ($rawImgs as $imgItem) {
                            $savedImages[] = str_starts_with($imgItem, 'http') ? $imgItem : asset('storage/' . ltrim($imgItem, '/'));
                        }
                    }
                }
            @endphp

            {{-- PDF Upload Panel --}}
            <div id="lookInsidePdfPanel" class="{{ old('look_inside_type', $record->look_inside_type ?? 'pdf') === 'images' ? 'd-none' : '' }}">
                <div class="adm-dropzone position-relative mb-2" id="dropzone-sample_pdf_path"
                     ondragover="handleDropzoneDragOver(event, this)"
                     ondragleave="handleDropzoneDragLeave(event, this)"
                     ondrop="handleDropzoneDrop(event, this, 'f-sample_pdf_path')">
                    <input type="file" id="f-sample_pdf_path" name="sample_pdf_path" accept="application/pdf"
                           class="adm-dropzone__file-input"
                           onchange="previewAdminPdfInput(this)">
                    <div class="d-flex flex-column align-items-center justify-content-center gap-1 py-1">
                        <i class="fa-solid fa-file-pdf text-danger fs-4"></i>
                        <div class="fw-bold text-dark small mt-0.5">Upload PDF</div>
                        <div class="text-muted small" style="font-size: 10.5px;">Sample PDF File</div>
                    </div>
                </div>

                {{-- Existing Saved PDF Alert --}}
                @if(!empty($savedPdfUrl))
                    <div id="saved-pdf-notice" class="p-2 mb-2 bg-info-subtle border border-info-subtle rounded-3 d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-2 overflow-hidden" style="min-width: 0;">
                            <i class="fa-solid fa-file-circle-check text-info"></i>
                            <div class="small fw-semibold text-dark text-truncate" style="font-size: 11px;">Saved PDF Available</div>
                        </div>
                        <a href="{{ $savedPdfUrl }}" target="_blank" class="btn btn-xs btn-outline-info rounded-pill px-2 py-0 fw-semibold" style="font-size: 10px;">
                            Download
                        </a>
                    </div>
                @endif

                {{-- PDF Upload Report --}}
                <div id="preview-container-sample_pdf_path" class="p-2 bg-light rounded-3 border mb-2 d-none">
                    <div class="d-flex align-items-center gap-2">
                        <div class="flex-grow-1 overflow-hidden" style="min-width: 0;">
                            <div class="d-flex align-items-center gap-1 mb-0.5">
                                <span class="badge bg-danger text-white py-0.5 px-1.5" style="font-size: 9.5px;">Ready</span>
                                <span id="preview-filesize-sample_pdf_path" class="text-muted small fw-semibold" style="font-size: 10.5px;"></span>
                            </div>
                            <div id="preview-filename-sample_pdf_path" class="text-dark small fw-bold text-truncate" style="font-size: 11.5px;"></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 rounded-pill shadow-xs" onclick="clearAdminFileInput('f-sample_pdf_path', 'preview-container-sample_pdf_path', null)" title="Remove">
                            Remove
                        </button>
                    </div>
                </div>
            </div>

            {{-- Multi-Image Upload Panel --}}
            <div id="lookInsideImagesPanel" class="{{ old('look_inside_type', $record->look_inside_type ?? 'pdf') === 'images' ? '' : 'd-none' }}">
                <div class="adm-dropzone position-relative mb-2" id="dropzone-look_inside_images"
                     ondragover="handleDropzoneDragOver(event, this)"
                     ondragleave="handleDropzoneDragLeave(event, this)"
                     ondrop="handleDropzoneDrop(event, this, 'f-look_inside_images')">
                    <input type="file" id="f-look_inside_images" name="look_inside_images[]" accept="image/jpeg,image/png,image/bmp,image/webp" multiple
                           class="adm-dropzone__file-input"
                           onchange="previewAdminMultiImages(this)">
                    <div class="d-flex flex-column align-items-center justify-content-center gap-1 py-1">
                        <i class="fa-solid fa-images text-primary fs-4"></i>
                        <div class="fw-bold text-dark small mt-0.5">Upload Sample Pages</div>
                        <div class="text-muted small" style="font-size: 10.5px;">Multiple Image Pages</div>
                    </div>
                </div>

                {{-- Existing Saved Images Gallery --}}
                @if(!empty($savedImages))
                    <div class="mb-2 p-2 bg-light rounded-3 border">
                        <div class="small text-muted fw-bold mb-1.5" style="font-size: 10.5px;">Saved Pages ({{ count($savedImages) }}):</div>
                        <div class="d-flex flex-wrap gap-1.5">
                            @foreach($savedImages as $idx => $sImg)
                                <div class="position-relative rounded overflow-hidden border shadow-2xs" style="width: 44px; height: 58px;">
                                    <img src="{{ $sImg }}" class="w-100 h-100 object-fit-cover" title="Page {{ $idx + 1 }}">
                                    <span class="badge bg-dark bg-opacity-75 position-absolute bottom-0 start-0 m-0.5" style="font-size: 8px;">#{{ $idx + 1 }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div id="multiImagesSummaryReport" class="p-2 bg-light rounded-3 border mb-2 d-none">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="small fw-bold text-dark"><span id="multiImagesCountText">0</span> Pages Ready</span>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-pill" onclick="clearAdminMultiImages()" style="font-size: 11px;">
                            Clear
                        </button>
                    </div>
                </div>
                <div id="multiImagesPreviewContainer" class="d-flex flex-wrap gap-2 mb-2"></div>
            </div>

            {{-- LIVE SAMPLE PREVIEW TRIGGER BUTTON --}}
            <div class="mt-2.5 pt-2 border-top">
                <button type="button" class="btn btn-outline-info btn-sm w-100 rounded-pill fw-bold py-1.5 d-flex align-items-center justify-content-center gap-2 shadow-2xs" 
                        onclick="openSampleLookInsidePreviewModal()" 
                        data-saved-pdf="{{ $savedPdfUrl }}"
                        data-saved-images='@json($savedImages)'
                        id="btnOpenSamplePreview">
                    <i class="fa-solid fa-book-open-reader"></i>
                    <span>Sample Preview</span>
                </button>
                
            </div>
        </div>

        {{-- 4. MODERATION & VISIBILITY --}}
        <div class="a4-doc-sheet p-3 mb-3 border-start border-4 border-secondary shadow-xs">
            <h2 class="h6 fw-bold mb-2 text-dark">Status</h2>
            <div class="mb-2.5 p-2 bg-success-subtle rounded-3 border border-success-subtle">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="f-is_active" name="is_active" value="1" 
                           @checked(old('is_active', $record->is_active ?? true))>
                    <label class="form-check-label small fw-bold text-success" for="f-is_active">
                        Live
                    </label>
                </div>
            </div>
            <div class="mb-2.5">
                <label for="f-mod_status" class="a4-field-label mb-1">
                    <span>Moderation</span>
                </label>
                <select id="f-mod_status" name="mod_status" class="form-select form-select-sm">
                    @foreach (['approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected'] as $value => $text)
                        <option value="{{ $value }}" @selected($val('mod_status', 'approved') === $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="f-slug" class="a4-field-label mb-1">
                    <span>Slug</span>
                </label>
                <div class="input-group input-group-sm">
                    <input type="text" id="f-slug" name="slug" value="{{ $val('slug') }}" class="form-control form-control-sm">
                    <button type="button" class="btn btn-outline-secondary" onclick="autoGenerateSlugFromTitle()" title="Auto">
                        Auto
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ONE save bar instead of a second and third Save button. On phones it is always at the bottom; on wider
     screens it slides in once the Save / Back buttons at the top have scrolled away. It also says whether
     there are unsaved changes. --}}
<div class="bf-savebar" id="bfSaveBar" data-state="clean" role="region" aria-label="Save">
    <span class="bf-savebar__state" aria-live="polite"><span class="bf-savebar__dot" aria-hidden="true"></span><span id="bfSaveState">{{ $editing ? 'সব পরিবর্তন সংরক্ষিত' : 'নতুন বই' }}</span></span>
    <a href="{{ route($spec['listRoute']) }}" class="bf-savebar__back">Back</a>
    <button type="submit" form="contentMainForm" class="bf-savebar__save" id="bfSaveBtn">{{ $editing ? 'Save' : 'Publish' }}</button>
</div>

@include('admin.content.book_cover_studio_modal')
@include('admin.content.book_sample_preview_modal')

<script>
(function() {
    'use strict';

    let currentThemeKey = 'royal_blue';
    const isEditingBook = {{ $editing ? 'true' : 'false' }};
    const hasInitialCover = {{ ($editing && !empty($record->cover_image)) ? 'true' : 'false' }};
    let userRequestedNewCover = false;

    const presets = {
        royal_blue: { bg: '#0f172a', title: '#ffffff', author: '#fde047', accent: '#fbbf24', font: 'Hind Siliguri' },
        deep_emerald: { bg: '#064e3b', title: '#ffffff', author: '#fef08a', accent: '#a7f3d0', font: 'SolaimanLipi' },
        crimson_ruby: { bg: '#450a0a', title: '#ffffff', author: '#fed7aa', accent: '#fb923c', font: 'Noto Serif Bengali' },
        regal_purple: { bg: '#2e1065', title: '#ffffff', author: '#fef08a', accent: '#d8b4fe', font: 'Kalpurush' },
        midnight_slate: { bg: '#18181b', title: '#ffffff', author: '#e2e8f0', accent: '#cbd5e1', font: 'Hind Siliguri' },
        warm_brown: { bg: '#3b1d11', title: '#ffffff', author: '#fde047', accent: '#f59e0b', font: 'Tiro Bangla' },
        dark_teal: { bg: '#042f2e', title: '#ffffff', author: '#a7f3d0', accent: '#2dd4bf', font: 'SolaimanLipi' }
    };    // ══════════════════════════════════════════════════════════════════════════
    // 1. CONTRIBUTOR STUDIO (AUTHOR, TRANSLATOR, EDITOR, ADAPTER, COVER ARTIST)
    // ══════════════════════════════════════════════════════════════════════════
    function getAuthorDirectoryOptionsHtml() {
        const authorDetails = @json($lookups['authors_details'] ?? []);
        let optionsHtml = '<option value="">— Directory —</option>';
        for (const [aId, aDet] of Object.entries(authorDetails)) {
            optionsHtml += `<option value="${aId}" data-name-bn="${aDet.name_bn || aDet.name}" data-name-en="${aDet.name_en || ''}">${aDet.name}</option>`;
        }
        return optionsHtml;
    }

    function buildContributorRoleSelectHtml(selectedRole) {
        return `
            <select class="form-select form-select-sm contributor-role-select fw-semibold" onchange="onContributorRoleChange(this)">
                <option value="author" ${selectedRole === 'author' ? 'selected' : ''}>Author</option>
                <option value="translator" ${selectedRole === 'translator' ? 'selected' : ''}>Translator</option>
                <option value="editor" ${selectedRole === 'editor' ? 'selected' : ''}>Editor</option>
                <option value="rewriter" ${selectedRole === 'rewriter' ? 'selected' : ''}>Adapter</option>
                <option value="cover" ${selectedRole === 'cover' ? 'selected' : ''}>Artist</option>
            </select>
        `;
    }

    window.onPrimaryRoleChange = function(select) {
        const primaryName = document.getElementById('f-primary_author_name');
        const primaryNameEn = document.getElementById('f-primary_author_name_en');
        const primarySelect = document.getElementById('f-author_link_id');
        const primaryBackup = document.getElementById('f-author_link_id_backup');
        const role = select.value;

        if (role === 'author') {
            if (primarySelect) primarySelect.name = 'author_ids[]';
            if (primaryName) primaryName.name = 'author_names[]';
            if (primaryNameEn) primaryNameEn.name = 'author_names_en[]';
            if (primaryBackup) primaryBackup.name = 'author_link_id';
        } else {
            if (primarySelect) primarySelect.removeAttribute('name');
            if (primaryNameEn) primaryNameEn.removeAttribute('name');
            if (primaryBackup) primaryBackup.removeAttribute('name');
            if (primaryName) primaryName.name = role === 'editor' ? 'editor_names[]' : 'translator_names[]';
        }
        updateContributorSummary();
    };

    window.onContributorRoleChange = function(select) {
        const row = select.closest('tr');
        if (!row) return;
        const role = select.value;
        const dirSelect = row.querySelector('.author-directory-select');
        const bnInput = row.querySelector('.contributor-col-bn input');
        const enInput = row.querySelector('.contributor-col-en input');

        row.classList.remove('author-field-row', 'translator-field-row', 'editor-field-row', 'rewriter-field-row', 'cover-field-row');
        if (role === 'author') {
            row.classList.add('author-field-row');
            if (dirSelect) dirSelect.name = 'author_ids[]';
            if (bnInput) bnInput.name = 'author_names[]';
            if (enInput) enInput.name = 'author_names_en[]';
        } else {
            row.classList.add(role + '-field-row');
            if (dirSelect) dirSelect.removeAttribute('name');
            if (enInput) enInput.removeAttribute('name');
            if (bnInput) {
                bnInput.name = role === 'translator' ? 'translator_names[]'
                    : (role === 'editor' ? 'editor_names[]'
                    : (role === 'rewriter' ? 'rewriter_names[]' : 'cover_artists[]'));
            }
        }
        updateContributorSummary();
        updateLiveMockupCard();
    };

    window.addAuthorField = function() {
        const tbody = document.getElementById('authorshipCreditsTableBody');
        if (!tbody) return;
        const optionsHtml = getAuthorDirectoryOptionsHtml();
        const tr = document.createElement('tr');
        tr.className = 'author-field-row contributor-matrix-row';
        tr.innerHTML = `
            <td class="contributor-col-role ps-3 align-middle">
                ${buildContributorRoleSelectHtml('author')}
            </td>
            <td class="contributor-col-dir align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                <select name="author_ids[]" class="form-select form-select-sm contributor-select author-directory-select" onchange="onAuthorSelectRowChange(this)">
                    ${optionsHtml}
                </select>
            </td>
            <td class="contributor-col-bn align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                <input type="text" name="author_names[]" class="form-control form-control-sm contributor-input author-name-input" 
                       placeholder="" oninput="onAuthorNameTyped(this)">
            </td>
            <td class="contributor-col-en align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                <input type="text" name="author_names_en[]" class="form-control form-control-sm contributor-input author-name-en-input" 
                       placeholder="" oninput="onAuthorNameTyped(this)">
            </td>
            <td class="contributor-col-action text-center align-middle pe-3">
                <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this); updateLiveMockupCard();" title="Remove">
                    &times;
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        updateContributorSummary();
        tr.querySelector('.author-name-input')?.focus();
    };

    window.addTranslatorField = function() {
        const tbody = document.getElementById('authorshipCreditsTableBody');
        if (!tbody) return;
        const optionsHtml = getAuthorDirectoryOptionsHtml();
        const tr = document.createElement('tr');
        tr.className = 'translator-field-row contributor-matrix-row';
        tr.innerHTML = `
            <td class="contributor-col-role ps-3 align-middle">
                ${buildContributorRoleSelectHtml('translator')}
            </td>
            <td class="contributor-col-dir align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                    ${optionsHtml}
                </select>
            </td>
            <td class="contributor-col-bn align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                <input type="text" name="translator_names[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-en align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-action text-center align-middle pe-3">
                <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)" title="Remove">
                    &times;
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        updateContributorSummary();
        tr.querySelector('.contributor-name-input')?.focus();
    };

    window.addEditorField = function() {
        const tbody = document.getElementById('authorshipCreditsTableBody');
        if (!tbody) return;
        const optionsHtml = getAuthorDirectoryOptionsHtml();
        const tr = document.createElement('tr');
        tr.className = 'editor-field-row contributor-matrix-row';
        tr.innerHTML = `
            <td class="contributor-col-role ps-3 align-middle">
                ${buildContributorRoleSelectHtml('editor')}
            </td>
            <td class="contributor-col-dir align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                    ${optionsHtml}
                </select>
            </td>
            <td class="contributor-col-bn align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                <input type="text" name="editor_names[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-en align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-action text-center align-middle pe-3">
                <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)" title="Remove">
                    &times;
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        updateContributorSummary();
        tr.querySelector('.contributor-name-input')?.focus();
    };

    window.addRewriterField = function() {
        const tbody = document.getElementById('authorshipCreditsTableBody');
        if (!tbody) return;
        const optionsHtml = getAuthorDirectoryOptionsHtml();
        const tr = document.createElement('tr');
        tr.className = 'rewriter-field-row contributor-matrix-row';
        tr.innerHTML = `
            <td class="contributor-col-role ps-3 align-middle">
                ${buildContributorRoleSelectHtml('rewriter')}
            </td>
            <td class="contributor-col-dir align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                    ${optionsHtml}
                </select>
            </td>
            <td class="contributor-col-bn align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                <input type="text" name="rewriter_names[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-en align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-action text-center align-middle pe-3">
                <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)" title="Remove">
                    &times;
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        updateContributorSummary();
        tr.querySelector('.contributor-name-input')?.focus();
    };

    window.addCoverArtistField = function() {
        const tbody = document.getElementById('authorshipCreditsTableBody');
        if (!tbody) return;
        const optionsHtml = getAuthorDirectoryOptionsHtml();
        const tr = document.createElement('tr');
        tr.className = 'cover-artist-field-row contributor-matrix-row';
        tr.innerHTML = `
            <td class="contributor-col-role ps-3 align-middle">
                ${buildContributorRoleSelectHtml('cover')}
            </td>
            <td class="contributor-col-dir align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Directory</label>
                <select class="form-select form-select-sm contributor-select author-directory-select" onchange="onGenericContributorSelectChange(this)">
                    ${optionsHtml}
                </select>
            </td>
            <td class="contributor-col-bn align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">Name <span class="text-danger">*</span></label>
                <input type="text" name="cover_artists[]" class="form-control form-control-sm contributor-input contributor-name-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-en align-middle">
                <label class="d-md-none small text-muted fw-bold mb-1">English</label>
                <input type="text" class="form-control form-control-sm contributor-input contributor-name-en-input" 
                       placeholder="" oninput="updateContributorSummary()">
            </td>
            <td class="contributor-col-action text-center align-middle pe-3">
                <button type="button" class="btn btn-sm btn-outline-danger p-0 d-inline-flex align-items-center justify-content-center rounded-pill" style="width: 30px; height: 30px;" onclick="removeRepeaterRow(this)" title="Remove">
                    &times;
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        updateContributorSummary();
        tr.querySelector('.contributor-name-input')?.focus();
    };

    window.removeRepeaterRow = function(btn) {
        const row = btn.closest('tr') || btn.closest('.contributor-matrix-row') || btn.closest('.author-field-row');
        if (row) {
            row.remove();
        }
        updateContributorSummary();
        updateLiveMockupCard();
        if (typeof generateAutoBookCoverLive === 'function') generateAutoBookCoverLive();
    };

    window.onPrimaryAuthorDropdownChange = function(select) {
        const nameBnInp = document.getElementById('f-primary_author_name');
        const nameEnInp = document.getElementById('f-primary_author_name_en');
        const backupInp = document.getElementById('f-author_link_id_backup');
        if (select.selectedIndex > 0) {
            const opt = select.options[select.selectedIndex];
            const bn = opt.dataset.nameBn || opt.text.trim();
            const en = opt.dataset.nameEn || '';
            if (nameBnInp) nameBnInp.value = bn;
            if (nameEnInp) nameEnInp.value = en;
            if (backupInp) backupInp.value = select.value;
        } else {
            if (nameBnInp) nameBnInp.value = '';
            if (nameEnInp) nameEnInp.value = '';
            if (backupInp) backupInp.value = '';
        }
        updateContributorSummary();
        updateLiveMockupCard();
        if (typeof renderStudioCanvas === 'function') renderStudioCanvas();
        if (typeof generateAutoBookCoverLive === 'function') generateAutoBookCoverLive();
    };

    window.onAuthorSelectRowChange = function(select) {
        const row = select.closest('.author-field-row') || select.closest('tr');
        if (!row) return;
        const nameInp = row.querySelector('.author-name-input');
        const nameEnInp = row.querySelector('.author-name-en-input');
        if (select.selectedIndex > 0) {
            const opt = select.options[select.selectedIndex];
            if (nameInp) nameInp.value = opt.dataset.nameBn || opt.text.trim();
            if (nameEnInp) nameEnInp.value = opt.dataset.nameEn || '';
        }
        updateContributorSummary();
        updateLiveMockupCard();
        if (typeof generateAutoBookCoverLive === 'function') generateAutoBookCoverLive();
    };

    window.onGenericContributorSelectChange = function(select) {
        const row = select.closest('tr') || select.closest('.contributor-matrix-row');
        if (!row) return;
        const nameInp = row.querySelector('.contributor-name-input') || row.querySelector('input[type="text"]');
        const nameEnInp = row.querySelector('.contributor-name-en-input');
        if (select.selectedIndex > 0) {
            const opt = select.options[select.selectedIndex];
            if (nameInp) nameInp.value = opt.dataset.nameBn || opt.text.trim();
            if (nameEnInp) nameEnInp.value = opt.dataset.nameEn || '';
        }
        updateContributorSummary();
    };

    window.onAuthorNameTyped = function(input) {
        const row = input.closest('.author-field-row') || input.closest('tr');
        if (row) {
            const select = row.querySelector('.author-directory-select');
            if (select && select.selectedIndex > 0) {
                const opt = select.options[select.selectedIndex];
                const typedBn = (row.querySelector('.author-name-input')?.value || '').trim();
                const typedEn = (row.querySelector('.author-name-en-input')?.value || '').trim();
                const optBn = (opt.dataset.nameBn || opt.text || '').trim();
                const optEn = (opt.dataset.nameEn || '').trim();
                if (typedBn !== optBn && typedEn !== optEn) {
                    select.value = '';
                }
            }
        }
        updateContributorSummary();
        updateLiveMockupCard();
        if (typeof generateAutoBookCoverLive === 'function') generateAutoBookCoverLive();
    };

    function updateContributorSummary() {
        const authorInputs = document.querySelectorAll('input[name="author_names[]"]');
        const translatorInputs = document.querySelectorAll('input[name="translator_names[]"]');
        const editorInputs = document.querySelectorAll('input[name="editor_names[]"]');
        const rewriterInputs = document.querySelectorAll('input[name="rewriter_names[]"]');
        const coverInputs = document.querySelectorAll('input[name="cover_artists[]"]');

        const authors = Array.from(authorInputs).map(i => i.value.trim()).filter(Boolean);
        const translators = Array.from(translatorInputs).map(i => i.value.trim()).filter(Boolean);
        const editors = Array.from(editorInputs).map(i => i.value.trim()).filter(Boolean);
        const rewriters = Array.from(rewriterInputs).map(i => i.value.trim()).filter(Boolean);
        const covers = Array.from(coverInputs).map(i => i.value.trim()).filter(Boolean);

        const totalCount = authors.length + translators.length + editors.length + rewriters.length + covers.length;
        const countBadge = document.getElementById('contributorLiveCountBadge');
        if (countBadge) {
            if (totalCount === 0) {
                countBadge.innerHTML = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill small px-3 py-1 fw-bold">Required</span>';
            } else if (totalCount === 1) {
                countBadge.innerHTML = '<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle rounded-pill small px-3 py-1 fw-bold">1 Contributor</span>';
            } else {
                countBadge.innerHTML = `<span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle rounded-pill small px-3 py-1 fw-bold">${totalCount} Contributors</span>`;
            }
        }

        const bylineParts = [];
        if (authors.length) bylineParts.push('Author: ' + authors.join(', '));
        if (translators.length) bylineParts.push('Translator: ' + translators.join(', '));
        if (editors.length) bylineParts.push('Editor: ' + editors.join(', '));
        if (rewriters.length) bylineParts.push('Adapter: ' + rewriters.join(', '));
        if (covers.length) bylineParts.push('Cover: ' + covers.join(', '));

        const bylineText = bylineParts.length ? bylineParts.join(' • ') : 'Idea Prokashon';
        const bylineEl = document.getElementById('liveContributorBylineText');
        if (bylineEl) {
            bylineEl.textContent = bylineText;
        }

        const mockupAuthor = document.getElementById('mockupAuthor');
        if (mockupAuthor) {
            mockupAuthor.textContent = authors.length ? authors.join(', ') : 'Author Name';
        }
    }
    window.updateContributorSummary = updateContributorSummary;

    // ══════════════════════════════════════════════════════════════════════════
    // 2. DUAL PRICING MATRIX HANDLERS & REAL-TIME MARGINS
    // ══════════════════════════════════════════════════════════════════════════
    window.onCoverTypeDropdownChange = function(binding) {
        const pbPanel = document.getElementById('paperbackPricingPanel');
        const hcPanel = document.getElementById('hardcoverPricingPanel');
        const badge = document.getElementById('pricingBindingBadge');

        if (binding === 'hardcover') {
            if (pbPanel) pbPanel.classList.add('d-none');
            if (hcPanel) hcPanel.classList.remove('d-none');
            if (badge) badge.textContent = 'Hardcover Mode';
        } else if (binding === 'both') {
            if (pbPanel) pbPanel.classList.remove('d-none');
            if (hcPanel) hcPanel.classList.remove('d-none');
            if (badge) badge.textContent = 'Dual Mode (Hard & Paperback)';
        } else {
            if (pbPanel) pbPanel.classList.remove('d-none');
            if (hcPanel) hcPanel.classList.add('d-none');
            if (badge) badge.textContent = 'Paperback Mode';
        }
        updateLiveMockupCard();
    };

    // Both pricing panels post a field called cost_price (there is no separate hardcover cost column).
    // Only the panel that applies may be sent, otherwise the hidden one overwrites it with its own (often empty) value.
    document.addEventListener('submit', function (e) {
        const form = e.target;
        const pb = document.getElementById('f-cost_price'), hc = document.getElementById('f-hardcover_cost_price');
        if (!pb || !hc || !form.contains(pb)) return;
        const loser = (document.getElementById('f-cover_type')?.value === 'hardcover') ? pb : hc;
        const wasDisabled = loser.disabled;
        loser.disabled = true;
        setTimeout(function () { loser.disabled = wasDisabled; }, 0);
    }, true);
    window.applyPaperbackQuickDiscount = function(pct) {
        const soldInput = document.getElementById('f-sold_percent');
        if (soldInput) {
            soldInput.value = pct;
            onPaperbackSoldPercentChange();
        }
    };

    window.applyHardcoverQuickDiscount = function(pct) {
        const soldInput = document.getElementById('f-hardcover_sold_percent');
        if (soldInput) {
            soldInput.value = pct;
            onHardcoverSoldPercentChange();
        }
    };

    window.onPaperbackPriceChange = function() {
        const price = parseFloat(document.getElementById('f-price')?.value) || 0;
        const pDiscPct = parseFloat(document.getElementById('f-purchase_discount_percent')?.value) || 0;
        const costInput = document.getElementById('f-cost_price');

        if (price > 0 && pDiscPct > 0 && pDiscPct <= 100) {
            const costVal = Math.round(price * (1 - pDiscPct / 100) * 100) / 100;
            if (costInput) costInput.value = costVal;
        }
        updatePaperbackCalculations();
        updateLiveMockupCard();
    };

    window.onPaperbackPurchaseDiscountChange = function() {
        const price = parseFloat(document.getElementById('f-price')?.value) || 0;
        const pDiscPct = parseFloat(document.getElementById('f-purchase_discount_percent')?.value) || 0;
        const costInput = document.getElementById('f-cost_price');

        if (price > 0 && pDiscPct >= 0 && pDiscPct <= 100) {
            const costVal = Math.round(price * (1 - pDiscPct / 100) * 100) / 100;
            if (costInput) costInput.value = costVal;
        }
        updatePaperbackCalculations();
    };

    window.onPaperbackCostChange = function() {
        const price = parseFloat(document.getElementById('f-price')?.value) || 0;
        const cost = parseFloat(document.getElementById('f-cost_price')?.value) || 0;
        const pDiscInput = document.getElementById('f-purchase_discount_percent');

        if (price > 0 && cost > 0 && cost < price) {
            const pct = Math.round(((price - cost) / price) * 100);
            if (pDiscInput) pDiscInput.value = pct;
        }
        updatePaperbackCalculations();
    };

    window.onPaperbackSoldPercentChange = function() {
        updatePaperbackCalculations();
        updateLiveMockupCard();
    };

    window.updatePaperbackCalculations = function() {
        const price = parseFloat(document.getElementById('f-price')?.value) || 0;
        const soldPct = parseFloat(document.getElementById('f-sold_percent')?.value) || 0;
        const cost = parseFloat(document.getElementById('f-cost_price')?.value) || 0;

        const offerEl = document.getElementById('liveCalculatedOfferPrice');
        const profitEl = document.getElementById('liveCalculatedProfit');
        const savingsEl = document.getElementById('livePaperbackSavings');
        const discHidden = document.getElementById('f-discount_price');

        let offerPrice = price;
        if (price > 0 && soldPct > 0 && soldPct <= 100) {
            offerPrice = Math.round(price * (1 - soldPct / 100) * 100) / 100;
        }
        // Until the price or % is changed, keep the saved offer price exactly (the % shown is rounded).
        const pbPriceEl = document.getElementById('f-price'), pbPctEl = document.getElementById('f-sold_percent');
        const pbUntouched = pbPriceEl && pbPctEl && pbPriceEl.value === pbPriceEl.defaultValue && pbPctEl.value === pbPctEl.defaultValue;
        if (pbUntouched && discHidden && discHidden.defaultValue !== '') {
            offerPrice = parseFloat(discHidden.defaultValue) || offerPrice;
        }
        if (discHidden) {
            discHidden.value = pbUntouched ? discHidden.defaultValue : ((offerPrice < price) ? offerPrice : '');
        }

        if (offerEl) {
            offerEl.textContent = '৳' + offerPrice.toFixed(2);
        }

        if (savingsEl) {
            if (price > 0 && soldPct > 0) {
                const savings = Math.round((price - offerPrice) * 100) / 100;
                savingsEl.textContent = `৳${savings.toFixed(2)} (${soldPct}%)`;
            } else {
                savingsEl.textContent = '৳0.00';
            }
        }

        if (profitEl) {
            if (offerPrice > 0 && cost > 0) {
                const profit = offerPrice - cost;
                const margin = Math.round((profit / offerPrice) * 1000) / 10;
                if (profit >= 0) {
                    profitEl.className = 'badge bg-success-subtle text-success border border-success-subtle fw-bold ms-1';
                    profitEl.textContent = `৳${profit.toFixed(2)} (${margin}%)`;
                } else {
                    profitEl.className = 'badge bg-danger-subtle text-danger border border-danger-subtle fw-bold ms-1';
                    profitEl.textContent = `Loss ৳${Math.abs(profit).toFixed(2)} (${margin}%)`;
                }
            } else {
                profitEl.className = 'badge bg-success-subtle text-success border border-success-subtle fw-bold ms-1';
                profitEl.textContent = '৳0.00 (0%)';
            }
        }
    };

    window.onHardcoverPriceChange = function() {
        const price = parseFloat(document.getElementById('f-hardcover_price')?.value) || 0;
        const pDiscPct = parseFloat(document.getElementById('f-hardcover_purchase_discount_percent')?.value) || 0;
        const costInput = document.getElementById('f-hardcover_cost_price');

        if (price > 0 && pDiscPct > 0 && pDiscPct <= 100) {
            const costVal = Math.round(price * (1 - pDiscPct / 100) * 100) / 100;
            if (costInput) costInput.value = costVal;
        }
        updateHardcoverCalculations();
        updateLiveMockupCard();
    };

    window.onHardcoverPurchaseDiscountChange = function() {
        const price = parseFloat(document.getElementById('f-hardcover_price')?.value) || 0;
        const pDiscPct = parseFloat(document.getElementById('f-hardcover_purchase_discount_percent')?.value) || 0;
        const costInput = document.getElementById('f-hardcover_cost_price');

        if (price > 0 && pDiscPct >= 0 && pDiscPct <= 100) {
            const costVal = Math.round(price * (1 - pDiscPct / 100) * 100) / 100;
            if (costInput) costInput.value = costVal;
        }
        updateHardcoverCalculations();
    };

    window.onHardcoverCostChange = function() {
        const price = parseFloat(document.getElementById('f-hardcover_price')?.value) || 0;
        const cost = parseFloat(document.getElementById('f-hardcover_cost_price')?.value) || 0;
        const pDiscInput = document.getElementById('f-hardcover_purchase_discount_percent');

        if (price > 0 && cost > 0 && cost < price) {
            const pct = Math.round(((price - cost) / price) * 100);
            if (pDiscInput) pDiscInput.value = pct;
        }
        updateHardcoverCalculations();
    };

    window.onHardcoverSoldPercentChange = function() {
        updateHardcoverCalculations();
        updateLiveMockupCard();
    };

    window.updateHardcoverCalculations = function() {
        const price = parseFloat(document.getElementById('f-hardcover_price')?.value) || 0;
        const soldPct = parseFloat(document.getElementById('f-hardcover_sold_percent')?.value) || 0;
        const cost = parseFloat(document.getElementById('f-hardcover_cost_price')?.value) || 0;

        const offerEl = document.getElementById('liveHardcoverOfferPrice');
        const profitEl = document.getElementById('liveHardcoverProfit');
        const discHidden = document.getElementById('f-hardcover_discount_price');

        let offerPrice = price;
        if (price > 0 && soldPct > 0 && soldPct <= 100) {
            offerPrice = Math.round(price * (1 - soldPct / 100) * 100) / 100;
        }
        const hcPriceEl = document.getElementById('f-hardcover_price'), hcPctEl = document.getElementById('f-hardcover_sold_percent');
        const hcUntouched = hcPriceEl && hcPctEl && hcPriceEl.value === hcPriceEl.defaultValue && hcPctEl.value === hcPctEl.defaultValue;
        if (hcUntouched && discHidden && discHidden.defaultValue !== '') {
            offerPrice = parseFloat(discHidden.defaultValue) || offerPrice;
        }
        if (discHidden) {
            discHidden.value = hcUntouched ? discHidden.defaultValue : ((offerPrice < price) ? offerPrice : '');
        }

        if (offerEl) {
            offerEl.textContent = '৳' + offerPrice.toFixed(2);
        }

        if (profitEl) {
            if (offerPrice > 0 && cost > 0) {
                const profit = offerPrice - cost;
                const margin = Math.round((profit / offerPrice) * 1000) / 10;
                if (profit >= 0) {
                    profitEl.className = 'badge bg-success-subtle text-success border border-success-subtle fw-bold ms-1';
                    profitEl.textContent = `৳${profit.toFixed(2)} (${margin}%)`;
                } else {
                    profitEl.className = 'badge bg-danger-subtle text-danger border border-danger-subtle fw-bold ms-1';
                    profitEl.textContent = `Loss ৳${Math.abs(profit).toFixed(2)} (${margin}%)`;
                }
            } else {
                profitEl.className = 'badge bg-success-subtle text-success border border-success-subtle fw-bold ms-1';
                profitEl.textContent = '৳0.00 (0%)';
            }
        }
    };

    // ══════════════════════════════════════════════════════════════════════════
    // 3. IDENTIFIERS, DIMENSIONS & BARCODE ENGINE
    // ══════════════════════════════════════════════════════════════════════════
    window.syncBookSizeCombined = function() {
        const h = document.getElementById('f-book_height_cm')?.value || '';
        const w = document.getElementById('f-book_width_cm')?.value || '';
        const hidden = document.getElementById('f-book_size');
        if (hidden) {
            hidden.value = (h && w) ? `${h} x ${w} cm` : (h ? `${h} cm` : (w ? `${w} cm` : ''));
        }
    };

    window.syncSubCategory = function(val) {
        const side = document.getElementById('f-sub_category_name_sidebar');
        if (side && side.value !== val) side.value = val;
    };

    window.syncSubCategorySidebar = function(val) {
        const main = document.getElementById('f-sub_category_name');
        if (main && main.value !== val) main.value = val;
    };

    const CATEGORY_GENRE_RULES = [
        { slug: 'novel', keywords: ['উপন্যাস', 'novel'] },
        { slug: 'story', keywords: ['গল্প', 'ছোটগল্প', 'story', 'stories'] },
        { slug: 'poetry', keywords: ['কবিতা', 'কাব্য', 'ছড়া', 'poetry', 'poem'] },
        { slug: 'essay_research', keywords: ['প্রবন্ধ', 'গবেষণা', 'essay', 'research'] },
        { slug: 'history_liberation', keywords: ['মুক্তিযুদ্ধ', 'ইতিহাস', 'history', 'liberation'] },
        { slug: 'islamic', keywords: ['ইসলামিক', 'ইসলামি', 'ধর্ম', 'islamic', 'religion'] },
        { slug: 'juvenile_comics', keywords: ['শিশু', 'কিশোর', 'কমিক্স', 'juvenile', 'comics', 'kids'] },
        { slug: 'scifi_thriller', keywords: ['সায়েন্স', 'সাইন্স', 'থ্রিলার', 'রহস্য', 'গোয়েন্দা', 'sci-fi', 'thriller'] },
        { slug: 'motivation_selfhelp', keywords: ['আত্মউন্নয়ন', 'মোটিভেশন', 'self-help', 'motivation'] },
        { slug: 'translated', keywords: ['অনুবাদ', 'translation', 'translated'] }
    ];

    window.syncGenre = function(val, skipCatMatch = false) {
        const main = document.getElementById('f-genre_category');
        if (main && main.value !== val) main.value = val;
        const side = document.getElementById('f-genre_category_sidebar');
        if (side && side.value !== val) side.value = val;

        if (!skipCatMatch && val) {
            const catSel = document.getElementById('f-category_id');
            const rule = CATEGORY_GENRE_RULES.find(r => r.slug === val);
            if (catSel && rule) {
                const matchOpt = Array.from(catSel.options).find(opt => {
                    if (!opt.value) return false;
                    const txt = opt.textContent.toLowerCase();
                    return rule.keywords.some(k => txt.includes(k));
                });
                if (matchOpt && catSel.value !== matchOpt.value) {
                    catSel.value = matchOpt.value;
                    syncCategorySelects(matchOpt.value, true);
                }
            }
        }
    };

    window.syncGenreSidebar = function(val) {
        syncGenre(val);
    };

    // Add a brand-new genre without leaving the book form: saved on the server, then added to the list and selected.
    window.toggleNewGenre = function() {
        const box = document.getElementById('newGenreBox');
        const btn = document.getElementById('newGenreToggle');
        if (!box) return;
        box.hidden = !box.hidden;
        if (btn) btn.setAttribute('aria-expanded', String(!box.hidden));
        if (!box.hidden) document.getElementById('newGenreName')?.focus();
    };

    window.saveNewGenre = async function() {
        const box = document.getElementById('newGenreBox');
        const input = document.getElementById('newGenreName');
        const msg = document.getElementById('newGenreMsg');
        const btn = document.getElementById('newGenreSave');
        if (!box || !input) return;
        const name = input.value.trim();
        const say = (text, ok) => { msg.textContent = text; msg.className = 'small mt-1 ' + (ok ? 'text-success' : 'text-danger'); };
        if (!name) { say('Enter the genre name.', false); return; }

        const isBengali = /[ঀ-৿]/.test(name);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
        btn.disabled = true;
        try {
            const res = await fetch(box.dataset.url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(isBengali ? { name_bn: name } : { name_en: name }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.genre) {
                const first = data.errors ? Object.values(data.errors).flat()[0] : null;
                throw new Error(first || data.message || 'Could not add the genre.');
            }
            const g = data.genre;
            const label = g.name_bn ? (g.name_bn + ' (' + g.name_en + ')') : g.name_en;
            document.querySelectorAll('#f-genre_category, #f-genre_category_sidebar').forEach(sel => {
                if (![...sel.options].some(o => o.value === g.slug)) {
                    const opt = document.createElement('option');
                    opt.value = g.slug;
                    opt.textContent = label;
                    sel.appendChild(opt);
                }
            });
            syncGenre(g.slug, true);
            input.value = '';
            say('Added and selected.', true);
        } catch (err) {
            say(err.message, false);
        } finally {
            btn.disabled = false;
        }
    };

    window.syncBoimelaMain = function(val) {
        const hidden = document.getElementById('f-ekushey_category');
        if (hidden) hidden.value = val;
        const side = document.getElementById('f-ekushey_category_select');
        if (side && side.value !== val) side.value = val;
    };

    window.syncAudience = function(val) {
        const side = document.getElementById('f-audience_category_sidebar');
        if (side && side.value !== val) side.value = val;
    };

    window.syncAudienceSidebar = function(val) {
        const main = document.getElementById('f-audience_category');
        if (main && main.value !== val) main.value = val;
    };

    window.syncCategorySelects = function(val, skipGenreMatch = false) {
        const catMain = document.getElementById('f-category_id');
        const catSide = document.getElementById('f-category_id_sidebar');
        if (catMain && catMain.value !== val) catMain.value = val;
        if (catSide && catSide.value !== val) catSide.value = val;

        if (!skipGenreMatch && val && catMain && catMain.selectedIndex > 0) {
            const catText = catMain.options[catMain.selectedIndex].textContent.toLowerCase();
            const rule = CATEGORY_GENRE_RULES.find(r => r.keywords.some(k => catText.includes(k)));
            if (rule) {
                const genreSel = document.getElementById('f-genre_category');
                if (genreSel && Array.from(genreSel.options).some(o => o.value === rule.slug)) {
                    syncGenre(rule.slug, true);
                }
            }
        }
    };

    window.toggleAdminPreOrderFields = function(stockStatus) {
        const container = document.getElementById('adminPreOrderContainer');
        if (!container) return;
        if (stockStatus === 'pre_order') {
            container.classList.remove('d-none');
        } else {
            container.classList.add('d-none');
        }
    };

    window.handlePublisherChange = function(pubId) {
        const isIdea = !pubId || pubId == '2';
        const ideaInput = document.getElementById('f-idea_serial_no');
        if (isIdea && ideaInput && !ideaInput.value) {
            generateAutoIdeaSerialForForm();
        }
    };

    window.generateAutoIdeaSerialForForm = function() {
        const input = document.getElementById('f-idea_serial_no');
        const pubSelect = document.getElementById('f-publisher_id');
        const pubId = pubSelect ? (pubSelect.value || 2) : 2;
        fetch(`{{ route("admin.books.generate-serial") }}?publisher_id=${pubId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success && data.serial) {
                    if (input) {
                        input.value = data.serial;
                        updateLiveBarcodePreview(data.serial);
                        input.dispatchEvent(new CustomEvent('bf:code', { bubbles: true }));
                    }
                }
            })
            .catch(() => {
                // No guessing here: a guessed code could belong to another book. Left blank, the next free
                // serial is given when the book is saved.
                if (typeof showToast === 'function') showToast('Could not fetch a serial; one is given on save.', 'warning');
            });
    };

    window.generateAutoGeneralSkuForForm = function() {
        const skuInput = document.getElementById('f-sku');
        fetch('{{ route("admin.books.generate-serial") }}?type=general')
            .then(res => res.json())
            .then(data => {
                if (data.success && data.serial) {
                    if (skuInput) {
                        skuInput.value = data.general_sku || data.serial;
                        skuInput.dispatchEvent(new CustomEvent('bf:code', { bubbles: true }));
                    }
                    updateLiveBarcodePreview();
                    updateLiveQrCodePreview();
                }
            })
            .catch(() => {
                // Left blank rather than guessed: the next free SKU is given when the book is saved.
            });
    };

    // ══════════════════════════════════════════════════════════════════════════
    // BARCODE & QR: server-rendered, always scannable, downloadable as PNG / SVG
    // The server (BarcodeService) draws the symbols; this block only asks for them
    // while typing and turns the current SVG into a file.
    // ══════════════════════════════════════════════════════════════════════════
    (function () {
        const $id = (id) => document.getElementById(id);
        const state = { timer: null, ctrl: null, seq: 0 };
        const FORMAT_NAMES = { code128: 'Code 128', ean13: 'EAN-13' };
        const PNG_TARGET = { barcode: 1200, qr: 1024 };  // pixels wide; rounded up to whole pixels per module
        const SVG_SCALE = { barcode: 1.5, qr: 4 };       // px per module for the standalone .svg file

        function readInputs() {
            const section = $id('sec-barcode');
            return {
                sku: ($id('f-sku')?.value || '').trim(),
                isbn: ($id('f-isbn')?.value || '').trim(),
                serial: ($id('f-idea_serial_no')?.value || '').trim(),
                slug: ($id('f-slug')?.value || '').trim(),
                book_id: section?.dataset.bookId || '',
                source: $id('bc-source')?.value || 'auto',
                ecc: $id('bc-ecc')?.value || 'M',
            };
        }

        function setStatus(text, isError) {
            const el = $id('bcStatus');
            if (!el) return;
            el.textContent = text || '';
            el.classList.toggle('is-error', !!isError);
        }

        function fillWarnings(listId, warnings) {
            const ul = $id(listId);
            if (!ul) return;
            ul.textContent = '';
            (warnings || []).forEach((w) => {
                const li = document.createElement('li');
                li.textContent = w;   // textContent: warnings can echo user input
                ul.appendChild(li);
            });
        }

        function render(data) {
            const bc = data.barcode || {};
            const qr = data.qr || {};

            const bcCard = $id('bcBarcodeCard');
            const bcStage = $id('barcodeSvgContainer');
            if (bcStage) bcStage.innerHTML = bc.svg || '';
            if (bcCard) { bcCard.dataset.value = bc.value || ''; bcCard.dataset.format = bc.format || ''; }
            if ($id('barcodeValueLabel')) $id('barcodeValueLabel').textContent = bc.value || '';
            if ($id('bcFormatPill')) $id('bcFormatPill').textContent = FORMAT_NAMES[bc.format] || '';
            fillWarnings('bcBarcodeWarnings', bc.warnings);
            ['bcBarcodePng', 'bcBarcodeSvg', 'bcBarcodeCopy'].forEach((id) => { if ($id(id)) $id(id).disabled = !bc.svg; });

            const qrCard = $id('bcQrCard');
            const qrStage = $id('qrSvgContainer');
            if (qrStage) qrStage.innerHTML = qr.svg || '';
            if (qrCard) qrCard.dataset.payload = qr.payload || '';
            if ($id('bcQrPill')) $id('bcQrPill').textContent = qr.modules ? qr.modules + '×' + qr.modules : '';
            if ($id('qrTargetUrlText')) { $id('qrTargetUrlText').textContent = qr.payload || ''; $id('qrTargetUrlText').title = qr.payload || ''; }
            if ($id('qrTestLink')) $id('qrTestLink').href = qr.payload || '#';
            const inp = readInputs();
            if ($id('qrCodeLabel')) $id('qrCodeLabel').textContent = (qr.provisional ? 'Expected Book No. ' : 'Book No. ') + (qr.number || '');
            if ($id('qrTestLink')) { $id('qrTestLink').classList.toggle('disabled', !!qr.provisional); if (qr.provisional) { $id('qrTestLink').setAttribute('aria-disabled', 'true'); $id('qrTestLink').tabIndex = -1; } else { $id('qrTestLink').removeAttribute('aria-disabled'); $id('qrTestLink').removeAttribute('tabindex'); } }
            if ($id('qrIsbnLabel')) $id('qrIsbnLabel').textContent = 'ISBN: ' + (inp.isbn || '—');
            fillWarnings('bcQrWarnings', qr.warnings);
            ['bcQrPng', 'bcQrSvg'].forEach((id) => { if ($id(id)) $id(id).disabled = !qr.svg || !!qr.provisional; });
        }

        async function refresh() {
            const section = $id('sec-barcode');
            if (!section) return;
            if (state.ctrl) state.ctrl.abort();
            state.ctrl = new AbortController();
            const mySeq = ++state.seq;

            const params = new URLSearchParams();
            Object.entries(readInputs()).forEach(([k, v]) => { if (v !== '') params.set(k, v); });

            const stages = [$id('barcodeSvgContainer'), $id('qrSvgContainer')];
            stages.forEach((s) => s && s.classList.add('is-loading'));
            try {
                const res = await fetch(section.dataset.codesUrl + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: state.ctrl.signal,
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                if (mySeq !== state.seq) return;   // a newer request is already on its way
                render(data);
                setStatus('');
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                setStatus('Preview not updated. Check your connection; the codes shown may be out of date.', true);
            } finally {
                if (mySeq === state.seq) stages.forEach((s) => s && s.classList.remove('is-loading'));
            }
        }

        window.refreshBookCodes = function (immediate) {
            clearTimeout(state.timer);
            state.timer = setTimeout(refresh, immediate ? 0 : 250);
        };
        // Names the form already calls from its inputs.
        window.updateLiveBarcodePreview = function () { window.refreshBookCodes(); };
        window.updateLiveQrCodePreview = function () { window.refreshBookCodes(); };

        // ── Files ─────────────────────────────────────────────────────────
        function safeName(s, fallback) {
            const t = String(s || '').replace(/[^a-zA-Z0-9_\-]+/g, '_').replace(/^_+|_+$/g, '');
            return t || fallback;
        }

        function fileBase(kind) {
            const inp = readInputs();
            if (kind === 'barcode') {
                const card = $id('bcBarcodeCard');
                return 'barcode-' + safeName(card?.dataset.value, 'book') + '-' + (card?.dataset.format || 'code128');
            }
            // qr-book-450.png: named by the number the QR carries
            return 'qr-book-' + safeName((($id('bcQrCard')?.dataset.payload || '').split('/books/')[1] || '').split(/[?#]/)[0], 'book');
        }

        function currentSvg(kind) {
            const host = $id(kind === 'barcode' ? 'barcodeSvgContainer' : 'qrSvgContainer');
            return host ? host.querySelector('svg') : null;
        }

        function viewBoxOf(svg) {
            const p = (svg.getAttribute('viewBox') || '').trim().split(/\s+/).map(Number);
            return p.length === 4 && p[2] > 0 && p[3] > 0 ? { w: p[2], h: p[3] } : null;
        }

        // A standalone copy of the SVG with explicit pixel size (the on-screen one is 100% wide).
        function standaloneSvg(svg, scale) {
            const vb = viewBoxOf(svg);
            if (!vb) return null;
            const clone = svg.cloneNode(true);
            clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            clone.removeAttribute('style');
            clone.setAttribute('width', String(+(vb.w * scale).toFixed(3)));
            clone.setAttribute('height', String(+(vb.h * scale).toFixed(3)));
            return { text: new XMLSerializer().serializeToString(clone), width: vb.w * scale, height: vb.h * scale, vb };
        }

        function saveBlob(blob, filename) {
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            setTimeout(() => { document.body.removeChild(a); URL.revokeObjectURL(url); }, 300);
        }

        // PNG at a whole number of pixels per module, drawn without smoothing: bars and
        // squares stay razor sharp, which is what scanners and printers need.
        function svgToPng(svg, kind) {
            return new Promise((resolve, reject) => {
                const vb = viewBoxOf(svg);
                if (!vb) { reject(new Error('no viewBox')); return; }
                const k = Math.max(1, Math.ceil(PNG_TARGET[kind] / vb.w));
                const sized = standaloneSvg(svg, k);
                const url = URL.createObjectURL(new Blob([sized.text], { type: 'image/svg+xml;charset=utf-8' }));
                const img = new Image();
                img.onload = () => {
                    try {
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.round(vb.w * k);
                        canvas.height = Math.round(vb.h * k);
                        const ctx = canvas.getContext('2d');
                        ctx.imageSmoothingEnabled = false;
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, canvas.width, canvas.height);
                        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('toBlob failed'))), 'image/png');
                    } catch (e) { reject(e); } finally { URL.revokeObjectURL(url); }
                };
                img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('image load failed')); };
                img.src = url;
            });
        }

        window.downloadBookCode = async function (kind, format) {
            const svg = currentSvg(kind);
            if (!svg) { setStatus('Nothing to download yet. Fill in the SKU, ISBN or Serial first.', true); return; }
            const name = fileBase(kind);
            try {
                if (format === 'svg') {
                    const s = standaloneSvg(svg, SVG_SCALE[kind]);
                    if (!s) throw new Error('no viewBox');
                    saveBlob(new Blob(['<' + '?xml version="1.0" encoding="UTF-8"?' + '>\n' + s.text], { type: 'image/svg+xml;charset=utf-8' }), name + '.svg');
                } else {
                    saveBlob(await svgToPng(svg, kind), name + '.png');
                }
                setStatus('');
            } catch (e) {
                console.error('Code download failed:', e);
                setStatus('The PNG could not be created in this browser. Use Download SVG instead.', true);
            }
        };

        window.copyBookCode = async function (kind, btn) {
            const text = kind === 'barcode' ? ($id('bcBarcodeCard')?.dataset.value || '') : ($id('bcQrCard')?.dataset.payload || '');
            if (!text) return;
            let ok = false;
            try {
                if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(text); ok = true; }
            } catch (e) { /* fall through to the textarea fallback */ }
            if (!ok) {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.setAttribute('readonly', '');
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                document.body.removeChild(ta);
            }
            if (btn) {
                const original = btn.dataset.label || btn.textContent;
                btn.dataset.label = original;
                btn.textContent = ok ? 'Copied' : 'Copy failed';
                setTimeout(() => { btn.textContent = original; }, 1400);
            }
        };

    })();

    // ══════════════════════════════════════════════════════════════════════════
    // 4. SUMMARY WORD COUNTER & SLUG AUTO-GENERATION
    // ══════════════════════════════════════════════════════════════════════════
    window.updateGenericWordCount = function(textarea, maxWords, countId, badgeId, barId, warnId) {
        if (!textarea) return;
        const text = textarea.value.trim();
        const wordCount = text ? text.split(/\s+/).length : 0;
        const countEl = document.getElementById(countId);
        const badgeEl = document.getElementById(badgeId);
        const barEl = document.getElementById(barId);
        const warnEl = document.getElementById(warnId);

        if (countEl) countEl.textContent = wordCount;

        const pct = Math.min(100, Math.round((wordCount / maxWords) * 100));
        if (barEl) {
            barEl.style.width = pct + '%';
            barEl.style.backgroundColor = wordCount > maxWords ? '#ef4444' : (pct > 80 ? '#eab308' : '#22c55e');
        }

        if (badgeEl) {
            badgeEl.className = 'word-counter-badge ' + (wordCount > maxWords ? 'danger' : (pct > 80 ? 'warning' : 'safe'));
        }

        if (warnEl) {
            if (wordCount > maxWords) {
                warnEl.textContent = `Limit exceeded by ${wordCount - maxWords} words!`;
                warnEl.classList.remove('d-none');
            } else {
                warnEl.classList.add('d-none');
            }
        }
    };

    window.autoGenerateSlugFromTitle = function() {
        const titleBn = document.getElementById('f-title')?.value || '';
        const titleEn = document.getElementById('f-title_en')?.value || '';
        const sourceText = titleEn.trim() || titleBn.trim();
        const slugInp = document.getElementById('f-slug');
        if (!sourceText || !slugInp) return;

        let cleanSlug = sourceText
            .toLowerCase()
            .replace(/[^\w\s\u0980-\u09FF-]/g, '')
            .trim()
            .replace(/\s+/g, '-');
        slugInp.value = cleanSlug;
    };

    // Boimela toggle helpers
    window.toggleAdminCustomBoimela = function() {
        const select = document.getElementById('f-ekushey_category_select');
        const customWrap = document.getElementById('adminCustomBoimelaWrapper');
        const customInp = document.getElementById('f-ekushey_category_custom');
        if (select && customWrap) {
            select.classList.add('d-none');
            customWrap.classList.remove('d-none');
            if (customInp) customInp.focus();
        }
    };

    window.resetAdminBoimelaToSelect = function() {
        const select = document.getElementById('f-ekushey_category_select');
        const customWrap = document.getElementById('adminCustomBoimelaWrapper');
        const hiddenInp = document.getElementById('f-ekushey_category');
        if (select && customWrap) {
            select.classList.remove('d-none');
            customWrap.classList.add('d-none');
            select.value = '';
            if (hiddenInp) hiddenInp.value = '';
        }
    };

    window.handleAdminBoimelaSelect = function(val) {
        if (val === '__custom__') {
            toggleAdminCustomBoimela();
            return;
        }
        const hiddenInp = document.getElementById('f-ekushey_category');
        if (hiddenInp) hiddenInp.value = val;
    };

    // ══════════════════════════════════════════════════════════════════════════
    // 5. LOOK INSIDE FORMAT TOGGLE & FILE UPLOADS
    // ══════════════════════════════════════════════════════════════════════════
    window.toggleLookInsideFormat = function(type) {
        const pdfPanel = document.getElementById('lookInsidePdfPanel');
        const imagesPanel = document.getElementById('lookInsideImagesPanel');
        if (pdfPanel && imagesPanel) {
            if (type === 'images') {
                pdfPanel.classList.add('d-none');
                imagesPanel.classList.remove('d-none');
            } else {
                pdfPanel.classList.remove('d-none');
                imagesPanel.classList.add('d-none');
            }
        }
    };

    window.previewAdminCoverInput = function(input) {
        const genInput = document.getElementById('f-generated_cover_data');
        if (genInput) genInput.value = '';
        const container = document.getElementById('preview-container-cover_image');
        const img = document.getElementById('preview-img-cover_image');
        const filename = document.getElementById('preview-filename-cover_image');
        const filesize = document.getElementById('preview-filesize-cover_image');
        const mockupImg = document.getElementById('mockupCoverImg');
        const mockupPlaceholder = document.getElementById('mockupCoverPlaceholder');

        if (input.files && input.files[0]) {
            const file = input.files[0];
            const reader = new FileReader();
            reader.onload = function(e) {
                if (img) img.src = e.target.result;
                if (filename) filename.textContent = file.name;
                if (filesize) filesize.textContent = (file.size / 1024).toFixed(1) + ' KB';
                if (container) container.classList.remove('d-none');
                if (mockupImg) {
                    mockupImg.src = e.target.result;
                    mockupImg.classList.remove('d-none');
                }
                if (mockupPlaceholder) mockupPlaceholder.classList.add('d-none');
            };
            reader.readAsDataURL(file);
        }
    };

    window.previewAdminPdfInput = function(input) {
        const container = document.getElementById('preview-container-sample_pdf_path');
        const filename = document.getElementById('preview-filename-sample_pdf_path');
        const filesize = document.getElementById('preview-filesize-sample_pdf_path');

        if (input.files && input.files[0]) {
            const file = input.files[0];
            if (filename) filename.textContent = file.name;
            if (filesize) filesize.textContent = (file.size / (1024 * 1024)).toFixed(2) + ' MB';
            if (container) container.classList.remove('d-none');
            try {
                if (uploadedSamplePdfBlobUrl) URL.revokeObjectURL(uploadedSamplePdfBlobUrl);
                uploadedSamplePdfBlobUrl = URL.createObjectURL(file);
            } catch(e) {}
        }
    };

    window.previewAdminMultiImages = function(input) {
        const container = document.getElementById('multiImagesPreviewContainer');
        const summary = document.getElementById('multiImagesSummaryReport');
        const countText = document.getElementById('multiImagesCountText');
        if (!container || !input.files) return;
        container.innerHTML = '';

        const count = input.files.length;
        if (count > 0) {
            if (summary) summary.classList.remove('d-none');
            if (countText) countText.textContent = count;
        } else {
            if (summary) summary.classList.add('d-none');
        }

        uploadedSampleImageUrls = [];
        Array.from(input.files).forEach((file, idx) => {
            if (file.type.startsWith('image/')) {
                uploadedSampleImageUrls.push(URL.createObjectURL(file));
            }
            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const badge = document.createElement('div');
                    badge.className = 'position-relative border rounded-3 p-1 text-center bg-white shadow-xs';
                    badge.style.width = '74px';
                    badge.innerHTML = `
                        <div class="position-relative rounded overflow-hidden" style="height: 64px;">
                            <img src="${e.target.result}" class="w-100 h-100 object-fit-cover rounded">
                            <span class="badge bg-dark position-absolute top-0 start-0 m-0.5" style="font-size: 8px;">#${idx + 1}</span>
                        </div>
                        <div class="text-dark fw-semibold text-truncate mt-1" style="font-size: 9.5px;" title="${file.name}">Page ${idx + 1}</div>
                        <div class="text-muted" style="font-size: 8.5px;">${(file.size/1024).toFixed(0)} KB</div>
                    `;
                    container.appendChild(badge);
                };
                reader.readAsDataURL(file);
            }
        });
    };

    window.clearAdminMultiImages = function() {
        const input = document.getElementById('f-look_inside_images');
        if (input) input.value = '';
        const container = document.getElementById('multiImagesPreviewContainer');
        if (container) container.innerHTML = '';
        const summary = document.getElementById('multiImagesSummaryReport');
        if (summary) summary.classList.add('d-none');
    };

    // ══════════════════════════════════════════════════════════════════════════
    // SAMPLE / LOOK INSIDE LIVE READER PREVIEW ENGINE
    // ══════════════════════════════════════════════════════════════════════════
    let uploadedSamplePdfBlobUrl = null;
    let uploadedSampleImageUrls = [];

    window.openSampleLookInsidePreviewModal = function() {
        const modalEl = document.getElementById('sampleLookInsidePreviewModal');
        if (!modalEl) return;

        const formatType = document.getElementById('f-look_inside_type')?.value || 'pdf';
        const badge = document.getElementById('sampleModalFormatBadge');
        if (badge) badge.textContent = formatType.toUpperCase();

        const pdfWrap = document.getElementById('samplePdfViewerContainer');
        const pdfIframe = document.getElementById('samplePdfIframe');
        const imgWrap = document.getElementById('sampleImagesViewerContainer');
        const imgList = document.getElementById('sampleImagesCarouselList');
        const emptyState = document.getElementById('sampleEmptyStateContainer');

        pdfWrap?.classList.add('d-none');
        imgWrap?.classList.add('d-none');
        emptyState?.classList.add('d-none');

        const btn = document.getElementById('btnOpenSamplePreview');
        const savedPdf = btn?.getAttribute('data-saved-pdf') || '';
        let savedImages = [];
        try {
            savedImages = JSON.parse(btn?.getAttribute('data-saved-images') || '[]');
        } catch(e) {
            savedImages = [];
        }

        if (formatType === 'pdf') {
            const activePdfUrl = uploadedSamplePdfBlobUrl || savedPdf;
            if (activePdfUrl && pdfIframe && pdfWrap) {
                pdfIframe.src = activePdfUrl;
                pdfWrap.classList.remove('d-none');
            } else {
                emptyState?.classList.remove('d-none');
            }
        } else {
            // Images format
            const activeImages = uploadedSampleImageUrls.length ? uploadedSampleImageUrls : savedImages;
            if (activeImages.length && imgList && imgWrap) {
                imgList.innerHTML = '';
                activeImages.forEach((imgSrc, idx) => {
                    const card = document.createElement('div');
                    card.className = 'w-100 bg-white rounded-3 shadow-sm border p-2 text-center position-relative';
                    card.innerHTML = `
                        <div class="d-flex align-items-center justify-content-between mb-1 pb-1 border-bottom px-2">
                            <span class="badge bg-dark rounded-pill" style="font-size: 10px;">Page ${idx + 1}</span>
                            <span class="text-muted small" style="font-size: 10.5px;">Sample Page</span>
                        </div>
                        <img src="${imgSrc}" class="img-fluid rounded border shadow-2xs" style="max-height: 65vh; object-fit: contain;">
                    `;
                    imgList.appendChild(card);
                });
                imgWrap.classList.remove('d-none');
            } else {
                emptyState?.classList.remove('d-none');
            }
        }

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    };

    window.clearAdminFileInput = function(inputId, containerId, mockupImgId) {
        const input = document.getElementById(inputId);
        if (input) input.value = '';
        const container = document.getElementById(containerId);
        if (container) container.classList.add('d-none');
        if (inputId === 'f-cover_image') {
            const genInput = document.getElementById('f-generated_cover_data');
            if (genInput) genInput.value = '';
            generateAutoBookCoverLive(true);
        }
    };

    window.handleDropzoneDragOver = function(e, dropzoneEl) {
        e.preventDefault();
        e.stopPropagation();
        dropzoneEl.classList.add('dragover');
    };

    window.handleDropzoneDragLeave = function(e, dropzoneEl) {
        e.preventDefault();
        e.stopPropagation();
        dropzoneEl.classList.remove('dragover');
    };

    window.handleDropzoneDrop = function(e, dropzoneEl, inputId) {
        e.preventDefault();
        e.stopPropagation();
        dropzoneEl.classList.remove('dragover');
        
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            const fileInput = document.getElementById(inputId);
            if (fileInput) {
                fileInput.files = e.dataTransfer.files;
                if (inputId === 'f-cover_image') {
                    previewAdminCoverInput(fileInput);
                } else if (inputId === 'f-sample_pdf_path') {
                    previewAdminPdfInput(fileInput);
                } else if (inputId === 'f-look_inside_images') {
                    previewAdminMultiImages(fileInput);
                }
            }
        }
    };

    // ══════════════════════════════════════════════════════════════════════════
    // 6. LIVE 3D BOOK MOCKUP CARD & INSTANT AUTO COVER STUDIO
    // ══════════════════════════════════════════════════════════════════════════
    window.updateLiveMockupCard = function() {
        const titleEl = document.getElementById('f-title');
        const titleEnEl = document.getElementById('f-title_en');
        const mockTitle = document.getElementById('mockupTitle');
        const mockAuthor = document.getElementById('mockupAuthor');
        const mockFinal = document.getElementById('mockupFinalPrice');
        const mockBadge = document.getElementById('mockupDiscountBadge');

        if (mockTitle) {
            const tVal = (titleEl && titleEl.value.trim()) ? titleEl.value.trim() : (titleEnEl ? titleEnEl.value.trim() : '');
            mockTitle.textContent = tVal || 'Book Title';
        }

        const authorInputs = document.querySelectorAll('input[name="author_names[]"]');
        const authorNames = Array.from(authorInputs).map(i => i.value.trim()).filter(Boolean);
        if (mockAuthor) {
            mockAuthor.textContent = authorNames.length ? authorNames.join(', ') : 'Author Name';
        }

        if (mockFinal) {
            const coverType = document.getElementById('f-cover_type')?.value || 'hardcover';
            let price = 0;
            let discPrice = 0;

            if (coverType === 'hardcover') {
                price = parseFloat(document.getElementById('f-hardcover_price')?.value) || 0;
                discPrice = parseFloat(document.getElementById('f-hardcover_discount_price')?.value) || 0;
            } else {
                price = parseFloat(document.getElementById('f-price')?.value) || 0;
                discPrice = parseFloat(document.getElementById('f-discount_price')?.value) || 0;
            }

            const finalPrice = (discPrice > 0 && discPrice < price) ? discPrice : price;
            mockFinal.textContent = finalPrice > 0 ? '৳' + finalPrice.toFixed(2) : '৳0.00';

            if (mockBadge) {
                if (price > 0 && discPrice > 0 && discPrice < price) {
                    const pct = Math.round(((price - discPrice) / price) * 100);
                    mockBadge.textContent = `-${pct}%`;
                    mockBadge.classList.remove('d-none');
                } else {
                    mockBadge.classList.add('d-none');
                }
            }
        }
    };

    window.applyAutoCoverTheme = function(key) {
        if (!presets[key]) key = 'royal_blue';
        currentThemeKey = key;
        userRequestedNewCover = true; const regenFlag = document.getElementById('f-regenerate_cover'); if (regenFlag) regenFlag.value = '1';
        const themeInp = document.getElementById('f-auto_cover_theme');
        if (themeInp) themeInp.value = key;

        const swatches = document.querySelectorAll('#autoCoverThemeSwatches .cover-theme-btn');
        swatches.forEach(btn => {
            btn.classList.remove('border-primary', 'shadow', 'active');
            if (btn.getAttribute('onclick')?.includes(`'${key}'`)) {
                btn.classList.add('border-primary', 'shadow', 'active');
                btn.style.outline = '2px solid #3b82f6';
                btn.style.outlineOffset = '2px';
            } else {
                btn.style.outline = 'none';
            }
        });

        generateAutoBookCoverLive(true);
    };

    window.magicAutoGenerateCover = function() {
        const keys = Object.keys(presets);
        const randomKey = keys[Math.floor(Math.random() * keys.length)];
        userRequestedNewCover = true; const regenFlag = document.getElementById('f-regenerate_cover'); if (regenFlag) regenFlag.value = '1';
        applyAutoCoverTheme(randomKey);
    };

    // ══════════════════════════════════════════════════════════════════════════
    // 7. ADVANCED BOOK COVER STUDIO ENGINE & CUSTOMIZATION
    // ══════════════════════════════════════════════════════════════════════════
    let studioCustomBgImage = null;
    let studioPreviewMode = '2d';

    const studioThemes = {
        royal_blue: { name: 'Royal Navy', bg: '#0f172a', bg2: '#1e3a8a', title: '#ffffff', author: '#fde047', accent: '#fbbf24', font: 'Hind Siliguri', border: 'double_gold', emblem: 'monogram' },
        deep_emerald: { name: 'Emerald', bg: '#064e3b', bg2: '#065f46', title: '#ffffff', author: '#fef08a', accent: '#a7f3d0', font: 'SolaimanLipi', border: 'corner_ornate', emblem: 'geometric_star' },
        crimson_ruby: { name: 'Crimson Ruby', bg: '#450a0a', bg2: '#7f1d1d', title: '#ffffff', author: '#fed7aa', accent: '#fb923c', font: 'Noto Serif Bengali', border: 'double_gold', emblem: 'monogram' },
        regal_purple: { name: 'Regal Purple', bg: '#2e1065', bg2: '#4c1d95', title: '#ffffff', author: '#fef08a', accent: '#d8b4fe', font: 'Kalpurush', border: 'double_gold', emblem: 'feather_quill' },
        midnight_slate: { name: 'Midnight Slate', bg: '#18181b', bg2: '#27272a', title: '#ffffff', author: '#e2e8f0', accent: '#cbd5e1', font: 'Hind Siliguri', border: 'single_thin', emblem: 'none' },
        warm_brown: { name: 'Vintage Leather', bg: '#3b1d11', bg2: '#78350f', title: '#ffffff', author: '#fde047', accent: '#f59e0b', font: 'Tiro Bangla', border: 'corner_ornate', emblem: 'open_book' },
        dark_teal: { name: 'Deep Teal', bg: '#042f2e', bg2: '#115e59', title: '#ffffff', author: '#a7f3d0', accent: '#2dd4bf', font: 'SolaimanLipi', border: 'single_thin', emblem: 'monogram' },
        aurora_sunset: { name: 'Aurora Sunset', bg: '#1e1b4b', bg2: '#831843', title: '#ffffff', author: '#fed7aa', accent: '#f43f5e', font: 'Hind Siliguri', border: 'single_thin', emblem: 'monogram' }
    };

    window.openBookCoverStudioModal = function() {
        const modalEl = document.getElementById('bookCoverStudioModal');
        if (!modalEl) return;
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        setTimeout(function() {
            renderStudioCanvas();
        }, 200);
    };

    window.selectStudioTheme = function(key) {
        const t = studioThemes[key];
        if (!t) return;
        currentThemeKey = key;
        
        document.getElementById('studio-bg-color').value = t.bg;
        document.getElementById('studio-bg-color-hex').value = t.bg;
        document.getElementById('studio-bg-color2').value = t.bg2;
        document.getElementById('studio-bg-color2-hex').value = t.bg2;
        document.getElementById('studio-title-color').value = t.title;
        document.getElementById('studio-title-color-hex').value = t.title;
        document.getElementById('studio-author-color').value = t.author;
        document.getElementById('studio-author-color-hex').value = t.author;
        document.getElementById('studio-accent-color').value = t.accent;
        document.getElementById('studio-accent-color-hex').value = t.accent;
        document.getElementById('studio-font-family').value = t.font;
        document.getElementById('studio-border-style').value = t.border;



        renderStudioCanvas();
    };

    window.handleStudioBgImageUpload = function(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = new Image();
                img.onload = function() {
                    studioCustomBgImage = img;
                    const clearBtn = document.getElementById('studioClearBgArtBtn');
                    if (clearBtn) clearBtn.classList.remove('d-none');
                    renderStudioCanvas();
                };
                img.src = e.target.result;
            };
            reader.readAsDataURL(input.files[0]);
        }
    };

    window.clearStudioCustomBgArt = function() {
        studioCustomBgImage = null;
        const input = document.getElementById('studio-bg-image-upload');
        if (input) input.value = '';
        const clearBtn = document.getElementById('studioClearBgArtBtn');
        if (clearBtn) clearBtn.classList.add('d-none');
        renderStudioCanvas();
    };

    window.switchStudioPreviewMode = function(mode) {
        studioPreviewMode = mode;
        const btn2d = document.getElementById('studioView2dBtn');
        const btn3d = document.getElementById('studioView3dBtn');
        const wrap2d = document.getElementById('studio2dPreviewWrap');
        const wrap3d = document.getElementById('studio3dPreviewWrap');

        if (mode === '3d') {
            btn2d?.classList.remove('active');
            btn3d?.classList.add('active');
            wrap2d?.classList.add('d-none');
            wrap2d?.classList.remove('d-flex');
            wrap3d?.classList.remove('d-none');
            wrap3d?.classList.add('d-flex');
            const canvas = document.getElementById('studioCoverCanvas');
            const img3d = document.getElementById('studio3dMockupImg');
            if (canvas && img3d) {
                img3d.src = canvas.toDataURL('image/webp', 0.95);
            }
        } else {
            btn3d?.classList.remove('active');
            btn2d?.classList.add('active');
            wrap3d?.classList.add('d-none');
            wrap3d?.classList.remove('d-flex');
            wrap2d?.classList.remove('d-none');
            wrap2d?.classList.add('d-flex');
        }
    };

    window.randomizeStudioDesign = function() {
        const keys = Object.keys(studioThemes);
        const randKey = keys[Math.floor(Math.random() * keys.length)];
        selectStudioTheme(randKey);
    };

    window.resetStudioDesign = function() {
        selectStudioTheme('royal_blue');
        clearStudioCustomBgArt();
        document.getElementById('studio-custom-title').value = '';
        document.getElementById('studio-custom-author').value = '';
        renderStudioCanvas();
    };

    window.renderStudioCanvas = function() {
        const canvas = document.getElementById('studioCoverCanvas');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        const width = 600;
        const height = 900;

        // Sync slider values in UI
        const opacityEl = document.getElementById('studio-bg-opacity');
        const opacityVal = document.getElementById('studio-bg-opacity-val');
        if (opacityEl && opacityVal) opacityVal.textContent = opacityEl.value + '%';

        const titleSizeEl = document.getElementById('studio-title-size');
        const titleSizeVal = document.getElementById('studio-title-size-val');
        if (titleSizeEl && titleSizeVal) titleSizeVal.textContent = titleSizeEl.value + 'px';

        const authorSizeEl = document.getElementById('studio-author-size');
        const authorSizeVal = document.getElementById('studio-author-size-val');
        if (authorSizeEl && authorSizeVal) authorSizeVal.textContent = authorSizeEl.value + 'px';

        const bgColor = document.getElementById('studio-bg-color')?.value || '#0f172a';
        const bgColor2 = document.getElementById('studio-bg-color2')?.value || '#1e3a8a';
        const useGrad = document.getElementById('studio-use-gradient')?.checked ?? true;
        const titleColor = document.getElementById('studio-title-color')?.value || '#ffffff';
        const authorColor = document.getElementById('studio-author-color')?.value || '#fde047';
        const accentColor = document.getElementById('studio-accent-color')?.value || '#fbbf24';
        const fontFamily = document.getElementById('studio-font-family')?.value || 'Hind Siliguri';
        const titleSize = parseInt(titleSizeEl?.value || '48', 10);
        const authorSize = parseInt(authorSizeEl?.value || '26', 10);
        const borderStyle = document.getElementById('studio-border-style')?.value || 'double_gold';
        const centerEmblem = document.getElementById('studio-center-emblem')?.value || 'monogram';
        const showPubBadge = document.getElementById('studio-show-publisher-badge')?.checked ?? true;
        const showFooterBrand = document.getElementById('studio-show-footer-brand')?.checked ?? true;
        const texturePattern = document.getElementById('studio-texture-pattern')?.value || 'dots';
        const vignette = document.getElementById('studio-vignette')?.value || 'subtle';
        const layoutStyle = document.querySelector('input[name="studio_layout_style"]:checked')?.value || 'classic';

        // Content
        const customTitle = document.getElementById('studio-custom-title')?.value.trim();
        const customAuthor = document.getElementById('studio-custom-author')?.value.trim();
        const formTitle = (document.getElementById('f-title')?.value || document.getElementById('f-title_en')?.value || '').trim();
        const formAuthor = (document.getElementById('f-primary_author_name')?.value || '').trim();
        const title = customTitle || formTitle || 'Book Title';
        const author = customAuthor || formAuthor || 'Author Name';
        const firstLetter = (title.charAt(0) || 'B').toUpperCase();

        // 1. Base Background
        if (useGrad) {
            const grad = ctx.createLinearGradient(0, 0, width, height);
            grad.addColorStop(0, bgColor);
            grad.addColorStop(1, bgColor2);
            ctx.fillStyle = grad;
        } else {
            ctx.fillStyle = bgColor;
        }
        ctx.fillRect(0, 0, width, height);

        // 2. Custom Background Image Overlay
        if (studioCustomBgImage) {
            const opacity = (parseInt(opacityEl?.value || '45', 10)) / 100;
            ctx.save();
            ctx.globalAlpha = opacity;
            const hRatio = width / studioCustomBgImage.width;
            const vRatio = height / studioCustomBgImage.height;
            const ratio = Math.max(hRatio, vRatio);
            const centerShiftX = (width - studioCustomBgImage.width * ratio) / 2;
            const centerShiftY = (height - studioCustomBgImage.height * ratio) / 2;
            ctx.drawImage(studioCustomBgImage, 0, 0, studioCustomBgImage.width, studioCustomBgImage.height,
                          centerShiftX, centerShiftY, studioCustomBgImage.width * ratio, studioCustomBgImage.height * ratio);
            ctx.restore();
        }

        // 3. Texture Pattern
        if (texturePattern === 'dots') {
            ctx.fillStyle = 'rgba(255, 255, 255, 0.04)';
            for (let x = 20; x < width; x += 30) {
                for (let y = 20; y < height; y += 30) {
                    ctx.beginPath();
                    ctx.arc(x, y, 1.5, 0, Math.PI * 2);
                    ctx.fill();
                }
            }
        } else if (texturePattern === 'diagonal') {
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.03)';
            ctx.lineWidth = 1;
            for (let i = -height; i < width; i += 28) {
                ctx.beginPath();
                ctx.moveTo(i, 0);
                ctx.lineTo(i + height, height);
                ctx.stroke();
            }
        }

        // 4. Vignette
        if (vignette !== 'none') {
            const vGrad = ctx.createRadialGradient(width/2, height/2, 180, width/2, height/2, 520);
            vGrad.addColorStop(0, 'rgba(0,0,0,0)');
            vGrad.addColorStop(1, vignette === 'strong' ? 'rgba(0,0,0,0.65)' : 'rgba(0,0,0,0.35)');
            ctx.fillStyle = vGrad;
            ctx.fillRect(0, 0, width, height);
        }

        // 5. Borders
        if (borderStyle === 'double_gold') {
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.2)';
            ctx.lineWidth = 2;
            ctx.strokeRect(24, 24, 552, 852);
            ctx.strokeStyle = accentColor;
            ctx.lineWidth = 3;
            ctx.strokeRect(34, 34, 532, 832);
        } else if (borderStyle === 'single_thin') {
            ctx.strokeStyle = accentColor;
            ctx.lineWidth = 2;
            ctx.strokeRect(30, 30, 540, 840);
        } else if (borderStyle === 'corner_ornate') {
            ctx.strokeStyle = accentColor;
            ctx.lineWidth = 2;
            ctx.strokeRect(35, 35, 530, 830);
            const cornSize = 25;
            [[35,35], [565,35], [35,865], [565,865]].forEach(([cx, cy]) => {
                ctx.fillStyle = accentColor;
                ctx.fillRect(cx - 3, cy - 3, 6, 6);
            });
        }

        // 6. Top Publisher Badge
        if (showPubBadge) {
            ctx.fillStyle = accentColor;
            ctx.globalAlpha = 0.22;
            ctx.beginPath();
            ctx.roundRect(175, 60, 250, 42, 21);
            ctx.fill();
            ctx.globalAlpha = 1.0;

            ctx.textAlign = 'center';
            ctx.fillStyle = accentColor;
            ctx.font = 'bold 15px "Inter", sans-serif';
            ctx.fillText('IDEA PUBLICATION', 300, 87);
        }

        // 7. Center Emblem
        if (centerEmblem === 'monogram') {
            ctx.fillStyle = 'rgba(0, 0, 0, 0.35)';
            ctx.beginPath();
            ctx.arc(300, 260, 78, 0, Math.PI * 2);
            ctx.fill();

            ctx.strokeStyle = accentColor;
            ctx.lineWidth = 3;
            ctx.globalAlpha = 0.75;
            ctx.beginPath();
            ctx.arc(300, 260, 72, 0, Math.PI * 2);
            ctx.stroke();
            ctx.globalAlpha = 1.0;

            ctx.fillStyle = accentColor;
            ctx.font = 'bold 84px "' + fontFamily + '", serif';
            ctx.textBaseline = 'middle';
            ctx.fillText(firstLetter, 300, 264);
            ctx.textBaseline = 'alphabetic';
        } else if (centerEmblem === 'geometric_star') {
            ctx.save();
            ctx.translate(300, 260);
            ctx.strokeStyle = accentColor;
            ctx.lineWidth = 3;
            ctx.strokeRect(-50, -50, 100, 100);
            ctx.rotate(45 * Math.PI / 180);
            ctx.strokeRect(-50, -50, 100, 100);
            ctx.restore();
        }

        // 8. Title Wrapping
        ctx.textAlign = 'center';
        ctx.font = 'bold ' + titleSize + 'px "' + fontFamily + '", serif';
        ctx.fillStyle = titleColor;

        const words = title.split(' ');
        let lines = [];
        let currentLine = '';
        const maxChars = titleSize > 50 ? 12 : (titleSize > 40 ? 16 : 22);
        words.forEach(w => {
            const test = currentLine ? currentLine + ' ' + w : w;
            if (test.length > maxChars && currentLine) {
                lines.push(currentLine);
                currentLine = w;
            } else {
                currentLine = test;
            }
        });
        if (currentLine) lines.push(currentLine);
        if (lines.length > 3) {
            lines = lines.slice(0, 3);
            lines[2] += '...';
        }

        const lineHeight = titleSize * 1.25;
        const startY = (layoutStyle === 'minimal') ? 380 : 460;
        lines.forEach((l, i) => {
            ctx.fillText(l, 300, startY + (i * lineHeight));
        });

        // 9. Divider
        const divY = startY + (lines.length * lineHeight) + 20;
        ctx.strokeStyle = accentColor;
        ctx.lineWidth = 2;
        ctx.globalAlpha = 0.85;
        ctx.beginPath();
        ctx.moveTo(210, divY);
        ctx.lineTo(390, divY);
        ctx.stroke();
        ctx.globalAlpha = 1.0;

        // 10. Author
        ctx.fillStyle = authorColor;
        ctx.font = '600 ' + authorSize + 'px "' + fontFamily + '", serif';
        ctx.fillText(author, 300, divY + authorSize + 16);

        // 11. Footer Brand
        if (showFooterBrand) {
            const pubSelect = document.getElementById('f-publisher_id');
            const pubName = (pubSelect && pubSelect.selectedIndex > 0 ? pubSelect.options[pubSelect.selectedIndex].text : 'IDEA PUBLICATION').trim();
            ctx.fillStyle = 'rgba(255, 255, 255, 0.75)';
            ctx.font = '500 12px "' + fontFamily + '", sans-serif';
            ctx.fillText(pubName.toUpperCase(), 300, 835);
        }

        // If 3D mode is active, sync 3D image
        if (studioPreviewMode === '3d') {
            const img3d = document.getElementById('studio3dMockupImg');
            if (img3d) img3d.src = canvas.toDataURL('image/webp', 0.95);
        }
    };

    window.applyStudioCoverToForm = function() {
        const canvas = document.getElementById('studioCoverCanvas');
        if (!canvas) return;
        const dataUrl = canvas.toDataURL('image/webp', 0.95);

        const mockupImg = document.getElementById('mockupCoverImg');
        const placeholder = document.getElementById('mockupCoverPlaceholder');
        if (mockupImg) {
            mockupImg.src = dataUrl;
            mockupImg.classList.remove('d-none');
        }
        if (placeholder) {
            placeholder.classList.add('d-none');
        }

        const genInput = document.getElementById('f-generated_cover_data');
        if (genInput) {
            genInput.value = dataUrl;
        }

        const themeInp = document.getElementById('f-auto_cover_theme');
        if (themeInp) {
            themeInp.value = currentThemeKey;
        }

        const modalEl = document.getElementById('bookCoverStudioModal');
        if (modalEl) {
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
        }

        updateLiveMockupCard();
    };

    window.downloadStudioCover = function() {
        const canvas = document.getElementById('studioCoverCanvas');
        if (!canvas) return;
        const link = document.createElement('a');
        const slug = (document.getElementById('f-slug')?.value || 'book-cover').trim();
        link.download = slug + '-cover.webp';
        link.href = canvas.toDataURL('image/webp', 0.95);
        link.click();
    };

    window.generateAutoBookCoverLive = function(force = false) {
        const fileInput = document.getElementById('f-cover_image');
        if (fileInput && fileInput.files && fileInput.files.length > 0) return;
        if (hasInitialCover && !userRequestedNewCover && !force) return;

        const titleInput = document.getElementById('f-title');
        const titleEnInput = document.getElementById('f-title_en');
        let title = (titleInput && titleInput.value.trim()) ? titleInput.value.trim() : '';
        if (!title && titleEnInput && titleEnInput.value.trim()) {
            title = titleEnInput.value.trim();
        }
        if (!title) title = 'Book Title';

        let authorName = '';
        const authorInputs = document.querySelectorAll('.author-name-input');
        authorInputs.forEach(inp => {
            if (inp.value.trim()) {
                authorName = (authorName ? authorName + ', ' : '') + inp.value.trim();
            }
        });
        if (!authorName) {
            const firstAuthSel = document.querySelector('select[name="author_ids[]"]');
            if (firstAuthSel && firstAuthSel.selectedOptions[0] && firstAuthSel.value) {
                authorName = firstAuthSel.selectedOptions[0].text;
            }
        }
        if (!authorName) authorName = 'Idea Prakashan';

        const theme = presets[currentThemeKey] || presets.royal_blue;
        const bgColor = theme.bg;
        const titleColor = theme.title;
        const authorColor = theme.author;
        const accentColor = theme.accent || '#fbbf24';
        const selectedFont = theme.font || 'Hind Siliguri';
        const firstLetter = (title.charAt(0) || 'B').toUpperCase();

        const canvas = document.createElement('canvas');
        canvas.width = 600;
        canvas.height = 900;
        const ctx = canvas.getContext('2d');

        // Background
        ctx.fillStyle = bgColor;
        ctx.fillRect(0, 0, 600, 900);

        const grad = ctx.createLinearGradient(0, 0, 600, 900);
        grad.addColorStop(0, 'rgba(255,255,255,0.06)');
        grad.addColorStop(0.7, 'rgba(255,255,255,0)');
        grad.addColorStop(1, 'rgba(0,0,0,0.12)');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, 600, 900);

        // Pattern
        ctx.fillStyle = 'rgba(255, 255, 255, 0.04)';
        for (let x = 20; x < 600; x += 30) {
            for (let y = 20; y < 900; y += 30) {
                ctx.beginPath();
                ctx.arc(x, y, 1.5, 0, Math.PI * 2);
                ctx.fill();
            }
        }

        // Borders
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.18)';
        ctx.lineWidth = 2;
        ctx.strokeRect(25, 25, 550, 850);
        ctx.strokeStyle = accentColor;
        ctx.lineWidth = 3;
        ctx.strokeRect(35, 35, 530, 830);

        // Brand badge
        ctx.fillStyle = accentColor;
        ctx.globalAlpha = 0.2;
        ctx.beginPath();
        ctx.roundRect(175, 60, 250, 44, 22);
        ctx.fill();
        ctx.globalAlpha = 1.0;

        ctx.textAlign = 'center';
        ctx.fillStyle = accentColor;
        ctx.font = 'bold 16px "Inter", sans-serif';
        ctx.fillText('IDEA PUBLICATION', 300, 88);

        // Stylized letter monogram
        ctx.fillStyle = 'rgba(0, 0, 0, 0.4)';
        ctx.beginPath();
        ctx.arc(300, 260, 80, 0, Math.PI * 2);
        ctx.fill();

        ctx.strokeStyle = accentColor;
        ctx.lineWidth = 3;
        ctx.globalAlpha = 0.7;
        ctx.beginPath();
        ctx.arc(300, 260, 74, 0, Math.PI * 2);
        ctx.stroke();
        ctx.globalAlpha = 1.0;

        ctx.fillStyle = accentColor;
        ctx.font = 'bold 88px "' + selectedFont + '", "SolaimanLipi", serif';
        ctx.textBaseline = 'middle';
        ctx.fillText(firstLetter, 300, 265);
        ctx.textBaseline = 'alphabetic';

        // Title wrapped
        const fontSize = title.length > 35 ? 36 : (title.length > 18 ? 44 : 50);
        ctx.font = 'bold ' + fontSize + 'px "' + selectedFont + '", "SolaimanLipi", "Kalpurush", serif';
        ctx.fillStyle = titleColor;

        const words = title.split(' ');
        let lines = [];
        let currentLine = '';
        const maxChars = fontSize > 45 ? 12 : (fontSize > 38 ? 16 : 20);
        words.forEach(word => {
            const testLine = currentLine ? currentLine + ' ' + word : word;
            if (testLine.length > maxChars && currentLine) {
                lines.push(currentLine);
                currentLine = word;
            } else {
                currentLine = testLine;
            }
        });
        if (currentLine) lines.push(currentLine);

        if (lines.length > 3) {
            lines = lines.slice(0, 3);
            lines[2] += '...';
        }

        const lineHeight = fontSize * 1.28;
        const titleBlockHeight = lines.length * lineHeight;
        const startY = 460;

        lines.forEach((line, idx) => {
            ctx.fillText(line, 300, startY + (idx * lineHeight));
        });

        // Divider
        const dividerY = startY + titleBlockHeight + 20;
        ctx.strokeStyle = accentColor;
        ctx.lineWidth = 2;
        ctx.globalAlpha = 0.8;
        ctx.beginPath();
        ctx.moveTo(200, dividerY);
        ctx.lineTo(400, dividerY);
        ctx.stroke();
        ctx.globalAlpha = 1.0;

        // Author
        ctx.fillStyle = authorColor;
        ctx.font = '600 26px "' + selectedFont + '", "SolaimanLipi", serif';
        ctx.fillText(authorName, 300, dividerY + 45);

        // Footer
        const pubSelectEl = document.getElementById('f-publisher_id');
        const pubNameText = (pubSelectEl && pubSelectEl.selectedIndex > 0 ? pubSelectEl.options[pubSelectEl.selectedIndex].text : 'IDEA PUBLICATION').trim();
        ctx.fillStyle = 'rgba(255, 255, 255, 0.7)';
        ctx.font = '500 12px "' + selectedFont + '", sans-serif';
        ctx.fillText(pubNameText.toUpperCase(), 300, 835);

        const dataUrl = canvas.toDataURL('image/webp', 0.95);

        const mockupImg = document.getElementById('mockupCoverImg');
        const placeholder = document.getElementById('mockupCoverPlaceholder');
        if (mockupImg) {
            mockupImg.src = dataUrl;
            mockupImg.classList.remove('d-none');
        }
        if (placeholder) {
            placeholder.classList.add('d-none');
        }

        const genInput = document.getElementById('f-generated_cover_data');
        if (genInput) {
            genInput.value = dataUrl;
        }

        updateLiveMockupCard();
    };

    // Smooth navigation tabs
    document.querySelectorAll('.a4-nav-tab').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const targetId = this.getAttribute('href');
            const targetEl = document.querySelector(targetId);
            if (targetEl) {
                targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                document.querySelectorAll('.a4-nav-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
            }
        });
    });

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        updateContributorSummary();
        updatePaperbackCalculations();
        updateHardcoverCalculations();
        updateLiveMockupCard();

        const summaryTextarea = document.getElementById('f-summary');
        if (summaryTextarea) {
            updateGenericWordCount(summaryTextarea, 1000, 'summaryWordCount', 'summaryWordBadge', 'summaryProgressBar', 'summaryWarning');
        }

        const descTextarea = document.getElementById('f-description');
        if (descTextarea) {
            updateGenericWordCount(descTextarea, 5000, 'descWordCount', 'descWordBadge', 'descProgressBar', 'descWarning');
        }

        const ideaInput = document.getElementById('f-idea_serial_no');
        const skuInput = document.getElementById('f-sku');
        @if(empty($record->id))
            if (ideaInput && !ideaInput.value) {
                generateAutoIdeaSerialForForm();
            }
            if (skuInput && !skuInput.value) {
                generateAutoGeneralSkuForForm();
            }
        @endif

        updateLiveQrCodePreview();
        updateLiveBarcodePreview();
        ['f-idea_serial_no', 'f-sku', 'f-isbn', 'f-slug', 'f-title'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', function() {
                    updateLiveQrCodePreview();
                    updateLiveBarcodePreview();
                });
            }
        });

        const titleInp = document.getElementById('f-title');
        if (titleInp) {
            titleInp.addEventListener('input', function() {
                if (!hasInitialCover || userRequestedNewCover) {
                    generateAutoBookCoverLive(false);
                }
            });
        }

        setTimeout(function() {
            if (!hasInitialCover) {
                generateAutoBookCoverLive(false);
            }
        }, 150);
    });
})();

    // ── Pricing lives in the price table (public/js/book-price-grid.js) ──
    // The names below were the old per-box handlers; they are kept as harmless aliases so nothing that
    // still calls them can write into the table (that was the source of prices changing by themselves).
    (function () {
        const noop = function () {};
        const refresh = function () { if (typeof updateLiveMockupCard === 'function') updateLiveMockupCard(); };
        ['onPaperbackPriceChange', 'onPaperbackPurchaseDiscountChange', 'onPaperbackCostChange', 'onPaperbackSoldPercentChange',
         'onHardcoverPriceChange', 'onHardcoverPurchaseDiscountChange', 'onHardcoverCostChange', 'onHardcoverSoldPercentChange',
         'applyPaperbackQuickDiscount', 'applyHardcoverQuickDiscount'].forEach(function (n) { window[n] = refresh; });
        window.updatePaperbackCalculations = noop;
        window.updateHardcoverCalculations = noop;
        window.onCoverTypeDropdownChange = refresh;   // the table follows #f-cover_type by itself
    })();
    // ── One save bar + "you have unsaved changes" ───────────────────────────
    (function () {
        const form = document.getElementById('contentMainForm');
        const bar = document.getElementById('bfSaveBar');
        if (!form || !bar) return;
        const label = document.getElementById('bfSaveState');
        const saveBtn = document.getElementById('bfSaveBtn');
        const head = document.querySelector('[data-bf-head]');
        let dirty = false, saving = false;

        function setState(s, text) {
            bar.dataset.state = s;
            label.textContent = text;
            if (head) head.classList.toggle('is-dirty', s === 'dirty');
        }
        window.bfMarkDirty = function () {
            if (saving || dirty) return;
            dirty = true;
            setState('dirty', 'অসংরক্ষিত পরিবর্তন আছে');
        };
        // Only what a person types or picks counts; values the page fills in by itself do not.
        const onEdit = (e) => { if (e.isTrusted) window.bfMarkDirty(); };
        form.addEventListener('input', onEdit, true);
        form.addEventListener('change', onEdit, true);
        form.addEventListener('bf:code', () => window.bfMarkDirty());

        @if ($errors->any())
            dirty = true;
            setState('dirty', 'সংরক্ষণ হয়নি — উপরের ভুলগুলো ঠিক করে আবার Save করুন');
        @endif

        form.addEventListener('submit', (e) => {
            setTimeout(() => {                       // after the form's own submit checks
                if (e.defaultPrevented) return;
                saving = true;
                setState('saving', 'সংরক্ষণ হচ্ছে…');
                saveBtn.classList.add('is-busy');
                saveBtn.setAttribute('aria-busy', 'true');
            }, 0);
        });
        window.addEventListener('beforeunload', (e) => {
            if (dirty && !saving) { e.preventDefault(); e.returnValue = ''; }
        });

        // Wide screens: the bar slides in only once the Save at the top has scrolled away.
        if (head && 'IntersectionObserver' in window) {
            new IntersectionObserver(([entry]) => bar.classList.toggle('is-shown', !entry.isIntersecting), { rootMargin: '-80px 0px 0px 0px' }).observe(head);
        } else {
            bar.classList.add('is-shown');
        }
    })();

    // ── SKU / Serial: says at once whether the code is free, and offers a free one if not ──
    (function () {
        const url = @json(route('admin.books.check-code'));
        const ignore = @json(isset($record) ? $record->getKey() : null);
        document.querySelectorAll('[data-code-check]').forEach(function (box) {
            const col = box.dataset.codeCheck;
            const input = document.getElementById(col === 'sku' ? 'f-sku' : 'f-idea_serial_no');
            if (!input) return;
            const own = input.defaultValue.trim();
            let timer = null, seq = 0;

            // "Keep old": puts the saved code back, so the book keeps its barcode.
            function restoreButton() {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'is-keep';
                b.textContent = 'আগেরটা রাখুন (' + own + ')';
                b.addEventListener('click', function () {
                    input.value = own;
                    if (typeof updateLiveBarcodePreview === 'function') updateLiveBarcodePreview();
                    if (typeof updateLiveQrCodePreview === 'function') updateLiveQrCodePreview();
                    input.dispatchEvent(new CustomEvent('bf:code', { bubbles: true }));
                    check();
                });
                return b;
            }

            async function check() {
                const v = input.value.trim();
                const my = ++seq;
                if (!v) {
                    box.textContent = '';
                    if (ignore && own) {
                        // A saved book keeps its code when the box is left blank (see Book::saving), so say so.
                        box.className = 'bf-code-check is-ok';
                        box.append('খালি রাখলে আগের কোড ' + own + ' থাকবে, বারকোড ও QR বদলাবে না ');
                        box.append(restoreButton());
                    } else {
                        box.className = 'bf-code-check';
                    }
                    return;
                }
                box.className = 'bf-code-check is-wait';
                box.textContent = 'যাচাই হচ্ছে…';
                try {
                    const q = new URLSearchParams({ column: col, value: v });
                    if (ignore) q.set('ignore', ignore);
                    const res = await fetch(url + '?' + q.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const d = await res.json();
                    if (my !== seq) return;                                  // an older answer arrived late
                    box.textContent = '';
                    if (!d.taken) {
                        box.className = 'bf-code-check is-ok';
                        if (ignore && v === own) {
                            box.textContent = 'এই বইয়ের নিজস্ব কোড, বারকোড ও QR আগের মতোই থাকবে';
                        } else if (ignore && own) {
                            // Changing the code of a saved book changes its barcode: labels already printed stop matching.
                            box.append('কোডটি খালি আছে। সেভ করলে বারকোড নতুন হবে, ছাপা লেবেল আবার ছাপতে হবে ');
                            box.append(restoreButton());
                        } else {
                            box.textContent = 'কোডটি খালি আছে';
                        }
                        return;
                    }
                    box.className = 'bf-code-check is-bad';
                    const link = document.createElement('a');
                    link.href = d.book.url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    link.textContent = '#' + d.book.id + ' ' + d.book.title;
                    box.append('অন্য বইয়েও আছে: ', link);
                    if (d.suggest) {
                        const take = document.createElement('button');
                        take.type = 'button';
                        take.textContent = d.suggest + ' নিন';
                        take.addEventListener('click', function () {
                            input.value = d.suggest;
                            if (typeof updateLiveBarcodePreview === 'function') updateLiveBarcodePreview();
                            if (typeof updateLiveQrCodePreview === 'function') updateLiveQrCodePreview();
                            if (window.bfMarkDirty) window.bfMarkDirty();
                            check();
                        });
                        box.append(' ', take);
                    }
                } catch (_) {
                    if (my === seq) { box.className = 'bf-code-check'; box.textContent = ''; }
                }
            }

            input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(check, 350); });
            input.addEventListener('bf:code', check);
            if (input.value.trim()) check();
        });
    })();
</script>

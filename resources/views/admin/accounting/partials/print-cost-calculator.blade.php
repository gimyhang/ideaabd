{{-- Printing cost & production calculator. Shared by accounting hub, quotations, and invoice forms.
     Logic: public/js/print-cost.js. Hosts define window.addPresetItem(title, spec, itemType, unit, price, regularPrice, qty). --}}
<link rel="stylesheet" href="{{ asset('css/print-cost.css') }}?v={{ @filemtime(public_path('css/print-cost.css')) ?: 5 }}">
<script src="{{ asset('js/print-cost.js') }}?v={{ @filemtime(public_path('js/print-cost.js')) ?: 5 }}" defer></script>

<div class="modal fade" id="printCostCalculatorModal" tabindex="-1" aria-labelledby="pcTitle" aria-hidden="true"
     data-rates-url="{{ route('admin.accounting.print-rates.index') }}"
     data-rates-store="{{ route('admin.accounting.print-rates.store') }}"
     data-rates-adjust="{{ route('admin.accounting.print-rates.adjust') }}"
     data-rates-delete="{{ url('admin/accounting/print-rates') }}">
    <div class="modal-dialog modal-fullscreen-md-down modal-dialog-centered modal-dialog-scrollable pc-modal-dialog">
        <div class="modal-content pc shadow-sm">
            {{-- Modal Header --}}
            <div class="modal-header bg-white border-bottom py-2 px-4">
                <h5 class="modal-title fw-bold text-dark mb-0 fs-5" id="pcTitle">Calculator</h5>
                <div class="pc-head-actions d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-2 px-3 fw-semibold" id="pcRatesBtn" title="Rates">Rates</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-2 px-2.5" id="pcReset" title="Reset">Reset</button>
                    <button type="button" class="btn-close ms-1" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <div class="modal-body p-3 p-md-4">
                {{-- 1. Main Calculator View --}}
                <div class="pc-layout" id="pcCalcView">
                    <div class="pc-main d-flex flex-column gap-3">
                        {{-- 1.1 Job Specification Card --}}
                        <section class="pc-card pc-job shadow-xs">
                            <header class="pc-card-head mb-2.5 pb-2 border-bottom">
                                <h6 class="pc-h m-0 text-dark fw-bold">Specs</h6>
                            </header>

                            {{-- Product Type Buttons Tab Bar --}}
                            <div class="d-flex align-items-center gap-2.5 mb-3 flex-wrap">
                                <span class="pc-label text-dark fw-bold mb-0 text-nowrap d-flex align-items-center gap-1.5" style="font-size: 13.5px; letter-spacing: 0.04em;">
                                    Product
                                </span>
                                <div class="pc-types flex-grow-1" id="pcTypes" role="tablist"></div>
                            </div>

                            {{-- Clean, Equal-Height 2-Row Specifications Grid --}}
                            {{-- Clean, Balanced Specifications Grid (Row 1: Title & Volume; Row 2: Geometry & Formas; Row 3: Press & Plates) --}}
                            <div class="pc-grid">
                                {{-- 1. Job Title --}}
                                <div class="pc-f pc-f-title">
                                    <label for="pcTitleIn" class="pc-label">Title</label>
                                    <input id="pcTitleIn" class="form-control form-control-sm" maxlength="150">
                                </div>

                                {{-- 2. Quantity --}}
                                <div class="pc-f pc-f-qty">
                                    <label for="pcQty" class="pc-label">Quantity</label>
                                    <input id="pcQty" type="number" min="1" step="1" class="form-control form-control-sm text-end font-monospace fw-bold" inputmode="numeric" style="font-size: 14px;">
                                </div>

                                {{-- 3. Unit --}}
                                <div class="pc-f pc-f-unit">
                                    <label for="pcUnit" class="pc-label">Unit</label>
                                    <select id="pcUnit" class="form-select form-select-sm">
                                        @foreach (['Copy' => 'Copy', 'Pcs' => 'Pcs', 'Book' => 'Book', 'Set' => 'Set', 'Sheet' => 'Sheet', 'Ream' => 'Ream', 'Box' => 'Box', 'Lot' => 'Lot'] as $u => $label)
                                            <option value="{{ $u }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                {{-- 4. Book Trim Size --}}
                                <div class="pc-f pc-f-trim">
                                    <label for="pcSize" class="pc-label">Trim</label>
                                    <select id="pcSize" class="form-select form-select-sm"></select>
                                </div>

                                {{-- 5. Paper Sheet Size --}}
                                <div class="pc-f pc-f-sheet">
                                    <label for="pcSheet" class="pc-label">Sheet</label>
                                    <select id="pcSheet" class="form-select form-select-sm">
                                        @foreach (['23x36' => '23×36 (Demy)', '20x30' => '20×30 (Crown)', '25x37' => '25×37 (Royal)', '27x38' => '27×38 (Double Crown)', '31x43' => '31×43 (Jumbo)', '18x23' => '18×23 (Half Demy)', '15x20' => '15×20 (Half Crown)', '18.5x25' => '18.5×25 (Half Royal)'] as $v => $label)
                                            <option value="{{ $v }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                {{-- 6. Book Pages (Input comes BEFORE Formas) --}}
                                <div class="pc-f pc-f-pages" id="pcPagesWrap">
                                    <label for="pcPages" class="pc-label" id="pcPagesLbl">Pages</label>
                                    <input id="pcPages" type="number" min="0" step="1" class="form-control form-control-sm text-end font-monospace fw-bold" inputmode="numeric" style="font-size: 14px;">
                                </div>

                                {{-- 7. Formas (Calculated from Pages + Forma Size) --}}
                                <div class="pc-f pc-f-formas" id="pcFormasField">
                                    <label for="pcFormasIn" class="pc-label">Formas</label>
                                    <div class="input-group input-group-sm">
                                        <input id="pcFormasIn" type="number" min="0" step="any" class="form-control form-control-sm text-end font-monospace fw-bold" style="font-size: 14px;" aria-label="Formas">
                                        {{-- Pages per forma: 16 or 32 usually, any number for a custom size --}}
                                        <input id="pcFormaSize" type="number" min="2" max="128" step="1" list="pcFormaList" inputmode="numeric" class="form-control form-control-sm text-end font-monospace fw-semibold bg-light" style="max-width: 76px;" title="Pages per forma (16, 32 or any custom size)" aria-label="Pages per forma">
                                        <span class="input-group-text font-monospace">pages</span>
                                        <datalist id="pcFormaList"><option value="16"><option value="32"><option value="8"><option value="4"><option value="12"><option value="24"></datalist>
                                    </div>
                                </div>

                                {{-- 8. Colors --}}
                                <div class="pc-f pc-f-colors">
                                    <label for="pcColors" class="pc-label">Colors</label>
                                    <select id="pcColors" class="form-select form-select-sm">
                                        <option value="1">1 Color</option>
                                        <option value="2">2 Colors</option>
                                        <option value="4" selected>4 Colors</option>
                                        <option value="5">5 Colors</option>
                                    </select>
                                </div>

                                {{-- 9. Sides --}}
                                <div class="pc-f pc-f-sides">
                                    {{-- Label and options are switched by print-cost.js: "Cover" for books, "Sides" for flat work --}}
                                    <label for="pcSides" class="pc-label" id="pcSidesLbl">Sides</label>
                                    <select id="pcSides" class="form-select form-select-sm">
                                        <option value="1" selected>1 Side</option>
                                        <option value="2">2 Sides</option>
                                    </select>
                                </div>

                                {{-- 10. Cover make (books / magazines / notebooks): picks the cover lines below --}}
                                <div class="pc-f pc-f-cover" id="pcCoverWrap" hidden>
                                    <label for="pcCoverStyle" class="pc-label">Cover</label>
                                    <select id="pcCoverStyle" class="form-select form-select-sm">
                                        <option value="card">Paperback – Board / Card</option>
                                        <option value="paper">Paperback – Glossy paper</option>
                                        <option value="hard">Hardcover – Board + wrap</option>
                                    </select>
                                </div>

                                {{-- 11. Cover colours: cover plates (and per-plate press runs) follow --}}
                                <div class="pc-f pc-f-ccolors" id="pcCoverColorsWrap" hidden>
                                    <label for="pcCoverColors" class="pc-label">Cover colors</label>
                                    <select id="pcCoverColors" class="form-select form-select-sm">
                                        <option value="1">1 Color</option>
                                        <option value="2">2 Colors</option>
                                        <option value="4" selected>4 Colors (CMYK)</option>
                                        <option value="5">5 Colors</option>
                                    </select>
                                </div>

                                {{-- 12. Formas printed in 4 colours (the rest in the Colors above) --}}
                                <div class="pc-f pc-f-cformas" id="pcColorFormasWrap" hidden>
                                    <label for="pcColorFormas" class="pc-label" title="How many whole formas print in 4 colors; the rest print in the Colors above">4-color formas</label>
                                    <input id="pcColorFormas" type="number" min="0" step="1" value="0" class="form-control form-control-sm text-end font-monospace fw-bold" inputmode="numeric">
                                </div>
                            </div>

                            {{-- Live production figures: four stat tiles (no icons, no nested badges) --}}
                            <div class="pc-stats" id="pcKpiStrip" aria-live="polite">
                                <div class="pc-stat">
                                    <span class="pc-stat-label">Paper</span>
                                    <b class="pc-stat-val" id="pcKpiPaperReams">0.00 Reams</b>
                                    <span class="pc-stat-sub"><span id="pcKpiPaperSheets">0 Sheets</span> · <span id="pcKpiPaperWaste">5% Waste</span></span>
                                </div>
                                <div class="pc-stat">
                                    <span class="pc-stat-label" id="pcKpiFormasLbl">Formas</span>
                                    <b class="pc-stat-val" id="pcKpiFormas">0 Formas</b>
                                    <span class="pc-stat-sub"><span id="pcKpiUpsBadge">Demy</span> · <span id="pcKpiFormaSub">0 Pages</span></span>
                                </div>
                                <div class="pc-stat">
                                    <span class="pc-stat-label">Plates</span>
                                    <b class="pc-stat-val" id="pcKpiPlates">0 Plates</b>
                                    <span class="pc-stat-sub"><span id="pcKpiPlateMethodBadge">1 Color</span> · <span id="pcKpiPlateSub">Inner 0 + Cover 0</span></span>
                                </div>
                                <div class="pc-stat">
                                    <span class="pc-stat-label">Press</span>
                                    <b class="pc-stat-val" id="pcKpiImpressions">0 K</b>
                                    <span class="pc-stat-sub"><span id="pcKpiImpressionBadge">Min 1,000</span> · <span id="pcKpiImpressionSub">0 impressions</span></span>
                                </div>
                            </div>
                        </section>

                        {{-- 1.2 Dynamic Single Unified Items Table --}}
                        <div class="pc-card p-0 overflow-hidden shadow-xs border">
                            <div class="d-flex align-items-center justify-content-between p-2.5 px-3 bg-white border-bottom flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <h6 class="pc-h m-0 text-dark fw-bold">Items</h6>
                                    <span class="badge bg-light text-muted border font-monospace" id="pcRowCountBadge">0</span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="dropdown">
                                        <button class="btn btn-primary btn-sm rounded-2 px-3 fw-semibold dropdown-toggle" type="button" id="pcAddDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 12px; height: 32px;">
                                            Add
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="pcAddDropdown" style="font-size: 12px;">
                                            @foreach (['Design', 'Paper', 'CTP', 'Press', 'Lamination', 'Cutting', 'Binding', 'Packing', 'Transport', 'Other'] as $g)
                                                <li><a class="dropdown-item py-1.5 px-3 fw-medium" href="javascript:void(0)" data-add="{{ $g }}">+ {{ $g }}</a></li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="table-responsive m-0 pc-table-wrap">
                                <table class="table table-hover align-middle mb-0 pc-comp-table" id="pcMainTable">
                                    <colgroup>
                                        <col style="width: 36px;">
                                        <col style="width: 112px;">
                                        <col style="width: auto;">
                                        <col style="width: 128px;">
                                        <col style="width: 102px;">
                                        <col style="width: 102px;">
                                        <col style="width: 36px;">
                                    </colgroup>
                                    <thead class="text-muted bg-light">
                                        <tr>
                                            <th class="text-center" style="width: 36px;" title="Include in total">Use</th>
                                            <th style="width: 112px;">Type</th>
                                            <th>Item</th>
                                            <th style="width: 128px;" class="text-end">Qty</th>
                                            <th style="width: 102px;" class="text-end">Rate</th>
                                            <th style="width: 102px;" class="text-end">Total</th>
                                            <th class="text-center" style="width: 36px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="pcRowsBody">
                                        {{-- Dynamic rows rendered here by print-cost.js --}}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Dynamic Datalists Host --}}
                        <div id="pcLists" hidden></div>

                        {{-- 1.3 Live Specification & Quotation Text Preview (Collapsible) --}}
                        <section class="pc-card pc-spec-preview shadow-xs p-0 overflow-hidden" id="pcSpecPreviewCard">
                            <header class="pc-group-head d-flex align-items-center justify-content-between px-3 py-2 cursor-pointer user-select-none bg-light border-bottom">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="pc-group-chevron" aria-hidden="true"></span>
                                    <h6 class="pc-h m-0 text-dark fw-bold" style="font-size: 12px;">Preview</h6>
                                </div>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted small" id="pcRefreshSpec" title="Refresh">Refresh</button>
                            </header>
                            <div class="p-3 border-top table-responsive">
                                <textarea id="pcSpecTextarea" class="form-control font-monospace" rows="3" style="font-size: 12px; line-height: 1.5; resize: vertical;"></textarea>
                                <div class="d-flex align-items-center justify-content-between gap-2 mt-2 text-muted small" style="font-size: 11px;">
                                    <span>Plain inserts this text. Insert adds qty @ rate = amount to each line. Text you edit here is used by both.</span>
                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-2 px-2.5 py-1" id="pcCopySpecBtn">Copy</button>
                                </div>
                            </div>
                        </section>
                    </div>

                    {{-- 2. Side Panel: Cost Analysis, Margins & Tiers (Sticky on Desktop) --}}
                    <aside class="pc-side">
                        <section class="pc-card pc-summary shadow-xs mb-3">
                            <header class="pc-card-head d-flex align-items-center justify-content-between mb-2 pb-1.5 border-bottom">
                                <h6 class="pc-h m-0 text-dark fw-bold" style="font-size: 12px;">Summary</h6>
                            </header>

                            {{-- Component breakdown visual progress bars --}}
                            <div class="pc-bars mb-2" id="pcBars"></div>

                            {{-- Cost Summary List --}}
                            <dl class="pc-sum m-0">
                                <div class="d-flex align-items-center justify-content-between py-1 border-bottom border-light">
                                    <dt class="small text-muted fw-bold mb-0">Direct</dt>
                                    <dd id="pcDirect" class="mb-0 fw-bold font-monospace text-dark">৳0.00</dd>
                                </div>

                                <div class="pc-sum-input py-1 border-bottom border-light">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <dt class="small text-muted fw-bold mb-0"><label for="pcOverhead">Overhead</label></dt>
                                        <dd class="mb-0 d-flex align-items-center gap-1.5">
                                            <input id="pcOverhead" type="number" min="0" max="100" step="0.5" class="form-control form-control-sm text-end font-monospace rounded-2" style="width: 65px;">
                                            <b id="pcOverheadAmt" class="font-monospace text-muted" style="min-width: 65px; text-align: right;">৳0.00</b>
                                        </dd>
                                    </div>
                                </div>

                                <div class="d-flex align-items-center justify-content-between py-1 border-bottom border-light">
                                    <dt class="small text-muted fw-bold mb-0">Cost</dt>
                                    <dd id="pcCost" class="mb-0 fw-bold font-monospace text-dark">৳0.00</dd>
                                </div>

                                <div class="pc-sum-input py-1 border-bottom border-light">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <dt class="small text-muted fw-bold mb-0"><label for="pcProfit">Profit</label></dt>
                                        <dd class="mb-0 d-flex align-items-center gap-1.5">
                                            <input id="pcProfit" type="number" min="0" max="500" step="0.5" class="form-control form-control-sm text-end font-monospace fw-bold text-success rounded-2" style="width: 65px;">
                                            <b id="pcProfitAmt" class="font-monospace text-success" style="min-width: 65px; text-align: right;">৳0.00</b>
                                        </dd>
                                    </div>
                                    {{-- the paisa the per-unit price was rounded up by: why profit is a little over the % --}}
                                    <small id="pcRoundDiff" class="d-block text-end text-muted" style="font-size: 10.5px;" hidden></small>
                                </div>

                                <div class="pc-sum-input py-1 border-bottom border-light">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <dt class="small text-muted fw-bold mb-0"><label for="pcRound">Rounding</label></dt>
                                        <dd class="mb-0">
                                            <select id="pcRound" class="form-select form-select-sm py-0 px-2 font-monospace rounded-2" style="font-size: 11px; width: 90px; height: 28px;">
                                                <option value="0">Exact</option>
                                                <option value="0.5">0.5</option>
                                                <option value="1">1.0</option>
                                                <option value="5">5.0</option>
                                                <option value="10">10.0</option>
                                            </select>
                                        </dd>
                                    </div>
                                </div>

                                <div class="pc-sum-input py-1 border-bottom border-light">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <dt class="small text-muted fw-bold mb-0"><label for="pcPressBasis" title="How the press bills a run">Press bill</label></dt>
                                        <dd class="mb-0">
                                            <select id="pcPressBasis" class="form-select form-select-sm py-0 px-2 rounded-2" style="font-size: 11px; width: 130px; height: 28px;" title="Per plate = each plate (colour × side) per 1,000 sheets; per side = each forma side per 1,000 on a machine with that many colours; per forma = both sides together">
                                                <option value="plate" selected>Per plate (color × side)</option>
                                                <option value="side">Per side (machine)</option>
                                                <option value="forma">Per forma (2 sides)</option>
                                            </select>
                                        </dd>
                                    </div>
                                </div>

                                {{-- Grand Total & Unit Rate Hero Card --}}
                                <div class="pc-grand pt-1.5">
                                    <div class="p-2 rounded-2 bg-light border d-flex align-items-center justify-content-between mb-1.5">
                                        <span class="small fw-bold text-uppercase text-muted" style="font-size: 11px;">Total</span>
                                        <span id="pcTotal" class="fs-5 fw-bold font-monospace text-dark">৳0.00</span>
                                    </div>
                                </div>

                                <div class="pc-unitbox rounded-2 text-white text-center shadow-xs">
                                    <div class="small fw-semibold opacity-75 mb-0.5 text-uppercase" style="font-size: 10.5px; letter-spacing: 0.04em;">
                                        Rate <small id="pcRoundedNote" hidden title="Rounded up to the step">rounded up</small>
                                    </div>
                                    <div class="fs-3 fw-bold font-monospace" id="pcUnit2">৳0.00</div>
                                </div>
                            </dl>
                        </section>

                        {{-- Quantity Tiers Price Comparison --}}
                        <section class="pc-card pc-tiers shadow-xs" id="pcTiersWrap" hidden>
                            <header class="pc-card-head d-flex align-items-center justify-content-between mb-2 pb-1.5 border-bottom">
                                <h6 class="pc-h m-0 text-dark fw-bold" style="font-size: 12px;">Tiers</h6>
                                <span class="text-muted" style="font-size: 10px;">Select</span>
                            </header>
                            <div class="pc-tier-list d-flex flex-column gap-1.5" id="pcTiers"></div>
                        </section>
                    </aside>
                </div>

                {{-- 2. Raw Material Rates Sheet Panel --}}
                <div class="pc-rates" id="pcRatesPanel" hidden>
                    <div class="pc-rates-top d-flex align-items-center justify-content-between gap-3 mb-3 pb-2 border-bottom flex-wrap">
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-2 px-3" id="pcRatesBack">Back</button>
                            <h6 class="pc-h m-0 text-dark fw-bold fs-6">Rates</h6>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-grow-1 justify-content-end" style="max-width: 480px;">
                            <input id="pcRatesSearch" type="search" class="form-control form-control-sm rounded-2" placeholder="Search..." aria-label="Search rates">
                            <select class="form-select form-select-sm rounded-2 font-monospace" id="pcRatesGroups" aria-label="Group" style="max-width: 170px;"></select>
                        </div>
                    </div>

                    <div class="pc-rates-tools row g-3 mb-3">
                        <div class="col-md-7">
                            <form class="pc-card pc-rates-add h-100 shadow-xs" id="pcRatesAdd" autocomplete="off">
                                <header class="pc-card-head mb-2 pb-1 border-bottom">
                                    <h6 class="pc-h m-0 text-dark fw-bold small">New <span class="text-muted fw-normal">(paper rates are per ream)</span></h6>
                                </header>
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-3 col-6">
                                        <label for="prGroup" class="form-label small mb-1">Group</label>
                                        <select id="prGroup" class="form-select form-select-sm rounded-2"></select>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <label for="prItem" class="form-label small mb-1">Item</label>
                                        <input id="prItem" class="form-control form-control-sm rounded-2" list="prItems" maxlength="60">
                                        <datalist id="prItems"></datalist>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <label for="prKind" class="form-label small mb-1">Kind</label>
                                        <input id="prKind" class="form-control form-control-sm rounded-2" list="prKinds" maxlength="60">
                                        <datalist id="prKinds"></datalist>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <label for="prRate" class="form-label small mb-1">Rate</label>
                                        <div class="input-group input-group-sm">
                                            <input id="prRate" type="number" min="0" step="0.01" class="form-control form-control-sm text-end font-monospace rounded-start-2" required placeholder="0.00">
                                            <button type="submit" class="btn btn-primary btn-sm px-2.5 rounded-end-2" title="Save">Save</button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <div class="col-md-5">
                            <form class="pc-card pc-rates-adjust h-100 shadow-xs" id="pcRatesAdjust">
                                <header class="pc-card-head mb-2 pb-1 border-bottom">
                                    <h6 class="pc-h m-0 text-dark fw-bold small">Adjust</h6>
                                </header>
                                <div class="row g-2 align-items-end">
                                    <div class="col-4">
                                        <label for="paGroup" class="form-label small mb-1">Group</label>
                                        <select id="paGroup" class="form-select form-select-sm rounded-2"></select>
                                    </div>
                                    <div class="col-3">
                                        <label for="paMode" class="form-label small mb-1">Mode</label>
                                        <select id="paMode" class="form-select form-select-sm rounded-2"><option value="percent">%</option><option value="amount">৳</option></select>
                                    </div>
                                    <div class="col-5">
                                        <label for="paValue" class="form-label small mb-1">Value</label>
                                        <div class="input-group input-group-sm">
                                            <input id="paValue" type="number" step="0.01" class="form-control form-control-sm text-end font-monospace rounded-start-2" required placeholder="+5">
                                            <button type="submit" class="btn btn-outline-primary btn-sm px-2.5 rounded-end-2" title="Apply">Apply</button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <section class="pc-card pc-rates-table shadow-xs p-0 overflow-hidden">
                        <div class="table-responsive" style="max-height: 480px;">
                            <table class="table table-hover align-middle mb-0" style="font-size: 13px;">
                                <thead class="table-light sticky-top" style="border-bottom: 2px solid #e2e8f0;">
                                    <tr>
                                        <th style="width: 140px;">GROUP</th>
                                        <th>ITEM</th>
                                        <th>KIND</th>
                                        <th class="text-end" style="width: 160px;">RATE</th>
                                        <th style="width: 50px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="pcRatesBody"></tbody>
                            </table>
                        </div>
                        <div class="pc-empty p-4 text-center text-muted" id="pcRatesEmpty" hidden>Empty</div>
                    </section>
                </div>
            </div>

            {{-- Modal Footer --}}
            <div class="modal-footer pc-foot bg-white border-top py-2.5 px-4 d-flex align-items-center justify-content-between flex-wrap gap-2" id="pcFoot">
                <div class="pc-foot-sum d-flex align-items-center gap-3">
                    <span class="small text-muted font-monospace">Rate: <b id="pcFootUnit" class="text-primary fs-6">৳0.00</b></span>
                    <span class="small text-muted font-monospace">Total: <b id="pcFootTotal" class="text-dark fs-6">৳0.00</b></span>
                    <span class="pc-missing d-none" id="pcMissing"></span>
                </div>

                <div class="pc-foot-actions d-flex align-items-center gap-2">
                    {{-- Copy breakdown to clipboard --}}
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-2 px-3" id="pcCopy" title="Copy">Copy</button>

                    {{-- Insert as Itemized Breakdown --}}
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-2 px-3 fw-semibold" id="pcAddDetailed" disabled title="Breakdown">Breakdown</button>

                    {{-- Insert as Single Consolidated Line with Full Spec --}}
                    <button type="button" class="btn btn-primary btn-sm rounded-2 px-3.5 fw-bold shadow-xs" id="pcAdd" disabled title="Insert with rates: every line shows qty @ rate = amount">Insert</button>

                    {{-- Plain --}}
                    <button type="button" class="btn btn-light btn-sm rounded-2 px-2.5 text-muted border" id="pcPlain" disabled title="Insert plain: specification only, no rates">Plain</button>
                </div>
            </div>

            {{-- Floating Toast Notification --}}
            <div class="pc-toast shadow-lg" id="pcToast" role="status" hidden></div>
        </div>
    </div>
</div>

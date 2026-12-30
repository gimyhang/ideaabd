{{--
    Dynamic VAT / Tax block for the invoice summary table (create + edit).
    Modes: none | exclusive (added on top) | inclusive (already inside the price) | manual (fixed amount).
    Exposes window.invoiceTax(base) → { mode, vat, tax, total, added, net } used by calcTotals().
    The server recomputes the same figures in IdeaAccountingController::documentTotals().
--}}
@php
    $taxSettings = \App\Http\Controllers\Admin\IdeaAccountingController::getInvoiceSettings();
    $presetList = fn ($s) => collect(explode(',', (string) $s))->map(fn ($v) => trim($v))->filter(fn ($v) => is_numeric($v))->map(fn ($v) => (float) $v)->unique()->values();
    $vatPresets = $presetList($taxSettings['vat_presets'] ?? '0, 5, 7.5, 10, 15');
    $taxPresets = $presetList($taxSettings['tax_presets'] ?? '0, 2, 3, 5, 7, 10');
    $defaultVat = (float) ($taxSettings['default_vat_rate'] ?? 7.5);
    $defaultTax = (float) ($taxSettings['default_tax_rate'] ?? 0);

    $meta = isset($invoice) && $invoice ? ($invoice->tax_meta ?? null) : null;
    $savedTax = (float) old('tax', isset($invoice) && $invoice ? $invoice->tax : 0);
    $taxMode = old('tax_mode', $meta['mode'] ?? ($savedTax > 0 ? 'manual' : 'none'));
    $vatRate = old('vat_rate', $meta['vat_rate'] ?? 0);
    $taxRate = old('tax_rate', $meta['tax_rate'] ?? 0);
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $modes = [
        'none'      => ['নেই', 'fa-ban'],
        'exclusive' => ['যোগ হবে', 'fa-plus'],
        'inclusive' => ['অন্তর্ভুক্ত', 'fa-circle-check'],
        'manual'    => ['নির্দিষ্ট টাকা', 'fa-pen'],
    ];
@endphp

<tr id="taxConfigRow">
    <td colspan="2" class="py-1">
        <div class="inv-tax" id="invTax" data-default-vat="{{ $defaultVat }}" data-default-tax="{{ $defaultTax }}">
            <div class="inv-tax-head">
                <span class="fw-semibold text-muted">ভ্যাট / কর:</span>
                <div class="inv-tax-modes" role="radiogroup" aria-label="VAT / Tax পদ্ধতি">
                    @foreach ($modes as $key => [$label, $icon])
                        <label class="inv-tax-mode" title="{{ ['none' => 'কোনো ভ্যাট/ট্যাক্স নেই', 'exclusive' => 'মূল্যের উপর ভ্যাট/ট্যাক্স যোগ হবে', 'inclusive' => 'মূল্যের মধ্যেই ভ্যাট/ট্যাক্স ধরা আছে — মোট বদলাবে না', 'manual' => 'নির্দিষ্ট টাকার অংক লিখুন'][$key] }}">
                            <input type="radio" name="tax_mode" value="{{ $key }}" @checked($taxMode === $key)>
                            <span><i class="fa-solid {{ $icon }}"></i> {{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="inv-tax-rates" data-tax-show="exclusive inclusive">
                <div class="inv-tax-rate">
                    <label for="vatRateInput">ভ্যাট %</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="0.01" min="0" max="100" name="vat_rate" id="vatRateInput" class="form-control form-control-sm font-monospace text-end" value="{{ $fmt($vatRate) }}" inputmode="decimal">
                        <span class="input-group-text">%</span>
                    </div>
                    <div class="inv-tax-chips">
                        @foreach ($vatPresets as $p)<button type="button" class="inv-tax-chip" data-rate-for="vatRateInput" data-rate="{{ $p }}">{{ $fmt($p) }}%</button>@endforeach
                    </div>
                </div>
                <div class="inv-tax-rate">
                    <label for="taxRateInput">কর %</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="0.01" min="0" max="100" name="tax_rate" id="taxRateInput" class="form-control form-control-sm font-monospace text-end" value="{{ $fmt($taxRate) }}" inputmode="decimal">
                        <span class="input-group-text">%</span>
                    </div>
                    <div class="inv-tax-chips">
                        @foreach ($taxPresets as $p)<button type="button" class="inv-tax-chip" data-rate-for="taxRateInput" data-rate="{{ $p }}">{{ $fmt($p) }}%</button>@endforeach
                    </div>
                </div>
            </div>

            <div class="inv-tax-manual" data-tax-show="manual">
                <label for="taxInput" class="text-muted">মোট VAT / Tax (৳)</label>
                <div class="input-group input-group-sm" style="width: 120px;">
                    <span class="input-group-text p-1 text-muted" style="font-size: 12px;">৳</span>
                    <input type="number" step="0.01" name="tax" id="taxInput" class="form-control form-control-sm font-monospace text-end p-1" value="{{ number_format($savedTax, 2, '.', '') }}" min="0" style="height: 28px; font-size: 12px;">
                </div>
            </div>
            <div class="inv-tax-note" id="taxNote" data-tax-show="inclusive">মূল্যের মধ্যেই ভ্যাট/ট্যাক্স ধরা আছে — গ্র্যান্ড টোটাল বদলাবে না, শুধু ভেঙে দেখানো হবে।</div>

            <div class="inv-tax-notefield">
                <div class="inv-tax-notehead">
                    <label for="vatNoteInput">প্রিন্টে নোট <span class="text-muted fw-normal" id="vatNoteState">(স্বয়ংক্রিয়)</span></label>
                    <button type="button" class="inv-tax-reset" id="vatNoteReset" hidden title="নিজের লেখা মুছে স্বয়ংক্রিয় নোটে ফিরুন"><i class="fa-solid fa-rotate-left"></i> স্বয়ংক্রিয়</button>
                </div>
                <textarea name="vat_note" id="vatNoteInput" rows="2" maxlength="500" class="form-control form-control-sm">{{ old('vat_note', $meta['note'] ?? '') }}</textarea>
            </div>
        </div>
    </td>
</tr>
<tr id="taxNetLine" data-tax-show="inclusive">
    <td class="text-muted fw-semibold py-1">ভ্যাট/ট্যাক্স ছাড়া মূল্য:</td>
    <td class="text-end font-monospace py-1" id="taxNetAmt">৳0.00</td>
</tr>
<tr id="taxVatLine" data-tax-show="exclusive inclusive">
    <td class="text-muted fw-semibold py-1">ভ্যাট (<span id="taxVatPct">0</span>%)<span class="inv-tax-incl" data-tax-show="inclusive"> · অন্তর্ভুক্ত</span>:</td>
    <td class="text-end font-monospace py-1" id="taxVatAmt">+৳0.00</td>
</tr>
<tr id="taxTaxLine" data-tax-show="exclusive inclusive">
    <td class="text-muted fw-semibold py-1">কর (<span id="taxTaxPct">0</span>%)<span class="inv-tax-incl" data-tax-show="inclusive"> · অন্তর্ভুক্ত</span>:</td>
    <td class="text-end font-monospace py-1" id="taxTaxAmt">+৳0.00</td>
</tr>

@once
@push('styles')
<link rel="stylesheet" href="{{ asset('css/extracted/admin-accounting-invoices-_tax.css') }}">
@endpush
@endonce

<script src="{{ asset('js/extracted/admin-accounting-invoices-_tax.js') }}"></script>

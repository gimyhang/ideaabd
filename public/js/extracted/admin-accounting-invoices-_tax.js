(function () {
    'use strict';
    var root = document.getElementById('invTax');
    var form = root.closest('form') || document;
    var vatIn = document.getElementById('vatRateInput');
    var taxIn = document.getElementById('taxRateInput');
    var amtIn = document.getElementById('taxInput');
    var r2 = function (v) { return Math.round((v + Number.EPSILON) * 100) / 100; };
    var pct = function (el) { return Math.min(100, Math.max(0, parseFloat(el.value) || 0)); };
    var fmtPct = function (v) { return String(+v.toFixed(2)); };

    function mode() {
        var c = form.querySelector('input[name="tax_mode"]:checked');
        return c ? c.value : 'none';
    }

    // Same maths as the server: rates apply to (subtotal − discount).
    window.invoiceTax = function (base) {
        base = Math.max(0, base || 0);
        var m = mode(), v = pct(vatIn), t = pct(taxIn), vat = 0, tax = 0, total = 0, added = 0, net = base;
        if (m === 'exclusive') {
            vat = r2(base * v / 100); tax = r2(base * t / 100); total = r2(vat + tax); added = total;
        } else if (m === 'inclusive') {
            var n = (v + t) > 0 ? base * 100 / (100 + v + t) : base;
            vat = r2(n * v / 100); tax = r2(n * t / 100); total = r2(vat + tax); net = r2(base - total);
        } else if (m === 'manual') {
            total = Math.max(0, parseFloat(amtIn.value) || 0); added = total;
        }
        if (m !== 'manual') amtIn.value = total.toFixed(2);

        var sign = m === 'inclusive' ? '৳' : '+৳';
        document.getElementById('taxVatPct').textContent = fmtPct(v);
        document.getElementById('taxTaxPct').textContent = fmtPct(t);
        document.getElementById('taxVatAmt').textContent = sign + vat.toFixed(2);
        document.getElementById('taxTaxAmt').textContent = sign + tax.toFixed(2);
        document.getElementById('taxNetAmt').textContent = '৳' + net.toFixed(2);
        // Hide a zero-rate line so only the taxes in use are shown.
        document.getElementById('taxVatLine').hidden = !(m === 'exclusive' || m === 'inclusive') || v === 0;
        document.getElementById('taxTaxLine').hidden = !(m === 'exclusive' || m === 'inclusive') || t === 0;

        lastAuto = autoNote(m, v, t, total);
        if (noteCustom && noteIn.value.trim() === lastAuto) noteCustom = false;
        if (!noteCustom) noteIn.value = lastAuto;
        paintNote();
        return { mode: m, vat: vat, tax: tax, total: total, added: added, net: net };
    };

    // ── Printed note: follows the mode/rates until the user writes their own text ──
    var noteIn = document.getElementById('vatNoteInput');
    var noteReset = document.getElementById('vatNoteReset');
    var noteState = document.getElementById('vatNoteState');
    var lastAuto = '';
    // Only custom notes are saved, so a pre-filled value means the user wrote it.
    var noteCustom = noteIn.value.trim() !== '';

    // Same wording as IdeaInvoice::autoVatNote().
    function autoNote(m, v, t, total) {
        var rates = [v > 0 ? 'VAT ' + fmtPct(v) + '%' : '', t > 0 ? 'Tax ' + fmtPct(t) + '%' : ''].filter(Boolean).join(', ');
        if (m === 'inclusive' && rates) return '1. Prices are inclusive of ' + rates + '.';
        if (m === 'exclusive' && rates) return '1. ' + rates + ' added as shown.';
        if (m === 'manual' && total > 0) return '1. VAT / Tax added as shown.';
        return '1. VAT not included unless specified.';
    }
    function paintNote() {
        noteReset.hidden = !noteCustom;
        noteState.textContent = noteCustom ? '(নিজের লেখা)' : '(স্বয়ংক্রিয়)';
    }
    noteIn.addEventListener('input', function () {
        var v = noteIn.value.trim();
        noteCustom = v !== '' && v !== lastAuto;
        paintNote();
    });
    noteIn.addEventListener('blur', function () {
        if (noteIn.value.trim() === '') { noteCustom = false; noteIn.value = lastAuto; paintNote(); }
    });
    noteReset.addEventListener('click', function () {
        noteCustom = false;
        noteIn.value = lastAuto;
        paintNote();
        noteIn.focus();
    });

    function paint() {
        var m = mode();
        document.querySelectorAll('[data-tax-show]').forEach(function (el) {
            if (el.id === 'taxVatLine' || el.id === 'taxTaxLine') return; // handled in invoiceTax()
            el.hidden = el.dataset.taxShow.split(' ').indexOf(m) === -1;
        });
        amtIn.readOnly = m !== 'manual';
        [[vatIn, 'vatRateInput'], [taxIn, 'taxRateInput']].forEach(function (p) {
            root.querySelectorAll('[data-rate-for="' + p[1] + '"]').forEach(function (c) {
                c.classList.toggle('is-on', parseFloat(c.dataset.rate) === pct(p[0]));
            });
        });
    }

    function refresh() {
        paint();
        if (typeof window.calcTotals === 'function') window.calcTotals(); else window.invoiceTax(0);
    }

    root.addEventListener('change', function (e) {
        if (e.target.name !== 'tax_mode') return;
        var m = e.target.value;
        // First switch to a rate mode with nothing set: start from the default rates in settings.
        if ((m === 'exclusive' || m === 'inclusive') && pct(vatIn) === 0 && pct(taxIn) === 0) {
            vatIn.value = fmtPct(parseFloat(root.dataset.defaultVat) || 0);
            taxIn.value = fmtPct(parseFloat(root.dataset.defaultTax) || 0);
        }
        refresh();
    });
    root.addEventListener('click', function (e) {
        var chip = e.target.closest('.inv-tax-chip');
        if (!chip) return;
        var input = document.getElementById(chip.dataset.rateFor);
        input.value = pct(input) === parseFloat(chip.dataset.rate) ? 0 : fmtPct(parseFloat(chip.dataset.rate));
        refresh();
    });
    [vatIn, taxIn, amtIn].forEach(function (el) { el.addEventListener('input', refresh); });

    paint();
    document.addEventListener('DOMContentLoaded', refresh);
})();
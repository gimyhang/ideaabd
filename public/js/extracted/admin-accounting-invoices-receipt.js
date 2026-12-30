function setEditTaxRate(rate) {
    const rateInput = document.getElementById('editTaxRateInput');
    if (rateInput) {
        rateInput.value = rate > 0 ? rate : '';
        handleEditFieldChange('tax_rate');
    }
}

function setEditVatRate(rate) {
    const rateInput = document.getElementById('editVatRateInput');
    if (rateInput) {
        rateInput.value = rate > 0 ? rate : '';
        handleEditFieldChange('vat_rate');
    }
}

function handleEditFieldChange(source) {
    const grossInput = document.getElementById('editGrossAmountInput');
    const netInput = document.getElementById('editNetAmountInput');
    const taxRateInput = document.getElementById('editTaxRateInput');
    const taxAmtInput = document.getElementById('editTaxAmountInput');
    const vatRateInput = document.getElementById('editVatRateInput');
    const vatAmtInput = document.getElementById('editVatAmountInput');
    const otherInput = document.getElementById('editOtherDeductionInput');

    let gross = parseFloat(grossInput?.value) || 0;
    let taxRate = parseFloat(taxRateInput?.value) || 0;
    let taxAmt = parseFloat(taxAmtInput?.value) || 0;
    let vatRate = parseFloat(vatRateInput?.value) || 0;
    let vatAmt = parseFloat(vatAmtInput?.value) || 0;
    let otherAmt = parseFloat(otherInput?.value) || 0;
    let net = parseFloat(netInput?.value) || 0;

    if (source === 'tax_rate') {
        if (gross > 0 && taxRate > 0) {
            taxAmt = Number(((gross * taxRate) / 100).toFixed(2));
            if (taxAmtInput) taxAmtInput.value = taxAmt > 0 ? taxAmt : '';
        } else if (taxRate === 0) {
            taxAmt = 0;
            if (taxAmtInput) taxAmtInput.value = '';
        }
        net = Math.max(0, Number((gross - (taxAmt + vatAmt + otherAmt)).toFixed(2)));
        if (netInput) netInput.value = net > 0 ? net : '';
    } else if (source === 'tax_amount') {
        if (gross > 0 && taxAmt > 0) {
            taxRate = Number(((taxAmt / gross) * 100).toFixed(2));
            if (taxRateInput) taxRateInput.value = taxRate > 0 ? taxRate : '';
        } else if (taxAmt === 0) {
            if (taxRateInput) taxRateInput.value = '';
        }
        net = Math.max(0, Number((gross - (taxAmt + vatAmt + otherAmt)).toFixed(2)));
        if (netInput) netInput.value = net > 0 ? net : '';
    } else if (source === 'vat_rate') {
        if (gross > 0 && vatRate > 0) {
            vatAmt = Number(((gross * vatRate) / 100).toFixed(2));
            if (vatAmtInput) vatAmtInput.value = vatAmt > 0 ? vatAmt : '';
        } else if (vatRate === 0) {
            vatAmt = 0;
            if (vatAmtInput) vatAmtInput.value = '';
        }
        net = Math.max(0, Number((gross - (taxAmt + vatAmt + otherAmt)).toFixed(2)));
        if (netInput) netInput.value = net > 0 ? net : '';
    } else if (source === 'vat_amount') {
        if (gross > 0 && vatAmt > 0) {
            vatRate = Number(((vatAmt / gross) * 100).toFixed(2));
            if (vatRateInput) vatRateInput.value = vatRate > 0 ? vatRate : '';
        } else if (vatAmt === 0) {
            if (vatRateInput) vatRateInput.value = '';
        }
        net = Math.max(0, Number((gross - (taxAmt + vatAmt + otherAmt)).toFixed(2)));
        if (netInput) netInput.value = net > 0 ? net : '';
    } else if (source === 'gross') {
        if (taxRate > 0) {
            taxAmt = Number(((gross * taxRate) / 100).toFixed(2));
            if (taxAmtInput) taxAmtInput.value = taxAmt > 0 ? taxAmt : '';
        }
        if (vatRate > 0) {
            vatAmt = Number(((gross * vatRate) / 100).toFixed(2));
            if (vatAmtInput) vatAmtInput.value = vatAmt > 0 ? vatAmt : '';
        }
        net = Math.max(0, Number((gross - (taxAmt + vatAmt + otherAmt)).toFixed(2)));
        if (netInput) netInput.value = net > 0 ? net : '';
    } else if (source === 'other') {
        net = Math.max(0, Number((gross - (taxAmt + vatAmt + otherAmt)).toFixed(2)));
        if (netInput) netInput.value = net > 0 ? net : '';
    } else if (source === 'net') {
        gross = Number((net + (taxAmt + vatAmt + otherAmt)).toFixed(2));
        if (grossInput) grossInput.value = gross > 0 ? gross : '';
        if (gross > 0) {
            if (taxAmt > 0 && taxRateInput) taxRateInput.value = Number(((taxAmt / gross) * 100).toFixed(2));
            if (vatAmt > 0 && vatRateInput) vatRateInput.value = Number(((vatAmt / gross) * 100).toFixed(2));
        }
    }

    const totalDeductions = taxAmt + vatAmt + otherAmt;
    const dispNet = document.getElementById('editDisplayNet');
    const dispDed = document.getElementById('editDisplayDeductions');
    const dispGross = document.getElementById('editDisplayGross');

    if (dispNet) dispNet.textContent = '৳' + bnNum(net.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    if (dispDed) dispDed.textContent = '৳' + bnNum(totalDeductions.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    if (dispGross) dispGross.textContent = '৳' + bnNum(gross.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
}
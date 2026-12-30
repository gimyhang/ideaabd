function onEmployeeSelect(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) {
        document.getElementById('pieceRateWorkBox').style.display = 'none';
        document.getElementById('modal_basic_salary').value = '';
        calcNetSalary();
        return;
    }

    const type = opt.getAttribute('data-type') || 'monthly';
    const rateType = opt.getAttribute('data-rate-type') || 'monthly';
    const salary = parseFloat(opt.getAttribute('data-salary')) || 0;
    const unit = opt.getAttribute('data-unit') || '';

    const workBox = document.getElementById('pieceRateWorkBox');
    const basicInput = document.getElementById('modal_basic_salary');
    const ratePerUnitInput = document.getElementById('modal_rate_per_unit');
    const jobQtyInput = document.getElementById('modal_job_qty');
    const unitHidden = document.getElementById('modal_rate_unit_name');
    const qtyLabel = document.getElementById('modal_qty_label');
    const rateLabel = document.getElementById('modal_rate_label');
    const boxTitle = document.getElementById('pieceRateBoxTitle');
    const basicTitle = document.getElementById('lblBasicSalaryTitle');

    unitHidden.value = unit;

    if (type === 'contract_piece' || rateType === 'per_book' || rateType === 'per_forma' || rateType === 'per_thousand' || rateType === 'per_page') {
        workBox.style.display = 'block';
        ratePerUnitInput.value = salary.toFixed(2);
        jobQtyInput.value = '';
        basicInput.value = '0.00';
        boxTitle.textContent = `Completed Quantity × Rate (${salary} / ${unit})`;
        qtyLabel.textContent = `Total Quantity (${unit})`;
        rateLabel.textContent = `Unit Rate (৳ / ${unit})`;
        basicTitle.textContent = 'Total Work Wage (৳)';
    } else if (type === 'daily' || rateType === 'daily') {
        workBox.style.display = 'block';
        ratePerUnitInput.value = salary.toFixed(2);
        jobQtyInput.value = '';
        basicInput.value = '0.00';
        boxTitle.textContent = `Days Worked × Daily Rate (${salary} / Day)`;
        qtyLabel.textContent = 'Total Work Days';
        rateLabel.textContent = 'Daily Rate (৳ / Day)';
        basicTitle.textContent = 'Daily Wages (৳)';
    } else if (type === 'weekly' || rateType === 'weekly') {
        workBox.style.display = 'block';
        ratePerUnitInput.value = salary.toFixed(2);
        jobQtyInput.value = '1';
        basicInput.value = salary.toFixed(2);
        boxTitle.textContent = `Weekly Wage (${salary} / Week)`;
        qtyLabel.textContent = 'কত সপ্তাহ';
        rateLabel.textContent = 'Weekly Rate (৳)';
        basicTitle.textContent = 'Total Weekly Wage (৳)';
    } else {
        workBox.style.display = 'none';
        ratePerUnitInput.value = '';
        jobQtyInput.value = '';
        basicInput.value = salary.toFixed(2);
        basicTitle.textContent = 'Basic Monthly Salary (৳)';
    }

    calcNetSalary();
}

function calcPieceRateSubtotal() {
    const qty = parseFloat(document.getElementById('modal_job_qty').value) || 0;
    const rate = parseFloat(document.getElementById('modal_rate_per_unit').value) || 0;
    if (qty > 0 && rate > 0) {
        document.getElementById('modal_basic_salary').value = (qty * rate).toFixed(2);
    }
    calcNetSalary();
}

function calcNetSalary() {
    const basic = parseFloat(document.getElementById('modal_basic_salary').value) || 0;
    const bonus = parseFloat(document.getElementById('modal_bonus').value) || 0;
    const ded = parseFloat(document.getElementById('modal_deduction').value) || 0;

    const net = Math.max(0, basic + bonus - ded);
    document.getElementById('lblNetSalary').textContent = '৳' + bnNum(net.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
}
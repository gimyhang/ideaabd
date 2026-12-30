function calculateWorkTotal() {
    const qty = parseFloat(document.getElementById('workQuantityInput')?.value) || 0;
    const rate = parseFloat(document.getElementById('workUnitRateInput')?.value) || 0;
    const total = qty * rate;

    const displayEl = document.getElementById('displayEarnedAmount');
    const earnedInput = document.getElementById('workEarnedAmountInput');

    if (displayEl) {
        displayEl.textContent = '৳' + bnNum(total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    }
    if (earnedInput) {
        earnedInput.value = total.toFixed(2);
    }
}
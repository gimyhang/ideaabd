/* Approximate prices in the reader's own currency, beside the taka price. The order itself is always in taka. */
(function () {
    'use strict';
    const pick = document.getElementById('siteCurrency');
    if (!pick) return;
    const KEY = 'idea_currency', BN = '০১২৩৪৫৬৭৮৯';
    let saved = '';
    try { saved = localStorage.getItem(KEY) || ''; } catch (e) { /* private window */ }
    if ([...pick.options].some(o => o.value === saved)) pick.value = saved;

    function show() {
        document.querySelectorAll('.cur-near').forEach(n => n.remove());
        const opt = pick.selectedOptions[0], rate = parseFloat(opt && opt.dataset.rate);
        const root = document.querySelector('main') || document.body;
        if (!opt || !opt.value || !(rate > 0)) return;
        const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: n => /৳\s*[\d০-৯]/.test(n.data) && !n.parentElement.closest('script,style,textarea,select,option,button,s,del,.cur-near') ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT
        });
        const nodes = []; while (walk.nextNode()) nodes.push(walk.currentNode);
        nodes.slice(0, 400).forEach(n => {
            const m = n.data.match(/৳\s*([\d০-৯,]+(?:\.[\d০-৯]+)?)/);
            const taka = parseFloat(m[1].replace(/,/g, '').replace(/[০-৯]/g, d => BN.indexOf(d)));
            if (!(taka > 0)) return;
            const el = document.createElement('small');
            el.className = 'cur-near';
            el.textContent = ' ≈ ' + opt.dataset.symbol + (taka / rate).toFixed(2);
            n.parentElement.insertBefore(el, n.nextSibling);
        });
    }
    pick.addEventListener('change', () => { try { localStorage.setItem(KEY, pick.value); } catch (e) { /* private window */ } show(); });
    show();
})();

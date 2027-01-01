/* Books of a fair stall (admin/pos/stall): find in the list, count what is typed, send only the rows that hold a number. */
(function () {
    'use strict';
    const form = document.getElementById('stallBooks');
    if (!form) return;
    const rows = [...form.querySelectorAll('tbody tr')];
    const find = document.getElementById('fsFind');
    const here = document.getElementById('fsHere');
    const sum = document.getElementById('fsSum');
    const bn = n => new Intl.NumberFormat('bn-BD').format(n);
    // written one way, as PosTerminal::fold does on the server
    const fold = s => String(s || '').normalize('NFC')
        .replace(/\u09AF\u09BC/g, '\u09DF').replace(/\u09A1\u09BC/g, '\u09DC').replace(/\u09A2\u09BC/g, '\u09DD')
        .replace(/[\u200B-\u200D\uFEFF]/g, '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).toLowerCase().replace(/\s+/g, ' ').trim();

    function filter() {
        const words = fold(find.value).split(' ').filter(Boolean);
        rows.forEach(r => { r.hidden = (here.checked && r.dataset.here === '0') || !words.every(w => r.dataset.q.includes(w)); });
    }
    function count() {
        const typed = [...form.querySelectorAll('[name^="qty"]')].map(i => Number(i.value) || 0).filter(n => n > 0);
        sum.textContent = typed.length ? bn(typed.length) + 'টি বই · ' + bn(typed.reduce((a, b) => a + b, 0)) + ' কপি' : 'কপি লিখুন';
    }
    find.addEventListener('input', filter);
    find.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); rows.find(r => !r.hidden)?.querySelector('input').focus(); } });
    here.addEventListener('change', filter);
    form.addEventListener('input', count);
    form.addEventListener('submit', e => {
        const boxes = [...form.querySelectorAll('[name^="qty"]')];
        if (!boxes.some(i => Number(i.value) > 0)) { e.preventDefault(); sum.textContent = 'অন্তত একটি বইয়ের কপি লিখুন'; return; }
        boxes.forEach(i => { i.disabled = !(Number(i.value) > 0); });   // the server takes a limited number of fields
    });
    window.addEventListener('pageshow', () => form.querySelectorAll('[name^="qty"]').forEach(i => { i.disabled = false; }));
    count();
})();

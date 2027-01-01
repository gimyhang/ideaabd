/* Books of a fair stall (admin/pos/stall): find in the list, count what is typed, send only the rows that hold a number. */
(function () {
    'use strict';
    const form = document.getElementById('stallBooks');
    if (!form) return;
    const here = document.getElementById('fsHere');
    const pub = document.getElementById('fsPub');
    const sum = document.getElementById('fsSum');
    const bn = n => new Intl.NumberFormat('bn-BD').format(n);
    // written one way, as PosTerminal::fold does on the server
    const fold = s => String(s || '').normalize('NFC')
        .replace(/\u09AF\u09BC/g, '\u09DF').replace(/\u09A1\u09BC/g, '\u09DC').replace(/\u09A2\u09BC/g, '\u09DD')
        .replace(/[\u200B-\u200D\uFEFF]/g, '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).toLowerCase().replace(/\s+/g, ' ').trim();

    // two lists, each with its own search box: Idea's books, and the other publishers' with their filters
    document.querySelectorAll('[data-fs-list]').forEach(list => {
        const rows = [...list.querySelectorAll('tr[data-q]')];
        const find = list.querySelector('[data-fs-find]');
        const filter = () => {
            const words = fold(find.value).split(' ').filter(Boolean);
            rows.forEach(r => { r.hidden = (list === form && ((here.checked && r.dataset.here === '0') || (pub && pub.value && r.dataset.pub !== pub.value))) || !words.every(w => r.dataset.q.includes(w)); });
        };
        find.addEventListener('input', filter);
        find.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); rows.find(r => !r.hidden)?.querySelector('input')?.focus(); } });
        if (list === form) { here.addEventListener('change', filter); pub?.addEventListener('change', filter); }
    });
    if (!sum) return;   // no book of another publisher
    function count() {
        const typed = [...form.querySelectorAll('[name^="qty"]')].map(i => Number(i.value) || 0).filter(n => n > 0);
        sum.textContent = typed.length ? bn(typed.length) + 'টি বই · ' + bn(typed.reduce((a, b) => a + b, 0)) + ' কপি' : 'কপি লিখুন';
    }
    form.addEventListener('input', count);
    form.addEventListener('submit', e => {
        const boxes = [...form.querySelectorAll('[name^="qty"]')];
        if (!boxes.some(i => Number(i.value) > 0)) { e.preventDefault(); sum.textContent = 'অন্তত একটি বইয়ের কপি লিখুন'; return; }
        boxes.forEach(i => { i.disabled = !(Number(i.value) > 0); });   // the server takes a limited number of fields
    });
    window.addEventListener('pageshow', () => form.querySelectorAll('[name^="qty"]').forEach(i => { i.disabled = false; }));
    count();
})();

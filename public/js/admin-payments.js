/** Admin → payment gateways: asks before money is written down, warns about unsaved settings. */
(function () {
    'use strict';
    document.querySelectorAll('.pg-do').forEach(function (form) {
        form.addEventListener('submit', async function (e) {
            const btn = e.submitter;
            if (!btn || form.dataset.sure) return;
            e.preventDefault();
            const text = '#' + form.dataset.no + ' (' + form.dataset.sum + '): ' + btn.dataset.ask + '।';
            const ok = typeof window.SwalConfirm === 'function'
                ? (await window.SwalConfirm({ title: btn.textContent + '?', text: text, icon: 'question', confirmButtonText: 'হ্যাঁ', cancelButtonText: 'না' })).isConfirmed
                : window.confirm(text);
            if (!ok) return;
            form.dataset.sure = '1';
            form.requestSubmit(btn);
        });
    });
    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!navigator.clipboard) return;
            navigator.clipboard.writeText(b.dataset.copy).then(function () { b.textContent = 'কপি হয়েছে'; setTimeout(function () { b.textContent = 'কপি'; }, 1500); });
        });
    });

    const form = document.getElementById('payForm');
    if (!form) return;
    let dirty = false;
    const mark = function () { dirty = true; document.getElementById('pgDirty').hidden = false; };
    form.addEventListener('input', mark);
    form.addEventListener('change', function (e) {
        mark();
        if (e.target.name === 'g[bkash][mode]') document.getElementById('bkashKeys').hidden = e.target.value !== 'automated';
    });
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) { if (dirty) e.preventDefault(); });
})();

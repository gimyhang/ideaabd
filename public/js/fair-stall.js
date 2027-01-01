/* Books of a fair stall (admin/pos/stall): find in a list, write the copies at the fair, see the online stock follow, send only what changed. */
(function () {
    'use strict';
    const form = document.getElementById('stallBooks');
    if (!form) return;
    const sum = document.getElementById('fsSum');
    const idle = sum.textContent;
    const bn = n => new Intl.NumberFormat('bn-BD').format(n);
    const latin = s => String(s || '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).trim();
    // written one way, as PosTerminal::fold does on the server
    const fold = s => latin(String(s || '').normalize('NFC')
        .replace(/\u09AF\u09BC/g, '\u09DF').replace(/\u09A1\u09BC/g, '\u09DC').replace(/\u09A2\u09BC/g, '\u09DD')
        .replace(/[\u200B-\u200D\uFEFF]/g, '')).toLowerCase().replace(/\s+/g, ' ');

    const lists = [...form.querySelectorAll('[data-fs-list]')].map(box => ({
        box,
        rows: [...box.querySelectorAll('tr[data-q]')].map(tr => ({
            tr, set: tr.querySelector('[name^="set"]'), was: tr.querySelector('[name^="was"]'), online: tr.querySelector('[data-fs-online]'), all: Number(tr.dataset.all),
        })),
    }));
    const rows = lists.flatMap(l => l.rows);

    /** The number written in a row; an empty box changes nothing; NaN when it is not a whole number. */
    const written = r => { const v = latin(r.set.value); return v === '' ? Number(r.was.value) : (/^\d+$/.test(v) ? Number(v) : NaN); };
    const changed = r => written(r) !== Number(r.was.value);

    function paint(r) {
        const n = written(r);
        r.tr.classList.toggle('is-bad', !(n <= r.all));
        r.tr.classList.toggle('is-changed', changed(r));
        r.online.textContent = n <= r.all ? bn(r.all - n) : 'মোট ' + bn(r.all);
    }
    function total() {
        lists.forEach(l => {
            const fair = l.rows.reduce((s, r) => s + (written(r) || 0), 0);
            l.box.querySelector('[data-fs-sum="fair"]').textContent = bn(fair);
            l.box.querySelector('[data-fs-sum="online"]').textContent = bn(l.rows.reduce((s, r) => s + Math.max(0, r.all - (written(r) || 0)), 0));
        });
        const bad = rows.filter(r => r.tr.classList.contains('is-bad')).length;
        const n = rows.filter(changed).length;
        sum.classList.toggle('is-bad', bad > 0);
        sum.textContent = bad ? bn(bad) + 'টি বইয়ে মোট স্টকের চেয়ে বেশি লেখা' : (n ? bn(n) + 'টি বই বদলেছে, সংরক্ষণ করুন' : idle);
    }

    lists.forEach(({ box, rows: own }) => {
        const find = box.querySelector('[data-fs-find]'), here = box.querySelector('[data-fs-here]'), pub = box.querySelector('[data-fs-pub]');
        const filter = () => {
            const words = fold(find.value).split(' ').filter(Boolean);
            own.forEach(r => { r.tr.hidden = (here.checked && !(written(r) > 0)) || Boolean(pub && pub.value && r.tr.dataset.pub !== pub.value) || !words.every(w => r.tr.dataset.q.includes(w)); });
        };
        find.addEventListener('input', filter);
        here.addEventListener('change', filter);
        pub?.addEventListener('change', filter);
        find.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); own.find(r => !r.tr.hidden)?.set.focus(); } });
        own.forEach(r => {
            r.set.addEventListener('focus', () => r.set.select());
            r.set.addEventListener('input', () => { paint(r); total(); });
            // Enter goes down the column instead of saving half a list
            r.set.addEventListener('keydown', e => {
                if (e.key !== 'Enter' && e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
                e.preventDefault();
                const seen = own.filter(x => !x.tr.hidden);
                seen[seen.indexOf(r) + (e.key === 'ArrowUp' ? -1 : 1)]?.set.focus();
            });
        });
    });

    let sending = false;
    form.addEventListener('submit', e => {
        const bad = rows.find(r => r.tr.classList.contains('is-bad'));
        if (bad) { e.preventDefault(); bad.tr.hidden = false; bad.set.focus(); return; }
        if (!rows.some(changed)) { e.preventDefault(); return; }
        rows.forEach(r => { r.set.disabled = r.was.disabled = !changed(r); });   // the server takes a limited number of fields
        sending = true;
    });
    window.addEventListener('pageshow', () => { sending = false; rows.forEach(r => { r.set.disabled = r.was.disabled = false; paint(r); }); total(); });
    window.addEventListener('beforeunload', e => { if (!sending && rows.some(changed)) e.preventDefault(); });
    rows.forEach(paint);
    total();
})();

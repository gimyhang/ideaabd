/* Deletes several accounts at once (registrations page and users page). The server decides again who may be deleted. */
(function () {
    'use strict';
    const bn = n => Number(n || 0).toLocaleString('bn-BD');
    const escapeHtml = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function toast(message, ok) {
        if (typeof window.SwalToast === 'function') window.SwalToast(ok ? 'success' : 'error', escapeHtml(message));
        else (window.adminNotice || alert)(message);
    }

    /** @param {{id: number, name: string, status: string}[]} people */
    window.deleteAccounts = async function (people, button) {
        if (!people.length) return;
        const names = people.slice(0, 5).map(p => p.name).join(', ') + (people.length > 5 ? ` ও আরও ${bn(people.length - 5)} জন` : '');
        const approved = people.filter(p => p.status === 'approved').length;
        const text = `${names} — মোট ${bn(people.length)}টি অ্যাকাউন্ট মুছে যাবে।`
            + (approved ? ` এর মধ্যে ${bn(approved)}টি অনুমোদিত, তাঁরা আর লগইন করতে পারবেন না।` : '')
            + ' এটি ফেরানো যাবে না। আগের বিল, অর্ডার, বই ও লেখা থেকে যাবে।';
        const yes = `হ্যাঁ, ${bn(people.length)}টি মুছুন`;
        const ok = typeof window.SwalConfirm === 'function'
            ? (await window.SwalConfirm({ title: 'অ্যাকাউন্ট মুছবেন?', html: escapeHtml(text), icon: 'warning', confirmButtonText: yes, cancelButtonText: 'ফিরে যান', confirmButtonColor: '#ef4444' })).isConfirmed
            : confirm(text);
        if (!ok) return;

        button.disabled = true;
        try {
            const res = await fetch(button.dataset.url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ ids: people.map(p => p.id) })
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) throw new Error(data.message || 'মোছা যায়নি। আবার চেষ্টা করুন।');
            toast(data.message, true);
            setTimeout(() => location.reload(), data.kept ? 4000 : 1200);
        } catch (err) {
            button.disabled = false;
            toast(err.message, false);
        }
    };

    // users page: tick boxes, "select all" and the bar with the button
    const bar = document.getElementById('usersBulk');
    if (!bar) return;
    const all = document.getElementById('usersPickAll');
    const button = document.getElementById('usersBulkDelete');
    // rows hidden by the quick search are not selected by "select all"
    const boxes = () => [...document.querySelectorAll('.user-check')].filter(b => getComputedStyle(b.closest('tr')).display !== 'none');
    const picked = () => boxes().filter(b => b.checked);
    function paint() {
        const count = picked().length, total = boxes().length;
        all.checked = count > 0 && count === total;
        all.indeterminate = count > 0 && count < total;
        button.classList.toggle('d-none', !count);
        button.textContent = `বাছাই করা ${bn(count)}টি মুছে ফেলুন`;
    }
    all.addEventListener('change', () => { boxes().forEach(b => { b.checked = all.checked; }); paint(); });
    document.addEventListener('change', e => { if (e.target.classList.contains('user-check')) paint(); });
    button.addEventListener('click', () => window.deleteAccounts(picked().map(b => ({ id: Number(b.value), name: b.dataset.name, status: b.dataset.status })), button));
    paint();
})();

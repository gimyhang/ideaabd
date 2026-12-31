// The pre-order register: the small windows for money, delivery and the promised day.
(() => {
    const page = document.getElementById('po');
    if (!page) return;
    const open = (id, button) => {
        const box = document.getElementById(id);
        box.querySelector('[data-who]').textContent = button.dataset.who;
        box.showModal();
        return box;
    };
    page.addEventListener('click', (e) => {
        const button = e.target.closest('button');
        if (e.target.matches('dialog') || button?.hasAttribute('data-close')) { e.target.closest('dialog').close(); return; }
        if (!button) return;
        if (button.dataset.pay) {
            const form = open('poPay', button).querySelector('form');
            form.elements.target_type.value = button.dataset.pay;
            form.elements.target_id.value = button.dataset.id;
            form.elements.amount.value = form.elements.amount.max = button.dataset.due;
            form.elements.transaction_ref.value = '';
            form.querySelector('.po-error').hidden = true;
            form.elements.amount.select();
        } else if (button.dataset.deliver) {
            const box = open('poDeliver', button);
            const left = box.querySelector('[data-left]');
            box.querySelector('form').action = button.dataset.deliver;
            left.textContent = button.dataset.left ? `এখনও ${button.dataset.left} বাকি। টাকা পেয়ে থাকলে আগে “টাকা নিন” চাপুন।` : '';
            left.hidden = !button.dataset.left;
        } else if (button.dataset.day) {
            const box = open('poDay', button);
            box.querySelectorAll('[name="keys[]"]').forEach((f) => { f.value = button.dataset.day; });
            box.querySelector('[name=expected_on]').value = button.dataset.now || '';
        }
    });

    page.querySelector('[data-pay-form]')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = e.target, go = form.querySelector('.btn-success'), error = form.querySelector('.po-error');
        const stop = (text) => { error.textContent = text; error.hidden = false; go.disabled = false; };
        go.disabled = true;             // one press is one payment
        error.hidden = true;
        try {
            const answer = await fetch(page.dataset.payUrl, { method: 'POST', body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
            const data = await answer.json().catch(() => ({}));
            if (answer.ok && data.success) { location.reload(); return; }
            stop(data.message || 'জমা হয়নি। পাতাটি আবার খুলে দেখুন।');
        } catch {
            stop('ইন্টারনেট সংযোগ পাওয়া যায়নি। টাকা জমা হয়েছে কি না দেখতে পাতাটি আবার খুলুন।');
        }
    });

    page.querySelectorAll('[data-pick]').forEach((form) => {
        const all = form.querySelector('[data-pick-all]'), picks = [...form.querySelectorAll('[name="keys[]"]')];
        all.addEventListener('change', () => picks.forEach((p) => { p.checked = all.checked; }));
        form.addEventListener('submit', (e) => {
            if (picks.some((p) => p.checked)) return;
            e.preventDefault();
            picks[0].focus();
        });
    });
})();

/**
 * Online orders list (resources/views/admin/ecommerce-orders.blade.php).
 * Every row carries its order as data-order JSON. Status, payment and edit are saved with fetch and the
 * server answers with the refreshed row (admin/orders/partials/order-row.blade.php), which replaces the old one.
 */
(function () {
    'use strict';

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    const toBn = n => String(n).replace(/[0-9]/g, d => bnDigits[+d]);
    const taka = n => '৳' + toBn((Math.round((Number(n) || 0) * 100) / 100).toLocaleString('en-US'));
    const MFS = ['bkash', 'nagad', 'rocket', 'cellfin', 'upay', 'bank'];   // these come with a TrxID or a reference

    function notice(message, type) {
        if (typeof window.SwalToast === 'function') { window.SwalToast(type || 'success', message); return; }
        if (window.adminNotice) { window.adminNotice(message); return; }
        window.alert(message);
    }

    const rowData = row => { try { return JSON.parse(row.dataset.order || '{}'); } catch (e) { return {}; } };
    const notifyCustomer = () => document.getElementById('notifyCustomerToggle')?.checked !== false;

    async function send(url, method, body) {
        const res = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
            credentials: 'same-origin',
        }).catch(() => { throw new Error('ইন্টারনেট সংযোগ নেই। কিছু বদলানো হয়নি।'); });
        const data = await res.json().catch(() => ({}));
        if (res.status === 419 || res.status === 401) throw new Error('লগইনের সময় শেষ। পাতাটি আবার খুলুন।');
        if (!res.ok || data.success === false) {
            const first = data.errors ? Object.values(data.errors).flat()[0] : null;
            const err = new Error(first || data.message || 'সংরক্ষণ করা যায়নি।');
            err.data = data;   // e.g. 409: the order changed meanwhile, data.row holds its real state
            throw err;
        }
        return data;
    }

    /** Puts the server's fresh row in place of the old one (and flashes it). */
    function swapRow(id, html) {
        const old = document.getElementById('order-' + id);
        if (!old || !html) return;
        const tpl = document.createElement('template');
        tpl.innerHTML = html.trim();
        const fresh = tpl.content.firstElementChild;
        if (!fresh) return;
        old.replaceWith(fresh);
        fresh.classList.add('is-updated');
        setTimeout(() => fresh.classList.remove('is-updated'), 1600);
    }

    function fill(root, field, text) {
        root.querySelectorAll('[data-f="' + field + '"]').forEach(el => { el.textContent = text; });
    }

    function showError(form, message) {
        const box = form.querySelector('[data-f="error"]');
        if (!box) { notice(message, 'error'); return; }
        box.textContent = message || '';
        box.hidden = !message;
    }

    function busy(form, on) {
        const btn = form.querySelector('[type="submit"]');
        if (!btn) return;
        if (on) { btn.dataset.label = btn.textContent; btn.textContent = 'সংরক্ষণ হচ্ছে…'; }
        else if (btn.dataset.label) { btn.textContent = btn.dataset.label; }
        btn.disabled = on;
    }

    /* ---------------------------------------------------------------- status */

    let courierFor = null;   // the order waiting for courier details before it becomes "shipped"

    async function changeStatus(order, status, extra) {
        try {
            const data = await send(order.urls.status, 'PATCH', Object.assign({ status, from: order.status, notify_customer: notifyCustomer() ? 1 : 0 },
                status === 'delivered' && document.getElementById('codReceivedToggle')?.checked === false ? { money_received: 0 } : {}, extra || {}));
            swapRow(order.id, data.row);
            notice(data.message);
        } catch (e) {
            notice(e.message, 'error');
            if (e.data && e.data.row) { swapRow(order.id, e.data.row); return; }   // changed meanwhile: show its real state
            document.querySelectorAll('#order-' + order.id + ' .op-next').forEach(b => { b.disabled = false; });
            const select = document.querySelector('#order-' + order.id + ' [data-action="status"]');
            if (select) select.value = order.status;
        }
    }

    function askCourier(order, select) {
        courierFor = { order, select };
        const modal = document.getElementById('courierModal');
        fill(modal, 'no', '#' + order.no);
        modal.querySelector('[name="courier_name"]').value = order.courier || '';
        modal.querySelector('[name="tracking_code"]').value = order.tracking || '';
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    let cancelFor = null;

    function askCancel(order, select) {
        cancelFor = { order, select };
        const modal = document.getElementById('cancelModal');
        fill(modal, 'no', '#' + order.no);
        modal.querySelector('input').value = '';
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    /* ---------------------------------------------------------------- payment */

    let payFor = null;

    function openPayment(order) {
        payFor = order;
        const modal = document.getElementById('paymentModal');
        const form = modal.querySelector('form');
        fill(modal, 'no', '#' + order.no);
        fill(modal, 'total', taka(order.total));
        fill(modal, 'paid', taka(order.paid));
        fill(modal, 'due', taka(order.due));

        const method = form.elements.method;
        if (![...method.options].some(o => o.value === order.method)) {
            method.add(new Option(order.method.toUpperCase(), order.method));
        }
        method.value = order.method;
        form.elements.transaction_id.value = order.trx || '';
        form.elements.payment_phone.value = order.payPhone || '';
        // a buyer who sent a TrxID usually sent the whole bill: suggest it, the admin confirms
        form.elements.amount.value = order.trx && order.paid <= 0 ? order.due : 0;
        form.querySelector('[data-mode]').hidden = !(order.paid > 0);
        form.querySelector('[name="mode"][value="add"]').checked = true;
        const list = form.querySelector('[data-f="lines"]');
        list.textContent = '';
        (order.payments || []).forEach(p => {
            const li = document.createElement('li');
            const word = document.createElement('span');
            const sum = document.createElement('b');
            word.textContent = p.day + ' · ' + p.word;
            sum.textContent = (p.amount < 0 ? '−' : '') + taka(Math.abs(p.amount));
            sum.classList.toggle('is-out', p.amount < 0);
            li.append(word, sum);
            list.appendChild(li);
        });
        list.hidden = !list.children.length;
        showError(form, '');
        updatePaymentForm();
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    function updatePaymentForm() {
        const form = document.getElementById('paymentForm');
        if (!form || !payFor) return;
        const isMfs = MFS.includes(form.elements.method.value);
        form.querySelector('[data-mfs]').hidden = !isMfs;

        const mode = form.elements.mode.value || 'add';
        const total = Number(payFor.total) || 0;
        const typed = Math.max(0, Number(form.elements.amount.value) || 0);
        const amount = Math.round((typed + (mode === 'add' ? Number(payFor.paid) || 0 : 0)) * 100) / 100;
        fill(form, 'trxWord', form.elements.method.value === 'bank' ? 'জমার রেফারেন্স' : 'TrxID');
        fill(form, 'amountLabel', mode === 'total' ? 'মোট পাওয়া টাকা' : 'এখন পাওয়া টাকা');
        form.querySelector('.op-amount').hidden = form.querySelector('[data-f="amountLabel"]').hidden = mode === 'refund';
        let text;
        if (mode === 'refund') text = 'গ্রাহককে ' + taka(payFor.paid) + ' ফেরত দেওয়া হয়েছে বলে লেখা হবে। অর্ডারটি আর বিক্রি বা বাকি হিসেবে গোনা হবে না।';
        else if (total > 0 && amount >= total) text = 'পরিশোধিত হিসেবে সংরক্ষণ হবে।';
        else if (amount > 0) text = 'আংশিক · বাকি থাকবে ' + taka(total - amount);
        else text = isMfs && form.elements.transaction_id.value.trim() ? 'টাকা এখনো মেলানো হয়নি: "যাচাই বাকি" থাকবে।' : 'বাকি হিসেবে থাকবে।';
        if (mode !== 'refund' && total > 0 && amount > total) text = 'মোটের চেয়ে ' + taka(amount - total) + ' বেশি লেখা হয়েছে, এভাবে সংরক্ষণ হবে না।';
        form.querySelector('[data-f="result"]').textContent = text;
    }

    /* ---------------------------------------------------------------- edit */

    let editFor = null;

    function openEdit(order) {
        editFor = order;
        const modal = document.getElementById('editModal');
        const f = modal.querySelector('form').elements;
        fill(modal, 'no', '#' + order.no);
        f.customer_name.value = order.name || '';
        f.customer_phone.value = order.phone || '';
        f.customer_email.value = order.email || '';
        f.customer_address.value = order.address || '';
        f.house_road.value = order.houseRoad || '';
        f.thana.value = order.thana || '';
        f.post_code.value = order.postCode || '';
        f.district.value = ['dhaka', 'dhaka_sub', 'outside'].includes(order.district) ? order.district : 'outside';
        f.courier_name.value = order.courier || '';
        f.tracking_code.value = order.tracking || '';
        f.admin_notes.value = order.notes || '';
        showError(modal.querySelector('form'), '');
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    /* ---------------------------------------------------------------- delete */

    async function remove(order) {
        const question = '#' + order.no + ' অর্ডারটি ট্র্যাশে যাবে। স্টক, পয়েন্ট ও কমিশন ফেরত হবে; পরে ফিরিয়ে আনা যাবে।';
        let ok;
        if (typeof window.SwalConfirm === 'function') {
            ok = (await window.SwalConfirm({ title: 'অর্ডার মুছবেন?', text: question, icon: 'warning', confirmButtonText: 'মুছুন', cancelButtonText: 'বাতিল' })).isConfirmed;
        } else {
            ok = window.confirm(question);
        }
        if (!ok) return;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = order.urls.delete;
        form.innerHTML = '<input type="hidden" name="_token"><input type="hidden" name="_method" value="DELETE">';
        form.firstChild.value = csrf();
        document.body.appendChild(form);
        form.submit();
    }

    /* ---------------------------------------------------------------- wiring */

    document.addEventListener('DOMContentLoaded', () => {
        // the SMS switch is remembered on this computer
        const sms = document.getElementById('notifyCustomerToggle');
        try { if (sms && localStorage.getItem('orders.notifyCustomer') === '0') sms.checked = false; } catch (e) { /* private mode */ }
        sms?.addEventListener('change', () => { try { localStorage.setItem('orders.notifyCustomer', sms.checked ? '1' : '0'); } catch (e) { /* */ } });

        document.querySelectorAll('#orderFilterForm [data-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.submit()));

        const rows = document.getElementById('orderRows');
        rows?.addEventListener('click', e => {
            const el = e.target.closest('[data-action]');
            const row = e.target.closest('.op-row');
            if (!el || !row || el.tagName === 'SELECT') return;
            const order = rowData(row);
            switch (el.dataset.action) {
                case 'payment': openPayment(order); break;
                case 'edit': openEdit(order); break;
                case 'delete': remove(order); break;
                case 'next':
                    if (el.dataset.next === 'shipped') { askCourier(order, null); }
                    else { el.disabled = true; changeStatus(order, el.dataset.next); }
                    break;
            }
        });
        rows?.addEventListener('change', e => {
            const select = e.target.closest('[data-action="status"]');
            if (!select) return;
            const order = rowData(select.closest('.op-row'));
            if (select.value === 'shipped' && !order.tracking) { askCourier(order, select); return; }
            if (select.value === 'cancelled') { askCancel(order, select); return; }
            changeStatus(order, select.value);
        });

        // tick many, change them together
        const bulk = document.getElementById('orderBulkForm');
        if (bulk) {
            const all = document.getElementById('orderTickAll');
            const ticked = () => [...document.querySelectorAll('[data-tick]:checked')];
            const show = () => { const n = ticked().length; bulk.hidden = n === 0; bulk.querySelector('[data-bulk-count]').textContent = toBn(n); };
            all?.addEventListener('change', () => { document.querySelectorAll('[data-tick]').forEach(t => { t.checked = all.checked; }); show(); });
            rows?.addEventListener('change', e => { if (e.target.matches('[data-tick]')) show(); });
            bulk.elements.status.addEventListener('change', () => { bulk.elements.cancel_reason.hidden = bulk.elements.status.value !== 'cancelled'; });
            let sure = false;
            bulk.addEventListener('submit', async e => {
                if (!sure) {   // many orders and their SMS go out at once: ask first
                    e.preventDefault();
                    const s = bulk.elements.status, text = toBn(ticked().length) + 'টি অর্ডার “' + s.options[s.selectedIndex].text + '” হবে' + (notifyCustomer() ? ', গ্রাহকেরা এসএমএস পাবেন।' : '।');
                    const ok = typeof window.SwalConfirm === 'function'
                        ? (await window.SwalConfirm({ title: 'সবগুলো বদলাবেন?', text, icon: 'question', confirmButtonText: 'হ্যাঁ', cancelButtonText: 'না' })).isConfirmed : window.confirm(text);
                    if (!ok) return;
                    sure = true;
                    bulk.requestSubmit();
                    return;
                }
                bulk.querySelector('button').disabled = true;
                bulk.elements.notify_customer.value = notifyCustomer() ? 1 : 0;
                bulk.querySelectorAll('[name="ids[]"]').forEach(i => i.remove());
                ticked().forEach(t => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = t.value; bulk.appendChild(i); });
            });
        }

        const cancelModal = document.getElementById('cancelModal');
        document.getElementById('cancelForm')?.addEventListener('submit', e => {
            e.preventDefault();
            if (!cancelFor) return;
            const { order } = cancelFor;
            cancelFor = null;
            bootstrap.Modal.getOrCreateInstance(cancelModal).hide();
            changeStatus(order, 'cancelled', { cancel_reason: e.target.elements.cancel_reason.value.trim() });
        });
        cancelModal?.addEventListener('hidden.bs.modal', () => {
            if (cancelFor?.select) cancelFor.select.value = cancelFor.order.status;
            cancelFor = null;
        });

        // courier
        const courierModal = document.getElementById('courierModal');
        document.getElementById('courierForm')?.addEventListener('submit', e => {
            e.preventDefault();
            if (!courierFor) return;
            const f = e.target.elements;
            const { order } = courierFor;
            courierFor = null;
            bootstrap.Modal.getOrCreateInstance(courierModal).hide();
            changeStatus(order, 'shipped', { courier_name: f.courier_name.value.trim(), tracking_code: f.tracking_code.value.trim() });
        });
        courierModal?.addEventListener('hidden.bs.modal', () => {
            // closed without saving: put the select back
            if (courierFor?.select) courierFor.select.value = courierFor.order.status;
            courierFor = null;
        });

        // payment
        const payForm = document.getElementById('paymentForm');
        payForm?.addEventListener('input', updatePaymentForm);
        payForm?.addEventListener('change', updatePaymentForm);
        payForm?.addEventListener('click', e => {
            const b = e.target.closest('[data-pay]');
            if (!b || !payFor) return;
            payForm.elements.amount.value = b.dataset.pay === 'full' ? (payForm.elements.mode.value === 'total' ? payFor.total : payFor.due) : 0;
            updatePaymentForm();
        });
        payForm?.addEventListener('submit', async e => {
            e.preventDefault();
            if (!payFor) return;
            const f = payForm.elements;
            if (f.mode.value === 'refund' && typeof window.SwalConfirm === 'function'
                && !(await window.SwalConfirm({ title: 'টাকা ফেরত?', text: '#' + payFor.no + ': ' + taka(payFor.paid) + ' ফেরত লেখা হবে।', icon: 'warning', confirmButtonText: 'হ্যাঁ', cancelButtonText: 'না' })).isConfirmed) return;
            const isMfs = MFS.includes(f.method.value);
            const body = {
                method: f.method.value,
                amount: Math.max(0, Number(f.amount.value) || 0),
                mode: f.mode.value || 'add',
                transaction_id: isMfs ? f.transaction_id.value.trim() : (payFor.trx || ''),
                payment_phone: isMfs ? f.payment_phone.value.trim() : (payFor.payPhone || ''),
            };
            busy(payForm, true);
            try {
                const data = await send(payFor.urls.payment, 'PATCH', body);
                swapRow(payFor.id, data.row);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('paymentModal')).hide();
                notice(data.message);
            } catch (err) {
                showError(payForm, err.message);
            } finally {
                busy(payForm, false);
            }
        });

        // edit
        const editForm = document.getElementById('editForm');
        editForm?.addEventListener('submit', async e => {
            e.preventDefault();
            if (!editFor) return;
            if (!editForm.reportValidity()) return;
            editForm.elements.customer_phone.value = editForm.elements.customer_phone.value.replace(/[০-৯]/g, d => bnDigits.indexOf(d)).replace(/[\s-]/g, '');
            const body = Object.fromEntries(new FormData(editForm).entries());
            busy(editForm, true);
            try {
                const data = await send(editFor.urls.update, 'PUT', body);
                swapRow(editFor.id, data.row);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('editModal')).hide();
                notice(data.message || 'সংরক্ষণ হয়েছে');
            } catch (err) {
                showError(editForm, err.message);
            } finally {
                busy(editForm, false);
            }
        });
    });
})();

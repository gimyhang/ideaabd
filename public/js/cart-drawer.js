/* The cart that slides in (resources/views/partials/cart-drawer.blade.php): lines, totals and the quick order form.
 * What the cart page needs too (reading the cart, prices, the payment box) lives in public/js/cart-sync.js. */
(function () {
    'use strict';
    const C = window.IDEA_CART || {}, K = window.IdeaCart;
    if (!K) return;
    const $ = id => document.getElementById(id);
    const setText = (id, text) => { const el = $(id); if (el) el.textContent = text; };
    const show = (el, on) => { if (el) el.classList.toggle('d-none', !on); };
    const isEbook = K.isEbook, tk = K.money;
    const say = (text, kind) => window.siteNotice?.(text, kind);

    let quote = null;                  // the shop's answer for this cart, area and coupon
    let coupon = '', areaTouched = false, bad = [], sending = false, offline = false;
    const pays = () => [...document.querySelectorAll('#drawerPay input[name="payment_method"]')];
    const payNow = () => pays().find(r => r.checked)?.value;
    const areaEl = () => $('drawerDeliveryAreaSelect');
    const setArea = v => { const s = areaEl(); if (s) { s.value = v; s.classList.remove('is-invalid'); totals(); } };
    const formOpen = () => !$('drawerInlineCheckoutForm')?.classList.contains('d-none');

    /* ---------------------------------------------------------------- the lines */

    function lineHtml(item, index) {
        const info = K.info[K.key(item)] || {}, once = isEbook(item), title = K.esc(item.title);
        const stop = (quote?.problems || []).find(p => p.index === index && !p.login);
        const most = info.left > 0 ? Math.min(99, info.left) : 99;
        const name = info.url ? `<a class="cd-item__title" href="${K.esc(info.url)}">${title}</a>` : `<span class="cd-item__title">${title}</span>`;
        return `<li class="cd-item${stop ? ' is-stopped' : ''}">
            <img src="${K.esc(item.image || K.noImage(item))}" alt="" loading="lazy" onerror="this.onerror=null;this.src='${K.noImage(item)}'">
            <div>
                ${name}
                <div class="cd-item__meta">${K.kind(item)} · ${tk(item.price)}${info.arrives ? ' · আসবে ' + K.esc(info.arrives) : ''}</div>
                ${stop ? `<p class="cd-item__note">${K.esc(stop.message)}</p>` : ''}
                <div class="cd-item__row">
                    ${once ? '' : `<div class="cd-qty">
                        <button type="button" data-step="-1" data-index="${index}" aria-label="${title}: একটি কমান"${item.quantity <= 1 ? ' disabled' : ''}>−</button>
                        <input type="text" inputmode="numeric" maxlength="2" value="${K.bn(item.quantity)}" data-index="${index}" aria-label="${title}: কয়টি">
                        <button type="button" data-step="1" data-index="${index}" aria-label="${title}: একটি বাড়ান"${item.quantity >= most ? ' disabled' : ''}>+</button>
                    </div>`}
                    <button type="button" class="cd-off" data-off="${index}" aria-label="${title} কার্ট থেকে সরান">সরান</button>
                    <strong>${tk(item.price * item.quantity)}</strong>
                </div>
            </div>
        </li>`;
    }

    window.renderCartDrawer = function () {
        const cart = K.items(), listEl = $('drawerItemList');
        if (!listEl) return;
        const n = cart.reduce((sum, i) => sum + i.quantity, 0);
        setText('drawerItemCountText', n ? K.bn(n) + 'টি পণ্য' : '');
        show($('drawerEmptyState'), !cart.length);
        show($('drawerFooterPanel'), cart.length > 0);
        if (!cart.length) {
            listEl.innerHTML = '';
            show($('drawerOrderActions'), false);
            openForm(false);
            return;
        }
        // keep the finger's place: the same button is there again after the list is drawn anew
        const at = document.activeElement?.closest?.('#drawerItemList [data-index], #drawerItemList [data-off]');
        const again = at ? (at.dataset.off !== undefined ? '[data-off="' + at.dataset.off + '"]' : at.tagName === 'INPUT' ? 'input[data-index="' + at.dataset.index + '"]' : '[data-step="' + at.dataset.step + '"][data-index="' + at.dataset.index + '"]') : null;
        listEl.innerHTML = cart.map(lineHtml).join('');
        if (again) listEl.querySelector(again)?.focus({ preventScroll: true });
        fitForm(cart);
        totals();
    };

    /** E-books alone: no address or area, paid first. Any e-book: the buyer must be signed in. */
    function fitForm(cart) {
        const ebooks = cart.filter(isEbook), digital = ebooks.length === cart.length;
        const mustLogin = ebooks.length > 0 && !C.signedIn;
        document.querySelectorAll('#siteCartDrawer [data-needs-delivery]').forEach(el => show(el, !digital));
        ['drawerAddress', 'drawerDeliveryAreaSelect'].forEach(id => { const el = $(id); if (el) { el.required = !digital; el.disabled = digital; } });
        const grocery = cart.some(i => i.type === 'grocery');
        document.querySelectorAll('#siteCartDrawer [data-drawer-grocery]').forEach(el => { show(el, grocery); el.querySelectorAll('select').forEach(s => { s.disabled = !grocery; }); });
        show(document.querySelector('#drawerEbookLogin [data-drop-ebooks]'), !digital);
        const login = $('drawerEbookLoginLink');
        if (login) login.href = C.login + '?redirect_to=' + encodeURIComponent(location.pathname + location.search);
        show($('drawerEbookLogin'), mustLogin);
        show($('drawerOrderActions'), !mustLogin);
        if (mustLogin) openForm(false);

        // e-books alone are paid first: no cash at the door; free ones need no payment at all
        const payFirst = digital && cart.some(i => i.price > 0), needed = !digital || payFirst;
        const cod = pays().find(r => r.value === 'cod');
        if (cod && pays().length > 1) {
            show(cod.closest('label'), !payFirst);
            if (payFirst && cod.checked) { cod.checked = false; payPicked = false; }
        }
        autoPay(needed, payFirst);
        show($('drawerPay'), needed);
        pays().forEach(r => { r.required = needed; r.disabled = !needed; });
    }

    /** Until the buyer picks: cash on delivery, or bKash when cash is off or the cart is paid first. */
    let payPicked = false;
    function autoPay(needed, payFirst) {
        if (payPicked && needed) return;
        const all = pays(), of = v => all.find(r => r.value === v);
        const want = !needed ? null : (!payFirst && of('cod')) || of('bkash') || (all.length === 1 ? all[0] : null);
        all.forEach(r => { r.checked = r === want; });
    }

    /* ---------------------------------------------------------------- the bill */

    function totals() {
        const cart = K.items();
        if (!cart.length) return;
        const digital = cart.every(isEbook), area = digital ? 'outside' : (areaEl()?.value || '');
        const address = $('drawerAddress')?.value || '', phone = $('drawerPhone')?.value || '';
        const free = +C.freeThreshold || 0;
        let subtotal = cart.reduce((sum, i) => sum + i.price * i.quantity, 0), off = 0;
        let fee = digital || (free > 0 && subtotal >= free) ? 0 : ((C.fees || {})[area] || 0);
        let total = subtotal + fee;
        const key = JSON.stringify([cart, area, coupon, address, coupon ? phone : '']);
        if (quote && quote.for === key) {
            subtotal = quote.subtotal; fee = quote.shipping; total = quote.total; off = Math.max(0, subtotal + fee - total);
        } else if ($('siteCartDrawer')?.classList.contains('show')) {
            K.quote(cart, { area: area || 'outside', address, coupon_code: coupon || null, phone: phone || null }, a => answered(a, key, cart), () => { offline = true; $('drawerOffline').hidden = false; });
        }
        const freeNow = digital || (quote && quote.for === key ? quote.shipping === 0 && free > 0 : free > 0 && subtotal >= free);
        const known = area !== '' || freeNow;                  // no area yet: the bill cannot say what delivery costs
        if (!known) total = Math.max(0, subtotal - off);
        setText('drawerSubtotalDisplay', tk(subtotal));
        setText('drawerDeliveryFeeDisplay', !known ? 'এলাকা বাছলে দেখাবে' : (fee === 0 ? 'ফ্রি' : tk(fee)));
        setText('drawerDiscountDisplay', '−' + tk(off));
        show($('drawerDiscountRow'), off >= 0.5);
        const box = $('drawerTotalDisplay');
        if (box) {
            box.textContent = tk(total);
            if (!known) box.insertAdjacentHTML('beforeend', '<small>+ ডেলিভারি</small>');
        }
        const bar = $('drawerFree');
        if (bar) {
            bar.hidden = digital || free <= 0;
            const goods = subtotal - off;
            bar.querySelector('[data-text]').textContent = freeNow ? 'ফ্রি ডেলিভারি পাচ্ছেন।' : 'আর ' + tk(Math.max(1, free - goods)) + ' কিনলে ডেলিভারি ফ্রি।';
            bar.querySelector('i').style.width = (freeNow ? 100 : Math.min(99, Math.round(goods / free * 100))) + '%';
        }
        const method = payNow(), m = (C.pay || {})[method];
        K.payBox($('drawerTrxInputBox'), method, m, known ? tk(total) : 'আগে এলাকা বাছুন');
        if (!sending) setText('drawerSubmitOrderBtn', K.orderWord(method, m));
    }
    window.updateDrawerTotals = totals;

    function answered(a, key, cart) {
        offline = false;
        $('drawerOffline').hidden = true;
        if (K.applyPrices(a.changed)) { say('কিছু পণ্যের দাম বদলেছে, নতুন দাম দেখানো হলো।'); quote = null; window.renderCartDrawer(); window.renderFullCartPage?.(); return; }
        quote = Object.assign(a, { for: key });
        sayCoupon(a.coupon);
        // more than the shop has: bring it down to what is there
        const over = a.problems.find(p => p.max > 0 && cart[p.index] && cart[p.index].quantity > p.max);
        if (over) { cart[over.index].quantity = over.max; say(over.message, 'error'); K.save(cart); return; }
        const s = areaEl();
        if (s && !s.disabled) {
            if (a.area_guess && !areaTouched && s.value !== a.area_guess) s.value = a.area_guess;
            K.areaHint($('drawerAreaHint'), a.area_guess, s.value, s.querySelector('option[value="' + a.area_guess + '"]')?.dataset.word, () => setArea(a.area_guess));
        }
        bad = a.problems.filter(p => p.drop).map(p => p.index);
        const stop = a.problems.filter(p => !p.login), box = $('drawerStockNote');
        box.querySelector('[data-text]').textContent = stop.length ? 'লাল চিহ্নের পণ্যগুলো এভাবে অর্ডার করা যাবে না।' : '';
        show(box, stop.length > 0);
        show($('drawerDropBad'), bad.length > 0 && new Set(bad).size < cart.length);
        window.renderCartDrawer();
    }

    function sayCoupon(answer) {
        const box = $('drawerCouponSay'), field = $('drawerCouponCode');
        if (!box || !coupon) return;
        const ok = !!(answer && answer.ok);
        box.textContent = ok ? 'কুপন ' + answer.code + ': ' + tk(answer.discount) + ' ছাড়' : (answer?.message || 'কুপনটি চলছে না।');
        box.className = 'mt-1 ' + (ok ? 'text-success' : 'text-danger');
        show($('drawerCouponOff'), ok);
        if (field) field.value = ok ? answer.code : '';
        if (!ok) { coupon = ''; quote = null; }
    }
    function dropCoupon() {
        coupon = ''; quote = null;
        ['drawerCouponInput', 'drawerCouponCode'].forEach(id => { const el = $(id); if (el) el.value = ''; });
        setText('drawerCouponSay', '');
        show($('drawerCouponOff'), false);
        totals();
    }

    /* ---------------------------------------------------------------- the form */

    function openForm(on, move) {
        const form = $('drawerInlineCheckoutForm');
        if (!form) return;
        show(form, on);
        show($('drawerOpenForm'), !on);
        show($('drawerSubmitOrderBtn'), on);
        $('drawerOpenForm')?.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (on && move) {
            const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
            requestAnimationFrame(() => {
                form.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
                const empty = [...$('drawerOrderForm').elements].find(el => el.required && !el.disabled && !el.value && el.type !== 'radio');
                if (empty && matchMedia('(min-width: 768px)').matches) empty.focus({ preventScroll: true });   // on a phone the keyboard would cover the form
            });
        }
    }
    window.toggleDrawerCheckoutForm = () => openForm(!formOpen(), true);

    function fillKnown() {
        const form = $('drawerOrderForm'), note = $('drawerKnown');
        if (form && K.who.fill(form) && note) note.hidden = false;
    }

    function showError(message, link) {
        const box = $('drawerOrderError');
        box.textContent = message;
        if (link) {
            const a = document.createElement(link.href ? 'a' : 'button');
            if (link.href) { a.href = link.href; a.className = 'fw-bold d-block mt-1'; }
            else { a.type = 'button'; a.className = 'btn btn-sm btn-danger d-block mt-2'; a.addEventListener('click', link.act); }
            a.textContent = link.label;
            box.appendChild(a);
        }
        show(box, true);
        busy(false);
    }
    function busy(on) {
        sending = on;
        const btn = $('drawerSubmitOrderBtn');
        btn.disabled = on;
        btn.setAttribute('aria-busy', on ? 'true' : 'false');
        btn.textContent = on ? 'অর্ডার হচ্ছে…' : K.orderWord(payNow(), (C.pay || {})[payNow()]);
    }
    /** Marks the fields the shop did not accept and goes to the first of them. */
    function mark(errors) {
        const form = $('drawerOrderForm');
        const wrong = Object.keys(errors).map(n => form.elements[n]).filter(el => el && el.classList);
        wrong.forEach(el => el.classList.add('is-invalid'));
        wrong[0]?.scrollIntoView({ block: 'center' });
        wrong[0]?.focus({ preventScroll: true });
    }

    window.submitDrawerOrder = async function (e) {
        e.preventDefault();
        const cart = K.items(), form = $('drawerOrderForm');
        if (sending) return;
        if (!cart.length) { say('কার্ট এখনো খালি।', 'error'); return; }
        $('drawerCartItemsInput').value = JSON.stringify(cart);
        show($('drawerOrderError'), false);
        busy(true);

        const body = new FormData(form);
        body.set('prices_shown', '1');
        if (cart.every(isEbook)) body.set('district', 'outside');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || form.querySelector('input[name="_token"]')?.value;
        let res, data = null;
        try {
            res = await fetch(C.checkout, { method: 'POST', credentials: 'same-origin', body, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
        } catch (err) {
            // sending the same form again gives the same order back, never a second one (CartController::justPlaced)
            showError('ইন্টারনেট সংযোগ কেটে গেছে। আবার চাপুন, একই অর্ডার দুবার হবে না।');
            return;
        }
        try { data = await res.json(); } catch (err) { /* an HTML error page */ }

        if (res.ok && data && data.success) {
            K.who.keep(form);
            try { localStorage.removeItem('idea_cart'); } catch (err) { /* storage blocked */ }
            window.updateHeaderCartBadge?.();
            window.location.href = data.redirect || C.home;     // the button stays "busy" until the next page is there
            return;
        }
        if (res.status === 419) {
            showError('পাতাটি অনেকক্ষণ খোলা ছিল। একবার রিফ্রেশ করে আবার অর্ডার করুন, কার্ট থেকে যাবে।', { href: location.href, label: 'রিফ্রেশ করুন' });
        } else if (res.status === 422 && data && data.errors) {
            showError(Object.values(data.errors).flat().join(' '));
            mark(data.errors);
        } else if (res.status === 401 && data && data.login) {
            showError(data.message, { href: data.login + '?redirect_to=' + encodeURIComponent(location.pathname + location.search), label: 'লগইন করুন' });
        } else if (res.status === 403 && data && data.message) {
            showError(data.message, data.requires_verification ? { href: C.account, label: 'যাচাই করুন' } : null);
        } else if (res.status === 429) {
            showError('খুব অল্প সময়ে অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার চাপুন।');
        } else if (data && data.message) {
            if (data.changed) { K.applyPrices(data.changed); quote = null; window.renderCartDrawer(); }
            showError(data.message, data.area ? { label: 'এলাকা “' + data.area_label + '” করে দিন', act: () => { areaTouched = true; setArea(data.area); show($('drawerOrderError'), false); } } : null);
            if (!data.area) { quote = null; totals(); }              // e.g. out of stock meanwhile: show which one
        } else {
            showError('অর্ডার সম্পন্ন করা যায়নি। আবার চেষ্টা করুন, না হলে ফোন করুন।', { href: 'tel:' + C.phone, label: C.phone });
        }
    };

    window.openCartDrawer = function (opts) {
        const el = $('siteCartDrawer');
        if (!el || typeof bootstrap === 'undefined' || !bootstrap.Offcanvas) {
            window.location.href = C.cart;      // no drawer available: the full cart page still takes the order
            return;
        }
        window.renderCartDrawer();
        fillKnown();
        const cart = K.items();
        // "Buy now": show the order form straight away instead of one more tap
        if (opts && opts.checkout && cart.length && (C.signedIn || !cart.some(isEbook))) {
            openForm(true);
            el.addEventListener('shown.bs.offcanvas', () => openForm(true, true), { once: true });
        }
        bootstrap.Offcanvas.getOrCreateInstance(el).show();
    };

    document.addEventListener('DOMContentLoaded', () => {
        const el = $('siteCartDrawer');
        if (!el) return;
        const on = (id, type, fn) => $(id)?.addEventListener(type, fn);
        window.renderCartDrawer();
        fillKnown();
        el.addEventListener('show.bs.offcanvas', () => window.renderCartDrawer());
        el.addEventListener('shown.bs.offcanvas', totals);                         // now ask for today's prices

        on('drawerItemList', 'click', e => {
            const b = e.target.closest('button');
            if (!b) return;
            if (b.dataset.off !== undefined) { K.remove(+b.dataset.off); return; }
            const item = K.items()[+b.dataset.index];
            if (item) K.setQty(+b.dataset.index, item.quantity + Number(b.dataset.step));
        });
        on('drawerItemList', 'change', e => {
            const n = parseInt(e.target.value.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)), 10);
            K.setQty(+e.target.dataset.index, n > 0 ? n : 1);
        });
        on('drawerDeliveryAreaSelect', 'change', () => { areaTouched = true; totals(); });
        let typing;
        const later = () => { clearTimeout(typing); typing = setTimeout(totals, 500); };
        on('drawerAddress', 'input', later);
        on('drawerPhone', 'input', () => { if (coupon) later(); });
        on('drawerOrderForm', 'input', e => { e.target.classList?.remove('is-invalid'); if (e.target.type !== 'radio') show($('drawerOrderError'), false); });
        on('drawerDropBad', 'click', () => { K.drop(bad); quote = null; window.renderCartDrawer(); window.renderFullCartPage?.(); });
        document.querySelector('#drawerEbookLogin [data-drop-ebooks]')?.addEventListener('click', () => {
            K.drop(K.items().map((x, i) => isEbook(x) ? i : -1).filter(i => i >= 0));
            window.renderCartDrawer(); window.renderFullCartPage?.();
        });
        pays().forEach(r => r.addEventListener('change', () => { payPicked = true; totals(); }));
        document.querySelector('#drawerOffline button')?.addEventListener('click', () => { $('drawerOffline').hidden = true; quote = null; totals(); });
        document.querySelector('#drawerKnown button')?.addEventListener('click', () => {
            K.who.forget();
            const f = $('drawerOrderForm');
            ['customer_name', 'customer_phone', 'customer_address'].forEach(n => { f.elements[n].value = ''; });
            $('drawerKnown').hidden = true;
            f.elements.customer_name.focus();
        });
        const useCoupon = () => {
            coupon = ($('drawerCouponInput').value || '').trim().toUpperCase();
            $('drawerCouponCode').value = '';
            quote = null;
            if (coupon) { setText('drawerCouponSay', 'দেখা হচ্ছে…'); $('drawerCouponSay').className = 'mt-1 text-body-secondary'; totals(); }
            else { setText('drawerCouponSay', 'কুপন কোড লিখুন।'); $('drawerCouponSay').className = 'mt-1 text-danger'; }
        };
        on('drawerCouponBtn', 'click', useCoupon);
        on('drawerCouponOff', 'click', dropCoupon);
        on('drawerCouponInput', 'keydown', e => { if (e.key === 'Enter') { e.preventDefault(); useCoupon(); } });
    });

    // coming back with the browser's button must not leave the order button stuck
    window.addEventListener('pageshow', e => { if (e.persisted && sending) { busy(false); window.renderCartDrawer(); } });
})();

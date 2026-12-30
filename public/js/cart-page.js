/**
 * Cart page (resources/views/frontend/pages/cart.blade.php): lines, live total, coupon, payment box.
 * Prices, fees and offers come from <script id="cartConfig">; the shop's own answer (cart.quote) replaces the sums
 * made here, and the checkout prices everything once more from the database (App\Support\CartQuote).
 * Reading and writing the cart is shared with the drawer: public/js/cart-sync.js.
 */
(function () {
    'use strict';
    const K = window.IdeaCart;
    const $ = id => document.getElementById(id);
    if (!K || !$('fullCartContentGrid')) return;

    const config = (() => { try { return JSON.parse($('cartConfig')?.textContent || '{}'); } catch (e) { return {}; } })();
    const freeLimit = Number(config.freeDelivery) || 0, giftFee = Number(config.giftFee) || 0, offer = config.offer || {}, pay = config.pay || {};
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const { bn, money, esc, isEbook } = K;
    const setText = (id, text) => { const el = $(id); if (el) el.textContent = text; };
    const show = (el, on) => { if (el) el.classList.toggle('d-none', !on); };
    const notice = (message, type) => window.siteNotice?.(message, type);
    const form = $('fullCartCheckoutForm');
    const radios = name => [...document.querySelectorAll('.ct-side input[name="' + name + '"]')];
    const picked = name => radios(name).find(r => r.checked)?.value || '';

    let quote = null;            // the shop's last answer; quote.for says for which cart
    let coupon = null;           // { code, amount, type, rate }
    let bad = [], sending = false;
    let areaTouched = !!picked('area_radio');

    /* ---------------------------------------------------------------- lines */

    function itemHtml(item, index) {
        const info = K.info[K.key(item)] || {}, once = isEbook(item), title = esc(item.title);
        const stop = quote && quote.for === quoteKey() ? quote.problems.find(p => p.index === index && !p.login) : null;
        const most = info.left > 0 ? Math.min(99, info.left) : 99;
        const few = !stop && info.left > 0 && info.left <= 5 && !info.arrives;
        return `
            <li class="ct-item${stop ? ' is-stopped' : ''}">
                <img class="ct-item__img" src="${esc(item.image || K.noImage(item))}" alt="" loading="lazy" onerror="this.onerror=null;this.src='${K.noImage(item)}'">
                <div>
                    <p class="ct-item__title">${info.url ? `<a href="${esc(info.url)}">${title}</a>` : title}</p>
                    <div class="ct-item__meta">${K.kind(item)} · ${money(item.price)}${once ? '' : ' প্রতিটি'}</div>
                    ${info.arrives ? `<div class="ct-item__meta"><b>প্রি-অর্ডার, আসবে ${esc(info.arrives)}</b></div>` : ''}
                    ${few ? `<div class="ct-item__few">আর ${bn(info.left)}টি নেওয়া যাবে</div>` : ''}
                    ${stop ? `<p class="ct-item__note">${esc(stop.message)}</p>` : ''}
                    <div class="ct-item__row">
                        ${once ? '<span></span>' : `<div class="ct-qty">
                            <button type="button" data-qty="-1" data-index="${index}" aria-label="${title}: একটি কমান"${item.quantity <= 1 ? ' disabled' : ''}>−</button>
                            <input type="text" inputmode="numeric" maxlength="2" value="${bn(item.quantity)}" data-index="${index}" aria-label="${title}: কয়টি">
                            <button type="button" data-qty="1" data-index="${index}" aria-label="${title}: একটি বাড়ান"${item.quantity >= most ? ' disabled' : ''}>+</button>
                        </div>`}
                        <span class="ct-item__total">${money(item.price * item.quantity)}</span>
                    </div>
                </div>
                <button type="button" class="ct-item__remove" data-remove="${index}" aria-label="${title} কার্ট থেকে সরান" title="সরান">×</button>
            </li>`;
    }

    function drawLines(cart) {
        const list = $('fullCartItemsTable'), at = document.activeElement?.closest?.('#fullCartItemsTable [data-index]');
        const again = at ? (at.tagName === 'INPUT' ? 'input[data-index="' + at.dataset.index + '"]' : '[data-qty="' + at.dataset.qty + '"][data-index="' + at.dataset.index + '"]') : null;
        list.innerHTML = cart.map(itemHtml).join('');
        if (again) list.querySelector(again)?.focus({ preventScroll: true });
    }

    function render() {
        const cart = K.items(), empty = !cart.length;
        show($('fullCartEmptyState'), empty);
        show($('fullCartContentGrid'), !empty);
        show($('ctBar'), !empty);
        const n = cart.reduce((sum, i) => sum + i.quantity, 0);
        setText('headerCartCountBadge', empty ? '' : bn(n) + 'টি পণ্য');
        if (empty) return;
        drawLines(cart);
        fitForm(cart);
        setText('fullCartCountSummary', bn(cart.length) + ' রকম, মোট ' + bn(n) + 'টি');
        calculate();
    }

    /** E-books alone: no address, area or gift wrap, and paid first. Any e-book: the buyer must be signed in. */
    function fitForm(cart) {
        const ebooks = cart.filter(isEbook), digital = ebooks.length === cart.length;
        document.querySelectorAll('.ct-side [data-needs-delivery]').forEach(el => show(el, !digital));
        const grocery = cart.some(i => i.type === 'grocery');
        document.querySelectorAll('[data-needs-grocery]').forEach(el => { show(el, grocery); el.querySelectorAll('select').forEach(s => { s.disabled = !grocery; }); });
        $('ctAddress').required = !digital;
        setText('ctWhoTitle', digital ? 'আপনার তথ্য' : 'কোথায় পাঠাব');
        show($('cartOfferBannerContainer'), !digital);
        const gift = $('fullCartGiftToggle');
        if (digital && gift?.checked) { gift.checked = false; fitGift(); }
        radios('area_radio').forEach(r => { r.required = !digital; });

        const mustLogin = ebooks.length > 0 && !config.signedIn;
        show($('ctEbookLogin'), mustLogin);
        show($('ctDropEbooks'), !digital);
        show($('fullCartSubmitBtn'), !mustLogin);
        show($('ctBarGo'), !mustLogin);

        const payFirst = digital && cart.some(i => i.price > 0), needed = !digital || payFirst;
        const all = radios('payment_method'), cod = all.find(r => r.value === 'cod');
        show($('ctPaySection'), needed);
        all.forEach(r => { r.required = needed; r.disabled = !needed; });
        if (cod && all.length > 1) {
            show(cod.closest('.ct-opt'), !payFirst);
            if (payFirst && cod.checked) { cod.checked = false; payPicked = false; }
        }
        autoPay(needed, payFirst);
    }

    /** Until the buyer picks: cash on delivery, or bKash when cash is off or the cart is paid first. */
    let payPicked = !!document.querySelector('#fullCartCheckoutForm[data-pay-picked]');
    function autoPay(needed, payFirst) {
        if (payPicked && needed) return;
        const all = radios('payment_method'), of = v => all.find(r => r.value === v);
        const want = !needed ? null : (!payFirst && of('cod')) || of('bkash') || (all.length === 1 ? all[0] : null);
        all.forEach(r => { r.checked = r === want; });
    }

    /* ---------------------------------------------------------------- totals */

    function calculate() {
        const cart = K.items();
        if (!cart.length) return;
        const digital = cart.every(isEbook), area = picked('area_radio');
        let subtotal = cart.reduce((sum, i) => sum + i.price * i.quantity, 0);
        $('fullCartDistrictHidden').value = area || (digital ? 'outside' : '');
        $('fullCartItemsHidden').value = JSON.stringify(cart);

        let off = 0, couponOff = coupon ? Math.min(subtotal, coupon.amount) : 0, points = 0;
        let free = digital || (freeLimit > 0 && subtotal - couponOff >= freeLimit);
        if (offer.enabled && subtotal >= offer.amount) {
            if (offer.type === 'free_delivery') free = true;
            else if (offer.type === 'flat_discount') off = Math.min(subtotal, offer.value);
            else if (offer.type === 'percent_discount') off = Math.round(subtotal * offer.value / 100);
        }
        let fee = free ? 0 : Number(radios('area_radio').find(r => r.checked)?.dataset.fee || 0);
        const gift = $('fullCartGiftToggle')?.checked && !digital ? giftFee : 0;
        let total = Math.max(0, subtotal - couponOff - off) + fee + gift;

        // the shop's own answer for this very cart replaces the sums made here
        if (quote && quote.for === quoteKey()) {
            subtotal = quote.subtotal; fee = quote.shipping; total = quote.total; points = quote.points.discount;
            off = quote.offer; couponOff = quote.coupon && quote.coupon.ok ? quote.coupon.discount : 0;
            free = digital || fee === 0;
        } else {
            askShop(cart);
        }
        const known = !!area || digital || free;                 // no area yet: the bill cannot say what delivery costs
        if (!known) total = Math.max(0, total - fee);

        const bar = $('freeDeliveryProgressBar');
        if (bar && freeLimit > 0) {
            const goods = subtotal - couponOff - off, percent = free ? 100 : Math.min(99, Math.round(goods / freeLimit * 100));
            bar.style.width = percent + '%';
            bar.parentElement.setAttribute('aria-valuenow', percent);
            setText('freeDeliveryMessage', free ? 'ফ্রি ডেলিভারি পাচ্ছেন।' : 'আর ' + money(Math.max(1, freeLimit - goods)) + ' কিনলে ডেলিভারি ফ্রি।');
            $('freeDeliveryMessage').classList.toggle('is-free', free);
        }

        const row = (id, on, valueId, text) => { show($(id), on); if (on) setText(valueId, text); };
        setText('fullCartSummaryItemCount', '(' + bn(cart.reduce((n, i) => n + i.quantity, 0)) + 'টি)');
        setText('fullCartSubtotal', money(subtotal));
        show($('fullCartDeliveryRow'), !digital);
        setText('fullCartDeliveryFee', !known ? 'এলাকা বাছলে দেখাবে' : (fee === 0 ? 'ফ্রি' : money(fee)));
        show($('fullCartGiftWrapRow'), gift > 0);
        row('fullCartPointsRow', points > 0, 'fullCartPointsValue', '−' + money(points));
        row('fullCartCouponDiscountRow', couponOff > 0, 'fullCartCouponDiscountValue', '−' + money(couponOff));
        if (coupon) setText('couponDiscountRateLabel', coupon.type === 'percent' ? bn(coupon.rate) + '%' : coupon.code);
        row('fullCartThresholdDiscountRow', off > 0, 'fullCartThresholdDiscountValue', '−' + money(off));
        const words = money(total) + (known ? '' : ' + ডেলিভারি');
        setText('fullCartTotal', words);
        setText('ctBarTotal', words);

        const method = picked('payment_method'), m = pay[method];
        K.payBox($('fullCartTrxBox'), method, m, known ? money(total) : 'আগে এলাকা বাছুন');
        if (!sending) ['fullCartSubmitBtn'].forEach(id => setText(id, K.orderWord(method, m)));
    }

    /* ---------------------------------------------------------------- the shop's answer */

    const ask = () => ({
        area: picked('area_radio') || 'outside',
        coupon_code: coupon ? coupon.code : null,
        gift: !!$('fullCartGiftToggle')?.checked,
        points: !!$('ctUsePoints')?.checked,
        phone: coupon ? ($('ctPhone')?.value || null) : null,
        address: $('ctAddress')?.value || null,
    });
    const quoteKey = () => JSON.stringify([K.items(), ask()]);
    const setArea = v => { const r = radios('area_radio').find(x => x.value === v); if (r) { r.checked = true; calculate(); } };

    function askShop(cart) {
        const key = quoteKey();
        K.quote(cart, ask(), a => {
            $('ctOffline').hidden = true;
            if (key !== quoteKey()) return;
            if (K.applyPrices(a.changed)) {
                notice('কিছু পণ্যের দাম বদলেছে, নতুন দাম দেখানো হলো।');
                quote = null;
                render();
                window.renderCartDrawer?.();
                return;
            }
            quote = Object.assign(a, { for: key });
            const over = a.problems.find(p => p.max > 0 && cart[p.index] && cart[p.index].quantity > p.max);
            if (over) { cart[over.index].quantity = over.max; notice(over.message, 'error'); K.save(cart); return; }
            if (a.coupon && !a.coupon.ok && coupon) { const why = a.coupon.message; removeCoupon(); couponSays(why); return; }

            bad = a.problems.filter(p => p.drop).map(p => p.index);
            show($('ctBad'), a.problems.some(p => !p.login));
            show($('ctDropBad'), bad.length > 0 && new Set(bad).size < cart.length);
            const now = picked('area_radio'), better = radios('area_radio').find(r => r.value === a.area_guess);
            if (better && !areaTouched && now !== a.area_guess && !cart.every(isEbook)) { setArea(a.area_guess); return; }
            K.areaHint($('ctAreaHint'), a.area_guess, now, better?.dataset.word, () => setArea(a.area_guess));
            drawLines(cart);
            calculate();
        }, () => { $('ctOffline').hidden = false; });
    }

    /* ---------------------------------------------------------------- coupon, gift */

    function couponSays(text) {
        const box = $('couponFeedbackMessage');
        if (box) { box.textContent = text || ''; show(box, !!text); }
    }
    async function applyCoupon() {
        const input = $('couponCodeInput'), btn = $('btnApplyCoupon'), code = (input?.value || '').trim().toUpperCase();
        if (!code) { couponSays('কুপন কোড লিখুন।'); input?.focus(); return; }
        if (btn.disabled) return;
        const cart = K.items();
        btn.disabled = true; btn.textContent = 'দেখছি…';
        try {
            const res = await fetch(config.couponUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ coupon_code: code, subtotal: cart.reduce((sum, i) => sum + i.price * i.quantity, 0), items: cart, phone: $('ctPhone')?.value || null }),
            });
            const body = await res.json().catch(() => ({}));
            if (!res.ok || !body.valid) { couponSays(res.status === 429 ? 'অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার দেখুন।' : (body.message || 'কুপনটি সঠিক নয়।')); return; }
            coupon = { code: body.code, amount: body.discount_amount, type: body.discount_type, rate: body.discount_rate };
            $('fullCartCouponHidden').value = body.code;
            couponSays('');
            show($('couponInputContainer'), false);
            show($('couponAppliedContainer'), true);
            setText('appliedCouponCodeText', body.code);
            setText('appliedCouponDiscountBadge', (body.discount_type === 'percent' ? bn(body.discount_rate) + '%' : money(body.discount_amount)) + ' ছাড়');
            calculate();
        } catch (e) {
            couponSays('ইন্টারনেট সংযোগ নেই। আবার চেষ্টা করুন।');
        } finally {
            btn.disabled = false; btn.textContent = 'প্রয়োগ';
        }
    }
    function removeCoupon() {
        coupon = null;
        $('fullCartCouponHidden').value = '';
        const input = $('couponCodeInput');
        if (input) input.value = '';
        couponSays('');
        show($('couponAppliedContainer'), false);
        show($('couponInputContainer'), true);
        calculate();
    }
    function fitGift() {
        const on = !!$('fullCartGiftToggle')?.checked;
        show($('fullCartGiftFields'), on);
        document.querySelectorAll('#fullCartGiftFields input, #fullCartGiftFields textarea').forEach(el => { el.disabled = !on; el.required = on && el.hasAttribute('data-gift-required'); });
    }

    /* ---------------------------------------------------------------- wiring */

    window.renderFullCartPage = render;
    window.updateFullCartCalculations = calculate;

    document.addEventListener('DOMContentLoaded', () => {
        const on = (id, type, fn) => $(id)?.addEventListener(type, fn);
        on('fullCartItemsTable', 'click', e => {
            const btn = e.target.closest('button');
            if (!btn) return;
            if (btn.dataset.remove !== undefined) { K.remove(+btn.dataset.remove); return; }
            const item = K.items()[+btn.dataset.index];
            if (item) K.setQty(+btn.dataset.index, item.quantity + Number(btn.dataset.qty));
        });
        on('fullCartItemsTable', 'change', e => {
            const n = parseInt(e.target.value.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)), 10);
            K.setQty(+e.target.dataset.index, n > 0 ? n : 1);
        });
        radios('area_radio').forEach(r => r.addEventListener('change', () => { areaTouched = true; calculate(); }));
        let typing;
        const later = () => { clearTimeout(typing); typing = setTimeout(calculate, 500); };
        on('ctAddress', 'input', later);
        on('ctPhone', 'input', () => { if (coupon) later(); });
        on('ctDropBad', 'click', () => { K.drop(bad); render(); window.renderCartDrawer?.(); });
        on('ctDropEbooks', 'click', () => { K.drop(K.items().map((x, i) => isEbook(x) ? i : -1).filter(i => i >= 0)); render(); window.renderCartDrawer?.(); });
        document.querySelector('[data-area-better]')?.addEventListener('click', e => { areaTouched = true; setArea(e.currentTarget.dataset.areaBetter); $('ctAreaBetter').remove(); });
        document.querySelector('#ctOffline button')?.addEventListener('click', () => { quote = null; calculate(); });
        radios('payment_method').forEach(r => r.addEventListener('change', () => { payPicked = true; calculate(); }));
        on('fullCartGiftToggle', 'change', () => { fitGift(); calculate(); });
        on('ctUsePoints', 'change', calculate);
        on('btnApplyCoupon', 'click', applyCoupon);
        on('couponCodeInput', 'keydown', e => { if (e.key === 'Enter') { e.preventDefault(); applyCoupon(); } });
        on('btnRemoveCoupon', 'click', removeCoupon);
        on('btnClearCart', 'click', () => { removeCoupon(); K.clear(); });
        on('ctBarGo', 'click', () => form.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' }));
        document.querySelector('#ctKnown button')?.addEventListener('click', () => {
            K.who.forget();
            ['ctName', 'ctPhone', 'ctAddress', 'ctEmail'].forEach(id => { $(id).value = ''; });
            $('ctKnown').hidden = true;
            $('ctName').focus();
        });
        if (K.who.fill(form)) $('ctKnown').hidden = false;

        // the bar with the total steps aside once the real button is in sight
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(seen => $('ctBar').classList.toggle('is-away', seen[0].isIntersecting)).observe($('fullCartSubmitBtn'));
        }

        fitGift();
        render();
        // a code that was in the form when the shop sent the buyer back to it
        if (config.oldCoupon && $('couponCodeInput')) { $('couponCodeInput').value = config.oldCoupon; applyCoupon(); }

        form.addEventListener('submit', e => {
            const cart = K.items();
            if (sending || !cart.length) { e.preventDefault(); if (!cart.length) notice('কার্ট এখনো খালি।', 'error'); return; }
            $('fullCartItemsHidden').value = JSON.stringify(cart);
            K.who.keep(form);
            sending = true;
            const btn = $('fullCartSubmitBtn');
            btn.disabled = true;
            btn.textContent = 'অর্ডার হচ্ছে…';
        });
    });

    // coming back (browser back / bfcache) must not leave the order button stuck on "processing"
    window.addEventListener('pageshow', ev => {
        if (!ev.persisted) return;
        sending = false;
        $('fullCartSubmitBtn').disabled = false;
        render();
    });
    // another tab changed the cart
    window.addEventListener('storage', ev => { if (ev.key === 'idea_cart') render(); });
})();

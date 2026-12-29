/**
 * Cart page (resources/views/frontend/pages/cart.blade.php): the item list, live total, coupon and payment box.
 * Items live in localStorage ('idea_cart'); prices, fees and offers come from <script id="cartConfig">.
 * The totals mirror App\Support\CartPricing; the checkout recalculates everything from the database.
 * Functions the markup calls (onclick/onchange) are exposed on window; the header badge and the
 * cart drawer call window.renderFullCartPage() after they change the cart.
 */
(function () {
    'use strict';

    const config = (() => {
        try { return JSON.parse(document.getElementById('cartConfig')?.textContent || '{}'); } catch (e) { return {}; }
    })();
    const freeDeliveryLimit = Number(config.freeDelivery) || 0;
    const giftWrapCharge = Number(config.giftFee) || 0;
    const offer = config.offer || {};
    const mfs = config.mfs || {};
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    let quote = null;          // the shop's last answer (IdeaCart.quote)
    let appliedCoupon = null; // { code, amount, type, rate, min_order }

    /* ---------------------------------------------------------------- helpers */

    const bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    const toBn = n => (n === null || n === undefined || isNaN(n)) ? '০' : String(n).replace(/[0-9]/g, d => bnDigits[+d]);
    const taka = n => '৳' + toBn(Math.round(n));
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = id => document.getElementById(id);
    const setText = (id, text) => { const el = $(id); if (el) el.textContent = text; };
    const notice = (message, type) => { if (window.siteNotice) window.siteNotice(message, type); };

    function parsePrice(val) {
        if (typeof val === 'number') return isNaN(val) ? 0 : val;
        const parsed = parseFloat(String(val || '').replace(/[^0-9.]/g, ''));
        return isNaN(parsed) ? 0 : parsed;
    }

    /** Same test as the checkout: e-books need no delivery. */
    const isEbook = item => String(item.id).indexOf('ebook_') === 0;

    function getCart() {
        try {
            const raw = JSON.parse(localStorage.getItem('idea_cart') || '[]');
            if (!Array.isArray(raw)) return [];
            return raw.map(item => ({
                id: item.id,
                title: item.title || 'বই',
                price: parsePrice(item.price),
                image: item.image || '',
                quantity: isEbook(item) ? 1 : Math.min(99, Math.max(1, parseInt(item.quantity || item.qty || 1, 10) || 1)),
                type: item.type || '',
                format: item.format || (item.type ? '' : 'paperback'),
            }));
        } catch (e) {
            return [];
        }
    }

    function saveCart(cart) {
        try { localStorage.setItem('idea_cart', JSON.stringify(cart)); } catch (e) { /* private mode */ }
        if (typeof window.updateHeaderCartBadge === 'function') window.updateHeaderCartBadge();
        render();
    }

    /* ---------------------------------------------------------------- item list */

    function itemHtml(item, index) {
        const title = esc(item.title);
        const format = isEbook(item) ? 'ই-বুক · ' : item.type ? '' : (item.format === 'hardcover' ? 'হার্ডকভার · ' : 'পেপারব্যাক · ');
        return `
            <li class="ct-item">
                <img class="ct-item__img" src="${esc(item.image || '/images/default-book.png')}" alt="" loading="lazy" onerror="this.onerror=null;this.src='/images/default-book.png'">
                <div>
                    <p class="ct-item__title" title="${title}">${title}</p>
                    <div class="ct-item__meta">${format}${taka(item.price)}</div>
                    <p class="ct-item__note d-none" data-note="${index}"></p>
                    <div class="ct-item__row">
                        <div class="ct-qty ${isEbook(item) ? 'd-none' : ''}">
                            <button type="button" data-qty="-1" data-index="${index}" aria-label="কমান">−</button>
                            <input type="number" min="1" max="99" value="${item.quantity}" data-index="${index}" aria-label="পরিমাণ">
                            <button type="button" data-qty="1" data-index="${index}" aria-label="বাড়ান">+</button>
                        </div>
                        <span class="ct-item__total">${taka(item.price * item.quantity)}</span>
                    </div>
                </div>
                <button type="button" class="ct-item__remove" data-remove="${index}" aria-label="${title} সরান" title="সরান">×</button>
            </li>`;
    }

    function render() {
        const cart = getCart();
        const emptyEl = $('fullCartEmptyState');
        const gridEl = $('fullCartContentGrid');
        if (!emptyEl || !gridEl) return;

        const empty = cart.length === 0;
        emptyEl.classList.toggle('d-none', !empty);
        gridEl.classList.toggle('d-none', empty);
        $('cartOfferBannerContainer')?.classList.toggle('d-none', empty);
        setText('headerCartCountBadge', empty ? '' : '(' + toBn(cart.length) + ')');
        if (empty) return;

        $('fullCartItemsTable').innerHTML = cart.map(itemHtml).join('');
        fitFormToCart(cart);
        setText('fullCartCountSummary', toBn(cart.reduce((n, i) => n + i.quantity, 0)) + ' কপি');
        calculate();
    }

    /** E-books alone: no address, area or gift wrap, and paid first. Any e-book: the buyer must be signed in. */
    function fitFormToCart(cart) {
        const ebooks = cart.filter(isEbook), digital = ebooks.length > 0 && ebooks.length === cart.length;
        document.querySelectorAll('.ct-side [data-needs-delivery]').forEach(el => el.classList.toggle('d-none', digital));
        const grocery = cart.some(i => i.type === 'grocery');
        document.querySelectorAll('[data-needs-grocery]').forEach(el => el.classList.toggle('d-none', !grocery));
        const address = $('ctAddress'), who = $('ctWhoTitle'), offer = $('cartOfferBannerContainer');
        if (address) address.required = !digital;
        if (who) who.textContent = digital ? 'আপনার তথ্য' : 'ডেলিভারি';
        if (offer) offer.style.display = digital ? 'none' : '';
        const gift = $('fullCartGiftToggle');
        if (digital && gift?.checked) { gift.checked = false; toggleGift(false); }

        const mustLogin = ebooks.length > 0 && !config.signedIn;
        $('ctEbookLogin')?.classList.toggle('d-none', !mustLogin);
        $('ctDropEbooks')?.classList.toggle('d-none', digital);
        document.querySelectorAll('[data-area-required]').forEach(r => { r.required = !digital; });
        const btn = $('fullCartSubmitBtn');
        if (btn) btn.classList.toggle('d-none', mustLogin);

        const payFirst = digital && cart.some(i => i.price > 0);
        const cod = document.querySelector('#fullCartCheckoutForm input[name="payment_method"][value="cod"]');
        if (cod && document.querySelector('#fullCartCheckoutForm input[name="payment_method"]:not([value="cod"])')) {
            cod.closest('.ct-opt').classList.toggle('d-none', payFirst);
            if (payFirst && cod.checked) { cod.checked = false; payPicked = false; }
        }
        autoPay(!digital || payFirst, payFirst);
    }

    /** Until the buyer picks: cash on delivery, or bKash when cash is off or the cart is paid first. */
    let payPicked = !!document.querySelector('#fullCartCheckoutForm[data-pay-picked]');
    function autoPay(needed, payFirst) {
        if (payPicked && needed) return;
        const all = [...document.querySelectorAll('#fullCartCheckoutForm input[name="payment_method"]')], of = v => all.find(r => r.value === v);
        const want = !needed ? null : (!payFirst && of('cod')) || of('bkash') || (all.length === 1 ? all[0] : null);
        all.forEach(r => { r.checked = r === want; });
        selectPayment(want ? want.value : null);
    }

    function changeQty(index, qty) {
        const cart = getCart();
        if (!cart[index]) return;
        if (qty <= 0) { removeItem(index); return; }
        cart[index].quantity = Math.min(99, qty);
        saveCart(cart);
    }

    function removeItem(index) {
        const cart = getCart();
        const [item] = cart.splice(index, 1);
        saveCart(cart);
        if (item) notice('“' + item.title + '” সরানো হয়েছে');
    }

    /* ---------------------------------------------------------------- totals */

    function calculate() {
        const cart = getCart();
        const subtotal = cart.reduce((sum, i) => sum + i.price * i.quantity, 0);
        const copies = cart.reduce((n, i) => n + i.quantity, 0);
        setText('fullCartSummaryItemCount', '(' + toBn(copies) + ' কপি)');

        const area = document.querySelector('input[name="area_radio"]:checked');
        const district = $('fullCartDistrictHidden');
        if (district) district.value = area ? area.value : (cart.length && cart.every(isEbook) ? 'outside' : '');

        let fee = area ? parseFloat(area.dataset.fee) || 0 : 0;
        const digitalOnly = cart.length > 0 && cart.every(isEbook);
        let freeDelivery = digitalOnly || (freeDeliveryLimit > 0 && subtotal - (appliedCoupon ? appliedCoupon.amount : 0) >= freeDeliveryLimit);

        let offerDiscount = 0;
        if (offer.enabled && subtotal >= offer.amount) {
            if (offer.type === 'free_delivery') freeDelivery = true;
            else if (offer.type === 'flat_discount') offerDiscount = Math.min(subtotal, offer.value);
            else if (offer.type === 'percent_discount') offerDiscount = Math.round(subtotal * offer.value / 100);
        }
        if (freeDelivery) fee = 0;

        // free delivery bar
        const bar = $('freeDeliveryProgressBar');
        if (bar && freeDeliveryLimit > 0) {
            const percent = freeDelivery ? 100 : Math.min(100, Math.round(subtotal / freeDeliveryLimit * 100));
            bar.style.width = percent + '%';
            bar.parentElement.setAttribute('aria-valuenow', percent);
            const msg = $('freeDeliveryMessage');
            if (msg) {
                msg.innerHTML = freeDelivery
                    ? '<strong class="text-success">ফ্রি ডেলিভারি পাচ্ছেন</strong>'
                    : `আর <strong>${taka(freeDeliveryLimit - subtotal)}</strong> কিনলে ডেলিভারি ফ্রি`;
            }
        }

        let couponDiscount = 0;
        if (appliedCoupon) {
            if (subtotal >= appliedCoupon.min_order) {
                couponDiscount = Math.min(subtotal, appliedCoupon.amount);   // the shop's answer follows and corrects it
            } else {
                const min = appliedCoupon.min_order;
                removeCoupon(true);
                notice('কুপনের জন্য অন্তত ' + taka(min) + ' কিনতে হবে', 'error');
            }
        }

        const gift = $('fullCartGiftToggle')?.checked ? giftWrapCharge : 0;
        let total = Math.max(0, subtotal - couponDiscount - offerDiscount) + fee + gift;
        let pointsDiscount = 0;

        // the shop's own answer for this very cart replaces the sums made here
        if (quote && quote.for === quoteKey()) {
            fee = quote.shipping; total = quote.total; pointsDiscount = quote.points.discount;
            offerDiscount = quote.offer; couponDiscount = quote.coupon && quote.coupon.ok ? quote.coupon.discount : couponDiscount;
        } else {
            askShop(cart);
        }
        const pointsRow = $('fullCartPointsRow');
        if (pointsRow) { pointsRow.classList.toggle('d-none', pointsDiscount <= 0); setText('fullCartPointsValue', '−' + taka(pointsDiscount)); }

        setText('fullCartSubtotal', taka(subtotal));
        const known = !!area || digitalOnly;                 // no area yet: the bill cannot say what delivery costs
        if (!known) total = Math.max(0, total - fee);
        setText('fullCartDeliveryFee', !known ? 'এলাকা বাছলে দেখাবে' : (fee === 0 ? 'ফ্রি' : taka(fee)));
        setText('fullCartTotal', known ? taka(total) : taka(total) + ' + ডেলিভারি');
        setText('fullCartMfsAmount', known ? taka(total) : 'মোট টাকা (আগে এলাকা বাছুন)');
        const hidden = $('fullCartItemsHidden');
        if (hidden) hidden.value = JSON.stringify(cart);

        const couponRow = $('fullCartCouponDiscountRow');
        if (couponRow) {
            couponRow.classList.toggle('d-none', couponDiscount <= 0);
            if (couponDiscount > 0) {
                setText('fullCartCouponDiscountValue', '−' + taka(couponDiscount));
                setText('couponDiscountRateLabel', appliedCoupon.type === 'percent' ? toBn(appliedCoupon.rate) + '%' : taka(appliedCoupon.amount));
            }
        }
        const offerRow = $('fullCartThresholdDiscountRow');
        if (offerRow) {
            offerRow.classList.toggle('d-none', offerDiscount <= 0);
            if (offerDiscount > 0) setText('fullCartThresholdDiscountValue', '−' + taka(offerDiscount));
        }
    }

    /* ---------------------------------------------------------------- the shop's answer */

    const ask = () => ({
        area: document.querySelector('input[name="area_radio"]:checked')?.value || 'outside',
        coupon_code: appliedCoupon ? appliedCoupon.code : null,
        gift: !!$('fullCartGiftToggle')?.checked,
        points: !!$('ctUsePoints')?.checked,
        phone: $('ctPhone')?.value || null,
        address: $('ctAddress')?.value || null,
    });
    let areaTouched = !!document.querySelector('input[name="area_radio"]:checked'), bad = [];
    const setArea = v => { const r = document.querySelector('input[name="area_radio"][value="' + v + '"]'); if (r) { r.checked = true; calculate(); } };
    const dropLines = indexes => { window.IdeaCart.drop(indexes); render(); };
    const quoteKey = () => JSON.stringify([getCart(), ask()]);

    function askShop(cart) {
        if (!window.IdeaCart || !cart.length) return;
        const key = quoteKey();
        window.IdeaCart.quote(cart, ask(), a => {
            if (key !== quoteKey()) return;
            quote = a;
            if (window.IdeaCart.applyPrices(a.changed)) {
                notice('কিছু পণ্যের দাম বদলেছে, নতুন দাম দেখানো হলো।');
                quote.for = quoteKey();
                render();
            } else {
                quote.for = key;
                calculate();
            }
            document.querySelectorAll('[data-note]').forEach(el => { el.classList.add('d-none'); el.closest('.ct-item').classList.remove('is-stopped'); });
            let fixed = false;
            const now = getCart();
            bad = a.problems.filter(p => p.drop).map(p => p.index);
            $('ctBad')?.classList.toggle('d-none', !bad.length || new Set(bad).size >= now.length);
            const picked = document.querySelector('input[name="area_radio"]:checked');
            if (a.area_guess && !areaTouched && picked?.value !== a.area_guess) { setArea(a.area_guess); }
            else window.IdeaCart.areaHint($('ctAreaHint'), a.area_guess, picked?.value, document.querySelector('input[name="area_radio"][value="' + a.area_guess + '"]')?.closest('.ct-opt').querySelector('.ct-opt__text').firstChild.textContent.trim(), () => setArea(a.area_guess));
            a.problems.forEach(p => {
                const el = document.querySelector('[data-note="' + p.index + '"]');
                if (el && !p.login) { el.textContent = p.message; el.classList.remove('d-none'); el.closest('.ct-item').classList.add('is-stopped'); }
                if (p.max > 0 && now[p.index] && now[p.index].quantity > p.max) { now[p.index].quantity = p.max; notice(p.message, 'error'); fixed = true; }
            });
            if (fixed) { saveCart(now); return; }
            if (a.coupon && !a.coupon.ok && appliedCoupon) { removeCoupon(); notice(a.coupon.message, 'error'); }
        });
    }

    /* ---------------------------------------------------------------- coupon */

    async function applyCoupon() {
        const input = $('couponCodeInput');
        const feedback = $('couponFeedbackMessage');
        const btn = $('btnApplyCoupon');
        const code = (input?.value || '').trim().toUpperCase();
        const fail = msg => { if (feedback) { feedback.textContent = msg; feedback.classList.remove('d-none'); } };

        if (!code) { fail('কুপন কোড লিখুন।'); return; }
        const subtotal = getCart().reduce((sum, i) => sum + i.price * i.quantity, 0);

        if (btn) { btn.disabled = true; btn.textContent = '…'; }
        try {
            const res = await fetch(config.couponUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ coupon_code: code, subtotal, items: getCart(), phone: $('ctPhone')?.value || null }),
                credentials: 'same-origin',
            });
            const body = await res.json().catch(() => ({}));
            if (!res.ok || !body.valid) { fail(body.message || 'কুপনটি সঠিক নয়।'); return; }

            appliedCoupon = { code: body.code, amount: body.discount_amount, type: body.discount_type, rate: body.discount_rate, min_order: 0 };
            const hidden = $('fullCartCouponHidden');
            if (hidden) hidden.value = body.code;
            feedback?.classList.add('d-none');
            $('couponInputContainer')?.classList.add('d-none');
            $('couponAppliedContainer')?.classList.remove('d-none');
            setText('appliedCouponCodeText', body.code);
            setText('appliedCouponDiscountBadge', (body.discount_type === 'percent' ? toBn(body.discount_rate) + '%' : taka(body.discount_amount)) + ' ছাড়');
            calculate();
        } catch (e) {
            fail('সার্ভারে পৌঁছানো যায়নি, আবার চেষ্টা করুন।');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'প্রয়োগ'; }
        }
    }

    function removeCoupon(silent) {
        appliedCoupon = null;
        const hidden = $('fullCartCouponHidden');
        if (hidden) hidden.value = '';
        const input = $('couponCodeInput');
        if (input) input.value = '';
        $('couponFeedbackMessage')?.classList.add('d-none');
        $('couponAppliedContainer')?.classList.add('d-none');
        $('couponInputContainer')?.classList.remove('d-none');
        if (silent !== true) calculate();
    }

    /* ---------------------------------------------------------------- payment & gift */

    function selectPayment(method) {
        const box = $('fullCartTrxBox');
        const trx = $('fullCartTrxId');
        const info = mfs[method];
        if (!box) return;
        box.classList.toggle('d-none', !info);
        if (trx) trx.required = !!info;
        if (info) {
            setText('fullCartMfsTitle', info.title);
            setText('fullCartMfsNumber', info.number);
        }
    }

    function toggleGift(on) {
        $('fullCartGiftFields')?.classList.toggle('d-none', !on);
        $('fullCartGiftWrapRow')?.classList.toggle('d-none', !on);
        document.querySelectorAll('#fullCartGiftFields [data-gift-required]').forEach(el => { el.required = on; });
        calculate();
    }

    function copyNumber() {
        const num = $('fullCartMfsNumber')?.textContent.trim();
        if (!num) return;
        (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(num) : Promise.reject())
            .then(() => notice('নম্বর কপি হয়েছে'))
            .catch(() => window.prompt('নম্বরটি কপি করুন:', num));
    }

    /* ---------------------------------------------------------------- wiring */

    window.renderFullCartPage = render;
    window.updateFullCartCalculations = calculate;

    document.addEventListener('DOMContentLoaded', () => {
        const list = $('fullCartItemsTable');
        list?.addEventListener('click', e => {
            const btn = e.target.closest('button');
            if (!btn) return;
            if (btn.dataset.remove !== undefined) { removeItem(+btn.dataset.remove); return; }
            if (btn.dataset.qty !== undefined) {
                const item = getCart()[+btn.dataset.index];
                if (item) changeQty(+btn.dataset.index, item.quantity + Number(btn.dataset.qty));
            }
        });
        list?.addEventListener('change', e => {
            if (e.target.matches('input[type="number"]')) changeQty(+e.target.dataset.index, Math.max(1, parseInt(e.target.value, 10) || 1));
        });

        document.querySelectorAll('input[name="area_radio"]').forEach(r => r.addEventListener('change', () => { areaTouched = true; calculate(); }));
        let typing;
        $('ctAddress')?.addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(calculate, 500); });
        $('ctDropBad')?.addEventListener('click', () => dropLines(bad));
        $('ctDropEbooks')?.addEventListener('click', () => dropLines(getCart().map((x, i) => isEbook(x) ? i : -1).filter(i => i >= 0)));
        document.querySelector('[data-area-better]')?.addEventListener('click', e => { areaTouched = true; setArea(e.target.dataset.areaBetter); $('ctAreaBetter').remove(); });
        document.querySelectorAll('#fullCartCheckoutForm input[name="payment_method"]').forEach(r => r.addEventListener('change', () => { payPicked = true; selectPayment(r.value); }));
        $('fullCartGiftToggle')?.addEventListener('change', e => toggleGift(e.target.checked));
        $('ctUsePoints')?.addEventListener('change', calculate);
        $('btnApplyCoupon')?.addEventListener('click', applyCoupon);
        $('couponCodeInput')?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); applyCoupon(); } });
        $('btnRemoveCoupon')?.addEventListener('click', () => removeCoupon());
        $('btnCopyMfs')?.addEventListener('click', copyNumber);
        $('btnClearCart')?.addEventListener('click', () => {
            if (!confirm('কার্টের সব পণ্য মুছে ফেলবেন?')) return;
            removeCoupon(true);
            saveCart([]);
        });

        const firstPay = document.querySelector('#fullCartCheckoutForm input[name="payment_method"]:checked');
        if (firstPay) selectPayment(firstPay.value);
        toggleGift(!!$('fullCartGiftToggle')?.checked);
        render();

        const form = $('fullCartCheckoutForm');
        form?.addEventListener('submit', e => {
            const cart = getCart();
            if (cart.length === 0) { e.preventDefault(); notice('কার্ট এখনো খালি।', 'error'); return; }
            const hidden = $('fullCartItemsHidden');
            if (hidden) hidden.value = JSON.stringify(cart);
            const btn = $('fullCartSubmitBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'অর্ডার হচ্ছে…'; }
        });
    });

    // coming back (browser back / bfcache) must not leave the order button stuck on "processing"
    window.addEventListener('pageshow', ev => {
        const btn = $('fullCartSubmitBtn');
        if (btn && ev.persisted) { btn.disabled = false; btn.textContent = 'অর্ডার নিশ্চিত করুন'; }
    });

    // another tab (or the cart drawer) changed the cart
    window.addEventListener('storage', ev => { if (ev.key === 'idea_cart') render(); });
})();

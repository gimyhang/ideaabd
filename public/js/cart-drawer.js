/* Cart drawer: list, totals, delivery fee and the quick order form (was inline in partials/cart-drawer.blade.php).
 * Loaded with defer; fees and addresses come from window.IDEA_CART, printed by the partial. */
// Cart Drawer JS Handlers
(function() {
    const C = window.IDEA_CART || {};
    const feeDhaka = (+C.feeDhaka || 0);
    const feeSub = (+C.feeSub || 0);
    const feeOutside = (+C.feeOutside || 0);
    const freeThreshold = (+C.freeThreshold || 0);

    function parsePrice(val) {
        if (typeof val === 'number') return isNaN(val) ? 0 : val;
        if (!val) return 0;
        const cleaned = String(val).replace(/[^0-9.]/g, '');
        const parsed = parseFloat(cleaned);
        return isNaN(parsed) ? 0 : parsed;
    }

    /** Same test as the checkout: an e-book is one copy, needs an account and no delivery. */
    const isEbook = item => String(item.id).indexOf('ebook_') === 0;
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function getSafeCart() {
        try {
            const raw = JSON.parse(localStorage.getItem('idea_cart') || '[]');
            if (!Array.isArray(raw)) return [];
            return raw.map(item => ({
                id: item.id,
                title: item.title || 'বই',
                price: parsePrice(item.price),
                image: item.image || '',
                quantity: isEbook(item) ? 1 : Math.max(1, parseInt(item.quantity || item.qty || 1, 10) || 1),
                type: item.type || '',
                format: item.format || (item.type ? '' : 'paperback')
            }));
        } catch(e) {
            return [];
        }
    }

    function saveSafeCart(cart) {
        try {
            localStorage.setItem('idea_cart', JSON.stringify(cart));
        } catch(e) {}
        if (typeof updateHeaderCartBadge === 'function') {
            updateHeaderCartBadge();
        }
        renderCartDrawer();
    }

    window.renderCartDrawer = function() {
        const cart = getSafeCart();
        const listEl = document.getElementById('drawerItemList');
        const emptyEl = document.getElementById('drawerEmptyState');
        const footerEl = document.getElementById('drawerFooterPanel');
        const countTextEl = document.getElementById('drawerItemCountText');

        if (!listEl || !emptyEl || !footerEl) return;

        const totalQty = cart.reduce((sum, item) => sum + item.quantity, 0);
        if (countTextEl) {
            countTextEl.textContent = (totalQty).toLocaleString('bn-BD') + ' টি পণ্য';
        }

        if (cart.length === 0) {
            listEl.innerHTML = '';
            emptyEl.classList.remove('d-none');
            footerEl.classList.add('d-none');
            return;
        }

        emptyEl.classList.add('d-none');
        footerEl.classList.remove('d-none');

        let html = '';
        cart.forEach((item, index) => {
            const qty = item.quantity;
            const price = item.price;
            const itemTotal = price * qty;
            const family = { electronics: 'গ্যাজেট', stationery: 'স্টেশনারি', appliance: 'যন্ত্রপাতি', grocery: 'গ্রোসারি' }[item.type];
            const imgSrc = item.image || (family ? '/assets/images/placeholder-product.svg' : '/images/default-book.png');
            let formatLabel = '';
            if (family) {
                formatLabel = family;
            } else if (isEbook(item)) {
                formatLabel = 'ই-বুক';
            } else if (item.format) {
                formatLabel = item.format === 'hardcover' ? 'হার্ডকভার' : 'পেপারব্যাক';
            } else {
                formatLabel = 'জেনুইন';
            }

            html += `
                <div class="p-2.5 bg-white border rounded-3 shadow-2xs d-flex align-items-center gap-2.5">
                    <img src="${esc(imgSrc)}" alt="${esc(item.title)}" class="rounded-2 object-fit-contain bg-light flex-shrink-0" style="width: 52px; height: 52px; border: 1px solid #eee;" onerror="this.onerror=null; this.src='/assets/images/placeholder-product.svg';">
                    <div class="flex-grow-1 min-w-0">
                        <h6 class="fw-bold text-dark mb-1 small text-truncate" title="${esc(item.title)}">${esc(item.title)}</h6>
                        <div class="d-flex align-items-center gap-1.5 mb-1.5 flex-wrap">
                            <span class="badge bg-light text-secondary border" style="font-size: 10px;">${formatLabel}</span>
                            <span class="text-muted small" style="font-size: 11px;">একক দাম: ৳${price.toLocaleString('bn-BD')}</span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between">
                            <div class="input-group input-group-sm border rounded-pill bg-light overflow-hidden ${isEbook(item) ? 'd-none' : ''}" style="width: 95px;">
                                <button class="btn btn-sm btn-light px-2 py-0" type="button" onclick="updateCartItemQty(${index}, -1)">
                                    <i class="fa-solid fa-minus" style="font-size: 9px;"></i>
                                </button>
                                <span class="form-control form-control-sm text-center border-0 bg-light p-0 fw-bold" style="font-size: 12px; line-height: 24px;">${qty}</span>
                                <button class="btn btn-sm btn-light px-2 py-0" type="button" onclick="updateCartItemQty(${index}, 1)">
                                    <i class="fa-solid fa-plus" style="font-size: 9px;"></i>
                                </button>
                            </div>
                            <div class="text-end">
                                <span class="text-primary fw-bold small d-block">৳${itemTotal.toLocaleString('bn-BD')}</span>
                                <span class="text-muted ${isEbook(item) ? 'd-none' : ''}" style="font-size: 10px;">(৳${price.toLocaleString('bn-BD')} × ${qty})</span>
                            </div>
                            <button type="button" class="btn btn-link text-danger p-0 text-decoration-none small" onclick="removeCartItem(${index})" title="মুছে ফেলুন">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });

        listEl.innerHTML = html;
        fitFormToCart(cart);
        updateDrawerTotals();
    };

    /** E-books alone: no address or area, paid first. Any e-book: the buyer must be signed in. */
    function fitFormToCart(cart) {
        const ebooks = cart.filter(isEbook), digital = ebooks.length > 0 && ebooks.length === cart.length;
        const mustLogin = ebooks.length > 0 && !C.signedIn;
        const show = (el, on) => { if (el) el.classList.toggle('d-none', !on); };
        document.querySelectorAll('#siteCartDrawer [data-needs-delivery]').forEach(el => show(el, !digital));
        const address = document.getElementById('drawerAddress');
        if (address) address.required = !digital;
        const grocery = cart.some(i => i.type === 'grocery');
        document.querySelectorAll('#siteCartDrawer [data-drawer-grocery]').forEach(el => { show(el, grocery); el.querySelectorAll('select').forEach(s => { s.disabled = !grocery; }); });
        show(document.querySelector('#drawerEbookLogin [data-drop-ebooks]'), !digital);
        const login = document.getElementById('drawerEbookLoginLink');
        if (login) login.href = C.login + '?redirect_to=' + encodeURIComponent(location.pathname + location.search);
        show(document.getElementById('drawerEbookLogin'), mustLogin);
        show(document.getElementById('drawerOrderActions'), !mustLogin);
        if (mustLogin) document.getElementById('drawerInlineCheckoutForm')?.classList.add('d-none');

        // e-books alone are paid first: no cash at the door
        const payFirst = digital && cart.some(i => i.price > 0);
        const cod = document.querySelector('#drawerPay input[value="cod"]');
        if (cod && document.querySelectorAll('#drawerPay input[type="radio"]').length > 1) {
            show(cod.closest('label'), !payFirst);
            if (payFirst && cod.checked) { cod.checked = false; payPicked = false; }
        }
        autoPay(!digital || payFirst, payFirst);
        show(document.getElementById('drawerPay'), !digital || payFirst);
        document.querySelectorAll('#drawerPay input[type="radio"]').forEach(r => { r.required = !digital || payFirst; });
        showWallet();
    }

    /** Until the buyer picks: cash on delivery, or bKash when cash is off or the cart is paid first. */
    let payPicked = false;
    function autoPay(needed, payFirst) {
        if (payPicked && needed) return;
        const all = [...document.querySelectorAll('#drawerPay input[type="radio"]')], of = v => all.find(r => r.value === v);
        const want = !needed ? null : (!payFirst && of('cod')) || of('bkash') || (all.length === 1 ? all[0] : null);
        all.forEach(r => { r.checked = r === want; });
    }

    /** A wallet was picked: its number, the sum to send and the TrxID box. */
    function showWallet() {
        const method = document.querySelector('#drawerPay input[name="payment_method"]:checked')?.value;
        const number = (C.wallets || {})[method], box = document.getElementById('drawerTrxInputBox'), trx = document.getElementById('drawerTrx');
        if (!box) return;
        box.classList.toggle('d-none', !number);
        if (trx) trx.required = !!number;
        if (!number) box.querySelectorAll('input').forEach(i => { i.value = ''; });
        document.getElementById('drawerMfsNumber').textContent = number || '';
        document.getElementById('drawerMfsAmount').textContent = document.getElementById('drawerTotalDisplay')?.textContent || '';
    }

    window.updateCartItemQty = function(index, delta) {
        let cart = getSafeCart();
        if (cart[index]) {
            let current = cart[index].quantity;
            let newQty = current + delta;
            if (newQty <= 0) {
                cart.splice(index, 1);
            } else {
                cart[index].quantity = Math.min(99, newQty);
            }
            saveSafeCart(cart);
        }
    };

    window.removeCartItem = function(index) {
        let cart = getSafeCart();
        cart.splice(index, 1);
        saveSafeCart(cart);
    };

    let drawerQuote = null;    // the shop's answer for this cart, area and coupon
    let coupon = '', areaTouched = false, bad = [];
    const tk = n => '৳' + (Math.round(n * 100) / 100).toLocaleString('bn-BD');
    const areaEl = () => document.getElementById('drawerDeliveryAreaSelect');
    const setArea = v => { const s = areaEl(); if (s) { s.value = v; updateDrawerTotals(); } };

    window.updateDrawerTotals = function() {
        const cart = getSafeCart(), set = (id, text) => { const el = document.getElementById(id); if (el) el.textContent = text; };
        const digital = cart.length > 0 && cart.every(isEbook), area = digital ? 'outside' : (areaEl()?.value || '');
        let subtotal = cart.reduce((sum, i) => sum + i.price * i.quantity, 0), off = 0;
        let fee = digital || (freeThreshold > 0 && subtotal >= freeThreshold) ? 0 : ({ dhaka: feeDhaka, dhaka_sub: feeSub, outside: feeOutside }[area] || 0);
        let total = subtotal + fee;
        const address = document.getElementById('drawerAddress')?.value || '';
        const key = JSON.stringify([cart, area, coupon, address]);
        if (drawerQuote && drawerQuote.for === key) {
            subtotal = drawerQuote.subtotal; fee = drawerQuote.shipping; total = drawerQuote.total; off = Math.max(0, subtotal + fee - total);
        } else if (window.IdeaCart && cart.length && document.getElementById('siteCartDrawer')?.classList.contains('show')) {
            window.IdeaCart.quote(cart, { area: area || 'outside', address, coupon_code: coupon || null, phone: document.getElementById('drawerPhone')?.value || null }, a => {
                if (window.IdeaCart.applyPrices(a.changed)) { window.siteNotice('কিছু পণ্যের দাম বদলেছে, নতুন দাম দেখানো হলো।'); renderCartDrawer(); return; }
                drawerQuote = Object.assign(a, { for: key });
                sayCoupon(a.coupon);
                const s = areaEl();
                if (s && a.area_guess && !areaTouched && s.value !== a.area_guess) s.value = a.area_guess;
                if (s) window.IdeaCart.areaHint(document.getElementById('drawerAreaHint'), a.area_guess, s.value, s.querySelector('option[value="' + a.area_guess + '"]')?.textContent, () => setArea(a.area_guess));
                bad = a.problems.filter(p => p.drop).map(p => p.index);
                const stop = a.problems.filter(p => !p.login), box = document.getElementById('drawerStockNote');
                if (box) {
                    box.querySelector('[data-text]').textContent = stop.map(p => p.message).join(' ');
                    box.classList.toggle('d-none', !stop.length);
                    document.getElementById('drawerDropBad')?.classList.toggle('d-none', !bad.length || new Set(bad).size >= cart.length);
                }
                updateDrawerTotals();
            });
        }
        // until the area is known the bill cannot say what delivery costs
        const known = area !== '' || fee === 0 && total === subtotal && freeThreshold > 0 && subtotal >= freeThreshold;
        if (!known) total = Math.max(0, subtotal - off);
        set('drawerSubtotalDisplay', tk(subtotal));
        set('drawerDeliveryFeeDisplay', !known ? 'এলাকা বাছলে দেখাবে' : (fee === 0 ? 'ফ্রি' : tk(fee)));
        set('drawerTotalDisplay', known ? tk(total) : tk(total) + ' + ডেলিভারি');
        set('drawerDiscountDisplay', '−' + tk(off));
        document.getElementById('drawerDiscountRow')?.classList.toggle('d-none', off < 0.5);
        set('drawerMfsAmount', known ? tk(total) : 'মোট টাকা (আগে এলাকা বাছুন)');
    };

    function sayCoupon(answer) {
        const say = document.getElementById('drawerCouponSay'), field = document.getElementById('drawerCouponCode');
        if (!say || !coupon) return;
        const ok = !!(answer && answer.ok);
        say.textContent = ok ? 'কুপন ' + answer.code + ': ' + tk(answer.discount) + ' ছাড়' : (answer?.message || 'কুপনটি চলছে না।');
        say.className = 'mt-1 ' + (ok ? 'text-success' : 'text-danger');
        if (field) field.value = ok ? answer.code : '';
        if (!ok) coupon = '';
    }
    window.toggleDrawerCheckoutForm = function() {
        const form = document.getElementById('drawerInlineCheckoutForm');
        const chevron = document.getElementById('drawerCheckoutChevron');
        if (form) {
            form.classList.toggle('d-none');
            if (chevron) {
                chevron.classList.toggle('fa-chevron-up');
                chevron.classList.toggle('fa-chevron-down');
            }
        }
    };

    // Remember who ordered on this phone: the next order is one tap
    const QUICK_KEY = 'idea_quick_customer';
    function restoreQuickCustomer() {
        try {
            const saved = JSON.parse(localStorage.getItem(QUICK_KEY) || 'null');
            if (!saved) return;
            const f = document.getElementById('drawerOrderForm');
            ['customer_phone', 'customer_address', 'customer_name'].forEach(n => {
                const el = f?.elements[n];
                if (el && !el.value && saved[n]) el.value = saved[n];
            });
        } catch (e) { /* storage blocked */ }
    }
    function rememberQuickCustomer(form) {
        try {
            localStorage.setItem(QUICK_KEY, JSON.stringify({
                customer_phone: form.elements['customer_phone']?.value || '',
                customer_address: form.elements['customer_address']?.value || '',
                customer_name: form.elements['customer_name']?.value || '',
            }));
        } catch (e) { /* storage blocked */ }
    }
    window.submitDrawerOrder = function(e) {
        e.preventDefault();
        const cart = getSafeCart();
        if (cart.length === 0) {
            window.siteNotice('কার্ট এখনো খালি।', 'error');
            return;
        }

        const form = document.getElementById('drawerOrderForm');
        const areaSelect = document.getElementById('drawerDeliveryAreaSelect');
        const districtInput = document.getElementById('drawerOrderDistrict');
        const cartItemsInput = document.getElementById('drawerCartItemsInput');
        const submitBtn = document.getElementById('drawerSubmitOrderBtn');

        const digitalOnly = cart.every(isEbook);
        if (areaSelect && !areaSelect.value && !digitalOnly) {
            areaSelect.classList.add('is-invalid');
            areaSelect.scrollIntoView({ behavior: 'smooth', block: 'center' });
            areaSelect.focus({ preventScroll: true });
            window.siteNotice('ডেলিভারির এলাকা বাছুন।', 'error');
            return;
        }
        if (districtInput && areaSelect) {
            districtInput.value = areaSelect.value || 'outside';
        }
        if (cartItemsInput) {
            cartItemsInput.value = JSON.stringify(cart);
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> অর্ডার প্রক্রিয়াধীন...';
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || form.querySelector('input[name="_token"]')?.value;
        const formData = new FormData(form);
        formData.set('prices_shown', '1');

        const errBox = document.getElementById('drawerOrderError');
        const resetBtn = () => {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fa-solid fa-circle-check"></i> <span>অর্ডার নিশ্চিত করুন</span>';
            }
        };
        const showError = (message, link) => {
            if (errBox) {
                errBox.textContent = message;
                if (link) {
                    const a = document.createElement(link.href ? 'a' : 'button');
                    if (link.href) { a.href = link.href; a.className = 'fw-bold'; }
                    else { a.type = 'button'; a.className = 'btn btn-sm btn-danger d-block mt-2'; a.addEventListener('click', link.act); }
                    a.textContent = ' ' + link.label;
                    errBox.appendChild(a);
                }
                errBox.classList.remove('d-none');
                errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else { window.siteNotice(message, 'error'); }
            resetBtn();
        };
        if (errBox) errBox.classList.add('d-none');

        fetch(C.checkout, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: formData,
            credentials: 'same-origin'
        })
        .then(async res => {
            let data = null;
            try { data = await res.json(); } catch (e) { /* HTML error page */ }

            if (res.ok && data && data.success) {
                rememberQuickCustomer(form);
                localStorage.removeItem('idea_cart');
                if (typeof updateHeaderCartBadge === 'function') updateHeaderCartBadge();
                const drawerEl = document.getElementById('siteCartDrawer');
                if (drawerEl) { bootstrap.Offcanvas.getInstance(drawerEl)?.hide(); }
                window.location.href = data.redirect || C.home;
                return;
            }
            if (res.status === 419) {
                showError('পেজের সেশন শেষ হয়ে গেছে। পেজটি রিফ্রেশ করে আবার অর্ডার করুন।', { href: location.href, label: 'রিফ্রেশ' });
            } else if (res.status === 422 && data && data.errors) {
                showError(Object.values(data.errors).flat().join(' '));       // e.g. the phone number is not valid
            } else if (res.status === 401 && data && data.login) {
                showError(data.message, { href: data.login + '?redirect_to=' + encodeURIComponent(location.pathname + location.search), label: 'লগইন করুন →' });
            } else if (res.status === 403 && data && data.message) {
                // signed in but not yet allowed to order (unverified phone / e-mail, awaiting approval)
                showError(data.message, data.requires_verification ? { href: C.account, label: 'যাচাই করুন →' } : null);
            } else if (data && data.message) {
                if (data.changed && window.IdeaCart) { window.IdeaCart.applyPrices(data.changed); renderCartDrawer(); }
                showError(data.message, data.area ? { label: 'এলাকা “' + data.area_label + '” করে দিন', act: () => { setArea(data.area); errBox.classList.add('d-none'); } } : null);
            } else {
                showError('অর্ডার সম্পন্ন করা যায়নি। ইন্টারনেট দেখে আবার চেষ্টা করুন, না হলে ' + C.phone + ' নম্বরে কল করুন।');
            }
        })
        .catch(err => {
            console.error('Order submission error:', err);
            showError('নেটওয়ার্ক সমস্যা হয়েছে। সংযোগ দেখে আবার চেষ্টা করুন।');
        });
    };

    // Open cart drawer helper
    window.openCartDrawer = function(opts) {
        renderCartDrawer();
        restoreQuickCustomer();
        const drawerEl = document.getElementById('siteCartDrawer');
        if (!drawerEl || typeof bootstrap === 'undefined' || !bootstrap.Offcanvas) {
            window.location.href = C.cart;      // no drawer available: the full cart page still takes the order
            return;
        }
        {
            const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(drawerEl);
            drawerEl.addEventListener('shown.bs.offcanvas', updateDrawerTotals, { once: true });   // now ask for today's prices
            offcanvas.show();
            // "Buy now": show the order form straight away instead of one more tap
            if (opts && opts.checkout) {
                const form = document.getElementById('drawerInlineCheckoutForm');
                if (form && form.classList.contains('d-none') && getSafeCart().length && (C.signedIn || !getSafeCart().some(isEbook))) toggleDrawerCheckoutForm();
            }
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        renderCartDrawer();
        
        const drawerEl = document.getElementById('siteCartDrawer');
        restoreQuickCustomer();
        const on = (id, type, fn) => document.getElementById(id)?.addEventListener(type, fn);
        on('drawerDeliveryAreaSelect', 'change', e => { areaTouched = true; e.target.classList.remove('is-invalid'); updateDrawerTotals(); });
        let typing;
        on('drawerAddress', 'input', () => { clearTimeout(typing); typing = setTimeout(updateDrawerTotals, 500); });
        on('drawerDropBad', 'click', () => { window.IdeaCart.drop(bad); renderCartDrawer(); window.renderFullCartPage?.(); });
        document.querySelector('#drawerEbookLogin [data-drop-ebooks]')?.addEventListener('click', () => {
            window.IdeaCart.drop(getSafeCart().map((x, i) => isEbook(x) ? i : -1).filter(i => i >= 0)); renderCartDrawer(); window.renderFullCartPage?.();
        });
        document.querySelectorAll('#drawerPay input[type="radio"]').forEach(r => r.addEventListener('change', () => { payPicked = true; showWallet(); }));
        on('drawerMfsCopy', 'click', () => {
            const n = document.getElementById('drawerMfsNumber').textContent;
            (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(n) : Promise.reject()).then(() => window.siteNotice('নম্বর কপি হয়েছে')).catch(() => window.prompt('নম্বরটি কপি করুন:', n));
        });
        const useCoupon = () => { coupon = (document.getElementById('drawerCouponInput').value || '').trim().toUpperCase(); document.getElementById('drawerCouponCode').value = ''; drawerQuote = null; if (coupon) updateDrawerTotals(); };
        on('drawerCouponBtn', 'click', useCoupon);
        on('drawerCouponInput', 'keydown', e => { if (e.key === 'Enter') { e.preventDefault(); useCoupon(); } });
        showWallet();
        if (drawerEl) {
            drawerEl.addEventListener('show.bs.offcanvas', renderCartDrawer);
        }
    });
})();

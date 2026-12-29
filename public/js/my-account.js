/**
 * My Account — sections, tabs and live bits (counters, profile meter, smooth editors).
 * No icon fonts: every state is shown with text, colour and motion.
 */

const SECTION_TITLES = {
    hub: 'অ্যাকাউন্ট ড্যাশবোর্ড',
    orders: 'অর্ডার ও ট্র্যাকিং',
    digitalServices: 'ই-বুক ও লাইব্রেরি',
    wishlist: 'পছন্দের তালিকা',
    addresses: 'ডেলিভারি ঠিকানা',
    loginSecurity: 'লগইন ও নিরাপত্তা',
    kyc: 'প্রোফাইল ও কেওয়াইসি',
    payments: 'ওয়ালেট ও রয়্যালটি',
    libraryGrant: 'পাঠাগার ও বই অনুদান',
    customerService: 'গ্রাহক সেবা ও সহায়তা'
};

const REDUCED_MOTION = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

/* ── Tabs ─────────────────────────────────────────────────────────────── */

function moveTabInk() {
    const track = document.querySelector('.acc-tabs-track');
    const ink = document.querySelector('.acc-tabs-ink');
    const active = document.querySelector('.acc-tab.is-active');
    if (!track || !ink || !active) return;
    ink.style.width = active.offsetWidth + 'px';
    ink.style.transform = 'translateX(' + active.offsetLeft + 'px)';
}

function syncNavDropdown(panelKey) {
    const key = SECTION_TITLES[panelKey] ? panelKey : 'hub';
    document.querySelectorAll('.acc-tab').forEach(function (tab) {
        const on = tab.dataset.panel === key;
        tab.classList.toggle('is-active', on);
        if (on) {
            tab.setAttribute('aria-current', 'page');
            const bar = document.getElementById('accTabs');
            if (bar) {
                const left = tab.offsetLeft - (bar.clientWidth - tab.offsetWidth) / 2;
                bar.scrollTo({ left: Math.max(0, left), behavior: REDUCED_MOTION || !document.documentElement.classList.contains('acc-ready') ? 'auto' : 'smooth' });
            }
        } else {
            tab.removeAttribute('aria-current');
        }
    });
    moveTabInk();
    document.title = SECTION_TITLES[key] + ' | My Account';
}

/* ── Sections ─────────────────────────────────────────────────────────── */

function showView(el) {
    if (!el) return;
    el.classList.remove('d-none');
    el.style.setProperty('display', 'block', 'important');
    el.classList.remove('acc-enter');
    void el.offsetWidth;                       // restart the entrance animation
    el.classList.add('acc-enter');
}

function hideView(el) {
    if (!el) return;
    el.classList.remove('active', 'acc-enter');
    el.style.setProperty('display', 'none', 'important');
}

function scrollToTabs() {
    const bar = document.getElementById('accTabs');
    const top = bar ? bar.getBoundingClientRect().top + window.scrollY - 90 : 0;
    if (window.scrollY > top) window.scrollTo({ top: Math.max(0, top), behavior: REDUCED_MOTION ? 'auto' : 'smooth' });
}

function openSectionPanel(panelKey, opts) {
    opts = opts || {};
    if (!panelKey || panelKey === 'hub') {
        closeAllPanels(opts);
        return;
    }
    const target = document.getElementById('panel_' + panelKey) || document.getElementById('panel-' + panelKey);
    if (!target) return;

    hideView(document.getElementById('mainAccountHubView'));
    document.querySelectorAll('.amz-subpage-panel, .amz-section-panel').forEach(function (panel) {
        if (panel !== target) hideView(panel);
    });
    target.classList.add('active');
    showView(target);
    if (!opts.silent) scrollToTabs();

    if (history.pushState && !opts.fromHistory) {
        const url = window.location.pathname + '?tab=' + panelKey;
        (opts.replace ? history.replaceState : history.pushState).call(history, { panel: panelKey }, '', url);
    }
    syncNavDropdown(panelKey);
}

function closeAllPanels(opts) {
    opts = opts || {};
    document.querySelectorAll('.amz-subpage-panel, .amz-section-panel').forEach(hideView);
    const hub = document.getElementById('mainAccountHubView');
    showView(hub);
    if (!opts.silent) scrollToTabs();
    if (history.pushState && !opts.fromHistory) {
        (opts.replace ? history.replaceState : history.pushState).call(history, { panel: 'hub' }, '', window.location.pathname);
    }
    syncNavDropdown('hub');
    runCounters(hub);
}

/* Opens the KYC section and takes the person straight to the missing field. */
const KYC_FIELD_FOR = {
    photo: 'avatar', address: 'district', bio: 'bio', nid: 'nid', payout: 'payout_account_details',
    house: 'publisher_name', shop: 'shop_name', license: 'trade_license',
    emergency: 'emergency_phone', guarantor: 'guarantor_phone'
};

function openKycField(key) {
    if (key === 'name' || key === 'mobile' || key === 'email') {
        openSectionPanel('loginSecurity');
        accToggle('editProfileBox', key === 'mobile' ? 'phone' : key, true);
        return;
    }
    openSectionPanel('kyc');
    const form = document.getElementById('kycForm');
    if (!form) return;
    let name = KYC_FIELD_FOR[key];
    if (key === 'license') {
        const role = (document.getElementById('kycRequestedRoleSelect') || {}).value;
        name = role === 'seller' ? 'seller_trade_license' : 'trade_license';
    }
    const field = name && form.querySelector('[name="' + name + '"]');
    if (!field) return;
    setTimeout(function () {
        field.scrollIntoView({ behavior: REDUCED_MOTION ? 'auto' : 'smooth', block: 'center' });
        field.focus({ preventScroll: true });
        field.classList.add('acc-flash-field');
        setTimeout(function () { field.classList.remove('acc-flash-field'); }, 1600);
    }, 260);
}

/* ── Smooth open/close editors ────────────────────────────────────────── */

function accToggle(id, focusName, forceOpen) {
    const box = document.getElementById(id);
    if (!box) return;
    const open = forceOpen === true ? true : !box.classList.contains('is-open');
    box.classList.toggle('is-open', open);
    if (!open) return;
    setTimeout(function () {
        box.scrollIntoView({ behavior: REDUCED_MOTION ? 'auto' : 'smooth', block: 'nearest' });
        const field = focusName ? box.querySelector('[name="' + focusName + '"]') : box.querySelector('input:not([type=hidden]):not([type=file]), textarea');
        if (field) field.focus({ preventScroll: true });
    }, 180);
}

function toggleAddressForm() {
    accToggle('amzAddressFormBox', 'district');
}

/* ── Count-up numbers ─────────────────────────────────────────────────── */

function runCounters(scope) {
    (scope || document).querySelectorAll('[data-count]').forEach(function (el) {
        const end = parseInt(el.dataset.count, 10) || 0;
        const prefix = el.dataset.prefix || '';
        if (REDUCED_MOTION || end === 0) { el.textContent = prefix + end.toLocaleString('en-US'); return; }
        const duration = 700, start = performance.now();
        (function frame(now) {
            const t = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - t, 3);
            el.textContent = prefix + Math.round(end * eased).toLocaleString('en-US');
            if (t < 1) requestAnimationFrame(frame);
        })(start);
    });
}

/* ── Live profile meter (mirrors App\Support\ProfileCompletion) ──────── */

const KYC_ROLE_ITEMS = {
    author: [['bio', 'বায়ো'], ['nid', 'NID'], ['payout', 'পেমেন্ট']],
    publisher: [['house', 'প্রকাশনী'], ['license', 'ট্রেড লাইসেন্স'], ['nid', 'NID'], ['payout', 'পেমেন্ট']],
    seller: [['shop', 'প্রতিষ্ঠান'], ['license', 'ট্রেড লাইসেন্স'], ['nid', 'NID']],
    buyer: []
};

function updateKycMeter() {
    const meter = document.getElementById('kycMeter');
    const form = document.getElementById('kycForm');
    if (!meter || !form) return;
    let server = {};
    try { server = JSON.parse(meter.dataset.server || '{}'); } catch (e) { server = {}; }

    const val = function (name) {
        const el = form.querySelector('[name="' + name + '"]');
        if (!el) return '';
        if (el.type === 'file') return el.files && el.files.length ? 'file' : '';
        return String(el.value || '').trim();
    };
    const role = (document.getElementById('kycRequestedRoleSelect') || {}).value || 'buyer';

    const sellerType = (form.querySelector('[name="seller_type"]:checked') || {}).value;
    const roleItems = role === 'seller' && sellerType === 'representative'
        ? [['emergency', 'জরুরি যোগাযোগ'], ['guarantor', 'জামিনদার'], ['nid', 'NID'], ['payout', 'পেমেন্ট']]
        : (KYC_ROLE_ITEMS[role] || []);

    const items = [
        ['photo', 'ছবি', !!server.photo || !!val('avatar')],
        ['name', 'নাম', !!server.name],
        ['mobile', 'মোবাইল', !!server.mobile],
        ['email', 'ইমেইল', !!server.email],
        ['address', 'ঠিকানা', !!val('district') && !!val('address')]
    ];
    roleItems.forEach(function (pair) {
        const key = pair[0];
        let done = false;
        if (key === 'bio') done = !!val('bio');
        if (key === 'nid') done = !!val('nid') || !!val('nid_file') || !!val('nid_back_file') || meter.dataset.nidFile === '1';
        if (key === 'payout') done = !!val('payout_account_details');
        if (key === 'house') done = !!val('publisher_name');
        if (key === 'emergency') done = !!val('emergency_phone');
        if (key === 'guarantor') done = !!val('guarantor_phone');
        if (key === 'shop') done = !!val('shop_name');
        if (key === 'license') done = !!val(role === 'seller' ? 'seller_trade_license' : 'trade_license');
        items.push([key, pair[1], done]);
    });

    const done = items.filter(function (i) { return i[2]; }).length;
    const percent = Math.floor(done / items.length * 100);
    const saved = parseInt(meter.dataset.saved, 10) || 0;

    document.getElementById('kycMeterValue').textContent = percent;
    document.getElementById('kycMeterFill').style.width = percent + '%';
    meter.classList.toggle('is-complete', percent >= 100);
    const hint = document.getElementById('kycMeterHint');
    if (hint) {
        hint.textContent = percent >= 100
            ? (percent > saved ? 'সংরক্ষণ করলেই ১০০% হবে' : 'সব তথ্য দেওয়া আছে')
            : (percent > saved ? 'সংরক্ষণ করলে ' + percent + '% হবে' : 'বাকি: ' + (items.length - done) + 'টি তথ্য');
    }

    const chips = document.getElementById('kycMeterChips');
    if (chips) {
        chips.innerHTML = items.map(function (i) {
            return '<button type="button" class="acc-chip ' + (i[2] ? 'is-done' : '') + '" data-missing="' + i[0] + '"' +
                (i[2] ? ' tabindex="-1" aria-label="' + i[1] + ' দেওয়া হয়েছে"' : '') + '>' + escapeHtml(i[1]) + '</button>';
        }).join('');
    }
}

/* ── Buttons: show progress while a form is being sent ────────────────── */

function wireFormButtons() {
    document.querySelectorAll('.amz-page-wrapper form').forEach(function (form) {
        if (form.id === 'amzLogoutForm') return;
        form.addEventListener('submit', function () {
            const btn = form.querySelector('button[type="submit"], .amz-btn-gold[type="submit"]');
            if (!btn) return;
            btn.classList.add('is-loading');
            setTimeout(function () { btn.disabled = true; }, 0);   // after the browser has taken the submit
        });
    });
}

/* ── Order detail modal ───────────────────────────────────────────────── */

function viewOrderModal(orderId) {
    const modalEl = document.getElementById('amzOrderDetailModal');
    if (!modalEl) return;

    const bsModal = window.bootstrap && window.bootstrap.Modal ? window.bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    const bodyEl = document.getElementById('amzOrderDetailModalBody');
    if (bodyEl) {
        bodyEl.innerHTML = '<div class="acc-skeleton"><span></span><span></span><span></span></div>';
    }
    if (bsModal) bsModal.show();

    fetch('/my-account/orders/' + encodeURIComponent(orderId), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
    })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!bodyEl) return;
            if (!data.success || !data.order) {
                bodyEl.innerHTML = '<div class="acc-flash is-bad mb-0">অর্ডার তথ্য পাওয়া যায়নি।</div>';
                return;
            }
            const o = data.order;
            const tone = o.status === 'delivered' ? 'ok' : (o.status === 'cancelled' || o.status === 'returned' ? 'bad' : (o.status === 'shipped' || o.status === 'confirmed' ? 'info' : 'wait'));
            const row = function (label, value, extra) {
                return value ? '<div class="acc-kv"><span>' + label + '</span><strong class="' + (extra || '') + '">' + escapeHtml(value) + '</strong></div>' : '';
            };
            const tk = function (n) { return '৳' + Number(n || 0).toLocaleString('bn-BD'); };
            const items = (o.items || []).map(function (i) {
                return '<div class="acc-media acc-soft-box mb-2"><div class="acc-cover">' +
                    (i.cover ? '<img src="' + escapeHtml(i.cover) + '" alt="">' : '<span>' + escapeHtml(String(i.title || 'ব').trim().charAt(0)) + '</span>') + '</div>' +
                    '<div class="min-w-0 flex-grow-1"><h6 class="acc-item-title">' + escapeHtml(i.title) + '</h6>' +
                    '<span class="acc-muted d-block">' + (i.format === 'hardcover' ? 'হার্ডকভার · ' : '') + Number(i.qty).toLocaleString('bn-BD') + 'টি' + (i.price !== null ? ' × ' + tk(i.price) : '') + '</span></div>' +
                    '<div class="text-end"><strong>' + (i.price !== null ? tk(i.price * i.qty) : '') + '</strong></div></div>';
            }).join('');
            const bill = row('পণ্যের দাম', tk(o.subtotal)) + (o.discount > 0 ? row('ছাড়', '−' + tk(o.discount)) : '') +
                row('ডেলিভারি', o.delivery_charge > 0 ? tk(o.delivery_charge) : 'ফ্রি') + (o.gift_wrap > 0 ? row('উপহার র‍্যাপিং', tk(o.gift_wrap)) : '') + row('মোট', tk(o.total_amount));

            bodyEl.innerHTML =
                '<div class="acc-modal-head">' +
                    '<div><h5 class="acc-card-title mb-0">অর্ডার #' + escapeHtml(o.order_number) + '</h5>' +
                    '<span class="acc-muted">' + escapeHtml(o.created_at) + '</span></div>' +
                    '<span class="acc-status is-' + tone + '">' + escapeHtml(o.status_label || o.status) + '</span>' +
                '</div>' +
                '<div class="acc-modal-grid">' +
                    '<div class="acc-soft-box"><span class="acc-eyebrow">প্রাপক</span>' +
                        '<strong class="d-block mt-1">' + escapeHtml(o.customer_name) + '</strong>' +
                        '<span class="acc-muted d-block">' + escapeHtml(o.customer_phone) + '</span>' +
                        '<span class="acc-muted d-block">' + escapeHtml(o.full_address) + '</span></div>' +
                    '<div class="acc-soft-box"><span class="acc-eyebrow">পেমেন্ট ও ডেলিভারি</span>' +
                        row('মাধ্যম', o.payment_method || 'Cash on Delivery') +
                        row('অবস্থা', o.payment_status || 'Pending') +
                        row('কুরিয়ার', o.courier_name) +
                        (o.tracking_code
                            ? '<div class="acc-kv"><span>ট্র্যাকিং কোড</span><strong class="font-monospace">' + escapeHtml(o.tracking_code) +
                              ' <button type="button" class="acc-copy-btn" onclick="accCopyText(\'' + escapeHtml(o.tracking_code) + '\', this)">কপি</button></strong></div>'
                            : '') +
                    '</div>' +
                '</div>' +
                items + '<div class="acc-soft-box mb-3">' + bill + '</div>' +
                (o.cancel_reason ? '<p class="acc-muted">বাতিলের কারণ: ' + escapeHtml(o.cancel_reason) + '</p>' : '') +
                '<div class="acc-actions justify-content-between">' +
                    '<a href="' + escapeHtml(o.track_url) + '" class="amz-btn-gold">লাইভ ট্র্যাক করুন</a>' +
                    '<button type="button" class="amz-btn-silver" data-bs-dismiss="modal">বন্ধ করুন</button>' +
                '</div>';
        })
        .catch(function () {
            if (bodyEl) bodyEl.innerHTML = '<div class="acc-flash is-bad mb-0">অর্ডার তথ্য লোড করা যায়নি। আবার চেষ্টা করুন।</div>';
        });
}

/* ── History & start-up ───────────────────────────────────────────────── */

window.addEventListener('popstate', function (e) {
    const tab = (e.state && e.state.panel) || new URLSearchParams(window.location.search).get('tab');
    if (tab && tab !== 'hub') openSectionPanel(tab, { fromHistory: true });
    else closeAllPanels({ fromHistory: true });
});

window.addEventListener('resize', function () { moveTabInk(); });

document.addEventListener('DOMContentLoaded', function () {
    const params = new URLSearchParams(window.location.search);
    const hash = window.location.hash.replace(/^#/, '');
    const hashTab = hash.startsWith('tab=') ? hash.slice(4) : (hash || null);
    const serverTab = document.querySelector('.acc-tab.is-active');
    const initialTab = params.get('tab') || hashTab || (serverTab ? serverTab.dataset.panel : null);

    if (initialTab && SECTION_TITLES[initialTab] && initialTab !== 'hub') {
        openSectionPanel(initialTab, { replace: true, silent: true });
    } else {
        syncNavDropdown('hub');
        runCounters(document.getElementById('mainAccountHubView'));
    }
    document.documentElement.classList.add('acc-ready');
    requestAnimationFrame(moveTabInk);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(moveTabInk);

    // arrow keys move between tabs
    const tabs = Array.prototype.slice.call(document.querySelectorAll('.acc-tab'));
    tabs.forEach(function (tab, i) {
        tab.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            e.preventDefault();
            const next = tabs[(i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
            next.focus();
            next.click();
        });
    });

    const kycRoleSelect = document.getElementById('kycRequestedRoleSelect');
    if (kycRoleSelect) toggleKycRoleFields(kycRoleSelect.value);

    const kycForm = document.getElementById('kycForm');
    if (kycForm) {
        kycForm.addEventListener('input', updateKycMeter);
        kycForm.addEventListener('change', updateKycMeter);
        updateKycMeter();
    }
    const chips = document.getElementById('kycMeterChips');
    if (chips) {
        chips.addEventListener('click', function (e) {
            const chip = e.target.closest('.acc-chip');
            if (chip && !chip.classList.contains('is-done')) openKycField(chip.dataset.missing);
        });
    }

    wireFormButtons();
});

/* ── KYC helpers ──────────────────────────────────────────────────────── */

function previewKycPhoto(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    if (file.size > 10 * 1024 * 1024) {
        alert('ছবির আকার ১০MB এর বেশি হতে পারবে না।');
        input.value = '';
        updateKycMeter();
        return;
    }
    const reader = new FileReader();
    reader.onload = function (e) {
        const preview = document.getElementById('kycAvatarPreview');
        const placeholder = document.getElementById('kycAvatarPlaceholder');
        if (preview) {
            preview.src = e.target.result;
            preview.classList.remove('d-none');
        }
        if (placeholder) placeholder.style.display = 'none';
    };
    reader.readAsDataURL(file);
}

function toggleKycRoleFields(role) {
    const r = (role || '').toLowerCase();
    [['kycAuthorFields', 'author'], ['kycPublisherFields', 'publisher'], ['kycSellerFields', 'seller']].forEach(function (pair) {
        const el = document.getElementById(pair[0]);
        if (!el) return;
        const show = r === pair[1];
        if (show && el.classList.contains('d-none')) {
            el.classList.remove('d-none');
            el.classList.remove('acc-enter');
            void el.offsetWidth;
            el.classList.add('acc-enter');
        } else if (!show) {
            el.classList.add('d-none');
        }
    });
    updateKycMeter();
}

function accTogglePass(btn) {
    const group = btn && btn.closest('.input-group');
    const input = group && group.querySelector('input');
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? 'লুকান' : 'দেখুন';
}

function accFilterEbooks(query) {
    const q = String(query || '').trim().toLowerCase();
    document.querySelectorAll('.acc-ebook-item').forEach(function (card) {
        const hay = (card.dataset.title || '').toLowerCase();
        card.style.display = !q || hay.indexOf(q) !== -1 ? '' : 'none';
    });
}

function accCopyText(text, btn) {
    if (!text) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
            if (btn) { btn.textContent = 'কপি হয়েছে'; setTimeout(function () { btn.textContent = 'কপি'; }, 1500); }
        });
    }
}

function accRemoveWishlist(e, form, itemId) {
    if (!window.fetch) return true;
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    if (btn) { btn.disabled = true; btn.classList.add('is-loading'); }
    fetch(form.action, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': (form.querySelector('input[name="_token"]') || {}).value || ''
        },
        credentials: 'same-origin'
    })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (!d || !d.success) { form.submit(); return; }
            const card = document.querySelector('[data-wishlist-card="' + itemId + '"]');
            if (card) card.remove();
            const pill = document.getElementById('wishlistCountPill');
            if (pill) pill.textContent = (d.remaining || 0) + 'টি বই';
            if ((d.remaining || 0) === 0) {
                const grid = document.getElementById('wishlistGrid');
                if (grid) {
                    grid.outerHTML = '<div class="acc-empty-box"><h5>পছন্দের তালিকা খালি</h5><a href="/books" class="amz-btn-gold">বই ব্রাউজ করুন</a></div>';
                }
            }
        })
        .catch(function () { form.submit(); });
    return false;
}

/* ── Buy an earlier order again ───────────────────────────────────────── */

document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-reorder]');
    if (!btn || !window.IdeaCart) return;
    window.IdeaCart.addAll(JSON.parse(btn.dataset.reorder));
    window.location.href = '/cart';          // today's price and stock are checked there
});

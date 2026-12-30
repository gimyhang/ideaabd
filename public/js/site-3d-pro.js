/* ==========================================================================
   SITE-3D-PRO — Kinetic 3D Graphics & Modern Notice Helper for Storefront & Portals
   Upgrades static icons in cards, headers, buttons, and empty states into
   lightweight animated 3D motifs without touching ID-bound or print icons.
   ========================================================================== */
(function () {
    'use strict';

    window.siteNotice = function (message, kind) {
        var text = String(message == null ? '' : message);
        if (window.Swal && window.SwalToast) {
            var type = /সফল|হয়েছে|হয়েছে|কপি|সেভ|success|saved|copied/i.test(text) ? 'success'
                : /ত্রুটি|ব্যর্থ|ভুল|পারেনি|সমস্যা|error|failed|invalid/i.test(text) ? 'error' : 'warning';
            window.SwalToast(kind || type, text);
            return;
        }
        var wrap = document.getElementById('site3dToastWrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'site3dToastWrap';
            wrap.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:2700;display:flex;flex-direction:column;gap:8px;max-width:340px;pointer-events:none;';
            document.body.appendChild(wrap);
        }
        var el = document.createElement('div');
        el.style.cssText = 'pointer-events:auto;padding:10px 14px;border-radius:12px;background:' + (kind === 'error' ? '#b42318' : 'linear-gradient(135deg,#0f172a,#1e3a8a)') + ';color:#fff;font-size:14px;font-weight:600;box-shadow:0 12px 28px rgba(15,23,42,.32);';
        el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
        el.textContent = text;
        wrap.appendChild(el);
        setTimeout(function () { el.remove(); }, kind === 'error' ? 5500 : 3200);
    };

    // Cards that lean toward the pointer (styles: css/site-depth.css → .dp-tilt).
    // Mouse/trackpad only, and never for people who asked for reduced motion.
    var TILT_SELECTOR = '.amz-bookshelf-item, .eb-card, .trust-card, .publisher-slide-card';
    var MAX_TILT = 7; // degrees
    var canTilt = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches
        && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function bindTilt(card) {
        if (card.dataset.dpTilt) return;
        card.dataset.dpTilt = '1';
        card.classList.add('dp-tilt');
        var frame = 0;
        card.addEventListener('pointermove', function (e) {
            if (e.pointerType !== 'mouse') return;
            var x = e.clientX, y = e.clientY;
            if (frame) return;
            frame = requestAnimationFrame(function () {
                frame = 0;
                var r = card.getBoundingClientRect();
                if (!r.width || !r.height) return;
                var px = (x - r.left) / r.width, py = (y - r.top) / r.height;
                card.style.setProperty('--tilt-y', ((px - 0.5) * 2 * MAX_TILT).toFixed(2) + 'deg');
                card.style.setProperty('--tilt-x', ((0.5 - py) * 2 * MAX_TILT).toFixed(2) + 'deg');
                card.style.setProperty('--glare-x', (px * 100).toFixed(1) + '%');
                card.style.setProperty('--glare-y', (py * 100).toFixed(1) + '%');
                card.classList.add('is-tilting');
            });
        });
        card.addEventListener('pointerleave', function () {
            if (frame) { cancelAnimationFrame(frame); frame = 0; }
            card.classList.remove('is-tilting');
        });
    }

    function tiltAll(scope) {
        if (!canTilt || !scope || document.body.classList.contains('adm-body-3d')) return;
        var cards = scope.querySelectorAll(TILT_SELECTOR);
        for (var i = 0; i < cards.length; i++) {
            if (!cards[i].closest('[data-no-3d]')) bindTilt(cards[i]);
        }
    }

    function upgrade(root) {
        var scope = root || document.body;
        if (!scope || document.body.classList.contains('adm-body-3d')) return;

        // 1. Card headers & section headings: keep real icons & animate subtly
        var hdrs = scope.querySelectorAll('.card-header i[class*="fa-"], h2 i[class*="fa-"], h3 i[class*="fa-"], h4 i[class*="fa-"], h5 i[class*="fa-"], h6 i[class*="fa-"]');
        for (var i = 0; i < hdrs.length; i++) {
            var h = hdrs[i];
            if (h.closest('button, a, .btn, table, nav, header, footer, [data-no-3d], .ui-3d-wave')) continue;
            h.classList.add('ui-3d-dyn-icon');
        }

        // 2. Buttons inside main content / portals: keep real semantic icons & animate on hover
        var btns = scope.querySelectorAll('main .btn i[class*="fa-"], .author-main .btn i[class*="fa-"], .publisher-shell .btn i[class*="fa-"]');
        for (var j = 0; j < btns.length; j++) {
            var b = btns[j];
            if (b.closest('[data-no-3d], .ui-3d-wave') || b.classList.contains('fa-spin')) continue;
            b.classList.add('ui-3d-dyn-icon');
        }
    }

    function run() {
        upgrade();
        tiltAll(document.body);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }
    ['shown.bs.tab', 'shown.bs.modal'].forEach(function (ev) {
        document.addEventListener(ev, run);
    });

    // Cards loaded later (sliders, "load more", search results) get the tilt too.
    if (canTilt && window.MutationObserver) {
        var pending = 0;
        new MutationObserver(function () {
            if (pending) return;
            pending = setTimeout(function () { pending = 0; tiltAll(document.body); }, 250);
        }).observe(document.documentElement, { childList: true, subtree: true });
    }
})();

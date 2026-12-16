/* ==========================================================================
   SITE-3D-PRO — Kinetic 3D Graphics & Modern Notice Helper for Storefront & Portals
   Upgrades static icons in cards, headers, buttons, and empty states into
   lightweight animated 3D motifs without touching ID-bound or print icons.
   ========================================================================== */
(function () {
    'use strict';

    window.siteNotice = function (message) {
        var text = String(message == null ? '' : message);
        if (window.Swal && window.SwalToast) {
            var type = /সফল|হয়েছে|হয়েছে|কপি|সেভ|success|saved|copied/i.test(text) ? 'success'
                : /ত্রুটি|ব্যর্থ|ভুল|পারেনি|সমস্যা|error|failed|invalid/i.test(text) ? 'error' : 'warning';
            window.SwalToast(type, text);
            return;
        }
        var wrap = document.getElementById('site3dToastWrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'site3dToastWrap';
            wrap.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:1090;display:flex;flex-direction:column;gap:8px;max-width:340px;pointer-events:none;';
            document.body.appendChild(wrap);
        }
        var el = document.createElement('div');
        el.style.cssText = 'pointer-events:auto;padding:10px 14px;border-radius:12px;background:linear-gradient(135deg,#0f172a,#1e3a8a);color:#fff;font-size:13px;font-weight:600;box-shadow:0 12px 28px rgba(15,23,42,.32);';
        el.textContent = text;
        wrap.appendChild(el);
        setTimeout(function () { el.remove(); }, 3200);
    };

    function makeWave() {
        var w = document.createElement('span');
        w.className = 'ui-3d-wave';
        w.setAttribute('aria-hidden', 'true');
        w.innerHTML = '<i></i><i></i><i></i>';
        return w;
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

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { upgrade(); });
    } else {
        upgrade();
    }
    ['shown.bs.tab', 'shown.bs.modal'].forEach(function (ev) {
        document.addEventListener(ev, function () { upgrade(); });
    });
})();

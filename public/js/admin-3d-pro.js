/* ==========================================================================
   ADMIN-3D-PRO — Kinetic 3D Graphics & Zero-Static-Icon Upgrader
   Automatically upgrades static FontAwesome icons in headers, KPIs, and
   empty states into live animated 3D motifs, and adds cohesive SVG sparklines
   to every KPI card across all admin pages.
   ========================================================================== */
(function () {
    'use strict';

    var SPARK_PATHS = [
        'M2 19 C12 19, 18 9, 28 12 C38 15, 46 4, 62 3',
        'M2 16 C14 18, 22 6, 34 10 C44 13, 52 5, 62 7',
        'M2 20 C14 13, 24 15, 34 8 C44 2, 54 10, 62 4',
        'M2 17 C12 11, 24 17, 36 9 C46 3, 54 7, 62 2'
    ];

    var KPI_SEL = [
        '.kpi', '.vr-kpi', '.sms-kpi', '.pay-kpi-card', '.aec-kpi-card',
        '.mr-kpi', '.pr-kpi', '.rm-kpi', '.tx-stat', '.sm-stat', '.seo-kpi',
        '.sec-kpi', '.adm-stat', '.bento-stat-card', '.pd-kpi', '.ps-stat',
        '.ib-kpi', '.md-kpi', '.op-stat', '.bl-stat', '.bk-kpi', '.bk-tile', '.ck-tile',
        '.iam-kpi', '.reg-kpi-card', '.stat-card', '.kpi-card', '.metric-card', '.summary-card'
    ].join(',');

    function makeSpark(idx) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'adm-3d-spark');
        svg.setAttribute('viewBox', '0 0 64 24');
        svg.setAttribute('aria-hidden', 'true');
        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', SPARK_PATHS[idx % SPARK_PATHS.length]);
        svg.appendChild(path);
        return svg;
    }

    function makeMotif(kind, small) {
        var wrap = document.createElement('span');
        wrap.className = 'adm-3d-motif' + (small ? ' adm-3d-motif--sm' : '');
        wrap.setAttribute('aria-hidden', 'true');
        if (kind === 'orb') {
            var orb = document.createElement('span');
            orb.className = 'adm-3d-orb';
            wrap.appendChild(orb);
        } else {
            var wave = document.createElement('span');
            wave.className = 'adm-3d-wave';
            wave.innerHTML = '<i></i><i></i><i></i>';
            wrap.appendChild(wave);
        }
        return wrap;
    }

    function upgradeKpis(root) {
        var cards = root.querySelectorAll(KPI_SEL);
        for (var i = 0; i < cards.length; i++) {
            var card = cards[i];
            if (card.dataset.adm3dKpi) continue;
            card.dataset.adm3dKpi = '1';
            if (!card.querySelector('svg')) {
                card.appendChild(makeSpark(i));
            }
        }
    }

    function upgradeStaticIcons(root) {
        // 1. Large empty-state icons: keep real icon inside 3D orb container with float animation
        var bigIcons = root.querySelectorAll(
            'i[class*="fa-2x"], i[class*="fa-3x"], i[class*="fa-4x"], i.fs-1[class*="fa-"], i.fs-2[class*="fa-"], ' +
            '.vr-empty > i[class*="fa-"], .bk-empty > i[class*="fa-"], .iam-empty > i[class*="fa-"], .empty-state i[class*="fa-"]'
        );
        for (var b = 0; b < bigIcons.length; b++) {
            var bi = bigIcons[b];
            if (bi.closest('button, a, .btn, table, .adm-3d-empty-orb, [data-no-3d]')) continue;
            bi.classList.add('adm-3d-dyn-icon', 'adm-3d-dyn-icon--hdr');
        }

        // 2. Flat .rounded-circle / .rounded-3 / .rounded-4 icon wrappers: keep real icon & upgrade wrapper to 3D gradient tile
        var circleIcons = root.querySelectorAll('.rounded-circle > i[class*="fa-"], .rounded-3 > i[class*="fa-"], .rounded-4 > i[class*="fa-"]');
        for (var c = 0; c < circleIcons.length; c++) {
            var ci = circleIcons[c];
            var parent = ci.parentElement;
            if (!parent || ci.closest('button, a, .btn, table, [data-no-3d]') || parent.children.length > 1 || (parent.textContent || '').trim() !== '') continue;
            parent.classList.add('adm-3d-circle-tile');
            ci.classList.add('adm-3d-dyn-icon', 'adm-3d-dyn-icon--hdr');
        }

        // 3. Tabs (.nav-tabs, .nav-pills, .sms-tabs): keep real icons & make them 3D kinetic
        var tabIcons = root.querySelectorAll('.nav-tabs .nav-link i[class*="fa-"], .nav-pills .nav-link i[class*="fa-"], .sms-tabs .nav-link i[class*="fa-"]');
        for (var t = 0; t < tabIcons.length; t++) {
            tabIcons[t].classList.add('adm-3d-dyn-icon');
        }

        // 4. Card headers, section titles, KPI icon boxes, hero banners & alerts
        var headerIcons = root.querySelectorAll(
            '.card-header i[class*="fa-"], .adm-card__head i[class*="fa-"], .vr-card__head i[class*="fa-"], ' +
            '.vr-sec__head i[class*="fa-"], .vr-kpi__ic i[class*="fa-"], .vr-storage__ic i[class*="fa-"], ' +
            '.sec-hero i[class*="fa-"], .bk-hero i[class*="fa-"], .ck-store-hero i[class*="fa-"], .aec-index-hero i[class*="fa-"], ' +
            '.sms-panel h6 i[class*="fa-"], .alert i[class*="fa-"], ' +
            'h1 i[class*="fa-"], h2 i[class*="fa-"], h4 i[class*="fa-"], h5 i[class*="fa-"], h6 i[class*="fa-"]'
        );
        for (var j = 0; j < headerIcons.length; j++) {
            var ic = headerIcons[j];
            if (ic.hasAttribute('id') || ic.closest('button, a, .btn, table, .adm-3d-motif, .adm-3d-wave, [data-no-3d]')) continue;
            ic.classList.add('adm-3d-dyn-icon', 'adm-3d-dyn-icon--hdr');
        }

        // 5. Buttons, links & dropdown items: keep real semantic icons & upgrade with 3D motion
        var btnIcons = root.querySelectorAll('button i[class*="fa-"], a.btn i[class*="fa-"], .btn i[class*="fa-"], .dropdown-item i[class*="fa-"]');
        for (var k = 0; k < btnIcons.length; k++) {
            var bi2 = btnIcons[k];
            if (bi2.closest('[data-no-3d], .adm-3d-wave, .adm-3d-motif') || bi2.classList.contains('fa-spin')) continue;
            bi2.classList.add('adm-3d-dyn-icon');
        }

        // 6. Table cells, labels, badges, spans & text: keep real icons & add subtle 3D depth
        var inlineIcons = root.querySelectorAll('i[class*="fa-"]');
        for (var m = 0; m < inlineIcons.length; m++) {
            var ii = inlineIcons[m];
            if (ii.closest('[data-no-3d], .adm-3d-wave, .adm-3d-motif, #heroSlidesContainer') || ii.classList.contains('fa-spin')) continue;
            ii.classList.add('adm-3d-dyn-icon');
        }
    }

    function injectSummaryGraphic(root) {
        if (root.querySelector('.adm-3d-summary-strip') || root.querySelector('canvas')) return;
        var kpis = root.querySelectorAll(KPI_SEL);
        if (kpis.length < 2) return;

        var grads = [
            'linear-gradient(90deg, #3b82f6, #60a5fa)',
            'linear-gradient(90deg, #10b981, #34d399)',
            'linear-gradient(90deg, #8b5cf6, #a78bfa)',
            'linear-gradient(90deg, #f59e0b, #fbbf24)',
            'linear-gradient(90deg, #ec4899, #f472b6)'
        ];
        var dots = ['#3b82f6', '#10b981', '#8b5cf6', '#f59e0b', '#ec4899'];
        var items = [];
        var total = 0;

        for (var i = 0; i < Math.min(kpis.length, 5); i++) {
            var el = kpis[i];
            var txt = (el.textContent || '').replace(/,/g, '');
            var numMatch = txt.match(/[\d.]+/);
            var val = numMatch ? parseFloat(numMatch[0]) : 0;
            var labelEl = el.querySelector('.small, .text-muted, [class*="__lb"], [class*="__label"], [class*="-label"], span');
            var label = labelEl ? (labelEl.textContent || '').trim().slice(0, 22) : ('Metric ' + (i + 1));
            if (val > 0) {
                total += val;
                items.push({ label: label, val: val, grad: grads[i % grads.length], dot: dots[i % dots.length] });
            }
        }
        if (!items.length || total <= 0) return;

        var strip = document.createElement('div');
        strip.className = 'adm-3d-summary-strip';

        var segs = items.map(function (it) {
            var pct = Math.max(4, Math.round((it.val / total) * 100));
            return '<div class="adm-3d-summary-seg" style="width:' + pct + '%;background:' + it.grad + '" title="' + it.label + ': ' + it.val + '"></div>';
        }).join('');

        var legend = items.map(function (it) {
            var pct = Math.round((it.val / total) * 100);
            return '<span><i style="background:' + it.dot + '"></i>' + it.label + ' (' + pct + '%)</span>';
        }).join('');

        strip.innerHTML =
            '<div class="adm-3d-summary-bar-wrap">' +
                '<div class="adm-3d-summary-head"><span>ভিজ্যুয়াল অনুপাত ও সারসংক্ষেপ</span><span class="text-muted">' + items.length + 'টি সূচক</span></div>' +
                '<div class="adm-3d-summary-track">' + segs + '</div>' +
                '<div class="adm-3d-summary-legend">' + legend + '</div>' +
            '</div>';

        var parentRow = kpis[0].parentElement;
        if (parentRow && parentRow.parentElement) {
            parentRow.insertAdjacentElement('afterend', strip);
        }
    }

    function ensureSvgGradient() {
        if (document.getElementById('adm3dGradDef')) return;
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('width', '0');
        svg.setAttribute('height', '0');
        svg.setAttribute('aria-hidden', 'true');
        svg.style.position = 'absolute';
        svg.innerHTML = '<defs id="adm3dGradDef"><linearGradient id="adm3dGrad" x1="0%" y1="0%" x2="100%" y2="0%">' +
            '<stop offset="0%" stop-color="#3b82f6"/><stop offset="50%" stop-color="#8b5cf6"/><stop offset="100%" stop-color="#10b981"/>' +
            '</linearGradient></defs>';
        document.body.appendChild(svg);
    }

    function wrapResponsiveTables(root) {
        var tables = root.querySelectorAll('table.table, table.cg-table, table.tx-table, table.iam-table');
        for (var i = 0; i < tables.length; i++) {
            var tbl = tables[i];
            if (tbl.closest('.table-responsive, .table-wrap, .table-card, .d-print-block, [data-no-3d]')) continue;
            var wrap = document.createElement('div');
            wrap.className = 'table-responsive';
            tbl.parentNode.insertBefore(wrap, tbl);
            wrap.appendChild(tbl);
        }
    }

    function run(root) {
        ensureSvgGradient();
        var scope = root || document.querySelector('.adm-content') || document.body;
        if (!scope) return;
        wrapResponsiveTables(scope);
        upgradeKpis(scope);
        injectSummaryGraphic(scope);
        upgradeStaticIcons(scope);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { run(); });
    } else {
        run();
    }

    ['shown.bs.tab', 'shown.bs.modal', 'shown.bs.collapse'].forEach(function (ev) {
        document.addEventListener(ev, function () { run(); });
    });
})();

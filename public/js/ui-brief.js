/*
 * Brief info for panels: a long help / description paragraph shows two lines, with an "আরও" chip that opens
 * the rest (and "কম" to fold it back). Nothing is removed, so no feature loses its explanation.
 * Runs inside elements marked [data-ui-brief] (admin content, portals, my-account).
 */
(function () {
    'use strict';

    var MIN_CHARS = 100;
    var CANDIDATES = 'p, .form-text, .card-text, .alert, small.text-muted, .small.text-muted, .text-muted.small, .help-text, .description, .lead';
    var SKIP_INSIDE = 'table, .table, form label, .modal-footer, .dropdown-menu, .ui-brief, [contenteditable], [data-no-brief], .adm-nav, nav, .breadcrumb, .btn, pre, code';

    function interactiveInside(el) {
        var nodes = el.querySelectorAll('a, button, input, select, textarea, form, iframe, canvas, img, svg, video');
        for (var i = 0; i < nodes.length; i++) {
            if (!nodes[i].classList.contains('btn-close')) return true;
        }
        return false;
    }

    function brief(el) {
        if (el.dataset.uiBriefDone || el.offsetParent === null) return;   // hidden: folded when it opens
        el.dataset.uiBriefDone = '1';
        if (el.closest(SKIP_INSIDE) && !el.matches('.alert')) return;
        if (el.matches('.alert') && el.closest('table, .modal-footer')) return;
        var text = (el.textContent || '').replace(/\s+/g, ' ').trim();
        if (text.length < MIN_CHARS || interactiveInside(el)) return;
        var cs = window.getComputedStyle(el);
        if (cs.display !== 'block' || cs.position === 'absolute' || cs.position === 'fixed') return;

        el.classList.add('ui-brief');
        if (el.scrollHeight <= el.clientHeight + 4) {   // already fits in two lines
            el.classList.remove('ui-brief');
            return;
        }
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ui-brief-toggle';
        btn.setAttribute('aria-expanded', 'false');
        btn.innerHTML = 'আরও <span aria-hidden="true">▾</span>';
        btn.addEventListener('click', function () {
            var open = el.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.innerHTML = open ? 'কম <span aria-hidden="true">▴</span>' : 'আরও <span aria-hidden="true">▾</span>';
        });
        el.insertAdjacentElement('afterend', btn);
    }

    function scan(root) {
        var scopes = root.matches && root.matches('[data-ui-brief]') ? [root] : root.querySelectorAll('[data-ui-brief]');
        Array.prototype.forEach.call(scopes, function (scope) {
            Array.prototype.forEach.call(scope.querySelectorAll(CANDIDATES), function (el) {
                if (el.offsetParent !== null) brief(el);
            });
        });
    }

    function start() {
        scan(document);
        // content that becomes visible later (tabs, collapses, modals) is folded when it opens
        ['shown.bs.tab', 'shown.bs.collapse', 'shown.bs.modal'].forEach(function (ev) {
            document.addEventListener(ev, function (e) {
                var host = e.target.closest('[data-ui-brief]') ? e.target.closest('[data-ui-brief]') : null;
                if (host) scan(host);
                var pane = document.querySelector((e.target.getAttribute('data-bs-target') || e.target.getAttribute('href') || '#__none').replace(/^[^#].*$/, '#__none'));
                if (pane && pane.closest('[data-ui-brief]')) {
                    Array.prototype.forEach.call(pane.querySelectorAll(CANDIDATES), brief);
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

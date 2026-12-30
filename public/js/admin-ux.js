/*
 * IdeaABD admin — UX enhancements (progressive; every feature is optional)
 * 1. Skip link + main landmark       5. Back-to-top button
 * 2. Top progress bar on navigation  6. Offline banner
 * 3. Submit-button loading state     7. Auto-dismiss success alerts
 * 4. Table scroll wrappers + shadows 8. [data-copy] clipboard buttons
 */
(function () {
    'use strict';
    var doc = document, body = doc.body;

    /* 1 ── Accessibility landmarks */
    var content = doc.querySelector('.adm-content');
    if (content) {
        if (!content.id) content.id = 'admMainContent';
        content.setAttribute('role', 'main');
        var skip = doc.createElement('a');
        skip.className = 'adm-skip-link';
        skip.href = '#' + content.id;
        skip.textContent = 'মূল কনটেন্টে যান';
        body.insertBefore(skip, body.firstChild);
    }

    /* 2 ── Progress bar */
    var bar = doc.createElement('div');
    bar.id = 'admProgress';
    body.appendChild(bar);
    var timer;
    function startProgress() {
        bar.classList.add('on'); bar.style.width = '25%';
        clearInterval(timer);
        timer = setInterval(function () {
            var w = parseFloat(bar.style.width) || 0;
            if (w < 90) bar.style.width = (w + (90 - w) * 0.12) + '%';
        }, 250);
    }
    function stopProgress() {
        clearInterval(timer); bar.style.width = '100%';
        setTimeout(function () { bar.classList.remove('on'); bar.style.width = '0'; }, 300);
    }
    doc.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) return;
        if (a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-bs-toggle') || a.hasAttribute('data-confirm') || a.getAttribute('onclick')) return;
        if (a.origin && a.origin !== location.origin) return;
        startProgress();
    });
    window.addEventListener('pageshow', function () { stopProgress(); resetLoading(); });

    /* 3 ── Submit loading state (prevents double submits) */
    function resetLoading() {
        doc.querySelectorAll('.btn.is-loading').forEach(function (b) {
            b.classList.remove('is-loading'); b.disabled = false;
            var s = b.querySelector('.adm-spin'); if (s) s.remove();
        });
    }
    doc.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM' || form.target === '_blank' || form.hasAttribute('data-no-loading')) return;
        var submitter = e.submitter;
        // Run after other handlers (confirm dialogs call preventDefault) have had their say
        setTimeout(function () {
            if (e.defaultPrevented) return;
            var btn = submitter || form.querySelector('button[type="submit"]');
            if (!btn || btn.tagName !== 'BUTTON' || btn.classList.contains('is-loading')) return;
            var spin = doc.createElement('span'); spin.className = 'adm-spin'; spin.setAttribute('aria-hidden', 'true');
            btn.insertBefore(spin, btn.firstChild);
            btn.classList.add('is-loading');
            startProgress();
            // Safety net: downloads or failed requests never reload the page
            setTimeout(function () { stopProgress(); resetLoading(); }, 15000);
        }, 0);
    });
    // Block repeat clicks while loading (pointer-events is CSS-only; Enter key still fires)
    doc.addEventListener('submit', function (e) {
        var b = e.submitter;
        if (b && b.classList && b.classList.contains('is-loading')) e.preventDefault();
    }, true);

    /* 4 ── Table scroll wrappers */
    function updateShadows(w) {
        w.classList.toggle('can-scroll-l', w.scrollLeft > 4);
        w.classList.toggle('can-scroll-r', w.scrollLeft + w.clientWidth < w.scrollWidth - 4);
    }
    function wrapTables() {
        doc.querySelectorAll('.adm-content table.table').forEach(function (t) {
            if (t.closest('.table-responsive, .adm-table-wrap, .modal, [data-no-wrap]')) return;
            var w = doc.createElement('div'); w.className = 'adm-table-wrap';
            t.parentNode.insertBefore(w, t); w.appendChild(t);
        });
        doc.querySelectorAll('.adm-table-wrap, .table-responsive').forEach(function (w) {
            if (w._admShadow) { updateShadows(w); return; }
            w._admShadow = true;
            w.addEventListener('scroll', function () { updateShadows(w); }, { passive: true });
            updateShadows(w);
        });
    }
    wrapTables();
    window.addEventListener('resize', wrapTables);
    window.addEventListener('load', wrapTables);

    /* 5 ── Back to top */
    var top = doc.createElement('button');
    top.id = 'admToTop'; top.type = 'button'; top.setAttribute('aria-label', 'উপরে যান');
    top.innerHTML = '<i class="fa-solid fa-arrow-up"></i>';
    body.appendChild(top);
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    var ticking = false;
    window.addEventListener('scroll', function () {
        if (ticking) return; ticking = true;
        requestAnimationFrame(function () { top.classList.toggle('show', window.scrollY > 500); ticking = false; });
    }, { passive: true });

    /* 6 ── Offline banner */
    var off = doc.createElement('div');
    off.id = 'admOffline'; off.setAttribute('role', 'status');
    off.innerHTML = '<i class="fa-solid fa-wifi me-2"></i>ইন্টারনেট সংযোগ নেই';
    body.appendChild(off);
    function net() { off.classList.toggle('show', !navigator.onLine); }
    window.addEventListener('online', net); window.addEventListener('offline', net); net();

    /* 7 ── Auto-dismiss success/info alerts */
    setTimeout(function () {
        doc.querySelectorAll('.adm-content > .alert-success:not(form):not([data-keep]), .adm-content > .alert-info:not(form):not([data-keep])').forEach(function (a) {
            if (window.bootstrap && bootstrap.Alert) { try { bootstrap.Alert.getOrCreateInstance(a).close(); } catch (e) { a.remove(); } }
            else a.remove();
        });
    }, 6000);

    /* 8 ── Copy to clipboard: <button data-copy="text"> or data-copy-target="#id" */
    doc.addEventListener('click', function (e) {
        var b = e.target.closest('[data-copy], [data-copy-target]');
        if (!b) return;
        var el = b.dataset.copyTarget ? doc.querySelector(b.dataset.copyTarget) : null;
        var text = b.dataset.copy || (el ? (el.value || el.textContent).trim() : '');
        if (!text) return;
        var done = function () { if (window.SwalToast) SwalToast('success', 'কপি হয়েছে'); };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done);
        else {
            var ta = doc.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
            body.appendChild(ta); ta.select(); try { doc.execCommand('copy'); done(); } catch (err) {} ta.remove();
        }
    });

    /* 9 ── Every field gets a name: its own label if one stands beside it, else the column heading or hint */
    var FIELD = 'input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=image]), select, textarea';
    var seq = 0;
    function words(el) { return el ? el.textContent.replace(/[*:：]/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 80) : ''; }
    function nameField(el) {
        if ((el.labels && el.labels.length) || el.title || el.hasAttribute('aria-label') || el.hasAttribute('aria-labelledby')) return;
        var box = el.parentElement, i, l;
        for (i = 0; box && i < 4 && !/^(TR|FORM|TBODY|BODY)$/.test(box.tagName); i++, box = box.parentElement) {
            if (box.querySelectorAll(FIELD).length > (el.type === 'radio' ? 0 : 1)) break;
            l = box.querySelector('label:not([for])');
            if (l && !l.querySelector(FIELD) && words(l)) {
                if (!el.id) el.id = 'fld-' + (++seq);
                l.htmlFor = el.id;
                return;
            }
        }
        var cell = el.closest('td'), head = '';
        if (cell) {
            var t = cell.closest('table'), row = t && t.tHead && t.tHead.rows[t.tHead.rows.length - 1];
            head = cell.dataset.label || words(row && row.cells[cell.cellIndex]);
        }
        var prev = el.closest('.input-group, .form-check, div'), before = prev && prev.previousElementSibling;
        var name = head || el.placeholder
            || (before && /^(LABEL|SPAN|SMALL|STRONG|B)$/.test(before.tagName) ? words(before) : '')
            || words(prev && prev.querySelector('.input-group-text, .form-check-label, label'))
            || (el.tagName === 'SELECT' && el.options.length ? words(el.options[0]) : '')
            || (el.type === 'checkbox' ? 'বেছে নিন' : (el.type === 'file' ? 'ফাইল বেছে নিন' : (el.type === 'color' ? 'রঙ' : (/date|month/.test(el.type) ? 'তারিখ' : 'তথ্য'))));
        el.setAttribute('aria-label', name);
    }
    function nameFields(root) { root.querySelectorAll(FIELD).forEach(nameField); }
    nameFields(doc);
    var due;
    new MutationObserver(function (list) {
        if (!list.some(function (m) { return m.addedNodes.length; })) return;
        clearTimeout(due);
        due = setTimeout(function () { nameFields(doc); }, 300);
    }).observe(body, { childList: true, subtree: true });

    /* 10 ── A box that acts as a button also answers Enter and Space */
    doc.addEventListener('keydown', function (e) {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('div[role=button][tabindex], div[role=link][tabindex]')) { e.preventDefault(); e.target.click(); }
    });

    /* 11 ── Phones: extra filters and long details wait behind one button (see css/admin-phone.css) */
    doc.querySelectorAll('[data-fold]').forEach(function (box, n) {
        var self = box.hasAttribute('data-fold-self'), first = self ? box : box.querySelector('.fold-x');
        if (!first) return;
        if (!box.id) box.id = 'fold' + n;
        var b = doc.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-outline-secondary fold-btn' + (self ? ' mb-3' : '');
        b.setAttribute('aria-expanded', 'false');
        b.setAttribute('aria-controls', box.id);
        b.innerHTML = '<span></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i>';
        b.firstChild.textContent = box.dataset.fold;
        // a dot tells that one of the hidden filters is in use
        var used = !self && box.tagName === 'FORM' && Array.prototype.some.call(box.querySelectorAll('.fold-x select, select.fold-x, .fold-x input[type=date]'), function (f) {
            return f.tagName === 'SELECT' ? !!f.value && f.selectedIndex > 0 && !/^(sort|per_page)$/.test(f.name) : !!f.value;
        });
        if (used) { b.classList.add('is-set'); b.title = 'এখানে একটি বাছাই চালু আছে'; }
        b.addEventListener('click', function () { b.setAttribute('aria-expanded', box.classList.toggle('is-open') ? 'true' : 'false'); });
        // filters: before the first hidden box; a list: after its last visible row
        if (self || box.tagName === 'FORM') first.parentNode.insertBefore(b, first); else box.appendChild(b);
    });

    /* 12 ── Date boxes show a Bangla date instead of mm/dd/yyyy */
    var MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    var native = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    function isDate(f) { return f.type === 'date' || f.type === 'month'; }
    function paintDate(f) {
        var v = native.get.call(f), p = v.split('-');
        f.classList.toggle('is-blank', !v);
        f.setAttribute('data-bn', v ? ((p[2] ? Number(p[2]) + ' ' : '') + MONTHS[p[1] - 1] + ' ' + p[0]).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) : (f.type === 'month' ? 'মাস বাছুন' : 'তারিখ বাছুন'));
    }
    function paintDates(root) { root.querySelectorAll('input[type=date], input[type=month]').forEach(paintDate); }
    if (native && native.set) {
        // scripts that fill a form set .value directly, which fires no event
        Object.defineProperty(HTMLInputElement.prototype, 'value', { configurable: true, enumerable: native.enumerable, get: native.get, set: function (v) { native.set.call(this, v); if (isDate(this)) paintDate(this); } });
        paintDates(doc);
        ['input', 'change', 'focusout'].forEach(function (ev) { doc.addEventListener(ev, function (e) { if (isDate(e.target)) paintDate(e.target); }); });
        doc.addEventListener('reset', function (e) { setTimeout(function () { paintDates(e.target); }, 0); });
        new MutationObserver(function (list) {
            list.forEach(function (m) { m.addedNodes.forEach(function (el) { if (el.nodeType === 1) { if (el.matches('input[type=date], input[type=month]')) paintDate(el); else paintDates(el); } }); });
        }).observe(body, { childList: true, subtree: true });
    }
})();

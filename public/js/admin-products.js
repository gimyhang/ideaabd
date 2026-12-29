/* Admin product list: ticks that survive paging, one change for many, quick edits in place, drag to order, barcode scan. */
(function () {
    'use strict';
    var page = document.getElementById('prPage');
    if (!page) return;
    var $ = function (id) { return document.getElementById(id); };
    var all = function (sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); };
    var bn = function (n) { return String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
    var latin = function (s) { return String(s).replace(/[০-৯]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.indexOf(d); }).replace(/[,৳\s]/g, ''); };
    var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || (document.querySelector('[name="_token"]') || {}).value;
    var say = function (m, bad) { if (window.adminNotice) window.adminNotice(m, bad ? 'error' : 'success'); else if (bad) alert(m); };
    var post = function (url, body) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.message || (r.status === 419 ? 'পাতাটি অনেকক্ষণ খোলা ছিল। একবার রিফ্রেশ করুন।' : 'সেভ হয়নি। আবার চেষ্টা করুন।')); return j; }); });
    };

    // ── cards or table ──
    var grid = $('prGrid'), table = $('prTableWrap');
    function view(v) {
        if (grid) grid.classList.toggle('d-none', v !== 'grid');
        if (table) table.classList.toggle('d-none', v !== 'table');
        all('.pr-view__btn').forEach(function (b) { b.classList.toggle('is-active', b.dataset.view === v); b.setAttribute('aria-pressed', b.dataset.view === v); });
        try { localStorage.setItem('pr-view', v); } catch (e) {}
    }
    var saved = null; try { saved = localStorage.getItem('pr-view'); } catch (e) {}
    view(saved === 'table' ? 'table' : 'grid');
    all('.pr-view__btn').forEach(function (b) { b.addEventListener('click', function () { view(b.dataset.view); }); });

    // ── ticks: kept while going from page to page, for this family only ──
    var bulk = $('prBulk'), KEY = 'pr-picked-' + page.dataset.type, picked = {}, every = false;
    try { if (page.hasAttribute('data-clear')) sessionStorage.removeItem(KEY); else picked = JSON.parse(sessionStorage.getItem(KEY) || '{}') || {}; } catch (e) {}
    var boxes = function () { return all('[data-pr-id]'); };
    function draw() {
        var n = Object.keys(picked).length;
        try { sessionStorage.setItem(KEY, JSON.stringify(picked)); } catch (e) {}
        boxes().forEach(function (b) { b.checked = every || !!picked[b.dataset.prId]; });
        var here = boxes(), full = here.length > 0 && here.every(function (b) { return b.checked; });
        all('[data-pr-all]').forEach(function (b) { b.checked = full; b.indeterminate = !full && here.some(function (x) { return x.checked; }); });
        if (!bulk) return;
        bulk.hidden = n === 0 && !every;
        $('prBulkCount').textContent = bn(every ? page.dataset.total : n);
        $('prAllFlag').disabled = !every;
        if ($('prBulkAll')) $('prBulkAll').hidden = every;
        $('prBulkCsv').hidden = $('prBulkLabels').hidden = every;
    }
    document.addEventListener('change', function (e) {
        var t = e.target;
        if (t.matches('[data-pr-id]')) { every = false; if (t.checked) picked[t.dataset.prId] = 1; else delete picked[t.dataset.prId]; draw(); }
        if (t.matches('[data-pr-all]')) { every = false; boxes().forEach(function (b) { if (t.checked) picked[b.dataset.prId] = 1; else delete picked[b.dataset.prId]; }); draw(); }
    });
    if (bulk) {
        var act = bulk.elements.action, num = $('prBulkNum'), cat = $('prBulkCat'), until = $('prBulkUntil');
        var ask = function () {
            var o = act.selectedOptions[0], q = o.dataset.ask || '';
            cat.hidden = cat.disabled = q !== 'cat';
            num.hidden = num.disabled = !q || q === 'cat';
            num.required = !num.disabled && !o.dataset.may; num.placeholder = q === 'cat' ? '' : q;
            until.hidden = until.disabled = !o.dataset.until;
        };
        act.addEventListener('change', function () { num.value = ''; ask(); }); ask();
        if ($('prBulkAll')) $('prBulkAll').addEventListener('click', function () { every = true; draw(); });
        $('prBulkNone').addEventListener('click', function () { picked = {}; every = false; draw(); });
        $('prBulkCsv').addEventListener('click', function () { location.href = this.dataset.href + '?type=' + page.dataset.type + '&ids=' + Object.keys(picked).join(','); });
        $('prBulkLabels').addEventListener('click', function () { window.open(this.dataset.href + '?ids=' + Object.keys(picked).slice(0, 200).join(','), '_blank', 'noopener'); });
        bulk.addEventListener('submit', function () {
            all('[name="ids[]"]', bulk).forEach(function (i) { i.remove(); });
            if (every) return;
            Object.keys(picked).forEach(function (id) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = id; bulk.appendChild(i); });
        });
    }
    draw();

    // ── price, stock and visibility right in the list ──
    function fresh(id, j) {
        var card = document.createElement('div'); card.innerHTML = j.card.trim();
        var row = document.createElement('tbody'); row.innerHTML = j.row.trim();
        all('[data-pr-item="' + id + '"]').forEach(function (el) { el.replaceWith(el.tagName === 'TR' ? row.firstElementChild : card.firstElementChild); });
        draw();
    }
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-quick-toggle]'), b = e.target.closest('.pr-edit');
        var item = (t || b) && (t || b).closest('[data-pr-item]');
        if (!item) return;
        var id = item.dataset.prItem, url = page.dataset.quick + '/' + id + '/quick';
        if (t) {
            t.disabled = true;
            post(url, { field: 'is_active' }).then(function (j) { fresh(id, j); }).catch(function (x) { t.disabled = false; say(x.message, true); });
            return;
        }
        var box = document.createElement('form'), input = document.createElement('input'), ok = document.createElement('button'), done = false;
        box.className = 'pr-quick'; input.className = 'form-control'; input.inputMode = 'decimal'; input.value = b.dataset.value;
        input.setAttribute('aria-label', b.dataset.quick === 'price' ? 'মূল দাম' : 'স্টক'); ok.className = 'btn btn-primary pr-act'; ok.textContent = 'সেভ';
        box.append(input, ok); b.hidden = true; b.after(box); input.focus(); input.select();
        var close = function () { if (done) return; done = true; box.remove(); b.hidden = false; };
        box.addEventListener('keydown', function (k) { if (k.key === 'Escape') { close(); b.focus(); } });
        box.addEventListener('focusout', function () { setTimeout(function () { if (!box.contains(document.activeElement) && !ok.disabled) close(); }, 150); });
        box.addEventListener('submit', function (s) {
            s.preventDefault();
            if (latin(input.value) === String(b.dataset.value)) return close();
            ok.disabled = true;
            post(url, { field: b.dataset.quick, value: input.value, was: b.dataset.quick === 'stock' ? b.dataset.value : null })
                .then(function (j) { done = true; fresh(id, j); say(j.message); })
                .catch(function (x) { ok.disabled = false; say(x.message, true); input.focus(); });
        });
    });

    // ── order: drag a card, or its arrows ──
    var sort = $('prSortBtn');
    if (sort && grid) sort.addEventListener('click', function () {
        if (grid.classList.contains('is-sorting')) {
            sort.disabled = true;
            post(page.dataset.order, { type: page.dataset.type, ids: all('.pr-card', grid).map(function (c) { return +c.dataset.prItem; }) })
                .then(function (j) { say(j.message); location.reload(); }).catch(function (x) { sort.disabled = false; say(x.message, true); });
            return;
        }
        view('grid'); grid.classList.add('is-sorting'); sort.textContent = 'ক্রম সেভ করুন'; sort.classList.replace('btn-outline-secondary', 'btn-primary');
        var held = null;
        all('.pr-card', grid).forEach(function (c) {
            c.draggable = true;
            var bar = document.createElement('div'); bar.className = 'pr-arrows';
            bar.innerHTML = '<button type="button" class="btn btn-primary pr-act" data-go="-1" aria-label="আগে নিন">◀</button><button type="button" class="btn btn-primary pr-act" data-go="1" aria-label="পরে নিন">▶</button>';
            c.appendChild(bar);
            c.addEventListener('dragstart', function (e) { held = c; e.dataTransfer.effectAllowed = 'move'; c.classList.add('is-held'); });
            c.addEventListener('dragend', function () { c.classList.remove('is-held'); held = null; });
            c.addEventListener('dragover', function (e) {
                if (!held || held === c) return;
                e.preventDefault();
                var r = c.getBoundingClientRect();
                grid.insertBefore(held, e.clientX > r.left + r.width / 2 ? c.nextSibling : c);
            });
        });
        grid.addEventListener('click', function (e) {
            var g = e.target.closest('[data-go]'), c = e.target.closest('.pr-card');
            if (!c) return;
            e.preventDefault();
            if (!g) return;
            if (g.dataset.go === '1' && c.nextElementSibling) grid.insertBefore(c.nextElementSibling, c); else if (g.dataset.go === '-1' && c.previousElementSibling) grid.insertBefore(c, c.previousElementSibling);
            g.focus();
        }, true);
    });

    // ── search and filters ──
    var form = $('prFilterForm'), input = $('prSearch'), more = $('prMore'), moreBtn = $('prMoreBtn');
    moreBtn.addEventListener('click', function () { more.hidden = !more.hidden; moreBtn.setAttribute('aria-expanded', !more.hidden); });
    form.addEventListener('submit', function () { all('input,select', form).forEach(function (i) { if (!i.value) i.disabled = true; }); });
    window.addEventListener('pageshow', function () { all('input,select', form).forEach(function (i) { i.disabled = false; }); });
    document.addEventListener('keydown', function (e) {
        var el = e.target, typing = el && (/^(input|textarea|select)$/i.test(el.tagName) || el.isContentEditable);
        if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey) { e.preventDefault(); input.focus(); input.select(); }
    });
    all('.pr-cats .is-active, .pr-chips .is-active').forEach(function (a) { a.parentNode.scrollLeft += a.getBoundingClientRect().left - a.parentNode.getBoundingClientRect().left - 40; });

    // ── camera as a barcode reader, where the browser has one ──
    var scan = $('prScan'), dlg = $('prScanBox');
    if (scan && 'BarcodeDetector' in window && navigator.mediaDevices && dlg.showModal) {
        scan.hidden = false;
        var stream = null, video = dlg.querySelector('video');
        var stop = function () { if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; };
        dlg.addEventListener('close', stop);
        dlg.querySelector('button').addEventListener('click', function () { dlg.close(); });
        scan.addEventListener('click', function () {
            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
                stream = s; video.srcObject = s; dlg.showModal();
                var reader = new window.BarcodeDetector();
                return video.play().then(function look() {
                    if (!stream) return;
                    reader.detect(video).then(function (codes) {
                        if (codes.length) { input.value = codes[0].rawValue; dlg.close(); form.requestSubmit(); } else setTimeout(look, 250);
                    }).catch(function () { setTimeout(look, 500); });
                });
            }).catch(function () { say('ক্যামেরা খোলা যায়নি। ব্রাউজারে ক্যামেরার অনুমতি দিন।', true); });
        });
    }
})();

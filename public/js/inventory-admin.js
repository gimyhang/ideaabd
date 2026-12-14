/* Inventory admin: book picker, transfer form, location modal. */
(function () {
    'use strict';
    var doc = document;
    var timers = new WeakMap();

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function bn(n) {
        return Number(n || 0).toLocaleString('en-US').replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; });
    }
    window.ivUtil = { esc: esc, bn: bn };

    function locationOf(pick) {
        var sel = pick.dataset.location && doc.querySelector(pick.dataset.location);
        return sel && sel.value ? sel.value : '';
    }
    function getJSON(url) {
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : []; });
    }

    // ── Book picker ──────────────────────────────────────────
    function search(pick) {
        var input = pick.querySelector('.iv-pick-input');
        var list = pick.querySelector('.iv-pick-list');
        var url = new URL(pick.dataset.url, location.origin);
        url.searchParams.set('q', input.value.trim());
        var loc = locationOf(pick);
        if (loc) url.searchParams.set('location_id', loc);
        if (loc && pick.dataset.stocked) url.searchParams.set('stocked', '1');
        var life = !!pick.closest('#lifeForm');

        getJSON(url).then(function (rows) {
            if (!rows.length) { list.innerHTML = '<div class="iv-pick-empty">কোনো বই পাওয়া যায়নি</div>'; list.hidden = false; return; }
            list.innerHTML = rows.map(function (b) {
                var note = life
                    ? 'প্রেসে ' + bn(b.press) + ' · বাঁধাইয়ে ' + bn(b.binder) + ' · স্টোরে ' + bn(b.stock)
                    : (b.here != null ? 'এখানে ' + bn(b.here) : 'মোট ' + bn(b.stock));
                return '<button type="button" class="iv-pick-item" data-id="' + b.id + '" data-title="' + esc(b.title) +
                    '" data-press="' + (b.press || 0) + '" data-binder="' + (b.binder || 0) + '" data-stock="' + b.stock +
                    '" data-here="' + (b.here == null ? '' : b.here) + '"><span>' + esc(b.title) + '</span><small>' + note + '</small></button>';
            }).join('');
            list.hidden = false;
        }).catch(function () { list.hidden = true; });
    }

    doc.addEventListener('input', function (e) {
        var input = e.target.closest && e.target.closest('.iv-pick-input');
        if (!input) return;
        var pick = input.closest('.iv-pick');
        pick.querySelector('.iv-pick-id').value = '';
        input.classList.remove('is-set');
        pick.dispatchEvent(new CustomEvent('iv:clear', { bubbles: true }));
        clearTimeout(timers.get(pick));
        timers.set(pick, setTimeout(function () { search(pick); }, 220));
    });

    doc.addEventListener('focusin', function (e) {
        var input = e.target.closest && e.target.closest('.iv-pick-input');
        if (input && !input.value) search(input.closest('.iv-pick'));
    });

    doc.addEventListener('click', function (e) {
        var item = e.target.closest && e.target.closest('.iv-pick-item');
        if (item) {
            var pick = item.closest('.iv-pick');
            var input = pick.querySelector('.iv-pick-input');
            var d = item.dataset;
            pick.querySelector('.iv-pick-id').value = d.id;
            input.value = d.title;
            input.classList.add('is-set');
            input.classList.remove('is-invalid');
            pick.querySelector('.iv-pick-list').hidden = true;
            pick.dispatchEvent(new CustomEvent('iv:pick', { bubbles: true, detail: {
                id: d.id, title: d.title, press: +d.press || 0, binder: +d.binder || 0, stock: +d.stock || 0,
                here: d.here === '' ? null : +d.here
            } }));
            return;
        }
        doc.querySelectorAll('.iv-pick-list').forEach(function (l) {
            if (!l.parentNode.contains(e.target)) l.hidden = true;
        });
    });

    // A form must not be submitted with a typed-but-unpicked book.
    doc.addEventListener('submit', function (e) {
        var bad = null;
        e.target.querySelectorAll('.iv-pick').forEach(function (p) {
            if (!bad && !p.querySelector('.iv-pick-id').value) bad = p.querySelector('.iv-pick-input');
        });
        if (bad) { e.preventDefault(); bad.focus(); bad.classList.add('is-invalid'); }
    }, true);

    // ── Dynamic rows ─────────────────────────────────────────
    var rowIndex = 0;
    function addRow(containerId) {
        var box = doc.getElementById(containerId);
        var tpl = doc.getElementById(box.dataset.template);
        var wrap = doc.createElement('div');
        wrap.innerHTML = tpl.innerHTML.replace(/__i__/g, String(rowIndex++)).trim();
        var row = wrap.firstElementChild;
        box.appendChild(row);
        return row;
    }
    doc.addEventListener('click', function (e) {
        var add = e.target.closest && e.target.closest('[data-iv-add]');
        if (add) { addRow(add.dataset.ivAdd).querySelector('input').focus(); return; }
        var rm = e.target.closest && e.target.closest('[data-iv-remove]');
        if (!rm) return;
        var row = rm.closest('.iv-row');
        if (row.parentNode.children.length > 1) {
            var box = row.parentNode;
            row.remove();
            box.dispatchEvent(new Event('iv:rows', { bubbles: true }));
        }
    });

    // ── Transfer form ────────────────────────────────────────
    function transferForm(form) {
        var from = form.querySelector('#trFrom');
        var to = form.querySelector('#trTo');
        var rows = form.querySelector('#trRows');
        if (!from || !to || !rows) return;
        var same = form.querySelector('#trSame');
        var total = form.querySelector('#trTotal');
        var submit = doc.getElementById('trSubmit');

        function setAvail(row, here) {
            var qty = row.querySelector('.iv-row-qty input');
            var tag = row.querySelector('.iv-avail');
            row.dataset.here = here == null ? '' : here;
            if (here == null) { tag.hidden = true; qty.removeAttribute('max'); return; }
            qty.max = String(Math.max(here, 0));
            tag.hidden = false;
            check(row);
        }
        function check(row) {
            var qty = row.querySelector('.iv-row-qty input');
            var tag = row.querySelector('.iv-avail');
            if (row.dataset.here === '' || row.dataset.here == null) return;
            var here = +row.dataset.here;
            var over = +qty.value > here;
            tag.textContent = here <= 0 ? 'এখানে নেই' : (over ? 'আছে মাত্র ' + bn(here) : 'আছে ' + bn(here));
            tag.classList.toggle('is-bad', over || here <= 0);
            qty.classList.toggle('is-invalid', over);
        }
        function paint() {
            var books = 0, copies = 0, bad = false;
            rows.querySelectorAll('.iv-row').forEach(function (r) {
                var q = +r.querySelector('.iv-row-qty input').value || 0;
                if (r.querySelector('.iv-pick-id').value) { books++; copies += q; }
                if (r.querySelector('.is-invalid')) bad = true;
            });
            var clash = from.value === to.value;
            same.hidden = !clash;
            total.textContent = books ? bn(books) + ' টি বই · ' + bn(copies) + ' কপি' : 'কোনো বই বাছা হয়নি';
            if (submit) submit.disabled = clash || bad;
        }
        function refreshAll() {
            var ids = [];
            rows.querySelectorAll('.iv-pick-id').forEach(function (i) { if (i.value) ids.push(i.value); });
            if (!ids.length) { paint(); return; }
            var url = new URL(rows.querySelector('.iv-pick').dataset.url, location.origin);
            url.searchParams.set('ids', ids.join(','));
            url.searchParams.set('location_id', from.value);
            getJSON(url).then(function (list) {
                var map = {};
                list.forEach(function (b) { map[b.id] = b.here; });
                rows.querySelectorAll('.iv-row').forEach(function (r) {
                    var id = r.querySelector('.iv-pick-id').value;
                    if (id) setAvail(r, map[id] == null ? 0 : map[id]);
                });
                paint();
            });
        }

        rows.addEventListener('iv:pick', function (e) {
            var row = e.target.closest('.iv-row');
            // Same book twice: keep one line and move the cursor to it.
            var dupe = null;
            rows.querySelectorAll('.iv-row').forEach(function (r) {
                if (r !== row && r.querySelector('.iv-pick-id').value === String(e.detail.id)) dupe = r;
            });
            if (dupe) {
                if (rows.children.length > 1) row.remove();
                var q = dupe.querySelector('.iv-row-qty input');
                q.focus(); q.select();
                paint();
                return;
            }
            setAvail(row, e.detail.here);
            var qty = row.querySelector('.iv-row-qty input');
            qty.focus();
            paint();
        });
        rows.addEventListener('iv:clear', function (e) { setAvail(e.target.closest('.iv-row'), null); paint(); });
        rows.addEventListener('input', function (e) {
            var row = e.target.closest('.iv-row');
            if (row && e.target.closest('.iv-row-qty')) { check(row); paint(); }
        });
        rows.addEventListener('iv:rows', paint);
        from.addEventListener('change', refreshAll);
        to.addEventListener('change', paint);
        form.querySelector('#trSwap').addEventListener('click', function () {
            var a = from.value;
            from.value = to.value;
            to.value = a;
            refreshAll();
        });
        // Enter in a quantity box adds the next line instead of submitting half a challan.
        rows.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || !e.target.closest('.iv-row-qty')) return;
            e.preventDefault();
            addRow('trRows').querySelector('.iv-pick-input').focus();
        });
        // Empty extra lines are dropped (before the picker check runs on submit).
        if (submit) submit.addEventListener('click', function () {
            rows.querySelectorAll('.iv-row').forEach(function (r) {
                var picked = r.querySelector('.iv-pick-id').value;
                var typed = r.querySelector('.iv-pick-input').value.trim();
                if (!picked && !typed && rows.children.length > 1) r.remove();
            });
        });

        addRow('trRows');
        paint();
    }

    // ── Location modal (create / edit) ───────────────────────
    function locationForm(form) {
        var codes = JSON.parse(form.dataset.codes || '{}');
        var central = form.querySelector('[data-central-only]');
        var title = doc.getElementById('locationTitle');

        function syncKind() {
            var type = (form.querySelector('[name=type]:checked') || {}).value || 'showroom';
            central.hidden = type !== 'warehouse';
            if (type !== 'warehouse') central.querySelector('input').checked = false;
            var code = form.elements.code;
            if (code.dataset.auto === '1') {
                code.placeholder = codes[type] || '';
                title.textContent = type === 'warehouse' ? 'নতুন গুদাম' : 'নতুন স্টল';
            }
        }
        form.addEventListener('change', function (e) { if (e.target.name === 'type') syncKind(); });

        doc.addEventListener('click', function (e) {
            var btn = e.target.closest && e.target.closest('[data-iv-location]');
            if (!btn) return;
            var d = JSON.parse(btn.dataset.ivLocation);
            form.reset();
            ['name', 'code', 'contact_person', 'phone', 'email', 'address'].forEach(function (k) {
                form.elements[k].value = d[k] == null ? '' : d[k];
            });
            form.querySelectorAll('[name=type]').forEach(function (r) { r.checked = r.value === (d.type || 'showroom'); });
            form.elements.is_central.checked = !!d.is_central;
            form.elements.is_active.checked = d.is_active !== false;
            form.elements.code.dataset.auto = d.id ? '0' : '1';
            form.action = d.id ? form.dataset.update + '/' + d.id : form.dataset.store;
            doc.getElementById('locationMethod').value = d.id ? 'PUT' : 'POST';
            if (d.id) title.textContent = 'লোকেশন সম্পাদনা';
            syncKind();
        });
    }

    doc.addEventListener('DOMContentLoaded', function () {
        var tr = doc.getElementById('trForm');
        if (tr) transferForm(tr);
        var loc = doc.getElementById('locationForm');
        if (loc) locationForm(loc);
        // ?to=… / ?from=… or a failed submit: open the form right away.
        var auto = doc.querySelector('.modal[data-iv-autoshow]');
        if (auto && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(auto).show();
    });
})();

// ── Stock grid: instant filters, auto-refresh, no full reload ─────────────
(function () {
    'use strict';
    var doc = document;
    doc.addEventListener('DOMContentLoaded', function () {
        var form = doc.getElementById('ivFilter');
        var live = doc.getElementById('ivLive');
        if (!form || !live) return;
        var stamp = doc.getElementById('ivUpdated');
        var exp = doc.getElementById('ivExport');
        var timer, ctrl;

        function query() {
            var p = new URLSearchParams(new FormData(form));
            Array.from(p.keys()).forEach(function (k) { if (!p.get(k)) p.delete(k); });
            var cur = new URLSearchParams(location.search);
            ['sort', 'dir'].forEach(function (k) { if (cur.get(k)) p.set(k, cur.get(k)); });
            return p.toString();
        }

        function load(qs, push) {
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            live.classList.add('is-loading');
            fetch(location.pathname + (qs ? '?' + qs : ''), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal })
                .then(function (r) { return r.ok ? r.text() : Promise.reject(); })
                .then(function (html) {
                    var next = new DOMParser().parseFromString(html, 'text/html').getElementById('ivLive');
                    if (next) live.innerHTML = next.innerHTML;
                    if (push) history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
                    if (exp) exp.href = form.dataset.export + (qs ? '?' + qs : '');
                    if (stamp) stamp.textContent = new Date().toLocaleTimeString();
                })
                .catch(function () {})
                .then(function () { live.classList.remove('is-loading'); });
        }

        form.addEventListener('submit', function (e) { e.preventDefault(); load(query(), true); });
        form.addEventListener('input', function (e) {
            clearTimeout(timer);
            timer = setTimeout(function () { load(query(), true); }, e.target.type === 'search' ? 300 : 0);
        });
        doc.addEventListener('click', function (e) {
            var a = e.target.closest('#ivLive .iv-sort, #ivLive .pagination a');
            if (!a) return;
            e.preventDefault();
            var u = new URL(a.href);
            history.replaceState(null, '', u.pathname + u.search);
            load(u.search.slice(1), false);
        });
        setInterval(function () { if (!doc.hidden) load(location.search.slice(1), false); }, 30000);
    });
})();

// ── Lifecycle entry modal: ছাপা → বাঁধাই → স্টোরে গ্রহণ, plus wastage at each stage ──────────
(function () {
    'use strict';
    var doc = document;
    var MODES = {
        printed:      { title: 'ছাপা', help: 'প্রেস থেকে ছাপা কপি এলো (বাঁধাই হয়নি)', vendor: 'প্রেসের নাম', show: ['date', 'batch', 'vendor'], cap: null },
        bound:        { title: 'বাঁধাই', help: 'প্রেসে থাকা ছাপা কপি থেকে বাঁধাই হলো — বাঁধাইখানায় আছে', vendor: 'বাঁধাইখানার নাম', show: ['date', 'batch', 'vendor'], cap: 'press' },
        received:     { title: 'স্টোরে গ্রহণ', help: 'বাঁধাইখানা থেকে বাঁধানো বই গুদামে এলো — বিক্রয়যোগ্য স্টকে যোগ হবে', vendor: 'কোন বাঁধাইখানা থেকে', show: ['date', 'batch', 'vendor', 'wh'], cap: 'binder' },
        press_waste:  { title: 'নষ্ট · প্রেসে', help: 'ছাপা কপি বাঁধাইয়ের আগেই নষ্ট/বাতিল', show: ['date'], cap: 'press', waste: true },
        binder_waste: { title: 'নষ্ট · বাঁধাইখানায়', help: 'বাঁধাইয়ের সময় বা বাঁধাইখানায় থাকা অবস্থায় নষ্ট', show: ['date'], cap: 'binder', waste: true },
        store_waste:  { title: 'নষ্ট · স্টোরে', help: 'গুদাম বা শোরুমে থাকা বই নষ্ট/হারানো — লোকেশনের স্টক থেকে কমবে', show: ['loc', 'reason'], cap: null, waste: true }
    };
    var bn = window.ivUtil.bn;
    var CAP_LABEL = { press: 'প্রেসে বাকি', binder: 'বাঁধাইখানায় আছে' };

    doc.addEventListener('DOMContentLoaded', function () {
        var form = doc.getElementById('lifeForm');
        var modal = doc.getElementById('lifeModal');
        if (!form || !modal) return;

        var stage = doc.getElementById('lifeStage');
        var qty = doc.getElementById('lifeQty');
        var maxEl = doc.getElementById('lifeMax');
        var hint = doc.getElementById('lifeHint');
        var seg = doc.getElementById('lifeWasteSeg');
        var preset = doc.getElementById('lifePreset');
        var book = preset ? { press: +preset.dataset.press, binder: +preset.dataset.binder, stock: +preset.dataset.stock } : null;
        var mode = 'printed';

        function paintHint() {
            if (!book) { hint.hidden = true; return; }
            hint.innerHTML = '<span>প্রেসে <b>' + bn(book.press) + '</b></span><span>বাঁধাইখানায় <b>' + bn(book.binder) + '</b></span><span>স্টোরে <b>' + bn(book.stock) + '</b></span>';
            hint.hidden = false;
        }

        function paintMax() {
            var cfg = MODES[mode];
            qty.removeAttribute('max');
            maxEl.hidden = true;
            maxEl.classList.remove('is-zero');
            if (!cfg.cap || !book) return;
            var room = book[cfg.cap];
            qty.max = String(Math.max(room, 0));
            maxEl.textContent = CAP_LABEL[cfg.cap] + ': সর্বোচ্চ ' + bn(room) + ' কপি';
            maxEl.classList.toggle('is-zero', room <= 0);
            maxEl.hidden = false;
        }

        function setMode(next) {
            if (!MODES[next]) next = 'printed';
            mode = next;
            var cfg = MODES[mode];
            stage.value = mode;
            form.action = mode === 'store_waste' ? form.dataset.wastage : form.dataset.production;
            doc.getElementById('lifeTitle').textContent = cfg.title;
            doc.getElementById('lifeHelp').textContent = cfg.help;
            if (cfg.vendor) doc.getElementById('lifeVendorLabel').textContent = cfg.vendor;
            stage.disabled = mode === 'store_waste';

            form.querySelectorAll('[data-field]').forEach(function (el) {
                var on = cfg.show.indexOf(el.dataset.field) > -1;
                if (el.matches('input, select')) { el.disabled = !on; return; }
                el.hidden = !on;
                el.querySelectorAll('input, select').forEach(function (i) { i.disabled = !on; });
            });

            form.querySelectorAll('.lc-step').forEach(function (b) {
                b.classList.toggle('is-active', cfg.waste ? b.hasAttribute('data-life-waste') : b.dataset.lifeMode === mode);
            });
            form.querySelectorAll('.lc-wasteseg .lc-chip').forEach(function (b) {
                b.classList.toggle('is-active', b.dataset.lifeMode === mode);
            });
            seg.hidden = !cfg.waste;
            paintMax();
        }

        form.addEventListener('click', function (e) {
            var b = e.target.closest('[data-life-mode]');
            if (!b) return;
            // The main "নষ্ট" step keeps the current waste place if one is already chosen.
            setMode(b.hasAttribute('data-life-waste') && MODES[mode].waste ? mode : b.dataset.lifeMode);
        });

        form.addEventListener('iv:pick', function (e) {
            book = e.detail;
            paintHint();
            paintMax();
            qty.focus();
        });

        modal.addEventListener('show.bs.modal', function (e) {
            var t = e.relatedTarget;
            if (!t) return;
            if (t.dataset.lifeBook && !preset) {
                var pick = form.querySelector('.iv-pick');
                pick.querySelector('.iv-pick-id').value = t.dataset.lifeBook;
                var input = pick.querySelector('.iv-pick-input');
                input.value = t.dataset.lifeTitle || '';
                input.classList.add('is-set');
                book = { press: +t.dataset.lifePress || 0, binder: +t.dataset.lifeBinder || 0, stock: +t.dataset.lifeStock || 0 };
                paintHint();
            }
            setMode(t.dataset.lifeMode || 'printed');
        });
        modal.addEventListener('shown.bs.modal', function () {
            var input = form.querySelector('.iv-pick-input');
            (input && !form.querySelector('.iv-pick-id').value ? input : qty).focus();
        });

        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            var cfg = MODES[mode];
            if (cfg.cap && book && +qty.value > book[cfg.cap]) {
                e.preventDefault();
                qty.classList.add('is-invalid');
                qty.focus();
                return;
            }
            qty.classList.remove('is-invalid');
            doc.getElementById('lifeSave').disabled = true;
        });
        qty.addEventListener('input', function () { qty.classList.remove('is-invalid'); });

        setMode('printed');
        if (book) paintHint();
    });
})();

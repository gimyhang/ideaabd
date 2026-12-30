/* Purchases › stationery / electronics entry form: item rows, product picker, live totals. */
(function () {
    'use strict';
    var doc = document;
    var form, rows, tpl, index = 0, timers = new WeakMap();

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(v) { return '৳' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function num(el) { return parseFloat(el && el.value) || 0; }

    function addRow() {
        var wrap = doc.createElement('div');
        wrap.innerHTML = tpl.innerHTML.replace(/__i__/g, String(index++)).trim();
        var row = wrap.firstElementChild;
        rows.appendChild(row);
        return row;
    }

    // The purchase form sits behind the "+ New purchase" button; open it when there is work in it.
    function openForm() {
        var wrap = doc.getElementById('piFormWrap');
        if (!wrap || wrap.classList.contains('show')) return;
        wrap.classList.add('show');
        var t = doc.getElementById('piFormToggle');
        if (t) { t.setAttribute('aria-expanded', 'true'); t.classList.remove('collapsed'); }
    }

    window.piOpenForm = openForm;

    // Category is only asked for items that will be created as new products.
    function syncCat(row) {
        var isNew = !row.querySelector('.pi-pid').value && row.querySelector('.pi-title').value.trim() !== '';
        var box = row.querySelector('.pi-cat');
        box.hidden = !isNew;
        row.querySelector('.pi-catsel').disabled = !isNew;
    }

    function recalc() {
        var sub = 0;
        rows.querySelectorAll('.pi-row').forEach(function (r) {
            var line = num(r.querySelector('.pi-qty')) * num(r.querySelector('.pi-cost'));
            r.querySelector('.pi-sum').textContent = money(line);
            sub += line;
        });
        var discount = Math.min(num(doc.getElementById('discount')), sub);
        var grand = Math.max(0, sub - discount);
        var paid = num(doc.getElementById('paid_amount'));
        doc.getElementById('tSub').textContent = money(sub);
        doc.getElementById('tGrand').textContent = money(grand);
        doc.getElementById('tDue').textContent = money(Math.max(0, grand - paid));

        var qty = 0, count = 0;
        rows.querySelectorAll('.pi-row').forEach(function (r) {
            var q = num(r.querySelector('.pi-qty'));
            if (q > 0) { qty += q; count++; }
        });
        doc.getElementById('tCount').textContent = count + ' · ' + qty;
        var st = doc.getElementById('tStatus');
        var state = grand > 0 && paid >= grand ? 'paid' : (paid > 0 ? 'partial' : 'credit');
        st.textContent = { paid: 'শোধ', partial: 'আংশিক', credit: 'বাকি' }[state];
        st.className = 'pi-status is-' + state;
    }

    // ── Draft autosave (this browser only) ───────────────────
    var DRAFT_KEY;
    function saveDraft() {
        try {
            var data = { f: {}, rows: [] };
            ['purchase_date', 'memo_no', 'due_date', 'vendor_name', 'vendor_phone', 'discount', 'paid_amount', 'payment_method', 'transaction_ref', 'notes'].forEach(function (id) {
                var el = doc.getElementById(id); if (el) data.f[id] = el.value;
            });
            rows.querySelectorAll('.pi-row').forEach(function (r) {
                data.rows.push({
                    pid: r.querySelector('.pi-pid').value, title: r.querySelector('.pi-title').value, label: r.querySelector('.pi-search').value,
                    qty: r.querySelector('.pi-qty').value, cost: r.querySelector('.pi-cost').value, sale: r.querySelector('.pi-sale').value
                });
            });
            var empty = !data.rows.some(function (r) { return r.label || r.qty; }) && !data.f.vendor_name;
            if (empty) localStorage.removeItem(DRAFT_KEY); else localStorage.setItem(DRAFT_KEY, JSON.stringify(data));
        } catch (e) {}
    }
    function restoreDraft() {
        try {
            var raw = localStorage.getItem(DRAFT_KEY);
            if (!raw) return false;
            var data = JSON.parse(raw);
            Object.keys(data.f).forEach(function (id) { var el = doc.getElementById(id); if (el && !el.value) el.value = data.f[id]; });
            var used = data.rows.filter(function (r) { return r.label || r.qty; });
            if (!used.length) return !!data.f.vendor_name;
            rows.innerHTML = '';
            used.forEach(function (d) {
                var r = addRow();
                r.querySelector('.pi-pid').value = d.pid; r.querySelector('.pi-title').value = d.title;
                var s = r.querySelector('.pi-search'); s.value = d.label; if (d.pid || d.title) s.classList.add('is-set');
                r.querySelector('.pi-qty').value = d.qty; r.querySelector('.pi-cost').value = d.cost; r.querySelector('.pi-sale').value = d.sale;
            });
            return true;
        } catch (e) { return false; }
    }

    function search(row) {
        var input = row.querySelector('.pi-search');
        var list = row.querySelector('.iv-pick-list');
        var url = new URL(form.dataset.products, location.origin);
        url.searchParams.set('q', input.value.trim());
        url.searchParams.set('type', form.dataset.type);
        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (items) {
                var html = items.map(function (p) {
                    return '<button type="button" class="iv-pick-item" data-id="' + p.id + '" data-title="' + esc(p.label || p.title) + '" data-price="' + p.price + '" data-cost="' + (p.last_cost == null ? '' : p.last_cost) + '"><span>' + esc(p.label || p.title) + (p.sku ? ' <em>' + esc(p.sku) + '</em>' : '') + '</span><small class="' + (p.stock <= 5 ? 'is-low' : '') + '">' + 'মজুদ ' + p.stock + (p.last_cost != null ? ', শেষ কেনা ' + money(p.last_cost) : '') + '</small></button>';
                }).join('');
                var typed = input.value.trim();
                var exact = items.some(function (p) { return p.title.trim().toLowerCase() === typed.toLowerCase(); });
                if (typed && !exact) {
                    html += '<button type="button" class="iv-pick-item" data-new="' + esc(typed) + '"><span>' + esc(typed) + '</span><small>নতুন পণ্য</small></button>';
                }
                list.innerHTML = html || '<div class="iv-pick-empty">পণ্যের নাম লিখুন</div>';
                list.hidden = false;
            })
            .catch(function () { list.hidden = true; });
    }

    function choose(btn) {
        var row = btn.closest('.pi-row');
        var input = row.querySelector('.pi-search');
        var hint = row.querySelector('.pi-hint');
        if (btn.dataset.new !== undefined) {
            row.querySelector('.pi-pid').value = '';
            row.querySelector('.pi-title').value = btn.dataset.new;
            input.value = btn.dataset.new;
            hint.textContent = 'নতুন পণ্য';
        } else {
            // Same product already on another line: add to that quantity instead of duplicating.
            var dup = Array.prototype.find.call(rows.querySelectorAll('.pi-row'), function (r) {
                return r !== row && r.querySelector('.pi-pid').value === btn.dataset.id;
            });
            if (dup) {
                var dq = dup.querySelector('.pi-qty');
                dq.value = (parseInt(dq.value, 10) || 0) + 1;
                if (rows.children.length > 1) row.remove();
                dq.focus();
                recalc();
                return;
            }
            row.querySelector('.pi-pid').value = btn.dataset.id;
            var cost = row.querySelector('.pi-cost');
            if (!cost.value && btn.dataset.cost) cost.value = btn.dataset.cost;
            row.querySelector('.pi-title').value = '';
            input.value = btn.dataset.title;
            var sale = row.querySelector('.pi-sale');
            if (!sale.value && btn.dataset.price) sale.value = btn.dataset.price;
            hint.textContent = btn.querySelector('small').textContent;
        }
        hint.hidden = false;
        syncCat(row);
        input.classList.add('is-set');
        row.querySelector('.iv-pick-list').hidden = true;
        row.querySelector('.pi-qty').focus();
    }

    doc.addEventListener('DOMContentLoaded', function () {
        form = doc.getElementById('itemPurchaseForm');
        if (!form) return;
        rows = doc.getElementById('rows');
        tpl = doc.getElementById('rowTpl');
        DRAFT_KEY = 'pi-draft-' + form.dataset.type;
        var restored = restoreDraft();
        if (!rows.children.length) addRow();
        if (restored) { doc.getElementById('draftNote').hidden = false; openForm(); }
        if (form.dataset.low) {
            var have = [].map.call(rows.querySelectorAll('.pi-pid'), function (i) { return i.value; });
            JSON.parse(form.dataset.low).forEach(function (p) {
                if (have.indexOf(String(p.id)) !== -1) return;
                var r = rows.lastElementChild;
                if (!r || r.querySelector('.pi-pid').value || r.querySelector('.pi-title').value) r = addRow();
                r.querySelector('.pi-pid').value = p.id; r.querySelector('.pi-search').value = p.title; r.querySelector('.pi-search').classList.add('is-set');
                r.querySelector('.pi-qty').value = p.qty; r.querySelector('.pi-cost').value = p.cost; r.querySelector('.pi-sale').value = p.price;
                r.querySelector('.pi-cat').hidden = true; r.querySelector('.pi-catsel').disabled = true;
            });
            openForm(); recalc();
        }

        doc.getElementById('addRow').addEventListener('click', addRow);
        doc.getElementById('draftClear').addEventListener('click', function (e) {
            e.preventDefault();
            try { localStorage.removeItem(DRAFT_KEY); } catch (x) {}
            location.reload();
        });
        doc.getElementById('payFull').addEventListener('click', function () {
            var sub = 0;
            rows.querySelectorAll('.pi-row').forEach(function (r) { sub += num(r.querySelector('.pi-qty')) * num(r.querySelector('.pi-cost')); });
            doc.getElementById('paid_amount').value = Math.max(0, sub - Math.min(num(doc.getElementById('discount')), sub)).toFixed(2);
            recalc(); saveDraft();
        });
        // Enter on the last field of the last line adds the next line.
        form.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || !e.target.classList.contains('pi-sale')) return;
            e.preventDefault();
            var row = e.target.closest('.pi-row');
            var next = row.nextElementSibling || addRow();
            next.querySelector('.pi-search').focus();
        });

        form.addEventListener('input', function (e) {
            var t = e.target;
            if (t.classList.contains('pi-search')) {
                var row = t.closest('.pi-row');
                row.querySelector('.pi-pid').value = '';
                row.querySelector('.pi-title').value = t.value.trim();
                t.classList.remove('is-set');
                row.querySelector('.pi-hint').hidden = true;
                syncCat(row);
                clearTimeout(timers.get(row));
                timers.set(row, setTimeout(function () { search(row); }, 220));
            }
            recalc();
            saveDraft();
        });

        form.addEventListener('focusin', function (e) {
            if (e.target.classList.contains('pi-search') && !e.target.value) search(e.target.closest('.pi-row'));
        });

        form.addEventListener('click', function (e) {
            var pick = e.target.closest('.iv-pick-item');
            if (pick) { choose(pick); recalc(); saveDraft(); return; }
            var del = e.target.closest('.pi-del');
            if (del && rows.children.length > 1) { del.closest('.pi-row').remove(); recalc(); saveDraft(); return; }
            rows.querySelectorAll('.iv-pick-list').forEach(function (l) { if (!l.parentNode.contains(e.target)) l.hidden = true; });
        });

        // Vendor phone follows a known vendor.
        var vendor = doc.getElementById('vendor_name');
        vendor.addEventListener('change', function () {
            var opt = Array.prototype.find.call(doc.querySelectorAll('#vendorList option'), function (o) { return o.value === vendor.value; });
            var phone = doc.getElementById('vendor_phone');
            if (opt && opt.dataset.phone && !phone.value) phone.value = opt.dataset.phone;
        });

        form.addEventListener('submit', function (e) {
            var bad = null;
            rows.querySelectorAll('.pi-row').forEach(function (r) {
                if (!bad && !r.querySelector('.pi-pid').value && !r.querySelector('.pi-title').value.trim()) bad = r.querySelector('.pi-search');
            });
            if (bad) { e.preventDefault(); bad.focus(); bad.classList.add('is-invalid'); return; }
            try { localStorage.removeItem(DRAFT_KEY); } catch (x) {}
            // Block double submits (a second click would book the purchase twice).
            form.querySelectorAll('.pi-submit button').forEach(function (b) { b.disabled = true; });
        });

        recalc();
    });
})();

// ── Stock list: instant filters, quiet refresh, "buy" into the form ──
(function () {
    'use strict';
    var doc = document;
    doc.addEventListener('DOMContentLoaded', function () {
        var box = doc.getElementById('piStock'), body = doc.getElementById('piStockBody'), filter = doc.getElementById('piStockFilter'), form = doc.getElementById('itemPurchaseForm');
        if (!box || !body || !filter) return;
        var el = filter.elements, timer, ctrl, page = +new URLSearchParams(location.search).get('page') || 1;

        function query() {
            var p = new URLSearchParams(new FormData(filter));
            Array.from(p.keys()).forEach(function (k) { if (!p.get(k)) p.delete(k); });
            return p;
        }
        // only the categories of the chosen kind
        function cats() {
            var type = el.type ? el.type.value : '';
            [].forEach.call(el.category_id.querySelectorAll('optgroup'), function (g) { g.hidden = g.disabled = !!type && g.querySelector('option').dataset.type !== type; });
            var o = el.category_id.selectedOptions[0];
            if (type && o && o.dataset.type && o.dataset.type !== type) el.category_id.value = '';
        }
        function marks() {
            var n = ['type', 'category_id', 'state', 'sort'].filter(function (k) { return el[k] && el[k].value; }).length;
            filter.querySelector('.sl-fold').textContent = 'ফিল্টার' + (n ? ' (' + String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) + ')' : '');
            filter.querySelector('[data-pi-reset]').hidden = !query().toString();
            doc.querySelectorAll('[data-pi-link]').forEach(function (a) { var p = query().toString(); a.href = a.href.split('?')[0] + '?' + (p ? p + '&' : '') + a.dataset.piLink; });
        }
        function load(quiet) {
            var p = query();
            if (page > 1) p.set('page', page);
            if (box.dataset.page) history.replaceState(null, '', box.dataset.page + (p.toString() ? '?' + p : ''));
            if (box.dataset.type) p.set('type', box.dataset.type);
            if (box.dataset.buy) p.set('buy', '1');
            if (ctrl) ctrl.abort();
            var mine = ctrl = new AbortController();
            marks();
            if (!quiet) body.classList.add('is-loading');
            fetch(box.dataset.url + '?' + p, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: mine.signal })
                .then(function (r) { return r.ok && !r.redirected ? r.text() : Promise.reject(); })
                .then(function (html) { if (!quiet || idle()) body.innerHTML = html; })
                .catch(function (e) { if (!quiet && !(e && e.name === 'AbortError')) (window.adminNotice || window.alert)('স্টক আনা গেল না। ইন্টারনেট দেখে আবার চেষ্টা করুন।'); })
                .then(function () { if (mine === ctrl) body.classList.remove('is-loading'); });
        }
        // nobody is in the middle of something in the list
        function idle() { return !doc.hidden && !body.querySelector('.show, details[open]') && !body.contains(doc.activeElement) && !doc.querySelector('.modal.show, .swal2-container'); }

        filter.addEventListener('submit', function (e) { e.preventDefault(); page = 1; clearTimeout(timer); load(); });
        filter.addEventListener('input', function (e) {
            page = 1;
            if (e.target === el.type) cats();
            clearTimeout(timer);
            timer = setTimeout(load, e.target.type === 'search' ? 350 : 0);
        });
        filter.querySelector('[data-pi-reset]').addEventListener('click', function () {
            [].forEach.call(el, function (i) { if (i.name) i.value = ''; });
            page = 1; cats(); load();
        });

        body.addEventListener('click', function (e) {
            var sum = e.target.closest('[data-pi-state]');
            if (sum) { e.preventDefault(); el.state.value = sum.dataset.piState; page = 1; load(); return; }
            var a = e.target.closest('.pagination a');
            if (a) {
                e.preventDefault();
                page = parseInt(new URL(a.href).searchParams.get('page'), 10) || 1;
                load(); box.scrollIntoView({ behavior: 'smooth' });
                return;
            }
            var buy = e.target.closest('.pi-buy');
            if (!buy || !form) return;
            if (window.piOpenForm) window.piOpenForm();
            var rows = doc.getElementById('rows');
            var list = Array.prototype.slice.call(rows.querySelectorAll('.pi-row'));
            var row = list.find(function (r) { return r.querySelector('.pi-pid').value === buy.dataset.id; });
            if (row) {
                var q = row.querySelector('.pi-qty');
                q.value = (parseInt(q.value, 10) || 0) + 1;
            } else {
                row = list.find(function (r) { return !r.querySelector('.pi-pid').value && !r.querySelector('.pi-title').value.trim(); });
                if (!row) { doc.getElementById('addRow').click(); row = rows.lastElementChild; }
                row.querySelector('.pi-pid').value = buy.dataset.id;
                row.querySelector('.pi-title').value = '';
                var s = row.querySelector('.pi-search');
                s.value = buy.dataset.title; s.classList.add('is-set');
                row.querySelector('.pi-sale').value = buy.dataset.price;
                if (!row.querySelector('.pi-cost').value) row.querySelector('.pi-cost').value = buy.dataset.cost || '';
                var h = row.querySelector('.pi-hint');
                h.textContent = 'মজুদ ' + buy.dataset.stock; h.hidden = false;
                row.querySelector('.pi-qty').value = 1;
                row.querySelector('.pi-cat').hidden = true;
                row.querySelector('.pi-catsel').disabled = true;
            }
            form.dispatchEvent(new Event('input', { bubbles: true }));
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            row.querySelector('.pi-qty').focus({ preventScroll: true });
        });

        cats(); marks();
        setInterval(function () { if (idle()) load(true); }, 60000);
    });
})();

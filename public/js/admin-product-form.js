/* Admin product form: date pickers (also on the stock page), pictures, live hints, and a save that never loses what was typed. */
(function () {
    'use strict';
    var all = function (sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); };
    var bn = function (n) { return String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
    var latin = function (s) { return String(s || '').replace(/[০-৯]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.indexOf(d); }).replace(/[,৳\s]/g, ''); };
    var num = function (el) { var v = el ? parseFloat(latin(el.value)) : NaN; return isFinite(v) ? v : 0; };
    var taka = function (v) { v = Math.round(v * 100) / 100; return '৳' + bn(v.toLocaleString('en-IN', { maximumFractionDigits: 2 })); };

    // ── dates ──
    all('[data-pick]').forEach(function (b) {
        var text = document.getElementById(b.dataset.pick), cal = b.nextElementSibling;
        b.addEventListener('click', function () {
            var m = latin(text.value).match(/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/);
            cal.value = m ? m[3] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[1]).slice(-2) : '';
            try { cal.showPicker(); } catch (e) { cal.focus(); cal.click(); }
        });
        cal.addEventListener('change', function () {
            var p = cal.value.split('-');
            text.value = p.length === 3 ? bn(p[2] + '/' + p[1] + '/' + p[0]) : '';
            text.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    var form = document.getElementById('pf');
    if (!form) return;
    var $ = function (id) { return document.getElementById(id); };
    var state = $('pfState'), dirty = false, busy = false;
    var touch = function () { if (!dirty) { dirty = true; state.textContent = 'বদল এখনো সেভ হয়নি।'; state.classList.add('is-dirty'); } };
    form.addEventListener('input', touch);
    form.addEventListener('change', touch);
    window.addEventListener('beforeunload', function (e) { if (dirty && !busy) { e.preventDefault(); e.returnValue = ''; } });

    // ── categories: find one, and show the boxes that belong to it ──
    var find = $('catFind');
    if (find) find.addEventListener('input', function (e) {
        e.stopPropagation();
        var q = find.value.trim().toLowerCase();
        all('#fCategory .pf-cat').forEach(function (l) { var i = l.querySelector('input'); l.hidden = q !== '' && !i.checked && i.dataset.words.indexOf(q) === -1; });
    });
    if (find) find.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var f = all('#fCategory .pf-cat').filter(function (l) { return !l.hidden && !l.querySelector('input').checked; })[0]; if (f) f.querySelector('input').click(); } });
    function extras() {
        var sel = form.querySelector('[name="category_id"]:checked'), words = sel ? sel.dataset.words : '';
        all('.pf-extra').forEach(function (g) {
            var on = words !== '' && g.dataset.keywords.split(',').some(function (k) { return words.indexOf(k.trim()) !== -1; });
            g.hidden = !on;
            if (on) g.querySelector('.pf-extra-name').textContent = sel.dataset.label;
            all('[data-name]', g).forEach(function (i) { if (on) i.name = i.dataset.name; else i.removeAttribute('name'); });
        });
    }
    all('[name="category_id"]').forEach(function (r) { r.addEventListener('change', extras); });
    extras();

    // ── free rows ──
    var rows = $('specRows');
    function addRow(k, v, before) {
        var d = document.createElement('div'); d.className = 'pf-row';
        d.innerHTML = '<input type="text" name="spec_keys[]" maxlength="80" class="form-control" placeholder="কীসের তথ্য" aria-label="তথ্যের নাম"><input type="text" name="spec_vals[]" maxlength="500" class="form-control" placeholder="কত বা কেমন" aria-label="তথ্য"><button type="button" class="pf-del" aria-label="সারিটি বাদ দিন">&times;</button>';
        d.children[0].value = k || ''; d.children[1].value = v || '';
        rows.insertBefore(d, before || null); (k ? d.children[1] : d.children[0]).focus();
        touch();
    }
    $('presetPills').addEventListener('click', function (e) { var b = e.target.closest('[data-preset]'); if (b) addRow(b.dataset.preset); });
    rows.addEventListener('click', function (e) {
        var b = e.target.closest('.pf-del'); if (!b) return;
        var r = b.parentNode, k = r.children[0].value, v = r.children[1].value, next = r.nextSibling;
        r.remove(); touch();
        if (!k && !v) return;
        var u = document.createElement('div'); u.className = 'pf-undo'; u.innerHTML = '<span></span><button type="button" class="btn btn-outline-secondary pr-act">ফিরিয়ে আনুন</button>';
        u.firstChild.textContent = '“' + (k || v) + '” বাদ গেছে।'; rows.after(u);
        u.lastChild.addEventListener('click', function () { addRow(k, v, next && next.parentNode === rows ? next : null); u.remove(); });
        setTimeout(function () { u.remove(); }, 12000);
    });
    all('[data-add-to]').forEach(function (w) { w.addEventListener('click', function (e) {
        if (e.target.tagName !== 'BUTTON') return;
        var i = $(w.dataset.addTo), n = (i.value.match(/[\d০-৯.]+/) || [''])[0];
        i.value = (n ? n + ' ' : '') + e.target.textContent; touch(); if (!n) { i.setSelectionRange(0, 0); i.focus(); }
    }); });

    // ── what the numbers mean ──
    var price = $('fPrice'), disc = $('fDisc'), cost = $('fCost'), amount = $('fAmount'), unit = $('fUnit');
    function hints() {
        var p = num(price), d = num(disc), c = num(cost), pays = d > 0 && d < p ? d : p, out = [], bad = false;
        if (d > 0 && d >= p) { out.push('ছাড়ের দাম মূল দামের চেয়ে কম হতে হবে।'); bad = true; }
        else if (d > 0) out.push(bn(Math.round((p - d) / p * 100)) + '% ছাড়, ক্রেতার বাঁচবে ' + taka(p - d) + '।');
        if (c > 0 && pays > 0) { if (pays >= c) out.push('প্রতিটিতে লাভ ' + taka(pays - c) + ' (' + bn(Math.round((pays - c) / pays * 100)) + '%)।'); else { out.push('প্রতিটিতে লোকসান ' + taka(c - pays) + '।'); bad = true; } }
        $('priceSay').textContent = out.join(' '); $('priceSay').className = 'pf-say' + (bad ? ' is-bad' : '');
        var per = { kg: [1, 'কেজি'], g: [1000, 'কেজি'], l: [1, 'লিটার'], ml: [1000, 'লিটার'], pcs: [1, 'পিস'], pack: [1, 'প্যাকেট'] }[unit.value], a = num(amount);
        $('unitHint').textContent = per && a > 0 && pays > 0 ? 'প্রতি ' + per[1] + ' ' + taka(pays * per[0] / a) : 'লিখলে দোকানে প্রতি কেজি বা লিটারের দামও দেখা যাবে।';
        $('wAvail').hidden = $('fState').value !== 'pre_order';
    }
    form.addEventListener('input', hints); form.addEventListener('change', hints); hints();

    // ── pictures: one row, the first is the cover ──
    var box = $('pfPics'), drop = $('pfDrop'), add = $('pfAdd'), MAX = 9, list = [];
    try { list = JSON.parse(form.dataset.pics || '[]'); } catch (e) {}
    var note = function (m) { if (window.adminNotice) window.adminNotice(m, 'error'); else alert(m); };
    function draw() {
        all('.pf-pic', box).forEach(function (e) { e.remove(); });
        list.forEach(function (p, i) {
            var d = document.createElement('div'); d.className = 'pf-pic' + (i ? '' : ' is-cover'); d.draggable = true;
            d.innerHTML = '<img alt=""><div class="pf-pic__acts"><button type="button" data-do="-1" aria-label="আগে নিন">◀</button><button type="button" data-do="1" aria-label="পরে নিন">▶</button><button type="button" data-do="x" aria-label="ছবিটি বাদ দিন">&times;</button></div>' + (i ? '<button type="button" class="pf-pic__main" data-do="0">মূল ছবি করুন</button>' : '<span class="pf-pic__main">মূল ছবি</span>');
            d.querySelector('img').src = p.src;
            d.addEventListener('click', function (e) {
                var b = e.target.closest('[data-do]'); if (!b) return;
                var w = b.dataset.do;
                if (w === 'x') list.splice(i, 1); else { var to = w === '0' ? 0 : i + (+w); if (to < 0 || to >= list.length) return; list.splice(to, 0, list.splice(i, 1)[0]); }
                draw(); touch();
            });
            d.addEventListener('dragstart', function (e) { e.dataTransfer.setData('text/plain', 'pic:' + i); e.dataTransfer.effectAllowed = 'move'; });
            d.addEventListener('dragover', function (e) { e.preventDefault(); });
            d.addEventListener('drop', function (e) { var m = (e.dataTransfer.getData('text/plain') || '').match(/^pic:(\d+)$/); if (!m) return; e.preventDefault(); e.stopPropagation(); list.splice(i, 0, list.splice(+m[1], 1)[0]); draw(); touch(); });
            box.insertBefore(d, drop);
        });
        drop.hidden = list.length >= MAX;
    }
    // a phone photo of 5 MB becomes a few hundred KB before it is sent
    function shrink(file) {
        return new Promise(function (ok, no) {
            var url = URL.createObjectURL(file), img = new Image();
            img.onerror = function () { URL.revokeObjectURL(url); no(new Error('“' + file.name + '” খোলা যায়নি। JPG, PNG বা WebP ছবি দিন।')); };
            img.onload = function () {
                var w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, 1600 / Math.max(w, h));
                if (k === 1 && file.size < 900000) return ok({ file: file, src: url });
                var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
                var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
                c.toBlob(function (b) { ok(b ? { file: new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }), src: url } : { file: file, src: url }); }, 'image/jpeg', 0.88);
            };
            img.src = url;
        });
    }
    function take(files) {
        files = [].slice.call(files);
        if (list.length + files.length > MAX) { note('মোট ' + bn(MAX) + 'টি ছবি রাখা যায়। বাড়তিগুলো নেওয়া হয়নি।'); files = files.slice(0, Math.max(0, MAX - list.length)); }
        files.reduce(function (p, f) { return p.then(function () { return shrink(f).then(function (x) { list.push(x); }).catch(function (e) { note(e.message); }); }); }, Promise.resolve()).then(function () { draw(); touch(); });
    }
    add.addEventListener('change', function (e) { e.stopPropagation(); take(add.files); add.value = ''; });
    ['dragover', 'drop', 'dragleave'].forEach(function (n) { box.addEventListener(n, function (e) {
        if (!e.dataTransfer || [].indexOf.call(e.dataTransfer.types, 'Files') === -1) return;
        e.preventDefault(); drop.classList.toggle('is-over', n === 'dragover');
        if (n === 'drop') take(e.dataTransfer.files);
    }); });
    draw();

    // ── save: errors come back beside their boxes, pictures and all else stay ──
    var errs = $('pfErrors');
    function clear() { errs.hidden = true; all('.is-invalid', form).forEach(function (e) { e.classList.remove('is-invalid'); }); all('.pf-err', form).forEach(function (e) { e.remove(); }); }
    function boxOf(key) {
        var base = key.split('.')[0], el = form.querySelector('[data-field="' + base + '"]');
        if (!el && /^(cover_|gallery_)/.test(base) && base !== 'cover_image_url' && base !== 'cover_alt') el = box;
        return el || form.querySelector('[name="' + base + '"]:not([type=hidden])');
    }
    function show(errors) {
        clear();
        var warn = errors.warn, ul = errs.querySelector('ul'), first = null;
        errs.querySelector('b').textContent = warn ? 'সেভ করার আগে দেখুন' : 'সেভ হয়নি। এই ঘরগুলো ঠিক করুন:';
        ul.textContent = ''; all('label,.btn', errs).forEach(function (e) { e.remove(); });
        Object.keys(errors).forEach(function (k) {
            var el = warn ? null : boxOf(k);
            errors[k].forEach(function (m) { var li = document.createElement('li'); if (el) { var b = document.createElement('button'); b.type = 'button'; b.textContent = m; b.addEventListener('click', function () { go(el); }); li.appendChild(b); } else li.textContent = m; ul.appendChild(li); });
            if (!el) return;
            first = first || el; el.classList.add('is-invalid');
            var s = document.createElement('div'); s.className = 'pf-err'; s.textContent = errors[k][0]; (el.closest('.pf-day,.pf-join') || el).after(s);
        });
        errs.hidden = false;
        if (warn) {
            var y = document.createElement('button'); y.type = 'button'; y.className = 'btn btn-primary pr-btn'; y.textContent = 'জেনেই সেভ করছি';
            y.addEventListener('click', function () { send(last, true); }); errs.appendChild(y);
        }
        errs.scrollIntoView({ block: 'center', behavior: 'smooth' }); errs.focus({ preventScroll: true });
        if (first && Object.keys(errors).length === 1) go(first);
    }
    function go(el) { var d = el.closest('details'); if (d) d.open = true; el.scrollIntoView({ block: 'center', behavior: 'smooth' }); var f = el.matches('input,select,textarea') ? el : el.querySelector('input,button'); if (f) f.focus({ preventScroll: true }); }
    var last = null;
    function send(button, sure) {
        if (busy) return;
        last = button; busy = true;
        var data = new FormData(form), files = 0, linked = data.get('cover_image_url');
        if (button && button.name) data.append(button.name, button.value);
        if (sure) data.set('sure', '1');
        data.append('gallery_shown', '1');
        var tokens = list.map(function (p) { if (!p.file) return p.token; data.append('gallery_files[]', p.file); return 'new:' + files++; });
        if (!linked) { if (tokens.length) data.append('cover_from', tokens.shift()); else data.append('cover_remove', '1'); }
        tokens.forEach(function (t) { data.append('gallery_order[]', t); });
        if (!tokens.length) data.append('gallery_order[]', '-');
        var buttons = all('.pf-savebar button'); buttons.forEach(function (b) { b.disabled = true; });
        state.textContent = files ? 'ছবিসহ সেভ হচ্ছে…' : 'সেভ হচ্ছে…';
        fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (r.ok && j.to) { dirty = false; location.href = j.to; if (location.href.split('#')[0] === j.to) location.reload(); return; }
                var why = { 413: 'ছবিগুলো একসঙ্গে অনেক বড়। কয়েকটি করে তুলুন।', 419: 'পাতাটি অনেকক্ষণ খোলা ছিল। অন্য ট্যাবে একবার লগইন করে আবার সেভ চাপুন।', 403: 'আপনার এই কাজের অনুমতি নেই।', 401: 'লগইন শেষ হয়ে গেছে। অন্য ট্যাবে লগইন করে আবার সেভ চাপুন।' }[r.status];
                busy = false; buttons.forEach(function (b) { b.disabled = false; });
                state.textContent = 'সেভ হয়নি।'; state.classList.add('is-dirty');
                show(j.errors || { _: [why || 'সার্ভারে সমস্যা হয়েছে। আপনার লেখা এখানেই আছে, একটু পরে আবার সেভ চাপুন।'] });
            });
        }).catch(function () {
            busy = false; buttons.forEach(function (b) { b.disabled = false; });
            state.textContent = 'সেভ হয়নি।';
            show({ _: ['ইন্টারনেট পাওয়া যাচ্ছে না। আপনার লেখা এখানেই আছে, সংযোগ এলে আবার সেভ চাপুন।'] });
        });
    }
    form.addEventListener('submit', function (e) { e.preventDefault(); send(e.submitter || $('pfSave')); });
    form.noValidate = true;                                             // the server says it in Bangla, beside the box
    document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); send($('pfSave')); } });

    // ── the list of sections follows the page ──
    var links = all('.pf-index a');
    links.forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); var d = document.querySelector(a.getAttribute('href')); d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'start' }); }); });
    if ('IntersectionObserver' in window) {
        var seen = new IntersectionObserver(function (es) { es.forEach(function (x) { if (x.isIntersecting) links.forEach(function (a) { a.classList.toggle('is-active', a.getAttribute('href') === '#' + x.target.id); }); }); }, { rootMargin: '-20% 0px -65% 0px' });
        all('.pf-main > details').forEach(function (d) { seen.observe(d); });
    }
})();

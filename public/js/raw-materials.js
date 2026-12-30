/* Raw materials: writing a use / count / opening stock, adding or correcting a material, dates in the ledger dialog. */
(function () {
    'use strict';
    var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
    var bn = function (v, d) { return (Math.round(v * 1000) / 1000).toLocaleString('en-US', { maximumFractionDigits: d === undefined ? 3 : d }).replace(/\d/g, function (n) { return '০১২৩৪৫৬৭৮৯'[n]; }); };
    var show = function (el) { window.bootstrap.Modal.getOrCreateInstance(el).show(); };

    // ── use, count, opening ──
    var box = $('#rmMove'), f = $('form', box), el = f.elements;
    function draw() {
        var type = el.type.value, plus = type === 'opening' || (type === 'adjust' && el.direction.value === 'plus');
        $$('[data-rm-for]', box).forEach(function (d) { d.hidden = { out: type !== 'out', adjust: type !== 'adjust', rate: !plus }[d.dataset.rmFor]; });
        $('.modal-title', box).textContent = { out: 'ব্যবহার লিখুন', adjust: 'গুনে মজুদ ঠিক করুন', opening: 'শুরুর মজুদ লিখুন' }[type];
        el.note.required = type === 'adjust';
        el.note.placeholder = type === 'adjust' ? 'কেন ঠিক করছেন' : '';
        var o = el.raw_material_id.selectedOptions[0], has = o && o.value, left = has ? +o.dataset.left : 0, unit = has ? o.dataset.unit : '', q = parseFloat(el.qty.value) || 0;
        $('[data-rm-left]', box).textContent = has ? 'এখন আছে ' + bn(left) + ' ' + unit + ', গড় দর ৳' + bn(+o.dataset.avg, 2) : '';
        $('[data-rm-unit]', box).textContent = unit ? '(' + unit + ')' : '';
        var after = plus ? left + q : left - q, short = has && !plus && after < -0.0005;
        $('[data-rm-after]', box).textContent = !has || !q ? '' : short ? 'এত মজুদ নেই।' : 'লেখার পর থাকবে ' + bn(after) + ' ' + unit;
        el.qty.setCustomValidity(short ? 'এত মজুদ নেই' : '');
    }
    ['input', 'change'].forEach(function (n) { f.addEventListener(n, draw); });

    // ── material ──
    var mat = $('#rmMatBox'), mf = $('form', mat);
    function openMat(m, id) {
        mf.reset();
        mf.action = id ? mat.dataset.update.replace('__ID__', id) : mat.dataset.store;
        mf.elements._method.value = id ? 'PUT' : 'POST';
        mf.elements._id.value = id || '';
        $('.modal-title', mat).textContent = id ? 'উপকরণ সংশোধন' : 'নতুন উপকরণ';
        $('[data-rm-new]', mat).hidden = !!id;
        $('[data-rm-edit]', mat).hidden = !id;
        Object.keys(m || {}).forEach(function (k) {
            var i = mf.elements[k];
            if (k === 'is_active') { $('[name=is_active][type=checkbox]', mf).checked = !!+m[k]; }
            else if (i && 'value' in i && k.charAt(0) !== '_') { i.value = m[k] == null ? '' : m[k]; }
        });
        show(mat);
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-rm-move], [data-rm-mat]');
        if (!b) { return; }
        var err = $('.sl-error', b.hasAttribute('data-rm-mat') ? mat : box);
        if (err) { err.remove(); }
        if (b.hasAttribute('data-rm-mat')) { var m = b.dataset.rmMat ? JSON.parse(b.dataset.rmMat) : null; openMat(m, m && m.id); return; }
        ['qty', 'unit_cost', 'job', 'note'].forEach(function (n) { el[n].value = ''; });
        el.type.value = b.dataset.rmMove; el.direction.value = 'minus'; el.raw_material_id.value = b.dataset.id || '';
        draw(); show(box);
    });
    box.addEventListener('shown.bs.modal', function () { (el.raw_material_id.value ? el.qty : el.raw_material_id).focus(); });

    [f, mf].forEach(function (x) {      // a second click sends nothing
        var sent = false;
        x.addEventListener('submit', function (e) { if (sent) { e.preventDefault(); return; } sent = true; $('[type=submit]', x).disabled = true; });
    });

    // ── dates inside the ledger dialog ──
    var peek = $('#slPeek [data-sl-body]');
    peek.addEventListener('submit', function (e) {
        var d = e.target.closest('[data-rm-dates]');
        if (!d) { return; }
        e.preventDefault();
        fetch(d.action + '?' + new URLSearchParams(new FormData(d)), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok || r.redirected) { throw 0; } return r.text(); })
            .then(function (h) { peek.innerHTML = h; }, function () { window.alert('আনা গেল না। আবার চেষ্টা করুন।'); });
    });

    // back from the server with a mistake: the same dialog, with what was typed
    draw();
    if (box.hasAttribute('data-again')) { show(box); }
    if (mat.dataset.again) { var o = JSON.parse(mat.dataset.again); openMat(o, o._id); if (o.opening_qty) { $('[data-rm-new]', mat).open = true; } }
})();

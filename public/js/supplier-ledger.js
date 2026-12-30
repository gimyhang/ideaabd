/* Supplier ledger: the payment form, removing a payment, print, copy. */
(function () {
    'use strict';
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var BN = '০১২৩৪৫৬৭৮৯';
    var say = function (t) { (window.adminNotice || window.alert)(t); };
    function tk(v) {
        v = Math.round(v * 100) / 100;
        var a = Math.abs(v), s = a.toLocaleString('en-US', { minimumFractionDigits: a % 1 ? 2 : 0, maximumFractionDigits: 2 });
        return (v < 0 ? '−' : '') + '৳' + s.replace(/\d/g, function (d) { return BN[d]; });
    }
    function open(el) { window.bootstrap.Modal.getOrCreateInstance(el).show(); }
    function copy(text) {
        var ok = function () { say('কপি হয়েছে।'); }, no = function () { say('কপি করা গেল না। লেখাটি হাতে নির্বাচন করে কপি করুন।'); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(ok, no); return; }
        var t = document.createElement('textarea');
        t.value = text; t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select();
        var done = false; try { done = document.execCommand('copy'); } catch (e) { done = false; }
        t.remove(); (done ? ok : no)();
    }

    // period: the two dates show only for "pick dates"
    document.querySelectorAll('[data-sl-period]').forEach(function (sel) {
        var box = sel.parentElement.querySelector('[data-sl-dates]');
        sel.addEventListener('change', function () {
            var own = sel.value === 'custom';
            box.hidden = !own;
            box.querySelectorAll('input').forEach(function (i) { i.disabled = !own; });
            if (!own) { sel.form.requestSubmit(); }
        });
    });

    // a filter that is picked works at once
    document.querySelectorAll('form[data-sl-auto]').forEach(function (f) {
        f.addEventListener('change', function (e) { if (e.target.matches('select:not([data-sl-period])')) { f.requestSubmit(); } });
        f.addEventListener('submit', function () { [].forEach.call(f.elements, function (i) { if (i.name && !i.value) { i.disabled = true; } }); });   // short address
    });

    window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } });   // back button: fresh figures, a new form key

    // quick look: a click opens the dialog, ctrl-click or no script opens the page itself
    var peek = $('#slPeek'), turn = 0;
    if (peek) {
        document.addEventListener('click', function (e) {
            var a = e.target.closest('[data-sl-peek]');
            if (!a || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
            e.preventDefault();
            var body = $('[data-sl-body]', peek), me = ++turn;
            $('.modal-title', peek).textContent = a.dataset.title || a.textContent.trim();
            body.textContent = 'আনা হচ্ছে…'; open(peek);
            fetch(a.dataset.slPeek, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok || r.redirected) { throw 0; } return r.text(); })
                .then(function (h) { if (me === turn) { body.innerHTML = h; } })
                .catch(function () { if (me === turn) { body.textContent = 'আনা গেল না। ইন্টারনেট দেখে আবার খুলুন।'; } });
        });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-sl-copy], [data-sl-copy-table], [data-sl-print], [data-sl-void], [data-sl-pay]');
        if (!b) { return; }
        if (b.hasAttribute('data-sl-copy')) { copy(b.dataset.slCopy); }
        else if (b.hasAttribute('data-sl-copy-table')) {
            var table = $(b.dataset.slCopyTable);
            if (!table) { say('কপি করার মতো তালিকা নেই।'); return; }
            copy([].map.call(table.rows, function (r) {
                return [].filter.call(r.cells, function (c) { return !c.classList.contains('no-print'); }).map(function (c) { return c.innerText.replace(/\s+/g, ' ').trim(); }).join('\t');
            }).join('\n'));
        }
        else if (b.hasAttribute('data-sl-print')) { window.print(); }
        else if (b.hasAttribute('data-sl-void')) {
            var m = $('#slVoid');
            $('form', m).action = b.dataset.slVoid; $('[data-sl-what]', m).textContent = b.dataset.what; $('#slReason', m).value = '';
            open(m);
        }
        else if (pay) { pay.start(b.dataset.slPay || '', b.dataset.name || '', b.dataset.bill); }
    });

    if (new URLSearchParams(location.search).has('print')) { window.addEventListener('load', function () { setTimeout(window.print, 400); }); }

    // ── payment form ──
    var box = $('#slPay'), pay = null;
    if (!box) { return; }
    var form = $('form', box), key = form.elements.party, who = form.elements.party_name, amount = form.elements.amount, bill = form.elements.purchase_id,
        method = form.elements.payment_method, ref = form.elements.transaction_ref, over = $('[data-sl-over]', box), fresh = $('[data-sl-new]', box),
        go = $('[data-sl-go]', box), back = $('[data-sl-back]', box), list = $('#slNames');
    var needs = box.dataset.needsRef.split(','), info = null, checking = false, asked = 0, sent = false;

    function due() {
        if (!info) { return 0; }
        var b = info.bills.find(function (x) { return String(x.id) === bill.value; });
        return b ? b.left : info.due;
    }
    function draw() {
        var v = parseFloat(amount.value) || 0, d = due(), rest = Math.round((d - v) * 100) / 100, oneBill = !!bill.value;
        $('[data-sl-due]', box).textContent = info ? (info.advance > 0 ? 'এখন অগ্রিম আছে ' + tk(info.advance) : 'এখন বাকি ' + tk(info.due)) : '';
        $('[data-sl-after]', box).textContent = !v || !info ? '' : rest >= 0 ? 'দেওয়ার পর ' + (oneBill ? 'এই বিলে ' : '') + 'বাকি থাকবে ' + tk(rest)
            : oneBill ? 'এই বিলে বাকি ' + tk(d) + ', এর বেশি দেওয়া যাবে না।' : tk(-rest) + ' বেশি, এটা অগ্রিম হবে।';
        over.hidden = !(info && v && rest < 0 && !oneBill);
        over.querySelector('input').required = !over.hidden;
        amount.setCustomValidity(info && oneBill && rest < 0 ? 'এই বিলের বাকির চেয়ে বেশি' : '');
        var need = needs.indexOf(method.value) >= 0;
        $('[data-sl-ref]', box).hidden = !need;
        ref.required = need;
    }
    function step(check) {
        checking = check;
        $('[data-sl-step="form"]', box).hidden = check;
        $('[data-sl-step="check"]', box).hidden = !check;
        go.textContent = check ? 'হ্যাঁ, টাকা দেওয়া হয়েছে' : 'এগিয়ে যান';
        back.textContent = check ? 'ফিরে যান' : 'বাতিল';
        if (check) { back.removeAttribute('data-bs-dismiss'); } else { back.setAttribute('data-bs-dismiss', 'modal'); }
    }
    function load(k, keep, want) {
        info = null; bill.length = 1; $('[data-sl-bills]', box).hidden = true;
        if (fresh) { fresh.hidden = true; fresh.querySelector('input').required = false; }
        key.value = k; draw();
        if (!k) { return; }
        var turn = ++asked;
        fetch(box.dataset.partyUrl + '?key=' + encodeURIComponent(k), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
            if (turn !== asked || !d.ok) { return; }
            info = d;
            d.bills.forEach(function (b) { bill.add(new Option(b.no + ', বাকি ' + tk(b.left) + (b.due_on ? ', ' + b.due_on : ''), b.id)); });
            $('[data-sl-bills]', box).hidden = d.bills.length < 1;
            if (keep) { bill.value = keep.bill || ''; if (bill.selectedIndex < 0) { bill.value = ''; } }
            else if (want) { bill.value = want; if (bill.selectedIndex < 0) { bill.value = ''; } amount.value = due() || ''; }
            else { amount.value = d.due > 0 ? d.due : ''; }
            draw();
        }).catch(function () { $('[data-sl-due]', box).textContent = 'বাকির হিসাব আনা গেল না। ইন্টারনেট দেখে আবার খুলুন।'; });
    }
    function pick() {
        if (!list) { return; }
        var name = who.value.trim(), o = [].find.call(list.options, function (x) { return x.value === name; }) || [].find.call(list.options, function (x) { return x.value.toLowerCase() === name.toLowerCase(); });
        if (o) { if (key.value !== o.dataset.key || !info) { load(o.dataset.key); } return; }
        asked++; load('');
        if (fresh) { fresh.hidden = !name; fresh.querySelector('input').required = !!name; }
    }
    pay = {
        start: function (k, name, want) {      // always a clean form: nothing of the supplier opened before stays
            var err = $('.sl-error', box); if (err) { err.remove(); }
            ['amount', 'transaction_ref', 'note', 'due_date', 'attachment'].forEach(function (n) { form.elements[n].value = ''; });
            method.selectedIndex = 0; over.querySelector('input').checked = false;
            if (fresh) { fresh.querySelector('input').checked = false; }
            who.value = name; if (list) { who.readOnly = !!k; }
            step(false); load(k, null, want); open(box);
        }
    };
    if (list) { who.addEventListener('change', pick); }
    amount.addEventListener('input', draw);
    method.addEventListener('change', draw);
    bill.addEventListener('change', function () { amount.value = due() || ''; draw(); });
    back.addEventListener('click', function (e) { if (checking) { e.preventDefault(); e.stopPropagation(); step(false); } });
    form.addEventListener('submit', function (e) {
        if (sent) { e.preventDefault(); return; }
        if (!checking) {
            e.preventDefault();
            if (list && !key.value) { pick(); if (key.value) { return; } }
            var rows = [['কাকে', who.value], ['কত', tk(parseFloat(amount.value) || 0)], ['মাধ্যম', method.selectedOptions[0].text + (ref.required && ref.value ? ', ' + ref.value : '')], ['বিল', bill.value ? bill.selectedOptions[0].text.split(',')[0] : (info && info.due > 0 ? 'পুরোনো বিল আগে' : 'অগ্রিম')]];
            var dl = $('[data-sl-step="check"]', box); dl.textContent = '';
            rows.forEach(function (r) { var t = document.createElement('dt'), d = document.createElement('dd'); t.textContent = r[0]; d.textContent = r[1]; dl.append(t, d); });
            step(true); go.focus();
            return;
        }
        if (!ref.required) { ref.value = ''; }
        sent = true; go.disabled = true; go.textContent = 'লেখা হচ্ছে…';
    });
    draw();
    if (box.hasAttribute('data-again')) {
        var k = box.dataset.key || key.value;
        if (k) { if (list) { who.readOnly = true; } load(k, { bill: box.dataset.bill }); } else if (fresh && who.value) { fresh.hidden = false; fresh.querySelector('input').required = true; }
        open(box);
    }
})();

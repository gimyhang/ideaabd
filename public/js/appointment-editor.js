/*
 * The appointment letter form: each point of the wording gets its own heading and text box, dates and pay are read
 * back in words, the preview opens in a window of this page, and unsaved changes are not lost silently.
 * The textarea of each part stays what is submitted ("heading: sentence" lines); without this script the form still works.
 */
(function () {
    'use strict';
    var form = document.getElementById('apForm');
    if (!form) return;
    var page = form.closest('.ap');
    page.classList.add('has-js');

    function bn(value) { return String(value).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); }
    function ascii(value) { return String(value).replace(/[০-৯]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.indexOf(d); }).replace(/[,৳%\s]/g, ''); }
    function ask(text, ok) {
        if (typeof window.SwalConfirm === 'function') {
            return window.SwalConfirm({ title: 'নিশ্চিত?', text: text, icon: 'warning', confirmButtonText: ok || 'হ্যাঁ', cancelButtonText: 'না' }).then(function (r) { return !!(r && r.isConfirmed); });
        }
        return Promise.resolve(window.confirm(text));
    }
    function grow(area) {
        if (!area.offsetParent) return;
        area.style.height = 'auto';
        area.style.height = (area.scrollHeight + 2) + 'px';
    }
    // the same reading of a line as App\Support\Appointment::lines
    function parse(text) {
        return text.split(/\r?\n/).map(function (line) { return line.trim(); }).filter(Boolean).map(function (line) {
            var at = line.indexOf(':');
            return at > -1 && at <= 60 ? { head: line.slice(0, at).trim(), body: line.slice(at + 1).trim() } : { head: '', body: line };
        });
    }
    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) { node.setAttribute(key, attrs[key]); });
        if (text) node.textContent = text;
        return node;
    }

    form.querySelectorAll('[data-wording]').forEach(function (part) {
        var raw = part.querySelector('textarea[name]');
        var list = part.querySelector('[data-items]');
        var add = part.querySelector('[data-add]');
        var toggle = part.querySelector('[data-raw]');
        var undo = part.querySelector('[data-undo]');
        var direct = false, before = null, target = null;

        function count() {
            part.querySelector('[data-count]').textContent = bn(parse(raw.value).length) + 'টি বিষয়';
            var size = raw.value.length;
            part.querySelector('[data-size]').textContent = size > 4500 ? bn(size) + ' / ৬০০০ অক্ষর' : '';
        }
        function sync() {
            raw.value = Array.prototype.map.call(list.children, function (item) {
                var head = item.querySelector('input').value.replace(/:/g, ' -').trim();
                var body = item.querySelector('textarea').value.replace(/\s*\n\s*/g, ' ').trim();
                return head ? head + ': ' + body : body;
            }).filter(Boolean).join('\n');
            count();
            changed();
        }
        // a removed point or a replaced text can be taken back, so nothing has to be asked first
        function remember() { before = raw.value; undo.hidden = false; }

        function row(point) {
            var item = el('div', { 'class': 'ap-item' });
            var top = el('div', { 'class': 'ap-item-top' });
            var head = el('input', { 'class': 'form-control', placeholder: 'শিরোনাম', 'aria-label': 'শিরোনাম', maxlength: '60' });
            var body = el('textarea', { 'class': 'form-control', rows: '2', 'aria-label': 'বিবরণ', placeholder: 'বিবরণ' });
            head.value = point.head;
            body.value = point.body;
            top.appendChild(head);
            [['↑', 'উপরে নিন', 'k-slate', function () { if (item.previousElementSibling) list.insertBefore(item, item.previousElementSibling); }],
             ['↓', 'নিচে নিন', 'k-slate', function () { if (item.nextElementSibling) list.insertBefore(item.nextElementSibling, item); }],
             ['✕', 'মুছুন', 'k-red', function () { remember(); item.remove(); }]
            ].forEach(function (action) {
                var button = el('button', { type: 'button', 'class': 'ap-key ' + action[2], title: action[1], 'aria-label': action[1] }, action[0]);
                button.addEventListener('click', function () {
                    action[3]();
                    sync();
                    (item.isConnected ? button : undo).focus();
                });
                top.appendChild(button);
            });
            item.appendChild(top);
            item.appendChild(body);
            head.addEventListener('input', sync);
            body.addEventListener('input', function () { grow(body); sync(); });
            body.addEventListener('focus', function () { target = body; });
            list.appendChild(item);
            grow(body);
            return item;
        }

        function show() {
            raw.hidden = !direct;
            list.hidden = add.hidden = direct;
            toggle.textContent = direct ? 'আলাদা ঘরে দেখুন' : 'একসঙ্গে লেখা';
            target = null;
            count();
            if (direct) { grow(raw); return; }
            list.textContent = '';
            parse(raw.value).forEach(row);
        }

        toggle.hidden = part.querySelector('[data-chips]').hidden = false;
        toggle.addEventListener('click', function () { direct = !direct; show(); });
        add.addEventListener('click', function () { row({ head: '', body: '' }).querySelector('input').focus(); });
        raw.addEventListener('input', function () { grow(raw); count(); });
        raw.addEventListener('focus', function () { target = raw; });
        undo.addEventListener('click', function () { raw.value = before; undo.hidden = true; show(); changed(); });
        part.querySelectorAll('[data-insert]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                var into = target && target.isConnected ? target : (direct ? raw : list.querySelector('.ap-item:last-child textarea'));
                if (!into) return;
                into.setRangeText(chip.dataset.insert, into.selectionStart, into.selectionEnd, 'end');
                into.focus();
                into.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });
        part.querySelectorAll('[data-reset]').forEach(function (button) {
            button.addEventListener('click', function () { remember(); raw.value = raw.dataset[button.dataset.reset]; show(); changed(); });
        });
        // heights can only be measured once the part is open
        part.addEventListener('toggle', function () { if (part.open) part.querySelectorAll('textarea').forEach(grow); });
        show();
    });

    // the same subject written in both the letter's clauses and the detailed terms can end up contradicting itself
    var overlap = document.getElementById('apOverlap');
    var subjects = { 'মেয়াদ': /মেয়াদ/, 'ছুটি / উপস্থিতি': /ছুটি|উপস্থিতি/, 'দায়বদ্ধতা': /দায়/, 'বাতিল / অব্যাহতি': /বাতিল|অব্যাহতি/ };
    function checkOverlap() {
        function same(name) { return form.elements[name].value.trim() === form.elements[name].dataset.site.trim(); }
        function heads(name) { return parse(form.elements[name].value).map(function (p) { return p.head.normalize('NFC'); }).join(' | '); }
        // the site's own two texts agree with each other: only an edited one needs a second look
        var found = same('clauses') && same('terms') ? [] : Object.keys(subjects).filter(function (s) {
            var pattern = new RegExp(subjects[s].source.normalize('NFC'));
            return pattern.test(heads('clauses')) && pattern.test(heads('terms'));
        });
        overlap.hidden = !found.length;
        overlap.textContent = found.length ? '“নিয়োগপত্রের শর্ত” ও “বিস্তারিত শর্তাবলি” দুই অংশেই এই বিষয় আছে: ' + found.join(', ') + '। দুই জায়গায় একই কথা লেখা আছে কি না দেখে নিন।' : '';
    }

    // ── what was typed, read back ──
    var DAYS = ['রবিবার', 'সোমবার', 'মঙ্গলবার', 'বুধবার', 'বৃহস্পতিবার', 'শুক্রবার', 'শনিবার'];
    var MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    function field(name) { return form.elements[name]; }
    function live(name, text, bad) {
        var box = form.querySelector('[data-live="' + name + '"]');
        box.textContent = text;
        box.classList.toggle('is-bad', !!bad);
        field(name).setCustomValidity(bad ? text : '');
    }
    function day(name) { var v = field(name).value; return /^\d{4}-\d\d-\d\d$/.test(v) ? new Date(v + 'T00:00:00') : null; }
    function readBack() {
        var start = day('start_date'), end = day('end_date'), letter = day('letter_date'), year = ascii(field('year').value);
        [['letter_date', letter], ['start_date', start], ['end_date', end]].forEach(function (pair) {
            var d = pair[1];
            live(pair[0], d ? bn(d.getDate()) + ' ' + MONTHS[d.getMonth()] + ' ' + bn(d.getFullYear()) + ', ' + DAYS[d.getDay()] : '');
        });
        live('year', year && !/^20\d\d$/.test(year) ? 'সাল চার অঙ্কে লিখুন, যেমন ২০২৭' : '', true);
        if (!/./.test(form.querySelector('[data-live="year"]').textContent)) field('year').setCustomValidity('');
        if (start && year && String(start.getFullYear()) !== year) live('start_date', 'শুরুর তারিখ বইমেলার সালের সঙ্গে মেলে না', true);
        if (start && end && end < start) live('end_date', 'শেষের তারিখ শুরুর আগে', true);
        else if (letter && end && letter > end) live('letter_date', 'পত্রের তারিখ মেয়াদ শেষের পরে', true);
        var days = start && end && end >= start ? Math.round((end - start) / 864e5) + 1 : 0;
        if (days) live('end_date', form.querySelector('[data-live="end_date"]').textContent + ' · মোট ' + bn(days) + ' দিন');

        var salary = ascii(field('salary').value).replace(/\/-$/, ''), percent = ascii(field('commission_percent').value);
        var bad = salary && !/^\d+(\.0+)?$/.test(salary);
        live('salary', bad ? 'শুধু টাকার অঙ্ক লিখুন' : (+salary ? '৳' + bn((+salary).toLocaleString('en-US')) + (days > 1 && field('timing').value !== 'monthly' ? ' · দিনে প্রায় ৳' + bn(Math.round(salary / days).toLocaleString('en-US')) : '') : ''), bad);
        bad = percent && (!/^\d+(\.\d+)?$/.test(percent) || +percent > 100);
        live('commission_percent', bad ? '০ থেকে ১০০-এর মধ্যে সংখ্যা লিখুন' : (+percent ? '১,০০০ টাকার বিক্রিতে ৳' + bn(+(percent * 10).toFixed(2)) : ''), bad);
        live('target', field('target').value.trim() && !+percent ? 'কমিশনের হার না দিলে এই শর্ত পত্রে ছাপা হবে না' : '');
        var minutes = ascii(field('arrive_minutes').value);
        bad = minutes && (!/^\d+$/.test(minutes) || +minutes > 600);
        live('arrive_minutes', bad ? 'মিনিট সংখ্যায় লিখুন' : '', bad);
        var phone = field('phone').value.trim() && field('phone').value.replace(/[০-৯]/g, '0').replace(/\D/g, '').length < 11;
        live('phone', phone ? 'মোবাইল নম্বরে অন্তত ১১ সংখ্যা লাগবে' : '', phone);
    }
    // a new fair year takes the dates along
    field('year').addEventListener('change', function () {
        var year = ascii(this.value);
        if (!/^20\d\d$/.test(year)) return;
        ['start_date', 'end_date'].forEach(function (name) {
            var d = day(name);
            if (!d || String(d.getFullYear()) === year) return;
            var month = d.getMonth(), last = new Date(+year, month + 1, 0).getDate();
            var wasLast = d.getDate() === new Date(d.getFullYear(), month + 1, 0).getDate();
            field(name).value = year + '-' + String(month + 1).padStart(2, '0') + '-' + String(wasLast ? last : Math.min(d.getDate(), last)).padStart(2, '0');
        });
        changed();
    });

    // ── unsaved changes ──
    var note = document.getElementById('apDirty');
    var leaving = false;
    function snapshot() {
        return Array.prototype.filter.call(form.elements, function (f) { return f.name && f.name !== '_token' && !f.hasAttribute('data-own') && f.name !== 'make_default' && f.type !== 'submit'; })
            .map(function (f) { return f.name + '=' + f.value.replace(/\r\n/g, '\n').trim(); }).join('&');
    }
    var start = snapshot();
    function edited() { return snapshot() !== start; }
    function dirty() { return form.dataset.unsaved === '1' || edited(); }
    function changed() {
        if (start === undefined) return; // still building the editor
        note.hidden = !dirty();
        readBack();
        checkOverlap();
    }
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);

    // a hidden or closed part cannot show the browser's own message: open it first
    form.addEventListener('invalid', function (e) { var part = e.target.closest('details'); if (part) part.open = true; }, true);

    var box = document.getElementById('apPreviewBox');
    var resign = form.elements.confirm_resign;
    form.addEventListener('submit', function (e) {
        var button = e.submitter;
        if (button && button.hasAttribute('data-preview')) {
            if (box.showModal && !box.open) box.showModal();
            return;
        }
        if (resign && !resign.checked && dirty()) {
            e.preventDefault();
            ask('প্রার্থী স্বাক্ষর করেছেন' + (form.dataset.hired === '1' ? ' এবং নিয়োগ চালু আছে' : '') + '। এই বদল সংরক্ষণ করলে আবার স্বাক্ষর লাগবে। আগের স্বাক্ষরিত কপি "আগের সংস্করণ"-এ থাকবে।', 'সংরক্ষণ করুন').then(function (yes) {
                if (!yes) return;
                resign.checked = true;
                form.requestSubmit(button);
            });
            return;
        }
        leaving = true;
        // after the browser has read which button was pressed
        setTimeout(function () { form.querySelectorAll('.ap-actions button').forEach(function (b) { b.disabled = true; }); }, 0);
    });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 's') {
            e.preventDefault();
            form.requestSubmit(form.querySelector('.ap-actions [value="stay"]'));
        }
    });
    window.addEventListener('beforeunload', function (e) {
        if (leaving || !(edited() || form.dataset.unsaved === '1' && document.getElementById('apErrors'))) return;
        e.preventDefault();
        e.returnValue = '';
    });
    window.addEventListener('pageshow', function () {
        leaving = false;
        form.querySelectorAll('.ap-actions button').forEach(function (b) { b.disabled = false; });
    });
    window.addEventListener('resize', function () { form.querySelectorAll('textarea').forEach(grow); });

    // ── windows, sharing ──
    page.querySelectorAll('[data-open]').forEach(function (b) { b.addEventListener('click', function () { document.getElementById(b.dataset.open).showModal(); }); });
    page.querySelectorAll('dialog').forEach(function (d) {
        d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-close]')) d.close(); });
    });
    var tell = document.getElementById('apTell');
    if (tell) {
        tell.addEventListener('input', function () {
            page.querySelectorAll('[data-tell]').forEach(function (a) { a.href = a.dataset.tell + encodeURIComponent(tell.value); });
        });
        page.querySelector('[data-copy]').addEventListener('click', function () {
            var button = this;
            function done() { button.textContent = 'কপি হয়েছে'; setTimeout(function () { button.textContent = 'কপি করুন'; }, 2000); }
            function byHand() { tell.select(); if (document.execCommand('copy')) done(); }
            if (navigator.clipboard) navigator.clipboard.writeText(tell.value).then(done, byHand); else byHand();
        });
    }
    page.querySelectorAll('form[data-ask]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (f.dataset.sure) return;
            e.preventDefault();
            var button = e.submitter;
            ask(f.dataset.ask).then(function (yes) { if (yes) { f.dataset.sure = '1'; f.requestSubmit(button); } });
        });
    });

    // ── the authority's signature ──
    var issue = document.getElementById('apIssueForm');
    if (issue && window.SignaturePad) {
        var file = issue.elements.signature_file, error = issue.querySelector('.ap-pad-error'), fileName = issue.querySelector('[data-file-name]');
        var pad = window.SignaturePad(document.getElementById('issue-pad'), { onChange: function () { if (!pad.isEmpty()) { file.value = ''; fileName.textContent = ''; error.hidden = true; } } });
        issue.querySelectorAll('[data-pad]').forEach(function (b) { b.addEventListener('click', function () { pad[b.dataset.pad](); }); });
        file.addEventListener('change', function () { pad.clear(); error.hidden = true; fileName.textContent = file.files.length ? file.files[0].name : ''; });
        issue.addEventListener('submit', function (e) {
            if (edited()) {
                e.preventDefault();
                error.textContent = 'উপরের ফর্মে সংরক্ষণ না করা বদল আছে। আগে সংরক্ষণ করুন।';
                error.hidden = false;
                return;
            }
            if (e.submitter && e.submitter.value === 'kept') return;
            if (!file.files.length && !pad.isSigned()) {
                e.preventDefault();
                error.textContent = 'আগে ঘরে স্বাক্ষর আঁকুন অথবা ছবি বাছুন।';
                error.hidden = false;
                return;
            }
            issue.elements.signature.value = file.files.length ? '' : pad.toPng();
        });
    }

    // ── which part is on screen ──
    var links = Array.prototype.slice.call(page.querySelectorAll('.ap-nav a'));
    links.forEach(function (a) {
        var section = document.getElementById(a.dataset.section);
        a.classList.toggle('has-error', !!section.querySelector('.is-invalid'));
    });
    function here() {
        var line = window.innerHeight * 0.35, now = links[0];
        links.forEach(function (a) { if (document.getElementById(a.dataset.section).getBoundingClientRect().top < line) now = a; });
        links.forEach(function (a) { a.classList.toggle('is-here', a === now); if (a === now) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
    }
    window.addEventListener('scroll', here, { passive: true });
    here();
    var errors = document.getElementById('apErrors');
    if (errors) errors.focus({ preventScroll: false });
    changed();
})();

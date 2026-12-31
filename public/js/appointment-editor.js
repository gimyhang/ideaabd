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
    function plain(name) { return String(name).normalize('NFC').replace(/[\s.।:\u200b-\u200d]+/g, '').toLowerCase(); }
    function grow(area) {
        if (!area.offsetParent) return;
        area.style.height = 'auto';
        area.style.height = (area.scrollHeight + 2) + 'px';
    }
    // the same reading of a line as App\Support\Appointment::lines
    function parse(text) {
        return text.split(/\r?\n/).map(function (line) { return line.trim(); }).filter(Boolean).map(function (line) {
            if (line[0] === ':') return { head: '', body: line.slice(1).trim() };
            for (var at = line.indexOf(':'); at > 0 && at <= 60; at = line.indexOf(':', at + 1)) {
                // ১০:৩০ is a time, not a heading
                if (!(/[0-9০-৯]/.test(line[at - 1]) && /[0-9০-৯]/.test(line[at + 1] || ''))) return { head: line.slice(0, at).trim(), body: line.slice(at + 1).trim() };
            }
            return { head: '', body: line };
        });
    }
    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) { node.setAttribute(key, attrs[key]); });
        if (text) node.textContent = text;
        return node;
    }

    function kind() { return form.elements.kind.value === 'regular' ? 'regular' : 'fair'; }
    function original(raw, which) { return raw.getAttribute('data-' + which + '-' + kind()); }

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
                if (head) return head + ': ' + body;
                // a sentence with a colon near its start would otherwise be read as a heading
                return body && parse(body)[0].head ? ': ' + body : body;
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
            button.addEventListener('click', function () { remember(); raw.value = original(raw, button.dataset.reset); show(); changed(); });
        });
        // the other kind of appointment has its own wording; what was written by hand is left alone
        form.elements.kind.addEventListener('change', function () {
            var other = kind() === 'fair' ? 'regular' : 'fair', now = raw.value.trim();
            if (now !== '' && now !== raw.getAttribute('data-default-' + other).trim() && now !== raw.getAttribute('data-site-' + other).trim()) return;
            remember();
            raw.value = original(raw, 'default');
            show();
        });
        // heights can only be measured once the part is open
        part.addEventListener('toggle', function () { if (part.open) part.querySelectorAll('textarea').forEach(grow); });
        show();
    });

    // the same subject written in both the letter's clauses and the detailed terms can end up contradicting itself
    var overlap = document.getElementById('apOverlap');
    var subjects = { 'মেয়াদ': /মেয়াদ/, 'ছুটি / উপস্থিতি': /ছুটি|উপস্থিতি/, 'দায়বদ্ধতা': /দায়/, 'বাতিল / অব্যাহতি': /বাতিল|অব্যাহতি/ };
    function checkOverlap() {
        function heads(name) { return parse(form.elements[name].value).map(function (p) { return p.head.normalize('NFC'); }).join(' | '); }
        var found = Object.keys(subjects).filter(function (s) {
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
        var start = day('start_date'), end = day('end_date'), letter = day('letter_date'), year = ascii(field('year').value), fair = kind() === 'fair';
        [['letter_date', letter], ['start_date', start], ['end_date', end]].forEach(function (pair) {
            var d = pair[1];
            live(pair[0], d ? bn(d.getDate()) + ' ' + MONTHS[d.getMonth()] + ' ' + bn(d.getFullYear()) + ', ' + DAYS[d.getDay()] : '');
        });
        var badYear = fair && year && !/^20\d\d$/.test(year);
        live('year', badYear ? 'সাল চার অঙ্কে লিখুন, যেমন ২০২৭' : '', badYear);
        if (fair && start && year && String(start.getFullYear()) !== year) live('start_date', 'শুরুর তারিখ মেলার সালের সঙ্গে মেলে না', true);
        if (letter && start && letter > start && form.dataset.hired !== '1') live('letter_date', 'পত্রের তারিখ কাজ শুরুর তারিখের পরে', true);
        var days = start && end && end >= start ? Math.round((end - start) / 864e5) + 1 : 0, most = fair ? 120 : 366;
        if (start && end && end < start) live('end_date', 'শেষের তারিখ শুরুর আগে', true);
        else if (days > most) live('end_date', 'মেয়াদ সর্বোচ্চ ' + bn(most) + ' দিন', true);
        else if (days) live('end_date', form.querySelector('[data-live="end_date"]').textContent + ' · মোট ' + bn(days) + ' দিন');

        var salary = ascii(field('salary').value).replace(/\/-$/, ''), percent = ascii(field('commission_percent').value);
        var bad = salary && !/^\d+(\.0+)?$/.test(salary);
        live('salary', bad ? 'শুধু টাকার অঙ্ক লিখুন' : (+salary ? '৳' + bn((+salary).toLocaleString('en-US')) + (days > 1 && field('timing').value !== 'monthly' ? ' · দিনে প্রায় ৳' + bn(Math.round(salary / days).toLocaleString('en-US')) : '') : ''), bad);
        bad = percent && (!/^\d+(\.\d{1,2})?$/.test(percent) || +percent > 100);
        live('commission_percent', bad ? '০ থেকে ১০০-এর মধ্যে, দশমিকের পর দুই ঘর পর্যন্ত' : (+percent ? '১,০০০ টাকার বিক্রিতে ৳' + bn(+(percent * 10).toFixed(2)) : ''), bad);
        live('target', field('target').value.trim() && !+percent ? 'কমিশনের হার না দিলে এই শর্ত পত্রে ছাপা হবে না' : '');
        var minutes = ascii(field('arrive_minutes').value);
        bad = minutes && (!/^\d+$/.test(minutes) || +minutes > 600 || +minutes < 1);
        live('arrive_minutes', bad ? '১ থেকে ৬০০ মিনিটের মধ্যে লিখুন' : (!minutes && /\{মিনিট\}/.test(form.elements.clauses.value) ? 'পত্রের শর্তে এই সংখ্যা লাগবে' : ''), bad);
        // the second instalment is what is left of the sum
        var first = +ascii(field('pay1_amount').value) || 0, two = field('timing').value === 'two';
        live('pay1_amount', two && first ? (first >= +salary ? 'মোট সম্মানীর চেয়ে কম হতে হবে' : 'বাকি কিস্তি ৳' + bn((salary - first).toLocaleString('en-US'))) : '', two && first && first >= +salary);
        var target = +ascii(field('monthly_target').value) || 0, bonus = +ascii(field('target_bonus').value) || 0;
        var share = field('target_bonus').value.indexOf('%') !== -1;
        live('monthly_target', target && !+percent && !bonus ? 'কমিশনের হার অথবা বোনাসও দিন' : (target ? '৳' + bn(target.toLocaleString('en-US')) : ''), target && !+percent && !bonus);
        live('target_bonus', share ? 'এই ঘরে টাকার অঙ্ক। শতাংশ হলে কমিশনের ঘরে লিখুন ও নিয়মে “টার্গেট পূরণ হলে তবেই কমিশন” বাছুন' : bonus && !target ? 'বোনাস দিতে হলে মাসিক টার্গেট লাগবে' : (bonus ? '৳' + bn(bonus.toLocaleString('en-US')) : ''), share || bonus && !target);
        var daily = +ascii(field('allowance_daily').value) || 0;
        live('allowance_daily', daily ? '৳' + bn(daily.toLocaleString('en-US')) + (days > 1 ? ' · পুরো মেয়াদে সর্বোচ্চ ৳' + bn((daily * days).toLocaleString('en-US')) : '') : '');
        var phone = field('phone').value.trim() && field('phone').value.replace(/[০-৯]/g, '0').replace(/\D/g, '').length < 11;
        live('phone', phone ? 'মোবাইল নম্বরে অন্তত ১১ সংখ্যা লাগবে' : '', phone);
    }
    // boxes that belong to one kind of appointment or one way of paying
    function fit() {
        form.querySelectorAll('[data-when]').forEach(function (cell) {
            var rule = /^(\w+)(!?=)(.+)$/.exec(cell.dataset.when), on = (field(rule[1]).value === rule[3]) === (rule[2] === '=');
            cell.hidden = !on;
            // a hidden box is not checked by the browser, and the server does not take it
            cell.querySelectorAll('input, select').forEach(function (f) { f.disabled = !on; });
        });
        var last = form.querySelector('label[for="f_pay2_date"]');
        last.textContent = field('timing').value === 'two' ? 'শেষ কিস্তির তারিখ' : 'সম্মানী দেওয়ার তারিখ';
        document.getElementById('h_pay2_date').hidden = field('timing').value === 'two';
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
        return Array.prototype.filter.call(form.elements, function (f) { return f.name && f.name !== '_token' && !f.hasAttribute('data-own') && !f.disabled && f.name !== 'make_default' && f.type !== 'submit'; })
            .map(function (f) { return f.name + '=' + f.value.replace(/\r\n/g, '\n').trim(); }).join('&');
    }
    fit();
    var start = snapshot();
    function edited() { return snapshot() !== start; }
    function dirty() { return form.dataset.unsaved === '1' || edited(); }
    function changed() {
        if (start === undefined) return; // still building the editor
        fit();
        blocked.hidden = true;
        note.hidden = !dirty();
        readBack();
        checkOverlap();
    }
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);

    // What stops the saving is said beside the button: the browser's own note stands at the box, often far off the screen.
    var blocked = document.getElementById('apBlocked'), stopped = [];
    form.addEventListener('invalid', function (e) {
        e.preventDefault();
        var part = e.target.closest('details');
        if (part) part.open = true;
        if (!stopped.length) setTimeout(tellBlocked, 0);
        if (stopped.indexOf(e.target) === -1) stopped.push(e.target);
    }, true);
    function tellBlocked() {
        blocked.textContent = 'সংরক্ষণ হয়নি। আগে ঠিক করুন:';
        stopped.forEach(function (f) {
            var name = form.querySelector('label[for="' + f.id + '"]');
            var go = el('button', { type: 'button' }, (name ? name.textContent.replace('*', '').trim() : f.name) + ': ' + (f.validity.valueMissing ? 'পূরণ করুন' : f.validationMessage));
            go.addEventListener('click', function () { f.focus(); f.scrollIntoView({ block: 'center' }); });
            blocked.appendChild(go);
        });
        blocked.hidden = false;
        stopped[0].focus({ preventScroll: true });
        stopped[0].scrollIntoView({ block: 'center' });
        stopped = [];
    }

    // salary by the month, and a share of the sales once the target is reached
    var quick = document.getElementById('apQuickPay');
    quick.hidden = false;
    quick.addEventListener('click', function () {
        var set = { timing: 'monthly', commission_base: 'sales', target_rule: 'required', target_bonus: '' };
        Object.keys(set).forEach(function (name) { field(name).value = set[name]; });
        if (!+ascii(field('commission_percent').value)) field('commission_percent').value = '২';
        changed();
        field(+ascii(field('salary').value) ? 'monthly_target' : 'salary').focus();
    });

    var box = document.getElementById('apPreviewBox');
    var resign = form.elements.confirm_resign;
    form.addEventListener('submit', function (e) {
        var button = e.submitter;
        if (button && button.hasAttribute('data-preview')) {
            if (box.showModal && !box.open) box.showModal();
            return;
        }
        // the paper in one name, the signature from an account in another
        var sameName = form.elements.name_ok;
        if (button && button.value === 'release' && !sameName.checked && plain(field('name').value) !== plain(form.dataset.accountName)) {
            e.preventDefault();
            ask('পত্রে নাম “' + field('name').value.trim() + '”, অ্যাকাউন্টে “' + form.dataset.accountName + '”। একই ব্যক্তি?', 'হ্যাঁ, একই ব্যক্তি').then(function (yes) {
                if (!yes) return;
                sameName.checked = true;
                form.requestSubmit(button);
            });
            return;
        }
        var season = form.dataset.lastDay && field('start_date').value > form.dataset.lastDay;
        if (resign && !resign.checked && dirty() && season) {
            e.preventDefault();
            ask('এটি নতুন মেয়াদের পত্র হবে। আগের স্বাক্ষরিত পত্র নিজের মেয়াদ পর্যন্ত কার্যকর থাকবে।', 'নতুন পত্র তৈরি করুন').then(function (yes) {
                if (!yes) return;
                resign.checked = true;
                form.requestSubmit(button);
            });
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
            var save = form.querySelector('.ap-actions [value="stay"]');
            // the candidate is reading this letter: a habit of the hand must not change it under their eyes
            if (form.dataset.open !== '1') { form.requestSubmit(save); return; }
            ask('পত্রটি প্রার্থীর সামনে খোলা। সংরক্ষণ করলে তিনি সঙ্গে সঙ্গে নতুন লেখা দেখবেন।', 'সংরক্ষণ করুন').then(function (yes) { if (yes) form.requestSubmit(save); });
        }
    });
    // paper is printed from what is saved
    page.querySelectorAll('[data-saved-only]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (!edited()) return;
            e.preventDefault();
            ask('সংরক্ষণ না করা বদল আছে। ছাপা কাগজে সেগুলো থাকবে না।', 'তবু ছাপুন').then(function (yes) { if (yes) window.open(a.href, '_blank', 'noopener'); });
        });
    });
    // the days added by a longer fair, at the letter's own rate
    var longer = document.getElementById('apExtend');
    if (longer && +longer.dataset.perDay) {
        longer.elements.extended_to.addEventListener('change', function () {
            var add = Math.round((new Date(this.value + 'T00:00:00') - new Date(longer.dataset.from + 'T00:00:00')) / 864e5);
            if (!(add > 0)) return;
            longer.elements.extended_pay.value = Math.round(add * longer.dataset.perDay);
            longer.querySelector('[data-extra]').textContent = 'মূল মেয়াদের পরে ' + bn(add) + ' দিন, দিনের হিসাবে প্রস্তাবিত। বদলাতে পারেন।';
        });
    }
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

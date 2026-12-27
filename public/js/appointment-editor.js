/*
 * The appointment letter form: each point of the wording gets its own heading and text box, and unsaved
 * changes are not lost silently. The textarea of each part stays what is submitted ("heading: sentence" lines).
 */
(function () {
    'use strict';
    var form = document.getElementById('apForm');
    if (!form) return;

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
        var direct = false;

        function sync() {
            raw.value = Array.prototype.map.call(list.children, function (item) {
                var head = item.querySelector('input').value.replace(/:/g, ' -').trim();
                var body = item.querySelector('textarea').value.replace(/\s*\n\s*/g, ' ').trim();
                return head ? head + ': ' + body : body;
            }).filter(Boolean).join('\n');
            changed();
        }

        function row(point) {
            var item = el('div', { 'class': 'ap-item' });
            var top = el('div', { 'class': 'ap-item-top' });
            var head = el('input', { 'class': 'form-control form-control-sm', placeholder: 'শিরোনাম', 'aria-label': 'শিরোনাম', maxlength: '60' });
            var body = el('textarea', { 'class': 'form-control', rows: '2', 'aria-label': 'বিবরণ', placeholder: 'বিবরণ' });
            head.value = point.head;
            body.value = point.body;
            top.appendChild(head);
            [['↑', 'উপরে নিন', function () { if (item.previousElementSibling) list.insertBefore(item, item.previousElementSibling); }],
             ['↓', 'নিচে নিন', function () { if (item.nextElementSibling) list.insertBefore(item.nextElementSibling, item); }],
             ['✕', 'মুছুন', function () { if ((!head.value && !body.value) || window.confirm('এই বিষয়টি মুছবেন?')) item.remove(); }]
            ].forEach(function (action) {
                var button = el('button', { type: 'button', 'class': 'btn btn-sm btn-outline-secondary', title: action[1], 'aria-label': action[1] }, action[0]);
                button.addEventListener('click', function () { action[2](); sync(); });
                top.appendChild(button);
            });
            item.appendChild(top);
            item.appendChild(body);
            head.addEventListener('input', sync);
            body.addEventListener('input', function () { grow(body); sync(); });
            list.appendChild(item);
            grow(body);
            return item;
        }

        function show() {
            raw.hidden = !direct;
            list.hidden = add.hidden = direct;
            toggle.textContent = direct ? 'আলাদা ঘরে দেখুন' : 'সরাসরি লেখা';
            if (direct) { grow(raw); return; }
            list.textContent = '';
            parse(raw.value).forEach(row);
        }

        toggle.hidden = false;
        toggle.addEventListener('click', function () { direct = !direct; show(); });
        add.addEventListener('click', function () { row({ head: '', body: '' }).querySelector('input').focus(); });
        raw.addEventListener('input', function () { grow(raw); });
        part.querySelector('[data-reset]').addEventListener('click', function () {
            if (!window.confirm('এই অংশের লেখা বদলে মূল লেখা বসবে। করবেন?')) return;
            raw.value = raw.dataset.default;
            show();
            changed();
        });
        show();
    });

    // the same subject written in both the letter's clauses and the detailed terms can end up contradicting itself
    var overlap = document.getElementById('apOverlap');
    var subjects = { 'মেয়াদ': /মেয়াদ/, 'ছুটি / উপস্থিতি': /ছুটি|উপস্থিতি/, 'দায়বদ্ধতা': /দায়/, 'বাতিল / অব্যাহতি': /বাতিল|অব্যাহতি/ };
    function checkOverlap() {
        function heads(name) { return parse(form.elements[name].value).map(function (p) { return p.head.normalize('NFC'); }).join(' | '); }
        var clauses = heads('clauses'), terms = heads('terms');
        var found = Object.keys(subjects).filter(function (s) {
            var pattern = new RegExp(subjects[s].source.normalize('NFC'));
            return pattern.test(clauses) && pattern.test(terms);
        });
        overlap.hidden = !found.length;
        overlap.textContent = found.length ? '“নিয়োগপত্রের শর্ত” ও “বিস্তারিত শর্তাবলি” — দুই অংশেই আছে: ' + found.join(', ') + '। দুই জায়গার কথা যেন না মেলে এমন হয় না, দেখে নিন বা একটি থেকে মুছে দিন।' : '';
    }

    var note = document.getElementById('apDirty');
    var leaving = false;
    function snapshot() {
        return Array.prototype.filter.call(form.elements, function (f) { return f.name && f.name !== '_token' && f.name !== 'make_default' && f.type !== 'submit'; })
            .map(function (f) { return f.name + '=' + f.value.replace(/\r\n/g, '\n').trim(); }).join('&');
    }
    var start = snapshot();
    function dirty() { return form.dataset.unsaved === '1' || snapshot() !== start; }
    function changed() {
        if (start === undefined) return; // still building the editor
        note.hidden = !dirty();
        checkOverlap();
    }

    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    form.addEventListener('submit', function (e) {
        if (e.submitter && e.submitter.hasAttribute('data-preview')) return;
        if (form.dataset.signed === '1' && dirty() && !window.confirm('প্রার্থী স্বাক্ষর করেছেন। এই বদল সংরক্ষণ করলে স্বাক্ষর মুছে যাবে এবং আবার স্বাক্ষর লাগবে। সংরক্ষণ করবেন?')) {
            e.preventDefault();
            return;
        }
        leaving = true;
    });
    window.addEventListener('beforeunload', function (e) {
        if (leaving || !dirty()) return;
        e.preventDefault();
        e.returnValue = '';
    });
    window.addEventListener('pageshow', function () { leaving = false; });
    window.addEventListener('resize', function () { form.querySelectorAll('textarea').forEach(grow); });
    changed();
})();

/*
 * File boxes of the e-book forms (author portal, admin). A file goes up in small pieces as soon as it is chosen, so the
 * bar shows what has really arrived, a lost connection continues where it stopped, and a mistake elsewhere in the
 * form does not cost a second upload. Server side: App\Support\EbookUpload.
 */
(function () {
    'use strict';
    var form = document.querySelector('form[data-upload]');
    if (!form || !window.FormData || !window.Blob) return;
    form.classList.add('up-js');
    var $ = function (id) { return document.getElementById(id); };
    var bn = function (v) { return String(v).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
    var mb = function (n) { return n >= 1048576 ? bn((n / 1048576).toFixed(1)) + ' MB' : bn(Math.max(1, Math.round(n / 1024))) + ' KB'; };
    var TYPES = { file_path: ['pdf', 'epub'], epub_file_path: ['epub'], sample_file_path: ['pdf', 'epub'], cover_image: ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif'] };
    var csrf = (form.querySelector('[name=_token]') || {}).value || '', boxes = {}, waiting = false, sent = false;

    /** The same file gets the same number again, also after the page was closed: that is how an upload continues. */
    function numberOf(text) {
        var out = '';
        for (var s = 0; s < 4; s++) {
            var h = 0x811c9dc5 ^ (s * 0x9e3779b1);
            for (var i = 0; i < text.length; i++) { h ^= text.charCodeAt(i); h = Math.imul(h, 0x01000193); h ^= h >>> 13; }
            out += ('0000000' + (h >>> 0).toString(16)).slice(-8);
        }
        return out;
    }

    function Box(root) {
        var me = this;
        this.root = root; this.field = root.dataset.up; this.max = +root.dataset.max * 1048576;
        this.input = root.querySelector('.up-input'); this.token = root.querySelector('[name$="_token"]');
        this.row = root.querySelector('[data-up-file]'); this.bar = root.querySelector('[data-up-bar]'); this.busy = false;
        this.again = root.querySelector('[data-up-again]');
        this.input.addEventListener('change', function () { if (me.input.files[0]) me.start(me.input.files[0]); });
        this.again.addEventListener('click', function () { if (me.file) me.start(me.file, me.id); });
        root.querySelector('[data-up-cancel]').addEventListener('click', function () { me.cancel(); });
        ['dragenter', 'dragover'].forEach(function (n) { root.addEventListener(n, function (e) { e.preventDefault(); root.classList.add('is-over'); }); });
        ['dragleave', 'drop'].forEach(function (n) { root.addEventListener(n, function (e) { e.preventDefault(); if (n === 'drop' || !root.contains(e.relatedTarget)) root.classList.remove('is-over'); }); });
        root.addEventListener('drop', function (e) { var f = e.dataTransfer && e.dataTransfer.files[0]; if (f) me.start(f); });
        if (this.token.value) root.classList.add('is-done');
    }
    Box.prototype.say = function (text, kind) {
        var box = this.root.querySelector('[data-up-say]');
        if (kind !== 'add') box.textContent = '';
        this.root.classList.toggle('is-bad', kind === 'bad');
        [].concat(text || []).forEach(function (t) { var p = document.createElement('p'); p.className = 'is-' + (kind === 'add' ? 'warn' : kind || 'good'); p.textContent = t; box.appendChild(p); });
    };
    Box.prototype.show = function (got, text) {
        var pct = this.file ? Math.min(100, Math.floor(got / this.file.size * 100)) : 0;
        this.row.hidden = false;
        this.root.querySelector('[data-up-name]').textContent = this.file.name;
        this.root.querySelector('[data-up-size]').textContent = text || mb(got) + ' / ' + mb(this.file.size) + ' (' + bn(pct) + '%)';
        this.bar.setAttribute('aria-valuenow', pct); this.bar.firstElementChild.style.width = pct + '%';
    };
    Box.prototype.start = function (file, id) {
        var me = this, ext = (file.name.split('.').pop() || '').toLowerCase();
        if (this.busy) this.stop();
        this.made = !!id && this.made;
        this.token.value = ''; this.root.classList.remove('is-done'); this.again.hidden = true;
        // small things are said before anything is sent
        if (TYPES[this.field].indexOf(ext) < 0) return this.refuse(this.field === 'cover_image' ? 'কভার JPG, PNG বা WebP ছবি হতে হবে।' : this.field === 'epub_file_path' ? 'এখানে শুধু EPUB ফাইল দিন।' : 'এখানে PDF বা EPUB ফাইল দিন।');
        if (!file.size) return this.refuse('ফাইলটি খালি।');
        if (file.size > this.max) return this.refuse('ফাইলটি ' + mb(file.size) + '। সর্বোচ্চ ' + bn(this.root.dataset.max) + ' MB দেওয়া যায়।');
        this.file = file; this.id = id || numberOf([this.field, file.name, file.size, file.lastModified].join('|'));
        this.busy = true; this.tries = 0; this.got = 0; this.run = (this.run || 0) + 1;
        this.say(''); this.show(0, 'শুরু হচ্ছে…');
        var run = this.run;
        file.slice(0, 8).arrayBuffer().then(function (b) {
            if (run !== me.run) return;
            var h = new Uint8Array(b), pdf = h[0] === 0x25 && h[1] === 0x50, zip = h[0] === 0x50 && h[1] === 0x4B;
            if (ext === 'epub' && !zip || ext === 'pdf' && !pdf) return me.refuse('নামের শেষে .' + ext + ' থাকলেও ফাইলটি ' + ext.toUpperCase() + ' নয়।');
            me.send(null);
        }).catch(function () { me.refuse('ফাইলটি পড়া যাচ্ছে না। আবার বেছে নিন।'); });
    };
    Box.prototype.refuse = function (text) { this.busy = false; this.input.value = ''; this.row.hidden = true; this.file = null; this.say(text, 'bad'); after(false); };
    Box.prototype.stop = function () { this.run = (this.run || 0) + 1; this.busy = false; clearTimeout(this.timer); if (this.xhr) { this.xhr.onload = this.xhr.onerror = this.xhr.ontimeout = null; this.xhr.abort(); this.xhr = null; } };
    Box.prototype.post = function (extra, piece, onStep, then) {
        var f = new FormData(), x = this.xhr = new XMLHttpRequest();
        f.append('id', this.id); f.append('field', this.field); f.append('name', this.file ? this.file.name : '-'); f.append('size', this.file ? this.file.size : 1);
        Object.keys(extra).forEach(function (k) { f.append(k, extra[k]); });
        if (piece) f.append('piece', piece, 'piece.bin');
        x.open('POST', form.dataset.upload); x.timeout = 180000;
        x.setRequestHeader('X-CSRF-TOKEN', csrf); x.setRequestHeader('Accept', 'application/json'); x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        if (onStep) x.upload.onprogress = onStep;
        x.onload = function () { var d = {}; try { d = JSON.parse(x.responseText); } catch (e) { /* a page instead of an answer */ } then(x.status, d); };
        x.onerror = x.ontimeout = function () { then(0, {}); };
        x.send(f);
    };
    /** Send the piece that starts at `from`; null asks the site how much it already has. */
    Box.prototype.send = function (from) {
        var me = this, piece = from === null ? null : this.file.slice(from, from + (this.piece || 1048576));
        this.post(from === null ? {} : { offset: from }, piece, function (e) { if (e.lengthComputable && piece) me.show(from + Math.min(piece.size, e.loaded)); }, function (status, d) {
            if (status === 200 && d.done) return me.finish(d);
            if (status === 200 && d.offset !== undefined) { me.tries = 0; me.got = d.offset; me.piece = d.piece || me.piece; me.show(d.offset); return me.send(d.offset); }
            if (status === 409) return me.send(d.offset);
            if (status === 401 || status === 419) return me.halt('লগইনের মেয়াদ শেষ। অন্য ট্যাবে লগইন করে এই পাতা আবার খুলুন। যতটুকু উঠেছে, একই ফাইল বেছে নিলে সেখান থেকে চলবে।');
            if (status === 422 || status === 507) return me.refuse(d.message || 'ফাইলটি নেওয়া গেল না।');
            // the line dropped or the server is busy: wait a little longer each time
            if (++me.tries > 6) return me.halt('আপলোড থেমে গেছে। নেট ঠিক হলে “আবার চেষ্টা” চাপুন, যেখানে থেমেছে সেখান থেকে চলবে।');
            me.show(from === null ? me.got || 0 : from, 'সংযোগ নেই, আবার চেষ্টা হচ্ছে…');
            me.timer = setTimeout(function () { me.send(null); }, Math.min(15000, 1000 * Math.pow(2, me.tries - 1)));
        });
    };
    Box.prototype.halt = function (text) { this.busy = false; this.again.hidden = false; this.say(text, 'bad'); after(false); };
    Box.prototype.cancel = function () {
        this.stop();
        var id = this.token.value || this.id;
        if (id) { this.id = id; this.post({ cancel: 1 }, null, null, function () {}); }
        this.token.value = ''; this.input.value = ''; this.file = null; this.id = null; this.row.hidden = true; this.root.classList.remove('is-done'); this.say('');
        if (this.field === 'cover_image') cover(null);
        if (this.field === 'file_path') ['f-title', 'f-isbn', 'f-pages'].forEach(function (i) { set(i, ''); });
        if (this.field === 'file_path' && boxes.sample_file_path && boxes.sample_file_path.made) boxes.sample_file_path.cancel();
        after(false);
    };
    Box.prototype.finish = function (d) {
        this.busy = false; this.xhr = null; this.token.value = d.token; this.input.value = '';
        this.root.classList.add('is-done'); this.show(this.file.size, mb(this.file.size) + ', আপলোড হয়েছে');
        var off = this.root.querySelector('[name^="remove_"]'); if (off) off.checked = false;
        this.say(this.made ? 'বইয়ের প্রথম ' + bn(this.made) + ' পৃষ্ঠা দিয়ে নমুনা তৈরি হয়েছে।' : '', 'good');
        if (d.warnings && d.warnings.length) this.say(d.warnings, 'add');
        if (this.field === 'cover_image') cover(this.file);
        else if (this.field !== 'sample_file_path') { fill(d.meta || {}); if (this.field === 'file_path') sample(this.file); }
        after(true);
    };

    /** What a file filled in goes away with that file, unless the author changed it. */
    function set(id, v) {
        var n = $(id);
        if (!n || n.value.trim() && n.value !== n._auto || !v && !n._auto) return false;
        n.value = n._auto = v ? String(v) : ''; n.dispatchEvent(new Event('input', { bubbles: true }));
        return !!v;
    }
    /** Empty fields get what the book says about itself; nothing the author typed is touched. */
    function fill(m) {
        var told = [], put = function (id, v, name) { if (set(id, v)) told.push(name); };
        put('f-title', m.title, 'নাম'); put('f-isbn', m.isbn, 'ISBN');
        if ($('f-pages') && $('f-pages').value === '0') $('f-pages').value = '';
        put('f-pages', m.pages, 'পৃষ্ঠা');
        if (m.author || m.language || m.chapters) {
            var facts = [m.author && 'লেখক ' + m.author, m.chapters && bn(m.chapters) + 'টি অধ্যায়', m.language && 'ভাষা ' + m.language].filter(Boolean).join(', ');
            boxes.file_path.say('ফাইলে আছে: ' + facts + '।' + (told.length ? ' নিজে থেকে বসেছে: ' + told.join(', ') + '।' : ''), 'add');
        }
    }
    function cover(file) { var i = $('coverShow') || $('ebookCoverPreviewImg'); if (!i) return; if (i._url) URL.revokeObjectURL(i._url); if (file) { i._old = i._old || i.getAttribute('src') || ''; i._url = URL.createObjectURL(file); i.src = i._url; } else if (i._old !== undefined) i.src = i._old; i.hidden = !i.getAttribute('src'); i.classList.toggle('d-none', i.hidden); }

    // ── sample of a PDF: its first pages, drawn here, as a small PDF of their own (EPUB samples are cut on the site) ──
    var lib = null;
    function pdfjs() {
        return lib || (lib = new Promise(function (ok, no) {
            var s = document.createElement('script'); s.src = form.dataset.pdf;
            s.onload = function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = form.dataset.pdfWorker; ok(window.pdfjsLib); };
            s.onerror = function () { lib = null; no(new Error('pdf')); }; document.head.appendChild(s);
        }));
    }
    function sample(file) {
        var box = boxes.sample_file_path;
        if (!box || !form.dataset.pdf || !/\.pdf$/i.test(file.name)) { if (box && box.made) box.cancel(); return; }
        if (box.busy && !box.made || box.token.value && !box.made) return;                  // the author gave one
        if (box.root.querySelector('[data-up-now]')) { box.say('আগের নমুনাটিই থাকবে। বই বদলে গেলে নতুন নমুনা দিন, বা “সরিয়ে দিন” বেছে নিন।', 'warn'); return; }
        var turn = sample.turn = (sample.turn || 0) + 1, url = URL.createObjectURL(file), shots = [];
        box.making = true; box.say('নমুনা তৈরি হচ্ছে…');
        pdfjs().then(function (P) { return P.getDocument({ url: url, isEvalSupported: false }).promise; }).then(function (doc) {
            set('f-pages', doc.numPages);
            var n = Math.min(+($('f-preview_page_limit') || {}).value || 16, Math.floor(doc.numPages * .15));
            if (n < 1) throw new Error('short');
            var step = function (i) {
                if (turn !== sample.turn) throw new Error('old');
                if (i > n) return;
                return doc.getPage(i).then(function (page) {
                    var v = page.getViewport({ scale: 1 }), k = 1100 / v.width, vp = page.getViewport({ scale: k }), c = document.createElement('canvas');
                    c.width = Math.round(vp.width); c.height = Math.round(vp.height);
                    var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
                    return page.render({ canvasContext: g, viewport: vp }).promise.then(function () { return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', .8); }); })
                        .then(function (b) { return b.arrayBuffer(); }).then(function (a) { shots.push({ jpg: new Uint8Array(a), pw: c.width, ph: c.height, w: v.width, h: v.height }); c.width = 0; return step(i + 1); });
                });
            };
            return step(1).then(function () { doc.destroy(); });
        }).then(function () {
            if (turn !== sample.turn) return;
            box.making = false; box.made = shots.length;
            box.start(new File([pdfOf(shots)], 'নমুনা.pdf', { type: 'application/pdf' }), numberOf('sample' + Date.now() + Math.random()));
        }).catch(function (e) {
            if (e.message === 'old') return;
            box.making = false;
            box.say(e.message === 'short' ? 'বইটি ছোট, তাই নিজে থেকে নমুনা হলো না। চাইলে আলাদা নমুনা দিন।' : 'নিজে থেকে নমুনা তৈরি হলো না। চাইলে আলাদা নমুনা দিন।', 'warn');
            after(true);
        }).finally(function () { URL.revokeObjectURL(url); });
    }
    /** A PDF with one picture on each page. */
    function pdfOf(shots) {
        var enc = new TextEncoder(), parts = [], at = 0, where = [], put = function (d) { var b = typeof d === 'string' ? enc.encode(d) : d; parts.push(b); at += b.length; };
        var obj = function (n, body) { where[n] = at; put(n + ' 0 obj\n'); [].concat(body).forEach(put); put('\nendobj\n'); };
        put('%PDF-1.4\n');
        obj(1, '<< /Type /Catalog /Pages 2 0 R >>');
        obj(2, '<< /Type /Pages /Count ' + shots.length + ' /Kids [' + shots.map(function (s, i) { return (3 + i * 3) + ' 0 R'; }).join(' ') + '] >>');
        shots.forEach(function (s, i) {
            var n = 3 + i * 3, draw = 'q ' + s.w.toFixed(2) + ' 0 0 ' + s.h.toFixed(2) + ' 0 0 cm /P Do Q';
            obj(n, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + s.w.toFixed(2) + ' ' + s.h.toFixed(2) + '] /Contents ' + (n + 1) + ' 0 R /Resources << /XObject << /P ' + (n + 2) + ' 0 R >> >> >>');
            obj(n + 1, '<< /Length ' + draw.length + ' >>\nstream\n' + draw + '\nendstream');
            obj(n + 2, ['<< /Type /XObject /Subtype /Image /Width ' + s.pw + ' /Height ' + s.ph + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + s.jpg.length + ' >>\nstream\n', s.jpg, '\nendstream']);
        });
        var start = at, total = where.length;
        put('xref\n0 ' + total + '\n0000000000 65535 f \n');
        for (var i = 1; i < total; i++) put(('0000000000' + where[i]).slice(-10) + ' 00000 n \n');
        put('trailer\n<< /Size ' + total + ' /Root 1 0 R >>\nstartxref\n' + start + '\n%%EOF');
        return new Blob(parts, { type: 'application/pdf' });
    }

    Array.prototype.forEach.call(form.querySelectorAll('[data-up]'), function (r) { boxes[r.dataset.up] = new Box(r); });
    var limitT = null;
    if ($('f-preview_page_limit')) $('f-preview_page_limit').addEventListener('input', function () {
        clearTimeout(limitT);
        limitT = setTimeout(function () { var m = boxes.file_path, s = boxes.sample_file_path; if (s.made && m.file) { s.stop(); sample(m.file); } }, 900);
    });

    // ── sending the form ──
    var send = $('ebookSend') || document.getElementById('btnSubmitEbookForm'), face = send ? send.innerHTML : '';
    function busy() { return Object.keys(boxes).some(function (k) { return boxes[k].busy || boxes[k].making; }); }
    function tell(text, bad) { var p = $('formSay'); if (p) { p.textContent = text; p.classList.toggle('is-bad', !!bad); } }
    function after(ok) {
        if (!waiting || busy()) return;
        waiting = false; if (send) { send.disabled = false; send.innerHTML = face; }
        if (ok && !Object.keys(boxes).some(function (k) { return boxes[k].root.classList.contains('is-bad'); })) form.requestSubmit(); else tell('ফাইলে সমস্যা আছে। ঠিক করে আবার জমা দিন।', true);
    }
    form.addEventListener('submit', function (e) {
        if (sent) { e.preventDefault(); return; }
        var lack = Object.keys(boxes).map(function (k) { return boxes[k]; }).filter(function (b) { return b.root.hasAttribute('data-needed') && !b.token.value && !b.busy; })[0];
        if (lack) { e.preventDefault(); lack.say('বইয়ের মূল ফাইলটি দিন।', 'bad'); lack.root.scrollIntoView({ block: 'center' }); lack.input.focus(); return; }
        if (busy()) { e.preventDefault(); waiting = true; tell('আপলোড শেষ হলেই নিজে থেকে জমা হবে। পাতাটি খোলা রাখুন।'); if (send) { send.disabled = true; send.textContent = 'আপলোড শেষ হওয়ার অপেক্ষা…'; } return; }
        sent = true;
        setTimeout(function () { if (send) { send.disabled = true; send.textContent = 'জমা হচ্ছে…'; } }, 0);
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { sent = false; if (send) { send.disabled = false; send.innerHTML = face; } } });
    window.addEventListener('beforeunload', function (e) { if (busy() && !sent) { e.preventDefault(); e.returnValue = ''; } });
    window.addEventListener('online', function () { Object.keys(boxes).forEach(function (k) { var b = boxes[k]; if (b.busy && b.tries) { clearTimeout(b.timer); b.send(null); } else if (!b.again.hidden && b.file) b.start(b.file, b.id); }); });

    // ── the author's form only ──
    var price = $('f-price');
    if (price && $('myShare')) { var share = function () { $('myShare').textContent = '৳' + bn(((parseFloat(price.value) || 0) * price.dataset.share / 100).toFixed(2).replace(/\.00$/, '')); }; price.addEventListener('input', share); share(); }
    var add = $('addCategory'), name = $('newCategory');
    if (add) {
        var addNow = function () {
            var out = $('categorySay');
            if (!name.value.trim()) { out.textContent = 'বিষয়ের নাম লিখুন।'; return; }
            add.disabled = true;
            fetch(add.dataset.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ name: name.value.trim() }) })
                .then(function (r) { return r.json(); }).then(function (d) {
                    out.textContent = d.message || 'যোগ করা গেল না।';
                    if (!d.success) return;
                    var sel = $('f-category_id'), o = Array.prototype.filter.call(sel.options, function (x) { return +x.value === d.id; })[0] || sel.appendChild(new Option(d.name, d.id));
                    o.selected = true; name.value = '';
                }).catch(function () { out.textContent = 'যোগ করা গেল না। আবার চেষ্টা করুন।'; }).finally(function () { add.disabled = false; });
        };
        add.addEventListener('click', addNow);
        name.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addNow(); } });
    }
})();

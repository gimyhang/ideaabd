/* One campaign's page in the admin panel. Every button carries data-cp="name"; the list is always read back from the server,
   so a count, a filter and a row never disagree with what is saved. */
(function () {
    'use strict';
    const page = document.getElementById('campaignPage');
    if (!page) return;
    const cfg = JSON.parse(document.getElementById('cpConfig').textContent);
    const $ = (s, el) => (el || document).querySelector(s);
    const $$ = (s, el) => Array.from((el || document).querySelectorAll(s));
    const bn = n => String(n).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]);
    const filter = $('#cpFilter');
    const rows = $('#cpRows');
    const picked = new Set();

    /* ---- messages and questions ---- */
    let toastTimer;
    window.showToast = function (msg, bad) {
        const box = document.createElement('template');
        box.innerHTML = String(msg);                       // the card designer sends markup; only its words are shown
        let t = $('.cp-toast');
        if (!t) { t = document.createElement('div'); t.setAttribute('role', 'status'); document.body.append(t); }
        t.className = 'cp-toast' + (bad ? ' is-bad' : '');
        t.textContent = box.content.textContent.trim();
        t.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { t.hidden = true; t.remove(); }, bad ? 7000 : 4000);
    };
    const toast = window.showToast;

    function el(tag, cls, text) {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    /** Opens a question; answers with the pressed key's value, or null when closed. */
    function ask({title, text, quote, keys, check, type}) {
        return new Promise(done => {
            const d = el('dialog', 'cp-ask' + (type ? ' cp-ask--' + type : ''));
            d.append(el('h2', '', title));
            if (text) d.append(el('p', '', text));
            if (quote) d.append(el('blockquote', '', quote));
            let tick = null;
            if (check) {
                const l = el('label', 'cp-check');
                tick = el('input', 'form-check-input');
                tick.type = 'checkbox';
                tick.checked = check.on;
                l.append(tick, ' ' + check.label);
                d.append(l);
            }
            const bar = el('div', 'cp-ask__keys');
            const back = el('button', 'btn btn-light', 'থাক');
            back.type = 'button';
            back.onclick = () => d.close();
            bar.append(back);
            let answer = null;
            keys.forEach(k => {
                const b = el('button', 'btn ' + (k.cls || 'btn-primary'), k.label);
                b.type = 'button';
                b.onclick = () => { answer = {value: k.value ?? true, checked: tick ? tick.checked : false}; d.close(); };
                bar.append(b);
            });
            d.append(bar);
            d.addEventListener('close', () => { d.remove(); done(answer); });
            document.body.append(d);
            d.showModal();
            back.focus();
        });
    }

    /* ---- talking to the server ---- */
    const token = () => $('meta[name="csrf-token"]').content;
    async function freshToken() {
        const r = await fetch('/auth/csrf-token', {headers: {Accept: 'application/json'}});
        const t = r.ok ? (await r.json()).csrf_token : '';
        if (t) {
            $('meta[name="csrf-token"]').content = t;
            $$('input[name="_token"]').forEach(i => { i.value = t; });
        }
    }

    /** Sends and answers with the server's JSON; a refusal is thrown with its own words. */
    async function send(url, data, retried) {
        const body = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) Object.entries(data || {}).forEach(([k, v]) => body.append(k, v));
        body.set('_token', token());
        let r;
        try {
            r = await fetch(url, {method: 'POST', body, headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token()}});
        } catch (e) {
            throw new Error('ইন্টারনেট সংযোগ পাওয়া যাচ্ছে না। সংযোগ দেখে আবার চেষ্টা করুন।');
        }
        if (r.status === 419 && !retried) { await freshToken(); return send(url, body, true); }
        const j = await r.json().catch(() => ({}));
        if (!r.ok || j.success === false) {
            const first = j.errors ? Object.values(j.errors).flat().join('\n') : '';
            throw new Error(first || (r.status === 403 ? 'এই কাজের অনুমতি আপনার নেই।' : r.status === 413 ? 'ফাইলটি বেশি বড়।' : j.message) || 'কাজটি হয়নি। একটু পরে আবার চেষ্টা করুন।');
        }
        return j;
    }

    async function html(url) {
        const r = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
        if (!r.ok) throw new Error(r.status === 403 ? 'এই অংশ দেখার অনুমতি আপনার নেই।' : 'আনা যায়নি। আবার চেষ্টা করুন।');
        return r.text();
    }

    /** Puts fetched markup in place; scripts inside run once, after their markup is there. */
    function place(box, markup) {
        box.innerHTML = markup;
        $$('script', box).forEach(old => {
            const s = document.createElement('script');
            Array.from(old.attributes).forEach(a => s.setAttribute(a.name, a.value));
            s.textContent = old.textContent;
            old.replaceWith(s);
        });
    }

    const loaded = {};
    const script = src => loaded[src] ||= new Promise((ok, no) => {
        const s = document.createElement('script');
        s.src = src;
        s.onload = ok;
        s.onerror = () => { delete loaded[src]; s.remove(); no(new Error('ফাইল আনা যায়নি। আবার চেষ্টা করুন।')); };
        document.head.append(s);
    });
    const style = href => loaded[href] ||= new Promise(ok => {
        const l = document.createElement('link');
        l.rel = 'stylesheet';
        l.href = href;
        l.onload = l.onerror = ok;
        document.head.append(l);
    });

    /* ---- the list ---- */
    const SHARED = ['search', 'status', 'payment_status', 'division', 'district', 'category', 'has_conflict', 'conflict_type', 'sort'];
    function filters(all) {
        const p = new URLSearchParams();
        new FormData(filter).forEach((v, k) => {
            v = String(v).trim();
            if (v && !(k === 'sort' && v === 'latest') && !(k === 'per_page' && v === cfg.per) && (all || SHARED.includes(k))) p.set(k, v);
        });
        return p;
    }
    const narrowed = () => { const p = filters(); p.delete('sort'); return p.toString() !== ''; };

    let listCall = 0;
    async function list({pageNo, mark, quiet} = {}) {
        const mine = ++listCall;
        const p = filters(true);
        if (pageNo > 1) p.set('page', pageNo);
        const box = $('#cpList');
        if (!quiet) box.setAttribute('aria-busy', 'true');
        try {
            const ask = new URLSearchParams(p);
            ask.set('rows', '1');
            const r = await fetch(cfg.show + '?' + ask, {headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            if (mine !== listCall) return;               // a newer question is already on its way
            if (!r.ok) throw new Error('তালিকা আনা যায়নি। পাতাটি আবার খুলুন।');
            const j = await r.json();
            if (mine !== listCall) return;
            if (pageNo > 1 && !/data-id=/.test(j.rows) && j.total) return list({pageNo: pageNo - 1, mark});
            rows.innerHTML = j.rows;
            $('#cpPager').innerHTML = j.pager;
            counts(j.counts);
            $('#cpFoundWord').textContent = narrowed() ? 'এই বাছাইয়ে' : 'মোট';
            $('#cpClear').hidden = !narrowed();
            const q = p.toString();
            history.replaceState(null, '', cfg.show + (q ? '?' + q : ''));
            files();
            // a tick stays only on someone who can still be seen
            const here = new Set($$('.participant-row', rows).map(t => t.dataset.id));
            picked.forEach(id => { if (!here.has(id)) picked.delete(id); });
            bulkBar();
            const row = mark && $('#regRow_' + mark);
            if (row) { row.classList.add('is-new'); setTimeout(() => row.classList.remove('is-new'), 2500); }
        } catch (e) {
            if (mine === listCall) toast(e.message, true);
        } finally {
            if (mine === listCall) box.removeAttribute('aria-busy');
        }
    }
    const pageNow = () => Number(new URLSearchParams(location.search).get('page')) || 1;

    function counts(c) {
        Object.entries(c || {}).forEach(([k, n]) => $$('[data-count="' + k + '"]').forEach(e => { e.textContent = n; }));
        const clash = $('[data-clash]', filter);
        clash.hidden = c && c.conflicts === '০' && clash.getAttribute('aria-pressed') !== 'true';
    }

    /** The CSV and print links always mean the people now on the list. */
    function files() {
        const p = filters();
        $$('a[data-file]').forEach(a => {
            const u = new URL(a.href, location.href);
            SHARED.forEach(k => u.searchParams.delete(k));
            p.forEach((v, k) => u.searchParams.set(k, v));
            if ('all' in a.dataset && !p.get('status')) u.searchParams.set('status', 'all');
            a.href = u;
        });
    }

    /** After something changed: the list again, and any open tab that shows people. */
    async function refresh(mark) {
        await list({pageNo: pageNow(), mark, quiet: true});
        ['geo', 'littlemag'].forEach(t => {
            const pane = $('#cpPane-' + t);
            if (!pane) return;
            pane.dataset.lazy = t;
            if (!pane.hidden) openTab(t);
        });
    }

    function districts(keep) {
        const sel = filter.elements.district;
        const div = filter.elements.division.value;
        const only = cfg.divisions[div];
        sel.length = 1;
        cfg.districts.forEach(([name, n]) => {
            if (only && !only.includes(name)) return;
            sel.add(new Option(name + ' (' + bn(n) + ')', name, false, name === keep));
        });
        if (keep && sel.value !== keep && (!only || only.includes(keep))) sel.add(new Option(keep, keep, false, true));
    }

    /* ---- ticks ---- */
    function bulkBar() {
        const boxes = $$('.participant-select-check', rows);
        boxes.forEach(b => { b.checked = picked.has(b.value); });
        const all = $('#cpPickAll');
        if (all) {
            all.checked = boxes.length > 0 && boxes.every(b => b.checked);
            all.indeterminate = picked.size > 0 && !all.checked;
        }
        const bar = $('#cpBulk');
        if (bar) { bar.hidden = !picked.size; $('#cpPicked').textContent = bn(picked.size); }
        const n = $('#cpSmsPicked');
        if (n) n.textContent = bn(picked.size);
    }

    const BULK = {
        approve: ['অনুমোদন করবেন?', 'অনুমোদন করুন', 'btn-success', true], reject: ['নিবন্ধন বাতিল করবেন?', 'বাতিল করুন', 'btn-danger', true],
        mark_pending: ['আবার অপেক্ষমাণ করবেন?', 'অপেক্ষমাণ করুন', 'btn-primary', false], mark_attended: ['উপস্থিত লিখবেন?', 'উপস্থিত লিখুন', 'btn-success', false],
        select_scholarship: ['বৃত্তির জন্য বাছবেন?', 'বাছুন', 'btn-success', true], verify_payment: ['পেমেন্ট যাচাই করা হয়েছে?', 'হ্যাঁ, যাচাই হয়েছে', 'btn-success', false],
        delete: ['নিবন্ধন মুছে ফেলবেন?', 'মুছে ফেলুন', 'btn-danger', false],
    };

    async function bulk(action) {
        const [title, label, cls, sms] = BULK[action];
        const a = await ask({title, text: bn(picked.size) + ' জনকে বেছেছেন।' + (action === 'delete' ? '\nমানুষগুলোর অ্যাকাউন্ট থাকবে, শুধু এই ক্যাম্পেইনের নিবন্ধন মুছবে।' : ''),
            check: sms ? {label: 'যাঁদের অবস্থা বদলাবে, তাঁদের এসএমএস পাঠান', on: false} : null, keys: [{label, cls}]});
        if (!a) return;
        const j = await send(cfg.bulk, {action, selected_ids: JSON.stringify([...picked].map(Number)), send_sms: a.checked ? 1 : 0});
        picked.clear();
        toast(j.message);
        await refresh();
    }

    /* ---- tabs ---- */
    async function openTab(name, focus) {
        $$('[data-cp="tab"]').forEach(b => {
            const on = b.dataset.tab === name;
            b.setAttribute('aria-selected', on);
            b.tabIndex = on ? 0 : -1;
            if (on && focus) b.focus();
        });
        $$('.cp-pane').forEach(p => { p.hidden = p.id !== 'cpPane-' + name; });
        const q = name === 'participants' ? filters(true) : new URLSearchParams({tab: name});
        history.replaceState(null, '', cfg.show + (String(q) ? '?' + q : ''));
        const pane = $('#cpPane-' + name);
        if (!pane.dataset.lazy) return;
        delete pane.dataset.lazy;
        try {
            if (name === 'form') await style(cfg.cardCss);
            place(pane, await html(cfg.tab.replace('__TAB__', name)));
        } catch (e) {
            pane.dataset.lazy = name;
            pane.innerHTML = '<p class="cp-wait"></p>';
            pane.firstChild.textContent = e.message + ' ';
            const b = el('button', 'cp-key', 'আবার চেষ্টা করুন');
            b.type = 'button';
            b.dataset.cp = 'tab';
            b.dataset.tab = name;
            pane.firstChild.append(b);
        }
    }

    /* ---- one person's windows ---- */
    const WINDOWS = {details: 'viewDetailsModal', edit: 'editRegModal', sms: 'smsModal', viva: 'vivaModal'};
    async function openPerson(id, which) {
        const box = $('#cpDialogs');
        place(box, await html(cfg.dialogs.replace('__ID__', id)));
        const m = document.getElementById(WINDOWS[which] + id);
        if (!m) throw new Error('এই জানালাটি খোলার অনুমতি আপনার নেই।');
        bootstrap.Modal.getOrCreateInstance(m).show();
        $$('[data-sms-count]', m).forEach(smsCount);
    }
    const closeModal = f => { const m = f.closest('.modal'); const i = m && bootstrap.Modal.getInstance(m); if (i) i.hide(); };

    function fail(form, message) {
        const p = $('.cp-err', form);
        if (!p) return toast(message, true);
        p.textContent = message;
        p.hidden = !message;
        if (message) p.scrollIntoView({block: 'nearest'});
    }

    /* ---- SMS size, the way the gateway counts it ---- */
    function smsCount(area) {
        const out = document.getElementById(area.dataset.smsCount);
        const t = area.value;
        if (!t.trim()) { out.textContent = 'কিছু লেখা হয়নি'; return; }
        const plain = /^[\n\r\x20-\x7e]*$/.test(t);
        const n = plain ? t.length + (t.match(/[\[\]{}^~|\\]/g) || []).length : t.length;
        const [one, many] = plain ? [160, 153] : [70, 67];
        const parts = n <= one ? 1 : Math.ceil(n / many);
        out.textContent = bn(n) + ' অক্ষর, জনপ্রতি ' + bn(parts) + 'টি এসএমএস' + (/\{[a-z_]+\}/.test(t) ? '। নাম বা লিংক বসলে বাড়বে, পাঠানোর আগে ঠিক সংখ্যা দেখানো হবে।' : '');
    }
    const typed = area => area.dispatchEvent(new Event('input', {bubbles: true}));

    /* ---- photo ---- */
    function photo({src, name, no}) {
        const d = el('dialog', 'cp-ask cp-ask--photo');
        const i = el('img');
        i.src = src;
        i.alt = name + '-এর ছবি';
        const bar = el('div', 'cp-ask__keys');
        const a = el('a', 'btn btn-light', 'ছবি নামান');
        a.href = src;
        a.download = 'photo-' + no;
        const b = el('button', 'btn btn-primary', 'বন্ধ করুন');
        b.type = 'button';
        b.onclick = () => d.close();
        bar.append(a, b);
        d.append(el('h2', '', name), i, bar);
        d.onclick = e => { if (e.target === d) d.close(); };
        d.addEventListener('close', () => d.remove());
        document.body.append(d);
        d.showModal();
    }

    async function cut(input, src) {
        await Promise.all([style(cfg.cropper[0]), script(cfg.cropper[1])]);
        const d = el('dialog', 'cp-ask cp-ask--cut');
        const wrap = el('div', 'cp-cut');
        const img = el('img');
        img.alt = '';
        wrap.append(img);
        const bar = el('div', 'cp-ask__keys');
        let c;
        const key = (label, cls, fn) => { const b = el('button', 'btn ' + cls, label); b.type = 'button'; b.onclick = fn; bar.append(b); };
        key('থাক', 'btn-light', () => d.close());
        key('ঘোরান', 'btn-light', () => c && c.rotate(90));
        key('এই অংশ রাখুন', 'btn-primary', () => {
            const canvas = c && c.getCroppedCanvas({width: 720, height: 720, imageSmoothingQuality: 'high', fillColor: '#fff'});
            if (!canvas) return;
            const data = canvas.toDataURL('image/jpeg', .9);
            input.form.elements.cropped_photo_data.value = data;
            show(input, data);
            d.close();
        });
        d.append(el('h2', '', 'ছবির যে অংশ রাখবেন'), wrap, bar);
        d.addEventListener('close', () => { if (c) c.destroy(); d.remove(); });
        document.body.append(d);
        d.showModal();
        img.onload = () => { c = new Cropper(img, {aspectRatio: 1, viewMode: 1, dragMode: 'move', autoCropArea: .9}); };
        img.onerror = () => { d.close(); toast('ছবিটি খোলা যাচ্ছে না। JPG, PNG বা WebP ছবি দিন।', true); };
        img.src = src;
    }
    function show(input, src) {
        const box = document.getElementById(input.dataset.crop);
        const i = el('img');
        i.src = src;
        i.alt = 'নতুন ছবি';
        box.replaceChildren(i);
    }

    /* ---- the card designer: markup, its own script and the picture maker come only when asked for ---- */
    async function card() {
        if (!$('#cardDesignModal')) {
            const [markup] = await Promise.all([html(cfg.tab.replace('__TAB__', 'card')), style(cfg.cardCss), script(cfg.card[0])]);
            place($('#cpCard'), markup);
            await script(cfg.card[1]);
        }
        bootstrap.Modal.getOrCreateInstance($('#cardDesignModal')).show();
    }

    /* ---- group SMS: count first, then ask, then send ---- */
    function broadcast(group) {
        const f = $('#cpSmsForm');
        $('[data-group-filter]', f).hidden = !narrowed();
        $('[data-group-picked]', f).hidden = !picked.size;
        const r = $('[name="target_group"][value="' + group + '"]', f);
        if (r) r.checked = true;
        const now = $('[name="target_group"]:checked', f);
        if (!now || now.closest('label').hidden) $('[name="target_group"]', f).checked = true;
        fail(f, '');
        bootstrap.Modal.getOrCreateInstance($('#cpSms')).show();
    }
    async function sendBroadcast(f) {
        const data = () => {
            const d = new FormData(f);
            d.set('selected_ids', JSON.stringify([...picked].map(Number)));
            if (d.get('target_group') === 'filtered') filters().forEach((v, k) => d.set(k, v));
            return d;
        };
        const first = data();
        first.set('dry_run', '1');
        const j = await send(f.action, first);
        const left = [j.no_phone ? bn(j.no_phone) + ' জনের ঠিক নম্বর নেই' : '', j.repeated ? bn(j.repeated) + ' জনের নম্বর অন্যের সঙ্গে এক, একবারই যাবে' : ''].filter(Boolean).join('। ');
        const yes = await ask({title: bn(j.recipients) + ' জনকে পাঠাবেন?', text: 'মোট ' + bn(j.parts) + 'টি এসএমএস খরচ হবে।' + (left ? '\n' + left + '।' : '') + '\nপ্রথম জন এটি পড়বেন:', quote: j.sample, keys: [{label: 'পাঠান'}]});
        if (!yes) return;
        const done = await send(f.action, data());
        closeModal(f);
        toast(done.message);
    }

    /* ---- what each button does ---- */
    const DO = {
        tab: b => openTab(b.dataset.tab),
        pill: b => {
            const clash = 'clash' in b.dataset;
            filter.elements.status.value = clash ? '' : b.dataset.status;
            filter.elements.has_conflict.value = clash ? '1' : '';
            filter.elements.conflict_type.value = '';
            pills();
            return list();
        },
        'clash-type': b => { filter.elements.conflict_type.value = b.dataset.type; pills(); return list(); },
        clear: () => {
            ['search', 'status', 'has_conflict', 'conflict_type', 'division', 'district', 'category', 'payment_status'].forEach(n => { if (filter.elements[n]) filter.elements[n].value = ''; });
            districts('');
            pills();
            return list();
        },
        find: b => { DO.clearQuiet(); filter.elements.search.value = b.dataset.q; return list(); },
        clearQuiet: () => {
            ['status', 'has_conflict', 'conflict_type', 'division', 'district', 'category', 'payment_status'].forEach(n => { if (filter.elements[n]) filter.elements[n].value = ''; });
            districts('');
            pills();
        },
        district: b => {
            DO.clearQuiet();
            filter.elements.search.value = '';
            if (b.dataset.division) filter.elements.division.value = b.dataset.division;
            districts(b.dataset.district);
            openTab('participants', true);
            return list();
        },
        dialog: b => openPerson(b.dataset.id, b.dataset.which),
        photo: b => photo(b.dataset),
        crop: b => {
            const input = document.getElementById(b.dataset.cropFor);
            const img = $('img', document.getElementById(input.dataset.crop));
            if (img) return cut(input, img.src);
        },
        fold: b => { $$('.cp-div', b.closest('.cp-pane')).forEach(d => { d.open = b.dataset.open === '1'; }); },
        unpick: () => { picked.clear(); bulkBar(); },
        bulk: b => bulk(b.dataset.action),
        broadcast: b => broadcast(b.dataset.group),
        card,
        status: async b => {
            const {to, name, url} = b.dataset;
            const [title, label, cls] = {confirmed: ['অনুমোদন করবেন?', 'অনুমোদন করুন', 'btn-success'], rejected: ['নিবন্ধন বাতিল করবেন?', 'বাতিল করুন', 'btn-danger'], pending: ['আবার অপেক্ষমাণ করবেন?', 'অপেক্ষমাণ করুন', 'btn-primary']}[to];
            const a = await ask({title, text: name, check: to === 'pending' ? null : {label: 'এসএমএসে জানিয়ে দিন', on: to === 'confirmed'}, keys: [{label, cls}]});
            if (!a) return;
            await done(await send(url, {status: to, send_sms: a.checked ? 1 : 0}), b);
        },
        award: async b => {
            const won = b.dataset.won === '1';
            const a = await ask({title: won ? 'বাছাই থেকে বাদ দেবেন?' : 'বৃত্তির জন্য বাছবেন?', text: b.dataset.name, keys: [{label: won ? 'বাদ দিন' : 'বাছুন', cls: won ? 'btn-danger' : 'btn-success'}]});
            if (a) await done(await send(b.dataset.url), b);
        },
        writer: async b => {
            const a = await ask({title: 'সম্পাদক থেকে লেখক করবেন?', text: b.dataset.name + '\nপত্রিকার নাম আলাদা রাখা থাকবে, আবার সম্পাদক করলে ফিরে আসবে।', keys: [{label: 'লেখক করুন'}]});
            if (a) await done(await send(b.dataset.url), b);
        },
        delete: async b => {
            const a = await ask({title: 'নিবন্ধন মুছে ফেলবেন?', text: b.dataset.name + '\nতাঁর অ্যাকাউন্ট থাকবে, শুধু এই নিবন্ধন মুছবে।', keys: [{label: 'মুছে ফেলুন', cls: 'btn-danger'}]});
            if (!a) return;
            const j = await send(b.dataset.url, {_method: 'DELETE'});
            closeModal(b);
            await done(j, b);
        },
        'geo-fix': async b => done(await send(b.dataset.url, {target_division: b.dataset.to}), b),
        'geo-all': async b => {
            const a = await ask({title: 'সবার বিভাগ ঠিক করবেন?', text: 'যাঁদের বিভাগ জেলার সঙ্গে মেলে না, জেলা দেখে তাঁদের বিভাগ বসবে। জেলা বদলাবে না।', keys: [{label: 'ঠিক করুন'}]});
            if (a) await done(await send(b.dataset.url), b);
        },
        'phone-sync': async b => {
            const a = await ask({title: 'কোন নম্বরটি ঠিক?', text: 'ফরমে ' + b.dataset.form + '\nঅ্যাকাউন্টে ' + b.dataset.account + '\nঅ্যাকাউন্টের নম্বর বদলালে তিনি নতুন নম্বর দিয়ে লগইন করবেন।',
                keys: [{label: 'ফরমের নম্বর', value: 'to_user', cls: 'btn-light'}, {label: 'অ্যাকাউন্টের নম্বর', value: 'to_reg'}]});
            if (a) await done(await send(b.dataset.url, {direction: a.value}), b);
        },
        'open-close': async b => {
            const on = b.dataset.active === '1';
            const a = await ask({title: on ? 'নিবন্ধন বন্ধ করবেন?' : 'নিবন্ধন চালু করবেন?', text: on ? 'ফরমে আর কেউ নতুন আবেদন করতে পারবেন না। আগের নিবন্ধন সব থাকবে।' : 'ফরমের লিংক থেকে আবার আবেদন করা যাবে।', keys: [{label: on ? 'বন্ধ করুন' : 'চালু করুন', cls: on ? 'btn-danger' : 'btn-success'}]});
            if (!a) return;
            const j = await send(b.dataset.url, {is_active: on ? 0 : 1});
            toast(j.message);
            setTimeout(() => location.reload(), 700);        // the closed state may also depend on the date and the seats
        },
    };
    async function done(j, b) {
        toast(j.message);
        const tr = b && b.closest('[data-id]');
        await refresh(tr ? tr.dataset.id : null);
    }

    function pills() {
        const clash = filter.elements.has_conflict.value === '1';
        $$('[data-cp="pill"]').forEach(b => b.setAttribute('aria-pressed', 'clash' in b.dataset ? clash : !clash && b.dataset.status === filter.elements.status.value));
        $$('[data-cp="clash-type"]').forEach(b => b.setAttribute('aria-pressed', b.dataset.type === filter.elements.conflict_type.value));
        $('#cpClashBar').hidden = !clash;
    }

    document.addEventListener('click', async e => {
        const copy = e.target.closest('.copy-btn');
        if (copy && copy.dataset.copy) {
            try { await navigator.clipboard.writeText(copy.dataset.copy); } catch (x) {
                const t = el('textarea'); t.value = copy.dataset.copy; document.body.append(t); t.select(); document.execCommand('copy'); t.remove();
            }
            return toast('কপি হয়েছে: ' + copy.dataset.copy);
        }
        const fill = e.target.closest('[data-fill]');
        if (fill) { const a = document.getElementById(fill.dataset.fill); a.value = fill.dataset.text; typed(a); a.focus(); return; }
        const tag = e.target.closest('[data-tag]');
        if (tag && tag.dataset.into) { const a = document.getElementById(tag.dataset.into); a.setRangeText(tag.dataset.tag, a.selectionStart, a.selectionEnd, 'end'); typed(a); a.focus(); return; }
        const link = e.target.closest('#cpPager a[href]');
        if (link) {
            e.preventDefault();
            await list({pageNo: Number(new URL(link.href).searchParams.get('page')) || 1});
            $('#cpList').scrollIntoView({block: 'start', behavior: 'smooth'});
            return;
        }
        const b = e.target.closest('[data-cp]');
        if (!b || !Object.hasOwn(DO, b.dataset.cp) || b.disabled) return;
        b.disabled = true;                                    // one press, one action
        try { await DO[b.dataset.cp](b); } catch (x) { toast(x.message, true); } finally { b.disabled = false; }
    });

    document.addEventListener('keydown', e => {
        const t = e.target.closest('[role="tab"][data-cp="tab"]');
        if (!t || !['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(e.key)) return;
        e.preventDefault();
        const all = $$('[role="tab"][data-cp="tab"]');
        const i = all.indexOf(t);
        openTab(all[{ArrowRight: (i + 1) % all.length, ArrowLeft: (i + all.length - 1) % all.length, Home: 0, End: all.length - 1}[e.key]].dataset.tab, true);
    });

    let typing;
    document.addEventListener('input', e => {
        const t = e.target;
        if (t.dataset.smsCount) smsCount(t);
        if (t.matches('[data-viva]')) {
            const f = t.form;
            const sum = $$('[data-viva]', f).reduce((a, i) => a + (parseFloat(i.value) || 0), 0);
            $('[data-viva-total]', f).textContent = bn(sum);
        }
        if (t.name === 'search' && t.form === filter) { clearTimeout(typing); typing = setTimeout(() => list(), 350); }
        if (t.dataset.cpFilter) {
            const pane = t.closest('.cp-pane');
            const q = t.value.trim().toLowerCase();
            let any = false;
            $$('[data-text]', pane).forEach(r => { r.hidden = q !== '' && !r.dataset.text.includes(q); any = any || !r.hidden; });
            $$('section[data-cp-group]', pane).forEach(g => { g.hidden = !$('[data-text]:not([hidden])', g); });
            $$('.cp-div', pane).forEach(d => { const has = !!$('[data-text]:not([hidden])', d); d.hidden = !has; if (q && has) d.open = true; });
            const no = $('[data-cp-nomatch]', pane);
            if (no) no.hidden = any || !q;
        }
    });

    document.addEventListener('change', e => {
        const t = e.target;
        if (t.id === 'cpPickAll') { $$('.participant-select-check', rows).forEach(b => t.checked ? picked.add(b.value) : picked.delete(b.value)); bulkBar(); return; }
        if (t.matches('.participant-select-check')) { t.checked ? picked.add(t.value) : picked.delete(t.value); bulkBar(); return; }
        if (t.form === filter && t.tagName === 'SELECT') {
            if (t.name === 'division') districts(filter.elements.district.value);
            list();
            return;
        }
        if (t.dataset.abroad) { $$('[data-place]', t.form).forEach(p => { p.hidden = p.dataset.place !== t.dataset.abroad; }); return; }
        if (t.dataset.divFor) {                               // a district of another division no longer fits
            const d = document.getElementById(t.dataset.divFor);
            const own = cfg.divisions[t.value];
            if (own && d.value && Object.values(cfg.divisions).flat().includes(d.value) && !own.includes(d.value)) d.value = '';
            const l = document.getElementById('cpDistricts');
            l.replaceChildren(...(own || Object.values(cfg.divisions).flat()).map(n => new Option(n, n)));
            return;
        }
        if (t.matches('input[type="file"][data-crop]') && t.files[0]) {
            t.form.elements.cropped_photo_data.value = '';
            const url = URL.createObjectURL(t.files[0]);
            show(t, url);
            cut(t, url).catch(x => toast(x.message, true));
        }
    });

    document.addEventListener('submit', async e => {
        const f = e.target;
        if (f === filter) { e.preventDefault(); clearTimeout(typing); return list(); }
        const mass = f.id === 'cpSmsForm';
        if (!mass && !f.matches('form[data-cp-form]')) return;
        e.preventDefault();
        const b = e.submitter || $('[type="submit"]', f);
        b.disabled = true;
        fail(f, '');
        try {
            if (mass) { await sendBroadcast(f); return; }
            const j = await send(f.action, new FormData(f));
            closeModal(f);
            const kind = f.dataset.cpForm;
            if (kind === 'reload') { toast(j.message); return location.reload(); }
            if (kind === 'title') {
                ['headerTitle', 'breadcrumbTitle'].forEach(i => { document.getElementById(i).textContent = j.title; });
                const h = $('#headerBadge');
                if (h) h.textContent = j.badge_text || '';
                const a = $('#cpPublicLink');
                a.href = a.textContent = j.public_url;
                $('#cpPublicCopy').dataset.copy = j.public_url;
                document.title = j.title + ' — ideaabd';
                return toast(j.message);
            }
            if (kind === 'add') { f.reset(); $('#adPhoto').innerHTML = '<i class="fa-solid fa-user" aria-hidden="true"></i>'; f.elements.cropped_photo_data.value = ''; }
            toast(j.message || 'সংরক্ষণ হয়েছে।');
            const id = /registrations\/(\d+)/.exec(f.action);
            await refresh(j.registration ? j.registration.id : id && id[1]);
        } catch (x) { fail(f, x.message); } finally { b.disabled = false; }
    });

    districts(filter.elements.district.dataset.now);
    bulkBar();
    const start = $('.cp-pane:not([hidden])');
    if (start.dataset.lazy) openTab(start.dataset.lazy);
    if (new URLSearchParams(location.search).has('sms') && $('#cpSmsForm')) broadcast('confirmed');   // from the list of campaigns
}());

/* Admin › Settings — AJAX save with conflict guard, unsaved-changes guard + draft recovery,
 * twin-field sync, search, live health, cache, backup, restorable history */
(function () {
    'use strict';

    var form = document.getElementById('systemSettingsForm');
    if (!form) return;

    var csrf = (form.querySelector('input[name="_token"]') || {}).value || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var $ = function (s, c) { return (c || document).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
    var esc = function (v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    };
    var JSON_HEADERS = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf };

    /* one question box for the whole page */
    function ask(title, text, yes, danger) {
        if (typeof window.SwalConfirm !== 'function' || !window.Swal) return Promise.resolve(window.confirm(title + '\n\n' + text));
        return window.SwalConfirm({ title: title, text: text, icon: 'warning', isDanger: !!danger, confirmButtonText: esc(yes), cancelButtonText: 'না' })
            .then(function (r) { return r.isConfirmed; });
    }

    function toast(msg, bad, actions) {
        var el = document.createElement('div');
        el.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:2000;max-width:min(440px,90vw);padding:10px 14px;border-radius:12px;font-size:13px;font-weight:600;color:#fff;box-shadow:0 12px 30px -10px rgba(0,0,0,.5);display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:' + (bad ? '#dc2626' : '#0f172a');
        var t = document.createElement('span'); t.textContent = msg; el.appendChild(t);
        (actions || []).forEach(function (a) {
            var b = document.createElement('button');
            b.type = 'button'; b.textContent = a.label;
            b.style.cssText = 'border:1px solid rgba(255,255,255,.4);background:transparent;color:#fff;border-radius:8px;padding:3px 10px;font-size:12px;font-weight:700;cursor:pointer';
            b.addEventListener('click', function () { el.remove(); a.run(); });
            el.appendChild(b);
        });
        document.body.appendChild(el);
        setTimeout(function () { el.remove(); }, actions && actions.length ? 15000 : (bad ? 4500 : 2600));
        return el;
    }

    /* ---------- dirty tracking ---------- */
    function serialize() {
        var parts = [];
        new FormData(form).forEach(function (v, k) {
            if (k === '_token' || k === '_version') return;
            parts.push(k + '=' + (v instanceof File ? 'file:' + v.name + ':' + v.size : v));
        });
        return parts.join('&');
    }
    var baseline = serialize(), forced = false, saving = false, ready = false;
    // The slide and menu editors keep their work in two hidden fields
    var LISTS = { home_hero_slides: 'tab-hero', header_menu_items: 'tab-menu' };
    function lists() {
        var out = {};
        Object.keys(LISTS).forEach(function (id) { out[id] = (document.getElementById(id) || {}).value || ''; });
        return out;
    }
    var listsAtStart = lists();
    var bar = document.getElementById('stSave');
    var barText = bar ? bar.querySelector('b') : null;
    // Other scripts on this page fill/normalise fields after DOMContentLoaded (sliders, colour pickers…);
    // take the baseline once they have settled so that does not count as an edit.
    window.addEventListener('load', function () { setTimeout(function () { baseline = serialize(); listsAtStart = lists(); ready = true; refresh(); offerDraft(); }, 500); });

    function isDirty() { return forced || serialize() !== baseline; }
    function refresh() {
        if (!ready) return;
        var dirty = isDirty(), now = lists();
        bar.classList.toggle('show', dirty);
        Object.keys(LISTS).forEach(function (id) {
            var btn = document.querySelector('[data-bs-target="#' + LISTS[id] + '"]');
            if (btn) btn.classList.toggle('st-dirty', now[id] !== listsAtStart[id]);
        });
        if (!dirty) { $$('.nav-link.st-dirty').forEach(function (b) { b.classList.remove('st-dirty'); }); clearTimeout(draftTimer); }
        if (dirty && barText) {
            var tabs = $$('.nav-link.st-dirty').map(function (b) { return b.textContent.trim(); });
            barText.innerHTML = '<i class="fa-solid fa-circle-exclamation me-1"></i> সেভ করা হয়নি' + (tabs.length ? ' · ' + esc(tabs.join(', ')) : '');
        }
        if (dirty) scheduleDraft();
    }
    var t;
    function schedule() { clearTimeout(t); t = setTimeout(refresh, 120); }

    function markTab(el) {
        var pane = el.closest && el.closest('.tab-pane'); if (!pane) return;
        var btn = document.querySelector('[data-bs-target="#' + pane.id + '"]');
        if (btn) btn.classList.add('st-dirty');
    }
    form.addEventListener('input', function (e) { markTab(e.target); schedule(); });
    form.addEventListener('change', function (e) { markTab(e.target); schedule(); });
    // Buttons that add, move or remove something change the form without an input event: look again after a click.
    form.addEventListener('click', function (e) { if (e.target.closest('button')) schedule(); });
    window.stTouch = schedule;
    window.addEventListener('beforeunload', function (e) { if (!saving && isDirty()) { e.preventDefault(); e.returnValue = ''; } });

    function clean() {
        baseline = serialize(); listsAtStart = lists(); forced = false;
        $$('.nav-link.st-dirty').forEach(function (b) { b.classList.remove('st-dirty'); });
        clearDraft(); refresh();
    }

    /* ---------- twin fields: one fact, one value ---------- */
    form.addEventListener('input', function (e) {
        var g = e.target.getAttribute && e.target.getAttribute('data-sync'); if (!g) return;
        $$('[data-sync="' + g + '"]', form).forEach(function (o) {
            if (o !== e.target && o.value !== e.target.value) { o.value = e.target.value; markTab(o); }
        });
    });

    /* ---------- draft recovery (survives a crash or closed tab) ---------- */
    var DRAFT_KEY = 'st-draft:' + location.pathname;
    var draftTimer;
    // name → value; repeated names (board_role[] …) are numbered: board_role[]@0, board_role[]@1
    function eachField(run) {
        var seen = {};
        $$('input, select, textarea', form).forEach(function (el) {
            if (!el.name || el.name === '_token' || el.name === '_version' || el.disabled) return;
            var type = (el.type || '').toLowerCase();
            if (['file', 'hidden', 'password', 'submit', 'button'].indexOf(type) > -1) return;
            var key = el.name;
            if (/\[\]$/.test(key)) { seen[key] = (seen[key] || 0) + 1; key += '@' + (seen[el.name] - 1); }
            if (type === 'checkbox') key += '#' + el.value;
            run(el, key, type);
        });
    }
    function draftFields() {
        var out = {};
        eachField(function (el, key, type) {
            if (type === 'radio') { if (el.checked) out[key] = el.value; return; }
            out[key] = type === 'checkbox' ? (el.checked ? '1' : '0') : el.value;
        });
        var l = lists();
        Object.keys(l).forEach(function (id) { out['list:' + id] = l[id]; });
        return out;
    }
    function scheduleDraft() {
        clearTimeout(draftTimer);
        draftTimer = setTimeout(function () {
            try { localStorage.setItem(DRAFT_KEY, JSON.stringify({ v: (document.getElementById('stVersion') || {}).value || '', at: Date.now(), f: draftFields() })); } catch (e) { }
        }, 1500);
    }
    function clearDraft() { clearTimeout(draftTimer); try { localStorage.removeItem(DRAFT_KEY); } catch (e) { } }
    function applyDraft(d) {
        // as many board rows as the draft had
        var rows = Object.keys(d.f).filter(function (k) { return k.indexOf('board_role[]@') === 0; }).length;
        while (window.addBoardMemberRow && $$('.board-row', form).length < rows) window.addBoardMemberRow();
        $$('.board-row', form).slice(rows).forEach(function (r) { r.remove(); });

        eachField(function (el, key, type) {
            if (!(key in d.f)) return;
            if (type === 'checkbox') el.checked = d.f[key] === '1';
            else if (type === 'radio') el.checked = el.value === d.f[key];
            else el.value = d.f[key];
        });

        var draw = { home_hero_slides: ['heroSlidesData', 'renderHeroSlides'], header_menu_items: ['headerMenuItemsData', 'renderMenuTable'] };
        Object.keys(draw).forEach(function (id) {
            var list; try { list = JSON.parse(d.f['list:' + id] || ''); } catch (e) { return; }
            if (!Array.isArray(list) || typeof window[draw[id][1]] !== 'function') return;
            window[draw[id][0]] = list;
            window[draw[id][1]]();
        });
        $$('input[type="range"]', form).forEach(function (r) { r.dispatchEvent(new Event('input', { bubbles: true })); });
        ['primary', 'secondary'].forEach(function (w) { if (window.syncColor) window.syncColor(w, document.getElementById(w + 'ColorInput').value); });
        ['updateLiveNoticePreview', 'updateInvoicePreview', 'updateDesignerPreview'].forEach(function (fn) { if (typeof window[fn] === 'function') window[fn](); });
        schedule();
    }
    function offerDraft() {
        var raw; try { raw = localStorage.getItem(DRAFT_KEY); } catch (e) { return; }
        if (!raw) return;
        var d; try { d = JSON.parse(raw); } catch (e) { clearDraft(); return; }
        var ver = (document.getElementById('stVersion') || {}).value || '';
        if (!d || !d.f || d.v !== ver) { clearDraft(); return; }          // settings changed since: the draft is stale
        var cur = draftFields(), same = Object.keys(d.f).every(function (k) { return cur[k] === d.f[k]; });
        if (same) { clearDraft(); return; }
        var mins = Math.max(1, Math.round((Date.now() - d.at) / 60000));
        toast(mins.toLocaleString('bn-BD') + ' মিনিট আগের সেভ না-করা লেখা পাওয়া গেছে।', false, [
            { label: 'ফিরিয়ে আনুন', run: function () { applyDraft(d); toast('লেখা ফিরে এসেছে। দেখে নিয়ে সেভ করুন।'); } },
            { label: 'মুছে দিন', run: clearDraft }
        ]);
    }

    /* ---------- save (AJAX) with conflict guard ---------- */
    form.addEventListener('invalid', function (e) {
        var pane = e.target.closest('.tab-pane');
        if (pane && !pane.classList.contains('active') && window.bootstrap) {
            var btn = document.querySelector('[data-bs-target="#' + pane.id + '"]');
            if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
        }
    }, true);

    function setBusy(on) {
        var buttons = [document.getElementById('stSaveBtn'), document.getElementById('stSaveTop')].filter(Boolean);
        buttons.forEach(function (b) {
            if (on) { b.dataset.html = b.innerHTML; b.disabled = true; b.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> সেভ হচ্ছে'; }
            else { b.disabled = false; if (b.dataset.html) b.innerHTML = b.dataset.html; }
        });
    }

    // "gateways.bkash.number" → gateways[bkash][number]; "board_name.1" → the second board_name[]
    function findField(key) {
        var parts = key.split('.'), list = parts.length === 2 && /^\d+$/.test(parts[1]) ? form.elements[parts[0] + '[]'] : null;
        if (list) return list.length !== undefined && !list.tagName ? list[+parts[1]] : list;
        var f = form.elements[parts[0] + parts.slice(1).map(function (p) { return '[' + p + ']'; }).join('')];
        return f && f.length !== undefined && !f.tagName ? f[f.length - 1] : f;
    }

    function send(force) {
        saving = true; setBusy(true);
        var fd = new FormData(form);
        if (force) fd.append('force', '1');
        return fetch(form.action, { method: 'POST', headers: JSON_HEADERS, body: fd })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, status: r.status, d: d }; }); })
            .then(function (res) {
                if (res.status === 409 && res.d.conflict) {
                    var v = document.getElementById('stVersion'); if (v && res.d.version) v.dataset.latest = res.d.version;
                    saving = false; setBusy(false);
                    return ask('আরেকজন সেটিংস বদলেছেন', res.d.message + ' আপনারটা সেভ করলে তাঁর বদল মুছে যাবে। তাঁরটা দেখতে চাইলে পাতাটি রিলোড করুন।', 'আমারটাই সেভ করুন', true).then(function (yes) {
                        if (yes) return send(true);
                        toast('সেভ হয়নি।', true);
                    });
                }
                if (res.status === 422 && res.d.errors) {
                    var first = Object.keys(res.d.errors)[0], field = findField(first);
                    if (field && field.closest) {
                        var pane = field.closest('.tab-pane'), btn = pane && document.querySelector('[data-bs-target="#' + pane.id + '"]');
                        if (btn && window.bootstrap) bootstrap.Tab.getOrCreateInstance(btn).show();
                        if (field.focus) field.focus();
                    }
                    throw new Error(res.d.errors[first][0]);
                }
                if (!res.ok || !res.d.success) throw new Error(res.status === 419 ? 'অনেকক্ষণ খোলা ছিল বলে সেশন শেষ। পাতাটি রিলোড করুন, লেখা ফিরে পাবেন।' : (res.status < 500 && res.d.message) || 'সেভ হয়নি (' + res.status + ')। আবার চেষ্টা করুন।');
                var ver = document.getElementById('stVersion'); if (ver && res.d.version) ver.value = res.d.version;
                toast(res.d.message || 'সেটিংস সেভ হয়েছে।');
                if (res.d.theme && window.AdminTheme) {          // this browser remembers its own theme: keep it in step
                    window.AdminTheme.setColors(res.d.theme.primary_color, res.d.theme.secondary_color, null, true);
                    window.AdminTheme.setMode(res.d.theme.default_mode, true);
                    window.AdminTheme.setSidebarTheme(res.d.theme.sidebar_theme, true);
                    window.AdminTheme.setFont(res.d.theme.font_family, true);
                }
                clean(); historyStale = true; if ($('#tab-system.active')) loadHistory();
                if (res.d.reload) { saving = true; setTimeout(function () { location.reload(); }, 700); }
            })
            .catch(function (err) { toast(err instanceof TypeError ? 'সেভ হয়নি। ইন্টারনেট সংযোগ দেখুন।' : err.message, true); })
            .finally(function () { if (saving) { saving = false; setBusy(false); } });
    }

    form.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        e.preventDefault();
        if (!saving) send(false);
    });
    var saveBtn = document.getElementById('stSaveBtn');
    if (saveBtn) saveBtn.addEventListener('click', function () { form.requestSubmit(); });
    var discard = document.getElementById('stDiscard');
    if (discard) discard.addEventListener('click', function () {
        ask('সব পরিবর্তন বাতিল করবেন?', 'সেভ না-করা সব লেখা ও ছবি মুছে যাবে। এটি ফেরানো যাবে না।', 'হ্যাঁ, বাতিল করুন', true).then(function (yes) {
            if (!yes) return;
            saving = true; clearDraft(); location.reload();
        });
    });

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); form.requestSubmit(); }
        if (e.key === '/' && !/input|textarea|select/i.test((document.activeElement || {}).tagName || '') && !(document.activeElement || {}).isContentEditable) {
            var s = document.getElementById('stSearch'); if (s) { e.preventDefault(); s.focus(); s.select(); }
        }
    });

    /* ---------- maintenance switch needs a second look ---------- */
    var maint = document.getElementById('maintSwitch');
    if (maint) maint.addEventListener('change', function () {
        if (!maint.checked) return;
        ask('মেইনটেন্যান্স চালু করবেন?', 'সেভ করার পর দর্শকরা সাইটের বদলে মেইনটেন্যান্সের বার্তা দেখবেন। অ্যাডমিনরা ঢুকতে পারবেন।', 'চালু করুন', true).then(function (yes) {
            if (!yes) { maint.checked = false; schedule(); }
        });
    });

    /* ---------- search ---------- */
    var search = document.getElementById('stSearch'), count = document.getElementById('stSearchCount');
    var NODES = 'label, .form-label, h4, h5, h6, small, th, .form-text, legend, .nav-link span';
    // The page is in Bangla; these let the old English names find the same settings.
    var WORDS = [['name', 'নাম'], ['tagline', 'ট্যাগলাইন'], ['logo', 'লোগো'], ['favicon', 'ফেভিকন'], ['login', 'লগইন'], ['banner', 'ব্যানার'], ['share', 'শেয়ার'], ['image picture photo', 'ছবি'], ['slide hero slider', 'স্লাইড'], ['menu', 'মেনু'],
        ['theme', 'থিম'], ['color colour', 'রং'], ['font', 'ফন্ট'], ['sidebar', 'সাইডবার'], ['mode dark light', 'মোড'], ['notice announcement', 'নোটিশ'], ['delivery shipping', 'ডেলিভারি'], ['dhaka', 'ঢাকা'], ['gift wrap', 'গিফট'], ['threshold free', 'ফ্রি'],
        ['coupon', 'কুপন'], ['discount value', 'ছাড়'], ['offer', 'অফার'], ['helpline phone hotline', 'হেল্পলাইন'], ['phone number', 'নম্বর'], ['whatsapp', 'হোয়াটসঅ্যাপ'], ['email mail', 'ইমেইল'], ['bkash', 'বিকাশ'], ['nagad', 'নগদ'], ['rocket', 'রকেট'], ['bank', 'ব্যাংক'],
        ['cod cash', 'ক্যাশ অন'], ['payment gateway', 'পেমেন্ট'], ['account', 'অ্যাকাউন্ট'], ['branch', 'শাখা'], ['invoice', 'ইনভয়েস'], ['address', 'ঠিকানা'], ['website', 'ওয়েবসাইট'], ['terms policy', 'শর্ত'], ['return refund', 'ফেরত'], ['publisher', 'প্রকাশক'], ['editor editorial', 'সম্পাদ'],
        ['board member', 'সদস্য'], ['badge', 'ব্যাজ'], ['title header', 'শিরোনাম'], ['subtitle', 'উপশিরোনাম'], ['quote', 'উক্তি'], ['paragraph statement', 'অনুচ্ছেদ'], ['map', 'ম্যাপ'], ['hours time', 'সময়'], ['friday', 'শুক্রবার'], ['royalty', 'রয়্যালটি'], ['ebook', 'ই-বুক'],
        ['maintenance', 'মেইনটেন্যান্স'], ['cache', 'ক্যাশ'], ['backup export import', 'ব্যাকআপ'], ['history restore', 'হিস্ট্রি'], ['health', 'স্বাস্থ্য'], ['link url', 'লিংক'], ['button', 'বাটন'], ['icon', 'আইকন'], ['designer credit', 'ডিজাইন']];
    function norm(v) { return String(v || '').normalize('NFC').toLowerCase(); }
    function hitText(el) { return norm(el.textContent + ' ' + (el.getAttribute('placeholder') || '')); }

    function runSearch() {
        var q = norm(search.value.trim()), total = 0, firstPane = null, activePane = $('.tab-pane.active', form);
        $$('.st-hit').forEach(function (n) { n.classList.remove('st-hit'); });
        $$('[data-bs-toggle="pill"]').forEach(function (b) { b.classList.remove('st-tab-hit', 'st-tab-none'); b.removeAttribute('data-hits'); });
        if (!q) { count.hidden = true; return; }

        var terms = [q];
        if (q.length > 1) WORDS.forEach(function (w) { if (w[0].split(' ').some(function (en) { return en.indexOf(q) === 0; })) terms.push(norm(w[1])); });
        var matches = function (text) { return terms.some(function (t) { return text.indexOf(t) > -1; }); };
        $$('.tab-pane', form).forEach(function (pane) {
            var hits = 0;
            $$(NODES, pane).forEach(function (n) {
                if (n.closest('.nav')) return;
                if (n.children.length > 4) return;
                if (matches(hitText(n))) { n.classList.add('st-hit'); hits++; }
            });
            $$('input[placeholder], textarea[placeholder]', pane).forEach(function (n) {
                if (matches(norm(n.getAttribute('placeholder')))) { n.classList.add('st-hit'); hits++; }
            });
            var btn = document.querySelector('[data-bs-target="#' + pane.id + '"]');
            if (btn) {
                if (!hits && matches(norm(btn.textContent))) hits = 1;       // the section itself is called that
                if (hits) { btn.classList.add('st-tab-hit'); btn.setAttribute('data-hits', hits); } else { btn.classList.add('st-tab-none'); }
            }
            total += hits;
            if (hits && !firstPane) firstPane = pane;
        });

        count.hidden = false; count.textContent = total ? total.toLocaleString('bn-BD') + 'টি' : 'পাওয়া যায়নি';
        var activeHasHits = activePane && $('.st-hit', activePane);
        if (firstPane && !activeHasHits && window.bootstrap) {
            var b = document.querySelector('[data-bs-target="#' + firstPane.id + '"]');
            if (b) bootstrap.Tab.getOrCreateInstance(b).show();
        }
    }
    var st;
    if (search) {
        search.addEventListener('input', function () { clearTimeout(st); st = setTimeout(runSearch, 160); });
        search.addEventListener('keydown', function (e) { if (e.key === 'Escape') { search.value = ''; runSearch(); search.blur(); } });
    }

    /* ---------- health ---------- */
    var healthBtn = document.getElementById('stHealthRefresh');
    var loadedAt = 0;
    function renderHealth(d) {
        var icons = { ok: 'fa-check', warn: 'fa-exclamation', bad: 'fa-xmark' };
        document.getElementById('stHealth').innerHTML = d.checks.map(function (c) {
            return '<div class="st-check ' + esc(c.state) + '"><span class="st-dot"><i class="fa-solid ' + icons[c.state] + '"></i></span><div><b>' + esc(c.label) + '</b><span class="d">' + esc(c.detail) + '</span></div></div>';
        }).join('');
        var sc = document.getElementById('stScore');
        sc.textContent = d.score + '/100'; sc.className = 'st-score ' + (d.score >= 85 ? 'ok' : (d.score >= 60 ? 'warn' : 'bad'));
        document.getElementById('stMeta').innerHTML = Object.keys(d.meta).map(function (k) { return '<span><b>' + esc(k) + '</b> ' + esc(d.meta[k]) + '</span>'; }).join('');
        loadedAt = Date.now();
    }
    function loadHealth() {
        if (!healthBtn) return;
        var icon = healthBtn.querySelector('i'); if (icon) icon.classList.add('fa-spin');
        fetch(healthBtn.dataset.healthUrl, { headers: JSON_HEADERS })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); }).then(renderHealth)
            .catch(function () { document.getElementById('stHealth').innerHTML = '<div class="text-danger small">স্বাস্থ্য পরীক্ষা আনা যায়নি।</div>'; })
            .finally(function () { if (icon) icon.classList.remove('fa-spin'); });
    }
    if (healthBtn) {
        healthBtn.addEventListener('click', loadHealth);
        var sysBtn = document.getElementById('tab-system-btn');
        if (sysBtn) sysBtn.addEventListener('shown.bs.tab', function () { if (Date.now() - loadedAt > 20000) loadHealth(); if (historyStale) loadHistory(); });
        if ($('#tab-system.active')) loadHealth();
        setInterval(function () { if (!document.hidden && $('#tab-system.active') && Date.now() - loadedAt > 60000) loadHealth(); }, 30000);
    }

    /* ---------- history (restorable changes) ---------- */
    var histBtn = document.getElementById('stHistoryRefresh'), histBox = document.getElementById('stHistory');
    var historyStale = true;
    function renderHistory(d) {
        if (!d.items.length) { histBox.innerHTML = '<div class="text-muted small py-3">এখনো কোনো পরিবর্তন নেই</div>'; return; }
        histBox.innerHTML = d.items.map(function (it) {
            return '<div class="st-hist"><div class="st-hist-main"><b>' + (/^Restored/.test(it.label) ? 'ফেরানো হয়েছে' : 'সেভ') + '</b> <span class="text-muted">' + esc(it.by) + '</span>'
                + '<div class="st-hist-areas">' + it.areas.map(function (a) { return '<span class="st-chip">' + esc(a) + '</span>'; }).join('') + '<span class="text-muted small">' + it.count.toLocaleString('bn-BD') + 'টি সেটিং</span></div></div>'
                + '<div class="st-hist-when" title="' + esc(it.when) + '">' + esc(it.ago) + '</div>'
                + '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-restore="' + esc(it.id) + '"' + (it.restorable ? '' : ' disabled title="অনেক বড় বলে ফেরানো যাবে না"') + '><i class="fa-solid fa-rotate-left me-1"></i> ফেরান</button></div>';
        }).join('');
    }
    function loadHistory() {
        if (!histBtn) return;
        fetch(histBtn.dataset.url, { headers: JSON_HEADERS })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) { renderHistory(d); historyStale = false; })
            .catch(function () { histBox.innerHTML = '<div class="text-danger small">হিস্ট্রি আনা যায়নি।</div>'; });
    }
    if (histBtn) {
        histBtn.addEventListener('click', loadHistory);
        if ($('#tab-system.active')) loadHistory();
        histBox.addEventListener('click', function (e) {
            var b = e.target.closest('[data-restore]'); if (!b) return;
            ask('এই পরিবর্তনের আগের অবস্থায় ফিরবেন?', isDirty() ? 'সেভ না-করা লেখাগুলো হারিয়ে যাবে।' : 'পরে চাইলে এটিও হিস্ট্রি থেকে ফেরানো যাবে।', 'হ্যাঁ, ফেরান', isDirty()).then(function (yes) {
            if (!yes) return;
            b.disabled = true;
            fetch(histBtn.dataset.restoreUrl + '/' + b.dataset.restore + '/restore', { method: 'POST', headers: JSON_HEADERS })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!res.ok || !res.d.success) throw new Error(res.d.message || 'ফেরানো যায়নি');
                    toast(res.d.message); forced = false; baseline = serialize(); clearDraft(); saving = true; setTimeout(function () { location.reload(); }, 700);
                })
                .catch(function (err) { toast(err.message, true); b.disabled = false; });
            });
        });
    }

    /* ---------- cache ---------- */
    function clearCache(type, btn) {
        var wrap = document.getElementById('stCache');
        if (type === 'all' && btn !== true) {
            ask('সব ক্যাশ পরিষ্কার করবেন?', 'পরের কয়েকটি পাতা খুলতে একটু বেশি সময় লাগতে পারে। কেউ লগইন কোডের অপেক্ষায় থাকলে তাঁকে নতুন কোড নিতে হবে।', 'পরিষ্কার করুন').then(function (yes) { if (yes) clearCache(type, true); });
            return;
        }
        if (btn === true) btn = $('[data-cache="all"]');
        var fd = new FormData(); fd.append('type', type);
        if (btn) btn.disabled = true;
        fetch(wrap.dataset.url, { method: 'POST', headers: JSON_HEADERS, body: fd })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
            .then(function (res) { toast(res.d.message || (res.ok ? 'ক্যাশ পরিষ্কার হয়েছে।' : 'হয়নি'), !res.ok); if (res.ok) loadedAt = 0; })
            .catch(function () { toast('ক্যাশ পরিষ্কার করা যায়নি।', true); })
            .finally(function () { if (btn) btn.disabled = false; });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-cache], [data-cache-quick]');
        if (b) clearCache(b.dataset.cache || b.dataset.cacheQuick, b);
    });

    /* ---------- backup import ---------- */
    var imp = document.getElementById('stImport'), impBtn = document.getElementById('stImportBtn');
    if (imp && impBtn) impBtn.addEventListener('click', function () {
        if (!imp.files.length) { toast('আগে ব্যাকআপ ফাইলটি বাছুন।', true); return; }
        ask('ফাইল থেকে সেটিংস ফেরাবেন?', 'এখনকার সেটিংসের জায়গায় ফাইলের সেটিংস বসবে।', 'হ্যাঁ, ফেরান', true).then(function (yes) {
        if (!yes) return;
        var fd = new FormData(); fd.append('file', imp.files[0]);
        impBtn.disabled = true;
        fetch(imp.dataset.url, { method: 'POST', headers: JSON_HEADERS, body: fd })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
            .then(function (res) {
                if (!res.ok || !res.d.success) throw new Error(res.d.message || 'ফেরানো যায়নি');
                toast(res.d.message); saving = true; setTimeout(function () { location.reload(); }, 900);
            })
            .catch(function (err) { toast(err.message, true); })
            .finally(function () { impBtn.disabled = false; });
        });
    });
})();

/* ---------- navigation: keep the open section in view ---------- */
(function () {
    var nav = document.getElementById('settingsTab');
    var main = document.querySelector('.st-main');
    if (!nav || !main) return;
    function reveal(link, smooth) {
        // phones: the nav is one swipeable row — bring the active item into it
        if (nav.scrollWidth > nav.clientWidth) {
            var left = link.offsetLeft - (nav.clientWidth - link.offsetWidth) / 2;
            nav.scrollTo({ left: Math.max(0, left), behavior: smooth ? 'smooth' : 'auto' });
        }
    }
    nav.addEventListener('shown.bs.tab', function (e) {
        reveal(e.target, true);
        // a section opened while scrolled far down starts from its top
        var top = main.getBoundingClientRect().top;
        if (top < 0) {
            var offset = (parseInt(getComputedStyle(document.documentElement).getPropertyValue('--st-top'), 10) || 70) + (nav.scrollWidth > nav.clientWidth ? 64 : 12);
            window.scrollTo({ top: window.scrollY + top - offset, behavior: 'smooth' });
        }
    });
    var active = nav.querySelector('.nav-link.active');
    if (active) setTimeout(function () { reveal(nav.querySelector('.nav-link.active') || active, false); }, 150);
})();

/**
 * Admin › Visitors: one-click AJAX analytics, live feed with filter chips & pause/resume,
 * instant IP block / unblock / bulk-block (with Undo toast, no page reload), and 1-click log cleanup.
 */
(function () {
    'use strict';
    const root = document.getElementById('vrRoot');
    if (!root) return;

    const $ = (s, r) => (r || document).querySelector(s);
    const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
    const bn = (v) => Number(v || 0).toLocaleString('bn-BD');
    const esc = (v) => { const d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; };
    const csrf = () => $('meta[name="csrf-token"]')?.content || '';
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || getComputedStyle(root).getPropertyValue(name).trim();
    const DEVICE_BN = { mobile: 'মোবাইল', desktop: 'ডেস্কটপ', tablet: 'ট্যাবলেট', bot: 'বট' };
    const DEVICE_IC = { mobile: 'fa-mobile-screen', desktop: 'fa-desktop', tablet: 'fa-tablet-screen-button', bot: 'fa-robot' };

    let data = window.vrInitial || {};
    let currentPeriod = root.dataset.period || '7d';
    let trendChart = null, deviceChart = null, tech = 'browsers';

    /* ---------- toast with optional Undo ---------- */
    function toast(ok, msg, undoFn) {
        const wrap = $('#vrToasts');
        if (!wrap) {
            if (window.SwalToast) window.SwalToast(ok ? 'success' : 'error', msg);
            return;
        }
        const el = document.createElement('div');
        el.className = 'vr-toast ' + (ok ? 'vr-toast--ok' : 'vr-toast--err');
        el.innerHTML = `<i class="fa-solid ${ok ? 'fa-circle-check' : 'fa-circle-exclamation'}"></i><span>${esc(msg)}</span>`;
        if (typeof undoFn === 'function') {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'vr-toast__undo';
            btn.textContent = 'আনডু';
            btn.addEventListener('click', () => { el.remove(); undoFn(); });
            el.appendChild(btn);
        }
        wrap.appendChild(el);
        setTimeout(() => el.remove(), undoFn ? 5500 : 3200);
    }

    async function postJson(url, body) {
        const r = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
            credentials: 'same-origin',
        });
        const d = await r.json().catch(() => ({}));
        return { ok: r.ok && d.ok !== false, data: d };
    }

    /* ---------- bars & charts ---------- */
    function bars(el, items, opts) {
        if (!el) return;
        const o = opts || {};
        if (!items || !items.length) { el.innerHTML = '<div class="vr-empty">এই সময়ে তথ্য নেই।</div>'; return; }
        const max = Math.max(...items.map((i) => i.count), 1), total = items.reduce((a, i) => a + i.count, 0) || 1;
        el.innerHTML = items.map((i) => `
            <div class="vr-bar">
                <div class="vr-bar__top"><span class="vr-bar__lb">${o.icon ? o.icon(i) : ''}${esc(o.label ? o.label(i) : i.label)}</span><span class="vr-bar__n">${bn(i.count)} <small>${Math.round(i.count / total * 100)}%</small></span></div>
                <div class="vr-bar__track"><span style="width:${(i.count / max * 100).toFixed(1)}%"></span></div>
            </div>`).join('');
    }

    function kpis() {
        const at = data.all_time || null;
        if (at) {
            const av = $('#vrAllTimeViews'), as = $('#vrAllTimeSub');
            if (av) av.textContent = bn(at.views || 0);
            if (as) as.innerHTML = `<span>${bn(at.uniques || 0)}</span> ইউনিক · স্থায়ী হিসাব`;
        }
        const k = data.kpi || {}, p = data.prev || {};
        const fmt = { views: (v) => bn(v), uniques: (v) => bn(v), ppv: (v) => bn(v), mobile: (v) => bn(v) + '%' };
        $$('[data-kpi]').forEach((card) => {
            const key = card.dataset.kpi, now = Number(k[key] || 0), before = Number(p[key] || 0);
            $('.vr-kpi__v', card).textContent = fmt[key](now);
            const d = $('.vr-kpi__d', card);
            if (!before && !now) { d.innerHTML = ''; return; }
            if (!before) { d.innerHTML = '<span class="is-up"><i class="fa-solid fa-arrow-up"></i> নতুন</span> আগের সময়ের তুলনায়'; return; }
            const pct = Math.round((now - before) / before * 100);
            d.innerHTML = `<span class="${pct >= 0 ? 'is-up' : 'is-down'}"><i class="fa-solid fa-arrow-${pct >= 0 ? 'up' : 'down'}"></i> ${bn(Math.abs(pct))}%</span> আগের সময়ের তুলনায়`;
        });
    }

    function trend() {
        const c = $('#vrTrend');
        if (!c || !window.Chart) return;
        const t = data.trend || { labels: [], views: [], uniques: [] };
        const a = css('--vr-a') || '#2563eb', b = css('--vr-b') || '#10b981';
        const g = c.getContext('2d').createLinearGradient(0, 0, 0, 280);
        g.addColorStop(0, a + '55'); g.addColorStop(1, a + '00');
        const ds = [
            { label: 'ভিউ', data: t.views, borderColor: a, backgroundColor: g, fill: true, tension: 0.35, borderWidth: 2.5, pointRadius: t.labels.length > 31 ? 0 : 3, pointHoverRadius: 5 },
            { label: 'ইউনিক', data: t.uniques, borderColor: b, backgroundColor: 'transparent', tension: 0.35, borderWidth: 2, borderDash: [5, 4], pointRadius: 0, pointHoverRadius: 4 },
        ];
        if (trendChart) { trendChart.data.labels = t.labels; trendChart.data.datasets[0].data = t.views; trendChart.data.datasets[1].data = t.uniques; trendChart.data.datasets[0].pointRadius = ds[0].pointRadius; trendChart.update(); return; }
        trendChart = new Chart(c, {
            type: 'line', data: { labels: t.labels, datasets: ds },
            options: {
                responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: { backgroundColor: '#0f172a', padding: 10, cornerRadius: 8, callbacks: { label: (x) => ` ${x.dataset.label}: ${bn(x.parsed.y)}` } } },
                scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 10, color: '#94a3b8' } }, y: { beginAtZero: true, grid: { color: 'rgba(148,163,184,.18)' }, ticks: { precision: 0, color: '#94a3b8' } } },
            },
        });
    }

    function devices() {
        const items = data.devices || [];
        const total = items.reduce((a, i) => a + i.count, 0) || 1;
        const mob = items.find((i) => i.label === 'mobile');
        $('#vrMobilePct').textContent = bn(Math.round((mob ? mob.count : 0) / total * 100)) + '%';
        bars($('#vrDeviceList'), items, { label: (i) => DEVICE_BN[i.label] || i.label, icon: (i) => `<i class="fa-solid ${DEVICE_IC[i.label] || 'fa-circle'} me-1"></i>` });
        const c = $('#vrDevices');
        if (!c || !window.Chart) return;
        const colors = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#ef4444'];
        const cfg = { labels: items.map((i) => DEVICE_BN[i.label] || i.label), datasets: [{ data: items.map((i) => i.count), backgroundColor: colors, borderWidth: 0, hoverOffset: 6 }] };
        if (deviceChart) { deviceChart.data = cfg; deviceChart.update(); return; }
        deviceChart = new Chart(c, { type: 'doughnut', data: cfg, options: { cutout: '72%', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (x) => ` ${x.label}: ${bn(x.parsed)}` } } } } });
    }

    function heat() {
        const el = $('#vrHeat');
        const h = data.heat || [];
        const max = Math.max(1, ...h.flat());
        const days = ['শনি', 'রবি', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহঃ', 'শুক্র'];
        let html = '<div class="vr-heat__grid"><span></span>';
        for (let x = 0; x < 24; x++) html += `<span class="vr-heat__h">${x % 3 === 0 ? (x === 0 ? '১২a' : (x < 12 ? bn(x) + 'a' : (x === 12 ? '১২p' : bn(x - 12) + 'p'))) : ''}</span>`;
        h.forEach((row, d) => {
            html += `<span class="vr-heat__d">${days[d]}</span>`;
            row.forEach((v, x) => {
                const lvl = v === 0 ? 0 : Math.min(5, Math.ceil(v / max * 5));
                html += `<span class="vr-heat__c l${lvl}" title="${days[d]}, ${x}:00 — ${v} ভিউ"></span>`;
            });
        });
        el.innerHTML = html + '</div><div class="vr-heat__legend">কম <span class="vr-heat__c l1"></span><span class="vr-heat__c l2"></span><span class="vr-heat__c l3"></span><span class="vr-heat__c l4"></span><span class="vr-heat__c l5"></span> বেশি</div>';
    }

    function pages() {
        const rows = data.pages || [];
        const max = Math.max(1, ...rows.map((r) => r.count));
        $('#vrPages').innerHTML = rows.length ? rows.map((r) => `
            <tr>
                <td class="vr-page"><a href="${esc(r.url)}" target="_blank" rel="noopener">${esc(r.title || r.path)}</a><div class="small text-muted text-truncate">${esc(r.path)}</div></td>
                <td class="text-end fw-semibold">${bn(r.count)}</td>
                <td class="text-end text-muted">${bn(r.uniques)}</td>
                <td><div class="vr-bar__track"><span style="width:${(r.count / max * 100).toFixed(1)}%"></span></div></td>
            </tr>`).join('') : '<tr><td colspan="4" class="vr-empty">এই সময়ে তথ্য নেই।</td></tr>';
        const books = data.books || [];
        $('#vrBooks').innerHTML = books.length ? books.map((b) => `<li><a href="${esc(b.url)}" target="_blank" rel="noopener">${esc(b.title)}</a><span>${bn(b.count)}</span></li>`).join('') : '<li class="vr-empty">এই সময়ে তথ্য নেই।</li>';
        $('#vrBuilt').textContent = data.built_at ? 'হালনাগাদ ' + data.built_at : '';
    }

    function render() {
        kpis(); trend(); devices(); heat(); pages();
        bars($('#vrChannels'), data.channels);
        bars($('#vrCountries'), data.countries, { icon: (i) => `<span class="me-1">${esc(i.flag)}</span>` });
        bars($('#vrTech'), data[tech]);
    }

    async function loadPeriod(period, fresh) {
        currentPeriod = period;
        const exp = $('#vrExportBtn');
        if (exp && root.dataset.exportUrl) exp.href = root.dataset.exportUrl + '?period=' + encodeURIComponent(period);
        root.classList.add('is-loading');
        try {
            const url = root.dataset.dataUrl + '?period=' + encodeURIComponent(period) + (fresh ? '&fresh=1' : '');
            const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) throw new Error(r.status);
            data = await r.json();
            render();
            history.replaceState(null, '', '?period=' + period + location.hash);
            return true;
        } catch (err) {
            return false;
        } finally {
            root.classList.remove('is-loading');
        }
    }

    /* ---------- period switch, refresh & section nav ---------- */
    $$('[data-period]').forEach((a) => a.addEventListener('click', async (e) => {
        e.preventDefault();
        $$('[data-period]').forEach((x) => { x.classList.toggle('is-on', x === a); x.setAttribute('aria-selected', x === a ? 'true' : 'false'); });
        const ok = await loadPeriod(a.dataset.period, false);
        if (!ok) location.href = a.href;
    }));

    $('#vrRefreshBtn')?.addEventListener('click', async function () {
        this.classList.add('is-busy');
        const ok = await loadPeriod(currentPeriod, true);
        await poll(true);
        this.classList.remove('is-busy');
        toast(ok, ok ? 'রিপোর্ট ও লাইভ ভিজিট হালনাগাদ হয়েছে।' : 'রিফ্রেশ করা যায়নি।');
    });

    $$('.vr-nav__pill').forEach((p) => p.addEventListener('click', () => {
        $$('.vr-nav__pill').forEach((x) => x.classList.toggle('is-on', x === p));
    }));

    $$('#vrTechSeg [data-tech]').forEach((b) => b.addEventListener('click', () => {
        tech = b.dataset.tech;
        $$('#vrTechSeg [data-tech]').forEach((x) => x.classList.toggle('is-on', x === b));
        bars($('#vrTech'), data[tech]);
    }));

    /* ---------- live DOM sync for blocked list & suspect rows ---------- */
    function renderBlockedList(list) {
        if (!Array.isArray(list)) return;
        const wrap = $('#vrBlockedWrap');
        const cnt = $('#vrBlockedCount'), autoCnt = $('#vrAutoBlockCount');
        if (cnt) cnt.textContent = bnNum(list.length.toLocaleString('en-US'));
        if (autoCnt) autoCnt.textContent = list.filter((x) => x.source === 'auto').length + 'টি স্বয়ংক্রিয়';
        if (!wrap) return;
        if (!list.length) {
            wrap.innerHTML = '<div class="vr-empty">কোনো IP ব্লক করা নেই।</div>';
            return;
        }
        wrap.innerHTML = '<ul class="vr-blist" id="vrBlockedList">' + list.map((b) => `
            <li data-blocked-ip="${esc(b.ip)}">
                <div class="min-w-0">
                    <button type="button" class="vr-ip" data-ip="${esc(b.ip)}">${esc(b.ip)}</button>
                    <span class="vr-tag ${b.source === 'auto' ? 'vr-tag--auto' : 'vr-tag--manual'}">${b.source === 'auto' ? 'স্বয়ংক্রিয়' : 'অ্যাডমিন'}</span>
                    <div class="small text-muted text-truncate">${esc(b.reason)} · ${esc(b.until)}</div>
                </div>
                <button type="button" class="vr-btn vr-btn--soft vr-btn--xs" data-quick-unblock="${esc(b.ip)}" title="এক ক্লিকে আনব্লক">
                    <i class="fa-solid fa-lock-open"></i> আনব্লক
                </button>
            </li>`).join('') + '</ul>';
    }

    function markIpState(ip, isBlocked) {
        const row = $(`tr[data-suspect-ip="${CSS.escape(ip)}"]`);
        if (row) {
            const actCell = $('[data-suspect-act]', row);
            if (actCell) {
                actCell.innerHTML = isBlocked
                    ? `<button type="button" class="vr-btn vr-btn--soft vr-btn--xs" data-quick-unblock="${esc(ip)}"><i class="fa-solid fa-lock-open"></i> আনব্লক</button>`
                    : `<div class="vr-split">
                           <button type="button" class="vr-btn vr-btn--danger vr-btn--xs" data-quick-block="${esc(ip)}" data-duration="1440" data-reason="সন্দেহজনক IP"><i class="fa-solid fa-ban"></i> ২৪ ঘঃ ব্লক</button>
                           <button type="button" class="vr-btn vr-btn--soft vr-btn--xs" data-quick-block="${esc(ip)}" data-duration="forever" data-reason="সন্দেহজনক IP">স্থায়ী</button>
                       </div>`;
            }
        }
        // Update open suspect count badges & bulk button
        const openIps = $$('#vrSuspectTable tr[data-suspect-ip]').filter((tr) => !!$('[data-quick-block]', tr)).map((tr) => tr.dataset.suspectIp);
        $$('[data-suspect-open]').forEach((el) => { el.textContent = openIps.length; });
        const navBadge = $('#vrNavSuspectBadge');
        if (navBadge) { navBadge.textContent = openIps.length; navBadge.hidden = openIps.length === 0; }
        ['#vrBulkBlockBtn', '#vrQuickBulkBlock'].forEach((sel) => {
            const btn = $(sel);
            if (!btn) return;
            btn.dataset.ips = JSON.stringify(openIps);
            btn.hidden = openIps.length === 0;
        });
        // Update matching live feed rows
        $$(`#vrFeed tr[data-row-ip="${CSS.escape(ip)}"]`).forEach((tr) => {
            const qBtn = $('[data-quick-block], [data-quick-unblock]', tr);
            if (qBtn) {
                if (isBlocked) {
                    qBtn.removeAttribute('data-quick-block');
                    qBtn.setAttribute('data-quick-unblock', ip);
                    qBtn.className = 'vr-icbtn vr-icbtn--ok';
                    qBtn.title = 'এক ক্লিকে আনব্লক';
                    qBtn.innerHTML = '<i class="fa-solid fa-lock-open"></i>';
                } else {
                    qBtn.removeAttribute('data-quick-unblock');
                    qBtn.setAttribute('data-quick-block', ip);
                    qBtn.setAttribute('data-duration', '1440');
                    qBtn.className = 'vr-icbtn vr-icbtn--danger';
                    qBtn.title = 'এক ক্লিকে ২৪ ঘঃ ব্লক';
                    qBtn.innerHTML = '<i class="fa-solid fa-ban"></i>';
                }
            }
        });
    }

    async function quickBlock(ip, duration, reason, btn) {
        if (btn) btn.classList.add('is-busy');
        const res = await postJson(root.dataset.blockUrl, { ip, duration: duration || '1440', reason: reason || 'এক-ক্লিক ব্লক' });
        if (btn) btn.classList.remove('is-busy');
        if (res.ok) {
            markIpState(ip, true);
            renderBlockedList(res.data.blocked_list);
            toast(true, res.data.message || `${ip} ব্লক হয়েছে।`, () => quickUnblock(ip));
        } else {
            toast(false, res.data.message || 'ব্লক করা যায়নি।');
        }
    }

    async function quickUnblock(ip, btn) {
        if (btn) btn.classList.add('is-busy');
        const res = await postJson(root.dataset.unblockUrl, { ip });
        if (btn) btn.classList.remove('is-busy');
        if (res.ok) {
            markIpState(ip, false);
            renderBlockedList(res.data.blocked_list);
            toast(true, res.data.message || `${ip} আনব্লক হয়েছে।`);
        } else {
            toast(false, res.data.message || 'আনব্লক করা যায়নি।');
        }
    }

    async function quickBulkBlock(ips, btn) {
        if (!ips || !ips.length) return;
        if (btn) btn.classList.add('is-busy');
        const res = await postJson(root.dataset.blockBulkUrl, { ips, duration: '1440', reason: 'এক-ক্লিকে সন্দেহজনক IP ব্লক' });
        if (btn) btn.classList.remove('is-busy');
        if (res.ok) {
            (res.data.blocked_ips || []).forEach((ip) => markIpState(ip, true));
            renderBlockedList(res.data.blocked_list);
            toast(true, res.data.message || 'সন্দেহজনক IP ব্লক হয়েছে।');
        } else {
            toast(false, res.data.message || 'ব্লক করা যায়নি।');
        }
    }

    /* ---------- manual block form (AJAX, no reload) ---------- */
    $('#vrAddBlockForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(this);
        const ip = String(fd.get('ip') || '').trim();
        const duration = String(fd.get('duration') || 'forever');
        const reason = String(fd.get('reason') || '').trim();
        const btn = $('button[type="submit"]', this);
        await quickBlock(ip, duration, reason || 'অ্যাডমিন ব্লক করেছেন', btn);
        this.reset();
    });

    /* ---------- one-click log cleanup ---------- */
    async function runCleanup(days, btn) {
        if (btn) btn.classList.add('is-busy');
        const res = await postJson(root.dataset.cleanupUrl, { days: Number(days) });
        if (btn) btn.classList.remove('is-busy');
        if (res.ok) {
            const st = res.data.storage;
            if (st) {
                const rEl = $('#vrStorageRows'), mEl = $('#vrStorageMb'), pEl = $('#vrStoragePending');
                if (rEl) rEl.textContent = bnNum(Number(st.rows || 0).toLocaleString('en-US'));
                if (mEl && st.db_mb != null) mEl.textContent = st.db_mb + ' MB';
                if (pEl) pEl.textContent = bnNum(Number(st.pending_days || 0).toLocaleString('en-US'));
            }
            toast(true, res.data.message || 'ক্লিনআপ সম্পন্ন হয়েছে।');
            loadPeriod(currentPeriod, true);
        } else {
            toast(false, res.data.message || 'ক্লিনআপ করা যায়নি।');
        }
    }

    /* ---------- live feed (with filter chips, pause/resume & row actions) ---------- */
    const feed = $('#vrFeed'), search = $('#vrFeedSearch'), autoBtn = $('#vrToggleAuto'), pollBtn = $('#vrPollNow');
    let lastId = 0, timer = null, searching = '', feedFilter = 'all', paused = false;

    /* Age is worked out here from the visit time and kept ticking, so an older row
       never shows a smaller age than a newer one, and the digits are always Bangla. */
    let skew = 0; // this PC's clock minus the server's, so a wrong PC clock doesn't skew the ages
    function ago(ts) {
        const s = Math.max(0, Math.floor(Date.now() / 1000 - skew - ts));
        if (s < 60) return bn(s) + ' সেকেন্ড আগে';
        if (s < 3600) return bn(Math.floor(s / 60)) + ' মিনিট আগে';
        if (s < 86400) return bn(Math.floor(s / 3600)) + ' ঘণ্টা আগে';
        return bn(Math.floor(s / 86400)) + ' দিন আগে';
    }
    setInterval(() => {
        if (document.hidden || !feed) return;
        $$('[data-ts]', feed).forEach((el) => { el.textContent = ago(Number(el.dataset.ts)); });
    }, 5000);

    function rowHtml(r, fresh) {
        const who = r.user ? `<span class="vr-member"><i class="fa-solid fa-user-check"></i> ${esc(r.user)}</span>` : '';
        const bot = r.bot === 'fake' ? '<span class="vr-tag vr-tag--bot" title="Google/Bing সেজেছে, কিন্তু DNS যাচাইয়ে মেলেনি">নকল সার্চ ইঞ্জিন</span>' : r.bot === 'bad' ? '<span class="vr-tag vr-tag--bot">বট</span>' : (r.bot === 'good' ? '<span class="vr-tag vr-tag--good">সার্চ ইঞ্জিন</span>' : '');
        const blk = r.blocked ? '<span class="vr-tag vr-tag--blocked">ব্লক</span>' : '';
        const mine = r.mine ? '<span class="vr-tag vr-tag--good">আপনি</span>' : '';
        const blockBtn = r.mine ? '' : (r.blocked
            ? `<button type="button" class="vr-icbtn vr-icbtn--ok" data-quick-unblock="${esc(r.ip)}" title="এক ক্লিকে আনব্লক"><i class="fa-solid fa-lock-open"></i></button>`
            : `<button type="button" class="vr-icbtn vr-icbtn--danger" data-quick-block="${esc(r.ip)}" data-duration="1440" data-reason="লাইভ ফিড থেকে ব্লক" title="এক ক্লিকে ২৪ ঘঃ ব্লক"><i class="fa-solid fa-ban"></i></button>`);
        return `<tr class="${fresh ? 'is-new' : ''}" data-id="${r.id}" data-row-ip="${esc(r.ip)}">
            <td class="text-nowrap" data-l="সময়"><span title="${esc(r.time)}"${r.ts ? ` data-ts="${Number(r.ts)}"` : ''}>${esc(r.ts ? ago(r.ts) : r.ago)}</span></td>
            <td data-l="ভিজিটর"><button type="button" class="vr-ip" data-ip="${esc(r.ip)}">${esc(r.flag)} ${esc(r.ip)}</button> ${bot}${blk}${mine}<div class="small text-muted">${esc(r.place)} ${who}</div></td>
            <td class="vr-page" data-l="পেজ"><a href="${esc(r.url)}" target="_blank" rel="noopener">${esc(r.title || r.path)}</a><div class="small text-muted text-truncate">${esc(r.path)}</div></td>
            <td data-l="ডিভাইস"><i class="fa-solid ${DEVICE_IC[r.device] || 'fa-desktop'} me-1 text-muted"></i>${esc(r.client)}</td>
            <td data-l="উৎস"><span class="vr-src">${esc(r.source)}</span></td>
            <td class="text-end text-nowrap" data-l="অ্যাকশন">
                <div class="vr-row-acts">
                    <button type="button" class="vr-icbtn" data-copy-ip="${esc(r.ip)}" title="IP কপি"><i class="fa-regular fa-copy"></i></button>
                    ${blockBtn}
                </div>
            </td>
        </tr>`;
    }

    async function poll(forceFull) {
        clearTimeout(timer);
        if (forceFull) lastId = 0;
        const filtered = !!searching || feedFilter !== 'all';
        try {
            const params = new URLSearchParams();
            if (searching) params.set('q', searching);
            if (feedFilter !== 'all') params.set('filter', feedFilter);
            if (!filtered && lastId > 0) params.set('after', String(lastId));
            const r = await fetch(root.dataset.liveUrl + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const d = await r.json();
            if (d.now) skew = Date.now() / 1000 - d.now;
            $('#vrLiveCount').textContent = bn(d.live);
            if (filtered) {
                feed.innerHTML = d.rows.length ? d.rows.map((x) => rowHtml(x, false)).join('') : '<tr><td colspan="6" class="text-center text-muted py-4">মিল পাওয়া যায়নি।</td></tr>';
            } else if (d.rows.length) {
                const first = !lastId;
                if (first) feed.innerHTML = '';
                feed.insertAdjacentHTML('afterbegin', d.rows.map((x) => rowHtml(x, !first)).join(''));
                lastId = Math.max(lastId, ...d.rows.map((x) => x.id));
                $$('tr', feed).slice(60).forEach((tr) => tr.remove());
            } else if (!lastId) {
                feed.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">এখনো কোনো ভিজিট নেই।</td></tr>';
            }
        } catch (e) { /* retry next tick */ }
        if (!filtered && !paused && !document.hidden) timer = setTimeout(() => poll(false), 15000);
    }

    function syncAutoBtn() {
        if (!autoBtn) return;
        const off = paused || !!searching || feedFilter !== 'all';
        autoBtn.classList.toggle('is-off', off);
        autoBtn.innerHTML = paused
            ? '<i class="fa-solid fa-play"></i> <span>বিরতি</span>'
            : (off ? '<i class="fa-solid fa-filter"></i> <span>ফিল্টার</span>' : '<i class="fa-solid fa-pause"></i> <span>স্বয়ংক্রিয়</span>');
    }

    autoBtn?.addEventListener('click', () => {
        paused = !paused;
        syncAutoBtn();
        if (!paused) poll(false);
        else clearTimeout(timer);
    });

    pollBtn?.addEventListener('click', async () => {
        pollBtn.classList.add('is-spinning');
        await poll(true);
        pollBtn.classList.remove('is-spinning');
    });

    $$('#vrFeedFilters [data-filter]').forEach((chip) => chip.addEventListener('click', () => {
        feedFilter = chip.dataset.filter;
        $$('#vrFeedFilters [data-filter]').forEach((x) => x.classList.toggle('is-on', x === chip));
        lastId = 0;
        syncAutoBtn();
        poll(true);
    }));

    let deb = null;
    search?.addEventListener('input', () => {
        clearTimeout(deb);
        deb = setTimeout(() => {
            searching = search.value.trim();
            if (!searching) lastId = 0;
            syncAutoBtn();
            poll(true);
        }, 300);
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !paused && !searching && feedFilter === 'all') poll(false); });
    poll(true);

    /* ---------- delegated one-click handlers (copy, block, unblock, bulk, cleanup, IP modal) ---------- */
    const modalEl = $('#vrIpModal');
    let activeModalIp = '';

    document.addEventListener('click', async (e) => {
        // 1. Copy IP
        const copyBtn = e.target.closest('[data-copy-ip]');
        if (copyBtn) {
            const ip = copyBtn.dataset.copyIp;
            try {
                await navigator.clipboard.writeText(ip);
                toast(true, `${ip} কপি হয়েছে।`);
            } catch {
                toast(false, 'কপি করা যায়নি।');
            }
            return;
        }

        // 2. One-click quick block
        const qb = e.target.closest('[data-quick-block]');
        if (qb) {
            await quickBlock(qb.dataset.quickBlock, qb.dataset.duration || '1440', qb.dataset.reason || 'এক-ক্লিক ব্লক', qb);
            return;
        }

        // 3. One-click quick unblock
        const qu = e.target.closest('[data-quick-unblock]');
        if (qu) {
            await quickUnblock(qu.dataset.quickUnblock, qu);
            return;
        }

        // 4. One-click bulk block
        const bulk = e.target.closest('#vrBulkBlockBtn, #vrQuickBulkBlock');
        if (bulk) {
            let ips = [];
            try { ips = JSON.parse(bulk.dataset.ips || '[]'); } catch {}
            await quickBulkBlock(ips, bulk);
            return;
        }

        // 5. One-click log cleanup
        const cln = e.target.closest('[data-cleanup-days]');
        if (cln) {
            await runCleanup(cln.dataset.cleanupDays, cln);
            return;
        }

        // 6. IP details modal
        const b = e.target.closest('.vr-ip[data-ip]');
        if (!b || !modalEl) return;
        const ip = b.dataset.ip;
        activeModalIp = ip;
        $('#vrIpTitle').textContent = ip;
        const mCopy = $('#vrIpCopyBtn');
        if (mCopy) mCopy.dataset.copyIp = ip;
        $('#vrIpBody').innerHTML = '<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>লোড হচ্ছে…</div>';
        $('#vrIpFoot').innerHTML = '';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        try {
            const r = await fetch(root.dataset.ipUrl + '?ip=' + encodeURIComponent(ip), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const d = await r.json();
            const kind = { bad: '<span class="vr-tag vr-tag--bot">বট / স্ক্রিপ্ট</span>', good: '<span class="vr-tag vr-tag--good">সার্চ ইঞ্জিন</span>', fake: '<span class="vr-tag vr-tag--bot">নকল সার্চ ইঞ্জিন</span>', human: '<span class="vr-tag">মানুষ (ব্রাউজার)</span>' }[d.kind] || '';
            $('#vrIpBody').innerHTML = `
                <div class="vr-ipstats">
                    <div><span>মোট ভিউ</span><b>${bn(d.total)}</b></div>
                    <div><span>২৪ ঘণ্টায়</span><b>${bn(d.day)}</b></div>
                    <div><span>প্রথম দেখা</span><b>${esc(d.first || '—')}</b></div>
                    <div><span>জায়গা</span><b>${esc(d.place || '—')}</b></div>
                </div>
                <div class="small mb-2">${kind} ${d.blocked ? `<span class="vr-tag vr-tag--blocked">ব্লক${d.blocked.until ? ' · ' + esc(d.blocked.until) + ' পর্যন্ত' : ' · স্থায়ী'}</span>` : ''} ${d.mine ? '<span class="vr-tag vr-tag--good">আপনার IP</span>' : ''}</div>
                <div class="small text-muted font-monospace mb-3 vr-ua">${esc(d.agent)}</div>
                <ol class="vr-visits">${d.visits.map((v) => `<li><span>${esc(v.time)}</span><b>${esc(v.title || v.path)}</b><small>${esc(v.path)}</small></li>`).join('')}</ol>`;
            const foot = $('#vrIpFoot');
            if (d.mine) {
                foot.innerHTML = '<span class="small text-muted me-auto">নিজের IP ব্লক করা যায় না।</span>';
            } else if (d.blocked) {
                foot.innerHTML = `<button type="button" class="vr-btn vr-btn--soft" data-modal-unblock="${esc(ip)}"><i class="fa-solid fa-lock-open"></i> এক ক্লিকে আনব্লক</button>`;
            } else {
                foot.innerHTML = `
                    <button type="button" class="vr-btn vr-btn--soft vr-btn--sm" data-modal-block="${esc(ip)}" data-duration="60">১ ঘঃ</button>
                    <button type="button" class="vr-btn vr-btn--danger vr-btn--sm" data-modal-block="${esc(ip)}" data-duration="1440"><i class="fa-solid fa-ban"></i> ২৪ ঘঃ ব্লক</button>
                    <button type="button" class="vr-btn vr-btn--soft vr-btn--sm" data-modal-block="${esc(ip)}" data-duration="10080">৭ দিন</button>
                    <button type="button" class="vr-btn vr-btn--dark vr-btn--sm" data-modal-block="${esc(ip)}" data-duration="forever">স্থায়ী</button>`;
            }
        } catch (err) {
            $('#vrIpBody').innerHTML = '<div class="alert alert-danger">তথ্য আনা যায়নি।</div>';
        }
    });

    modalEl?.addEventListener('click', async (e) => {
        const bl = e.target.closest('[data-modal-block]'), ub = e.target.closest('[data-modal-unblock]');
        if (bl) {
            await quickBlock(bl.dataset.modalBlock, bl.dataset.duration || '1440', 'IP বিস্তারিত থেকে অ্যাডমিন ব্লক করেছেন', bl);
            bootstrap.Modal.getInstance(modalEl)?.hide();
        }
        if (ub) {
            await quickUnblock(ub.dataset.modalUnblock, ub);
            bootstrap.Modal.getInstance(modalEl)?.hide();
        }
    });

    render();
})();

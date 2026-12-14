/**
 * বই চিনুন — find a book from a photo of its cover, its barcode, or its name.
 *
 * Every cover has a small fingerprint on the server (App\Support\CoverSignature): an 8×12 grey grid
 * and a 4×6 colour grid of the cover squeezed to 64×96. This file builds the same fingerprint from
 * the camera picture (inside the on-screen frame) and ranks every book by correlation — lighting and
 * colour cast do not matter, the cover's layout does. Several slightly different crops are tried and
 * the best one counts, so the cover need not sit exactly in the frame.
 */
(function () {
    'use strict';

    const root = document.getElementById('coverScan');
    if (!root) return;

    const $ = id => document.getElementById(id);
    const embed = root.dataset.embed === '1';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const BN = '০১২৩৪৫৬৭৮৯';
    const bn = n => String(n).replace(/\d/g, d => BN[d]);
    const money = n => '৳' + bn(Math.round(Number(n) || 0).toLocaleString('en-IN'));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /* ------------------------------------------------------------ fingerprints */
    const BW = 64, BH = 96, GW = 8, GH = 12, CW = 4, CH = 6;

    // unit vector after removing the mean (so a correlation is a plain dot product)
    function unit(v) {
        let m = 0;
        for (let i = 0; i < v.length; i++) m += v[i];
        m /= v.length;
        let n = 0;
        for (let i = 0; i < v.length; i++) { v[i] -= m; n += v[i] * v[i]; }
        n = Math.sqrt(n) || 1;
        for (let i = 0; i < v.length; i++) v[i] /= n;
        return v;
    }
    // colour: each channel centred on its own mean (a warm or cold photo looks the same)
    function unitColor(v) {
        for (let ch = 0; ch < 3; ch++) {
            let m = 0;
            for (let i = ch; i < v.length; i += 3) m += v[i];
            m /= v.length / 3;
            for (let i = ch; i < v.length; i += 3) v[i] -= m;
        }
        let n = 0;
        for (let i = 0; i < v.length; i++) n += v[i] * v[i];
        n = Math.sqrt(n) || 1;
        for (let i = 0; i < v.length; i++) v[i] /= n;
        return v;
    }
    function parseSig(hex) {
        const g = new Float32Array(GW * GH), c = new Float32Array(CW * CH * 3);
        for (let i = 0; i < g.length; i++) g[i] = parseInt(hex.substr(i * 2, 2), 16);
        const off = g.length * 2;
        for (let i = 0; i < c.length; i++) c[i] = parseInt(hex.substr(off + i * 2, 2), 16);
        return { g: unit(g), c: unitColor(c) };
    }

    // Draw a region of an image/video into 64×96, halving first so a big picture is averaged, not sampled.
    const work = document.createElement('canvas');
    function sigFrom(src, sx, sy, sw, sh) {
        let w = sw, h = sh, from = src, fx = sx, fy = sy;
        while (w > BW * 2 && h > BH * 2) {
            const nw = Math.round(w / 2), nh = Math.round(h / 2);
            const c = document.createElement('canvas');
            c.width = nw; c.height = nh;
            const x = c.getContext('2d');
            x.imageSmoothingQuality = 'high';
            x.drawImage(from, fx, fy, w, h, 0, 0, nw, nh);
            from = c; fx = 0; fy = 0; w = nw; h = nh;
        }
        work.width = BW; work.height = BH;
        const ctx = work.getContext('2d', { willReadFrequently: true });
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, BW, BH);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(from, fx, fy, w, h, 0, 0, BW, BH);
        const d = ctx.getImageData(0, 0, BW, BH).data;

        const g = new Float32Array(GW * GH), c = new Float32Array(CW * CH * 3);
        const gw = BW / GW, gh = BH / GH, cw = BW / CW, chh = BH / CH;
        for (let j = 0; j < GH; j++) for (let i = 0; i < GW; i++) {
            let s = 0;
            for (let y = j * gh; y < (j + 1) * gh; y++) for (let x = i * gw; x < (i + 1) * gw; x++) {
                const p = (y * BW + x) * 4;
                s += 0.299 * d[p] + 0.587 * d[p + 1] + 0.114 * d[p + 2];
            }
            g[j * GW + i] = Math.round(s / (gw * gh));
        }
        for (let j = 0; j < CH; j++) for (let i = 0; i < CW; i++) {
            let r = 0, gg = 0, b = 0;
            for (let y = j * chh; y < (j + 1) * chh; y++) for (let x = i * cw; x < (i + 1) * cw; x++) {
                const p = (y * BW + x) * 4;
                r += d[p]; gg += d[p + 1]; b += d[p + 2];
            }
            const n = cw * chh, k = (j * CW + i) * 3;
            c[k] = Math.round(r / n); c[k + 1] = Math.round(gg / n); c[k + 2] = Math.round(b / n);
        }
        return { g: unit(g), c: unitColor(c) };
    }

    function dot(a, b) { let s = 0; for (let i = 0; i < a.length; i++) s += a[i] * b[i]; return s; }

    /* ------------------------------------------------------------ the index */
    let index = [];        // [{id, g, c}]
    let indexReady = null;

    function status(html, kind) {
        const el = $('csStatus');
        el.hidden = !html;
        el.className = 'cs-status' + (kind ? ' is-' + kind : '');
        el.innerHTML = html || '';
    }

    async function getJson(url, opts) {
        const res = await fetch(url, Object.assign({ headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }, credentials: 'same-origin' }, opts || {}));
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
    }

    async function loadIndex() {
        let data = await getJson(root.dataset.index);
        // covers added since the last visit get their fingerprint first
        if (data.remaining > 0) {
            let left = data.remaining;
            const total = left;
            while (left > 0) {
                status('প্রচ্ছদ চিনে রাখছি… ' + bn(total - left) + ' / ' + bn(total), 'info');
                const r = await getJson(root.dataset.build, { method: 'POST' });
                if (!r.done) break;
                left = r.remaining;
            }
            status('');
            data = await getJson(root.dataset.index);
        }
        index = data.items.map(([id, sig]) => Object.assign({ id }, parseSig(sig)));
        return index;
    }
    function ensureIndex() { return indexReady || (indexReady = loadIndex().catch(e => { indexReady = null; throw e; })); }

    function rank(sigs) {
        const best = new Map();
        for (const s of sigs) {
            for (const b of index) {
                const score = 0.6 * dot(s.g, b.g) + 0.4 * dot(s.c, b.c);
                if (score > (best.get(b.id) || -1)) best.set(b.id, score);
            }
        }
        return Array.from(best, ([id, score]) => ({ id, score })).sort((a, b) => b.score - a.score);
    }

    /* ------------------------------------------------------------ matching a picture */
    // crops: the given 2:3 box, a bit smaller, a bit larger, nudged up / down
    function cropsAround(box, maxW, maxH) {
        const out = [];
        [[1, 0, 0], [0.9, 0, 0], [0.8, 0, 0], [1.1, 0, 0], [0.92, 0, -0.04], [0.92, 0, 0.04], [0.92, -0.04, 0], [0.92, 0.04, 0]].forEach(([k, dx, dy]) => {
            const w = box.w * k, h = box.h * k;
            let x = box.x + (box.w - w) / 2 + dx * box.w, y = box.y + (box.h - h) / 2 + dy * box.h;
            x = Math.max(0, Math.min(maxW - w, x)); y = Math.max(0, Math.min(maxH - h, y));
            if (w <= maxW + 1 && h <= maxH + 1 && w > 20 && h > 30) out.push({ x, y, w: Math.min(w, maxW), h: Math.min(h, maxH) });
        });
        return out;
    }

    async function matchSource(src, boxes) {
        status('মিলিয়ে দেখছি…', 'info');
        try { await ensureIndex(); } catch (e) { status('প্রচ্ছদের তালিকা আনা গেল না। ইন্টারনেট দেখে আবার চেষ্টা করুন।', 'error'); return; }
        if (!index.length) { status('কোনো বইয়ের প্রচ্ছদ এখনও চেনা হয়নি — বইয়ে প্রচ্ছদের ছবি যোগ করুন।', 'error'); return; }
        const sigs = boxes.map(b => sigFrom(src, b.x, b.y, b.w, b.h));
        const ranked = rank(sigs).slice(0, 6);
        const top = ranked[0];
        if (!top || top.score < 0.35) {
            status('মেলেনি। প্রচ্ছদটা ফ্রেম ভরে, আলোতে, সোজা করে ধরুন — অথবা বারকোড বা নাম দিয়ে খুঁজুন।', 'error');
            $('csResults').innerHTML = '';
            return;
        }
        const keep = ranked.filter((r, i) => i === 0 || r.score >= Math.max(0.35, top.score - 0.25)).slice(0, 5);
        status('');
        await show({ ids: keep.map(r => r.id).join(',') }, new Map(keep.map(r => [r.id, r.score])));
    }

    /* ------------------------------------------------------------ results */
    async function show(params, scores, quiet) {
        const url = root.dataset.lookup + '?' + new URLSearchParams(params);
        let data;
        try { data = await getJson(url); } catch (e) { status('তথ্য আনা গেল না।', 'error'); return; }
        const books = data.books || [];
        if (!books.length) { if (!quiet) { status('এমন কোনো বই পাওয়া যায়নি।', 'error'); $('csResults').innerHTML = ''; } return 0; }
        $('csResults').innerHTML = books.map((b, i) => card(b, scores ? scores.get(b.id) : null, i === 0)).join('');
        if (navigator.vibrate) navigator.vibrate(30);
        return books.length;
    }

    function card(b, score, first) {
        const pct = score != null ? Math.round(Math.max(0, Math.min(1, score)) * 100) : null;
        const sure = score != null && score >= 0.75;
        const stockCls = b.stock > 5 ? 'ok' : (b.stock > 0 ? 'low' : 'out');
        const places = (b.places || []).map(p => '<span>' + esc(p.name) + ' <b>' + bn(p.qty) + '</b>' + (p.shelf ? ' · ' + esc(p.shelf) : '') + '</span>').join('');
        return '<article class="cs-book' + (first ? ' is-first' : '') + '">'
            + '<div class="cs-cover">' + (b.cover ? '<img src="' + esc(b.cover) + '" alt="" loading="lazy">' : '') + '</div>'
            + '<div class="cs-info">'
            + (pct != null ? '<div class="cs-match ' + (sure ? 'is-sure' : '') + '">' + (sure ? 'মিলেছে' : 'কাছাকাছি') + ' · ' + bn(pct) + '%</div>' : '')
            + '<h3>' + esc(b.title) + '</h3>'
            + '<div class="cs-by">' + esc([b.author, b.publisher].filter(Boolean).join(' · ')) + '</div>'
            + '<div class="cs-price"><b>' + money(b.selling) + '</b>' + (b.price > b.selling ? ' <s>' + money(b.price) + '</s>' : '')
            + (b.hardcover ? ' <span class="cs-hc">হার্ডকভার ' + money(b.hardcover) + '</span>' : '') + '</div>'
            + '<div class="cs-stock is-' + stockCls + '">' + (b.stock > 0 ? 'স্টক ' + bn(b.stock) + ' কপি' : 'স্টক নেই') + '</div>'
            + (places ? '<div class="cs-places">' + places + '</div>' : '')
            + '<div class="cs-meta">' + esc([b.isbn ? 'ISBN ' + b.isbn : '', b.code].filter(Boolean).join(' · ')) + '</div>'
            + '<div class="cs-act">'
            + (embed ? '<button type="button" class="btn btn-dark btn-sm" data-add="' + b.id + '">বিলে যোগ করুন</button>'
                : '<a class="btn btn-light border btn-sm" href="' + esc(b.edit) + '">বই খুলুন</a>')
            + '</div>'
            + '</div></article>';
    }

    root.addEventListener('click', e => {
        const add = e.target.closest('[data-add]');
        if (add && window.parent !== window) {
            window.parent.postMessage({ type: 'cover-scan:add', id: Number(add.dataset.add) }, window.location.origin);
            add.textContent = '✓ যোগ হয়েছে';
            add.disabled = true;
        }
    });

    /* ------------------------------------------------------------ camera */
    const video = $('csVideo');
    let stream = null, detector = null, scanTimer = null, lastCode = '', busy = false;

    async function startCamera() {
        if (stream) return;
        if (!navigator.mediaDevices?.getUserMedia) { $('csCamMsg').textContent = 'এই ব্রাউজারে ক্যামেরা চালু হয় না — “ছবি থেকে” ব্যবহার করুন।'; return; }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
        } catch (e) {
            $('csCamMsg').textContent = 'ক্যামেরার অনুমতি দিন, অথবা “ছবি থেকে” ব্যবহার করুন।';
            return;
        }
        video.srcObject = stream;
        await video.play().catch(() => {});
        $('csCamMsg').hidden = true;
        $('csShoot').disabled = false;
        ensureIndex().catch(() => {});
        startBarcode();
    }
    function stopCamera() {
        clearInterval(scanTimer); scanTimer = null;
        stream?.getTracks().forEach(t => t.stop());
        stream = null;
        $('csShoot').disabled = true;
    }

    // The on-screen frame, in the video's own pixels (the video fills its box with object-fit: cover).
    function frameBox() {
        const vw = video.videoWidth, vh = video.videoHeight;
        const box = $('csCam').getBoundingClientRect(), fr = $('csFrame').getBoundingClientRect();
        const scale = Math.max(box.width / vw, box.height / vh);
        const ox = (box.width - vw * scale) / 2, oy = (box.height - vh * scale) / 2;
        return { x: (fr.left - box.left - ox) / scale, y: (fr.top - box.top - oy) / scale, w: fr.width / scale, h: fr.height / scale, vw, vh };
    }

    async function shoot() {
        if (!video.videoWidth || busy) return;
        busy = true;
        $('csShoot').classList.add('is-busy');
        try {
            const f = frameBox();
            const snap = document.createElement('canvas');
            snap.width = f.vw; snap.height = f.vh;
            snap.getContext('2d').drawImage(video, 0, 0);
            await matchSource(snap, cropsAround(f, f.vw, f.vh));
        } finally {
            busy = false;
            $('csShoot').classList.remove('is-busy');
        }
    }

    async function startBarcode() {
        if (!('BarcodeDetector' in window)) return;
        try {
            const wanted = ['ean_13', 'ean_8', 'upc_a', 'code_128', 'code_39', 'qr_code'];
            const have = await window.BarcodeDetector.getSupportedFormats();
            detector = new window.BarcodeDetector({ formats: wanted.filter(f => have.includes(f)) });
        } catch (e) { return; }
        scanTimer = setInterval(async () => {
            if (!stream || busy || video.readyState < 2) return;
            try {
                const codes = await detector.detect(video);
                const code = codes[0]?.rawValue;
                if (code && code !== lastCode) {
                    lastCode = code;
                    status('বারকোড: ' + esc(code), 'info');
                    await show({ code });
                    setTimeout(() => { if (lastCode === code) lastCode = ''; }, 4000);
                }
            } catch (e) { /* frame not ready */ }
        }, 450);
    }

    /* ------------------------------------------------------------ photo */
    function photoBoxes(w, h) {
        // the cover may fill the photo or sit in its middle: the whole picture, then 2:3 boxes of several sizes
        const boxes = [{ x: 0, y: 0, w, h }];
        const fitW = Math.min(w, h * 2 / 3), fitH = fitW * 1.5;
        [1, 0.85, 0.7, 0.55].forEach(k => boxes.push(...cropsAround({ x: (w - fitW * k) / 2, y: (h - fitH * k) / 2, w: fitW * k, h: fitH * k }, w, h).slice(0, 3)));
        return boxes;
    }
    function usePhoto(file) {
        if (!file || !file.type.startsWith('image/')) return;
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            $('csPreview').src = url;
            $('csPreview').hidden = false;
            $('csDropText').hidden = true;
            matchSource(img, photoBoxes(img.naturalWidth, img.naturalHeight));
        };
        img.src = url;
    }

    /* ------------------------------------------------------------ wiring */
    function setMode(mode) {
        root.querySelectorAll('[data-mode]').forEach(b => b.classList.toggle('is-on', b.dataset.mode === mode));
        root.querySelectorAll('[data-pane]').forEach(p => { p.hidden = p.dataset.pane !== mode; });
        status('');
        if (mode === 'camera') startCamera(); else stopCamera();
        if (mode === 'type') $('csQuery').focus();
        if (mode === 'photo') ensureIndex().catch(() => {});
    }
    root.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => setMode(b.dataset.mode)));
    $('csShoot').addEventListener('click', shoot);
    $('csFile').addEventListener('change', e => usePhoto(e.target.files[0]));
    const drop = $('csDrop');
    drop.addEventListener('dragover', e => { e.preventDefault(); drop.classList.add('is-over'); });
    drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
    drop.addEventListener('drop', e => { e.preventDefault(); drop.classList.remove('is-over'); usePhoto(e.dataTransfer.files[0]); });
    document.addEventListener('paste', e => { const f = Array.from(e.clipboardData?.files || [])[0]; if (f) { setMode('photo'); usePhoto(f); } });
    $('csTypeForm').addEventListener('submit', e => {
        e.preventDefault();
        const q = $('csQuery').value.trim();
        if (!q) return;
        status('');
        const codeLike = /^[\d০-৯\s-]{6,}$/.test(q) || /^[A-Za-z]{0,4}[-\d]{4,}$/.test(q);
        // a code that is not on any book may still be part of a name
        (codeLike ? show({ code: q }, null, true) : Promise.resolve(0)).then(n => { if (!n) show({ q }); });
    });
    document.addEventListener('visibilitychange', () => { if (document.hidden) stopCamera(); else if (!root.querySelector('[data-pane="camera"]').hidden) startCamera(); });
    window.addEventListener('pagehide', stopCamera);
    window.addEventListener('message', e => { if (e.origin === window.location.origin && e.data?.type === 'cover-scan:stop') stopCamera(); if (e.origin === window.location.origin && e.data?.type === 'cover-scan:start' && !root.querySelector('[data-pane="camera"]').hidden) startCamera(); });

    // for tests and the POS: match a picture already on the page
    window.CoverScan = { sigFrom, parseSig, rank, matchSource, photoBoxes, ensureIndex, stopCamera, startCamera };

    setMode('camera');
})();

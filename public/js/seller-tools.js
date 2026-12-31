/*
 * Small tools shared by the seller pages.
 *   data-book-pick="search url"  a text box that offers books; the chosen id goes into the hidden input beside it
 *   data-place                   a form that takes the phone's position along (hidden input: place or location)
 *   data-copy="text"             copies; data-share="text" data-url  opens the phone's share sheet
 *   window.SellerScan(cb)        camera barcode window; cb(code)
 */
(function () {
    const el = (tag, props, ...kids) => { const n = Object.assign(document.createElement(tag), props || {}); n.append(...kids); return n; };

    /* ---- book boxes ---- */
    function picker(box) {
        if (box.dataset.ready) return;
        box.dataset.ready = '1';
        const id = box.parentElement.querySelector('input[type=hidden]');
        const menu = el('div', { className: 'dropdown-menu search-suggestions-menu w-100 shadow-lg p-1' });
        box.parentElement.classList.add('position-relative');
        box.after(menu);
        box.autocomplete = 'off';
        let timer, asked = 0;
        const note = t => { menu.replaceChildren(el('div', { className: 'dropdown-item text-muted small py-2', textContent: t })); menu.classList.add('show'); };
        const pick = b => {
            id.value = b.id;
            box.value = b.title;
            menu.classList.remove('show');
            box.dispatchEvent(new CustomEvent('book:pick', { bubbles: true, detail: b }));
        };
        const look = (q, wait) => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                const mine = ++asked;
                fetch(box.dataset.bookPick + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then(r => { if (!r.ok || r.redirected) throw 0; return r.json(); }).then(list => {
                    if (mine !== asked) return;
                    if (!list.length) { note('কোনো বই মেলেনি।'); return; }
                    menu.replaceChildren(...list.map(b => {
                        const btn = el('button', { type: 'button', className: 'dropdown-item sb-hit' },
                            el('span', {}, el('b', { textContent: b.title }), el('small', { textContent: b.author_name || '' })),
                            el('span', {}, el('b', { textContent: '৳' + b.selling_price }), el('small', { textContent: 'স্টক ' + b.stock_quantity })));
                        btn.addEventListener('click', () => pick(b));
                        return btn;
                    }));
                    menu.classList.add('show');
                }).catch(() => note('তালিকা আসেনি। ইন্টারনেট দেখে আবার লিখুন।'));
            }, wait);
        };
        box.addEventListener('input', () => { id.value = ''; look(box.value.trim(), 250); });
        box.addEventListener('focus', () => { if (!box.value.trim()) look('', 0); });
        document.addEventListener('click', e => { if (!box.parentElement.contains(e.target)) menu.classList.remove('show'); });
    }
    const ready = root => root.querySelectorAll('[data-book-pick]').forEach(picker);
    ready(document);

    // "one more line" of a list of books
    document.addEventListener('click', e => {
        const more = e.target.closest('[data-more-lines]');
        if (!more) return;
        const list = document.querySelector(more.dataset.moreLines);
        const row = list.querySelector('[data-line]').cloneNode(true);
        const n = list.querySelectorAll('[data-line]').length;
        row.querySelectorAll('.search-suggestions-menu').forEach(m => m.remove());
        row.querySelectorAll('input').forEach(i => { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); i.value = ''; delete i.dataset.ready; });
        list.append(row);
        ready(row);
        row.querySelector('[data-book-pick]').focus();
    });

    /* ---- copy and share ---- */
    document.addEventListener('click', async e => {
        const copy = e.target.closest('[data-copy]'), share = e.target.closest('[data-share]');
        if (copy) {
            const was = copy.textContent;
            try { await navigator.clipboard.writeText(copy.dataset.copy); copy.textContent = 'কপি হয়েছে'; }
            catch (x) { window.prompt('কপি করুন:', copy.dataset.copy); }
            setTimeout(() => { copy.textContent = was; }, 1800);
        } else if (share) {
            const data = { text: share.dataset.share, url: share.dataset.url };
            if (navigator.share) navigator.share(data).catch(() => {});
            else window.open('https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(share.dataset.url), '_blank', 'noopener');
        }
    });

    /* ---- where the seller stands ---- */
    document.querySelectorAll('form[data-place]').forEach(form => form.addEventListener('submit', e => {
        const field = form.querySelector('[name=place], [name=location]');
        if (form.dataset.asked || !field || !navigator.geolocation || (e.submitter && e.submitter.hasAttribute('data-no-place'))) return;
        e.preventDefault();
        form.dataset.asked = '1';
        const key = e.submitter;
        if (key) key.disabled = true;
        const go = () => { if (key) key.disabled = false; form.requestSubmit(key || undefined); };
        navigator.geolocation.getCurrentPosition(p => { field.value = p.coords.latitude.toFixed(6) + ',' + p.coords.longitude.toFixed(6); go(); }, go, { timeout: 8000, maximumAge: 60000, enableHighAccuracy: true });
    }));

    /* ---- barcode camera ---- */
    window.SellerScan = async function (found) {
        const say = el('p', { className: 'small text-muted mb-2', textContent: 'বইয়ের বারকোডটি ক্যামেরার সামনে ধরুন।' });
        const video = el('video', { muted: true, playsInline: true, className: 'w-100 rounded-3 bg-dark' });
        video.style.maxHeight = '50vh';
        const typed = el('input', { className: 'form-control', placeholder: 'অথবা ISBN / কোড লিখে Enter চাপুন', inputMode: 'numeric' });
        const close = el('button', { type: 'button', className: 's3d-btn s3d-btn--slate s3d-btn--sm mt-2', textContent: 'বন্ধ করুন' });
        const box = el('dialog', { className: 'sb-dialog' }, el('h2', { textContent: 'বারকোড স্ক্যান' }), say, video, typed, close);
        typed.classList.add('mt-2');
        document.body.append(box);
        box.showModal();
        let stream, timer, last = '';
        const end = () => { clearInterval(timer); stream && stream.getTracks().forEach(t => t.stop()); box.remove(); };
        close.addEventListener('click', end);
        box.addEventListener('close', end);
        typed.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); if (typed.value.trim()) { found(typed.value.trim()); typed.value = ''; } } });
        if (!('BarcodeDetector' in window)) {
            video.hidden = true;
            say.textContent = 'এই ব্রাউজার বারকোড পড়তে পারে না (Android-এর Chrome পারে)। স্ক্যানার মেশিন দিয়ে বা হাতে কোড লিখুন।';
            typed.focus();
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
            if (!box.isConnected) { end(); return; }
            video.srcObject = stream;
            await video.play();
            const have = await window.BarcodeDetector.getSupportedFormats();
            const eye = new window.BarcodeDetector({ formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'qr_code'].filter(f => have.includes(f)) });
            timer = setInterval(async () => {
                if (video.readyState < 2) return;
                const code = ((await eye.detect(video).catch(() => []))[0] || {}).rawValue;
                if (code && code !== last) {
                    last = code;
                    say.textContent = 'পাওয়া গেছে: ' + code;
                    if (navigator.vibrate) navigator.vibrate(60);
                    found(code);
                    setTimeout(() => { last = ''; }, 2500);
                }
            }, 350);
        } catch (x) {
            video.hidden = true;
            say.textContent = 'ক্যামেরা চালু হয়নি। অনুমতি দিন, অথবা নিচে কোড লিখুন।';
        }
    };

    /* ---- push messages ---- */
    const bell = document.querySelector('[data-push]');
    if (bell) {
        const raw = s => Uint8Array.from(atob((s + '==='.slice((s.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
        const say = document.querySelector('[data-push-say]');
        const post = (endpoint, off) => fetch(bell.dataset.push, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': bell.dataset.token }, body: JSON.stringify({ endpoint, off }) });
        const able = 'serviceWorker' in navigator && 'PushManager' in window && bell.dataset.key;
        if (!able) { bell.disabled = true; say.textContent = 'এই ব্রাউজারে নোটিফিকেশন চলে না।'; }
        else {
            const show = on => { bell.dataset.on = on ? '1' : ''; bell.textContent = on ? 'নোটিফিকেশন বন্ধ করুন' : 'নোটিফিকেশন চালু করুন'; };
            navigator.serviceWorker.getRegistration('/seller/').then(r => r && r.pushManager.getSubscription()).then(s => show(!!s));
            bell.addEventListener('click', async () => {
                bell.disabled = true;
                try {
                    await navigator.serviceWorker.register('/seller-sw.js', { scope: '/seller/' });
                    const reg = await navigator.serviceWorker.getRegistration('/seller/');
                    await new Promise(done => { if (reg.active) return done(); const w = reg.installing || reg.waiting; w.addEventListener('statechange', () => w.state === 'activated' && done()); });
                    const old = await reg.pushManager.getSubscription();
                    if (bell.dataset.on) {
                        if (old) { await post(old.endpoint, true); await old.unsubscribe(); }
                        show(false); say.textContent = 'বন্ধ হলো।';
                    } else {
                        if (await Notification.requestPermission() !== 'granted') throw new Error('ব্রাউজারে নোটিফিকেশনের অনুমতি দিন।');
                        const sub = old || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: raw(bell.dataset.key) });
                        const r = await post(sub.endpoint, false);
                        if (!r.ok) throw new Error('চালু করা যায়নি।');
                        show(true); say.textContent = 'চালু হলো। নতুন খবর এলে এই ডিভাইসে জানাবে।';
                    }
                } catch (x) { say.textContent = x.message || 'চালু করা যায়নি।'; }
                bell.disabled = false;
            });
        }
    }
})();

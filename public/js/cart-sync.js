/**
 * The cart lives in this browser (localStorage 'idea_cart'). Two things need the shop's own answer:
 *  - IdeaCart.quote(): today's prices, stock and the whole bill (cart.quote), used by the cart page and the drawer
 *  - a signed-in buyer's cart is kept with the account too, so it is there on their other device
 */
(function () {
    'use strict';
    const token = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const read = k => { try { return localStorage.getItem(k); } catch (e) { return null; } };
    const write = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* storage blocked */ } };
    const list = s => { try { const v = JSON.parse(s || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } };
    const post = (url, body) => fetch(url, {
        method: 'POST', credentials: 'same-origin', body: JSON.stringify(body),
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' },
    }).then(r => r.ok ? r.json() : Promise.reject(r));

    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const isEbook = item => String(item.id).indexOf('ebook_') === 0;
    const number = v => typeof v === 'number' ? (isNaN(v) ? 0 : v) : (parseFloat(String(v || '').replace(/[^0-9.]/g, '')) || 0);
    const FAMILY = { electronics: 'গ্যাজেট', stationery: 'স্টেশনারি', appliance: 'যন্ত্রপাতি', grocery: 'গ্রোসারি', product: 'পণ্য', bundle: 'প্যাকেজ' };

    let timer, turn = 0;
    window.IdeaCart = {
        esc, isEbook, info: {},                        // info: what the shop last said about each line (link, copies left)
        /** The lines, cleaned: the same rules for the cart page and the drawer. */
        items() {
            return list(read('idea_cart')).filter(i => i && i.id).map(item => ({
                id: item.id,
                title: item.title || 'বই',
                price: number(item.price),
                image: item.image || '',
                quantity: isEbook(item) ? 1 : Math.min(99, Math.max(1, parseInt(item.quantity || item.qty || 1, 10) || 1)),
                type: item.type || '',
                format: item.format || (item.type || isEbook(item) || String(item.id).indexOf('bundle_') === 0 ? '' : 'paperback'),
            }));
        },
        save(cart) {
            write('idea_cart', JSON.stringify(cart));
            if (window.updateHeaderCartBadge) window.updateHeaderCartBadge();
            if (window.renderCartDrawer) window.renderCartDrawer();
            if (window.renderFullCartPage) window.renderFullCartPage();
        },
        /** ৳১,২৫০ or ৳১২.৫০: paisa only when there are any. */
        money(n) {
            n = Math.round((Number(n) || 0) * 100) / 100;
            const part = Math.abs(n % 1) > 0.004 ? 2 : 0;
            return '৳' + n.toLocaleString('bn-BD', { minimumFractionDigits: part, maximumFractionDigits: part });
        },
        bn: n => (Number(n) || 0).toLocaleString('bn-BD'),
        /** What kind of thing a line is, in one word. */
        kind(item) {
            if (isEbook(item)) return 'ই-বুক';
            if (String(item.id).indexOf('bundle_') === 0) return FAMILY.bundle;
            if (FAMILY[item.type]) return FAMILY[item.type];
            return item.format === 'hardcover' ? 'হার্ডকভার' : 'পেপারব্যাক';
        },
        noImage: item => FAMILY[item.type] && item.type !== 'bundle' ? '/assets/images/placeholder-product.svg' : '/images/default-book.png',
        key: item => [item.id, item.type, item.format].join('|'),
        /** Sets how many of a line; more than the shop has is not possible, and says so. */
        setQty(index, qty) {
            const cart = this.items(), item = cart[index];
            if (!item) return;
            if (qty <= 0) { this.remove(index); return; }
            const left = this.info[this.key(item)]?.left;
            const most = Math.min(99, left > 0 ? left : 99);
            if (qty > most) window.siteNotice?.(most < 99 ? 'এটি আর ' + this.bn(most) + 'টি নেওয়া যাবে।' : 'একবারে সর্বোচ্চ ৯৯টি। বেশি লাগলে ফোন করুন।', 'error');
            item.quantity = Math.min(most, qty);
            this.save(cart);
        },
        /** Takes a line out, with a way back for a few seconds. */
        remove(index) {
            const before = this.items(), item = before[index];
            if (!item) return;
            this.save(before.filter((_, i) => i !== index));
            this.undo('“' + item.title + '” সরানো হয়েছে', before);
        },
        clear() {
            const before = this.items();
            this.save([]);
            this.undo('কার্ট খালি করা হয়েছে', before);
        },
        undo(text, before) {
            document.getElementById('globalLiveCartToast')?.remove();
            const box = document.createElement('div');
            box.id = 'globalLiveCartToast';
            box.className = 'cart-toast';
            box.setAttribute('role', 'status');
            box.innerHTML = '<div><span></span></div><button type="button">ফিরিয়ে আনুন</button>';
            box.querySelector('span').textContent = text;
            box.querySelector('button').addEventListener('click', () => { box.remove(); this.save(before); });
            document.body.appendChild(box);
            setTimeout(() => box.remove(), 7000);
        },
        /** One answer of the shop for both places: remembers the links and how many are left. */
        learn(cart, answer) {
            (answer.items || []).forEach(l => { if (cart[l.index]) this.info[this.key(cart[l.index])] = l; });
        },
        /**
         * The box under a way of paying: where to send the money, how much, the TrxID. Hidden boxes send nothing,
         * and what was typed is still there when the buyer comes back to it.
         */
        payBox(box, method, m, amount) {
            if (!box) return;
            const at = n => box.querySelector('[data-pb="' + n + '"]'), show = (el, on) => { if (el) el.hidden = !on; };
            const open = !!(m && (m.number || m.account));
            box.classList.toggle('d-none', !open);
            box.querySelectorAll('input').forEach(i => { i.disabled = !open; });
            if (!open) return;
            show(at('wallet'), !!m.number);
            show(at('account'), !!m.account);
            at('trx-star').hidden = !m.number;
            box.querySelector('input[name="transaction_id"]').required = !!m.number;
            at('trx-word').textContent = m.number ? 'TrxID' : 'জমার রেফারেন্স (থাকলে)';
            at('phone-word').textContent = m.number ? 'যে নম্বর থেকে পাঠালেন' : 'আপনার ফোন (থাকলে)';
            if (m.number) {
                at('title').textContent = m.label + ' নম্বর';
                at('number').textContent = m.number;
                at('how').textContent = m.how || 'সেন্ড মানি';
            } else {
                at('account').innerHTML = m.account.concat([['পরিমাণ', amount]]).map(r => '<div><dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + '</dd></div>').join('');
            }
            box.querySelectorAll('[data-pb="amount"]').forEach(el => { el.textContent = amount; });
            at('copy-amount').hidden = !/[০-৯]/.test(amount) || !m.number;
            at('help').textContent = m.help || '';
            show(at('help'), !!m.help);
            const qr = at('qr');
            show(qr, !!m.qr);
            if (m.qr && qr.querySelector('img').getAttribute('src') !== m.qr) qr.querySelector('img').src = m.qr;
        },
        copy(text, done) {
            (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(text) : Promise.reject())
                .then(() => window.siteNotice?.(done)).catch(() => window.prompt('কপি করুন:', text));
        },
        /** What the last button says, by the way of paying. */
        orderWord: (method, m) => m && !m.number && !m.account && method !== 'cod' ? 'অর্ডার করে পেমেন্টে যান' : 'অর্ডার নিশ্চিত করুন',
        /** Who ordered from this browser last time. */
        who: {
            KEY: 'idea_quick_customer',
            get() { try { return JSON.parse(read(this.KEY) || 'null') || {}; } catch (e) { return {}; } },
            fill(form) { const w = this.get(); let any = false; ['customer_phone', 'customer_address', 'customer_name', 'customer_email'].forEach(n => { const el = form?.elements[n]; if (el && !el.value && w[n]) { el.value = w[n]; any = true; } }); return any; },
            keep(form) { write(this.KEY, JSON.stringify(Object.fromEntries(['customer_phone', 'customer_address', 'customer_name', 'customer_email'].map(n => [n, form.elements[n]?.value || this.get()[n] || ''])))); },
            forget() { try { localStorage.removeItem(this.KEY); } catch (e) { /* storage blocked */ } },
        },        /** Asks shortly after the last change; an answer to an older cart is dropped. */
        quote(items, ask, done, lost) {
            clearTimeout(timer);
            const mine = ++turn;
            timer = setTimeout(() => {
                post('/cart/quote', Object.assign({ items }, ask)).then(a => { if (mine === turn) { this.learn(items, a); done(a); } })
                    .catch(() => { if (mine === turn && lost) lost(); });      // the page keeps its own sum
            }, 350);
        },
        /** Put the shop's prices into the cart; true when something changed. */
        applyPrices(changed) {
            const cart = list(read('idea_cart'));
            (changed || []).forEach(c => { if (cart[c.index]) cart[c.index].price = c.now; });
            write('idea_cart', JSON.stringify(cart));
            return (changed || []).length > 0;
        },
        /** Take these lines out of the cart (the ones that stop the order, or the e-books of a guest). */
        drop(indexes) {
            const cart = list(read('idea_cart')).filter((_, i) => !indexes.includes(i));
            write('idea_cart', JSON.stringify(cart));
            if (window.updateHeaderCartBadge) window.updateHeaderCartBadge();
            return cart;
        },
        /** The address names another area than the one picked: say so, with one button that puts it right. */
        areaHint(box, guess, current, label, pick) {
            if (!box) return;
            const off = !guess || !current || guess === current;
            box.classList.toggle('d-none', off);
            box.textContent = '';
            if (off) return;
            const say = document.createElement('span');
            say.textContent = 'ঠিকানা দেখে মনে হচ্ছে এলাকা “' + label + '”। ';
            box.append(say);
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'btn btn-sm btn-outline-primary py-0'; b.textContent = 'বদলে দিন';
            b.addEventListener('click', pick);
            box.append(b);
        },
        /** Add lines of an earlier order. */
        addAll(items) {
            const cart = list(read('idea_cart'));
            items.forEach(n => {
                const have = cart.find(i => String(i.id) === String(n.id) && (i.type || '') === (n.type || '') && (i.format || '') === (n.format || ''));
                if (have) have.quantity = have.qty = Math.min(99, (parseInt(have.quantity || have.qty, 10) || 1) + n.quantity);
                else cart.push(n);
            });
            write('idea_cart', JSON.stringify(cart));
            if (window.updateHeaderCartBadge) window.updateHeaderCartBadge();
            if (window.renderCartDrawer) window.renderCartDrawer();
        },
    };

    document.addEventListener('click', e => {
        const b = e.target.closest('[data-pb-copy]');
        if (!b) return;
        const text = b.closest('[data-paybox]').querySelector('[data-pb="' + b.dataset.pbCopy + '"]').textContent.trim();
        if (b.dataset.pbCopy === 'number') window.IdeaCart.copy(text, 'নম্বর কপি হয়েছে');
        else window.IdeaCart.copy(text.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[^0-9.]/g, ''), 'টাকার অঙ্ক কপি হয়েছে');
    });

    // the account's own cart follows its buyer to another device
    const user = document.body?.dataset.cartUser || document.querySelector('meta[name="cart-user"]')?.content;
    if (!user) return;
    const LAST = 'idea_cart_kept';                     // "user|cart" as the account last had it from this browser
    const keep = () => {
        const now = JSON.stringify(list(read('idea_cart')));
        if (read(LAST) === user + '|' + now) return;
        post('/cart/saved', { items: JSON.parse(now) }).then(() => write(LAST, user + '|' + now)).catch(() => {});
    };
    fetch('/cart/saved', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : null).then(a => {
        if (!a) return;
        const here = list(read('idea_cart')), last = read(LAST) || '';
        const untouched = last === user + '|' + JSON.stringify(here);
        const key = i => [i.id, i.type || '', i.format || ''].join('|');
        let next = here;
        if (untouched) next = a.items;                                         // changed on another device since
        else if (last.indexOf(user + '|') !== 0) {                             // first visit of this account here: join the two
            const have = new Set(here.map(key));
            next = here.concat(a.items.filter(i => !have.has(key(i))));
        }
        if (JSON.stringify(next) !== JSON.stringify(here)) {
            write('idea_cart', JSON.stringify(next));
            if (window.updateHeaderCartBadge) window.updateHeaderCartBadge();
            if (window.renderFullCartPage) window.renderFullCartPage();
            if (window.renderCartDrawer) window.renderCartDrawer();
        }
        if (untouched) write(LAST, user + '|' + JSON.stringify(next));
        keep();
        setInterval(() => { if (!document.hidden) keep(); }, 5000);
    }).catch(() => {});
})();

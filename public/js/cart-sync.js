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

    let timer, turn = 0;
    window.IdeaCart = {
        /** Asks shortly after the last change; an answer to an older cart is dropped. */
        quote(items, ask, done) {
            clearTimeout(timer);
            const mine = ++turn;
            timer = setTimeout(() => {
                post('/cart/quote', Object.assign({ items }, ask)).then(a => { if (mine === turn) done(a); }).catch(() => { /* the page keeps its own sum */ });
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
            box.append('ঠিকানা দেখে মনে হচ্ছে এলাকা “' + label + '”। ');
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
                if (have) have.quantity = Math.min(99, (parseInt(have.quantity, 10) || 1) + n.quantity);
                else cart.push(n);
            });
            write('idea_cart', JSON.stringify(cart));
            if (window.updateHeaderCartBadge) window.updateHeaderCartBadge();
        },
    };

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
        }
        if (untouched) write(LAST, user + '|' + JSON.stringify(next));
        keep();
        setInterval(() => { if (!document.hidden) keep(); }, 5000);
    }).catch(() => {});
})();

/*
 * The seller's phone without internet: keeps the quick-sale page (/seller/quick) with its styles and scripts, and shows push
 * messages. Bills wait in the page's own storage (js/seller-quick.js). Every other page always comes from the site.
 */
const CACHE = 'idea-seller-quick-1';
const PAGE = '/seller/quick';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));

self.addEventListener('message', e => {
    // the page asks for its own copy to be renewed, or thrown away at sign-out
    if (e.data === 'forget') e.waitUntil(caches.delete(CACHE));
    if (e.data && e.data.keep) {
        e.waitUntil((async () => {
            const cache = await caches.open(CACHE);
            const page = await fetch(PAGE, { cache: 'reload' });
            if (!page.ok || page.redirected) return;
            const html = await page.clone().text();
            await cache.put(PAGE, page);
            const files = new Set([...html.matchAll(/(?:href|src)="([^"]+\.(?:css|js|woff2|png|webp|svg)(?:\?[^"]*)?)"/g)].map(m => new URL(m[1].replace(/&amp;/g, '&'), location.origin)).filter(u => u.origin === location.origin).map(u => u.pathname + u.search));
            for (const k of await cache.keys()) { const u = new URL(k.url); if (u.pathname !== PAGE && !files.has(u.pathname + u.search)) await cache.delete(k); }
            await Promise.all([...files].map(async f => { if (!await cache.match(f)) { const r = await fetch(f).catch(() => null); if (r && r.ok) await cache.put(f, r); } }));
        })());
    }
});

self.addEventListener('fetch', e => {
    const r = e.request, u = new URL(r.url);
    if (r.method !== 'GET' || u.origin !== location.origin) return;
    if (r.mode === 'navigate') {
        if (u.pathname !== PAGE) return;
        e.respondWith(fetch(r).catch(async () => (await caches.match(PAGE)) || Response.error()));
    } else if (/\.(css|js|woff2|png|webp|svg)$/.test(u.pathname)) {
        e.respondWith(fetch(r).catch(async () => (await caches.match(u.pathname + u.search)) || Response.error()));
    }
});

self.addEventListener('push', e => e.waitUntil((async () => {
    let note = { message: 'নতুন খবর আছে। খুলে দেখুন।', link: '/seller/dashboard' };
    try {
        const r = await fetch('/seller/office/latest', { headers: { Accept: 'application/json' }, credentials: 'include' });
        if (r.ok && !r.redirected) note = await r.json();
    } catch (x) { /* no answer: the general words */ }
    await self.registration.showNotification('সেলার প্যানেল', { body: note.message, data: note.link, tag: 'seller' });
})()));

self.addEventListener('notificationclick', e => {
    e.notification.close();
    e.waitUntil(self.clients.openWindow(new URL(e.notification.data || '/seller/dashboard', location.origin).href));
});

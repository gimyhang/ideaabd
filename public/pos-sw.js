/*
 * The counter without internet: keeps the counter page (/admin/pos) with its styles and scripts, so it opens again while the
 * connection is away. Bills wait in the page's own storage (js/admin-pos.js). Every other page always comes from the site.
 */
const CACHE = 'idea-pos-1';
const PAGE = '/admin/pos';
const isPage = u => u.pathname.replace(/\/$/, '') === PAGE;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));

self.addEventListener('message', e => {
    // the page asks for its own copy to be renewed, or thrown away at sign-out
    if (e.data === 'forget') e.waitUntil(caches.delete(CACHE));
    if (e.data && e.data.keep) {
        e.waitUntil((async () => {
            const page = await fetch(PAGE, { cache: 'reload' }).catch(() => null);
            if (!page) return;
            if (!page.ok || page.redirected) { await caches.delete(CACHE); return; }   // signed out, or no stall any more
            const html = await page.clone().text();
            if (!html.includes('id="posConfig"')) { await caches.delete(CACHE); return; }
            const cache = await caches.open(CACHE);
            await cache.put(PAGE, page);
            const files = new Set([...html.matchAll(/(?:href|src)="([^"]+\.(?:css|js|woff2|png|webp|svg)(?:\?[^"]*)?)"/g)].map(m => new URL(m[1].replace(/&amp;/g, '&'), location.origin)).filter(u => u.origin === location.origin).map(u => u.pathname + u.search));
            const keep = async f => { if (!await cache.match(f)) { const r = await fetch(f).catch(() => null); if (r && r.ok) await cache.put(f, r); } };
            await Promise.all([...files].map(keep));
            // the fonts and icons the styles name
            const fonts = new Set();
            for (const f of [...files].filter(f => /\.css(\?|$)/.test(f))) {
                const css = await cache.match(f);
                for (const m of (css ? await css.text() : '').matchAll(/url\(\s*["']?([^"')]+\.woff2[^"')]*)/g)) {
                    const u = new URL(m[1], new URL(f, location.origin));
                    if (u.origin === location.origin) fonts.add(u.pathname + u.search);
                }
            }
            await Promise.all([...fonts].map(keep));
            for (const k of await cache.keys()) { const u = new URL(k.url), p = u.pathname + u.search; if (!isPage(u) && !files.has(p) && !fonts.has(p)) await cache.delete(k); }
        })());
    }
});

self.addEventListener('fetch', e => {
    const r = e.request, u = new URL(r.url);
    if (r.method !== 'GET' || u.origin !== location.origin) return;
    if (r.mode === 'navigate') {
        if (isPage(u)) e.respondWith(fetch(r).catch(async () => (await caches.match(PAGE)) || Response.error()));
    } else if (/\.(css|js|woff2|png|webp|svg)$/.test(u.pathname)) {
        e.respondWith(fetch(r).catch(async () => (await caches.match(u.pathname + u.search)) || (await caches.match(u.pathname, { ignoreSearch: true })) || Response.error()));
    }
});

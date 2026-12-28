/*
 * Lets the offline shelf (/my-ebooks) open without a connection. It keeps that page, its styles, scripts and fonts,
 * and nothing else: books are in the browser's own storage (js/ebook-vault.js), and every other page and every
 * personal answer always comes from the site. ?v= changes with any of the kept files.
 */
const CACHE = 'idea-ebook-shell-' + (new URL(location.href).searchParams.get('v') || '1');
const SHELL = '/my-ebooks';
const FONTS = ['/fonts/kalpurush/kalpurush.woff2', '/vendor/font-awesome-6.6.0/webfonts/fa-solid-900.woff2', '/vendor/font-awesome-6.6.0/webfonts/fa-regular-400.woff2'];

self.addEventListener('install', e => e.waitUntil((async () => {
    const cache = await caches.open(CACHE);
    const page = await fetch(SHELL, { credentials: 'omit', cache: 'reload' });
    if (!page.ok || page.redirected) throw new Error('shell ' + page.status);
    const html = await page.clone().text();
    const files = [...html.matchAll(/(?:href|src|data-asset)="([^"]+\.(?:css|js|svg|webp|png|webmanifest)(?:\?[^"]*)?)"/g)]
        .map(m => new URL(m[1].replace(/&amp;/g, '&'), location.origin)).filter(u => u.origin === location.origin).map(u => u.pathname + u.search);
    await Promise.all([...new Set([...files, ...FONTS])].map(async f => {
        if (await cache.match(f)) return;
        const r = await fetch(f, { credentials: 'omit' });
        if (!r.ok) throw new Error(f + ' ' + r.status);
        await cache.put(f, r);
    }));
    await cache.put(SHELL, page);
    await self.skipWaiting();
})()));

self.addEventListener('activate', e => e.waitUntil((async () => {
    for (const k of await caches.keys()) if (k.startsWith('idea-ebook-shell-') && k !== CACHE) await caches.delete(k);
    await self.clients.claim();
})()));

self.addEventListener('fetch', e => {
    const r = e.request, u = new URL(r.url);
    if (r.method !== 'GET' || u.origin !== location.origin) return;
    if (r.mode === 'navigate') {
        // the site first; without it (or when it does not answer in 8 seconds) the shelf
        e.respondWith((async () => {
            const kept = () => caches.match(SHELL);
            try {
                const net = fetch(r);
                net.catch(() => {});
                const res = await Promise.race([net, new Promise(ok => setTimeout(ok, 8000))]);
                if (res && res.status < 500) return res;
                return (await kept()) || res || net;
            } catch (err) {
                return (await kept()) || Response.error();
            }
        })());
        return;
    }
    if (/\.(css|js|woff2|svg|webp|png|webmanifest)$/.test(u.pathname)) {
        e.respondWith(caches.match(r).then(hit => hit || fetch(r)));
    }
});

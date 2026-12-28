/*
 * E-books kept for offline reading. Everything lives inside this browser (IndexedDB): the book is encrypted with a key
 * that the browser never gives out, so there is no file to copy from the device. The site decides who may keep a book
 * and until when (App\Support\EbookLicense); sync() renews that whenever there is a connection.
 * Also holds what was done offline (place, bookmarks, highlights, prints) until it can be sent.
 */
(function () {
    'use strict';
    var DB = 'idea-ebooks', STORES = ['books', 'files', 'keys', 'queue', 'state'], db = null;
    var supported = !!(window.indexedDB && window.crypto && crypto.subtle && 'serviceWorker' in navigator);

    // ── storage ──
    function open() {
        return db || (db = new Promise(function (ok, no) {
            var r = indexedDB.open(DB, 1);
            r.onupgradeneeded = function () { STORES.forEach(function (s) { if (!r.result.objectStoreNames.contains(s)) r.result.createObjectStore(s); }); };
            r.onsuccess = function () { r.result.onversionchange = function () { r.result.close(); db = null; }; ok(r.result); };
            r.onerror = function () { db = null; no(r.error); };
        }));
    }
    function run(store, mode, fn) {
        return open().then(function (d) {
            return new Promise(function (ok, no) {
                var t = d.transaction(store, mode), req = fn(t.objectStore(store));
                t.oncomplete = function () { ok(req && req.result); };
                t.onerror = t.onabort = function () { no(t.error || new Error('storage')); };
            });
        });
    }
    function get(s, k) { return run(s, 'readonly', function (o) { return o.get(k); }); }
    function all(s) { return run(s, 'readonly', function (o) { return o.getAll(); }); }
    function put(s, k, v) { return run(s, 'readwrite', function (o) { return o.put(v, k); }); }
    function del(s, k) { return run(s, 'readwrite', function (o) { return o.delete(k); }); }

    // ── encryption ──
    function localKey() {
        return get('keys', 'k').then(function (k) {
            if (k) return k;
            return crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']).then(function (n) { return put('keys', 'k', n).then(function () { return n; }); });
        });
    }
    function lock(data) {
        return localKey().then(function (k) {
            var iv = crypto.getRandomValues(new Uint8Array(12));
            return crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, k, data).then(function (d) { return { iv: iv, data: d }; });
        });
    }
    function unlock(box) { return localKey().then(function (k) { return crypto.subtle.decrypt({ name: 'AES-GCM', iv: box.iv }, k, box.data); }); }
    function lockJson(v) { return lock(new TextEncoder().encode(JSON.stringify(v))); }
    function unlockJson(b) { return unlock(b).then(function (d) { return JSON.parse(new TextDecoder().decode(d)); }); }

    /** Fetch a book with its ticket ({url, key}) and undo the scrambling. */
    function fetchBook(ticket, onProgress) {
        if (!(window.crypto && crypto.subtle)) return Promise.reject(new Error('এই ব্রাউজারটি পুরোনো। Chrome, Firefox বা Safari-র নতুন সংস্করণে খুলুন।'));
        return fetch(ticket.url, { credentials: 'same-origin', cache: 'no-store' }).then(function (res) {
            if (!res.ok) {
                return res.json().catch(function () { return {}; }).then(function (d) {
                    var e = new Error(d.message || 'বইটি আনা গেল না (' + res.status + ')।'); e.status = res.status; throw e;
                });
            }
            var total = +res.headers.get('Content-Length') || 0;
            if (!onProgress || !res.body || !total) return res.arrayBuffer();
            var reader = res.body.getReader(), parts = [], got = 0;
            return (function step() {
                return reader.read().then(function (r) {
                    if (r.done) {
                        var out = new Uint8Array(got), at = 0;
                        parts.forEach(function (p) { out.set(p, at); at += p.length; });
                        return out.buffer;
                    }
                    parts.push(r.value); got += r.value.length; onProgress(Math.min(99, Math.round(got / total * 100)));
                    return step();
                });
            })();
        }).then(function (buf) {
            var raw = Uint8Array.from(atob(ticket.key), function (c) { return c.charCodeAt(0); });
            return crypto.subtle.importKey('raw', raw, 'AES-CTR', false, ['decrypt'])
                .then(function (k) { return crypto.subtle.decrypt({ name: 'AES-CTR', counter: new Uint8Array(16), length: 64 }, k, buf); });
        });
    }

    // ── this device ──
    function device() {
        var id = null;
        try { id = localStorage.getItem('idea_device'); } catch (e) { /* blocked */ }
        if (!/^[a-z0-9-]{8,40}$/.test(id || '')) {
            id = Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(12)), function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
            try { localStorage.setItem('idea_device', id); } catch (e) { /* blocked */ }
        }
        return id;
    }
    function deviceName() {
        var u = navigator.userAgent;
        var os = /iPad/.test(u) ? 'iPad' : /iPhone/.test(u) ? 'iPhone' : /Android/.test(u) ? 'অ্যান্ড্রয়েড' : /Windows/.test(u) ? 'উইন্ডোজ' : /Mac/.test(u) ? 'ম্যাক' : 'কম্পিউটার';
        var br = /Edg\//.test(u) ? 'Edge' : /Firefox/.test(u) ? 'Firefox' : /SamsungBrowser/.test(u) ? 'Samsung' : /Chrome/.test(u) ? 'Chrome' : /Safari/.test(u) ? 'Safari' : 'ব্রাউজার';
        return os + ' · ' + br;
    }

    // ── server ──
    var csrf = '';
    function token() { var m = document.querySelector('meta[name="csrf-token"]'); return csrf || (m && m.content) || ''; }
    function post(url, body) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin', body: JSON.stringify(body),
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' }
        });
    }
    function answer(res) {
        return res.json().catch(function () { return {}; }).then(function (d) {
            if (res.ok) return d;
            var e = new Error(res.status === 401 || res.status === 419 ? 'আবার লগইন করে চেষ্টা করুন।' : d.message || 'কাজটি হলো না। আবার চেষ্টা করুন।'); e.status = res.status; throw e;
        });
    }

    /** The page that opens without a connection, and everything it needs. */
    function worker() {
        if (!('serviceWorker' in navigator)) return Promise.reject(new Error('no worker'));
        var v = (document.querySelector('meta[name="ebook-shell"]') || {}).content || '1', src = '/ebook-sw.js?v=' + v;
        return Promise.all(['/my-ebooks', '/my-account'].map(function (scope) { return navigator.serviceWorker.register(src, { scope: scope, updateViaCache: 'none' }); })).then(function (regs) {
            return Promise.all(regs.map(function (r) {
                var w = r.installing || r.waiting;
                if (!w) return true;
                return new Promise(function (ok, no) {
                    var look = function () { if (w.state === 'activated') ok(true); else if (w.state === 'redundant') (r.active ? ok : no)(new Error('পড়ার পাতাটি অফলাইনের জন্য রাখা গেল না। আবার চেষ্টা করুন।')); };
                    w.addEventListener('statechange', look); look();
                });
            }));
        });
    }

    function cover(url) {
        if (!url) return Promise.resolve('');
        return fetch(url).then(function (r) { return r.ok ? r.blob() : null; }).then(function (b) {
            if (!b || b.size > 2e6) return '';
            return new Promise(function (ok) { var f = new FileReader(); f.onload = function () { ok(f.result); }; f.onerror = function () { ok(''); }; f.readAsDataURL(b); });
        }).catch(function () { return ''; });
    }

    /** Keep a book on this device. onStep(percent). */
    function save(id, onStep) {
        if (!supported) return Promise.reject(new Error('এই ব্রাউজারে অফলাইনে রাখা যায় না। Chrome, Edge, Firefox বা Safari-তে (প্রাইভেট উইন্ডো ছাড়া) খুলুন।'));
        id = +id;
        var user, granted = false;
        return worker().then(function () { return post('/my-ebooks/' + id + '/keep', { device: device(), name: deviceName() }); }).then(answer).then(function (d) {
            granted = true; user = d.user;
            var b = d.book, est = navigator.storage && navigator.storage.estimate ? navigator.storage.estimate() : Promise.resolve({});
            return Promise.resolve(est).then(function (e) {
                if (e.quota && e.quota - (e.usage || 0) < b.size * 1.2) throw new Error('ডিভাইসে যথেষ্ট জায়গা নেই। কিছু জায়গা খালি করে আবার চেষ্টা করুন।');
                return Promise.all([fetchBook(b.ticket, onStep), cover(b.cover)]);
            }).then(function (r) {
                return lock(r[0]).then(function (box) { return put('files', id, box); }).then(function () { delete b.ticket; b.cover = r[1]; return store(b, user, d.now); });
            });
        }).then(function () {
            if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(function () {});
            if (onStep) onStep(100);
        }).catch(function (e) {
            // half a book is no book: leave nothing behind, here or on the site's device list
            if (!granted) throw e;
            return get('books', id).catch(function () {}).then(function (had) {
                if (had) throw e;
                return Promise.all([del('files', id).catch(function () {}), post('/my-ebooks/' + id + '/drop', { device: device() }).catch(function () {})]).then(function () { throw e; });
            });
        }).catch(function (e) {
            if (e && e.name === 'QuotaExceededError') throw new Error('ডিভাইসে যথেষ্ট জায়গা নেই।');
            if (e && e.name === 'TypeError') throw new Error('ইন্টারনেট সংযোগ পাওয়া গেল না।');
            throw e;
        });
    }
    /** The card shown on the shelf (plain) and the licence (locked). */
    function store(b, user, now) {
        return lockJson({ id: b.id, user: user, until: b.until, print: b.print, printPages: b.printPages, watermark: b.watermark }).then(function (lic) {
            return put('books', b.id, { id: b.id, user: user, title: b.title, author: b.author, cover: b.cover || '', kind: b.kind, size: b.size, version: b.version, until: b.until, place: b.place, bookmarks: b.bookmarks || [], highlights: b.highlights || [], licence: lic });
        }).then(function () { return put('state', 'me', { user: user, clock: Math.max(now, Math.floor(Date.now() / 1000)) }); });
    }

    function remove(id, tell) {
        id = +id;
        return Promise.all([del('books', id), del('files', id)]).then(function () { if (tell !== false) return post('/my-ebooks/' + id + '/drop', { device: device() }).catch(function () {}); });
    }
    /** Everything off this browser (the reader signed out, or somebody else signed in). */
    function clear() {
        return Promise.all(STORES.map(function (s) { return run(s, 'readwrite', function (o) { return o.clear(); }); })).then(function () {
            try { Object.keys(localStorage).forEach(function (k) { if (/^idea_(ebook_(last_cfi|bookmarks|highlights)_|pdf_page_|place_|bm_)|^idea_ebook_queue$/.test(k)) localStorage.removeItem(k); }); } catch (e) { /* blocked */ }
        });
    }

    function list() { return supported ? all('books').then(function (r) { return r.sort(function (a, b) { return ((b.place || {}).at || 0) - ((a.place || {}).at || 0); }); }).catch(function () { return []; }) : Promise.resolve([]); }

    /** Open a kept book: {book, licence, data}. */
    function read(id) {
        id = +id;
        return Promise.all([get('books', id), get('files', id), get('state', 'me')]).then(function (r) {
            var b = r[0], me = r[2] || {}, now = Math.floor(Date.now() / 1000);
            if (!b || !r[1]) throw new Error('বইটি এই ডিভাইসে রাখা নেই।');
            return unlockJson(b.licence).then(function (lic) {
                if (lic.id !== id || lic.user !== me.user) throw new Error('বইটি অন্য অ্যাকাউন্টের।');
                if (now > lic.until) throw new Error('অফলাইনে পড়ার মেয়াদ শেষ। একবার ইন্টারনেটে যুক্ত হয়ে তাকটি খুললেই আবার চালু হবে।');
                if (now < (me.clock || 0) - 86400) throw new Error('ডিভাইসের তারিখ ঠিক নেই। তারিখ ঠিক করে আবার খুলুন।');
                if (now > (me.clock || 0)) put('state', 'me', { user: me.user, clock: now });
                return unlock(r[1]).then(function (data) { return { book: b, licence: lic, data: data }; });
            });
        });
    }
    /** Keep the reader's place, bookmarks or highlights with the copy. */
    function note(id, what) {
        id = +id;
        return get('books', id).then(function (b) { if (b) { Object.keys(what).forEach(function (k) { b[k] = what[k]; }); return put('books', id, b); } }).catch(function () {});
    }

    // ── what waits for a connection ──
    // Rows live in IndexedDB, or in localStorage where that is closed. Of a place, a highlight list and each bookmark
    // only the last word is kept, so an undone delete can never overtake the delete.
    var LS = 'idea_ebook_queue';
    function lsRows() { try { return JSON.parse(localStorage.getItem(LS) || '[]'); } catch (e) { return []; } }
    function lsSave(rows) { localStorage.setItem(LS, JSON.stringify(rows)); }
    function lsPut(row) { try { lsSave(lsRows().filter(function (r) { return r.key !== row.key; }).concat(row)); return true; } catch (e) { return false; } }
    var tick = 0;
    /** Resolves true when the action is safe in this browser. user: who did it (0: whoever keeps books here). */
    function queue(id, body, user) {
        id = +id;
        var many = body.action === 'bookmark' ? (body.bookmarks || []).map(function (b) { return [b.id, { action: 'bookmark', bookmarks: [b] }]; })
            : body.action === 'unbookmark' ? (body.bookmark_ids || []).map(function (b) { return [b, { action: 'unbookmark', bookmark_ids: [b] }]; }) : null;
        var one = body.action === 'progress' || body.action === 'highlights';
        return (user || !supported ? Promise.resolve(user) : get('state', 'me').then(function (me) { return me ? me.user : 0; })).catch(function () { return 0; }).then(function (u) {
            var rows = (many || [[null, body]]).map(function (m) {
                var t = Date.now() * 1000 + (tick = (tick + 1) % 1000);
                return { key: id + ':' + (m[0] !== null ? 'bm:' + m[0] : body.action + (one ? '' : ':' + t)), id: id, user: u || 0, t: t, body: m[1] };
            });
            return rows.reduce(function (p, row) {
                return p.then(function (fine) { return (supported ? put('queue', row.key, row).then(function () { return true; }) : Promise.reject()).catch(function () { return lsPut(row); }).then(function (k) { return k && fine; }); });
            }, Promise.resolve(true));
        });
    }
    function rows(user) {
        return (supported ? all('queue') : Promise.resolve([])).catch(function () { return []; }).then(function (r) {
            return r.concat(lsRows()).filter(function (q) { return !q.user || q.user === user; }).sort(function (a, b) { return (a.t || 0) - (b.t || 0); });
        });
    }
    /** Sent: forget it, unless something newer took its place meanwhile. */
    function sent(q) {
        try { lsSave(lsRows().filter(function (r) { return r.key !== q.key || r.t !== q.t; })); } catch (e) { /* closed */ }
        if (!supported) return Promise.resolve();
        return run('queue', 'readwrite', function (o) { var g = o.get(q.key); g.onsuccess = function () { if (g.result && g.result.t === q.t) o.delete(q.key); }; return g; }).catch(function () {});
    }
    var flushing = null;
    /** Send what waits. {left: rows still here, refused: [messages]} */
    function flush(user) {
        return flushing || (flushing = rows(user).then(function (list) {
            var jobs = [], refused = [], bm = {};
            list.forEach(function (q) {
                var a = q.body.action, k = q.id + a, field = a === 'bookmark' ? 'bookmarks' : 'bookmark_ids';
                if (!q.body[field] || (a !== 'bookmark' && a !== 'unbookmark')) { jobs[a === 'progress' ? 'unshift' : 'push']({ id: q.id, body: q.body, rows: [q] }); return; }
                if (!bm[k] || bm[k].rows.length >= 100) { var body = { action: a }; body[field] = []; bm[k] = { id: q.id, body: body, rows: [] }; jobs.push(bm[k]); }
                bm[k].body[field] = bm[k].body[field].concat(q.body[field]); bm[k].rows.push(q);
            });
            return jobs.reduce(function (p, j) {
                return p.then(function () { return post('/ebooks/' + j.id + '/progress', j.body); }).then(function (r) {
                    if (r.status === 401 || r.status === 419 || r.status === 429 || r.status >= 500) throw new Error('later');
                    return (r.ok ? Promise.resolve() : r.json().catch(function () { return {}; }).then(function (d) { refused.push(d.message || 'কিছু বদল সাইটে নেওয়া যায়নি।'); }))
                        .then(function () { return Promise.all(j.rows.map(sent)); });
                });
            }, Promise.resolve()).catch(function () {}).then(function () { return rows(user); }).then(function (left) { return { left: left, refused: refused }; });
        }).catch(function () { return { left: [], refused: [] }; }).then(function (r) { flushing = null; return r; }));
    }

    /** Renew what is kept here. {online, login, removed[], outdated[]} */
    var syncing = null;
    function sync() { return syncing || (syncing = renew().then(function (r) { syncing = null; return r; })); }
    function renew() {
        var none = { online: false, removed: [], outdated: [], refused: [] };
        if (!supported) return Promise.resolve(none);
        function ask() { return fetch('/my-ebooks/sync?device=' + device(), { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }); }
        return ask().then(function (res) {
            if (res.status === 401) return res.json().then(function (d) { return { online: true, login: d.login, removed: [], outdated: [], refused: [] }; });
            if (!res.ok) return none;
            return res.json().then(function (d) {
                csrf = d.csrf;
                return get('state', 'me').then(function (me) {
                    if (me && me.user !== d.user) return clear().then(function () { return { online: true, name: d.name, removed: [], outdated: [], refused: [], other: true }; });
                    return rows(d.user).then(function (wait) {
                        if (!wait.length) return [d, []];
                        // the lists above are from before this device's own work: send that first, then ask again
                        return flush(d.user).then(function (f) {
                            return ask().then(function (r) { return r.ok ? r.json() : null; }).then(function (n) { return n ? [n, f.refused] : Promise.reject(); });
                        });
                    }).then(function (got) {
                        var d = got[0];
                        return Promise.all([all('books'), rows(d.user)]).then(function (r) {
                            var out = { online: true, name: d.name, removed: [], outdated: [], refused: got[1] }, wait = {};
                            r[1].forEach(function (q) { wait[q.id + (/bookmark/.test(q.body.action) ? 'bookmarks' : q.body.action)] = true; });
                            return Promise.all(r[0].map(function (b) {
                                var n = d.books[b.id];
                                if (!n) { out.removed.push(b.title); return remove(b.id, false); }
                                if (n.version !== b.version) out.outdated.push(b.id);
                                n.cover = b.cover; n.version = b.version; n.kind = b.kind; n.size = b.size;
                                if (((b.place || {}).at || 0) > ((n.place || {}).at || 0)) n.place = b.place;
                                // still unsent: this device knows better
                                ['bookmarks', 'highlights'].forEach(function (k) { if (wait[b.id + k]) n[k] = b[k]; });
                                return store(n, d.user, d.now);
                            })).then(function () { return out; });
                        });
                    });
                });
            });
        }).catch(function () { return none; });
    }
    window.IdeaVault = { supported: supported, save: save, remove: remove, clear: clear, list: list, read: read, note: note, queue: queue, waiting: rows, flush: flush, sync: sync, fetchBook: fetchBook, worker: worker, device: device, has: function (id) { return supported ? get('books', +id).catch(function () {}) : Promise.resolve(); } };
    window.addEventListener('online', function () { sync(); });
})();

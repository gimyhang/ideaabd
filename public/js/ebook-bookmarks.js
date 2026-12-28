/*
 * Bookmarks of the e-book reader (methods of IdeaEpubReader, js/idea-epub-reader-engine.js).
 * Signed-in readers: the site keeps them (App\Support\EbookBookmarks); without a connection they wait in the browser
 * (js/ebook-vault.js). Guests and samples: this browser only, brought into the account the first time the full book opens.
 */
(function () {
    'use strict';
    const P = IdeaEpubReader.prototype, bn = IdeaEpubReader.bn, $ = id => document.getElementById(id);
    const MAX = 500, COLORS = ['blue', 'red', 'green', 'yellow', 'purple'];
    const clip = (t, n) => String(t || '').replace(/\s+/g, ' ').trim().slice(0, n);
    const tight = t => String(t || '').replace(/\s+/g, '');
    const newId = () => 'bm_' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    const read = k => { try { const v = JSON.parse(localStorage.getItem(k) || 'null'); return Array.isArray(v) ? v : null; } catch (e) { return null; } };
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; };
    const icon = name => { const i = el('i', 'fa-solid ' + name); i.setAttribute('aria-hidden', 'true'); return i; };

    /** Any bookmark, old or new, in one shape. */
    function shape(b) {
        const title = clip(b.title, 120);
        return {
            id: String(b.id || newId()), page: +b.page || null, cfi: b.cfi || null, percent: b.percent == null ? null : +b.percent,
            title: /^পৃষ্ঠা\s*[\d০-৯]*$/.test(title) ? '' : title, note: String(b.note || '').trim().slice(0, 1000), color: COLORS.includes(b.color) ? b.color : 'blue',
            chapter: clip(b.chapter, 200), excerpt: clip(b.excerpt, 200), v: b.v || null, at: +b.at || 0
        };
    }

    Object.assign(P, {
        // ── start ──
        initBookmarks() {
            const c = this.config, legacy = 'idea_ebook_bookmarks_' + c.ebookId;
            this._bmKey = 'idea_bm_' + (c.isSample ? 'sample_' : 'guest_') + c.ebookId;
            // the site's list for signed-in readers; this browser's for the rest
            const list = this.syncOn ? (c.initialBookmarks || []) : (read(this._bmKey) || read(legacy) || []);
            this.bookmarks = list.map(shape);
            this._bmBusy = 0;
            this._bmLater = false;
            if (this.syncOn) this.catchUp();
            this.bindBookmarks();
            this.renderBookmarksList();
        },

        /** What waits in this browser belongs in the list too; then send it, and bring in what was marked before signing in. */
        catchUp() {
            const V = window.IdeaVault, c = this.config, mine = () => V.waiting(c.userId).then(r => r.filter(q => q.id === +c.ebookId && /bookmark/.test(q.body.action)));
            const send = () => {
                if (c.offline || navigator.onLine === false) return Promise.resolve();
                return V.flush(c.userId).then(r => { if (r.refused.length) this.showDrmToast(r.refused[0]); return mine(); }).then(left => { this._bmLater = left.length > 0; });
            };
            mine().then(rows => {
                rows.forEach(q => {
                    (q.body.bookmarks || []).forEach(b => this.putLocal(shape(b)));
                    (q.body.bookmark_ids || []).forEach(id => { this.bookmarks = this.bookmarks.filter(b => b.id !== id); });
                });
                this._bmLater = rows.length > 0;
                if (rows.length) this.renderBookmarksList();
                return send();
            }).then(() => {
                const keys = ['idea_bm_guest_' + c.ebookId, 'idea_bm_sample_' + c.ebookId], has = new Set(this.bookmarks.map(b => b.id));
                const add = keys.flatMap(k => read(k) || []).map(shape).filter(b => !has.has(b.id)).slice(0, MAX - this.bookmarks.length);
                const done = () => keys.forEach(k => { try { localStorage.removeItem(k); } catch (e) {} });
                if (!add.length) return done();
                add.forEach(b => this.putLocal(b));
                this.saveBookmarks({ action: 'bookmark', bookmarks: add }).then(r => { if (r.ok) { done(); this.showDrmToast(bn(add.length) + 'টি আগের বুকমার্ক আপনার অ্যাকাউন্টে যোগ হলো।'); } });
            }).catch(() => {});
            window.addEventListener('online', send);
        },

        bindBookmarks() {
            const on = (id, ev, fn) => { const n = $(id); if (n) n.addEventListener(ev, fn); };
            on('btn-add-bookmark', 'click', () => this.toggleBookmark());
            on('bm-prev', 'click', () => this.stepBookmark(-1));
            on('bm-next', 'click', () => this.stepBookmark(1));
            on('bm-find', 'input', () => this.renderBookmarksList());
            const sort = $('bm-sort');
            if (sort) {
                try { sort.value = localStorage.getItem('idea_reader_bm_sort') === 'book' ? 'book' : 'new'; } catch (e) {}
                sort.addEventListener('change', () => { try { localStorage.setItem('idea_reader_bm_sort', sort.value); } catch (e) {} this.renderBookmarksList(); });
            }
            on('bm-clear', 'click', e => this.askTwice(e.currentTarget, 'সত্যিই সব মুছবেন?', () => this.removeBookmarks(this.bookmarks.slice())));
            on('bmForm', 'submit', e => { e.preventDefault(); this.saveEdit(); });
            ['epub-viewer-wrapper', 'pdf-viewer-wrapper'].forEach(id => { const w = $(id); if (w) { const r = el('div', 'bm-ribbon'); r.hidden = true; r.setAttribute('aria-hidden', 'true'); w.appendChild(r); } });
        },

        /** First press asks, second does it. */
        askTwice(btn, words, yes) {
            if (btn._sure) { btn._sure(); yes(); return; }
            const say = btn.querySelector('span') || btn, was = say.textContent;
            btn.classList.add('is-asking'); say.textContent = words;
            const back = () => { clearTimeout(t); btn._sure = null; btn.classList.remove('is-asking'); say.textContent = was; };
            const t = setTimeout(back, 4000);
            btn._sure = back;
        },

        // ── where is it ──
        sameFile(b) { return !b.v || !this.config.version || b.v === this.config.version; },
        cfiCompare(a, b) { try { return (this._cfi = this._cfi || new ePub.CFI()).compare(a, b); } catch (e) { return NaN; } },

        /** Is this bookmark on the page now open? The size of the letters does not matter. */
        isHere(b) {
            if (this.pdfDoc) return b.page === this.currentLocation;
            const at = this._at;
            if (!at || !b.cfi || !this.sameFile(b)) return false;
            if (b.cfi === at.start.cfi) return true;
            return this.cfiCompare(b.cfi, at.start.cfi) >= 0 && this.cfiCompare(b.cfi, at.end.cfi) < 0;
        },
        bookmarksHere() { return this.bookmarks.filter(b => this.isHere(b)); },

        pageOf(b) { return b.page || (!this.pdfDoc && this._counted && b.cfi && this.sameFile(b) ? this.pageOfCfi(b.cfi) : null); },
        inOrder(a, b) {
            if (!this.pdfDoc && a.cfi && b.cfi && this.sameFile(a) && this.sameFile(b)) { const r = this.cfiCompare(a.cfi, b.cfi); if (r) return r; }
            return (this.pageOf(a) || 0) - (this.pageOf(b) || 0) || a.at - b.at;
        },
        nameOf(b) { const p = this.pageOf(b); return b.title || b.chapter || (p ? 'পৃষ্ঠা ' + bn(p) : 'বুকমার্ক'); },

        /** Chapter names by place in the book. */
        chapterNames() {
            const names = {};
            const walk = list => (list || []).forEach(t => { const s = this.book.spine.get(t.href.split('#')[0]) || this.book.spine.get(t.href); if (s && !names[s.index]) names[s.index] = (t.label || '').trim(); walk(t.subitems); });
            walk(this.book.navigation && this.book.navigation.toc);
            return names;
        },
        chapterHere() {
            if (this.pdfDoc) return this.pdfChapters().then(list => (list.filter(c => c.page <= this.currentLocation).pop() || {}).title || '');
            const names = this.chapterNames();
            for (let i = this._at.start.index; i >= 0; i--) if (names[i]) return Promise.resolve(names[i]);
            return Promise.resolve('');
        },
        pdfChapters() {
            const doc = this.pdfDoc;
            return this._pdfToc || (this._pdfToc = doc.getOutline().then(items => {
                const flat = [], walk = (l, d) => (l || []).forEach(it => { flat.push(it); if (d < 2) walk(it.items, d + 1); });
                walk(items, 0);
                return Promise.all(flat.slice(0, 300).map(it => Promise.resolve(typeof it.dest === 'string' ? doc.getDestination(it.dest) : it.dest).then(d => d && d[0] ? doc.getPageIndex(d[0]) : -1).then(i => ({ title: it.title || '', page: i + 1 })).catch(() => ({ page: 0 }))));
            }).then(l => l.filter(c => c.page > 0).sort((a, b) => a.page - b.page)).catch(() => []));
        },
        pdfText(n) { return this.pdfDoc.getPage(n).then(p => p.getTextContent()).then(t => t.items.map(i => i.str).join(' ')).catch(() => ''); },

        /** The first words of the page. */
        excerptHere() {
            if (this.pdfDoc) return this.pdfText(this.currentLocation).then(t => clip(t, 90));
            try {
                const range = this.rendition.getRange(this._at.start.cfi), doc = range.startContainer.ownerDocument, walk = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
                let node = range.startContainer, text = '';
                if (node.nodeType === 3) { text = node.data.slice(range.startOffset); walk.currentNode = node; } else walk.currentNode = node.childNodes[range.startOffset] || node;
                while (clip(text, 90).length < 90 && (node = walk.nextNode())) text += ' ' + node.data;
                return Promise.resolve(clip(text, 90));
            } catch (e) { return Promise.resolve(''); }
        },

        // ── add, change, remove ──
        toggleBookmark() {
            if (!this.pdfDoc && !this._at) { this.showDrmToast('বইটি এখনো খুলছে, একটু পরে চেষ্টা করুন।'); return; }
            const here = this.bookmarksHere();
            if (here.length) { this.removeBookmarks(here); return; }
            if (this.bookmarks.length >= MAX) { this.showDrmToast('একটি বইয়ে ' + bn(MAX) + 'টির বেশি বুকমার্ক রাখা যায় না। পুরোনো কিছু মুছে আবার দিন।'); return; }
            const sure = !!this.pdfDoc || !!this._counted;
            const b = shape({ page: sure ? this.currentLocation : null, cfi: this.pdfDoc ? null : this.currentCfi, percent: sure ? this.percentOf(this.currentLocation) : null, v: this.config.version, at: Date.now() });
            const words = Promise.all([this.chapterHere().catch(() => ''), this.excerptHere()]);
            this.putLocal(b);                      // shown at once; “saved” is said when it is
            this.renderBookmarksList();
            words.then(([chapter, excerpt]) => {
                b.chapter = clip(chapter, 200); b.excerpt = clip(excerpt, 200);
                if (!this.bookmarks.some(x => x.id === b.id)) return null;      // taken off again already
                this.renderBookmarksList();
                return this.saveBookmarks({ action: 'bookmark', bookmarks: [b] });
            }).then(r => {
                if (!r) return;
                if (r.ok) this.bar(r.words || 'বুকমার্ক রাখা হলো।', 'নাম বা নোট দিন', () => this.editBookmark(b.id));
                else { this.bookmarks = this.bookmarks.filter(x => x.id !== b.id); this.renderBookmarksList(); this.showDrmToast(r.words); }
            });
        },
        percentOf(page) { const n = this.totalLocations || 1; return Math.min(100, this.pdfDoc ? Math.round(page / n * 100) : Math.floor((page - 1) / n * 100)); },
        putLocal(b) { const i = this.bookmarks.findIndex(x => x.id === b.id); if (i < 0) this.bookmarks.push(b); else this.bookmarks[i] = b; },

        removeBookmarks(gone) {
            if (!gone.length) return;
            const ids = gone.map(b => b.id), n = gone.length;
            this.bookmarks = this.bookmarks.filter(b => !ids.includes(b.id));
            this.renderBookmarksList();
            const back = () => { gone.forEach(b => this.putLocal(b)); this.renderBookmarksList(); };
            const sent = this.saveBookmarks({ action: 'unbookmark', bookmark_ids: ids });
            this.bar(n > 1 ? bn(n) + 'টি বুকমার্ক মুছে গেছে।' : 'বুকমার্ক মুছে গেছে।', 'ফিরিয়ে আনুন', () => {
                back();
                sent.then(() => this.saveBookmarks({ action: 'bookmark', bookmarks: gone })).then(r => this.showDrmToast(r.ok ? 'ফিরিয়ে আনা হলো।' : r.words));
            });
            sent.then(r => { if (!r.ok) { back(); this.bar(); this.showDrmToast('মোছা গেল না। ' + r.words); } });
        },

        editBookmark(id) {
            const b = this.bookmarks.find(x => x.id === id), m = $('bookmarkModal');
            if (!b || !m) return;
            this._editing = id;
            this.bar();
            $('bmAbout').textContent = [b.chapter, this.pageOf(b) ? 'পৃষ্ঠা ' + bn(this.pageOf(b)) : ''].filter(Boolean).join(', ');
            $('bmName').value = b.title; $('bmName').placeholder = this.nameOf(Object.assign({}, b, { title: '' })); $('bmNote').value = b.note;
            m.querySelectorAll('[name="bmColor"]').forEach(r => { r.checked = r.value === b.color; });
            bootstrap.Modal.getOrCreateInstance(m).show();
            m.addEventListener('shown.bs.modal', () => $('bmName').focus(), { once: true });
        },
        saveEdit() {
            const was = this.bookmarks.find(x => x.id === this._editing), m = $('bookmarkModal');
            bootstrap.Modal.getOrCreateInstance(m).hide();
            if (!was) return;
            const b = Object.assign({}, was, { title: clip($('bmName').value, 120), note: $('bmNote').value.trim().slice(0, 1000), color: (m.querySelector('[name="bmColor"]:checked') || {}).value || was.color });
            this.putLocal(b); this.renderBookmarksList();
            this.saveBookmarks({ action: 'bookmark', bookmarks: [b] }).then(r => {
                if (!r.ok) { this.putLocal(was); this.renderBookmarksList(); }
                this.showDrmToast(r.ok ? r.words || 'বদল রাখা হলো।' : r.words);
            });
        },

        /** Send, or keep here. Resolves {ok, words}; words only when there is more to say than “saved”. */
        saveBookmarks(payload) {
            const c = this.config, keep = () => window.IdeaVault.note(c.ebookId, { bookmarks: this.bookmarks.slice().sort((a, b) => a.at - b.at) });
            if (!this.syncOn) {
                try { localStorage.setItem(this._bmKey, JSON.stringify(this.bookmarks)); } catch (e) { return Promise.resolve({ ok: false, words: 'এই ব্রাউজারে জমা রাখা বন্ধ, তাই বুকমার্ক রাখা গেল না।' }); }
                return Promise.resolve({ ok: true });
            }
            keep();
            this._bmBusy++;
            return this.postAction(payload).then(r => {
                this._bmBusy--;
                if (r && r.queued !== undefined) {
                    if (!r.queued) return { ok: false, words: 'নেট নেই, আর এই ব্রাউজারে জমা রাখাও বন্ধ। তাই রাখা গেল না।' };
                    this._bmLater = true;
                    return { ok: true, words: r.login ? 'এই ডিভাইসে রাখা হলো। আবার লগইন করলে অ্যাকাউন্টে যাবে।' : 'এই ডিভাইসে রাখা হলো। নেট এলে অ্যাকাউন্টে যাবে।' };
                }
                if (!r || r.success !== true) return { ok: false, words: (r && r.message) || 'সাইট বদলটি নেয়নি। পাতাটি আবার খুলে চেষ্টা করুন।' };
                // the site's list also has what other devices did; an answer older than our last change does not count
                if (!this._bmBusy && !this._bmLater && Array.isArray(r.bookmarks)) { this.bookmarks = r.bookmarks.map(shape); keep(); this.renderBookmarksList(); }
                return { ok: true };
            });
        },

        // ── go there ──
        openBookmark(b) {
            if (window.innerWidth < 992) this.closeAllDrawers();
            this._bmLast = b.id;
            const guess = 'বইয়ের ফাইল বদলেছে। জায়গাটি হুবহু মেলেনি, কাছাকাছি খোলা হলো।', lost = 'বুকমার্কের জায়গাটি বইয়ে পাওয়া গেল না।';
            const near = () => {
                const page = b.percent != null && !this.sameFile(b) ? Math.min(this.totalLocations, Math.max(1, Math.round(b.percent / 100 * this.totalLocations) + (this.pdfDoc ? 0 : 1))) : b.page;
                if (!page || page > this.totalLocations) { this.showDrmToast(lost); return; }
                this.jumpToPage(page);
                if (!this.sameFile(b)) this.showDrmToast(guess);
            };
            const moved = place => { this.putLocal(Object.assign({}, b, place, { v: this.config.version })); this.saveBookmarks({ action: 'bookmark', bookmarks: [this.bookmarks.find(x => x.id === b.id)] }); this.renderBookmarksList(); };
            if (this.pdfDoc) {
                if (this.sameFile(b) || !b.excerpt) { near(); return Promise.resolve(); }
                return this.findInPdf(b).then(n => { if (n) { this.jumpToPage(n); moved({ page: n, percent: this.percentOf(n) }); } else near(); });
            }
            const find = () => this.findInEpub(b).then(cfi => cfi ? this.rendition.display(cfi).then(() => moved({ cfi: cfi, page: this._counted ? this.pageOfCfi(cfi) : null })) : (this._counting || Promise.resolve()).then(near)).catch(() => this.showDrmToast(lost));
            if (b.cfi && this.sameFile(b)) return this.rendition.display(b.cfi).catch(find);
            return b.excerpt ? find() : (this._counting || Promise.resolve()).then(near);
        },
        stepBookmark(way) {
            const list = this.bookmarks.slice().sort((a, b) => this.inOrder(a, b));
            if (!list.length) { this.showDrmToast('এই বইয়ে এখনো বুকমার্ক নেই।'); return; }
            let i = list.findIndex(b => this.isHere(b)), to;
            if (i >= 0) to = list[(i + way + list.length) % list.length];
            else {
                const here = this.pdfDoc ? { page: this.currentLocation, at: 0 } : { cfi: this.currentCfi, page: this.currentLocation, at: 0 };
                const side = list.filter(b => way > 0 ? this.inOrder(b, here) > 0 : this.inOrder(b, here) < 0);
                to = way > 0 ? side[0] || list[0] : side[side.length - 1] || list[list.length - 1];
            }
            if (list.length === 1 && i === 0) { this.showDrmToast('এই বইয়ে একটিই বুকমার্ক, আপনি সেখানেই আছেন।'); return; }
            this.openBookmark(to);
        },
        /** A new file of the book: find the same words, starting where the bookmark was. */
        async findInEpub(b) {
            const want = tight(b.excerpt).slice(0, 40), items = this.book.spine.spineItems;
            if (want.length < 12) return null;
            let from = 0;
            try { from = Math.min(items.length - 1, Math.max(0, new ePub.CFI(b.cfi).spinePos)); } catch (e) {}
            const order = items.map((x, i) => i).sort((x, y) => Math.abs(x - from) - Math.abs(y - from));
            for (const i of order) {
                const item = items[i], shown = this.isShown(item.index);
                try {
                    await item.load(this.book.load.bind(this.book));
                    const doc = item.document, walk = doc.createTreeWalker(doc.body || doc.documentElement, NodeFilter.SHOW_TEXT);
                    let node, all = ''; const marks = [];
                    while ((node = walk.nextNode())) { const t = tight(node.data); if (t) { marks.push([all.length, node]); all += t; } }
                    const at = all.indexOf(want);
                    if (at >= 0) {
                        const hit = marks.filter(m => m[0] <= at).pop();
                        let skip = at - hit[0], pos = 0;
                        for (; pos < hit[1].data.length; pos++) if (!/\s/.test(hit[1].data[pos]) && skip-- === 0) break;
                        const r = doc.createRange(); r.setStart(hit[1], pos); r.collapse(true);
                        return item.cfiFromRange(r);
                    }
                } catch (e) { /* next chapter */ } finally { if (!shown) item.unload(); }
            }
            return null;
        },
        async findInPdf(b) {
            const want = tight(b.excerpt).slice(0, 40), total = this.pdfDoc.numPages, from = Math.min(total, b.page || 1);
            if (want.length < 12) return 0;
            for (let d = 0; d < total; d++) for (const n of d ? [from - d, from + d] : [from]) if (n >= 1 && n <= total && tight(await this.pdfText(n)).includes(want)) return n;
            return 0;
        },

        // ── what is seen ──
        /** Called when a page opens. */
        markHere() {
            const here = this.bookmarksHere(), btn = $('btn-add-bookmark'), on = here.length > 0;
            if (btn) {
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                btn.classList.toggle('is-marked', on);
                btn.title = on ? 'এই পাতার বুকমার্ক তুলে দিন (B)' : 'এই পাতায় বুকমার্ক দিন (B)';
                btn.querySelector('i').className = (on ? 'fa-solid' : 'fa-regular') + ' fa-bookmark';
            }
            document.querySelectorAll('.bm-ribbon').forEach(r => { r.hidden = !on; if (on) r.dataset.color = here[0].color; });
            document.querySelectorAll('#bookmarks-list .bm-item').forEach(li => li.classList.toggle('is-here', here.some(b => b.id === li.dataset.id)));
        },

        /** Pages have been counted: give a number to bookmarks that were made before. */
        pagesCounted() {
            const fix = this.bookmarks.filter(b => !b.page && b.cfi && this.sameFile(b));
            fix.forEach(b => { b.page = this.pageOfCfi(b.cfi); b.percent = this.percentOf(b.page); });
            if (fix.length) this.saveBookmarks({ action: 'bookmark', bookmarks: fix });
            this.renderBookmarksList();
        },

        /** Message with one button, for a few seconds. */
        bar(text, label, fn) {
            const n = $('bm-bar');
            if (!n) return;
            clearTimeout(this._bar);
            n.hidden = !text;
            if (!text) return;
            if (this.dom.drmToast) this.dom.drmToast.style.display = 'none';
            n.firstElementChild.textContent = text;
            const b = n.lastElementChild; b.textContent = label;
            b.onclick = () => { n.hidden = true; fn(); };
            this._bar = setTimeout(() => { n.hidden = true; }, 7000);
        },

        renderBookmarksList() {
            const list = this.dom.bookmarksList, total = this.bookmarks.length;
            document.querySelectorAll('[data-bm-count]').forEach(n => { n.textContent = bn(total); n.hidden = !total; });
            document.querySelectorAll('.bm-tools').forEach(n => { n.hidden = !total; });
            this.drawMarks();
            this.markHere();
            if (!list) return;
            list.textContent = '';
            if (!total) { list.append(el('li', 'bm-none', 'এই বইয়ে এখনো বুকমার্ক নেই। পাতায় থেকে উপরের বুকমার্ক বোতাম চাপুন।')); return; }
            const q = clip(($('bm-find') || {}).value, 100).toLowerCase(), byBook = ($('bm-sort') || {}).value === 'book';
            const rows = this.bookmarks.filter(b => !q || [this.nameOf(b), b.note, b.chapter, b.excerpt, 'পৃষ্ঠা ' + bn(this.pageOf(b) || ''), String(this.pageOf(b) || '')].join(' ').toLowerCase().includes(q))
                .sort((a, b) => byBook ? this.inOrder(a, b) : b.at - a.at);
            if (!rows.length) { list.append(el('li', 'bm-none', 'এই কথায় কোনো বুকমার্ক মেলেনি।')); return; }
            const bangla = /[\u0980-\u09ff]/;
            rows.forEach(b => {
                const li = el('li', 'bm-item'), go = el('button', 'bm-go'), acts = el('div', 'bm-acts'), page = this.pageOf(b), name = this.nameOf(b), auto = !b.title && !b.chapter;
                li.dataset.id = b.id; li.dataset.color = b.color;
                go.type = 'button';
                go.append(el('strong', '', name));
                const facts = [b.title && b.chapter, page && !auto && 'পৃষ্ঠা ' + bn(page), b.percent != null && bn(b.percent) + '%', b.at && new Date(b.at).toLocaleDateString('bn-BD', { day: 'numeric', month: 'long', year: 'numeric' })].filter(Boolean);
                if (facts.length) go.append(el('small', '', facts.join(' · ')));
                // the letters of old-style (non-Unicode) PDFs come out as gibberish: not shown
                if (b.excerpt && (!this.pdfDoc || bangla.test(b.excerpt) || !bangla.test(this.config.ebookTitle))) go.append(el('span', 'bm-text', b.excerpt + '…'));
                if (b.note) go.append(el('span', 'bm-note', b.note));
                go.addEventListener('click', () => this.openBookmark(b));
                const edit = el('button', 'reader-btn'), del = el('button', 'reader-btn');
                edit.type = del.type = 'button';
                edit.append(icon('fa-pen'), el('span', '', 'সাজান')); edit.setAttribute('aria-label', name + ': নাম, নোট ও রং');
                del.append(icon('fa-trash-can'), el('span', '', 'মুছুন')); del.setAttribute('aria-label', name + ': মুছুন');
                edit.addEventListener('click', () => this.editBookmark(b.id));
                del.addEventListener('click', () => this.askTwice(del, 'সত্যিই মুছবেন?', () => this.removeBookmarks([b])));
                acts.append(edit, del); li.append(go, acts); list.append(li);
            });
            this.markHere();
        },

        /** Little marks over the page slider. */
        drawMarks() {
            const box = $('bm-marks'), last = this.totalLocations;
            if (!box) return;
            box.textContent = '';
            if (!(this._counted || this.pdfDoc) || last < 2) return;
            this.bookmarks.forEach(b => { const p = this.pageOf(b); if (!p || p > last) return; const m = el('i'); m.dataset.color = b.color; m.style.left = (p - 1) / (last - 1) * 100 + '%'; box.append(m); });
        }
    });
})();

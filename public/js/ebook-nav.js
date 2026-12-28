/*
 * Finding the way in the e-book reader (methods of IdeaEpubReader): turning pages, page numbers, contents, search,
 * the way back after a jump, and what comes after the last page.
 */
(function () {
    'use strict';
    const P = IdeaEpubReader.prototype, bn = IdeaEpubReader.bn, $ = id => document.getElementById(id);
    const digits = t => String(t || '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d));
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; };
    const touch = () => window.matchMedia('(hover: none)').matches;

    Object.assign(P, {
        initNav() {
            const on = (id, ev, fn) => { const n = $(id); if (n) n.addEventListener(ev, fn); };
            this._toc = [];
            on('btn-back-jump', 'click', () => this.goBack());
            on('btn-open-jump-modal', 'click', () => this.openJump());
            on('jumpForm', 'submit', e => {
                e.preventDefault();
                const n = parseInt(digits($('jump-page-input').value), 10), last = this.totalLocations;
                if (!n || n < 1 || n > last) { $('jumpSay').textContent = '১ থেকে ' + bn(last) + '-এর মধ্যে একটি পৃষ্ঠা লিখুন।'; $('jump-page-input').select(); return; }
                bootstrap.Modal.getOrCreateInstance($('goToPageModal')).hide();
                this.jumpToPage(n);
            });
            on('hit-prev', 'click', () => this.openHit(this._hit - 1));
            on('hit-next', 'click', () => this.openHit(this._hit + 1));
            on('hit-close', 'click', () => this.closeHits());
            on('zen-out', 'click', () => this.toggleZenMode());
            on('endAgain', 'click', () => this.jumpToPage(1));
            const s = this.dom.scrubber, tip = $('page-tip');
            if (s && tip) {
                s.addEventListener('input', () => {
                    const n = +s.value, name = this.chapterAtPage(n);
                    tip.textContent = 'পৃষ্ঠা ' + bn(n) + (name ? ' · ' + name : '');
                    tip.hidden = false; tip.style.left = (n - 1) / Math.max(1, s.max - 1) * 100 + '%';
                });
                ['change', 'blur', 'pointerup'].forEach(ev => s.addEventListener(ev, () => { tip.hidden = true; }));
            }
        },

        // ── turning ──
        scrolls() { return !this.pdfDoc && this.currentFlow === 'scrolled-doc'; },
        box() { return this.rendition && this.rendition.manager && this.rendition.manager.container; },

        /** One page on (+1) or back (-1), whatever the layout. */
        turn(way) {
            if (!this.rendition || !this._at) return;
            this._follow = false;                       // listening does not pull the page back
            this._want = null;
            const at = this._at, last = this.book.spine.length - 1;
            if (this.scrolls()) {
                const b = this.box(), room = way > 0 ? b.scrollHeight - b.clientHeight - b.scrollTop : b.scrollTop;
                if (room > 4) { b.scrollBy({ top: way * Math.max(80, b.clientHeight - 60), behavior: 'smooth' }); return; }
                if (way > 0 && at.start.index >= last) { this.showEnd(); return; }
                if (way < 0 && at.start.index <= 0) return;
                (way > 0 ? this.rendition.next() : this.rendition.prev()).then(() => { if (way < 0) { const c = this.box(); c.scrollTop = c.scrollHeight; } });
                return;
            }
            if (way > 0 && at.atEnd) { this.showEnd(); return; }
            if (way > 0) this.rendition.next(); else this.rendition.prev();
        },

        /** After every page: arrows, contents, the way back. */
        arrived() {
            const first = this.pdfDoc ? this.currentLocation <= 1 : !!(this._at && this._at.atStart);
            document.querySelectorAll('#nav-prev, .foot-turn[data-press="nav-prev"]').forEach(b => { b.disabled = first; });
            this.markChapter();
            if (this._from && ++this._from.turns > 8) this.forget();
        },

        showEnd() {
            const m = $('endModal');
            if (m) bootstrap.Modal.getOrCreateInstance(m).show();
        },

        // ── the way back ──
        /** Call before a jump. */
        remember() {
            this._follow = false;
            const page = this.currentLocation, cfi = this.pdfDoc ? null : this.currentCfi, btn = $('btn-back-jump');
            if (!btn || !page || (!cfi && !this.pdfDoc) || (this._from && this._from.cfi === cfi && this._from.page === page)) return;
            this._from = { page: page, cfi: cfi, turns: 0 };
            btn.querySelector('span').textContent = this._counted || this.pdfDoc ? bn(page) : '';
            btn.setAttribute('aria-label', 'আগের জায়গায় ফিরুন' + (this._counted || this.pdfDoc ? ', পৃষ্ঠা ' + bn(page) : ''));
            btn.title = btn.getAttribute('aria-label');
            btn.hidden = false;
        },
        forget() { this._from = null; const b = $('btn-back-jump'); if (b) b.hidden = true; },
        goBack() {
            const f = this._from;
            this.forget();
            if (!f) return;
            this._want = f.page;
            if (f.cfi) this.rendition.display(f.cfi).catch(() => {}); else { this.jumpToPage(f.page); this.forget(); }
        },
        openJump() {
            if (!this.pdfDoc && !this._counted) { this.showDrmToast('পাতা গোনা হচ্ছে, একটু পরে চেষ্টা করুন।'); return; }
            $('jump-page-input').value = bn(this.currentLocation);
            $('jumpAll').textContent = 'পৃষ্ঠা নম্বর (১ থেকে ' + bn(this.totalLocations) + ')';
            $('jumpSay').textContent = '';
            const m = $('goToPageModal');
            m.addEventListener('shown.bs.modal', () => $('jump-page-input').select(), { once: true });
            bootstrap.Modal.getOrCreateInstance(m).show();
        },

        // ── contents ──
        chapterOf(index) {
            const names = this._names = this._names || this.chapterNames();
            for (let i = index; i >= 0; i--) if (names[i]) return names[i];
            return '';
        },
        chapterAtPage(n) {
            if (this.pdfDoc) return (this._toc.filter(t => t.page && t.page <= n).pop() || {}).name || '';
            const cfi = this._counted && this.book.locations.cfiFromLocation(n - 1);
            try { return cfi && cfi !== -1 ? this.chapterOf(new ePub.CFI(cfi).spinePos) : ''; } catch (e) { return ''; }
        },

        /** Rows of the contents: [{name, depth, go, index, frag, dest}]. */
        drawContents(rows) {
            const list = this.dom.tocList;
            if (!list) return;
            list.textContent = '';
            this._toc = rows;
            if (!rows.length) { list.append(el('li', 'bm-none', 'এই বইয়ে সূচিপত্র নেই। মেনু থেকে “পৃষ্ঠায় যান” ব্যবহার করুন।')); return; }
            rows.forEach(r => {
                const li = el('li'), b = el('button', 'toc-go');
                b.type = 'button'; b.style.setProperty('--depth', r.depth);
                b.append(el('span', '', r.name), el('small'));
                b.addEventListener('click', () => { this.remember(); if (window.innerWidth < 992) this.closeAllDrawers(); r.go(); });
                r.row = b; li.append(b); list.append(li);
            });
            this.numberContents();
            this.markChapter();
        },
        loadTableOfContents() {
            if (!this.book) return;
            this.book.loaded.navigation.then(nav => {
                const rows = [], walk = (l, d) => (l || []).forEach(t => {
                    const s = this.book.spine.get(t.href) || this.book.spine.get(t.href.split('#')[0]);
                    rows.push({ name: (t.label || '').trim() || 'অধ্যায়', depth: d, index: s ? s.index : -1, frag: t.href.split('#')[1] || '', go: () => this.rendition.display(t.href).catch(() => this.showDrmToast('অধ্যায়টি খোলা গেল না।')) });
                    walk(t.subitems, d + 1);
                });
                walk(nav && nav.toc, 0);
                this.drawContents(rows);
            }).catch(() => this.drawContents([]));
        },
        /** Page numbers, once the pages are counted; a heading inside a chapter needs its chapter opened to find it. */
        async numberContents() {
            if (this.pdfDoc || !this._counted || this._numbering) return;
            this._numbering = true;
            const first = {};
            (this.book.locations._locations || []).forEach((c, i) => { const m = /^epubcfi\(\/\d+\/(\d+)/.exec(c), x = m ? m[1] / 2 - 1 : -1; if (first[x] === undefined) first[x] = i + 1; });
            for (const r of this._toc) {
                if (r.index < 0) continue;
                r.page = first[r.index];
                if (r.frag && this._toc.some(o => o !== r && o.index === r.index)) {
                    const s = this.book.spine.get(r.index), shown = this.isShown(r.index);
                    try { await s.load(this.book.load.bind(this.book)); const n = s.document.getElementById(decodeURIComponent(r.frag)); if (n) { r.cfi = s.cfiFromElement(n); r.page = this.pageOfCfi(r.cfi); } } catch (e) { /* the chapter's own page stays */ }
                    if (!shown) s.unload();
                }
                if (r.page) r.row.lastElementChild.textContent = bn(r.page);
            }
            this._numbering = false;
            this.markChapter();
        },
        markChapter() {
            const rows = this._toc || [], at = this._at;
            let now = null;
            rows.forEach(r => {
                const passed = this.pdfDoc ? r.page && r.page <= this.currentLocation
                    : at && r.index >= 0 && (r.index < at.start.index || (r.index === at.start.index && (!r.cfi || this.cfiCompare(r.cfi, at.end.cfi) <= 0)));
                if (passed) now = r;
            });
            rows.forEach(r => { r.row.classList.toggle('active', r === now); if (r === now) r.row.setAttribute('aria-current', 'true'); else r.row.removeAttribute('aria-current'); });
        },
        /** Contents of a PDF, when it has them. */
        pdfOutline(doc) {
            const rows = [];
            doc.getOutline().catch(() => null).then(items => {
                const walk = (l, d) => (l || []).forEach(it => { const r = { name: it.title || 'অধ্যায়', depth: d, dest: it.dest, go: () => { if (r.page) this.jumpToPage(r.page); } }; rows.push(r); if (d < 3) walk(it.items, d + 1); });
                walk(items, 0);
                return Promise.all(rows.map(r => Promise.resolve(typeof r.dest === 'string' ? doc.getDestination(r.dest) : r.dest).then(x => x && x[0] ? doc.getPageIndex(x[0]) : -1).then(i => { r.page = i + 1; }).catch(() => {})));
            }).then(() => { this.drawContents(rows); rows.forEach(r => { if (r.page) r.row.lastElementChild.textContent = bn(r.page); }); });
        },

        // ── search ──
        async performSearch() {
            const say = t => { this.dom.searchStatus.textContent = t; }, list = this.dom.searchResultsList, q = (this.dom.searchInput.value || '').trim();
            const turn = this._search = (this._search || 0) + 1;         // a newer search replaces this one
            if (!this.book) return;
            this.closeHits();
            list.textContent = '';
            if (q.length < 2) { say('অন্তত ২ অক্ষরের শব্দ লিখুন।'); return; }
            say('খোঁজা হচ্ছে…');
            try {
                const hits = [], items = this.book.spine.spineItems;
                for (const item of items) {
                    const shown = this.isShown(item.index);
                    await item.load(this.book.load.bind(this.book));
                    if (turn !== this._search) return;
                    (item.find(q) || []).forEach(h => hits.push({ cfi: h.cfi, text: String(h.excerpt || ''), index: item.index }));
                    if (!shown) item.unload();
                }
                this._hits = hits; this._hit = -1;
                if (!hits.length) { say('“' + q + '” বইয়ে পাওয়া যায়নি।'); return; }
                say(bn(hits.length) + ' জায়গায় পাওয়া গেছে।');
                const more = el('li', 'hit-more'), btn = el('button', 'reader-btn', 'আরও দেখান');
                btn.type = 'button'; more.append(btn);
                let shown = 0;
                const draw = () => {
                    hits.slice(shown, shown + 50).forEach((h, i) => list.insertBefore(this.hitRow(h, shown + i, q), more.parentNode ? more : null));
                    shown = Math.min(hits.length, shown + 50);
                    if (shown < hits.length) { list.append(more); btn.textContent = 'আরও দেখান (বাকি ' + bn(hits.length - shown) + 'টি)'; } else more.remove();
                };
                btn.addEventListener('click', draw);
                draw();
            } catch (e) { console.error('Search:', e); say('খোঁজা গেল না। আবার চেষ্টা করুন।'); }
        },
        hitRow(h, i, q) {
            const li = el('li', 'drawer-item'), b = el('button', 'reader-hit'), mark = el('mark');
            // the book's words are text, never markup
            const t = h.text.replace(/^[\s.…]+|[\s.…]+$/g, ''), at = t.toLowerCase().indexOf(q.toLowerCase());
            // a vowel sign belongs to the letter before it: never cut between them
            const end = at < 0 ? 0 : at + q.length + /^[\u0981-\u0983\u09bc\u09be-\u09cd\u09d7\u09e2\u09e3\u200c\u200d]*/.exec(t.slice(at + q.length))[0].length;
            mark.textContent = at < 0 ? '' : t.slice(at, end);
            const facts = [this.chapterOf(h.index), this._counted && 'পৃষ্ঠা ' + bn(this.pageOfCfi(h.cfi))].filter(Boolean).join(' · ');
            b.type = 'button';
            b.append('…' + (at < 0 ? t : t.slice(0, at)), mark, (at < 0 ? '' : t.slice(end)) + '…');
            if (facts) b.append(el('small', '', facts));
            b.addEventListener('click', () => this.openHit(i));
            li.append(b);
            return li;
        },
        openHit(i) {
            const n = (this._hits || []).length;
            if (!n) return;
            i = (i + n) % n;
            this.remember();
            this.unmarkHit();
            const h = this._hits[i];
            this._hit = i;
            if (window.innerWidth < 992) this.closeAllDrawers();
            this.rendition.display(h.cfi).then(() => {
                if (this._hits[this._hit] !== h) return;
                this.rendition.annotations.highlight(h.cfi, {}, () => {}, '', { fill: '#fb923c', 'fill-opacity': '0.5' });
                this._hitMark = h.cfi;
            }).catch(() => this.showDrmToast('জায়গাটি খোলা গেল না।'));
            $('hit-bar').hidden = false;
            $('hit-count').textContent = bn(i + 1) + ' / ' + bn(n);
        },
        unmarkHit() {
            if (!this._hitMark) return;
            this.rendition.annotations.remove(this._hitMark, 'highlight');
            const own = this.highlights.find(h => h.cfi === this._hitMark);
            if (own) this.paint(own);
            this._hitMark = null;
        },
        closeHits() { this.unmarkHit(); const b = $('hit-bar'); if (b) b.hidden = true; },

        zenWords() { return touch() ? 'বার লুকানো হলো। ফেরাতে উপরের কোণের বোতাম চাপুন।' : 'বার লুকানো হলো। ফেরাতে Esc বা উপরের কোণের বোতাম চাপুন।'; }
    });
})();

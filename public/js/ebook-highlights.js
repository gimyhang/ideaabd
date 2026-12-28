/*
 * Marked text and notes of the e-book reader (methods of IdeaEpubReader). Signed-in readers: kept on the site;
 * guests: in this browser. One passage has one mark: marking it again changes its colour.
 */
(function () {
    'use strict';
    const P = IdeaEpubReader.prototype, bn = IdeaEpubReader.bn, $ = id => document.getElementById(id), MAX = 500;
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; };
    const hex = c => /^#[0-9a-f]{3,8}$/i.test(c || '') ? c : '#fef08a';
    const shape = h => ({ cfi: h.cfi, text: String(h.text || '').slice(0, 2000), note: String(h.note || '').slice(0, 2000), color: hex(h.color), page: +h.page || null, at: +h.at || 0 });

    Object.assign(P, {
        initHighlights() {
            const on = (id, ev, fn) => { const n = $(id); if (n) n.addEventListener(ev, fn); };
            this.highlights = this.highlights.filter(h => h && h.cfi).map(shape);
            on('hl-find', 'input', () => this.renderHighlightsList());
            on('hl-sort', 'change', () => this.renderHighlightsList());
            // the page is left while the site is still answering: send the newest list once more, on its own
            window.addEventListener('pagehide', () => { if (this._hlOpen > 0) this.postAction(this.hlPayload(), true); });
            on('noteForm', 'submit', e => { e.preventDefault(); this.saveNote(); });
        },

        paint(h) {
            if (!this.rendition || !h.cfi) return;
            try { this.rendition.annotations.remove(h.cfi, 'highlight'); } catch (e) {}
            // a click on the mark opens its note; a finger sliding over it turns the page as usual
            this.rendition.annotations.highlight(h.cfi, {}, e => { if (e && e.type === 'click') this.openNote(h.cfi); }, '', { fill: h.color, 'fill-opacity': '0.45' });
        },
        unpaint(h) { try { this.rendition.annotations.remove(h.cfi, 'highlight'); } catch (e) {} },
        hideTools() { if (this.dom.highlightToolbar) this.dom.highlightToolbar.style.display = 'none'; },

        /** Add a mark, or change the one that is there. */
        createHighlight(color, note, about) {
            const text = about ? about.text : this.activeSelection;
            const cfi = about ? about.cfi : this.activeSelectionCfi;
            if (!cfi || !this.rendition) return;
            const was = this.highlights.find(h => h.cfi === cfi) || (about ? null : this.sameWords(text)), old = was ? was.cfi : cfi;
            if (!was && this.highlights.length >= MAX) { this.showDrmToast('একটি বইয়ে ' + bn(MAX) + 'টির বেশি দাগ রাখা যায় না। পুরোনো কিছু মুছে আবার দিন।'); return; }
            const h = shape(was ? Object.assign({}, was, { cfi: cfi, color: color, note: note === undefined ? was.note : note })
                : { cfi: cfi, text: text, note: note || '', color: color, page: this._counted ? this.pageOfCfi(cfi) : null, at: Date.now() });
            this.highlights = this.highlights.filter(x => x.cfi !== cfi && x.cfi !== old).concat(h);
            this._removed = (this._removed || []).filter(c => c !== cfi).concat(old !== cfi ? [old] : []);
            if (old !== cfi) this.unpaint(was);
            this.paint(h); this.renderHighlightsList(); this.hideTools();
            this.saveHighlights().then(r => {
                if (!r.ok) {
                    this.highlights = this.highlights.filter(x => x.cfi !== cfi).concat(was ? [was] : []);
                    this.unpaint(h); if (was) this.paint(was);
                    this.renderHighlightsList(); this.showDrmToast(r.words); return;
                }
                if (was || h.note) this.showDrmToast(r.words || 'রাখা হলো।'); else this.bar(r.words || 'দাগ রাখা হলো।', 'নোট দিন', () => this.openNote(cfi));
            });
        },

        /** The same choice, from its first letter to its last. A whole paragraph is chosen by its box, and epub.js reads that as one letter. */
        onLetters(range) {
            const top = range.commonAncestorContainer, out = range.cloneRange();
            if (top.nodeType === 3) return out;
            const walk = top.ownerDocument.createTreeWalker(top, NodeFilter.SHOW_TEXT), from = [range.startContainer, range.startOffset], to = [range.endContainer, range.endOffset];
            let n, first = null, last = null, a = 0, b = 0;
            while ((n = walk.nextNode())) {
                if (!range.intersectsNode(n)) continue;
                const s = n === from[0] ? from[1] : 0, e = n === to[0] ? to[1] : n.data.length;
                if (!n.data.slice(s, e).trim()) continue;
                if (!first) { first = n; a = s; }
                last = n; b = e;
            }
            if (first) { out.setStart(first, a); out.setEnd(last, b); }
            return out;
        },
        /** The mark that already lies on the chosen words: one place can have more than one address in the book. */
        sameWords(text) {
            const sel = this.activeSelectionRange, bare = t => String(t || '').replace(/\s+/g, ' ').trim();
            return this.highlights.find(h => {
                if (!sel || bare(h.text) !== bare(text)) return false;
                try {
                    const r = this.rendition.getRange(h.cfi);
                    return r && r.startContainer.ownerDocument === sel.startContainer.ownerDocument && r.comparePoint(sel.endContainer, sel.endOffset) >= 0 && r.comparePoint(sel.startContainer, sel.startOffset) <= 0;
                } catch (e) { return false; }
            });
        },
        dropHighlights(gone) {
            if (!gone.length) return;
            const ids = gone.map(h => h.cfi);
            this.highlights = this.highlights.filter(h => !ids.includes(h.cfi));
            this._removed = (this._removed || []).concat(ids);
            gone.forEach(h => this.unpaint(h));
            const back = () => {
                this.highlights = this.highlights.filter(h => !ids.includes(h.cfi)).concat(gone);
                this._removed = this._removed.filter(c => !ids.includes(c));
                gone.forEach(h => this.paint(h)); this.renderHighlightsList();
            };
            this.renderHighlightsList();
            this.bar(gone.length > 1 ? bn(gone.length) + 'টি দাগ মুছে গেছে।' : 'দাগ মুছে গেছে।', 'ফিরিয়ে আনুন', () => { back(); this.saveHighlights().then(r => this.showDrmToast(r.ok ? 'ফিরিয়ে আনা হলো।' : r.words)); });
            this.saveHighlights().then(r => { if (!r.ok) { back(); this.bar(); this.showDrmToast('মোছা গেল না। ' + r.words); } });
        },
        /** The bin of the toolbar: whatever marks the chosen words touch. */
        removeHighlightAtSelection() {
            const sel = this.activeSelectionRange;
            const hit = this.highlights.filter(h => {
                if (h.cfi === this.activeSelectionCfi) return true;
                try {
                    const r = this.rendition.getRange(h.cfi);
                    return r && sel && r.startContainer.ownerDocument === sel.startContainer.ownerDocument && r.comparePoint(sel.endContainer, sel.endOffset) >= 0 && r.comparePoint(sel.startContainer, sel.startOffset) <= 0;
                } catch (e) { return false; }
            });
            this.hideTools();
            if (hit.length) this.dropHighlights(hit); else this.showDrmToast('এই লেখায় কোনো দাগ নেই।');
        },

        // ── note and colour ──
        openNoteModalForSelection() { if (this.activeSelection) { this.hideTools(); this.openNote(this.activeSelectionCfi, this.activeSelection); } },
        openNote(cfi, text) {
            const h = this.highlights.find(x => x.cfi === cfi) || { cfi: cfi, text: text, note: '', color: '#fef08a' }, m = $('noteModal');
            this._note = { cfi: cfi, text: h.text };
            this.bar();
            $('note-selected-quote').textContent = h.text;
            $('note-text-input').value = h.note;
            m.querySelectorAll('[name="hlColor"]').forEach(r => { r.checked = r.value === h.color; });
            m.addEventListener('shown.bs.modal', () => $('note-text-input').focus(), { once: true });
            bootstrap.Modal.getOrCreateInstance(m).show();
        },
        saveNote() {
            const m = $('noteModal');
            bootstrap.Modal.getOrCreateInstance(m).hide();
            this.createHighlight((m.querySelector('[name="hlColor"]:checked') || {}).value || '#fef08a', $('note-text-input').value.trim(), this._note);
        },

        // ── keeping ──
        restoreHighlights() {
            // signed-in readers: the site's list (same on every device); guests: this browser's
            if (!this.syncOn || !this.highlights.length) {
                try {
                    const own = JSON.parse(localStorage.getItem('idea_ebook_highlights_' + this.config.ebookId) || 'null');
                    if (Array.isArray(own) && own.length) { this.highlights = own.filter(h => h && h.cfi).map(shape); if (this.syncOn) this.saveHighlights(); }
                } catch (e) {}
            }
            this.highlights.forEach(h => this.paint(h));
            this.renderHighlightsList();
        },
        hlPayload() { return { action: 'highlights', merge: !!this.config.offline, removed: this.config.offline ? (this._removed || []).slice(-500) : [], highlights: this.highlights.slice(0, MAX) }; },
        /** Resolves {ok, words}. One request at a time, so an older list never lands on a newer one. */
        saveHighlights() {
            let here = true;
            try { localStorage.setItem('idea_ebook_highlights_' + this.config.ebookId, JSON.stringify(this.highlights)); } catch (e) { here = false; }
            if (!this.syncOn) return Promise.resolve(here ? { ok: true } : { ok: false, words: 'এই ব্রাউজারে জমা রাখা বন্ধ, তাই রাখা গেল না।' });
            window.IdeaVault.note(this.config.ebookId, { highlights: this.highlights });
            this._hlOpen = (this._hlOpen || 0) + 1;
            return this._hlSend = (this._hlSend || Promise.resolve()).catch(() => {}).then(() => this.postAction(this.hlPayload())).then(r => {
                this._hlOpen--;
                if (r && r.queued !== undefined) return r.queued ? { ok: true, words: r.login ? 'এই ডিভাইসে রাখা হলো। আবার লগইন করলে অ্যাকাউন্টে যাবে।' : 'এই ডিভাইসে রাখা হলো। নেট এলে অ্যাকাউন্টে যাবে।' } : { ok: false, words: 'নেট নেই, তাই রাখা গেল না।' };
                return r && r.success === true ? { ok: true } : { ok: false, words: (r && r.message) || 'সাইট বদলটি নেয়নি। আবার চেষ্টা করুন।' };
            });
        },

        // ── the list ──
        renderHighlightsList() {
            const list = this.dom.highlightsList, total = this.highlights.length, page = h => h.page || (this._counted ? this.pageOfCfi(h.cfi) : null);
            document.querySelectorAll('[data-hl-count]').forEach(n => { n.textContent = bn(total); n.hidden = !total; });
            const tools = $('hl-tools');
            if (tools) tools.hidden = !total;
            if (!list) return;
            list.textContent = '';
            if (!total) { list.append(el('li', 'bm-none', 'এখনো কিছু দাগানো হয়নি। বইয়ের লেখা বেছে নিয়ে রং চাপুন।')); return; }
            const q = ($('hl-find').value || '').trim().toLowerCase(), byBook = $('hl-sort').value === 'book';
            const rows = this.highlights.filter(h => !q || (h.text + ' ' + h.note).toLowerCase().includes(q)).sort((a, b) => byBook ? this.cfiCompare(a.cfi, b.cfi) : b.at - a.at);
            if (!rows.length) { list.append(el('li', 'bm-none', 'এই কথায় কিছু মেলেনি।')); return; }
            rows.forEach(h => {
                const li = el('li', 'bm-item'), go = el('button', 'bm-go'), acts = el('div', 'bm-acts'), edit = el('button', 'reader-btn'), del = el('button', 'reader-btn'), short = h.text.slice(0, 40);
                li.style.setProperty('--bm', h.color);
                go.type = edit.type = del.type = 'button';
                const quote = el('span', 'hl-quote', h.text); quote.style.background = h.color;
                go.append(quote);
                if (h.note) go.append(el('span', 'bm-note', h.note));
                const facts = [page(h) && 'পৃষ্ঠা ' + bn(page(h)), h.at && new Date(h.at).toLocaleDateString('bn-BD', { day: 'numeric', month: 'long', year: 'numeric' })].filter(Boolean).join(' · ');
                if (facts) go.append(el('small', '', facts));
                go.addEventListener('click', () => { this.remember(); if (window.innerWidth < 992) this.closeAllDrawers(); this.rendition.display(h.cfi).catch(() => this.showDrmToast('লেখাটি বইয়ে পাওয়া গেল না।')); });
                [[edit, 'fa-pen', 'নোট ও রং'], [del, 'fa-trash-can', 'মুছুন']].forEach(([b, i, t]) => { const x = el('i', 'fa-solid ' + i); x.setAttribute('aria-hidden', 'true'); b.append(x, el('span', '', t)); b.setAttribute('aria-label', t + ': ' + short); });
                edit.addEventListener('click', () => this.openNote(h.cfi));
                del.addEventListener('click', () => this.askTwice(del, 'সত্যিই মুছবেন?', () => this.dropHighlights([h])));
                acts.append(edit, del); li.append(go, acts); list.append(li);
            });
        }
    });
})();

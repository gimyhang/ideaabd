/*
 * Listening to the open EPUB: starts at the page on the screen, colours the sentence being read, turns the page with
 * it and goes on into the next chapter. The voice itself: js/idea-audiobook-engine.js.
 */
(function () {
    'use strict';
    const BLOCKS = 'p, blockquote, li, h1, h2, h3, h4, h5, h6', letters = /[\u0980-\u09ffa-z0-9]/i;

    window.IdeaEbookListen = function (reader, button) {
        const A = window.IdeaAudiobook, say = t => reader.showDrmToast(t);
        if (!A || !button) return;
        window.showToast = say;                             // the voice's messages show in the reader's own place
        let painted = null, chapter = 0;

        const open = () => [].concat(reader.rendition ? reader.rendition.getContents() || [] : []).find(c => c.document && c.document.body);

        /** The sentences of a chapter, each knowing its paragraph. */
        function sentences(doc) {
            const out = [], add = (node, text) => A.splitIntoSmartSentences(text).forEach((s, i) => out.push({ text: s, block: node, first: i === 0 }));
            doc.body.querySelectorAll(BLOCKS).forEach(n => { if (!n.querySelector(BLOCKS)) { const t = A.speakableText(n); if (t) add(n, t); } });
            if (!out.length) { const t = A.speakableText(doc.body); if (t) add(doc.body, t); }
            return out;
        }

        /** Where each sentence of a paragraph stands in the page. The voice gets “ডক্টর” for “ড.”, so only letters are compared. */
        function place(list, block) {
            const doc = block.ownerDocument, walk = doc.createTreeWalker(block, NodeFilter.SHOW_TEXT), at = [];
            let node, all = '', from = 0;
            while ((node = walk.nextNode())) for (let i = 0; i < node.data.length; i++) if (letters.test(node.data[i])) { all += node.data[i]; at.push([node, i]); }
            list.filter(s => s.block === block).forEach(s => {
                const want = Array.from(s.text).filter(c => letters.test(c)).join(''), i = want ? all.indexOf(want, from) : -1, r = doc.createRange();
                if (i < 0) r.selectNodeContents(block);
                else { const a = at[i], b = at[i + want.length - 1]; r.setStart(a[0], a[1]); r.setEnd(b[0], b[1] + 1); from = i + want.length; }
                s.range = r;
            });
        }

        /** The first sentence that ends on the open page. */
        function startAt(list) {
            let page;
            try { page = reader.rendition.getRange(reader._at.start.cfi); } catch (e) { return 0; }
            if (!page) return 0;
            const after = r => { try { return page.comparePoint(r.endContainer, r.endOffset) > 0; } catch (e) { return false; } };
            for (let i = 0; i < list.length; i++) {
                if (!list[i].range) place(list, list[i].block);
                if (after(list[i].range)) return i;
            }
            return 0;
        }

        function clear() {
            if (!painted) return;
            try { if (painted.win) painted.win.CSS.highlights.delete('idea-listen'); else painted.el.classList.remove('idea-listen'); } catch (e) { /* the chapter is gone */ }
            painted = null;
        }
        function colour(s) {
            const win = s.block.ownerDocument.defaultView;
            clear();
            if (!win) return;
            if (win.CSS && win.CSS.highlights && win.Highlight) { win.CSS.highlights.set('idea-listen', new win.Highlight(s.range)); painted = { win: win }; }
            else { s.block.classList.add('idea-listen'); painted = { el: s.block }; }
        }
        function seen(s) {
            const win = s.block.ownerDocument.defaultView, rect = s.range.getClientRects()[0], box = reader.box();
            if (!win || !win.frameElement || !rect || !box) return false;
            const f = win.frameElement.getBoundingClientRect(), b = box.getBoundingClientRect(), x = f.left + rect.left, y = f.top + rect.top;
            return x >= b.left - 2 && x < b.right - 2 && y >= b.top - 2 && y + rect.height <= b.bottom + 2;
        }
        function reading(s) {
            if (!s) { clear(); return; }
            if (!s.range) place(A.speechChunks, s.block);
            colour(s);
            if (seen(s)) { reader._follow = true; return; }
            // the reader turned away: go on reading, but leave the page where the reader wants it
            const c = open();
            if (!reader._follow || !c || c.document !== s.block.ownerDocument) return;
            const r = s.range.cloneRange(); r.collapse(true);
            reader.rendition.display(c.cfiFromRange(r)).catch(() => {});
        }

        /** The chapter was laid out again (new size, letters, two pages): its page is a new document, find the sentences in it. */
        function rebind() {
            const c = open();
            if (!A.isSpeaking || !c || c.sectionIndex !== chapter) return;
            const now = A.speechChunks[A.currentChunkIndex], list = sentences(c.document);
            if (!now || !now.block || now.block.ownerDocument === c.document || list.length !== A.speechChunks.length) return;
            A.speechChunks.forEach((s, i) => { s.block = list[i].block; s.range = null; });
            place(A.speechChunks, now.block);
            colour(now);
            setTimeout(() => { if (A.isSpeaking && A.speechChunks[A.currentChunkIndex] === now) reading(now); }, 500);      // when the page has come to rest
        }
        let bound = false;
        const bind = () => { if (!bound && reader.rendition) { bound = true; reader.rendition.on('rendered', () => setTimeout(rebind, 50)); } };

        function begin(top) {
            const c = open(), list = c ? sentences(c.document) : [];
            if (c) chapter = c.sectionIndex;
            if (!list.length) { if (top) onward(); else say('এই পাতায় পড়ার মতো লেখা নেই। পরের পাতায় গিয়ে চেষ্টা করুন।'); return; }
            reader._follow = true;
            A.startText(list, null, onward, { start: top ? 0 : startAt(list), onChunk: reading });
        }
        /** Next chapter; ones without words (a cover, a picture) are passed by. */
        function onward() {
            const next = reader.book.spine.get(chapter + 1);
            if (!next) { say('বইয়ের শেষ পর্যন্ত পড়া হয়েছে।'); return; }
            reader.rendition.display(next.href).then(() => setTimeout(() => begin(true), 400)).catch(() => {});
        }

        button.addEventListener('click', () => {
            if (A.isSpeaking) { A.stop(true); return; }
            if (!reader._at) { say('বইটি এখনো খুলছে, একটু পরে চেষ্টা করুন।'); return; }
            if (reader.activeSelection) { reader.hideTools(); A.startText(reader.activeSelection); return; }
            bind();
            begin(false);
        });
    };
})();

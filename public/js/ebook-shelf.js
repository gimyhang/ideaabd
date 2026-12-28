/* "Keep offline" buttons (dashboard, book page, reader) and the offline shelf page /my-ebooks. Storage: js/ebook-vault.js. */
(function () {
    'use strict';
    var V = window.IdeaVault, $ = function (id) { return document.getElementById(id); };
    if (!V) return;
    var bn = function (n) { return String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
    var MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    var day = function (s) { var d = new Date(s * 1000); return bn(d.getDate()) + ' ' + MONTHS[d.getMonth()]; };
    var each = function (sel, fn) { Array.prototype.forEach.call(document.querySelectorAll(sel), fn); };

    function say(text, bad) {
        var box = $('shelfMsg') || $('readerNote');
        if (!box) return;
        box.textContent = text; box.hidden = !text; box.classList.toggle('is-bad', !!bad);
        clearTimeout(box._t); if (text && !bad) box._t = setTimeout(function () { box.hidden = true; }, 7000);
    }

    // ── buttons ──
    var kept = {}, busy = {}, old = {};
    function face(id) {
        each('[data-vault="' + id + '"]', function (b) {
            var t = b.querySelector('[data-vault-text]') || b, i = b.querySelector('i');
            b.disabled = busy[id] !== undefined;
            b.classList.toggle('is-kept', !!kept[id]);
            t.textContent = busy[id] !== undefined ? (busy[id] ? bn(busy[id]) + '%' : 'রাখা হচ্ছে…') : old[id] ? 'নতুন সংস্করণ আনুন' : kept[id] ? 'অফলাইনে আছে' : 'অফলাইনে রাখুন';
            b.title = kept[id] && !old[id] ? 'এই ডিভাইস থেকে সরাতে চাপুন' : '';
            if (i) i.className = 'fa-solid ' + (kept[id] && !old[id] ? 'fa-circle-check' : 'fa-cloud-arrow-down');
        });
        each('[data-vault-kept="' + id + '"]', function (n) {
            n.hidden = !kept[id];
            if (kept[id]) n.textContent = 'এই ডিভাইসে আছে, ' + day(kept[id].until) + ' পর্যন্ত নেট ছাড়া চলবে';
        });
    }
    function look() {
        return V.list().then(function (rows) {
            kept = {}; rows.forEach(function (b) { kept[b.id] = b; });
            each('[data-vault]', function (b) { face(+b.dataset.vault); });
            return rows;
        });
    }
    function keep(id) {
        busy[id] = 0; face(id); say('');
        return V.save(id, function (p) { busy[id] = p; face(id); }).then(function () {
            delete busy[id]; delete old[id];
            say('বইটি এই ডিভাইসে রাখা হয়েছে। নেট ছাড়া পড়তে “অফলাইন তাক” খুলুন।');
        }).catch(function (e) { delete busy[id]; say(e.message || 'রাখা গেল না। আবার চেষ্টা করুন।', true); }).then(look);
    }
    /** Two presses to remove, no pop-up. */
    function sure(b, text, then) {
        if (b._sure) { clearTimeout(b._sure); b._sure = null; then(); return; }
        var t = b.querySelector('[data-vault-text]') || b, was = t.textContent;
        t.textContent = text; b.classList.add('is-asking');
        b._sure = setTimeout(function () { b._sure = null; t.textContent = was; b.classList.remove('is-asking'); }, 4000);
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-vault]'), a = e.target.closest('[data-vault-all]');
        if (b) {
            var id = +b.dataset.vault;
            if (!kept[id] || old[id]) keep(id);
            else sure(b, 'সরাবেন? আবার চাপুন', function () { b.classList.remove('is-asking'); V.remove(id).then(look).then(function () { say('এই ডিভাইস থেকে সরানো হয়েছে।'); }); });
        }
        if (a) sure(a, 'সব জায়গা থেকে সরাবেন? আবার চাপুন', function () {
            var m = document.querySelector('meta[name="csrf-token"]');
            fetch('/my-ebooks/' + a.dataset.vaultAll + '/drop', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': m ? m.content : '' }, body: JSON.stringify({ device: V.device(), all: true }) })
                .then(function (r) { if (!r.ok) throw 0; return V.remove(+a.dataset.vaultAll, false); }).then(function () { a.closest('details').remove(); look(); say('সরানো হয়েছে। অন্য ডিভাইসগুলো পরের বার নেটে যুক্ত হলে বইটি মুছে ফেলবে।'); })
                .catch(function () { say('সরানো গেল না। আবার চেষ্টা করুন।', true); });
        });
    });

    var page = $('shelfView');
    if (!page) {
        each('[data-vault]', function (b) { if (!V.supported) b.hidden = true; });
        look().then(function (rows) {
            if (rows.length) V.worker().catch(function () {});          // keep the offline page current
            return V.sync();
        }).then(function (r) { (r.outdated || []).forEach(function (id) { old[id] = true; }); return look(); });
        if (/[?&]print=1/.test(location.search) && document.querySelector('[data-rd-print]')) {
            // opened with "print": ask as soon as the book is there
            var tries = 0, wait = setInterval(function () {
                var r = window.ideaReader;
                if (r && (r.pdfDoc || (r.book && r.book.spine && r.book.spine.length && r._at))) { clearInterval(wait); r.openPrint(); } else if (++tries > 120) clearInterval(wait);
            }, 500);
        }
        return;
    }

    // ── the offline shelf ──
    var open = (location.hash.match(/^#\/(\d+)$/) || [])[1];
    window.addEventListener('hashchange', function () { location.reload(); });
    function net(seen) {
        var on = navigator.onLine !== false && seen !== false;     // the browser says "online" on any network, so the site has the last word
        $('shelfNet').textContent = on ? 'অনলাইন' : 'অফলাইন';
        $('shelfNet').classList.toggle('is-off', !on);
        each('[data-online-only]', function (n) { n.hidden = !on; });
    }
    window.addEventListener('online', function () { net(); }); window.addEventListener('offline', function () { net(); }); net();

    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }
    function draw(rows) {
        var grid = $('shelfGrid'), now = Date.now() / 1000;
        grid.innerHTML = '';
        $('shelfEmpty').hidden = rows.length > 0; $('shelfTips').hidden = !rows.length;
        rows.forEach(function (b) {
            var c = el('article', 'shelf-card'), cover = el('div', 'shelf-cover'), info = el('div', 'shelf-info'), acts = el('div', 'shelf-acts'), pct = (b.place || {}).percent || 0;
            if (/^data:image\//.test(b.cover)) { var img = el('img'); img.src = b.cover; img.alt = ''; cover.appendChild(img); }
            cover.appendChild(el('span', '', b.title));
            info.append(el('h3', '', b.title), el('p', '', b.author + ' · ' + String(b.kind).toUpperCase()));
            if (pct > 0) { var bar = el('div', 'shelf-bar'), i = el('i'); i.style.width = Math.min(100, pct) + '%'; bar.appendChild(i); info.append(bar, el('small', '', pct >= 100 ? 'পড়া শেষ' : bn(pct) + '% পড়া হয়েছে')); }
            var over = now > b.until;
            info.append(el('small', 'shelf-kept' + (over ? ' is-bad' : ''), over ? 'মেয়াদ শেষ। নেটে যুক্ত হয়ে পাতাটি আবার খুলুন।' : day(b.until) + ' পর্যন্ত নেট ছাড়া চলবে'));
            var read = el(over ? 'span' : 'a', 'rk-btn rk-btn--pri' + (over ? ' is-off' : ''), pct > 0 && pct < 100 ? 'চালিয়ে যান' : 'পড়ুন');
            if (!over) read.href = '#/' + b.id;
            var out = el('button', 'rk-btn', 'সরান'); out.type = 'button';
            out.addEventListener('click', function () { sure(out, 'আবার চাপুন', function () { V.remove(b.id).then(V.list).then(draw); }); });
            acts.append(read, out); c.append(cover, info, acts); grid.appendChild(c);
        });
    }

    if (open) {
        page.hidden = true; $('readerView').hidden = false; document.body.className = 'reader-active';
        document.querySelector('[data-rd-back]').addEventListener('click', function (e) { e.preventDefault(); location.hash = ''; });
        document.querySelector('[data-rd-shelf]').addEventListener('click', function (e) { e.preventDefault(); location.hash = ''; });
        V.sync().then(function (r) { if (r.removed && r.removed.length) say('এই বইটি আপনার লাইব্রেরিতে আর নেই।', true); return V.read(open); }).then(function (r) {
            var b = r.book, l = r.licence;
            document.title = b.title + ' | অফলাইন';
            document.querySelector('[data-rd-title]').textContent = b.title;
            document.querySelector('[data-rd-author]').textContent = b.author;
            each('[data-rd-mark]', function (n) { n.textContent = l.watermark; });
            window.ideaReader = new IdeaEpubReader({
                source: r.data, offline: true, version: b.version, userId: b.user, ebookId: b.id, ebookTitle: b.title, authorName: b.author,
                progressEndpoint: '/ebooks/' + b.id + '/progress',
                initialCfi: (b.place || {}).cfi, initialPage: (b.place || {}).page || 1, initialAt: (b.place || {}).at || 0,
                initialBookmarks: b.bookmarks, initialHighlights: b.highlights, canPrint: !!l.print, printPages: l.printPages, watermarkText: l.watermark
            });
            window.ideaReader.start();
        }).catch(function (e) {
            var box = $('reader-loader');
            box.innerHTML = '<h2 class="h5 fw-bold">বইটি খোলা যায়নি</h2><p></p><a class="reader-btn reader-btn-primary" href="#">তাকে ফিরুন</a>';
            box.querySelector('p').textContent = e.message || 'আবার চেষ্টা করুন।';
        });
        return;
    }

    if (!V.supported) { say('এই ব্রাউজারে অফলাইনে রাখা যায় না। Chrome, Edge, Firefox বা Safari-র সাধারণ উইন্ডোতে খুলুন।', true); }
    V.list().then(function (rows) {
        draw(rows);
        if (rows.length && navigator.onLine !== false) V.worker().catch(function () {});
        return V.sync();
    }).then(function (r) {
        net(!!r.online);
        if (r.login && $('shelfGrid').children.length) {
            say('মেয়াদ বাড়াতে ও পড়ার জায়গা মেলাতে ', false);
            var a = el('a', '', 'লগইন করুন'); a.href = r.login; clearTimeout($('shelfMsg')._t); $('shelfMsg').appendChild(a);
        } else if (r.other) say('অন্য অ্যাকাউন্টে লগইন করা, তাই আগের বইগুলো এই ডিভাইস থেকে সরানো হয়েছে।');
        else if (r.removed && r.removed.length) say(r.removed.join(', ') + ': লাইব্রেরিতে আর নেই, তাই সরানো হয়েছে।');
        else if (r.refused && r.refused.length) say(r.refused[0], true);
        else if (r.outdated && r.outdated.length) say('কিছু বইয়ের নতুন সংস্করণ এসেছে। “আমার সব ই-বুক” থেকে নতুনটি আনুন।');
        return V.list();
    }).then(draw);
})();

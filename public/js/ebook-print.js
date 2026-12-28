/*
 * Printing from the e-book reader: a PDF by pages, an EPUB by chapter. The buyer's name is on every sheet.
 * Pages go to a hidden frame made only for the print, so the reader page itself stays unprintable.
 */
(function () {
    'use strict';
    var BN = function (n) { return String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
    var LEAF = 'p,h1,h2,h3,h4,h5,h6,li,blockquote,pre,table,img,svg,hr';

    /** Text from an uploaded book: no scripts, handlers or outside addresses. */
    function clean(root) {
        root.querySelectorAll('script,iframe,object,embed,link[rel~="import"],base,form,meta[http-equiv]').forEach(function (n) { n.remove(); });
        root.querySelectorAll('*').forEach(function (n) {
            Array.prototype.slice.call(n.attributes).forEach(function (a) {
                if (/^on/i.test(a.name) || (/^(xlink:)?href$|^src$/i.test(a.name) && !/^(blob:|data:image\/)/i.test(a.value.trim()))) n.removeAttribute(a.name);
            });
        });
        return root;
    }

    function sheet(reader, inner, css) {
        var old = document.getElementById('ideaPrintFrame'); if (old) old.remove();
        var f = document.createElement('iframe');
        f.id = 'ideaPrintFrame'; f.setAttribute('aria-hidden', 'true');
        f.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0;pointer-events:none';
        document.body.appendChild(f);
        var d = f.contentDocument, esc = window.IdeaEpubReader.esc;
        d.open();
        d.write('<!DOCTYPE html><html lang="bn"><head><meta charset="utf-8"><title>' + esc(reader.config.ebookTitle) + '</title><style>'
            + '@font-face{font-family:Kalpurush;src:url("' + location.origin + '/fonts/kalpurush/kalpurush.woff2") format("woff2")}'
            + '@page{margin:14mm 12mm}*{box-sizing:border-box}body{margin:0;color:#000;background:#fff;font-family:Kalpurush,"Noto Sans Bengali",sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            + css + '</style></head><body>' + inner + '</body></html>');
        d.close();
        var imgs = Array.prototype.slice.call(d.images).map(function (i) { return i.complete ? 1 : new Promise(function (ok) { i.onload = i.onerror = ok; }); });
        return Promise.all(imgs.concat(d.fonts ? [d.fonts.load('16px Kalpurush', 'ক').catch(function () {})] : [])).then(function () {
            f.contentWindow.focus(); f.contentWindow.print();
        });
    }

    function pdf(reader, from, to, step) {
        var doc = reader.pdfDoc, out = [], mark = reader.config.watermarkText;
        var next = function (n) {
            if (n > to) return Promise.resolve();
            step('পৃষ্ঠা ' + BN(n) + ' তৈরি হচ্ছে…');
            return doc.getPage(n).then(function (page) {
                var base = page.getViewport({ scale: 1 }), vp = page.getViewport({ scale: Math.min(2.4, 1500 / base.width) });
                var c = document.createElement('canvas'); c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
                var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
                return page.render({ canvasContext: x, viewport: vp, intent: 'print' }).promise.then(function () {
                    reader.stamp(x, c.width, c.height, mark, .13);
                    out.push('<div class="pg"><img alt="" src="' + c.toDataURL('image/jpeg', .85) + '"></div>');
                    c.width = c.height = 0;
                    return next(n + 1);
                });
            });
        };
        return next(from).then(function () { return sheet(reader, out.join(''), '@page{margin:0}.pg{height:100vh;display:flex;align-items:center;justify-content:center;break-after:page;overflow:hidden}.pg:last-child{break-after:auto}.pg img{max-width:100%;max-height:100%}'); });
    }

    /** One chapter, whole or (when long) the chosen part of it. */
    function chapter(reader, index) {
        var item = reader.book.spine.get(index);
        return item.render(reader.book.load.bind(reader.book)).then(function (html) {
            var d = clean(new DOMParser().parseFromString(html, 'text/html'));
            item.unload && !reader.isShown(index) && item.unload();
            return d;
        });
    }
    function parts(d, cap) {
        if (!(cap > 0)) return [d.body.innerHTML];
        var size = cap * 30, out = [''], n = 0;          // about 30 lines to a printed page, 72 letters to a line
        Array.prototype.forEach.call(d.body.querySelectorAll(LEAF), function (el) {
            if (el.parentElement.closest(LEAF)) return;
            var tall = (/^(img|svg)$/i.test(el.tagName) ? 1 : el.querySelectorAll('img,svg').length) * 8;
            var lines = tall + Math.max(1, Math.ceil(el.textContent.length / 72)) * (/^h/i.test(el.tagName) ? 1.8 : 1) + .4 + el.querySelectorAll('br,tr,li').length;
            if (n && n + lines > size) { out.push(''); n = 0; }
            out[out.length - 1] += /^li$/i.test(el.tagName) ? '<p>• ' + el.innerHTML + '</p>' : el.outerHTML; n += lines;
        });
        return out.length > 1 ? out : [d.body.innerHTML];
    }

    window.IdeaEbookPrint = {
        chapter: chapter, parts: parts, pdf: pdf,
        epub: function (reader, html) {
            var m = window.IdeaEpubReader.esc(reader.config.watermarkText);
            return sheet(reader, '<div class="wm"><span>' + m + '</span><span>' + m + '</span><span>' + m + '</span></div><div class="ft">' + m + '</div><table class="pp"><tbody><tr><td><main>' + html + '</main></td></tr></tbody><tfoot><tr><td></td></tr></tfoot></table>',
                '.pp{width:100%;border-collapse:collapse;table-layout:fixed}.pp>tbody>tr>td{padding:0}.pp>tfoot td{height:8mm;padding:0}main{font-size:12.5pt;line-height:1.75}main *{font-family:inherit!important;max-width:100%!important}main p{margin:0 0 .6em}main h1,main h2,main h3{text-align:center;break-after:avoid;line-height:1.35}main img,main svg{height:auto;max-height:230mm;break-inside:avoid}'
                + '.wm{position:fixed;inset:0;display:flex;flex-direction:column;justify-content:space-around;align-items:center;pointer-events:none}.wm span{transform:rotate(-28deg);font-size:15pt;color:rgba(0,0,0,.09);white-space:nowrap}'
                + '.ft{position:fixed;left:0;right:0;bottom:0;text-align:center;font-size:8pt;color:#666}');
        }
    };
})();

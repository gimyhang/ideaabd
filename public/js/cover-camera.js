/*
 * Book-cover photo helper for the admin quick-add / quick-edit forms.
 *
 *  CoverCamera.bind(input)  – every photo put into this <input type="file"> (gallery or camera) goes through
 *                             the cover scanner, then is uploaded as an upright JPEG ≤1600 px.
 *  CoverCamera.take(input)  – "take photo": phones open their own camera app directly; computers open a live
 *                             webcam window. Falls back to the file picker.
 *
 * Cover scanner (no library), two steps like a document-scanner app:
 *  1. Crop – finds the cover's four corners (two detectors: colour against the background, and edges), fits a
 *     straight line to every side for exact corners; corners and whole sides can be dragged, with a magnifier.
 *  2. Colour & light – filters (Original / Auto / Magic colour / Bright / Grey) and sliders for brightness,
 *     contrast, colour, warmth and sharpness, with a live preview and hold-to-compare.
 * The straightened cover is then made at full size with the same settings.
 */
(function () {
    'use strict';
    var MAX_EDGE = 1600;      // uploaded cover, longest side
    var WORK_EDGE = 2000;     // working copy while scanning
    var DETECT_EDGE = 420;    // copy used to find the corners
    var PREVIEW_EDGE = 900;   // step-2 live preview
    var QUALITY = 0.9;

    function isTouch() {
        return (window.matchMedia && matchMedia('(pointer: coarse)').matches) || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
    }

    function toast(msg) {
        var box = document.getElementById('ccToast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'ccToast';
            box.setAttribute('role', 'status');
            box.style.cssText = 'position:fixed;left:50%;bottom:20px;transform:translateX(-50%);z-index:3000;max-width:min(420px,calc(100vw - 32px));background:#0f172a;color:#fff;padding:10px 16px;border-radius:12px;font-size:13px;line-height:1.5;box-shadow:0 12px 30px -10px rgba(0,0,0,.5);';
            document.body.appendChild(box);
        }
        box.textContent = msg;
        box.hidden = false;
        clearTimeout(box._t);
        box._t = setTimeout(function () { box.hidden = true; }, 6000);
    }

    // Small line icons (inline SVG, they take the button's colour)
    var ICON = {
        rotL: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        rotR: '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
        auto: '<path d="M12 3v3M12 18v3M3 12h3M18 12h3"/><rect x="7" y="7" width="10" height="10" rx="1.5"/>',
        full: '<path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/>',
        back: '<path d="m15 18-6-6 6-6"/>',
        next: '<path d="m9 18 6-6-6-6"/>',
        check: '<path d="M20 6 9 17l-5-5"/>',
        eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        reset: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        shot: '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
        flip: '<path d="M4 7h13l-3-3M20 17H7l3 3"/>',
        x: '<path d="M18 6 6 18M6 6l12 12"/>'
    };
    function icon(name) { return '<svg class="cs-i" viewBox="0 0 24 24" aria-hidden="true">' + ICON[name] + '</svg>'; }

    // ── Decode / encode ──────────────────────────────────────
    function decode(file) {
        if (window.createImageBitmap) {
            return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return createImageBitmap(file); }).catch(function () { return viaImg(file); });
        }
        return viaImg(file);
    }
    function viaImg(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () { resolve(img); };
            img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
            img.src = url;
        });
    }
    function ctx2d(c) { return c.getContext('2d', { willReadFrequently: true }); }
    function canvasOf(src, maxEdge) {
        var w = src.width || src.naturalWidth, h = src.height || src.naturalHeight;
        var s = Math.min(1, maxEdge / Math.max(w, h));
        var c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(w * s));
        c.height = Math.max(1, Math.round(h * s));
        var ctx = ctx2d(c);
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, c.width, c.height);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(src, 0, 0, c.width, c.height);
        return c;
    }
    function toJpeg(canvas, baseName) {
        return new Promise(function (res) {
            canvas.toBlob(function (b) {
                var name = (baseName || 'cover').replace(/\.[^.]+$/, '') + '.jpg';
                if (!b) return res(null);
                try { res(new File([b], name, { type: 'image/jpeg', lastModified: Date.now() })); } catch (e) { b.name = name; res(b); }
            }, 'image/jpeg', QUALITY);
        });
    }
    /** Plain shrink (used when the scanner is skipped). */
    function compress(file) {
        if (!file || !/^image\//.test(file.type || 'image/') || /svg|gif/.test(file.type || '')) return Promise.resolve(file);
        return decode(file).then(function (img) {
            var w = img.width || img.naturalWidth, h = img.height || img.naturalHeight;
            if (Math.max(w, h) <= MAX_EDGE && file.size < 900 * 1024 && /jpe?g|webp/.test(file.type)) return file;
            return toJpeg(canvasOf(img, MAX_EDGE), file.name).then(function (f) { return f || file; });
        }).catch(function () { return file; });
    }

    // ── Corner detection ─────────────────────────────────────
    function median(arr) { arr.sort(function (a, b) { return a - b; }); return arr[arr.length >> 1] || 0; }

    function otsu(hist, total) {
        var sum = 0, i;
        for (i = 0; i < 256; i++) sum += i * hist[i];
        var sumB = 0, wB = 0, best = 0, t = 0;
        for (i = 0; i < 256; i++) {
            wB += hist[i]; if (!wB) continue;
            var wF = total - wB; if (!wF) break;
            sumB += i * hist[i];
            var mB = sumB / wB, mF = (sum - sumB) / wF, between = wB * wF * (mB - mF) * (mB - mF);
            if (between > best) { best = between; t = i; }
        }
        return t;
    }

    function morph(mask, w, h, grow) {
        var out = new Uint8Array(w * h);
        for (var y = 0; y < h; y++) for (var x = 0; x < w; x++) {
            var hit = grow ? 0 : 1;
            for (var dy = -1; dy <= 1 && (grow ? !hit : hit); dy++) for (var dx = -1; dx <= 1; dx++) {
                var yy = y + dy, xx = x + dx;
                var v = (yy < 0 || xx < 0 || yy >= h || xx >= w) ? 0 : mask[yy * w + xx];
                if (grow && v) { hit = 1; break; }
                if (!grow && !v) { hit = 0; break; }
            }
            out[y * w + x] = hit;
        }
        return out;
    }

    function orderCorners(pts) {
        // TL = min(x+y), BR = max(x+y), TR = max(x−y), BL = min(x−y)
        var tl = pts[0], tr = pts[0], br = pts[0], bl = pts[0];
        pts.forEach(function (p) {
            if (p.x + p.y < tl.x + tl.y) tl = p;
            if (p.x + p.y > br.x + br.y) br = p;
            if (p.x - p.y > tr.x - tr.y) tr = p;
            if (p.x - p.y < bl.x - bl.y) bl = p;
        });
        return [tl, tr, br, bl].map(function (p) { return { x: p.x, y: p.y }; });
    }

    function polyArea(q) {
        var a = 0;
        for (var i = 0; i < q.length; i++) { var p = q[i], n = q[(i + 1) % q.length]; a += p.x * n.y - n.x * p.y; }
        return Math.abs(a) / 2;
    }

    function isConvex(q) {
        var sign = 0;
        for (var i = 0; i < 4; i++) {
            var a = q[i], b = q[(i + 1) % 4], c = q[(i + 2) % 4];
            var cr = (b.x - a.x) * (c.y - b.y) - (b.y - a.y) * (c.x - b.x);
            if (Math.abs(cr) < 1e-6) return false;
            var s = cr > 0 ? 1 : -1;
            if (!sign) sign = s; else if (s !== sign) return false;
        }
        return true;
    }

    /** Convex hull (monotone chain), counter-clockwise in screen terms. */
    function hull(pts) {
        pts = pts.slice().sort(function (a, b) { return a.x - b.x || a.y - b.y; });
        if (pts.length < 3) return pts;
        function cross(o, a, b) { return (a.x - o.x) * (b.y - o.y) - (a.y - o.y) * (b.x - o.x); }
        var lo = [], up = [], i;
        for (i = 0; i < pts.length; i++) { while (lo.length >= 2 && cross(lo[lo.length - 2], lo[lo.length - 1], pts[i]) <= 0) lo.pop(); lo.push(pts[i]); }
        for (i = pts.length - 1; i >= 0; i--) { while (up.length >= 2 && cross(up[up.length - 2], up[up.length - 1], pts[i]) <= 0) up.pop(); up.push(pts[i]); }
        lo.pop(); up.pop();
        return lo.concat(up);
    }

    /** Reduce a convex polygon to the 4-gon that keeps the most area (drop the cheapest vertex, repeat). */
    function toQuad(poly) {
        var p = poly.slice();
        while (p.length > 4) {
            var bestI = 0, bestLoss = Infinity;
            for (var i = 0; i < p.length; i++) {
                var a = p[(i - 1 + p.length) % p.length], b = p[i], c = p[(i + 1) % p.length];
                var loss = Math.abs((b.x - a.x) * (c.y - a.y) - (c.x - a.x) * (b.y - a.y)) / 2;
                if (loss < bestLoss) { bestLoss = loss; bestI = i; }
            }
            p.splice(bestI, 1);
        }
        return p.length === 4 ? p : null;
    }

    /** Fit a straight line to the outline points near each side, then intersect the lines: exact corners. */
    function refine(q, edge, diag) {
        var band = diag * 0.035, lines = [];
        for (var s = 0; s < 4; s++) {
            var a = q[s], b = q[(s + 1) % 4], dx = b.x - a.x, dy = b.y - a.y, len = Math.hypot(dx, dy) || 1;
            var nx = -dy / len, ny = dx / len, mx = 0, my = 0, n = 0, sel = [];
            for (var i = 0; i < edge.length; i++) {
                var p = edge[i], t = ((p.x - a.x) * dx + (p.y - a.y) * dy) / (len * len);
                if (t < 0.12 || t > 0.88) continue;                       // stay clear of the rounded corners
                if (Math.abs((p.x - a.x) * nx + (p.y - a.y) * ny) > band) continue;
                sel.push(p); mx += p.x; my += p.y; n++;
            }
            if (n < 12) return q;
            mx /= n; my /= n;
            var sxx = 0, syy = 0, sxy = 0;
            sel.forEach(function (p) { var ux = p.x - mx, uy = p.y - my; sxx += ux * ux; syy += uy * uy; sxy += ux * uy; });
            var ang = 0.5 * Math.atan2(2 * sxy, sxx - syy);               // direction of least-squares line
            lines.push({ x: mx, y: my, dx: Math.cos(ang), dy: Math.sin(ang) });
        }
        var out = [];
        for (var k = 0; k < 4; k++) {
            var L1 = lines[(k + 3) % 4], L2 = lines[k];                   // corner k sits between side k-1 and side k
            var den = L1.dx * L2.dy - L1.dy * L2.dx;
            if (Math.abs(den) < 1e-6) return q;
            var t1 = ((L2.x - L1.x) * L2.dy - (L2.y - L1.y) * L2.dx) / den;
            var c = { x: L1.x + t1 * L1.dx, y: L1.y + t1 * L1.dy };
            if (Math.hypot(c.x - q[k].x, c.y - q[k].y) > diag * 0.08) return q;   // the fit went astray: keep the hull corner
            out.push(c);
        }
        return isConvex(out) ? out : q;
    }

    /** Largest region of a mask → { quad, score } (quad in detect-canvas pixels). */
    function quadFromMask(mask, w, h) {
        var seen = new Uint8Array(w * h), stack = new Int32Array(w * h), best = null, bestN = 0, i;
        for (i = 0; i < w * h; i++) {
            if (!mask[i] || seen[i]) continue;
            var sp = 0, n = 0, list = [];
            stack[sp++] = i; seen[i] = 1;
            while (sp) {
                var k = stack[--sp], kx = k % w, ky = (k / w) | 0;
                n++; list.push(k);
                if (kx > 0 && mask[k - 1] && !seen[k - 1]) { seen[k - 1] = 1; stack[sp++] = k - 1; }
                if (kx < w - 1 && mask[k + 1] && !seen[k + 1]) { seen[k + 1] = 1; stack[sp++] = k + 1; }
                if (ky > 0 && mask[k - w] && !seen[k - w]) { seen[k - w] = 1; stack[sp++] = k - w; }
                if (ky < h - 1 && mask[k + w] && !seen[k + w]) { seen[k + w] = 1; stack[sp++] = k + w; }
            }
            if (n > bestN) { bestN = n; best = list; }
        }
        if (!best || bestN < w * h * 0.08 || bestN > w * h * 0.97) return null;

        var inRegion = new Uint8Array(w * h);
        best.forEach(function (k) { inRegion[k] = 1; });
        var edge = [];
        best.forEach(function (k) {
            var x = k % w, y = (k / w) | 0;
            if (x === 0 || y === 0 || x === w - 1 || y === h - 1 || !inRegion[k - 1] || !inRegion[k + 1] || !inRegion[k - w] || !inRegion[k + w]) edge.push({ x: x + 0.5, y: y + 0.5 });
        });
        var q = toQuad(hull(edge));
        if (!q) return null;
        q = orderCorners(q);
        if (!isConvex(q)) return null;
        q = refine(q, edge, Math.hypot(w, h));
        var area = polyArea(q);
        if (area < w * h * 0.08) return null;
        // A good cover fills its quad (rectangular), and the quad's sides are not too short
        var fill = Math.min(1, bestN / area);
        var minSide = Math.min.apply(null, [0, 1, 2, 3].map(function (s) { return Math.hypot(q[s].x - q[(s + 1) % 4].x, q[s].y - q[(s + 1) % 4].y); }));
        if (minSide < Math.min(w, h) * 0.15) return null;
        return { quad: q, score: fill * Math.sqrt(area / (w * h)) };
    }

    /** Detector A: pixels whose colour differs from the background (median of the photo's frame). */
    function maskByColour(px, w, h) {
        var band = Math.max(2, Math.round(Math.min(w, h) * 0.04)), rs = [], gs = [], bs = [];
        for (var y = 0; y < h; y++) for (var x = 0; x < w; x++) {
            if (x >= band && x < w - band && y >= band && y < h - band) continue;
            var o = (y * w + x) * 4; rs.push(px[o]); gs.push(px[o + 1]); bs.push(px[o + 2]);
        }
        var bg = [median(rs), median(gs), median(bs)];
        var dist = new Uint8Array(w * h), hist = new Array(256).fill(0), i;
        for (i = 0; i < w * h; i++) {
            var dr = px[i * 4] - bg[0], dg = px[i * 4 + 1] - bg[1], db = px[i * 4 + 2] - bg[2];
            var d = Math.min(255, Math.round(Math.sqrt(dr * dr + dg * dg + db * db) * 0.58));
            dist[i] = d; hist[d]++;
        }
        var t = Math.max(14, otsu(hist, w * h));
        var mask = new Uint8Array(w * h);
        for (i = 0; i < w * h; i++) mask[i] = dist[i] > t ? 1 : 0;
        mask = morph(morph(mask, w, h, true), w, h, true);   // close small gaps…
        return morph(morph(mask, w, h, false), w, h, false); // …and drop specks
    }

    /** Detector B: the cover's outline as edges; everything the background cannot reach is the cover. */
    function maskByEdges(px, w, h) {
        var g = new Float32Array(w * h), i, x, y;
        for (i = 0; i < w * h; i++) g[i] = 0.299 * px[i * 4] + 0.587 * px[i * 4 + 1] + 0.114 * px[i * 4 + 2];
        var bl = new Float32Array(w * h);                     // 3×3 blur: paper texture is not an edge
        for (y = 1; y < h - 1; y++) for (x = 1; x < w - 1; x++) {
            var s = 0;
            for (var dy = -1; dy <= 1; dy++) for (var dx = -1; dx <= 1; dx++) s += g[(y + dy) * w + x + dx];
            bl[y * w + x] = s / 9;
        }
        var mag = new Uint8Array(w * h), hist = new Array(256).fill(0);
        for (y = 1; y < h - 1; y++) for (x = 1; x < w - 1; x++) {
            var k = y * w + x;
            var gx = bl[k - w + 1] + 2 * bl[k + 1] + bl[k + w + 1] - bl[k - w - 1] - 2 * bl[k - 1] - bl[k + w - 1];
            var gy = bl[k + w - 1] + 2 * bl[k + w] + bl[k + w + 1] - bl[k - w - 1] - 2 * bl[k - w] - bl[k - w + 1];
            var m = Math.min(255, Math.round(Math.hypot(gx, gy) / 4));
            mag[k] = m; hist[m]++;
        }
        var t = Math.max(10, otsu(hist, w * h) * 0.8), wall = new Uint8Array(w * h);
        for (i = 0; i < w * h; i++) wall[i] = mag[i] > t ? 1 : 0;
        wall = morph(wall, w, h, true);                       // close gaps in the outline
        var outside = new Uint8Array(w * h), stack = new Int32Array(w * h), sp = 0;
        function seed(k) { if (!wall[k] && !outside[k]) { outside[k] = 1; stack[sp++] = k; } }
        for (x = 0; x < w; x++) { seed(x); seed((h - 1) * w + x); }
        for (y = 0; y < h; y++) { seed(y * w); seed(y * w + w - 1); }
        while (sp) {
            var c = stack[--sp], cx = c % w, cy = (c / w) | 0;
            if (cx > 0) seed(c - 1); if (cx < w - 1) seed(c + 1); if (cy > 0) seed(c - w); if (cy < h - 1) seed(c + w);
        }
        var mask = new Uint8Array(w * h);
        for (i = 0; i < w * h; i++) mask[i] = outside[i] ? 0 : 1;
        return morph(mask, w, h, false);
    }

    /** Four corners of the cover in canvas coordinates, or null when no clear cover is found. */
    function detect(canvas) {
        var small = canvasOf(canvas, DETECT_EDGE);
        var w = small.width, h = small.height;
        var px = ctx2d(small).getImageData(0, 0, w, h).data;
        var a = quadFromMask(maskByColour(px, w, h), w, h);
        var b = quadFromMask(maskByEdges(px, w, h), w, h);
        var best = (a && b) ? (b.score > a.score * 1.05 ? b : a) : (a || b);
        if (!best || best.score < 0.25) return null;
        var sx = canvas.width / w, sy = canvas.height / h;
        return best.quad.map(function (p) { return { x: Math.min(canvas.width, Math.max(0, p.x * sx)), y: Math.min(canvas.height, Math.max(0, p.y * sy)) }; });
    }

    function fullQuad(c) { return [{ x: 0, y: 0 }, { x: c.width, y: 0 }, { x: c.width, y: c.height }, { x: 0, y: c.height }]; }
    function insetQuad(c) {
        var ix = c.width * 0.06, iy = c.height * 0.06;
        return [{ x: ix, y: iy }, { x: c.width - ix, y: iy }, { x: c.width - ix, y: c.height - iy }, { x: ix, y: c.height - iy }];
    }

    // ── Straighten (perspective warp) ────────────────────────
    function solve(A, b) {
        var n = b.length, i, j, k;
        for (i = 0; i < n; i++) A[i] = A[i].concat([b[i]]);
        for (i = 0; i < n; i++) {
            var max = i;
            for (k = i + 1; k < n; k++) if (Math.abs(A[k][i]) > Math.abs(A[max][i])) max = k;
            var tmp = A[i]; A[i] = A[max]; A[max] = tmp;
            if (Math.abs(A[i][i]) < 1e-10) return null;
            for (k = i + 1; k < n; k++) {
                var f = A[k][i] / A[i][i];
                for (j = i; j <= n; j++) A[k][j] -= f * A[i][j];
            }
        }
        var x = new Array(n);
        for (i = n - 1; i >= 0; i--) {
            var s = A[i][n];
            for (j = i + 1; j < n; j++) s -= A[i][j] * x[j];
            x[i] = s / A[i][i];
        }
        return x;
    }
    /** Homography taking output-rectangle points (u,v) to source points (x,y). */
    function homography(dst, src) {
        var A = [], b = [];
        for (var i = 0; i < 4; i++) {
            var u = dst[i].x, v = dst[i].y, x = src[i].x, y = src[i].y;
            A.push([u, v, 1, 0, 0, 0, -u * x, -v * x]); b.push(x);
            A.push([0, 0, 0, u, v, 1, -u * y, -v * y]); b.push(y);
        }
        return solve(A, b);
    }
    function dist2(a, b) { return Math.hypot(a.x - b.x, a.y - b.y); }

    function warp(canvas, q, maxEdge) {
        maxEdge = maxEdge || MAX_EDGE;
        var W = Math.max(dist2(q[0], q[1]), dist2(q[3], q[2]));
        var H = Math.max(dist2(q[0], q[3]), dist2(q[1], q[2]));
        var s = Math.min(1, maxEdge / Math.max(W, H));
        // Shrinking a lot: shrink the source first so the result is smooth, not jagged
        var src = canvas, qq = q;
        if (s < 0.6) {
            var k = Math.min(1, (s * 1.5));
            src = canvasOf(canvas, Math.max(canvas.width, canvas.height) * k);
            var fx = src.width / canvas.width, fy = src.height / canvas.height;
            qq = q.map(function (p) { return { x: p.x * fx, y: p.y * fy }; });
        }
        W = Math.max(8, Math.round(W * s)); H = Math.max(8, Math.round(H * s));
        var hm = homography([{ x: 0, y: 0 }, { x: W, y: 0 }, { x: W, y: H }, { x: 0, y: H }], qq);
        var out = document.createElement('canvas');
        out.width = W; out.height = H;
        if (!hm) { out.getContext('2d').drawImage(canvas, 0, 0, W, H); return out; }

        var sw = src.width, sh = src.height;
        var sd = ctx2d(src).getImageData(0, 0, sw, sh).data;
        var octx = ctx2d(out);
        var img = octx.createImageData(W, H), d = img.data;
        for (var v = 0; v < H; v++) {
            for (var u = 0; u < W; u++) {
                var den = hm[6] * u + hm[7] * v + 1;
                var x = (hm[0] * u + hm[1] * v + hm[2]) / den, y = (hm[3] * u + hm[4] * v + hm[5]) / den;
                var x0 = Math.floor(x), y0 = Math.floor(y), fx2 = x - x0, fy2 = y - y0;
                if (x0 < 0) { x0 = 0; fx2 = 0; } if (y0 < 0) { y0 = 0; fy2 = 0; }
                if (x0 >= sw - 1) { x0 = sw - 2; fx2 = 1; } if (y0 >= sh - 1) { y0 = sh - 2; fy2 = 1; }
                var i00 = (y0 * sw + x0) * 4, i10 = i00 + 4, i01 = i00 + sw * 4, i11 = i01 + 4, o = (v * W + u) * 4;
                for (var c = 0; c < 3; c++) {
                    d[o + c] = (sd[i00 + c] * (1 - fx2) + sd[i10 + c] * fx2) * (1 - fy2) + (sd[i01 + c] * (1 - fx2) + sd[i11 + c] * fx2) * fy2;
                }
                d[o + 3] = 255;
            }
        }
        octx.putImageData(img, 0, 0);
        return out;
    }

    // ── Colour & light ───────────────────────────────────────
    // Settings: { auto: bool, brightness, contrast, saturation, warmth: −100…100, sharpness: 0…100 }
    var PRESETS = {
        original: { auto: false, brightness: 0, contrast: 0, saturation: 0, warmth: 0, sharpness: 0 },
        auto:     { auto: true,  brightness: 0, contrast: 8, saturation: 8, warmth: 0, sharpness: 25 },
        magic:    { auto: true,  brightness: 4, contrast: 22, saturation: 30, warmth: 0, sharpness: 40 },
        bright:   { auto: true,  brightness: 24, contrast: 6, saturation: 6, warmth: 0, sharpness: 25 },
        grey:     { auto: true,  brightness: 0, contrast: 14, saturation: -100, warmth: 0, sharpness: 30 }
    };

    /**
     * Auto: stretches light (same for all three colours, so a red or blue cover keeps its colour) and evens out
     * a yellow / blue light cast using the brightest near-white parts of the cover, gently (at most ±18%).
     */
    function analyse(d) {
        var hist = new Uint32Array(256), n = d.length / 4, i;
        for (i = 0; i < d.length; i += 4) hist[(0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]) | 0]++;
        var lo = 0, hi = 255, acc = 0;
        while (lo < 254 && (acc += hist[lo]) < n * 0.004) lo++;
        acc = 0;
        while (hi > lo + 1 && (acc += hist[hi]) < n * 0.004) hi--;
        if (hi - lo < 50) { lo = 0; hi = 255; }               // nearly flat picture: leave the levels alone
        // white balance from bright, colourless pixels
        var cut = 0; acc = 0;
        for (i = 255; i >= 0; i--) { acc += hist[i]; if (acc > n * 0.06) { cut = i; break; } }
        var sr = 0, sg = 0, sb = 0, m = 0;
        for (i = 0; i < d.length; i += 4) {
            var r = d[i], g = d[i + 1], b = d[i + 2], l = 0.299 * r + 0.587 * g + 0.114 * b;
            if (l < cut || l < 90) continue;
            var mx = Math.max(r, g, b), mn = Math.min(r, g, b);
            if (mx - mn > 40) continue;
            sr += r; sg += g; sb += b; m++;
        }
        var gain = [1, 1, 1];
        if (m > n * 0.01) {
            var avg = (sr + sg + sb) / (3 * m);
            gain = [avg / (sr / m), avg / (sg / m), avg / (sb / m)].map(function (k) { return Math.min(1.18, Math.max(0.85, k)); });
        }
        return { lo: lo, hi: hi, gain: gain };
    }

    function buildLuts(set, stats) {
        var luts = [new Uint8ClampedArray(256), new Uint8ClampedArray(256), new Uint8ClampedArray(256)];
        var gamma = Math.pow(2, -set.brightness / 70);                        // brightness: lifts mid-tones, keeps black & white
        var c = set.contrast * 1.28, cf = (259 * (c + 255)) / (255 * (259 - c)); // contrast around the middle grey
        var warmR = 1 + set.warmth / 500, warmB = 1 - set.warmth / 500;
        for (var ch = 0; ch < 3; ch++) {
            var gain = set.auto ? stats.gain[ch] : 1;
            var lo = set.auto ? stats.lo : 0, hi = set.auto ? stats.hi : 255;
            var warm = ch === 0 ? warmR : ch === 2 ? warmB : 1;
            for (var v = 0; v < 256; v++) {
                var x = Math.min(255, v * gain * warm);
                x = (x - lo) / (hi - lo);                                     // levels
                x = Math.min(1, Math.max(0, x));
                x = Math.pow(x, gamma);                                       // brightness
                x = (x * 255 - 128) * cf + 128;                               // contrast
                luts[ch][v] = x;
            }
        }
        return luts;
    }

    /** Applies the settings to a canvas in place. */
    function applyLook(canvas, set, stats) {
        var ctx = ctx2d(canvas), W = canvas.width, H = canvas.height;
        var img = ctx.getImageData(0, 0, W, H), d = img.data;
        stats = stats || analyse(d);
        var luts = buildLuts(set, stats), sat = 1 + set.saturation / 100, i;
        for (i = 0; i < d.length; i += 4) {
            var r = luts[0][d[i]], g = luts[1][d[i + 1]], b = luts[2][d[i + 2]];
            if (sat !== 1) {
                var l = 0.299 * r + 0.587 * g + 0.114 * b;
                r = l + (r - l) * sat; g = l + (g - l) * sat; b = l + (b - l) * sat;
            }
            d[i] = r; d[i + 1] = g; d[i + 2] = b;
        }
        if (set.sharpness > 0) sharpen(d, W, H, set.sharpness / 100 * 1.2);
        ctx.putImageData(img, 0, 0);
        return canvas;
    }

    /** Unsharp mask (3×3 blur), so the cover's lettering is crisp. */
    function sharpen(d, W, H, amount) {
        var src = new Uint8ClampedArray(d);
        for (var y = 1; y < H - 1; y++) {
            for (var x = 1; x < W - 1; x++) {
                var o = (y * W + x) * 4;
                for (var c = 0; c < 3; c++) {
                    var k = o + c, row = W * 4;
                    var blur = (src[k - row - 4] + src[k - row] + src[k - row + 4] + src[k - 4] + src[k] + src[k + 4] + src[k + row - 4] + src[k + row] + src[k + row + 4]) / 9;
                    d[k] = src[k] + (src[k] - blur) * amount;
                }
            }
        }
    }

    /** Kept for older callers: the "Auto" look. */
    function fixColours(canvas) { return applyLook(canvas, PRESETS.auto); }

    // ── Scanner window ───────────────────────────────────────
    var ui = null;
    var SLIDERS = [
        ['brightness', 'উজ্জ্বলতা', -100, 100],
        ['contrast', 'কনট্রাস্ট (হার্ডনেস)', -100, 100],
        ['saturation', 'রং', -100, 100],
        ['warmth', 'উষ্ণতা', -100, 100],
        ['sharpness', 'শার্পনেস', 0, 100]
    ];
    var FILTERS = [['original', 'আসল'], ['auto', 'অটো'], ['magic', 'ম্যাজিক কালার'], ['bright', 'উজ্জ্বল'], ['grey', 'গ্রে']];

    function buildScanner() {
        ui = document.createElement('div');
        ui.className = 'cs-overlay';
        ui.hidden = true;
        ui.setAttribute('role', 'dialog');
        ui.setAttribute('aria-modal', 'true');
        ui.setAttribute('aria-label', 'কভার স্ক্যান');
        ui.innerHTML =
            '<div class="cs-top">' +
                '<button type="button" class="cs-iconbtn" data-cs="close" aria-label="বন্ধ করুন">' + icon('x') + '</button>' +
                '<div class="cs-steps" aria-hidden="true"><span class="is-on">১ ক্রপ</span><i></i><span>২ রং ও আলো</span></div>' +
                '<button type="button" class="cs-link" data-cs="skip">স্ক্যান ছাড়া</button>' +
            '</div>' +
            '<div class="cs-hint" data-step="1">কোণ বা পাশের বিন্দু টেনে বইয়ের ধারে বসান</div>' +
            '<div class="cs-hint" data-step="2" hidden>একটি ফিল্টার বেছে নিন, দরকার হলে স্লাইডারে ঠিক করুন</div>' +
            '<div class="cs-stage">' +
                '<div class="cs-wrap" data-step="1"><svg preserveAspectRatio="none"><defs><mask id="csDim"><rect width="100%" height="100%" fill="#fff"/><polygon fill="#000"></polygon></mask></defs><rect class="cs-dim" width="100%" height="100%" mask="url(#csDim)"/><polygon class="cs-poly"></polygon></svg></div>' +
                '<div class="cs-prev" data-step="2" hidden><canvas></canvas></div>' +
                '<canvas class="cs-loupe" width="132" height="132" hidden></canvas>' +
                '<div class="cs-busy" hidden><span class="cs-spin"></span><span class="cs-busy-t">প্রস্তুত হচ্ছে…</span></div>' +
            '</div>' +
            '<div class="cs-panel" data-step="2" hidden>' +
                '<div class="cs-filters" role="radiogroup" aria-label="ফিল্টার">' +
                    FILTERS.map(function (f) { return '<button type="button" role="radio" class="cs-filter" data-filter="' + f[0] + '"><canvas width="64" height="84"></canvas><span>' + f[1] + '</span></button>'; }).join('') +
                '</div>' +
                '<div class="cs-sliders">' +
                    SLIDERS.map(function (s) { return '<label class="cs-slider"><span>' + s[1] + '<output data-out="' + s[0] + '">0</output></span><input type="range" min="' + s[2] + '" max="' + s[3] + '" step="1" value="0" data-adj="' + s[0] + '"></label>'; }).join('') +
                '</div>' +
            '</div>' +
            '<div class="cs-bar" data-step="1">' +
                '<button type="button" class="cs-tool" data-cs="rotL">' + icon('rotL') + '<span>বামে</span></button>' +
                '<button type="button" class="cs-tool" data-cs="rotR">' + icon('rotR') + '<span>ডানে</span></button>' +
                '<button type="button" class="cs-tool" data-cs="auto">' + icon('auto') + '<span>অটো ক্রপ</span></button>' +
                '<button type="button" class="cs-tool" data-cs="full">' + icon('full') + '<span>পুরো ছবি</span></button>' +
                '<button type="button" class="cs-main" data-cs="next"><span>পরের ধাপ</span>' + icon('next') + '</button>' +
            '</div>' +
            '<div class="cs-bar" data-step="2" hidden>' +
                '<button type="button" class="cs-tool" data-cs="back">' + icon('back') + '<span>ক্রপ</span></button>' +
                '<button type="button" class="cs-tool" data-cs="compare">' + icon('eye') + '<span>ধরে রাখলে আগের</span></button>' +
                '<button type="button" class="cs-tool" data-cs="reset">' + icon('reset') + '<span>রিসেট</span></button>' +
                '<button type="button" class="cs-main" data-cs="use">' + icon('check') + '<span>ব্যবহার করুন</span></button>' +
            '</div>';
        document.body.appendChild(ui);
        ui._wrap = ui.querySelector('.cs-wrap');
        ui._svg = ui._wrap.querySelector('svg');
        ui._poly = ui._wrap.querySelector('.cs-poly');
        ui._holePoly = ui._wrap.querySelector('mask polygon');
        ui._busy = ui.querySelector('.cs-busy');
        ui._loupe = ui.querySelector('.cs-loupe');
        ui._next = ui.querySelector('[data-cs="next"]');
        ui._prevCanvas = ui.querySelector('.cs-prev canvas');
        ui._step = 1;

        // 4 corners + 4 side handles (a side handle moves its whole side)
        ui._handles = [];
        for (var i = 0; i < 8; i++) ui._handles.push(makeHandle(i));

        ui.addEventListener('click', function (e) {
            var b = e.target.closest('[data-cs]');
            if (b) {
                var a = b.dataset.cs;
                if (a === 'rotL') rotate(-1);
                if (a === 'rotR') rotate(1);
                if (a === 'auto') { var dq = detect(ui._canvas); ui._quad = dq || insetQuad(ui._canvas); paint(); if (!dq) toast('কভারের কোণ নিজে থেকে পাওয়া যায়নি — কোণগুলো টেনে বসান।'); }
                if (a === 'full') { ui._quad = fullQuad(ui._canvas); paint(); }
                if (a === 'next') goStep2();
                if (a === 'back') setStep(1);
                if (a === 'reset') choose(ui._filter || 'auto');
                if (a === 'skip' || a === 'close') finish(false);
                if (a === 'use') finish(true);
                return;
            }
            var f = e.target.closest('[data-filter]');
            if (f) choose(f.dataset.filter);
        });
        ui.querySelectorAll('[data-adj]').forEach(function (r) {
            r.addEventListener('input', function () {
                ui._set[r.dataset.adj] = +r.value;
                ui.querySelector('[data-out="' + r.dataset.adj + '"]').textContent = r.value > 0 ? '+' + r.value : r.value;
                schedulePreview();
            });
            r.addEventListener('dblclick', function () { r.value = PRESETS[ui._filter || 'auto'][r.dataset.adj]; r.dispatchEvent(new Event('input')); });
        });
        var cmp = ui.querySelector('[data-cs="compare"]');
        function hold(on) { ui._comparing = on; cmp.classList.toggle('is-on', on); renderPreview(); }
        cmp.addEventListener('pointerdown', function (e) { e.preventDefault(); hold(true); });
        ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (ev) { cmp.addEventListener(ev, function () { if (ui._comparing) hold(false); }); });
        cmp.addEventListener('keydown', function (e) { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); if (!ui._comparing) hold(true); } });
        cmp.addEventListener('keyup', function () { if (ui._comparing) hold(false); });

        document.addEventListener('keydown', function (e) { if (!ui.hidden && e.key === 'Escape') finish(false); });
        window.addEventListener('resize', function () { if (ui.hidden) return; if (ui._step === 1) paint(); else fit(ui._prevCanvas); });
    }

    function makeHandle(i) {
        var corner = i < 4;
        var hd = document.createElement('div');
        hd.className = corner ? 'cs-handle' : 'cs-handle is-side';
        hd.setAttribute('role', 'slider');
        hd.setAttribute('aria-label', corner ? ['উপর-বাম', 'উপর-ডান', 'নিচ-ডান', 'নিচ-বাম'][i] + ' কোণ' : ['উপরের', 'ডানের', 'নিচের', 'বামের'][i - 4] + ' পাশ');
        hd.tabIndex = 0;
        ui._wrap.appendChild(hd);
        var last = null;
        function toCanvas(e) {
            var r = ui._canvas.getBoundingClientRect();
            return {
                x: Math.min(Math.max(e.clientX - r.left, 0), r.width) / r.width * ui._canvas.width,
                y: Math.min(Math.max(e.clientY - r.top, 0), r.height) / r.height * ui._canvas.height
            };
        }
        function move(p, dx, dy) {
            if (corner) { ui._quad[i] = p; return; }
            var a = i - 4, b = (a + 1) % 4, W = ui._canvas.width, H = ui._canvas.height;
            [a, b].forEach(function (k) { ui._quad[k] = { x: Math.min(W, Math.max(0, ui._quad[k].x + dx)), y: Math.min(H, Math.max(0, ui._quad[k].y + dy)) }; });
        }
        hd.addEventListener('pointerdown', function (e) {
            e.preventDefault();
            hd.setPointerCapture(e.pointerId);
            hd._drag = true; hd.classList.add('is-drag');
            last = toCanvas(e);
            loupe(corner ? ui._quad[i] : last);
        });
        hd.addEventListener('pointermove', function (e) {
            if (!hd._drag) return;
            var p = toCanvas(e);
            move(p, p.x - last.x, p.y - last.y);
            last = p;
            paint();
            loupe(corner ? ui._quad[i] : mid(i - 4));
        });
        function end() { hd._drag = false; hd.classList.remove('is-drag'); ui._loupe.hidden = true; }
        hd.addEventListener('pointerup', end);
        hd.addEventListener('pointercancel', end);
        hd.addEventListener('keydown', function (e) {
            var step = ui._canvas.width / (e.shiftKey ? 40 : 200);
            var mv = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
            if (!mv) return;
            e.preventDefault();
            if (corner) {
                var q = ui._quad[i];
                move({ x: Math.min(Math.max(q.x + mv[0], 0), ui._canvas.width), y: Math.min(Math.max(q.y + mv[1], 0), ui._canvas.height) });
            } else {
                move(null, mv[0], mv[1]);
            }
            paint();
        });
        return hd;
    }

    /** Size the shown picture to the space the stage really has (so it never runs under the controls). */
    function fit(canvas) {
        var st = ui.querySelector('.cs-stage');
        if (!canvas || !st || !canvas.width) return;
        var cs = getComputedStyle(st);
        var aw = st.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
        var ah = st.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
        var s = Math.max(0.05, Math.min(aw / canvas.width, ah / canvas.height, 2));
        canvas.style.width = Math.floor(canvas.width * s) + 'px';
        canvas.style.height = Math.floor(canvas.height * s) + 'px';
    }

    function mid(s) { var a = ui._quad[s], b = ui._quad[(s + 1) % 4]; return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }; }

    /** Magnifier: shows the photo under the finger, so a corner can be placed exactly. */
    function loupe(p) {
        var L = ui._loupe, c = ui._canvas, ctx = L.getContext('2d');
        var shown = c.getBoundingClientRect(), zoom = 3, scale = c.width / shown.width;
        var srcSize = L.width / zoom * scale;
        L.hidden = false;
        ctx.fillStyle = '#0b1220';
        ctx.fillRect(0, 0, L.width, L.height);
        ctx.imageSmoothingEnabled = true;
        ctx.drawImage(c, p.x - srcSize / 2, p.y - srcSize / 2, srcSize, srcSize, 0, 0, L.width, L.height);
        ctx.strokeStyle = '#38bdf8'; ctx.lineWidth = 1.5;
        ctx.beginPath(); ctx.moveTo(L.width / 2, L.height / 2 - 14); ctx.lineTo(L.width / 2, L.height / 2 + 14);
        ctx.moveTo(L.width / 2 - 14, L.height / 2); ctx.lineTo(L.width / 2 + 14, L.height / 2); ctx.stroke();
        // keep it away from the finger: opposite top corner
        L.classList.toggle('is-right', p.x < c.width / 2);
    }

    function paint() {
        var c = ui._canvas, q = ui._quad;
        fit(c);
        var pts = q.map(function (p) { return p.x + ',' + p.y; }).join(' ');
        ui._svg.setAttribute('viewBox', '0 0 ' + c.width + ' ' + c.height);
        ui._poly.setAttribute('points', pts);
        ui._holePoly.setAttribute('points', pts);
        var ok = isConvex(q) && polyArea(q) > c.width * c.height * 0.02;
        ui._poly.classList.toggle('is-bad', !ok);
        ui._next.disabled = !ok;
        ui._next.title = ok ? '' : 'চার কোণ ঠিকভাবে বসান: রেখাগুলো একটি আরেকটিকে কাটছে';
        ui._handles.forEach(function (hd, i) {
            var p = i < 4 ? q[i] : mid(i - 4);
            hd.style.left = (p.x / c.width * 100) + '%';
            hd.style.top = (p.y / c.height * 100) + '%';
            if (i >= 4) {
                var a = q[i - 4], b = q[(i - 3) % 4];
                hd.style.transform = 'rotate(' + Math.atan2(b.y - a.y, b.x - a.x) + 'rad)';
            }
        });
    }

    function rotate(dir) {
        var c = ui._canvas, r = document.createElement('canvas');
        r.width = c.height; r.height = c.width;
        var ctx = ctx2d(r);
        if (dir > 0) { ctx.translate(r.width, 0); ctx.rotate(Math.PI / 2); }
        else { ctx.translate(0, r.height); ctx.rotate(-Math.PI / 2); }
        ctx.drawImage(c, 0, 0);
        var q = orderCorners(ui._quad.map(function (p) { return dir > 0 ? { x: c.height - p.y, y: p.x } : { x: p.y, y: c.width - p.x }; }));
        ui._wrap.replaceChild(r, c);
        ui._canvas = r;
        ui._quad = q;
        paint();
    }

    function setStep(n) {
        ui._step = n;
        ui.querySelectorAll('[data-step]').forEach(function (el) { el.hidden = +el.dataset.step !== n; });
        var s = ui.querySelectorAll('.cs-steps span');
        s[0].classList.toggle('is-on', n === 1);
        s[1].classList.toggle('is-on', n === 2);
        if (n === 1) paint();
    }

    function busy(on, text) {
        ui._busy.hidden = !on;
        ui.querySelector('.cs-busy-t').textContent = text || 'প্রস্তুত হচ্ছে…';
    }

    function goStep2() {
        if (ui._next.disabled) return;
        busy(true, 'সোজা করা হচ্ছে…');
        setTimeout(function () {
            var q = orderCorners(ui._quad);
            ui._base = warp(ui._canvas, q, PREVIEW_EDGE);
            ui._stats = analyse(ctx2d(ui._base).getImageData(0, 0, ui._base.width, ui._base.height).data);
            thumbs();
            busy(false);
            setStep(2);
            choose(ui._filter || 'auto');
        }, 30);
    }

    function thumbs() {
        var base = ui._base;
        ui.querySelectorAll('.cs-filter').forEach(function (btn) {
            var cv = btn.querySelector('canvas'), ctx = cv.getContext('2d');
            var s = Math.max(cv.width / base.width, cv.height / base.height);
            ctx.drawImage(base, (cv.width - base.width * s) / 2, (cv.height - base.height * s) / 2, base.width * s, base.height * s);
            applyLook(cv, PRESETS[btn.dataset.filter], ui._stats);
        });
    }

    function choose(name) {
        ui._filter = name;
        ui._set = Object.assign({}, PRESETS[name]);
        ui.querySelectorAll('.cs-filter').forEach(function (b) {
            var on = b.dataset.filter === name;
            b.classList.toggle('is-on', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        SLIDERS.forEach(function (s) {
            var r = ui.querySelector('[data-adj="' + s[0] + '"]');
            r.value = ui._set[s[0]];
            ui.querySelector('[data-out="' + s[0] + '"]').textContent = r.value > 0 ? '+' + r.value : r.value;
        });
        renderPreview();
    }

    var previewQueued = false;
    function schedulePreview() {
        if (previewQueued) return;
        previewQueued = true;
        requestAnimationFrame(function () { previewQueued = false; renderPreview(); });
    }
    function renderPreview() {
        var base = ui._base, cv = ui._prevCanvas;
        if (!base) return;
        cv.width = base.width; cv.height = base.height;
        ctx2d(cv).drawImage(base, 0, 0);
        if (!ui._comparing) applyLook(cv, ui._set, ui._stats);
        fit(cv);
    }

    function finish(apply) {
        var done = ui._done;
        if (!done) return;
        ui._done = null;
        if (!apply) {
            ui.hidden = true;
            document.body.style.overflow = '';
            compress(ui._file).then(done);
            return;
        }
        busy(true, 'কভার তৈরি হচ্ছে…');
        var set = Object.assign({}, ui._set);
        setTimeout(function () { // let the "busy" note paint first
            var out = warp(ui._canvas, orderCorners(ui._quad), MAX_EDGE);
            // same light/colour levels as the preview, so the result looks exactly like what was chosen
            applyLook(out, set, ui._stats);
            toJpeg(out, ui._file.name || 'cover').then(function (f) {
                busy(false);
                ui.hidden = true;
                document.body.style.overflow = '';
                done(f || ui._file);
            });
        }, 30);
    }

    /** Open the scanner for a photo; resolves with the processed JPEG (or the plain-shrunk photo if skipped). */
    function scan(file) {
        if (!file || /svg|gif/.test(file.type || '')) return Promise.resolve(file);
        return decode(file).then(function (img) {
            if (!ui) buildScanner();
            var c = canvasOf(img, WORK_EDGE);
            if (ui._canvas) ui._wrap.removeChild(ui._canvas);
            ui._wrap.insertBefore(c, ui._svg);
            ui._canvas = c;
            ui._file = file;
            ui._base = null;
            ui._filter = 'auto';
            ui._set = Object.assign({}, PRESETS.auto);
            ui._quad = detect(c) || insetQuad(c);
            ui.hidden = false;
            document.body.style.overflow = 'hidden';
            setStep(1);
            return new Promise(function (resolve) { ui._done = resolve; });
        }).catch(function () { return compress(file); });
    }

    // ── Form input wiring ────────────────────────────────────
    /** Put a file into the form's input (so the normal form submit sends it) and run its preview handler. */
    function place(input, file) {
        if (!file) return;
        input._ccBlob = file;
        input._ccPlacing = true;
        try {
            var dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
        } catch (e) { /* old browsers: the submit code reads input._ccBlob instead */ }
        input.dispatchEvent(new Event('change', { bubbles: true }));
        input._ccPlacing = false;
    }

    function bind(input) {
        if (!input || input._ccBound) return;
        input._ccBound = true;
        // Capture phase: runs before the inline onchange preview, so the preview shows the processed photo.
        input.addEventListener('change', function (e) {
            if (input._ccPlacing) return;
            var f = input.files && input.files[0];
            input._ccBlob = null;
            if (!f) return;
            e.stopImmediatePropagation();
            scan(f).then(function (out) { place(input, out); });
        }, true);
    }

    // ── Live webcam window (computers) ───────────────────────
    var modal, video, stream, facing = 'environment', target;

    function buildModal() {
        modal = document.createElement('div');
        modal.id = 'ccModal';
        modal.className = 'cc-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-label', 'ছবি তুলুন');
        modal.innerHTML =
            '<div class="cc-box">' +
                '<div class="cc-view">' +
                    '<video playsinline autoplay muted></video>' +
                    '<div class="cc-guide"><i></i><i></i><i></i><i></i></div>' +
                '</div>' +
                '<div class="cc-tip">বইটি সাধারণ, একরঙা পটভূমিতে রাখুন; আলো যেন সামনে থেকে পড়ে</div>' +
                '<div class="cc-actions">' +
                    '<button type="button" data-cc="close" class="cs-tool">' + icon('x') + '<span>বাতিল</span></button>' +
                    '<button type="button" data-cc="snap" class="cc-shutter" aria-label="ছবি তুলুন"><span></span></button>' +
                    '<button type="button" data-cc="flip" class="cs-tool">' + icon('flip') + '<span>ক্যামেরা বদলান</span></button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(modal);
        video = modal.querySelector('video');
        modal.addEventListener('click', function (e) {
            var a = e.target.closest('[data-cc]');
            if (!a) { if (e.target === modal) close(); return; }
            if (a.dataset.cc === 'close') close();
            if (a.dataset.cc === 'flip') { facing = facing === 'environment' ? 'user' : 'environment'; start(); }
            if (a.dataset.cc === 'snap') snap();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('is-open')) close(); });
    }

    function stop() { if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; } }

    function start() {
        stop();
        return navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: facing }, width: { ideal: 2560 }, height: { ideal: 1920 } }, audio: false })
            .then(function (s) {
                stream = s; video.srcObject = s;
                // ask for continuous focus where the camera supports it (sharper lettering)
                try {
                    var tr = s.getVideoTracks()[0], caps = tr.getCapabilities ? tr.getCapabilities() : {};
                    if (caps.focusMode && caps.focusMode.indexOf('continuous') > -1) tr.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(function () {});
                } catch (e) { /* not supported */ }
                return video.play().catch(function () {});
            });
    }

    function close() {
        stop();
        if (modal) modal.classList.remove('is-open');
        document.body.style.overflow = '';
    }

    function snap() {
        if (!video.videoWidth) return;
        var c = document.createElement('canvas');
        c.width = video.videoWidth;
        c.height = video.videoHeight;
        c.getContext('2d').drawImage(video, 0, 0);
        modal.classList.add('is-flash');
        setTimeout(function () { modal.classList.remove('is-flash'); }, 180);
        c.toBlob(function (b) {
            close();
            if (!b) return;
            var f;
            try { f = new File([b], 'camera-cover.jpg', { type: 'image/jpeg' }); } catch (e) { f = b; f.name = 'camera-cover.jpg'; }
            scan(f).then(function (out) { place(target, out); });
        }, 'image/jpeg', 0.95);
    }

    function explain(err) {
        var n = err && err.name;
        if (!window.isSecureContext) return 'ক্যামেরা শুধু https ঠিকানায় চলে।';
        if (n === 'NotAllowedError' || n === 'SecurityError') return 'ক্যামেরার অনুমতি দেওয়া হয়নি। ব্রাউজারের ঠিকানা-বারের বাম পাশের আইকনে গিয়ে Camera → Allow করুন, তারপর আবার চেষ্টা করুন।';
        if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'এই ডিভাইসে কোনো ক্যামেরা পাওয়া যায়নি।';
        if (n === 'NotReadableError') return 'ক্যামেরা অন্য কোনো অ্যাপ ব্যবহার করছে। সেটি বন্ধ করে আবার চেষ্টা করুন।';
        return 'ক্যামেরা চালু করা যায়নি।';
    }

    function take(input) {
        if (!input) return;
        bind(input);
        target = input;

        // Phones/tablets: the phone's own camera app, opened directly from this tap.
        if (isTouch()) {
            var cap = document.createElement('input');
            cap.type = 'file';
            cap.accept = 'image/*';
            cap.setAttribute('capture', 'environment');
            cap.style.display = 'none';
            cap.addEventListener('change', function () {
                var f = cap.files && cap.files[0];
                if (f) scan(f).then(function (out) { place(input, out); });
                cap.remove();
            });
            document.body.appendChild(cap);
            cap.click();
            return;
        }

        // Computers: live webcam window.
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            toast(window.isSecureContext ? 'এই ব্রাউজারে ক্যামেরা সমর্থিত নয় — ফাইল থেকে ছবি বেছে নিন।' : 'ক্যামেরা শুধু https ঠিকানায় চলে — ফাইল থেকে ছবি বেছে নিন।');
            input.click();
            return;
        }
        if (!modal) buildModal();
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        start().catch(function (err) {
            close();
            toast(explain(err));
        });
    }

    window.CoverCamera = { bind: bind, take: take, compress: compress, scan: scan, _detect: detect, _warp: warp, _fixColours: fixColours, _applyLook: applyLook, _presets: PRESETS };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('input[type="file"][data-cover-camera]').forEach(bind);
    });
})();

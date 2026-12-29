/*
 * A receipt on a small Bluetooth printer (58 or 80 mm, ESC/POS). The receipt is drawn as a picture first, because these printers
 * have no Bangla letters. Works in Chrome on Android and desktop; iPhones do not allow it.
 */
(function () {
    const key = document.querySelector('[data-bt-print]');
    if (!key) return;
    const say = document.querySelector('[data-bt-say]');
    if (!navigator.bluetooth) { key.disabled = true; say.textContent = 'ব্লুটুথ প্রিন্ট Android-এর Chrome ব্রাউজারে চলে।'; return; }
    // the services the common receipt printers offer
    const SERVICES = ['000018f0-0000-1000-8000-00805f9b34fb', '0000ff00-0000-1000-8000-00805f9b34fb', '0000ffe0-0000-1000-8000-00805f9b34fb', '49535343-fe7d-4ae5-8fa9-9fafd205e455', 'e7810a71-73ae-499d-8c15-faa9aef0c3f2'];

    function draw(r, width) {
        const c = document.createElement('canvas'), x = c.getContext('2d', { willReadFrequently: true });
        const font = (n, b) => (b ? 'bold ' : '') + n + 'px Kalpurush, "Noto Sans Bengali", sans-serif';
        const big = width > 400 ? 30 : 24, small = width > 400 ? 24 : 20;
        const wrap = (t, w) => { const out = []; let line = ''; for (const word of String(t).split(' ')) { const next = line ? line + ' ' + word : word; if (x.measureText(next).width > w && line) { out.push(line); line = word; } else line = next; } out.push(line); return out; };
        const run = paint => {
            let y = 6;
            const text = (t, size, bold, align) => { x.font = font(size, bold); for (const l of wrap(t, width - 4)) { y += size + 6; if (paint) x.fillText(l, align === 'c' ? (width - x.measureText(l).width) / 2 : 2, y); } };
            const pair = (a, b, size, bold) => { x.font = font(size, bold); const w = x.measureText(b).width; const lines = wrap(a, width - w - 14); lines.forEach((l, i) => { y += size + 6; if (paint) { x.fillText(l, 2, y); if (i === lines.length - 1) x.fillText(b, width - w - 2, y); } }); };
            const rule = () => { y += 12; if (paint) x.fillRect(0, y, width, 2); };
            text(r.shop, big, true, 'c'); text(r.phone, small, false, 'c'); rule();
            text(r.no + '  ' + r.date, small); text(r.customer, small); rule();
            r.items.forEach(i => pair(i[0] + ' x ' + i[1], i[2], small)); rule();
            r.sums.forEach((s, i) => pair(s[0], s[1], i === 0 ? big : small, i === 0));
            rule(); text(r.thanks, small, false, 'c');
            return y + 20;
        };
        c.width = width; c.height = 10;
        const h = run(false);
        c.height = h;
        x.fillStyle = '#fff'; x.fillRect(0, 0, width, h); x.fillStyle = '#000';
        run(true);
        return x.getImageData(0, 0, width, h);
    }
    function bytes(img) {
        const row = img.width / 8, out = [0x1b, 0x40];
        for (let top = 0; top < img.height; top += 128) {
            const h = Math.min(128, img.height - top);
            out.push(0x1d, 0x76, 0x30, 0, row & 255, row >> 8, h & 255, h >> 8);
            for (let y = top; y < top + h; y++) for (let b = 0; b < row; b++) {
                let v = 0;
                for (let i = 0; i < 8; i++) if (img.data[(y * img.width + b * 8 + i) * 4] < 150) v |= 128 >> i;
                out.push(v);
            }
        }
        return new Uint8Array(out.concat([0x1b, 0x64, 3]));
    }
    key.addEventListener('click', async () => {
        key.disabled = true;
        let device;
        try {
            device = await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: SERVICES });
            say.textContent = 'প্রিন্টারে সংযোগ হচ্ছে…';
            const server = await device.gatt.connect();
            let pen = null;
            for (const s of await server.getPrimaryServices()) for (const c of await s.getCharacteristics()) if (!pen && (c.properties.write || c.properties.writeWithoutResponse)) pen = c;
            if (!pen) throw new Error('এই যন্ত্রে রসিদ পাঠানো যায় না।');
            await document.fonts.ready;
            const data = bytes(draw(JSON.parse(key.dataset.btPrint), Number(document.querySelector('[data-bt-width]').value)));
            for (let i = 0; i < data.length; i += 100) {
                const part = data.slice(i, i + 100);
                pen.properties.write ? await pen.writeValueWithResponse(part) : await pen.writeValueWithoutResponse(part);
                if (!pen.properties.write) await new Promise(r => setTimeout(r, 12));
            }
            say.textContent = 'প্রিন্ট পাঠানো হলো।';
        } catch (e) { say.textContent = e.name === 'NotFoundError' ? 'কোনো প্রিন্টার বাছা হয়নি।' : (e.message || 'প্রিন্ট হয়নি।'); }
        if (device && device.gatt.connected) device.gatt.disconnect();
        key.disabled = false;
    });
})();

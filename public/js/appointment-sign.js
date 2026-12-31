// The signature box under the appointment letter: draw with a finger, pen or mouse, or have a typed name set in it.
// Used by the candidate, and by the administrator for the authority's signature (window.SignaturePad).
(() => {
    const INK = '#0b1f4d';

    function SignaturePad(canvas, { onChange } = {}) {
        const pen = canvas.getContext('2d');
        let strokes = [];
        let typed = '';
        let active = null;

        const point = (event) => {
            const box = canvas.getBoundingClientRect();
            return { x: (event.clientX - box.left) * canvas.width / box.width, y: (event.clientY - box.top) * canvas.height / box.height };
        };

        function draw() {
            pen.clearRect(0, 0, canvas.width, canvas.height);
            pen.strokeStyle = pen.fillStyle = INK;
            pen.lineCap = pen.lineJoin = 'round';
            pen.lineWidth = canvas.width / 170;
            strokes.forEach((line) => {
                pen.beginPath();
                pen.moveTo(line[0].x, line[0].y);
                // through the middle of each pair of points, so the line bends instead of breaking
                for (let i = 1; i < line.length - 1; i++) {
                    pen.quadraticCurveTo(line[i].x, line[i].y, (line[i].x + line[i + 1].x) / 2, (line[i].y + line[i + 1].y) / 2);
                }
                const end = line[line.length - 1];
                pen.lineTo(end.x + (line.length === 1 ? 0.1 : 0), end.y);
                pen.stroke();
            });
            if (typed) {
                let size = canvas.height * 0.4;
                do {
                    pen.font = `italic ${size}px Kalpurush, SolaimanLipi, "Segoe Script", "Brush Script MT", cursive`;
                    size -= 4;
                } while (pen.measureText(typed).width > canvas.width * 0.9 && size > 24);
                pen.textAlign = 'center';
                pen.textBaseline = 'middle';
                pen.fillText(typed, canvas.width / 2, canvas.height / 2);
            }
            if (onChange) onChange();
        }

        canvas.addEventListener('pointerdown', (event) => {
            if (event.button) return;
            typed = '';
            active = [point(event)];
            strokes.push(active);
            canvas.setPointerCapture(event.pointerId);
            event.preventDefault();
            draw();
        });
        canvas.addEventListener('pointermove', (event) => {
            if (!active) return;
            const steps = event.getCoalescedEvents ? event.getCoalescedEvents() : [];
            (steps.length ? steps : [event]).forEach((e) => active.push(point(e)));
            draw();
        });
        ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { active = null; }));

        const length = () => strokes.reduce((sum, line) => sum + line.reduce((s, p, i) => i ? s + Math.hypot(p.x - line[i - 1].x, p.y - line[i - 1].y) : 0, 0), 0);
        return {
            // a dot is not a signature
            isSigned: () => typed.length > 1 || length() > canvas.width / 10,
            isEmpty: () => !typed && !strokes.length,
            undo() { if (typed) typed = ''; else strokes.pop(); draw(); },
            clear() { typed = ''; strokes = []; draw(); },
            typedName: () => typed,
            type(name) { strokes = []; typed = name.trim(); draw(); },
            toPng: () => canvas.toDataURL('image/png'),
        };
    }
    window.SignaturePad = SignaturePad;

    const canvas = document.getElementById('sign-pad');
    if (!canvas) return;
    const get = (id) => document.getElementById(id);
    const form = canvas.closest('form');
    const missing = get('sign-missing');
    const pad = SignaturePad(canvas, {
        onChange() {
            get('sign-undo').disabled = get('sign-clear').disabled = pad.isEmpty();
            if (pad.isSigned()) missing.hidden = true;
        },
    });
    get('sign-undo').addEventListener('click', () => pad.undo());
    get('sign-clear').addEventListener('click', () => pad.clear());
    get('sign-type').addEventListener('click', () => {
        const name = get('sign-name');
        // the name on the letter (or of the account), whatever the spacing: anything else is not this person's signature
        const plain = (text) => text.normalize('NFC').replace(/[\s.।:\u200b-\u200d]+/g, '').toLowerCase();
        const names = JSON.parse(form.dataset.names || '[]').map(plain);
        name.setCustomValidity(names.length && !names.includes(plain(name.value)) ? 'পত্রে যে নাম আছে, সেটিই লিখুন' : '');
        if (!name.reportValidity() || name.value.trim().length < 2) { name.focus(); return; }
        pad.type(name.value);
    });
    get('sign-name').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') { event.preventDefault(); get('sign-type').click(); }
    });
    get('sign-name').addEventListener('input', (event) => event.target.setCustomValidity(''));

    form.addEventListener('submit', (event) => {
        if (!pad.isSigned()) {
            event.preventDefault();
            missing.hidden = false;
            canvas.scrollIntoView({ block: 'center' });
            return;
        }
        get('sign-name').setCustomValidity('');
        get('sign-value').value = pad.toPng();
        get('sign-typed-name').value = pad.typedName();
        const button = form.querySelector('[type=submit]');
        button.disabled = true;                 // one press is enough
        button.textContent = 'পাঠানো হচ্ছে…';
    });
    window.addEventListener('pageshow', () => {
        const button = form.querySelector('[type=submit]');
        button.disabled = false;
        button.textContent = 'স্বাক্ষর দিয়ে সম্মতি জানাই';
    });
})();

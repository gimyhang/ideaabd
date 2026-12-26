// The signature box under the appointment letter: draw with a finger, pen or mouse; sent as a PNG.
(() => {
    const canvas = document.getElementById('sign-pad');
    const value = document.getElementById('sign-value');
    const missing = document.getElementById('sign-missing');
    const pen = canvas.getContext('2d');
    let drawing = false;
    let length = 0;
    let last = null;

    const point = (event) => {
        const box = canvas.getBoundingClientRect();
        return { x: (event.clientX - box.left) * canvas.width / box.width, y: (event.clientY - box.top) * canvas.height / box.height };
    };

    canvas.addEventListener('pointerdown', (event) => {
        drawing = true;
        last = point(event);
        canvas.setPointerCapture(event.pointerId);
        event.preventDefault();
    });
    canvas.addEventListener('pointermove', (event) => {
        if (!drawing) return;
        const next = point(event);
        pen.lineWidth = 3;
        pen.lineCap = 'round';
        pen.strokeStyle = '#0b1f4d';
        pen.beginPath();
        pen.moveTo(last.x, last.y);
        pen.lineTo(next.x, next.y);
        pen.stroke();
        length += Math.hypot(next.x - last.x, next.y - last.y);
        last = next;
    });
    ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { drawing = false; }));

    document.getElementById('sign-clear').addEventListener('click', () => {
        pen.clearRect(0, 0, canvas.width, canvas.height);
        length = 0;
    });

    canvas.closest('form').addEventListener('submit', (event) => {
        // a dot is not a signature
        if (length < 60) {
            event.preventDefault();
            missing.hidden = false;
            return;
        }
        value.value = canvas.toDataURL('image/png');
    });
})();

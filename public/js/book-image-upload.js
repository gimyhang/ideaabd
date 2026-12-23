// Prepare the actual multipart files before PHP's upload limits apply.
(() => {
    const form = document.getElementById('contentMainForm');
    const pending = new Map();
    let waitingToSave = false;

    async function fitImage(file, maxWidth, maxHeight) {
        const url = URL.createObjectURL(file);
        try {
            const image = new Image();
            image.src = url;
            await image.decode();
            const scale = Math.min(1, maxWidth / image.naturalWidth, maxHeight / image.naturalHeight);
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
            canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.88));
            if (!blob || !blob.size) throw new Error('Image encoding failed');
            if (scale === 1 && file.size <= blob.size) return file;
            const suffix = blob.type === 'image/webp' ? '.webp' : '.png';
            return new File([blob], file.name.replace(/\.[^.]+$/, '') + suffix, { type: blob.type });
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    const size = bytes => (bytes / 1024).toFixed(1) + ' KB';
    window.prepareBookImages = function (input, preview) {
        const status = document.getElementById(input.getAttribute('aria-describedby'));
        const files = Array.from(input.files);
        const selected = input.files;
        pending.delete(input);
        input.setCustomValidity('');
        status.textContent = '';
        if (!files.length) {
            preview(input);
            return;
        }
        status.textContent = 'ছবি প্রস্তুত হচ্ছে…';
        const [maxWidth, maxHeight] = input.dataset.imageBounds.split('x').map(Number);
        const task = (async () => {
            const ready = new DataTransfer();
            let before = 0, after = 0;
            // Decode one page at a time so a whole sample does not occupy memory at once.
            for (const file of files) {
                if (!input.accept.split(',').includes(file.type)) throw new Error('Unsupported image');
                const result = await fitImage(file, maxWidth, maxHeight);
                if (input.files !== selected || !input.files.length) return;
                ready.items.add(result);
                before += file.size;
                after += result.size;
            }
            input.files = ready.files;
            preview(input);
            status.textContent = 'আপলোডের জন্য প্রস্তুত · ' + size(before) + ' → ' + size(after);
        })().catch(() => {
            if (input.files !== selected || !input.files.length) return;
            const message = 'ছবি প্রস্তুত করা যায়নি। সমর্থিত ফরম্যাটে একটি পাঠযোগ্য ছবি বেছে নিন।';
            status.textContent = message;
            input.setCustomValidity(message);
        }).finally(() => {
            if (pending.get(input) === task) pending.delete(input);
        });
        pending.set(input, task);
    };

    form.addEventListener('submit', async event => {
        if (!pending.size) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (waitingToSave) return;
        waitingToSave = true;
        const submitter = event.submitter;
        try {
            while (pending.size) await Promise.all(pending.values());
            form.requestSubmit(submitter || undefined);
        } finally {
            waitingToSave = false;
        }
    }, true);
})();

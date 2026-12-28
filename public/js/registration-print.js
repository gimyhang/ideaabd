(() => {
    const button = document.getElementById('print-copy');
    const scan = document.getElementById('identity-image');
    const isDocument = document.body.dataset.mode === 'document';
    if (button) button.addEventListener('click', () => window.print());   // a preview has no print button

    if (scan) {
        const imageReady = () => {
            const failed = !scan.naturalWidth;
            document.getElementById('image-error').hidden = !failed;
            if (failed) scan.hidden = true;
            // the NID-only page has nothing to print without the image
            if (isDocument) button.disabled = failed;
        };
        scan.addEventListener('load', imageReady);
        scan.addEventListener('error', imageReady);
        if (scan.complete) imageReady();
    }

    // The application copy prints by itself once the photo and NID copy have loaded.
    if (!isDocument) {
        window.addEventListener('load', () => window.print(), { once: true });
    }
})();

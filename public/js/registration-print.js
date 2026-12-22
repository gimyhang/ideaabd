(() => {
    const button = document.getElementById('print-copy');
    const scan = document.getElementById('identity-image');
    button.addEventListener('click', () => window.print());
    if (!scan) {
        window.addEventListener('load', () => window.print(), { once: true });
        return;
    }
    function imageReady() {
        button.disabled = !scan.naturalWidth;
        document.getElementById('image-error').hidden = !button.disabled;
    }
    scan.addEventListener('load', imageReady);
    scan.addEventListener('error', imageReady);
    if (scan.complete) imageReady();
})();

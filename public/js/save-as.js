// Saves a blob or an address as a file: the one thing these pages needed FileSaver for.
window.saveAs = function (what, name) {
    var a = document.createElement('a'), url = typeof what === 'string' ? what : URL.createObjectURL(what);
    a.href = url;
    a.download = name || '';
    document.body.appendChild(a);
    a.click();
    a.remove();
    if (typeof what !== 'string') setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
};

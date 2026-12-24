/* My Account → KYC: Bangla file buttons, thana suggestions, seller steps, saving without losing chosen files. */
(function () {
    'use strict';
    var form = document.getElementById('kycForm');
    if (!form) return;

    var MAX_FILE = 10 * 1024 * 1024;
    var box = document.getElementById('kycErrorBox');
    var role = document.getElementById('kycRequestedRoleSelect');
    var dirty = false;

    /* ── Big phone photos are made small here, before they are sent ── */
    var MAX_SIDE = 2000;
    var shrinking = 0;
    function shrink(file) {
        return window.createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
            var scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
            var canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
            canvas.height = Math.max(1, Math.round(bitmap.height * scale));
            var pen = canvas.getContext('2d');
            pen.fillStyle = '#fff';
            pen.fillRect(0, 0, canvas.width, canvas.height);
            pen.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close();
            return new Promise(function (resolve) {
                canvas.toBlob(function (blob) {
                    if (!blob || blob.size >= file.size) { resolve(file); return; }
                    resolve(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.85);
            });
        }).catch(function () { return file; });   // a picture this browser cannot read goes as it is
    }
    // runs before every other change handler, which then sees the small file
    form.addEventListener('change', function (e) {
        var input = e.target;
        var file = input.type === 'file' && input.files && input.files[0];
        if (!file || input.dataset.ready === '1') return;
        if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 500 * 1024) return;
        if (!window.createImageBitmap || !window.DataTransfer) return;

        e.stopPropagation();
        shrinking++;
        var note = input.parentNode.querySelector('.kyc-file-name');
        if (note) note.textContent = 'ছবি ছোট করা হচ্ছে…';
        shrink(file).then(function (small) {
            var list = new DataTransfer();
            list.items.add(small);
            input.files = list.files;
        }).catch(function () {}).then(function () {
            shrinking--;
            input.dataset.ready = '1';
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.dataset.ready = '';
        });
    }, true);

    /* ── File inputs with Bangla text ─────────────────────────────── */
    function fileLabel(input) {
        var name = input.parentNode.querySelector('.kyc-file-name');
        var file = input.files[0];
        if (name) name.textContent = !file ? 'কোনো ফাইল বাছা হয়নি'
            : file.name + ' (' + (file.size < 1048576 ? Math.ceil(file.size / 1024) + ' KB' : (file.size / 1048576).toFixed(1) + ' MB') + ')';
    }
    form.querySelectorAll('input[type="file"]').forEach(function (input) {
        var wrap = document.createElement('label');
        wrap.className = 'kyc-file';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        wrap.insertAdjacentHTML('beforeend', '<span class="kyc-file-btn">ফাইল বাছুন</span><span class="kyc-file-name"></span>');
        fileLabel(input);
        input.addEventListener('change', function () {
            if (input.files.length && input.files[0].size > MAX_FILE) {
                input.value = '';
                showErrors({ [input.name]: ['ফাইলটি ১০ MB-এর বেশি। ছোট ফাইল দিন।'] });
            }
            fileLabel(input);
        });
    });

    /* ── Thana suggestions follow the district ────────────────────── */
    var district = document.getElementById('kycDistrict');
    var thanaList = document.getElementById('kycThanaList');
    function fillThanas() {
        if (!district || !thanaList) return;
        var all = (window.BD_GEO_BN && window.BD_GEO_BN.upazilas) || {};
        var wanted = district.value.normalize('NFC');
        var key = Object.keys(all).find(function (k) { return k.normalize('NFC') === wanted; });
        thanaList.textContent = '';
        (key ? all[key] : []).forEach(function (name) {
            var option = document.createElement('option');
            option.value = name;
            thanaList.appendChild(option);
        });
    }
    if (district) district.addEventListener('change', fillThanas);
    fillThanas();

    /* ── Seller details as numbered steps ─────────────────────────── */
    var groups = Array.prototype.slice.call(form.querySelectorAll('#kycSellerFields .s3d-group'));
    function setStep(group, open) {
        group.classList.toggle('is-closed', !open);
        var head = group.querySelector('h3');
        if (head) head.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    groups.forEach(function (group, index) {
        var head = group.querySelector('h3');
        if (!head) return;
        head.classList.add('kyc-step');
        head.setAttribute('role', 'button');
        head.tabIndex = 0;
        function toggle() { setStep(group, group.classList.contains('is-closed')); }
        head.addEventListener('click', toggle);
        head.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); }
        });
        setStep(group, index === 0 || !!group.querySelector('.s3d-error'));
    });

    /* ── Confirm before an approved account changes its role ──────── */
    var confirmBox = document.getElementById('kycRoleConfirm');
    function syncConfirm() {
        if (!confirmBox || !role) return;
        var changing = role.value !== confirmBox.dataset.lockedRole && role.value !== 'buyer';
        confirmBox.classList.toggle('d-none', !changing);
        if (!changing) confirmBox.querySelector('input').checked = false;
    }
    if (role) role.addEventListener('change', syncConfirm);
    syncConfirm();

    /* ── Errors beside their fields ───────────────────────────────── */
    function clearErrors() {
        form.querySelectorAll('.kyc-error, .s3d-error').forEach(function (el) { el.remove(); });
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        if (box) { box.classList.add('d-none'); box.textContent = ''; }
    }
    function fieldFor(key) {
        var parts = key.split('.');
        var candidates = form.querySelectorAll('[name="' + parts[0] + '"], [name="' + parts[0] + '[]"]');
        for (var i = 0; i < candidates.length; i++) {
            if (!candidates[i].disabled && !candidates[i].closest('.d-none:not(.kyc-confirm)')) return candidates[i];
        }
        return candidates[0] || null;
    }
    function showErrors(errors) {
        clearErrors();
        var first = null;
        var list = document.createElement('ul');
        list.className = 'mb-0 ps-3';
        Object.keys(errors).forEach(function (key) {
            var message = errors[key][0];
            var item = document.createElement('li');
            item.textContent = message;
            list.appendChild(item);

            var field = fieldFor(key);
            if (!field) return;
            field.classList.add('is-invalid');
            var note = document.createElement('div');
            note.className = 'kyc-error';
            note.textContent = message;
            var anchor = field.closest('.kyc-file, .s3d-types, .kyc-confirm') || field;
            anchor.insertAdjacentElement('afterend', note);
            var group = field.closest('.s3d-group');
            if (group) setStep(group, true);
            first = first || field;
        });
        if (box) { box.appendChild(list); box.classList.remove('d-none'); }
        var target = first ? (first.closest('.kyc-file, .s3d-types') || first) : box;
        if (target) target.scrollIntoView({ block: 'center', behavior: 'smooth' });
        if (first && first.type !== 'file') first.focus({ preventScroll: true });
    }

    /* ── Save in the background, so an error never drops the chosen files ── */
    form.addEventListener('submit', function (e) {
        if (!window.fetch) { dirty = false; return; }
        e.preventDefault();
        var button = form.querySelector('button[type="submit"]');
        if (form.dataset.sending === '1') return;
        if (shrinking) {
            showErrors({ form: ['ছবি এখনও প্রস্তুত হচ্ছে। এক মুহূর্ত পরে আবার চাপুন।'] });
            setTimeout(function () { if (button) { button.disabled = false; button.classList.remove('is-loading'); } }, 20);
            return;
        }
        form.dataset.sending = '1';
        clearErrors();

        function done() {
            form.dataset.sending = '';
            setTimeout(function () {
                if (button) { button.disabled = false; button.classList.remove('is-loading'); }
            }, 20);
        }

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (response.ok && data.redirect) {
                    dirty = false;
                    window.location.assign(data.redirect);
                    return;
                }
                done();
                if (response.status === 422 && data.errors) { showErrors(data.errors); return; }
                var message = response.status === 413 ? 'ফাইলগুলো মিলে খুব বড়। ছোট করে আবার দিন।'
                    : response.status === 419 ? 'পেজটি অনেকক্ষণ খোলা ছিল। রিফ্রেশ করে আবার সেভ করুন।'
                    : response.status === 429 ? 'অল্প সময়ে অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার দিন।'
                    : 'সেভ করা যায়নি। আবার চেষ্টা করুন।';
                showErrors({ form: [message] });
            });
        }).catch(function () {
            done();
            showErrors({ form: ['ইন্টারনেট সংযোগ দেখে আবার চেষ্টা করুন।'] });
        });
    });

    /* ── Cancel restores the saved values; leaving warns about unsaved ones ── */
    function changed() { dirty = true; }
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    window.addEventListener('beforeunload', function (e) {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = '';
    });
    var cancel = document.getElementById('kycCancel');
    if (cancel) {
        cancel.addEventListener('click', function () {
            if (dirty && !window.confirm('যা লিখেছেন তা সংরক্ষণ হয়নি। বাতিল করবেন?')) return;
            // reload gives back exactly what is saved, including the photo preview
            var wasDirty = dirty;
            dirty = false;
            if (wasDirty) { form.reset(); window.location.reload(); return; }
            if (window.closeAllPanels) window.closeAllPanels();
        });
    }
})();

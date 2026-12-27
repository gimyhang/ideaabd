let cropper = null;
    let currentTargetType = '';
    let currentAspectRatio = NaN;

    function setCropRatio(ratio, btn) {
        if (!cropper) return;
        cropper.setAspectRatio(ratio);
        document.querySelectorAll('.crop-ratio-btn').forEach(b => b.classList.remove('active', 'btn-primary'));
        if (btn) btn.classList.add('active', 'btn-primary');
    }

    function setLogoBg(mode, btn) {
        const container = document.getElementById('logoContainer');
        if (!container) return;
        if (mode === 'white') {
            container.style.background = '#ffffff';
            container.style.backgroundImage = 'none';
        } else if (mode === 'dark') {
            container.style.background = '#0f172a';
            container.style.backgroundImage = 'none';
        } else if (mode === 'grid') {
            container.style.background = '#f1f5f9';
            container.style.backgroundImage = 'linear-gradient(45deg, #e2e8f0 25%, transparent 25%), linear-gradient(-45deg, #e2e8f0 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #e2e8f0 75%), linear-gradient(-45deg, transparent 75%, #e2e8f0 75%)';
            container.style.backgroundSize = '16px 16px';
            container.style.backgroundPosition = '0 0, 0 8px, 8px -8px, -8px 0px';
        }
        if (btn && btn.parentElement) {
            btn.parentElement.querySelectorAll('button').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
        }
    }

    // One entry per picture on the page: hidden field for the cropped picture, preview, output size
    const CROP_TARGETS = {
        logo:            { field: 'site_logo_cropped',       preview: 'logoPreviewImg',            alt: 'লোগো',            canvas: { maxHeight: 300, maxWidth: 1200 }, fit: 'contain' },
        site_login_logo: { field: 'site_login_logo_cropped', preview: 'site_login_logoPreviewImg', alt: 'লগইন পাতার লোগো', canvas: { maxHeight: 600, maxWidth: 600 },  fit: 'contain' },
        favicon:         { field: 'site_favicon_cropped',    preview: 'faviconPreviewImg',         alt: 'ফেভিকন',          canvas: { width: 128, height: 128 },        fit: 'contain' },
        banner_1:        { field: 'banner_1_cropped',        preview: 'banner1PreviewImg',         alt: 'ব্যানার ১',        canvas: { width: 1200, height: 400 },       fit: 'cover' },
        banner_2:        { field: 'banner_2_cropped',        preview: 'banner2PreviewImg',         alt: 'ব্যানার ২',        canvas: { width: 1200, height: 400 },       fit: 'cover' },
        blog_og:         { field: 'blog_og_banner_cropped',  preview: 'blog_ogPreviewImg',         alt: 'শেয়ারের ছবি',     canvas: { width: 1200, height: 630 },       fit: 'cover' },
    };
    let cropInput = null, cropApplied = false;

    function showPicture(target, src) {
        const old = document.getElementById(target.preview);
        if (!old) return;
        const img = document.createElement('img');
        img.id = target.preview;
        img.src = src;
        img.alt = target.alt;
        if (target.preview === 'logoPreviewImg') {
            img.style.cssText = 'max-height:100%;max-width:100%;width:auto;height:auto;object-fit:contain;';
        } else {
            img.className = 'w-100 h-100 object-fit-' + target.fit;
        }
        old.replaceWith(img);
        if (target.preview === 'logoPreviewImg') updateLogoDimensions();
    }

    // Tells admin-settings.js that something changed without a keystroke
    function touchField(el) {
        if (el) el.dispatchEvent(new Event('input', { bubbles: true }));
        else if (window.stTouch) window.stTouch();
    }

    function initCropper(input, targetType, aspectRatio) {
        const file = input.files && input.files[0];
        const target = CROP_TARGETS[targetType];
        if (!file || !target) return;
        document.getElementById(target.field).value = '';       // a crop of the picture chosen before no longer counts

        // SVG and ICO are kept as they are: cropping would turn them into a plain picture
        if (/\.(svg|ico)$/i.test(file.name) || /svg|icon/i.test(file.type)) {
            showPicture(target, URL.createObjectURL(file));
            touchField(input);
            return;
        }

        const modalEl = document.getElementById('imageCropperModal');
        const imageEl = document.getElementById('cropperImageElement');
        const reader = new FileReader();
        reader.onload = function (e) {
            currentTargetType = targetType;
            currentAspectRatio = aspectRatio;
            cropInput = input;
            cropApplied = false;
            imageEl.src = e.target.result;
            document.querySelectorAll('.crop-ratio-btn').forEach(b => b.classList.remove('active', 'btn-primary'));

            modalEl.addEventListener('shown.bs.modal', function () {
                if (cropper) cropper.destroy();
                cropper = new Cropper(imageEl, {
                    aspectRatio: aspectRatio || NaN,
                    viewMode: 2,
                    autoCropArea: 1,
                    responsive: true,
                    restore: false,
                    guides: true,
                    center: true,
                    highlight: false,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                    toggleDragModeOnDblclick: false,
                });
            }, { once: true });
            modalEl.addEventListener('hidden.bs.modal', function () {
                if (cropper) { cropper.destroy(); cropper = null; }
                if (!cropApplied) { input.value = ''; touchField(input); }      // cancelled: nothing was chosen
            }, { once: true });
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        };
        reader.readAsDataURL(file);
    }

    function applyCroppedImage() {
        const target = CROP_TARGETS[currentTargetType];
        if (!cropper || !target) return;
        const canvas = cropper.getCroppedCanvas(Object.assign({ imageSmoothingEnabled: true, imageSmoothingQuality: 'high' }, target.canvas));
        if (!canvas) return;
        const data = canvas.toDataURL('image/png');

        document.getElementById(target.field).value = data;
        showPicture(target, data);
        cropApplied = true;
        cropInput.value = '';                                   // only the cropped picture is sent, not the big original too
        const note = cropInput.closest('.input-group') ? null : cropInput.nextElementSibling;
        if (note && note.classList.contains('form-text')) note.textContent = 'ছবি প্রস্তুত। সেভ চাপলে বসবে।';
        touchField(cropInput);
        const modal = bootstrap.Modal.getInstance(document.getElementById('imageCropperModal'));
        if (modal) modal.hide();
    }

    // Colour picker and code box always show the same colour
    function syncColor(which, value) {
        const picker = document.getElementById(which + 'ColorPicker'), input = document.getElementById(which + 'ColorInput');
        let hex = String(value).trim();
        if (/^#[0-9a-f]{3}$/i.test(hex)) hex = '#' + hex.slice(1).split('').map(c => c + c).join('');
        if (!/^#[0-9a-f]{6}$/i.test(hex)) return;
        if (document.activeElement !== input) input.value = hex;
        picker.value = hex;
        document.documentElement.style.setProperty(which === 'primary' ? '--brand' : '--brand-2', hex);
    }

    function applyPresetTheme(primary, secondary) {
        document.getElementById('primaryColorPicker').value = primary;
        document.getElementById('primaryColorInput').value = primary;
        document.getElementById('secondaryColorPicker').value = secondary;
        document.getElementById('secondaryColorInput').value = secondary;
        document.documentElement.style.setProperty('--brand', primary);
        document.documentElement.style.setProperty('--brand-2', secondary);
        touchField(document.getElementById('primaryColorInput'));
    }

    function updateLiveNoticePreview() {
        const text = document.getElementById('noticeTextInput').value || 'নোটিশের লেখা এখানে দেখা যাবে।';
        const type = document.getElementById('noticeTypeSelect').value;
        const isActive = document.getElementById('noticeActiveSwitch').checked;
        const box = document.getElementById('noticePreviewBox');
        const textEl = document.getElementById('noticePreviewText');
        const statusEl = document.getElementById('noticeStatusText');

        box.className = `alert alert-${type} rounded-3 shadow-xs d-flex align-items-center gap-2 mb-0 ${!isActive ? 'opacity-50' : ''}`;
        textEl.textContent = text;
        statusEl.textContent = isActive ? 'সাইটে দেখাচ্ছে' : 'নোটিশ এখন বন্ধ';
    }

    function updateInvoicePreview() {
        const name = document.getElementById('invSenderName')?.value || 'Idea Prakashan';
        const addr = document.getElementById('invSenderAddress')?.value || 'Central Road, Rangpur 5400, Bangladesh';
        const phone = document.getElementById('invSenderPhone')?.value || '01558712870';
        const email = document.getElementById('invSenderEmail')?.value || 'ideapbd@gmail.com';
        const website = document.getElementById('invSenderWebsite')?.value || 'www.ideaabd.com';
        const title = document.getElementById('invTitle')?.value || 'Cash Memo / Invoice';
        const terms = document.getElementById('invTerms')?.value || 'Please inspect books upon delivery.';
        const footer = document.getElementById('invFooter')?.value || 'Thank you for choosing ideaabd!';

        if (document.getElementById('prevSenderName')) document.getElementById('prevSenderName').textContent = name;
        if (document.getElementById('prevSenderAddress')) document.getElementById('prevSenderAddress').textContent = addr;
        if (document.getElementById('prevSenderPhone')) document.getElementById('prevSenderPhone').textContent = phone;
        if (document.getElementById('prevSenderEmail')) document.getElementById('prevSenderEmail').textContent = email;
        if (document.getElementById('prevSenderWebsite')) document.getElementById('prevSenderWebsite').textContent = website;
        if (document.getElementById('prevInvTitle')) document.getElementById('prevInvTitle').textContent = title;
        if (document.getElementById('prevInvTerms')) document.getElementById('prevInvTerms').textContent = terms;
        if (document.getElementById('prevInvFooter')) document.getElementById('prevInvFooter').textContent = footer;
    }

    // ══════════════════════════════════════════════════════════════════════
    // DYNAMIC HEADER MENU BUILDER JAVASCRIPT
    // ══════════════════════════════════════════════════════════════════════
    

    const defaultMenuItems = [
        { id: '1', label: 'হোম', route: 'home', url: '/', icon: 'house', active: 'home', is_active: true, target: '_self', badge: '' },
        { id: '2', label: 'বইসমূহ', route: 'book.index', url: '/books', icon: 'book', active: 'book.*', is_active: true, target: '_self', badge: '' },
        { id: '3', label: 'ই-বুক', route: 'ebook.index', url: '/ebooks', icon: 'tablet-screen-button', active: 'ebook.*', is_active: true, target: '_self', badge: 'নতুন' },
        { id: '4', label: 'লেখক', route: 'authors.index', url: '/authors', icon: 'pen-fancy', active: 'authors.*', is_active: true, target: '_self', badge: '' },
        { id: '5', label: 'প্রকাশক', route: 'publishers.index', url: '/publishers', icon: 'building', active: 'publishers.*', is_active: true, target: '_self', badge: '' },
        { id: '6', label: 'আইডিয়াপত্র', route: 'blog.index', url: '/blog', icon: 'newspaper', active: 'blog.*', is_active: true, target: '_self', badge: '' },
        { id: '7', label: 'ওয়েবজিন', route: 'webzine.index', url: '/webzines', icon: 'book-open', active: 'webzine.*', is_active: true, target: '_self', badge: '' },
        { id: '8', label: 'গবেষণা', route: 'research.index', url: '/research', icon: 'flask', active: 'research.*', is_active: true, target: '_self', badge: '' },
        { id: '9', label: 'আইডিয়া হাব', route: 'hub', url: '/hub', icon: 'compass', active: 'hub', is_active: true, target: '_self', badge: '' },
        { id: '10', label: 'আমাদের সম্পর্কে', route: 'about', url: '/about', icon: 'circle-info', active: 'about', is_active: true, target: '_self', badge: '' },
        { id: '11', label: 'যোগাযোগ', route: 'contact', url: '/contact', icon: 'envelope', active: 'contact', is_active: true, target: '_self', badge: '' },
    ];

    function renderMenuTable() {
        const tbody = document.getElementById('menuItemsTableBody');
        if (!tbody) return;
        tbody.innerHTML = '';

        if (!window.headerMenuItemsData || window.headerMenuItemsData.length === 0) {
            tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted small"><i class="fa-solid fa-folder-open fs-3 d-block mb-1"></i>কোনো মেনু নেই</td></tr>`;
            renderLiveMenuSimulator();
            syncMenuJson();
            return;
        }

        window.headerMenuItemsData.forEach((item, idx) => {
            const tr = document.createElement('tr');
            tr.className = item.is_active ? '' : 'table-light opacity-75';
            
            tr.innerHTML = `
                <td class="ps-3 fw-bold text-muted small">${idx + 1}</td>
                <td>
                    <input type="text" class="form-control form-control-sm rounded-3 fw-semibold" 
                           value="${escapeHtml(item.label || '')}" 
                           placeholder="নাম" 
                           aria-label="মেনুর নাম" oninput="updateMenuItem(${idx}, 'label', this.value)">
                </td>
                <td>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control rounded-start-3 font-monospace small" 
                               value="${escapeHtml(item.route || item.url || '')}" 
 
                               aria-label="লিংক" oninput="updateMenuItem(${idx}, 'route_or_url', this.value)">
                    </div>
                </td>
                <td>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light text-primary px-2"><i class="fa-solid fa-${escapeHtml(item.icon || 'link')}"></i></span>
                        <input type="text" class="form-control rounded-end-3 small" 
                               value="${escapeHtml(item.icon || 'link')}" 
                               placeholder="আইকনের নাম" 
                               aria-label="আইকন" oninput="updateMenuItem(${idx}, 'icon', this.value)">
                    </div>
                </td>
                <td>
                    <input type="text" class="form-control form-control-sm rounded-3 small text-center" 
                           value="${escapeHtml(item.badge || '')}" 
                           placeholder="ব্যাজ" 
                           aria-label="ব্যাজ" oninput="updateMenuItem(${idx}, 'badge', this.value)">
                </td>
                <td>
                    <select class="form-select form-select-sm rounded-3 small" aria-label="কোথায় খুলবে" onchange="updateMenuItem(${idx}, 'target', this.value)">
                        <option value="_self" ${item.target === '_self' ? 'selected' : ''}>একই ট্যাবে</option>
                        <option value="_blank" ${item.target === '_blank' ? 'selected' : ''}>নতুন ট্যাবে</option>
                    </select>
                </td>
                <td class="text-center">
                    <div class="form-check form-switch d-inline-block">
                        <input class="form-check-input" type="checkbox" ${item.is_active ? 'checked' : ''} aria-label="মেনুতে দেখান" onchange="toggleMenuItemActive(${idx})">
                    </div>
                </td>
                <td class="text-end pe-3">
                    <div class="btn-group btn-group-sm shadow-2xs">
                        <button type="button" class="btn btn-outline-secondary btn-xs" onclick="moveMenuItem(${idx}, -1)" ${idx === 0 ? 'disabled' : ''} title="ওপরে" aria-label="ওপরে">
                            <i class="fa-solid fa-arrow-up"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-xs" onclick="moveMenuItem(${idx}, 1)" ${idx === window.headerMenuItemsData.length - 1 ? 'disabled' : ''} title="নিচে" aria-label="নিচে">
                            <i class="fa-solid fa-arrow-down"></i>
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-xs" onclick="deleteMenuItem(${idx})" title="মুছুন" aria-label="মুছুন">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                </td>
            `;
            tbody.appendChild(tr);
        });

        renderLiveMenuSimulator();
        syncMenuJson();
    }

    function renderLiveMenuSimulator() {
        const navEl = document.getElementById('liveHeaderNavPreview');
        const badgeEl = document.getElementById('liveMenuCountBadge');
        if (!navEl) return;
        navEl.innerHTML = '';

        const activeItems = (window.headerMenuItemsData || []).filter(item => item.is_active);
        if (badgeEl) badgeEl.textContent = activeItems.length.toLocaleString('bn-BD') + 'টি চালু';

        if (activeItems.length === 0) {
            navEl.innerHTML = `<li class="text-muted small py-1">কোনো মেনু চালু নেই</li>`;
            return;
        }

        activeItems.forEach(item => {
            const li = document.createElement('li');
            li.className = 'nav-item';
            li.innerHTML = `
                <span class="nav-link text-nowrap py-1.5 px-2.5 text-dark fw-semibold small d-inline-flex align-items-center gap-1 border rounded-pill bg-light mx-0.5" style="font-size: 12px;">
                    <i class="fa-solid fa-${escapeHtml(item.icon || 'link')} text-primary" style="font-size: 11px;"></i>
                    <span>${escapeHtml(item.label)}</span>
                    ${item.badge ? `<span class="badge bg-danger text-white rounded-pill px-1 py-0.2" style="font-size: 8px;">${escapeHtml(item.badge)}</span>` : ''}
                </span>
            `;
            navEl.appendChild(li);
        });
    }

    function updateMenuItem(index, field, value) {
        if (!window.headerMenuItemsData[index]) return;
        if (field === 'route_or_url') {
            if (value.startsWith('/') || value.startsWith('http')) {
                window.headerMenuItemsData[index].url = value;
                window.headerMenuItemsData[index].route = '';
            } else {
                window.headerMenuItemsData[index].route = value;
                window.headerMenuItemsData[index].url = '';
            }
        } else {
            window.headerMenuItemsData[index][field] = value;
        }
        renderLiveMenuSimulator();
        syncMenuJson();
    }

    function toggleMenuItemActive(index) {
        if (!window.headerMenuItemsData[index]) return;
        window.headerMenuItemsData[index].is_active = !window.headerMenuItemsData[index].is_active;
        renderMenuTable();
    }

    function moveMenuItem(index, direction) {
        const targetIndex = index + direction;
        if (targetIndex < 0 || targetIndex >= window.headerMenuItemsData.length) return;
        const temp = window.headerMenuItemsData[index];
        window.headerMenuItemsData[index] = window.headerMenuItemsData[targetIndex];
        window.headerMenuItemsData[targetIndex] = temp;
        renderMenuTable();
    }

    function deleteMenuItem(index) {
        SwalConfirm({
            title: 'মেনুটি মুছবেন?',
            text: `"${window.headerMenuItemsData[index]?.label || 'এটি'}" মুছে যাবে।`,
            icon: 'warning',
            confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i> হ্যাঁ, মুছুন',
            confirmButtonColor: '#ef4444',
            cancelButtonText: 'বাতিল'
        }).then(function(result) {
            if (result.isConfirmed) {
                window.headerMenuItemsData.splice(index, 1);
                renderMenuTable();
            }
        });
    }

    // Live Logo Dimensions & Simulator Updates
    function updateLogoDimensions() {
        const h = document.getElementById('sliderLogoHeight')?.value || 52;
        const w = document.getElementById('sliderLogoWidth')?.value || 220;
        const s = document.getElementById('sliderLogoScale')?.value || 100;
        const py = document.getElementById('sliderLogoPadY')?.value || 0;
        const px = document.getElementById('sliderLogoPadX')?.value || 0;
        const showText = document.getElementById('chkShowBrandText')?.checked ?? true;

        const badgeH = document.getElementById('badgeHeight');
        const badgeW = document.getElementById('badgeWidth');
        const badgeS = document.getElementById('badgeScale');
        const badgePy = document.getElementById('badgePadY');
        const badgePx = document.getElementById('badgePadX');

        const lblH = document.getElementById('lblHeight');
        const lblW = document.getElementById('lblWidth');
        const lblS = document.getElementById('lblScale');

        if (badgeH) badgeH.textContent = h + 'px';
        if (badgeW) badgeW.textContent = w + 'px';
        if (badgeS) badgeS.textContent = s + '%';
        if (badgePy) badgePy.textContent = py + 'px';
        if (badgePx) badgePx.textContent = px + 'px';

        if (lblH) lblH.textContent = h + 'px';
        if (lblW) lblW.textContent = w + 'px';
        if (lblS) lblS.textContent = s + '%';

        const wrapper = document.getElementById('logoWrapper');
        const img = document.getElementById('logoPreviewImg');
        const simBrandText = document.getElementById('simBrandText');

        if (wrapper) {
            wrapper.style.height = h + 'px';
            wrapper.style.maxHeight = h + 'px';
            wrapper.style.maxWidth = w + 'px';
            wrapper.style.padding = `${py}px ${px}px`;
        }
        if (img) {
            img.style.transform = `scale(${s / 100})`;
        }
        if (simBrandText) {
            simBrandText.style.display = showText ? '' : 'none';
        }
    }

    function resetLogoSliders() {
        const slH = document.getElementById('sliderLogoHeight');
        const slW = document.getElementById('sliderLogoWidth');
        const slS = document.getElementById('sliderLogoScale');
        const slPy = document.getElementById('sliderLogoPadY');
        const slPx = document.getElementById('sliderLogoPadX');
        const chkText = document.getElementById('chkShowBrandText');

        if (slH) slH.value = 52;
        if (slW) slW.value = 220;
        if (slS) slS.value = 100;
        if (slPy) slPy.value = 2;
        if (slPx) slPx.value = 0;
        if (chkText) chkText.checked = true;

        updateLogoDimensions();
        touchField(slH);
    }

    function addMenuItemPreset(label, route, url, icon, badge) {
        window.headerMenuItemsData.push({
            id: String(Date.now()),
            label: label,
            route: route,
            url: url,
            icon: icon,
            active: route ? `${route.replace('.index', '')}.*` : '',
            is_active: true,
            target: '_self',
            badge: badge
        });
        renderMenuTable();
    }

    function addCustomMenuItem() {
        window.headerMenuItemsData.push({
            id: String(Date.now()),
            label: 'নতুন লিংক',
            route: '',
            url: '/custom-url',
            icon: 'link',
            active: '',
            is_active: true,
            target: '_self',
            badge: ''
        });
        renderMenuTable();
    }

    function resetMenuToDefaults() {
        SwalConfirm({
            title: 'শুরুর অবস্থায় ফিরবেন?',
            text: 'হেডারের মেনু শুরুর তালিকায় ফিরবে।',
            icon: 'question',
            confirmButtonText: '<i class="fa-solid fa-rotate me-1"></i> হ্যাঁ, ফেরান',
            confirmButtonColor: '#0284c7',
            cancelButtonText: 'বাতিল'
        }).then(function(result) {
            if (result.isConfirmed) {
                window.headerMenuItemsData = JSON.parse(JSON.stringify(defaultMenuItems));
                renderMenuTable();
            }
        });
    }

    function syncMenuJson() {
        const input = document.getElementById('header_menu_items');
        if (input) {
            input.value = JSON.stringify(window.headerMenuItemsData);
            if (window.stTouch) window.stTouch();
        }
    }

    function escapeHtml(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ══════════════════════════════════════════════════════════════════
    // HERO SLIDES & CAROUSEL MANAGER JAVASCRIPT ENGINE
    // ══════════════════════════════════════════════════════════════════
    const defaultHeroSlides = [
        {
            id: '1',
            badge: 'বইমেলা বিশেষ ছাড়',
            badge_color: 'bg-warning text-dark',
            title: 'জ্ঞানের আলোয় উদ্ভাসিত হোক প্রতিটি মন',
            subtitle: 'আইডিয়া প্রকাশনীর সকল নতুন ও জনপ্রিয় বইয়ে পাচ্ছেন আকর্ষণীয় মূল্যছাড়।',
            btn_text: 'বই কিনুন',
            btn_url: '/books',
            btn_icon: 'fa-solid fa-cart-shopping',
            btn_class: 'btn-light text-primary',
            icon: 'fa-solid fa-book-open-reader',
            image_url: '',
            bg_gradient: 'linear-gradient(135deg, #003366 0%, #0066cc 100%)',
            is_active: true
        },
        {
            id: '2',
            badge: 'আইডিয়াপত্র ও ব্লগ',
            badge_color: 'bg-warning text-dark',
            title: 'আইডিয়াপত্র — মুক্তচিন্তা, সাহিত্য ও ব্লগ',
            subtitle: 'সমকালীন গল্প, কবিতা, প্রবন্ধ ও মুক্তচিন্তার ডিজিটাল প্রকাশনা ও নিবন্ধ।',
            btn_text: 'আইডিয়াপত্র পড়ুন',
            btn_url: '/blog',
            btn_icon: 'fa-solid fa-pen-nib',
            btn_class: 'btn-warning text-dark',
            icon: 'fa-solid fa-pen-nib',
            image_url: '',
            bg_gradient: 'linear-gradient(135deg, #4a044e 0%, #86198f 100%)',
            is_active: true
        },
        {
            id: '3',
            badge: 'স্মার্ট রিডিং',
            badge_color: 'bg-success text-white',
            title: 'হাজারো ডিজিটাল ই-বুক কালেকশন',
            subtitle: 'স্মার্টফোন বা যেকোনো ডিভাইসে তাৎক্ষণিক পিডিএফ ও ই-পাব ডাউনলোড করে পড়ার সুবিধা।',
            btn_text: 'ই-বুক লাইব্রেরি',
            btn_url: '/ebooks',
            btn_icon: 'fa-solid fa-mobile-screen-button',
            btn_class: 'btn-light text-primary',
            icon: 'fa-solid fa-mobile-screen-button',
            image_url: '',
            bg_gradient: 'linear-gradient(135deg, #064e3b 0%, #059669 100%)',
            is_active: true
        },
        {
            id: '4',
            badge: 'ডিজিটাল সাময়িকী',
            badge_color: 'bg-info text-dark',
            title: 'আইডিয়া ওয়েবজিন ও সাহিত্য সাময়িকী',
            subtitle: 'সাহিত্য, শিল্প ও সংস্কৃতির মাসিক ও বিশেষ সংখ্যাগুলোর ডিজিটাল সংকলন।',
            btn_text: 'সংখ্যাগুলো পড়ুন',
            btn_url: '/webzines',
            btn_icon: 'fa-solid fa-newspaper',
            btn_class: 'btn-warning text-dark',
            icon: 'fa-solid fa-newspaper',
            image_url: '',
            bg_gradient: 'linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%)',
            is_active: true
        },
        {
            id: '5',
            badge: 'লেখক কর্নার',
            badge_color: 'bg-light text-dark',
            title: 'লেখক ডিরেক্টরি ও সাহিত্যিক পরিচিতি',
            subtitle: 'দেশ-বিদেশের খ্যাতনামা ও প্রতিশ্রুতিশীল লেখকদের জীবন ও গ্রন্থাবলী।',
            btn_text: 'লেখক তালিকা দেখুন',
            btn_url: '/authors',
            btn_icon: 'fa-solid fa-user-pen',
            btn_class: 'btn-light text-primary',
            icon: 'fa-solid fa-user-pen',
            image_url: '',
            bg_gradient: 'linear-gradient(135deg, #1e1b4b 0%, #4338ca 100%)',
            is_active: true
        },
        {
            id: '6',
            badge: 'প্রকাশনা সংকলন',
            badge_color: 'bg-danger text-white',
            title: 'প্রকাশক ডিরেক্টরি ও প্রকাশনা সংস্থা',
            subtitle: 'বাংলাদেশের সকল স্বনামধন্য প্রকাশনীর বইয়ের বিশাল সম্ভার এক প্ল্যাটফর্মে।',
            btn_text: 'প্রকাশক তালিকা দেখুন',
            btn_url: '/publishers',
            btn_icon: 'fa-solid fa-building-columns',
            btn_class: 'btn-light text-primary',
            icon: 'fa-solid fa-building-columns',
            image_url: '',
            bg_gradient: 'linear-gradient(135deg, #881337 0%, #e11d48 100%)',
            is_active: true
        }
    ];

    
    if (!Array.isArray(window.heroSlidesData) || window.heroSlidesData.length === 0) {
        window.heroSlidesData = JSON.parse(JSON.stringify(defaultHeroSlides));
    }

    const iconPresets = [
        { icon: 'fa-solid fa-pen-nib', label: 'কলম' },
        { icon: 'fa-solid fa-book-open-reader', label: 'বই ও পাঠক' },
        { icon: 'fa-solid fa-mobile-screen-button', label: 'মোবাইল' },
        { icon: 'fa-solid fa-newspaper', label: 'ম্যাগাজিন' },
        { icon: 'fa-solid fa-user-pen', label: 'লেখক' },
        { icon: 'fa-solid fa-building-columns', label: 'প্রকাশক' },
        { icon: 'fa-solid fa-feather-pointed', label: 'পালক' },
        { icon: 'fa-solid fa-wand-magic-sparkles', label: 'জাদুকাঠি' },
        { icon: 'fa-solid fa-crown', label: 'মুকুট' },
        { icon: 'fa-solid fa-rocket', label: 'রকেট' },
        { icon: 'fa-solid fa-graduation-cap', label: 'শিক্ষা' },
        { icon: 'fa-solid fa-fire', label: 'আগুন' },
    ];

    const gradientPresets = [
        { val: 'linear-gradient(135deg, #003366 0%, #0066cc 100%)', name: 'নীল' },
        { val: 'linear-gradient(135deg, #4a044e 0%, #86198f 100%)', name: 'ম্যাজেন্টা' },
        { val: 'linear-gradient(135deg, #064e3b 0%, #059669 100%)', name: 'সবুজ' },
        { val: 'linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%)', name: 'রাতের নীল' },
        { val: 'linear-gradient(135deg, #1e1b4b 0%, #4338ca 100%)', name: 'বেগুনি' },
        { val: 'linear-gradient(135deg, #881337 0%, #e11d48 100%)', name: 'লাল' },
        { val: 'linear-gradient(135deg, #18181b 0%, #27272a 100%)', name: 'কালো' },
    ];

    function renderHeroSlides() {
        const container = document.getElementById('heroSlidesContainer');
        if (!container) return;
        container.innerHTML = '';

        window.heroSlidesData.forEach((slide, idx) => {
            const card = document.createElement('div');
            card.className = `card border rounded-4 shadow-sm overflow-hidden p-3 p-md-4 transition-all ${slide.is_active ? 'bg-white' : 'bg-light opacity-75'}`;
            
            let iconPresetBtns = iconPresets.map(p => `
                <button type="button" class="btn btn-xs ${slide.icon === p.icon ? 'btn-primary' : 'btn-outline-secondary'} rounded-pill px-2.5 py-1" onclick="updateHeroSlideField(${idx}, 'icon', '${p.icon}')">
                    <i class="${p.icon} me-1"></i>${p.label}
                </button>
            `).join('');

            let gradientPresetBtns = gradientPresets.map(g => `
                <button type="button" class="btn btn-xs ${slide.bg_gradient === g.val ? 'btn-primary' : 'btn-outline-secondary'} rounded-pill px-2.5 py-1" onclick="updateHeroSlideField(${idx}, 'bg_gradient', '${g.val}')">
                    ${g.name}
                </button>
            `).join('');

            card.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-dark text-white rounded-pill px-2.5 py-1">স্লাইড ${(idx + 1).toLocaleString('bn-BD')}</span>
                        <strong class="text-dark fs-6">${escapeHtml(slide.title || 'শিরোনাম নেই')}</strong>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-outline-info btn-xs rounded-pill px-2.5" onclick="renderLiveSlideSimulator(${idx})" title="প্রিভিউ">
                            <i class="fa-solid fa-eye me-1"></i>প্রিভিউ
                        </button>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" ${slide.is_active ? 'checked' : ''} aria-label="স্লাইড চালু" onchange="toggleHeroSlideActive(${idx})" title="চালু">
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary btn-xs" onclick="moveHeroSlide(${idx}, -1)" ${idx === 0 ? 'disabled' : ''} title="ওপরে" aria-label="ওপরে"><i class="fa-solid fa-arrow-up"></i></button>
                            <button type="button" class="btn btn-outline-secondary btn-xs" onclick="moveHeroSlide(${idx}, 1)" ${idx === window.heroSlidesData.length - 1 ? 'disabled' : ''} title="নিচে" aria-label="নিচে"><i class="fa-solid fa-arrow-down"></i></button>
                            <button type="button" class="btn btn-outline-danger btn-xs" onclick="deleteHeroSlide(${idx})" title="মুছুন" aria-label="মুছুন"><i class="fa-solid fa-trash"></i></button>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-7">
                        <div class="mb-2.5">
                            <label for="hs_${idx}_title" class="form-label small fw-bold text-dark mb-1">শিরোনাম</label>
                            <input id="hs_${idx}_title" type="text" class="form-control rounded-3" value="${escapeHtml(slide.title || '')}" oninput="updateHeroSlideField(${idx}, 'title', this.value)">
                        </div>
                        <div class="mb-2.5">
                            <label for="hs_${idx}_subtitle" class="form-label small fw-bold text-dark mb-1">উপশিরোনাম</label>
                            <textarea id="hs_${idx}_subtitle" class="form-control rounded-3" rows="2" oninput="updateHeroSlideField(${idx}, 'subtitle', this.value)">${escapeHtml(slide.subtitle || '')}</textarea>
                        </div>
                        <div class="row g-2 mb-2.5">
                            <div class="col-md-6">
                                <label for="hs_${idx}_badge" class="form-label small fw-bold text-dark mb-1">ব্যাজ</label>
                                <input id="hs_${idx}_badge" type="text" class="form-control form-control-sm rounded-3" value="${escapeHtml(slide.badge || '')}" oninput="updateHeroSlideField(${idx}, 'badge', this.value)">
                            </div>
                            <div class="col-md-6">
                                <label for="hs_${idx}_badge_color" class="form-label small fw-bold text-dark mb-1">ব্যাজের রং</label>
                                <select id="hs_${idx}_badge_color" class="form-select form-select-sm rounded-3" onchange="updateHeroSlideField(${idx}, 'badge_color', this.value)">
                                    <option value="bg-warning text-dark" ${slide.badge_color === 'bg-warning text-dark' ? 'selected' : ''}>সোনালি</option>
                                    <option value="bg-info text-dark" ${slide.badge_color === 'bg-info text-dark' ? 'selected' : ''}>আকাশি</option>
                                    <option value="bg-success text-white" ${slide.badge_color === 'bg-success text-white' ? 'selected' : ''}>সবুজ</option>
                                    <option value="bg-danger text-white" ${slide.badge_color === 'bg-danger text-white' ? 'selected' : ''}>লাল</option>
                                    <option value="bg-primary text-white" ${slide.badge_color === 'bg-primary text-white' ? 'selected' : ''}>নীল</option>
                                    <option value="bg-light text-dark" ${slide.badge_color === 'bg-light text-dark' ? 'selected' : ''}>সাদা</option>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label for="hs_${idx}_btn_text" class="form-label small fw-bold text-dark mb-1">বাটনের লেখা</label>
                                <input id="hs_${idx}_btn_text" type="text" class="form-control form-control-sm rounded-3" value="${escapeHtml(slide.btn_text || '')}" oninput="updateHeroSlideField(${idx}, 'btn_text', this.value)">
                            </div>
                            <div class="col-md-4">
                                <label for="hs_${idx}_btn_url" class="form-label small fw-bold text-dark mb-1">বাটনের লিংক</label>
                                <input id="hs_${idx}_btn_url" type="text" class="form-control form-control-sm rounded-3" value="${escapeHtml(slide.btn_url || '')}" oninput="updateHeroSlideField(${idx}, 'btn_url', this.value)">
                            </div>
                            <div class="col-md-4">
                                <label for="hs_${idx}_btn_icon" class="form-label small fw-bold text-dark mb-1">বাটনের আইকন</label>
                                <input id="hs_${idx}_btn_icon" type="text" class="form-control form-control-sm rounded-3" value="${escapeHtml(slide.btn_icon || 'fa-solid fa-arrow-right')}" oninput="updateHeroSlideField(${idx}, 'btn_icon', this.value)">
                            </div>
                        </div>
                    </div>

                    <div class="col-md-5">
                        <!-- Modern Exclusive Icon Selector -->
                        <div class="p-3 bg-light rounded-4 border mb-3">
                            <div class="form-label small fw-bold text-dark mb-1 d-flex align-items-center justify-content-between">
                                <span><i class="fa-solid fa-wand-magic-sparkles text-primary me-1"></i>আইকন</span>
                                <span class="badge bg-white text-primary border"><i class="${slide.icon || 'fa-solid fa-book'} me-1"></i>প্রিভিউ</span>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                ${iconPresetBtns}
                            </div>
                            <input type="text" class="form-control form-control-sm rounded-3 mb-2" placeholder="আইকনের ক্লাস" value="${escapeHtml(slide.icon || '')}" aria-label="স্লাইডের আইকন" oninput="updateHeroSlideField(${idx}, 'icon', this.value)">
                            <div class="small text-muted mb-1">নিজের ছবির লিংক (থাকলে)</div>
                            <input type="text" class="form-control form-control-sm rounded-3" value="${escapeHtml(slide.image_url || '')}" aria-label="নিজের ছবির লিংক" oninput="updateHeroSlideField(${idx}, 'image_url', this.value)">
                        </div>

                        <!-- Gradient Style Selector -->
                        <div class="p-3 bg-light rounded-4 border">
                            <div class="form-label small fw-bold text-dark mb-1 d-flex align-items-center justify-content-between">
                                <span><i class="fa-solid fa-palette text-info me-1"></i>পটভূমির রং</span>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                ${gradientPresetBtns}
                            </div>
                            <input type="text" class="form-control form-control-sm rounded-3 font-monospace" style="font-size: 11px;" value="${escapeHtml(slide.bg_gradient || '')}" aria-label="পটভূমির রং" oninput="updateHeroSlideField(${idx}, 'bg_gradient', this.value)">
                        </div>
                    </div>
                </div>
            `;
            container.appendChild(card);
        });

        renderLiveSlideSimulator(0);
        syncHeroSlidesJson();
    }

    function renderLiveSlideSimulator(slideIndex = 0) {
        const slide = window.heroSlidesData[slideIndex] || window.heroSlidesData[0];
        if (!slide) return;

        const simBox = document.getElementById('liveHeroSlideSimulator');
        const badgeEl = document.getElementById('simSlideBadge');
        const titleEl = document.getElementById('simSlideTitle');
        const subtitleEl = document.getElementById('simSlideSubtitle');
        const btnTextEl = document.getElementById('simSlideBtnText');
        const btnIconEl = document.getElementById('simSlideBtnIcon');
        const iconEl = document.getElementById('simSlideIcon');
        const countBadge = document.getElementById('liveSlideCountBadge');

        if (simBox) simBox.style.background = slide.bg_gradient || 'linear-gradient(135deg, #003366 0%, #0066cc 100%)';
        if (badgeEl) {
            badgeEl.textContent = slide.badge || 'অফার';
            badgeEl.className = `badge ${slide.badge_color || 'bg-warning text-dark'} fw-bold px-3 py-1 mb-2 rounded-pill shadow-sm small`;
        }
        if (titleEl) titleEl.textContent = slide.title || '';
        if (subtitleEl) subtitleEl.textContent = slide.subtitle || '';
        if (btnTextEl) btnTextEl.textContent = slide.btn_text || 'দেখুন';
        if (btnIconEl) btnIconEl.className = slide.btn_icon || 'fa-solid fa-arrow-right';
        if (iconEl) iconEl.className = `${slide.icon || 'fa-solid fa-book-open-reader'} text-white`;

        const activeCount = window.heroSlidesData.filter(s => s.is_active).length;
        if (countBadge) countBadge.textContent = activeCount.toLocaleString('bn-BD') + 'টি চালু';
    }

    function updateHeroSlideField(index, field, value) {
        if (!window.heroSlidesData[index]) return;
        window.heroSlidesData[index][field] = value;
        renderLiveSlideSimulator(index);
        syncHeroSlidesJson();
    }

    function toggleHeroSlideActive(index) {
        if (!window.heroSlidesData[index]) return;
        window.heroSlidesData[index].is_active = !window.heroSlidesData[index].is_active;
        renderHeroSlides();
    }

    function moveHeroSlide(index, direction) {
        const targetIndex = index + direction;
        if (targetIndex < 0 || targetIndex >= window.heroSlidesData.length) return;
        const temp = window.heroSlidesData[index];
        window.heroSlidesData[index] = window.heroSlidesData[targetIndex];
        window.heroSlidesData[targetIndex] = temp;
        renderHeroSlides();
    }

    function deleteHeroSlide(index) {
        if (window.heroSlidesData.length <= 1) {
            Swal.fire({ title: 'মোছা যাবে না', text: 'অন্তত একটি স্লাইড থাকতে হবে।', icon: 'warning' });
            return;
        }
        SwalConfirm({
            title: 'স্লাইডটি মুছবেন?',
            text: `"${window.heroSlidesData[index]?.title || 'এটি'}" মুছে যাবে।`,
            icon: 'warning',
            confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i> হ্যাঁ, মুছুন',
            confirmButtonColor: '#ef4444',
            cancelButtonText: 'বাতিল'
        }).then(function(result) {
            if (result.isConfirmed) {
                window.heroSlidesData.splice(index, 1);
                renderHeroSlides();
            }
        });
    }

    function addHeroSlidePreset(type) {
        let newSlide = null;
        if (type === 'bookshop') {
            newSlide = {
                id: String(Date.now()),
                badge: 'বইমেলা বিশেষ ছাড়',
                badge_color: 'bg-warning text-dark',
                title: 'জ্ঞানের আলোয় উদ্ভাসিত হোক প্রতিটি মন',
                subtitle: 'আইডিয়া প্রকাশনীর সকল নতুন ও জনপ্রিয় বইয়ে পাচ্ছেন আকর্ষণীয় মূল্যছাড়।',
                btn_text: 'বই কিনুন',
                btn_url: '/books',
                btn_icon: 'fa-solid fa-cart-shopping',
                btn_class: 'btn-light text-primary',
                icon: 'fa-solid fa-book-open-reader',
                image_url: '',
                bg_gradient: 'linear-gradient(135deg, #003366 0%, #0066cc 100%)',
                is_active: true
            };
        } else if (type === 'ideapatra') {
            newSlide = {
                id: String(Date.now()),
                badge: 'আইডিয়াপত্র ও ব্লগ',
                badge_color: 'bg-warning text-dark',
                title: 'আইডিয়াপত্র — মুক্তচিন্তা, সাহিত্য ও ব্লগ',
                subtitle: 'সমকালীন গল্প, কবিতা, প্রবন্ধ ও মুক্তচিন্তার ডিজিটাল প্রকাশনা ও নিবন্ধ।',
                btn_text: 'আইডিয়াপত্র পড়ুন',
                btn_url: '/blog',
                btn_icon: 'fa-solid fa-pen-nib',
                btn_class: 'btn-warning text-dark',
                icon: 'fa-solid fa-pen-nib',
                image_url: '',
                bg_gradient: 'linear-gradient(135deg, #4a044e 0%, #86198f 100%)',
                is_active: true
            };
        } else if (type === 'ebook') {
            newSlide = {
                id: String(Date.now()),
                badge: 'স্মার্ট রিডিং',
                badge_color: 'bg-success text-white',
                title: 'হাজারো ডিজিটাল ই-বুক কালেকশন',
                subtitle: 'স্মার্টফোন বা যেকোনো ডিভাইসে তাৎক্ষণিক পিডিএফ ও ই-পাব ডাউনলোড করে পড়ার সুবিধা।',
                btn_text: 'ই-বুক লাইব্রেরি',
                btn_url: '/ebooks',
                btn_icon: 'fa-solid fa-mobile-screen-button',
                btn_class: 'btn-light text-primary',
                icon: 'fa-solid fa-mobile-screen-button',
                image_url: '',
                bg_gradient: 'linear-gradient(135deg, #064e3b 0%, #059669 100%)',
                is_active: true
            };
        } else if (type === 'webzine') {
            newSlide = {
                id: String(Date.now()),
                badge: 'ডিজিটাল সাময়িকী',
                badge_color: 'bg-info text-dark',
                title: 'আইডিয়া ওয়েবজিন ও সাহিত্য সাময়িকী',
                subtitle: 'সাহিত্য, শিল্প ও সংস্কৃতির মাসিক ও বিশেষ সংখ্যাগুলোর ডিজিটাল সংকলন।',
                btn_text: 'সংখ্যাগুলো পড়ুন',
                btn_url: '/webzines',
                btn_icon: 'fa-solid fa-newspaper',
                btn_class: 'btn-warning text-dark',
                icon: 'fa-solid fa-newspaper',
                image_url: '',
                bg_gradient: 'linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%)',
                is_active: true
            };
        } else if (type === 'authors') {
            newSlide = {
                id: String(Date.now()),
                badge: 'লেখক কর্নার',
                badge_color: 'bg-light text-dark',
                title: 'লেখক ডিরেক্টরি ও সাহিত্যিক পরিচিতি',
                subtitle: 'দেশ-বিদেশের খ্যাতনামা ও প্রতিশ্রুতিশীল লেখকদের জীবন ও গ্রন্থাবলী।',
                btn_text: 'লেখক তালিকা দেখুন',
                btn_url: '/authors',
                btn_icon: 'fa-solid fa-user-pen',
                btn_class: 'btn-light text-primary',
                icon: 'fa-solid fa-user-pen',
                image_url: '',
                bg_gradient: 'linear-gradient(135deg, #1e1b4b 0%, #4338ca 100%)',
                is_active: true
            };
        } else if (type === 'publishers') {
            newSlide = {
                id: String(Date.now()),
                badge: 'প্রকাশনা সংকলন',
                badge_color: 'bg-danger text-white',
                title: 'প্রকাশক ডিরেক্টরি ও প্রকাশনা সংস্থা',
                subtitle: 'বাংলাদেশের সকল স্বনামধন্য প্রকাশনীর বইয়ের বিশাল সম্ভার এক প্ল্যাটফর্মে।',
                btn_text: 'প্রকাশক তালিকা দেখুন',
                btn_url: '/publishers',
                btn_icon: 'fa-solid fa-building-columns',
                btn_class: 'btn-light text-primary',
                icon: 'fa-solid fa-building-columns',
                image_url: '',
                bg_gradient: 'linear-gradient(135deg, #881337 0%, #e11d48 100%)',
                is_active: true
            };
        }

        if (newSlide) {
            window.heroSlidesData.push(newSlide);
            renderHeroSlides();
        }
    }

    function addNewHeroSlide() {
        addHeroSlidePreset('bookshop');
    }

    function resetHeroSlidesToDefaults() {
        SwalConfirm({
            title: 'শুরুর অবস্থায় ফিরবেন?',
            text: 'এখনকার স্লাইডের জায়গায় শুরুর ৬টি স্লাইড বসবে।',
            icon: 'question',
            confirmButtonText: '<i class="fa-solid fa-rotate me-1"></i> হ্যাঁ, ফেরান',
            confirmButtonColor: '#0284c7',
            cancelButtonText: 'বাতিল'
        }).then(function(result) {
            if (result.isConfirmed) {
                window.heroSlidesData = JSON.parse(JSON.stringify(defaultHeroSlides));
                renderHeroSlides();
            }
        });
    }

    function syncHeroSlidesJson() {
        const input = document.getElementById('home_hero_slides');
        if (input) {
            input.value = JSON.stringify(window.heroSlidesData);
            if (window.stTouch) window.stTouch();
        }
    }

    // Auto-restore Active Tab from URL Hash & Init Menu/Slide Tables
    document.addEventListener('DOMContentLoaded', function () {
        renderHeroSlides();
        renderMenuTable();

        const form = document.getElementById('systemSettingsForm');
        if (form) {
            form.addEventListener('submit', function () {
                syncHeroSlidesJson();
                syncMenuJson();
            });
        }

        const hash = window.location.hash;
        if (hash) {
            const targetBtn = document.querySelector(`button[data-bs-target="${hash}"]`);
            if (targetBtn) {
                const tab = new bootstrap.Tab(targetBtn);
                tab.show();
            }
        }

        document.querySelectorAll('button[data-bs-toggle="pill"]').forEach(btn => {
            btn.addEventListener('shown.bs.tab', function (e) {
                const target = e.target.getAttribute('data-bs-target');
                if (target) {
                    history.replaceState(null, null, target);
                }
            });
        });
    });

    function addBoardMemberRow() {
        const container = document.getElementById('boardMembersContainer');
        if (!container) return;
        const row = document.createElement('div');
        row.className = 'd-flex align-items-center gap-2 board-row animate__animated animate__fadeIn';
        row.innerHTML = `
            <input type="text" name="board_role[]" maxlength="80" aria-label="সদস্যের পদ" class="form-control form-control-sm rounded-3" placeholder="পদ" style="flex: 1;">
            <input type="text" name="board_name[]" maxlength="120" aria-label="সদস্যের নাম" class="form-control form-control-sm rounded-3" placeholder="নাম" style="flex: 1.2;">
            <button type="button" class="btn btn-outline-danger btn-sm rounded-3 px-2" aria-label="সদস্য বাদ দিন" onclick="this.closest('.board-row').remove()"><i class="fa-solid fa-trash"></i></button>
        `;
        container.appendChild(row);
    }

    function onDesignerAuthorChange(selectElem) {
        const selectedOpt = selectElem.options[selectElem.selectedIndex];
        if (selectedOpt && selectedOpt.value) {
            const name = selectedOpt.getAttribute('data-name');
            const slug = selectedOpt.getAttribute('data-slug');
            if (name) document.getElementById('inputDesignerName').value = name;
            if (slug) document.getElementById('inputDesignerSlug').value = slug;
            document.getElementById('inputDesignerUrl').value = '';
        }
        updateDesignerPreview();
    }

    function updateDesignerPreview() {
        const isShown = document.getElementById('chkShowDesignerCredit')?.checked;
        const authorSelect = document.getElementById('designerAuthorSelect');
        const selectedOpt = authorSelect ? authorSelect.options[authorSelect.selectedIndex] : null;
        const optName = selectedOpt && selectedOpt.value ? selectedOpt.getAttribute('data-name') : '';
        const optSlug = selectedOpt && selectedOpt.value ? selectedOpt.getAttribute('data-slug') : '';

        const customName = document.getElementById('inputDesignerName')?.value?.trim();
        const customSlug = document.getElementById('inputDesignerSlug')?.value?.trim();
        const customUrl = document.getElementById('inputDesignerUrl')?.value?.trim();

        let finalName = customName || optName || 'Masud Rana Shakil';
        let finalSlug = customSlug || optSlug || 'shakil-masud';
        let finalUrl = customUrl || (window.location.origin + '/authors/' + finalSlug);

        const nameElem = document.getElementById('previewDesignerNameText');
        if (nameElem) nameElem.textContent = finalName;

        const urlElem = document.getElementById('previewTargetUrl');
        if (urlElem) urlElem.textContent = 'Link: ' + finalUrl;

        const statusBadge = document.getElementById('designerPreviewStatus');
        const previewLine = document.getElementById('designerPreviewLine');
        if (statusBadge) {
            statusBadge.className = isShown ? 'badge bg-success-subtle text-success' : 'badge bg-secondary-subtle text-muted';
            statusBadge.textContent = isShown ? 'দেখাচ্ছে' : 'লুকানো';
        }
        if (previewLine) {
            previewLine.style.opacity = isShown ? '1' : '0.4';
        }
    }
// Every admin page: confirm boxes, toasts, menu drawer and keyboard shortcuts

// Global SweetAlert2 World-Class Confirmation Helper
    window.SwalConfirm = function(options) {
        if (typeof options === 'string') {
            options = { text: options };
        }
        var isDark = document.body.classList.contains('dark-mode');
        var isDanger = options.icon === 'error' || options.icon === 'danger' || options.isDanger || (options.confirmButtonColor && (options.confirmButtonColor.includes('#dc') || options.confirmButtonColor.includes('#ef'))) || false;
        
        return Swal.fire({
            title: options.title || 'আপনি কি নিশ্চিত?',
            text: options.text || '',
            html: options.html || undefined,
            icon: (options.icon === 'danger' ? 'error' : options.icon) || 'warning',
            showCancelButton: true,
            confirmButtonText: options.confirmButtonText || '<i class="fas fa-check-circle me-1.5"></i> হ্যাঁ, নিশ্চিত করুন',
            cancelButtonText: options.cancelButtonText || '<i class="fas fa-times me-1.5"></i> বাতিল',
            reverseButtons: true,
            focusCancel: options.focusCancel !== undefined ? options.focusCancel : true,
            background: isDark ? '#0f172a' : '#ffffff',
            color: isDark ? '#f8fafc' : '#0f172a',
            backdrop: 'rgba(15, 23, 42, 0.65)',
            customClass: {
                popup: 'swal2-modern-popup rounded-4 shadow-2xl border p-4',
                title: 'fw-bold fs-5 mb-2',
                htmlContainer: 'text-muted small mb-4 lh-base',
                confirmButton: 'btn ' + (isDanger ? 'btn-danger' : 'btn-primary') + ' rounded-pill px-4 py-2 fw-bold mx-1.5 shadow-sm d-inline-flex align-items-center gap-1',
                cancelButton: 'btn btn-outline-secondary rounded-pill px-4 py-2 fw-semibold mx-1.5 shadow-2xs d-inline-flex align-items-center gap-1'
            },
            buttonsStyling: false
        });
    };

    // Global SweetAlert2 Toast Helper
    window.SwalToast = function(type, message) {
        var isDark = document.body.classList.contains('dark-mode');
        var Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3500,
            timerProgressBar: true,
            background: isDark ? '#1e293b' : '#ffffff',
            color: isDark ? '#f8fafc' : '#1e293b',
            didOpen: function(toast) {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
        });
        Toast.fire({
            icon: type || 'success',
            title: message
        });
    };

    // Non-blocking replacement for alert(): a toast whose colour follows the message.
    // Pages call it as (window.adminNotice || alert)(msg) so print pages without this layout still work.
    window.adminNotice = function (message, kind) {
        var text = String(message == null ? '' : message);
        if (!window.Swal || !window.SwalToast) { return window.alert(text); }
        var type = kind ? kind : /সফল|হয়েছে|কপি|সেভ|success|saved|copied|done/i.test(text) ? 'success'
                 : /ত্রুটি|ব্যর্থ|ভুল|পারেনি|error|failed|invalid/i.test(text) ? 'error' : 'warning';
        window.SwalToast(type, text);
    };

    // Automatic SweetAlert2 Form & Button Confirmation Interceptor
    document.addEventListener('submit', function(e) {
        var form = e.target;
        if (!form) return;

        // 1. If form has data-confirm attribute
        if (form.dataset && form.dataset.confirm && !form.dataset.confirmed) {
            e.preventDefault();
            e.stopImmediatePropagation();
            SwalConfirm({
                title: form.dataset.confirmTitle || 'নিশ্চিতকরণ প্রয়োজন',
                text: form.dataset.confirm,
                icon: form.dataset.confirmIcon || 'warning',
                confirmButtonText: form.dataset.confirmBtn || '<i class="fas fa-check-circle me-1"></i> হ্যাঁ, নিশ্চিত করুন',
                cancelButtonText: form.dataset.cancelBtn || '<i class="fas fa-times me-1"></i> বাতিল'
            }).then(function(result) {
                if (result.isConfirmed) {
                    form.dataset.confirmed = 'true';
                    var submitter = e.submitter || null;
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit(submitter);
                    } else {
                        form.submit();
                    }
                    setTimeout(function() { delete form.dataset.confirmed; }, 500);
                }
            });
            return;
        }

        // 2. Intercept legacy inline onsubmit="return confirm(...)"
        var onsubmitAttr = form.getAttribute('onsubmit');
        if (onsubmitAttr && onsubmitAttr.includes('confirm(') && !form.dataset.confirmed) {
            e.preventDefault();
            e.stopImmediatePropagation();
            
            // Extract the confirm message from inside confirm('...') or confirm("...")
            var match = onsubmitAttr.match(/confirm\(\s*['"`](.*?)['"`]\s*\)/);
            var confirmMsg = match ? match[1].replace(/\\u([0-9a-f]{4})/gi, function(_, h) { return String.fromCharCode(parseInt(h, 16)); }).replace(/\\'/g, "'").replace(/\\"/g, '"') : 'আপনি কি নিশ্চিত?';
            
            SwalConfirm({
                title: form.dataset.confirmTitle || 'নিশ্চিতকরণ প্রয়োজন',
                text: confirmMsg,
                icon: form.dataset.confirmIcon || 'warning',
                confirmButtonText: form.dataset.confirmBtn || '<i class="fas fa-check-circle me-1"></i> হ্যাঁ, নিশ্চিত করুন',
                cancelButtonText: '<i class="fas fa-times me-1"></i> বাতিল'
            }).then(function(result) {
                if (result.isConfirmed) {
                    form.dataset.confirmed = 'true';
                    var submitter = e.submitter || null;
                    var origConfirm = window.confirm;
                    window.confirm = function() { return true; };
                    try {
                        if (typeof form.requestSubmit === 'function') {
                            form.requestSubmit(submitter);
                        } else {
                            form.submit();
                        }
                    } finally {
                        window.confirm = origConfirm;
                        setTimeout(function() { delete form.dataset.confirmed; }, 500);
                    }
                }
            });
        }
    }, true);

    // Intercept legacy inline onclick="return confirm(...)" on buttons/links
    document.addEventListener('click', function(e) {
        var trigger = e.target.closest('[onclick*="confirm("], [data-confirm]');
        if (!trigger || trigger.tagName === 'FORM' || trigger.dataset.confirmed) return;   // a form asks when it is sent, not at every click in it

        var onclickAttr = trigger.getAttribute('onclick');
        var confirmMsg = trigger.dataset.confirm;

        if (!confirmMsg && onclickAttr && onclickAttr.includes('confirm(')) {
            var match = onclickAttr.match(/confirm\(\s*['"`](.*?)['"`]\s*\)/);
            confirmMsg = match ? match[1].replace(/\\u([0-9a-f]{4})/gi, function(_, h) { return String.fromCharCode(parseInt(h, 16)); }).replace(/\\'/g, "'").replace(/\\"/g, '"') : 'আপনি কি নিশ্চিত?';
        }

        if (confirmMsg) {
            e.preventDefault();
            e.stopImmediatePropagation();

            var form = trigger.closest('form');
            var isLink = trigger.tagName.toLowerCase() === 'a';

            SwalConfirm({
                title: trigger.dataset.confirmTitle || 'নিশ্চিতকরণ প্রয়োজন',
                text: confirmMsg,
                icon: trigger.dataset.confirmIcon || 'warning',
                confirmButtonText: trigger.dataset.confirmBtn || '<i class="fas fa-check-circle me-1"></i> হ্যাঁ, নিশ্চিত করুন',
                cancelButtonText: '<i class="fas fa-times me-1"></i> বাতিল'
            }).then(function(result) {
                if (result.isConfirmed) {
                    trigger.dataset.confirmed = 'true';
                    if (form && (trigger.type === 'submit' || (trigger.tagName.toLowerCase() === 'button' && !trigger.getAttribute('type')))) {
                        form.dataset.confirmed = 'true';
                        var origConfirm = window.confirm;
                        window.confirm = function() { return true; };
                        try {
                            if (typeof form.requestSubmit === 'function') {
                                form.requestSubmit(trigger);
                            } else {
                                if (trigger.name) {
                                    var hiddenInput = document.createElement('input');
                                    hiddenInput.type = 'hidden';
                                    hiddenInput.name = trigger.name;
                                    hiddenInput.value = trigger.value || '';
                                    form.appendChild(hiddenInput);
                                }
                                form.submit();
                            }
                        } finally {
                            window.confirm = origConfirm;
                            setTimeout(function() {
                                delete trigger.dataset.confirmed;
                                delete form.dataset.confirmed;
                            }, 500);
                        }
                    } else if (isLink && trigger.href && (!onclickAttr || !onclickAttr.replace(/return\s+confirm\([^)]*\)\s*;?/g, '').trim())) {
                        window.location.href = trigger.href;
                    } else {
                        var origConfirmBtn = window.confirm;
                        window.confirm = function() { return true; };
                        try {
                            trigger.click();
                        } finally {
                            window.confirm = origConfirmBtn;
                            setTimeout(function() { delete trigger.dataset.confirmed; }, 500);
                        }
                    }
                }
            });
        }
    }, true);

    // World-Class Sidebar, Touch Gestures & Dark Mode Controller
    (function () {
        var body = document.body;
        var MINI_KEY = 'adm-side-mini';

        var dynBrand = localStorage.getItem('adm-dynamic-brand');
        var dynBrand2 = localStorage.getItem('adm-dynamic-brand2');
        if (dynBrand) document.documentElement.style.setProperty('--brand', dynBrand);
        if (dynBrand2) document.documentElement.style.setProperty('--brand-2', dynBrand2);

        function isMobile() {
            return window.matchMedia('(max-width: 991.98px)').matches;
        }

        function closeMobileSidebar() {
            if (!body.classList.contains('side-open')) return;
            body.classList.remove('side-open');
            holdPage(false);
        }

        function openMobileSidebar() {
            if (body.classList.contains('side-open')) return;
            body.classList.add('side-open');
            window.dispatchEvent(new Event('side-open'));
            holdPage(true);
        }

        // while the phone menu is open the page behind it takes no key or tap, and the cursor comes back afterwards
        function holdPage(on) {
            var page = document.querySelector('.adm-main'), close = document.querySelector('.adm-side__close');
            if (on) openMobileSidebar.from = document.activeElement;
            page.inert = on;
            document.querySelectorAll('[data-side-toggle]').forEach(function (b) { b.setAttribute('aria-expanded', String(on)); });
            if (on && close) close.focus({ preventScroll: true });
            else if (!on && openMobileSidebar.from && openMobileSidebar.from.focus) openMobileSidebar.from.focus({ preventScroll: true });
        }

        function toggleSidebar() {
            if (isMobile()) {
                if (body.classList.contains('side-open')) closeMobileSidebar(); else openMobileSidebar();
            } else {
                body.classList.add('side-anim');   // the width glides only when the button is pressed
                clearTimeout(toggleSidebar.t);
                toggleSidebar.t = setTimeout(function () { body.classList.remove('side-anim'); }, 320);
                body.classList.toggle('side-mini');
                localStorage.setItem(MINI_KEY, body.classList.contains('side-mini') ? '1' : '0');
            }
            setTimeout(function() {
                window.dispatchEvent(new Event('resize'));
            }, 300);
        }

        // Delegated Click & Tap Handlers for Sidebar (Mobile & Desktop)
        document.addEventListener('click', function (e) {
            var toggleBtn = e.target.closest('[data-side-toggle]');
            if (toggleBtn) {
                e.preventDefault();
                toggleSidebar();
                return;
            }

            var closeBtn = e.target.closest('[data-side-close]');
            if (closeBtn) {
                e.preventDefault();
                closeMobileSidebar();
                return;
            }

            // Auto-close mobile drawer when any link in sidebar is tapped
            if (isMobile() && body.classList.contains('side-open')) {
                var navLink = e.target.closest('.adm-nav__link, .adm-side__fav-chip');
                if (navLink && !navLink.getAttribute('target')) {
                    closeMobileSidebar();
                    return;
                }

                // If tapped outside sidebar while open
                var isInsideSidebar = e.target.closest('.adm-side');
                if (!isInsideSidebar) {
                    closeMobileSidebar();
                }
            }
        });

        // Escape key closes mobile sidebar
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeMobileSidebar();
            }
        });

        // ── Mobile Touch Gestures (Swipe to Open / Swipe to Close) ──
        var touchStartX = 0;
        var touchStartY = 0;
        var touchEndX = 0;
        var touchEndY = 0;
        var isEdgeSwipe = false;

        document.addEventListener('touchstart', function(e) {
            if (!isMobile()) return;
            var touch = e.touches[0];
            touchStartX = touch.clientX;
            touchStartY = touch.clientY;
            touchEndX = touch.clientX;
            touchEndY = touch.clientY;
            // Detect if swipe starts from the left edge (within 35px)
            isEdgeSwipe = (touchStartX <= 35 && !body.classList.contains('side-open'));
        }, { passive: true });

        document.addEventListener('touchmove', function(e) {
            if (!isMobile()) return;
            var touch = e.touches[0];
            touchEndX = touch.clientX;
            touchEndY = touch.clientY;
        }, { passive: true });

        document.addEventListener('touchend', function(e) {
            if (!isMobile()) return;
            var deltaX = touchEndX - touchStartX;
            var deltaY = touchEndY - touchStartY;

            // Ensure horizontal swipe is dominant (not vertical scrolling)
            if (Math.abs(deltaX) > Math.abs(deltaY) * 1.5) {
                // Swipe Right from edge -> Open Sidebar
                if (isEdgeSwipe && deltaX > 50) {
                    openMobileSidebar();
                }
                // Swipe Left anywhere when open -> Close Sidebar
                else if (body.classList.contains('side-open') && deltaX < -50) {
                    closeMobileSidebar();
                }
            }
            isEdgeSwipe = false;
        }, { passive: true });

        // Clean up classes on desktop/mobile viewport resizing
        window.addEventListener('resize', function() {
            if (!isMobile() && body.classList.contains('side-open')) {
                body.classList.remove('side-open');
            }
        });

        // Smart Backspace / Alt+ArrowLeft Navigation for Admin Dashboards
        document.addEventListener('keydown', function(e) {
            var activeEl = document.activeElement;
            if (!activeEl) return;
            var tag = activeEl.tagName ? activeEl.tagName.toLowerCase() : '';
            var isInput = tag === 'input' || tag === 'textarea' || tag === 'select' || 
                          activeEl.isContentEditable || 
                          activeEl.classList.contains('ql-editor') || 
                          activeEl.classList.contains('ck-editor__editable') || 
                          activeEl.getAttribute('contenteditable') === 'true' ||
                          activeEl.closest('.ql-editor, .ck-editor, .note-editor, [contenteditable="true"]');
            
            // If user is not typing in a form field or editor
            if (!isInput) {
                // Only navigate back on explicit Alt + ArrowLeft (never hijack standalone Backspace)
                if (e.altKey && e.key === 'ArrowLeft') {
                    if (window.history.length > 1 && document.referrer && document.referrer.indexOf(window.location.host) !== -1) {
                        e.preventDefault();
                        window.history.back();
                    } else if (window.location.pathname !== '/admin' && window.location.pathname !== '/admin/dashboard') {
                        e.preventDefault();
                        window.location.href = '/admin/dashboard';
                    }
                }
            }
        });
    })();

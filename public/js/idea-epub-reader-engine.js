/**
 * E-book reader (EPUB and PDF). Used by the book's page (/ebooks/…/read) and by the offline shelf (/my-ebooks).
 * The text comes from a copy kept in the browser when there is one, else from the site (js/ebook-vault.js).
 */

class IdeaEpubReader {
    constructor(config) {
        this.config = Object.assign({
            ticket: null,          // {url, key} of the scrambled file
            source: null,          // a book already opened from the browser's own storage
            version: '',
            initialAt: 0,
            canPrint: false,
            printPages: 20,
            offline: false,
            ebookId: 0,
            ebookTitle: '',
            authorName: '',
            csrfToken: '',
            progressEndpoint: '',
            initialCfi: null,
            initialPage: 1,
            initialBookmarks: [],
            openMark: '',          // open at this bookmark
            userId: 0,
            initialHighlights: [],
            isSample: false,
            watermarkText: 'আইডিয়া প্রকাশন • সর্বস্বত্ব সংরক্ষিত'
        }, config);

        // Core State
        this.book = null;
        this.rendition = null;
        this.currentCfi = null;
        this.currentLocation = 1;
        this.totalLocations = 100;
        this.currentFlow = localStorage.getItem('idea_reader_flow') || 'paginated'; // 'paginated' or 'scrolled-doc'
        this.currentSpread = localStorage.getItem('idea_reader_spread') || 'none'; // 'none' (1 page) or 'always' (2 page)
        this.theme = localStorage.getItem('idea_reader_theme') || 'light';
        this.fontFamily = localStorage.getItem('idea_reader_font') || 'Kalpurush';
        this.fontSize = parseInt(localStorage.getItem('idea_reader_font_size_' + this.config.ebookId) || '100');
        this.lineHeight = parseFloat(localStorage.getItem('idea_reader_line_height') || '1.85');
        this.textAlign = localStorage.getItem('idea_reader_text_align') || 'justify';
        this.marginPadding = localStorage.getItem('idea_reader_margin') || 'normal';

        // Reading Timer & Stats
        this.readingStartTime = Date.now();
        this.readingSecondsElapsed = 0;
        this.wordsPerMinute = 160;

        // Data collections
        this.bookmarks = [];                   // js/ebook-bookmarks.js
        this.highlights = Array.isArray(this.config.initialHighlights) ? [...this.config.initialHighlights] : [];
        // read at the last place known, whichever is newer: the site's or this browser's
        const kept = this.keptPlace();
        if (kept && kept.at > (this.config.initialAt || 0)) {
            this.config.initialCfi = kept.cfi || this.config.initialCfi;
            this.config.initialPage = kept.page || this.config.initialPage;
        }
        this.syncOn = !!this.config.progressEndpoint;
        this._progressTimer = null;
        this._pendingProgress = null;
        this._hlTimer = null;
        // save the last position when the reader is closed or hidden
        const flush = () => this.flushProgress(true);
        window.addEventListener('pagehide', flush);
        document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') flush(); });

        // Active Selection State
        this.activeSelection = null;
        this.activeSelectionRange = null;
        this.activeSelectionCfi = null;

        // Init
        this.initDOMReferences();
        this.bindEvents();
        this.initBookmarks();
        this.applyTheme(this.theme);
        this.startReadingTimer();
    }

    initDOMReferences() {
        this.dom = {
            loader: document.getElementById('reader-loader'),
            loaderTitle: document.getElementById('loader-title'),
            loaderSubtitle: document.getElementById('loader-subtitle'),
            wrapper: document.getElementById('epub-viewer-wrapper'),
            viewer: document.getElementById('epub-viewer'),
            watermarkOverlay: document.getElementById('watermarkOverlay'),
            prevBtn: document.getElementById('nav-prev'),
            nextBtn: document.getElementById('nav-next'),
            scrubber: document.getElementById('page-scrubber'),
            currentPageNum: document.getElementById('current-page-num'),
            totalPagesNum: document.getElementById('total-pages-num'),
            progressInfo: document.getElementById('progress-info'),
            readingTimer: document.getElementById('reading-timer-display'),
            fontScaleDisplay: document.getElementById('font-scale-display'),
            fullscreenBtn: document.getElementById('btn-fullscreen'),
            zenBtn: document.getElementById('btn-zen-mode'),
            tocDrawer: document.getElementById('toc-drawer'),
            tocList: document.getElementById('toc-list'),
            searchDrawer: document.getElementById('search-drawer'),
            searchInput: document.getElementById('inbook-search-input'),
            searchBtn: document.getElementById('inbook-search-btn'),
            searchStatus: document.getElementById('search-status'),
            searchResultsList: document.getElementById('search-results-list'),
            bookmarksDrawer: document.getElementById('bookmarks-drawer'),
            bookmarksList: document.getElementById('bookmarks-list'),
            highlightsDrawer: document.getElementById('highlights-drawer'),
            highlightsList: document.getElementById('highlights-list'),
            settingsDrawer: document.getElementById('settings-drawer'),
            menuDrawer: document.getElementById('menu-drawer'),
            highlightToolbar: document.getElementById('highlight-toolbar'),
            drmToast: document.getElementById('drm-toast'),
            noteModalEl: document.getElementById('noteModal'),
            jumpModalEl: document.getElementById('goToPageModal'),
            jumpInput: document.getElementById('jump-page-input'),
            btnDoJump: document.getElementById('btn-do-jump')
        };
    }

    bindEvents() {
        const d = this.dom;

        // Navigation
        if (d.prevBtn) d.prevBtn.addEventListener('click', () => this.prevPage());
        if (d.nextBtn) d.nextBtn.addEventListener('click', () => this.nextPage());

        // Keyboard Shortcuts
        document.addEventListener('keydown', (e) => this.handleKeyboardShortcuts(e));

        // Fullscreen
        if (d.fullscreenBtn) d.fullscreenBtn.addEventListener('click', () => this.toggleFullscreen());

        // Zen Mode
        if (d.zenBtn) d.zenBtn.addEventListener('click', () => this.toggleZenMode());

        // Spread Mode Choices inside Settings Drawer
        document.querySelectorAll('.btn-spread-choice').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const choice = e.currentTarget.getAttribute('data-spread');
                this.setSpreadMode(choice === 'always');
            });
        });

        // Flow Mode Choices inside Settings Drawer
        document.querySelectorAll('.btn-flow-choice').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const choice = e.currentTarget.getAttribute('data-flow');
                this.setFlowMode(choice);
            });
        });

        // Font Size Zoom
        const fontInc = document.getElementById('btn-font-inc');
        const fontDec = document.getElementById('btn-font-dec');
        if (fontInc) fontInc.addEventListener('click', () => this.adjustFontSize(10));
        if (fontDec) fontDec.addEventListener('click', () => this.adjustFontSize(-10));

        const drawerFontInc = document.getElementById('drawer-font-inc');
        const drawerFontDec = document.getElementById('drawer-font-dec');
        if (drawerFontInc) drawerFontInc.addEventListener('click', () => this.adjustFontSize(10));
        if (drawerFontDec) drawerFontDec.addEventListener('click', () => this.adjustFontSize(-10));
        this.showScale(this.fontSize);

        // Theme Switchers
        ['light', 'sepia', 'dark', 'sand', 'mint'].forEach(themeName => {
            const btn = document.getElementById('theme-' + themeName);
            if (btn) btn.addEventListener('click', () => this.applyTheme(themeName));
        });

        // Theme Card Options inside Settings Drawer
        document.querySelectorAll('.theme-card-option').forEach(card => {
            card.addEventListener('click', (e) => {
                const themeName = e.currentTarget.getAttribute('data-theme');
                if (themeName) this.applyTheme(themeName);
            });
        });

        // Font Family Select
        const fontSelect = document.getElementById('select-font-family');
        if (fontSelect) {
            fontSelect.value = this.fontFamily;
            fontSelect.addEventListener('change', (e) => this.applyFontFamily(e.target.value));
        }

        // Line Height Select
        const lineSelect = document.getElementById('select-line-height');
        if (lineSelect) {
            lineSelect.value = this.lineHeight;
            lineSelect.addEventListener('change', (e) => this.applyLineHeight(parseFloat(e.target.value)));
        }

        // Margins Select
        const marginSelect = document.getElementById('select-margins');
        if (marginSelect) {
            marginSelect.value = this.marginPadding;
            marginSelect.addEventListener('change', (e) => this.applyMargin(e.target.value));
        }

        // Text Alignment Radios
        document.querySelectorAll('input[name="text-align-option"]').forEach(radio => {
            if (radio.value === this.textAlign) radio.checked = true;
            radio.addEventListener('change', (e) => this.applyTextAlign(e.target.value));
        });

        // Drawer Toggles
        this.bindDrawerToggle('btn-toggle-toc', 'btn-close-toc', d.tocDrawer);
        this.bindDrawerToggle('btn-toggle-search', 'btn-close-search', d.searchDrawer, () => {
            setTimeout(() => d.searchInput?.focus(), 200);
        });
        this.bindDrawerToggle('btn-toggle-bookmarks', 'btn-close-bookmarks', d.bookmarksDrawer);
        this.bindDrawerToggle('btn-toggle-highlights', 'btn-close-highlights', d.highlightsDrawer);
        this.bindDrawerToggle('btn-toggle-settings', 'btn-close-settings', d.settingsDrawer);
        this.bindDrawerToggle('btn-toggle-menu', 'btn-close-menu', d.menuDrawer);
        document.querySelectorAll('[data-press]').forEach(b => b.addEventListener('click', () => document.getElementById(b.dataset.press)?.click()));
        ['btn-toggle-audiobook', 'btn-open-jump-modal', 'btn-fullscreen'].forEach(id => document.getElementById(id)?.addEventListener('click', () => this.closeAllDrawers()));
        // a tap on the book closes an open drawer
        document.querySelector('.reader-main')?.addEventListener('click', (e) => { if (!e.target.closest('.reader-drawer')) this.closeAllDrawers(); });
        this.bindPrint();

        // Search
        if (d.searchBtn) d.searchBtn.addEventListener('click', () => this.performSearch());
        if (d.searchInput) d.searchInput.addEventListener('keyup', (e) => {
            if (e.key === 'Enter') this.performSearch();
        });

        // Scrubber
        if (d.scrubber) {
            d.scrubber.addEventListener('change', (e) => {
                this.jumpToPage(parseInt(e.target.value));
            });
        }

        // Go To Page Jump Modal
        const btnOpenJump = document.getElementById('btn-open-jump-modal');
        if (btnOpenJump && d.jumpModalEl) {
            const jumpModal = bootstrap.Modal.getOrCreateInstance(d.jumpModalEl);
            btnOpenJump.addEventListener('click', () => {
                if (d.jumpInput) d.jumpInput.value = this.currentLocation;
                jumpModal.show();
                setTimeout(() => d.jumpInput?.focus(), 300);
            });
            if (d.btnDoJump) {
                d.btnDoJump.addEventListener('click', () => {
                    const pVal = parseInt(d.jumpInput?.value);
                    if (pVal && pVal > 0) {
                        this.jumpToPage(pVal);
                        jumpModal.hide();
                    }
                });
            }
            if (d.jumpInput) {
                d.jumpInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') d.btnDoJump?.click();
                });
            }
        }

        d.highlightToolbar?.addEventListener('pointerdown', (e) => e.preventDefault());

        // Highlight Palette Action
        document.querySelectorAll('.hl-color-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const color = e.target.getAttribute('data-color') || '#fef08a';
                this.createHighlight(color);
            });
        });

        // Highlight Note Add Button
        const hlNoteBtn = document.getElementById('hl-note-btn');
        if (hlNoteBtn) {
            hlNoteBtn.addEventListener('click', () => {
                this.openNoteModalForSelection();
            });
        }

        // Highlight Remove Button
        const hlRemoveBtn = document.getElementById('hl-remove-btn');
        if (hlRemoveBtn) {
            hlRemoveBtn.addEventListener('click', () => {
                this.removeHighlightAtSelection();
            });
        }

        // DRM Handlers
        document.addEventListener('copy', (e) => {
            e.preventDefault();
            this.showDrmToast('কপিরাইট সুরক্ষার স্বার্থে টেক্সট কপি করা বন্ধ রাখা হয়েছে।');
        });
        document.addEventListener('cut', (e) => e.preventDefault());
        document.addEventListener('contextmenu', (e) => {
            if (!e.target.closest('#highlight-toolbar')) {
                e.preventDefault();
            }
        });
    }

    bindDrawerToggle(btnOpenId, btnCloseId, drawerEl, onOpen) {
        const btnOpen = document.getElementById(btnOpenId);
        const btnClose = document.getElementById(btnCloseId);
        if (btnOpen && drawerEl) {
            btnOpen.setAttribute('aria-expanded', 'false');
            btnOpen.setAttribute('aria-controls', drawerEl.id);
            btnOpen.addEventListener('click', () => {
                const isOpen = drawerEl.classList.contains('open');
                this.closeAllDrawers();
                if (!isOpen) {
                    drawerEl.classList.add('open');
                    btnOpen.setAttribute('aria-expanded', 'true');
                    this._opener = btnOpen;
                    if (btnClose) setTimeout(() => btnClose.focus({ preventScroll: true }), 60);
                    if (typeof onOpen === 'function') onOpen();
                }
            });
        }
        if (btnClose && drawerEl) {
            btnClose.addEventListener('click', () => { this.closeAllDrawers(); this._opener?.focus(); });
        }
    }

    closeAllDrawers() {
        document.querySelectorAll('.reader-drawer').forEach(d => d.classList.remove('open'));
        document.querySelectorAll('[aria-expanded="true"][aria-controls$="-drawer"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
    }

    showDrmToast(msg) {
        const toast = this.dom.drmToast;
        if (toast) {
            toast.textContent = msg || 'আইডিয়া প্রকাশন: সর্বস্বত্ব সংরক্ষিত। অনুমতি ছাড়া অনুলিপি নিষিদ্ধ।';
            const bar = document.getElementById('bm-bar');
            toast.style.bottom = bar && !bar.hidden ? '132px' : '';          // above the bar with the button
            toast.style.display = 'block';
            clearTimeout(this._toast);
            this._toast = setTimeout(() => { toast.style.display = 'none'; }, 2600);
        }
    }

    // =========================================================================
    // Core Engine Streaming & Init
    // =========================================================================
    start() {
        const v = window.IdeaVault, c = this.config;
        const step = (n) => { if (this.dom.loaderSubtitle) this.dom.loaderSubtitle.textContent = 'বই আসছে ' + IdeaEpubReader.bn(n) + '%'; };
        const fromSite = () => v.fetchBook(c.ticket, step);
        const get = c.source ? Promise.resolve(c.source)
            // the copy kept here saves data; an old copy (new file on the site) does not count
            : v.has(c.isSample ? 0 : c.ebookId).then(b => b && b.version === c.version ? v.read(c.ebookId).then(r => r.data).catch(fromSite) : fromSite());

        return get.then(buffer => {
            c.source = null;
            const b = new Uint8Array(buffer.slice(0, 4));
            const kind = b[0] === 0x50 && b[1] === 0x4B ? 'epub' : (b[0] === 0x25 && b[1] === 0x50 && b[2] === 0x44 && b[3] === 0x46 ? 'pdf' : '');
            if (!kind) throw new Error('বইয়ের ফাইলটি অসম্পূর্ণ।');
            document.body.dataset.reader = kind;
            document.querySelectorAll('[data-epub-only]').forEach(n => { if (kind === 'pdf') n.classList.add('d-none'); });
            if (kind === 'pdf') return this.initPdfEngine(buffer);
            return this.initEpubEngine(buffer);
        }).catch(err => this.fail(err));
    }

    /** Say what went wrong instead of leaving a blank page. */
    fail(err) {
        console.error('Reader:', err);
        const box = this.dom.loader;
        if (!box) return;
        const text = err && err.name === 'TypeError' ? 'ইন্টারনেট সংযোগ পাওয়া যাচ্ছে না। অফলাইনে রাখা বই “অফলাইন তাক”-এ আছে।' : (err && err.message) || 'বইটি খোলা যায়নি।';
        box.style.display = '';
        box.innerHTML = '<i class="fa-solid fa-circle-exclamation reader-fail" aria-hidden="true"></i><h2 class="h5 fw-bold">বইটি খোলা যায়নি</h2><p></p><div class="d-flex flex-wrap justify-content-center gap-2"><button type="button" class="reader-btn reader-btn-primary">আবার চেষ্টা করুন</button><a class="reader-btn" href="/my-ebooks">অফলাইন তাক</a></div>';
        box.querySelector('p').textContent = text;
        box.querySelector('button').addEventListener('click', () => location.reload());
    }

    static bn(v) { return String(v == null ? '' : v).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]); }

    keptPlace() {
        try {
            const p = JSON.parse(localStorage.getItem('idea_place_' + this.config.ebookId) || 'null');
            if (p || this.config.initialCfi) return p;
            const id = this.config.ebookId, cfi = localStorage.getItem('idea_ebook_last_cfi_' + id), page = +localStorage.getItem('idea_pdf_page_' + id);   // saved by the earlier reader
            return cfi || page ? { cfi: cfi, page: page || 1, at: 1 } : null;
        } catch (e) { return null; }
    }

    showScale(n) {
        [this.dom.fontScaleDisplay, document.getElementById('drawer-font-scale-display')].forEach(el => { if (el) el.textContent = IdeaEpubReader.bn(n) + '%'; });
    }
    initEpubEngine(buffer) {
        try {
            this.book = ePub(buffer);
            window.book = this.book;

            // Manage container spread class
            if (this.dom.wrapper) {
                if (this.currentSpread === 'always') this.dom.wrapper.classList.add('dual-spread-active');
                else this.dom.wrapper.classList.remove('dual-spread-active');
            }

            this.rendition = this.book.renderTo("epub-viewer", {
                width: "100%",
                height: "100%",
                spread: this.currentSpread,
                flow: this.currentFlow,
                manager: "default",
                // space between pages = left + right page margin (epub.js splits it); see applyMargin()
                gap: this.pageGap(),
                // scripts inside an uploaded book must never run with the reader's session
                allowScriptedContent: false
            });
            window.rendition = this.rendition;

            // Register dynamic typography and hooks inside contents
            this.registerContentHooks();

            // Display initial position
            const startCfi = this.config.initialCfi || undefined;

            this.rendition.display(startCfi).then(() => {
                if (this.dom.loader) this.dom.loader.style.display = 'none';
                this.applyTheme(this.theme);
                this.updateTypographyInViewer();
                this.restoreHighlights();
                this.updateSpreadButtonsUI();
                this.updateFlowButtonsUI();
                this.openMarked();
            }).catch(() => this.rendition.display().then(() => { if (this.dom.loader) this.dom.loader.style.display = 'none'; }).catch(e => this.fail(e)));

            // the place is followed from the first page turn; page numbers join when they have been counted
            this.rendition.on('relocated', (location) => this.handleRelocation(location));

            // Generate Locations for Scrubber & Navigation
            this.book.ready.then(() => {
                // counting pages of a long book takes seconds: kept for the next time
                const key = 'idea_ebook_pages_' + this.config.ebookId + '_' + (this.config.version || '0');
                let known = null;
                try { known = this.config.isSample ? null : localStorage.getItem(key); } catch (e) {}
                const counted = known ? Promise.resolve(this.book.locations.load(known)) : this.book.locations.generate(800);
                return this._counting = counted.then(() => {
                    this._counted = true;
                    try { if (!known && !this.config.isSample) localStorage.setItem(key, this.book.locations.save()); } catch (e) {}
                    this.totalLocations = this.book.locations.length() || 1;
                    if (this.dom.scrubber) this.dom.scrubber.max = this.totalLocations;
                    if (this._at) this.handleRelocation(this._at);
                    this.pagesCounted();
                });
            }).catch(e => this.fail(e));

            // Load Table of Contents
            this.loadTableOfContents();

            // Populate Highlights Drawer
            this.renderHighlightsList();

            // Global window resize listener to maintain exact column calculations
            window.addEventListener('resize', () => {
                if (this.rendition) {
                    this.rendition.resize();
                }
            });

        } catch (e) {
            this.fail(e);
        }
    }

    registerContentHooks() {
        this.rendition.hooks.content.register((contents) => {
            try {
                const doc = contents.document;
                const head = doc.head;
                if (!head) return;

                // 1. The chosen web font (Kalpurush is ours and comes with the CSS below)
                this.injectFontLink(doc);

                // 2. Symbol / icon fonts (Wingdings, Symbol, icon fonts) keep the book's own font: in a text font
                //    their characters are empty boxes. Added after the reading font so it wins.
                setTimeout(() => this.keepSymbolFonts(doc), 0);

                // 3. Inject Reader Dynamic Stylesheet with exact pixel column alignment
                const style = doc.createElement('style');
                style.id = 'idea-reader-injected-style';
                style.textContent = this.generateIframeCSS();
                head.appendChild(style);

                // Re-sync layout when webfonts finish loading
                if (doc.fonts && doc.fonts.ready) {
                    doc.fonts.ready.then(() => {
                        if (this.rendition) {
                            this.rendition.resize();
                        }
                    });
                }

                // DRM Protection inside iframe
                doc.addEventListener('contextmenu', e => e.preventDefault());
                doc.addEventListener('copy', (e) => {
                    e.preventDefault();
                    this.showDrmToast('কপিরাইট সুরক্ষার স্বার্থে টেক্সট কপি করা বন্ধ রাখা হয়েছে।');
                });
                doc.addEventListener('cut', e => e.preventDefault());
                doc.addEventListener('keydown', (e) => {
                    this.handleKeyboardShortcuts(e);
                });

                // Text Selection & Highlight Toolbar Placement
                const picked = () => {
                    if (document.querySelector('.modal.show')) return;       // writing a note about this selection
                    const sel = contents.window.getSelection();
                    if (sel && !sel.isCollapsed && sel.toString().trim().length > 0) {
                        const range = sel.getRangeAt(0);
                        const rect = range.getBoundingClientRect();
                        this.activeSelection = sel.toString().trim();
                        this.activeSelectionRange = range;
                        this.activeSelectionCfi = contents.cfiFromRange(range);

                        if (this.dom.highlightToolbar) {
                            // the selection is measured inside the book's frame, the toolbar sits in the page around it
                            const bar = this.dom.highlightToolbar, frame = contents.window.frameElement.getBoundingClientRect(), box = bar.offsetParent ? bar.offsetParent.getBoundingClientRect() : document.querySelector('.reader-main').getBoundingClientRect();
                            bar.style.display = 'flex';
                            const top = frame.top + rect.top - box.top, w = bar.offsetWidth;
                            bar.style.top = (top > 60 ? top - 52 : Math.min(box.height - 56, frame.top + rect.bottom - box.top + 10)) + 'px';
                            bar.style.left = Math.max(8, Math.min(box.width - w - 8, frame.left + rect.left + rect.width / 2 - box.left - w / 2)) + 'px';
                        }
                    } else {
                        if (this.dom.highlightToolbar) this.dom.highlightToolbar.style.display = 'none';
                        this.activeSelection = null;
                        this.activeSelectionRange = null;
                        this.activeSelectionCfi = null;
                    }
                };
                doc.addEventListener('mouseup', picked);
                // phones select with handles, without a mouse event
                let pickT = null;
                doc.addEventListener('selectionchange', () => { clearTimeout(pickT); pickT = setTimeout(picked, 350); });
                doc.addEventListener('click', () => this.closeAllDrawers());

                // Mobile Touch Swipe Navigation
                let touchStartX = 0, touchStartY = 0;
                doc.addEventListener('touchstart', (e) => {
                    touchStartX = e.changedTouches[0].screenX;
                    touchStartY = e.changedTouches[0].screenY;
                }, { passive: true });

                doc.addEventListener('touchend', (e) => {
                    const touchEndX = e.changedTouches[0].screenX;
                    const touchEndY = e.changedTouches[0].screenY;
                    const diffX = touchEndX - touchStartX;
                    const diffY = touchEndY - touchStartY;

                    const sel = contents.window.getSelection();
                    if (sel && !sel.isCollapsed) return;                   // choosing words, not turning the page
                    if (this.currentFlow === 'paginated' && Math.abs(diffX) > Math.abs(diffY) * 1.5 && Math.abs(diffX) > 45) {
                        if (diffX < 0) this.nextPage();
                        else this.prevPage();
                    }
                }, { passive: true });

            } catch (err) {
                console.warn("Hook notice:", err);
            }
        });
    }

    /** Space between two pages in px: becomes the left and right margin of every page. */
    pageGap() {
        const w = (this.dom && this.dom.wrapper ? this.dom.wrapper.clientWidth : window.innerWidth) || 800;
        const base = { narrow: 24, normal: 48, wide: 96 }[this.marginPadding] || 48;
        return w < 600 ? Math.round(base * 0.6) : base;
    }

    /** Re-apply symbol fonts the book asks for (rules in its stylesheets and inline styles). */
    keepSymbolFonts(doc) {
        try {
            const SYM = /wingdings|webdings|dingbat|zapf|(^|[\s,"'])symbol|icofont|font\s*awesome|fontawesome|material icons|bootstrap-icons/i;
            const rules = [];
            Array.from(doc.styleSheets || []).forEach(sheet => {
                let list;
                try { list = sheet.cssRules; } catch (e) { return; }
                Array.from(list || []).forEach(r => {
                    if (r.selectorText && r.style && r.style.fontFamily && SYM.test(r.style.fontFamily)) {
                        rules.push(r.selectorText + ' { font-family: ' + r.style.fontFamily + ' !important; }');
                    }
                });
            });
            doc.querySelectorAll('[style*="font-family"]').forEach(el => {
                const ff = el.style.fontFamily;
                if (ff && SYM.test(ff)) el.style.setProperty('font-family', ff, 'important');
            });
            if (!rules.length) return;
            let st = doc.getElementById('idea-reader-symbol-fonts');
            if (!st) { st = doc.createElement('style'); st.id = 'idea-reader-symbol-fonts'; doc.head.appendChild(st); }
            st.textContent = rules.join('\n');
        } catch (e) { /* never block reading */ }
    }

    /** Google font stylesheet for the font picked in settings (none for Kalpurush). */
    injectFontLink(doc) {
        const google = {
            'Hind Siliguri': 'Hind+Siliguri:wght@400;600;700', 'Tiro Bangla': 'Tiro+Bangla:ital@0;1',
            'Noto Serif Bengali': 'Noto+Serif+Bengali:wght@400;600;700', 'Inter': 'Inter:wght@400;600;700',
            'Merriweather': 'Merriweather:ital,wght@0,400;0,700;1,400'
        }[this.fontFamily];
        const old = doc.getElementById('idea-reader-font-link');
        if (old) old.remove();
        if (!google) return;
        const link = doc.createElement('link');
        link.id = 'idea-reader-font-link';
        link.rel = 'stylesheet';
        if (navigator.onLine === false) return;      // without a connection the book uses Kalpurush
        link.href = 'https://fonts.googleapis.com/css2?family=' + google + '&display=swap';
        doc.head.appendChild(link);
    }

    generateIframeCSS() {
        const origin = window.location.origin;
        const fam = `'${this.fontFamily}', 'Kalpurush', 'Noto Sans Bengali', 'Hind Siliguri', sans-serif`;
        return `
            @font-face {
                font-family: 'Kalpurush';
                src: url('${origin}/fonts/kalpurush/kalpurush.woff2') format('woff2'),
                     url('${origin}/fonts/kalpurush/kalpurush.ttf') format('truetype');
                font-weight: 100 900;
                font-style: normal;
                font-display: swap;
            }
            /* the book's own (often obfuscated, unloadable) fonts are replaced for reading */
            body, body * { font-family: ${fam} !important; }
            body { line-height: ${this.lineHeight} !important; text-align: ${this.textAlign}; }
            p, li, blockquote, dd {
                line-height: ${this.lineHeight} !important;
                text-align: ${this.textAlign === 'justify' ? 'justify' : 'start'} !important;
                -webkit-hyphens: none !important;
                hyphens: none !important;
                overflow-wrap: normal !important;
                word-break: normal !important;
            }
            p { margin-top: 0 !important; margin-bottom: .75em !important; }
            h1, h2, h3, h4, h5, h6 { line-height: 1.4 !important; text-align: center; break-after: avoid; }
            /* Desktop-publishing exports (InDesign, Word) fix boxes in pixels; on a phone page they must shrink */
            body div, body section, body figure, body table { max-width: 100% !important; box-sizing: border-box !important; }
            /* a fixed-height box around a picture shrinks with the picture; small drawn shapes (logos) keep their layout */
            body div:has(> img), body div:has(> svg), body div:has(> figure) { height: auto !important; }
            img, svg, video { max-width: 100% !important; max-height: 95vh !important; height: auto !important; object-fit: contain; break-inside: avoid; }
            pre, code { white-space: pre-wrap !important; }
            table { width: auto !important; }
            a { color: inherit; }
            ::selection {
                background: rgba(254, 240, 138, 0.6);
                color: inherit;
            }
            @media print {
                body { display: none !important; }
            }
        `;
    }

    updateTypographyInViewer() {
        if (!this.rendition) return;
        const contents = [].concat(this.rendition.getContents() || []);
        contents.forEach(c => {
            const style = c.document?.getElementById('idea-reader-injected-style');
            if (style) {
                style.textContent = this.generateIframeCSS();
            }
        });
        contents.forEach(c => { if (c.document) this.injectFontLink(c.document); });
        this.rendition.themes.fontSize(this.fontSize + "%");
        setTimeout(() => {
            if (this.rendition) this.rendition.resize();
        }, 50);
    }

    handleRelocation(location) {
        if (!location || !location.start) return;
        this._at = location;
        this.currentCfi = location.start.cfi;
        this.markHere();
        if (!this._counted) {
            this.keepPlace(null, null);
            return;
        }
        try {
            const page = this.pageShown(location);
            const percent = location.atEnd ? 100 : Math.floor((page - 1) / this.totalLocations * 100);
            this.currentLocation = page;
            if (this.dom.scrubber && !this.dom.scrubber.matches(':active')) this.dom.scrubber.value = page;
            this.showPage(page, this.totalLocations, percent);
            this.keepPlace(page, percent);
        } catch (err) {
            console.warn('Relocation:', err);
        }
    }

    showPage(page, total, percent) {
        const bn = IdeaEpubReader.bn;
        if (this.dom.progressInfo) this.dom.progressInfo.textContent = `পৃষ্ঠা ${bn(page)} / ${bn(total)} (${bn(percent)}%)`;
    }

    /** Remember the place here at once, and on the site a little later. */
    keepPlace(page, percent) {
        if (this.config.isSample) return;
        const place = { cfi: this.currentCfi, page: page || this.currentLocation, percent: percent, at: Date.now() };
        try { localStorage.setItem('idea_place_' + this.config.ebookId, JSON.stringify(place)); } catch (e) {}
        if (percent === null) return;
        window.IdeaVault.note(this.config.ebookId, { place: place });
        if (!this.syncOn) return;
        this._pendingProgress = { action: 'progress', last_read_page: place.page, progress_percent: percent, cfi: this.currentCfi, at: place.at };
        clearTimeout(this._progressTimer);
        this._progressTimer = setTimeout(() => this.flushProgress(false), 3000);
    }

    flushProgress(leaving) {
        if (!this._pendingProgress) return;
        const body = this._pendingProgress;
        this._pendingProgress = null;
        clearTimeout(this._progressTimer);
        this.postAction(body, leaving);
    }

    /** POST to the reader endpoint; what cannot be sent now is kept in the browser and sent later.
     *  Resolves with the reply, or {queued: kept here?, login: must sign in again?}. */
    postAction(payload, keepalive = false) {
        if (!this.syncOn) return Promise.resolve(null);
        const later = (login) => window.IdeaVault.queue(this.config.ebookId, payload, this.config.userId).then(ok => ({ queued: ok, login: login === true }), () => ({ queued: false }));
        if (this.config.offline || navigator.onLine === false) {
            return later().then(r => { if (navigator.onLine !== false && !keepalive) window.IdeaVault.sync(); return r; });
        }
        return fetch(this.config.progressEndpoint, {
            method: 'POST',
            keepalive: !!keepalive,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.config.csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload)
        }).then(r => r.ok ? r.json() : ([401, 419, 429].includes(r.status) || r.status >= 500 ? later(r.status < 420) : r.json().catch(() => null))).catch(() => later());
    }
    static esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    saveHighlights() {
        try { localStorage.setItem('idea_ebook_highlights_' + this.config.ebookId, JSON.stringify(this.highlights)); } catch (e) {}
        window.IdeaVault.note(this.config.ebookId, { highlights: this.highlights });
        if (!this.syncOn) return;
        clearTimeout(this._hlTimer);
        this._hlTimer = setTimeout(() => {
            this.postAction({ action: 'highlights', merge: !!this.config.offline, removed: this.config.offline ? (this._removed || []).slice(-500) : [], highlights: this.highlights.slice(0, 500).map(h => ({ cfi: h.cfi, text: (h.text || '').slice(0, 2000), note: (h.note || '').slice(0, 2000), color: h.color || '#fef08a' })) });
        }, 1200);
    }

    // =========================================================================
    // Page Navigation
    // =========================================================================
    nextPage() {
        if (this.rendition) this.rendition.next();
    }

    prevPage() {
        if (this.rendition) this.rendition.prev();
    }

    jumpToPage(pageNum) {
        if (!this.book || !this.rendition) return;
        if (!this._counted) { this.showDrmToast('পাতা গোনা হচ্ছে, একটু পরে চেষ্টা করুন।'); return; }
        const n = Math.max(1, Math.min(this.totalLocations, parseInt(pageNum, 10) || 1));
        const cfi = this.book.locations.cfiFromLocation(n - 1);      // counted from 0
        if (!cfi || cfi === -1) return;
        this._want = n;
        this.rendition.display(cfi).catch(() => this.showDrmToast('পাতাটি খোলা গেল না।'));
    }

    /** Page number of a place: the last page that begins at or before it. */
    pageOfCfi(cfi) {
        const list = this.book.locations._locations || [];
        let lo = 0, hi = list.length - 1;
        while (lo < hi) { const mid = (lo + hi + 1) >> 1; if (this.cfiCompare(list[mid], cfi) <= 0) lo = mid; else hi = mid - 1; }
        return lo + 1;
    }

    /** Number for the open screen: the page asked for when it is on it, else the first page that begins on it. */
    pageShown(at) {
        const first = this.pageOfCfi(at.start.cfi), last = Math.max(first, this.pageOfCfi(at.end.cfi)), want = this._want;
        if (want && want >= first && want <= last) return want;
        this._want = null;
        return Math.min(this.totalLocations, last > first && first > 1 && this.cfiCompare(this.book.locations.cfiFromLocation(first - 1), at.start.cfi) < 0 ? first + 1 : first);
    }

    openMarked() {
        const b = this.config.openMark && this.bookmarks.find(x => x.id === this.config.openMark);
        if (this.config.openMark && !b) this.showDrmToast('বুকমার্কটি আর নেই।');
        this.config.openMark = '';
        if (b) this.openBookmark(b);
    }
    handleKeyboardShortcuts(e) {
        if (e.ctrlKey || e.metaKey) {
            const k = String(e.key).toLowerCase();
            if (k === 'p') { e.preventDefault(); this.openPrint(); }
            else if (k === 's' || k === 'u') { e.preventDefault(); this.showDrmToast('বইয়ের ফাইল সেভ করা যায় না। নেট ছাড়া পড়তে মেনু থেকে “অফলাইনে রাখুন” চাপুন।'); }
            return;                                    // the browser's own shortcuts stay the browser's
        }
        if (e.altKey || document.querySelector('.modal.show')) return;
        if (document.activeElement && ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) && document.activeElement.type !== 'range') {
            return;
        }
        if (e.key === ' ' && document.activeElement && document.activeElement.closest('button, a')) return;
        if ([' ', 'PageUp', 'PageDown'].includes(e.key)) e.preventDefault();

        switch (e.key) {
            case 'ArrowLeft':
            case 'h':
            case 'PageUp':
                this.prevPage();
                break;
            case 'ArrowRight':
            case 'l':
            case 'PageDown':
            case ' ':
                this.nextPage();
                break;
            case 'f':
            case 'F':
                this.toggleFullscreen();
                break;
            case 'z':
            case 'Z':
                this.toggleZenMode();
                break;
            case 't':
            case 'T':
                document.getElementById('btn-toggle-toc')?.click();
                break;
            case 's':
            case 'S':
                document.getElementById('btn-toggle-search')?.click();
                break;
            case 'm':
            case 'M':
                document.getElementById('btn-toggle-menu')?.click();
                break;
            case 'b':
            case 'B':
                this.toggleBookmark();
                break;
            case '[':
                this.stepBookmark(-1);
                break;
            case ']':
                this.stepBookmark(1);
                break;
            case 'Escape':
                if (document.querySelector('.reader-drawer.open')) this._opener?.focus();
                this.closeAllDrawers();
                if (document.body.classList.contains('zen-mode')) this.toggleZenMode();
                break;
            case '+':
            case '=':
                this.adjustFontSize(10);
                break;
            case '-':
            case '_':
                this.adjustFontSize(-10);
                break;
        }
    }

    // =========================================================================
    // Themes & Typography Controls
    // =========================================================================
    applyTheme(theme) {
        this.theme = theme;
        document.documentElement.setAttribute('data-theme', theme);
        
        // Update quick navbar buttons
        document.querySelectorAll('[id^="theme-"]').forEach(btn => btn.classList.remove('active'));
        const activeBtn = document.getElementById('theme-' + theme);
        if (activeBtn) activeBtn.classList.add('active');

        // Update settings drawer theme cards
        document.querySelectorAll('.theme-card-option').forEach(card => {
            if (card.getAttribute('data-theme') === theme) card.classList.add('active');
            else card.classList.remove('active');
        });

        try { localStorage.setItem('idea_reader_theme', theme); } catch (e) {}

        if (this.rendition) {
            let textColor = '#0f172a', bgColor = '#ffffff';
            if (theme === 'sepia') { textColor = '#3c2a1a'; bgColor = '#fdf6ec'; }
            else if (theme === 'dark') { textColor = '#f3f4f6'; bgColor = '#111827'; }
            else if (theme === 'sand') { textColor = '#586e75'; bgColor = '#fdf6e3'; }
            else if (theme === 'mint') { textColor = '#14532d'; bgColor = '#f0fdf4'; }

            try {
                this.rendition.themes.override('color', textColor);
                this.rendition.themes.override('background', bgColor);
            } catch (e) {}
        }
    }

    applyFontFamily(fontName) {
        this.fontFamily = fontName;
        try { localStorage.setItem('idea_reader_font', fontName); } catch (e) {}
        this.updateTypographyInViewer();
        this.showDrmToast(`ফন্ট পরিবর্তিত হয়েছে: ${fontName}`);
    }

    adjustFontSize(delta) {
        this.fontSize = Math.max(70, Math.min(200, this.fontSize + delta));
        this.showScale(this.fontSize);
        try { localStorage.setItem('idea_reader_font_size_' + this.config.ebookId, this.fontSize); } catch (e) {}
        if (this.rendition) {
            this.rendition.themes.fontSize(this.fontSize + "%");
            setTimeout(() => {
                if (this.rendition) this.rendition.resize();
            }, 50);
        }
    }

    applyLineHeight(lh) {
        this.lineHeight = lh;
        try { localStorage.setItem('idea_reader_line_height', lh); } catch (e) {}
        this.updateTypographyInViewer();
    }

    applyMargin(margin) {
        this.marginPadding = margin;
        try { localStorage.setItem('idea_reader_margin', margin); } catch (e) {}
        // epub.js takes the page gap only when the book is laid out: lay it out again at the same place
        if (this.rendition && this.rendition.settings) {
            const at = this.currentCfi;
            this.rendition.settings.gap = this.pageGap();
            try {
                this.rendition.clear();
                this.rendition.display(at || undefined);
            } catch (e) { location.reload(); }
        }
    }

    applyTextAlign(align) {
        this.textAlign = align;
        try { localStorage.setItem('idea_reader_text_align', align); } catch (e) {}
        this.updateTypographyInViewer();
    }

    updateSpreadButtonsUI() {
        document.querySelectorAll('.btn-spread-choice').forEach(btn => {
            const spreadVal = btn.getAttribute('data-spread');
            if (spreadVal === this.currentSpread) {
                btn.classList.add('btn-primary', 'text-white');
                btn.classList.remove('btn-outline-primary');
            } else {
                btn.classList.remove('btn-primary', 'text-white');
                btn.classList.add('btn-outline-primary');
            }
        });
    }

    setSpreadMode(isSpread) {
        if (!this.rendition) return;
        this.currentSpread = isSpread ? 'always' : 'none';
        try { localStorage.setItem('idea_reader_spread', this.currentSpread); } catch (e) {}
        
        this.rendition.spread(this.currentSpread);
        if (this.dom.wrapper) {
            if (this.currentSpread === 'always') this.dom.wrapper.classList.add('dual-spread-active');
            else this.dom.wrapper.classList.remove('dual-spread-active');
        }
        this.updateSpreadButtonsUI();
        this.showDrmToast(isSpread ? '২ পাতা স্প্রেড মোড সক্রিয়' : '১ পাতা মোড সক্রিয়');
    }

    updateFlowButtonsUI() {
        document.querySelectorAll('.btn-flow-choice').forEach(btn => {
            const flowVal = btn.getAttribute('data-flow');
            if (flowVal === this.currentFlow) {
                btn.classList.add('btn-primary', 'text-white');
                btn.classList.remove('btn-outline-secondary');
            } else {
                btn.classList.remove('btn-primary', 'text-white');
                btn.classList.add('btn-outline-secondary');
            }
        });
    }

    setFlowMode(flowType) {
        if (!this.rendition) return;
        this.currentFlow = flowType;
        try { localStorage.setItem('idea_reader_flow', this.currentFlow); } catch (e) {}

        this.rendition.flow(this.currentFlow);
        this.updateFlowButtonsUI();
        this.showDrmToast(flowType === 'scrolled-doc' ? 'স্ক্রোল মোড সক্রিয়' : 'পৃষ্ঠা মোড সক্রিয়');
    }

    toggleFullscreen() {
        const d = this.dom;
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen().catch(() => {});
            if (d.fullscreenBtn) d.fullscreenBtn.innerHTML = '<i class="fa-solid fa-compress"></i>';
        } else {
            if (document.exitFullscreen) {
                document.exitFullscreen();
                if (d.fullscreenBtn) d.fullscreenBtn.innerHTML = '<i class="fa-solid fa-expand"></i>';
            }
        }
    }

    toggleZenMode() {
        document.body.classList.toggle('zen-mode');
        const isZen = document.body.classList.contains('zen-mode');
        if (isZen) {
            this.closeAllDrawers();
            this.showDrmToast('জেন মোড সক্রিয়: ফুল ফোকাসে পড়ার জন্য টুলবার লুকানো হয়েছে। ফিরে আসতে Esc চাপুন।');
        }
    }

    // =========================================================================
    // Table of Contents
    // =========================================================================
    loadTableOfContents() {
        if (!this.book) return;
        this.book.loaded.navigation.then((toc) => {
            const list = this.dom.tocList;
            if (list && toc && toc.toc && toc.toc.length > 0) {
                list.innerHTML = '';
                const add = (chapter, depth) => {
                    const li = document.createElement('li');
                    li.className = 'drawer-item';
                    const a = document.createElement('a');
                    a.href = chapter.href;
                    a.textContent = (chapter.label || '').trim() || 'অধ্যায়';
                    a.style.paddingInlineStart = (depth * 16) + 'px';
                    a.addEventListener('click', (e) => {
                        e.preventDefault();
                        this.rendition.display(chapter.href);
                        this.closeAllDrawers();
                        document.querySelectorAll('#toc-list a').forEach(el => el.classList.remove('active'));
                        a.classList.add('active');
                    });
                    li.appendChild(a);
                    list.appendChild(li);
                    (chapter.subitems || []).forEach(sub => add(sub, depth + 1));
                };
                toc.toc.forEach(ch => add(ch, 0));
            } else if (list) {
                list.innerHTML = '<li class="p-3 text-center text-muted small">বইটিতে কোনো সূচিপত্র তালিকা পাওয়া যায়নি।</li>';
            }
        });
    }

    // =========================================================================
    // In-Book Search Engine
    // =========================================================================
    async performSearch() {
        const d = this.dom;
        const query = d.searchInput?.value.trim();
        const turn = this._search = (this._search || 0) + 1;         // a newer search replaces this one
        if (!this.book) return;
        if (!query || query.length < 2) {
            if (d.searchStatus) d.searchStatus.textContent = 'অনুগ্রহ করে অন্তত ২ অক্ষরের শব্দ লিখুন';
            return;
        }

        if (d.searchStatus) d.searchStatus.innerHTML = '<span class="spinner-border spinner-border-sm text-primary me-1"></span> বইয়ের ভেতরে অনুসন্ধান করা হচ্ছে...';
        if (d.searchResultsList) d.searchResultsList.innerHTML = '';

        try {
            const results = [];
            const spineItems = this.book.spine.spineItems;

            for (let i = 0; i < spineItems.length; i++) {
                const item = spineItems[i];
                const shown = this.isShown(item.index);
                await item.load(this.book.load.bind(this.book));
                if (turn !== this._search) return;
                const itemResults = item.find(query);
                if (!shown) item.unload();

                if (itemResults && itemResults.length > 0) {
                    results.push(...itemResults);
                }
            }

            if (results.length === 0) {
                if (d.searchStatus) d.searchStatus.textContent = `“${query}” বইয়ে পাওয়া যায়নি।`;
                return;
            }

            if (d.searchStatus) d.searchStatus.textContent = `${IdeaEpubReader.bn(results.length)} জায়গায় পাওয়া গেছে` + (results.length > 50 ? ', প্রথম ৫০টি:' : ':');

            results.slice(0, 50).forEach(res => {
                const li = document.createElement('li');
                li.className = 'drawer-item';
                const div = document.createElement('button');
                div.type = 'button';
                div.className = 'reader-hit';
                // the book's words are text, never markup; the search word may hold signs like ( or *
                const text = String(res.excerpt || ''), at = text.toLowerCase().indexOf(query.toLowerCase()), mark = document.createElement('mark');
                mark.textContent = at < 0 ? '' : text.substr(at, query.length);
                div.append('…' + (at < 0 ? text : text.slice(0, at)), mark, (at < 0 ? '' : text.slice(at + query.length)) + '…');
                div.addEventListener('click', () => {
                    this.rendition.display(res.cfi);
                    this.rendition.annotations.highlight(res.cfi, {}, () => {}, '', { fill: '#fef08a', 'fill-opacity': '0.7' });
                    this.closeAllDrawers();
                });
                li.appendChild(div);
                d.searchResultsList?.appendChild(li);
            });

        } catch (err) {
            console.error("Search error:", err);
            if (d.searchStatus) d.searchStatus.textContent = 'সার্চ করার সময় একটি ত্রুটি ঘটেছে।';
        }
    }

    // =========================================================================
    // 5-Color Highlights & Notes Engine
    // =========================================================================
    createHighlight(color, noteText = '') {
        if (!this.activeSelectionCfi || !this.rendition) return;

        const cfi = this.activeSelectionCfi;
        const text = this.activeSelection || '';

        // Apply to rendition
        this.rendition.annotations.highlight(cfi, {}, () => {}, '', {
            fill: color,
            'fill-opacity': '0.45'
        });

        const newHl = {
            id: 'hl_' + Date.now(),
            cfi: cfi,
            text: text,
            color: color,
            note: noteText,
            page: this.currentLocation,
            created_at: new Date().toLocaleDateString('bn-BD')
        };

        this.highlights.unshift(newHl);
        this.renderHighlightsList();
        this.saveHighlights();

        if (this.dom.highlightToolbar) this.dom.highlightToolbar.style.display = 'none';
        this.showDrmToast('হাইলাইট সংরক্ষিত হয়েছে!');
    }

    restoreHighlights() {
        // signed-in readers: the server's list (same on every device); guests: this browser's
        if (!this.syncOn || this.highlights.length === 0) {
            try {
                const savedHls = JSON.parse(localStorage.getItem('idea_ebook_highlights_' + this.config.ebookId) || 'null');
                if (Array.isArray(savedHls) && savedHls.length) {
                    this.highlights = savedHls;
                    if (this.syncOn) this.saveHighlights();   // first sign-in on this device: keep what was made here
                }
            } catch (e) {}
        }

        if (this.rendition && this.highlights.length > 0) {
            this.highlights.forEach(hl => {
                if (hl.cfi) {
                    this.rendition.annotations.highlight(hl.cfi, {}, () => {}, '', {
                        fill: hl.color || '#fef08a',
                        'fill-opacity': '0.45'
                    });
                }
            });
        }
    }

    renderHighlightsList() {
        const list = this.dom.highlightsList;
        if (!list) return;

        if (this.highlights.length === 0) {
            list.innerHTML = '<li class="p-4 text-center text-muted small">কোনো টেক্সট হাইলাইট করা হয়নি। বই পড়ার সময় যেকোনো লেখা সিলেক্ট করে রঙ পছন্দ করুন।</li>';
            return;
        }

        list.innerHTML = '';
        this.highlights.forEach((hl, idx) => {
            const li = document.createElement('li');
            li.className = 'drawer-item';
            li.innerHTML = `
                <div class="p-1">
                    <div class="small p-2 rounded mb-1.5" style="background-color: ${/^#[0-9a-f]{3,8}$/i.test(hl.color || '') ? hl.color : '#fef08a'}; opacity: 0.9; color: #0f172a;">
                        "${IdeaEpubReader.esc(hl.text)}"
                    </div>
                    ${hl.note ? `<div class="small fw-semibold text-primary mb-1"><i class="fa-solid fa-note-sticky me-1"></i>${IdeaEpubReader.esc(hl.note)}</div>` : ''}
                    <div class="d-flex align-items-center justify-content-between text-muted" style="font-size: 0.72rem;">
                        <span>${hl.page ? 'পৃষ্ঠা: ' + IdeaEpubReader.esc(hl.page) : ''}${hl.created_at ? ' • ' + IdeaEpubReader.esc(hl.created_at) : ''}</span>
                        <button type="button" class="btn btn-link text-danger p-0 small btn-del-hl" title="মুছুন">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </div>
                </div>
            `;

            li.addEventListener('click', (e) => {
                if (e.target.closest('.btn-del-hl')) return;
                if (hl.cfi) this.rendition.display(hl.cfi);
                this.closeAllDrawers();
            });

            li.querySelector('.btn-del-hl').addEventListener('click', (e) => {
                e.stopPropagation();
                if (hl.cfi && this.rendition) {
                    this.rendition.annotations.remove(hl.cfi, "highlight");
                }
                this.highlights.splice(idx, 1);
                (this._removed = this._removed || []).push(hl.cfi);
                this.renderHighlightsList();
                this.saveHighlights();
            });

            list.appendChild(li);
        });
    }

    openNoteModalForSelection() {
        if (!this.activeSelection) return;
        const noteModalEl = this.dom.noteModalEl;
        if (!noteModalEl) return;

        const noteModal = bootstrap.Modal.getOrCreateInstance(noteModalEl);
        const about = { cfi: this.activeSelectionCfi, text: this.activeSelection };
        const selectedQuoteEl = document.getElementById('note-selected-quote');
        const noteInput = document.getElementById('note-text-input');
        const btnSaveNote = document.getElementById('btn-save-note');

        if (selectedQuoteEl) selectedQuoteEl.textContent = `"${this.activeSelection}"`;
        if (noteInput) noteInput.value = '';

        noteModal.show();
        setTimeout(() => noteInput?.focus(), 300);

        if (btnSaveNote) {
            btnSaveNote.onclick = () => {
                const noteVal = noteInput?.value.trim();
                this.activeSelectionCfi = about.cfi;
                this.activeSelection = about.text;
                this.createHighlight('#fef08a', noteVal);
                noteModal.hide();
            };
        }
    }

    removeHighlightAtSelection() {
        if (this.activeSelectionCfi && this.rendition) {
            this.rendition.annotations.remove(this.activeSelectionCfi, "highlight");
            this.highlights = this.highlights.filter(h => h.cfi !== this.activeSelectionCfi);
            (this._removed = this._removed || []).push(this.activeSelectionCfi);
            this.renderHighlightsList();
            this.saveHighlights();
        }
        if (this.dom.highlightToolbar) this.dom.highlightToolbar.style.display = 'none';
    }

    // =========================================================================
    // Reading Statistics & Timer
    // =========================================================================
    startReadingTimer() {
        setInterval(() => {
            this.readingSecondsElapsed++;
            const mins = Math.floor(this.readingSecondsElapsed / 60);
            const secs = this.readingSecondsElapsed % 60;
            if (this.dom.readingTimer) {
                this.dom.readingTimer.textContent = `${IdeaEpubReader.bn(mins)} মিনিট`;
            }
            const statTotalTime = document.getElementById('stat-total-time');
            if (statTotalTime) statTotalTime.textContent = `${mins} মিনিট ${secs} সেকেন্ড`;
        }, 1000);
    }

    // =========================================================================
    // Fallback PDF Engine
    // =========================================================================
    initPdfEngine(buffer) {
        document.getElementById('epub-viewer-wrapper')?.classList.add('d-none');
        const pdfContainer = document.getElementById('pdf-viewer-wrapper');
        if (pdfContainer) pdfContainer.classList.remove('d-none');
        if (typeof pdfjsLib === 'undefined') throw new Error('PDF খোলার অংশটি লোড হয়নি। পাতাটি আবার খুলুন।');
        pdfjsLib.GlobalWorkerOptions.workerSrc = document.getElementById('pdfLib').dataset.asset;
        let pdfDoc = null, rendering = false, queued = null, zoom = 1;
        let pageNum = parseInt(this.config.initialPage, 10) || 1;
        const canvas = document.getElementById('pdfCanvas');
        const ctx = canvas ? canvas.getContext('2d') : null;
        const viewport = canvas ? canvas.parentElement : null;

        const show = (num) => {
            if (!pdfDoc || !canvas) return;
            num = Math.max(1, Math.min(pdfDoc.numPages, num));
            if (rendering) { queued = num; return; }
            rendering = true;
            pdfDoc.getPage(num).then(page => {
                const base = page.getViewport({ scale: 1 });
                const room = Math.min(920, Math.max(280, (viewport ? viewport.clientWidth : window.innerWidth) - 16));   // fit the width, but not huge on desktops
                const scale = Math.min(2.2, room / base.width) * zoom;
                const ratio = Math.min(window.devicePixelRatio || 1, 2);
                const vp = page.getViewport({ scale: scale * ratio });
                canvas.width = Math.floor(vp.width);
                canvas.height = Math.floor(vp.height);
                canvas.style.width = Math.floor(vp.width / ratio) + 'px';
                canvas.style.height = Math.floor(vp.height / ratio) + 'px';
                // the reader's name is part of the picture, not a layer that can be taken off
                return page.render({ canvasContext: ctx, viewport: vp }).promise.then(() => this.stamp(ctx, canvas.width, canvas.height, this.config.watermarkText, .1));
            }).then(() => {
                rendering = false;
                pageNum = num;
                this.currentLocation = num;
                if (this.dom.loader) this.dom.loader.style.display = 'none';
                const pct = Math.round(num / pdfDoc.numPages * 100);
                this.showPage(num, pdfDoc.numPages, pct);
                if (this.dom.scrubber && !this.dom.scrubber.matches(':active')) this.dom.scrubber.value = num;
                if (viewport) viewport.scrollTop = 0;
                this.keepPlace(num, pct);
                this.markHere();
                if (queued !== null) { const q = queued; queued = null; show(q); }
            }).catch(err => { rendering = false; console.error('PDF page error:', err); this.showDrmToast('এই পাতাটি দেখানো গেল না।'); if (this.dom.loader) this.dom.loader.style.display = 'none'; });
        };

        // isEvalSupported off: a crafted PDF must not run code in the reader's session
        pdfjsLib.getDocument({ data: new Uint8Array(buffer), isEvalSupported: false }).promise.then(doc => {
            pdfDoc = this.pdfDoc = doc;
            this.pdfOutline(doc, show);
            this.totalLocations = doc.numPages;
            if (this.dom.scrubber) { this.dom.scrubber.max = doc.numPages; }
            show(Math.min(pageNum, doc.numPages));
            this.renderBookmarksList();
            this.openMarked();
        }).catch(err => {
            this.fail(err && err.name === 'PasswordException' ? new Error('PDF ফাইলটিতে পাসওয়ার্ড দেওয়া আছে। আমাদের জানান।') : err);
        });

        // the EPUB controls drive the PDF instead
        this.nextPage = () => show(pageNum + 1);
        this.prevPage = () => show(pageNum - 1);
        this.jumpToPage = (n) => show(parseInt(n, 10) || 1);
        this.adjustFontSize = (delta) => { zoom = Math.max(0.6, Math.min(2.5, zoom + delta / 100)); show(pageNum); this.showScale(Math.round(zoom * 100)); };
        // nav-prev / nav-next already call this.prevPage() / this.nextPage(), which now turn PDF pages
        if (this.dom.scrubber) {
            this.dom.scrubber.oninput = null;
            this.dom.scrubber.addEventListener('change', (e) => { e.stopImmediatePropagation(); show(parseInt(e.target.value, 10)); }, true);
        }
        let resizeT = null;
        window.addEventListener('resize', () => { clearTimeout(resizeT); resizeT = setTimeout(() => show(pageNum), 200); });
        // swipe on phones
        let sx = null;
        if (viewport) {
            viewport.addEventListener('touchstart', (e) => { sx = e.touches[0].clientX; }, { passive: true });
            viewport.addEventListener('touchend', (e) => {
                if (sx === null) return;
                const dx = e.changedTouches[0].clientX - sx; sx = null;
                if (Math.abs(dx) > 60 && zoom <= 1) (dx < 0 ? this.nextPage() : this.prevPage());
            }, { passive: true });
        }
    }
}

Object.assign(IdeaEpubReader.prototype, {
    /** Is this chapter on the screen now? (Unloading it would blank the page.) */
    isShown(index) {
        const views = this.rendition ? [].concat(this.rendition.getContents() || []) : [];
        return views.some(c => c && c.sectionIndex === index);
    },

    /** Write the reader's name across a drawn page. */
    stamp(ctx, w, h, text, alpha) {
        if (!text) return;
        ctx.save();
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.globalAlpha = alpha;
        ctx.fillStyle = '#0f172a';
        ctx.textAlign = 'center';
        ctx.font = '600 ' + Math.round(w / 34) + 'px Kalpurush, sans-serif';
        [.2, .5, .8].forEach(y => { ctx.save(); ctx.translate(w / 2, h * y); ctx.rotate(-.42); ctx.fillText(text, 0, 0); ctx.restore(); });
        ctx.restore();
    },

    /** Contents of a PDF, when it has them. */
    pdfOutline(doc, show) {
        const list = this.dom.tocList;
        if (!list) return;
        doc.getOutline().catch(() => null).then(items => {
            list.innerHTML = '';
            const add = (it, depth) => {
                const li = document.createElement('li'), a = document.createElement('a');
                li.className = 'drawer-item'; a.href = '#'; a.textContent = it.title || 'অধ্যায়'; a.style.paddingInlineStart = (depth * 16) + 'px';
                a.addEventListener('click', e => {
                    e.preventDefault();
                    Promise.resolve(typeof it.dest === 'string' ? doc.getDestination(it.dest) : it.dest)
                        .then(d => d && d[0] ? doc.getPageIndex(d[0]) : null).then(i => { if (i !== null) show(i + 1); this.closeAllDrawers(); }).catch(() => {});
                });
                li.appendChild(a); list.appendChild(li);
                if (depth < 3) (it.items || []).forEach(s => add(s, depth + 1));
            };
            (items || []).forEach(it => add(it, 0));
            if (!list.children.length) list.innerHTML = '<li class="p-3 text-center small">এই বইয়ে সূচিপত্র নেই। মেনু থেকে “পৃষ্ঠায় যান” ব্যবহার করুন।</li>';
        });
    },

    // ── printing ──
    bindPrint() {
        document.querySelectorAll('[data-rd-print]').forEach(b => { b.hidden = !this.config.canPrint; b.addEventListener('click', () => this.openPrint()); });
        const form = document.getElementById('printForm');
        if (!form) return;
        form.addEventListener('submit', (e) => { e.preventDefault(); this.print(); });
        document.getElementById('printChapter').addEventListener('change', () => this.loadChapter());
    },

    openPrint() {
        this.closeAllDrawers();
        if (!this.config.canPrint) {
            this.showDrmToast(this.config.isSample ? 'নমুনা অংশ প্রিন্ট করা যায় না।' : 'এই বই প্রিন্ট করতে হলে সেটি আপনার লাইব্রেরিতে থাকতে হবে।');
            return;
        }
        if (!this.pdfDoc && !(this.book && this.book.spine && this.book.spine.length)) { this.showDrmToast('বইটি এখনো খুলছে, একটু পরে চেষ্টা করুন।'); return; }
        const $ = id => document.getElementById(id), bn = IdeaEpubReader.bn, cap = this.config.printPages;
        document.querySelectorAll('[data-print]').forEach(n => { n.hidden = n.dataset.print !== (this.pdfDoc ? 'pdf' : 'epub'); });
        $('printStatus').textContent = '';
        $('printNote').textContent = 'প্রতি পাতায় আপনার নাম ও নম্বর ছাপা হবে। প্রিন্ট শুধু নিজের পড়ার জন্য।' + (cap ? ' একবারে সর্বোচ্চ ' + bn(cap) + ' পৃষ্ঠা।' : '');
        if (this.pdfDoc) {
            const n = this.pdfDoc.numPages;
            $('printFrom').max = $('printTo').max = n;
            $('printFrom').value = $('printTo').value = this.currentLocation;
        } else {
            const pick = $('printChapter'), here = this._at ? this._at.start.index : 0;
            const names = this.chapterNames();
            pick.innerHTML = '';
            for (let i = 0; i < this.book.spine.length; i++) pick.add(new Option(names[i] || 'অংশ ' + bn(i + 1), i, false, i === here));
            this.loadChapter();
        }
        bootstrap.Modal.getOrCreateInstance($('printModal')).show();
    },

    loadChapter() {
        const index = +document.getElementById('printChapter').value, box = document.getElementById('printPartBox'), part = document.getElementById('printPart');
        box.hidden = true;
        this._chapter = window.IdeaEbookPrint.chapter(this, index).then(d => {
            const parts = window.IdeaEbookPrint.parts(d, this.config.printPages);
            part.innerHTML = '';
            parts.forEach((p, i) => part.add(new Option(IdeaEpubReader.bn(i + 1) + ' / ' + IdeaEpubReader.bn(parts.length), i)));
            box.hidden = parts.length < 2;
            return parts;
        });
        this._chapter.catch(() => {});
        return this._chapter;
    },

    print() {
        const $ = id => document.getElementById(id), say = t => { $('printStatus').textContent = t; }, P = window.IdeaEbookPrint, bn = IdeaEpubReader.bn, cap = this.config.printPages;
        let job;
        if (this.pdfDoc) {
            const from = parseInt($('printFrom').value, 10), to = parseInt($('printTo').value, 10), n = this.pdfDoc.numPages;
            if (!(from >= 1 && to >= from && to <= n)) { say('১ থেকে ' + bn(n) + '-এর মধ্যে ঠিক পৃষ্ঠা দিন।'); return; }
            if (cap && to - from + 1 > cap) { say('একবারে সর্বোচ্চ ' + bn(cap) + ' পৃষ্ঠা দেওয়া যায়।'); return; }
            job = () => P.pdf(this, from, to, say);
        } else {
            job = () => this._chapter.then(parts => P.epub(this, parts[+$('printPart').value || 0]));
        }
        $('printGo').disabled = true;
        say('প্রিন্ট তৈরি হচ্ছে…');
        // the site may have switched printing off since the page was opened
        this.postAction({ action: 'print' }).then(r => { if (r && r.success === false) { const no = new Error(r.message || 'প্রিন্ট এখন বন্ধ আছে।'); no.told = true; throw no; } return job(); })
            .then(() => { say(''); bootstrap.Modal.getInstance($('printModal'))?.hide(); })
            .catch(e => { console.error(e); say(e.told ? e.message : 'প্রিন্ট তৈরি হলো না। আবার চেষ্টা করুন।'); })
            .finally(() => { $('printGo').disabled = false; });
    }
});

window.IdeaEpubReader = IdeaEpubReader;

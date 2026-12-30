// Admin menu: groups, search, last-used pages, keeping its place
(function() {
    // 1. Accordion Group State & LocalStorage Management
    const STORAGE_KEY = 'adm_nav_folded';   // null = never touched: only the group in use is open
    let collapsedGroups = null;
    try {
        collapsedGroups = JSON.parse(localStorage.getItem(STORAGE_KEY));
    } catch(e) {
        collapsedGroups = null;
    }

    // Recently opened menu pages: three fixed places. A page keeps its place while it stays in the list,
    // and a new page takes the place of the one used longest ago, so nothing slides about.
    (function () {
        const KEY = 'adm_recent_places', PLACES = 3, box = document.getElementById('admRecent');
        let list = [];
        try { list = JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) {}
        const known = new Set(Array.from(document.querySelectorAll('#admNavTree .adm-nav__link')).map(a => a.getAttribute('href')));
        if (!Array.isArray(list)) list = [];
        list = list.filter(x => x && known.has(x.h)).slice(0, PLACES); // menu changed or no permission any more
        const cur = document.getElementById('activeNavItem'), here = cur && cur.getAttribute('href');
        if (cur) {
            const page = { h: here, t: (cur.querySelector('.adm-nav__text') || cur).textContent.trim(), at: Date.now() };
            const at = list.findIndex(x => x.h === here);
            if (at >= 0) list[at] = page;
            else if (list.length < PLACES) list.push(page);
            else list[list.reduce((old, x, i) => (x.at || 0) < (list[old].at || 0) ? i : old, 0)] = page;
            try { localStorage.setItem(KEY, JSON.stringify(list)); } catch (e) {}
        }
        list.forEach(x => {
            const a = document.createElement('a');
            a.className = 'adm-side__fav-chip' + (x.h === here ? ' is-here' : '');
            a.href = x.h; a.title = x.t;
            const sp = document.createElement('span'); sp.textContent = x.t; a.appendChild(sp);
            box.appendChild(a);
        });
    })();
    const tree = document.getElementById('admNavTree');
    const groups = Array.from(tree.querySelectorAll('.adm-nav__group'));
    const links = Array.from(tree.querySelectorAll('.adm-nav__link'));
    const searchInput = document.getElementById('admSidebarSearch');
    const clearBtn = document.getElementById('admSidebarSearchClear');
    const shortcutBadge = document.getElementById('admSidebarShortcut');
    const matchBadge = document.getElementById('admSidebarMatchCounter');
    const toggleAll = document.getElementById('admToggleGroups');
    // What was open on the last page of this tab stays open; a new tab starts from the saved choice
    const PLACE_KEY = 'adm_nav_place';
    let place = null;
    try { place = JSON.parse(sessionStorage.getItem(PLACE_KEY)); } catch (e) {}
    if (place && Array.isArray(place.folded)) collapsedGroups = place.folded;
    const folded = new Set(Array.isArray(collapsedGroups) ? collapsedGroups : groups.map(group => group.dataset.groupId));
    groups.filter(group => group.classList.contains('is-active-group'))
        .forEach(group => folded.delete(group.dataset.groupId));

    function setFolded(group, collapsed) {
        group.classList.toggle('is-collapsed', collapsed);
        group.querySelector('button').setAttribute('aria-expanded', String(!collapsed));
    }

    function updateToggleLabel() {
        toggleAll.textContent = groups.some(group => !group.classList.contains('is-collapsed'))
            ? 'মেনু গুটিয়ে নিন' : 'সব মেনু খুলুন';
    }

    function remember(group, collapse) {
        if (collapse) folded.add(group.dataset.groupId);
        else folded.delete(group.dataset.groupId);
        setFolded(group, collapse);
    }

    function saveGroups() {
        try { localStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(folded))); } catch (e) {}
        updateToggleLabel();
    }

    window.toggleNavGroup = function(groupId) {
        const group = document.getElementById(groupId).closest('.adm-nav__group');
        const collapse = !group.classList.contains('is-collapsed');
        if (searchInput.value.trim()) return setFolded(group, collapse);
        remember(group, collapse);
        saveGroups();
    };

    window.toggleAllNavGroups = function() {
        const collapse = groups.some(group => !group.classList.contains('is-collapsed'));
        groups.forEach(group => remember(group, collapse));
        saveGroups();
    };

    // ই-বুক / ইবুক, ষ / শ / স, ী / ি: written differently, meant the same
    const plain = t => t.normalize('NFD').toLowerCase().replace(/[\u09BC\u200C\u200D\u0981\-‐.\/()]/g, '')
        .replace(/ী/g, 'ি').replace(/ূ/g, 'ু').replace(/ণ/g, 'ন').replace(/[শষ]/g, 'স').replace(/য(?!্)/g, 'জ').replace(/\s+/g, ' ').trim();
    links.forEach(link => { link._find = plain(link.dataset.label); link._name = link.querySelector('.adm-nav__text'); link._text = link._name.textContent; });

    // the part of the name that was typed is marked
    function mark(link, raw) {
        const at = raw ? link._text.toLowerCase().indexOf(raw) : -1;
        if (at < 0) { if (link._name.children.length) link._name.textContent = link._text; return; }
        const m = document.createElement('mark');
        m.textContent = link._text.slice(at, at + raw.length);
        link._name.replaceChildren(link._text.slice(0, at), m, link._text.slice(at + raw.length));
    }

    function filterMenu() {
        const raw = searchInput.value.trim().toLowerCase(), term = plain(raw);
        tree.classList.toggle('is-searching', Boolean(term));
        let matches = 0;
        links.forEach(link => {
            link.hidden = !link._find.includes(term);
            mark(link, raw);
            if (!link.hidden) matches++;
        });
        groups.forEach(group => {
            group.hidden = !group.querySelector('.adm-nav__link:not([hidden])');
            setFolded(group, !term && folded.has(group.dataset.groupId));
        });
        clearBtn.style.display = term ? 'block' : 'none';
        shortcutBadge.hidden = Boolean(term);
        matchBadge.textContent = matches.toLocaleString('bn-BD');
        matchBadge.classList.toggle('d-none', !term);
        document.getElementById('admNavEmpty').hidden = matches > 0;
        toggleAll.hidden = Boolean(term) || !groups.length;
        updateToggleLabel();
    }

    function clearSearchFilter() {
        searchInput.value = '';
        filterMenu();
    }

    searchInput.addEventListener('input', filterMenu);
    searchInput.addEventListener('keydown', function(e) {
        if (e.key !== 'ArrowDown' && e.key !== 'Enter') return;
        const first = links.find(link => link.getClientRects().length > 0);
        if (!first) return;
        e.preventDefault();
        if (e.key === 'ArrowDown') first.focus();
        else if (searchInput.value.trim()) first.click();   // Enter opens the first page found
    });
    // up and down walk through whatever is on show
    tree.addEventListener('keydown', function(e) {
        if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key)) return;
        const stops = Array.from(tree.querySelectorAll('.adm-nav__link, .adm-nav__group-header')).filter(x => x.getClientRects().length > 0);
        const at = stops.indexOf(document.activeElement);
        const to = e.key === 'Home' ? 0 : e.key === 'End' ? stops.length - 1 : at + (e.key === 'ArrowDown' ? 1 : -1);
        e.preventDefault();
        (to < 0 ? searchInput : stops[Math.min(to, stops.length - 1)]).focus();
    });
    // the narrow menu shows only the glass: pressing it opens the menu with the cursor in the field
    document.querySelector('.adm-side__search-wrap').addEventListener('click', function() {
        if (!document.body.classList.contains('side-mini') || window.matchMedia('(max-width: 991.98px)').matches) return;
        document.querySelector('.adm-top [data-side-toggle]').click();
        searchInput.focus();
    });
    clearBtn.addEventListener('click', function() {
        clearSearchFilter();
        searchInput.focus();
    });
    shortcutBadge.textContent = /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘ K' : 'Ctrl K';
    filterMenu();

    // Global Shortcut: Ctrl+K or Cmd+K focuses search
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            if (searchInput) {
                const mobile = window.matchMedia('(max-width: 991.98px)').matches;
                if (mobile ? !document.body.classList.contains('side-open') : document.body.classList.contains('side-mini')) {
                    document.querySelector('.adm-top [data-side-toggle]').click();
                }
                searchInput.focus();
                searchInput.select();
            }
        } else if (e.key === 'Escape' && document.activeElement === searchInput) {
            searchInput.value = '';
            clearSearchFilter();
            searchInput.blur();
        }
    });

    // 3. The menu opens where it was left; it moves only when the current page would be out of sight, and at once
    function showActiveNav() {
        const item = document.getElementById('activeNavItem');
        if (!item || !item.getClientRects().length) return;
        const box = tree.getBoundingClientRect(), at = item.getBoundingClientRect();
        if (at.top < box.top + 4 || at.bottom > box.bottom - 4) {
            tree.scrollTop += at.top - box.top - (box.height - at.height) / 2;
        }
    }
    if (place && place.top > 0) tree.scrollTop = place.top;
    showActiveNav();
    tree.classList.add('is-ready');

    function keepPlace() {
        if (searchInput.value.trim()) return;   // a filtered list says nothing about the menu itself
        try { sessionStorage.setItem(PLACE_KEY, JSON.stringify({ top: tree.scrollTop, folded: Array.from(folded) })); } catch (e) {}
    }
    window.addEventListener('pagehide', keepPlace);
    window.addEventListener('side-open', showActiveNav);
    // back / forward can show this page again exactly as it was left
    window.addEventListener('pageshow', () => document.querySelectorAll('.adm-side .is-going').forEach(a => a.classList.remove('is-going')));

    // The pressed link lights up at once, before the next page arrives
    document.querySelector('.adm-side').addEventListener('click', function (e) {
        const link = e.target.closest('.adm-nav__link, .adm-side__fav-chip');
        if (!link || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || link.target === '_blank') return;
        keepPlace();
        this.querySelectorAll('.is-going').forEach(a => a.classList.remove('is-going'));
        link.classList.add('is-going');
    });
})();

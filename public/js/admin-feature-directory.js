(() => {
    const directory = document.querySelector('[data-feature-directory]');
    if (!directory) return;

    const search = directory.querySelector('input[type="search"]');
    const filters = directory.querySelector('.feature-filters');
    const buttons = [...filters.querySelectorAll('button')];
    const sections = [...directory.querySelectorAll('.feature-section')];
    const empty = directory.querySelector('[data-feature-empty]');
    const normalize = value => value.normalize('NFC').toLowerCase().trim();
    let selected = buttons[0];
    const toggle = directory.querySelector('.feature-directory__toggle');
    const KEY = 'ideaabd.features.open';

    // Typing in the search opens the list for as long as there is something typed.
    let open = false;
    try { open = localStorage.getItem(KEY) === '1'; } catch (e) {}
    function show() {
        const visible = open || search.value.trim() !== '';
        directory.classList.toggle('is-collapsed', !visible);
        toggle.setAttribute('aria-expanded', String(visible));
        toggle.querySelector('span').textContent = visible ? 'গুটিয়ে রাখুন' : 'সব শর্টকাট দেখুন';
    }
    toggle.addEventListener('click', () => {
        open = directory.classList.contains('is-collapsed');
        if (!open) { search.value = ''; update(); }
        try { localStorage.setItem(KEY, open ? '1' : '0'); } catch (e) {}
        show();
    });

    function update() {
        const query = normalize(search.value);
        let anyVisible = false;
        for (const section of sections) {
            let matches = 0;
            for (const tile of section.querySelectorAll('.feature-tile')) {
                const text = normalize(tile.textContent + ' ' + tile.dataset.featureKeywords);
                tile.hidden = Boolean(query) && !text.includes(query);
                if (!tile.hidden) matches++;
            }
            section.hidden = query ? matches === 0 : section.dataset.featureGroup !== selected.dataset.featureGroup;
            if (!section.hidden) anyVisible = true;
        }
        for (const button of buttons) {
            button.setAttribute('aria-pressed', String(!query && button === selected));
        }
        empty.hidden = anyVisible;
    }

    filters.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        selected = button;
        open = true;   // picking a tab after a search keeps the list open
        search.value = '';
        update();
        show();
    });
    search.addEventListener('input', () => { update(); show(); });
    search.closest('label').hidden = false;
    filters.hidden = false;
    update();
    show();
})();

(() => {
    const directory = document.querySelector('[data-feature-directory]');
    if (!directory) return;

    const search = directory.querySelector('input[type="search"]');
    const filters = directory.querySelector('.feature-filters');
    const buttons = [...filters.querySelectorAll('button')];
    const sections = [...directory.querySelectorAll('.feature-section')];
    const empty = directory.querySelector('[data-feature-empty]');
    const normalize = value => value.normalize('NFC').toLowerCase().trim();
    let selected = buttons.find(button => button.dataset.featureGroup === 'Catalog') || buttons[0];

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
        search.value = '';
        update();
    });
    search.addEventListener('input', update);
    search.closest('label').hidden = false;
    filters.hidden = false;
    update();
})();

(() => {
    const search = document.querySelector('[data-eclipse-creature-search]');
    const tiles = Array.from(document.querySelectorAll('.ec-content-creature-grid > div > div'));
    if (!search || !tiles.length) return;

    const field = search.querySelector('input');
    const results = search.querySelector('[data-eclipse-creature-results]');
    const entries = tiles.map(tile => {
        const name = tile.textContent.trim();
        const link = tile.querySelector('a');
        if (link && name) link.setAttribute('aria-label', name);
        return { tile, name: name.toLocaleLowerCase() };
    });
    search.hidden = false;
    field.addEventListener('input', () => {
        const query = field.value.trim().toLocaleLowerCase();
        let visible = 0;
        entries.forEach(({ tile, name }) => {
            tile.hidden = !name.includes(query);
            if (!tile.hidden) visible++;
        });
        results.textContent = query ? `${visible} de ${entries.length} criaturas` : '';
    });
})();

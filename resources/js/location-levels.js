export function initLocationLevels(scope) {
    scope.querySelectorAll('[data-location-select]').forEach(location => {
        if (location.dataset.levelsInitialized) return;
        const level = location.closest('[data-location-row]')?.querySelector('[data-location-level]');
        if (!level) return;
        location.dataset.levelsInitialized = '1';
        const update = (value = '') => {
            const count = Number(location.selectedOptions[0]?.dataset.levels || 0);
            if (level.dataset.levelCount !== String(count)) {
                level.replaceChildren(new Option(count ? 'Seleccionar nivel' : 'Seleccionar ubicación', ''));
                for (let n = 1; n <= count; n++) level.add(new Option('Nivel ' + n, n));
                level.dataset.levelCount = String(count);
            }
            const next = String(value || '');
            if (level.value !== next) level.value = next;
            level.disabled = !count || location.disabled;
            level.required = !!count && !location.disabled;
        };
        location.addEventListener('change', () => update());
        location.addEventListener('location-level-sync', () => update(level.value));
        update(level.dataset.selected);
    });
}

export function syncLocationLevels(scope) {
    scope.querySelectorAll('[data-location-select]').forEach(location => location.dispatchEvent(new Event('location-level-sync')));
}

(() => {
    const storageKey = 'ls-eu-newsstand-theme';
    const validModes = new Set(['day', 'night', 'system']);
    const root = document.documentElement;
    let mode = 'system';

    try {
        const savedMode = localStorage.getItem(storageKey);
        if (validModes.has(savedMode)) mode = savedMode;
    } catch (error) {
        console.warn('Theme preference could not be read.', error);
    }

    function applyMode(selectedMode) {
        mode = validModes.has(selectedMode) ? selectedMode : 'system';
        if (mode === 'day') {
            root.dataset.theme = 'light';
        } else if (mode === 'night') {
            root.dataset.theme = 'dark';
        } else {
            delete root.dataset.theme;
        }

        document.querySelectorAll('[data-theme-select]').forEach((select) => {
            select.value = mode;
        });
    }

    applyMode(mode);

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-theme-select]').forEach((select) => {
            select.addEventListener('change', () => {
                applyMode(select.value);
                try {
                    localStorage.setItem(storageKey, mode);
                } catch (error) {
                    console.warn('Theme preference could not be saved.', error);
                }
            });
        });
    });
})();

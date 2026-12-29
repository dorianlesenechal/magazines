(() => {
    const storageKey = 'ls-eu-newsstand-theme';
    const validModes = new Set(['day', 'night', 'system']);
    const root = document.documentElement;
    const darkQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    let mode = 'system';

    try {
        const savedMode = localStorage.getItem(storageKey);
        if (validModes.has(savedMode)) mode = savedMode;
    } catch (error) {
        console.warn('Theme preference could not be read.', error);
    }

    function applyMode(selectedMode) {
        mode = validModes.has(selectedMode) ? selectedMode : 'system';
        // "system" is resolved to the OS preference explicitly and written to
        // the attribute, so the shown theme always matches the choice — even
        // when the CSS media query alone cannot apply it (older engines,
        // cached stylesheets, or an OS switch that happened after load).
        const resolved = mode === 'system'
            ? (darkQuery && darkQuery.matches ? 'dark' : 'light')
            : (mode === 'night' ? 'dark' : 'light');
        root.dataset.theme = resolved;

        document.querySelectorAll('[data-theme-select]').forEach((select) => {
            select.value = mode;
        });
    }

    applyMode(mode);

    // Follow OS appearance changes live while "system" is selected.
    if (darkQuery) {
        const onSystemChange = () => {
            if (mode === 'system') applyMode('system');
        };
        if (typeof darkQuery.addEventListener === 'function') {
            darkQuery.addEventListener('change', onSystemChange);
        } else if (typeof darkQuery.addListener === 'function') {
            darkQuery.addListener(onSystemChange);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-theme-select]').forEach((select) => {
            // Reflect the saved mode on load: applyMode() ran in <head> before
            // the body existed, so the selects weren't around to be synced yet.
            select.value = mode;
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

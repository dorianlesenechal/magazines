(() => {
    const storageKey = 'ls-eu-newsstand-theme';
    const validModes = new Set(['day', 'night', 'system']);
    const root = document.documentElement;
    const darkQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    // Pages that must ignore every stored preference — both readers — declare
    // <html data-force-theme="night">; nothing is read from or written to
    // storage there, and the OS-appearance listener stays inert.
    const forcedTheme = root.dataset.forceTheme === 'night' || root.dataset.forceTheme === 'day'
        ? root.dataset.forceTheme
        : null;

    // Signed-in users carry their theme in their account: theme-head.php
    // renders it as window.__LS_THEME__ before this script runs. When that
    // global exists it is the single source of truth and the storage key is
    // left alone; the key remains the fallback for signed-out visitors.
    const accountTheme = typeof window.__LS_THEME__ === 'string' && validModes.has(window.__LS_THEME__)
        ? window.__LS_THEME__
        : null;

    // localStorage only owns the preference when neither of the above does.
    const storageBacked = forcedTheme === null && accountTheme === null;

    let mode = forcedTheme ?? accountTheme ?? 'system';

    if (storageBacked) {
        try {
            const savedMode = localStorage.getItem(storageKey);
            if (validModes.has(savedMode)) mode = savedMode;
        } catch (error) {
            console.warn('Theme preference could not be read.', error);
        }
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
                // Forced and account themes are owned elsewhere (the page
                // markup and the settings form respectively); only the
                // device-level fallback is persisted to localStorage.
                if (!storageBacked) return;
                try {
                    localStorage.setItem(storageKey, mode);
                } catch (error) {
                    console.warn('Theme preference could not be saved.', error);
                }
            });
        });
    });
})();

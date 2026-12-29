// Sidebar collapse preference (desktop only). Stored per device so the
// icon-only rail survives reloads; applied to <html> before first paint via
// the data-sidebar attribute styled in app.css.
(() => {
    const storageKey = 'ls-eu-newsstand-sidebar-collapsed';
    const root = document.documentElement;
    let collapsed = false;

    try {
        collapsed = localStorage.getItem(storageKey) === '1';
    } catch (error) {
        console.warn('Sidebar preference could not be read.', error);
    }

    function apply() {
        if (collapsed) {
            root.dataset.sidebar = 'collapsed';
        } else {
            delete root.dataset.sidebar;
        }

        document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
            button.setAttribute('aria-expanded', String(!collapsed));
            button.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            button.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
        });

        // Keep nav links usable in the icon-only rail by exposing their
        // labels as tooltips while collapsed.
        document.querySelectorAll('.app-sidebar .app-nav-link').forEach((link) => {
            const label = link.querySelector('span')?.textContent?.trim();
            if (!label) return;
            if (collapsed) {
                link.setAttribute('title', label);
            } else {
                link.removeAttribute('title');
            }
        });
    }

    apply();

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                collapsed = !collapsed;
                try {
                    localStorage.setItem(storageKey, collapsed ? '1' : '0');
                } catch (error) {
                    console.warn('Sidebar preference could not be saved.', error);
                }
                apply();
            });
        });
    });
})();
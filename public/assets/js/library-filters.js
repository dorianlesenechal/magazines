// Library filter disclosure: the round funnel button beside the Grid/List
// toggle shows or hides the filter panel (#library-filters). The panel
// starts hidden; the button mirrors the state in aria-expanded, which also
// drives its "open" styling in app.css.
document.querySelectorAll('[data-filter-toggle]').forEach((toggle) => {
    const panel = document.getElementById(toggle.getAttribute('aria-controls') ?? '');
    if (!panel) return;

    toggle.addEventListener('click', () => {
        const open = panel.hasAttribute('hidden');
        if (open) {
            panel.removeAttribute('hidden');
        } else {
            panel.setAttribute('hidden', '');
        }
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
});
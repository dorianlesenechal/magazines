// Home page carousels ("New issues" and "Continue reading"): every
// [data-issue-carousel] section owns one horizontal snap track
// ([data-carousel-track]) whose arrow buttons scroll it by one card and
// disable themselves at either end. The buttons are looked up inside their
// own section, so any number of carousels can share the page.
document.querySelectorAll('[data-issue-carousel]').forEach((section) => {
    const grid = section.querySelector('[data-carousel-track]');
    if (!grid) return;

    const prev = section.querySelector('[data-carousel-prev]');
    const next = section.querySelector('[data-carousel-next]');

    const stepSize = () => {
        const card = grid.querySelector('li');
        const gap = parseFloat(getComputedStyle(grid).columnGap) || 0;
        return card ? card.getBoundingClientRect().width + gap : grid.clientWidth * 0.8;
    };

    const updateButtons = () => {
        const maxScroll = grid.scrollWidth - grid.clientWidth;
        if (prev) prev.disabled = grid.scrollLeft <= 2;
        if (next) next.disabled = grid.scrollLeft >= maxScroll - 2;
    };

    if (prev && next) {
        prev.addEventListener('click', () => grid.scrollBy({ left: -stepSize(), behavior: 'smooth' }));
        next.addEventListener('click', () => grid.scrollBy({ left: stepSize(), behavior: 'smooth' }));
        grid.addEventListener('scroll', updateButtons, { passive: true });
        window.addEventListener('resize', updateButtons);
        updateButtons();
    }
});
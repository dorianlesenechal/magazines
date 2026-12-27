// "New issue" carousel on the home page: the arrow buttons scroll the
// horizontal snap track by one card and disable themselves at either end.
const grid = document.querySelector('[data-new-issue-carousel]');

if (grid) {
    const prev = document.querySelector('[data-carousel-prev]');
    const next = document.querySelector('[data-carousel-next]');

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
}
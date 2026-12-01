// The arrows of the new books row. It also scrolls by touch.
const rail = document.getElementById('rail');

document.querySelectorAll('[data-slide]').forEach((button) => {
    button.addEventListener('click', () => {
        const isCalm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        rail.scrollBy({ left: Number(button.dataset.slide) * rail.clientWidth * 0.8, behavior: isCalm ? 'auto' : 'smooth' });
    });
});

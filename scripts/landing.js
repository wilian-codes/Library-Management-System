// The landing page and book page: the arrows of a book row, the library card that follows the mouse, and counting numbers.
const isStill = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const rail = document.getElementById('rail');

document.querySelectorAll('[data-slide]').forEach((button) => {
    button.addEventListener('click', () => {
        rail?.scrollBy({ left: Number(button.dataset.slide) * rail.clientWidth * 0.8, behavior: isStill ? 'auto' : 'smooth' });
    });
});

// The sample library card turns towards the mouse, and its shine follows it.
const card = document.getElementById('sample_card');
const cardStage = card?.closest('.card-stage');
if (card && cardStage && !isStill && window.matchMedia('(hover: hover)').matches) {
    cardStage.addEventListener('pointermove', (event) => {
        const box = cardStage.getBoundingClientRect();
        const x = (event.clientX - box.left) / box.width - 0.5;
        const y = (event.clientY - box.top) / box.height - 0.5;
        card.style.transform = `rotateY(${x * 26}deg) rotateX(${y * -20}deg) translateZ(20px)`;
        card.style.setProperty('--shine-x', `${(x + 0.5) * 100}%`);
        card.style.setProperty('--shine-y', `${(y + 0.5) * 100}%`);
    });
    cardStage.addEventListener('pointerleave', () => { card.style.transform = ''; });
}
// Numbers count up once they are on screen.
document.querySelectorAll('[data-count]').forEach((number) => {
    const target = Number(number.dataset.count);
    if (isStill || !('IntersectionObserver' in window) || !Number.isFinite(target)) {
        return;
    }
    const watcher = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) {
            return;
        }
        watcher.disconnect();
        const start = performance.now();
        const step = (now) => {
            const done = Math.min(1, (now - start) / 900);
            number.textContent = String(Math.round(target * (1 - (1 - done) ** 3)));
            if (done < 1) {
                requestAnimationFrame(step);
            }
        };
        requestAnimationFrame(step);
    });
    watcher.observe(number);
});

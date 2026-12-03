// The landing page and book page: the arrows of a book row, the covers that follow the mouse, and counting numbers.
const isStill = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const rail = document.getElementById('rail');

document.querySelectorAll('[data-slide]').forEach((button) => {
    button.addEventListener('click', () => {
        rail?.scrollBy({ left: Number(button.dataset.slide) * rail.clientWidth * 0.8, behavior: isStill ? 'auto' : 'smooth' });
    });
});

// The three covers lean towards the mouse.
const trio = document.getElementById('trio');
const panel = trio?.closest('.panel');
if (trio && panel && !isStill && window.matchMedia('(hover: hover)').matches) {
    panel.addEventListener('pointermove', (event) => {
        const box = panel.getBoundingClientRect();
        const x = (event.clientX - box.left) / box.width - 0.5;
        const y = (event.clientY - box.top) / box.height - 0.5;
        trio.style.transform = `perspective(900px) rotateY(${x * 10}deg) rotateX(${y * -8}deg) translate(${x * 14}px, ${y * 10}px)`;
    });
    panel.addEventListener('pointerleave', () => { trio.style.transform = ''; });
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

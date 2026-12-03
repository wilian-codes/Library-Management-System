// The staff menu: it opens on phones, and folds to icons on wider screens.
const menuButton = document.getElementById('menu_button');
const foldButton = document.getElementById('fold_button');

menuButton?.addEventListener('click', () => {
    const isOpen = document.getElementById('menu').classList.toggle('open');
    menuButton.setAttribute('aria-expanded', String(isOpen));
});

function fold(isFolded) {
    document.body.classList.toggle('folded', isFolded);
    foldButton?.setAttribute('aria-expanded', String(!isFolded));
}

// Remembered on this device only. Storage can be blocked, and the menu works without it.
try {
    fold(foldButton !== null && localStorage.getItem('libsys_folded') === '1');
} catch { /* not remembered */ }

foldButton?.addEventListener('click', () => {
    const isFolded = !document.body.classList.contains('folded');
    fold(isFolded);
    try {
        localStorage.setItem('libsys_folded', isFolded ? '1' : '0');
    } catch { /* not remembered */ }
});
// Refreshes the QR code before it expires, and when the phone wakes up.
const card = document.getElementById('card');
const address = card.src;

function refresh() {
    if (!document.hidden) {
        card.src = `${address}?t=${Date.now()}`;
    }
}

setInterval(refresh, Number(card.dataset.seconds) * 1000);
document.addEventListener('visibilitychange', refresh);

// No picture means the login ended.
card.addEventListener('error', () => window.location.reload(), { once: true });

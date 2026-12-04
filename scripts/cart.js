// The request cart (components/request_cart.php). Opens and hides the panel, remembers that choice, and adds or takes
// out books without leaving the page: api/requests.php answers with the cart again, and every button of the same
// book is updated. Sending the request is a normal form (forms.js).

const cart = document.getElementById('request_cart');

if (cart) {
    const openButton = document.getElementById('cart_open');
    const body = document.getElementById('cart_body');
    const wide = window.matchMedia('(min-width: 80rem)');
    // The server reads this cookie (components/request_cart.php), so a hidden cart starts as the button on every page.
    const isHidden = () => document.cookie.split('; ').includes('libsys_cart=closed');

    /** On wide screens the cart sits beside the page; on smaller ones it lies over the page. */
    const setOpen = (isOpen, remember = true) => {
        cart.dataset.open = isOpen ? 'true' : 'false';
        openButton.setAttribute('aria-expanded', String(isOpen));
        if (remember && wide.matches) {
            document.cookie = `libsys_cart=${isOpen ? 'open' : 'closed'}; path=/; max-age=31536000; SameSite=Lax`;
        }
    };

    // Wide: open unless it was hidden before. Smaller: always start hidden, so it never covers the page.
    const start = () => setOpen(wide.matches && !isHidden(), false);
    start();
    wide.addEventListener('change', start);
    document.body.classList.add('has-cart');

    openButton.addEventListener('click', () => {
        setOpen(true);
        cart.querySelector('.cart-hide')?.focus();
    });
    cart.addEventListener('click', (event) => {
        if (event.target.closest('[data-cart-close]')) {
            setOpen(false);
            openButton.focus();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && cart.dataset.open === 'true' && !wide.matches) {
            setOpen(false);
            openButton.focus();
        }
    });

    /** Puts every button of the page in step with the books in the cart. */
    const sync = (listed, count) => {
        document.querySelectorAll('[data-cart-book][aria-pressed]').forEach((button) => {
            const isListed = listed.includes(Number(button.dataset.cartBook));
            button.setAttribute('aria-pressed', String(isListed));
            button.title = isListed ? 'In your request' : 'Add to my request';
            const action = button.form.querySelector('[data-cart-action]');
            if (action) {
                action.value = isListed ? 'remove' : 'add';
            }
        });
        document.querySelectorAll('[data-cart-count]').forEach((badge) => {
            badge.textContent = String(count);
            badge.hidden = count === 0;
        });
    };

    const state = () => body.querySelector('.cart-state');
    sync((state()?.dataset.listed ?? '').split(',').filter(Boolean).map(Number), Number(state()?.dataset.cartTotal ?? 0));

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form.matches('form[data-cart]')) {
            return;
        }
        event.preventDefault();

        const button = form.querySelector('button');
        const data = new FormData(form);
        data.set('cart', '1');
        button.disabled = true;

        try {
            // getAttribute: the form has a field named "action", so form.action would be that field, not the address.
            const response = await fetch(form.getAttribute('action'), { method: 'POST', body: data });
            const answer = await response.json();
            if (answer.html === undefined) {
                window.toast?.(answer.error ?? 'Something went wrong. Please try again.', 'bad');
            } else {
                body.innerHTML = answer.html;   // our own markup, from the server
                sync(answer.listed, answer.count);
                window.toast?.(answer.message, answer.error ? 'bad' : 'good');
                if (!answer.error && data.get('action') === 'add') {
                    openButton.classList.remove('bump');
                    void openButton.offsetWidth;   // restart the little bounce
                    openButton.classList.add('bump');
                }
            }
        } catch {
            window.toast?.('The server did not answer. Please try again.', 'bad');
        }

        button.disabled = false;
    });
}

// The catalog (components/catalog_view.php): filters, search, sorting and pages happen right here, without loading a new page.
// The server already hid the books that don't match the search the page was opened with.

const BOOKS_PER_PAGE = 12;
const grid = document.getElementById('books');
const cards = Array.from(grid.querySelectorAll('.book-card'));
const searchBox = document.getElementById('search');
const sortBox = document.getElementById('sort');
const onlyAvailable = document.getElementById('only_available');
const panel = document.getElementById('filters');
const count = document.getElementById('count');
const empty = document.getElementById('empty');
const emptyText = document.getElementById('empty_text');
const allBooks = document.getElementById('all_books');
const pager = document.getElementById('book_pages');
const isCalm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
let page = 1;
let found = cards.filter((card) => !card.hidden);   // what the server showed

const ticked = (name) => new Set(Array.from(panel.querySelectorAll(`input[name="${name}"]:checked`), (box) => box.value));

function matches(card, words, categories, types) {
    const data = card.dataset;
    return (categories.size === 0 || categories.has(data.category))
        && (types.size === 0 || types.has(data.type))
        && (!onlyAvailable.checked || Number(data.available) > 0)
        && words.every((word) => data.words.includes(word));
}

const sorters = {
    title: (a, b) => a.dataset.title.localeCompare(b.dataset.title),
    newest: (a, b) => b.dataset.added.localeCompare(a.dataset.added) || a.dataset.title.localeCompare(b.dataset.title),
    available: (a, b) => Number(b.dataset.available) - Number(a.dataset.available) || a.dataset.title.localeCompare(b.dataset.title),
};

/** Shows one page of the books found, and the page buttons. */
function showPage() {
    const pages = Math.max(1, Math.ceil(found.length / BOOKS_PER_PAGE));
    page = Math.min(Math.max(1, page), pages);
    const shown = new Set(found.slice((page - 1) * BOOKS_PER_PAGE, page * BOOKS_PER_PAGE));
    cards.forEach((card) => { card.hidden = !shown.has(card); });

    count.textContent = `${found.length} found${pages > 1 ? `, page ${page} of ${pages}` : ''}`;
    pager.hidden = pages < 2;
    pager.replaceChildren();
    if (pages < 2) {
        return;
    }
    const links = document.createElement('span');
    links.className = 'page-links';
    const add = (label, target, isHere = false) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        if (isHere) { button.setAttribute('aria-current', 'page'); }
        button.addEventListener('click', () => {
            page = target;
            update();
            document.getElementById('browse').scrollIntoView({ behavior: isCalm ? 'auto' : 'smooth' });
        });
        links.append(button);
    };
    if (page > 1) { add('Previous', page - 1); }
    for (let number = 1; number <= pages; number += 1) { add(String(number), number, number === page); }
    if (page < pages) { add('Next', page + 1); }
    pager.append(links);
}

function showBooks() {
    const words = searchBox.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    const categories = ticked('category');
    const types = ticked('type');

    found = cards.slice().sort(sorters[sortBox.value]).filter((card) => matches(card, words, categories, types));
    grid.append(...cards.slice().sort(sorters[sortBox.value]));
    showPage();

    empty.hidden = found.length > 0;
    emptyText.textContent = found.length > 0 ? '' : 'No books found. Try a shorter word, or clear the filters.';
    allBooks.classList.toggle('on', categories.size === 0);

    // Keeps the address in step, so the page can be shared or reloaded as it is.
    const address = new URL(window.location.href);
    address.searchParams.delete('search');
    address.searchParams.delete('category');
    if (words.length) { address.searchParams.set('search', searchBox.value.trim()); }
    if (categories.size === 1) { address.searchParams.set('category', [...categories][0]); }
    window.history.replaceState(null, '', address);
}

/** Moves the books smoothly where the browser can, otherwise at once. */
function update() {
    if (!isCalm && document.startViewTransition) {
        cards.forEach((card) => { card.style.viewTransitionName = `book-${card.dataset.id}`; });
        document.startViewTransition(showBooks).finished.finally(() => {
            cards.forEach((card) => { card.style.viewTransitionName = ''; });
        });
    } else {
        showBooks();
    }
}
const fromStart = () => { page = 1; update(); };

let typing = 0;
searchBox.addEventListener('input', () => {
    window.clearTimeout(typing);
    typing = window.setTimeout(fromStart, 180);
});
document.getElementById('catalog_search').addEventListener('submit', (event) => {
    event.preventDefault();
    window.clearTimeout(typing);
    fromStart();
});
panel.addEventListener('change', fromStart);
sortBox.addEventListener('change', fromStart);

// The hidden category field is only for pages opened without JavaScript.
document.querySelector('#catalog_search input[name="category"]')?.remove();

allBooks.addEventListener('click', () => {
    panel.querySelectorAll('input[name="category"]').forEach((box) => { box.checked = false; });
    fromStart();
});

function clearAll() {
    panel.querySelectorAll('input[type="checkbox"]').forEach((box) => { box.checked = false; });
    searchBox.value = '';
    fromStart();
}
document.getElementById('reset_filters').addEventListener('click', clearAll);
document.getElementById('empty_reset').addEventListener('click', clearAll);

// On phones the filters fold away.
const filtersButton = document.getElementById('filters_button');
filtersButton.addEventListener('click', () => {
    const isOpen = panel.classList.toggle('open');
    filtersButton.setAttribute('aria-expanded', String(isOpen));
});

// The cover grows into the book page, where the browser supports it (styles: @view-transition).
grid.addEventListener('click', (event) => {
    const cover = event.target.closest('.book-card a')?.querySelector('.cover');
    if (cover) {
        cover.style.viewTransitionName = 'book-cover';
    }
});
window.addEventListener('pageshow', () => {
    grid.querySelectorAll('.cover').forEach((cover) => { cover.style.viewTransitionName = ''; });
});

showPage();

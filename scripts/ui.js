// Shared page parts for every page: a question box instead of window.confirm(), short notes (toasts),
// field checks shown under each field instead of the browser's bubbles, and the top bar's scroll look.

// Wrapped, so its names never clash with the page's own scripts. askFirst() and toast() are shared on window.
(() => {
const isCalm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function make(tag, text = '', className = '') {
    const element = document.createElement(tag);
    element.textContent = text;   // textContent, so a message can never run as HTML
    if (className !== '') {
        element.className = className;
    }
    return element;
}

// ---- Question box ----

/**
 * Asks a question in a box on the page. Resolves true for yes.
 * { title, text, yes, no, isDanger, details: [[name, value], ...] }
 */
const ICONS = {
    ask: '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.3a2.5 2.5 0 1 1 3.4 2.3c-.6.3-1 .8-1 1.5v.4"/><path d="M12 16.8h.01"/>',
    warn: '<path d="M12 3.5 2.8 19.5h18.4z"/><path d="M12 10v4"/><path d="M12 16.9h.01"/>',
    good: '<circle cx="12" cy="12" r="9"/><path d="m8 12.3 2.7 2.7L16.2 9.4"/>',
    bad: '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.3"/><path d="M12 16.3h.01"/>',
    close: '<path d="M6 6l12 12M18 6 6 18"/>',
};

/** One of the icons above, as an <svg>. Our own fixed markup, never text from the server. */
function svg(name) {
    const holder = document.createElement('span');
    holder.innerHTML = `<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name]}</svg>`;
    return holder.firstChild;
}

/** The round × in the corner of a box. */
function closeButton(onClose) {
    const button = make('button', '', 'sheet-x');
    button.type = 'button';
    button.setAttribute('aria-label', 'Close');
    button.append(svg('close'));
    button.addEventListener('click', onClose);
    return button;
}

window.askFirst = function askFirst(options) {
    const settings = typeof options === 'string' ? { text: options } : options;
    const box = make('dialog', '', `sheet ask${settings.isDanger ? ' is-danger' : ''}`);
    const mark = make('span', '', 'ask-mark');
    mark.append(svg(settings.isDanger ? 'warn' : 'ask'));
    const title = make('h2', settings.title ?? 'Please confirm');
    title.id = `sheet-${Date.now()}`;
    box.setAttribute('aria-labelledby', title.id);
    box.append(mark, title);

    if (settings.text) {
        box.append(make('p', settings.text));
    }
    if (settings.details?.length) {
        const list = make('dl', '', 'sheet-details');
        settings.details.forEach(([name, value]) => list.append(make('dt', name), make('dd', value)));
        box.append(list);
    }

    const actions = make('div', '', 'sheet-actions');
    const no = make('button', settings.no ?? 'Go back', 'plain');
    const yes = make('button', settings.yes ?? 'Yes, go ahead', settings.isDanger ? 'danger-full' : '');
    no.type = yes.type = 'button';
    actions.append(no, yes);
    box.append(actions);
    document.body.append(box);

    return new Promise((resolve) => {
        const close = (answer) => {
            box.classList.add('closing');
            window.setTimeout(() => { box.close(); box.remove(); }, isCalm ? 0 : 160);
            resolve(answer);
        };
        no.addEventListener('click', () => close(false));
        yes.addEventListener('click', () => close(true));
        box.prepend(closeButton(() => close(false)));
        box.addEventListener('cancel', (event) => { event.preventDefault(); close(false); });
        box.addEventListener('click', (event) => { if (event.target === box) { close(false); } });   // a click outside the box
        box.showModal();
        yes.focus();
    });
};

// ---- Toasts ----

function toastRegion() {
    let region = document.getElementById('toasts');
    if (region === null) {
        region = make('div', '', 'toasts');
        region.id = 'toasts';
        region.setAttribute('role', 'status');
        region.setAttribute('aria-live', 'polite');
        document.body.append(region);
    }
    return region;
}

/** A short note in the corner. kind: 'good' or 'bad'. */
window.toast = function toast(text, kind = 'good') {
    const note = make('div', '', `toast ${kind}`);
    const mark = make('span', '', 'toast-mark');
    mark.append(svg(kind === 'bad' ? 'bad' : 'good'));
    note.append(mark, make('span', text));
    const shut = make('button', '×', 'shut');
    shut.type = 'button';
    shut.setAttribute('aria-label', 'Close');
    note.append(shut);
    toastRegion().append(note);

    const remove = () => {
        note.classList.add('closing');
        window.setTimeout(() => note.remove(), isCalm ? 0 : 200);
    };
    shut.addEventListener('click', remove);
    window.setTimeout(remove, 6000);
};

// A "done" message from the server also shows as a toast. It stays in the page for screen readers.
document.querySelectorAll('p.good[role="status"]').forEach((message) => {
    window.toast(message.textContent);
    message.classList.add('quiet');
});
// The ?done= in the address is taken away, so a reload doesn't show the note again.
if (new URLSearchParams(window.location.search).has('done')) {
    const address = new URL(window.location.href);
    address.searchParams.delete('done');
    window.history.replaceState(window.history.state, '', address);
}

// ---- Loading: a thin bar at the top while the server works, and a spinner on the button that was pressed ----

const loadBar = make('div', '', 'load-bar');
loadBar.setAttribute('aria-hidden', 'true');
document.body.append(loadBar);
let pressed = null;        // the last button pressed outside a question box, and when
let pressedAt = 0;
let working = 0;           // requests still waiting for an answer
let isLeaving = false;     // the page is going to another page: keep showing that it is busy

/** Shows (or stops showing) that a button is working. Shared, so page scripts can use it too. */
window.setBusy = function setBusy(button, isBusy) {
    if (!(button instanceof HTMLElement)) {
        return;
    }
    button.classList.toggle('is-loading', isBusy);
    if (isBusy) {
        button.setAttribute('aria-busy', 'true');
    } else {
        button.removeAttribute('aria-busy');
    }
};

function showWorking() {
    document.documentElement.classList.add('is-busy');
}

function stopWorking() {
    if (working === 0 && !isLeaving) {
        document.documentElement.classList.remove('is-busy');
    }
}

document.addEventListener('click', (event) => {
    const button = event.target.closest?.('button, .button');
    if (button && !button.closest('dialog.ask, .toast')) {
        pressed = button;
        pressedAt = Date.now();
    }
}, true);
document.addEventListener('submit', (event) => {
    const button = event.submitter ?? event.target.querySelector('button[type="submit"], button:not([type])');
    if (button) {
        pressed = button;
        pressedAt = Date.now();
    }
}, true);

// Every request a page script sends (forms, the desk, payments, checklists) shows the bar and the spinner.
const plainFetch = window.fetch.bind(window);
window.fetch = async function fetchWithLoading(input, init) {
    const button = Date.now() - pressedAt < 8000 ? pressed : null;
    pressed = null;
    working += 1;
    showWorking();
    window.setBusy(button, true);
    try {
        return await plainFetch(input, init);
    } finally {
        working -= 1;
        // A moment later, so a form that moves on to the next page keeps its spinner until it goes.
        window.setTimeout(() => {
            if (!isLeaving) {
                window.setBusy(button, false);
            }
            stopWorking();
        }, 150);
    }
};

// Going to another page of ours: a link, or a form the browser sends itself (search filters, log out).
document.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
        || link.target === '_blank' || link.hasAttribute('download') || link.origin !== window.location.origin
        || (link.pathname === window.location.pathname && link.search === window.location.search && link.hash !== '')) {
        return;
    }
    showWorking();
});
document.addEventListener('submit', (event) => {
    const form = event.target;
    const button = event.submitter ?? form.querySelector?.('button[type="submit"], button:not([type])');
    // Checked after every script had its turn, so a form a script sends itself (forms.js, the desk) is left alone.
    window.setTimeout(() => {
        if (!event.defaultPrevented && form instanceof HTMLFormElement) {
            isLeaving = true;
            showWorking();
            window.setBusy(button, true);
        }
    }, 0);
});
window.addEventListener('beforeunload', () => { isLeaving = true; });
// Coming back with the browser's Back button shows the old page as it was: clear what was busy.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        isLeaving = false;
        working = 0;
        document.querySelectorAll('.is-loading').forEach((button) => window.setBusy(button, false));
        stopWorking();
    }
});

// ---- Field checks ----

function fieldMessage(input) {
    const state = input.validity;
    if (state.valueMissing) {
        return input.type === 'checkbox' ? 'Tick this to go on.' : 'Please fill this in.';
    }
    if (state.typeMismatch && input.type === 'email') {
        return 'Enter an email like name@example.com.';
    }
    if (state.tooShort) {
        return `Use at least ${input.minLength} characters.`;
    }
    return input.validationMessage;
}

function clearFieldMessages(form) {
    form.querySelectorAll('[data-field-check]').forEach((message) => message.remove());
}

// Runs before forms.js (capture), so a form with empty fields is never sent.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    clearFieldMessages(form);
    if (form.checkValidity()) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    let first = null;

    Array.from(form.elements).forEach((input) => {
        if (!input.willValidate || input.validity.valid) {
            return;
        }
        const message = make('p', fieldMessage(input), 'error');
        message.dataset.fieldCheck = '';
        message.id = `${input.id || input.name}-check`;
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', message.id);
        (input.closest('label.check, .password-wrap') ?? input).after(message);
        first ??= input;
    });
    first?.focus();
}, true);

// The browser's own bubbles are replaced by the messages above.
document.querySelectorAll('form').forEach((form) => { form.noValidate = true; });

// A fixed field clears its message.
document.addEventListener('input', (event) => {
    const input = event.target;
    if (input.getAttribute?.('aria-invalid') === 'true' && input.validity?.valid) {
        input.removeAttribute('aria-invalid');
        document.getElementById(input.getAttribute('aria-describedby') ?? '')?.remove();
        input.removeAttribute('aria-describedby');
    }
});

// ---- Boxes on the page (<dialog>) ----

// New browsers open them by themselves (command="show-modal"). Older ones use data-open and data-close.
if (!('command' in HTMLButtonElement.prototype)) {
    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-open]');
        const closer = event.target.closest('[data-close]');
        if (opener) {
            document.getElementById(opener.dataset.open)?.showModal();
        } else if (closer) {
            closer.closest('dialog')?.close();
        }
    });
}
// A box the server wants shown right away, e.g. a summary after a finished run.
document.querySelectorAll('dialog[data-show]').forEach((box) => box.showModal());

// A click on the dimmed page around a box closes it, and so does the × in its corner.
document.querySelectorAll('dialog.sheet').forEach((box) => {
    box.addEventListener('click', (event) => { if (event.target === box) { box.close(); } });
    if (!box.querySelector(':scope > .sheet-x')) {
        box.prepend(closeButton(() => box.close()));
    }
});

// A click anywhere on a table row opens its details box, like its Details button.
document.querySelectorAll('table.rows-open tbody tr').forEach((row) => {
    const opener = row.querySelector('[commandfor], [data-open]') ?? row.querySelector('a[href]');
    row.addEventListener('click', (event) => {
        if (opener && !event.target.closest('a, button, input, select, label')) {
            if (opener.matches("a[href]")) {
                window.location.assign(opener.href);
                return;
            }
            document.getElementById(opener.getAttribute("commandfor") ?? opener.dataset.open)?.showModal();
        }
    });
});

// A Back button goes back to the page before, when that page was ours. Otherwise it follows its link.
document.querySelectorAll('[data-back]').forEach((button) => {
    button.addEventListener('click', (event) => {
        if (document.referrer.startsWith(window.location.origin) && window.history.length > 1) {
            event.preventDefault();
            window.history.back();
        }
    });
});

// ---- Drop zones: drag a picture onto the box, or click it to choose one. A preview shows what will be uploaded. ----

document.querySelectorAll('.drop-zone').forEach((zone) => {
    const input = zone.querySelector('input[type="file"]');
    const name = zone.querySelector('[data-drop-name]');
    const emptyText = name?.textContent ?? '';
    let preview = null;

    const show = () => {
        const file = input.files[0];
        zone.classList.toggle('has-file', file !== undefined);
        if (name) {
            name.textContent = file ? `${file.name} · ${(file.size / 1048576).toFixed(2)} MB` : emptyText;
        }
        preview?.remove();
        preview = null;
        if (file && file.type.startsWith('image/')) {
            preview = make('img', '', 'drop-preview');
            preview.alt = '';
            preview.src = URL.createObjectURL(file);
            preview.addEventListener('load', () => URL.revokeObjectURL(preview.src), { once: true });
            zone.prepend(preview);
        }
    };
    input.addEventListener('change', show);
    ['dragenter', 'dragover'].forEach((type) => zone.addEventListener(type, (event) => {
        event.preventDefault();
        zone.classList.add('is-over');
    }));
    ['dragleave', 'drop'].forEach((type) => zone.addEventListener(type, (event) => {
        event.preventDefault();
        zone.classList.remove('is-over');
    }));
    zone.addEventListener('drop', (event) => {
        if (event.dataTransfer?.files.length) {
            input.files = event.dataTransfer.files;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            show();
        }
    });
});

// ---- Show password ----

document.querySelectorAll('input[type="password"]').forEach((input) => {
    const button = make('button', 'Show', 'reveal-button');
    button.type = 'button';
    button.setAttribute('aria-pressed', 'false');
    button.setAttribute('aria-label', 'Show password');
    const wrap = make('span', '', 'password-wrap');
    input.before(wrap);
    wrap.append(input, button);
    button.addEventListener('click', () => {
        const isShown = input.type === 'password';
        input.type = isShown ? 'text' : 'password';
        button.textContent = isShown ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', String(isShown));
    });
});

// ---- Parts that slide in as they come on screen (styles: .reveal) ----

const hidden = document.querySelectorAll('.reveal');
if ('IntersectionObserver' in window && !isCalm) {
    const watcher = new IntersectionObserver((entries) => {
        entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
            entry.target.classList.add('shown');
            watcher.unobserve(entry.target);
        });
    }, { rootMargin: '0px 0px -8% 0px' });
    hidden.forEach((part) => watcher.observe(part));
} else {
    hidden.forEach((part) => part.classList.add('shown'));
}


// ---- Table tools: search, filter, sort and pages, for tables the server sends whole ----
// Lists with many rows are paged by the server instead (data-server), and sort with links in their headings.

const PAGE_ROWS = 10;
const cellValue = (row, index) => (row.cells[index]?.dataset.sort ?? row.cells[index]?.textContent ?? '').trim();

function compareValues(a, b) {
    const numberA = Number(a.replace(/[₱,\s]/g, ''));
    const numberB = Number(b.replace(/[₱,\s]/g, ''));
    if (a !== '' && b !== '' && Number.isFinite(numberA) && Number.isFinite(numberB)) {
        return numberA - numberB;
    }
    const dateA = Date.parse(a);
    const dateB = Date.parse(b);
    if (!Number.isNaN(dateA) && !Number.isNaN(dateB) && /\d{4}/.test(a + b)) {
        return dateA - dateB;
    }
    return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
}

document.querySelectorAll('table.data-table:not([data-server]):not([data-plain])').forEach((table) => {
    const body = table.tBodies[0];
    const rows = body ? Array.from(body.rows) : [];
    const headings = Array.from(table.tHead?.rows[0]?.cells ?? []);
    const isAlwaysTools = table.hasAttribute('data-tools');   // search and pages even for a short list
    if (rows.length < (isAlwaysTools ? 1 : 2) || headings.length === 0) {
        return;
    }
    const state = { words: [], filters: new Map(), sortIndex: -1, isDown: false, page: 1 };
    const anchor = table.closest('.table-scroll') ?? table;   // a table in its own scroll box keeps the tools outside it
    const nothing = make('p', 'Nothing matches the search.', 'muted-small table-nothing');
    nothing.hidden = true;
    const tools = make('div', '', 'table-tools');
    const pager = make('nav', '', 'pagination');
    pager.setAttribute('aria-label', 'Pages');

    // Search, when there is enough to search
    if (rows.length > 5 || isAlwaysTools) {
        const search = make('label', '', 'search small');
        search.innerHTML = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>';
        const input = make('input');
        input.type = 'search';
        input.placeholder = 'Search this table';
        input.setAttribute('aria-label', 'Search this table');
        search.append(input);
        input.addEventListener('input', () => {
            state.words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
            state.page = 1;
            show();
        });
        tools.append(search);
    }

    // A filter for each column marked data-filter, with the values it holds
    headings.forEach((heading, index) => {
        if (!heading.hasAttribute('data-filter')) {
            return;
        }
        const values = [...new Set(rows.map((row) => cellValue(row, index)).filter(Boolean))].sort(compareValues);
        const select = make('select');
        select.setAttribute('aria-label', `Filter by ${heading.textContent.trim()}`);
        select.append(new Option(`All: ${heading.textContent.trim()}`, ''), ...values.map((value) => new Option(value, value)));
        select.addEventListener('change', () => {
            state.filters.set(index, select.value);
            state.page = 1;
            show();
        });
        tools.append(select);
    });

    // Sorting by a click on a heading
    headings.forEach((heading, index) => {
        if (heading.hasAttribute('data-nosort') || heading.textContent.trim() === '') {
            return;
        }
        const button = make('button', heading.textContent.trim(), 'sorter');
        button.type = 'button';
        button.append(make('span', '', 'arrow'));
        heading.replaceChildren(button);
        heading.setAttribute('aria-sort', 'none');
        button.addEventListener('click', () => {
            state.isDown = state.sortIndex === index ? !state.isDown : false;
            state.sortIndex = index;
            headings.forEach((other) => other.hasAttribute('aria-sort') && other.setAttribute('aria-sort', 'none'));
            heading.setAttribute('aria-sort', state.isDown ? 'descending' : 'ascending');
            show();
        });
    });

    function show() {
        const found = rows.filter((row) => {
            const text = row.textContent.toLowerCase();
            return state.words.every((word) => text.includes(word))
                && [...state.filters].every(([index, value]) => value === '' || cellValue(row, index) === value);
        });
        if (state.sortIndex >= 0) {
            found.sort((a, b) => compareValues(cellValue(a, state.sortIndex), cellValue(b, state.sortIndex)) * (state.isDown ? -1 : 1));
        }
        const pages = Math.max(1, Math.ceil(found.length / PAGE_ROWS));
        state.page = Math.min(state.page, pages);
        const shown = found.slice((state.page - 1) * PAGE_ROWS, state.page * PAGE_ROWS);
        rows.forEach((row) => { row.hidden = !shown.includes(row); });
        body.append(...found);
        nothing.hidden = found.length > 0;

        pager.replaceChildren(make('span', `${found.length} found${pages > 1 ? `, page ${state.page} of ${pages}` : ''}`));
        if (pages > 1) {
            const links = make('span', '', 'page-links');
            const add = (label, page, isHere = false) => {
                const button = make('button', label);
                button.type = 'button';
                if (isHere) { button.setAttribute('aria-current', 'page'); }
                button.addEventListener('click', () => { state.page = page; show(); });
                links.append(button);
            };
            if (state.page > 1) { add('Previous', state.page - 1); }
            for (let page = 1; page <= pages; page += 1) { add(String(page), page, page === state.page); }
            if (state.page < pages) { add('Next', state.page + 1); }
            pager.append(links);
        }
    }

    if (tools.children.length) {
        anchor.before(tools);
    }
    anchor.after(nothing);
    if (rows.length > PAGE_ROWS || tools.children.length) {
        nothing.after(pager);
    }
    show();
});

// ---- Top bar ----

const topbar = document.querySelector('.glass');
if (topbar !== null) {
    const look = () => topbar.classList.toggle('scrolled', window.scrollY > 12);
    look();
    window.addEventListener('scroll', look, { passive: true });

    // The phone menu slides in from the right.
    const menuButton = document.getElementById('nav_button');
    const setMenu = (isOpen) => {
        topbar.classList.toggle('open', isOpen);
        document.body.classList.toggle('menu-open', isOpen);
        menuButton.setAttribute('aria-expanded', String(isOpen));
        if (isOpen) {
            topbar.querySelector('.nav-panel a, .nav-panel button:not(.nav-close)')?.focus();
        }
    };
    menuButton?.addEventListener('click', () => setMenu(!topbar.classList.contains('open')));
    document.getElementById('nav_close')?.addEventListener('click', () => { setMenu(false); menuButton.focus(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && topbar.classList.contains('open')) { setMenu(false); menuButton.focus(); } });
    document.addEventListener('click', (event) => {
        // A click on the dimmed page, or on a link to a part of this page, closes it.
        if (topbar.classList.contains('open') && (!topbar.contains(event.target) || event.target === topbar || event.target.closest('.navlinks a'))) {
            setMenu(false);
        }
    });

    // Shows which part of the landing page is in the middle of the screen, or none.
    const links = Array.from(topbar.querySelectorAll('a[href*="#"]'));
    const parts = links.map((link) => document.getElementById(link.hash.slice(1))).filter(Boolean);
    let waiting = false;
    const mark = () => {
        waiting = false;
        const middle = window.innerHeight * 0.45;
        const part = parts.find((element) => {
            const box = element.getBoundingClientRect();
            return box.top <= middle && box.bottom >= middle;
        });
        links.forEach((link) => link.classList.toggle('here', part !== undefined && link.hash === `#${part.id}`));
    };
    if (parts.length) {
        window.addEventListener('scroll', () => {
            if (!waiting) {
                waiting = true;
                requestAnimationFrame(mark);
            }
        }, { passive: true });
        mark();
    }
}

// ---- Tabs inside one page (Policies): [data-tab-set] holds buttons with role="tab" and aria-controls ----
// One panel shows at a time. The open tab is kept in the address (#lost-books), so a reload or a save opens it again.
// Without JavaScript every panel simply shows.
document.querySelectorAll('[data-tab-set]').forEach((set) => {
    const tabs = Array.from(set.querySelectorAll('[role="tab"]'));
    const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls')));
    const choose = (chosen, keep) => {
        tabs.forEach((tab, index) => {
            const isOn = tab === chosen;
            tab.setAttribute('aria-selected', String(isOn));
            tab.tabIndex = isOn ? 0 : -1;
            panels[index].hidden = !isOn;
        });
        if (keep) {
            window.history.replaceState(window.history.state, '', `#${chosen.dataset.tab}`);
        }
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => choose(tab, true));
        tab.addEventListener('keydown', (event) => {
            const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
            if (step !== undefined) {
                event.preventDefault();
                const next = tabs[(index + step + tabs.length) % tabs.length];
                choose(next, true);
                next.focus();
            }
        });
    });
    choose(tabs.find((tab) => `#${tab.dataset.tab}` === window.location.hash) ?? tabs[0], false);
    set.classList.add('is-tabbed');
});

// A button with data-copy="text" copies that text, e.g. the card number on My card.
document.querySelectorAll('[data-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
        const text = button.dataset.copy;
        let copied = false;
        try {
            await navigator.clipboard.writeText(text);
            copied = true;
        } catch {
            // Older browsers, or a page the browser doesn't trust with the clipboard: copy from a hidden text box.
            const box = make('textarea', '', 'unseen');
            box.value = text;
            box.setAttribute('readonly', '');
            document.body.append(box);
            box.select();
            copied = document.execCommand('copy');
            box.remove();
        }
        if (!copied) {
            toast('Couldn\'t copy. Select the number and copy it by hand.', 'bad');
            return;
        }
        const label = button.querySelector('[data-copy-label]');
        if (label) {
            label.textContent = 'Copied';
            window.setTimeout(() => { label.textContent = 'Copy'; }, 2000);
        }
        toast(`${button.dataset.copyName ?? 'Text'} copied.`);
    });
});
})();

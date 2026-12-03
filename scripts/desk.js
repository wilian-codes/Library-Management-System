// The desk screen. A scanner types into a box and presses Enter.
// Checkout: the member's card in the first box, books in the second. Their books on the hold shelf are listed
// so they can be picked up in the same checkout. Return: books only.
// Nothing is saved until Finalize, and the server checks everything again then.

const desk = document.getElementById('desk');
const mode = desk.dataset.mode;                  // checkout or return
const isCheckout = mode === 'checkout';
const isReturn = mode === 'return';
const conditions = JSON.parse(desk.dataset.conditions);
const memberText = document.getElementById('member_text');
const scanText = document.getElementById('scan_text');
const scanButton = document.querySelector('#scan button');
const message = document.getElementById('message');
const memberPanel = document.getElementById('member');
const itemRows = document.getElementById('items');
const basketEmpty = document.getElementById('basket_empty');
const basketCount = document.getElementById('basket_count');
const finishButton = document.getElementById('finish');
const summary = document.getElementById('summary');
const pickupCard = document.getElementById('pickup');
const memberHint = memberPanel?.innerHTML ?? '';   // our own markup, put back on Start over

let member = null;
let basket = [];     // { id, text, detail, kind, late, condition }
let busy = false;    // one request at a time, so a double scan can't send twice

// ---- Small helpers ----

/** Makes an element. Text always goes in as text, never as HTML. */
function make(tag, text = '', className = '') {
    const element = document.createElement(tag);
    element.textContent = text;
    if (className !== '') {
        element.className = className;
    }
    return element;
}

function say(text, isGood = false) {
    message.textContent = text;
    message.className = text === '' ? '' : (isGood ? 'good' : 'alert');
    if (isGood && text !== '') {
        window.toast(text);
    }
}

// A card number: 3F2A-91C0-7B44. Typed ones may leave out the dashes; in the book box only the printed form counts,
// so a 12-digit book barcode is never taken for a card.
const isCard = (text) => /^[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{4}$/i.test(text);
const isPrintedCard = (text) => /^[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}$/i.test(text);
const focusNext = () => (isCheckout && member === null ? memberText : scanText)?.focus();

/** Returns the answer, or null after showing the error. */
async function send(action, fields = {}) {
    if (busy) {
        return null;
    }

    busy = true;
    const data = new FormData();
    data.set('csrf_token', desk.dataset.token);
    data.set('action', action);
    if (member) {
        data.set('member', member.id);
    }
    basket.forEach((item) => data.append('copies[]', item.id));
    Object.entries(fields).forEach(([name, value]) => (Array.isArray(value) ? value.forEach((one) => data.append(name, one)) : data.set(name, value)));

    try {
        const response = await fetch(desk.dataset.api, { method: 'POST', body: data });
        const answer = await response.json();
        if (answer.error) {
            say(answer.error);
            if (answer.receipts?.length) {
                showSummary(answer.receipts, 'Partly saved');
            }
            return null;
        }
        say('');
        return answer;
    } catch {
        say('The server did not answer. Check the member\'s books before trying again.');
        return null;
    } finally {
        busy = false;
        focusNext();
    }
}

// ---- Member (checkout) ----

function showMember(shown) {
    member = shown;
    if (!memberPanel) {
        return;
    }
    if (scanText) {
        scanText.disabled = member === null;
        scanButton.disabled = member === null;
    }
    showPickup();
    if (member === null) {
        memberPanel.innerHTML = memberHint;
        return;
    }

    memberPanel.replaceChildren();
    const head = make('div', '', 'member-head');
    const avatar = make('span', member.name.split(' ').map((part) => part.charAt(0)).slice(0, 2).join(''), 'avatar big');
    avatar.setAttribute('aria-hidden', 'true');
    const names = make('div');
    names.append(make('h2', member.name), make('p', member.type, 'muted'));
    head.append(avatar, names);
    memberPanel.append(make('p', 'Serving', 'eyebrow'), head);

    const facts = make('dl', '', 'member-facts');
    [['Card no.', member.card], ['Limit', member.limit], ['Out or waiting', String(member.books.length)]].forEach(([name, value]) => facts.append(make('dt', name), make('dd', value)));
    memberPanel.append(facts);

    if (member.problems.length === 0) {
        memberPanel.append(make('p', 'Can borrow', 'badge ok'));
    }
    member.problems.forEach((problem) => memberPanel.append(make('p', problem, 'alert')));

    if (member.books.length) {
        memberPanel.append(make('h3', 'Their books'));
        const list = make('ul', '', 'lines');
        member.books.forEach((book) => {
            const line = make('li');
            line.append(make('span', book.text), make('span', book.status, 'badge'));
            list.append(line);
        });
        memberPanel.append(list);
    }

    if (member.penalties.length) {
        memberPanel.append(make('h3', 'Penalties'));
        const list = make('ul', '', 'lines penalties');
        member.penalties.forEach((penalty) => {
            const line = make('li');
            const text = make('div');
            text.append(make('span', penalty.type, 'badge bad'), make('p', penalty.text), make('small', penalty.until, 'muted-small'));
            line.append(text);
            const actions = make('div', '', 'actions');
            if (penalty.can_replace) {
                addButton(actions, 'Replacement received', {
                    title: 'Replacement received?',
                    text: 'Did they bring the same title, same or newer edition (or one you approve)? Add the new copy on the book page afterwards.',
                    yes: 'Yes, received',
                }, () => send('replaced', { penalty: penalty.id }));
            }
            if (actions.children.length) {
                line.append(actions);
            }
            list.append(line);
        });
        memberPanel.append(list);
    }

    const actions = make('div', '', 'actions member-actions');
    if (member.can_renew) {
        addButton(actions, 'Renew', 'Renew every book they have out?', () => send('renew'));
    }
    // Money is taken on the Transactions page; the desk only says that a payment is waiting.
    if (member.pay_note) {
        memberPanel.append(make('p', member.pay_note, 'badge wait chosen-plan'));
    }
    if (actions.children.length) {
        memberPanel.append(actions);
    }
}

/** Their books on the hold shelf, in shelf order. A scanned one is ticked. */
function showPickup() {
    if (!pickupCard) {
        return;
    }
    const ready = member?.ready ?? [];
    pickupCard.hidden = ready.length === 0;
    const list = document.getElementById('pickup_list');
    list.replaceChildren();
    const scanned = new Set(basket.map((item) => item.id));
    document.getElementById('pickup_count').textContent = `${ready.filter((book) => scanned.has(book.id)).length} of ${ready.length}`;

    ready.forEach((book) => {
        const isScanned = scanned.has(book.id);
        const line = make('li', '', isScanned ? 'is-scanned' : '');
        const text = make('div');
        text.append(make('span', book.call, 'call'), make('strong', book.title), make('small', book.until, 'muted-small'));
        line.append(text);
        if (isScanned) {
            line.append(make('span', 'In this checkout', 'badge ok'));
        } else {
            const add = make('button', 'Add to checkout', 'small-button approve');
            add.type = 'button';
            add.setAttribute('aria-label', `Add ${book.call} to this checkout`);
            add.addEventListener('click', () => addBook(book.barcode));
            line.append(add);
        }
        list.append(line);
    });
    const addAll = document.getElementById('pickup_all');
    if (addAll) {
        addAll.hidden = ready.every((book) => scanned.has(book.id));
    }
}

function addButton(parent, label, question, work) {
    const button = make('button', label, 'small-button');
    button.type = 'button';
    button.addEventListener('click', async () => {
        if (question !== '' && !await window.askFirst(question)) {
            return;
        }
        const answer = await work();
        if (answer) {
            showAnswer(answer);
        }
    });
    parent.append(button);
}

function showAnswer(answer) {
    if (answer.member) {
        showMember(answer.member);
    }
    if (answer.note) {
        say(answer.note, true);
    }
    const receipts = answer.receipts ?? (answer.receipt ? [answer.receipt] : []);
    if (receipts.length) {
        showSummary(receipts);
    }
}

// ---- Summary ----

let shownReceipts = [];

function showSummary(receipts, heading = receipts.length === 1 ? receipts[0].title : 'Receipts') {
    const body = document.getElementById('summary_body');
    body.replaceChildren();
    shownReceipts = receipts;
    document.getElementById('summary_title').textContent = heading;
    receipts.forEach((receipt) => body.append(window.receiptView(receipt)));
    if (!summary.open) {
        summary.showModal();
    }
}

document.getElementById('close_summary').addEventListener('click', () => summary.close());
document.getElementById('print_summary').addEventListener('click', () => window.printReceipts(shownReceipts));

// Every book on the hold shelf for this member, added one after the other.
document.getElementById('pickup_all')?.addEventListener('click', async () => {
    const scanned = new Set(basket.map((item) => item.id));
    for (const book of (member?.ready ?? []).filter((one) => !scanned.has(one.id))) {
        await addBook(book.barcode);
    }
});
summary.addEventListener('close', focusNext);

// ---- Basket ----

function showBasket() {
    itemRows.replaceChildren();
    basketEmpty.hidden = basket.length > 0;
    basketCount.textContent = String(basket.length);
    finishButton.disabled = basket.length === 0 || (isCheckout && member === null);
    showPickup();

    basket.forEach((item) => {
        const row = make('tr');
        const book = make('td');
        book.dataset.label = 'Book';
        book.append(make('strong', item.text));
        const detail = make('td', item.detail ?? '');
        detail.dataset.label = 'What happens';
        if (item.late) {
            detail.append(make('small', item.late, 'note'));
        }
        row.append(book, detail);

        if (isReturn) {
            const cell = make('td');
            cell.dataset.label = 'Condition';
            if (item.kind === 'loan') {
                const select = make('select');
                select.setAttribute('aria-label', `Condition of ${item.text}`);
                Object.entries(conditions).forEach(([value, label]) => {
                    const option = make('option', label);
                    option.value = value;
                    option.selected = value === item.condition;
                    select.append(option);
                });
                select.addEventListener('change', () => { item.condition = select.value; });
                cell.append(select);
            }
            row.append(cell);
        }

        const remove = make('button', 'Remove', 'small-button');
        remove.type = 'button';
        remove.setAttribute('aria-label', `Remove ${item.text}`);
        remove.addEventListener('click', () => {
            basket = basket.filter((other) => other !== item);
            showBasket();
            focusNext();
        });
        const cell = make('td');
        cell.append(remove);
        row.append(cell);
        itemRows.append(row);
    });
}

function startOver() {
    basket = [];
    showMember(null);
    showBasket();
    say('');
    if (memberText) {
        memberText.value = '';
    }
    focusNext();
}

async function addBook(text) {
    const answer = await send(`scan_${mode}`, { text });
    if (!answer) {
        return;
    }
    // A typed call number could be someone else's book, so ask.
    if (answer.item.typed && !await window.askFirst(answer.item.question || `Return ${answer.item.text} from ${answer.item.borrower}?`)) {
        return;
    }
    basket.push({ ...answer.item, condition: 'OK' });
    showBasket();
    window.toast(`Added ${answer.item.text}.`);
}

/**
 * The card only says who it should be. A card number can be typed or photographed,
 * so the member is served only after the desk compares their ID with what the server sent.
 */
async function confirmId(person) {
    if (basket.length > 0 && !await window.askFirst({ title: 'Start with another member?', text: 'The scanned books are not checked out yet.', yes: 'Start over' })) {
        return null;
    }
    const isSure = await window.askFirst({
        title: 'Check their ID',
        text: person.check,
        details: [['Name', person.name], ['Member', person.type], ['Card no.', person.card]],
        yes: 'ID matches',
        no: 'Does not match',
    });
    if (!isSure) {
        say('Not served. Without a matching ID, they can still read inside.');
        return null;
    }
    basket = [];
    showBasket();
    const answer = await send('open', { member: person.id, saw_id: '1' });
    if (answer) {
        showAnswer(answer);
        showBasket();
        if (memberText) {
            memberText.value = answer.member.card;   // stays, so the desk sees whose card it is
        }
        window.toast(`Serving ${answer.member.name}.`);
    }
    return answer;
}

async function findCard(text) {
    const answer = await send('card', { text });
    if (answer) {
        await confirmId(answer.person);
    }
}

// ---- Events ----

// A click in the card box selects the number, so the next scan or typing replaces it.
memberText?.addEventListener('focus', () => memberText.select());

document.getElementById('member_form')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const text = memberText.value.trim();
    if (text === '' || busy) {
        return;
    }
    if (!isCard(text)) {
        say('That is not a card number. It looks like 3F2A-91C0-7B44. No card? Search by name below.');
        return;
    }
    await findCard(text);
});

document.getElementById('scan').addEventListener('submit', async (event) => {
    event.preventDefault();
    const text = scanText.value.trim();
    scanText.value = '';
    if (text === '' || busy) {
        return;
    }
    // A member card scanned into the book box starts with that member.
    if (isCheckout && isPrintedCard(text)) {
        await findCard(text);
        return;
    }
    await addBook(text);
});

finishButton.addEventListener('click', async () => {
    if (basket.length === 0) {
        return;
    }
    const titles = basket.map((item) => item.text);
    const question = {
        checkout: { title: `Check out ${basket.length} ${basket.length === 1 ? 'book' : 'books'}?`, details: [['Member', member?.name ?? ''], ['Books', titles.join(', ')]], yes: 'Check out' },
        return: { title: `Finalize ${basket.length} ${basket.length === 1 ? 'book' : 'books'}?`, details: [['Returned', String(basket.filter((item) => item.kind === 'loan').length)], ['Read inside or found', String(basket.filter((item) => item.kind !== 'loan').length)], ['Books', titles.join(', ')]], yes: 'Finalize' },
    }[mode];
    if (!await window.askFirst(question)) {
        return;
    }

    const fields = {};
    if (isReturn) {
        basket.filter((item) => item.kind === 'loan').forEach((item) => { fields[`condition_${item.id}`] = item.condition; });
        fields['found[]'] = basket.filter((item) => item.kind !== 'loan').map((item) => item.id);
    }
    const count = basket.length;
    const answer = await send(mode, fields);
    if (answer) {
        basket = [];
        showBasket();
        showAnswer(answer);
        const books = `${count} ${count === 1 ? 'book' : 'books'}`;
        window.toast(isCheckout ? `Checked out ${books} to ${answer.receipt?.name ?? 'the member'}. The receipt was sent.` : `${books} taken in. The receipts were sent.`);
    }
});

document.getElementById('clear').addEventListener('click', async () => {
    if (basket.length === 0 || await window.askFirst({ title: 'Start over?', text: 'The scanned books are taken off this list. Nothing was saved yet.', yes: 'Start over' })) {
        startOver();
    }
});

document.getElementById('search')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const list = document.getElementById('found');
    const answer = await send('search', { search: document.getElementById('search_text').value });
    list.replaceChildren();
    if (!answer) {
        return;
    }
    if (answer.found.length === 0) {
        list.append(make('li', 'Nobody found.'));
    }
    answer.found.forEach((person) => {
        const item = make('li');
        item.append(make('span', `${person.name}, ${person.type}`));
        const choose = make('button', 'Serve', 'small-button');
        choose.type = 'button';
        choose.addEventListener('click', async () => {
            const opened = await confirmId(person);
            if (opened) {
                list.replaceChildren();
                document.getElementById('fallback').open = false;
            }
        });
        item.append(choose);
        list.append(item);
    });
});

showBasket();
focusNext();

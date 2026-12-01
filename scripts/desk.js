// The desk screen. A scanner types into the box and presses Enter.
// Nothing is saved until Finish, and the server checks everything again then.

const desk = document.getElementById('desk');
const mode = desk.dataset.mode;                  // checkout, return, hold or sweep
const isReturn = mode === 'return';
const needsMember = mode === 'checkout';
const conditions = JSON.parse(desk.dataset.conditions);
const scanText = document.getElementById('scan_text');
const message = document.getElementById('message');
const memberPanel = document.getElementById('member');
const basketPanel = document.getElementById('basket');
const itemRows = document.getElementById('items');
const receipts = document.getElementById('receipts');

let member = null;
let basket = [];     // { id, text, detail, borrower, condition }
let busy = false;    // one request at a time, so a double scan can't send twice

// ---- Small helpers ----

/** Makes an element. Text always goes in as text, never as HTML. */
function make(tag, text = '', className = '') {
    const element = document.createElement(tag);
    element.textContent = text;
    element.className = className;
    return element;
}

function say(text, isGood = false) {
    message.textContent = text;
    message.className = text === '' ? '' : (isGood ? 'good' : 'alert');
}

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
    Object.entries(fields).forEach(([name, value]) => data.set(name, value));

    try {
        const response = await fetch(desk.dataset.api, { method: 'POST', body: data });
        const answer = await response.json();
        if (answer.error) {
            say(answer.error);
            return null;
        }
        say('');
        return answer;
    } catch {
        say('The server did not answer. Check the member\'s books before trying again.');
        return null;
    } finally {
        busy = false;
        scanText.focus();
    }
}

// ---- Member ----

function showMember(shown) {
    member = shown;
    memberPanel.replaceChildren();
    memberPanel.hidden = member === null;
    document.getElementById('scan_label').textContent = needsMember && !member ? 'Scan the member\'s QR code' : 'Scan a book';

    if (member === null) {
        return;
    }

    const head = make('div', '', 'member-head');
    const names = make('div');
    names.append(make('h2', member.name), make('p', `${member.type}, up to ${member.limit}`, 'muted'));
    const avatar = make('span', member.name.charAt(0), 'avatar');
    avatar.setAttribute('aria-hidden', 'true');
    head.append(avatar, names);
    memberPanel.append(head);
    member.problems.forEach((problem) => memberPanel.append(make('p', problem, 'alert')));

    const list = make('ul', '', 'lines');
    member.books.forEach((book) => list.append(make('li', `${book.text}: ${book.status}`)));
    memberPanel.append(member.books.length ? list : make('p', 'No books out or waiting.'));

    const actions = make('div', '', 'actions');
    if (member.needs_id_check) {
        addButton(actions, 'Company ID checked', 'Does the number and name on the company ID match?', () => send('id_check'));
    }
    if (member.can_renew) {
        addButton(actions, 'Renew', '', () => send('renew'));
    }
    member.plans.forEach((plan) => {
        addButton(actions, `Cash: ${plan.text}`, `Did you receive ${plan.text}?`, () => send('membership', { plan: plan.id, price: plan.price }));
    });
    memberPanel.append(actions);
}

function addButton(parent, label, question, work) {
    const button = make('button', label, 'plain');
    button.type = 'button';
    button.addEventListener('click', async () => {
        if (question !== '' && !window.confirm(question)) {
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
    (answer.receipts ?? (answer.receipt ? [answer.receipt] : [])).forEach(showReceipt);
}

function showReceipt(receipt) {
    const box = make('section', '', 'card receipt');
    box.append(make('h2', `${receipt.title}: ${receipt.name}`));
    const list = make('ul');
    receipt.lines.forEach((line) => list.append(make('li', line)));
    box.append(list, make('p', receipt.note));
    receipts.prepend(box);
}

// ---- Basket ----

function showBasket() {
    itemRows.replaceChildren();
    basketPanel.hidden = basket.length === 0;

    basket.forEach((item) => {
        const row = make('tr');
        const text = make('td', item.text);
        if (item.detail) {
            text.append(make('p', item.detail, 'muted'));
        }
        row.append(text);

        if (isReturn) {
            const select = make('select');
            select.setAttribute('aria-label', `Condition of ${item.text}`);
            Object.entries(conditions).forEach(([value, label]) => {
                const option = make('option', label);
                option.value = value;
                option.selected = value === item.condition;
                select.append(option);
            });
            select.addEventListener('change', () => { item.condition = select.value; });
            const cell = make('td');
            cell.append(select);
            row.append(cell);
        }

        const remove = make('button', 'Remove', 'plain');
        remove.type = 'button';
        remove.addEventListener('click', () => {
            basket = basket.filter((other) => other !== item);
            showBasket();
            scanText.focus();
        });
        const cell = make('td');
        cell.append(remove);
        row.append(cell);
        itemRows.append(row);
    });
}

function startOver() {
    basket = [];
    showBasket();
    showMember(null);
    say('');
    scanText.focus();
}

async function addBook(text) {
    const answer = await send(`scan_${mode}`, { text });

    if (!answer) {
        return;
    }
    // A typed call number could be someone else's book, so ask.
    if (answer.item.typed && !window.confirm(answer.item.question ?? `Return ${answer.item.text} from ${answer.item.borrower}?`)) {
        return;
    }

    basket.push({ ...answer.item, condition: 'OK' });
    showBasket();
}

// ---- Events ----

document.getElementById('scan').addEventListener('submit', async (event) => {
    event.preventDefault();
    const text = scanText.value.trim();
    scanText.value = '';

    if (text === '' || busy) {
        return;
    }

    if (needsMember && text.toUpperCase().startsWith('LIBM:')) {
        if (basket.length > 0 && !window.confirm('The scanned books are not checked out yet. Start with another member?')) {
            return;
        }
        startOver();
        receipts.replaceChildren();
        const answer = await send('card', { text });
        if (answer) {
            showAnswer(answer);
        }
    } else if (needsMember && member === null) {
        say('Scan the member\'s QR code first.');
    } else {
        await addBook(text);
    }
});

document.getElementById('finish').addEventListener('click', async () => {
    const fields = Object.fromEntries(basket.map((item) => [`condition_${item.id}`, item.condition]));
    const answer = await send(mode, isReturn ? fields : {});

    if (answer) {
        basket = [];
        showBasket();
        showAnswer(answer);
    }
});

document.getElementById('clear').addEventListener('click', startOver);

document.getElementById('search')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const list = document.getElementById('found');
    const sawId = document.getElementById('saw_id');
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
        const label = `${person.first_name} ${person.last_name}, ${person.employee_no ?? 'outsider'}`;
        addButton(item, label, '', async () => {
            if (basket.length > 0 && !window.confirm('The scanned books are not checked out yet. Start with another member?')) {
                return null;
            }
            startOver();
            receipts.replaceChildren();
            const opened = await send('open', { member: person.public_id, saw_id: sawId.checked ? '1' : '' });
            if (opened) {
                sawId.checked = false;   // every member needs their own ID check
                list.replaceChildren();
                document.getElementById('fallback').open = false;
            }
            return opened;
        });
        list.append(item);
    });
});

// Taking a cash payment on the Transactions page: find the member by card number (or by name), compare their ID,
// then sell a membership (a plan they chose online first) or take a lost book's price. The server checks it all again.

const payBox = document.getElementById('take_payment');
const payPanel = document.getElementById('pay_member');
const payMessage = document.getElementById('pay_message');
let payMember = null;
let payBusy = false;

/** Makes an element. Text always goes in as text, never as HTML. */
function payMake(tag, text = '', className = '') {
    const element = document.createElement(tag);
    element.textContent = text;
    if (className !== '') {
        element.className = className;
    }
    return element;
}

function paySay(text) {
    payMessage.textContent = text;
    payMessage.className = text === '' ? '' : 'alert';
}

/** Returns the answer, or null after showing the error. */
async function paySend(action, fields = {}) {
    if (payBusy) {
        return null;
    }
    payBusy = true;
    const data = new FormData();
    data.set('csrf_token', payBox.dataset.token);
    data.set('action', action);
    data.set('for', 'payment');
    if (payMember) {
        data.set('member', payMember.id);
    }
    Object.entries(fields).forEach(([name, value]) => data.set(name, value));

    try {
        const response = await fetch(payBox.dataset.api, { method: 'POST', body: data });
        const answer = await response.json();
        if (answer.error) {
            paySay(answer.error);
            return null;
        }
        paySay('');
        return answer;
    } catch {
        paySay('The server did not answer. Look at the list below before trying again.');
        return null;
    } finally {
        payBusy = false;
    }
}

/** The card only finds the person. They are served once the ID matches what the server sent. */
async function payConfirmId(person) {
    const isSure = await window.askFirst({
        title: 'Check their ID',
        text: person.check,
        details: [['Name', person.name], ['Member', person.type], ['Card no.', person.card]],
        yes: 'ID matches',
        no: 'Does not match',
    });
    if (!isSure) {
        paySay('Not served. Without a matching ID, take no payment.');
        return false;
    }
    payMember = null;
    const answer = await paySend('open', { member: person.id, saw_id: '1' });
    if (answer) {
        showPayMember(answer.member);
        document.getElementById('pay_card_text').value = answer.member.card;   // stays, so the desk sees whose card it is
        window.toast?.(`Serving ${answer.member.name}.`);
    }
    return answer !== null;
}

document.getElementById('pay_card_text').addEventListener('focus', (event) => event.target.select());

function payButton(parent, label, question, fields) {
    const button = payMake('button', label, 'small-button');
    button.type = 'button';
    button.addEventListener('click', async () => {
        if (!await window.askFirst(question)) {
            return;
        }
        const answer = await paySend(fields.action, fields);
        if (answer) {
            showPaid(answer);
        }
    });
    parent.append(button);
}

function showPayMember(member) {
    payMember = member;
    payPanel.replaceChildren();
    const head = payMake('div', '', 'member-head');
    const avatar = payMake('span', member.name.split(' ').map((part) => part.charAt(0)).slice(0, 2).join(''), 'avatar big');
    avatar.setAttribute('aria-hidden', 'true');
    const names = payMake('div');
    names.append(payMake('h2', member.name), payMake('p', `${member.type} · ${member.card}`, 'muted'));
    head.append(avatar, names);
    payPanel.append(payMake('p', 'Paying', 'eyebrow'), head, payMake('p', member.membership, 'note-line'));
    member.problems.forEach((problem) => payPanel.append(payMake('p', problem, 'alert')));

    if (member.chosen) {
        payPanel.append(payMake('p', member.chosen, 'badge wait chosen-plan'));
    }
    if (member.plans.length) {
        payPanel.append(payMake('h3', 'Membership, in cash'));
        const actions = payMake('div', '', 'actions pay-actions');
        member.plans.forEach((plan) => payButton(
            actions,
            plan.chosen ? `Received: ${plan.text}` : `Cash: ${plan.text}`,
            { title: 'Payment received?', text: `Did you receive ${plan.text}? The membership starts now, and the receipt goes out.`, yes: 'Yes, received' },
            { action: 'membership', plan: plan.id, price: plan.price },
        ));
        payPanel.append(actions);
    }
    if (member.lost.length) {
        payPanel.append(payMake('h3', 'Lost books, paid instead of replaced'));
        const list = payMake('ul', '', 'lines penalties');
        member.lost.forEach((penalty) => {
            const line = payMake('li');
            line.append(payMake('p', penalty.text), payMake('small', penalty.until, 'muted-small'));
            const actions = payMake('div', '', 'actions');
            payButton(
                actions,
                `Paid in cash, ${penalty.pay.text}`,
                { title: 'Paid in cash?', text: `Did you receive ${penalty.pay.text} for this lost book?`, yes: 'Yes, paid' },
                { action: 'paid', penalty: penalty.id, price: penalty.pay.price },
            );
            line.append(actions);
            list.append(line);
        });
        payPanel.append(list);
    }
    if (!member.plans.length && !member.lost.length) {
        payPanel.append(payMake('p', 'Nothing to pay right now.', 'muted'));
    }
    payPanel.append(nextButton('Done'));
}

/** After a payment: what was paid, and a button to start the next one (the list below shows it then). */
function showPaid(answer) {
    payPanel.replaceChildren();
    payPanel.append(payMake('p', 'Paid', 'eyebrow'));
    const receipt = answer.receipt;
    if (receipt) {
        const stack = payMake('div', '', 'receipt-stack');
        stack.append(window.receiptView(receipt));
        payPanel.append(stack);
        const print = payMake('button', 'Print receipt', 'plain');
        print.type = 'button';
        print.addEventListener('click', () => window.printReceipts([receipt]));
        payPanel.append(print);
    } else if (answer.note) {
        payPanel.append(payMake('h2', answer.note));
    }
    payPanel.append(payMake('p', 'The receipt was also sent to the member.', 'muted'), nextButton('Next payment'));
    window.toast?.(receipt ? `Payment of ${receipt.totals.at(-1)[1]} saved for ${receipt.name}.` : 'Payment saved.');
}

// Print again: each paid payment's details box has its receipt.
document.querySelectorAll('[data-receipt]').forEach((button) => {
    button.addEventListener('click', () => window.printReceipts([JSON.parse(button.dataset.receipt)]));
});

function nextButton(label) {
    const button = payMake('button', label);
    button.type = 'button';
    button.addEventListener('click', () => window.location.reload());
    return button;
}

document.getElementById('pay_card').addEventListener('submit', async (event) => {
    event.preventDefault();
    const input = document.getElementById('pay_card_text');
    const text = input.value.trim();
    if (!/^[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{4}$/i.test(text)) {
        paySay('That is not a card number. It looks like 3F2A-91C0-7B44. No card? Search by name below.');
        return;
    }
    const answer = await paySend('card', { text });
    if (answer) {
        await payConfirmId(answer.person);
    }
});

document.getElementById('pay_search').addEventListener('submit', async (event) => {
    event.preventDefault();
    const list = document.getElementById('pay_found');
    const answer = await paySend('search', { search: document.getElementById('pay_search_text').value });
    list.replaceChildren();
    if (!answer) {
        return;
    }
    if (answer.found.length === 0) {
        list.append(payMake('li', 'Nobody found.'));
    }
    answer.found.forEach((person) => {
        const item = payMake('li');
        item.append(payMake('span', `${person.name}, ${person.type}`));
        const choose = payMake('button', 'Choose', 'small-button');
        choose.type = 'button';
        choose.addEventListener('click', async () => {
            if (await payConfirmId(person)) {
                list.replaceChildren();
                document.getElementById('pay_fallback').open = false;
            }
        });
        item.append(choose);
        list.append(item);
    });
});


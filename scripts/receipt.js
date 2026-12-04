// Receipts on screen and on paper, for the desk and the Transactions page.
// A receipt from services/receipts.php has a number, the member, each book or plan, and totals.
// Lists of the floor (e.g. "Just returned shelf: 3 to put there") have only a title and lines, and print as a plain list.

(() => {
function make(tag, text = '', className = '') {
    const element = document.createElement(tag);
    element.textContent = text;   // textContent, so nothing from the server can run as HTML
    if (className !== '') {
        element.className = className;
    }
    return element;
}

function pairs(rows, className) {
    const list = make('dl', '', className);
    rows.forEach(([name, value]) => {
        const row = make('div');
        row.append(make('dt', name), make('dd', value));
        list.append(row);
    });
    return list;
}

/** One receipt, drawn like a paper slip. */
window.receiptView = function receiptView(receipt) {
    const slip = make('article', '', 'paper-receipt');

    const head = make('header', '', 'receipt-head');
    head.append(make('strong', receipt.library ?? 'Library'), make('span', receipt.title, 'receipt-kind'));
    if (receipt.items) {
        // The receipt number and time under the title, like a till slip
        const reference = make('span', '', 'receipt-ref');
        reference.append(make('span', receipt.number), make('span', receipt.at));
        head.append(reference);
    }
    slip.append(head);

    if (!receipt.items) {
        // A floor list: what to put where
        slip.append(make('p', receipt.name, 'receipt-sub'));
        const list = make('ul', '', 'receipt-lines');
        receipt.lines.forEach((line) => list.append(make('li', line)));
        slip.append(list);
        if (receipt.note) {
            slip.append(make('p', receipt.note, 'receipt-note'));
        }
        return slip;
    }

    slip.append(pairs([
        ['Member', receipt.name],
        ['Card no.', receipt.card],
        ['Type', receipt.type],
        ['Served by', receipt.staff],
    ], 'receipt-meta'));

    const items = make('ol', '', 'receipt-items');
    receipt.items.forEach((item) => {
        const line = make('li');
        const what = make('div');
        what.append(make('strong', item.title));
        const codes = [item.call, item.barcode].filter(Boolean).join(' · ');
        if (codes !== '') {
            what.append(make('span', codes, 'receipt-codes'));
        }
        what.append(make('span', item.detail, 'receipt-detail'));
        line.append(what);
        if (item.amount) {
            line.append(make('span', item.amount, 'receipt-amount'));
        }
        items.append(line);
    });
    slip.append(items);

    slip.append(pairs(receipt.totals, 'receipt-totals'));
    if (receipt.note) {
        slip.append(make('p', receipt.note, 'receipt-note'));
    }
    const foot = make('footer', '', 'receipt-foot');
    foot.append(make('span', 'Thank you for visiting.'));
    if (receipt.footer) {
        foot.append(make('span', receipt.footer));
    }
    slip.append(foot);
    return slip;
};

/** Prints only these receipts, one under the other, on a narrow slip. */
window.printReceipts = function printReceipts(receipts) {
    document.getElementById('print_area')?.remove();
    const area = make('div', '', 'print-area');
    area.id = 'print_area';
    receipts.forEach((receipt) => area.append(window.receiptView(receipt)));
    document.body.append(area);
    document.body.classList.add('printing-receipt');
    const done = () => {
        document.body.classList.remove('printing-receipt');
        area.remove();
        window.removeEventListener('afterprint', done);
    };
    window.addEventListener('afterprint', done);
    window.print();
};
})();

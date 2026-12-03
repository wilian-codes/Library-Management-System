# Demo script

About 13 minutes, plus questions. It works without a scanner, email or PayMongo.

## The day before

- [ ] **Back up the project folder.**
- [ ] Start Apache in XAMPP and open the site at the address you will use.
- [ ] Log in as each demo account once, so passwords don't surprise you: librarian, shelf, admin, Kaye.
- [ ] Open two browsers, for example Chrome and Edge, so two people can be logged in at once. One browser holds only one login.
- [ ] Reset the mock data the day before (`php database/reset_mock_data.php`), so the cast below is as described and nothing from rehearsals is left.
- [ ] Check the cast below. The mock dates count from the day it was seeded, so some people change over time.
- [ ] Zoom the browser to 125% so people at the back can read it.
- [ ] Close `config.php`, your email and SSMS. Never show the config on screen.

**Don't run the nightly job on demo day** unless you want to show it. It changes members and books.

## The cast

Every account uses your seed password.

| Person | Login | Role in the demo | Check first |
|---|---|---|---|
| Lia | `librarian@example.com` | Librarian | |
| Sam | `shelf@example.com` | Shelf assistant | |
| Alex | `admin@example.com` | Admin | |
| Kaye | `kaye.torres@example.com` | A member with nothing borrowed | Dashboard shows no books |
| Dino | (served at the desk) | Returns 2 overdue books: BAKE 20 and BAKE 7 | Both still on loan to Dino. Late books become Lost after 30 days if the nightly job runs (from Dec 28) |
| Cora | (served at the desk) | An outsider whose membership ended | Desk says "no active membership" |

Books: **Atomic Habits** (3 copies) for the request, **Good to Great** (BUSN 1) for the walk-in.

### Rehearsing

Everything you finish is saved, so **the demo can only be done once with this cast**. Rehearse with:
- **Iris** instead of Kaye (`iris.mendoza@example.com`)
- **How to Win Friends and Influence People** instead of Atomic Habits
- **Leaders Eat Last** (BUSN 7) instead of Good to Great
- **Eve** instead of Cora. Eve has an unfinished online payment, so Transactions shows no plans for her. That shows the rule, but not the sale
- For Dino, scan both books, read the screen, and press **Start over** instead of Finish

Afterward, return the rehearsal books at the desk.

## The script

### 1. The problem (1 minute)

> "A library runs on paper: a logbook line for every loan, someone checking every due date, and nobody sure where a book is. My task was: if there were a library, how would I build it? So everything here is imaginary. The policies are my own, and the data is mock."

### 2. Public page (1 minute), logged out

1. Open the home page. Search **atomic**.
2. Open **Atomic Habits**. Point at "Where it is now".

> "No account needed. It shows where each copy is, but never who has it. If a book is overdue, it only says 'On loan', so nobody is exposed."

### 3. A member requests a book (1 minute), as Kaye

1. Log in as Kaye. Open **Atomic Habits** and press **Request it**.
2. Show the dashboard: Requested.

> "The system reserves one exact copy right away. There is no waitlist: you either get a copy, or you see when one comes back."

### 4. Pull run (1.5 minutes), second browser, as Sam

1. Open **Pull run**. Point at the order: shelves, then the Just returned shelf.
2. Open **Requests**. Find Kaye's book and press **Approve** (you have it in hand). It goes to the hold shelf.
3. Back in Kaye's browser, reload the dashboard: "Ready, pick up by…" and the message.

> "The list is in walking order, and works on a phone. If a book isn't there, 'Not found' finds another copy, or tells the member honestly."

### 5. Pickup and a walk-in together (2 minutes), as Lia

1. Log Sam out, log in as Lia. Open **Desk**.
2. Type Kaye's card number (from her **My card** page) in the first box, or open "No card?" and search **kaye**.
3. The screen says what to compare on her ID. Press **Does not match** first: nobody is served. Try again and press **ID matches**.
4. Her book shows under **Ready for pickup**. Press **Add to checkout** (or scan it). Type **BUSN 1**, Enter. Press **Finalize**, then show the receipt and **Print receipt**.

> "Nothing is saved until Finish, and then all the rules run again. One scan replaces a logbook line. The receipt goes out right away."

With a scanner: open **My card** on a phone and scan its QR code instead of typing.

### 6. A late return (2 minutes), as Lia

1. **Desk → Return**. Type **BAKE 20** and confirm. Type **BAKE 7** and confirm.
2. Point at "days late" and the condition list. Press **Finish**.
3. Open **Penalties**: one suspension, one strike.

> "Two late books, but one strike, because it was one borrowing. Employees never pay money. The suspension is as long as the latest book was late, 30 days at most."

### 7. An outsider buys a membership (1 minute), as Lia

1. **Transactions → Take a cash payment**, search **cora**, tick the box, open.
2. Point at "No active membership". Press **Cash: 1 month**, confirm.
3. Look at the new row under Every payment. There is no Void button on it.

> "I recorded it, so I can't void it. Another staff member has to. Wrong entries are never edited or deleted."

### 8. Floor work (1.5 minutes), as Lia

1. **Shelf checks**, start **SAFE-1**. Point at the out list.
2. Open **Reshelve**, then **Labels** with COOK 1 to 6.

> "The call number says where every book goes, so a shelf check is reading the spines. Only problems are saved."

Don't press Finish, and don't tap a number in the shelf check.

### 9. Admin (1.5 minutes), as Alex

1. **Audit logs**: show today's checkout, return and payment with their details.
2. **Settings**: change *Days to pick up* to 99 and save: it refuses. Change nothing.
3. **Users**: open your own account: "Another admin must change it".

> "Every policy number is a setting, checked by the page and again by the database. Every change is logged. And even the admin can't act on their own account."

### 10. Close (1 minute)

> "It covers the six required features, and a full day in the library on top. I kept it simple: plain PHP, no framework, and one place for each rule. What I have not done yet is in the README: real payments and email are untested, and I have not tested two people clicking at the same second."

## Timing: paper and system

Measure these yourself before the presentation, three times each, and write down the middle value. Don't guess them.

| Task | Paper logbook | System |
|---|---|---|
| Walk-in loan of 2 books | ___ s | ___ s |
| Return of 2 books | ___ s | ___ s |
| Find out who has a book | ___ s | ___ s |
| List everything overdue | ___ s | ___ s |

## Questions you may get

| Question | Short answer |
|---|---|
| Why no framework? | The company stack is plain PHP, and the project is small enough. KISS and YAGNI |
| Two people want the last copy? | The member and the copy are locked, and a unique index allows one active loan per copy. Not yet tested with two real people |
| What if the internet is down? | Only Google Books, PayMongo and email need it. The rest needs the database server |
| What if the PC is off at night? | The nightly job catches up, and never sends a message twice |
| Can someone borrow with another person's card number? | No. The card only finds the account. The desk checks an ID every time before serving anyone |
| Why can't employees be fined? | The Labor Code only allows wage deductions in limited cases, so I used suspensions and replacement instead |
| Is personal data safe? | Consent with a version, roles, masked audit logs, and no ID details stored. It still needs HTTPS, and deleting old personal data is not built yet |
| Why store both `call_no` and `copy_no`? | People and scanners use COOK 41. The number alone sorts 3 before 12 |
| What was hardest? | Closing a borrowing while a requested book waits. It must not inherit the old due date |
| What would you do next? | Feedback first. Then real payment and email tests, covers, and the yearly inventory |

## If something breaks

| Problem | Do this |
|---|---|
| Page doesn't load | Is Apache running in XAMPP? |
| "Something went wrong" | The database server may be unreachable. Run `php database/check_connection.php` |
| Login is locked | 5 wrong passwords lock it for 15 minutes. Use another account of that role, or continue without it |
| Logged out in the middle | Pages left alone for 30 minutes log out. Log in again |
| A cast member looks different | Dates moved on, or someone used the account. Pick one from Users, and check them at the desk first |
| You pressed the wrong thing | Say so, and show it in the audit log. That is what it's for |

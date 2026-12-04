# CLAUDE.md — LRN Library Management System

> Planning document and project guide. Read this first before writing any code.
> Status: **PLANNING DONE** (Nov 29, 2026, five open gaps settled Dec 1, 29 more settled in the Dec 1 gap review). Folders, the database connection, the 25 tables and the mock data exist. All six required features work in a first version. All four phases are built. Emails are saved to files until `smtp` is set, and the nightly job is not scheduled yet.
> Owner: Will (OJT Developer Intern, La Rose Noire Philippines)

---

## 1. What this system is

A web-based **Library Management System** for an imaginary La Rose Noire (LRN) library. The library is
open to LRN employees (free) and to people from outside the company (free to read inside, paid
membership to borrow). There is no real LRN library. The supervisor's task was: "if there were a library, how would
you build it?" So the library, its policies, its people and its numbers are made up by us. Nothing here is a real LRN process.

**Required features (from the supervisor):** Public Page, Login / Signup Page, Dashboard, CRUD Functionalities,
Audit Logs, User Management. Everything else is our own addition.

The system is kept **generalized**: departments, employee numbers, categories, codes, plans and every
policy number are **data or settings**, never hardcoded logic.

Its purpose is to remove paperwork and manual checking: one scan replaces a logbook line, the system
decides where each book goes, and reminders go out on their own.

### Who uses it

| Role | Who they are | What they do |
|---|---|---|
| **Guest** | Anyone, no account | Browse and search the public catalog, read any book inside for free |
| **Member: employee** | LRN employee whose number matches the employee list | Borrow up to 3 books free, request online, renew, see their borrowing |
| **Member: outsider** | Anyone from outside LRN with an account | Same as an employee, but borrowing needs an active paid membership, up to 2 books |
| **Librarian** | Staff at the front desk | Checkouts, pickups, returns, cash payments, clearing the hold shelf, penalties, adding books, reports |
| **Shelf assistant** | Staff on the floor | Pull runs, sweeps, reshelving runs, daily shelf checks, helping readers find books, returns when the librarian is away, checkouts for other staff |
| **Admin** | System owner (IT) | User management, roles, the policies (settings), audit logs, waivers. Library work is the librarian's; the admin can still open those pages |
| **System** | The nightly job and the rule checks | Reminders, expiries, Lost marking, receipts, rule checks |

Staff are LRN employees too, so they can **borrow like an employee member** on the same account (Section 5.1).
**Nobody can do a staff action on their own account** (Section 5.9). Another staff member must do it.

### The library floor

| Place | What it's for |
|---|---|
| Shelves | Grouped by category code. Each shelf sign shows its code and number range, e.g. "COOK 1–120" |
| Reading tables and drop-off carts | Reading inside. Carts are only for books read inside, never for borrowed books |
| Just returned shelf | By the desk, one section per category code. Anyone can browse or borrow from it |
| Hold shelf | Behind the desk, staff only. Requested books wait here, sorted by call number |
| Repair shelf | Behind the desk, staff only. Damaged books wait here |
| Front desk | PC and a 2D barcode scanner. Every checkout, pickup and return happens here |

There is **no return box**. Borrowed books are only accepted at the desk, by a person.

---

## 2. Tech stack (company standard, do not change)

| Item | Version / Note |
|---|---|
| Language | PHP (XAMPP v8.2.12), JavaScript, Tailwind CSS |
| Database | Microsoft SQL Server (MSSQL), managed in SSMS v22. One **shared OJT training database** (Section 7) |
| DB access | **PDO only** (`pdo_sqlsrv` driver, enabled in `php.ini`) |
| IDE / deploy | VS Code, FileZilla |
| Repo | GitHub (public), **mock data only** |
| Email | PHPMailer with a mock email account (allowed by our senior) |
| Payments | PayMongo hosted checkout, **test mode only** (`sk_test_` keys, no real money) |
| Nightly job | A PHP script run by Windows Task Scheduler |
| Book data | Google Books API, ISBN lookup: `GET https://www.googleapis.com/books/v1/volumes?q=isbn:<isbn>`. Books can always be typed in by hand instead |
| Desk hardware | One USB 2D barcode scanner. It reads book barcodes and the QR code on a member's card, and types into the page like a keyboard. Card numbers can also be typed |
| Floor hardware | Any phone or tablet with a browser. Staff tap or type call numbers. The desk has a "Scan with a camera" box for a phone or tablet (browsers with BarcodeDetector, on https:// or localhost); the USB scanner stays the main way |
| QR codes | chillerlan/php-qrcode 6.0.1 with php-settings-container 3.3.0 (MIT), copied into `lib/` and loaded by `services/autoload.php` (no Composer) |
| Optional | Node / Express / Hono, only if really needed (YAGNI) |

- Phones must reach the PC over the local network, not `localhost`. Outsiders using it from home would need real hosting, which is outside the demo.
- PHP 8.2 security support ends Dec 31, 2026. We keep it because it is the company standard.

---

## 3. Coding Standard Policy (from LRN Development SOP, ITP 0002)

- Use meaningful variable and function names.
- Avoid hardcoded credentials or configurations (DB server, DB name and login, PayMongo keys and SMTP login go in a config file that is **git-ignored**).
- All code must include comments for complex logic.
- Enforce folder structure conventions.
- Principles: **YAGNI, KISS, DRY, SoC (Separation of Concerns)**.

### How the principles apply here

- **YAGNI**: no waitlist, no return box, no claims process, no fines for employees, no PayMongo webhook on localhost, no self-checkout, no camera scanning.
- **KISS**: one open borrowing per member. A copy has one `status` (what is happening to it) and one `place` (where it is). Call numbers find a book; a category colour only helps the eye. Plain PHP pages, no framework.
- **DRY**: one shared `audit_log()` helper, one shared `can_borrow()` rule check used by the desk and requests, one shared `is_own_account()` check, one shared call number helper, and shared UI components (header, sidebar, table, modal, pagination).
- **SoC**: pages only show UI, `api/` only handles requests and returns JSON, `connection/` only opens the DB, `auth/` only does login/session/role checks, `services/` holds the rules, `jobs/` holds the nightly script.

### Folder template (reference, more folders allowed)

```
api/          → PHP endpoints that return JSON (books, copies, borrowings, users, payments, audit)
assets/       → images, icons, book cover placeholders
auth/         → login, signup, logout, session + role guard
components/   → reusable UI parts (header, sidebar, table, modal, pagination)
connection/   → PDO connection (reads config, no hardcoded credentials)
database/     → connection check, table scripts and seed scripts (run by hand, never from the browser)
jobs/         → nightly script for Windows Task Scheduler
pages/        → screens (dashboard, desk, floor work, books, users, transactions, audit logs)
scripts/      → page JavaScript (fetch calls, table rendering, scanner input)
services/     → rule checks and policy logic (can_borrow, penalties, call numbers)
lib/          → code by others, unchanged, with its license (PHPMailer, php-qrcode, php-settings-container)
storage/      → files the server writes (saved emails), never opened by the browser
styles/       → Tailwind output / custom CSS
tests/        → automatic tests, terminal only (`php tests/run.php`)
index.php     → public landing page
```

> XAMPP serves the project at `http://localhost/your_folder/libsys/` through a folder link (junction) in `htdocs`, so there is only one copy of the files. To remove the link use `cmd /c rmdir <link>`, never a recursive delete.
> Created Dec 1, 2026 with the PDO connection and a read-only connection check. The tables and mock data were added the same day. Pages come next.

---

## 4. Modules and features

### 4.1 Public page (`index.php`), guest
- Search by title, author, ISBN or call number. Browse by category.
- Book detail: cover, author, description, and where each copy is right now: "On shelf, COOK 41", "Just returned shelf", "Available, ask at the desk" (still on the hold shelf), "On loan, back by Dec 12", "Not available right now".
- Guests never see barcodes or borrowers. An overdue copy shows only "On loan", because a past date would be a wrong promise. Books without copies are hidden.
- Library rules, hours and plans. "Sign up" and "Log in to borrow" buttons.
- **The landing page** (`components/landing.php`, Dec 3): a dark hero with a catalog search, shelf chips and a bookshelf drawn from real books (`shelf_sample()`, spines in their shelf colour and call number order, each a link), a band of shelf codes, live counts, the new books, three passes (visitor, employee, member; guests only), how it works beside a library card that turns with the mouse (a real QR code of a sample number), the shelves, the visit, the rules, and a closing call to action.

### 4.2 Login / Sign up
- **Employee sign-up**: employee number, name, email, password. The system checks the `libsys_employees` list: the number exists, the last name matches, the employee is active, and the number isn't linked to another account. Then email verification, and the account is active. No librarian approval. If there's no match: "Ask at the library desk."
- **Company ID check**: a number and last name are easy to guess, so the desk checks an employee's company ID **once, at their first checkout or pickup** (Section 5.9).
- **Outsider sign-up**: name, email, phone, password, then email verification. They can browse right away; borrowing needs a membership.
- A privacy notice with consent at sign-up: what we collect and why. The account saves when they agreed (`privacy_consent_at`) and which notice they agreed to (`privacy_notice_version`). If the notice changes, members accept the new version at their next login.
- One account per email, per phone number and per employee number. A deleted account frees all three. An account **can't be deleted or closed** while it has an open borrowing or an active penalty.
- Passwords with `password_hash()` / `password_verify()`, session regenerated on login, forgot-password by email.
- **Verification is a 6-digit code** (Dec 3). Sign-up and a login of a waiting account send a code and open `auth/verify_email.php`, which knows the email from the session. No password is asked: only someone who reads the inbox knows the code, so a stranger who typed someone else's email can't switch the account on. A code works for 15 minutes (`verify_code_minutes`), stops after 5 wrong tries, and a new one cancels the old one ("send a new code", at most one a minute). Only an HMAC of the code is stored, keyed with `storage/app.key`, which the app makes on first use (git-ignored). Every wrong case shows the same message, so the page never tells whether an email has an account. Forgot-password also verifies a waiting account, since opening that link proves the email. Accounts the admin creates still get a link, because they must choose a password.
- **Known emails stay private**: signing up with an email that already has an account shows the same page, and its owner gets an email instead.
- Employee accounts use the name on the employee list. Phone numbers are saved one way (09xx-xxx-xxxx) so the same phone can't be used twice.
- **Never verified**: after `verify_link_hours` (24), once no code works anymore, a sign-up no longer blocks its email, phone or employee number. It is soft deleted when someone signs up with one of them.
- A password reset logs out the account's other sessions.
- Passwords have at least 8 characters. Email codes work for 15 minutes, reset links for 30 minutes, and an unattended page is logged out after 30 minutes (settings).
- **Login lock**: 5 wrong passwords in a row lock the account's login for 15 minutes (settings). The message never says whether the email exists.
- Successful and failed logins go to the audit logs.

### 4.3 Dashboard, role-based
- **Staff dashboards show only what needs someone** (Dec 3): the hello bar, then **Needs attention**, a list of only the items with something waiting (the red ones first), each with what it means and a button to the page that fixes it; "All clear" when there is none. Then a quiet row of everyday numbers, then one part for the role. Charts and full lists are on **Reports** (`pages/reports.php`, librarians and shelf assistants; payments for librarians only). The lists come from `librarian_attention()`, `shelf_assistant_attention()`, `admin_attention()` and the `*_glance()` functions in `services/dashboard.php`.
- **Librarian**: needs attention: requests to approve, overdue borrowings, hold shelf to clear, books to be replaced, online payments pending, repair shelf, missing books. Numbers: pickups waiting, checkouts and returns today, books out, cash today. Part: the 5 longest overdue books.
- **Shelf assistant**: needs attention: requests to pull, the Just returned shelf past `reshelve_alert_count`, shelves to check today, books flagged by runs. Numbers: Just returned, hold shelf, read inside today, missing. Part: the day's floor routine (Section 6, `FLOOR_ROUTINE`) with the current step marked.
- **Admin**: needs attention: the nightly job not run for 26 hours (or never), locked accounts, failed logins today. Numbers: active and staff accounts, new this week, waiting for an email code, logins today. Part: recent activity.
- **Member**: my borrowing and its due date, Renew button, the catalog with the request cart beside it, penalties, membership end date, Check payment button.

### 4.4 CRUD, librarian / admin
- **Books**: create by ISBN lookup (Google Books fills title, author, cover, description) **or by typing everything in** when the ISBN isn't found or the internet is down. Edit, soft delete, search, pagination.
- **Copies**: barcode (accession number), call number (assigned automatically), shelf (chosen automatically from the shelf ranges), condition, listed price. **Repaired** and **Withdraw** (with a reason) buttons.
- **Categories** (with their code and a colour the librarian picks), **authors**, **locations**, **shelves** (each belongs to a category and holds a number range).
- **One page per list**: Books, Categories, Shelves and the other lists open details, changes and archiving in boxes on the same page, never on a page of their own, with a Details button per row (no title links). The exceptions hold too much for a box: a book (`pages/book.php`), a member (`pages/member.php`) and an account (`pages/user.php`). Shelves are a table with a bar of how full each range is ("full" past three quarters); a shelf's box lists its books. Each has an **Archived** tab with **Restore**, which runs the same checks as saving (a restored shelf can't overlap a range used meanwhile, a restored book can't reuse an ISBN taken meanwhile).
- **Copies** open in a box on their book's page (`components/copy_box.php`), with Change, Repaired, Found, Mark lost early, Withdraw and Restore.
- **Borrowing history of a book**: the book page has two tabs, Copies and **History** (`book_loan_history()` in `services/copies.php`, which shares `loan_history()` with the Members page, drawn by `components/loan_history.php`). It counts times borrowed, read inside, late, lost or ruined and penalties, then lists every loan of every copy, withdrawn copies too (by barcode, because call numbers are reused): member, borrowed (and by whom), due, returned (and how), the result, and the penalties from it. A replacement shows on its loan; a suspension or strike belongs to the whole borrowing, so it shows only on the late or lost books that caused it. Each copy's box has the same list for that copy. Librarians and admins only, like the page: a name opens the Members page (librarian) or the full history (admin); archived accounts have no link.
- **Employees** (the mock HR list), **departments** and **membership plans**: admin only.
- Nothing in use can be deleted. A category code can't be one letter away from another, deleted ones included. Shelf ranges can't overlap or leave a copy out. The months of a plan can't change once a membership uses it (its price can, because each payment saves its own amount).
- Changing a book's category gives its copies new call numbers, so their labels must be reprinted. The screen warns first, and refuses while any copy is on loan, on hold or requested.
- **ISBNs** are saved as ISBN-13, so the same book can't be added twice. A book without an ISBN is allowed.
- **New copies** start on the Just returned shelf, so a reshelving run puts them in place. Barcodes are made automatically (LIB000121) or typed, and never reused.
- **Withdraw** works for Available, Lost and Repair copies. **Restore** gives a withdrawn copy a new call number, and is refused while a member still has to replace it.
- A book can be deleted when all its copies are withdrawn.
- The ISBN lookup works without a key, but the shared quota is often used up.

### 4.5 Circulation desk, librarian
- Checkout: scan or type the member's card number, check their ID, scan each book, Finish, receipt. What each scan does is in Section 5.3.
- Pickup: scan or type the card number, check their ID, the screen lists their books on hold by call number, scan each one.
- Return: scan each book in front of the member, check condition, receipt on the spot.
- Sweep and pull scanning: books brought from the floor are scanned here.
- Renew and the ID fallback (Section 5.9). Cash is taken on **Transactions** ("Take a cash payment": card or search, ID check, then the plans or the lost book to pay); Checkout only shows a note when a membership is missing or chosen.
- **Nothing is saved until Finish**, and the server checks everything again then, in one transaction.
- **The right member**: the server remembers whose card or ID was checked, and refuses if the screen shows someone else (e.g. two open tabs).
- **Pickup is part of Checkout** (the tab is "Checkout and pickup"): once the ID matches, a **Ready for pickup** list shows the member's books on the hold shelf in call number order, each with an **Add to checkout** button (and **Add all to checkout**); scanning the book does the same. Walk-in books can join the same checkout. Approve on the Requests page puts a book on hold; the Requests page's Hold shelf tab only lists what waits there, and what to clear.
- **Receipts** (`services/receipts.php`, drawn by `scripts/receipt.js`): a receipt number (CO-, RT- or OR- with the day and record id), date, member, card number, who served them, each book with its call number and barcode (or the plan and amount), and totals such as the due date. **Print receipt** prints only the receipt, on a narrow slip. Transactions can print a paid payment's receipt again from its Details box.
- The card number stays in its box once the member is found, and is selected when clicked, so the next scan replaces it.
- A request reserves a copy already at the hold shelf first, then one on a shelf, then one on the Just returned shelf.
- Closing a REPLACEMENT (received, paid, found or waived) also closes its HR referral or membership cancellation. HR is told when a referral closes.
- A membership is sold at the price the librarian saw. If it changed meanwhile, the sale stops.
- QR codes are made by `qr_svg()` in `services/qr.php`, with chillerlan/php-qrcode (error level M). It returns plain SVG markup with fill attributes: no `data:` address and no `<style>` block, which the Content-Security-Policy would block. The card's QR code holds only the card number (e.g. 3F2A-91C0-7B44, the start of the member's public id), so it is small, scans fast and can be typed when the scanner or camera is down.

### 4.6 Floor work, shelf assistant
- **Sweeps** are part of **Return** at the desk: a book that isn't out counts as read inside. **Reshelve** is a checklist of the Just returned shelf at the end of the day: tick each book as it goes in; Finish marks the unticked ones missing and shows a summary. **Shelf checks** are a checklist of every copy that should be on the shelf; Finish marks the unticked ones missing and shows a summary, and every check is kept in a history table. Books that belong elsewhere are typed by call number, several at once (one per line), each saved on its own.
- Requests (the old pull run), sweeps, reshelving runs, daily shelf checks, Mark missing (Section 5). On the floor they tap or type call numbers. At the desk they scan.

### 4.7 Memberships and transactions, outsiders
- Plans, online payment through PayMongo, cash at the desk, void with a reason. A Transactions page for staff.

### 4.8 Penalties, librarian / admin
- Active and past penalties per member. Mark a replacement received. **Waive with a reason** (librarian or admin, on the member page; never their own; written to the audit log). Members is an overview of every account: tabs Everyone, Employees, Outsiders, Borrowing now and Needs attention (with counts), and per member the type, membership, what they have out and when it is due, how many books they borrowed, when they last borrowed, and whether they can borrow (strikes alone don't stop it). Each row opens the **member page** (`pages/member.php?id=<public_id>`, librarians and admins): a header, then a banner that answers "Can they borrow?": green, or red with each reason on its own line (overdue, no membership, a running suspension or replacement; strikes alone don't), what it means and a button to the page that fixes it. Then five figures and four tabs: **Overview** (what is out or waiting, the account), **Penalties** (a strike meter, e.g. 2 of 3, then the penalties grouped by what caused them ("COOK 20 was lost", "Borrowing returned 5 days late"), each group with a plain sentence of what happened and running ones first; each Details box says in plain words what the penalty means, why, from and until, and holds the Waive form, or "Settle it at the Desk" for a replacement), **Borrowing history** (`member_loan_history()`, each loan opening the same Details box as on the book page) and **Payments**. The words come from `services/members.php` (`member_standing()`, `member_membership()` and the others). A waive comes back to this page, on the Penalties tab.

### 4.9 Audit logs, admin
- **Every** create, update, delete, login, logout, failed login, request, cancel, expiry, checkout, return, renew, payment, ID check, pull run, sweep, reshelving run, shelf check, Mark missing, Mark lost, withdraw, void and waive.
- Stores who, what action, which record, old and new values (JSON), IP, browser, time. **Read-only** in the app.
- The page (`pages/audit_logs.php`) has filters in a card, a coloured badge per action and a "What changed" column. Each row's Details box shows the values field by field, before and after (changed ones marked), and where it came from.
- `audit_log()` never stores password hashes, tokens, emails or phone numbers.

### 4.10 User management, admin
- List, create, edit and deactivate users. Assign roles. Manage the employee list. Reset passwords. View a member's history. An admin can't change anything on their own account, so there is always at least one admin.
- **New accounts**: the admin never sets a password. The person gets a link to choose one, which also verifies the email. Staff must be LRN employees.
- **Changing an email** means it must be verified again, and links sent to the old one stop working. Employees' names come from the employee list.
- Everything is on `pages/users.php`, in boxes: **Add a user**, and per account Change, Activate or Deactivate, Send password reset and Archive. "Full history" opens the member page, "Account page" opens `pages/user.php` (the account's details and actions; it links to the member page for borrowing, penalties and payments).
- **Archive** (a soft delete, `deleted_at`) is refused with an open borrowing, a running suspension or pause, a strike still in its window, an unsettled replacement or an HR referral. Deactivate is always possible.
- The **Archived** tab lists archived accounts. **Restore** brings one back deactivated, and is refused once it was anonymized or when its email, phone or employee number belongs to another account.
- If someone signed up with another person's employee number, the admin archives that account, which frees the number for the real employee.
- **Employees** (`pages/employees.php`): tabs All, Active, Inactive, With an account, No account (with counts). Add and Change are boxes; each Details box shows the HR row, the linked library account (role, last login, ID checked, books out) and a button to open it.

### 4.11 Settings, admin
- Every policy number in Section 5 is in `libsys_settings` or `libsys_member_types`, so it can change without code changes. Plans are in `libsys_membership_plans`.
- The Policies page has one tab per group (`SETTING_GROUPS` in `services/settings_admin.php`: Borrowing for the member types, then the setting groups). Each tab is its own form, and saving opens the same tab again (`#lost-books`). Tabs come from `[data-tab-set]` in `ui.js`; without JavaScript every group shows.
- The page is built from the table: `group_name`, `label` and `description` are shown, and `value_type`, `min_value` and `max_value` check each value (the database checks them too). Rows with `is_editable = 0` are never shown as editable and the API refuses to change them.
- **When a change applies**: saved dates (due, pickup, penalty and membership end dates) never change. Rules checked live (limits, windows, days before Lost) use the new value right away.
- Saving a new `privacy_notice` also needs a new `privacy_notice_version`. Rules and notice are plain text and escaped when shown.
- Every change is written to the audit log, with old and new values.
- The membership requirement can be switched for outsiders only. Employees never need one.
- **Not settings, on purpose**: safety rules (no self-service on your own account, no fines for employees, one open borrowing, read-only audit logs), roles, statuses, the category code format, and the staff schedule in Section 6.

### 4.12 Notifications
- **In-app always**, email as an extra (PHPMailer, mock account). `email_enabled` turns notification emails off. Verification, password reset and HR emails are always sent.
- Without `smtp` in the config, and always for reserved domains like `example.com`, emails are saved in `storage/mail`. Real email is only sent encrypted, with the server's certificate checked.
- Sign-up and forgot-password send after the page is answered (`after_response()`), so a slow mail server doesn't show who has an account.
- **Email design**: code writes plain text; `services/mail_layout.php` turns it into one branded HTML layout (sent with the plain text beside it). A line ending in ":" followed by lines becomes a list, lines that are all "Name: value" become a two-column table, a link alone on its line becomes a button (for links that are needed, like verification). Notification emails start with "Hello <first name>," and end with a quieter, optional button to the website, because the email already says everything. Receipts are written by `receipt_message()`. `NOTIFICATION_MAIL` in `services/notifications.php` gives each type its label and button. `php jobs/preview_emails.php` writes every email to `storage/mail/preview` to look at. Links use `app_url` from the config.
- Types: checkout receipt, return receipt, payment receipt, ready for pickup, request cancelled, request declined, due soon (with a Renew button), overdue, book marked lost (replace by a date), missed pickup warning, found on the floor, **penalty issued** (what it is, why and until when), membership ending, suspension ended.
- Reminders from the nightly job carry a `dedupe_key`, so a catch-up run never sends the same one twice.

### 4.13 Labels and reports, librarian / admin (phase 3)
- **Labels**: by call number range or by a list of copies. Each label: the QR code of the barcode on the left, then the call number, the barcode under it and the title below, with the category colour as a stripe.
- **Reports** (`pages/reports.php`): a date range, charts (loans per month, copies right now, online requests, money per day or most used), then overdue books, missing and lost books, the repair shelf, most used books and payments per day.

---

## 5. Library policies (our own, freely changeable)

**Principle:** penalties protect the collection and are fair. For employees they are **never money and never salary**
(Philippine Labor Code Art. 113 only allows wage deductions in limited cases, and Art. 114/115 need the employee
to be heard first). Outsiders only pay for memberships, and may pay a lost book's listed price instead of replacing it.

### 5.1 Borrowing rules

| Rule | Default |
|---|---|
| One borrowing at a time | A member has at most **one open borrowing**. They can add books to it, but can't open a second one |
| Book limit | Employees 3, outsiders 2 (`libsys_member_types.max_books`). Only books that are **out** and requests that are **waiting** count. Returned books don't |
| Adding books | Allowed while under the limit, with nothing overdue, no suspension, and (outsiders) an active membership. Added books share the borrowing's due date. The screen shows that date before adding |
| Loan period | 14 days from the borrowing's first checkout. A book is on time until **11:59 PM** of its due date |
| Renewal | **Once per borrowing**, adds 14 days (`renewal_days`) to every book in it, so with the defaults nothing is out longer than 28 days after the first checkout. Not allowed while a book is overdue. Allowed while suspended. Outsiders need an active membership |
| When it closes | When **no book in it is out**. Waiting requests move to a new borrowing, which gets its own due date and renewal (Section 5.4) |
| Same title | One copy of a title per member at a time |
| Re-borrowing | Allowed right after returning |
| Requests | **One request waiting at a time** (Dec 4): a request holds one or more books sent together, and until all of them are picked up or cancelled the member can't send another. Only for a copy that is available. There is **no waitlist**: an out book shows "On loan, back by <date>". `online_requests_enabled` turns new requests off; waiting ones continue |
| Who can borrow | Active, email-verified account. Employees linked to an active employee row. Outsiders with an active membership. No overdue book, no active suspension, and no book waiting to be replaced (active REPLACEMENT or HR_REFERRAL) |
| Staff | Librarians, shelf assistants and admins borrow under the same rules as employees (`member_type` EMPLOYEE). Another staff member does the checkout, never themselves. The shelf assistant may check out books to other staff |

### 5.2 Requests and pickup

1. **Request**: the member presses **+** on a book in the catalog (or **Add to my request** on its page), which puts it in the **request cart**, a list kept in their login session (up to their limit, counting books out). The cart (`components/request_cart.php`, `scripts/cart.js`) sits beside the books on the dashboard, the catalog, the book page and My borrowing: on wide screens a panel on the right that hides to a small round button (the choice is remembered), on smaller screens that button opens it over the page, and on phones it is a sheet from the bottom. Adding and taking out never leave the page: `api/requests.php` answers `cart=1` with the cart again. From the cart they send the list as **one request**: in one database transaction the system reserves a specific available copy of each (copy and loan become REQUESTED, all with the same `requested_at`), all or none. The copy's `place` doesn't change, so staff know where to find it. If the member has an open borrowing, the request adds to it. **While a request waits** (any book REQUESTED or ON_HOLD), the member can't send another: they pick it up, or cancel it (all of it from the request's box, or one book from its own box) and send a new one. This keeps the pull list short. While a request waits, the cart shows it instead, and the books get no + button. My borrowing has two tabs: **Books** (one row per book) and **Requests** (one row per request the member sent, `my_requests()`); a request's Details box lists its books, and each book opens to its dates. `waiting_request()`, `request_cart_state()`, `request_books()` and `send_request_list()` in `services/requests.php`.
2. **Approval** (shelf assistant or librarian, 8:00, 13:00, 16:00, on the Requests page): three tables by place, in walking order (the shelves, the Just returned shelf, the hold shelf), each with who asked and when. **Approve** when the book is in hand: it goes to the hold shelf (step 3). **Decline** (Not found) after looking on the tables and carts too: that copy becomes MISSING and the request is DECLINED with the reason "Not found on the shelf". A request shows as Completed once its book is returned.
3. Approve does it at once: the book becomes ON_HOLD, place HOLD_SHELF, `pickup_by` is set to 3 days later, and the member gets "Ready at the desk until <date>". There is no second scan at the desk.
4. The librarian keeps them on the **hold shelf** behind the desk, sorted by call number. Only staff touch held books.
5. **Pickup** (Desk, Checkout and pickup): the member shows their card and ID, the screen lists their books by call number under Ready for pickup, the librarian takes them from the hold shelf and scans each one. The rule checks run again. The first checkout of a borrowing sets its due date. Receipt right away.
6. **Cancel**: the member can cancel a request before pickup, with no warning.
7. **Expired**: after the pickup date the nightly job expires the request and sends a missed-pickup warning.
8. **Clearing the hold shelf**: an expired or cancelled book becomes AVAILABLE but keeps place HOLD_SHELF, so it is never lost track of. Each morning the dashboard counts them, and the **Hold shelf** tab of the Requests page lists them. The librarian takes each one to the Just returned shelf and presses **Moved** (or **Move all**). Only copies still AVAILABLE there move, so one requested again meanwhile stays.
9. **Missed pickups**: counted per **pickup**, not per book. Books that were ready together share one `pickup_by`, so missing all of them is one miss. The 1st and 2nd within 90 days are warnings ("1 of 3"). The 3rd pauses online requests for 30 days, and **counting starts over**. Desk borrowing still works. Missed pickups are **not** strikes.
10. **Membership ends** while a request waits: the request is cancelled automatically, with no warning, and the member gets "Renew to request again". Not if another paid membership follows it.
11. **Borrowing becomes overdue, or a penalty starts that blocks borrowing**, while a request waits: the request is cancelled automatically, with no warning, and the copy goes back for others. (The member couldn't pick it up anyway.)

### 5.3 Walk-in borrowing

1. The member takes books from a shelf or the Just returned shelf.
2. At the desk: scan or type the card number, check their ID, scan each book. If they already have an open borrowing, the books are added to it.
3. The rule checks run (limit, overdue, suspension, membership, ID check). Finish. Receipt with the due date.

| Copy's status when scanned at checkout | What happens |
|---|---|
| Available (any place) | Checked out |
| Requested or On hold **by this member** | Picked up |
| Requested **by someone else** | The system gives that request another available copy, and this one is checked out. If there is none, refuse and put it on the hold shelf |
| On hold **by someone else** | Refuse. Back to the hold shelf |
| On loan to this member | "Already on your account" |
| On loan to someone else | Refuse. Check it in as found first (Section 5.4), then check it out |
| Missing | Marked found, then checked out |
| Lost | Refuse until the librarian marks it found (Section 5.8) |
| Repair or withdrawn | Refuse. To the repair shelf |

### 5.4 Returns (desk only)

1. The member hands the books over at the desk. The librarian (or the shelf assistant) scans each one in front of them. A copy that isn't on loan shows "Not on loan" and is handled like a sweep scan (Section 5.5), without counting an inside use.
2. The screen shows "Returned on time" or "Returned 2 days late". The librarian checks the condition while the member is there and taps **Damaged, can be repaired** or **Damaged, unusable** if needed (both go to the repair shelf, copy REPAIR).
3. The receipt goes out immediately: on screen, in the app and by email. **No receipt means not returned.**
4. The book goes into its code's section on the Just returned shelf (copy AVAILABLE, place JUST_RETURNED).
5. **The borrowing closes when no book in it is out**: every borrowed book is returned (or Lost). Penalties for that borrowing are settled then. This is done at Finish, in one transaction:
   - No late books: any waiting requests move to a **new open borrowing**. Its 14 days start at its own first checkout.
   - Late books: the suspension starts and any waiting requests are cancelled (Section 5.2, item 11).
   - A borrowing that only ever had requests closes when none of them is waiting anymore.

**Books left elsewhere.** A borrowed book left on a cart, table or shelf stays on the member's account and late days keep
counting. When staff find it, they take it to the desk and **scan it**, and it is checked in **as of that moment** (`returned_via = FOUND`). The member gets
"We found COOK 41 on a cart and checked it in. Next time, bring it to the desk." If nobody finds it, the normal Lost rule applies.

Signs: at the carts, "For books read here only. Borrowed books must be returned at the desk." At the desk, "Returns here. Wait for your receipt."

### 5.5 Reading inside and sweeps

- Anyone can read inside for free, no account and no sign-in. Leave books on a table or a drop-off cart. Please don't reshelve.
- **Sweeps** (shelf assistant, 13:00 and closing): collect books nobody is using, bring them to the desk and scan each one under **Return** (there is no separate Sweep tab).

| Copy's status when scanned | What happens |
|---|---|
| Available (read inside) | One row in `libsys_in_library_uses`, then to the Just returned shelf |
| On loan | Checked in as of now (`FOUND`), the member gets the "found" message |
| Requested or On hold | To the hold shelf. A requested one becomes ON_HOLD, as in a pull run |
| Missing | Marked found, **one row in `libsys_in_library_uses`** (someone was reading it), then to the Just returned shelf |
| Lost | Marked found (Section 5.8), then to the Just returned shelf |
| Repair or withdrawn | To the repair shelf |

Inside use is counted per book, never per person.

### 5.6 Reshelving runs

- Shelf assistant at the end of the day, or earlier when the Just returned shelf passes 30 books (setting).
1. Open Reshelve. It lists every copy with place JUST_RETURNED by call number (BAKE 3, BAKE 12, COOK 41...).
2. Load the cart one code section at a time and put each book into its numbered gap.
3. Tap Finish: every ticked book gets place SHELF. Every unticked book is marked **MISSING** (it wasn't on the Just returned shelf), and a summary shows how many were there and the details of each missing one.
- Flags on the list: **Reserved** (take it to the desk), **Already on shelf** (a reader reshelved it; tap and its place becomes SHELF). A book still on the list after two runs is flagged on its shelf's next check (`reshelve_skips`).
- No scanning in a run: the call number says exactly where each book goes, and the next shelf check catches anything missed.

### 5.7 Shelf checks (daily, every shelf, by reading call numbers)

- Done **before opening**, when nobody is reading and the closing sweep has already brought back everything from the tables and carts. A gap then really means something is wrong.
1. Open Shelf check. It lists the shelves not checked yet today. Pick one.
2. The phone shows that shelf's **out list**: every copy in its range whose place isn't SHELF. Requested books with place SHELF are expected there and get a "Pull it now" button.
3. Read the spines left to right and fix problems as you go:

| What you see | Do this | Saved as |
|---|---|---|
| A different code (BAKE 12 among COOK) or a number outside the range | Type its call number and put it on the Just returned shelf (place JUST_RETURNED). If it is requested, take it to the desk instead. If it is on loan, treat it as the on-loan row below | MISPLACED |
| A gap that isn't on the out list | Tap that number, the copy becomes MISSING | NOT_FOUND |
| A book from the out list, on the shelf | Just returned → tap, its place becomes SHELF. Missing → tap, found. **On loan or Lost → take it to the desk and scan it** (a wrong tap could return someone else's book) | RECOVERED |
| Two books out of order | Swap them | (not saved) |

4. Tap Finish. Every copy that should be there and wasn't ticked becomes MISSING. A summary shows the results, and the check stays in the history.
- A **full scan inventory** of every shelf happens once a year at the desk, or for a shelf that keeps having problems.

### 5.8 Missing, Lost, damage and withdrawal

| Situation | Result |
|---|---|
| A copy is missing for 30 days | The nightly job marks it LOST |
| A copy stayed missing through 2 shelf checks (finished checks of its shelf since `missing_since`) | The librarian may mark it LOST early, with a reason (audit log) |
| A borrowed book is 30 days overdue | The loan and copy become LOST, see penalties |
| A Lost book turns up, not replaced yet | Back to AVAILABLE. The member's REPLACEMENT is closed. An HR referral is closed too, and **HR is told by email**. Late penalties stay |
| A Lost book turns up, already replaced | Keep both. It keeps its call number, unless it was withdrawn: then it is restored with a new one |
| Normal wear (loose binding, faded cover) | Nothing. Condition is updated only |
| Damage that can be repaired | Copy REPAIR. No penalty. **Repaired** → AVAILABLE, place JUST_RETURNED |
| Damage that makes a book unusable | The loan is still **RETURNED** on its real date, so it is late only if it really was. The borrower replaces it (REPLACEMENT) |
| A copy the library gives up on (Lost or beyond repair) | Librarian taps **Withdraw** with a reason. It is soft deleted and its call number becomes free |

- A Lost copy **keeps its call number until it is withdrawn**. A replacement is a new copy with its own barcode and call number.
- Old records are traced by barcode (accession number), never by call number, because call numbers can be reused.

### 5.9 Accounts and identity at the desk

- The member's **library card** is a **card number** (e.g. 3F2A-91C0-7B44) shown with its QR code on My card, with a Copy button. It never changes, so the desk can scan it or type it. Because anyone could copy a number, **the desk checks an ID every time**: the card only finds the person, the screen shows what to compare (name, and for employees the employee number), and the member is served only after "ID matches". The book box also takes a scanned card, to switch members.
- **No card** (no phone, forgot the number): the librarian searches by name or employee number, then the same ID check. Employees show their company ID (the number must match the employee list). Outsiders show any valid ID with a photo (the name must match). Nothing from the ID is stored.
- **First borrowing by an employee**: the first time the desk confirms an employee's company ID, that also records the one-time company ID check (`identity_verified_at`, `identity_verified_by`). Only the date and the staff member are stored. Staff accounts are marked checked when the admin creates them.
- **Own account rule**: staff can't do any of these on their own account: checkout, pickup, return, check in as found, record a cash payment, mark a replacement received, ID check, void, waive, or change role. Online things any member can do for themselves (request, cancel, renew, pay online) are fine.
- The desk scan box also accepts a typed call number (COOK 41) if a barcode won't scan. For a return or a found book the screen then shows the title and the borrower, and asks for a confirmation.

### 5.10 Penalties (no money for employees)

| Situation | Result | Stored as |
|---|---|---|
| A book in the borrowing is overdue | Can't borrow, request or add books until it's back | Calculated, not stored |
| A borrowing is returned late | **Suspension** for as many days as its latest book was late (max 30), starting when the borrowing closes, plus **1 strike** for the borrowing (not one per book). Up to `grace_days` (0) late gives no penalty; past it, all late days count | SUSPENSION, STRIKE |
| A book in the borrowing became Lost (30 days overdue) | **1 strike** for the borrowing when it closes, on top of the replacement. **No suspension** (Dec 4): the replacement already stops borrowing, and the member was blocked for the 30 overdue days. `lost_counts_as_days` (0) gives a Lost book late days for a suspension, if a library wants one | STRIKE |
| 3 active strikes within 180 days | **90-day suspension**. It replaces a shorter one: the later end date wins. The 3 strikes are then RESOLVED, so **counting starts over at 0** | SUSPENSION |
| 3 missed pickups within 90 days | Online requests paused for 30 days, then counting starts over | REQUEST_PAUSE |
| Lost (30 days overdue), or returned with unusable damage | **Replace** with the same title, same or newer edition (or one the librarian approves) within 30 days. Outsiders may pay the listed price instead (`allow_lost_book_payment`). **No borrowing, requests or adding books until it is settled** | REPLACEMENT |
| Not settled after 30 days | Employees: **referred to HR** by email (anything after that is HR's process, outside the system). Outsiders: **membership cancelled**. The REPLACEMENT **stays ACTIVE** | HR_REFERRAL, MEMBERSHIP_CANCELLED |

- Every penalty is a row in `libsys_penalties`, is written to `libsys_audit_logs`, and the member gets a PENALTY_ISSUED message.
- **The short version**: late means a suspension and a strike; lost or unusable means replace it (plus a strike if it was late or lost); 3 strikes in 180 days mean 90 days. Each penalty answers one question: the suspension "how late this time?", the strike "does it keep happening?" (so someone always a day late is still stopped), the replacement "how does the library get the book back?". The member page shows penalties grouped by what caused them (`penalty_cases()`).
- A librarian or the admin can **waive** any penalty with a required reason, e.g. a staff mistake shown in the audit log. **Waived strikes never count.** If waived strikes had already caused the 90-day suspension, the admin waives that too.
- Suspensions, pending replacements and HR referrals stop new borrowing, requests and adding books. They don't stop renewing.
- A REPLACEMENT is **settled** when the book is replaced, paid for (outsiders), found, or waived. Settling it also closes its HR_REFERRAL.
- After MEMBERSHIP_CANCELLED an outsider **can't buy a new membership until the REPLACEMENT is settled**, so nobody can lose a book and rejoin for ₱100.

**Example.** Mark, an employee, borrows 2 books on Dec 1, due Dec 15. On Dec 3 he adds a third, also due Dec 15. On Dec 13 he renews, and all three
are due Dec 29. He returns BAKE 12 on Dec 29 (on time), COOK 41 on Dec 31 (2 days late) and PSTR 7 on Jan 3 (5 days late).
- Dec 30 to Jan 3: blocked, he has overdue books.
- When PSTR 7 comes back: **1 strike** (one borrowing) and a **5-day suspension** (the longest delay), so he can borrow again on Jan 8.

**Example 2.** Ana's books are due Dec 15 and she has a book on hold until Dec 18. She returns everything on Dec 15, so the borrowing closes with no
penalty and the hold moves to a new borrowing. She picks it up on Dec 16, and it is due Dec 30.

### 5.11 Memberships and payments (outsiders)

| Plan | Price |
|---|---|
| 1 month | ₱100 |
| 1 year | ₱500 |

- **Online (PayMongo, test mode)**: the server creates a Checkout Session with the secret key from the git-ignored config and saves its id
  on a PENDING transaction and a PENDING membership. The member pays on PayMongo's page (cards, GCash, Maya). On our success page the server
  retrieves the session and marks the transaction PAID and the membership ACTIVE (dates set) **only if one of its payments is paid**. Cancel or
  failure → FAILED. No webhook: XAMPP on localhost can't be reached from the internet. QR Ph stays off, because in test mode it still makes real QR codes.
- **If the member pays but closes the page**: a **Check payment** button (member and staff) and the nightly job both ask PayMongo again. All three use the same check, which is safe to run twice. A payment still unpaid after 24 hours is expired at PayMongo, then FAILED. A member with a PENDING payment finishes or cancels it before starting another.
- **Safety**: only keys starting with `sk_test_` are used, and a session that isn't a test session is refused. The amount and currency paid must be exactly what we asked. PayMongo is never called inside a database transaction, and gets nothing about the member.
- A payment becomes FAILED only after PayMongo expired the page. While PayMongo is still processing, it stays PENDING. The API used is `/v1` (create, retrieve, expire).
- Online payment is for memberships. A lost book is paid in cash at the desk.
- `online_payments_enabled` turns new online payments off. Pending ones are still checked.
- **At the desk**: cash, recorded by the librarian on Transactions (CASH, PAID). A wrong entry is **voided with a reason**, never edited or deleted.
- **Choose online, pay at the desk** (the way to get a membership while PayMongo isn't set up): on Membership the member picks a plan. It is saved as a PENDING membership with **no payment row** (a cash row always needs the staff member who took the money). The desk's member panel shows it and puts "Received: 1 year, ₱500" first; paying it starts that membership. Paying another plan drops the choice. The member can cancel it before paying. One choice at a time, and not while an online payment waits.
- **Voids** are for cash entries only, done by a **different staff member** than the one who recorded it, and never on their own account. What it paid for is undone: the membership becomes CANCELLED (its waiting requests too), or the REPLACEMENT becomes ACTIVE again.
- Renewing early: allowed only in the last `membership_renew_days` (30) of a paid membership, so nobody buys a second one by mistake. The new period is a new membership that starts when the current one ends. Reminder 7 days before the end, only if no other paid membership follows.
- When a membership ends **and no other paid one follows**: waiting requests are cancelled, books already out stay due on their date, and the member can still read inside.

### 5.12 Codes and labels

- **Category code**: 3–5 capital letters, a real word or the word with vowels dropped: BAKE, PSTR, COOK, BUSN, SAFE. Never rename a code. No two codes one letter apart (BAKE and CAKE would be too close).
- **Call number** = code + number, e.g. **COOK 41**. Each copy gets the lowest free number in its category that fits a shelf range, so numbers of withdrawn copies are reused and a gap almost always means "out" or "missing". Each copy has its own number.
- The number is saved on its own (`copy_no`) for sorting, so COOK 3 comes before COOK 12. `call_no` is the full text for people and scanning. One helper writes both.
- **Shelf ranges** are saved (`start_no`, `end_no`) and can't overlap within a category. The system picks the shelf from the number. When no range has room, it asks for a new shelf or a longer range.
- **Spine label**: code on top, number below. **QR code** of the barcode (accession) number on the outside back cover, near the top of the spine, so it scans without opening the book.
- **Shelf signs** show the code and range. Leave about a quarter of every shelf empty for new books.
- The barcode is the copy's identity for scanning. The call number is its place, for people.

---

## 6. Daily routine

| Time | Librarian (desk) | Shelf assistant (floor) |
|---|---|---|
| Overnight | The system: reminders, overdue notices, expiries, Lost marking, membership reminders, payment rechecks (catches up if the PC was off) | |
| 7:00, before opening | Prepare the desk | Shelf checks |
| 8:00, opening | Clear the hold shelf to the Just returned shelf | Pull run |
| 9:00 | Desk | Reshelving run |
| 12:00 | Desk (lunch crowd) | On the floor helping readers |
| 13:00 | Desk | Sweep, pull run |
| 14:30 | Desk | Helping readers, labels, repairs |
| 16:00 | Desk | Pull run, reshelving run |
| Closing | Desk | Closing sweep |

- The librarian stays at the desk all day, so pickups, walk-ins and returns never wait. The shelf assistant does all the walking.
- When the librarian is away from the desk, the shelf assistant covers returns.
- When the librarian borrows or returns their own books, the shelf assistant or the admin does it.

---

## 7. Database (MSSQL), ERD summary

### Shared database rules
- The tables live in one **shared OJT training database**, next to other interns' systems. Its name and login are only in the git-ignored config.
- **Every table starts with `libsys_`**: `<system>_<table>`, `snake_case`, plural, e.g. `libsys_users`.
- Named constraints and indexes use the prefix too (`PK_libsys_users`, `CK_libsys_loans_status`, `UX_libsys_loans_active_copy`), so they never clash with another system's.
- Scripts only touch `libsys_` tables. Never `DROP DATABASE`, never change database-wide settings, never read or change another system's tables.
- Other company databases (employee or company data) are **not used**. `libsys_employees` is our own mock list.
- Other interns can open this database, so it holds mock data only.

### Naming and IDs
Columns are not prefixed. `id` columns use the short name (`user_id`, `loan_id`). Main records use **soft delete** (`deleted_at`).

**ID rule (from seniors):** primary keys are `INT IDENTITY`. Anything shown to users or used in URLs uses a non-guessable
`public_id UNIQUEIDENTIFIER DEFAULT NEWID()` (users, borrow_sessions, loans, transactions). Endpoints also check that the record belongs to the logged-in member.

**Standard columns (not repeated below):** every table except `libsys_book_authors` and `libsys_settings` has `created_at DATETIME2(0) DEFAULT GETDATE()`. Tables marked † also have `updated_at` and `deleted_at`.

**25 tables in six modules:**

| Module | Table | Key columns |
|---|---|---|
| Accounts | `libsys_roles` | role_id, name (ADMIN, LIBRARIAN, SHELF_ASSISTANT, MEMBER), description |
| | `libsys_member_types` | member_type_id, name (EMPLOYEE, OUTSIDER), max_books, loan_days, max_renewals, **renewal_days**, needs_membership |
| | `libsys_departments` † | department_id, code, name, is_active |
| | `libsys_employees` † | employee_id, employee_no (unique), first_name, last_name, department_id FK, is_active (the mock HR list) |
| | `libsys_users` † | user_id, public_id, role_id FK, member_type_id FK (EMPLOYEE for staff too), employee_id FK (null for outsiders, unique), first_name, last_name, email (unique), phone (unique), password_hash, status, email_verified_at, identity_verified_at, identity_verified_by FK, privacy_consent_at, privacy_notice_version, failed_login_count, locked_until, anonymized_at, last_login_at |
| | `libsys_user_tokens` | token_id, user_id FK, purpose, token_hash, attempts, expires_at, used_at |
| | `libsys_notifications` | notification_id, user_id FK, type, title, body, link_url, **dedupe_key**, read_at, emailed_at |
| Payments | `libsys_membership_plans` † | plan_id, name, months, price, is_active |
| | `libsys_memberships` | membership_id, user_id FK, plan_id FK, starts_at, ends_at (set when paid), status |
| | `libsys_transactions` | transaction_id, public_id, user_id FK, membership_id FK, loan_id FK, type, amount, method, status, provider_ref (PayMongo session id), paid_at, void_reason, voided_by FK, voided_at, recorded_by FK (null when paid online) |
| Circulation | `libsys_borrow_sessions` | session_id, public_id, user_id FK, status (OPEN, CLOSED), opened_at, first_borrowed_at, due_at (end of day), renew_count, closed_at |
| | `libsys_loans` | loan_id, **public_id**, session_id FK, copy_id FK, channel, status, decline_reason, requested_at, ready_at, pickup_by (DATE), borrowed_at, issued_by FK, returned_at, returned_via, received_by FK, return_condition, **cancelled_at**, **lost_at** |
| | `libsys_penalties` | penalty_id, user_id FK, session_id FK, loan_id FK, type, status, reason, starts_at, ends_at, issued_by FK (null = system), resolved_by FK, resolved_at, resolution_note |
| Catalog | `libsys_categories` † | category_id, **code** (unique), name, description |
| | `libsys_authors` †, `libsys_book_authors` | author_id, name / book_id + author_id |
| | `libsys_books` † | book_id, isbn, category_id FK, title, subtitle, publisher, published_year, language, pages, description, cover_url, resource_type, google_volume_id, created_by FK |
| | `libsys_locations` † | location_id, name, building, floor |
| | `libsys_shelves` † | shelf_id, location_id FK, category_id FK, code, name, **start_no**, **end_no** |
| | `libsys_book_copies` † | copy_id, book_id FK, shelf_id FK, **copy_no** (INT, for sorting), **call_no** (unique among active copies), accession_no (barcode, unique), condition, status, **place**, listed_price, missing_since, **reshelve_skips**, **withdraw_reason**, acquired_at |
| Floor work | `libsys_shelf_checks` | check_id, shelf_id FK, checked_by FK, started_at, finished_at, status, not_found_count, misplaced_count, recovered_count |
| | `libsys_shelf_check_items` | item_id, check_id FK, copy_id FK, result, note (problems only) |
| | `libsys_in_library_uses` | use_id, copy_id FK, recorded_by FK, recorded_at |
| System | `libsys_audit_logs` | log_id (BIGINT), user_id FK (nullable), action, module, record_id (NVARCHAR, so it also fits a setting key), old_values, new_values (JSON), ip_address, user_agent |
| | `libsys_settings` | setting_key PK, **group_name**, **label**, **description**, **value_type**, **min_value**, **max_value**, setting_value (NVARCHAR(MAX)), **is_editable**, updated_by FK, updated_at |

### Status values (CHECK constraints)
- `libsys_users.status`: PENDING (email not verified), ACTIVE, INACTIVE
- `libsys_user_tokens.purpose`: VERIFY_EMAIL, RESET_PASSWORD
- `libsys_book_copies.status`: AVAILABLE, REQUESTED, ON_HOLD, ON_LOAN, MISSING, LOST, REPAIR
- `libsys_book_copies.place`: SHELF, JUST_RETURNED, HOLD_SHELF, OUT, REPAIR_SHELF, UNKNOWN
- `libsys_book_copies.condition`: NEW, GOOD, FAIR, DAMAGED
- `libsys_books.resource_type`: BOOK, MAGAZINE, MANUAL
- `libsys_borrow_sessions.status`: OPEN, CLOSED
- `libsys_loans.channel`: DESK, ONLINE
- `libsys_loans.status`: REQUESTED, ON_HOLD, BORROWED, RETURNED, CANCELLED, DECLINED, EXPIRED, LOST
- `libsys_loans.returned_via`: DESK, FOUND · `libsys_loans.return_condition`: OK, DAMAGED (repairable), UNUSABLE
- `libsys_penalties.type`: SUSPENSION, STRIKE, REQUEST_PAUSE, REPLACEMENT, HR_REFERRAL, MEMBERSHIP_CANCELLED
- `libsys_penalties.status`: ACTIVE, RESOLVED, WAIVED
- `libsys_memberships.status`: PENDING, ACTIVE, EXPIRED, CANCELLED
- `libsys_transactions.type`: NEW_MEMBERSHIP, RENEWAL, LOST_BOOK · `method`: CASH, ONLINE · `status`: PENDING, PAID, FAILED, VOIDED
- `libsys_shelf_checks.status`: IN_PROGRESS, DONE · `libsys_shelf_check_items.result`: NOT_FOUND, MISPLACED, RECOVERED
- `libsys_roles.name`: ADMIN, LIBRARIAN, SHELF_ASSISTANT, MEMBER · `libsys_member_types.name`: EMPLOYEE, OUTSIDER
- `libsys_notifications.type`: CHECKOUT_RECEIPT, RETURN_RECEIPT, PAYMENT_RECEIPT, READY_FOR_PICKUP, REQUEST_CANCELLED, REQUEST_DECLINED, DUE_SOON, OVERDUE, BOOK_LOST, MISSED_PICKUP, FOUND_ON_FLOOR, PENALTY_ISSUED, MEMBERSHIP_ENDING, SUSPENSION_ENDED
- `libsys_settings.value_type`: NUMBER, TEXT, BOOL, EMAIL, DATETIME
- `libsys_audit_logs.action`: CREATE, UPDATE, DELETE, LOGIN, LOGOUT, LOGIN_FAILED, REQUEST, CANCEL, EXPIRE, PULL_RUN, CHECKOUT, RETURN, RENEW, PAYMENT, ID_CHECK, SWEEP, RESHELVE_RUN, SHELF_CHECK, MARK_MISSING, MARK_LOST, WITHDRAW, VOID, WAIVE

### Status and place of a copy
`status` says **what is happening** to a copy, `place` says **where it is**. Allowed pairs (one CHECK constraint):

| Status | Allowed places |
|---|---|
| AVAILABLE | SHELF, JUST_RETURNED, HOLD_SHELF (waiting to be cleared) |
| REQUESTED | SHELF, JUST_RETURNED, HOLD_SHELF |
| ON_HOLD | HOLD_SHELF |
| ON_LOAN | OUT |
| MISSING, LOST | UNKNOWN |
| REPAIR | REPAIR_SHELF |

There is no TO_RESHELVE status anymore. It is AVAILABLE + JUST_RETURNED.

### Relationships (prefix left out)
- roles 1 → N users, member_types 1 → N users, departments 1 → N employees, employees 1 → 0..1 users (not counting deleted accounts)
- users 1 → N user_tokens, notifications, memberships, transactions, borrow_sessions, penalties
- membership_plans 1 → N memberships, memberships 1 → N transactions, loans 1 → N transactions (lost-book payments)
- borrow_sessions 1 → N loans, book_copies 1 → N loans, borrow_sessions and loans 1 → N penalties
- categories 1 → N books and shelves, books N ↔ N authors (via book_authors), books 1 → N book_copies
- locations 1 → N shelves, shelves 1 → N book_copies and shelf_checks, shelf_checks 1 → N shelf_check_items
- book_copies 1 → N shelf_check_items and in_library_uses, users 1 → N audit_logs
- Every `*_by` column points to `libsys_users.user_id`.

### Indexes that enforce rules
- One open borrowing per member: unique index on `libsys_borrow_sessions(user_id) WHERE status = 'OPEN'`.
- **One active loan per copy**: unique index on `libsys_loans(copy_id) WHERE status IN ('REQUESTED','ON_HOLD','BORROWED')`.
- One account per email: unique index on `libsys_users(email) WHERE deleted_at IS NULL`.
- One account per employee and per phone: unique indexes on `libsys_users(employee_id)` and `libsys_users(phone)`, each `WHERE <column> IS NOT NULL AND deleted_at IS NULL`.
- Call numbers: unique index on `libsys_book_copies(call_no) WHERE deleted_at IS NULL`, so a withdrawn copy's number can be reused.
- Send once: unique index on `libsys_notifications(dedupe_key) WHERE dedupe_key IS NOT NULL`.

### Rule checks (in `services/`)
- **Overdue** = the open borrowing's `due_at < GETDATE()` with any loan still BORROWED. Calculated, never stored. `due_at` is 23:59:59 of the due date.
- **Books counted** = loans of the open borrowing that are BORROWED, ON_HOLD or REQUESTED.
- **can_borrow** (start, add or request) = account ACTIVE and email verified + employee linked to an active employee row, or outsider membership ACTIVE with today between its dates + nothing overdue + no active SUSPENSION, REPLACEMENT or HR_REFERRAL + books counted + books being added ≤ `max_books` + not already holding or requesting this title. For online requests also: `online_requests_enabled`, no active REQUEST_PAUSE, and no request already waiting. At the desk also: not the staff member's own account, and (employees) ID checked. At pickup the book is already counted, so it isn't counted or title-checked against itself.
- **can_renew** = books out + `renew_count < max_renewals` + nothing overdue + (outsiders) membership active. A suspension doesn't block it.
- **is_own_account** = the member of the record is the logged-in staff member. Checked by every action listed in Section 5.9.
- **can_buy_membership** = not MEMBERSHIP_CANCELLED with its REPLACEMENT still ACTIVE, and no PENDING payment.
- **can_void** = cash and PAID + not the staff member who recorded it + not their own account.
- **Active SUSPENSION / REQUEST_PAUSE** = status ACTIVE and today is before `ends_at`. A 5-day suspension from Jan 3 ends at the start of Jan 8.
- **Strikes** = number of **ACTIVE** STRIKE rows in the last 180 days (waived and resolved ones don't count). The 3rd creates the 90-day suspension and sets those strikes to RESOLVED.
- **Missed pickups** = distinct `(user_id, pickup_by)` pairs among loans EXPIRED in the last 90 days, with `pickup_by` after the member's latest REQUEST_PAUSE started. Books that were ready together count as one miss.
- **Closing a borrowing** = when its last BORROWED loan becomes RETURNED or LOST, or (never borrowed) when no request in it is waiting. In one transaction: set CLOSED and `closed_at`, create late penalties, then either move waiting loans to a new OPEN borrowing (`session_id` updated) or cancel them if a penalty now blocks borrowing.
- **Late days** per loan = `DATEDIFF(day, due_at, returned_at)`, never below 0, for RETURNED loans (including UNUSABLE), and `lost_counts_as_days` (0) for LOST loans. A RETURNED loan that is `grace_days` late or less counts as 0. The borrowing's suspension is the largest of these (max `max_suspension_days`); none when it is 0. If any loan was late or Lost, the borrowing gets 1 strike.
- **Reserving or checking out** happens inside **one transaction**. Lock the member's `libsys_users` row first, then the copy (`UPDLOCK, HOLDLOCK`), then count and write. Two people can't get the same copy, and two tabs can't pass the limit. Always in that order, to avoid deadlocks.
- **Clear the hold shelf** = copies with place HOLD_SHELF and status AVAILABLE.

### Nightly job (`jobs/`, Windows Task Scheduler)
Saves `last_job_run_at` and catches up on everything since then if the PC was off. Safe to run twice: each step only picks rows still in the old status, and messages use `dedupe_key` (type + record + date, e.g. `DUE_SOON:15:2026-12-29`). Each row is its own transaction with its member locked and checked again, so one bad row stops nothing else. Only one job can run at a time (`sp_getapplock`). `storage/job.log` holds counts only, never names. **Built: all steps except anonymizing (8).**
1. Expire requests past `pickup_by`, send one missed-pickup warning per pickup (not per book), create REQUEST_PAUSE on the 3rd.
2. Due-soon reminders 2 days before `due_at`. One overdue notice per due date, and waiting requests in an overdue borrowing are cancelled.
3. Mark loans LOST at 30 days overdue, create REPLACEMENT (30 days) and send BOOK_LOST. After the deadline: HR_REFERRAL (email to `hr_email`) or MEMBERSHIP_CANCELLED. The REPLACEMENT stays ACTIVE.
4. Mark copies LOST after 30 days MISSING.
5. Recheck PENDING payments with PayMongo, **before** memberships are handled.
6. Membership reminders 7 days before the end. At the end: EXPIRED, and waiting requests cancelled **only if no other paid membership follows**.
7. Finished suspensions and request pauses become RESOLVED, with suspension-ended messages.
8. Anonymize accounts closed (`deleted_at`) longer than `account_retention_months` ago.

### Settings keys
42 keys. Their labels, limits and starting values are in `database/001_create_tables.sql` (and `003_category_colours_and_renew_window.sql`, `004_email_codes.sql`, `005_lost_books_no_suspension.sql`).
- **General**: `library_name`, `opening_hours`, `contact_email` (mock), `contact_phone` (mock), `library_rules`, `hr_email` (mock), `email_enabled` (on)
- **Requests**: `online_requests_enabled` (on), `pickup_days` (3), `missed_pickup_limit` (3), `missed_pickup_window_days` (90), `request_pause_days` (30)
- **Reminders**: `due_reminder_days` (2), `membership_reminder_days` (7)
- **Penalties**: `grace_days` (0), `max_suspension_days` (30), `strike_limit` (3), `strike_window_days` (180), `strike_suspension_days` (90)
- **Lost books**: `lost_after_overdue_days` (30), `lost_counts_as_days` (0, was 30 until `005_lost_books_no_suspension.sql`), `replacement_days` (30), `allow_lost_book_payment` (on), `missing_to_lost_days` (30), `missing_check_limit` (2)
- **Floor work**: `reshelve_alert_count` (30), `reshelve_skip_limit` (2)
- **Payments**: `online_payments_enabled` (on), `payment_pending_hours` (24), `membership_renew_days` (30)
- **Security**: `login_max_failures` (5), `login_lock_minutes` (15), `password_min_length` (8), `session_timeout_minutes` (30), `verify_code_minutes` (15), `verify_link_hours` (24, how long an unverified sign-up holds its email), `reset_link_minutes` (30). (`qr_valid_minutes` was removed by `database/002_remove_card_code_minutes.sql`.)
- **Privacy**: `privacy_notice`, `privacy_notice_version` (1.0), `account_retention_months` (12)
- **System** (not editable): `last_job_run_at`

Book limits, loan days, renewals and renewal days are in `libsys_member_types`. Prices are in `libsys_membership_plans`.

---

## 8. Mock data plan

We do **not** use real LRN data, so all data is mock. `php database/seed_mock_data.php` adds it once, with dates counted from the day it runs. Every mock account uses the `seed_password` in `connection/config.php`.

**Starting over**: `php database/reset_mock_data.php` (asks you to type RESET) empties the `libsys_` data tables and runs the seed again. It keeps roles, member types, settings and the two plans (plans and member types get their starting values back; settings keep their current values). Use it when the tests drift: they move the mock rows' dates forward, so mock rows changed by hand in the app (a request picked up, an ID checked) end up with wrong dates and counts. Reset again right before a demo.

- **Books**: pull real metadata once from the Google Books API (pastry, baking, chocolate, food safety, HACCP, leadership, Excel), save as a JSON seed file, insert with a seed script. About 60–100 titles, 1–3 copies each.
- **Covers**: LRN runs a no-cloud environment, so download covers to `assets/covers/` or use a placeholder.
- **Categories and codes**: e.g. Baking BAKE, Pastry PSTR, Cooking COOK, Business BUSN, Food safety SAFE, with colours (SAFE has none). Copies get call numbers in order.
- **Shelves**: one or two per category, each with a number range.
- **Departments** (mock): Production, R&D, Quality Assurance, HR, IT, Finance, Logistics, Sales & Marketing.
- **Employees** (mock HR list): about 30 rows with fake names and fake numbers. A few inactive.
- **Users**: 1 admin, 1 librarian, 1 shelf assistant, about 15 employee members (two not ID-checked yet) and 8 outsiders.
- **Memberships and transactions**: active, expired and pending memberships, one early renewal. PayMongo test payments (PAID, FAILED and one PENDING), cash payments, one voided duplicate, one lost-book payment.
- **Borrowings**: open and closed, with requests in every status, including the Mark and Ana examples in Section 5.10.
- **Penalties**: active and past suspensions, strikes (one waived), one request pause, one replacement pending, one cancelled membership with its replacement still active.
- **Copies**: at least one in every status and place pair, including a cancelled hold still on the hold shelf.
- **Floor work**: a few shelf checks with NOT_FOUND, MISPLACED and RECOVERED items, and a few weeks of `libsys_in_library_uses`.

---

## 9. Security and privacy checklist

- PDO **prepared statements** everywhere, no string-concatenated SQL.
- `password_hash()` for passwords, never plain text. Login lock after 5 failures.
- Role check on **every** page and API endpoint, not only hidden buttons. Also an ownership check on member records, and the own account rule.
- CSRF token on forms, `htmlspecialchars()` on all output.
- DB server, name and login, PayMongo keys and SMTP login in `connection/config.php`, listed in `.gitignore`. Commit `config.example.php` instead. **Test keys only.**
- The card number only finds a member. The desk serves them only after comparing their ID, and the server refuses until that is confirmed.
- Data Privacy Act basics: privacy notice and consent at sign-up (saved as `privacy_consent_at` and `privacy_notice_version`), collect only what the library needs, borrowing history visible only to the member and staff, nothing from an ID stored except that it was checked.
- **Data-keeping period**: 12 months after an account is closed, its name, email, phone and employee link are anonymized. Loan counts stay for reports. An account with an open borrowing or an active penalty is never anonymized.
- Public repo: no real names, no real employee numbers, no company files, no internal server or database names.

---

## 10. Git / GitHub

- Repo name suggestion: `lrn-library-management-system` (public).
- Branches: `main` (stable), `dev` (work in progress).
- Commit style: `feat: add book CRUD`, `fix: overdue count`, `docs: update ERD`.
- `.gitignore`: `connection/config.php`, `vendor/`, `node_modules/`, `.env`.

---

## 11. Build phases and next steps

**Build in phases, so the six required features are never at risk:**
1. Required features (public page, login/sign-up, dashboard, CRUD with manual book entry, audit logs, user management), plus **email** (verification and password reset), desk checkout and returns, **cash payments**, and a **basic nightly job** (due-soon and overdue messages, membership reminders and endings). Overdue blocking works from here.
2. Online requests, pull runs, the hold shelf and penalties, with their nightly steps. **Until phase 2, late returns are recorded but give no penalty.**
3. Reshelving runs, sweeps, shelf checks and the shelf assistant role. Labels and reports.
4. PayMongo, with the payment recheck.

- [x] Plan system functions and library policies (this file, final)
- [x] ERD updated to 25 tables (Nov 29)
- [x] Five open gaps settled (Dec 1): missed pickups per pickup, replacements block borrowing, consent saved on `libsys_users`, staff can borrow (no self-checkout), Lost counts as 30 days late (changed Dec 4: a Lost book gives a strike and a replacement, no suspension)
- [x] Gap review (Dec 1): 29 gaps settled, ERD and this file updated, `libsys_` table prefix for the shared database
- [ ] Update the flow doc and the UI mockup to match this file
- [ ] Time a walk-in loan and a return, paper logbook vs the mockup, for the presentation
- [x] Write `README.md` and `DEMO.md` (Dec 1)
- [x] Redesign (Dec 1): black, white and the logo pink. Guests get a landing page, readers a top bar, staff a side menu. The choices are in `mockups/`
- [x] Reader side redesigned (Dec 2): glass top bar, animated landing page, one-page catalog with filters, book page with a request box, log in and sign up, library card, borrowing history, membership with payments. No browser alert or confirm boxes anywhere
- [x] Tests moved into `tests/` (Dec 1). Run `php tests/run.php` after every change, when nobody is using the app
- [ ] Create the public GitHub repo with README + this file
- [ ] Presentation and feedback from seniors
- [x] Create folder structure, config and PDO connection (Dec 1)
- [x] Run the connection check against the shared database (Dec 1, passed)
- [x] Serve the project from XAMPP, with private files blocked (Dec 1)
- [x] Write the table script, `database/001_create_tables.sql` (Dec 1)
- [x] Run the table script on the shared database (Dec 1, 25 tables verified). Later changes need a new numbered script (`002_...`), never an edit to 001
- [x] Test the database rules (Dec 1, 117 passed, undone)
- [x] Write the mock data script, `database/seed_mock_data.php` with `database/seed/books.json` (Dec 1)
- [x] Run the mock data script on the shared database (Dec 1)
- [ ] Add ISBNs, descriptions and covers to the mock books (titles, authors and years were typed from memory and are not verified)
- [x] Phase 1, part 1 (Dec 1): settings, `audit_log()`, sessions, CSRF, role guard, login, login lock, logout, privacy notice, role dashboards. Plain CSS until Tailwind is set up
- [x] Phase 1, part 2 (Dec 1): sign-up, email verification and password reset. Emails are saved in `storage/mail` (git-ignored) until PHPMailer replaces the inside of `send_mail()`
- [x] Phase 1, part 3 (Dec 1): user management, the employee list and the audit log page
- [x] Phase 1, part 4 (Dec 1): books and copies (ISBN lookup, call numbers, barcodes, repair, withdraw, restore)
- [x] Phase 1, part 5 (Dec 1): the public page (search, categories, book page, rules, hours, plans)
- [x] Phase 1, part 6 (Dec 1): categories, authors, locations, shelves, departments and plans (one shared design in `services/lists.php`), and the Settings page
- [x] Phase 1, part 7 (Dec 1): the desk (card number, ID search and check, checkout, returns, renew, cash memberships, voids, receipts)
- [x] Phase 1, part 8 (Dec 1): the basic nightly job (`jobs/nightly.php`, rules in `services/nightly.php`): due soon, overdue, memberships ending and ended
- [x] Phase 1, part 9 (Dec 1): PHPMailer v7.2.0 in `lib/phpmailer` (4 files, fingerprints checked against the official repository)
- [ ] Phase 1, left to set up: `smtp` in `config.php`, a real test email (`php jobs/send_test_email.php <address>`), the job in Task Scheduler
- [x] Phase 2 (Dec 1): online requests and cancelling, pull runs, the hold shelf, swapping a requested copy at checkout, all penalties, waiving, replacements received or paid, found copies, and the phase 2 nightly steps
- [x] Phase 3 (Dec 1): sweeps, reshelving runs, shelf checks, marking a missing copy lost early, labels (Code 128) and reports
- [x] Phase 4 (Dec 1): PayMongo test payments for memberships, Check payment, cancelling, and the nightly recheck. Tested only against a pretend PayMongo so far
- [ ] `paymongo_secret_key` (sk_test_) in `config.php`, then one real test payment
- [ ] Anonymizing closed accounts (nightly step 8), online payment of lost books, a page for the yearly inventory
- [ ] Google Books API key (free, in `config.php` as `google_books_key`), then ISBNs, descriptions and covers
- [ ] Build the rest of phase 1 to 4

---

## 12. Out of scope (decided)

Resignation / exit clearance, closed days (the library is open every day), handling real money beyond recording payments,
minimum age, deposits, a waitlist, "Can't find it" requests, a claims-returned process, a return box, inside-only or
employees-only books, colour codes in place of call numbers, self-checkout on the member's phone, PayMongo webhooks on localhost, numbered hold
slots, a one-time ID check for outsiders, a waiting period before borrowing the same book again, phone camera scanning,
real hosting, real company databases.

---

## 13. Notes for Claude (AI assistant)

- Follow the LRN Coding Standard Policy above for every file.
- Use PDO with the `sqlsrv` DSN, not mysqli. SQL must be **T-SQL**: `TOP`, `GETDATE()`, `NEWID()`, `OFFSET … FETCH`, `IDENTITY(1,1)`, filtered unique indexes.
- **Every table, named constraint and index carries `libsys_`.** Only touch `libsys_` tables. The database is shared.
- Never hardcode credentials or keys. Never add real company data. PayMongo test keys only.
- No fines, fees or salary features for employees. The only payments are outsider memberships and outsider lost books, recorded in `libsys_transactions`.
- Read policy numbers from `libsys_settings` and `libsys_member_types`, never hardcode them.
- Every page and endpoint requires `services/bootstrap.php` first, then calls `require_login()` or `require_role()`. Forms use `csrf_field()`, POST handlers check it, output uses `e()`, links use `url()`.
- Changes go through `api/`: start with `api_guard(roles)`, end with `answer_form()`. Forms use `method="post" data-api="..."` and `scripts/forms.js`. Lists use `page_of()` and `pagination()`.
- Never use `IDENTITY_INSERT` with a large number in a test: undoing the transaction does not undo the ID counter.
- `DATETIME2(0)` rounds to the nearest second, so a time just saved can be up to half a second in the future. Don't compare "starts_at <= GETDATE()" right after saving it.
- Requests a page makes by itself define `PASSIVE_REQUEST` before the bootstrap, so they don't keep a login alive. Email goes out after the transaction (`email_notifications()`).
- Lock order inside a transaction: admins, users (lower id first), book, categories (lower id first), copies (lower id first). Always the same, to avoid deadlocks.
- Required component files share variables with the page, so prefix their own variables (e.g. `$nav...`).
- No inline scripts or styles: the Content-Security-Policy blocks them.
- Icons are our own (`icon()`). Styles and scripts are linked with `asset()`. Company images are in `assets/brand/` (git-ignored), and pages must work without them (`brand_image()`).
- **Feedback on every action**: `ui.js` wraps `fetch`, so every request a page script sends shows a thin bar at the top and a spinner on the button that was pressed (`setBusy(button, true)` does it by hand). Links to our pages and forms the browser sends itself show the bar too. Say what was saved with a toast (`toast('Book added.')`, or a `?done=` message), never only a reload.
- Never `alert()` or `confirm()`. `scripts/ui.js` (on every page) gives `askFirst()` (a question box with an icon) and `toast()`, shows field checks under each field, and turns `?done=` messages into toasts (and takes `done=` out of the address). Every `<dialog class="sheet">` gets a × in its corner. A box's buttons go in one row at the bottom, `<div class="sheet-foot">`: the dangerous one on the left (`push-left`), Close and Save on the right; a Save outside its form uses `form="<form id>"`. A details box starts with `<div class="sheet-head">` (icon or avatar, eyebrow, title, status badge). Forms ask first with `data-confirm`, `data-confirm-yes` and `data-confirm-danger`. Boxes on a page are `<dialog class="sheet">`, opened with `command="show-modal" commandfor="..." data-open="..."`.
- **Every table has search, filtering, sorting and pages.** Long lists are paged by the server: `page_of()` with `sort_order()` in the service, `sort_header()` for the headings and `pagination()` under it, and the table gets `data-server`. A table the server sends whole gets `class="data-table"` and `ui.js` adds search, sorting and pages; mark a column `data-filter` for a filter box, a table `data-plain` to skip it, a table `data-tools` to always show search and pages even when short. A table in `<div class="table-scroll">` scrolls on its own with its heading fixed; `class="fixed-cols"` with a `<colgroup>` keeps the columns the same in several cards. Give each cell a `data-label` so the table turns into cards on phones.
- Category colours are a fixed set (`CATEGORY_COLORS`, checked by the database too) shown with `color_dot()` and the `.swatch-<name>` classes, because inline styles are blocked. Form fields take an optional id, so the same form can sit in several boxes on one page.
- Book covers are uploaded on the book page through a drop zone (`<label class="drop-zone">` around the file field: drag a picture onto it or click it, and a preview shows; the CSP allows `blob:` pictures only for this) (`services/covers.php`, JPEG, PNG or WebP up to 2 MB, checked by content) into `assets/covers/` (git-ignored); `book_cover()` shows the picture, or draws one. Authors have no page of their own: they are typed on the book form.
- Staff have no top bar: the side menu (`components/sidebar.php`) holds everything, by role: Library work, Collection, Administration (admin only) and Customer (staff borrow like members). There is no Penalties, Locations or Pull run page anymore: charts and report lists are on `pages/reports.php`, replacements and lost-book cash are settled in the desk's member panel, waivers on the member page, requests on `pages/requests.php`.
- Prefer buttons over links: Back buttons (`data-back`), action buttons. Plain links are for things like "Create an account" or "Forgot password?".
- Readers browse on their dashboard, with the request cart beside the books (Section 5.2); `pages/history.php` is "My borrowing": the tabs Books and Requests (rows open a details box), with the same cart, `pages/profile.php` changes the name (outsiders only) and password. The email can't be changed there yet.
- The landing page is `index.php` (guests and readers), the catalog is `pages/catalog.php` (all books on one page, filtered in the browser, `?search=` and `?category=` still work without JavaScript). Readers also have `pages/history.php`.
- Put rule checks in `services/` and reuse them everywhere (DRY).
- When delivering files, say clearly which files are NEW vs EDITED, the exact folder each goes in, and whether a DB change (migration) is needed.
- Tests: start with `tests/helpers/support.php` (rules) or `client.php` (pages), use `begin_test()` and roll back. Their data is the mock data, never real people.
- Keep it simple. Ask before adding a library or framework.

# LRN Library Management System

A web-based library system for an **imaginary** La Rose Noire library. It was made for an OJT assessment: "If there were a library, how would you build it?"

There is no real library. The policies, people, numbers and payments are made up, and the repository holds **mock data only**.

## What it does

| Required feature | Where |
|---|---|
| Public page | Search, categories, where each copy is now, rules, hours and plans. No account needed |
| Login and sign-up | Employees (checked against a list) and outsiders, email verification, password reset, login lock |
| Dashboard | One for each role |
| CRUD | Books, copies, categories, authors, shelves, locations, departments, employees, plans, users, settings |
| Audit logs | Who did what, with old and new values. Read-only |
| User management | Add, change, deactivate, delete, roles, password reset links, member history |

Added on top: the desk (checkout, return, renew, cash), QR library cards, online requests, pull runs, a hold shelf, penalties, sweeps, reshelving, shelf checks, labels, reports, a nightly job, email, and PayMongo payments in test mode.

## Ideas behind it

- **One open borrowing per member.** Books added later share its due date and its one renewal.
- **Call numbers instead of colours.** COOK 41 says exactly where a book goes.
- **`status` and `place` are separate.** One says what is happening to a copy, the other says where it is.
- **No fines for employees.** Penalties are suspensions and replacements, never money.
- **Nobody serves themselves.** Staff can't check out, return, void or waive on their own account.
- **Policies are settings.** The admin can change 39 of them, plus the limits per member type, without touching code.

The full plan is in [CLAUDE.md](CLAUDE.md), and the database in [LRN_Library_ERD.md](LRN_Library_ERD.md).

## Roles

| Role | Does |
|---|---|
| Guest | Searches the catalog, reads inside |
| Member | Borrows, requests, renews. Outsiders need a membership |
| Shelf assistant | Pull runs, sweeps, reshelving, shelf checks, returns |
| Librarian | The desk, books, penalties, cash, labels, reports |
| Admin | Everything, plus users, settings, audit logs and waivers |

## Built with

- PHP 8.2 (XAMPP), plain JavaScript and CSS, no framework
- Microsoft SQL Server 2022, through PDO (`pdo_sqlsrv`)
- [PHPMailer](https://github.com/PHPMailer/PHPMailer) 7.2.0 (LGPL 2.1), in `lib/phpmailer` with its license
- QR codes and barcodes are made by our own code
- Outside services, all optional: Google Books, PayMongo (test mode), an SMTP account

## Set it up

You need XAMPP with PHP 8.2, the `pdo_sqlsrv` driver, Microsoft's ODBC driver 17 or 18, and a SQL Server database.

1. **Config.** Copy `connection/config.example.php` to `connection/config.php` and fill in `db` and `seed_password`. This file is git-ignored. Never commit it.
2. **Check the connection.** It only reads:

   ```powershell
   php database/check_connection.php
   ```

3. **Tables.** Open `database/001_create_tables.sql` in SSMS, choose your database, type its name in `@expected_database` (don't save that), and run the whole file. It creates only `libsys_` tables, in one transaction.
4. **Mock data.** Once:

   ```powershell
   php database/seed_mock_data.php
   ```

   To start the mock data over later (it deletes everything done in the app, and asks you to type RESET first):

   ```powershell
   php database/reset_mock_data.php
   ```

5. **Serve it.** Put the project in XAMPP's `htdocs`, or link it. From the project folder:

   ```powershell
   New-Item -ItemType Junction -Path C:\xampp\htdocs\libsys -Target (Get-Location)
   ```

   Then open `http://localhost/libsys/`, and set `app_url` in the config to the same address. To remove the link, use `cmd /c rmdir C:\xampp\htdocs\libsys`, never a recursive delete.

Log in as `admin@example.com`, `librarian@example.com` or `shelf@example.com` with your `seed_password`.

### Optional settings in `config.php`

| Key | Without it |
|---|---|
| `smtp` | Emails are saved in `storage/mail` instead of sent |
| `paymongo_secret_key` | Memberships are paid in cash. Only `sk_test_` keys are accepted |
| `google_books_key` | The ISBN lookup shares a small public quota that is often used up |

### The nightly job

```powershell
php jobs/nightly.php
```

Run it once a day with Windows Task Scheduler. It sends reminders, expires pickups, marks books lost, ends memberships and rechecks payments. It is safe to run twice, and it catches up after days off.

## Folders

```
api/         endpoints that change things and return JSON
assets/      images and covers (empty for now)
auth/        login, sign-up, password reset, sessions
components/  shared parts of pages
connection/  PDO connection and config
database/    table script, connection check, mock data
jobs/        nightly job, test email
lib/         PHPMailer, unchanged
pages/       screens
scripts/     JavaScript
services/    the rules
storage/     files the server writes (not in Git)
styles/      CSS
tests/       automatic tests, for the terminal only
```

## Tests

```powershell
php tests/run.php
```

About 1,200 checks in 4 to 5 minutes. `php tests/run.php rules`, `pages`, `demo` or part of a name (like `desk`) runs less.

- They run on the database in `config.php` and undo every change. ID counters still move forward, so some IDs are skipped.
- They briefly lock the library's tables, so they refuse to start if the app was used in the last 5 minutes. `--force` skips that.
- They need the mock data and `seed_password`, and move the mock dates so they still work on later days.
- They send no email and never reach PayMongo.
- Real use changes the data, so some can fail later. Read what failed before looking for a bug.

## Security

- Prepared statements everywhere, hashed passwords, a login lock, CSRF tokens, and output escaping
- A role check on every staff page and endpoint, plus ownership checks on members' own records
- A Content-Security-Policy without inline scripts
- Audit logs never hold passwords, tokens, emails or phone numbers
- Payments: test keys only, and the amount must match exactly what was asked

**Before using it beyond one PC:** serve it over HTTPS. Over plain HTTP, passwords cross the network unencrypted.

## Known limits

- PayMongo was tested only against a pretend server, and email only against a local one, unless you test them yourself.
- Two people acting at the same moment is protected by locks and unique indexes, but that was not tested with real parallel users.
- The company logo and photos are not in this repository. Without them, the pages show the library name in text.
- Book titles, authors and years in the mock data were typed from memory and are not verified. There are no covers, ISBNs or descriptions yet.
- Not built: anonymizing closed accounts, paying lost books online, a page for the yearly inventory, Tailwind styling.
- The login lock is per account. Nothing limits many sign-ups or many accounts tried from one PC.
- The tests share the app's database. A separate test database would be better.

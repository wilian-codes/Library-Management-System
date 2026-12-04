# LRN Library Management System: database ERD

Microsoft SQL Server, 25 tables in six modules: one overview, then four sheets with the columns. Updated Nov 29, 2026 for the final plan: one open borrowing per member, requests that reserve a copy, call numbers, the employee list, PayMongo test payments and floor work. Updated Dec 1, 2026: privacy consent columns, staff borrowing, and penalty rules for missed pickups, replacements and Lost books. Updated again Dec 1, 2026 after the gap review: `libsys_` prefix, copy `place`, shelf ranges, safer indexes and new columns.

**Updated Dec 4, 2026, checked against the live database** (scripts `001` to `005`): the overview sheet, the category `color` column, 42 settings, Lost books give a strike and a replacement but no suspension, one request waiting at a time, and the CHECK rules the database enforces.

The diagrams are Mermaid, so GitHub draws them. In VS Code, use a Mermaid preview extension. **PK** = primary key, **FK** = foreign key, **UK** = unique.

Every table except `libsys_book_authors` and `libsys_settings` also has `created_at DATETIME2(0) DEFAULT GETDATE()`. Tables marked † in "All 25 tables" also have `updated_at` and `deleted_at`. These are left out of the diagrams, and so is the rest of a table that is only there as a link to another sheet.

Every `*_by` column (issued_by, received_by, recorded_by, voided_by, resolved_by, checked_by, created_by, updated_by, identity_verified_by) points to `libsys_users.user_id`. Those lines are left out to keep the sheets readable.

## Table naming (shared database)

The tables live in one shared OJT training database, next to other interns' systems. Every table is named `<system>_<table>`, so ours all start with `libsys_`. Named constraints and indexes use the prefix too (`PK_libsys_users`, `UX_libsys_loans_active_copy`). Columns are not prefixed. Our scripts only touch `libsys_` tables. Other company databases are not used: `libsys_employees` is a mock list.

## The diagram

All 25 tables on one page, with every column, its type and its keys, drawn from the live database on Dec 4, 2026. Tables stand in columns from accounts on the left to the catalog and floor work on the right, coloured by module. Each line runs from the key row to the foreign key row. [PNG](docs/erd/lrn_library_erd.png) for slides and printing, [SVG](docs/erd/lrn_library_erd.svg) to zoom without blur.

![The LRN Library database: all 25 tables](docs/erd/lrn_library_erd.png)

The Mermaid sheets below show the same tables in parts, with notes, and GitHub draws them too.

## Overview: all 25 tables

Every table and every foreign key except the `*_by` staff columns, without the columns. The four sheets below show the columns of each part.

```mermaid
erDiagram
    libsys_roles ||--o{ libsys_users : "gives a role to"
    libsys_member_types ||--o{ libsys_users : "sets limits for"
    libsys_departments ||--o{ libsys_employees : has
    libsys_employees |o--o| libsys_users : "links to"
    libsys_users ||--o{ libsys_user_tokens : has
    libsys_users ||--o{ libsys_notifications : receives
    libsys_users ||--o{ libsys_memberships : buys
    libsys_membership_plans ||--o{ libsys_memberships : "is the plan of"
    libsys_users ||--o{ libsys_transactions : pays
    libsys_memberships |o--o{ libsys_transactions : "is paid by"
    libsys_loans |o--o{ libsys_transactions : "lost book paid by"
    libsys_users ||--o{ libsys_borrow_sessions : opens
    libsys_borrow_sessions ||--o{ libsys_loans : contains
    libsys_book_copies ||--o{ libsys_loans : "is lent in"
    libsys_users ||--o{ libsys_penalties : gets
    libsys_borrow_sessions |o--o{ libsys_penalties : causes
    libsys_loans |o--o{ libsys_penalties : causes
    libsys_categories ||--o{ libsys_books : groups
    libsys_categories ||--o{ libsys_shelves : "is shelved on"
    libsys_books ||--o{ libsys_book_authors : "written by"
    libsys_authors ||--o{ libsys_book_authors : writes
    libsys_books ||--o{ libsys_book_copies : has
    libsys_locations ||--o{ libsys_shelves : has
    libsys_shelves ||--o{ libsys_book_copies : holds
    libsys_shelves ||--o{ libsys_shelf_checks : "is checked in"
    libsys_shelf_checks ||--o{ libsys_shelf_check_items : finds
    libsys_book_copies ||--o{ libsys_shelf_check_items : "is a problem in"
    libsys_book_copies ||--o{ libsys_in_library_uses : "is read in"
    libsys_users |o--o{ libsys_audit_logs : does
    libsys_users |o--o{ libsys_settings : changes
```

## Sheet 1: Accounts and Payments

An employee signs up against the employees list, and each employee row links to at most one account. Payments are records: PayMongo test mode or cash at the desk, and a wrong cash entry is voided with a reason, never deleted.

```mermaid
erDiagram
    libsys_roles ||--o{ libsys_users : "gives a role to"
    libsys_member_types ||--o{ libsys_users : "sets limits for"
    libsys_departments ||--o{ libsys_employees : has
    libsys_employees |o--o| libsys_users : "links to"
    libsys_users ||--o{ libsys_user_tokens : has
    libsys_users ||--o{ libsys_notifications : receives
    libsys_users ||--o{ libsys_memberships : buys
    libsys_users ||--o{ libsys_transactions : pays
    libsys_membership_plans ||--o{ libsys_memberships : "is the plan of"
    libsys_memberships |o--o{ libsys_transactions : "is paid by"
    libsys_loans |o--o{ libsys_transactions : "lost book paid by"

    libsys_roles {
        INT role_id PK
        NVARCHAR name UK
        NVARCHAR description
    }
    libsys_member_types {
        INT member_type_id PK
        NVARCHAR name UK
        INT max_books
        INT loan_days
        INT max_renewals
        INT renewal_days
        BIT needs_membership
    }
    libsys_departments {
        INT department_id PK
        NVARCHAR code UK
        NVARCHAR name
        BIT is_active
    }
    libsys_employees {
        INT employee_id PK
        NVARCHAR employee_no UK
        NVARCHAR first_name
        NVARCHAR last_name
        INT department_id FK
        BIT is_active
    }
    libsys_users {
        INT user_id PK
        UNIQUEIDENTIFIER public_id UK
        INT role_id FK
        INT member_type_id FK
        INT employee_id FK "null for outsiders, unique"
        NVARCHAR first_name
        NVARCHAR last_name
        NVARCHAR email UK
        NVARCHAR phone UK
        NVARCHAR password_hash
        NVARCHAR status
        DATETIME2 email_verified_at
        DATETIME2 identity_verified_at "company ID seen once"
        INT identity_verified_by FK
        DATETIME2 privacy_consent_at
        NVARCHAR privacy_notice_version
        INT failed_login_count
        DATETIME2 locked_until
        DATETIME2 anonymized_at
        DATETIME2 last_login_at
    }
    libsys_user_tokens {
        INT token_id PK
        INT user_id FK
        NVARCHAR purpose
        NVARCHAR token_hash
        INT attempts
        DATETIME2 expires_at
        DATETIME2 used_at
    }
    libsys_notifications {
        INT notification_id PK
        INT user_id FK
        NVARCHAR type
        NVARCHAR title
        NVARCHAR body
        NVARCHAR link_url
        NVARCHAR dedupe_key UK "send once"
        DATETIME2 read_at
        DATETIME2 emailed_at
    }
    libsys_membership_plans {
        INT plan_id PK
        NVARCHAR name
        INT months
        DECIMAL price
        BIT is_active
    }
    libsys_memberships {
        INT membership_id PK
        INT user_id FK
        INT plan_id FK
        DATETIME2 starts_at
        DATETIME2 ends_at
        NVARCHAR status
    }
    libsys_transactions {
        INT transaction_id PK
        UNIQUEIDENTIFIER public_id UK
        INT user_id FK
        INT membership_id FK
        INT loan_id FK
        NVARCHAR type
        DECIMAL amount
        NVARCHAR method
        NVARCHAR status
        NVARCHAR provider_ref "PayMongo session id"
        DATETIME2 paid_at
        NVARCHAR void_reason
        INT voided_by FK
        DATETIME2 voided_at
        INT recorded_by FK "null when paid online"
    }
    libsys_loans {
        INT loan_id PK "see sheet 2"
    }
```

## Sheet 2: Circulation

A member has at most one OPEN borrowing. Books are added to it and share its due date and its one renewal. Each book is a row in `libsys_loans`, and a request reserves a specific copy, so copy_id is never empty. A borrowing closes when no book in it is out, and waiting requests move to a new one.

```mermaid
erDiagram
    libsys_users ||--o{ libsys_borrow_sessions : opens
    libsys_borrow_sessions ||--o{ libsys_loans : contains
    libsys_book_copies ||--o{ libsys_loans : "is lent in"
    libsys_users ||--o{ libsys_penalties : gets
    libsys_borrow_sessions |o--o{ libsys_penalties : causes
    libsys_loans |o--o{ libsys_penalties : causes

    libsys_borrow_sessions {
        INT session_id PK
        UNIQUEIDENTIFIER public_id UK
        INT user_id FK
        NVARCHAR status
        DATETIME2 opened_at
        DATETIME2 first_borrowed_at
        DATETIME2 due_at "end of the due date"
        INT renew_count
        DATETIME2 closed_at
    }
    libsys_loans {
        INT loan_id PK
        UNIQUEIDENTIFIER public_id UK
        INT session_id FK
        INT copy_id FK
        NVARCHAR channel
        NVARCHAR status
        NVARCHAR decline_reason
        DATETIME2 requested_at
        DATETIME2 ready_at
        DATE pickup_by
        DATETIME2 borrowed_at
        INT issued_by FK
        DATETIME2 returned_at
        NVARCHAR returned_via
        INT received_by FK
        NVARCHAR return_condition
        DATETIME2 cancelled_at
        DATETIME2 lost_at
    }
    libsys_penalties {
        INT penalty_id PK
        INT user_id FK
        INT session_id FK
        INT loan_id FK
        NVARCHAR type
        NVARCHAR status
        NVARCHAR reason
        DATETIME2 starts_at
        DATETIME2 ends_at
        INT issued_by FK "null is the system"
        INT resolved_by FK
        DATETIME2 resolved_at
        NVARCHAR resolution_note
    }
    libsys_users {
        INT user_id PK "see sheet 1"
    }
    libsys_book_copies {
        INT copy_id PK "see sheet 3"
    }
```

## Sheet 3: Catalog and Floor work

Each copy has a call number (its category code plus a number, like COOK 41) and a shelf. Each shelf belongs to one category and holds a saved number range. A shelf check saves only the problems. `libsys_in_library_uses` counts books read inside, per book, never per person.

```mermaid
erDiagram
    libsys_categories ||--o{ libsys_books : groups
    libsys_categories ||--o{ libsys_shelves : "is shelved on"
    libsys_books ||--o{ libsys_book_authors : "written by"
    libsys_authors ||--o{ libsys_book_authors : writes
    libsys_books ||--o{ libsys_book_copies : has
    libsys_locations ||--o{ libsys_shelves : has
    libsys_shelves ||--o{ libsys_book_copies : holds
    libsys_shelves ||--o{ libsys_shelf_checks : "is checked in"
    libsys_shelf_checks ||--o{ libsys_shelf_check_items : finds
    libsys_book_copies ||--o{ libsys_shelf_check_items : "is a problem in"
    libsys_book_copies ||--o{ libsys_in_library_uses : "is read in"

    libsys_categories {
        INT category_id PK
        NVARCHAR code UK "3 to 5 capital letters"
        NVARCHAR name
        NVARCHAR description
        NVARCHAR color "one of 12, or none"
    }
    libsys_authors {
        INT author_id PK
        NVARCHAR name
    }
    libsys_book_authors {
        INT book_id PK, FK
        INT author_id PK, FK
    }
    libsys_books {
        INT book_id PK
        NVARCHAR isbn
        INT category_id FK
        NVARCHAR title
        NVARCHAR subtitle
        NVARCHAR publisher
        INT published_year
        NVARCHAR language
        INT pages
        NVARCHAR description
        NVARCHAR cover_url
        NVARCHAR resource_type
        NVARCHAR google_volume_id
        INT created_by FK
    }
    libsys_locations {
        INT location_id PK
        NVARCHAR name
        NVARCHAR building
        NVARCHAR floor
    }
    libsys_shelves {
        INT shelf_id PK
        INT location_id FK
        INT category_id FK
        NVARCHAR code
        NVARCHAR name
        INT start_no
        INT end_no
    }
    libsys_book_copies {
        INT copy_id PK
        INT book_id FK
        INT shelf_id FK
        INT copy_no "for sorting"
        NVARCHAR call_no UK "like COOK 41"
        NVARCHAR accession_no UK "barcode"
        NVARCHAR condition
        NVARCHAR status "what is happening"
        NVARCHAR place "where it is"
        DECIMAL listed_price
        DATETIME2 missing_since
        INT reshelve_skips
        NVARCHAR withdraw_reason
        DATE acquired_at
    }
    libsys_shelf_checks {
        INT check_id PK
        INT shelf_id FK
        INT checked_by FK
        DATETIME2 started_at
        DATETIME2 finished_at
        NVARCHAR status
        INT not_found_count
        INT misplaced_count
        INT recovered_count
    }
    libsys_shelf_check_items {
        INT item_id PK
        INT check_id FK
        INT copy_id FK
        NVARCHAR result
        NVARCHAR note
    }
    libsys_in_library_uses {
        INT use_id PK
        INT copy_id FK
        INT recorded_by FK
        DATETIME2 recorded_at
    }
```

## Sheet 4: System

`libsys_audit_logs.user_id` is empty for failed logins with an unknown email and for the nightly job, and logs are read-only in the app. `libsys_settings` holds 42 rows: settings such as pickup_days and strike_limit, plus last_job_run_at for the nightly job (not editable). Each row has its label, type and limits, so the Settings page is built from the table and the database refuses wrong values. Limits that differ per member type (books, loan days, renewals, renewal days) are in `libsys_member_types`.

```mermaid
erDiagram
    libsys_users |o--o{ libsys_audit_logs : "does"
    libsys_users |o--o{ libsys_settings : "changes"

    libsys_audit_logs {
        BIGINT log_id PK
        INT user_id FK "nullable"
        NVARCHAR action
        NVARCHAR module
        NVARCHAR record_id
        NVARCHAR old_values "JSON"
        NVARCHAR new_values "JSON"
        NVARCHAR ip_address
        NVARCHAR user_agent
    }
    libsys_settings {
        NVARCHAR setting_key PK
        NVARCHAR group_name
        NVARCHAR label
        NVARCHAR description
        NVARCHAR value_type
        INT min_value
        INT max_value
        NVARCHAR setting_value
        BIT is_editable
        INT updated_by FK
        DATETIME2 updated_at
    }
    libsys_users {
        INT user_id PK "see sheet 1"
    }
```

## Design decisions

### One open borrowing per member

`libsys_borrow_sessions` has at most one OPEN row per member. Books added later join it and share its `due_at` and its one renewal (`renew_count`). It closes when no book in it is out. Waiting requests then move to a new OPEN row (their `session_id` changes), so a held book never gets an old due date. If a penalty now blocks borrowing, they are cancelled instead.

### A request reserves a copy right away

The system picks a specific available copy in one transaction, so `libsys_loans.copy_id` is never empty. The member's row is locked first, then the copy, and a unique index allows one active loan per copy. There is no waitlist table.

A request is the books a member sent together from the request cart: their loans share one `requested_at`. A member has **one request waiting at a time** (any loan REQUESTED or ON_HOLD). The cart itself lives in the login session, not in a table.

### Status and place are two columns

`status` says what is happening to a copy, `place` says where it is. A requested book can be on its shelf, on the Just returned shelf or still on the hold shelf, and staff always know which. The old TO_RESHELVE status is now AVAILABLE + JUST_RETURNED.

| Status | Allowed places |
| --- | --- |
| AVAILABLE | SHELF, JUST_RETURNED, HOLD_SHELF (waiting to be cleared) |
| REQUESTED | SHELF, JUST_RETURNED, HOLD_SHELF |
| ON_HOLD | HOLD_SHELF |
| ON_LOAN | OUT |
| MISSING, LOST | UNKNOWN |
| REPAIR | REPAIR_SHELF |

### Call numbers, not colours

`libsys_categories.code` plus a number gives each copy a `call_no` like COOK 41. The number is also saved as `copy_no` so COOK 3 sorts before COOK 12. One helper writes both. Shelves belong to a category and save `start_no` and `end_no`, so the system picks the shelf. Ranges in a category can't overlap. A Lost copy keeps its number until staff withdraw it.

### The employee list checks sign-ups

`libsys_employees` is the mock HR list. An employee account must match an active row, and `libsys_users.employee_id` is unique, so one number can't make two accounts. The desk checks the company ID once, at the first borrowing (`identity_verified_at`).

### Staff borrow on their own account

Staff are employees, so a staff account also has `member_type` EMPLOYEE and borrows under the same rules. There is no second account. No staff member can do a staff action on their own account: checkout, pickup, return, found, cash payment, replacement received, ID check, void or waive.

### Consent is recorded

`libsys_users.privacy_consent_at` saves when the person agreed to the privacy notice, and `privacy_notice_version` saves which version. If the notice changes, members accept the new version at their next login. Closed accounts are anonymized after 12 months (`anonymized_at`).

### Payments are records

`libsys_transactions` logs membership and lost-book payments. A PayMongo test payment keeps its checkout session id in `provider_ref` and becomes PAID only after the server checks it. A nightly recheck and a Check payment button catch people who close the page. Wrong cash entries are voided with a reason by a different staff member, and what they paid for is undone.

### Statuses drive floor work

A copy's status and place decide where it should be. Pull runs, reshelving runs and shelf checks are filtered lists, and a check saves only the problems.

### Penalties are rows, not fines

Suspensions, strikes, request pauses, replacements and referrals are rows in `libsys_penalties` with dates. Overdue is calculated from `due_at`, never stored.

- Strikes are a count of **ACTIVE** STRIKE rows in the last 180 days, so waived ones never count. The 3rd creates the 90-day suspension and resolves those strikes, so counting starts over.
- Missed pickups are counted per pickup, as distinct `(user_id, pickup_by)` pairs among EXPIRED loans after the latest request pause, so missing 3 books at once is one miss.
- An active REPLACEMENT or HR_REFERRAL blocks borrowing, requests and adding books. A REPLACEMENT stays ACTIVE, even after the membership is cancelled, until the book is replaced, paid for, found, or waived. Until then the outsider can't buy a new membership.
- A borrowing returned late gives one SUSPENSION (as many days as its latest book, at most 30) and one STRIKE. A LOST loan gives one STRIKE and a REPLACEMENT, but no suspension (`lost_counts_as_days` is 0 since script `005`). `grace_days` (0) can forgive small delays. A book returned with unusable damage is RETURNED, so it is late only if it really was.

### Two kinds of IDs

Primary keys are `INT IDENTITY` (`BIGINT` for audit logs). Users, borrowings, loans and transactions also get a `public_id UNIQUEIDENTIFIER`, which is what members and staff see.

## All 25 tables

† = also has `updated_at` and `deleted_at`.

| Module | Tables | Count |
| --- | --- | --- |
| Accounts | `libsys_roles`, `libsys_member_types`, `libsys_departments` †, `libsys_employees` †, `libsys_users` †, `libsys_user_tokens`, `libsys_notifications` | 7 |
| Payments | `libsys_membership_plans` †, `libsys_memberships`, `libsys_transactions` | 3 |
| Circulation | `libsys_borrow_sessions`, `libsys_loans`, `libsys_penalties` | 3 |
| Catalog | `libsys_categories` †, `libsys_authors` †, `libsys_book_authors`, `libsys_books` †, `libsys_locations` †, `libsys_shelves` †, `libsys_book_copies` † | 7 |
| Floor work | `libsys_shelf_checks`, `libsys_shelf_check_items`, `libsys_in_library_uses` | 3 |
| System | `libsys_audit_logs`, `libsys_settings` | 2 |

## Rules the database enforces

| Filtered unique index | Rule |
| --- | --- |
| `libsys_borrow_sessions(user_id) WHERE status = 'OPEN'` | One open borrowing per member |
| `libsys_loans(copy_id) WHERE status IN ('REQUESTED','ON_HOLD','BORROWED')` | One active loan per copy |
| `libsys_users(email) WHERE deleted_at IS NULL` | One account per email, reusable after deletion |
| `libsys_users(employee_id) WHERE employee_id IS NOT NULL AND deleted_at IS NULL` | One account per employee |
| `libsys_users(phone) WHERE phone IS NOT NULL AND deleted_at IS NULL` | One account per phone number |
| `libsys_book_copies(call_no) WHERE deleted_at IS NULL` | Call numbers are unique, and a withdrawn copy's number can be reused |
| `libsys_notifications(dedupe_key) WHERE dedupe_key IS NOT NULL` | The same reminder is never sent twice |

| CHECK constraint | Rule |
| --- | --- |
| `CK_libsys_book_copies_status_place` | Only the status and place pairs listed above |
| `CK_libsys_categories_code` | A code is 3 to 5 capital letters |
| `CK_libsys_categories_color` | A colour is one of SLATE, BROWN, VIOLET, BLUE, SKY, TEAL, GREEN, LIME, AMBER, ORANGE, RED, ROSE (or none) |
| `CK_libsys_borrow_sessions_closed` | A CLOSED borrowing has `closed_at`, an OPEN one doesn't |
| `CK_libsys_loans_dates` | Borrowed, returned and lost loans have their dates |
| `CK_libsys_memberships_dates` | ACTIVE and EXPIRED memberships have both dates, and the end is after the start |
| `CK_libsys_penalties_waived` | A waived penalty has who, when and why, and nobody waives their own |
| `CK_libsys_transactions_target` | A LOST_BOOK payment points to a loan, a membership payment to a membership |
| `CK_libsys_transactions_cash` | A cash payment names the staff member who took it, never the payer |
| `CK_libsys_transactions_paid` | PAID and VOIDED payments have `paid_at` |
| `CK_libsys_transactions_void` | Only cash is voided, with a reason, by someone other than the one who recorded it or the payer |
| `CK_libsys_shelf_checks_finished` | A DONE shelf check has `finished_at` |
| `CK_libsys_settings_*` | Numbers stay between `min_value` and `max_value`, BOOL is 0 or 1, EMAIL looks like an email, and only DATETIME may be empty |

## Status values

| Column | Allowed values |
| --- | --- |
| `libsys_users.status` | PENDING, ACTIVE, INACTIVE |
| `libsys_roles.name` | ADMIN, LIBRARIAN, SHELF_ASSISTANT, MEMBER |
| `libsys_member_types.name` | EMPLOYEE, OUTSIDER |
| `libsys_user_tokens.purpose` | VERIFY_EMAIL, RESET_PASSWORD |
| `libsys_books.resource_type` | BOOK, MAGAZINE, MANUAL |
| `libsys_book_copies.status` | AVAILABLE, REQUESTED, ON_HOLD, ON_LOAN, MISSING, LOST, REPAIR |
| `libsys_book_copies.place` | SHELF, JUST_RETURNED, HOLD_SHELF, OUT, REPAIR_SHELF, UNKNOWN |
| `libsys_book_copies.condition` | NEW, GOOD, FAIR, DAMAGED |
| `libsys_borrow_sessions.status` | OPEN, CLOSED |
| `libsys_loans.channel` | DESK, ONLINE |
| `libsys_loans.status` | REQUESTED, ON_HOLD, BORROWED, RETURNED, CANCELLED, DECLINED, EXPIRED, LOST |
| `libsys_loans.returned_via / return_condition` | DESK, FOUND / OK, DAMAGED (repairable), UNUSABLE |
| `libsys_penalties.type` | SUSPENSION, STRIKE, REQUEST_PAUSE, REPLACEMENT, HR_REFERRAL, MEMBERSHIP_CANCELLED |
| `libsys_penalties.status` | ACTIVE, RESOLVED, WAIVED |
| `libsys_memberships.status` | PENDING, ACTIVE, EXPIRED, CANCELLED |
| `libsys_transactions.type / method / status` | NEW_MEMBERSHIP, RENEWAL, LOST_BOOK / CASH, ONLINE / PENDING, PAID, FAILED, VOIDED |
| `libsys_shelf_checks.status` | IN_PROGRESS, DONE |
| `libsys_shelf_check_items.result` | NOT_FOUND, MISPLACED, RECOVERED |
| `libsys_notifications.type` | CHECKOUT_RECEIPT, RETURN_RECEIPT, PAYMENT_RECEIPT, READY_FOR_PICKUP, REQUEST_CANCELLED, REQUEST_DECLINED, DUE_SOON, OVERDUE, BOOK_LOST, MISSED_PICKUP, FOUND_ON_FLOOR, PENALTY_ISSUED, MEMBERSHIP_ENDING, SUSPENSION_ENDED |
| `libsys_settings.value_type` | NUMBER, TEXT, BOOL, EMAIL, DATETIME |
| `libsys_audit_logs.action` | CREATE, UPDATE, DELETE, LOGIN, LOGOUT, LOGIN_FAILED, REQUEST, CANCEL, EXPIRE, PULL_RUN, CHECKOUT, RETURN, RENEW, PAYMENT, ID_CHECK, SWEEP, RESHELVE_RUN, SHELF_CHECK, MARK_MISSING, MARK_LOST, WITHDRAW, VOID, WAIVE |

Status columns use CHECK constraints. Overdue is calculated from `libsys_borrow_sessions.due_at`, not stored. All data in this project is mock data.

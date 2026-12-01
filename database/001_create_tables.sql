/*
    LRN Library Management System: creates the 25 libsys_ tables and their starting data.

    The database is SHARED, so this script:
      - only creates libsys_ tables. It never drops, changes or reads another system's tables.
      - stops if you are in the wrong database, or if any libsys_ table already exists.
      - runs as one transaction. If anything fails, nothing is created.

    How to run in SSMS:
      1. Choose the database in the toolbar.
      2. Type its name in @expected_database below. Don't save or commit that change.
      3. Press F5 to run the WHOLE file. Don't run only a selected part.

    Keep it as ONE batch: do not add GO, or the rollback stops working.
*/

SET NOCOUNT ON;
SET XACT_ABORT ON;
SET ANSI_NULLS ON;          -- ANSI_NULLS and QUOTED_IDENTIFIER are required by filtered indexes
SET QUOTED_IDENTIFIER ON;

DECLARE @expected_database SYSNAME = N'CHANGE_ME';

BEGIN TRY

    ---------------------------------------------------------------------------
    -- Safety checks
    ---------------------------------------------------------------------------
    IF DB_NAME() <> @expected_database
        THROW 50001, 'Stopped: the selected database is not @expected_database. Nothing was created.', 1;

    -- [_] matches a real underscore. A plain _ in LIKE matches any character.
    IF EXISTS (SELECT 1 FROM sys.tables WHERE name LIKE N'libsys[_]%')
        THROW 50002, 'Stopped: a libsys_ table already exists. Nothing was created.', 1;

    BEGIN TRANSACTION;

    ---------------------------------------------------------------------------
    -- Accounts
    ---------------------------------------------------------------------------
    CREATE TABLE dbo.libsys_roles (
        role_id      INT IDENTITY(1,1) NOT NULL,
        name         NVARCHAR(30)  NOT NULL,
        description  NVARCHAR(200) NULL,
        created_at   DATETIME2(0)  NOT NULL CONSTRAINT DF_libsys_roles_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_roles PRIMARY KEY (role_id),
        CONSTRAINT UQ_libsys_roles_name UNIQUE (name),
        CONSTRAINT CK_libsys_roles_name CHECK (name IN ('ADMIN','LIBRARIAN','SHELF_ASSISTANT','MEMBER'))
    );

    CREATE TABLE dbo.libsys_member_types (
        member_type_id    INT IDENTITY(1,1) NOT NULL,
        name              NVARCHAR(30) NOT NULL,
        max_books         INT NOT NULL,
        loan_days         INT NOT NULL,
        max_renewals      INT NOT NULL,
        renewal_days      INT NOT NULL,             -- days one renewal adds
        needs_membership BIT NOT NULL,
        created_at        DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_member_types_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_member_types PRIMARY KEY (member_type_id),
        CONSTRAINT UQ_libsys_member_types_name UNIQUE (name),
        CONSTRAINT CK_libsys_member_types_name CHECK (name IN ('EMPLOYEE','OUTSIDER')),
        CONSTRAINT CK_libsys_member_types_limits CHECK (max_books >= 1 AND loan_days >= 1 AND max_renewals >= 0 AND renewal_days >= 1)
    );

    CREATE TABLE dbo.libsys_departments (
        department_id  INT IDENTITY(1,1) NOT NULL,
        code           NVARCHAR(20)  NOT NULL,
        name           NVARCHAR(100) NOT NULL,
        is_active      BIT NOT NULL CONSTRAINT DF_libsys_departments_is_active DEFAULT 1,
        created_at     DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_departments_created_at DEFAULT GETDATE(),
        updated_at     DATETIME2(0) NULL,
        deleted_at     DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_departments PRIMARY KEY (department_id),
        CONSTRAINT UQ_libsys_departments_code UNIQUE (code)
    );

    -- The mock HR list. Never real employees.
    CREATE TABLE dbo.libsys_employees (
        employee_id    INT IDENTITY(1,1) NOT NULL,
        employee_no    NVARCHAR(30)  NOT NULL,
        first_name     NVARCHAR(100) NOT NULL,
        last_name      NVARCHAR(100) NOT NULL,
        department_id  INT NOT NULL,
        is_active      BIT NOT NULL CONSTRAINT DF_libsys_employees_is_active DEFAULT 1,
        created_at     DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_employees_created_at DEFAULT GETDATE(),
        updated_at     DATETIME2(0) NULL,
        deleted_at     DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_employees PRIMARY KEY (employee_id),
        CONSTRAINT UQ_libsys_employees_employee_no UNIQUE (employee_no),
        CONSTRAINT FK_libsys_employees_department FOREIGN KEY (department_id) REFERENCES dbo.libsys_departments (department_id)
    );

    CREATE TABLE dbo.libsys_users (
        user_id                 INT IDENTITY(1,1) NOT NULL,
        public_id               UNIQUEIDENTIFIER NOT NULL CONSTRAINT DF_libsys_users_public_id DEFAULT NEWID(),
        role_id                 INT NOT NULL,
        member_type_id          INT NOT NULL,       -- EMPLOYEE for staff too
        employee_id             INT NULL,           -- empty for outsiders
        first_name              NVARCHAR(100) NOT NULL,
        last_name               NVARCHAR(100) NOT NULL,
        email                   NVARCHAR(254) NOT NULL,
        phone                   NVARCHAR(30)  NULL,
        password_hash           NVARCHAR(255) NOT NULL,
        status                  NVARCHAR(20)  NOT NULL CONSTRAINT DF_libsys_users_status DEFAULT 'PENDING',
        email_verified_at       DATETIME2(0) NULL,
        identity_verified_at    DATETIME2(0) NULL,  -- company ID seen once at the desk
        identity_verified_by    INT NULL,
        privacy_consent_at      DATETIME2(0) NULL,
        privacy_notice_version  NVARCHAR(20) NULL,
        failed_login_count      INT NOT NULL CONSTRAINT DF_libsys_users_failed_login_count DEFAULT 0,
        locked_until            DATETIME2(0) NULL,
        anonymized_at           DATETIME2(0) NULL,
        last_login_at           DATETIME2(0) NULL,
        created_at              DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_users_created_at DEFAULT GETDATE(),
        updated_at              DATETIME2(0) NULL,
        deleted_at              DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_users PRIMARY KEY (user_id),
        CONSTRAINT UQ_libsys_users_public_id UNIQUE (public_id),
        CONSTRAINT FK_libsys_users_role FOREIGN KEY (role_id) REFERENCES dbo.libsys_roles (role_id),
        CONSTRAINT FK_libsys_users_member_type FOREIGN KEY (member_type_id) REFERENCES dbo.libsys_member_types (member_type_id),
        CONSTRAINT FK_libsys_users_employee FOREIGN KEY (employee_id) REFERENCES dbo.libsys_employees (employee_id),
        CONSTRAINT FK_libsys_users_identity_verified_by FOREIGN KEY (identity_verified_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_users_status CHECK (status IN ('PENDING','ACTIVE','INACTIVE')),
        -- Nobody checks their own ID
        CONSTRAINT CK_libsys_users_identity CHECK (identity_verified_by IS NULL OR identity_verified_by <> user_id)
    );

    -- A deleted account frees its email, employee number and phone
    CREATE UNIQUE INDEX UX_libsys_users_email    ON dbo.libsys_users (email)       WHERE deleted_at IS NULL;
    CREATE UNIQUE INDEX UX_libsys_users_employee ON dbo.libsys_users (employee_id) WHERE employee_id IS NOT NULL AND deleted_at IS NULL;
    CREATE UNIQUE INDEX UX_libsys_users_phone    ON dbo.libsys_users (phone)       WHERE phone IS NOT NULL AND deleted_at IS NULL;

    CREATE TABLE dbo.libsys_user_tokens (
        token_id    INT IDENTITY(1,1) NOT NULL,
        user_id     INT NOT NULL,
        purpose     NVARCHAR(30) NOT NULL,
        token_hash  NVARCHAR(64) NOT NULL,          -- SHA-256 in hex, never the token itself
        attempts    INT NOT NULL CONSTRAINT DF_libsys_user_tokens_attempts DEFAULT 0,
        expires_at  DATETIME2(0) NOT NULL,
        used_at     DATETIME2(0) NULL,
        created_at  DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_user_tokens_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_user_tokens PRIMARY KEY (token_id),
        CONSTRAINT FK_libsys_user_tokens_user FOREIGN KEY (user_id) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_user_tokens_purpose CHECK (purpose IN ('VERIFY_EMAIL','RESET_PASSWORD'))
    );

    CREATE TABLE dbo.libsys_notifications (
        notification_id  INT IDENTITY(1,1) NOT NULL,
        user_id          INT NOT NULL,
        type             NVARCHAR(30)   NOT NULL,
        title            NVARCHAR(150)  NOT NULL,
        body             NVARCHAR(1000) NOT NULL,
        link_url         NVARCHAR(300)  NULL,
        dedupe_key       NVARCHAR(150)  NULL,       -- e.g. DUE_SOON:15:2026-12-29
        read_at          DATETIME2(0) NULL,
        emailed_at       DATETIME2(0) NULL,
        created_at       DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_notifications_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_notifications PRIMARY KEY (notification_id),
        CONSTRAINT FK_libsys_notifications_user FOREIGN KEY (user_id) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_notifications_type CHECK (type IN (
            'CHECKOUT_RECEIPT','RETURN_RECEIPT','PAYMENT_RECEIPT','READY_FOR_PICKUP','REQUEST_CANCELLED',
            'REQUEST_DECLINED','DUE_SOON','OVERDUE','BOOK_LOST','MISSED_PICKUP','FOUND_ON_FLOOR',
            'PENALTY_ISSUED','MEMBERSHIP_ENDING','SUSPENSION_ENDED'))
    );

    -- The same reminder is never saved twice
    CREATE UNIQUE INDEX UX_libsys_notifications_dedupe_key ON dbo.libsys_notifications (dedupe_key) WHERE dedupe_key IS NOT NULL;
    CREATE INDEX IX_libsys_notifications_user ON dbo.libsys_notifications (user_id, read_at);

    ---------------------------------------------------------------------------
    -- Catalog
    ---------------------------------------------------------------------------
    CREATE TABLE dbo.libsys_categories (
        category_id  INT IDENTITY(1,1) NOT NULL,
        code         NVARCHAR(5)   NOT NULL,
        name         NVARCHAR(100) NOT NULL,
        description  NVARCHAR(500) NULL,
        created_at   DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_categories_created_at DEFAULT GETDATE(),
        updated_at   DATETIME2(0) NULL,
        deleted_at   DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_categories PRIMARY KEY (category_id),
        CONSTRAINT UQ_libsys_categories_code UNIQUE (code),
        -- 3 to 5 capital letters. The binary collation makes the check case-sensitive.
        CONSTRAINT CK_libsys_categories_code CHECK (LEN(code) >= 3 AND code COLLATE Latin1_General_BIN2 NOT LIKE N'%[^A-Z]%')
    );

    CREATE TABLE dbo.libsys_authors (
        author_id   INT IDENTITY(1,1) NOT NULL,
        name        NVARCHAR(200) NOT NULL,
        created_at  DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_authors_created_at DEFAULT GETDATE(),
        updated_at  DATETIME2(0) NULL,
        deleted_at  DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_authors PRIMARY KEY (author_id)
    );

    CREATE TABLE dbo.libsys_books (
        book_id           INT IDENTITY(1,1) NOT NULL,
        isbn              NVARCHAR(20)  NULL,       -- magazines and manuals may have none
        category_id       INT NOT NULL,
        title             NVARCHAR(300) NOT NULL,
        subtitle          NVARCHAR(300) NULL,
        publisher         NVARCHAR(200) NULL,
        published_year    INT NULL,
        language          NVARCHAR(20)  NULL,
        pages             INT NULL,
        description       NVARCHAR(MAX) NULL,
        cover_url         NVARCHAR(500) NULL,
        resource_type     NVARCHAR(20)  NOT NULL CONSTRAINT DF_libsys_books_resource_type DEFAULT 'BOOK',
        google_volume_id  NVARCHAR(50)  NULL,
        created_by        INT NULL,                 -- empty for seeded books
        created_at        DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_books_created_at DEFAULT GETDATE(),
        updated_at        DATETIME2(0) NULL,
        deleted_at        DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_books PRIMARY KEY (book_id),
        CONSTRAINT FK_libsys_books_category FOREIGN KEY (category_id) REFERENCES dbo.libsys_categories (category_id),
        CONSTRAINT FK_libsys_books_created_by FOREIGN KEY (created_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_books_resource_type CHECK (resource_type IN ('BOOK','MAGAZINE','MANUAL'))
    );

    CREATE TABLE dbo.libsys_book_authors (
        book_id    INT NOT NULL,
        author_id  INT NOT NULL,
        CONSTRAINT PK_libsys_book_authors PRIMARY KEY (book_id, author_id),
        CONSTRAINT FK_libsys_book_authors_book FOREIGN KEY (book_id) REFERENCES dbo.libsys_books (book_id),
        CONSTRAINT FK_libsys_book_authors_author FOREIGN KEY (author_id) REFERENCES dbo.libsys_authors (author_id)
    );

    CREATE TABLE dbo.libsys_locations (
        location_id  INT IDENTITY(1,1) NOT NULL,
        name         NVARCHAR(100) NOT NULL,
        building     NVARCHAR(100) NULL,
        floor        NVARCHAR(50)  NULL,
        created_at   DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_locations_created_at DEFAULT GETDATE(),
        updated_at   DATETIME2(0) NULL,
        deleted_at   DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_locations PRIMARY KEY (location_id)
    );

    -- Ranges in one category can't overlap. A CHECK can't compare rows, so services/ checks that.
    CREATE TABLE dbo.libsys_shelves (
        shelf_id     INT IDENTITY(1,1) NOT NULL,
        location_id  INT NOT NULL,
        category_id  INT NOT NULL,
        code         NVARCHAR(20)  NOT NULL,
        name         NVARCHAR(100) NOT NULL,
        start_no     INT NOT NULL,
        end_no       INT NOT NULL,
        created_at   DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_shelves_created_at DEFAULT GETDATE(),
        updated_at   DATETIME2(0) NULL,
        deleted_at   DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_shelves PRIMARY KEY (shelf_id),
        CONSTRAINT FK_libsys_shelves_location FOREIGN KEY (location_id) REFERENCES dbo.libsys_locations (location_id),
        CONSTRAINT FK_libsys_shelves_category FOREIGN KEY (category_id) REFERENCES dbo.libsys_categories (category_id),
        CONSTRAINT CK_libsys_shelves_range CHECK (start_no >= 1 AND end_no >= start_no)
    );

    CREATE TABLE dbo.libsys_book_copies (
        copy_id          INT IDENTITY(1,1) NOT NULL,
        book_id          INT NOT NULL,
        shelf_id         INT NOT NULL,
        copy_no          INT NOT NULL,              -- the number alone, for sorting
        call_no          NVARCHAR(20) NOT NULL,     -- code + number, e.g. COOK 41
        accession_no     NVARCHAR(30) NOT NULL,     -- the barcode, never reused
        condition        NVARCHAR(20) NOT NULL CONSTRAINT DF_libsys_book_copies_condition DEFAULT 'GOOD',
        status           NVARCHAR(20) NOT NULL,     -- what is happening to it
        place            NVARCHAR(20) NOT NULL,     -- where it is
        listed_price     DECIMAL(10,2) NULL,
        missing_since    DATETIME2(0) NULL,
        reshelve_skips   INT NOT NULL CONSTRAINT DF_libsys_book_copies_reshelve_skips DEFAULT 0,
        withdraw_reason  NVARCHAR(300) NULL,
        acquired_at      DATE NULL,
        created_at       DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_book_copies_created_at DEFAULT GETDATE(),
        updated_at       DATETIME2(0) NULL,
        deleted_at       DATETIME2(0) NULL,         -- set when withdrawn
        CONSTRAINT PK_libsys_book_copies PRIMARY KEY (copy_id),
        CONSTRAINT UQ_libsys_book_copies_accession_no UNIQUE (accession_no),
        CONSTRAINT FK_libsys_book_copies_book FOREIGN KEY (book_id) REFERENCES dbo.libsys_books (book_id),
        CONSTRAINT FK_libsys_book_copies_shelf FOREIGN KEY (shelf_id) REFERENCES dbo.libsys_shelves (shelf_id),
        CONSTRAINT CK_libsys_book_copies_numbers CHECK (copy_no >= 1 AND reshelve_skips >= 0 AND listed_price >= 0),
        CONSTRAINT CK_libsys_book_copies_condition CHECK (condition IN ('NEW','GOOD','FAIR','DAMAGED')),
        -- Only these status and place pairs make sense, so this also limits each column
        CONSTRAINT CK_libsys_book_copies_status_place CHECK (
               (status = 'AVAILABLE' AND place IN ('SHELF','JUST_RETURNED','HOLD_SHELF'))
            OR (status = 'REQUESTED' AND place IN ('SHELF','JUST_RETURNED','HOLD_SHELF'))
            OR (status = 'ON_HOLD'   AND place = 'HOLD_SHELF')
            OR (status = 'ON_LOAN'   AND place = 'OUT')
            OR (status IN ('MISSING','LOST') AND place = 'UNKNOWN')
            OR (status = 'REPAIR'    AND place = 'REPAIR_SHELF'))
    );

    -- A withdrawn copy's call number can be reused
    CREATE UNIQUE INDEX UX_libsys_book_copies_call_no ON dbo.libsys_book_copies (call_no) WHERE deleted_at IS NULL;
    CREATE INDEX IX_libsys_book_copies_book   ON dbo.libsys_book_copies (book_id);
    CREATE INDEX IX_libsys_book_copies_status ON dbo.libsys_book_copies (status, place);

    ---------------------------------------------------------------------------
    -- Circulation
    ---------------------------------------------------------------------------
    CREATE TABLE dbo.libsys_borrow_sessions (
        session_id         INT IDENTITY(1,1) NOT NULL,
        public_id          UNIQUEIDENTIFIER NOT NULL CONSTRAINT DF_libsys_borrow_sessions_public_id DEFAULT NEWID(),
        user_id            INT NOT NULL,
        status             NVARCHAR(20) NOT NULL CONSTRAINT DF_libsys_borrow_sessions_status DEFAULT 'OPEN',
        opened_at          DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_borrow_sessions_opened_at DEFAULT GETDATE(),
        first_borrowed_at  DATETIME2(0) NULL,
        due_at             DATETIME2(0) NULL,       -- 23:59:59 of the due date, set at the first checkout
        renew_count        INT NOT NULL CONSTRAINT DF_libsys_borrow_sessions_renew_count DEFAULT 0,
        closed_at          DATETIME2(0) NULL,
        created_at         DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_borrow_sessions_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_borrow_sessions PRIMARY KEY (session_id),
        CONSTRAINT UQ_libsys_borrow_sessions_public_id UNIQUE (public_id),
        CONSTRAINT FK_libsys_borrow_sessions_user FOREIGN KEY (user_id) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_borrow_sessions_status CHECK (status IN ('OPEN','CLOSED')),
        CONSTRAINT CK_libsys_borrow_sessions_renew_count CHECK (renew_count >= 0),
        CONSTRAINT CK_libsys_borrow_sessions_closed CHECK (
            (status = 'OPEN' AND closed_at IS NULL) OR (status = 'CLOSED' AND closed_at IS NOT NULL)),
        -- The first checkout sets both dates together
        CONSTRAINT CK_libsys_borrow_sessions_due CHECK (
            (first_borrowed_at IS NULL AND due_at IS NULL) OR (first_borrowed_at IS NOT NULL AND due_at IS NOT NULL))
    );

    -- One open borrowing per member
    CREATE UNIQUE INDEX UX_libsys_borrow_sessions_open ON dbo.libsys_borrow_sessions (user_id) WHERE status = 'OPEN';
    CREATE INDEX IX_libsys_borrow_sessions_user ON dbo.libsys_borrow_sessions (user_id);

    CREATE TABLE dbo.libsys_loans (
        loan_id           INT IDENTITY(1,1) NOT NULL,
        public_id         UNIQUEIDENTIFIER NOT NULL CONSTRAINT DF_libsys_loans_public_id DEFAULT NEWID(),
        session_id        INT NOT NULL,
        copy_id           INT NOT NULL,
        channel           NVARCHAR(20)  NOT NULL,
        status            NVARCHAR(20)  NOT NULL,
        decline_reason    NVARCHAR(300) NULL,
        requested_at      DATETIME2(0) NULL,
        ready_at          DATETIME2(0) NULL,
        pickup_by         DATE NULL,                -- last day to pick up, inclusive
        borrowed_at       DATETIME2(0) NULL,
        issued_by         INT NULL,
        returned_at       DATETIME2(0) NULL,
        returned_via      NVARCHAR(20) NULL,
        received_by       INT NULL,
        return_condition  NVARCHAR(20) NULL,
        cancelled_at      DATETIME2(0) NULL,
        lost_at           DATETIME2(0) NULL,
        created_at        DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_loans_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_loans PRIMARY KEY (loan_id),
        CONSTRAINT UQ_libsys_loans_public_id UNIQUE (public_id),
        CONSTRAINT FK_libsys_loans_session FOREIGN KEY (session_id) REFERENCES dbo.libsys_borrow_sessions (session_id),
        CONSTRAINT FK_libsys_loans_copy FOREIGN KEY (copy_id) REFERENCES dbo.libsys_book_copies (copy_id),
        CONSTRAINT FK_libsys_loans_issued_by FOREIGN KEY (issued_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT FK_libsys_loans_received_by FOREIGN KEY (received_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_loans_channel CHECK (channel IN ('DESK','ONLINE')),
        CONSTRAINT CK_libsys_loans_status CHECK (status IN (
            'REQUESTED','ON_HOLD','BORROWED','RETURNED','CANCELLED','DECLINED','EXPIRED','LOST')),
        CONSTRAINT CK_libsys_loans_returned_via CHECK (returned_via IN ('DESK','FOUND')),
        CONSTRAINT CK_libsys_loans_return_condition CHECK (return_condition IN ('OK','DAMAGED','UNUSABLE')),
        -- Dates that each status depends on
        CONSTRAINT CK_libsys_loans_dates CHECK (
                (status NOT IN ('BORROWED','RETURNED','LOST') OR borrowed_at IS NOT NULL)
            AND (status <> 'RETURNED' OR returned_at IS NOT NULL)
            AND (status <> 'LOST'     OR lost_at IS NOT NULL)
            AND (status NOT IN ('ON_HOLD','EXPIRED') OR pickup_by IS NOT NULL))
    );

    -- One active loan per copy, so two people can't get the same copy
    CREATE UNIQUE INDEX UX_libsys_loans_active_copy ON dbo.libsys_loans (copy_id) WHERE status IN ('REQUESTED','ON_HOLD','BORROWED');
    CREATE INDEX IX_libsys_loans_session ON dbo.libsys_loans (session_id);
    CREATE INDEX IX_libsys_loans_copy    ON dbo.libsys_loans (copy_id);

    CREATE TABLE dbo.libsys_penalties (
        penalty_id       INT IDENTITY(1,1) NOT NULL,
        user_id          INT NOT NULL,
        session_id       INT NULL,
        loan_id          INT NULL,
        type             NVARCHAR(30)  NOT NULL,
        status           NVARCHAR(20)  NOT NULL CONSTRAINT DF_libsys_penalties_status DEFAULT 'ACTIVE',
        reason           NVARCHAR(500) NOT NULL,
        starts_at        DATETIME2(0)  NOT NULL CONSTRAINT DF_libsys_penalties_starts_at DEFAULT GETDATE(),
        ends_at          DATETIME2(0)  NULL,
        issued_by        INT NULL,                  -- empty = the system
        resolved_by      INT NULL,
        resolved_at      DATETIME2(0)  NULL,
        resolution_note  NVARCHAR(500) NULL,
        created_at       DATETIME2(0)  NOT NULL CONSTRAINT DF_libsys_penalties_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_penalties PRIMARY KEY (penalty_id),
        CONSTRAINT FK_libsys_penalties_user FOREIGN KEY (user_id) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT FK_libsys_penalties_session FOREIGN KEY (session_id) REFERENCES dbo.libsys_borrow_sessions (session_id),
        CONSTRAINT FK_libsys_penalties_loan FOREIGN KEY (loan_id) REFERENCES dbo.libsys_loans (loan_id),
        CONSTRAINT FK_libsys_penalties_issued_by FOREIGN KEY (issued_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT FK_libsys_penalties_resolved_by FOREIGN KEY (resolved_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_penalties_type CHECK (type IN (
            'SUSPENSION','STRIKE','REQUEST_PAUSE','REPLACEMENT','HR_REFERRAL','MEMBERSHIP_CANCELLED')),
        CONSTRAINT CK_libsys_penalties_status CHECK (status IN ('ACTIVE','RESOLVED','WAIVED')),
        CONSTRAINT CK_libsys_penalties_dates CHECK (ends_at >= starts_at),
        -- A waiver always has a reason and a person, and is never your own
        CONSTRAINT CK_libsys_penalties_waived CHECK (
            status <> 'WAIVED' OR (resolved_by IS NOT NULL AND resolved_by <> user_id
                                   AND resolved_at IS NOT NULL AND resolution_note IS NOT NULL))
    );

    CREATE INDEX IX_libsys_penalties_user ON dbo.libsys_penalties (user_id, status, type);

    ---------------------------------------------------------------------------
    -- Payments
    ---------------------------------------------------------------------------
    CREATE TABLE dbo.libsys_membership_plans (
        plan_id     INT IDENTITY(1,1) NOT NULL,
        name        NVARCHAR(50)  NOT NULL,
        months      INT NOT NULL,
        price       DECIMAL(10,2) NOT NULL,
        is_active   BIT NOT NULL CONSTRAINT DF_libsys_membership_plans_is_active DEFAULT 1,
        created_at  DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_membership_plans_created_at DEFAULT GETDATE(),
        updated_at  DATETIME2(0) NULL,
        deleted_at  DATETIME2(0) NULL,
        CONSTRAINT PK_libsys_membership_plans PRIMARY KEY (plan_id),
        CONSTRAINT CK_libsys_membership_plans_values CHECK (months >= 1 AND price > 0)
    );

    CREATE TABLE dbo.libsys_memberships (
        membership_id  INT IDENTITY(1,1) NOT NULL,
        user_id        INT NOT NULL,
        plan_id        INT NOT NULL,
        starts_at      DATETIME2(0) NULL,           -- both dates are set when it is paid
        ends_at        DATETIME2(0) NULL,
        status         NVARCHAR(20) NOT NULL CONSTRAINT DF_libsys_memberships_status DEFAULT 'PENDING',
        created_at     DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_memberships_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_memberships PRIMARY KEY (membership_id),
        CONSTRAINT FK_libsys_memberships_user FOREIGN KEY (user_id) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT FK_libsys_memberships_plan FOREIGN KEY (plan_id) REFERENCES dbo.libsys_membership_plans (plan_id),
        CONSTRAINT CK_libsys_memberships_status CHECK (status IN ('PENDING','ACTIVE','EXPIRED','CANCELLED')),
        CONSTRAINT CK_libsys_memberships_dates CHECK (
            ends_at > starts_at
            AND (status NOT IN ('ACTIVE','EXPIRED') OR (starts_at IS NOT NULL AND ends_at IS NOT NULL)))
    );

    CREATE INDEX IX_libsys_memberships_user ON dbo.libsys_memberships (user_id, status);

    CREATE TABLE dbo.libsys_transactions (
        transaction_id  INT IDENTITY(1,1) NOT NULL,
        public_id       UNIQUEIDENTIFIER NOT NULL CONSTRAINT DF_libsys_transactions_public_id DEFAULT NEWID(),
        user_id         INT NOT NULL,
        membership_id   INT NULL,
        loan_id         INT NULL,
        type            NVARCHAR(20)  NOT NULL,
        amount          DECIMAL(10,2) NOT NULL,
        method          NVARCHAR(20)  NOT NULL,
        status          NVARCHAR(20)  NOT NULL,
        provider_ref    NVARCHAR(100) NULL,         -- PayMongo checkout session id
        paid_at         DATETIME2(0)  NULL,
        void_reason     NVARCHAR(300) NULL,
        voided_by       INT NULL,
        voided_at       DATETIME2(0)  NULL,
        recorded_by     INT NULL,                   -- empty when paid online
        created_at      DATETIME2(0)  NOT NULL CONSTRAINT DF_libsys_transactions_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_transactions PRIMARY KEY (transaction_id),
        CONSTRAINT UQ_libsys_transactions_public_id UNIQUE (public_id),
        CONSTRAINT FK_libsys_transactions_user FOREIGN KEY (user_id) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT FK_libsys_transactions_membership FOREIGN KEY (membership_id) REFERENCES dbo.libsys_memberships (membership_id),
        CONSTRAINT FK_libsys_transactions_loan FOREIGN KEY (loan_id) REFERENCES dbo.libsys_loans (loan_id),
        CONSTRAINT FK_libsys_transactions_voided_by FOREIGN KEY (voided_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT FK_libsys_transactions_recorded_by FOREIGN KEY (recorded_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_transactions_type CHECK (type IN ('NEW_MEMBERSHIP','RENEWAL','LOST_BOOK')),
        CONSTRAINT CK_libsys_transactions_method CHECK (method IN ('CASH','ONLINE')),
        CONSTRAINT CK_libsys_transactions_status CHECK (status IN ('PENDING','PAID','FAILED','VOIDED')),
        CONSTRAINT CK_libsys_transactions_amount CHECK (amount > 0),
        CONSTRAINT CK_libsys_transactions_paid CHECK (status NOT IN ('PAID','VOIDED') OR paid_at IS NOT NULL),
        -- A lost-book payment points to a loan, the others to a membership
        CONSTRAINT CK_libsys_transactions_target CHECK (
               (type = 'LOST_BOOK'  AND loan_id IS NOT NULL AND membership_id IS NULL)
            OR (type <> 'LOST_BOOK' AND loan_id IS NULL     AND membership_id IS NOT NULL)),
        -- Cash is recorded by someone else than the payer
        CONSTRAINT CK_libsys_transactions_cash CHECK (
            method <> 'CASH' OR (recorded_by IS NOT NULL AND recorded_by <> user_id)),
        -- Voids: cash only, with a reason, by a different staff member, never your own account
        CONSTRAINT CK_libsys_transactions_void CHECK (
            status <> 'VOIDED' OR (method = 'CASH' AND void_reason IS NOT NULL AND voided_at IS NOT NULL
                                   AND voided_by IS NOT NULL AND voided_by <> recorded_by AND voided_by <> user_id))
    );

    CREATE INDEX IX_libsys_transactions_user ON dbo.libsys_transactions (user_id, status);

    ---------------------------------------------------------------------------
    -- Floor work
    ---------------------------------------------------------------------------
    CREATE TABLE dbo.libsys_shelf_checks (
        check_id         INT IDENTITY(1,1) NOT NULL,
        shelf_id         INT NOT NULL,
        checked_by       INT NOT NULL,
        started_at       DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_shelf_checks_started_at DEFAULT GETDATE(),
        finished_at      DATETIME2(0) NULL,
        status           NVARCHAR(20) NOT NULL CONSTRAINT DF_libsys_shelf_checks_status DEFAULT 'IN_PROGRESS',
        not_found_count  INT NOT NULL CONSTRAINT DF_libsys_shelf_checks_not_found_count DEFAULT 0,
        misplaced_count  INT NOT NULL CONSTRAINT DF_libsys_shelf_checks_misplaced_count DEFAULT 0,
        recovered_count  INT NOT NULL CONSTRAINT DF_libsys_shelf_checks_recovered_count DEFAULT 0,
        created_at       DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_shelf_checks_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_shelf_checks PRIMARY KEY (check_id),
        CONSTRAINT FK_libsys_shelf_checks_shelf FOREIGN KEY (shelf_id) REFERENCES dbo.libsys_shelves (shelf_id),
        CONSTRAINT FK_libsys_shelf_checks_checked_by FOREIGN KEY (checked_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_shelf_checks_status CHECK (status IN ('IN_PROGRESS','DONE')),
        CONSTRAINT CK_libsys_shelf_checks_finished CHECK (status <> 'DONE' OR finished_at IS NOT NULL)
    );

    CREATE INDEX IX_libsys_shelf_checks_shelf ON dbo.libsys_shelf_checks (shelf_id, finished_at);

    CREATE TABLE dbo.libsys_shelf_check_items (
        item_id     INT IDENTITY(1,1) NOT NULL,
        check_id    INT NOT NULL,
        copy_id     INT NOT NULL,
        result      NVARCHAR(20)  NOT NULL,
        note        NVARCHAR(300) NULL,
        created_at  DATETIME2(0)  NOT NULL CONSTRAINT DF_libsys_shelf_check_items_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_shelf_check_items PRIMARY KEY (item_id),
        CONSTRAINT FK_libsys_shelf_check_items_check FOREIGN KEY (check_id) REFERENCES dbo.libsys_shelf_checks (check_id),
        CONSTRAINT FK_libsys_shelf_check_items_copy FOREIGN KEY (copy_id) REFERENCES dbo.libsys_book_copies (copy_id),
        CONSTRAINT CK_libsys_shelf_check_items_result CHECK (result IN ('NOT_FOUND','MISPLACED','RECOVERED'))
    );

    CREATE TABLE dbo.libsys_in_library_uses (
        use_id       INT IDENTITY(1,1) NOT NULL,
        copy_id      INT NOT NULL,
        recorded_by  INT NOT NULL,
        recorded_at  DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_in_library_uses_recorded_at DEFAULT GETDATE(),
        created_at   DATETIME2(0) NOT NULL CONSTRAINT DF_libsys_in_library_uses_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_in_library_uses PRIMARY KEY (use_id),
        CONSTRAINT FK_libsys_in_library_uses_copy FOREIGN KEY (copy_id) REFERENCES dbo.libsys_book_copies (copy_id),
        CONSTRAINT FK_libsys_in_library_uses_recorded_by FOREIGN KEY (recorded_by) REFERENCES dbo.libsys_users (user_id)
    );

    ---------------------------------------------------------------------------
    -- System
    ---------------------------------------------------------------------------
    CREATE TABLE dbo.libsys_audit_logs (
        log_id      BIGINT IDENTITY(1,1) NOT NULL,
        user_id     INT NULL,                       -- empty: unknown email, or the nightly job
        action      NVARCHAR(30)  NOT NULL,
        module      NVARCHAR(50)  NOT NULL,
        record_id   NVARCHAR(100) NULL,             -- text, so it also fits a setting key
        old_values  NVARCHAR(MAX) NULL,
        new_values  NVARCHAR(MAX) NULL,
        ip_address  NVARCHAR(45)  NULL,
        user_agent  NVARCHAR(500) NULL,
        created_at  DATETIME2(0)  NOT NULL CONSTRAINT DF_libsys_audit_logs_created_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_audit_logs PRIMARY KEY (log_id),
        CONSTRAINT FK_libsys_audit_logs_user FOREIGN KEY (user_id) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_audit_logs_action CHECK (action IN (
            'CREATE','UPDATE','DELETE','LOGIN','LOGOUT','LOGIN_FAILED','REQUEST','CANCEL','EXPIRE','PULL_RUN',
            'CHECKOUT','RETURN','RENEW','PAYMENT','ID_CHECK','SWEEP','RESHELVE_RUN','SHELF_CHECK',
            'MARK_MISSING','MARK_LOST','WITHDRAW','VOID','WAIVE')),
        CONSTRAINT CK_libsys_audit_logs_json CHECK (
            (old_values IS NULL OR ISJSON(old_values) = 1) AND (new_values IS NULL OR ISJSON(new_values) = 1))
    );

    CREATE INDEX IX_libsys_audit_logs_created_at ON dbo.libsys_audit_logs (created_at);
    CREATE INDEX IX_libsys_audit_logs_user       ON dbo.libsys_audit_logs (user_id, created_at);

    CREATE TABLE dbo.libsys_settings (
        setting_key    NVARCHAR(50)  NOT NULL,
        group_name     NVARCHAR(50)  NOT NULL,      -- section on the Settings page
        label          NVARCHAR(100) NOT NULL,
        description    NVARCHAR(300) NOT NULL,
        value_type     NVARCHAR(20)  NOT NULL,
        min_value      INT NULL,                    -- numbers only
        max_value      INT NULL,
        setting_value  NVARCHAR(MAX) NULL,
        is_editable    BIT NOT NULL CONSTRAINT DF_libsys_settings_is_editable DEFAULT 1,
        updated_by     INT NULL,
        updated_at     DATETIME2(0)  NOT NULL CONSTRAINT DF_libsys_settings_updated_at DEFAULT GETDATE(),
        CONSTRAINT PK_libsys_settings PRIMARY KEY (setting_key),
        CONSTRAINT FK_libsys_settings_updated_by FOREIGN KEY (updated_by) REFERENCES dbo.libsys_users (user_id),
        CONSTRAINT CK_libsys_settings_value_type CHECK (value_type IN ('NUMBER','TEXT','BOOL','EMAIL','DATETIME')),
        -- Only last_job_run_at (DATETIME) may be empty
        CONSTRAINT CK_libsys_settings_required CHECK (
            value_type = 'DATETIME' OR (setting_value IS NOT NULL AND setting_value <> N'')),
        -- TRY_CONVERT gives NULL for "abc", and a CHECK lets NULL pass, so IS NOT NULL is needed
        CONSTRAINT CK_libsys_settings_number CHECK (
            value_type <> 'NUMBER'
            OR (min_value IS NOT NULL AND max_value IS NOT NULL
                AND TRY_CONVERT(INT, setting_value) IS NOT NULL
                AND TRY_CONVERT(INT, setting_value) BETWEEN min_value AND max_value)),
        CONSTRAINT CK_libsys_settings_bool CHECK (
            value_type <> 'BOOL' OR (setting_value IS NOT NULL AND setting_value IN (N'0', N'1'))),
        CONSTRAINT CK_libsys_settings_email CHECK (
            value_type <> 'EMAIL' OR (setting_value IS NOT NULL AND setting_value LIKE N'%_@_%._%'))
    );

    ---------------------------------------------------------------------------
    -- Starting data
    ---------------------------------------------------------------------------
    INSERT INTO dbo.libsys_roles (name, description) VALUES
        ('ADMIN',           N'System owner: everything, plus users, settings, audit logs and waivers'),
        ('LIBRARIAN',       N'Front desk: checkouts, pickups, returns, cash, penalties and books'),
        ('SHELF_ASSISTANT', N'Floor: pull runs, sweeps, reshelving and shelf checks'),
        ('MEMBER',          N'Borrower: employee or outsider');

    INSERT INTO dbo.libsys_member_types (name, max_books, loan_days, max_renewals, renewal_days, needs_membership) VALUES
        ('EMPLOYEE', 3, 14, 1, 14, 0),
        ('OUTSIDER', 2, 14, 1, 14, 1);

    INSERT INTO dbo.libsys_membership_plans (name, months, price) VALUES
        (N'1 month', 1, 100.00),
        (N'1 year', 12, 500.00);

    INSERT INTO dbo.libsys_settings
        (setting_key, group_name, label, description, value_type, min_value, max_value, setting_value, is_editable) VALUES
        -- General (mock contact details)
        ('library_name', 'General', N'Library name', N'Shown on pages and in emails.', 'TEXT', NULL, NULL, N'LRN Library', 1),
        ('opening_hours', 'General', N'Opening hours', N'Shown on the public page.', 'TEXT', NULL, NULL, N'Every day, 8:00 AM to 5:00 PM', 1),
        ('contact_email', 'General', N'Contact email', N'Shown on the public page and in emails.', 'EMAIL', NULL, NULL, N'library@example.com', 1),
        ('contact_phone', 'General', N'Contact phone', N'Shown on the public page.', 'TEXT', NULL, NULL, N'000-0000', 1),
        ('library_rules', 'General', N'Library rules', N'Plain text on the public page. Limits and days are shown from the other settings, so leave numbers out.', 'TEXT', NULL, NULL,
            N'Reading inside is free. Leave books on a table or a drop-off cart. Return borrowed books at the desk and wait for your receipt.', 1),
        ('hr_email', 'General', N'HR email', N'Gets referrals for books that were not replaced.', 'EMAIL', NULL, NULL, N'hr@example.com', 1),
        ('email_enabled', 'General', N'Send notification emails', N'Off: in-app messages only. Verification, password reset and HR emails are always sent.', 'BOOL', NULL, NULL, N'1', 1),

        -- Requests and reminders
        ('online_requests_enabled', 'Requests', N'Online requests', N'Off: no new online requests. Waiting ones continue.', 'BOOL', NULL, NULL, N'1', 1),
        ('pickup_days', 'Requests', N'Days to pick up', N'How long a ready book waits at the desk.', 'NUMBER', 1, 30, N'3', 1),
        ('missed_pickup_limit', 'Requests', N'Missed pickups before a pause', N'Counted per pickup, not per book.', 'NUMBER', 1, 20, N'3', 1),
        ('missed_pickup_window_days', 'Requests', N'Missed pickup window (days)', N'Only misses in this many days count.', 'NUMBER', 1, 730, N'90', 1),
        ('request_pause_days', 'Requests', N'Request pause (days)', N'How long online requests are paused.', 'NUMBER', 1, 365, N'30', 1),
        ('due_reminder_days', 'Reminders', N'Due-soon reminder (days before)', N'When members are reminded of a due date.', 'NUMBER', 1, 30, N'2', 1),
        ('membership_reminder_days', 'Reminders', N'Membership reminder (days before)', N'When outsiders are reminded that a membership ends.', 'NUMBER', 1, 60, N'7', 1),

        -- Penalties
        ('grace_days', 'Penalties', N'Grace days', N'Returned this many days late or less: no penalty. Past it, all late days count.', 'NUMBER', 0, 30, N'0', 1),
        ('max_suspension_days', 'Penalties', N'Longest late suspension (days)', N'The most days a late borrowing can suspend a member.', 'NUMBER', 1, 365, N'30', 1),
        ('strike_limit', 'Penalties', N'Strikes before a suspension', N'Active strikes that cause the strike suspension.', 'NUMBER', 1, 20, N'3', 1),
        ('strike_window_days', 'Penalties', N'Strike window (days)', N'Only strikes in this many days count.', 'NUMBER', 1, 730, N'180', 1),
        ('strike_suspension_days', 'Penalties', N'Strike suspension (days)', N'Length of the strike suspension.', 'NUMBER', 1, 730, N'90', 1),

        -- Lost books
        ('lost_after_overdue_days', 'Lost books', N'Overdue days before Lost', N'A borrowed book becomes Lost after this many overdue days.', 'NUMBER', 1, 365, N'30', 1),
        ('lost_counts_as_days', 'Lost books', N'Lost counts as days late', N'Late days given to a Lost book.', 'NUMBER', 0, 365, N'30', 1),
        ('replacement_days', 'Lost books', N'Days to replace', N'Time to replace a lost or unusable book.', 'NUMBER', 1, 365, N'30', 1),
        ('allow_lost_book_payment', 'Lost books', N'Outsiders may pay instead', N'Off: outsiders must replace the book.', 'BOOL', NULL, NULL, N'1', 1),
        ('missing_to_lost_days', 'Lost books', N'Missing days before Lost', N'A missing copy becomes Lost after this many days.', 'NUMBER', 1, 365, N'30', 1),
        ('missing_check_limit', 'Lost books', N'Shelf checks before early Lost', N'Finished checks a missing copy must miss first.', 'NUMBER', 1, 20, N'2', 1),

        -- Floor work
        ('reshelve_alert_count', 'Floor work', N'Just returned warning (books)', N'Warns when the Just returned shelf passes this.', 'NUMBER', 1, 1000, N'30', 1),
        ('reshelve_skip_limit', 'Floor work', N'Skipped runs before a flag', N'Reshelving runs a book may stay on the list.', 'NUMBER', 1, 20, N'2', 1),

        -- Payments
        ('online_payments_enabled', 'Payments', N'Online payments', N'Off: no new online payments. Pending ones are still checked.', 'BOOL', NULL, NULL, N'1', 1),
        ('payment_pending_hours', 'Payments', N'Hours before an unpaid payment fails', N'After this, the payment page is expired.', 'NUMBER', 1, 168, N'24', 1),

        -- Security
        ('login_max_failures', 'Security', N'Wrong passwords before a lock', N'Failures in a row.', 'NUMBER', 3, 20, N'5', 1),
        ('login_lock_minutes', 'Security', N'Login lock (minutes)', N'How long login stays locked.', 'NUMBER', 1, 1440, N'15', 1),
        ('password_min_length', 'Security', N'Shortest password', N'For new passwords only.', 'NUMBER', 8, 64, N'8', 1),
        ('session_timeout_minutes', 'Security', N'Session timeout (minutes)', N'Logs out an unattended page.', 'NUMBER', 5, 480, N'30', 1),
        ('verify_link_hours', 'Security', N'Verification link (hours)', N'How long the email link works.', 'NUMBER', 1, 168, N'24', 1),
        ('reset_link_minutes', 'Security', N'Password reset link (minutes)', N'How long the email link works.', 'NUMBER', 5, 1440, N'30', 1),
        ('qr_valid_minutes', 'Security', N'QR code lifetime (minutes)', N'How long a library card code works.', 'NUMBER', 1, 60, N'3', 1),

        -- Privacy
        ('privacy_notice', 'Privacy', N'Privacy notice', N'Plain text shown at sign-up. Saving a change needs a new version.', 'TEXT', NULL, NULL,
            N'We keep your name, contact details and borrowing history so we can lend you books and send reminders. Only you and library staff can see your history. Closed accounts are anonymized after the data-keeping period.', 1),
        ('privacy_notice_version', 'Privacy', N'Privacy notice version', N'Members accept a new version at their next login.', 'TEXT', NULL, NULL, N'1.0', 1),
        ('account_retention_months', 'Privacy', N'Keep closed accounts (months)', N'After this, personal details are anonymized.', 'NUMBER', 1, 120, N'12', 1),

        -- System: set by the nightly job, not editable
        ('last_job_run_at', 'System', N'Last nightly job', N'Set by the nightly job.', 'DATETIME', NULL, NULL, NULL, 0);

    COMMIT TRANSACTION;

    -- Show what was created: expect 25 tables and 7 rule indexes
    SELECT
        (SELECT COUNT(*) FROM sys.tables  WHERE name LIKE N'libsys[_]%')    AS tables_created,
        (SELECT COUNT(*) FROM sys.indexes WHERE name LIKE N'UX[_]libsys[_]%') AS rule_indexes_created;

    PRINT 'Done: the libsys_ tables are ready.';

END TRY
BEGIN CATCH
    IF @@TRANCOUNT > 0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;

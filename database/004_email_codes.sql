/*
    LRN Library Management System, change 004 (Dec 3, 2026).

    Email verification uses a 6-digit code instead of a link (services/tokens.php, auth/verify_email.php).
    1. New setting `verify_code_minutes` (15): how long a code works.
    2. `verify_link_hours` keeps its key and value, but now only says how long an unverified sign-up
       holds its email, phone and employee number. Its label and description say so.

    Only touches libsys_ tables. Safe to run twice.

    How to run in SSMS:
      1. Choose the database in the toolbar.
      2. Type its name in @expected_database below. Don't save or commit that change.
      3. Press F5 to run the whole file.
*/
SET XACT_ABORT ON;
SET NOCOUNT ON;

DECLARE @expected_database SYSNAME = N'';

IF DB_NAME() <> @expected_database
BEGIN
    RAISERROR('Wrong database. Choose it in the toolbar and type its name in @expected_database.', 16, 1);
    RETURN;
END;

IF OBJECT_ID(N'dbo.libsys_settings', N'U') IS NULL
BEGIN
    RAISERROR('The libsys_ tables were not found. Run 001_create_tables.sql first.', 16, 1);
    RETURN;
END;

BEGIN TRANSACTION;

IF NOT EXISTS (SELECT 1 FROM dbo.libsys_settings WHERE setting_key = N'verify_code_minutes')
BEGIN
    INSERT INTO dbo.libsys_settings (setting_key, group_name, label, description, value_type, min_value, max_value, setting_value, is_editable)
    VALUES (N'verify_code_minutes', N'Security', N'Email code (minutes)',
            N'How long the 6-digit code sent to verify an email works. After 5 wrong tries a code stops working.', 'NUMBER', 5, 60, N'15', 1);
    PRINT 'Added the setting verify_code_minutes.';
END;

UPDATE dbo.libsys_settings
SET label = N'Unverified sign-up kept (hours)',
    description = N'How long a sign-up that was never verified holds its email, phone and employee number. After that, someone else can sign up with them.'
WHERE setting_key = N'verify_link_hours';

COMMIT;

/*
    LRN Library Management System, change 005 (Dec 4, 2026).

    A Lost book no longer gives a suspension on top of its replacement. The replacement already stops borrowing
    until it is settled, and the member was already blocked for the 30 days the book was overdue. A Lost book now
    gives the replacement and one strike. Late returns are unchanged: a suspension as long as the delay, and a strike.

    `lost_counts_as_days` goes from 30 to 0. A library that wants the old rule sets it back on the Policies page.
    Only touches one row of libsys_settings, and only if it still has the old starting value. Safe to run twice.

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
    RAISERROR('libsys_settings was not found. Run 001_create_tables.sql first.', 16, 1);
    RETURN;
END;

UPDATE dbo.libsys_settings
SET description = N'Late days given to a Lost book, for its suspension. 0: a Lost book gives a replacement and a strike, no suspension.'
WHERE setting_key = N'lost_counts_as_days';

UPDATE dbo.libsys_settings
SET setting_value = N'0', updated_at = GETDATE()
WHERE setting_key = N'lost_counts_as_days' AND setting_value = N'30';

PRINT CONCAT('Changed ', @@ROWCOUNT, ' setting value (0 means it was already changed).');

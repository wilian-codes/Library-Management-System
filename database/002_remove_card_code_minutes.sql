/*
    LRN Library Management System, change 002 (Dec 2, 2026).

    Library cards now carry a fixed card number that the desk can type, and the desk checks an ID every time.
    The card code no longer expires, so the setting `qr_valid_minutes` is removed.

    Only touches one row of libsys_settings. Safe to run twice.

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

DELETE FROM dbo.libsys_settings WHERE setting_key = N'qr_valid_minutes';

PRINT CONCAT('Removed ', @@ROWCOUNT, ' setting row (0 means it was already gone).');

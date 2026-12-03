/*
    LRN Library Management System, change 003 (Dec 2, 2026).

    1. Each category can have a colour, chosen by the librarian from a fixed set that prints well.
       It shows on the screens and as a strip on the spine label. The call number stays the real identifier.
    2. Outsiders can renew a membership only in its last days: `membership_renew_days` (30).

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

IF OBJECT_ID(N'dbo.libsys_categories', N'U') IS NULL OR OBJECT_ID(N'dbo.libsys_settings', N'U') IS NULL
BEGIN
    RAISERROR('The libsys_ tables were not found. Run 001_create_tables.sql first.', 16, 1);
    RETURN;
END;

BEGIN TRANSACTION;

IF COL_LENGTH(N'dbo.libsys_categories', N'color') IS NULL
BEGIN
    -- Dynamic SQL, so the constraint below compiles after the column exists.
    EXEC (N'ALTER TABLE dbo.libsys_categories ADD color NVARCHAR(10) NULL;');
    EXEC (N'ALTER TABLE dbo.libsys_categories ADD CONSTRAINT CK_libsys_categories_color
            CHECK (color IN (N''ROSE'', N''RED'', N''ORANGE'', N''AMBER'', N''LIME'', N''GREEN'', N''TEAL'', N''SKY'', N''BLUE'', N''VIOLET'', N''BROWN'', N''SLATE''));');
    PRINT 'Added libsys_categories.color.';
END;

IF NOT EXISTS (SELECT 1 FROM dbo.libsys_settings WHERE setting_key = N'membership_renew_days')
BEGIN
    INSERT INTO dbo.libsys_settings (setting_key, group_name, label, description, value_type, min_value, max_value, setting_value, is_editable)
    VALUES (N'membership_renew_days', N'Payments', N'Renew from (days before the end)',
            N'An outsider can buy the next membership only when the current one has this many days left or fewer.', 'NUMBER', 1, 365, N'30', 1);
    PRINT 'Added the setting membership_renew_days.';
END;

COMMIT;

<?php
// Checks the database connection. READ ONLY: it runs SELECT statements and changes nothing.
// Run it in a terminal: php database/check_connection.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../connection/database.php';

try {
    $pdo = db();

    $info = $pdo->query(
        "SELECT DB_NAME() AS database_name,
                SCHEMA_NAME() AS schema_name,
                CAST(SERVERPROPERTY('ProductVersion') AS NVARCHAR(50)) AS version,
                HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'CREATE TABLE') AS can_create_table,
                HAS_PERMS_BY_NAME(QUOTENAME(SCHEMA_NAME()), 'SCHEMA', 'ALTER') AS can_alter_schema"
    )->fetch();

    // [_] matches a real underscore. A plain _ in LIKE matches any character.
    $tables = $pdo->query(
        "SELECT s.name + '.' + t.name
         FROM sys.tables AS t
         JOIN sys.schemas AS s ON s.schema_id = t.schema_id
         WHERE t.name LIKE 'libsys[_]%'
         ORDER BY t.name"
    )->fetchAll(PDO::FETCH_COLUMN);
} catch (RuntimeException $error) {
    // PDOException is a RuntimeException too, so this covers config and database errors.
    fwrite(STDERR, 'FAILED: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

// SQL Server needs both permissions to create a table in a schema.
$canCreate = $info['can_create_table'] == 1 && $info['can_alter_schema'] == 1;

echo 'Connected', PHP_EOL;
echo 'Database:          ', $info['database_name'], PHP_EOL;
echo 'Default schema:    ', $info['schema_name'], PHP_EOL;
echo 'SQL Server:        ', $info['version'], PHP_EOL;
echo 'Can create tables: ', $canCreate ? 'yes' : 'NO, ask the server owner', PHP_EOL;
echo 'libsys_ tables:    ', $tables ? implode(', ', $tables) : 'none yet', PHP_EOL;

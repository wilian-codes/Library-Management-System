<?php
// Opens the SQL Server connection. No rules, queries or credentials belong here.

/** Reads the git-ignored config file. */
function load_config(): array
{
    $path = __DIR__ . '/config.php';

    if (!is_file($path)) {
        throw new RuntimeException('connection/config.php is missing. Copy config.example.php and fill it in.');
    }

    return require $path;
}

/** Opens a new PDO connection from the "db" part of the config. */
function create_connection(#[SensitiveParameter] array $db): PDO
{
    if ($db['server'] === '' || $db['database'] === '') {
        throw new RuntimeException('Fill in "server" and "database" in connection/config.php.');
    }

    $dsn = sprintf(
        'sqlsrv:Server=%s;Database=%s;Encrypt=yes;TrustServerCertificate=%s;LoginTimeout=10',
        $db['server'],
        $db['database'],
        $db['trust_server_certificate'] ? 'yes' : 'no'
    );

    // A null username makes the driver use the Windows login.
    $username = $db['username'] === '' ? null : $db['username'];
    $password = $db['password'] === '' ? null : $db['password'];

    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::SQLSRV_ATTR_ENCODING => PDO::SQLSRV_ENCODING_UTF8,
        // Return INT columns as PHP integers instead of strings.
        PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE => true,
    ]);
}

/** Runs $work as one transaction: all of it is saved, or none of it. Joins a transaction that is already open. */
function in_transaction(callable $work): mixed
{
    if (db()->inTransaction()) {
        return $work();
    }

    db()->beginTransaction();

    try {
        $result = $work();
        db()->commit();

        return $result;
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $error;
    }
}

/** Returns the one shared connection for this request. */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = create_connection(load_config()['db']);
    }

    return $pdo;
}

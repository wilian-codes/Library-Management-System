<?php
/*
 * Starts the MOCK data over: empties the libsys_ data tables, then runs seed_mock_data.php.
 *
 * Run it in a terminal, when nobody is using the app:  php database/reset_mock_data.php
 * It asks you to type RESET first.
 *
 * - Deletes every row a person or the seed made: accounts, books, borrowing, payments, audit logs.
 *   Everything done in the app since the last seed is gone.
 * - Keeps the starting data of 001_create_tables.sql: roles, member types, settings and the two plans.
 *   The plans and member types get their starting values back. Settings keep their current values.
 * - Touches only libsys_ tables, never the tables of other systems in the shared database.
 * - One transaction: if a delete fails, nothing is deleted.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../connection/database.php';

// Children before parents, so no delete breaks a foreign key.
const RESET_TABLES = [
    'audit_logs', 'notifications', 'user_tokens',
    'shelf_check_items', 'shelf_checks', 'in_library_uses',
    'transactions', 'penalties', 'loans', 'borrow_sessions', 'memberships',
    'book_copies', 'book_authors', 'authors', 'books', 'shelves', 'locations', 'categories',
    'users', 'employees', 'departments',
];

/** The starting values from 001_create_tables.sql, put back after a demo changed them. */
const STARTING_MEMBER_TYPES = [
    'EMPLOYEE' => ['max_books' => 3, 'loan_days' => 14, 'max_renewals' => 1, 'renewal_days' => 14, 'needs_membership' => 0],
    'OUTSIDER' => ['max_books' => 2, 'loan_days' => 14, 'max_renewals' => 1, 'renewal_days' => 14, 'needs_membership' => 1],
];
const STARTING_PLANS = [1 => ['1 month', '100.00'], 12 => ['1 year', '500.00']];

// The seed needs its password, so check it before anything is deleted.
$password = (string) (load_config()['seed_password'] ?? '');
if (strlen($password) < 8) {
    fwrite(STDERR, "Set 'seed_password' in connection/config.php first. Nothing was deleted." . PHP_EOL);
    exit(1);
}

$pdo = db();
echo 'This deletes all library data (accounts, books, borrowing, payments, audit logs) and adds fresh mock data.', PHP_EOL;
echo 'Rows now:', PHP_EOL;
foreach (['users', 'books', 'loans', 'transactions', 'audit_logs'] as $table) {
    echo '  ', str_pad($table, 14), $pdo->query("SELECT COUNT(*) FROM dbo.libsys_$table")->fetchColumn(), PHP_EOL;
}
echo 'Type RESET to go on: ';
if (trim((string) fgets(STDIN)) !== 'RESET') {
    echo 'Stopped. Nothing was deleted.', PHP_EOL;
    exit(1);
}

try {
    // Any error undoes everything, and we never wait long for someone else's lock.
    $pdo->exec('SET XACT_ABORT ON; SET LOCK_TIMEOUT 10000;');
    $pdo->beginTransaction();

    // Settings point at the user who last changed them.
    $pdo->exec('UPDATE dbo.libsys_settings SET updated_by = NULL');
    // The nightly job catches up from this moment, so it starts over too.
    $pdo->exec("UPDATE dbo.libsys_settings SET setting_value = NULL WHERE setting_key = 'last_job_run_at'");

    foreach (RESET_TABLES as $table) {
        $pdo->exec("DELETE FROM dbo.libsys_$table");
    }

    // Plans: only the two starting ones, with their starting names and prices.
    // The seed finds a plan by its months, so the oldest 1-month and 12-month plans stay, and every other plan goes.
    $months = implode(', ', array_keys(STARTING_PLANS));
    $pdo->exec("DELETE FROM dbo.libsys_membership_plans WHERE plan_id NOT IN
        (SELECT MIN(plan_id) FROM dbo.libsys_membership_plans WHERE months IN ($months) GROUP BY months)");
    if ((int) $pdo->query('SELECT COUNT(*) FROM dbo.libsys_membership_plans')->fetchColumn() !== count(STARTING_PLANS)) {
        throw new RuntimeException('A starting plan is missing from libsys_membership_plans.');
    }
    $plan = $pdo->prepare('UPDATE dbo.libsys_membership_plans SET name = ?, price = ?, is_active = 1, deleted_at = NULL WHERE months = ?');
    foreach (STARTING_PLANS as $planMonths => [$name, $price]) {
        $plan->execute([$name, $price, $planMonths]);
    }

    $type = $pdo->prepare('UPDATE dbo.libsys_member_types SET max_books = ?, loan_days = ?, max_renewals = ?, renewal_days = ?, needs_membership = ? WHERE name = ?');
    foreach (STARTING_MEMBER_TYPES as $name => $values) {
        $type->execute([...array_values($values), $name]);
    }

    $pdo->commit();
} catch (Throwable $error) {
    try {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    } catch (Throwable) {
        // The server already rolled back (XACT_ABORT), or there is no connection.
    }
    fwrite(STDERR, 'FAILED, nothing was deleted: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

// New ids start at 1 again, as on a fresh install. Not needed for the app, so a missing permission only warns.
// Only counters that were used: on a table that never had a row, RESEED 0 would make the first id 0.
$used = $pdo->prepare('SELECT COUNT(*) FROM sys.identity_columns WHERE object_id = OBJECT_ID(?) AND last_value IS NOT NULL');
foreach (RESET_TABLES as $table) {
    $used->execute(["dbo.libsys_$table"]);
    if ((int) $used->fetchColumn() === 0) {
        continue;   // no id column (book_authors), or never used
    }
    try {
        $pdo->exec("DBCC CHECKIDENT ('dbo.libsys_$table', RESEED, 0) WITH NO_INFOMSGS");
    } catch (Throwable) {
        echo "  (ids of libsys_$table keep counting: no permission to restart them)", PHP_EOL;
    }
}

// The seed runs on its own, as if typed next: it opens its own connection and transaction.
echo 'Emptied. Adding mock data...', PHP_EOL;
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/seed_mock_data.php'), $seedResult);
if ($seedResult !== 0) {
    fwrite(STDERR, 'The tables are empty now. Fix the message above, then run: php database/seed_mock_data.php' . PHP_EOL);
}
exit($seedResult);

<?php
// Rule tests in ONE transaction that is always rolled back. Only libsys_ tables.
require $argv[1] . '/connection/database.php';
$pdo = db();
$pdo->exec('SET XACT_ABORT OFF; SET LOCK_TIMEOUT 5000;');

function snapshot(PDO $pdo): array
{
    $out = [];
    $tables = $pdo->query("SELECT name FROM sys.tables WHERE schema_id = SCHEMA_ID('dbo') AND name LIKE 'libsys[_]%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        $out[$t] = $pdo->query("SELECT CONCAT(COUNT(*), ':', CHECKSUM_AGG(BINARY_CHECKSUM(*))) FROM dbo.[$t]")->fetchColumn();
    }
    return $out;
}

function ins(string $table, array $row, string $pk): int
{
    $cols = array_keys($row);
    $st = db()->prepare("INSERT INTO dbo.libsys_$table (" . implode(',', $cols) . ") OUTPUT INSERTED.$pk VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ')');
    $st->execute(array_values($row));
    $id = (int) $st->fetchColumn();
    $st->closeCursor();
    return $id;
}
function run(string $sql, array $p = []): void { $st = db()->prepare($sql); $st->execute($p); $st->closeCursor(); }

$pass = 0; $fail = 0;
function report(bool $ok, string $name, string $note = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo $ok ? 'ok    ' : 'FAIL  ', $name, $ok ? '' : "  -> $note", "\n";
}
// $rule = constraint that must refuse it, or null when it must be allowed. Always undone to the savepoint.
function test(string $name, ?string $rule, callable $do): void
{
    db()->exec('SAVE TRANSACTION t');
    try {
        $do();
        report($rule === null, $name, 'was allowed');
    } catch (PDOException $e) {
        report($rule !== null && str_contains($e->getMessage(), $rule), $name, $e->getMessage());
    }
    if (db()->query('SELECT XACT_STATE()')->fetchColumn() != 1) { throw new RuntimeException("transaction lost after: $name"); }
    db()->exec('ROLLBACK TRANSACTION t');
}

$before = snapshot($pdo);
$pdo->beginTransaction();
try {
    $role = fn($n) => (int) db()->query("SELECT role_id FROM dbo.libsys_roles WHERE name='$n'")->fetchColumn();
    $type = fn($n) => (int) db()->query("SELECT member_type_id FROM dbo.libsys_member_types WHERE name='$n'")->fetchColumn();
    $plan = (int) db()->query('SELECT TOP 1 plan_id FROM dbo.libsys_membership_plans ORDER BY plan_id')->fetchColumn();
    $user = fn($mail, $x = []) => $x + ['role_id' => $role('MEMBER'), 'member_type_id' => $type('OUTSIDER'), 'first_name' => 'Test', 'last_name' => 'Test', 'email' => $mail, 'password_hash' => 'x'];

    $dept = ins('departments', ['code' => 'ZZTEST', 'name' => 'Test'], 'department_id');
    $emp = ins('employees', ['employee_no' => 'ZZ-1', 'first_name' => 'T', 'last_name' => 'T', 'department_id' => $dept], 'employee_id');
    $s1 = ins('users', $user('s1@example.com', ['role_id' => $role('LIBRARIAN'), 'member_type_id' => $type('EMPLOYEE'), 'employee_id' => $emp]), 'user_id');
    $s2 = ins('users', $user('s2@example.com'), 'user_id');
    $m = ins('users', $user('m@example.com', ['phone' => '000-1']), 'user_id');
    $cat = ins('categories', ['code' => 'ZZTST', 'name' => 'T'], 'category_id');
    $loc = ins('locations', ['name' => 'T'], 'location_id');
    $shelf = ins('shelves', ['location_id' => $loc, 'category_id' => $cat, 'code' => 'Z1', 'name' => 'Z1', 'start_no' => 1, 'end_no' => 9], 'shelf_id');
    $book = ins('books', ['category_id' => $cat, 'title' => 'T'], 'book_id');
    $copy = fn($n, $x = []) => $x + ['book_id' => $book, 'shelf_id' => $shelf, 'copy_no' => $n, 'call_no' => "ZZTST $n", 'accession_no' => "ZZ$n", 'status' => 'AVAILABLE', 'place' => 'SHELF'];
    $c1 = ins('book_copies', $copy(1), 'copy_id');
    $c2 = ins('book_copies', $copy(2), 'copy_id');
    $sess = ins('borrow_sessions', ['user_id' => $m, 'first_borrowed_at' => '2026-12-01 09:00:00', 'due_at' => '2026-12-15 23:59:59'], 'session_id');
    $loan = fn($c, $st, $x = []) => $x + ['session_id' => $sess, 'copy_id' => $c, 'channel' => 'DESK', 'status' => $st];
    $l1 = ins('loans', $loan($c1, 'BORROWED', ['borrowed_at' => '2026-12-01 09:00:00']), 'loan_id');
    $mem = ins('memberships', ['user_id' => $m, 'plan_id' => $plan], 'membership_id');
    $tx = fn($x = []) => $x + ['user_id' => $m, 'membership_id' => $mem, 'type' => 'NEW_MEMBERSHIP', 'amount' => '100.00', 'method' => 'CASH', 'status' => 'PAID', 'paid_at' => '2026-12-01 09:00:00', 'recorded_by' => $s1];
    $void = fn($x = []) => $tx($x + ['status' => 'VOIDED', 'void_reason' => 'r', 'voided_by' => $s2, 'voided_at' => '2026-12-01 10:00:00']);
    $pen = fn($x = []) => $x + ['user_id' => $m, 'type' => 'STRIKE', 'reason' => 'r'];
    $waive = fn($x = []) => $pen($x + ['status' => 'WAIVED', 'resolved_by' => $s1, 'resolved_at' => '2026-12-01 10:00:00', 'resolution_note' => 'n']);

    echo "-- Accounts\n";
    test('two accounts, one email', 'UX_libsys_users_email', fn() => ins('users', $user('m@example.com'), 'user_id'));
    test('email differing only in capitals', 'UX_libsys_users_email', fn() => ins('users', $user('M@Example.com'), 'user_id'));
    test('email reusable after deletion', null, function () use ($m, $user) { run('UPDATE dbo.libsys_users SET deleted_at=GETDATE() WHERE user_id=?', [$m]); ins('users', $user('m@example.com', ['phone' => '000-1']), 'user_id'); });
    test('two accounts, one employee', 'UX_libsys_users_employee', fn() => ins('users', $user('x@example.com', ['employee_id' => $emp]), 'user_id'));
    test('two accounts, one phone', 'UX_libsys_users_phone', fn() => ins('users', $user('x@example.com', ['phone' => '000-1']), 'user_id'));
    test('accounts without a phone', null, fn() => ins('users', $user('x@example.com'), 'user_id'));
    test('wrong user status', 'CK_libsys_users_status', fn() => ins('users', $user('x@example.com', ['status' => 'NOPE']), 'user_id'));
    test('checking your own ID', 'CK_libsys_users_identity', fn() => run('UPDATE dbo.libsys_users SET identity_verified_by=user_id WHERE user_id=?', [$m]));
    test('same reminder twice', 'UX_libsys_notifications_dedupe_key', function () use ($m) { foreach ([1, 2] as $_) { ins('notifications', ['user_id' => $m, 'type' => 'DUE_SOON', 'title' => 't', 'body' => 'b', 'dedupe_key' => 'ZZ:1'], 'notification_id'); } });
    test('messages without a key', null, function () use ($m) { foreach ([1, 2] as $_) { ins('notifications', ['user_id' => $m, 'type' => 'PENALTY_ISSUED', 'title' => 't', 'body' => 'b'], 'notification_id'); } });

    echo "-- Catalog\n";
    foreach (['ab', 'abcd', 'AB1', 'A C'] as $i => $code) { test("bad category code '$code'", 'CK_libsys_categories_code', fn() => ins('categories', ['code' => $code, 'name' => 'x'], 'category_id')); }
    test('shelf range backwards', 'CK_libsys_shelves_range', fn() => ins('shelves', ['location_id' => $loc, 'category_id' => $cat, 'code' => 'x', 'name' => 'x', 'start_no' => 9, 'end_no' => 1], 'shelf_id'));
    test('same call number twice', 'UX_libsys_book_copies_call_no', fn() => ins('book_copies', $copy(3, ['call_no' => 'ZZTST 2']), 'copy_id'));
    test('call number reusable after withdrawal', null, function () use ($c2, $copy) { run('UPDATE dbo.libsys_book_copies SET deleted_at=GETDATE() WHERE copy_id=?', [$c2]); ins('book_copies', $copy(3, ['call_no' => 'ZZTST 2']), 'copy_id'); });
    test('barcode reused after withdrawal', 'UQ_libsys_book_copies_accession_no', function () use ($c2, $copy) { run('UPDATE dbo.libsys_book_copies SET deleted_at=GETDATE() WHERE copy_id=?', [$c2]); ins('book_copies', $copy(3, ['accession_no' => 'ZZ2']), 'copy_id'); });
    test('negative price', 'CK_libsys_book_copies_numbers', fn() => ins('book_copies', $copy(3, ['listed_price' => '-1']), 'copy_id'));
    $ok = ['AVAILABLE' => ['SHELF', 'JUST_RETURNED', 'HOLD_SHELF'], 'REQUESTED' => ['SHELF', 'JUST_RETURNED', 'HOLD_SHELF'], 'ON_HOLD' => ['HOLD_SHELF'], 'ON_LOAN' => ['OUT'], 'MISSING' => ['UNKNOWN'], 'LOST' => ['UNKNOWN'], 'REPAIR' => ['REPAIR_SHELF']];
    foreach (array_merge(array_keys($ok), ['TO_RESHELVE']) as $st) { foreach (['SHELF', 'JUST_RETURNED', 'HOLD_SHELF', 'OUT', 'REPAIR_SHELF', 'UNKNOWN'] as $pl) {
        test("pair $st + $pl", in_array($pl, $ok[$st] ?? [], true) ? null : 'CK_libsys_book_copies_status_place', fn() => run('UPDATE dbo.libsys_book_copies SET status=?, place=? WHERE copy_id=?', [$st, $pl, $c2]));
    } }

    echo "-- Circulation\n";
    test('second open borrowing', 'UX_libsys_borrow_sessions_open', fn() => ins('borrow_sessions', ['user_id' => $m], 'session_id'));
    test('new borrowing after closing', null, function () use ($m, $sess) { run("UPDATE dbo.libsys_borrow_sessions SET status='CLOSED', closed_at=GETDATE() WHERE session_id=?", [$sess]); ins('borrow_sessions', ['user_id' => $m], 'session_id'); });
    test('closed without a date', 'CK_libsys_borrow_sessions_closed', fn() => run("UPDATE dbo.libsys_borrow_sessions SET status='CLOSED' WHERE session_id=?", [$sess]));
    test('checkout date without due date', 'CK_libsys_borrow_sessions_due', fn() => run('UPDATE dbo.libsys_borrow_sessions SET due_at=NULL WHERE session_id=?', [$sess]));
    test('same copy lent twice', 'UX_libsys_loans_active_copy', fn() => ins('loans', $loan($c1, 'BORROWED', ['borrowed_at' => '2026-12-01']), 'loan_id'));
    test('borrowed copy requested', 'UX_libsys_loans_active_copy', fn() => ins('loans', $loan($c1, 'REQUESTED'), 'loan_id'));
    test('lent again after return', null, function () use ($l1, $loan, $c1) { run("UPDATE dbo.libsys_loans SET status='RETURNED', returned_at=GETDATE() WHERE loan_id=?", [$l1]); ins('loans', $loan($c1, 'BORROWED', ['borrowed_at' => '2026-12-01']), 'loan_id'); });
    test('returned without a date', 'CK_libsys_loans_dates', fn() => run("UPDATE dbo.libsys_loans SET status='RETURNED' WHERE loan_id=?", [$l1]));
    test('lost without a date', 'CK_libsys_loans_dates', fn() => run("UPDATE dbo.libsys_loans SET status='LOST' WHERE loan_id=?", [$l1]));
    test('on hold without pickup date', 'CK_libsys_loans_dates', fn() => ins('loans', $loan($c2, 'ON_HOLD'), 'loan_id'));
    test('wrong return condition', 'CK_libsys_loans_return_condition', fn() => run("UPDATE dbo.libsys_loans SET return_condition='BROKEN' WHERE loan_id=?", [$l1]));
    test('deleting a copy with loans', 'FK_libsys_loans_copy', fn() => run('DELETE FROM dbo.libsys_book_copies WHERE copy_id=?', [$c1]));

    echo "-- Penalties\n";
    test('waived properly', null, fn() => ins('penalties', $waive(), 'penalty_id'));
    test('waiving your own penalty', 'CK_libsys_penalties_waived', fn() => ins('penalties', $waive(['resolved_by' => $m]), 'penalty_id'));
    test('waived without a reason', 'CK_libsys_penalties_waived', fn() => ins('penalties', $waive(['resolution_note' => null]), 'penalty_id'));
    test('ends before it starts', 'CK_libsys_penalties_dates', fn() => ins('penalties', $pen(['starts_at' => '2026-12-10', 'ends_at' => '2026-12-01']), 'penalty_id'));
    test('wrong penalty type', 'CK_libsys_penalties_type', fn() => ins('penalties', $pen(['type' => 'FINE']), 'penalty_id'));

    echo "-- Payments\n";
    test('cash payment', null, fn() => ins('transactions', $tx(), 'transaction_id'));
    test('recording your own cash', 'CK_libsys_transactions_cash', fn() => ins('transactions', $tx(['recorded_by' => $m]), 'transaction_id'));
    test('cash without staff', 'CK_libsys_transactions_cash', fn() => ins('transactions', $tx(['recorded_by' => null]), 'transaction_id'));
    test('void by another staff member', null, fn() => ins('transactions', $void(), 'transaction_id'));
    test('void by the recorder', 'CK_libsys_transactions_void', fn() => ins('transactions', $void(['voided_by' => $s1]), 'transaction_id'));
    test('void on your own account', 'CK_libsys_transactions_void', fn() => ins('transactions', $void(['voided_by' => $m]), 'transaction_id'));
    test('void without a reason', 'CK_libsys_transactions_void', fn() => ins('transactions', $void(['void_reason' => null]), 'transaction_id'));
    test('void an online payment', 'CK_libsys_transactions_void', fn() => ins('transactions', $void(['method' => 'ONLINE', 'recorded_by' => null]), 'transaction_id'));
    test('paid without a date', 'CK_libsys_transactions_paid', fn() => ins('transactions', $tx(['paid_at' => null]), 'transaction_id'));
    test('zero amount', 'CK_libsys_transactions_amount', fn() => ins('transactions', $tx(['amount' => '0']), 'transaction_id'));
    test('membership payment without membership', 'CK_libsys_transactions_target', fn() => ins('transactions', $tx(['membership_id' => null]), 'transaction_id'));
    test('lost-book payment without a loan', 'CK_libsys_transactions_target', fn() => ins('transactions', $tx(['type' => 'LOST_BOOK', 'membership_id' => null]), 'transaction_id'));
    test('lost-book payment with a loan', null, fn() => ins('transactions', $tx(['type' => 'LOST_BOOK', 'membership_id' => null, 'loan_id' => $l1]), 'transaction_id'));
    test('active membership without dates', 'CK_libsys_memberships_dates', fn() => run("UPDATE dbo.libsys_memberships SET status='ACTIVE' WHERE membership_id=?", [$mem]));
    test('membership ends before it starts', 'CK_libsys_memberships_dates', fn() => run("UPDATE dbo.libsys_memberships SET starts_at='2026-12-02', ends_at='2026-12-01' WHERE membership_id=?", [$mem]));

    echo "-- Settings and audit\n";
    $set = fn($k, $v) => fn() => run('UPDATE dbo.libsys_settings SET setting_value=? WHERE setting_key=?', [$v, $k]);
    test('pickup_days = 5', null, $set('pickup_days', '5'));
    foreach (['abc', '-5', '31', '1.5', '', ' '] as $v) { test("pickup_days = '$v'", 'CK_libsys_settings_', $set('pickup_days', $v)); }
    test('pickup_days = NULL', 'CK_libsys_settings_', $set('pickup_days', null));
    test('grace_days = 0', null, $set('grace_days', '0'));
    test('email_enabled = yes', 'CK_libsys_settings_bool', $set('email_enabled', 'yes'));
    test('hr_email = nope', 'CK_libsys_settings_email', $set('hr_email', 'nope'));
    test('library_name empty', 'CK_libsys_settings_required', $set('library_name', ''));
    test('library_rules long text', null, $set('library_rules', str_repeat('long text ', 600)));
    test('last_job_run_at set', null, $set('last_job_run_at', '2026-12-01 01:00:00'));
    test('audit with JSON', null, fn() => ins('audit_logs', ['action' => 'CREATE', 'module' => 'test', 'new_values' => '{"a":1}'], 'log_id'));
    test('audit with bad JSON', 'CK_libsys_audit_logs_json', fn() => ins('audit_logs', ['action' => 'CREATE', 'module' => 'test', 'new_values' => 'x'], 'log_id'));
    test('wrong audit action', 'CK_libsys_audit_logs_action', fn() => ins('audit_logs', ['action' => 'HACK', 'module' => 'test'], 'log_id'));
    test('check done without a date', 'CK_libsys_shelf_checks_finished', fn() => ins('shelf_checks', ['shelf_id' => $shelf, 'checked_by' => $s1, 'status' => 'DONE'], 'check_id'));
} catch (Throwable $e) {
    echo 'STOPPED: ', $e->getMessage(), "\n";
    $fail++;
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
}

echo "passed $pass, failed $fail\n";
echo 'data identical to before: ', snapshot($pdo) === $before ? 'yes' : 'NO', ', open transactions: ', $pdo->query('SELECT @@TRANCOUNT')->fetchColumn(), "\n";

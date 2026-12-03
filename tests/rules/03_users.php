<?php
require __DIR__ . '/../helpers/support.php';
$root = $argv[1];
date_default_timezone_set('Asia/Manila');
foreach (['connection/database', 'services/http', 'services/format', 'services/query', 'services/settings', 'services/audit', 'services/users', 'services/employees', 'services/audit_list'] as $f) { require_once "$root/$f.php"; }
$pdo = db(); $pw = load_config()['seed_password']; $pdo->exec('SET LOCK_TIMEOUT 5000');
$dir = "$root/storage/mail"; $old = glob("$dir/*.txt") ?: [];
$take = function () use ($dir, $old) { $o = []; foreach (array_diff(glob("$dir/*.txt") ?: [], $old) as $f) { $o[] = file_get_contents($f); unlink($f); } return $o; };
$one = fn($s) => $pdo->query($s)->fetchColumn();
$snap = fn() => $pdo->query("SELECT CONCAT((SELECT COUNT(*) FROM dbo.libsys_audit_logs),'/',(SELECT COUNT(*) FROM dbo.libsys_user_tokens),'/',(SELECT CHECKSUM_AGG(BINARY_CHECKSUM(*)) FROM dbo.libsys_users),'/',(SELECT CHECKSUM_AGG(BINARY_CHECKSUM(*)) FROM dbo.libsys_employees))")->fetchColumn();
$u = fn($m) => find_user((string) $one("SELECT public_id FROM dbo.libsys_users WHERE email='$m' AND deleted_at IS NULL"));
$log = fn() => $pdo->query('SELECT TOP 1 user_id, action, module, record_id, old_values o, new_values n FROM dbo.libsys_audit_logs ORDER BY log_id DESC')->fetch();
$age = fn() => $pdo->exec('UPDATE dbo.libsys_user_tokens SET created_at=DATEADD(MINUTE,-3,created_at)');
$undo = function (callable $f) use ($pdo, $take) { $pdo->exec('SAVE TRANSACTION u'); $f(); $pdo->exec('ROLLBACK TRANSACTION u'); $take(); };
$before = $snap();
begin_test($pdo);
try {
    $admin = $u('admin@example.com'); $ben = $u('ben.santos@example.com'); $amy = $u('amy.stone@example.com'); $mia = $u('mia.salazar@example.com');
    $ids = fn($m) => $u($m)['public_id'];
    echo "-- reading\n";
    $l = list_users('', '', '', 1); check('list: 26 in 2 pages', $l['total'] === 26 && $l['pages'] === 2 && count($l['rows']) === 25);
    check('last page, and a page too far', count(list_users('', '', '', 2)['rows']) === 1 && list_users('', '', '', 99)['page'] === 2 && list_users('', '', '', -5)['page'] === 1);
    check('search name, email, number', list_users('ben santos', '', '', 1)['total'] === 1 && list_users('amy.stone@', '', '', 1)['total'] === 1 && list_users('MOCK-0004', '', '', 1)['total'] === 1);
    check('% _ [ and quotes are plain text', array_sum(array_map(fn($s) => list_users($s, '', '', 1)['total'], ['%', '[a-z]', "' OR 1=1--", '\\'])) === 0 && list_users('_', '', '', 1)['total'] === 0);
    check('filters', list_users('', 'LIBRARIAN', '', 1)['total'] === 1 && list_users('', '', 'PENDING', 1)['total'] === 1 && list_users('', 'NOPE', 'NOPE', 1)['total'] === 26);
    check('bad ids', find_user('') === null && find_user("x' OR 1=1") === null && find_user('00000000-0000-0000-0000-000000000000') === null);
    check('history', count(user_loans($ben['user_id'])) === 2 && count(user_penalties($u('mark.reyes@example.com')['user_id'])) === 2 && count(user_payments($amy['user_id'])) === 1);

    echo "-- create\n";
    $new = ['role' => 'MEMBER', 'member_type' => 'EMPLOYEE', 'employee_no' => 'MOCK-0020', 'email' => 'New.One@example.com'];
    check('employee', create_user($admin, $new) === []); $n = $u('new.one@example.com');
    check('pending, name from the list, not ID checked', $n['status'] === 'PENDING' && $n['last_name'] === 'Diaz' && $n['identity_verified_at'] === null, json_encode($n));
    check('logged without email', $log()['action'] === 'CREATE' && $log()['user_id'] === $admin['user_id'] && !str_contains($log()['n'], '@'));
    $m = $take(); preg_match('/token=([0-9a-f]{64})/', $m[0] ?? '', $t); check('gets a link', count($m) === 1 && isset($t[1]));
    check('link sets the password and activates', reset_password($t[1], 'a-fine-password') === null && $u('new.one@example.com')['status'] === 'ACTIVE'); $take();
    check('no consent yet, so the notice is shown first', $one("SELECT privacy_notice_version FROM dbo.libsys_users WHERE email='new.one@example.com'") === null);
    check('staff are ID checked', create_user($admin, ['role' => 'LIBRARIAN', 'employee_no' => 'MOCK-0021', 'email' => 's@example.com'] + $new) === [] && $u('s@example.com')['identity_verified_at'] !== null); $take();
    check('outsider', create_user($admin, ['role' => 'MEMBER', 'member_type' => 'OUTSIDER', 'first_name' => 'Ola', 'last_name' => 'New', 'phone' => '09175551111', 'email' => 'o@example.com']) === [] && $u('o@example.com')['phone'] === '0917-555-1111'); $take();
    check('outsider staff refused', isset(create_user($admin, ['role' => 'ADMIN', 'member_type' => 'OUTSIDER'])['role']));
    check('unknown, inactive, linked employee refused', isset(create_user($admin, ['employee_no' => 'X'] + $new)['employee_no'], create_user($admin, ['employee_no' => 'MOCK-0030'] + $new)['employee_no'], create_user($admin, ['employee_no' => 'MOCK-0006'] + $new)['employee_no']));
    check('bad role, bad email, arrays', create_user($admin, ['role' => 'BOSS'] + $new) !== [] && isset(create_user($admin, ['email' => 'x'] + $new)['email']) && create_user($admin, ['role' => ['ADMIN'], 'member_type' => ['x']]) !== []);
    $undo(function () use ($admin, $new) { check('used email refused', str_contains(create_user($admin, ['employee_no' => 'MOCK-0022', 'email' => 'ben.santos@example.com'] + $new)[''] ?? '', 'already uses')); });
    check('failed creations send nothing', $take() === []);

    echo "-- change\n";
    check('nothing changed, nothing logged', (function () use ($admin, $ben, $one) { $c = $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs'); return update_user($admin, $ben['public_id'], ['email' => $ben['email'], 'role' => 'MEMBER']) === [] && $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs') === $c; })());
    $undo(function () use ($admin, $ben, $u, $log) { check('role', update_user($admin, $ben['public_id'], ['email' => $ben['email'], 'role' => 'LIBRARIAN']) === [] && $u($ben['email'])['role'] === 'LIBRARIAN'); check('role logged', $log()['o'] === '{"role":"MEMBER"}' && $log()['n'] === '{"role":"LIBRARIAN"}', json_encode($log())); });
    check('employee name typed is ignored', update_user($admin, $ben['public_id'], ['email' => $ben['email'], 'role' => 'MEMBER', 'first_name' => 'Hack', 'phone' => '1']) === [] && $u($ben['email'])['first_name'] === 'Ben');
    $undo(function () use ($admin, $amy, $u, $log) { check('outsider name and phone', update_user($admin, $amy['public_id'], ['email' => $amy['email'], 'role' => 'MEMBER', 'first_name' => 'Amie', 'last_name' => 'Stone', 'phone' => '0917 555 2222']) === [] && $u($amy['email'])['first_name'] === 'Amie'); check('phone change logged, number not', str_contains($log()['n'], 'phone_changed') && !str_contains($log()['n'] . $log()['o'], '555'), json_encode($log())); });
    check('outsider cannot become staff', isset(update_user($admin, $amy['public_id'], ['email' => $amy['email'], 'role' => 'ADMIN', 'first_name' => 'A', 'last_name' => 'B', 'phone' => '09175552222'])['role']));
    $undo(function () use ($admin, $ben, $u, $log, $take, $age, $pw, $pdo) {
        send_reset($ben['user_id'], $ben['email'], 'x'); preg_match('/token=([0-9a-f]{64})/', $take()[0], $t);
        check('new email', update_user($admin, $ben['public_id'], ['email' => 'ben.new@example.com', 'role' => 'MEMBER']) === []);
        $b = $u('ben.new@example.com'); check('must be verified again', $b['status'] === 'PENDING' && $b['email_verified_at'] === null);
        check('old links stop, link goes to the new email', token_user($t[1], TOKEN_RESET) === null && str_contains($take()[0] ?? '', 'To: ben.new@example.com'));
        check('logged without emails', str_contains($log()['n'], 'email_changed') && !str_contains($log()['n'] . $log()['o'], '@'));
        $pdo->exec("UPDATE dbo.libsys_user_tokens SET expires_at=DATEADD(HOUR,-1,GETDATE())");
        free_expired_signups('ben.new@example.com', null, null); check('a used account is never freed by a sign-up', $u('ben.new@example.com') !== null);
    });
    $undo(function () use ($admin, $ben) { check('email of someone else refused', str_contains(update_user($admin, $ben['public_id'], ['email' => 'ana.cruz@example.com', 'role' => 'MEMBER'])[''] ?? '', 'already uses')); });
    foreach (['update' => fn() => update_user($admin, $admin['public_id'], ['email' => 'x@example.com', 'role' => 'MEMBER']), 'deactivate' => fn() => set_user_active($admin, $admin['public_id'], false), 'delete' => fn() => delete_user($admin, $admin['public_id']), 'reset' => fn() => send_user_reset($admin, $admin['public_id'])] as $n => $f) { check("own account: $n refused", $f() === OWN_ACCOUNT); }
    check('a non-admin is refused in the rules too', set_user_active($ben, $amy['public_id'], false) === NOT_ADMIN_NOW);
    check('unknown account', set_user_active($admin, 'nope', false) === USER_GONE);

    echo "-- status, reset, delete\n";
    $undo(function () use ($admin, $ben, $u, $log, $pw) { check('deactivate', set_user_active($admin, $ben['public_id'], false) === [] && $u($ben['email'])['status'] === 'INACTIVE' && $log()['n'] === '{"status":"INACTIVE"}'); check('cannot log in', attempt_login($ben['email'], $pw)['result'] === 'INACTIVE'); check('no reset while inactive', send_user_reset($admin, $ben['public_id']) !== []); check('activate', set_user_active($admin, $ben['public_id'], true) === [] && $u($ben['email'])['status'] === 'ACTIVE'); });
    $undo(function () use ($admin, $mia, $u) { set_user_active($admin, $mia['public_id'], false); set_user_active($admin, $mia['public_id'], true); check('activating never skips the email check', $u($mia['email'])['status'] === 'PENDING'); });
    $undo(function () use ($admin, $ben, $take, $log) { check('reset link', send_user_reset($admin, $ben['public_id']) === [] && count($take()) === 1 && str_contains($log()['n'], 'reset link sent')); check('again right away refused', send_user_reset($admin, $ben['public_id']) !== []); });
    check('open borrowing cannot be deleted', str_contains(delete_user($admin, $ben['public_id'])[''], 'open borrowing'));
    foreach (['mark.reyes' => 'suspension', 'gina.flores' => 'replacement', 'jon.navarro' => 'HR referral', 'hugo.castro' => 'request pause', 'gail.brooks' => 'cancelled membership'] as $n => $why) { check("$why cannot be deleted", str_contains(delete_user($admin, $ids("$n@example.com"))[''] ?? '', 'active penalty')); }
    $undo(function () use ($admin, $ids, $u, $log, $pw, $pdo) {
        check('clean account deleted', delete_user($admin, $ids('kaye.torres@example.com')) === [] && $u('kaye.torres@example.com') === null && $log()['action'] === 'DELETE');
        check('cannot log in, number is free', attempt_login('kaye.torres@example.com', $pw)['result'] === 'WRONG' && create_user($admin, ['role' => 'MEMBER', 'member_type' => 'EMPLOYEE', 'employee_no' => 'MOCK-0015', 'email' => 'kaye.torres@example.com']) === []);
        check('restore refused: the email belongs to a new account now', str_contains(restore_user($admin, (string) $pdo->query("SELECT public_id FROM dbo.libsys_users WHERE email = 'kaye.torres@example.com' AND deleted_at IS NOT NULL")->fetchColumn())[''] ?? '', 'Another account'));
    });
    $undo(function () use ($admin, $ids, $u, $log, $pdo) {
        $kaye = $ids('kaye.torres@example.com');
        delete_user($admin, $kaye);
        check('archived: listed on its own tab only', list_users('kaye', '', '', 1, true)['total'] === 1 && list_users('kaye', '', '', 1)['total'] === 0);
        check('restore: back, deactivated, written down', restore_user($admin, $kaye) === [] && $u('kaye.torres@example.com')['status'] === 'INACTIVE' && $log()['n'] === '{"archived":false,"status":"INACTIVE"}' && list_users('kaye', '', '', 1, true)['total'] === 0);
        check('restore twice, rubbish id: refused', restore_user($admin, $kaye) !== [] && restore_user($admin, 'x') === USER_GONE);
        delete_user($admin, $kaye);
        $pdo->exec("UPDATE dbo.libsys_users SET anonymized_at = GETDATE() WHERE public_id = '$kaye'");
        check('anonymized: refused', str_contains(restore_user($admin, $kaye)[''] ?? '', 'anonymized'));
    });

    echo "-- employees\n";
    $e = ['employee_no' => 'MOCK-0031', 'first_name' => 'Test', 'last_name' => 'Person', 'department_id' => (string) array_key_first(department_options()), 'is_active' => '1'];
    check('list and search', list_employees('', 1)['total'] === 30 && list_employees('reyes', 1)['total'] === 1 && count(department_options()) === 8);
    check('add', save_employee($admin, null, $e) === [] && find_employee('MOCK-0031')['is_active'] === 1 && $log()['module'] === 'employees');
    $undo(function () use ($admin, $e) { check('used number refused', isset(save_employee($admin, null, ['employee_no' => 'MOCK-0001'] + $e)['employee_no'])); });
    check('empty form', count(save_employee($admin, null, [])) === 4 && isset(save_employee($admin, null, ['department_id' => '999999'] + $e)['department_id'], save_employee($admin, null, ['department_id' => ['1']] + $e)['department_id']));
    $b = find_employee('MOCK-0006'); $same = ['employee_no' => 'MOCK-0006', 'first_name' => 'Benjamin', 'last_name' => 'Santos', 'department_id' => (string) $b['department_id'], 'is_active' => '1'];
    check('new name also on the account', save_employee($admin, 'MOCK-0006', $same) === [] && $u($ben['email'])['first_name'] === 'Benjamin' && $log()['o'] === '{"first_name":"Ben"}', json_encode($log()));
    unset($same['is_active']); check('deactivate', save_employee($admin, 'MOCK-0006', $same) === [] && find_employee('MOCK-0006')['is_active'] === 0);
    check('own employee row refused', save_employee($admin, 'MOCK-0001', ['employee_no' => 'MOCK-0001'] + $e) === OWN_ACCOUNT);
    check('unknown employee', save_employee($admin, 'NOPE', $e) !== []); check('non-admin refused', save_employee($ben, null, ['employee_no' => 'MOCK-0032'] + $e) === NOT_ADMIN_NOW);

    echo "-- audit list\n";
    $f = ['action' => '', 'module' => '', 'who' => '', 'record' => '', 'from' => '', 'to' => ''];
    $all = list_audit_logs($f, 1)['total']; check('all rows', $all === (int) $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs'));
    check('filters', list_audit_logs(['action' => 'VOID'] + $f, 1)['total'] === 1 && list_audit_logs(['action' => "x' OR 1=1--"] + $f, 1)['total'] === 0 && list_audit_logs(['who' => '%'] + $f, 1)['total'] === 0 && list_audit_logs(['who' => 'lia lib'] + $f, 1)['total'] > 10);
    $today = date('Y-m-d'); $a = list_audit_logs(['from' => $today] + $f, 1)['total']; $b = list_audit_logs(['to' => date('Y-m-d', strtotime('-1 day'))] + $f, 1)['total'];
    check('dates split the list with nothing lost', $a > 0 && $b > 0 && $a + $b === $all, "$a+$b vs $all"); check('whole last day counted', list_audit_logs(['from' => $today, 'to' => $today] + $f, 1)['total'] === $a);
    check('bad dates ignored', filter_date('2026-02-30') === '' && filter_date("x'") === '' && filter_date('0000-01-01') === '' && filter_date('2026-12-01') === '2026-12-01');
    check('dropdowns', isset(audit_options('action')['LOGIN_FAILED'], audit_options('module')['users']));
} catch (Throwable $e) { check('no crash', false, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } $take(); }
echo "passed $ok, failed $bad; tables same as before: ", $snap() === $before ? 'yes' : 'NO', "\n";

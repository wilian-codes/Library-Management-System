<?php
require __DIR__ . '/../helpers/support.php';
// Login rules on the real tables, in a transaction that is always undone. Never prints the password.
$root = $argv[1];
date_default_timezone_set('Asia/Manila');
foreach (['connection/database', 'services/settings', 'services/audit', 'services/login'] as $f) { require "$root/$f.php"; }
$pdo = db(); $pw = load_config()['seed_password'];
$pdo->exec('SET LOCK_TIMEOUT 5000');
$snap = fn() => $pdo->query("SELECT CONCAT((SELECT COUNT(*) FROM dbo.libsys_audit_logs),'/',(SELECT CHECKSUM_AGG(BINARY_CHECKSUM(*)) FROM dbo.libsys_users))")->fetchColumn();
$u = fn($m) => $pdo->query("SELECT user_id, failed_login_count f, locked_until l, last_login_at a FROM dbo.libsys_users WHERE email='$m'")->fetch();
$last = fn() => $pdo->query('SELECT TOP 1 action, user_id, new_values FROM dbo.libsys_audit_logs ORDER BY log_id DESC')->fetch();
$before = $snap();
begin_test($pdo);
try {
    $b = 'ben.santos@example.com'; $id = $u($b)['user_id'];
    check('right password', attempt_login($b, $pw) === ['result' => 'OK', 'user_id' => $id]);
    check('login logged', $last()['action'] === 'LOGIN' && $last()['user_id'] === $id);
    check('last login saved', $u($b)['a'] !== null);
    check('email in capitals works', attempt_login(strtoupper($b), $pw)['result'] === 'OK');
    check('wrong password', attempt_login($b, 'x')['result'] === 'WRONG' && $u($b)['f'] === 1);
    check('failure logged, no email or password in it', $last()['action'] === 'LOGIN_FAILED' && $last()['new_values'] === '{"reason":"wrong password"}', json_encode($last()));
    check('right password clears the count', attempt_login($b, $pw)['result'] === 'OK' && $u($b)['f'] === 0);
    for ($i = 1; $i <= 4; $i++) { attempt_login($b, 'x'); }
    check('4 wrong: not locked', $u($b)['l'] === null && $u($b)['f'] === 4);
    check('5th try right still works', attempt_login($b, $pw)['result'] === 'OK' && $u($b)['l'] === null);
    for ($i = 1; $i <= 5; $i++) { attempt_login($b, 'x'); }
    $mins = (strtotime($u($b)['l']) - time()) / 60;
    check('5 wrong: locked about 15 minutes', $mins > 14 && $mins < 15.2, (string) $mins);
    check('right password refused while locked', attempt_login($b, $pw)['result'] === 'WRONG');
    check('locked logged', str_contains($last()['new_values'], 'locked'));
    $lock = $u($b)['l']; attempt_login($b, 'x');
    check('tries while locked do not extend it', $u($b)['l'] === $lock);
    $pdo->exec("UPDATE dbo.libsys_users SET locked_until=DATEADD(MINUTE,-1,GETDATE()) WHERE user_id=$id");
    check('wrong after the lock ended counts from 1', attempt_login($b, 'x')['result'] === 'WRONG' && $u($b)['f'] === 1);
    check('works after the lock ended', attempt_login($b, $pw)['result'] === 'OK');
    check('unknown email', attempt_login('nobody@example.com', $pw) === ['result' => 'WRONG', 'user_id' => null] && $last()['user_id'] === null);
    check('SQL in email', attempt_login("' OR 1=1 --", $pw)['result'] === 'WRONG');
    check('NUL byte in password', attempt_login($b, "a\0b")['result'] === 'WRONG');
    check('unverified, right password', attempt_login('mia.salazar@example.com', $pw)['result'] === 'PENDING');
    check('unverified, wrong password tells nothing', attempt_login('mia.salazar@example.com', 'x')['result'] === 'WRONG');
    $pdo->exec("UPDATE dbo.libsys_users SET status='INACTIVE' WHERE user_id=$id");
    check('inactive', attempt_login($b, $pw)['result'] === 'INACTIVE');
    $pdo->exec("UPDATE dbo.libsys_users SET deleted_at=GETDATE() WHERE user_id=$id");
    check('deleted account', attempt_login($b, $pw)['result'] === 'WRONG');
    audit_log($id, 'UPDATE', 'users', $id, ['email' => 'a@b.c', 'phone' => '1', 'password_hash' => 'h', 'status' => 'ACTIVE'], ['token' => 't', 'name' => 'Zoë']);
    $a = $pdo->query('SELECT TOP 1 old_values o, new_values n FROM dbo.libsys_audit_logs ORDER BY log_id DESC')->fetch();
    check('audit hides private values', $a['o'] === '{"status":"ACTIVE"}' && $a['n'] === '{"name":"Zoë"}', json_encode($a));
    $_SERVER['HTTP_USER_AGENT'] = str_repeat('é', 600) . "\xff";
    audit_log($id, 'UPDATE', 'users', $id);
    check('long, badly encoded browser name', true);
    accept_privacy_notice($id, '0.9');
    check('notice accepted and logged', str_contains($last()['new_values'], '1.0'));
    $t = []; foreach (['nobody@example.com', 'carla.lim@example.com'] as $m) { $s = hrtime(true); for ($i = 0; $i < 4; $i++) { attempt_login($m, 'x'); } $t[] = round((hrtime(true) - $s) / 4e6); }
    check("similar time, unknown {$t[0]} ms, known {$t[1]} ms", abs($t[0] - $t[1]) < 40);
} catch (Throwable $e) { check('no crash', false, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
echo "passed $ok, failed $bad; tables same as before: ", $snap() === $before ? 'yes' : 'NO', "\n";

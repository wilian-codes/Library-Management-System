<?php
require __DIR__ . '/../helpers/support.php';
// Account rules on the real tables, always undone. Emails written by the test are deleted.
$root = $argv[1];
date_default_timezone_set('Asia/Manila');
foreach (['connection/database', 'services/http', 'services/settings', 'services/audit', 'services/accounts'] as $f) { require_once "$root/$f.php"; }
$pdo = db(); $pw = load_config()['seed_password']; $pdo->exec('SET LOCK_TIMEOUT 5000');
$dir = "$root/storage/mail"; $old = glob("$dir/*.txt") ?: [];
$mails = function () use ($dir, $old) { $l = array_values(array_diff(glob("$dir/*.txt") ?: [], $old)); usort($l, fn($a, $b) => filemtime($a) <=> filemtime($b)); return $l; };
$take = function () use ($mails) { $out = []; foreach ($mails() as $f) { $out[] = file_get_contents($f); unlink($f); } return $out; };
$tok = fn($m) => preg_match('/token=([0-9a-f]{64})/', $m, $x) ? $x[1] : '';
$code = fn($m) => preg_match('/^(\d{6})\r?$/m', $m, $x) ? $x[1] : '';   // the code alone on its line
$one = fn($s) => $pdo->query($s)->fetchColumn();
$snap = fn() => $pdo->query("SELECT CONCAT((SELECT COUNT(*) FROM dbo.libsys_audit_logs),'/',(SELECT COUNT(*) FROM dbo.libsys_user_tokens),'/',(SELECT CHECKSUM_AGG(BINARY_CHECKSUM(*)) FROM dbo.libsys_users))")->fetchColumn();
$age = fn() => $pdo->exec("UPDATE dbo.libsys_user_tokens SET created_at=DATEADD(MINUTE,-3,created_at)");
$emp = fn($x = []) => $x + ['employee_no' => 'MOCK-0019', 'first_name' => 'Olive', 'last_name' => 'perez', 'email' => 'new.emp@example.com'];
$out = fn($x = []) => $x + ['first_name' => 'Zoë', 'last_name' => "O'Neil", 'email' => 'new.out@example.com', 'phone' => '0917 555 0000'];
$good = ['password' => 'a-fine-password', 'password_repeat' => 'a-fine-password', 'consent' => '1'];
$before = $snap();
begin_test($pdo);
try {
    echo "-- form checks\n";
    $err = fn($t, $x) => array_keys(check_signup($t, $x)[1]);
    check('good employee form', $err('EMPLOYEE', $emp() + $good) === [], implode(',', $err('EMPLOYEE', $emp() + $good)));
    check('good outsider form', $err('OUTSIDER', $out() + $good) === []);
    check('empty form', count($err('EMPLOYEE', [])) === 6 && count($err('OUTSIDER', [])) === 6);
    check('arrays instead of text', count($err('OUTSIDER', array_map(fn($v) => [$v], $out() + $good))) === 6);
    foreach (['short' => '1234567', 'too long' => str_repeat('a', 73), 'zero byte' => "abcdefgh\0i"] as $n => $p) { check("password $n", $err('OUTSIDER', ['password' => $p, 'password_repeat' => $p] + $out() + $good) === ['password']); }
    check('passwords differ', $err('OUTSIDER', ['password_repeat' => 'other-password'] + $out() + $good) === ['password']);
    check('no consent', $err('OUTSIDER', ['consent' => ''] + $out() + $good) === ['consent']);
    check('bad email', $err('OUTSIDER', $out(['email' => "a@b\r\nBcc: x@y.z"]) + $good) === ['email']);
    foreach (['+63 917 555 0000', '09175550000', '0917-555-0000', '639175550000'] as $p) { check("phone $p", normal_phone($p) === '0917-555-0000', (string) normal_phone($p)); }
    check('landline kept', normal_phone('(02) 8123-4567') === '0281234567'); check('not a phone', normal_phone('hello') === null && normal_phone('123') === null);
    check('spaces and control characters cleaned', clean_text("  A\t\x07 B  ") === 'A B', clean_text("  A\t\x07 B  "));

    echo "-- employee sign-up\n";
    check('creates it, capitals ignored in last name', sign_up('EMPLOYEE', $emp(), 'a-fine-password') === null);
    $r = $pdo->query("SELECT u.*, r.name role, t.name type FROM dbo.libsys_users u JOIN dbo.libsys_roles r ON r.role_id=u.role_id JOIN dbo.libsys_member_types t ON t.member_type_id=u.member_type_id WHERE email='new.emp@example.com'")->fetch();
    $id = (int) $r['user_id'];
    check('pending employee member, name from the list', [$r['status'], $r['role'], $r['type'], $r['last_name'], $r['phone'], $r['identity_verified_at']] === ['PENDING', 'MEMBER', 'EMPLOYEE', 'Perez', null, null], json_encode($r));
    check('consent saved', $r['privacy_consent_at'] !== null && $r['privacy_notice_version'] === '1.0');
    check('sign-up logged without email', $one("SELECT TOP 1 new_values FROM dbo.libsys_audit_logs WHERE user_id=$id AND action='CREATE'") === '{"status":"PENDING","member_type":"EMPLOYEE"}');
    $m = $take(); $c = $code($m[0] ?? '');
    check('one email with a 6-digit code, no link', count($m) === 1 && $c !== '' && str_contains($m[0], 'To: new.emp@example.com') && !str_contains($m[0], 'verify_email.php'), json_encode($m));
    check('only a keyed hash is stored', $one("SELECT token_hash FROM dbo.libsys_user_tokens WHERE user_id=$id") === code_hash($c) && code_hash($c) !== hash('sha256', $c));
    check('code lasts 15 minutes', abs((strtotime($one("SELECT expires_at FROM dbo.libsys_user_tokens WHERE user_id=$id")) - time()) / 60 - 15) < 1);
    foreach (['unknown number' => $emp(['employee_no' => 'MOCK-9999', 'email' => 'a1@example.com']), 'wrong last name' => $emp(['employee_no' => 'MOCK-0020', 'last_name' => 'Nope', 'email' => 'a2@example.com']), 'inactive employee' => $emp(['employee_no' => 'MOCK-0030', 'last_name' => 'Rivera', 'email' => 'a3@example.com']), 'already linked' => $emp(['employee_no' => 'MOCK-0006', 'last_name' => 'Santos', 'email' => 'a4@example.com'])] as $n => $x) { check("refused: $n", sign_up('EMPLOYEE', $x, 'a-fine-password') === ASK_AT_DESK); }
    check('refused sign-ups send nothing', $take() === []);

    echo "-- verification\n";
    check('login before verifying', attempt_login('new.emp@example.com', 'a-fine-password') === ['result' => 'PENDING', 'user_id' => $id]);
    $mail = 'new.emp@example.com'; $other = fn($x) => sprintf('%06d', ((int) $x + 1) % 1000000);
    send_verification($id, $mail); check('second code right away is not sent', $take() === []);
    check('wrong code does not verify', verify_email($mail, $other($c)) === CODE_WRONG && $one("SELECT status FROM dbo.libsys_users WHERE user_id=$id") === 'PENDING');
    check('the wrong try is counted', (int) $one("SELECT attempts FROM dbo.libsys_user_tokens WHERE user_id=$id AND used_at IS NULL") === 1);
    check('not 6 digits: asked again, not counted', verify_email($mail, '12345') === 'Enter the 6 digits from the email.' && verify_email($mail, ['x']) !== null && (int) $one("SELECT attempts FROM dbo.libsys_user_tokens WHERE user_id=$id AND used_at IS NULL") === 1);
    check('the code works for its own email only, same message', verify_email('ben.santos@example.com', $c) === CODE_WRONG && verify_email('nobody@example.com', $c) === CODE_WRONG);
    check('a code is never a reset link', token_user($c, TOKEN_RESET) === null && token_user($c, TOKEN_VERIFY) === null);
    $age(); send_verification($id, $mail); $c2 = $code($take()[0] ?? ''); $t2 = $c2;
    check('a new code cancels the old one', $c2 !== '' && (int) $one("SELECT COUNT(*) FROM dbo.libsys_user_tokens WHERE user_id=$id AND used_at IS NULL") === 1 && ($c === $c2 || verify_email($mail, $c) === CODE_WRONG));
    $pdo->exec('SAVE TRANSACTION s1'); $pdo->exec("UPDATE dbo.libsys_user_tokens SET expires_at=DATEADD(SECOND,-1,GETDATE()) WHERE user_id=$id"); check('expired code', verify_email($mail, $c2) === CODE_WRONG); $pdo->exec('ROLLBACK TRANSACTION s1');
    $pdo->exec('SAVE TRANSACTION s2'); for ($i = 0; $i < 5; $i++) { verify_email($mail, $other($c2)); } check('the code stops after 5 wrong tries', verify_email($mail, $c2) === CODE_WRONG); $pdo->exec('ROLLBACK TRANSACTION s2');
    check('verifies, spaces in the code are fine', verify_email($mail, substr($c2, 0, 3) . ' ' . substr($c2, 3)) === null && $one("SELECT status FROM dbo.libsys_users WHERE user_id=$id") === 'ACTIVE');
    check('code works once', verify_email($mail, $c2) !== null);
    check('can log in now', attempt_login('new.emp@example.com', 'a-fine-password')['result'] === 'OK');

    echo "-- outsider sign-up\n";
    check('creates it', sign_up('OUTSIDER', $out(), 'a-fine-password') === null);
    $r = $pdo->query("SELECT first_name, last_name, phone, employee_id FROM dbo.libsys_users WHERE email='new.out@example.com'")->fetch();
    check('values saved', array_values($r) === ['Zoë', "O'Neil", '0917-555-0000', null], json_encode($r)); $take();
    check('same phone, written differently', sign_up('OUTSIDER', $out(['email' => 'b1@example.com', 'phone' => '+639175550000']), 'x-fine-password') === ASK_AT_DESK);
    check('phone of a mock outsider', sign_up('OUTSIDER', $out(['email' => 'b2@example.com', 'phone' => '0900 000 0001']), 'x-fine-password') === ASK_AT_DESK);
    $take(); $n = $one('SELECT COUNT(*) FROM dbo.libsys_users');
    check('email of an active account looks the same', sign_up('OUTSIDER', $out(['email' => 'BEN.SANTOS@example.com', 'phone' => '0917 555 0009']), 'x-fine-password') === null && $one('SELECT COUNT(*) FROM dbo.libsys_users') === $n);
    $m = $take(); check('its owner is told', count($m) === 1 && str_contains($m[0], 'already have an account') && str_contains($m[0], 'reset_password.php'), json_encode($m));
    check('email of a waiting account sends a new code', (function () use ($age, $out, $take, $code) { $age(); return sign_up('OUTSIDER', $out(['phone' => '0917 555 0008']), 'x-fine-password') === null && $code($take()[0] ?? '') !== ''; })());
    check('and keeps its first password', attempt_login('new.out@example.com', 'a-fine-password')['result'] === 'PENDING' && attempt_login('new.out@example.com', 'x-fine-password')['result'] === 'WRONG');

    echo "-- never verified\n";
    $pdo->exec("UPDATE dbo.libsys_users SET created_at=DATEADD(HOUR,-25,GETDATE()) WHERE email='new.out@example.com'");
    check('not freed while a code still works', sign_up('OUTSIDER', $out(['email' => 'c1@example.com']), 'x-fine-password') === ASK_AT_DESK);
    $pdo->exec("UPDATE t SET expires_at=DATEADD(HOUR,-1,GETDATE()) FROM dbo.libsys_user_tokens t JOIN dbo.libsys_users u ON u.user_id=t.user_id WHERE u.email='new.out@example.com'");
    check('freed after the code expired', sign_up('OUTSIDER', $out(['email' => 'c1@example.com']), 'x-fine-password') === null && $one("SELECT COUNT(*) FROM dbo.libsys_users WHERE email='new.out@example.com' AND deleted_at IS NULL") == 0);
    check('freeing is logged', str_contains((string) $one("SELECT TOP 1 new_values FROM dbo.libsys_audit_logs WHERE action='DELETE' ORDER BY log_id DESC"), 'never verified'));
    $pdo->exec("UPDATE dbo.libsys_users SET status='PENDING', email_verified_at=NULL, created_at=DATEADD(HOUR,-25,GETDATE()) WHERE email='carla.lim@example.com'");
    $pdo->exec("UPDATE dbo.libsys_users SET status='PENDING' WHERE email='ben.santos@example.com'");
    free_expired_signups('ben.santos@example.com', null, null); check('a once verified account is never freed', $one("SELECT deleted_at FROM dbo.libsys_users WHERE email='ben.santos@example.com'") === null);
    $pdo->exec("UPDATE dbo.libsys_users SET status='ACTIVE' WHERE email='ben.santos@example.com'"); $take();

    echo "-- password reset\n";
    foreach (['nobody@example.com', "x' OR 1=1--"] as $x) { request_reset($x); } check('unknown email sends nothing', $take() === []);
    $dino = 'dino.garcia@example.com'; $did = (int) $one("SELECT user_id FROM dbo.libsys_users WHERE email='$dino'");
    for ($i = 0; $i < 5; $i++) { attempt_login($dino, 'x'); }
    request_reset('DINO.garcia@example.com'); $m = $take(); $t = $tok($m[0] ?? '');
    check('link sent to the saved address', count($m) === 1 && str_contains($m[0], "To: $dino"), json_encode($m));
    request_reset($dino); check('second request right away sends nothing', $take() === []);
    check('link lasts 30 minutes', abs((strtotime($one("SELECT TOP 1 expires_at FROM dbo.libsys_user_tokens WHERE user_id=$did ORDER BY token_id DESC")) - time()) / 60 - 30) < 1);
    check('verify token kind cannot reset', reset_password($t2, 'brand-new-password') !== null);
    check('resets', reset_password($t, 'brand-new-password') === null);
    check('told by email', str_contains($take()[0] ?? '', 'password was changed'));
    check('lock removed, new password works, old does not', attempt_login($dino, 'brand-new-password')['result'] === 'OK' && attempt_login($dino, $pw)['result'] === 'WRONG');
    check('link works once', reset_password($t, 'another-password') !== null);
    check('reset logged without the password', $one("SELECT TOP 1 new_values FROM dbo.libsys_audit_logs WHERE user_id=$did AND action='UPDATE' ORDER BY log_id DESC") === '{"reason":"password reset"}');
    request_reset('mia.salazar@example.com'); $t = $tok($take()[0] ?? '');
    check('reset also verifies a waiting account', reset_password($t, 'brand-new-password') === null && $one("SELECT CONCAT(status, CASE WHEN email_verified_at IS NULL THEN '-' ELSE '+' END) FROM dbo.libsys_users WHERE email='mia.salazar@example.com'") === 'ACTIVE+'); $take();
    $pdo->exec("UPDATE dbo.libsys_users SET status='INACTIVE' WHERE email='gina.flores@example.com'"); request_reset('gina.flores@example.com'); check('inactive account gets nothing', $take() === []);
    request_reset('felix.tan@example.com'); $t = $tok($take()[0] ?? ''); $pdo->exec("UPDATE dbo.libsys_users SET status='INACTIVE' WHERE email='felix.tan@example.com'");
    check('a reset link cannot reopen an inactive account', reset_password($t, 'brand-new-password') !== null && $one("SELECT status FROM dbo.libsys_users WHERE email='felix.tan@example.com'") === 'INACTIVE'); $take();
} catch (Throwable $e) { check('no crash', false, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } $take(); }
echo "passed $ok, failed $bad; tables same as before: ", $snap() === $before ? 'yes' : 'NO', '; test emails left: ', count($mails()), "\n";

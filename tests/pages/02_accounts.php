<?php
require __DIR__ . '/../helpers/client.php';
$dir = $argv[1] . '/storage/mail'; $oldMail = glob("$dir/*.txt") ?: [];
$take = function () use ($dir, $oldMail) { usleep(600000); $o = []; foreach (array_diff(glob("$dir/*.txt") ?: [], $oldMail) as $f) { $o[] = file_get_contents($f); unlink($f); } return $o; };
$T = str_repeat('ab', 32); $H = hash('sha256', $T);
$sql = fn($mail, $p, $exp = 30) => "X-Test-Sql: INSERT INTO dbo.libsys_user_tokens (user_id,purpose,token_hash,expires_at) SELECT user_id,'$p','$H',DATEADD(MINUTE,$exp,GETDATE()) FROM dbo.libsys_users WHERE email='$mail'";
$form = ['employee_no' => 'MOCK-0019', 'first_name' => 'Olive', 'last_name' => 'Perez', 'email' => 'new.emp@example.com', 'password' => 'a-fine-password', 'password_repeat' => 'a-fine-password', 'consent' => '1'];
$send = function ($path, $data, $headers = [], $get = null) { $j = ''; $p = http($get ?? $path, null, $j, $headers); return http($path, $data + ['csrf_token' => token($p['body'])], $j, $headers); };
foreach (['auth/signup.php' => 'Employee number', 'auth/signup.php?type=outsider' => 'Phone number', 'auth/signup.php?type[]=x' => 'Sign up', 'auth/forgot_password.php' => 'Send the link'] as $p => $t) { $j = ''; $r = http($p, null, $j); check("page $p", $r['code'] === 200 && str_contains($r['body'], $t) && !preg_match('/Warning:|Notice:|Fatal/', $r['body']), $r['code'] . substr($r['body'], 0, 300)); }
$codePage = fn($r) => $r['code'] === 303 && str_ends_with($r['to'], 'auth/verify_email.php?sent=1');
$r = $send('auth/signup.php?type=employee', $form); check('sign-up opens the code page', $codePage($r), $r['code'] . substr(strip_tags($r['body']), 0, 400));
$m = $take(); check('the email has a 6-digit code and no link', count($m) === 1 && preg_match('/^\d{6}\r?$/m', $m[0]) === 1 && !str_contains($m[0], 'token='), json_encode($m));
$r = $send('auth/signup.php?type=employee', $form, ['Host: evil.example.net']); $m = $take(); check('faked host does not get into the link', count($m) === 1 && !str_contains($m[0], 'evil'), json_encode($m));
$r = $send('auth/signup.php?type=outsider', ['phone' => '0917 555 0000', 'email' => 'ben.santos@example.com'] + $form); check('known email opens the same page', $codePage($r)); $take();
$r = $send('auth/signup.php?type=employee', ['last_name' => 'Nope'] + $form); check('no match says ask at the desk', str_contains($r['body'], 'Ask at the library desk'));
$r = $send('auth/signup.php?type=employee', ['first_name' => '"><b>x', 'password_repeat' => 'z'] + $form); check('errors shown, input escaped and kept, password not', str_contains($r['body'], 'not the same') && !str_contains($r['body'], '<b>x') && str_contains($r['body'], 'MOCK-0019') && !str_contains($r['body'], 'a-fine-password'));
$j = ''; $r = http('auth/signup.php', $form, $j); check('sign-up without token refused', str_contains($r['body'], 'page expired') && $take() === []);
$r = $send('auth/forgot_password.php', ['email' => 'dino.garcia@example.com']); $a = preg_replace('/value="[0-9a-f]{64}"/', '', $r['body']); check('forgot: sends', count($take()) === 1);
$r = $send('auth/forgot_password.php', ['email' => 'nobody@example.com']); check('forgot: same page for unknown email', preg_replace('/value="[0-9a-f]{64}"/', '', $r['body']) === $a && $take() === []);
// Email codes: the test knows the code 123456 because it stores its keyed hash itself (each request is undone).
require_once $argv[1] . '/services/tokens.php';
$code = ["X-Test-Sql: INSERT INTO dbo.libsys_user_tokens (user_id,purpose,token_hash,expires_at) SELECT user_id,'VERIFY_EMAIL','" . code_hash('123456') . "',DATEADD(MINUTE,15,GETDATE()) FROM dbo.libsys_users WHERE email='mia.salazar@example.com'"];
[$r, $j] = login('mia.salazar@example.com'); check('waiting account: login sends a code and opens the code page', $codePage($r) && count($take()) === 1, $r['code']);
$x = $j; $p = http('auth/verify_email.php?sent=1', null, $x); check('code page shows the email, asks no password', $p['code'] === 200 && str_contains($p['body'], 'mia.salazar@example.com') && str_contains($p['body'], 'one-time-code') && !str_contains($p['body'], 'type="password"'));
$v = fn($data, $headers = []) => http('auth/verify_email.php', $data + ['csrf_token' => token($p['body'])], $j, $headers);
$r = $v(['action' => 'verify', 'code' => '111111'], $code); check('wrong code', $r['code'] === 200 && str_contains($r['body'], 'That code is wrong or expired'));
$r = $v(['action' => 'verify', 'code' => ['x']], $code); check('code sent as an array', $r['code'] === 200 && str_contains($r['body'], 'Enter the 6 digits'));
$r = $v(['action' => 'resend']); check('send a new code', $r['code'] === 200 && str_contains($r['body'], 'a new one is on its way') && count($take()) === 1);
$r = $v(['action' => 'verify', 'code' => '123 456'], $code); check('right code verifies', $r['code'] === 303 && str_ends_with($r['to'], 'login.php?verified=1'), $r['code'] . substr(strip_tags($r['body']), 0, 300));
$k = ''; $p = http('auth/verify_email.php?token=' . $T, null, $k); check('an old link or no sign-up: asks the email too', $p['code'] === 200 && str_contains($p['body'], 'name="email"') && str_contains($p['body'], 'we send a new one'));
$r = http('auth/verify_email.php', ['action' => 'verify', 'email' => 'ben.santos@example.com', 'code' => '123456', 'csrf_token' => token($p['body'])], $k, $code); check('an active account: the same wrong-code message', str_contains($r['body'], 'That code is wrong or expired'));
$r = http('auth/verify_email.php', ['action' => 'resend', 'csrf_token' => token($p['body'])], $k); check('resend without a sign-up: same words, nothing sent', str_contains($r['body'], 'a new one is on its way') && $take() === []);
$h = [$sql('dino.garcia@example.com', 'RESET_PASSWORD')];
$r = $send('auth/reset_password.php', ['token' => $T, 'password' => 'brand-new-password', 'password_repeat' => 'brand-new-password'], $h, "auth/reset_password.php?token=$T"); check('reset works', $r['code'] === 303 && str_ends_with($r['to'], 'login.php?reset=1'), $r['code'] . substr(strip_tags($r['body']), 0, 300)); $take();
$r = $send('auth/reset_password.php', ['token' => $T, 'password' => 'short', 'password_repeat' => 'short'], $h, "auth/reset_password.php?token=$T"); check('reset with a short password', $r['code'] === 200 && str_contains($r['body'], 'Use at least 8'));
$h = [$sql('dino.garcia@example.com', 'RESET_PASSWORD', -1)]; $j = ''; $r = http("auth/reset_password.php?token=$T", null, $j, $h); check('expired reset link', str_contains($r['body'], 'wrong, used or expired'));
foreach (['verified' => 'email is verified', 'reset' => 'password was changed', 'expired' => 'left open'] as $q => $t) { $j = ''; $r = http("auth/login.php?$q=1", null, $j); check("login message $q", str_contains($r['body'], $t)); }

[$r, $j] = login('ben.santos@example.com'); $x = $j;
$r = http('pages/dashboard.php', null, $x, ["X-Test-Sql: UPDATE dbo.libsys_users SET password_hash='changed' WHERE email='ben.santos@example.com'"]); check('changed password logs out other sessions', $r['code'] === 303 && str_ends_with($r['to'], 'auth/login.php'), $r['code']);
foreach (['auth/signup.php', 'auth/login.php'] as $p) { $x = $j; $r = http($p, null, $x); check("$p skips when logged in", $r['code'] === 303); }
$take(); echo "passed $ok, failed $bad\n";

<?php
require __DIR__ . '/../helpers/client.php';
$dir = $argv[1] . '/storage/mail'; $oldMail = glob("$dir/*.txt") ?: [];
$take = function () use ($dir, $oldMail) { usleep(600000); $o = []; foreach (array_diff(glob("$dir/*.txt") ?: [], $oldMail) as $f) { $o[] = file_get_contents($f); unlink($f); } return $o; };
$T = str_repeat('ab', 32); $H = hash('sha256', $T);
$sql = fn($mail, $p, $exp = 30) => "X-Test-Sql: INSERT INTO dbo.libsys_user_tokens (user_id,purpose,token_hash,expires_at) SELECT user_id,'$p','$H',DATEADD(MINUTE,$exp,GETDATE()) FROM dbo.libsys_users WHERE email='$mail'";
$form = ['employee_no' => 'MOCK-0019', 'first_name' => 'Olive', 'last_name' => 'Perez', 'email' => 'new.emp@example.com', 'password' => 'a-fine-password', 'password_repeat' => 'a-fine-password', 'consent' => '1'];
$send = function ($path, $data, $headers = [], $get = null) { $j = ''; $p = http($get ?? $path, null, $j, $headers); return http($path, $data + ['csrf_token' => token($p['body'])], $j, $headers); };
foreach (['auth/signup.php' => 'Employee number', 'auth/signup.php?type=outsider' => 'Phone number', 'auth/signup.php?type[]=x' => 'Sign up', 'auth/forgot_password.php' => 'Send the link'] as $p => $t) { $j = ''; $r = http($p, null, $j); check("page $p", $r['code'] === 200 && str_contains($r['body'], $t) && !preg_match('/Warning:|Notice:|Fatal/', $r['body']), $r['code'] . substr($r['body'], 0, 300)); }
$r = $send('auth/signup.php?type=employee', $form); check('sign-up shows check your email', $r['code'] === 200 && str_contains($r['body'], 'Check your email'), substr(strip_tags($r['body']), 0, 400));
$m = $take(); check('link in the email points to our page', count($m) === 1 && preg_match('#http://localhost/testsite/libsys/auth/verify_email\.php\?token=[0-9a-f]{64}#', $m[0]) === 1, json_encode($m));
$r = $send('auth/signup.php?type=employee', $form, ['Host: evil.example.net']); $m = $take(); check('faked host does not get into the link', count($m) === 1 && !str_contains($m[0], 'evil'), json_encode($m));
$r = $send('auth/signup.php?type=outsider', ['phone' => '0917 555 0000', 'email' => 'ben.santos@example.com'] + $form); check('known email shows the same page', str_contains($r['body'], 'Check your email')); $take();
$r = $send('auth/signup.php?type=employee', ['last_name' => 'Nope'] + $form); check('no match says ask at the desk', str_contains($r['body'], 'Ask at the library desk'));
$r = $send('auth/signup.php?type=employee', ['first_name' => '"><b>x', 'password_repeat' => 'z'] + $form); check('errors shown, input escaped and kept, password not', str_contains($r['body'], 'not the same') && !str_contains($r['body'], '<b>x') && str_contains($r['body'], 'MOCK-0019') && !str_contains($r['body'], 'a-fine-password'));
$j = ''; $r = http('auth/signup.php', $form, $j); check('sign-up without token refused', str_contains($r['body'], 'page expired') && $take() === []);
$r = $send('auth/forgot_password.php', ['email' => 'dino.garcia@example.com']); $a = preg_replace('/value="[0-9a-f]{64}"/', '', $r['body']); check('forgot: sends', count($take()) === 1);
$r = $send('auth/forgot_password.php', ['email' => 'nobody@example.com']); check('forgot: same page for unknown email', preg_replace('/value="[0-9a-f]{64}"/', '', $r['body']) === $a && $take() === []);
$h = [$sql('mia.salazar@example.com', 'VERIFY_EMAIL')];
$j = ''; $r = http("auth/verify_email.php?token=$T", null, $j, $h); check('verify page asks the password', str_contains($r['body'], 'The password you chose'));
$r = $send('auth/verify_email.php', ['token' => $T, 'password' => $pw], $h, "auth/verify_email.php?token=$T"); check('verify works', $r['code'] === 303 && str_ends_with($r['to'], 'login.php?verified=1'), $r['code'] . substr(strip_tags($r['body']), 0, 300));
$r = $send('auth/verify_email.php', ['token' => $T, 'password' => 'nope'], $h, "auth/verify_email.php?token=$T"); check('verify with wrong password', $r['code'] === 200 && str_contains($r['body'], 'password is wrong'));
$j = ''; $r = http("auth/verify_email.php?token=$T", null, $j); check('verify with a bad link', str_contains($r['body'], 'wrong, used or expired') && !str_contains($r['body'], 'type="password"'));
$j = ''; $r = http('auth/verify_email.php?token[]=x', null, $j); check('verify with an array', $r['code'] === 200);
$h = [$sql('dino.garcia@example.com', 'RESET_PASSWORD')];
$r = $send('auth/reset_password.php', ['token' => $T, 'password' => 'brand-new-password', 'password_repeat' => 'brand-new-password'], $h, "auth/reset_password.php?token=$T"); check('reset works', $r['code'] === 303 && str_ends_with($r['to'], 'login.php?reset=1'), $r['code'] . substr(strip_tags($r['body']), 0, 300)); $take();
$r = $send('auth/reset_password.php', ['token' => $T, 'password' => 'short', 'password_repeat' => 'short'], $h, "auth/reset_password.php?token=$T"); check('reset with a short password', $r['code'] === 200 && str_contains($r['body'], 'Use at least 8'));
$h = [$sql('dino.garcia@example.com', 'RESET_PASSWORD', -1)]; $j = ''; $r = http("auth/reset_password.php?token=$T", null, $j, $h); check('expired reset link', str_contains($r['body'], 'wrong, used or expired'));
foreach (['verified' => 'email is verified', 'reset' => 'password was changed', 'expired' => 'left open'] as $q => $t) { $j = ''; $r = http("auth/login.php?$q=1", null, $j); check("login message $q", str_contains($r['body'], $t)); }
[$r, $j] = login('mia.salazar@example.com'); check('waiting account gets a new link at login', $r['code'] === 200 && str_contains($r['body'], 'verify your email') && count($take()) === 1);
[$r, $j] = login('ben.santos@example.com'); $x = $j;
$r = http('pages/dashboard.php', null, $x, ["X-Test-Sql: UPDATE dbo.libsys_users SET password_hash='changed' WHERE email='ben.santos@example.com'"]); check('changed password logs out other sessions', $r['code'] === 303 && str_ends_with($r['to'], 'auth/login.php'), $r['code']);
foreach (['auth/signup.php', 'auth/login.php'] as $p) { $x = $j; $r = http($p, null, $x); check("$p skips when logged in", $r['code'] === 303); }
$take(); echo "passed $ok, failed $bad\n";

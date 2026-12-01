<?php
require __DIR__ . '/../helpers/client.php';
$h = ["X-Test-Sql: UPDATE dbo.libsys_users SET email='dino.real@gmail.com' WHERE email='dino.garcia@example.com'"];
$ask = function ($mail) use ($h) { $j = ''; $p = http('auth/forgot_password.php', null, $j, $h); $t = microtime(true); $r = http('auth/forgot_password.php', ['email' => $mail, 'csrf_token' => token($p['body'])], $j, $h); $ms = (microtime(true) - $t) * 1000; sleep(4); return [$ms, $r]; };
[$known, $r1] = $ask('dino.real@gmail.com'); [$unknown, $r2] = $ask('nobody.real@gmail.com');
$clean = fn($b) => preg_replace('/value="[0-9a-f]{64}"/', '', $b);
check(sprintf('mail server that does not answer: known %d ms, unknown %d ms', $known, $unknown), $known < 900 && abs($known - $unknown) < 400);
check('same page, whole page', $clean($r1['body']) === $clean($r2['body']) && str_contains($r1['body'], '</html>') && str_contains($r1['body'], 'If that email has an account'));
$log = (string) @file_get_contents($argv[3]); check('the email was really tried, once', substr_count($log, 'Email not sent') === 1, $log); check('no address in the log', !str_contains($log, '@gmail'));
$j = ''; $f = ['employee_no' => 'MOCK-0019', 'first_name' => 'Olive', 'last_name' => 'Perez', 'email' => 'olive.real@gmail.com', 'password' => 'a-fine-password', 'password_repeat' => 'a-fine-password', 'consent' => '1'];
$p = http('auth/signup.php', null, $j); $t = microtime(true); $r = http('auth/signup.php?type=employee', $f + ['csrf_token' => token($p['body'])], $j); $ms = (microtime(true) - $t) * 1000; sleep(4);
check(sprintf('sign-up does not wait either (%d ms)', $ms), str_contains($r['body'], 'Check your email') && $ms < 1200); check('and tried to send', substr_count((string) file_get_contents($argv[3]), 'Email not sent') === 2);
echo "passed $ok, failed $bad\n";

<?php
require __DIR__ . '/../helpers/support.php';
[, $root, $pem, $out, $s] = $argv;
date_default_timezone_set('Asia/Manila');
$cfg = ['app_url' => 'http://library.local/x'];
function load_config(): array { global $cfg; return $cfg; }
function setting(string $k): string { return 'LRN Library'; }
function base_path(): string { return ''; }
require "$root/services/mail.php";
ini_set('error_log', "$s/mail_err.log"); @unlink("$s/mail_err.log");
$dir = "$root/storage/mail"; $oldMail = glob("$dir/*.txt") ?: [];
$take = function () use ($dir, $oldMail) { $o = []; foreach (array_diff(glob("$dir/*.txt") ?: [], $oldMail) as $f) { $o[] = file_get_contents($f); unlink($f); } return $o; };
$got = function () use ($out) { usleep(400000); $t = is_file($out) ? file_get_contents($out) : ''; @unlink($out); return $t; };
$smtp = fn($p, $e, $x = []) => $x + ['host' => 'localhost', 'port' => $p, 'encryption' => $e, 'username' => 'mock@library.ph', 'password' => 'right', 'from_email' => 'mock@library.ph', 'from_name' => 'LRN Library'];
$trust = fn($m) => (function () use ($m, $pem) { $m->SMTPOptions = ['ssl' => ['cafile' => $pem, 'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => 'localhost']]; return $m; })();
foreach (['a@example.com' => 1, 'A@EXAMPLE.ORG' => 1, 'a@mail.example.net' => 1, 'a@foo.test' => 1, 'a@x.invalid' => 1, 'a@localhost' => 1, 'a@gmail.com' => 0, 'a@example.com.ph' => 0, 'a@myexample.com' => 0, 'example.com@gmail.com' => 0, 'a@test.com' => 0] as $a => $w) { check("mock address $a: " . ($w ? 'yes' : 'no'), is_mock_address($a) === (bool) $w); }
check('no SMTP set: saved', send_mail('a@gmail.com', 'S', 'B') && count($take()) === 1);
$cfg['smtp'] = $smtp(9, 'tls'); check('SMTP set, mock address: saved, not sent', send_mail('ben@example.com', "S\r\nBcc: x@y.z", 'B') && str_contains($take()[0], "Subject: SBcc: x@y.z\r\n\r\nB"));
check('mail server down: false, nothing saved, quick', (function () use ($take) { $t = microtime(true); $r = send_mail('real@gmail.com', 'S', 'B'); return $r === false && $take() === [] && microtime(true) - $t < 15; })());
check('its log has no address', !str_contains((string) @file_get_contents("$s/mail_err.log"), 'real@gmail.com') && str_contains((string) @file_get_contents("$s/mail_err.log"), 'Email not sent'));
foreach (['ssl' => 8465, 'tls' => 8587] as $e => $p) {
    $m = $trust(make_mail($smtp($p, $e), 'real@gmail.com', "Zoë\r\nBcc: evil@x.y", "Due Dec 15:\r\nLadurée ₱100\r\n.\r\nend")); $m->send(); $g = $got();
    check("$e: sent, encrypted", str_starts_with($g, 'ENCRYPTED') && str_contains($g, 'RCPT TO:<real@gmail.com>'), $g); check("$e: one recipient, no extra header", substr_count($g, 'RCPT TO') === 1 && !preg_match('/^Bcc:/mi', $g)); check("$e: text arrives whole", str_contains(quoted_printable_decode($g), 'Ladurée ₱100') || str_contains(base64_decode(preg_replace('/.*\r\n\r\n(.*?)\r\n\r\n?\.\r\n.*/s', '$1', $g)), 'Ladurée'), $g);
    check("$e: server name from the config, library hidden", str_contains($g, '@library.local>') && !preg_match('/X-Mailer/i', $g));
    try { make_mail($smtp($p, $e), 'real@gmail.com', 'S', 'B')->send(); check("$e: untrusted certificate refused", false); } catch (Throwable $x) { $g = $got(); check("$e: untrusted certificate refused, nothing sent", !str_contains($g, 'RCPT') && !str_contains($g, base64_encode('right')), $g); }
}
try { $trust(make_mail($smtp(8587, 'tls', ['password' => 'wrong']), 'real@gmail.com', 'S', 'B'))->send(); check('wrong password refused', false); } catch (Throwable $x) { check('wrong password refused', !str_contains($x->getMessage(), 'wrong'), $x->getMessage()); } $got();
try { make_mail($smtp(8025, 'tls'), 'real@gmail.com', 'S', 'B')->send(); check('server without encryption refused', false); } catch (Throwable) { $g = $got(); check('server without encryption refused, password not sent', !str_contains($g, 'PASSWORD ASKED') && !str_contains($g, 'RCPT'), $g); }
foreach (['', 'none', false] as $e) { try { make_mail($smtp(8587, $e), 'real@gmail.com', 'S', 'B'); check('unencrypted config refused', false); } catch (RuntimeException) { check('unencrypted config refused', true); } }
foreach (["a@b.com\r\nBcc: c@d.e", 'not an address', ''] as $a) { $cfg['smtp'] = $smtp(8587, 'tls'); check('bad address: false, no crash', send_mail($a, 'S', 'B') === false); }
$take(); echo "passed $ok, failed $bad\n";

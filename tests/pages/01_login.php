<?php
require __DIR__ . '/../helpers/client.php';
$j = ''; $r = http('index.php', null, $j);
check('home page', $r['code'] === 200 && str_contains($r['body'], 'LRN Library') && str_contains($r['body'], '/testsite/libsys/auth/login.php'), $r['code'] . substr($r['body'], 0, 200));
check('cookie HttpOnly, SameSite, project path', preg_match('/libsys_session=.*path=\/testsite\/libsys\/.*HttpOnly.*SameSite=Lax/i', $r['head']) === 1, $r['head']);
check('security headers', str_contains($r['head'], "frame-ancestors 'none'") && str_contains($r['head'], 'nosniff') && str_contains($r['head'], 'no-store'));
$j = ''; $r = http('pages/dashboard.php', null, $j);
check('dashboard needs login', $r['code'] === 303 && str_ends_with($r['to'], '/auth/login.php'), $r['code'] . ' ' . $r['to']);
$j = ''; $r = http('styles/app.css', null, $j); check('stylesheet loads', $r['code'] === 200);
$j = ''; http('auth/login.php', null, $j); $r = http('auth/login.php', ['email' => 'ben.santos@example.com', 'password' => $pw], $j);
check('login without token refused', $r['code'] === 200 && str_contains($r['body'], 'page expired'));
$j = ''; $p = http('auth/login.php', null, $j); $r = http('auth/login.php', ['email' => ['x'], 'password' => ['y'], 'csrf_token' => token($p['body'])], $j);
check('arrays sent as fields', $r['code'] === 200 && str_contains($r['body'], 'Enter your email'));
$j = ''; $p = http('auth/login.php', null, $j); $r = http('auth/login.php', ['email' => '"><script>x</script>', 'password' => 'x', 'csrf_token' => token($p['body'])], $j);
check('script in email is escaped', !str_contains($r['body'], '<script>') && str_contains($r['body'], 'is wrong'));
$j = ''; $p = http('auth/login.php', null, $j); $old = $j;
$r = http('auth/login.php', ['email' => 'ben.santos@example.com', 'password' => $pw, 'csrf_token' => token($p['body'])], $j);
check('login goes to dashboard', $r['code'] === 303 && str_ends_with($r['to'], '/pages/dashboard.php'), $r['code'] . $r['to']);
check('new session id after login', $j !== $old && $j !== '');
$x = $old; $r = http('pages/dashboard.php', null, $x); check('old session id is useless', $r['code'] === 303);
$want = [
    'admin' => ['pages/dashboard.php', ['Needs attention', 'Recent activity', 'Active accounts', 'Logins today']],
    'librarian' => ['pages/dashboard.php', ['Needs attention', 'Overdue borrowings', 'Requests to approve', 'Pickups waiting', 'Cash today', 'Overdue now', 'Dino Garcia']],
    'shelf' => ['pages/dashboard.php', ['Needs attention', 'Requests to pull', 'Shelves to check today', 'Today on the floor']],
    'ben.santos' => ['pages/history.php', ['My borrowing', 'is due ']],
    'dino.garcia' => ['pages/history.php', ['Overdue']],
    'ana.cruz' => ['pages/history.php', ['Ready at the desk']],
    'mark.reyes' => ['pages/history.php', ['Suspension', 'Strike']],
    'gina.flores' => ['pages/history.php', ['Replacement', 'Suspension']],
    'amy.stone' => ['pages/membership.php', ['Active until']],
    'bob.hill' => ['pages/membership.php', ['Active until']],
    'cora.lake' => ['pages/membership.php', ['no active membership']],
];
foreach ($want as $name => [$page, $texts]) {
    [$r, $j] = login("$name@example.com"); $d = http($page, null, $j);
    $miss = array_filter($texts, fn($t) => !str_contains($d['body'], $t));
    check("dashboard: $name", $d['code'] === 200 && !$miss && !preg_match('/Warning:|Notice:|Fatal/', $d['body']), $d['code'] . ' missing ' . implode(',', $miss) . ' ' . $r['code']);
    if ($name === 'ben.santos') { $d = http('pages/dashboard.php', null, $j); check('member sees no staff numbers', !preg_match('/Pickups waiting|Recent activity|Requests to approve/', $d['body'])); }
    if ($name === 'bob.hill') { preg_match('/Active until ([A-Z][a-z]{2} \d+, \d{4})/', $d['body'], $m); check('Bob: end date includes his early renewal', isset($m[1]) && strtotime($m[1]) > strtotime('+300 days'), $m[1] ?? 'none'); }
}
[$r, $j] = login('ben.santos@example.com');
$r = http('auth/login.php', null, $j); check('login page skips when logged in', $r['code'] === 303);
$d = http('pages/dashboard.php', null, $j);
$r = http('auth/logout.php', null, $j); check('logout by link refused', $r['code'] === 405);
$r = http('auth/logout.php', ['csrf_token' => 'bad'], $j); check('logout without token refused', $r['code'] === 403);
$keep = $j; $r = http('auth/logout.php', ['csrf_token' => token($d['body'])], $j); check('logout', $r['code'] === 303 && str_ends_with($r['to'], '/auth/login.php'), $r['code'] . substr($r['body'], -200));
$r = http('pages/dashboard.php', null, $keep); check('session ended', $r['code'] === 303);
[$r, $j] = login('ben.santos@example.com');
$r = http('pages/dashboard.php', null, $j, ["X-Test-Sql: UPDATE dbo.libsys_users SET status='INACTIVE' WHERE email='ben.santos@example.com'"]);
check('deactivated user is out at once', $r['code'] === 303 && str_ends_with($r['to'], '/auth/login.php'));
$h = ["X-Test-Sql: UPDATE dbo.libsys_settings SET setting_value='2.0' WHERE setting_key='privacy_notice_version'"];
$r = http('pages/dashboard.php', null, $j, $h); check('new notice must be accepted', str_ends_with($r['to'], '/auth/privacy_notice.php'), $r['to']);
$r = http('auth/privacy_notice.php', null, $j, $h); check('notice page', $r['code'] === 200 && str_contains($r['body'], 'I agree'));
$r = http('auth/privacy_notice.php', ['csrf_token' => token($r['body'])], $j, $h); check('accepting it works', $r['code'] === 303 && str_ends_with($r['to'], '/pages/dashboard.php'), $r['code'] . substr($r['body'], -150));
// pretend the page was idle: age the session file
$file = $argv[2] . '/sess_' . substr($j, strlen('libsys_session='));
file_put_contents($file, preg_replace_callback('/last_active\|i:(\d+)/', fn($m) => 'last_active|i:' . ($m[1] - 31 * 60), file_get_contents($file)));
$r = http('pages/dashboard.php', null, $j); check('idle 31 minutes logs out', $r['code'] === 303 && str_ends_with($r['to'], 'login.php?expired=1'), $r['to']);
$r = http('index.php', null, $j, ['X-Test-Sql: UPDATE dbo.libsys_settings SET setting_key=\'zz\' WHERE setting_key=\'library_name\'']);
check('server error shows no details', $r['code'] === 500 && str_contains($r['body'], 'Something went wrong') && !preg_match('/Exception|setting|\.php:/', $r['body']), $r['code'] . $r['body']);
echo "passed $ok, failed $bad\n";

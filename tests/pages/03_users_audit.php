<?php
require __DIR__ . '/../helpers/client.php';
date_default_timezone_set('Asia/Manila');
$dir = $argv[1] . '/storage/mail'; $oldMail = glob("$dir/*.txt") ?: [];
$take = function () use ($dir, $oldMail) { $o = []; foreach (array_diff(glob("$dir/*.txt") ?: [], $oldMail) as $f) { $o[] = file_get_contents($f); unlink($f); } return $o; };
$id = fn($m) => db()->query("SELECT public_id FROM dbo.libsys_users WHERE email='$m'")->fetchColumn();
[$ben, $me] = [$id('ben.santos@example.com'), $id('admin@example.com')];
[, $A] = login('admin@example.com'); $x = $A; $tok = token(http('pages/dashboard.php', null, $x)['body']);
$get = function ($p) use ($A) { $j = $A; return http($p, null, $j); };
$post = function ($p, $d, $jar = null, $h = []) use ($A, $tok) { $j = $jar ?? $A; return http($p, $d + ['csrf_token' => $tok], $j, $h); };
$pages = ['pages/users.php' => 'Add a user', 'pages/users.php?search=%25&page=abc' => 'Nobody found', 'pages/users.php?search[]=x&page[]=1' => '26 found', "pages/user.php?id=$ben" => 'Open the member page', "pages/user.php?id=$me" => 'your own account', 'pages/users.php?show=archived' => 'Archived accounts can', 'pages/employees.php' => 'MOCK-0001', 'pages/employee.php' => 'Add an employee', 'pages/employee.php?no=MOCK-0006' => 'Santos', 'pages/audit_logs.php' => 'Read-only', 'pages/audit_logs.php?action=VOID&from=2026-02-30' => '1 found', 'pages/audit_logs.php?page=2' => 'page 2 of', 'pages/dashboard.php' => 'Audit logs'];
foreach ($pages as $p => $t) { $r = $get($p); check("page $p", $r['code'] === 200 && str_contains($r['body'], $t) && !preg_match('/Warning:|Notice:|Fatal|Deprecated:/', $r['body']), $r['code'] . ' ' . substr(strip_tags($r['body']), 0, 300)); }
$r = $get('pages/users.php?search=%22%3E%3Cscript%3Ex'); check('search is escaped', !str_contains($r['body'], '<script>x'));
$r = $get('pages/users.php?search=ben'); check('users: add box, a box per account with change, archive and full history', str_contains($r['body'], 'id="new_user"') && str_contains($r['body'], 'Employee number') && str_contains($r['body'], 'value="delete"') && str_contains($r['body'], 'name="back" value="list"') && str_contains($r['body'], "pages/user.php?id=$ben"));
$r = $get('pages/users.php?search=alex'); check('own account box has no change forms', str_contains($r['body'], 'your own account') && !str_contains($r['body'], 'value="update"'));
$r = $post('api/users.php', ['action' => 'update', 'id' => $ben, 'email' => 'ben.santos@example.com', 'role' => 'MEMBER', 'back' => 'list']); check('a change from the list goes back to the list', $r['code'] === 200 && str_ends_with(json_decode($r['body'], true)['redirect'], 'users.php?done=saved'), $r['body']);
$r = $post('api/users.php', ['action' => 'restore', 'id' => $ben]); check('restoring an open account refused', $r['code'] === 422 && str_contains($r['body'], 'not archived'));
foreach (['pages/user.php?id=x', 'pages/user.php', 'pages/employee.php?no=NOPE'] as $p) { $r = $get($p); check("$p is 404", $r['code'] === 404, $r['code']); }
$r = $get("pages/user.php?id=$me"); check('own page has no change forms', !str_contains($r['body'], 'data-api'));
foreach (['librarian', 'shelf', 'ben.santos'] as $n) {
    [, $j] = login("$n@example.com"); $x = $j; $d = http('pages/dashboard.php', null, $x)['body']; $t = token($d);
    $codes = []; foreach (['pages/users.php', "pages/user.php?id=$ben", 'pages/users.php?show=archived', 'pages/employees.php', 'pages/employee.php', 'pages/audit_logs.php'] as $p) { $x = $j; $codes[] = http($p, null, $x)['code']; }
    $x = $j; $c1 = http('api/users.php', ['action' => 'delete', 'id' => $ben, 'csrf_token' => $t], $x); $x = $j; $c2 = http('api/employees.php', ['action' => 'create', 'csrf_token' => $t], $x);
    check("$n: every admin page and endpoint refused", $codes === array_fill(0, 6, 403) && $c1['code'] === 403 && $c2['code'] === 403 && json_decode($c1['body'], true)['error'] !== null, implode(',', $codes) . $c1['code'] . $c2['code']);
    check("$n: no admin links", !str_contains($d, 'audit_logs.php'));
}
$j = ''; $r = http('api/users.php', ['action' => 'delete', 'id' => $ben], $j); check('not logged in: 401 JSON', $r['code'] === 401 && str_contains($r['head'], 'application/json'), $r['code']);
$j = ''; $r = http('pages/users.php', null, $j); check('not logged in: page goes to login', $r['code'] === 303);
$x = $A; $r = http('api/users.php', ['action' => 'delete', 'id' => $ben], $x); check('no token refused', $r['code'] === 403);
$r = $get('api/users.php'); check('GET refused', $r['code'] === 405 && str_contains($r['head'], 'application/json'));
$r = $post('api/users.php', ['action' => 'x']); check('unknown action', $r['code'] === 400); $r = $post('api/users.php', ['action' => ['x'], 'id' => ['y']]); check('arrays', $r['code'] === 400, $r['code']);
$r = $post('api/users.php', ['action' => 'update', 'id' => $ben, 'email' => 'ben.santos@example.com', 'role' => 'LIBRARIAN']); check('update answers with a redirect', $r['code'] === 200 && str_ends_with(json_decode($r['body'], true)['redirect'], "user.php?id=$ben&done=saved"), $r['body']);
$r = $post('api/users.php', ['action' => 'update', 'id' => $ben, 'email' => 'bad', 'role' => 'MEMBER']); check('errors by field', $r['code'] === 422 && isset(json_decode($r['body'], true)['errors']['email']), $r['body']);
$r = $post('api/users.php', ['action' => 'delete', 'id' => $ben]); check('delete refused with a reason', $r['code'] === 422 && str_contains($r['body'], 'open borrowing'), $r['body']);
$r = $post('api/users.php', ['action' => 'deactivate', 'id' => $me]); check('own account refused', $r['code'] === 422 && str_contains($r['body'], 'own account'));
$r = $post('api/users.php', ['action' => 'create', 'role' => 'MEMBER', 'member_type' => 'EMPLOYEE', 'employee_no' => 'MOCK-0020', 'email' => 'n@example.com']); check('create', $r['code'] === 200 && count($take()) === 1, $r['body']);
$r = $post('api/employees.php', ['action' => 'create']); check('employee errors', $r['code'] === 422 && count(json_decode($r['body'], true)['errors']) === 4, $r['body']);
$r = $post('api/users.php', ['action' => 'deactivate', 'id' => $ben], null, ["X-Test-Sql: UPDATE dbo.libsys_users SET role_id=(SELECT role_id FROM dbo.libsys_roles WHERE name='MEMBER') WHERE email='admin@example.com'"]); check('a demoted admin loses access at once', $r['code'] === 403);
$take(); echo "passed $ok, failed $bad\n";

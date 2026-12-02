<?php
require __DIR__ . '/../helpers/client.php';
$one = fn($s) => db()->query($s)->fetchColumn();
[, $A] = login('admin@example.com'); $x = $A; $tok = token(http('pages/dashboard.php', null, $x)['body']);
$get = function ($p, $jar = null) use ($A) { $j = $jar ?? $A; return http($p, null, $j); };
$post = function ($p, $d) use ($A, $tok) { $j = $A; return http($p, $d + ['csrf_token' => $tok], $j); };
$fine = fn($r) => $r['code'] === 200 && !preg_match('/Warning:|Notice:|Fatal|Deprecated:/', $r['body']);
$lists = ['categories' => 'category_id', 'shelves' => 'shelf_id', 'departments' => 'department_id', 'plans' => 'plan_id'];
foreach ($lists as $n => $c) {
    $t = $n === 'plans' ? 'membership_plans' : $n; $id = $one("SELECT TOP 1 $c FROM dbo.libsys_$t ORDER BY $c");
    $a = $get("pages/list.php?list=$n"); $b = $get("pages/list_item.php?list=$n"); $d = $get("pages/list_item.php?list=$n&id=$id");
    check("$n: list, add and change pages", $fine($a) && $fine($b) && $fine($d) && str_contains($d['body'], 'Delete') && !str_contains($b['body'], 'Delete'), $a['code'] . $b['code'] . $d['code']);
    if (in_array($n, ['departments', 'plans'], true)) check("$n: marked in the menu", preg_match('#list=' . $n . '" aria-current="page"#', $a['body']) === 1 && substr_count($a['body'], 'aria-current="page"') === 1);
    $r = $post('api/lists.php', ['list' => $n, 'action' => 'create']); check("$n: empty form gives errors", $r['code'] === 422, $r['body']);
    $r = $post('api/lists.php', ['list' => $n, 'action' => 'delete', 'id' => '999999']); check("$n: deleting nothing", $r['code'] === 422);
}
foreach (['pages/list.php?list=authors' => 404, 'pages/list.php?list=locations' => 404, 'pages/list.php' => 404, 'pages/list.php?list=users' => 404, 'pages/list.php?list[]=x' => 404, 'pages/list_item.php?list=categories&id=999999' => 404, 'pages/list_item.php?list=categories&id=x' => 404, 'pages/list_item.php?list=x' => 404] as $p => $c) { check("$p is $c", $get($p)['code'] === $c); }
$r = $post('api/lists.php', ['list' => 'users', 'action' => 'delete', 'id' => '1']); check('unknown list refused', $r['code'] === 400); $r = $post('api/lists.php', ['list' => ['categories'], 'action' => ['x']]); check('arrays refused', $r['code'] === 400, $r['code']);
$r = $post('api/lists.php', ['list' => 'categories', 'action' => 'create', 'code' => 'ARTS', 'name' => 'Arts']); check('create answers with the list', $r['code'] === 200 && str_ends_with(json_decode($r['body'], true)['redirect'], 'list.php?list=categories&done=created'), $r['body']); check('authors have no list anymore', $post('api/lists.php', ['list' => 'authors', 'action' => 'create', 'name' => 'X'])['code'] === 400);
$r = $get('pages/settings.php'); check('settings page', $fine($r) && str_contains($r['body'], 'EMPLOYEE_max_books') && str_contains($r['body'], 'privacy_notice') && !str_contains($r['body'], 'name="last_job_run_at"') && !str_contains($r['body'], 'EMPLOYEE_needs_membership'), substr(strip_tags($r['body']), 0, 300));
preg_match_all('/ id="([^"]+)"/', $r['body'], $m); check('no id used twice', count($m[1]) === count(array_unique($m[1])), implode(',', array_diff_assoc($m[1], array_unique($m[1]))));
$r = $post('api/settings.php', ['action' => 'settings', 'group' => 'Reminders', 'due_reminder_days' => '3', 'membership_reminder_days' => '7']); check('save settings', $r['code'] === 200, $r['body']);
$r = $post('api/settings.php', ['action' => 'settings', 'group' => 'Reminders', 'due_reminder_days' => 'x', 'membership_reminder_days' => '7']); check('settings errors', $r['code'] === 422 && isset(json_decode($r['body'], true)['errors']['due_reminder_days']));
$r = $post('api/settings.php', ['action' => 'member_types']); check('limits errors', $r['code'] === 422 && count(json_decode($r['body'], true)['errors']) === 8); check('unknown action', $post('api/settings.php', ['action' => 'x'])['code'] === 400);
$x = $A; check('no token refused', http('api/settings.php', ['action' => 'settings'], $x)['code'] === 403); $x = $A; check('no token refused, lists', http('api/lists.php', ['list' => 'categories', 'action' => 'delete', 'id' => '1'], $x)['code'] === 403);
$can = ['librarian' => [200, 200, 403, 403, 403], 'shelf' => array_fill(0, 5, 403), 'ben.santos' => array_fill(0, 5, 403)];
foreach ($can as $n => $want) {
    [, $j] = login("$n@example.com"); $x = $j; $d = http('pages/dashboard.php', null, $x)['body']; $t = token($d); $got = $got2 = $api = [];
    foreach (array_keys($lists) as $l) { $got[] = $get("pages/list.php?list=$l", $j)['code']; $got2[] = $get("pages/list_item.php?list=$l", $j)['code']; $x = $j; $api[] = http('api/lists.php', ['list' => $l, 'action' => 'x', 'csrf_token' => $t], $x)['code']; }
    $got[] = $get('pages/settings.php', $j)['code']; $x = $j; $s = http('api/settings.php', ['action' => 'member_types', 'csrf_token' => $t], $x)['code'];
    check("$n: right access to every list and settings", $got === $want && $got2 === array_slice($want, 0, 4) && $api === array_map(fn($c) => $c === 200 ? 400 : 403, array_slice($want, 0, 4)) && $s === 403, implode(',', $got) . ' ' . implode(',', $api) . " $s");
}
$j = ''; check('not logged in', http('pages/settings.php', null, $j)['code'] === 303 && http('api/lists.php', ['list' => 'categories'], $j)['code'] === 401);
echo "passed $ok, failed $bad\n";

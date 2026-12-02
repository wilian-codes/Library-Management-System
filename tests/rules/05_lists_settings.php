<?php
require __DIR__ . '/../helpers/support.php';
$root = $argv[1];
date_default_timezone_set('Asia/Manila');
foreach (['connection/database', 'services/http', 'services/format', 'services/query', 'services/settings', 'services/audit', 'services/lists', 'services/copies', 'services/settings_admin', 'services/employees'] as $f) { require_once "$root/$f.php"; }
$pdo = db(); $pdo->exec('SET LOCK_TIMEOUT 5000');
$one = fn($s) => $pdo->query($s)->fetchColumn();
$snap = fn() => implode('/', array_map(fn($t) => $one("SELECT CONCAT(COUNT(*),':',CHECKSUM_AGG(BINARY_CHECKSUM(*))) FROM dbo.libsys_$t"), ['categories', 'authors', 'locations', 'shelves', 'departments', 'membership_plans', 'settings', 'member_types', 'audit_logs', 'book_copies', 'employees', 'memberships']));
$log = fn() => $pdo->query('SELECT TOP 1 user_id, action, module, record_id, old_values o, new_values n FROM dbo.libsys_audit_logs ORDER BY log_id DESC')->fetch();
$logs = fn() => (int) $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs');
$undo = function (callable $f) use ($pdo) { $pdo->exec('SAVE TRANSACTION u'); $f(); $pdo->exec('ROLLBACK TRANSACTION u'); };
$L = fn($n) => list_definition($n);
$idOf = fn($t, $id, $w) => (int) $one("SELECT TOP 1 $id FROM dbo.libsys_$t WHERE $w ORDER BY $id DESC");
$before = $snap(); begin_test($pdo);
try {
    $me = ['user_id' => (int) $one("SELECT user_id FROM dbo.libsys_users WHERE email='admin@example.com'")];
    $ben = ['user_id' => (int) $one("SELECT user_id FROM dbo.libsys_users WHERE email='ben.santos@example.com'")];
    echo "-- reading\n";
    foreach (['categories' => 5, 'authors' => null, 'shelves' => 10, 'departments' => 8, 'plans' => 2] as $n => $c) { $r = list_items(list_definitions()[$n], '', 1); check("list $n", $c === null ? $r['total'] > 50 : $r['total'] === $c, (string) $r['total']); check("search $n, % is plain text", list_items(list_definitions()[$n], '%', 1)['total'] === 0 && list_items(list_definitions()[$n], "' OR 1=1--", 1)['total'] === 0); }
    check('shelf sign', list_items($L('shelves'), 'BAKE', 1)['rows'][0]['sign'] === 'BAKE 1–20', json_encode(list_items($L('shelves'), 'BAKE', 1)['rows'][0]));
    check('unknown list', $L('users') === null && $L('') === null && $L('locations') === null && $L('authors') === null);

    echo "-- categories\n"; $C = $L('categories');
    check('add', save_item($me, $C, null, ['code' => 'ARTS', 'name' => 'Arts', 'description' => "a\nb"]) === [] && $log()['action'] === 'CREATE' && $log()['module'] === 'categories'); $id = $idOf('categories', 'category_id', "code='ARTS'");
    foreach (['AB', 'ABCDEF', 'arts', 'AR1S', 'A B', '', 'ÀBCD'] as $c) { check("code '$c' refused", isset(save_item($me, $C, null, ['code' => $c, 'name' => 'X'])['code'])); }
    foreach (['CAKE', 'BAK', 'BAKES', 'COOK', 'ARTS'] as $c) { check("code $c too close", isset(save_item($me, $C, null, ['code' => $c, 'name' => 'X'])['code'])); }
    check('same name refused', isset(save_item($me, $C, null, ['code' => 'ZZZZ', 'name' => 'baking'])['name']));
    check('code never changes', save_item($me, $C, $id, ['code' => 'ZZZZ', 'name' => 'Arts 2', 'description' => '']) === [] && $one("SELECT code FROM dbo.libsys_categories WHERE category_id=$id") === 'ARTS' && str_contains($log()['n'], 'Arts 2') && !str_contains($log()['n'], 'ZZZZ'));
    $n = $logs(); check('no change, no log', save_item($me, $C, $id, ['name' => 'Arts 2']) === [] && $logs() === $n);
    check('used category not deleted', str_contains(delete_item($me, $C, $idOf('categories', 'category_id', "code='BAKE'"))[''], 'books'));
    check('delete', delete_item($me, $C, $id) === [] && find_item($C, $id) === null && delete_item($me, $C, $id) !== [] && save_item($me, $C, $id, ['name' => 'x']) !== []);
    check('a deleted code is still too close', isset(save_item($me, $C, null, ['code' => 'ART', 'name' => 'x'])['code'], save_item($me, $C, null, ['code' => 'ARTS', 'name' => 'x'])['code']));

    echo "-- authors and locations\n"; $A = list_definitions()['authors']; $O = list_definitions()['locations'];   // no page anymore, but shelves still use the rules
    check('author add, same name refused', save_item($me, $A, null, ['name' => ' New  Author ']) === [] && isset(save_item($me, $A, null, ['name' => 'new author'])['name'], save_item($me, $A, null, ['name' => ''])['name'], save_item($me, $A, null, ['name' => str_repeat('a', 201)])['name'], save_item($me, $A, null, ['name' => ['x']])['name']));
    $a = $idOf('authors', 'author_id', "name='New Author'"); check('author rename', save_item($me, $A, $a, ['name' => 'Newer']) === [] && isset(save_item($me, $A, $a, ['name' => 'Peter Reinhart'])['name']));
    check('author with books not deleted, other is', isset(delete_item($me, $A, $idOf('authors', 'author_id', "name='Peter Reinhart'"))['']) && delete_item($me, $A, $a) === []);
    check('location', save_item($me, $O, null, ['name' => 'Annex', 'building' => '', 'floor' => '2']) === [] && $log()['n'] === '{"name":"Annex","building":null,"floor":"2"}'); $o = $idOf('locations', 'location_id', "name='Annex'");
    check('location in use not deleted', isset(delete_item($me, $O, $idOf('locations', 'location_id', "name='Main library'"))['']));

    echo "-- shelves\n"; $S = $L('shelves'); $bake = $idOf('categories', 'category_id', "code='BAKE'"); $safe = $idOf('categories', 'category_id', "code='SAFE'");
    $s = ['code' => 'BAKE-3', 'name' => 'Third', 'location_id' => (string) $o, 'category_id' => (string) $bake, 'start_no' => '41', 'end_no' => '60'];
    check('add', save_item($me, $S, null, $s) === []); $sid = $idOf('shelves', 'shelf_id', "code='BAKE-3'");
    foreach ([['40', '45'], ['1', '1'], ['60', '99'], ['30', '80'], ['45', '50']] as [$x, $y]) { check("overlap $x to $y refused", isset(save_item($me, $S, null, ['code' => 'Q', 'start_no' => $x, 'end_no' => $y] + $s)['start_no'])); }
    check('next to it is fine', save_item($me, $S, null, ['code' => 'BAKE-4', 'start_no' => '61', 'end_no' => '61'] + $s) === []);
    check('own range is not an overlap', save_item($me, $S, $sid, ['end_no' => '59'] + $s) === []);
    check('backwards, zero, text, bad choices', isset(save_item($me, $S, null, ['start_no' => '9', 'end_no' => '8'] + $s)['end_no']) && count(save_item($me, $S, null, ['start_no' => '0', 'end_no' => 'x', 'location_id' => '999999', 'category_id' => ['1']] + $s)) === 4);
    check('same code refused', isset(save_item($me, $S, null, ['start_no' => '100', 'end_no' => '110'] + $s)['code']));
    $b1 = $idOf('shelves', 'shelf_id', "code='BAKE-1'"); $cur = find_item($S, $b1); $cur = array_map('strval', array_diff_key($cur, ['shelf_id' => 1]));
    check('range cannot leave a copy out', str_contains(save_item($me, $S, $b1, ['end_no' => '10'] + $cur)['end_no'] ?? '', 'copy with number') && isset(save_item($me, $S, $b1, ['start_no' => '5'] + $cur)['end_no']));
    check('category cannot change with copies', isset(save_item($me, $S, $b1, ['category_id' => (string) $safe, 'start_no' => '200', 'end_no' => '300'] + $cur)['category_id']));
    check('category of an empty shelf can', save_item($me, $S, $sid, ['category_id' => (string) $safe, 'code' => 'SAFE-3'] + $s) === []);
    check('a longer range gives new copies room', (function () use ($me, $one) { $bk = (int) $one("SELECT book_id FROM dbo.libsys_books WHERE title='Poisoned'"); return add_copies($me, $bk, ['count' => '20', 'condition' => 'NEW']) === [] && (int) $one("SELECT COUNT(*) FROM dbo.libsys_book_copies c JOIN dbo.libsys_shelves s ON s.shelf_id=c.shelf_id WHERE s.code='SAFE-3'") > 0; })());
    check('shelf with copies not deleted', isset(delete_item($me, $S, $sid)[''])); check('empty shelf deleted, its code is free', delete_item($me, $S, $idOf('shelves', 'shelf_id', "code='BAKE-4'")) === [] && save_item($me, $S, null, ['code' => 'BAKE-4', 'start_no' => '61', 'end_no' => '70'] + $s) === []);
    check('location with shelves not deleted', isset(delete_item($me, $O, $o)['']));

    echo "-- colours, archive and restore\n";
    $bakeId = $idOf('categories', 'category_id', "code='BAKE'"); $bakeRow = find_item($C, $bakeId); $colorOf = fn() => $one("SELECT color FROM dbo.libsys_categories WHERE category_id=$bakeId");
    check('a colour from the set', save_item($me, $C, $bakeId, ['color' => 'TEAL'] + $bakeRow) === [] && $colorOf() === 'TEAL' && isset(save_item($me, $C, $bakeId, ['color' => 'teal'] + $bakeRow)['color']) && save_item($me, $C, $bakeId, ['color' => ''] + $bakeRow) === [] && $colorOf() === null);
    $b4 = $idOf('shelves', 'shelf_id', "code='BAKE-4' AND deleted_at IS NULL"); $inList = fn($archived) => in_array($b4, array_column(list_items($S, 'BAKE-4', 1, $archived)['rows'], 'shelf_id'), true);
    check('archive, then it is on the Archived list', delete_item($me, $S, $b4) === [] && $inList(true) && !$inList(false));
    check('restored', restore_item($me, $S, $b4) === [] && $one("SELECT COUNT(*) FROM dbo.libsys_shelves WHERE shelf_id=$b4 AND deleted_at IS NULL") == 1 && $log()['action'] === 'UPDATE' && str_contains($log()['n'], 'archived'));
    check('restore: only archived ones', isset(restore_item($me, $S, $b4)['']));
    delete_item($me, $S, $b4); save_item($me, $S, null, ['code' => 'BAKE-5', 'start_no' => '61', 'end_no' => '65'] + $s);
    check('restore refused when its range is taken now', str_contains(restore_item($me, $S, $b4)[''] ?? '', 'already holds'));
    $shelfBooks = shelf_copies($b1); $numbers = array_column($shelfBooks, 'copy_no'); $sorted = $numbers; sort($sorted); check('a shelf lists its copies in order', count($shelfBooks) > 0 && $numbers === $sorted);
    // A book whose copies are all on the shelf: withdraw them, then archive and restore the book.
    $book = (int) $one("SELECT TOP 1 b.book_id FROM dbo.libsys_books b WHERE b.deleted_at IS NULL AND EXISTS (SELECT 1 FROM dbo.libsys_book_copies c WHERE c.book_id=b.book_id) AND NOT EXISTS (SELECT 1 FROM dbo.libsys_book_copies c WHERE c.book_id=b.book_id AND c.deleted_at IS NULL AND c.status <> 'AVAILABLE') ORDER BY b.book_id");
    $pdo->exec("UPDATE dbo.libsys_book_copies SET deleted_at = GETDATE(), withdraw_reason = 'test' WHERE book_id = $book AND deleted_at IS NULL");
    $pdo->exec("UPDATE dbo.libsys_books SET isbn = '9780000000002' WHERE book_id = $book");
    check('book archived and listed there', delete_book($me, $book) === [] && in_array($book, array_column(list_books('', 0, 1, isArchived: true)['rows'], 'book_id'), true), (string) $book);
    check('book restored, without copies', restore_book($me, $book) === [] && find_book($book) !== null && isset(restore_book($me, $book)['']));
    delete_book($me, $book); $pdo->exec("UPDATE dbo.libsys_books SET isbn = '9780000000002' WHERE book_id = (SELECT TOP 1 book_id FROM dbo.libsys_books WHERE deleted_at IS NULL AND book_id <> $book ORDER BY book_id)");
    check('book restore refused when its ISBN is used now', str_contains(restore_book($me, $book)[''] ?? '', 'ISBN'));

    echo "-- departments and plans\n"; $D = $L('departments'); $P = $L('plans'); $it = $idOf('departments', 'department_id', "code='IT'");
    check('department add', save_item($me, $D, null, ['code' => 'NEW', 'name' => 'New', 'is_active' => '1']) === []); $d = $idOf('departments', 'department_id', "code='NEW'");
    check('used department: not switched off, not deleted', isset(save_item($me, $D, $it, ['code' => 'IT', 'name' => 'IT'])['']) && isset(delete_item($me, $D, $it)['']));
    check('empty one: both', save_item($me, $D, $d, ['code' => 'NEW', 'name' => 'New']) === [] && find_item($D, $d)['is_active'] === 0 && isset(save_employee($me, null, ['employee_no' => 'Z1', 'first_name' => 'A', 'last_name' => 'B', 'department_id' => (string) $d])['department_id']) && delete_item($me, $D, $d) === []);
    $undo(function () use ($me, $D) { check('deleted code still unique', save_item($me, $D, null, ['code' => 'NEW', 'name' => 'Other', 'is_active' => '1']) === ['' => 'One of these values is already used.']); });
    $m1 = $idOf('membership_plans', 'plan_id', 'months=1'); check('price changes, months do not once used', save_item($me, $P, $m1, ['name' => '1 month', 'months' => '1', 'price' => '120', 'is_active' => '1']) === [] && str_contains($log()['o'], '100') && isset(save_item($me, $P, $m1, ['name' => '1 month', 'months' => '2', 'price' => '120', 'is_active' => '1'])['months']));
    $n = $logs(); check('120 and 120.00 are the same', save_item($me, $P, $m1, ['name' => '1 month', 'months' => '1', 'price' => '120.00', 'is_active' => '1']) === [] && $logs() === $n);
    check('bad prices', array_filter(array_map(fn($p) => isset(save_item($me, $P, null, ['name' => 'x', 'months' => '1', 'price' => $p])['price']), ['0', '-1', 'abc', '1.234', '', '0.00']), fn($x) => !$x) === []);
    check('plan being paid not deleted, new one is', isset(delete_item($me, $P, $m1)['']) && save_item($me, $P, null, ['name' => '6 months', 'months' => '6', 'price' => '300', 'is_active' => '1']) === [] && delete_item($me, $P, $idOf('membership_plans', 'plan_id', 'months=6')) === []);

    echo "-- settings\n"; $G = settings_by_group(); $form = fn($g) => array_column($G[$g], 'setting_value', 'setting_key');
    check('41 settings in 10 groups', count($G) === 10 && array_sum(array_map('count', $G)) === 41);
    foreach (array_diff(array_keys($G), ['System']) as $g) { $n = $logs(); check("$g: saving it unchanged changes nothing", save_settings($me, $g, $form($g)) === [] && $logs() === $n, json_encode(save_settings($me, $g, $form($g)))); }
    check('change and log', save_settings($me, 'Requests', ['pickup_days' => '5'] + $form('Requests')) === [] && $one("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key='pickup_days'") === '5' && [$log()['module'], $log()['record_id'], $log()['o'], $log()['n']] === ['settings', 'pickup_days', '{"value":"3"}', '{"value":"5"}'] && (int) $one("SELECT updated_by FROM dbo.libsys_settings WHERE setting_key='pickup_days'") === $me['user_id']);
    foreach (['0', '31', 'abc', '-5', '1.5', '', ['5']] as $v) { check('pickup_days ' . json_encode($v) . ' refused', isset(save_settings($me, 'Requests', ['pickup_days' => $v] + $form('Requests'))['pickup_days'])); }
    check('one wrong value saves nothing', (function () use ($me, $form, $one) { save_settings($me, 'Requests', ['pickup_days' => '99', 'request_pause_days' => '10'] + $form('Requests')); return $one("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key='request_pause_days'") === '30'; })());
    check('unticked box is off', (function () use ($me, $form, $one) { $f = $form('Requests'); unset($f['online_requests_enabled']); $f['pickup_days'] = '5'; return save_settings($me, 'Requests', $f) === [] && $one("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key='online_requests_enabled'") === '0'; })());
    check('email and text', isset(save_settings($me, 'General', ['hr_email' => 'x'] + $form('General'))['hr_email'], save_settings($me, 'General', ['library_name' => ' '] + $form('General'))['library_name'], save_settings($me, 'General', ['library_name' => str_repeat('a', 201)] + $form('General'))['library_name']));
    check('rules keep their lines', save_settings($me, 'General', ['library_rules' => "One\r\nTwo"] + $form('General')) === [] && $one("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key='library_rules'") === "One\nTwo");
    check('new notice needs a new version', isset(save_settings($me, 'Privacy', ['privacy_notice' => 'New'] + $form('Privacy'))['privacy_notice_version']) && save_settings($me, 'Privacy', ['privacy_notice' => 'New', 'privacy_notice_version' => '1.1'] + $form('Privacy')) === []);
    check('system group refused', isset(save_settings($me, 'System', ['last_job_run_at' => '2026-01-01'])['']) && $one("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key='last_job_run_at'") === null);
    check('other keys sent along are ignored', save_settings($me, 'Reminders', ['last_job_run_at' => 'x', 'pickup_days' => '9'] + $form('Reminders')) === [] && $one("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key='pickup_days'") === '5');
    check('unknown group', save_settings($me, 'x', []) !== []); check('not an admin', save_settings($ben, 'General', $form('General')) === NOT_ADMIN_NOW && save_member_types($ben, []) === NOT_ADMIN_NOW);
    $t = []; foreach (member_types() as $r) { foreach (array_keys(TYPE_LIMITS) as $c) { $t["{$r['name']}_$c"] = (string) $r[$c]; } } $t['OUTSIDER_needs_membership'] = '1';
    $n = $logs(); check('limits unchanged, nothing logged', save_member_types($me, $t) === [] && $logs() === $n);
    check('limit changed', save_member_types($me, ['EMPLOYEE_max_books' => '4'] + $t) === [] && (int) $one("SELECT max_books FROM dbo.libsys_member_types WHERE name='EMPLOYEE'") === 4 && $log()['n'] === '{"max_books":4}');
    check('bad limits', array_keys(save_member_types($me, ['EMPLOYEE_max_books' => '0', 'OUTSIDER_loan_days' => '366'] + $t)) === ['EMPLOYEE_max_books', 'OUTSIDER_loan_days'] && count(save_member_types($me, [])) === 8);
    check('employees can never need a membership', save_member_types($me, ['EMPLOYEE_needs_membership' => '1'] + $t) === [] && (int) $one("SELECT needs_membership FROM dbo.libsys_member_types WHERE name='EMPLOYEE'") === 0);
} catch (Throwable $e) { check('no crash', false, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
echo "passed $ok, failed $bad; tables same as before: ", $snap() === $before ? 'yes' : 'NO', "\n";

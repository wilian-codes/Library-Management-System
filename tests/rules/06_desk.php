<?php
require __DIR__ . '/../helpers/support.php';
$root = $argv[1];
date_default_timezone_set('Asia/Manila');
foreach (['connection/database', 'services/http', 'services/format', 'services/query', 'services/settings', 'services/audit', 'services/desk', 'services/qr'] as $f) { require_once "$root/$f.php"; }
$pdo = db(); $pdo->exec('SET LOCK_TIMEOUT 5000');
$dir = "$root/storage/mail"; $oldMail = glob("$dir/*.txt") ?: [];
$take = function () use ($dir, $oldMail) { $o = []; foreach (array_diff(glob("$dir/*.txt") ?: [], $oldMail) as $f) { $o[] = file_get_contents($f); unlink($f); } return $o; };
$one = fn($s) => $pdo->query($s)->fetchColumn();
$tables = ['loans', 'borrow_sessions', 'book_copies', 'users', 'memberships', 'transactions', 'penalties', 'notifications', 'audit_logs'];
$snap = fn() => implode('/', array_map(fn($t) => $one("SELECT CONCAT(COUNT(*),':',CHECKSUM_AGG(BINARY_CHECKSUM(*))) FROM dbo.libsys_$t"), $tables));
$log = fn() => $pdo->query('SELECT TOP 1 user_id, action, module, old_values o, new_values n FROM dbo.libsys_audit_logs ORDER BY log_id DESC')->fetch();
$undo = function (callable $f) use ($pdo, $take) { $pdo->exec('SAVE TRANSACTION u'); $f(); $pdo->exec('ROLLBACK TRANSACTION u'); $take(); };
$M = fn($n) => load_member('u.email', "$n@example.com");
$staff = fn($n) => ['user_id' => $M($n)['user_id'], 'role' => $M($n)['role']];
$fresh = fn($k = 1) => array_map('intval', $pdo->query("SELECT TOP $k MIN(copy_id) FROM dbo.libsys_book_copies WHERE status='AVAILABLE' AND place='SHELF' GROUP BY book_id ORDER BY book_id DESC")->fetchAll(PDO::FETCH_COLUMN));
$st = fn($c) => $one("SELECT CONCAT(status,'+',place) FROM dbo.libsys_book_copies WHERE copy_id=$c");
$err = fn($r, $t) => isset($r['error']) && str_contains($r['error'], $t);
$before = $snap(); begin_test($pdo);
try {
    [$L, $S, $A] = [$staff('librarian'), $staff('shelf'), $staff('admin')];
    echo "-- card and QR\n"; $key = str_repeat('k', 32); $pid = $M('ben.santos')['public_id']; $now = time();
    $code = card_number($pid); check('card number: 12 characters in 3 groups, from the public id', preg_match('/^[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}$/', $code) === 1 && str_starts_with(strtoupper(str_replace('-', '', $pid)), str_replace('-', '', $code)));
    check('finds its member, typed any way', find_card($code) === $pid && find_card(strtolower($code)) === $pid && find_card(str_replace('-', '', $code)) === $pid && find_card(" $code ") === $pid, (string) find_card($code));
    check('rubbish and unknown numbers find nobody', find_card('0000-0000-0000') === null && find_card('LIBM:X') === null && find_card("$code\nx") === null && find_card('') === null && find_card(substr($code, 0, 9)) === null && find_card("x' OR 1=1--") === null);
    $m = qr_matrix($code); $svg = qr_svg($code);
    check('card QR is small and square (version 2 at most), every cell dark or light', count($m) <= 25 && array_filter($m, fn($r) => count($r) !== count($m) || array_filter($r, fn($c) => !is_bool($c)) !== []) === [], (string) count($m));
    check('QR is plain SVG markup: no <style>, no data: address (the CSP blocks both)', str_starts_with($svg, '<svg') && !str_contains($svg, '<style') && !str_contains($svg, 'data:') && str_contains($svg, 'fill="#fff"'));
    check('QR codes differ per text, and refuse empty text', qr_matrix($code) !== qr_matrix('0000-0000-0000') && (function () { try { qr_svg(''); return false; } catch (InvalidArgumentException) { return true; } })());

    echo "-- who may borrow\n"; $P = fn($n, $b = []) => borrow_problems($M($n), $b);
    check('Ben may', $P('ben.santos') === [], implode($P('ben.santos'))); check('Dino: overdue', $P('dino.garcia') === ['They have an overdue book.'], implode($P('dino.garcia')));
    check('Mark: suspended', str_contains(implode($P('mark.reyes')), 'Suspended until')); check('Gina: only the replacement (a Lost book gives no suspension)', count($P('gina.flores')) === 1 && str_contains(implode($P('gina.flores')), 'replace')); check('Jon: HR', str_contains(implode($P('jon.navarro')), 'HR'));
    check('Hugo: pause does not stop the desk', $P('hugo.castro') === []); check('Mia: not active, no ID', count($P('mia.salazar')) === 2, implode($P('mia.salazar'))); check('Nico: ID', $P('nico.valdez') === ['Check their company ID first.']);
    check('Amy may, Bob may', $P('amy.stone') === [] && $P('bob.hill') === []); check('Cora: no membership', $P('cora.lake') === ['They have no active membership.']); check('Dan: suspended', count($P('dan.field')) === 1); check('staff may', $P('librarian') === [] && $P('admin') === []);
    check('limit', $P('felix.tan', [999999]) === ['The limit is 3 books.'] && $P('amy.stone', [999999]) === ['The limit is 2 books.'] && $P('ben.santos', [999999]) === [] && count($P('ben.santos', [999998, 999999])) === 1);
    $bb = counted_loans($M('ben.santos')['user_id'])[0]['book_id']; check('same title', str_contains(implode($P('ben.santos', [$bb])), 'same title') && str_contains(implode($P('hugo.castro', [5, 5])), 'same title'));
    $undo(function () use ($pdo, $P) { $pdo->exec("UPDATE e SET is_active=0 FROM dbo.libsys_employees e JOIN dbo.libsys_users u ON u.employee_id=e.employee_id WHERE u.email='ben.santos@example.com'"); check('employee left', $P('ben.santos') === ['They are not an active employee.']); });
    $undo(function () use ($pdo, $P) { $pdo->exec("UPDATE p SET starts_at=DATEADD(DAY,-9,GETDATE()), ends_at=DATEADD(SECOND,-1,GETDATE()) FROM dbo.libsys_penalties p JOIN dbo.libsys_users u ON u.user_id=p.user_id WHERE u.email='mark.reyes@example.com' AND type='SUSPENSION'"); check('ended suspension', $P('mark.reyes') === []); });

    echo "-- checkout\n"; $kaye = $M('kaye.torres')['user_id']; [$c1, $c2, $c3, $c4] = $fresh(4);
    $r = check_out($L, $kaye, [$c1, $c2]); check('two books', isset($r['receipt']) && count($r['receipt']['lines']) === 2 && !isset($r['messages']), json_encode($r)); $s = open_session($kaye);
    check('due in 14 days, end of day', $s['due_at'] === date('Y-m-d', strtotime('+14 days')) . ' 23:59:59', $s['due_at']); check('copies are out', $st($c1) === 'ON_LOAN+OUT');
    check('issued by the librarian, logged', (int) $one("SELECT issued_by FROM dbo.libsys_loans WHERE copy_id=$c1 AND status='BORROWED'") === $L['user_id'] && $log()['action'] === 'CHECKOUT');
    $m = $take(); check('receipt in the app and by email', count($m) === 1 && str_contains($m[0], 'Checkout receipt') && $one("SELECT TOP 1 CONCAT(type, CASE WHEN emailed_at IS NULL THEN '-' ELSE '+' END) FROM dbo.libsys_notifications WHERE user_id=$kaye ORDER BY notification_id DESC") === 'CHECKOUT_RECEIPT+');
    $pdo->exec("UPDATE dbo.libsys_borrow_sessions SET due_at='" . date('Y-m-d', strtotime('+5 days')) . " 23:59:59' WHERE user_id=$kaye AND status='OPEN'");
    check('added book shares the due date', isset(check_out($L, $kaye, [$c3])['receipt']) && open_session($kaye)['due_at'] === date('Y-m-d', strtotime('+5 days')) . ' 23:59:59' && count(counted_loans($kaye)) === 3);
    check('over the limit saves nothing', $err(check_out($L, $kaye, [$c4]), 'limit') && $st($c4) === 'AVAILABLE+SHELF'); check('same book twice counts once', isset(check_out($L, $M('iris.mendoza')['user_id'], [$c4, $c4])['receipt']));
    check('empty basket', $err(check_out($L, $kaye, []), 'Scan a book'));
    $by = fn($s) => (int) $one("SELECT TOP 1 copy_id FROM dbo.libsys_book_copies WHERE $s"); $iris = $M('iris.mendoza')['user_id'];
    foreach (["status='ON_HOLD'" => 'Someone else is waiting', "copy_id=$c1" => 'on loan to someone else', "copy_id=$c4" => 'Already on their account', "status='LOST'" => 'marked Lost', "status='REPAIR'" => 'under repair'] as $w => $t) { $x = check_out($L, $iris, [$by($w)]); check("refused: $t ($w)", $err($x, $t), json_encode($x)); }
    $undo(function () use ($pdo, $L, $iris, $fresh, $err) { $c = $fresh()[0]; $pdo->exec("UPDATE dbo.libsys_book_copies SET deleted_at=GETDATE() WHERE copy_id=$c"); check('refused: withdrawn', $err(check_out($L, $iris, [$c]), 'withdrawn')); });
    $undo(function () use ($L, $iris, $by, $st, $one) { $c = $by("status='MISSING'"); check('missing copy is found and lent', isset(check_out($L, $iris, [$c])['receipt']) && $st($c) === 'ON_LOAN+OUT' && $one("SELECT missing_since FROM dbo.libsys_book_copies WHERE copy_id=$c") === null); });
    $undo(function () use ($L, $iris, $by) { foreach (['JUST_RETURNED', 'HOLD_SHELF'] as $p) { $c = $by("status='AVAILABLE' AND place='$p'"); check("from $p", isset(check_out($L, $iris, [$c])['receipt'])); } });
    $ana = $M('ana.cruz')['user_id']; $hold = counted_loans($ana)[0];
    check('pickup of a hold', isset(check_out($L, $ana, [$hold['copy_id']])['receipt']) && $one("SELECT status FROM dbo.libsys_loans WHERE loan_id={$hold['loan_id']}") === 'BORROWED' && $one("SELECT channel FROM dbo.libsys_loans WHERE loan_id={$hold['loan_id']}") === 'ONLINE'); check('pickup sets a full due date', open_session($ana)['due_at'] === date('Y-m-d', strtotime('+14 days')) . ' 23:59:59');
    $ella = $M('ella.ramos')['user_id']; check('own request before it was pulled', isset(check_out($L, $ella, [counted_loans($ella)[0]['copy_id']])['receipt']) && count(counted_loans($ella)) === 2);
    foreach (['dino.garcia', 'mark.reyes', 'cora.lake', 'nico.valdez'] as $n) { $c = $fresh()[0]; check("$n can't", isset(check_out($L, $M($n)['user_id'], [$c])['error']) && $st($c) === 'AVAILABLE+SHELF'); }
    check('own account', $err(check_out($L, $L['user_id'], [$fresh()[0]]), 'own account') && $err(check_out($A, $A['user_id'], [$fresh()[0]]), 'own account'));
    check('shelf assistant: staff yes, members no', isset(check_out($S, $L['user_id'], [$fresh()[0]])['receipt']) && $err(check_out($S, $M('ben.santos')['user_id'], [$fresh()[0]]), 'only check out books to other staff')); check('unknown member', isset(check_out($L, 999999, [$fresh()[0]])['error']));

    echo "-- return\n"; $take();
    $r = check_in($L, [$c1 => 'OK']); check('on time', isset($r['receipts']) && str_contains($r['receipts'][0]['lines'][0], 'returned on time'), json_encode($r)); check('Just returned shelf, borrowing stays open', $st($c1) === 'AVAILABLE+JUST_RETURNED' && open_session($kaye) !== null);
    $x = $pdo->query("SELECT status, returned_via, return_condition, received_by FROM dbo.libsys_loans WHERE copy_id=$c1 AND status='RETURNED'")->fetch(); check('saved', array_values($x) === ['RETURNED', 'DESK', 'OK', $L['user_id']], json_encode($x)); check('emailed', count($take()) === 1);
    check('damaged and unusable go to repair', isset(check_in($S, [$c2 => 'DAMAGED', $c3 => 'DAMAGED'])['receipts']) && $st($c2) === 'REPAIR+REPAIR_SHELF' && $st($c3) === 'REPAIR+REPAIR_SHELF' && $one("SELECT condition FROM dbo.libsys_book_copies WHERE copy_id=$c2") === 'DAMAGED' && $one("SELECT return_condition FROM dbo.libsys_loans WHERE copy_id=$c3 AND status='RETURNED'") === 'DAMAGED');
    check('last book closes the borrowing', open_session($kaye) === null); check('a new one gets a new date', isset(check_out($L, $kaye, [$c1])['receipt']) && open_session($kaye)['due_at'] === date('Y-m-d', strtotime('+14 days')) . ' 23:59:59');
    $dino = $M('dino.garcia')['user_id']; $d = array_column(counted_loans($dino), 'copy_id'); $r = check_in($L, array_fill_keys($d, 'OK')); check('3 days late', substr_count(implode($r['receipts'][0]['lines']), '3 days late') === 2, json_encode($r)); check('suspended 3 days, 1 strike', str_contains(implode($P('dino.garcia')), 'Suspended until ' . format_date(date('Y-m-d', strtotime('+3 days')))) && strike_count($dino) === 1, implode($P('dino.garcia')));
    check('not on loan', $err(check_in($L, [$fresh()[0] => 'OK']), 'Not on loan') && $err(check_in($L, [$by("status='LOST'") => 'OK']), 'marked Lost') && $err(check_in($L, [$by("status='ON_HOLD'") => 'OK']), 'Not on loan'));
    $lc = counted_loans($L['user_id'])[0]['copy_id']; check('own loan', $err(check_in($L, [$lc => 'OK']), 'own loan') && isset(check_in($S, [$lc => 'OK'])['receipts'])); check('bad condition, empty, unknown copy', isset(check_in($L, [$c4 => 'X'])['error'], check_in($L, [])['error'], check_in($L, [999999 => 'OK'])['error']));
    $two = [counted_loans($M('ben.santos')['user_id'])[0]['copy_id'] => 'OK', counted_loans($M('amy.stone')['user_id'])[0]['copy_id'] => 'OK']; $r = check_in($L, $two); check('two borrowers, two receipts', count($r['receipts']) === 2 && count(array_unique(array_column($r['receipts'], 'name'))) === 2);
    $undo(function () use ($L, $c4, $fresh, $err, $st) { check('one bad book saves nothing', $err(check_in($L, [$c4 => 'OK', $fresh()[0] => 'OK']), 'Not on loan') && $st($c4) === 'ON_LOAN+OUT'); });

    echo "-- closing moves waiting requests (CLAUDE.md 5.4)\n"; // Ella: 1 borrowed, 1 requested
    $old = open_session($ella)['session_id']; $bor = array_values(array_filter(counted_loans($ella), fn($l) => $l['status'] === 'BORROWED'))[0]['copy_id']; check_in($L, [$bor => 'OK']); $new = open_session($ella);
    check('request moved to a new borrowing', $new !== null && $new['session_id'] !== $old && $new['due_at'] === null && count(counted_loans($ella)) === 1 && $one("SELECT status FROM dbo.libsys_borrow_sessions WHERE session_id=$old") === 'CLOSED');
    check('one open borrowing each', (int) $one("SELECT COUNT(*) FROM (SELECT user_id FROM dbo.libsys_borrow_sessions WHERE status='OPEN' GROUP BY user_id HAVING COUNT(*)>1) x") === 0);

    echo "-- renew\n"; $R = fn($n) => renew($M($n)['user_id'], $M($n)['user_id']); $ben = $M('ben.santos')['user_id']; $due = open_session($ben)['due_at'];
    check('adds 14 days', isset($R('ben.santos')['due']) && open_session($ben)['due_at'] === date('Y-m-d H:i:s', strtotime("$due +14 days")) && $log()['action'] === 'RENEW'); check('once', $err($R('ben.santos'), 'already renewed') && $err($R('felix.tan'), 'already renewed'));
    $undo(function () use ($pdo, $R, $M, $err, $fresh, $L) { $c = $M('carla.lim')['user_id']; $pdo->exec("UPDATE dbo.libsys_borrow_sessions SET due_at=DATEADD(DAY,-1,due_at) WHERE user_id=$c AND status='OPEN'; UPDATE dbo.libsys_borrow_sessions SET due_at=DATEADD(DAY,-1,due_at) WHERE user_id=$c AND status='OPEN'"); check('overdue', $err($R('carla.lim'), 'overdue')); });
    check('nothing out', $err($R('hugo.castro'), 'no books') && $err($R('leo.aquino'), 'no books')); $undo(function () use ($pdo, $R, $M, $err) { $pdo->exec("UPDATE dbo.libsys_memberships SET status='CANCELLED' WHERE user_id={$M('amy.stone')['user_id']}"); check('outsider without membership', $err($R('amy.stone'), 'membership')); });
    $undo(function () use ($pdo, $R, $M) { $c = $M('carla.lim')['user_id']; $pdo->exec("INSERT INTO dbo.libsys_penalties (user_id,type,reason,ends_at) VALUES ($c,'SUSPENSION','x',DATEADD(DAY,5,GETDATE()))"); check('suspension does not stop it', isset($R('carla.lim')['due'])); });

    echo "-- ID check, search, panel\n"; $nico = $M('nico.valdez')['user_id'];
    check('ID check', check_identity($L, $nico) === null && $P('nico.valdez') === [] && $log()['action'] === 'ID_CHECK'); check('only employees, never yourself', check_identity($L, $M('amy.stone')['user_id']) !== null && check_identity($L, $L['user_id']) !== null);
    check('search', count(search_members('santos')) === 1 && count(search_members('MOCK-0006')) === 1 && search_members('%') === [] && search_members("' OR 1=1--") === [] && !str_contains(json_encode(search_members('santos')), '@'));
    $p = payment_panel($L, $M('finn.rivers')); check('payment panel: plans for outsiders only', count($p['plans']) === 2 && payment_panel($L, $M('ben.santos'))['plans'] === [] && !str_contains(json_encode($p), '@') && !isset(member_panel($L, $M('finn.rivers'))['plans'])); check('desk panel: says a payment waits, under Transactions', str_contains((string) member_panel($L, $M('finn.rivers'))['pay_note'], 'Transactions') && member_panel($L, $M('ben.santos'))['pay_note'] === null); check('panel: own account has no actions', (function () use ($L, $M) { $p = member_panel($L, $M('librarian')); return !$p['can_renew'] && str_contains($p['problems'][0], 'own account'); })());
    check('panel: assistant has no cash or renew', (function () use ($S, $M) { return payment_panel($S, $M('bob.hill'))['plans'] === [] && !member_panel($S, $M('bob.hill'))['can_renew']; })());
    $_SESSION = []; serve_member($M('bob.hill')); check('served member must match the screen', served_member($M('bob.hill')['public_id'])['user_id'] === $M('bob.hill')['user_id'] && served_member($pid) === null && served_member(null) === null && served_member(['x']) === null);
    $c = find_copy($fresh()[0]); check('scan by barcode, by call number, unknown, twice', isset(scan_for_checkout($M('hugo.castro'), $c['accession_no'], [])['item'], scan_for_checkout($M('hugo.castro'), $c['call_no'], [])['item'], scan_for_checkout($M('hugo.castro'), 'NOPE', [])['error'], scan_for_checkout($M('hugo.castro'), $c['call_no'], [$c['copy_id']])['error']));
    $o = find_copy($c4); check('return scan asks when typed', scan_for_return($L, $o['call_no'], [])['item']['typed'] === true && scan_for_return($L, $o['accession_no'], [])['item']['typed'] === false); check('sent ids cleaned', sent_copies(['5', 'x', '-1', ['7']]) === [5] && sent_copies('5') === []);

    echo "-- cash memberships\n"; $take(); $pdo->exec("UPDATE dbo.libsys_memberships SET ends_at = DATEADD(DAY, 10, GETDATE()) WHERE user_id = {$M('hank.forest')['user_id']} AND status = 'ACTIVE'"); $plan = active_plans()[0]; $cora = $M('cora.lake')['user_id']; $sell = fn($n, $p = null, $by = null) => sell_membership($by ?? $L, $M($n)['user_id'], $plan['plan_id'], $p ?? $plan['price']);
    $r = $sell('cora.lake'); check('sold', isset($r['receipt']), json_encode($r)); check('works right away, as a renewal', has_active_membership($cora) && $P('cora.lake') === [] && $one("SELECT TOP 1 type FROM dbo.libsys_transactions WHERE user_id=$cora ORDER BY transaction_id DESC") === 'RENEWAL'); check('receipt emailed', count($take()) === 1);
    $e = $one("SELECT MAX(ends_at) FROM dbo.libsys_memberships WHERE user_id=$cora AND status='ACTIVE'"); check('one month', abs(strtotime($e) - strtotime('+1 month')) < 120, $e); check('renewing is refused until its last 30 days', $err($sell('cora.lake'), 'Renewing opens on') && str_contains(choose_plan($cora, $plan['plan_id'], (string) $plan['price'])[''] ?? '', 'Renewing opens on'));
    $pdo->exec("UPDATE dbo.libsys_memberships SET ends_at = DATEADD(DAY, 20, CAST(GETDATE() AS DATE)) WHERE user_id = $cora AND status = 'ACTIVE'"); $e = $one("SELECT MAX(ends_at) FROM dbo.libsys_memberships WHERE user_id=$cora AND status='ACTIVE'"); check('in its last days: allowed', buy_problem($M('cora.lake')) === null); $sell('cora.lake'); check('early renewal starts when the first ends', $one("SELECT MAX(starts_at) FROM dbo.libsys_memberships WHERE user_id=$cora AND status='ACTIVE'") === $e);
    check('new member', isset($sell('finn.rivers')['receipt']) && $one("SELECT TOP 1 type FROM dbo.libsys_transactions WHERE user_id={$M('finn.rivers')['user_id']} ORDER BY transaction_id DESC") === 'NEW_MEMBERSHIP');
    check('refused: changed price, employee, pending payment, unsettled book', $err($sell('hank.forest', '1.00'), 'price') && $err($sell('ben.santos'), 'does not need') && $err($sell('eve.woods'), 'not finished') && $err($sell('gail.brooks'), 'settle')); check('refused: no such plan', $err(sell_membership($L, $M('hank.forest')['user_id'], 999999, '100'), 'plan'));

    echo "-- a plan chosen online, paid at the desk\n"; $take(); $plans = active_plans(); $hank = $M('hank.forest')['user_id']; $ms = fn($id) => $one("SELECT status FROM dbo.libsys_memberships WHERE membership_id=$id");
    $undo(function () use ($L, $M, $hank, $plans, $ms, $err, $one, $take) {
        check('choose a plan', choose_plan($hank, $plans[0]['plan_id'], (string) $plans[0]['price']) === [] && desk_plan($hank)['plan_id'] === $plans[0]['plan_id']);
        check('nothing paid yet: no payment row', (int) $one("SELECT COUNT(*) FROM dbo.libsys_transactions WHERE user_id=$hank AND status='PENDING'") === 0);
        check('a second choice refused', isset(choose_plan($hank, $plans[1]['plan_id'], (string) $plans[1]['price'])['']));
        $p = payment_panel($L, $M('hank.forest')); check('payment panel shows it first, marked', str_contains((string) $p['chosen'], $plans[0]['name']) && $p['plans'][0]['chosen'] && $p['plans'][0]['id'] === $plans[0]['plan_id'] && str_contains((string) member_panel($L, $M('hank.forest'))['pay_note'], $plans[0]['name']));
        $chosen = desk_plan($hank)['membership_id'];
        check('paid at the desk: that membership starts', isset(sell_membership($L, $hank, $plans[0]['plan_id'], (string) $plans[0]['price'])['receipt']) && $ms($chosen) === 'ACTIVE' && has_active_membership($hank) && desk_plan($hank) === null && count($take()) === 1);
    });
    $undo(function () use ($L, $hank, $plans, $ms) {
        choose_plan($hank, $plans[0]['plan_id'], (string) $plans[0]['price']); $chosen = desk_plan($hank)['membership_id'];
        sell_membership($L, $hank, $plans[1]['plan_id'], (string) $plans[1]['price']);
        check('paid for another plan: the choice is dropped', $ms($chosen) === 'CANCELLED' && has_active_membership($hank) && desk_plan($hank) === null);
    });
    $undo(function () use ($hank, $plans, $ms, $M) {
        choose_plan($hank, $plans[0]['plan_id'], (string) $plans[0]['price']); $chosen = desk_plan($hank)['membership_id'];
        check('cancel the choice', cancel_desk_plan($hank) === [] && $ms($chosen) === 'CANCELLED' && isset(cancel_desk_plan($hank)['']));
        check('refused: changed price, employee, no such plan', isset(choose_plan($hank, $plans[0]['plan_id'], '1.00')['']) && str_contains(choose_plan($M('ben.santos')['user_id'], $plans[0]['plan_id'], (string) $plans[0]['price'])[''] ?? '', 'does not need') && isset(choose_plan($hank, 999999, '100')['']));
    });

    echo "-- voids\n"; $tx = fn($n) => (string) $one("SELECT TOP 1 public_id FROM dbo.libsys_transactions WHERE user_id={$M($n)['user_id']} AND status='PAID' ORDER BY transaction_id DESC"); $why = ['reason' => 'Wrong member'];
    check('not the recorder, needs a reason', isset(void_payment($L, $tx('finn.rivers'), $why)['']) && isset(void_payment($A, $tx('finn.rivers'), [])['reason'])); check('void', void_payment($A, $tx('finn.rivers'), $why) === [] && !has_active_membership($M('finn.rivers')['user_id']) && $log()['action'] === 'VOID');
    check('online or unknown not voided', isset(void_payment($A, (string) $one("SELECT TOP 1 public_id FROM dbo.libsys_transactions WHERE method='ONLINE' AND status='PAID'"), $why)['']) && isset(void_payment($A, 'x', $why)['']) && isset(void_payment($A, '00000000-0000-0000-0000-000000000000', $why)['']));
    $hank = $M('hank.forest')['user_id']; $lost = (string) $one("SELECT public_id FROM dbo.libsys_transactions WHERE user_id=$hank AND type='LOST_BOOK'"); check('voided lost-book payment: replacement is owed again', void_payment($A, $lost, $why) === [] && str_contains(implode($P('hank.forest')), 'replace a book')); check('twice refused', isset(void_payment($A, $lost, $why)['']));
    $undo(function () use ($pdo, $A, $M, $tx, $why, $one, $by) { $amy = $M('amy.stone')['user_id']; $s = open_session($amy)['session_id']; $c = (int) $one("SELECT MIN(copy_id) FROM dbo.libsys_book_copies WHERE status='AVAILABLE' AND place='SHELF'"); $pdo->exec("UPDATE dbo.libsys_book_copies SET status='REQUESTED' WHERE copy_id=$c; INSERT INTO dbo.libsys_loans (session_id,copy_id,channel,status) VALUES ($s,$c,'ONLINE','REQUESTED')"); void_payment($A, $tx('amy.stone'), $why); check('void cancels waiting requests, books out stay', $one("SELECT status FROM dbo.libsys_loans WHERE copy_id=$c AND session_id=$s") === 'CANCELLED' && $one("SELECT status FROM dbo.libsys_book_copies WHERE copy_id=$c") === 'AVAILABLE' && count(counted_loans($amy)) === 1 && open_session($amy) !== null); });
    check('list', list_payments('', '', '', 1)['total'] >= 11 && list_payments('hank', 'VOIDED', 'CASH', 1)['total'] === 2 && list_payments('%', '', '', 1)['total'] === 0);

    echo "-- everything still agrees\n";
    check('copies and loans', (int) $one("SELECT COUNT(*) FROM dbo.libsys_loans l JOIN dbo.libsys_book_copies c ON c.copy_id=l.copy_id WHERE l.status IN " . ACTIVE_LOANS . " AND c.status<>CASE l.status WHEN 'BORROWED' THEN 'ON_LOAN' ELSE l.status END") === 0 && (int) $one("SELECT COUNT(*) FROM dbo.libsys_book_copies c WHERE c.status IN ('REQUESTED','ON_HOLD','ON_LOAN') AND NOT EXISTS (SELECT 1 FROM dbo.libsys_loans l WHERE l.copy_id=c.copy_id AND l.status IN " . ACTIVE_LOANS . ')') === 0);
    check('open and closed borrowings', (int) $one("SELECT COUNT(*) FROM dbo.libsys_borrow_sessions s WHERE (CASE WHEN EXISTS (SELECT 1 FROM dbo.libsys_loans l WHERE l.session_id=s.session_id AND l.status IN " . ACTIVE_LOANS . ") THEN 'OPEN' ELSE 'CLOSED' END) <> s.status") === 0);
    check('nobody served themselves', (int) $one('SELECT COUNT(*) FROM dbo.libsys_loans l JOIN dbo.libsys_borrow_sessions s ON s.session_id=l.session_id WHERE l.issued_by=s.user_id OR l.received_by=s.user_id') === 0);
} catch (Throwable $e) { check('no crash', false, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } $take(); }
echo "passed $ok, failed $bad; tables same as before: ", $snap() === $before ? 'yes' : 'NO', "\n";

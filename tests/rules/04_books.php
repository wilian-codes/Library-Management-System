<?php
require __DIR__ . '/../helpers/support.php';
$root = $argv[1];
date_default_timezone_set('Asia/Manila');
foreach (['connection/database', 'services/format', 'services/query', 'services/settings', 'services/audit', 'services/copies'] as $f) { require_once "$root/$f.php"; }
$pdo = db(); $pdo->exec('SET LOCK_TIMEOUT 5000');
$one = fn($s) => $pdo->query($s)->fetchColumn();
$snap = fn() => implode('/', array_map(fn($t) => $one("SELECT CONCAT(COUNT(*),':',CHECKSUM_AGG(BINARY_CHECKSUM(*))) FROM dbo.libsys_$t"), ['books', 'book_copies', 'authors', 'book_authors', 'audit_logs', 'shelves', 'penalties']));
$log = fn() => $pdo->query('SELECT TOP 1 user_id, action, module, record_id, old_values o, new_values n FROM dbo.libsys_audit_logs ORDER BY log_id DESC')->fetch();
$undo = function (callable $f) use ($pdo) { $pdo->exec('SAVE TRANSACTION u'); $f(); $pdo->exec('ROLLBACK TRANSACTION u'); };
$cat = fn($c) => (int) $one("SELECT category_id FROM dbo.libsys_categories WHERE code='$c'");
$before = $snap(); begin_test($pdo);
try {
    $me = ['user_id' => (int) $one("SELECT user_id FROM dbo.libsys_users WHERE email='librarian@example.com'")];
    echo "-- ISBN\n";
    check('13 with dashes', normal_isbn('978-0-7432-5397-1') === null && normal_isbn('978-0-306-40615-7') === '9780306406157');
    check('10 becomes 13', normal_isbn('0-306-40615-2') === '9780306406157'); check('10 ending in X', normal_isbn('080442957x') === '9780804429573', (string) normal_isbn('080442957x'));
    check('wrong digits and rubbish', array_filter(array_map('normal_isbn', ['9780306406158', '0306406153', '', 'abc', '97803064061570', "978'--"])) === []);
    $g = read_google_book(json_encode(['items' => [['id' => 'abc_-1', 'volumeInfo' => ['title' => "A\x07 B", 'authors' => ['X', 'Y', ['z']], 'publishedDate' => '2004-05', 'pageCount' => 0, 'description' => "<b>Hi</b>\nthere", 'language' => 'en', 'publisher' => ['x']]]]]));
    check('Google answer cleaned', $g['book']['title'] === 'A B' && $g['book']['authors'] === "X\nY" && $g['book']['published_year'] === '2004' && $g['book']['pages'] === '' && $g['book']['description'] === "Hi\nthere" && $g['book']['publisher'] === '', json_encode($g));
    foreach (['nothing found' => '{"totalItems":0}', 'not JSON' => '<html>', 'odd JSON' => '{"items":[1]}', 'odd info' => '{"items":[{"volumeInfo":"x"}]}'] as $n => $b) { check("Google: $n", isset(read_google_book($b)['error'])); }
    $r = lookup_isbn('9780306406157'); check('live lookup gives a book or a clear message: ' . ($r['error'] ?? $r['book']['title']), isset($r['error']) || isset($r['book']['title']));

    echo "-- list\n";
    check('60 books, 3 pages', list_books('', 0, 1)['total'] === 60 && list_books('', 0, 1)['pages'] === 3);
    check('search title, author, call number, barcode', list_books('rye baker', 0, 1)['total'] === 1 && list_books('peter reinhart', 0, 1)['total'] === 2 && list_books('COOK 1', 0, 1)['total'] === 1 && list_books('LIB000001', 0, 1)['total'] === 1);
    check('category, and % is plain text', list_books('', $cat('SAFE'), 1)['total'] === 12 && list_books('%', 0, 1)['total'] === 0 && list_books("' OR 1=1--", 0, 1)['total'] === 0);
    $r = list_books('Artisan Bread in Five', 0, 1)['rows'][0]; check('authors and counts', $r['authors'] === 'Jeff Hertzberg, Zoë François' && $r['copies'] === 3, json_encode($r));

    echo "-- add a book\n";
    $f = ['title' => 'Test Book', 'subtitle' => '', 'authors' => "New Person\npeter REINHART\nnew person\n\n", 'category_id' => (string) $cat('BAKE'), 'resource_type' => 'BOOK', 'isbn' => '0-306-40615-2', 'published_year' => '2020', 'pages' => '', 'description' => "Line 1\r\nLine 2", 'language' => 'en', 'publisher' => ' P '];
    check('saved', save_book($me, null, $f, $id) === [] && $id > 0); $b = find_book($id);
    check('values', [$b['title'], $b['isbn'], $b['subtitle'], $b['published_year'], $b['pages'], $b['description'], $b['publisher']] === ['Test Book', '9780306406157', null, 2020, null, "Line 1\nLine 2", 'P'], json_encode($b));
    check('existing author reused, repeats joined', book_author_names($id) === ['New Person', 'Peter Reinhart'] && (int) $one("SELECT COUNT(*) FROM dbo.libsys_authors WHERE name='Peter Reinhart'") === 1);
    check('logged', $log()['action'] === 'CREATE' && $log()['record_id'] === (string) $id);
    check('same ISBN refused, also as 13', isset(save_book($me, null, ['isbn' => '9780306406157'] + $f)['isbn']));
    check('empty form', array_keys(save_book($me, null, [])) === ['title', 'resource_type', 'category_id'], implode(',', array_keys(save_book($me, null, []))));
    check('bad values', array_keys(save_book($me, null, ['isbn' => '123', 'published_year' => '20x', 'pages' => '-1', 'authors' => str_repeat("a\n", 1) . implode("\n", range(1, 11)), 'title' => str_repeat('t', 301), 'category_id' => '999999', 'resource_type' => 'X', 'description' => str_repeat('d', 5001)])) === ['title', 'isbn', 'published_year', 'pages', 'description', 'resource_type', 'category_id', 'authors']);
    check('arrays', count(save_book($me, null, array_map(fn($v) => [$v], $f))) >= 3);
    check('two books without ISBN', save_book($me, null, ['isbn' => ''] + $f, $x1) === [] && save_book($me, null, ['isbn' => ''] + $f, $x2) === []);

    echo "-- copies\n";
    $free = array_values(array_diff(range(1, 40), $pdo->query("SELECT c.copy_no FROM dbo.libsys_book_copies c JOIN dbo.libsys_books b ON b.book_id=c.book_id WHERE b.category_id={$cat('BAKE')} AND c.deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN)));
    $max = (int) $one("SELECT MAX(CAST(SUBSTRING(accession_no,4,9) AS INT)) FROM dbo.libsys_book_copies");
    check('add 2', add_copies($me, $id, ['count' => '2', 'condition' => 'NEW', 'listed_price' => '450.5', 'acquired_at' => date('Y-m-d')]) === []); $c = book_copies($id);
    check('lowest free numbers, next barcodes', array_column($c, 'call_no') === ["BAKE {$free[0]}", "BAKE {$free[1]}"] && array_column($c, 'accession_no') === [sprintf('LIB%06d', $max + 1), sprintf('LIB%06d', $max + 2)], json_encode($c));
    check('available on the Just returned shelf', $c[0]['status'] === 'AVAILABLE' && $c[0]['place'] === 'JUST_RETURNED');
    check('shelf fits the number', (int) $one("SELECT COUNT(*) FROM dbo.libsys_book_copies c JOIN dbo.libsys_shelves s ON s.shelf_id=c.shelf_id WHERE c.deleted_at IS NULL AND c.copy_no NOT BETWEEN s.start_no AND s.end_no") === 0);
    check('typed barcode', add_copies($me, $id, ['count' => '1', 'condition' => 'GOOD', 'accession_no' => 'abc-1']) === [] && (int) $one("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE accession_no='ABC-1'") === 1);
    $undo(function () use ($me, $id) { check('used barcode', isset(add_copies($me, $id, ['count' => '1', 'condition' => 'GOOD', 'accession_no' => 'LIB000001'])['accession_no'])); });
    check('bad copies', array_keys(add_copies($me, $id, ['count' => '21', 'condition' => 'X', 'listed_price' => '-1', 'acquired_at' => '2999-01-01', 'accession_no' => 'a b'])) === ['condition', 'listed_price', 'acquired_at', 'count', 'accession_no'] && isset(add_copies($me, $id, ['count' => '2', 'condition' => 'NEW', 'accession_no' => 'ZZZ'])['accession_no']));
    check('full shelves', (function () use ($me, $id) { add_copies($me, $id, ['count' => '13', 'condition' => 'NEW']); return str_contains(add_copies($me, $id, ['count' => '1', 'condition' => 'NEW'])['count'] ?? '', 'Only 0'); })());
    check('unknown book', add_copies($me, 999999, ['count' => '1', 'condition' => 'NEW']) === BOOK_GONE);
    check('call numbers unique', (int) $one('SELECT COUNT(*) FROM (SELECT call_no FROM dbo.libsys_book_copies WHERE deleted_at IS NULL GROUP BY call_no HAVING COUNT(*)>1) x') === 0);
    $cid = $c[0]['copy_id'];
    check('change', update_copy($me, $cid, ['condition' => 'FAIR', 'listed_price' => '', 'acquired_at' => '']) === [] && find_copy($cid)['condition'] === 'FAIR' && find_copy($cid)['listed_price'] === null);
    $n = $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs'); update_copy($me, $cid, ['condition' => 'FAIR']); check('no change, no log', $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs') === $n);
    update_copy($me, $cid, ['condition' => 'FAIR', 'listed_price' => '0.5']); $n = $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs'); update_copy($me, $cid, ['condition' => 'FAIR', 'listed_price' => '0.50']); check('0.5 and 0.50 are the same price', $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs') === $n);

    echo "-- repair, withdraw, restore\n";
    $rep = (int) $one("SELECT copy_id FROM dbo.libsys_book_copies WHERE status='REPAIR'"); $pdo->exec("UPDATE dbo.libsys_book_copies SET condition='DAMAGED' WHERE copy_id=$rep");
    check('repaired', repair_copy($me, $rep) === [] && array_intersect_key(find_copy($rep), array_flip(['status', 'place', 'condition'])) === ['condition' => 'FAIR', 'status' => 'AVAILABLE', 'place' => 'JUST_RETURNED']); check('not in repair', repair_copy($me, $rep) !== []);
    check('withdraw needs a reason', isset(withdraw_copy($me, $cid, ['reason' => ' '])['reason']));
    foreach (['REQUESTED', 'ON_HOLD', 'ON_LOAN', 'MISSING'] as $s) { check("$s can't be withdrawn", isset(withdraw_copy($me, (int) $one("SELECT TOP 1 copy_id FROM dbo.libsys_book_copies WHERE status='$s'"), ['reason' => 'x'])[''])); }
    $was = find_copy($cid)['call_no'];
    check('withdraw', withdraw_copy($me, $cid, ['reason' => 'Worn out']) === [] && $log()['action'] === 'WITHDRAW' && str_contains($log()['n'], 'Worn out')); check('twice', withdraw_copy($me, $cid, ['reason' => 'x']) === COPY_GONE && update_copy($me, $cid, ['condition' => 'NEW']) === COPY_GONE);
    check('its number is reused', add_copies($me, $id, ['count' => '1', 'condition' => 'NEW']) === [] && (int) $one("SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE call_no='$was' AND deleted_at IS NULL") === 1);
    check('restore refused when shelves are full', str_contains(restore_copy($me, $cid)[''] ?? '', 'full'));
    $c2 = (int) $one("SELECT copy_id FROM dbo.libsys_book_copies WHERE book_id=$id AND deleted_at IS NULL AND call_no<>'$was' ORDER BY copy_no OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY"); $num = find_copy($c2)['call_no']; withdraw_copy($me, $c2, ['reason' => 'x']);
    check('restore gives a free number', restore_copy($me, $cid) === [] && find_copy($cid)['call_no'] === $num && find_copy($cid)['deleted_at'] === null && find_copy($cid)['withdraw_reason'] === null); check('restore an active copy', restore_copy($me, $cid) === COPY_GONE || restore_copy($me, $cid) !== []);
    $lost = (int) $one("SELECT l.copy_id FROM dbo.libsys_penalties p JOIN dbo.libsys_loans l ON l.loan_id=p.loan_id WHERE p.type='REPLACEMENT' AND p.status='ACTIVE' AND l.status='LOST'");
    check('lost copy withdrawn, not restored while owed', withdraw_copy($me, $lost, ['reason' => 'Lost']) === [] && str_contains(restore_copy($me, $lost)[''] ?? '', 'still has to replace'), json_encode(restore_copy($me, $lost)));

    echo "-- change a book\n";
    $n = $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs'); check('no change, no log', save_book($me, $id, $f) === [] && $one('SELECT COUNT(*) FROM dbo.libsys_audit_logs') === $n, json_encode($log()));
    check('change logged', save_book($me, $id, ['title' => 'New title', 'authors' => 'Solo'] + $f) === [] && str_contains($log()['o'], '"title":"Test Book"') && str_contains($log()['n'], 'Solo') && book_author_names($id) === ['Solo']);
    check('emptying a field', save_book($me, $id, ['publisher' => '', 'title' => 'New title', 'authors' => ''] + $f) === [] && find_book($id)['publisher'] === null && book_author_names($id) === []);
    $undo(function () use ($me, $x1, $f, $cat, $log) { check('category of a book without copies', save_book($me, $x1, ['isbn' => '', 'category_id' => (string) $cat('SAFE')] + $f) === [] && find_book($x1)['code'] === 'SAFE'); });
    add_copies($me, $x2, ['count' => '1', 'condition' => 'NEW']);
    $f2 = ['isbn' => '', 'category_id' => (string) $cat('SAFE')] + $f; $dough = (int) $one("SELECT book_id FROM dbo.libsys_books WHERE title='Dough'");
    foreach (rows_of('SELECT copy_id FROM dbo.libsys_book_copies WHERE book_id=? AND deleted_at IS NULL', [$id]) as $k => $row) { if ($k >= 2) { withdraw_copy($me, $row['copy_id'], ['reason' => 'x']); } }
    check('asks to confirm the labels', str_contains(save_book($me, $id, ['isbn' => '0306406152'] + $f2)['category_id'] ?? '', '2 copies'));
    check('moves the copies', save_book($me, $id, ['isbn' => '0306406152', 'relabel' => '1'] + $f2) === []); $nums = array_column(rows_of('SELECT call_no FROM dbo.libsys_book_copies WHERE book_id=? AND deleted_at IS NULL ORDER BY copy_no', [$id]), 'call_no');
    check('new call numbers', count($nums) === 2 && str_starts_with($nums[0], 'SAFE ') && (int) $one("SELECT COUNT(*) FROM dbo.libsys_book_copies c JOIN dbo.libsys_shelves s ON s.shelf_id=c.shelf_id JOIN dbo.libsys_books b ON b.book_id=c.book_id WHERE c.deleted_at IS NULL AND (b.category_id<>s.category_id OR c.copy_no NOT BETWEEN s.start_no AND s.end_no)") === 0, json_encode($nums));
    check('refused while a copy is out', str_contains(save_book($me, $dough, ['title' => 'Dough', 'relabel' => '1'] + $f2)['category_id'] ?? '', 'on loan'));
    check('unknown book', save_book($me, 999999, $f) === BOOK_GONE || isset(save_book($me, 999999, $f)['isbn']));
    check('delete refused with copies', delete_book($me, $id) === ['' => 'Withdraw its copies first.']);
    check('delete', delete_book($me, $x1) === [] && find_book($x1) === null && $log()['action'] === 'DELETE' && delete_book($me, $x1) === BOOK_GONE);
    check('ISBN free after deletion', (function () use ($me, $id, $f, $pdo) { $pdo->exec("UPDATE dbo.libsys_books SET deleted_at=GETDATE() WHERE book_id=$id"); return save_book($me, null, $f, $y) === []; })());
    echo "-- borrowing history of a book\n";
    $loanOf = fn($rows, $id) => array_values(array_filter($rows, fn($r) => (int) $r['loan_id'] === (int) $id))[0] ?? null;
    $mark = fn($call) => $one("SELECT l.loan_id FROM dbo.libsys_loans l JOIN dbo.libsys_book_copies c ON c.copy_id=l.copy_id JOIN dbo.libsys_borrow_sessions s ON s.session_id=l.session_id JOIN dbo.libsys_users u ON u.user_id=s.user_id WHERE u.email='mark.reyes@example.com' AND c.call_no='$call' AND l.status='RETURNED'");
    $bookOf = fn($loan) => (int) $one("SELECT c.book_id FROM dbo.libsys_loans l JOIN dbo.libsys_book_copies c ON c.copy_id=l.copy_id WHERE l.loan_id=$loan");
    $onTime = $mark('BAKE 1'); $late = $mark('BAKE 14');
    $h = $loanOf(book_loan_history($bookOf($onTime)), $onTime); check('on-time loan of a late borrowing: no penalty shown', $h !== null && $h['penalties'] === [] && loan_result($h) === ['ok', 'On time'], json_encode($h));
    $h = $loanOf(book_loan_history($bookOf($late)), $late); check('late loan: the borrowing\'s strike and suspension', $h !== null && array_column($h['penalties'], 'type') === ['STRIKE', 'SUSPENSION'] && loan_result($h) === ['bad', '2 days late'], json_encode($h));
    $lost = (int) $one("SELECT TOP 1 l.loan_id FROM dbo.libsys_loans l JOIN dbo.libsys_penalties p ON p.loan_id=l.loan_id WHERE p.type='REPLACEMENT' AND l.status='LOST'");
    $h = $loanOf(book_loan_history($bookOf($lost)), $lost); check('lost loan: its replacement too', $h !== null && in_array('REPLACEMENT', array_column($h['penalties'], 'type'), true) && loan_result($h) === ['bad', 'Lost'] && str_starts_with(loan_return_note($h), 'Marked lost'));
    $c = (int) $one("SELECT copy_id FROM dbo.libsys_loans WHERE loan_id=$late"); $pdo->exec("UPDATE dbo.libsys_book_copies SET deleted_at=GETDATE(), withdraw_reason='test' WHERE copy_id=$c");
    $h = $loanOf(book_loan_history($bookOf($late)), $late); check('a withdrawn copy keeps its history', $h !== null && $h['copy_withdrawn_at'] !== null);
    $all = book_loan_history($bookOf($late)); check('only loans that went out, newest first', !array_filter($all, fn($r) => $r['borrowed_at'] === null) && (function ($d) { $s = $d; rsort($s); return $s === $d; })(array_column($all, 'borrowed_at')));
    $t = book_use_totals($bookOf($late), $all); check('totals', $t['borrowed'] === count($all) && $t['late'] >= 1 && $t['penalties'] >= 2);
    $none = (int) $one("SELECT TOP 1 b.book_id FROM dbo.libsys_books b WHERE NOT EXISTS (SELECT 1 FROM dbo.libsys_loans l JOIN dbo.libsys_book_copies c ON c.copy_id=l.copy_id WHERE c.book_id=b.book_id)");
    check('a book never borrowed', book_loan_history($none) === [] && book_use_totals($none, [])['borrowed'] === 0);
    check('record_id', array_map('record_id', ['5', '0', '-1', '1e3', "1'", '99999999999', '2147483648', ['1'], null]) === [5, 0, 0, 0, 0, 0, 0, 0, 0]);
} catch (Throwable $e) { check('no crash', false, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
echo "passed $ok, failed $bad; tables same as before: ", $snap() === $before ? 'yes' : 'NO', "\n";

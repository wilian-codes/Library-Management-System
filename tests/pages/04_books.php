<?php
require __DIR__ . '/../helpers/client.php';
$one = fn($s) => db()->query($s)->fetchColumn();
$bk = $one("SELECT book_id FROM dbo.libsys_books WHERE title='Dough'"); $cp = $one("SELECT TOP 1 copy_id FROM dbo.libsys_book_copies WHERE status='AVAILABLE'"); $rp = $one("SELECT copy_id FROM dbo.libsys_book_copies WHERE status='REPAIR'"); $cat = $one("SELECT category_id FROM dbo.libsys_categories WHERE code='BAKE'");
[, $A] = login('librarian@example.com'); $x = $A; $tok = token(http('pages/dashboard.php', null, $x)['body']);
$get = function ($p, $h = []) use ($A) { $j = $A; return http($p, null, $j, $h); };
$post = function ($p, $d) use ($A, $tok) { $j = $A; return http($p, $d + ['csrf_token' => $tok], $j); };
foreach (['pages/books.php' => '60 found', 'pages/books.php?search[]=x&category[]=1' => '60 found', 'pages/books.php?search=%25&category=abc' => 'No books found', 'pages/book.php' => 'Add a book', "pages/book.php?id=$bk" => 'Add copies', "pages/copy.php?id=$cp" => 'Withdraw', "pages/copy.php?id=$rp" => 'Repaired, put on', 'pages/dashboard.php' => 'pages/books.php'] as $p => $t) { $r = $get($p); check("page $p", $r['code'] === 200 && str_contains($r['body'], $t) && !preg_match('/Warning:|Notice:|Fatal|Deprecated:/', $r['body']), $r['code'] . substr(strip_tags($r['body']), 0, 200)); }
$r = $get("pages/copy.php?id=$cp", ["X-Test-Sql: UPDATE dbo.libsys_book_copies SET deleted_at=GETDATE(), withdraw_reason='<i>x' WHERE copy_id=$cp"]); check('withdrawn copy page', $r['code'] === 200 && str_contains($r['body'], 'Restore') && !str_contains($r['body'], '<i>x'));
foreach (['pages/book.php?id=', 'pages/book.php?id=999999', 'pages/book.php?id[]=1', 'pages/copy.php', 'pages/copy.php?id=x'] as $p) { check("$p is 404", $get($p)['code'] === 404); }
foreach (['shelf', 'ben.santos'] as $n) { [, $j] = login("$n@example.com"); $x = $j; $t = token(http('pages/dashboard.php', null, $x)['body']); $c = []; foreach (['pages/books.php', 'pages/book.php', "pages/copy.php?id=$cp"] as $p) { $x = $j; $c[] = http($p, null, $x)['code']; } foreach (['api/books.php', 'api/copies.php', 'api/isbn.php'] as $p) { $x = $j; $c[] = http($p, ['action' => 'delete', 'id' => $bk, 'csrf_token' => $t], $x)['code']; } check("$n refused everywhere", $c === array_fill(0, 6, 403), implode(',', $c)); }
[, $j] = login('admin@example.com'); check('admin can open books', http('pages/books.php', null, $j)['code'] === 200);
foreach (['api/books.php', 'api/copies.php', 'api/isbn.php'] as $p) { $x = $A; check("$p without token", http($p, ['action' => 'delete', 'id' => $bk], $x)['code'] === 403 && $get($p)['code'] === 405); }
$r = $post('api/books.php', ['action' => 'create', 'title' => 'T', 'category_id' => $cat, 'resource_type' => 'BOOK']); check('create answers with the new page', $r['code'] === 200 && preg_match('#pages/book\.php\?id=\d+&done=created$#', json_decode($r['body'], true)['redirect']) === 1, $r['body']);
$r = $post('api/books.php', ['action' => 'create']); check('errors', $r['code'] === 422 && isset(json_decode($r['body'], true)['errors']['title']));
$r = $post('api/books.php', ['action' => 'delete', 'id' => $bk]); check('delete refused', $r['code'] === 422);
$r = $post('api/copies.php', ['action' => 'add', 'book_id' => $bk, 'count' => '2', 'condition' => 'NEW']); check('add copies', $r['code'] === 200, $r['body']);
foreach (['update' => ['condition' => 'GOOD'], 'withdraw' => ['reason' => 'x']] as $a => $d) { $r = $post('api/copies.php', ['action' => $a, 'id' => $cp] + $d); check("copy $a", $r['code'] === 200, $r['body']); }
$r = $post('api/copies.php', ['action' => 'repaired', 'id' => $rp]); check('copy repaired', $r['code'] === 200); $r = $post('api/copies.php', ['action' => 'restore', 'id' => $cp]); check('restore an active copy refused', $r['code'] === 422);
$r = $post('api/isbn.php', ['isbn' => 'x']); check('ISBN: bad', str_contains($r['body'], 'not a valid')); $r = $post('api/isbn.php', ['isbn' => '9780306406157']); check('ISBN: ' . substr($r['body'], 0, 90), $r['code'] === 200);
echo "passed $ok, failed $bad\n";

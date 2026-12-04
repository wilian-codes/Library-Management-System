<?php
// The reader pages: landing page when logged in, borrowing history, library card, membership and the request box.
require __DIR__ . '/../helpers/client.php';
$one = fn($s) => db()->query($s)->fetchColumn();
$sess = []; $toks = [];
foreach (['ben.santos', 'finn.rivers', 'kaye.torres', 'librarian', 'ana.cruz'] as $n) { [, $sess[$n]] = login("$n@example.com"); $x = $sess[$n]; $toks[$n] = token(http('pages/dashboard.php', null, $x)['body']); }
$get = function ($p, $n, $h = []) use ($sess) { $j = $sess[$n]; return http($p, null, $j, $h); };
$post = function ($p, $d, $n, $h = []) use ($sess, $toks) { $j = $sess[$n]; $r = http($p, $d + ['csrf_token' => $toks[$n]], $j, $h); $r['json'] = json_decode($r['body'], true); return $r; };
$fine = fn($r, $t) => $r['code'] === 200 && str_contains($r['body'], $t) && !preg_match('/Warning:|Notice:|Fatal|Deprecated:/', $r['body']);

// Landing page
check('reader: landing page with borrowing', $fine($get('index.php', 'ben.santos'), 'Welcome</span> <span>back,</span> <span>Ben.') && str_contains($get('index.php', 'ben.santos')['body'], 'Borrow a book') && !str_contains($get('index.php', 'ben.santos')['body'], 'auth/signup.php'));
$r = $get('index.php', 'librarian'); check('staff start on the dashboard', $r['code'] === 303 && str_ends_with($r['to'], '/pages/dashboard.php'), $r['code'] . ' ' . $r['to']);
check('staff: catalog with the side menu', $fine($get('pages/catalog.php', 'librarian'), 'class="sidebar"') && str_contains($get('pages/catalog.php', 'librarian')['body'], '60 found'));

// History
$r = $get('pages/history.php', 'ben.santos'); check('history page', $fine($r, 'My borrowing') && str_contains($r['body'], 'data-label="Status"'), substr(strip_tags($r['body']), 0, 300));
$mine = (int) $one("SELECT COUNT(*) FROM dbo.libsys_loans l JOIN dbo.libsys_borrow_sessions s ON s.session_id = l.session_id JOIN dbo.libsys_users u ON u.user_id = s.user_id WHERE u.email = 'ben.santos@example.com'");
check('history: only their own loans', str_contains($r['body'], "$mine found"), "expected $mine");
foreach (['now', 'returned', 'issues'] as $show) { check("history ?show=$show", $fine($get("pages/history.php?show=$show", 'ben.santos'), 'My borrowing')); }
check('history: rubbish filters fall back to all', $fine($get('pages/history.php?show[]=x&page=-4', 'ben.santos'), 'My borrowing') && $fine($get("pages/history.php?show=%27--", 'ben.santos'), 'My borrowing'));
check('history: staff have one too', $fine($get('pages/history.php', 'librarian'), 'My borrowing'));
$j = ''; $r = http('pages/history.php', null, $j); check('history: guests must log in', $r['code'] === 303 && str_contains($r['to'], 'auth/login.php'));

// Card
check('card: name and type', $fine($get('pages/my_card.php', 'ben.santos'), 'Ben Santos') && str_contains($get('pages/my_card.php', 'ben.santos')['body'], 'Member since'));

// Membership
$r = $get('pages/membership.php', 'finn.rivers'); check('membership: what it gives and payments', $fine($r, 'What a membership gives you') && str_contains($r['body'], 'Transaction history') , implode(',', array_filter(['What a membership gives you', 'Transaction history'], fn($t) => !str_contains($r['body'], $t))) . ' ' . (preg_match('/(Warning|Notice|Deprecated|Fatal)[^<]{0,300}/', $r['body'], $w) ? $w[0] : ''));
$paid = (int) $one("SELECT COUNT(*) FROM dbo.libsys_transactions t JOIN dbo.libsys_users u ON u.user_id = t.user_id WHERE u.email = 'bob.hill@example.com'");
[, $bob] = login('bob.hill@example.com'); $r = http('pages/membership.php', null, $bob);
check('membership: every payment is listed', $paid === 0 || substr_count($r['body'], 'data-label="Amount"') === min($paid, 50), "expected $paid");

// Choosing a plan to pay at the desk
$plan = $one("SELECT TOP 1 plan_id FROM dbo.libsys_membership_plans WHERE is_active = 1 AND deleted_at IS NULL ORDER BY months");
$price = $one("SELECT price FROM dbo.libsys_membership_plans WHERE plan_id = $plan");
$fx = $sess['finn.rivers']; $ftok = token(http('pages/membership.php', null, $fx)['body']);
check('membership: plans can be chosen to pay at the desk', str_contains($get('pages/membership.php', 'finn.rivers')['body'], 'Choose, pay at the desk'));
$fx = $sess['finn.rivers']; $r = http('api/membership.php', ['action' => 'choose', 'plan' => $plan, 'price' => $price, 'csrf_token' => $ftok], $fx);
check('choose a plan', $r['code'] === 200 && str_ends_with((string) (json_decode($r['body'], true)['redirect'] ?? ''), 'membership.php?done=chosen'), $r['body']);
$fx = $sess['finn.rivers']; $r = http('api/membership.php', ['action' => 'choose', 'plan' => $plan, 'price' => '1', 'csrf_token' => $ftok], $fx); check('choose: wrong price refused', $r['code'] === 422);
$fx = $sess['finn.rivers']; $r = http('api/membership.php', ['action' => 'choose', 'plan' => $plan, 'price' => $price], $fx); check('choose: needs the token', $r['code'] === 403);
$chosen = ["X-Test-Sql: INSERT INTO dbo.libsys_memberships (user_id, plan_id, status) SELECT user_id, $plan, 'PENDING' FROM dbo.libsys_users WHERE email = 'finn.rivers@example.com'"];
$r = $get('pages/membership.php', 'finn.rivers', $chosen); check('chosen plan: steps to pay at the desk, and cancel', $fine($r, 'Waiting for payment at the desk') && str_contains($r['body'], 'Cancel the plan') && str_contains($r['body'], 'Pay at the desk'));

// Request box
$bk = $one("SELECT TOP 1 b.book_id FROM dbo.libsys_books b WHERE b.deleted_at IS NULL AND EXISTS (SELECT 1 FROM dbo.libsys_book_copies c WHERE c.book_id = b.book_id AND c.status = 'AVAILABLE' AND c.deleted_at IS NULL) ORDER BY b.book_id");
$r = $get("pages/catalog_book.php?id=$bk", 'kaye.torres'); check('book page: add to my request, and the empty cart beside it', $fine($r, 'Add to my request') && str_contains($r['body'], 'id="request_cart"') && str_contains($r['body'], 'Nothing picked yet') && str_contains($r['body'], 'aria-pressed="false"'));
$r = $get('pages/dashboard.php', 'kaye.torres'); check('browsing: an Add button on available books, and the cart', $fine($r, 'class="cart-add"') && str_contains($r['body'], 'id="request_cart"') && substr_count($r['body'], 'class="cart-add"') === (int) $one("SELECT COUNT(DISTINCT b.book_id) FROM dbo.libsys_books b JOIN dbo.libsys_book_copies c ON c.book_id=b.book_id AND c.deleted_at IS NULL AND c.status='AVAILABLE' WHERE b.deleted_at IS NULL"));
$r = $post('api/requests.php', ['action' => 'add', 'book' => $bk, 'cart' => '1'], 'kaye.torres'); check('cart: adding answers with the cart, the page stays', $r['code'] === 200 && $r['json']['listed'] === [(int) $bk] && $r['json']['count'] === 1 && str_contains($r['json']['html'], 'Send request (1 book)') && str_contains($r['json']['html'], 'Pick up'), $r['body']);
check('book page: in my request', str_contains($get("pages/catalog_book.php?id=$bk", 'kaye.torres')['body'], 'aria-pressed="true"'));
$r = $get('pages/history.php', 'kaye.torres'); check('my borrowing: the same cart, with a send button', $fine($r, 'Send request (1 book)') && str_contains($r['body'], 'id="request_cart"'));
$r = $post('api/requests.php', ['action' => 'remove', 'book' => $bk, 'cart' => '1'], 'kaye.torres'); check('cart: taken out', $r['code'] === 200 && $r['json']['listed'] === [] && str_contains($r['json']['html'], 'Nothing picked yet'), $r['body']);
$r = $post('api/requests.php', ['action' => 'add', 'book' => $bk], 'kaye.torres'); check('without the cart: added, back to the book', str_ends_with($r['json']['redirect'], "catalog_book.php?id=$bk&done=listed")); $r = $post('api/requests.php', ['action' => 'remove', 'book' => $bk, 'from' => 'book'], 'kaye.torres'); check('without the cart: taken out on the book page stays there', str_ends_with($r['json']['redirect'], "catalog_book.php?id=$bk&done=unlisted"));
$post('api/requests.php', ['action' => 'add', 'book' => $bk, 'cart' => '1'], 'ben.santos'); $r = $get('pages/history.php', 'ben.santos'); check('cart: the request joins the open borrowing', $fine($r, 'With your books out, '));
check('waiting request: no adding, see it instead', str_contains($get("pages/catalog_book.php?id=$bk", 'ana.cruz')['body'], 'You have a request waiting') && !str_contains($get('pages/dashboard.php', 'ana.cruz')['body'], 'class="cart-add"') && $fine($get('pages/history.php', 'ana.cruz'), 'value="cancel_all"') && str_contains($get('pages/history.php', 'ana.cruz')['body'], 'Your request is waiting.'));
$r = $get('pages/history.php?view=requests', 'ana.cruz'); check('requests tab: one row per request, its books in the Details box', $fine($r, 'view=requests#loans" aria-current="page"') && str_contains($r['body'], 'commandfor="request_0"') && str_contains($r['body'], 'class="request-book"') && str_contains($r['body'], 'Ready at the desk'));
$r = $post('api/requests.php', ['action' => 'add', 'book' => $bk, 'cart' => '1'], 'ana.cruz'); check('waiting request: adding refused, the cart says why', $r['code'] === 422 && str_contains($r['json']['error'], 'request waiting') && str_contains($r['json']['html'], 'Your request is waiting.'), $r['body']);
$r = $post('api/requests.php', ['action' => 'send'], 'kaye.torres'); check('sending an empty list refused', $r['code'] === 422 && str_contains($r['body'], 'empty'));
$r = $get("pages/catalog_book.php?id=$bk", 'librarian'); check('book page: staff get the side menu', $fine($r, 'class="sidebar"'));

// Profile
$r = $get('pages/profile.php', 'ben.santos'); check('profile: employee name is read-only, email locked', $fine($r, 'My profile') && str_contains($r['body'], 'readonly') && str_contains($r['body'], 'disabled') && !str_contains($r['body'], 'Save my name') && str_contains($r['body'], 'Membership not needed'));
$r = $get('pages/profile.php', 'finn.rivers'); check('profile: outsider can rename, sees membership', $fine($r, 'Save my name') && preg_match('/badge (ok|bad)/', $r['body']) === 1);
$send = function ($n, $d) use ($sess, $get) { $j = $sess[$n]; $t = token($get('pages/profile.php', $n)['body']); $r = http('api/profile.php', $d + ['csrf_token' => $t], $j); $r['json'] = json_decode($r['body'], true); return $r; };
$r = $send('ben.santos', ['action' => 'name', 'first_name' => 'X', 'last_name' => 'Y']); check('profile: employees can\'t rename', $r['code'] === 422 && $one("SELECT first_name FROM dbo.libsys_users WHERE email='ben.santos@example.com'") === 'Ben');
$r = $send('finn.rivers', ['action' => 'name', 'first_name' => '', 'last_name' => 'Rivers']); check('profile: empty name refused', $r['code'] === 422 && isset($r['json']['errors']['first_name']));
$r = $send('finn.rivers', ['action' => 'password', 'current_password' => 'not-the-password', 'new_password' => 'abcdefgh12', 'new_password_repeat' => 'abcdefgh12']); check('profile: wrong current password refused', $r['code'] === 422 && isset($r['json']['errors']['current_password']));
$r = $send('finn.rivers', ['action' => 'email', 'email' => 'x@example.com']); check('profile: the email can\'t be changed', $r['code'] === 400);

echo "passed $ok, failed $bad\n";

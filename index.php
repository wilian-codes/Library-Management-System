<?php
// The landing page, for guests and readers. Staff start on their dashboard.
// The catalog itself is pages/catalog.php. Old catalog addresses (index.php?search=...) are sent there.
require __DIR__ . '/services/bootstrap.php';
require __DIR__ . '/services/catalog.php';
require __DIR__ . '/services/dashboard.php';
require __DIR__ . '/services/borrowing.php';
require_once __DIR__ . '/services/qr.php';
require __DIR__ . '/components/book_card.php';
require __DIR__ . '/components/library_info.php';

if (array_intersect(['search', 'category', 'page'], array_keys($_GET))) {
    $keep = array_filter(['search' => query_text('search'), 'category' => record_id($_GET['category'] ?? null) ?: '']);
    redirect('pages/catalog.php' . ($keep ? '?' . http_build_query($keep) : ''));
}
if ((current_user()['role'] ?? 'MEMBER') !== 'MEMBER') {
    redirect('pages/dashboard.php');
}

$newest = newest_books();
$categories = public_categories();
$plans = public_plans();
$limits = public_limits();
$allBooks = all_public_books();
$shelf = shelf_sample($allBooks, 18);

// A logged-in reader sees the books they have out.
$me = current_user() === null ? null : load_member('u.user_id', current_user()['user_id']);
$myBooks = $me === null ? [] : my_books($me['user_id']);
$clock = $myBooks ? due_clock(open_session($me['user_id'])) : null;

$title = 'Welcome';
$scripts = ['landing.js'];
require __DIR__ . '/components/header.php';
require __DIR__ . '/components/landing.php';
require __DIR__ . '/components/footer.php';

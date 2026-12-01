<?php
// Public page. Guests land on the landing page; searching, and everyone logged in, uses the catalog.
require __DIR__ . '/services/bootstrap.php';
require __DIR__ . '/services/catalog.php';
require __DIR__ . '/services/dashboard.php';
require __DIR__ . '/services/borrowing.php';
require __DIR__ . '/components/field.php';
require __DIR__ . '/components/pagination.php';
require __DIR__ . '/components/book_card.php';
require __DIR__ . '/components/catalog_filters.php';
require __DIR__ . '/components/library_info.php';

$search = query_text('search');
$categoryId = record_id($_GET['category'] ?? null);
$list = list_books($search, $categoryId, query_page(), isPublic: true);
$isFirstLook = $search === '' && $categoryId === 0 && query_page() === 1;
$isLanding = $isFirstLook && current_user() === null;
$newest = $isLanding ? newest_books() : [];
$categories = public_categories();
$plans = public_plans();
$limits = public_limits();

// A logged-in reader sees the books they have out.
$me = current_user() === null ? null : load_member('u.user_id', current_user()['user_id']);
$myBooks = $me === null ? [] : array_values(array_filter(my_books($me['user_id']), fn($row) => $row['status'] === 'BORROWED'));
$renewProblem = $myBooks ? renew_problem($me) : null;

$title = 'Catalog';
$scripts = $isLanding ? ['landing.js'] : ['forms.js'];
require __DIR__ . '/components/header.php';

if ($isLanding) {
    require __DIR__ . '/components/landing.php';
    require __DIR__ . '/components/footer.php';
    exit;
}
?>
<?php if ($viewer !== null): ?>
<div class="layout">
    <?php require __DIR__ . '/components/sidebar.php'; ?>
<?php endif; ?>
<main class="page">
    <div class="row">
        <h1>Catalog</h1>
        <?php if ($viewer === null): ?>
            <a href="<?= e(url('auth/login.php')) ?>">Log in to borrow</a>
        <?php else: ?>
            <span class="chip">Reading inside is free</span>
        <?php endif; ?>
    </div>

    <?php if ($myBooks): ?>
        <?php $clock = due_clock(open_session($me['user_id'])); ?>
        <section class="card due" aria-label="My borrowing">
            <div>
                <p><?= $myBooks[0]['is_overdue'] ? 'Overdue, was due' : 'Your books are due' ?></p>
                <p class="big"><?= e(date('D, M j', strtotime($myBooks[0]['due_at']))) ?></p>
                <p><?= e(implode(', ', array_column($myBooks, 'call_no'))) ?><?= $renewProblem === null ? '' : '. ' . e("Can't renew: $renewProblem") ?></p>
            </div>
            <?php if ($clock !== null): ?>
                <div class="grow"><progress value="<?= e($clock['used']) ?>" max="<?= e($clock['total']) ?>" aria-label="Days used"></progress><strong><?= e($clock['text']) ?></strong></div>
            <?php endif; ?>
            <?php if ($renewProblem === null): ?>
                <form method="post" data-api="<?= e(url('api/renew.php')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit">Renew for <?= e($me['renewal_days']) ?> days</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="card" id="books">
        <?php catalog_filters($categories, $categoryId, $search); ?>
        <h2><?= $search === '' ? 'Books' : 'Results for "' . e($search) . '"' ?></h2>
        <?php if (!$list['rows']): ?>
            <p>No books found. Try a shorter word, or <a href="<?= e(url('index.php')) ?>">see all books</a>.</p>
        <?php else: ?>
            <?php book_grid($list['rows']); ?>
            <?php pagination($list, ['search' => $search, 'category' => $categoryId === 0 ? '' : $categoryId]); ?>
        <?php endif; ?>
    </section>

    <?php library_info($plans, $limits); ?>
</main>
<?php if ($viewer !== null): ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/components/footer.php'; ?>

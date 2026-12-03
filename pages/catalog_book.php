<?php
// Public book page: what it is and where each copy is right now. No account needed.
// A member requests it in a box on the page, which shows what happens next before anything is saved.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/catalog.php';
require __DIR__ . '/../services/requests.php';
require __DIR__ . '/../components/book_card.php';

$book = find_book(record_id($_GET['id'] ?? null));
$copies = $book === null ? [] : public_copies($book['book_id']);

if (!$copies) {
    fail(404, 'This book is not in the library.');
}

$authors = book_author_names($book['book_id']);
$freeCount = count(array_filter(array_column($copies, 'available')));
$me = current_user() === null ? null : load_member('u.user_id', current_user()['user_id']);
$problems = $me === null ? [] : request_problems($me, $book['book_id']);
$session = $me === null ? null : open_session($me['user_id']);
$booksCounted = $me === null ? 0 : count(counted_loans($me['user_id']));
$related = more_in_category($book['category_id'], $book['book_id']);
$facts = array_filter([
    'Category' => $book['category'],
    'Type' => label_of($book['resource_type']),
    'Publisher' => $book['publisher'],
    'Year' => $book['published_year'],
    'Pages' => $book['pages'],
    'Language' => $book['language'],
    'ISBN' => $book['isbn'],
], fn($fact) => $fact !== null);

$title = $book['title'];
$scripts = ['forms.js', 'landing.js'];
require __DIR__ . '/../components/header.php';
?>
<?php if ($topIsStaff): ?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
<?php endif; ?>
<main class="page book-page">
    <div class="page-top">
        <a class="button light" href="<?= e(url($viewer !== null && !$topIsStaff ? 'pages/dashboard.php#browse' : 'pages/catalog.php')) ?>" data-back><?= icon('go') ?>Back to the books</a>
        <p class="muted"><?= e($book['category']) ?> · <?= e($book['title']) ?></p>
    </div>

    <section class="book-hero">
        <div class="book-3d"><?php book_cover($book); ?></div>
        <div class="book-main">
            <p class="eyebrow"><?= e($book['category']) ?> · <?= e(label_of($book['resource_type'])) ?></p>
            <h1><?= e($book['title']) ?></h1>
            <?php if ($book['subtitle'] !== null): ?>
                <p class="subtitle"><?= e($book['subtitle']) ?></p>
            <?php endif; ?>
            <p class="by"><?= e($authors ? 'By ' . implode(', ', $authors) : '') ?></p>

            <div class="status-line">
                <span class="badge <?= $freeCount > 0 ? 'ok' : 'wait' ?> big"><?= $freeCount > 0 ? e("$freeCount of " . count($copies) . ' available') : 'None available right now' ?></span>
                <span class="muted">Reading inside is always free.</span>
            </div>

            <div class="book-actions">
                <?php if ($viewer === null): ?>
                    <a class="button" href="<?= e(url('auth/login.php')) ?>">Log in to borrow</a>
                    <a class="button light" href="<?= e(url('auth/signup.php')) ?>">Sign up</a>
                    <p class="hint"><?= $freeCount > 0 ? 'You can read it inside for free.' : 'No copy is available right now.' ?></p>
                <?php elseif (!$problems): ?>
                    <button type="button" class="big-button" command="show-modal" commandfor="borrow" data-open="borrow"><?= icon('cart') ?>Request it</button>
                    <p class="hint">Or take it from the shelf and bring it to the desk.</p>
                <?php else: ?>
                    <div class="note-box">
                        <?= icon('alert') ?>
                        <p><strong>You can't request it right now.</strong> <?= e(implode(' ', $problems)) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="book-details">
        <div>
            <?php if ($book['description'] !== null): ?>
                <section class="card reveal">
                    <h2>About this book</h2>
                    <p class="about"><?= nl2br(e($book['description'])) ?></p>
                </section>
            <?php endif; ?>

            <section class="card reveal">
                <h2>Where it is now</h2>
                <ul class="copies">
                    <?php foreach ($copies as $row): ?>
                        <li class="<?= $row['available'] ? 'free' : '' ?>">
                            <span class="call"><?= e($row['call_no']) ?></span>
                            <span><?= e($row['where']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        </div>

        <section class="card facts-card reveal">
            <h2>Details</h2>
            <dl>
                <?php foreach ($facts as $name => $fact): ?>
                    <dt><?= e($name) ?></dt><dd><?= e($fact) ?></dd>
                <?php endforeach; ?>
                <dt>Copies</dt><dd><?= e(count($copies)) ?></dd>
            </dl>
        </section>
    </div>

    <?php if ($related): ?>
        <section class="part reveal">
            <div class="row">
                <h2>More in <?= e($book['category']) ?></h2>
                <div class="arrows">
                    <button type="button" data-slide="-1" aria-label="Earlier books"><?= icon('go') ?></button>
                    <button type="button" data-slide="1" aria-label="More books"><?= icon('go') ?></button>
                </div>
            </div>
            <?php book_rail($related, 'rail', 'More books'); ?>
        </section>
    <?php endif; ?>

    <?php if ($me !== null && !$problems): ?>
        <dialog class="sheet borrow" id="borrow" aria-labelledby="borrow_title">
            <div class="sheet-book">
                <?php book_cover($book); ?>
                <div>
                    <h2 id="borrow_title">Request this book</h2>
                    <p><strong><?= e($book['title']) ?></strong><br><span class="muted"><?= e(implode(', ', $authors)) ?></span></p>
                </div>
            </div>
            <dl class="sheet-details">
                <dt>For</dt><dd><?= e("{$me['first_name']} {$me['last_name']}") ?>, <?= e(strtolower(label_of($me['member_type']))) ?></dd>
                <dt>Books</dt><dd><?= e($booksCounted + 1) ?> of <?= e($me['max_books']) ?> after this one</dd>
                <dt>Pick up</dt><dd>At the front desk. We send a message when it is ready, then it waits <?= e(setting_int('pickup_days')) ?> days.</dd>
                <dt>Due</dt><dd>
                    <?php if (($session['due_at'] ?? null) !== null): ?>
                        It joins your open borrowing, so it is due <?= e(format_date($session['due_at'])) ?>.
                    <?php else: ?>
                        <?= e($me['loan_days']) ?> days after you pick it up.
                    <?php endif; ?>
                </dd>
            </dl>
            <p class="hint">Your account is all we need. Bring your library card (the QR code in the app) to the desk.</p>
            <form method="post" data-api="<?= e(url('api/requests.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request">
                <input type="hidden" name="book" value="<?= e($book['book_id']) ?>">
                <div class="sheet-actions">
                    <button class="plain" type="button" command="close" commandfor="borrow" data-close>Not now</button>
                    <button type="submit">Request it</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</main>
<?php if ($topIsStaff): ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../components/footer.php'; ?>

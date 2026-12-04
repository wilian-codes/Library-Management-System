<?php
// Public book page: what it is and where each copy is right now. No account needed.
// A member adds it to their request list, then sends the list from My borrowing (pages/history.php).
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/catalog.php';
require __DIR__ . '/../services/requests.php';
require __DIR__ . '/../components/book_card.php';
require __DIR__ . '/../components/field.php';

$book = find_book(record_id($_GET['id'] ?? null));
$copies = $book === null ? [] : public_copies($book['book_id']);

if (!$copies) {
    fail(404, 'This book is not in the library.');
}

$authors = book_author_names($book['book_id']);
$freeCount = count(array_filter(array_column($copies, 'available')));
$me = current_user() === null ? null : load_member('u.user_id', current_user()['user_id']);
$problems = $me === null || $isListed ? [] : request_problems($me, $book['book_id']);
$waiting = $me === null ? [] : waiting_request($me['user_id']);   // a request already sent and not picked up
$myList = $me === null ? [] : request_list();
$isListed = in_array($book['book_id'], $myList, true);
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
    <?php done_message(); ?>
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
                <?php elseif ($waiting): ?>
                    <div class="note-box">
                        <?= icon('clock') ?>
                        <p><strong>You have a request waiting.</strong> <?= e(count($waiting) === 1 ? '1 book' : count($waiting) . ' books') ?>. Pick it up, or cancel it to make a new one.</p>
                    </div>
                    <a class="button light" href="<?= e(url('pages/history.php?view=requests')) ?>#loans"><?= icon('cart') ?>See my request</a>
                <?php elseif ($isListed): ?>
                    <a class="button" href="<?= e(url('pages/history.php')) ?>#request"><?= icon('cart') ?>In your request: send it</a>
                    <form method="post" data-api="<?= e(url('api/requests.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="from" value="book">
                        <input type="hidden" name="book" value="<?= e($book['book_id']) ?>">
                        <button class="button light" type="submit"><?= icon('close') ?>Take it out</button>
                    </form>
                    <p class="hint">Add more books from their pages, then send them together. <?= e(count($myList)) ?> of <?= e($me['max_books']) ?> picked.</p>
                <?php elseif (!$problems): ?>
                    <form method="post" data-api="<?= e(url('api/requests.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="book" value="<?= e($book['book_id']) ?>">
                        <button type="submit" class="button"><?= icon('cart') ?>Add to my request</button>
                    </form>
                    <p class="hint"><?= $myList ? e(count($myList) . ' already in your request. ') : '' ?>Pick up to <?= e($me['max_books']) ?> books, then send them as one request. Or take it from the shelf and bring it to the desk.</p>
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

</main>
<?php if ($topIsStaff): ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../components/footer.php'; ?>

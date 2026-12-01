<?php
// Public book page: what it is and where each copy is right now. No account needed.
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
$isAvailable = in_array(true, array_column($copies, 'available'), true);
$me = current_user() === null ? null : load_member('u.user_id', current_user()['user_id']);
$problems = $me === null ? [] : request_problems($me, $book['book_id']);
$session = $me === null ? null : open_session($me['user_id']);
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
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<?php if ($viewer !== null): ?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
<?php endif; ?>
<main class="page">
    <p><a href="<?= e(url('index.php')) ?>">Back to the catalog</a></p>
    <div class="book">
        <?php book_cover($book); ?>
        <div>
            <h1><?= e($book['title']) ?></h1>
            <?php if ($book['subtitle'] !== null): ?>
                <p><?= e($book['subtitle']) ?></p>
            <?php endif; ?>
            <p class="muted"><?= e(implode(', ', $authors)) ?></p>
            <dl>
                <?php foreach ($facts as $name => $fact): ?>
                    <dt><?= e($name) ?></dt><dd><?= e($fact) ?></dd>
                <?php endforeach; ?>
            </dl>
        </div>
    </div>

    <?php if ($book['description'] !== null): ?>
        <section class="card">
            <h2>About</h2>
            <p><?= nl2br(e($book['description'])) ?></p>
        </section>
    <?php endif; ?>

    <section class="card">
        <h2>Where it is now</h2>
        <table>
            <thead><tr><th>Call number</th><th>Where</th></tr></thead>
            <tbody>
            <?php foreach ($copies as $row): ?>
                <tr>
                    <td><?= e($row['call_no']) ?></td>
                    <td<?= $row['available'] ? ' class="free"' : '' ?>><?= e($row['where']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($viewer === null): ?>
            <p><?= $isAvailable ? 'You can read it inside for free.' : 'No copy is available right now.' ?> <a href="<?= e(url('auth/login.php')) ?>">Log in to borrow</a> or <a href="<?= e(url('auth/signup.php')) ?>">sign up</a>.</p>
        <?php elseif (!$problems): ?>
            <form method="post" data-api="<?= e(url('api/requests.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request">
                <input type="hidden" name="book" value="<?= e($book['book_id']) ?>">
                <?php if (($session['due_at'] ?? null) !== null): ?>
                    <p>It joins your open borrowing, so it is due <?= e(format_date($session['due_at'])) ?>.</p>
                <?php endif; ?>
                <button type="submit">Request it</button>
                <p class="hint">Or bring it to the desk yourself.</p>
            </form>
        <?php else: ?>
            <p>You can't request it: <?= e(implode(' ', $problems)) ?></p>
        <?php endif; ?>
    </section>
</main>
<?php if ($viewer !== null): ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../components/footer.php'; ?>

<?php
// The pull run, on a phone. Ticks are only for the person walking; the books are scanned at the desk.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/requests.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');

$note = $_SESSION['pull_note'] ?? '';
unset($_SESSION['pull_note']);

$groups = [];
foreach (pull_list() as $row) {
    $groups[$row['place']][] = $row;
}
$names = ['SHELF' => 'On the shelves', 'JUST_RETURNED' => 'On the Just returned shelf', 'HOLD_SHELF' => 'Already on the hold shelf (for the desk)'];

$title = 'Pull run';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <h1>Pull run</h1>
        <p class="muted">Tick each book you take, then scan them at the desk under <a href="<?= e(url('pages/desk.php?mode=hold')) ?>">Hold shelf</a>.</p>
        <?php if ($note !== ''): ?>
            <p class="good" role="status"><?= e($note) ?></p>
        <?php endif; ?>
        <?php if (!$groups): ?>
            <p class="card">Nothing to pull.</p>
        <?php endif; ?>
        <?php foreach ($groups as $place => $rows): ?>
            <section class="card">
                <h2><?= e($names[$place] ?? label_of($place)) ?></h2>
                <ul class="pull">
                    <?php foreach ($rows as $row): ?>
                        <li>
                            <label class="check">
                                <input type="checkbox" autocomplete="off">
                                <span><strong><?= e($row['call_no']) ?></strong> <?= e($row['title']) ?><?= $place === 'SHELF' ? ', shelf ' . e($row['shelf']) : '' ?></span>
                            </label>
                            <form method="post" data-api="<?= e(url('api/pull.php')) ?>" data-confirm="Did you also look on the tables and carts? <?= e($row['call_no']) ?> will be marked missing.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="not_found">
                                <input type="hidden" name="loan" value="<?= e($row['loan_id']) ?>">
                                <button class="plain" type="submit">Not found</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/floor.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$note = $_SESSION['floor_note'] ?? '';
unset($_SESSION['floor_note']);
$shelves = shelves_today();

$title = 'Shelf checks';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <h1>Shelf checks</h1>
        <p class="muted">Every shelf, every day, before opening and after the closing sweep.</p>
        <?php if ($note !== ''): ?>
            <p class="good" role="status"><?= e($note) ?></p>
        <?php endif; ?>
        <section class="card">
            <ul class="pull">
                <?php foreach ($shelves as $row): ?>
                    <li>
                        <span><strong><?= e($row['code']) ?></strong> <?= e($row['sign']) ?><?= $row['flagged'] > 0 ? ', ' . e($row['flagged']) . ' to look for' : '' ?></span>
                        <?php if ($row['status'] === 'DONE'): ?>
                            <span class="free">Done today</span>
                        <?php else: ?>
                            <form method="post" data-api="<?= e(url('api/floor.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="start">
                                <input type="hidden" name="shelf" value="<?= e($row['shelf_id']) ?>">
                                <button class="plain" type="submit"><?= $row['status'] === 'IN_PROGRESS' ? 'Continue' : 'Start' ?></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

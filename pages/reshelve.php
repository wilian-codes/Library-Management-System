<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/floor.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$rows = reshelve_list();
$limit = setting_int('reshelve_skip_limit');

$title = 'Reshelve';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <h1>Reshelve</h1>
        <p class="muted">Load the cart one code at a time and put each book into its numbered gap. Untick any book that isn't there. Tick one that is already on its shelf.</p>
        <?php done_message(); ?>
        <?php if (!$rows): ?>
            <p class="card">The Just returned shelf is empty.</p>
        <?php else: ?>
            <form class="card" method="post" data-api="<?= e(url('api/floor.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reshelve">
                <ul class="pull">
                    <?php foreach ($rows as $row): ?>
                        <li>
                            <?php if ($row['status'] === 'AVAILABLE'): ?>
                                <label class="check">
                                    <input type="hidden" name="shown[]" value="<?= e($row['copy_id']) ?>">
                                    <input type="checkbox" name="ticked[]" value="<?= e($row['copy_id']) ?>" checked autocomplete="off">
                                    <span><strong><?= e($row['call_no']) ?></strong> <?= e($row['title']) ?>, shelf <?= e($row['shelf']) ?><?= $row['reshelve_skips'] >= $limit ? ' (look for it: not there for ' . e($row['reshelve_skips']) . ' runs)' : '' ?></span>
                                </label>
                            <?php else: ?>
                                <span><strong><?= e($row['call_no']) ?></strong> <?= e($row['title']) ?>: <strong>Reserved</strong>, take it to the desk</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <button type="submit">Finish</button>
            </form>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

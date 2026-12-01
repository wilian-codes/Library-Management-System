<?php
// One shelf check, on a phone.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/floor.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$check = find_check(record_id($_GET['id'] ?? null));

if ($check === null || $check['status'] !== 'IN_PROGRESS') {
    fail(404, 'This check does not exist or is finished.');
}

$note = $_SESSION['floor_note'] ?? '';
unset($_SESSION['floor_note']);
$copies = shelf_copies($check['shelf_id']);
$out = array_filter($copies, fn($copy) => $copy['place'] !== 'SHELF');
$here = array_filter($copies, fn($copy) => $copy['place'] === 'SHELF');
$items = check_items($check['check_id']);
$limit = setting_int('reshelve_skip_limit');

/** A button for one copy. */
$action = function (string $name, int $copyId, string $label, string $confirm = '') use ($check): void {
    ?>
    <form method="post" data-api="<?= e(url('api/floor.php')) ?>"<?= $confirm === '' ? '' : ' data-confirm="' . e($confirm) . '"' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($name) ?>">
        <input type="hidden" name="check" value="<?= e($check['check_id']) ?>">
        <input type="hidden" name="copy" value="<?= e($copyId) ?>">
        <button class="plain" type="submit"><?= e($label) ?></button>
    </form>
    <?php
};

$title = "Check {$check['code']}";
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <p><a href="<?= e(url('pages/shelf_checks.php')) ?>">All shelves</a></p>
        <h1><?= e("{$check['code']}: {$check['category']} {$check['start_no']}–{$check['end_no']}") ?></h1>
        <p class="muted">Read the spines from left to right. Swap two books that are out of order.</p>
        <?php if ($note !== ''): ?>
            <p class="good" role="status"><?= e($note) ?></p>
        <?php endif; ?>

        <section class="card">
            <h2>Out list: these gaps are fine</h2>
            <?php if (!$out): ?>
                <p>None. Every number should be here.</p>
            <?php else: ?>
                <ul class="pull">
                    <?php foreach ($out as $row): ?>
                        <li>
                            <span><strong><?= e($row['call_no']) ?></strong> <?= e(label_of($row['status'] === 'AVAILABLE' ? $row['place'] : $row['status'])) ?><?= $row['reshelve_skips'] >= $limit ? ', <strong>look for it</strong>' : '' ?></span>
                            <?php $action('recovered', $row['copy_id'], 'It is here'); ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Should be here: tap a number only if it's gone</h2>
            <div class="numbers-grid">
                <?php foreach ($here as $row): ?>
                    <div>
                        <?php $action('gap', $row['copy_id'], $row['call_no'], "{$row['call_no']} {$row['title']}: is it really not here? It will be marked missing."); ?>
                        <?php if ($row['status'] === 'REQUESTED'): ?>
                            <p class="hint"><a href="<?= e(url('pages/pull.php')) ?>">Requested: pull it now</a></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <form class="card form" method="post" data-api="<?= e(url('api/floor.php')) ?>">
            <h2>A book that belongs elsewhere</h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="misplaced">
            <input type="hidden" name="check" value="<?= e($check['check_id']) ?>">
            <?php field('call_no', 'Its call number, like COOK 41', max: 20); ?>
            <button type="submit">Save</button>
        </form>

        <?php if ($items): ?>
            <section class="card">
                <h2>Saved in this check</h2>
                <ul><?php foreach ($items as $row): ?><li><?= e($row['call_no']) ?>: <?= e(label_of($row['result'])) ?> (<?= e($row['note']) ?>)</li><?php endforeach; ?></ul>
            </section>
        <?php endif; ?>

        <form method="post" data-api="<?= e(url('api/floor.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="finish">
            <input type="hidden" name="check" value="<?= e($check['check_id']) ?>">
            <button type="submit">Finish this shelf</button>
        </form>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

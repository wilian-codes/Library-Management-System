<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/copies.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN');

$copy = find_copy(record_id($_GET['id'] ?? null));

if ($copy === null || $copy['book_deleted_at'] !== null) {
    fail(404, 'This copy does not exist.');
}

$isWithdrawn = $copy['deleted_at'] !== null;

$title = $copy['call_no'];
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page auto-grid">
        <div class="page-top"><a class="button light" href="<?= e(url("pages/book.php?id={$copy['book_id']}")) ?>" data-back><?= icon('go') ?><?= e($copy['title']) ?></a></div>
        <section class="page-head">
            <div>
                <p class="eyebrow">Collection</p>
                <h1><?= e($copy['call_no']) ?></h1>
                <p class="muted"><?= $isWithdrawn ? 'Withdrawn' : e(label_of($copy['status'])) . ', ' . e(label_of($copy['place'])) ?></p>
            </div>
        </section>
        <?php done_message(); ?>

        <section class="card">
            <h2>Copy</h2>
            <dl>
                <dt>Barcode</dt><dd><?= e($copy['accession_no']) ?></dd>
                <?php if ($isWithdrawn): ?>
                    <dt>Withdrawn</dt><dd><?= e(format_date($copy['deleted_at'])) ?></dd>
                    <dt>Reason</dt><dd><?= e($copy['withdraw_reason']) ?></dd>
                <?php else: ?>
                    <dt>Shelf</dt><dd><?= e($copy['shelf']) ?></dd>
                <?php endif; ?>
            </dl>
        </section>

        <?php if ($isWithdrawn): ?>
            <form class="card" method="post" data-api="<?= e(url('api/copies.php')) ?>" data-confirm="Restore this copy? It gets a new call number and label.">
                <h2>Restore</h2>
                <p>For a copy that turned up, or was withdrawn by mistake.</p>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="id" value="<?= e($copy['copy_id']) ?>">
                <button class="plain" type="submit">Restore</button>
            </form>
        <?php else: ?>
            <?php if (in_array($copy['status'], ['MISSING', 'LOST'], true)): ?>
                <form class="card" method="post" data-api="<?= e(url('api/copies.php')) ?>" data-confirm="Is this copy in your hands?">
                    <h2>Found</h2>
                    <p>If a member still had to replace it, that is settled. Late penalties stay.</p>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="found">
                    <input type="hidden" name="id" value="<?= e($copy['copy_id']) ?>">
                    <button class="plain" type="submit">Found, put on the Just returned shelf</button>
                </form>
            <?php endif; ?>
            <?php if ($copy['status'] === 'MISSING' && checks_missed($copy['copy_id']) >= setting_int('missing_check_limit')): ?>
                <form class="card form" method="post" data-api="<?= e(url('api/copies.php')) ?>" data-confirm="Mark this copy lost?">
                    <h2>Mark lost early</h2>
                    <p>It stayed missing through <?= e(checks_missed($copy['copy_id'])) ?> shelf checks.</p>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="lost">
                    <input type="hidden" name="id" value="<?= e($copy['copy_id']) ?>">
                    <?php field('lost_reason', 'Reason', max: 300); ?>
                    <p><button class="danger" type="submit">Mark lost</button></p>
                </form>
            <?php endif; ?>
            <?php if ($copy['status'] === 'REPAIR'): ?>
                <form class="card" method="post" data-api="<?= e(url('api/copies.php')) ?>">
                    <h2>Repair</h2>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="repaired">
                    <input type="hidden" name="id" value="<?= e($copy['copy_id']) ?>">
                    <button class="plain" type="submit">Repaired, put on the Just returned shelf</button>
                </form>
            <?php endif; ?>

            <form class="card form" method="post" data-api="<?= e(url('api/copies.php')) ?>">
                <h2>Change</h2>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= e($copy['copy_id']) ?>">
                <?php
                select_field('condition', 'Condition', options_of(COPY_CONDITIONS), $copy['condition']);
                field('listed_price', 'Listed price in pesos (optional)', $copy['listed_price'] === null ? '' : number_format((float) $copy['listed_price'], 2, '.', ''), max: 9, required: false);
                field('acquired_at', 'Date acquired (optional)', (string) $copy['acquired_at'], type: 'date', required: false);
                ?>
                <button type="submit">Save</button>
            </form>

            <form class="card form" method="post" data-api="<?= e(url('api/copies.php')) ?>" data-confirm="Withdraw this copy? Its call number becomes free.">
                <h2>Withdraw</h2>
                <p>For a copy that is lost, beyond repair, or no longer wanted.</p>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="withdraw">
                <input type="hidden" name="id" value="<?= e($copy['copy_id']) ?>">
                <?php field('reason', 'Reason', max: 300); ?>
                <p><button class="danger" type="submit">Withdraw</button></p>
            </form>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

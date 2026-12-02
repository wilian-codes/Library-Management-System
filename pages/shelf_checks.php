<?php
// Today's shelf checks, and the history of every check.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/floor.php';
require __DIR__ . '/../components/pagination.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$note = $_SESSION['floor_note'] ?? '';
unset($_SESSION['floor_note']);
$shelves = shelves_today();
$done = count(array_filter($shelves, fn($row) => $row['status'] === 'DONE'));
$search = query_text('search');
$history = list_checks($search, query_page());

$title = 'Shelf checks';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Before opening</p>
                <h1>Shelf checks</h1>
                <p class="muted">Every shelf, every day, before opening and after the closing sweep. Tick every book you see.</p>
            </div>
        </section>
        <?php if ($note !== ''): ?>
            <p class="good" role="status"><?= e($note) ?></p>
        <?php endif; ?>

        <section class="card">
            <div class="section-head">
                <h2>Today <span class="count-pill"><?= e("$done of " . count($shelves)) ?></span></h2>
                <progress value="<?= e($done) ?>" max="<?= e(max(1, count($shelves))) ?>" aria-label="Shelves checked today"></progress>
            </div>
            <ul class="shelf-tiles">
                <?php foreach ($shelves as $row): ?>
                    <li class="<?= $row['status'] === 'DONE' ? 'done' : '' ?>">
                        <div>
                            <strong><?= e($row['code']) ?></strong>
                            <span class="muted-small"><?= e($row['sign']) ?></span>
                            <?php if ($row['flagged'] > 0): ?><span class="badge wait"><?= e($row['flagged']) ?> to look for</span><?php endif; ?>
                        </div>
                        <?php if ($row['status'] === 'DONE'): ?>
                            <a class="small-button" href="<?= e(url("pages/shelf_check.php?id={$row['check_id']}")) ?>"><?= icon('check') ?>Done: summary</a>
                        <?php else: ?>
                            <form method="post" data-api="<?= e(url('api/floor.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="start">
                                <input type="hidden" name="shelf" value="<?= e($row['shelf_id']) ?>">
                                <button class="small-button" type="submit"><?= icon('go') ?><?= $row['status'] === 'IN_PROGRESS' ? 'Continue' : 'Start' ?></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card" id="history">
            <div class="section-head">
                <h2>History</h2>
                <form class="search" method="get" role="search">
                    <?= icon('find') ?>
                    <label class="unseen" for="search">Shelf or person</label>
                    <input id="search" name="search" type="search" value="<?= e($search) ?>" maxlength="100" placeholder="Shelf or person">
                    <button type="submit">Search</button>
                </form>
            </div>
            <?php if (!$history['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('history') ?></span><p>No checks yet.</p></div>
            <?php else: ?>
                <table class="data-table rows-open" data-server>
                    <thead><tr><?php sort_header('When', 'when'); sort_header('Shelf', 'shelf'); sort_header('Checked by', 'who'); sort_header('Status', 'status'); sort_header('Missing', 'missing', 'number'); ?><th class="number">Misplaced</th><th class="number">Found</th><th><span class="unseen">Summary</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($history['rows'] as $row): ?>
                        <tr>
                            <td data-label="When"><?= e(format_time($row['started_at'])) ?></td>
                            <td data-label="Shelf"><strong><?= e($row['code']) ?></strong><small class="note"><?= e($row['sign']) ?></small></td>
                            <td data-label="Checked by"><?= e($row['who']) ?></td>
                            <td data-label="Status"><span class="badge <?= $row['status'] === 'DONE' ? 'ok' : 'wait' ?>"><?= $row['status'] === 'DONE' ? 'Done' : 'Not finished' ?></span></td>
                            <td data-label="Missing" class="number"><?= e($row['not_found_count']) ?></td>
                            <td data-label="Misplaced" class="number"><?= e($row['misplaced_count']) ?></td>
                            <td data-label="Found" class="number"><?= e($row['recovered_count']) ?></td>
                            <td><a class="small-button" href="<?= e(url("pages/shelf_check.php?id={$row['check_id']}")) ?>"><?= $row['status'] === 'DONE' ? 'Summary' : 'Continue' ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($history, ['search' => $search]); ?>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

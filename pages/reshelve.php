<?php
// The end-of-day reshelving run: a checklist of the Just returned shelf. Tick each book as it goes on its shelf.
// Finish marks every unticked book missing, then a summary shows what was there and what wasn't.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/floor.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$rows = reshelve_list();
$checklist = array_values(array_filter($rows, fn($row) => $row['status'] === 'AVAILABLE'));
$reserved = array_values(array_filter($rows, fn($row) => $row['status'] !== 'AVAILABLE'));
$summary = $_SESSION['reshelve_summary'] ?? null;
unset($_SESSION['reshelve_summary']);
$sections = [];
foreach ($checklist as $row) {
    $sections[strtok($row['call_no'], ' ')][] = $row;   // one code section of the cart at a time
}

$title = 'Reshelve';
$scripts = ['forms.js', 'checklist.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">End of the day</p>
                <h1>Reshelve</h1>
                <p class="muted">Load the cart one code at a time and put each book into its numbered gap. Tick it as it goes in. A book you can't find stays unticked and is marked missing when you finish.</p>
            </div>
        </section>

        <?php if ($reserved): ?>
            <section class="card note-card">
                <h2><?= icon('alert') ?>Reserved: take these to the desk</h2>
                <ul class="lines">
                    <?php foreach ($reserved as $row): ?>
                        <li><span class="call"><?= e($row['call_no']) ?></span><span><?= e($row['title']) ?></span><span class="badge wait">Requested</span></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if (!$checklist): ?>
            <section class="card"><div class="empty"><span class="disc"><?= icon('check') ?></span><p>The Just returned shelf is empty. Nothing to put away.</p></div></section>
        <?php else: ?>
            <form class="checklist" method="post" data-api="<?= e(url('api/floor.php')) ?>" data-checklist
                  data-confirm="Finish the run? Books still unticked will be marked missing." data-confirm-yes="Finish" data-confirm-danger>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reshelve">
                <div class="checklist-bar card">
                    <div>
                        <strong><span data-count>0</span> of <?= e(count($checklist)) ?> on their shelves</strong>
                        <progress data-progress value="0" max="<?= e(count($checklist)) ?>" aria-label="Books put away"></progress>
                    </div>
                    <div class="actions">
                        <button class="small-button" type="button" data-tick-all>Tick all</button>
                        <button type="submit"><?= icon('check') ?>Finish</button>
                    </div>
                </div>
                <?php foreach ($sections as $code => $sectionRows): ?>
                    <section class="card">
                        <h2><span class="code tone-<?= e($sectionRows[0]['category_id'] % 6 + 1) ?>"><?= e($code) ?></span> <span class="count-pill"><?= e(count($sectionRows)) ?></span></h2>
                        <ul class="check-items">
                            <?php foreach ($sectionRows as $row): ?>
                                <li>
                                    <input type="hidden" name="shown[]" value="<?= e($row['copy_id']) ?>">
                                    <label class="check-item">
                                        <input type="checkbox" name="ticked[]" value="<?= e($row['copy_id']) ?>" autocomplete="off">
                                        <span class="tick" aria-hidden="true"><?= icon('check') ?></span>
                                        <span class="call"><?= e($row['call_no']) ?></span>
                                        <span class="check-title"><?= e($row['title']) ?><small>Shelf <?= e($row['shelf']) ?></small></span>
                                    </label>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endforeach; ?>
            </form>
        <?php endif; ?>

        <?php if ($summary !== null): ?>
            <dialog class="sheet wide" id="reshelve_summary" data-show aria-labelledby="reshelve_summary_title">
                <p class="eyebrow">Reshelving run, <?= e($summary['at']) ?></p>
                <h2 id="reshelve_summary_title"><?= e($summary['present']) ?> of <?= e($summary['total']) ?> books were on the Just returned shelf</h2>
                <progress value="<?= e($summary['present']) ?>" max="<?= e(max(1, $summary['total'])) ?>" aria-label="Books present"></progress>
                <?php if (!$summary['missing']): ?>
                    <p class="good-box"><?= icon('check') ?>Every book is back on its shelf.</p>
                <?php else: ?>
                    <p class="note-box"><?= icon('alert') ?><span><?= e(count($summary['missing'])) ?> marked missing. They are checked again at the next shelf check, and become Lost after <?= e(setting_int('missing_to_lost_days')) ?> days.</span></p>
                    <table class="data-table" data-plain>
                        <thead><tr><th>Call number</th><th>Title</th><th>Shelf</th><th>Last returned</th></tr></thead>
                        <tbody>
                        <?php foreach ($summary['missing'] as $row): ?>
                            <tr>
                                <td data-label="Call number"><span class="call"><?= e($row['call_no']) ?></span></td>
                                <td data-label="Title"><?= e($row['title']) ?></td>
                                <td data-label="Shelf"><?= e($row['shelf']) ?></td>
                                <td data-label="Last returned"><?= e($row['last'] === null ? 'Never borrowed' : format_date($row['last']['returned_at']) . ' by ' . $row['last']['who']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <div class="sheet-actions">
                    <button type="button" command="close" commandfor="reshelve_summary" data-close>Done</button>
                </div>
            </dialog>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

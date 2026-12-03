<?php
// One shelf check. While it runs: a checklist of every copy that should be on the shelf. Once done: its summary.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/floor.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$check = find_check(record_id($_GET['id'] ?? null));

if ($check === null) {
    fail(404, 'This check does not exist.');
}

$isOpen = $check['status'] === 'IN_PROGRESS';
$notes = $_SESSION['check_notes'] ?? null;
$floorNote = $_SESSION['floor_note'] ?? '';   // after a book that belongs elsewhere was saved
unset($_SESSION['check_notes'], $_SESSION['floor_note']);
$copies = shelf_copies($check['shelf_id']);
$expected = array_values(array_filter($copies, fn($copy) => $copy['place'] === 'SHELF'));
$out = array_values(array_filter($copies, fn($copy) => $copy['place'] !== 'SHELF'));
$items = check_items($check['check_id']);
$summary = check_summary($check['check_id']);
$results = ['NOT_FOUND' => ['Missing', 'bad'], 'MISPLACED' => ['Did not belong here', 'wait'], 'RECOVERED' => ['Found on the shelf', 'ok']];

$title = "Check {$check['code']}";
$scripts = ['forms.js', 'checklist.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <div class="page-top">
            <a class="button light" href="<?= e(url('pages/shelf_checks.php')) ?>" data-back><?= icon('go') ?>All shelves</a>
        </div>
        <section class="page-head">
            <div>
                <p class="eyebrow">Shelf check</p>
                <h1><?= e($check['code']) ?>: <?= e("{$check['category']} {$check['start_no']}–{$check['end_no']}") ?></h1>
                <p class="muted"><?= $isOpen ? 'Read the spines from left to right and tick every book you see. Swap two books that are out of order.' : e("Checked by {$summary['who']}, " . format_time($summary['finished_at'])) ?></p>
            </div>
        </section>
        <?php if ($floorNote !== ''): ?>
            <p class="good" role="status"><?= e($floorNote) ?></p>
        <?php endif; ?>

        <?php if ($isOpen): ?>
            <form class="checklist" method="post" data-api="<?= e(url('api/floor.php')) ?>" data-checklist
                  data-confirm="Finish this check? Books still unticked will be marked missing." data-confirm-yes="Finish" data-confirm-danger>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="checklist">
                <input type="hidden" name="check" value="<?= e($check['check_id']) ?>">
                <div class="checklist-bar card">
                    <div>
                        <strong><span data-count>0</span> of <?= e(count($expected)) ?> on the shelf</strong>
                        <progress data-progress value="0" max="<?= e(max(1, count($expected))) ?>" aria-label="Books seen"></progress>
                    </div>
                    <div class="actions">
                        <button class="small-button" type="button" data-tick-all>Tick all</button>
                        <button type="submit"><?= icon('check') ?>Finish</button>
                    </div>
                </div>

                <section class="card">
                    <h2>Should be here <span class="count-pill"><?= e(count($expected)) ?></span></h2>
                    <?php if (!$expected): ?>
                        <p class="muted">No copy is expected on this shelf right now.</p>
                    <?php endif; ?>
                    <ul class="check-items grid">
                        <?php foreach ($expected as $copy): ?>
                            <li>
                                <input type="hidden" name="shown[]" value="<?= e($copy['copy_id']) ?>">
                                <label class="check-item">
                                    <input type="checkbox" name="present[]" value="<?= e($copy['copy_id']) ?>" autocomplete="off">
                                    <span class="tick" aria-hidden="true"><?= icon('check') ?></span>
                                    <span class="call"><?= e($copy['call_no']) ?></span>
                                    <span class="check-title"><?= e($copy['title']) ?><?php if ($copy['status'] === 'REQUESTED'): ?><small>Requested: pull it now</small><?php endif; ?></span>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <?php if ($out): ?>
                    <section class="card">
                        <h2>Out list: these gaps are fine <span class="count-pill"><?= e(count($out)) ?></span></h2>
                        <p class="muted">Tick one only if you see it on the shelf after all. A book that is on loan or lost goes to the desk to be scanned.</p>
                        <ul class="check-items grid">
                            <?php foreach ($out as $copy): ?>
                                <li>
                                    <label class="check-item soft">
                                        <input type="checkbox" name="found_out[]" value="<?= e($copy['copy_id']) ?>" autocomplete="off">
                                        <span class="tick" aria-hidden="true"><?= icon('check') ?></span>
                                        <span class="call"><?= e($copy['call_no']) ?></span>
                                        <span class="check-title"><?= e(label_of($copy['status'] === 'AVAILABLE' ? $copy['place'] : $copy['status'])) ?></span>
                                    </label>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </form>

            <section class="card">
                <h2>Books that belong elsewhere <span class="count-pill"><?= e(count(array_filter($items, fn($row) => $row['result'] === 'MISPLACED'))) ?></span></h2>
                <p class="muted">A different code, or a number outside <?= e("{$check['start_no']}–{$check['end_no']}") ?>? Type its call number. Found several? Type them all, one per line, and save once. Each goes to the Just returned shelf, or to the desk when it is out or requested.</p>
                <form class="inline-form" method="post" data-api="<?= e(url('api/floor.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="misplaced">
                    <input type="hidden" name="check" value="<?= e($check['check_id']) ?>">
                    <div>
                        <label for="call_no">Call numbers, one per line</label>
                        <textarea id="call_no" name="call_no" rows="3" maxlength="600" placeholder="COOK 41&#10;BAKE 12" required></textarea>
                    </div>
                    <button type="submit"><?= icon('check') ?>Save</button>
                </form>
                <?php if ($items): ?>
                    <h3>Saved in this check</h3>
                    <ul class="lines">
                        <?php foreach ($items as $row): ?>
                            <li><span class="call"><?= e($row['call_no']) ?></span><span><?= e($row['note']) ?></span><span class="badge <?= e($results[$row['result']][1]) ?>"><?= e($results[$row['result']][0]) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <?php $missing = (int) $summary['not_found_count']; $seen = count($expected); ?>
            <section class="numbers" aria-label="Summary">
                <div class="card"><span class="disc"><?= icon('check') ?></span><span><strong><?= e($seen) ?></strong>On the shelf now</span></div>
                <div class="card<?= $missing > 0 ? ' warn' : '' ?>"><span class="disc"><?= icon('alert') ?></span><span><strong><?= e($missing) ?></strong>Marked missing</span></div>
                <div class="card"><span class="disc"><?= icon('back') ?></span><span><strong><?= e($summary['misplaced_count']) ?></strong>Did not belong here</span></div>
                <div class="card"><span class="disc"><?= icon('find') ?></span><span><strong><?= e($summary['recovered_count']) ?></strong>Found on the shelf</span></div>
            </section>
            <section class="card">
                <h2>What changed</h2>
                <?php if (!$items): ?>
                    <p class="good-box"><?= icon('check') ?>Everything was in its place.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><th>Call number</th><th data-filter>Result</th><th>Note</th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $row): ?>
                            <tr>
                                <td data-label="Call number"><span class="call"><?= e($row['call_no']) ?></span></td>
                                <td data-label="Result"><span class="badge <?= e($results[$row['result']][1]) ?>"><?= e($results[$row['result']][0]) ?></span></td>
                                <td data-label="Note"><?= e($row['note']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
            <?php if ($notes): ?>
                <dialog class="sheet wide" id="check_summary" data-show aria-labelledby="check_summary_title">
                    <p class="eyebrow">Shelf check finished</p>
                    <h2 id="check_summary_title"><?= e($check['code']) ?>: <?= e($missing === 0 ? 'everything was there' : ($missing === 1 ? '1 book is missing' : "$missing books are missing")) ?></h2>
                    <ul class="lines">
                        <?php foreach ($notes as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
                    </ul>
                    <div class="sheet-actions"><button type="button" command="close" commandfor="check_summary" data-close>Done</button></div>
                </dialog>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

<?php
// Adds a book, or changes one when ?id=... is given: its details, cover picture, copies and labels.
// Each copy opens in a box on this page (Details): repair, found, change, withdraw and restore.
// The History tab lists who borrowed each copy and any penalty that came from it (staff only, like the whole page).
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/copies.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/book_card.php';
require __DIR__ . '/../components/loan_history.php';

require_role('LIBRARIAN');

$isNew = !isset($_GET['id']);
$book = $isNew ? null : find_book(record_id($_GET['id']));

if (!$isNew && $book === null) {
    fail(404, 'This book does not exist.');
}

$copies = $isNew ? [] : book_copies($book['book_id']);
$history = $isNew ? [] : book_loan_history($book['book_id']);
$useTotals = $isNew ? [] : book_use_totals($book['book_id'], $history);
$activeCopies = array_filter($copies, fn($copy) => $copy['deleted_at'] === null);
$value = fn(string $field): string => (string) ($book[$field] ?? '');

$title = $isNew ? 'Add a book' : $book['title'];
$scripts = ['forms.js', 'book_form.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <div class="page-top">
            <a class="button light" href="<?= e(url('pages/books.php')) ?>" data-back><?= icon('go') ?>All books</a>
        </div>
        <section class="page-head">
            <div>
                <p class="eyebrow">Collection</p>
                <h1><?= e($title) ?></h1>
                <p class="muted"><?= $isNew ? 'Type the ISBN to fill the rest from Google Books, or type everything in.' : e("{$book['category']} · " . count($activeCopies) . (count($activeCopies) === 1 ? ' copy' : ' copies')) ?></p>
            </div>
            <?php if (!$isNew): ?>
                <div class="actions">
                    <a class="button light" href="<?= e(url("pages/catalog_book.php?id={$book['book_id']}")) ?>"><?= icon('find') ?>See it as readers do</a>
                    <?php if ($activeCopies): ?>
                        <a class="button" href="<?= e(url('pages/labels.php?copies=' . rawurlencode(implode("\n", array_column($activeCopies, 'call_no'))))) ?>"><?= icon('tag') ?>Print labels</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php done_message('Book'); ?>

        <div class="edit-layout">
            <form class="card" method="post" data-api="<?= e(url('api/books.php')) ?>">
                <h2>Book details</h2>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $isNew ? 'create' : 'update' ?>">
                <input type="hidden" name="id" value="<?= e($value('book_id')) ?>">
                <input type="hidden" name="google_volume_id" value="<?= e($value('google_volume_id')) ?>">
                <div class="isbn-row">
                    <div><?php field('isbn', 'ISBN (type or scan it, optional)', $value('isbn'), max: 20, required: false); ?></div>
                    <button id="lookup" class="small-button" type="button" data-url="<?= e(url('api/isbn.php')) ?>"><?= icon('find') ?>Fill from Google Books</button>
                </div>
                <p id="lookup_note" class="hint" role="status"></p>
                <?php
                field('title', 'Title', $value('title'), max: 300);
                field('subtitle', 'Subtitle', $value('subtitle'), max: 300, required: false);
                textarea_field('authors', 'Authors, one per line', $isNew ? '' : implode("\n", book_author_names($book['book_id'])), max: 2100);
                ?>
                <div class="pair">
                    <div><?php select_field('category_id', 'Category', ($isNew ? ['' => 'Choose a category'] : []) + category_options(), $value('category_id')); ?></div>
                    <div><?php select_field('resource_type', 'Type', options_of(RESOURCE_TYPES), $isNew ? 'BOOK' : $value('resource_type')); ?></div>
                </div>
                <?php if ($activeCopies): ?>
                    <label class="check"><input type="checkbox" name="relabel" value="1"> If I change the category, I will reprint the labels</label>
                <?php endif; ?>
                <div class="pair">
                    <div><?php field('publisher', 'Publisher', $value('publisher'), max: 200, required: false); ?></div>
                    <div><?php field('published_year', 'Year', $value('published_year'), type: 'number', required: false); ?></div>
                    <div><?php field('language', 'Language', $value('language'), max: 20, required: false); ?></div>
                    <div><?php field('pages', 'Pages', $value('pages'), type: 'number', required: false); ?></div>
                </div>
                <?php textarea_field('description', 'Description', $value('description'), 5); ?>
                <button type="submit"><?= icon('check') ?><?= $isNew ? 'Add the book' : 'Save' ?></button>
            </form>

            <div class="stack">
                <?php if ($isNew): ?>
                    <section class="card">
                        <h2>Next</h2>
                        <p class="muted">After saving, add its cover picture and its copies here. Each copy gets its call number, shelf and barcode on its own.</p>
                    </section>
                <?php else: ?>
                    <section class="card cover-card">
                        <h2>Cover picture</h2>
                        <div class="cover-preview"><?php book_cover($book); ?></div>
                        <form method="post" enctype="multipart/form-data" data-api="<?= e(url('api/books.php')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cover">
                            <input type="hidden" name="id" value="<?= e($book['book_id']) ?>">
                            <label class="drop-zone" for="cover">
                                <span class="drop-icon"><?= icon('cloud') ?></span>
                                <strong data-drop-name>Drop the cover picture here</strong>
                                <span class="muted-small">or <span class="drop-link">choose a file</span> · JPEG, PNG or WebP, at most 2 MB</span>
                                <input id="cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp" required>
                            </label>
                            <button class="wide" type="submit"><?= icon('cloud') ?>Upload the cover</button>
                        </form>
                        <?php if (cover_src($book['cover_url']) !== null): ?>
                            <form method="post" data-api="<?= e(url('api/books.php')) ?>" data-confirm="Take the picture off? A cover is drawn again." data-confirm-yes="Take it off">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="cover_delete">
                                <input type="hidden" name="id" value="<?= e($book['book_id']) ?>">
                                <button class="small-button" type="submit">Take the picture off</button>
                            </form>
                        <?php endif; ?>
                    </section>

                    <form class="card" method="post" data-api="<?= e(url('api/copies.php')) ?>">
                        <h2>Add copies</h2>
                        <p class="muted">The call number, shelf and barcode are chosen on their own. New copies go to the Just returned shelf.</p>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="book_id" value="<?= e($book['book_id']) ?>">
                        <div class="pair">
                            <div><?php field('count', 'How many', '1', type: 'number'); ?></div>
                            <div><?php select_field('condition', 'Condition', options_of(COPY_CONDITIONS), 'NEW'); ?></div>
                            <div><?php field('listed_price', 'Listed price in pesos', max: 9, required: false); ?></div>
                            <div><?php field('acquired_at', 'Date acquired', type: 'date', required: false); ?></div>
                        </div>
                        <?php field('accession_no', 'Barcode (leave empty to make one)', max: 30, required: false); ?>
                        <button type="submit"><?= icon('check') ?>Add</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$isNew): ?>
            <section class="card book-tabs" data-tab-set>
                <div class="tabs" role="tablist" aria-label="Copies and history">
                    <button type="button" role="tab" data-tab="copies" aria-controls="tab_copies">Copies <span class="count-pill"><?= e(count($activeCopies)) ?></span></button>
                    <button type="button" role="tab" data-tab="history" aria-controls="tab_history">History <span class="count-pill"><?= e($useTotals['borrowed']) ?></span></button>
                </div>
                <div class="tab-panel" id="tab_copies" role="tabpanel">
                <h2 class="unseen">Copies</h2>
                <?php if (!$copies): ?>
                    <div class="empty"><span class="disc"><?= icon('tag') ?></span><p>No copies yet. Add them above.</p></div>
                <?php else: ?>
                    <table class="data-table rows-open">
                        <thead><tr><th>Call number</th><th>Barcode</th><th>Shelf</th><th data-filter>Condition</th><th data-filter>Status</th><th data-filter>Place</th><th data-nosort><span class="unseen">Details</span></th></tr></thead>
                        <tbody>
                        <?php foreach ($copies as $row): ?>
                            <tr<?= $row['deleted_at'] === null ? '' : ' class="withdrawn"' ?>>
                                <td data-label="Call number"><span class="call"><?= e($row['call_no']) ?></span></td>
                                <td data-label="Barcode"><?= e($row['accession_no']) ?></td>
                                <?php if ($row['deleted_at'] === null): ?>
                                    <td data-label="Shelf"><?= e($row['shelf']) ?></td>
                                    <td data-label="Condition"><?= e(label_of($row['condition'])) ?></td>
                                    <td data-label="Status"><span class="badge <?= $row['status'] === 'AVAILABLE' ? 'ok' : (in_array($row['status'], ['MISSING', 'LOST'], true) ? 'bad' : 'wait') ?>"><?= e(label_of($row['status'])) ?></span></td>
                                    <td data-label="Place"><?= e(label_of($row['place'])) ?></td>
                                <?php else: ?>
                                    <td data-label="Shelf">Withdrawn</td>
                                    <td data-label="Condition"></td>
                                    <td data-label="Status"><span class="badge">Withdrawn</span></td>
                                    <td data-label="Place"><?= e($row['withdraw_reason']) ?></td>
                                <?php endif; ?>
                                <td><button class="small-button" type="button" command="show-modal" commandfor="copy_<?= e($row['copy_id']) ?>" data-open="copy_<?= e($row['copy_id']) ?>">Details</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                </div>
                <div class="tab-panel" id="tab_history" role="tabpanel">
                    <div class="panel-head">
                        <div>
                            <h2>Borrowing history</h2>
                            <p class="muted-small">Every loan of every copy, withdrawn ones too, kept by barcode because call numbers are reused. Open a loan for what happened, step by step.</p>
                        </div>
                    </div>
                    <div class="stat-tiles five">
                        <div><span class="tile-icon"><?= icon('history') ?></span><strong><?= e($useTotals['borrowed']) ?></strong><span>Times borrowed</span></div>
                        <div><span class="tile-icon"><?= icon('book') ?></span><strong><?= e($useTotals['inside']) ?></strong><span>Read inside</span></div>
                        <div class="<?= $useTotals['late'] > 0 ? 'is-warn' : '' ?>"><span class="tile-icon"><?= icon('clock') ?></span><strong><?= e($useTotals['late']) ?></strong><span>Came back late</span></div>
                        <div class="<?= $useTotals['lost'] > 0 ? 'is-bad' : '' ?>"><span class="tile-icon"><?= icon('alert') ?></span><strong><?= e($useTotals['lost']) ?></strong><span>Lost or ruined</span></div>
                        <div class="<?= $useTotals['penalties'] > 0 ? 'is-warn' : '' ?>"><span class="tile-icon"><?= icon('log') ?></span><strong><?= e($useTotals['penalties']) ?></strong><span>Penalties</span></div>
                    </div>
                    <?php loan_history_table($history, 'book'); ?>
                </div>
            </section>

            <?php foreach ($copies as $copy): ?>
                <?php require __DIR__ . '/../components/copy_box.php'; ?>
            <?php endforeach; ?>
            <?php loan_history_boxes($history); ?>

            <form class="card danger-zone" method="post" data-api="<?= e(url('api/books.php')) ?>" data-confirm="Archive this book? It disappears from the catalog, and can be restored from the Archived tab." data-confirm-yes="Archive" data-confirm-danger>
                <div>
                    <h2>Archive the book</h2>
                    <p class="muted">Only possible when every copy is withdrawn.</p>
                </div>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($book['book_id']) ?>">
                <button class="danger" type="submit">Archive the book</button>
            </form>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/labels.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN');

$categoryId = record_id($_GET['category'] ?? null);
$from = record_id($_GET['from'] ?? null);
$to = record_id($_GET['to'] ?? null);
$text = mb_substr(clean_lines($_GET['copies'] ?? ''), 0, 4000);
$labels = $text !== '' ? labels_by_list($text) : ($categoryId > 0 && $from > 0 && $to >= $from ? labels_by_range($categoryId, $from, $to) : []);

$title = 'Labels';
$scripts = ['print.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <div class="no-print">
            <h1>Labels</h1>
            <p class="muted">A spine label and a barcode for each copy, at most <?= e(MAX_LABELS) ?> at a time.</p>
            <form class="filters" method="get">
                <div><?php select_field('category', 'Category', category_options(), (string) $categoryId); ?></div>
                <div><?php field('from', 'From number', $from > 0 ? (string) $from : '1', type: 'number'); ?></div>
                <div><?php field('to', 'To number', $to > 0 ? (string) $to : '20', type: 'number'); ?></div>
                <button type="submit">Show</button>
            </form>
            <form class="card form" method="get">
                <?php textarea_field('copies', 'Or call numbers or barcodes, one per line', $text, 3, 4000); ?>
                <button type="submit">Show</button>
            </form>
            <?php if ($labels): ?>
                <p><?= e(count($labels)) ?> labels. <button id="print" type="button">Print</button></p>
            <?php elseif ($text !== '' || $categoryId > 0): ?>
                <p class="card">No copies found.</p>
            <?php endif; ?>
        </div>
        <div class="labels">
            <?php foreach ($labels as $row): ?>
                <div class="label">
                    <div class="spine"><strong><?= e($row['code']) ?></strong><strong><?= e($row['copy_no']) ?></strong></div>
                    <div class="bars">
                        <?= barcode_svg($row['accession_no']) /* our own numbers only */ ?>
                        <span><?= e($row['accession_no']) ?></span>
                        <small><?= e(mb_strimwidth($row['title'], 0, 34, '…', 'UTF-8')) ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

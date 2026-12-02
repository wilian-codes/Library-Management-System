<?php
// Spine labels with a QR code of the copy's barcode number, ready to print.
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
    <main class="page">
        <div class="no-print">
            <section class="page-head">
                <div>
                    <p class="eyebrow">Collection</p>
                    <h1>Labels</h1>
                    <p class="muted">A spine label and a QR code for each copy, at most <?= e(MAX_LABELS) ?> at a time. Stick the QR code on the back cover near the spine, so the desk scanner reads it without opening the book.</p>
                </div>
                <?php if ($labels): ?>
                    <button id="print" type="button"><?= icon('log') ?>Print <?= e(count($labels)) ?> labels</button>
                <?php endif; ?>
            </section>
            <div class="two">
                <form class="card" method="get">
                    <h2>By call number range</h2>
                    <div class="pair three">
                        <div><?php select_field('category', 'Category', category_options(), (string) $categoryId); ?></div>
                        <div><?php field('from', 'From number', $from > 0 ? (string) $from : '1', type: 'number'); ?></div>
                        <div><?php field('to', 'To number', $to > 0 ? (string) $to : '20', type: 'number'); ?></div>
                    </div>
                    <button type="submit">Show</button>
                </form>
                <form class="card" method="get">
                    <h2>By list</h2>
                    <?php textarea_field('copies', 'Call numbers or barcodes, one per line', $text, 3, 4000); ?>
                    <button type="submit">Show</button>
                </form>
            </div>
            <?php if (!$labels && ($text !== '' || $categoryId > 0)): ?>
                <section class="card"><div class="empty"><span class="disc"><?= icon('tag') ?></span><p>No copies found.</p></div></section>
            <?php endif; ?>
            <?php if ($labels): ?>
                <p class="muted"><?= e(count($labels)) ?> labels.</p>
            <?php endif; ?>
        </div>
        <div class="labels">
            <?php foreach ($labels as $row): ?>
                <div class="label">
                    <div class="spine"><strong><?= e($row['code']) ?></strong><strong><?= e($row['copy_no']) ?></strong></div>
                    <div class="label-qr"><?= qr_svg($row['accession_no']) /* our own numbers only, and the SVG is built by us */ ?></div>
                    <div class="label-text">
                        <strong><?= e($row['accession_no']) ?></strong>
                        <small><?= e(mb_strimwidth($row['title'], 0, 40, '…', 'UTF-8')) ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

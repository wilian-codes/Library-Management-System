<?php
// Labels with a QR code of the copy's barcode number, ready to print. Choose copies by a call number range
// or by a list (the book page sends its copies here). Each label: the QR code on the left, then the call number,
// the barcode and the title, with the category's colour as a strip.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/labels.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN');

$text = mb_substr(clean_lines($_GET['copies'] ?? ''), 0, 4000);
$isList = query_text('by') === 'list' || $text !== '';
$categoryId = record_id($_GET['category'] ?? null);
$from = record_id($_GET['from'] ?? null);
$to = record_id($_GET['to'] ?? null);
$asked = $isList ? $text !== '' : $categoryId > 0;
$labels = !$asked ? [] : ($isList ? labels_by_list($text) : ($from > 0 && $to >= $from ? labels_by_range($categoryId, $from, $to) : []));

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
                    <p class="muted">Choose copies, check the preview, then print. Stick each label on the back cover near the spine, so the desk scanner reads it without opening the book.</p>
                </div>
                <?php if ($labels): ?>
                    <button id="print" type="button"><?= icon('log') ?>Print <?= e(count($labels)) ?> <?= count($labels) === 1 ? 'label' : 'labels' ?></button>
                <?php endif; ?>
            </section>

            <section class="card">
                <div class="section-head">
                    <nav class="tabs" aria-label="Choose copies">
                        <a href="<?= e(url('pages/labels.php')) ?>"<?= $isList ? '' : ' aria-current="page"' ?>><?= icon('shelf') ?>By call number range</a>
                        <a href="<?= e(url('pages/labels.php?by=list')) ?>"<?= $isList ? ' aria-current="page"' : '' ?>><?= icon('tag') ?>By list</a>
                    </nav>
                </div>
                <?php if ($isList): ?>
                    <form method="get" class="inline-form label-form">
                        <input type="hidden" name="by" value="list">
                        <div><?php textarea_field('copies', 'Call numbers or barcodes, one per line (e.g. PSTR 1 or LIB000025)', $text, 4, 4000); ?></div>
                        <button type="submit"><?= icon('find') ?>Show the labels</button>
                    </form>
                <?php else: ?>
                    <form method="get" class="filters inline-filters">
                        <div><?php select_field('category', 'Category', category_options(), (string) $categoryId); ?></div>
                        <div><?php field('from', 'From number', $from > 0 ? (string) $from : '1', type: 'number'); ?></div>
                        <div><?php field('to', 'To number', $to > 0 ? (string) $to : '20', type: 'number'); ?></div>
                        <button type="submit"><?= icon('find') ?>Show the labels</button>
                    </form>
                <?php endif; ?>
                <p class="hint">At most <?= e(MAX_LABELS) ?> labels at a time. Withdrawn copies have no label.</p>
            </section>

        </div>

        <?php if ($asked): ?>
            <section class="card label-preview">
                <div class="section-head no-print">
                    <h2>Preview <span class="count-pill"><?= e(count($labels)) ?></span></h2>
                    <?php if ($labels): ?><p class="muted-small">This is how they print, actual size.</p><?php endif; ?>
                </div>
                <?php if (!$labels): ?>
                    <div class="empty"><span class="disc"><?= icon('tag') ?></span><p>No copies found. Check the numbers, or the category.</p></div>
                <?php endif; ?>
                <div class="labels">
            <?php foreach ($labels as $row): ?>
                <div class="label<?= $row['color'] === null ? '' : ' swatch-' . e(strtolower($row['color'])) ?>">
                    <div class="label-qr"><?= qr_svg($row['accession_no']) /* our own numbers only, and the SVG is built by us */ ?></div>
                    <div class="label-text">
                        <strong class="label-call"><?= e($row['call_no']) ?></strong>
                        <span class="label-barcode"><?= e($row['accession_no']) ?></span>
                        <small><?= e(mb_strimwidth($row['title'], 0, 48, '…', 'UTF-8')) ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

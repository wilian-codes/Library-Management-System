<?php
// Small charts as SVG. Each number is also written as text or in a table.

/** Days left of a borrowing. $clock comes from due_clock(). */
function due_ring(array $clock): void
{
    $part = round(100 * $clock['left'] / $clock['total'], 1);
    ?>
    <svg class="ring" viewBox="0 0 120 120" aria-hidden="true">
        <circle cx="60" cy="60" r="52"/>
        <circle cx="60" cy="60" r="52" pathLength="100" stroke-dasharray="<?= e($part) ?> 100" transform="rotate(-90 60 60)"<?= $part <= 0 ? ' visibility="hidden"' : '' ?>/>
        <text class="figure" x="60" y="64"><?= e($clock['left']) ?></text>
        <text x="60" y="82"><?= $clock['left'] === 1 ? 'day left' : 'days left' ?></text>
    </svg>
    <?php
}

/** One bar per month, oldest first. $rows come from loans_per_month(), newest first. */
function loans_chart(array $rows): void
{
    if (!$rows) {
        echo '<p>No loans yet.</p>';
        return;
    }

    $rows = array_reverse($rows);
    $most = max(array_column($rows, 'loans'));
    $width = 110 * count($rows);
    $words = array_map(fn($row) => date('F Y', strtotime($row['month'] . '-01')) . ': ' . $row['loans'], $rows);
    ?>
    <svg class="bars-chart" viewBox="0 0 <?= e(max(440, $width)) ?> 230" role="img" aria-label="<?= e(implode(', ', $words)) ?>">
        <?php foreach ($rows as $index => $row): ?>
            <?php $height = (int) round(160 * $row['loans'] / $most); $x = 110 * $index + 55; $y = 200 - $height; ?>
            <g>
                <title><?= e($words[$index]) ?></title>
                <path d="M<?= e($x - 55) ?> 10h110v190h-110z" fill="none" pointer-events="all"/>
                <rect x="<?= e($x - 21) ?>" y="<?= e($y) ?>" width="42" height="<?= e($height) ?>" rx="4"/>
                <text class="value" x="<?= e($x) ?>" y="<?= e($y - 8) ?>"><?= e($row['loans']) ?></text>
                <text x="<?= e($x) ?>" y="222"><?= e(date('M', strtotime($row['month'] . '-01'))) ?></text>
            </g>
        <?php endforeach; ?>
        <line x1="0" x2="<?= e($width) ?>" y1="200" y2="200"/>
    </svg>
    <?php
}
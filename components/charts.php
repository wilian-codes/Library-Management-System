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
/**
 * Vertical bars. $points is [[label, value, long label], ...] in the order shown.
 * Every value is also in the picture's label and its tooltip, so the chart is never the only way to read it.
 */
function bar_chart(array $points, string $unit = '', string $empty = 'Nothing yet.'): void
{
    if (!$points || max(array_column($points, 1)) == 0) {
        echo '<p class="muted">', e($empty), '</p>';
        return;
    }

    $most = max(array_column($points, 1));
    $step = max(44, (int) floor(640 / count($points)));
    $width = $step * count($points);
    $text = fn(array $point): string => ($point[2] ?? $point[0]) . ': ' . $unit . $point[1];
    ?>
    <svg class="bars-chart" viewBox="0 0 <?= e($width) ?> 230" role="img" aria-label="<?= e(implode(', ', array_map($text, $points))) ?>">
        <?php foreach ($points as $index => $point): ?>
            <?php $height = (int) round(160 * $point[1] / $most); $x = $step * $index + $step / 2; $y = 200 - $height; $bar = min(42, $step * .6); ?>
            <g>
                <title><?= e($text($point)) ?></title>
                <path d="M<?= e($x - $step / 2) ?> 10h<?= e($step) ?>v190h-<?= e($step) ?>z" fill="none" pointer-events="all"/>
                <rect x="<?= e($x - $bar / 2) ?>" y="<?= e($y) ?>" width="<?= e($bar) ?>" height="<?= e(max(2, $height)) ?>" rx="4"/>
                <text class="value" x="<?= e($x) ?>" y="<?= e($y - 8) ?>"><?= e($unit . $point[1]) ?></text>
                <text x="<?= e($x) ?>" y="222"><?= e($point[0]) ?></text>
            </g>
        <?php endforeach; ?>
        <line x1="0" x2="<?= e($width) ?>" y1="200" y2="200"/>
    </svg>
    <?php
}

/** Horizontal bars with their number at the end. $points is [[label, value], ...]. */
function share_chart(array $points, string $empty = 'Nothing yet.'): void
{
    $total = array_sum(array_column($points, 1));
    if ($total == 0) {
        echo '<p class="muted">', e($empty), '</p>';
        return;
    }

    $most = max(array_column($points, 1));
    $height = 34 * count($points);
    ?>
    <svg class="share-chart" viewBox="0 0 480 <?= e($height) ?>" role="img" aria-label="<?= e(implode(', ', array_map(fn($point) => "$point[0]: $point[1]", $points))) ?>">
        <?php foreach ($points as $index => $point): ?>
            <?php $y = 34 * $index; $length = (int) round(250 * $point[1] / $most); ?>
            <g>
                <title><?= e("$point[0]: $point[1] of $total") ?></title>
                <text x="0" y="<?= e($y + 21) ?>"><?= e($point[0]) ?></text>
                <rect class="track" x="160" y="<?= e($y + 8) ?>" width="250" height="18" rx="9"/>
                <rect x="160" y="<?= e($y + 8) ?>" width="<?= e(max(4, $length)) ?>" height="18" rx="9"/>
                <text class="value" x="420" y="<?= e($y + 21) ?>"><?= e($point[1]) ?></text>
            </g>
        <?php endforeach; ?>
    </svg>
    <?php
}

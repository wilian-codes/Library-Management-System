<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/reports.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN');

$from = filter_date(query_text('from')) ?: date('Y-m-d', strtotime('-3 months'));
$to = filter_date(query_text('to')) ?: date('Y-m-d');
$used = array_map(fn($row) => [$row['title'], $row['borrowed'], $row['inside'], $row['uses']], most_used(20, $from, $to));

// Title => [headings, rows, how many of the last columns are numbers]
$now = [
    'Overdue books' => [['Member', 'Title', 'Call number', 'Due', 'Days late'], report_overdue(), 1],
    'Missing and lost books' => [['Call number', 'Title', 'Status', 'Missing since', 'Listed price'], report_missing_and_lost(), 1],
];
$inRange = [
    'Most used books' => [['Title', 'Borrowed', 'Read inside', 'Total'], $used, 3],
    'Loans per month' => [['Month', 'Loans'], report_loans_per_month($from, $to), 1],
    'Payments per day' => [['Day', 'Method', 'Payments', 'Total'], report_payments_per_day($from, $to), 2],
];

$show = function (string $name, array $report): void {
    [$headings, $rows, $numbers] = $report;
    $class = fn(int $index): string => $index >= count($headings) - $numbers ? ' class="number"' : '';
    ?>
    <section class="card">
        <h2><?= e($name) ?> (<?= e(count($rows)) ?>)</h2>
        <?php if (!$rows): ?>
            <p>None.</p>
        <?php else: ?>
            <table>
                <thead><tr><?php foreach ($headings as $index => $heading): ?><th<?= $class($index) ?>><?= e($heading) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr><?php foreach (array_values($row) as $index => $cell): ?><td<?= $class($index) ?>><?= e($cell) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
    <?php
};

$title = 'Reports';
$scripts = ['print.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <div class="heading">
            <h1>Reports</h1>
            <button id="print" class="no-print" type="button">Print</button>
        </div>
        <h2>Right now</h2>
        <?php foreach ($now as $name => $report) { $show($name, $report); } ?>
        <h2><?= e(format_date($from)) ?> to <?= e(format_date($to)) ?></h2>
        <form class="filters no-print" method="get">
            <div><?php field('from', 'From', $from, type: 'date'); ?></div>
            <div><?php field('to', 'To', $to, type: 'date'); ?></div>
            <button type="submit">Show</button>
        </form>
        <?php foreach ($inRange as $name => $report) { $show($name, $report); } ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

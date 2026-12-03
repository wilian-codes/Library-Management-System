<?php
// Reports, for librarians and shelf assistants: charts for a chosen range, then the lists behind them.
// They were on the dashboard; the dashboard now only shows what needs someone today.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/dashboard.php';
require_once __DIR__ . '/../services/reports.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/charts.php';

$staff = require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$isLibrarian = $staff['role'] !== 'SHELF_ASSISTANT';

// Three months unless chosen.
$from = filter_date(query_text('from')) ?: date('Y-m-d', strtotime('-3 months'));
$to = filter_date(query_text('to')) ?: date('Y-m-d');

// Title => [id, headings, rows, columns to filter by].
$reports = [
    'Overdue books' => ['overdue', ['Member', 'Title', 'Call number', 'Due', 'Days late'], report_overdue(), []],
    'Missing and lost books' => ['missing', ['Call number', 'Title', 'Status', 'Missing since', 'Listed price'], report_missing_and_lost(), ['Status']],
    'Repair shelf' => ['repair', ['Call number', 'Title', 'Condition', 'Since'], report_repair(), ['Condition']],
    'Most used books' => ['used', ['Title', 'Borrowed', 'Read inside', 'Total'], array_map(fn($row) => [$row['title'], $row['borrowed'], $row['inside'], $row['uses']], most_used(20, $from, $to)), []],
];
if ($isLibrarian) {
    $reports['Payments per day'] = ['payments', ['Day', 'Method', 'Payments', 'Total'], report_payments_per_day($from, $to), ['Method']];
}

$title = 'Reports';
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Library work</p>
                <h1>Reports</h1>
                <p class="muted">How the library is used over a range of dates, and the full lists behind the dashboard.</p>
            </div>
        </section>

        <form class="card range" method="get" aria-label="Range of the charts">
            <h2><?= icon('calendar') ?>Range</h2>
            <div><label for="from">From</label><input id="from" name="from" type="date" value="<?= e($from) ?>"></div>
            <div><label for="to">To</label><input id="to" name="to" type="date" value="<?= e($to) ?>"></div>
            <button type="submit">Show</button>
        </form>

        <div class="two">
            <section class="card chart-card">
                <h2>Loans per month</h2>
                <?php bar_chart(loans_chart_points($from, $to), '', 'No loans in this range.'); ?>
            </section>
            <section class="card chart-card">
                <h2>Copies right now</h2>
                <?php share_chart(copies_by_status()); ?>
            </section>
            <section class="card chart-card">
                <h2>Online requests</h2>
                <?php share_chart(requests_by_status($from, $to), 'No requests in this range.'); ?>
            </section>
            <?php if ($isLibrarian): ?>
                <section class="card chart-card">
                    <h2>Money taken per day</h2>
                    <?php bar_chart(payments_chart_points($from, $to), '₱', 'No payments in this range.'); ?>
                </section>
            <?php else: ?>
                <section class="card chart-card">
                    <h2>Most used books</h2>
                    <?php share_chart(array_map(fn($row) => [mb_strimwidth($row['title'], 0, 24, '…'), $row['uses']], most_used(6, $from, $to))); ?>
                </section>
            <?php endif; ?>
        </div>

        <?php foreach ($reports as $reportName => [$reportId, $headings, $rows, $filters]): ?>
            <section class="card" id="<?= e($reportId) ?>">
                <h2><?= e($reportName) ?> <span class="count-pill"><?= e(count($rows)) ?></span></h2>
                <?php if (!$rows): ?>
                    <p class="muted">None.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead><tr><?php foreach ($headings as $heading): ?><th<?= in_array($heading, $filters, true) ? ' data-filter' : '' ?>><?= e($heading) ?></th><?php endforeach; ?></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr><?php foreach (array_values($row) as $index => $cell): ?><td data-label="<?= e($headings[$index]) ?>"><?= e($cell) ?></td><?php endforeach; ?></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

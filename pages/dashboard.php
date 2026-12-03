<?php
// The dashboard. Staff get today's numbers, charts and the reports. Readers browse the books here.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/dashboard.php';
require __DIR__ . '/../services/borrowing.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/charts.php';
require __DIR__ . '/../services/catalog.php';
require __DIR__ . '/../components/catalog_view.php';

$user = require_login();
$role = $user['role'];
$isWorking = $role !== 'MEMBER';
$isAdmin = $role === 'ADMIN';
$isLibrarian = $role === 'LIBRARIAN';

$numbers = match ($role) {
    'ADMIN' => admin_numbers(),
    'LIBRARIAN' => librarian_numbers(),
    'SHELF_ASSISTANT' => shelf_assistant_numbers(),
    default => [],
};
$me = load_member('u.user_id', $user['user_id']);
$books = my_books($user['user_id']);
$penalties = my_penalties($user['user_id']);
$hasBooksOut = in_array('BORROWED', array_column($books, 'status'), true);
$clock = $hasBooksOut ? due_clock(open_session($user['user_id'])) : null;
$waitingCount = count(array_filter($books, fn($row) => $row['status'] !== 'BORROWED'));

// The range of the charts and reports. Three months unless chosen.
$from = filter_date(query_text('from')) ?: date('Y-m-d', strtotime('-3 months'));
$to = filter_date(query_text('to')) ?: date('Y-m-d');

// Number => [icon, page]. Only pages that the same role may open.
$numberLinks = [
    'Requests to approve' => ['cart', 'pages/requests.php'],
    'Pickups waiting' => ['clock', 'pages/requests.php?show=ready'],
    'Hold shelf to clear' => ['shelf', 'pages/requests.php?show=ready'],
    'Cash today' => ['money', 'pages/transactions.php'],
    'Payments pending' => ['clock', 'pages/transactions.php?status=PENDING'],
    'Missing books' => ['find', 'pages/dashboard.php#missing'],
    'Repair shelf' => ['tool', 'pages/books.php'],
    'Just returned shelf' => ['back', 'pages/reshelve.php'],
    'Shelves to check today' => ['check', 'pages/shelf_checks.php'],
    'Flagged by runs' => ['alert', 'pages/shelf_checks.php'],
    'Active accounts' => ['users', 'pages/users.php?status=ACTIVE'],
    'Waiting for email check' => ['mail', 'pages/users.php?status=PENDING'],
    'Staff accounts' => ['user', 'pages/users.php'],
    'Logins today' => ['log', 'pages/audit_logs.php?action=LOGIN'],
];

$title = 'Dashboard';
$scripts = $isWorking ? [] : ['catalog.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="card hello<?= $isWorking ? '' : ' rose' ?>">
            <div>
                <h1>Hello, <?= e($user['first_name']) ?></h1>
                <p><?= e(label_of($isWorking ? $role : $user['member_type'])) ?><?= $isWorking ? ' · ' . e(date('l, F j')) : e(" · up to {$me['max_books']} books at a time") ?></p>
            </div>
            <div class="actions">
                <?php if ($isAdmin): ?>
                    <a class="button light" href="<?= e(url('pages/audit_logs.php')) ?>"><?= icon('log') ?>Audit logs</a>
                    <a class="button pink" href="<?= e(url('pages/users.php')) ?>"><?= icon('users') ?>Users</a>
                <?php elseif ($isWorking): ?>
                    <a class="button light" href="<?= e(url('pages/requests.php')) ?>"><?= icon('cart') ?>Requests</a>
                    <a class="button pink" href="<?= e(url('pages/desk.php')) ?>"><?= icon('scan') ?>Open the desk</a>
                <?php else: ?>
                    <a class="button light" href="<?= e(url('pages/history.php')) ?>">My borrowing</a>
                    <a class="button" href="<?= e(url('pages/my_card.php')) ?>">Show my card</a>
                <?php endif; ?>
            </div>
        </section>

        <?php done_message(); ?>

        <?php if (!$isWorking): ?>
            <section class="numbers" aria-label="My account">
                <a class="card" href="<?= e(url('pages/history.php')) ?>"><span class="disc"><?= icon('book') ?></span><span><strong><?= e(count($books) - $waitingCount) ?> of <?= e($me['max_books']) ?></strong>Books out</span></a>
                <a class="card" href="<?= e(url('pages/history.php')) ?>"><span class="disc"><?= icon('cart') ?></span><span><strong><?= e($waitingCount) ?></strong>Requests waiting</span></a>
                <a class="card<?= ($clock['left'] ?? 99) <= 2 ? ' warn' : '' ?>" href="<?= e(url('pages/history.php')) ?>"><span class="disc"><?= icon('clock') ?></span><span><strong><?= e($clock === null ? 'None' : $clock['text']) ?></strong>Due</span></a>
                <?php if ($user['needs_membership']): ?>
                    <?php $end = my_membership_end($user['user_id']); ?>
                    <a class="card<?= $end === null ? ' warn' : '' ?>" href="<?= e(url('pages/membership.php')) ?>"><span class="disc"><?= icon('money') ?></span><span><strong><?= e($end === null ? 'None' : date('M j', strtotime($end))) ?></strong>Membership ends</span></a>
                <?php else: ?>
                    <a class="card<?= $penalties ? ' warn' : '' ?>" href="<?= e(url('pages/history.php?show=issues')) ?>"><span class="disc"><?= icon('alert') ?></span><span><strong><?= e(count($penalties)) ?></strong>Penalties</span></a>
                <?php endif; ?>
            </section>

            <section class="part-in" aria-labelledby="browse_title">
                <div class="section-head">
                    <div>
                        <p class="eyebrow">Browse</p>
                        <h2 id="browse_title">Find your next book</h2>
                    </div>
                </div>
                <?php catalog_view('pages/dashboard.php', query_text('search'), record_id($_GET['category'] ?? null)); ?>
            </section>
        <?php else: ?>
            <section class="numbers" aria-label="Today">
                <?php foreach ($numbers as [$name, $number, $warn]): ?>
                    <?php [$numberIcon, $numberPage] = $numberLinks[$name]; ?>
                    <a class="card<?= $warn ? ' warn' : '' ?>" href="<?= e(url($numberPage)) ?>">
                        <span class="disc"><?= icon($numberIcon) ?></span>
                        <span><strong><?= e($number) ?></strong><?= e($name) ?></span>
                    </a>
                <?php endforeach; ?>
            </section>

            <?php if ($isAdmin): ?>
                <div class="two">
                    <section class="card chart-card">
                        <h2>Logins, last 14 days</h2>
                        <?php bar_chart(logins_chart_points(), '', 'No logins yet.'); ?>
                    </section>
                    <section class="card chart-card">
                        <h2>Accounts by role</h2>
                        <?php share_chart(accounts_by_role()); ?>
                    </section>
                </div>
                <section class="card">
                    <h2>Recent activity</h2>
                    <table class="data-table">
                        <thead><tr><th>When</th><th>Who</th><th data-filter>Action</th><th data-filter>Where</th></tr></thead>
                        <tbody>
                        <?php foreach (recent_activity() as $row): ?>
                            <tr>
                                <td data-label="When" data-sort="<?= e($row['created_at']) ?>"><?= e(date('M j, g:i A', strtotime($row['created_at']))) ?></td>
                                <td data-label="Who"><?= e($row['who']) ?></td>
                                <td data-label="Action"><?= e(label_of($row['action'])) ?></td>
                                <td data-label="Where"><?= e(label_of($row['module'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <a class="button light" href="<?= e(url('pages/audit_logs.php')) ?>">All audit logs</a>
                </section>
            <?php else: ?>
                <form class="card range" method="get" aria-label="Range of the charts">
                    <h2><?= icon('calendar') ?>Charts and reports</h2>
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

                <?php
                // Title => [id, headings, rows, columns to filter by]. They were the Reports page.
                $reports = [
                    'Overdue books' => ['overdue', ['Member', 'Title', 'Call number', 'Due', 'Days late'], report_overdue(), []],
                    'Missing and lost books' => ['missing', ['Call number', 'Title', 'Status', 'Missing since', 'Listed price'], report_missing_and_lost(), ['Status']],
                    'Most used books' => ['used', ['Title', 'Borrowed', 'Read inside', 'Total'], array_map(fn($row) => [$row['title'], $row['borrowed'], $row['inside'], $row['uses']], most_used(20, $from, $to)), []],
                ];
                if ($isLibrarian) {
                    $reports['Payments per day'] = ['payments', ['Day', 'Method', 'Payments', 'Total'], report_payments_per_day($from, $to), ['Method']];
                }
                ?>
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
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

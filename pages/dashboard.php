<?php
// The dashboard. Staff see only what needs someone now ("Needs attention"), a row of everyday numbers and one part
// for their role; charts and full lists are on pages/reports.php. Readers browse the books here.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/dashboard.php';
require __DIR__ . '/../services/borrowing.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../services/catalog.php';
require __DIR__ . '/../components/catalog_view.php';
require __DIR__ . '/../services/requests.php';
require __DIR__ . '/../components/request_cart.php';

$user = require_login();
$role = $user['role'];
$isWorking = $role !== 'MEMBER';
$isAdmin = $role === 'ADMIN';
$isLibrarian = $role === 'LIBRARIAN';

[$attention, $glance] = match ($role) {
    'ADMIN' => [admin_attention(), admin_glance()],
    'LIBRARIAN' => [librarian_attention(), librarian_glance()],
    'SHELF_ASSISTANT' => [shelf_assistant_attention(), shelf_assistant_glance()],
    default => [[], []],
};
// Only what has something waiting, the most urgent first.
$attention = array_values(array_filter($attention, fn(array $item): bool => $item['count'] > 0));
usort($attention, fn(array $one, array $two): int => ($one['tone'] === 'bad' ? 0 : 1) <=> ($two['tone'] === 'bad' ? 0 : 1));

$me = load_member('u.user_id', $user['user_id']);
$books = my_books($user['user_id']);
$penalties = my_penalties($user['user_id']);
$hasBooksOut = in_array('BORROWED', array_column($books, 'status'), true);
$clock = $hasBooksOut ? due_clock(open_session($user['user_id'])) : null;
$waitingCount = count(array_filter($books, fn($row) => $row['status'] !== 'BORROWED'));

$title = 'Dashboard';
$scripts = $isWorking ? [] : ['catalog.js', 'forms.js', 'cart.js'];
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
                <a class="card" href="<?= e(url('pages/history.php?view=requests')) ?>#loans"><span class="disc"><?= icon('cart') ?></span><span><strong><?= e($waitingCount) ?></strong>Books requested</span></a>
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
                <?php catalog_view('pages/dashboard.php', query_text('search'), record_id($_GET['category'] ?? null), cart_listed($me)); ?>
            </section>
        <?php else: ?>
            <section class="attention" aria-labelledby="attention_title">
                <div class="section-head">
                    <h2 id="attention_title">Needs attention <?php if ($attention): ?><span class="count-pill"><?= e(count($attention)) ?></span><?php endif; ?></h2>
                </div>
                <?php if (!$attention): ?>
                    <div class="card all-clear">
                        <span class="disc"><?= icon('check') ?></span>
                        <div><strong>All clear</strong><p>Nothing is waiting for you right now.</p></div>
                    </div>
                <?php else: ?>
                    <ul class="card attention-list">
                        <?php foreach ($attention as $item): ?>
                            <li class="tone-<?= e($item['tone']) ?>">
                                <span class="attention-icon"><?= icon($item['icon']) ?></span>
                                <span class="attention-text"><strong><?= e($item['title']) ?></strong><span><?= e($item['text']) ?></span></span>
                                <strong class="attention-count"><?= e($item['count']) ?></strong>
                                <?php if ($item['page'] !== null): ?>
                                    <a class="small-button" href="<?= e(url($item['page'])) ?>"><?= e($item['button']) ?><?= icon('go') ?></a>
                                <?php else: ?><span></span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="glance" aria-labelledby="glance_title">
                <h2 id="glance_title" class="unseen">At a glance</h2>
                <?php foreach ($glance as [$glanceLabel, $glanceValue, $glanceIcon, $glancePage]): ?>
                    <a class="glance-item" href="<?= e(url($glancePage)) ?>">
                        <span class="glance-icon"><?= icon($glanceIcon) ?></span>
                        <span><strong><?= e($glanceValue) ?></strong><?= e($glanceLabel) ?></span>
                    </a>
                <?php endforeach; ?>
            </section>

            <?php if ($isAdmin): ?>
                <section class="card">
                    <div class="section-head">
                        <h2>Recent activity</h2>
                        <a class="small-button" href="<?= e(url('pages/audit_logs.php')) ?>">All audit logs<?= icon('go') ?></a>
                    </div>
                    <ul class="activity-list">
                        <?php foreach (recent_activity() as $row): ?>
                            <li>
                                <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row['who'], 0, 1))) ?></span>
                                <span><strong><?= e($row['who']) ?></strong> <?= e(mb_strtolower(label_of($row['action']))) ?><span class="cell-sub"><?= e(label_of($row['module'])) ?></span></span>
                                <time datetime="<?= e(date('c', strtotime($row['created_at']))) ?>"><?= e(date('M j, g:i A', strtotime($row['created_at']))) ?></time>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php elseif ($isLibrarian): ?>
                <?php $overdue = report_overdue(); ?>
                <section class="card">
                    <div class="section-head">
                        <h2>Overdue now <span class="count-pill"><?= e(count($overdue)) ?></span></h2>
                        <a class="small-button" href="<?= e(url('pages/reports.php')) ?>">All reports<?= icon('go') ?></a>
                    </div>
                    <?php if (!$overdue): ?>
                        <div class="good-box"><?= icon('check') ?>Every book out is still on time.</div>
                    <?php else: ?>
                        <ul class="activity-list">
                            <?php foreach (array_slice($overdue, 0, 5) as [$overdueWho, $overdueTitle, $overdueCall, $overdueDue, $overdueDays]): ?>
                                <li>
                                    <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($overdueWho, 0, 1))) ?></span>
                                    <span><strong><?= e($overdueWho) ?></strong><span class="cell-sub"><?= e("$overdueCall · $overdueTitle") ?></span></span>
                                    <span class="badge bad"><?= e($overdueDays . ($overdueDays == 1 ? ' day late' : ' days late')) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (count($overdue) > 5): ?><a class="small-button" href="<?= e(url('pages/reports.php#overdue')) ?>">See all <?= e(count($overdue)) ?></a><?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="card">
                    <div class="section-head">
                        <h2>Today on the floor</h2>
                        <a class="small-button" href="<?= e(url('pages/reports.php')) ?>">Reports<?= icon('go') ?></a>
                    </div>
                    <ol class="routine">
                        <?php foreach (floor_routine_now() as [$stepTime, $stepText, $stepPage, $stepState]): ?>
                            <li class="<?= e($stepState) ?>"<?= $stepState === 'now' ? ' aria-current="step"' : '' ?>>
                                <time><?= e(date('g:i A', strtotime($stepTime))) ?></time>
                                <span><?= e($stepText) ?><?php if ($stepState === 'now'): ?> <span class="badge ok">Now</span><?php endif; ?></span>
                                <?php if ($stepPage !== null): ?><a class="small-button" href="<?= e(url($stepPage)) ?>">Open<?= icon('go') ?></a><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
<?php if (!$isWorking) { request_cart($me); } ?>
<?php require __DIR__ . '/../components/footer.php'; ?>

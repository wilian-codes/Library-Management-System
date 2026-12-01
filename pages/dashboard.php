<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/dashboard.php';
require __DIR__ . '/../services/borrowing.php';
require __DIR__ . '/../components/field.php';

$user = require_login();
$role = $user['role'];

$numbers = match ($role) {
    'ADMIN' => admin_numbers(),
    'LIBRARIAN' => librarian_numbers(),
    'SHELF_ASSISTANT' => shelf_assistant_numbers(),
    default => [],
};
$books = my_books($user['user_id']);
$penalties = my_penalties($user['user_id']);
$messages = my_messages($user['user_id']);
$me = load_member('u.user_id', $user['user_id']);
$hasBooksOut = in_array('BORROWED', array_column($books, 'status'), true);
$renewProblem = renew_problem($me);

$title = 'Dashboard';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <h1>Hello, <?= e($user['first_name']) ?></h1>
        <p class="muted"><?= e(label_of($role === 'MEMBER' ? $user['member_type'] : $role)) ?></p>

        <?php done_message(); ?>

        <?php if ($numbers): ?>
            <section class="numbers" aria-label="Today">
                <?php foreach ($numbers as [$name, $number, $warn]): ?>
                    <div class="card<?= $warn ? ' warn' : '' ?>">
                        <strong><?= e($number) ?></strong>
                        <span><?= e($name) ?></span>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if ($role === 'ADMIN'): ?>
            <section class="card">
                <h2>Most used books</h2>
                <table>
                    <thead><tr><th>Title</th><th class="number">Borrowed or read inside</th></tr></thead>
                    <tbody>
                    <?php foreach (most_used_books() as $row): ?>
                        <tr><td><?= e($row['title']) ?></td><td class="number"><?= e($row['uses']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
            <section class="card">
                <h2>Loans per month</h2>
                <table>
                    <thead><tr><th>Month</th><th class="number">Loans</th></tr></thead>
                    <tbody>
                    <?php foreach (loans_per_month() as $row): ?>
                        <tr><td><?= e(date('F Y', strtotime($row['month'] . '-01'))) ?></td><td class="number"><?= e($row['loans']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
            <section class="card">
                <h2>Recent activity</h2>
                <table>
                    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Where</th></tr></thead>
                    <tbody>
                    <?php foreach (recent_activity() as $row): ?>
                        <tr>
                            <td><?= e(date('M j, g:i A', strtotime($row['created_at']))) ?></td>
                            <td><?= e($row['who']) ?></td>
                            <td><?= e(label_of($row['action'])) ?></td>
                            <td><?= e(label_of($row['module'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <section class="card">
            <h2>My borrowing</h2>
            <?php if (!$books): ?>
                <p>You have no books out or waiting.</p>
            <?php else: ?>
                <table>
                    <thead><tr><th>Title</th><th>Call number</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($books as $row): ?>
                        <tr>
                            <td><?= e($row['title']) ?></td>
                            <td><?= e($row['call_no']) ?></td>
                            <td>
                                <?php if ($row['status'] === 'REQUESTED'): ?>
                                    Requested
                                <?php elseif ($row['status'] === 'ON_HOLD'): ?>
                                    Ready, pick up by <?= e(format_date($row['pickup_by'])) ?>
                                <?php elseif ($row['is_overdue']): ?>
                                    <span class="late">Overdue, was due <?= e(format_date($row['due_at'])) ?></span>
                                <?php else: ?>
                                    Due <?= e(format_date($row['due_at'])) ?>
                                <?php endif; ?>
                                <?php if ($row['status'] !== 'BORROWED'): ?>
                                    <form method="post" data-api="<?= e(url('api/requests.php')) ?>" data-confirm="Cancel this request?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                                        <button class="plain" type="submit">Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($hasBooksOut && $renewProblem === null): ?>
                    <form method="post" data-api="<?= e(url('api/renew.php')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit">Renew books out for <?= e($me['renewal_days']) ?> days</button>
                    </form>
                <?php elseif ($hasBooksOut): ?>
                    <p class="muted">Can't renew: <?= e($renewProblem) ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <?php if ($messages): ?>
            <section class="card">
                <h2>Messages</h2>
                <?php foreach ($messages as $row): ?>
                    <details>
                        <summary><?= e($row['title']) ?>, <?= e(format_date($row['created_at'])) ?></summary>
                        <p><?= nl2br(e($row['body'])) ?></p>
                    </details>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if ($penalties): ?>
            <section class="card">
                <h2>Penalties</h2>
                <table>
                    <thead><tr><th>Type</th><th>Reason</th><th>Until</th></tr></thead>
                    <tbody>
                    <?php foreach ($penalties as $row): ?>
                        <tr><td><?= e(label_of($row['type'])) ?></td><td><?= e($row['reason']) ?></td><td><?= e(format_date($row['ends_at'])) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <?php if ($user['needs_membership']): ?>
            <section class="card">
                <h2>Membership</h2>
                <?php $end = my_membership_end($user['user_id']); ?>
                <p><?= $end === null ? 'You have no active membership. You can still read inside for free.' : 'Active until ' . e(format_date($end)) . '.' ?> <a href="<?= e(url('pages/membership.php')) ?>">My membership</a></p>
            </section>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

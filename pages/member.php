<?php
// One member, for librarians and admins: who they are, what they have out, everything they borrowed (each loan opens a box),
// what stops them borrowing, every penalty (a running one can be waived with a reason) and their payments.
// A page of its own, unlike most lists' details: it holds too much for a box. The admin changes the account itself on pages/user.php.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/members.php';
require_once __DIR__ . '/../services/card.php';
require __DIR__ . '/../services/copies.php';
require __DIR__ . '/../components/loan_history.php';
require __DIR__ . '/../components/field.php';

$staff = require_role('LIBRARIAN');
$member = find_member(query_text('id'));

if ($member === null) {
    fail(404, 'This member does not exist.');
}

$userId = (int) $member['user_id'];
$isOwn = is_own_account($staff, $userId);
$penalties = penalties_of([$userId])[$userId] ?? [];
$running = array_values(array_filter($penalties, fn(array $penalty): bool => (bool) $penalty['is_running']));
$earlier = array_values(array_filter($penalties, fn(array $penalty): bool => !$penalty['is_running']));
$blocking = array_values(array_filter($running, fn(array $penalty): bool => $penalty['type'] !== 'STRIKE'));
$openLoans = open_loans_of([$userId])[$userId] ?? [];
$history = member_loan_history([$userId])[$userId] ?? [];
$payments = user_payments($userId);

[$standingText, $standingColour] = member_standing($member);
[$membershipText, $membershipColour] = member_membership($member);
$typeText = $member['role'] === 'MEMBER' ? label_of($member['member_type']) : label_of($member['role']) . ', borrows as an employee';
$initials = mb_strtoupper(mb_substr($member['first_name'], 0, 1) . mb_substr($member['last_name'], 0, 1));

$title = "{$member['first_name']} {$member['last_name']}";
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <div class="page-top">
            <a class="button light" href="<?= e(url('pages/members.php')) ?>" data-back><?= icon('go') ?>All members</a>
            <?php if ($staff['role'] === 'ADMIN'): ?>
                <a class="button light" href="<?= e(url('pages/user.php?id=' . rawurlencode($member['public_id']))) ?>"><?= icon('gear') ?>Account settings</a>
            <?php endif; ?>
        </div>
        <?php done_message(); ?>

        <section class="card member-hero">
            <span class="avatar big" aria-hidden="true"><?= e($initials) ?></span>
            <div>
                <p class="eyebrow"><?= e($typeText) ?></p>
                <h1><?= e($title) ?></h1>
                <p class="muted">
                    Card <?= e(card_number($member['public_id'])) ?>
                    <?php if ($member['employee_no'] !== null): ?> · <?= e($member['employee_no']) ?><?= $member['department'] === null ? '' : ', ' . e($member['department']) ?><?php endif; ?>
                    · <?= e($member['email']) ?>
                </p>
            </div>
            <span class="badge big <?= e($standingColour) ?>"><?= e($standingText) ?></span>
        </section>

        <div class="stat-tiles five member-tiles">
            <div><span class="tile-icon"><?= icon('book') ?></span><strong><?= e($member['books_out']) ?></strong><span>Books out<?= $member['books_waiting'] > 0 ? e(", {$member['books_waiting']} waiting") : '' ?></span></div>
            <div><span class="tile-icon"><?= icon('history') ?></span><strong><?= e($member['times_borrowed']) ?></strong><span>Borrowed in all</span></div>
            <div class="<?= $member['strikes'] > 0 ? 'is-warn' : '' ?>"><span class="tile-icon"><?= icon('alert') ?></span><strong><?= e($member['strikes']) ?> <small>of <?= e(setting_int('strike_limit')) ?></small></strong><span>Strikes now</span></div>
            <div class="<?= $blocking || $member['is_overdue'] ? 'is-bad' : '' ?>"><span class="tile-icon"><?= icon('clock') ?></span><strong><?= e(count($running)) ?></strong><span>Running penalties</span></div>
            <div class="<?= $membershipColour === '' ? 'is-warn' : '' ?>"><span class="tile-icon"><?= icon('card') ?></span><strong class="tile-text"><?= e($membershipText) ?></strong><span>Membership</span></div>
        </div>

        <div class="member-layout">
            <div class="stack">
                <section class="card">
                    <h2>Out and waiting <span class="count-pill"><?= e(count($openLoans)) ?></span></h2>
                    <?php if (!$openLoans): ?>
                        <p class="muted">Nothing out, nothing waiting.</p>
                    <?php else: ?>
                        <ul class="lines">
                            <?php foreach ($openLoans as $loan): ?>
                                <?php [$loanLabel, $loanColour] = open_loan_text($loan); ?>
                                <li><span class="call"><?= e($loan['call_no']) ?></span><span><?= e($loan['title']) ?></span><span class="badge <?= e($loanColour) ?>"><?= e($loanLabel) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="card">
                    <h2>Borrowing history <span class="count-pill"><?= e(count($history)) ?></span></h2>
                    <p class="muted-small">Every book they borrowed. Open one for what happened, step by step.</p>
                    <?php loan_history_table($history, 'member'); ?>
                </section>

                <?php if ($payments || $member['needs_membership']): ?>
                    <section class="card">
                        <h2>Payments <span class="count-pill"><?= e(count($payments)) ?></span></h2>
                        <?php if (!$payments): ?>
                            <p class="muted">No payments yet. Memberships are sold on Transactions.</p>
                        <?php else: ?>
                            <table class="data-table" data-tools>
                                <thead><tr><th>Date</th><th data-filter>For</th><th data-filter>Method</th><th data-filter>Status</th><th class="number">Amount</th></tr></thead>
                                <tbody>
                                <?php foreach ($payments as $row): ?>
                                    <tr>
                                        <td data-label="Date" data-sort="<?= e($row['created_at']) ?>"><?= e(format_date($row['created_at'])) ?></td>
                                        <td data-label="For"><?= e(label_of($row['type'])) ?></td>
                                        <td data-label="Method"><?= e(label_of($row['method'])) ?></td>
                                        <td data-label="Status"><span class="badge <?= e(['PAID' => 'ok', 'PENDING' => 'wait', 'FAILED' => 'bad'][$row['status']] ?? '') ?>"><?= e(label_of($row['status'])) ?></span><?php if ($row['void_reason'] !== null): ?><span class="cell-sub"><?= e($row['void_reason']) ?></span><?php endif; ?></td>
                                        <td data-label="Amount" class="number"><?= e(format_money($row['amount'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>

            <aside class="stack">
                <section class="card">
                    <h2>Can they borrow?</h2>
                    <?php if (!$blocking && !$member['is_overdue'] && $standingColour === 'ok'): ?>
                        <p class="good-box"><?= icon('check') ?>Yes. Nothing stops them.</p>
                    <?php else: ?>
                        <ul class="block-list">
                            <?php if ($member['is_overdue']): ?>
                                <li><span class="badge bad">Overdue book</span><span class="muted-small">Until it is back at the desk</span></li>
                            <?php endif; ?>
                            <?php if ($member['needs_membership'] && $member['membership_until'] === null): ?>
                                <li><span class="badge wait">No membership</span><span class="muted-small">Outsiders need one to borrow</span></li>
                            <?php endif; ?>
                            <?php foreach ($blocking as $penalty): ?>
                                <li><span class="badge <?= e(PENALTY_BADGES[$penalty['type']]) ?>"><?= e(label_of($penalty['type'])) ?></span><span class="muted-small"><?= e(penalty_until($penalty)) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($member['strikes'] > 0 && !$blocking && !$member['is_overdue']): ?>
                            <p class="muted-small">Strikes alone don't stop borrowing. At <?= e(setting_int('strike_limit')) ?> they become a suspension.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <dl class="sheet-details account-facts">
                        <dt>Account since</dt><dd><?= e(format_date($member['created_at'])) ?></dd>
                        <dt>Last borrowed</dt><dd><?= e($member['last_borrowed_at'] === null ? 'Never' : format_date($member['last_borrowed_at'])) ?></dd>
                        <?php if ($member['member_type'] === 'EMPLOYEE'): ?>
                            <dt>Company ID</dt><dd><?= e($member['identity_verified_at'] === null ? 'Not checked yet' : 'Checked ' . format_date($member['identity_verified_at'])) ?></dd>
                        <?php endif; ?>
                        <dt>Last login</dt><dd><?= e($member['last_login_at'] === null ? 'Never' : format_date($member['last_login_at'])) ?></dd>
                    </dl>
                </section>

                <section class="card">
                    <h2>Running penalties <span class="count-pill"><?= e(count($running)) ?></span></h2>
                    <?php if (!$running): ?>
                        <p class="good-box"><?= icon('check') ?>None.</p>
                    <?php else: ?>
                        <ul class="violation-list">
                            <?php foreach ($running as $penalty): ?>
                                <li class="running">
                                    <div class="violation-top">
                                        <span class="badge <?= e(PENALTY_BADGES[$penalty['type']]) ?>"><?= e(label_of($penalty['type'])) ?></span>
                                        <span class="muted-small">Since <?= e(format_date($penalty['starts_at'] ?? $penalty['created_at'])) ?></span>
                                    </div>
                                    <p><?= e($penalty['reason']) ?></p>
                                    <?php if ($penalty['title'] !== null): ?><p class="muted-small"><?= e("{$penalty['title']}, {$penalty['call_no']}") ?></p><?php endif; ?>
                                    <p class="muted-small"><?= e(penalty_until($penalty)) ?></p>
                                    <?php if (!$isOwn): ?>
                                        <details class="free-up">
                                            <summary>Waive it</summary>
                                            <form method="post" data-api="<?= e(url('api/penalties.php')) ?>" data-confirm="Waive this <?= e(strtolower(label_of($penalty['type']))) ?>? It stops counting right away, and the reason goes to the audit log." data-confirm-yes="Waive" data-confirm-danger>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="waive">
                                                <input type="hidden" name="id" value="<?= e($penalty['penalty_id']) ?>">
                                                <label for="reason_<?= e($penalty['penalty_id']) ?>">Why, e.g. a staff mistake</label>
                                                <textarea id="reason_<?= e($penalty['penalty_id']) ?>" name="reason" rows="2" maxlength="500" required></textarea>
                                                <button class="danger-full" type="submit">Waive</button>
                                            </form>
                                        </details>
                                    <?php else: ?>
                                        <small class="note">Your own penalty: another staff member must waive it.</small>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="card">
                    <h2>Earlier penalties <span class="count-pill"><?= e(count($earlier)) ?></span></h2>
                    <?php if (!$earlier): ?>
                        <p class="muted">None.</p>
                    <?php else: ?>
                        <ul class="past-list">
                            <?php foreach ($earlier as $penalty): ?>
                                <?php [$endText, $endColour] = penalty_ending($penalty); ?>
                                <li>
                                    <div class="violation-top">
                                        <strong><?= e(label_of($penalty['type'])) ?></strong>
                                        <span class="badge <?= e($endColour) ?>"><?= e($endText) ?></span>
                                    </div>
                                    <p class="muted-small"><?= e($penalty['reason']) ?><?= $penalty['title'] !== null ? e(" · {$penalty['call_no']}") : '' ?></p>
                                    <p class="muted-small"><?= e(format_date($penalty['starts_at'] ?? $penalty['created_at'])) ?><?= $penalty['ends_at'] !== null ? ' to ' . e(format_date($penalty['ends_at'])) : '' ?></p>
                                    <?php if ($penalty['resolution_note'] !== null): ?><p class="note"><?= e($penalty['resolution_note']) ?></p><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </aside>
        </div>

        <?php loan_history_boxes($history, true); ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

<?php
// One member, for librarians and admins. First the answer staff need most: can they borrow, and if not, every reason in
// plain words with what fixes it. Then tabs: Overview (what is out or waiting, the account), Penalties (grouped by what
// caused them; each opens a box that explains it and holds Waive), Borrowing history (each loan opens a box) and Payments.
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
$penalties = penalties_of([$userId])[$userId] ?? [];   // running ones first, then newest
$running = array_values(array_filter($penalties, fn(array $penalty): bool => (bool) $penalty['is_running']));
$blocking = array_values(array_filter($running, fn(array $penalty): bool => !in_array($penalty['type'], ['STRIKE', 'REQUEST_PAUSE'], true)));
$openLoans = open_loans_of([$userId])[$userId] ?? [];
$history = member_loan_history([$userId])[$userId] ?? [];
$payments = user_payments($userId);
$strikeLimit = setting_int('strike_limit');

[$standingText, $standingColour] = member_standing($member);
[$membershipText, $membershipColour] = member_membership($member);
$typeText = $member['role'] === 'MEMBER' ? label_of($member['member_type']) : label_of($member['role']) . ', borrows as an employee';
$initials = mb_strtoupper(mb_substr($member['first_name'], 0, 1) . mb_substr($member['last_name'], 0, 1));

// Every reason they can't borrow: [badge, what it is, what it means, the fix as a link [label, page] or the penalty's box].
$reasons = [];
if ($member['status'] === 'INACTIVE') {
    $reasons[] = ['', 'Account closed', 'The admin deactivated this account.', null, null];
}
if ($member['is_overdue']) {
    $reasons[] = ['bad', 'Overdue book', "Nothing new until every overdue book is back. Late days are counted when it is returned.", ['Return it at the Desk', 'pages/desk.php?mode=return'], null];
}
if ($member['needs_membership'] && $member['membership_until'] === null) {
    $reasons[] = ['wait', 'No membership', 'Outsiders need an active membership to borrow.', ['Sell one on Transactions', 'pages/transactions.php'], null];
}
foreach ($blocking as $penalty) {
    $fix = $penalty['type'] === 'REPLACEMENT' ? ['Settle it at the Desk', 'pages/desk.php'] : null;
    $reasons[] = [PENALTY_BADGES[$penalty['type']], label_of($penalty['type']), penalty_until($penalty) . '. ' . $penalty['reason'], $fix, $penalty['penalty_id']];
}
$pause = array_values(array_filter($running, fn(array $penalty): bool => $penalty['type'] === 'REQUEST_PAUSE'))[0] ?? null;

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

        <section class="card standing-card <?= $reasons ? 'is-blocked' : 'is-clear' ?>" aria-labelledby="standing_title">
            <div class="standing-head">
                <span class="disc"><?= icon($reasons ? 'alert' : 'check') ?></span>
                <div>
                    <h2 id="standing_title"><?= $reasons ? 'They can\'t borrow right now' : 'They can borrow' ?></h2>
                    <p class="muted-small">
                        <?php if (!$reasons): ?>
                            Nothing stops them<?= $member['strikes'] > 0 ? e(". {$member['strikes']} of $strikeLimit strikes: at $strikeLimit they become a suspension") : '' ?>.
                        <?php else: ?>
                            <?= e(count($reasons) === 1 ? 'One thing stops them' : count($reasons) . ' things stop them') ?>. Each must be cleared before they can borrow, request or add books.
                        <?php endif; ?>
                        <?php if ($pause !== null): ?> Online requests are paused until <?= e(format_date($pause['ends_at'])) ?>; the desk still works.<?php endif; ?>
                    </p>
                </div>
            </div>
            <?php if ($reasons): ?>
                <ul class="reason-list">
                    <?php foreach ($reasons as [$badge, $what, $meaning, $fix, $penaltyId]): ?>
                        <li>
                            <span class="badge <?= e($badge) ?>"><?= e($what) ?></span>
                            <span class="grow"><?= e($meaning) ?></span>
                            <?php if ($fix !== null): ?>
                                <a class="small-button" href="<?= e(url($fix[1])) ?>"><?= icon('go') ?><?= e($fix[0]) ?></a>
                            <?php endif; ?>
                            <?php if ($penaltyId !== null): ?>
                                <button class="small-button" type="button" command="show-modal" commandfor="penalty_<?= e($penaltyId) ?>" data-open="penalty_<?= e($penaltyId) ?>"><?= icon('go') ?>Details</button>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <div class="stat-tiles five member-tiles">
            <div><span class="tile-icon"><?= icon('book') ?></span><strong><?= e($member['books_out']) ?></strong><span>Books out<?= $member['books_waiting'] > 0 ? e(", {$member['books_waiting']} waiting") : '' ?></span></div>
            <div><span class="tile-icon"><?= icon('history') ?></span><strong><?= e($member['times_borrowed']) ?></strong><span>Borrowed in all</span></div>
            <div class="<?= $member['strikes'] > 0 ? 'is-warn' : '' ?>"><span class="tile-icon"><?= icon('alert') ?></span><strong><?= e($member['strikes']) ?> <small>of <?= e($strikeLimit) ?></small></strong><span>Strikes now</span></div>
            <div class="<?= $running ? 'is-bad' : '' ?>"><span class="tile-icon"><?= icon('clock') ?></span><strong><?= e(count($running)) ?></strong><span>Running penalties</span></div>
            <div class="<?= $membershipColour === '' ? 'is-warn' : '' ?>"><span class="tile-icon"><?= icon('card') ?></span><strong class="tile-text"><?= e($membershipText) ?></strong><span>Membership</span></div>
        </div>

        <div class="member-tabs" data-tab-set>
            <div class="page-tabs" role="tablist" aria-label="About this member">
                <button type="button" role="tab" id="tab_overview" data-tab="overview" aria-controls="panel_overview"><?= icon('user') ?>Overview</button>
                <button type="button" role="tab" id="tab_penalties" data-tab="penalties" aria-controls="panel_penalties"><?= icon('alert') ?>Penalties <span class="count-pill"><?= e(count($penalties)) ?></span></button>
                <button type="button" role="tab" id="tab_history" data-tab="history" aria-controls="panel_history"><?= icon('history') ?>Borrowing history <span class="count-pill"><?= e(count($history)) ?></span></button>
                <button type="button" role="tab" id="tab_payments" data-tab="payments" aria-controls="panel_payments"><?= icon('money') ?>Payments <span class="count-pill"><?= e(count($payments)) ?></span></button>
            </div>

            <div class="two" id="panel_overview" role="tabpanel" aria-labelledby="tab_overview">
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
                    <h2>Account</h2>
                    <dl class="sheet-details account-facts">
                        <dt>Type</dt><dd><?= e($typeText) ?></dd>
                        <dt>Membership</dt><dd><?= e($membershipText) ?></dd>
                        <dt>Account since</dt><dd><?= e(format_date($member['created_at'])) ?></dd>
                        <dt>Last borrowed</dt><dd><?= e($member['last_borrowed_at'] === null ? 'Never' : format_date($member['last_borrowed_at'])) ?></dd>
                        <?php if ($member['member_type'] === 'EMPLOYEE'): ?>
                            <dt>Company ID</dt><dd><?= e($member['identity_verified_at'] === null ? 'Not checked yet, the desk checks it at their first borrowing' : 'Checked ' . format_date($member['identity_verified_at'])) ?></dd>
                        <?php endif; ?>
                        <dt>Last login</dt><dd><?= e($member['last_login_at'] === null ? 'Never' : format_date($member['last_login_at'])) ?></dd>
                    </dl>
                </section>
            </div>

            <section class="card" id="panel_penalties" role="tabpanel" aria-labelledby="tab_penalties">
                <div class="section-head">
                    <div>
                        <h2>Penalties</h2>
                        <p class="muted-small">Grouped by what caused them, running ones first. Open a penalty to see what it means, and to waive it.</p>
                    </div>
                    <div class="strike-meter" aria-label="<?= e("{$member['strikes']} of $strikeLimit strikes") ?>">
                        <span class="strike-dots"><?php for ($dot = 1; $dot <= $strikeLimit; $dot++): ?><span class="<?= $dot <= $member['strikes'] ? 'on' : '' ?>"></span><?php endfor; ?></span>
                        <span><strong><?= e($member['strikes']) ?> of <?= e($strikeLimit) ?> strikes</strong><small>in the last <?= e(setting_int('strike_window_days')) ?> days</small></span>
                    </div>
                </div>
                <?php if (!$penalties): ?>
                    <div class="empty small-empty"><span class="disc"><?= icon('check') ?></span><p>No penalties, ever.</p></div>
                <?php else: ?>
                    <div class="penalty-cases">
                        <?php foreach (penalty_cases($penalties) as $case): ?>
                            <article class="penalty-case <?= $case['is_running'] ? 'is-running' : '' ?>">
                                <div class="penalty-case-head">
                                    <div>
                                        <h3><?= e($case['title']) ?></h3>
                                        <p class="muted-small"><?= $case['book'] === null ? '' : e($case['book']) . ' · ' ?><?= e(format_date($case['when'])) ?></p>
                                    </div>
                                    <span class="badge <?= $case['is_running'] ? 'bad' : '' ?>"><?= $case['is_running'] ? 'Running' : 'Over' ?></span>
                                </div>
                                <p class="penalty-story"><?= e($case['story']) ?></p>
                                <ul class="penalty-lines">
                                    <?php foreach ($case['penalties'] as $penalty): ?>
                                        <?php [$stateText, $stateColour] = penalty_state($penalty); ?>
                                        <li>
                                            <span class="badge <?= e($penalty['is_running'] ? PENALTY_BADGES[$penalty['type']] : '') ?>"><?= e(label_of($penalty['type'])) ?></span>
                                            <span class="penalty-line-until"><?= $penalty['is_running'] ? e(penalty_until($penalty)) : e($penalty['ends_at'] === null ? $penalty['reason'] : 'Until ' . format_date($penalty['ends_at'])) ?></span>
                                            <span class="badge <?= e($stateColour) ?>"><?= e($stateText) ?></span>
                                            <button class="small-button" type="button" command="show-modal" commandfor="penalty_<?= e($penalty['penalty_id']) ?>" data-open="penalty_<?= e($penalty['penalty_id']) ?>"><?= icon('go') ?>Details</button>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card" id="panel_history" role="tabpanel" aria-labelledby="tab_history">
                <h2>Borrowing history</h2>
                <p class="muted-small">Every book they borrowed. Open one for what happened, step by step.</p>
                <?php loan_history_table($history, 'member'); ?>
            </section>

            <section class="card" id="panel_payments" role="tabpanel" aria-labelledby="tab_payments">
                <h2>Payments</h2>
                <?php if (!$payments): ?>
                    <p class="muted"><?= $member['needs_membership'] ? 'No payments yet. Memberships are sold on Transactions.' : 'No payments. Employees never pay.' ?></p>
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
        </div>

        <?php foreach ($penalties as $penalty): ?>
            <?php $box = "penalty_{$penalty['penalty_id']}"; [$stateText, $stateColour] = penalty_state($penalty); $canWaive = $penalty['is_running'] && !$isOwn; ?>
            <dialog class="sheet" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
                <div class="sheet-head">
                    <span class="disc"><?= icon('alert') ?></span>
                    <div>
                        <p class="eyebrow">Penalty</p>
                        <h2 id="<?= e($box) ?>_title"><?= e(label_of($penalty['type'])) ?></h2>
                        <p class="muted"><?= e($title) ?></p>
                    </div>
                    <span class="badge big <?= e($stateColour) ?>"><?= e($stateText) ?></span>
                </div>
                <p class="meaning-box"><?= e(penalty_meaning($penalty['type'])) ?></p>
                <dl class="sheet-details">
                    <dt>Why</dt><dd><?= e($penalty['reason']) ?></dd>
                    <?php if ($penalty['title'] !== null): ?><dt>Book</dt><dd><?= e("{$penalty['call_no']}, {$penalty['title']}") ?></dd><?php endif; ?>
                    <dt>From</dt><dd><?= e(format_date($penalty['starts_at'] ?? $penalty['created_at'])) ?></dd>
                    <dt><?= $penalty['is_running'] ? 'Until' : 'Ended' ?></dt><dd><?= $penalty['is_running'] ? e(penalty_until($penalty)) : e($penalty['ends_at'] === null ? $stateText : format_date($penalty['ends_at'])) ?></dd>
                    <?php if ($penalty['resolution_note'] !== null): ?><dt>Note</dt><dd><?= e($penalty['resolution_note']) ?></dd><?php endif; ?>
                </dl>
                <?php if ($canWaive): ?>
                    <form id="<?= e($box) ?>_form" method="post" data-api="<?= e(url('api/penalties.php')) ?>" data-confirm="Waive this <?= e(strtolower(label_of($penalty['type']))) ?>? It stops counting right away, and the reason goes to the audit log." data-confirm-yes="Waive" data-confirm-danger>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="waive">
                        <input type="hidden" name="id" value="<?= e($penalty['penalty_id']) ?>">
                        <label for="<?= e($box) ?>_reason">Waive it: why? (e.g. a staff mistake)</label>
                        <textarea id="<?= e($box) ?>_reason" name="reason" rows="2" maxlength="500" required></textarea>
                    </form>
                <?php elseif ($penalty['is_running']): ?>
                    <p class="note-box"><?= icon('alert') ?><span>This is your own penalty: another staff member must waive it.</span></p>
                <?php endif; ?>
                <div class="sheet-foot">
                    <?php if ($penalty['type'] === 'REPLACEMENT' && $penalty['is_running']): ?>
                        <a class="button light push-left" href="<?= e(url('pages/desk.php')) ?>"><?= icon('scan') ?>Settle it at the Desk</a>
                    <?php endif; ?>
                    <button class="plain" type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
                    <?php if ($canWaive): ?>
                        <button class="danger-full" type="submit" form="<?= e($box) ?>_form">Waive</button>
                    <?php endif; ?>
                </div>
            </dialog>
        <?php endforeach; ?>

        <?php loan_history_boxes($history, true); ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

<?php
// Members, for the librarian: who is blocked and why. Each row opens a box with every penalty,
// where a running one can be freed (waived) with a reason. The admin manages accounts on Users.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/members.php';
require __DIR__ . '/../services/card.php';
require __DIR__ . '/../components/pagination.php';
require __DIR__ . '/../components/field.php';

$staff = require_role('LIBRARIAN');
$search = query_text('search');
$show = array_key_exists(query_text('show'), MEMBER_FILTERS) ? query_text('show') : '';
$list = list_members($search, $show, query_page());
$penalties = penalties_of(array_column($list['rows'], 'user_id'));
$kinds = ['SUSPENSION' => 'bad', 'STRIKE' => 'bad', 'REQUEST_PAUSE' => 'wait', 'REPLACEMENT' => 'bad', 'HR_REFERRAL' => 'bad', 'MEMBERSHIP_CANCELLED' => 'bad'];

$title = 'Members';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Members and money</p>
                <h1>Members</h1>
                <p class="muted">Suspensions, strikes and everything else that stops someone borrowing. Open a member to see why, and free them up when it was a mistake.</p>
            </div>
        </section>
        <?php done_message(); ?>

        <section class="card">
            <div class="section-head">
                <nav class="tabs" aria-label="Show">
                    <?php foreach (MEMBER_FILTERS as $name => [$label]): ?>
                        <a href="<?= e(url('pages/members.php') . '?' . http_build_query(array_filter(['show' => $name, 'search' => $search]))) ?>"<?= $show === $name ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                    <?php endforeach; ?>
                </nav>
                <form class="search" method="get" role="search">
                    <?= icon('find') ?>
                    <label class="unseen" for="search">Name or employee number</label>
                    <input id="search" name="search" type="search" value="<?= e($search) ?>" maxlength="100" placeholder="Name or employee number">
                    <?php if ($show !== ''): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?>
                    <button type="submit">Search</button>
                </form>
            </div>

            <?php if (!$list['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('users') ?></span><p>Nobody found.</p></div>
            <?php else: ?>
                <table class="data-table rows-open" data-server>
                    <thead><tr><?php sort_header('Member', 'name'); sort_header('Type', 'type'); sort_header('Books out', 'out', 'number'); sort_header('Strikes', 'strikes', 'number'); sort_header('Running penalties', 'penalties', 'number'); ?><th>Status</th><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <tr>
                            <td data-label="Member"><span class="person-cell"><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row['first_name'], 0, 1))) ?></span><span><strong><?= e("{$row['first_name']} {$row['last_name']}") ?></strong><small class="note">Card <?= e(card_number($row['public_id'])) ?></small></span></span></td>
                            <td data-label="Type"><?= e($row['role'] === 'MEMBER' ? label_of($row['member_type']) : label_of($row['role'])) ?><?= $row['employee_no'] !== null ? '<small class="note">' . e($row['employee_no']) . '</small>' : '' ?></td>
                            <td data-label="Books out" class="number"><?= e($row['books_out']) ?></td>
                            <td data-label="Strikes" class="number"><?= e($row['strikes']) ?></td>
                            <td data-label="Running penalties" class="number"><?= e($row['active_penalties']) ?></td>
                            <td data-label="Status">
                                <?php if ($row['status'] === 'INACTIVE'): ?>
                                    <span class="badge">Account closed</span>
                                <?php elseif ($row['is_overdue']): ?>
                                    <span class="badge bad">Overdue book</span>
                                <?php elseif ($row['suspended_until'] !== null): ?>
                                    <span class="badge bad">Suspended until <?= e(date('M j', strtotime($row['suspended_until']))) ?></span>
                                <?php elseif ($row['active_penalties'] > 0): ?>
                                    <span class="badge wait">Has a penalty</span>
                                <?php else: ?>
                                    <span class="badge ok">Good standing</span>
                                <?php endif; ?>
                            </td>
                            <td><button class="small-button" type="button" command="show-modal" commandfor="member_<?= e($row['user_id']) ?>" data-open="member_<?= e($row['user_id']) ?>">Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($list, ['show' => $show, 'search' => $search]); ?>

                <?php foreach ($list['rows'] as $row): ?>
                    <?php $rows = $penalties[$row['user_id']] ?? []; $isOwn = is_own_account($staff, $row['user_id']); ?>
                    <dialog class="sheet wide" id="member_<?= e($row['user_id']) ?>" aria-labelledby="member_<?= e($row['user_id']) ?>_title">
                        <div class="member-head">
                            <span class="avatar big" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row['first_name'], 0, 1) . mb_substr($row['last_name'], 0, 1))) ?></span>
                            <div>
                                <h2 id="member_<?= e($row['user_id']) ?>_title"><?= e("{$row['first_name']} {$row['last_name']}") ?></h2>
                                <p class="muted"><?= e(label_of($row['member_type'])) ?> · <?= e($row['books_out']) ?> out · <?= e($row['strikes']) ?> strikes</p>
                            </div>
                        </div>
                        <?php if (!$rows): ?>
                            <p class="good-box"><?= icon('check') ?>No penalties in the last year.</p>
                        <?php endif; ?>
                        <ul class="violation-list">
                            <?php foreach ($rows as $penalty): ?>
                                <li class="<?= $penalty['is_running'] ? 'running' : '' ?>">
                                    <div class="violation-top">
                                        <span class="badge <?= e($penalty['is_running'] ? $kinds[$penalty['type']] : '') ?>"><?= e(label_of($penalty['type'])) ?></span>
                                        <span class="muted-small"><?= e(format_date($penalty['starts_at'] ?? $penalty['created_at'])) ?><?= $penalty['ends_at'] !== null ? ' to ' . e(format_date($penalty['ends_at'])) : '' ?></span>
                                        <span class="badge <?= $penalty['is_running'] ? 'bad' : 'ok' ?>"><?= $penalty['is_running'] ? 'Running' : e(label_of($penalty['status'])) ?></span>
                                    </div>
                                    <p><?= e($penalty['reason']) ?><?= $penalty['title'] !== null ? e(" ({$penalty['title']}, {$penalty['call_no']})") : '' ?></p>
                                    <?php if ($penalty['resolution_note'] !== null): ?><small class="note"><?= e($penalty['resolution_note']) ?></small><?php endif; ?>
                                    <?php if ($penalty['is_running'] && !$isOwn): ?>
                                        <details class="free-up">
                                            <summary>Free them up</summary>
                                            <form method="post" data-api="<?= e(url('api/penalties.php')) ?>" data-confirm="Waive this <?= e(strtolower(label_of($penalty['type']))) ?>? It stops counting right away, and the reason goes to the audit log." data-confirm-yes="Waive" data-confirm-danger>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="waive">
                                                <input type="hidden" name="id" value="<?= e($penalty['penalty_id']) ?>">
                                                <label for="reason_<?= e($penalty['penalty_id']) ?>">Why, e.g. a staff mistake</label>
                                                <textarea id="reason_<?= e($penalty['penalty_id']) ?>" name="reason" rows="2" maxlength="500" required></textarea>
                                                <button class="danger-full" type="submit">Waive</button>
                                            </form>
                                        </details>
                                    <?php elseif ($penalty['is_running']): ?>
                                        <small class="note">Your own penalty: another staff member must free it.</small>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="sheet-actions"><button type="button" command="close" commandfor="member_<?= e($row['user_id']) ?>" data-close>Close</button></div>
                    </dialog>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

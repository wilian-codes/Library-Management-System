<?php
// The borrowing history of a book or one copy (rows of book_loan_history()), for librarians and admins.
// loan_history_table() draws the list (book page History tab, and each copy's box), each row with a Details button.
// loan_history_boxes() draws one Details box per loan. Call it once per page, outside other boxes: the copy boxes open the same ones.

/** The member's page (pages/member.php), or null for an archived account. */
function loan_member_link(array $row): ?string
{
    if ($row['member_deleted_at'] !== null) {
        return null;
    }

    return url('pages/member.php?id=' . rawurlencode($row['member_public_id']));
}

function loan_initials(array $row): string
{
    return mb_strtoupper(mb_substr((string) $row['first_name'], 0, 1) . mb_substr((string) $row['last_name'], 0, 1));
}

/** "Lia S." */
function loan_staff_name(?string $first, ?string $last): string
{
    return $first === null ? '' : trim($first . ' ' . mb_substr((string) $last, 0, 1) . '.');
}

/** Days between borrowing and its return (or today while it is out). */
function loan_days_out(array $row): int
{
    $end = $row['returned_at'] ?? $row['lost_at'] ?? date('Y-m-d H:i:s');

    return max(0, (int) (new DateTime(substr($row['borrowed_at'], 0, 10)))->diff(new DateTime(substr($end, 0, 10)))->format('%r%a'));
}

const LOAN_PENALTY_BADGE = ['ACTIVE' => 'bad', 'RESOLVED' => '', 'WAIVED' => 'wait'];

/**
 * $view: 'book' (every copy of a book: member and copy columns), 'copy' (one copy: member column),
 * 'member' (one member: book column, on the Members page).
 */
function loan_history_table(array $rows, string $view): void
{
    if (!$rows) {
        $emptyText = ['book' => 'No copy of this book was borrowed yet.', 'copy' => 'This copy was not borrowed yet.', 'member' => 'Nothing borrowed yet.'][$view];
        ?>
        <div class="empty"><span class="disc"><?= icon('history') ?></span><p><?= e($emptyText) ?></p></div>
        <?php
        return;
    }
    ?>
    <table class="data-table rows-open loan-history" data-tools>
        <thead><tr>
            <th><?= $view === 'member' ? 'Book' : 'Member' ?></th>
            <?php if ($view === 'book'): ?><th data-filter>Copy</th><?php endif; ?>
            <th>Borrowed</th><th>Returned</th><th data-filter>Result</th><th data-filter>Penalties</th><th data-nosort><span class="unseen">Details</span></th>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <?php [$resultClass, $resultText] = loan_result($row); $active = count(array_filter($row['penalties'], fn(array $penalty): bool => $penalty['status'] === 'ACTIVE')); ?>
            <tr>
                <?php if ($view === 'member'): ?>
                <td data-label="Book" data-sort="<?= e($row['title']) ?>">
                    <strong><?= e($row['title']) ?></strong>
                    <span class="cell-sub"><span class="call"><?= e($row['call_no']) ?></span> · <?= e($row['accession_no']) ?></span>
                </td>
                <?php else: ?>
                <td data-label="Member" data-sort="<?= e("{$row['last_name']} {$row['first_name']}") ?>">
                    <span class="person-cell">
                        <span class="avatar" aria-hidden="true"><?= e(loan_initials($row)) ?></span>
                        <span><strong><?= e("{$row['first_name']} {$row['last_name']}") ?></strong>
                        <span class="cell-sub"><?= e($row['member_deleted_at'] !== null ? 'Archived account' : ($row['employee_no'] === null ? 'Outsider' : "Employee {$row['employee_no']}")) ?></span></span>
                    </span>
                </td>
                <?php endif; ?>
                <?php if ($view === 'book'): ?>
                    <td data-label="Copy" data-sort="<?= e($row['accession_no']) ?>">
                        <span class="call"><?= e($row['call_no']) ?></span>
                        <span class="cell-sub"><?= e($row['accession_no']) ?><?= $row['copy_withdrawn_at'] === null ? '' : ', withdrawn' ?></span>
                    </td>
                <?php endif; ?>
                <td data-label="Borrowed" data-sort="<?= e($row['borrowed_at']) ?>"><?= e(format_date($row['borrowed_at'])) ?><span class="cell-sub">Due <?= e(format_date($row['due_at'])) ?></span></td>
                <td data-label="Returned" data-sort="<?= e((string) ($row['returned_at'] ?? $row['lost_at'] ?? '9999')) ?>">
                    <?php if ($row['returned_at'] !== null): ?>
                        <?= e(format_date($row['returned_at'])) ?><span class="cell-sub"><?= e(loan_days_out($row)) ?> days out</span>
                    <?php elseif ($row['status'] === 'LOST'): ?>
                        <span class="muted">Never</span><span class="cell-sub">Lost <?= e(format_date($row['lost_at'])) ?></span>
                    <?php else: ?>
                        <span class="muted">Not yet</span><span class="cell-sub"><?= e(loan_days_out($row)) ?> days out</span>
                    <?php endif; ?>
                </td>
                <td data-label="Result"><span class="badge <?= e($resultClass) ?>"><?= e($resultText) ?></span></td>
                <td data-label="Penalties" data-sort="<?= e(count($row['penalties'])) ?>">
                    <?php if (!$row['penalties']): ?>
                        <span class="muted">None</span>
                    <?php else: ?>
                        <span class="mini-chips">
                            <?php foreach ($row['penalties'] as $penalty): ?>
                                <span class="mini-chip <?= $penalty['status'] === 'ACTIVE' ? 'is-bad' : '' ?>"><?= e(label_of($penalty['type'])) ?></span>
                            <?php endforeach; ?>
                        </span>
                        <span class="cell-sub"><?= $active === 0 ? 'All settled' : e($active . ' still running') ?></span>
                    <?php endif; ?>
                </td>
                <td class="row-end"><button class="small-button" type="button" command="show-modal" commandfor="loan_<?= e($row['loan_id']) ?>" data-open="loan_<?= e($row['loan_id']) ?>"><?= icon('go') ?>Details</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}

/**
 * One Details box per loan: what happened, step by step, and the penalties that came from it.
 * $fromMember: opened from a member (Members page), so the box is titled by the book and leads to it.
 */
function loan_history_boxes(array $rows, bool $fromMember = false): void
{
    foreach ($rows as $row) {
        $box = "loan_{$row['loan_id']}";
        [$resultClass, $resultText] = loan_result($row);
        $link = loan_member_link($row);
        $late = (int) $row['late_days'];
        $note = loan_return_note($row);
        $issuer = loan_staff_name($row['issuer'], $row['issuer_last']);
        $receiver = loan_staff_name($row['receiver'], $row['receiver_last']);
        ?>
        <dialog class="sheet wide" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
            <div class="sheet-head">
                <?php if ($fromMember): ?>
                    <span class="disc" aria-hidden="true"><?= icon('book') ?></span>
                <?php else: ?>
                    <span class="avatar big" aria-hidden="true"><?= e(loan_initials($row)) ?></span>
                <?php endif; ?>
                <div>
                    <p class="eyebrow">Loan of <?= e($row['call_no']) ?><?= $fromMember ? e(" · {$row['first_name']} {$row['last_name']}") : '' ?></p>
                    <h2 id="<?= e($box) ?>_title"><?= e($fromMember ? $row['title'] : "{$row['first_name']} {$row['last_name']}") ?></h2>
                    <p class="muted"><?= e($row['member_deleted_at'] !== null ? 'Archived account' : ($row['employee_no'] === null ? 'Outsider' : "Employee {$row['employee_no']}")) ?> · barcode <?= e($row['accession_no']) ?></p>
                </div>
                <span class="badge big <?= e($resultClass) ?>"><?= e($resultText) ?></span>
            </div>

            <div class="stat-tiles">
                <div><strong><?= e(loan_days_out($row)) ?></strong><span><?= $row['returned_at'] === null && $row['status'] !== 'LOST' ? 'Days out so far' : 'Days out' ?></span></div>
                <div class="<?= $late > 0 || $row['status'] === 'LOST' || $row['is_overdue'] ? 'is-bad' : '' ?>"><strong><?= $row['status'] === 'LOST' ? 'Lost' : e($late) ?></strong><span><?= $row['status'] === 'LOST' ? 'Counts as ' . e(setting_int('lost_counts_as_days')) . ' days late' : 'Days late' ?></span></div>
                <div class="<?= $row['penalties'] ? 'is-warn' : '' ?>"><strong><?= e(count($row['penalties'])) ?></strong><span>Penalties</span></div>
            </div>

            <div class="detail-grid">
                <div>
                    <h3>What happened</h3>
                    <ol class="loan-timeline">
                        <li class="is-done"><strong>Borrowed</strong><span><?= e(format_time($row['borrowed_at'])) ?><?= $issuer === '' ? '' : e(", by $issuer") ?></span></li>
                        <li class="<?= $row['returned_at'] === null && $row['status'] !== 'LOST' && !$row['is_overdue'] ? 'is-next' : 'is-done' ?>"><strong>Due</strong><span><?= e(format_date($row['due_at'])) ?>, 11:59 PM</span></li>
                        <?php if ($row['status'] === 'LOST'): ?>
                            <li class="is-bad"><strong>Marked lost</strong><span><?= e(format_date($row['lost_at'])) ?>, <?= e(setting_int('lost_after_overdue_days')) ?> days overdue</span></li>
                        <?php elseif ($row['returned_at'] !== null): ?>
                            <li class="<?= $late > 0 ? 'is-bad' : 'is-done' ?>"><strong>Returned<?= $late > 0 ? e(", $late " . ($late === 1 ? 'day' : 'days') . ' late') : ' on time' ?></strong><span><?= e(format_time($row['returned_at'])) ?>, <?= e(lcfirst($note)) ?><?= $receiver === '' ? '' : e(", by $receiver") ?></span></li>
                        <?php else: ?>
                            <li class="<?= $row['is_overdue'] ? 'is-bad' : 'is-next' ?>"><strong><?= $row['is_overdue'] ? 'Overdue, still out' : 'Still out' ?></strong><span>Not returned yet</span></li>
                        <?php endif; ?>
                    </ol>
                </div>
                <div>
                    <h3>Copy</h3>
                    <dl class="sheet-details">
                        <dt>Call number</dt><dd><span class="call"><?= e($row['call_no']) ?></span><?= $row['copy_withdrawn_at'] === null ? '' : ' <span class="badge">Withdrawn</span>' ?></dd>
                        <dt>Barcode</dt><dd><?= e($row['accession_no']) ?></dd>
                        <dt>Came back</dt><dd><?= e(match ($row['return_condition']) { 'DAMAGED' => 'Damaged, sent for repair', 'UNUSABLE' => 'Damaged beyond use', 'OK' => 'In good shape', default => $row['status'] === 'LOST' ? 'Never came back' : 'Not yet' }) ?></dd>
                        <dt>Handed back</dt><dd><?= $row['returned_via'] === 'FOUND' ? 'Found in the library, checked in by staff' : ($row['returned_at'] === null ? '—' : 'Handed over at the desk') ?></dd>
                    </dl>
                </div>
            </div>

            <h3 class="sheet-section">Penalties from this loan</h3>
            <?php if (!$row['penalties']): ?>
                <p class="muted-small">None. <?= $late > 0 ? 'It was within the grace days.' : 'It came back on time.' ?></p>
            <?php else: ?>
                <ul class="penalty-items">
                    <?php foreach ($row['penalties'] as $penalty): ?>
                        <li>
                            <div class="penalty-top">
                                <strong><?= e(label_of($penalty['type'])) ?></strong>
                                <span class="badge <?= e(LOAN_PENALTY_BADGE[$penalty['status']] ?? '') ?>"><?= e(label_of($penalty['status'])) ?></span>
                            </div>
                            <p><?= e($penalty['reason']) ?></p>
                            <p class="muted-small">
                                Since <?= e(format_date($penalty['starts_at'])) ?>
                                <?php if ($penalty['status'] === 'ACTIVE' && $penalty['ends_at'] !== null): ?>
                                    · <?= $penalty['type'] === 'REPLACEMENT' ? 'replace by' : 'ends' ?> <?= e(format_date($penalty['ends_at'])) ?>
                                <?php elseif ($penalty['resolved_at'] !== null): ?>
                                    · <?= $penalty['status'] === 'WAIVED' ? 'waived' : 'settled' ?> <?= e(format_date($penalty['resolved_at'])) ?><?= $penalty['resolution_note'] ? e(": {$penalty['resolution_note']}") : '' ?>
                                <?php endif; ?>
                                <?= $penalty['loan_id'] === null ? '· for the whole borrowing' : '' ?>
                            </p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <div class="sheet-foot">
                <?php if ($fromMember): ?>
                    <a class="button light push-left" href="<?= e(url("pages/book.php?id={$row['book_id']}#history")) ?>"><?= icon('book') ?>Open the book</a>
                <?php elseif ($link !== null): ?>
                    <a class="button light push-left" href="<?= e($link) ?>"><?= icon('user') ?>Open the member</a>
                <?php endif; ?>
                <button type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
            </div>
        </dialog>
        <?php
    }
}

<?php
// Members, for librarians and admins: an overview of every account (membership, what they have out, how much they borrow,
// whether they can borrow). Each row opens the member's own page (pages/member.php): history, penalties and waivers.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/members.php';
require_once __DIR__ . '/../services/card.php';
require __DIR__ . '/../components/pagination.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN');
$search = query_text('search');
$show = array_key_exists(query_text('show'), MEMBER_FILTERS) ? query_text('show') : '';
$list = list_members($search, $show, query_page());
$counts = member_filter_counts($search);

$title = 'Members';
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Members and money</p>
                <h1>Members</h1>
                <p class="muted">Everyone with a library account: their membership, what they have out, and whether they can borrow. Open a member for everything they borrowed and every penalty, and to waive one.</p>
            </div>
        </section>
        <?php done_message(); ?>

        <section class="card">
            <div class="section-head">
                <nav class="tabs" aria-label="Show">
                    <?php foreach (MEMBER_FILTERS as $name => [$label]): ?>
                        <a href="<?= e(url('pages/members.php') . '?' . http_build_query(array_filter(['show' => $name, 'search' => $search]))) ?>"<?= $show === $name ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="count-pill"><?= e($counts[$name]) ?></span></a>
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
                <table class="data-table rows-open member-table" data-server>
                    <thead><tr><?php sort_header('Member', 'name'); sort_header('Type', 'type'); sort_header('Membership', 'membership'); sort_header('Borrowing now', 'out'); sort_header('Borrowed in all', 'borrowed', 'number'); sort_header('Last borrowed', 'last'); ?><th>Can borrow?</th><th><span class="unseen">Open</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <?php [$standingText, $standingColour] = member_standing($row); [$memberText, $memberColour] = member_membership($row); [$nowText, $nowNote] = member_borrowing_now($row); ?>
                        <tr>
                            <td data-label="Member"><span class="person-cell"><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row['first_name'], 0, 1) . mb_substr($row['last_name'], 0, 1))) ?></span><span><strong><?= e("{$row['first_name']} {$row['last_name']}") ?></strong><span class="cell-sub">Card <?= e(card_number($row['public_id'])) ?></span></span></span></td>
                            <td data-label="Type"><?= e($row['role'] === 'MEMBER' ? label_of($row['member_type']) : label_of($row['role'])) ?><span class="cell-sub"><?= e($row['employee_no'] ?? 'Member since ' . format_date($row['created_at'])) ?></span></td>
                            <td data-label="Membership"><?php if ($memberColour === null): ?><span class="muted"><?= e($memberText) ?></span><?php else: ?><span class="badge <?= e($memberColour) ?>"><?= e($memberText) ?></span><?php endif; ?></td>
                            <td data-label="Borrowing now"><span class="<?= $row['books_out'] == 0 ? 'muted' : '' ?>"><?= e($nowText) ?></span><?php if ($nowNote !== ''): ?><span class="cell-sub<?= $row['is_overdue'] ? ' is-late' : '' ?>"><?= e($nowNote) ?></span><?php endif; ?></td>
                            <td data-label="Borrowed in all" class="number"><?= e($row['times_borrowed']) ?></td>
                            <td data-label="Last borrowed"><?= $row['last_borrowed_at'] === null ? '<span class="muted">Never</span>' : e(format_date($row['last_borrowed_at'])) ?></td>
                            <td data-label="Can borrow?"><span class="badge <?= e($standingColour) ?>"><?= e($standingText) ?></span></td>
                            <td class="row-end"><a class="small-button" href="<?= e(url('pages/member.php?id=' . rawurlencode($row['public_id']))) ?>"><?= icon('go') ?>Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($list, ['show' => $show, 'search' => $search]); ?>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

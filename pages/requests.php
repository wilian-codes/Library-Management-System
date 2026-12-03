<?php
// Online requests. Staff walk the shelves with this page: Approve when the book is found (it goes to the
// hold shelf and the member is told), Decline when it isn't (the copy is marked missing). Replaces the pull run.
// The Hold shelf tab lists what waits for pickup (picked up under Desk, Checkout) and what nobody waits for anymore.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/requests.php';
require __DIR__ . '/../services/dashboard.php';
require __DIR__ . '/../components/pagination.php';

require_role('LIBRARIAN', 'SHELF_ASSISTANT');

$show = in_array(query_text('show'), ['ready', 'all'], true) ? query_text('show') : 'approve';
$note = $_SESSION['requests_note'] ?? '';
unset($_SESSION['requests_note']);

$toApprove = requests_to_approve();
$ready = requests_ready();
$toClear = hold_shelf_to_clear();   // cancelled or missed pickups, still behind the desk
$places = [
    'SHELF' => ['On the shelves', 'shelf', 'Take it from its shelf.'],
    'JUST_RETURNED' => ['On the Just returned shelf', 'back', 'Look in its code section by the desk.'],
    // A copy someone else cancelled or missed, not yet cleared: no walking, check it behind the desk and approve.
    'HOLD_SHELF' => ['Already on the hold shelf', 'clock', 'Left from a cancelled or missed pickup. No walking: find it behind the desk and approve.'],
];
$groups = array_fill_keys(array_keys($places), []);
foreach ($toApprove as $row) {
    $groups[$row['place']][] = $row;
}
$status = array_key_exists(query_text('status'), REQUEST_FILTERS) ? query_text('status') : '';
$search = query_text('search');
$list = $show === 'all' ? all_requests($search, $status, query_page()) : null;
$when = fn(?string $value): string => $value === null ? '' : date('M j, g:i A', strtotime($value));
$badge = fn(string $value): string => match ($value) { 'REQUESTED' => 'wait', 'ON_HOLD', 'RETURNED' => 'ok', 'BORROWED' => '', default => 'bad' };

$title = 'Requests';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Library work</p>
                <h1>Requests</h1>
                <p class="muted">Walk the list in this order. Approve when you have the book in hand, decline when it isn't there after looking on the tables and carts too.</p>
            </div>
        </section>
        <?php if ($note !== ''): ?>
            <p class="good" role="status"><?= e($note) ?></p>
        <?php endif; ?>

        <nav class="tabs" aria-label="Requests">
            <a href="<?= e(url('pages/requests.php')) ?>"<?= $show === 'approve' ? ' aria-current="page"' : '' ?>>To approve <span class="count-pill"><?= e(count($toApprove)) ?></span></a>
            <a href="<?= e(url('pages/requests.php?show=ready')) ?>"<?= $show === 'ready' ? ' aria-current="page"' : '' ?>>Hold shelf <span class="count-pill"><?= e(count($ready) + count($toClear)) ?></span></a>
            <a href="<?= e(url('pages/requests.php?show=all')) ?>"<?= $show === 'all' ? ' aria-current="page"' : '' ?>>All requests</a>
        </nav>

        <?php if ($show === 'approve'): ?>
            <?php foreach ($groups as $place => $rows): ?>
                <?php [$placeName, $placeIcon, $placeHint] = $places[$place]; ?>
                <section class="card request-group">
                    <div class="section-head">
                        <div>
                            <h2><span class="disc small"><?= icon($placeIcon) ?></span><?= e($placeName) ?> <span class="count-pill"><?= e(count($rows)) ?></span></h2>
                            <p class="muted-small"><?= e($placeHint) ?></p>
                        </div>
                    </div>
                    <?php if (!$rows): ?>
                        <div class="empty small-empty"><span class="disc"><?= icon('check') ?></span><p>Nothing to fetch here.</p></div>
                    <?php continue; endif; ?>
                    <div class="table-scroll">
                    <table class="data-table fixed-cols" data-tools>
                        <colgroup><col class="col-book"><col class="col-shelf"><col class="col-who"><col class="col-when"><col class="col-act"></colgroup>
                        <thead><tr><th>Book</th><th>Shelf</th><th>Requested by</th><th>When</th><th data-nosort><span class="unseen">Decide</span></th></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td data-label="Book"><span class="title-cell"><strong><?= e($row['title']) ?></strong><span class="call"><?= e($row['call_no']) ?></span></span></td>
                                <td data-label="Shelf"><?= e($row['shelf']) ?></td>
                                <td data-label="Requested by"><?= e("{$row['first_name']} {$row['last_name']}") ?><small class="note"><?= e(label_of($row['member_type'])) ?></small></td>
                                <td data-label="When" data-sort="<?= e($row['requested_at']) ?>"><?= e($when($row['requested_at'])) ?></td>
                                <td>
                                    <div class="row-actions">
                                        <form method="post" data-api="<?= e(url('api/approvals.php')) ?>" data-confirm="Do you have <?= e($row['call_no']) ?> in hand? It goes to the hold shelf, and <?= e($row['first_name']) ?> gets a message to pick it up." data-confirm-yes="Approve">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="loan" value="<?= e($row['loan_id']) ?>">
                                            <button class="small-button approve" type="submit"><?= icon('check') ?>Approve</button>
                                        </form>
                                        <form method="post" data-api="<?= e(url('api/approvals.php')) ?>" data-confirm="Did you also look on the tables and carts? <?= e($row['call_no']) ?> will be marked missing and the request declined." data-confirm-yes="Decline" data-confirm-danger>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="decline">
                                            <input type="hidden" name="loan" value="<?= e($row['loan_id']) ?>">
                                            <button class="small-button decline" type="submit"><?= icon('close') ?>Not found</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                </section>
            <?php endforeach; ?>

        <?php elseif ($show === 'ready'): ?>
            <section class="card request-group">
                <div class="section-head">
                    <div>
                        <h2><span class="disc small"><?= icon('clock') ?></span>On the hold shelf, waiting for pickup <span class="count-pill"><?= e(count($ready)) ?></span></h2>
                        <p class="muted-small">Only to look at: the member picks them up at the desk, where Checkout and pickup lists them with an Add to checkout button.</p>
                    </div>
                    <a class="small-button" href="<?= e(url('pages/desk.php')) ?>"><?= icon('scan') ?>Open Checkout and pickup</a>
                </div>
                <?php if (!$ready): ?>
                    <div class="empty small-empty"><span class="disc"><?= icon('clock') ?></span><p>Nothing is waiting for pickup.</p></div>
                <?php else: ?>
                    <div class="table-scroll">
                    <table class="data-table fixed-cols" data-tools>
                        <colgroup><col class="col-book"><col class="col-who"><col class="col-when"><col class="col-when"></colgroup>
                        <thead><tr><th>Book</th><th>For</th><th>Ready since</th><th>Pick up by</th></tr></thead>
                        <tbody>
                        <?php foreach ($ready as $row): ?>
                            <tr>
                                <td data-label="Book"><span class="title-cell"><strong><?= e($row['title']) ?></strong><span class="call"><?= e($row['call_no']) ?></span></span></td>
                                <td data-label="For"><?= e("{$row['first_name']} {$row['last_name']}") ?></td>
                                <td data-label="Ready since" data-sort="<?= e($row['ready_at']) ?>"><?= e($when($row['ready_at'])) ?></td>
                                <td data-label="Pick up by" data-sort="<?= e($row['pickup_by']) ?>"><span class="badge <?= $row['is_late'] ? 'bad' : 'ok' ?>"><?= e(format_date($row['pickup_by'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card request-group">
                <div class="section-head">
                    <div>
                        <h2><span class="disc small"><?= icon('back') ?></span>Nobody is waiting for these <span class="count-pill"><?= e(count($toClear)) ?></span></h2>
                        <p class="muted-small">Cancelled or missed pickups. Take each one from the hold shelf to its section on the Just returned shelf, then press Moved.</p>
                    </div>
                    <?php if ($toClear): ?>
                        <form method="post" data-api="<?= e(url('api/approvals.php')) ?>" data-confirm="Move all <?= e(count($toClear)) ?> to the Just returned shelf? Take them from the hold shelf first." data-confirm-yes="Move them">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="clear">
                            <?php foreach ($toClear as $row): ?>
                                <input type="hidden" name="copies[]" value="<?= e($row['copy_id']) ?>">
                            <?php endforeach; ?>
                            <button class="small-button" type="submit"><?= icon('back') ?>Move all to Just returned</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if (!$toClear): ?>
                    <div class="empty small-empty"><span class="disc"><?= icon('check') ?></span><p>Nothing to clear.</p></div>
                <?php else: ?>
                    <div class="table-scroll">
                    <table class="data-table fixed-cols" data-tools>
                        <colgroup><col class="col-shelf"><col class="col-book"><col class="col-act"></colgroup>
                        <thead><tr><th>Call number</th><th>Title</th><th data-nosort><span class="unseen">Move</span></th></tr></thead>
                        <tbody>
                        <?php foreach ($toClear as $row): ?>
                            <tr>
                                <td data-label="Call number"><span class="call"><?= e($row['call_no']) ?></span></td>
                                <td data-label="Title"><?= e($row['title']) ?></td>
                                <td>
                                    <form method="post" data-api="<?= e(url('api/approvals.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="clear">
                                        <input type="hidden" name="copy" value="<?= e($row['copy_id']) ?>">
                                        <button class="small-button" type="submit"><?= icon('check') ?>Moved</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </section>

        <?php else: ?>
            <section class="card">
                <form class="filters" method="get">
                    <input type="hidden" name="show" value="all">
                    <div><label for="search">Book, call number or member</label><input id="search" name="search" value="<?= e($search) ?>" maxlength="100"></div>
                    <div><label for="status">Status</label>
                        <select id="status" name="status">
                            <?php foreach (REQUEST_FILTERS as $value => [$label]): ?>
                                <option value="<?= e($value) ?>"<?= $status === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit">Show</button>
                </form>
                <?php if (!$list['rows']): ?>
                    <div class="empty"><span class="disc"><?= icon('find') ?></span><p>No requests found.</p></div>
                <?php else: ?>
                    <table class="data-table" data-server>
                        <thead><tr><?php sort_header('Book', 'book'); sort_header('Member', 'member'); sort_header('Requested', 'requested'); sort_header('Status', 'status'); ?><th>Last step</th></tr></thead>
                        <tbody>
                        <?php foreach ($list['rows'] as $row): ?>
                            <?php $last = $row['returned_at'] ?? $row['borrowed_at'] ?? $row['ready_at']; ?>
                            <tr>
                                <td data-label="Book"><span class="title-cell"><strong><?= e($row['title']) ?></strong><span class="call"><?= e($row['call_no']) ?></span></span></td>
                                <td data-label="Member"><?= e("{$row['first_name']} {$row['last_name']}") ?></td>
                                <td data-label="Requested"><?= e($when($row['requested_at'])) ?></td>
                                <td data-label="Status"><span class="badge <?= e($badge($row['status'])) ?>"><?= e(request_status_label($row['status'])) ?></span><?php if ($row['decline_reason'] !== null): ?><small class="note"><?= e($row['decline_reason']) ?></small><?php endif; ?></td>
                                <td data-label="Last step"><?= e($when($last)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php pagination($list, ['show' => 'all', 'search' => $search, 'status' => $status]); ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

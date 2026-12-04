<?php
// My borrowing: what the member has out now, the books they picked to request (sent together as one request),
// their messages and penalties, then two tabs: Books (every loan, one row per book) and Requests (one row per request,
// whose box lists its books). A member has one waiting request at a time. Staff borrow too, so every role has this page.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/dashboard.php';
require __DIR__ . '/../services/borrowing.php';
require __DIR__ . '/../services/requests.php';
require __DIR__ . '/../components/pagination.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/charts.php';
require __DIR__ . '/../components/book_card.php';

$user = require_login();
$me = load_member('u.user_id', $user['user_id']);
$filter = array_key_exists(query_text('show'), HISTORY_FILTERS) ? query_text('show') : 'all';
$search = query_text('search');
$list = my_history($user['user_id'], $filter, $search, query_page());
$totals = my_history_totals($user['user_id']);
$books = my_books($user['user_id']);
$hasBooksOut = in_array('BORROWED', array_column($books, 'status'), true);
$clock = $hasBooksOut ? due_clock(open_session($user['user_id'])) : null;
$renewProblem = $hasBooksOut ? renew_problem($me) : null;
$messages = my_messages($user['user_id']);
$penalties = my_penalties($user['user_id']);
$date = fn(?string $value): string => $value === null ? '' : date('M j, Y', strtotime($value));
$browse = $user['role'] === 'MEMBER' ? 'pages/dashboard.php' : 'pages/catalog.php';
$view = query_text('view') === 'requests' ? 'requests' : 'books';
$requests = my_requests($user['user_id']);
$waitingIndex = array_search(true, array_column($requests, 'is_waiting'), true);
$pickList = $waitingIndex === false ? request_list_books(request_list()) : [];   // picked on book pages, not sent yet
$sendProblems = $pickList ? request_problems_for($me, array_column($pickList, 'book_id')) : [];
$booksOut = count(array_filter($books, fn($row) => $row['status'] === 'BORROWED'));
$session = open_session($user['user_id']);   // the due date the request would join
$plural = fn(int $count): string => $count === 1 ? '1 book' : "$count books";
$when = fn(?string $value): string => $value === null ? '' : date('M j, Y, g:i A', strtotime($value));

$title = 'My borrowing';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Your account</p>
                <h1>My borrowing</h1>
                <p class="muted">What you have now, and every book you requested or borrowed. If something looks wrong, ask at the desk.</p>
            </div>
            <div class="actions">
                <a class="button light" href="<?= e(url('pages/my_card.php')) ?>"><?= icon('card') ?>Show my card</a>
                <a class="button" href="<?= e(url($browse)) ?>"><?= icon('find') ?>Browse books</a>
            </div>
        </section>

        <?php done_message(); ?>

        <section class="numbers" aria-label="Totals">
            <div class="card"><span class="disc"><?= icon('clock') ?></span><span><strong><?= e($totals['now']) ?></strong>Out or waiting</span></div>
            <div class="card"><span class="disc"><?= icon('book') ?></span><span><strong><?= e($totals['borrowed']) ?></strong>Borrowed in total</span></div>
            <div class="card"><span class="disc"><?= icon('check') ?></span><span><strong><?= e($totals['on_time']) ?></strong>Returned on time</span></div>
            <div class="card<?= $totals['late'] > 0 ? ' warn' : '' ?>"><span class="disc"><?= icon('alert') ?></span><span><strong><?= e($totals['late']) ?></strong>Returned late</span></div>
        </section>

        <?php if ($hasBooksOut): ?>
            <section class="card due-card">
                <?php if ($clock !== null) { due_ring($clock); } ?>
                <div class="grow">
                    <h2><?= e($clock['text'] ?? 'Books out') ?></h2>
                    <p class="muted">Every book that is out is due <?= e($date($books[array_search('BORROWED', array_column($books, 'status'), true)]['due_at'])) ?>. Return them at the desk and wait for your receipt.</p>
                    <?php if ($renewProblem === null): ?>
                        <form method="post" data-api="<?= e(url('api/renew.php')) ?>" data-confirm="Every book that is out gets <?= e($me['renewal_days']) ?> more days. You can renew once per borrowing." data-confirm-yes="Renew">
                            <?= csrf_field() ?>
                            <button type="submit"><?= icon('back') ?>Renew books out for <?= e($me['renewal_days']) ?> days</button>
                        </form>
                    <?php else: ?>
                        <p class="note-box"><?= icon('alert') ?><span>Can't renew: <?= e($renewProblem) ?></span></p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($pickList || $waitingIndex !== false): ?>
        <section class="card" id="request">
            <div class="section-head">
                <h2><?= $waitingIndex !== false ? 'Your request' : 'Books to request' ?><?php if ($pickList): ?> <span class="count-pill"><?= e(count($pickList)) ?></span><?php endif; ?></h2>
            </div>

            <?php if ($waitingIndex !== false): ?>
                <div class="note-box">
                    <?= icon('clock') ?>
                    <p><strong>Your request is waiting.</strong> <?= e($requests[$waitingIndex]['status']) ?>. You can send a new one once you pick it up or cancel it.</p>
                    <button class="small-button" type="button" command="show-modal" commandfor="request_<?= e($waitingIndex) ?>" data-open="request_<?= e($waitingIndex) ?>"><?= icon('go') ?>Details</button>
                </div>

            <?php else: ?>
                <table class="data-table" data-plain>
                    <thead><tr><th>Book</th><th>Category</th><th>Available</th><th><span class="unseen">Take out</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($pickList as $book): ?>
                        <tr>
                            <td data-label="Book"><span class="request-title"><span class="mini-cover"><?php book_cover($book); ?></span><a href="<?= e(url('pages/catalog_book.php?id=' . $book['book_id'])) ?>"><strong><?= e($book['title']) ?></strong></a></span></td>
                            <td data-label="Category"><?= e($book['category']) ?></td>
                            <td data-label="Available"><?php if ($book['free'] > 0): ?><span class="badge ok"><?= e($book['free']) ?> on the shelf</span><?php else: ?><span class="badge bad">None now</span><?php endif; ?></td>
                            <td class="row-end">
                                <form method="post" data-api="<?= e(url('api/requests.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="book" value="<?= e($book['book_id']) ?>">
                                    <button class="small-button" type="submit"><?= icon('close') ?>Take out</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <dl class="sheet-details">
                    <dt>Books</dt><dd><?= e($booksOut + count($pickList)) ?> of <?= e($me['max_books']) ?> after this request<?= $booksOut ? ', counting the ' . e($plural($booksOut)) . ' you have out' : '' ?></dd>
                    <dt>Pick up</dt><dd>At the front desk, all together. We send a message when they are ready, then they wait <?= e(setting_int('pickup_days')) ?> days.</dd>
                    <dt>Due</dt><dd><?= ($session['due_at'] ?? null) !== null ? 'They join your open borrowing, so they are due ' . e(format_date($session['due_at'])) . '.' : e($me['loan_days']) . ' days after you pick them up.' ?></dd>
                </dl>
                <?php if ($sendProblems): ?>
                    <p class="note-box"><?= icon('alert') ?><span><strong>You can't send it yet.</strong> <?= e(implode(' ', $sendProblems)) ?></span></p>
                <?php endif; ?>
                <div class="card-foot">
                    <span class="muted-small">After you send it, you can't add books until you pick it up or cancel it.</span>
                    <form method="post" data-api="<?= e(url('api/requests.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="send">
                        <button type="submit"<?= $sendProblems ? ' disabled' : '' ?>><?= icon('cart') ?>Send request (<?= e($plural(count($pickList))) ?>)</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <?php endif; ?>

        <?php if ($messages || $penalties): ?>
            <div class="two">
                <?php if ($messages): ?>
                    <section class="card">
                        <h2>Messages</h2>
                        <?php foreach ($messages as $row): ?>
                            <details class="message">
                                <summary><?= e($row['title']) ?><small><?= e($date($row['created_at'])) ?></small></summary>
                                <p><?= nl2br(e($row['body'])) ?></p>
                            </details>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
                <?php if ($penalties): ?>
                    <section class="card">
                        <h2>Penalties</h2>
                        <ul class="loan-list">
                            <?php foreach ($penalties as $row): ?>
                                <li><span class="badge bad"><?= e(label_of($row['type'])) ?></span><strong><?= e($row['reason']) ?></strong><span class="muted-small">Until <?= e($date($row['ends_at'])) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="card" id="loans">
            <div class="section-head">
                <nav class="tabs" aria-label="View">
                    <a href="<?= e(url('pages/history.php')) ?>#loans"<?= $view === 'books' ? ' aria-current="page"' : '' ?>><?= icon('book') ?>Books</a>
                    <a href="<?= e(url('pages/history.php?view=requests')) ?>#loans"<?= $view === 'requests' ? ' aria-current="page"' : '' ?>><?= icon('cart') ?>Requests <span class="count-pill"><?= e(count($requests)) ?></span></a>
                </nav>
                <?php if ($view === 'books'): ?>
                <form class="search" method="get" role="search">
                    <?= icon('find') ?>
                    <label class="unseen" for="search">Title or call number</label>
                    <input id="search" name="search" type="search" value="<?= e($search) ?>" maxlength="100" placeholder="Title or call number">
                    <?php if ($filter !== 'all'): ?><input type="hidden" name="show" value="<?= e($filter) ?>"><?php endif; ?>
                    <button type="submit">Search</button>
                </form>
                <?php endif; ?>
            </div>
            <?php if ($view === 'requests'): ?>
            <?php if (!$requests): ?>
                <div class="empty small-empty"><span class="disc"><?= icon('history') ?></span><p>No requests yet.</p></div>
            <?php else: ?>
                <table class="data-table rows-open">
                    <thead><tr><th>Sent</th><th>Books</th><th data-filter>Status</th><th data-nosort><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($requests as $index => $request): ?>
                        <tr>
                            <td data-label="Sent" data-sort="<?= e($request['sent']) ?>"><?= e($when($request['sent'])) ?></td>
                            <td data-label="Books"><strong><?= e($plural(count($request['books']))) ?></strong><span class="cell-sub"><?= e(implode(', ', array_column($request['books'], 'title'))) ?></span></td>
                            <td data-label="Status"><span class="badge <?= e($request['badge']) ?>"><?= e($request['status']) ?></span></td>
                            <td class="row-end"><button class="small-button" type="button" command="show-modal" commandfor="request_<?= e($index) ?>" data-open="request_<?= e($index) ?>"><?= icon('go') ?>Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <?php else: ?>
            <nav class="tabs" aria-label="Show">
                <?php foreach (HISTORY_FILTERS as $name => [$label]): ?>
                    <a href="<?= e(url('pages/history.php') . '?' . http_build_query(array_filter(['show' => $name === 'all' ? '' : $name, 'search' => $search]))) ?>"<?= $filter === $name ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (!$list['rows']): ?>
                <div class="empty">
                    <span class="disc"><?= icon('history') ?></span>
                    <p><?= $filter === 'all' && $search === '' ? 'Nothing yet. Books you borrow show up here.' : 'Nothing found.' ?></p>
                </div>
            <?php else: ?>
                <table class="data-table rows-open" data-server>
                    <thead><tr><?php sort_header('Book', 'book'); sort_header('Requested', 'requested'); sort_header('Borrowed', 'borrowed'); sort_header('Due', 'due'); sort_header('Returned', 'returned'); sort_header('Status', 'status'); ?><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $index => $row): ?>
                        <?php [$badge, $status, $note] = history_status($row); ?>
                        <tr>
                            <td data-label="Book"><span class="title-cell"><strong><?= e($row['title']) ?></strong><span class="call"><?= e($row['call_no']) ?></span></span></td>
                            <td data-label="Requested"><?= e($row['channel'] === 'ONLINE' ? $date($row['requested_at']) : 'At the desk') ?></td>
                            <td data-label="Borrowed"><?= e($date($row['borrowed_at'])) ?></td>
                            <td data-label="Due"><?= e($row['borrowed_at'] === null ? '' : $date($row['due_at'])) ?></td>
                            <td data-label="Returned"><?= e($date($row['returned_at'])) ?></td>
                            <td data-label="Status"><span class="badge <?= e($badge) ?>"><?= e($status) ?></span></td>
                            <td><button class="small-button" type="button" command="show-modal" commandfor="loan_<?= e($index) ?>" data-open="loan_<?= e($index) ?>">Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($list, ['show' => $filter === 'all' ? '' : $filter, 'search' => $search]); ?>

                <?php foreach ($list['rows'] as $index => $row): ?>
                    <?php [$badge, $status, $note] = history_status($row); ?>
                    <dialog class="sheet" id="loan_<?= e($index) ?>" aria-labelledby="loan_<?= e($index) ?>_title">
                        <div class="sheet-book">
                            <?php book_cover($row); ?>
                            <div>
                                <h2 id="loan_<?= e($index) ?>_title"><?= e($row['title']) ?></h2>
                                <p><span class="call"><?= e($row['call_no']) ?></span> · <?= e($row['category']) ?></p>
                                <p><span class="badge <?= e($badge) ?>"><?= e($status) ?></span></p>
                            </div>
                        </div>
                        <?php if ($note !== ''): ?>
                            <p class="note-box"><?= icon('alert') ?><span><?= e($note) ?></span></p>
                        <?php endif; ?>
                        <dl class="sheet-details">
                            <dt>How</dt><dd><?= $row['channel'] === 'ONLINE' ? 'Requested online' : 'Taken at the desk' ?></dd>
                            <?php foreach (['Requested' => $row['channel'] === 'ONLINE' ? $row['requested_at'] : null, 'Ready at the desk' => $row['ready_at'], 'Pick up by' => in_array($row['status'], ['ON_HOLD', 'EXPIRED'], true) ? $row['pickup_by'] : null, 'Borrowed' => $row['borrowed_at'], 'Due' => $row['borrowed_at'] === null ? null : $row['due_at'], 'Returned' => $row['returned_at'], 'Cancelled' => $row['cancelled_at'], 'Marked lost' => $row['lost_at']] as $name => $value): ?>
                                <?php if ($value !== null): ?><dt><?= e($name) ?></dt><dd><?= e($date($value)) ?></dd><?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($row['returned_at'] !== null): ?>
                                <dt>Returned how</dt><dd><?= $row['returned_via'] === 'FOUND' ? 'Found in the library' : 'At the desk' ?></dd>
                                <dt>Condition</dt><dd><?= e(RETURN_CONDITIONS[$row['return_condition'] ?? 'OK'] ?? 'Fine') ?></dd>
                                <dt>On time</dt><dd><?= $row['late_days'] > 0 ? e($row['late_days'] . ($row['late_days'] === 1 ? ' day late' : ' days late')) : 'Yes' ?></dd>
                            <?php endif; ?>
                        </dl>
                        <div class="sheet-actions">
                            <a class="button light" href="<?= e(url("pages/catalog_book.php?id={$row['book_id']}")) ?>"><?= icon('book') ?>About the book</a>
                            <?php if (in_array($row['status'], ['REQUESTED', 'ON_HOLD'], true)): ?>
                                <form method="post" data-api="<?= e(url('api/requests.php')) ?>" data-confirm="Cancel your request for <?= e($row['title']) ?>? The copy goes back for others." data-confirm-yes="Cancel request" data-confirm-danger>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="id" value="<?= e($row['public_id']) ?>">
                                    <button class="danger" type="submit">Cancel request</button>
                                </form>
                            <?php endif; ?>
                            <button type="button" command="close" commandfor="loan_<?= e($index) ?>" data-close>Close</button>
                        </div>
                    </dialog>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php endif; ?>
        </section>

        <?php foreach ($requests as $index => $request): ?>
            <?php $box = "request_$index"; ?>
            <dialog class="sheet wide" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
                <div class="sheet-head">
                    <span class="disc"><?= icon('cart') ?></span>
                    <div>
                        <p class="eyebrow">Request</p>
                        <h2 id="<?= e($box) ?>_title"><?= e($plural(count($request['books']))) ?></h2>
                        <p class="muted">Sent <?= e($when($request['sent'])) ?></p>
                    </div>
                    <span class="badge big <?= e($request['badge']) ?>"><?= e($request['status']) ?></span>
                </div>
                <p class="muted-small">Open a book to see what happened to it.</p>
                <div class="request-book-list">
                    <?php foreach ($request['books'] as $loan): ?>
                        <?php [$bookBadge, $bookStatus] = request_book_status($loan); ?>
                        <details class="request-book">
                            <summary>
                                <span class="mini-cover"><?php book_cover($loan); ?></span>
                                <span class="grow"><strong><?= e($loan['title']) ?></strong><span class="cell-sub"><?= e($loan['call_no']) ?> · <?= e($loan['category']) ?></span></span>
                                <span class="badge <?= e($bookBadge) ?>"><?= e($bookStatus) ?></span>
                                <?= icon('go') ?>
                            </summary>
                            <dl class="sheet-details">
                                <?php foreach (['Requested' => $loan['requested_at'], 'Ready at the desk' => $loan['ready_at'], 'Pick up by' => in_array($loan['status'], ['ON_HOLD', 'EXPIRED'], true) ? $loan['pickup_by'] : null, 'Picked up' => $loan['borrowed_at'], 'Returned' => $loan['returned_at'], 'Cancelled' => $loan['cancelled_at']] as $name => $value): ?>
                                    <?php if ($value !== null): ?><dt><?= e($name) ?></dt><dd><?= e($name === 'Pick up by' ? format_date($value) : $when($value)) ?></dd><?php endif; ?>
                                <?php endforeach; ?>
                                <?php if ($loan['status'] === 'DECLINED'): ?><dt>Why</dt><dd><?= e($loan['decline_reason'] ?? 'Not found on the shelf') ?></dd><?php endif; ?>
                            </dl>
                            <a class="small-button" href="<?= e(url('pages/catalog_book.php?id=' . $loan['book_id'])) ?>"><?= icon('book') ?>About the book</a>
                        </details>
                    <?php endforeach; ?>
                </div>
                <div class="sheet-foot">
                    <?php if ($request['is_waiting']): ?>
                        <form class="push-left" method="post" data-api="<?= e(url('api/requests.php')) ?>" data-confirm="Cancel your whole request (<?= e($plural(count($request['books']))) ?>)? The copies go back for others." data-confirm-yes="Cancel request" data-confirm-danger>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cancel_all">
                            <button class="danger" type="submit">Cancel request</button>
                        </form>
                    <?php endif; ?>
                    <button type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
                </div>
            </dialog>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

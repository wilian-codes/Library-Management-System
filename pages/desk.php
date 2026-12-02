<?php
// The front desk: checkout (member, then books), returns (any book; those not out count as read inside), and the hold shelf.
// Nothing is saved until Finalize, and the server checks everything again then.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/desk.php';

$staff = require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$mode = in_array(query_text('mode'), ['return', 'hold'], true) ? query_text('mode') : 'checkout';
$isCheckout = $mode === 'checkout';
$isLibrarian = $staff['role'] !== 'SHELF_ASSISTANT';
$tabs = ['checkout' => ['Checkout', 'scan', ''], 'return' => ['Return', 'back', '?mode=return'], 'hold' => ['Hold shelf', 'shelf', '?mode=hold']];
$intro = [
    'checkout' => 'Scan the member\'s card first, then each book. Check the name on the right before you finalize.',
    'return' => 'Scan every book handed in. A book that isn\'t out (read inside, or found on a table) goes to the Just returned shelf.',
    'hold' => 'Scan books for the hold shelf: requested ones wait for pickup, the rest go to the Just returned shelf.',
][$mode];

$title = 'Desk';
$scripts = ['desk.js', 'camera.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page" id="desk" data-api="<?= e(url('api/desk.php')) ?>" data-mode="<?= e($mode) ?>" data-token="<?= e(csrf_token()) ?>" data-conditions="<?= e(json_encode(RETURN_CONDITIONS)) ?>">
        <section class="page-head">
            <div>
                <p class="eyebrow">Front desk</p>
                <h1>Desk</h1>
                <p class="muted"><?= e($intro) ?></p>
            </div>
        </section>
        <nav class="tabs" aria-label="Desk">
            <?php foreach ($tabs as $tab => [$label, $tabIcon, $query]): ?>
                <a href="<?= e(url('pages/desk.php' . $query)) ?>"<?= $mode === $tab ? ' aria-current="page"' : '' ?>><?= icon($tabIcon) ?><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="desk-grid<?= $isCheckout ? ' with-member' : '' ?>">
            <div class="desk-main">
                <section class="card scan-card">
                    <?php if ($isCheckout): ?>
                        <form id="member_form" class="scan-field">
                            <span class="step" aria-hidden="true">1</span>
                            <div>
                                <label for="member_text">Member's card</label>
                                <div class="scan-row">
                                    <input id="member_text" autocomplete="off" autofocus maxlength="200" placeholder="Scan the QR code">
                                    <button type="submit">Find</button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                    <form id="scan" class="scan-field">
                        <span class="step" aria-hidden="true"><?= $isCheckout ? '2' : '1' ?></span>
                        <div>
                            <label for="scan_text">Book barcode or call number</label>
                            <div class="scan-row">
                                <input id="scan_text" autocomplete="off" maxlength="200" placeholder="Scan a book, or type COOK 41"<?= $isCheckout ? ' disabled' : ' autofocus' ?>>
                                <button type="submit"<?= $isCheckout ? ' disabled' : '' ?>>Add</button>
                            </div>
                        </div>
                    </form>
                    <div class="camera-row">
                        <button class="small-button" type="button" id="camera_button" command="show-modal" commandfor="camera" data-open="camera"><?= icon('scan') ?>Scan with a camera</button>
                        <span class="muted-small">For a phone or tablet at the desk. The USB scanner types into the boxes above.</span>
                    </div>
                    <p id="message" role="alert"></p>
                    <?php if ($isCheckout && $isLibrarian): ?>
                        <details id="fallback">
                            <summary>No QR code? Search by name or employee number</summary>
                            <p class="hint">Look at an ID first: a company ID for employees (the number must match), any valid ID for others (the name must match). Nothing from it is stored.</p>
                            <form id="search" class="scan-row">
                                <label class="unseen" for="search_text">Name or employee number</label>
                                <input id="search_text" autocomplete="off" maxlength="100" placeholder="Name or employee number">
                                <button class="small-button" type="submit">Search</button>
                            </form>
                            <label class="check"><input id="saw_id" type="checkbox"> I saw their ID</label>
                            <ul id="found" class="found-list"></ul>
                        </details>
                    <?php endif; ?>
                </section>

                <section class="card" id="basket">
                    <div class="section-head">
                        <h2><?= e(['checkout' => 'Books to check out', 'return' => 'Books handed in', 'hold' => 'Books for the hold shelf'][$mode]) ?> <span class="count-pill" id="basket_count">0</span></h2>
                    </div>
                    <table class="data-table" data-plain>
                        <thead><tr><th>Book</th><th>What happens</th><?php if ($mode === 'return'): ?><th>Condition</th><?php endif; ?><th><span class="unseen">Remove</span></th></tr></thead>
                        <tbody id="items"></tbody>
                    </table>
                    <div class="empty" id="basket_empty"><span class="disc"><?= icon('scan') ?></span><p>Scanned books show up here.</p></div>
                    <div class="desk-actions">
                        <button id="clear" class="plain" type="button">Start over</button>
                        <button id="finish" type="button" disabled><?= icon('check') ?>Finalize</button>
                    </div>
                </section>

                <?php if ($mode === 'hold'): ?>
                    <?php $toClear = hold_shelf_to_clear(); ?>
                    <section class="card">
                        <h2>Clear from the hold shelf <span class="count-pill"><?= e(count($toClear)) ?></span></h2>
                        <?php if (!$toClear): ?>
                            <p class="muted">Nothing to clear.</p>
                        <?php else: ?>
                            <p class="muted">Nobody is waiting for these. Scan them above to move them to the Just returned shelf.</p>
                            <table class="data-table">
                                <thead><tr><th>Call number</th><th>Title</th></tr></thead>
                                <tbody>
                                <?php foreach ($toClear as $row): ?>
                                    <tr><td data-label="Call number"><span class="call"><?= e($row['call_no']) ?></span></td><td data-label="Title"><?= e($row['title']) ?></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>

            <?php if ($isCheckout): ?>
                <aside class="card member-card" id="member" aria-live="polite">
                    <div class="empty"><span class="disc"><?= icon('user') ?></span><p>Scan a member's card. Their name and account show here, so you can check who you are serving.</p></div>
                </aside>
            <?php endif; ?>
        </div>

        <dialog class="sheet wide" id="camera" aria-labelledby="camera_title">
            <h2 id="camera_title">Scan with a camera</h2>
            <p class="muted" id="camera_status">Hold the member's QR code or the book's code in front of the camera.</p>
            <video id="camera_video" class="camera-video" muted playsinline></video>
            <div class="sheet-actions">
                <button type="button" command="close" commandfor="camera" data-close>Close</button>
            </div>
        </dialog>

        <dialog class="sheet wide" id="summary" aria-labelledby="summary_title">
            <h2 id="summary_title">Done</h2>
            <div id="summary_body"></div>
            <div class="sheet-actions">
                <button type="button" class="plain" id="print_summary"><?= icon('log') ?>Print</button>
                <button type="button" id="close_summary">Next</button>
            </div>
        </dialog>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

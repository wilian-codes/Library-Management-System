<?php
require __DIR__ . '/../services/bootstrap.php';
require_once __DIR__ . '/../services/card.php';
require __DIR__ . '/../services/qr.php';
require __DIR__ . '/../services/borrowing.php';
require __DIR__ . '/../services/dashboard.php';

$user = require_login();
$me = load_member('u.user_id', $user['user_id']);
$since = row_of('SELECT created_at FROM dbo.libsys_users WHERE user_id = ?', [$user['user_id']])['created_at'];
$cardNo = card_number($me['public_id']);
$membershipEnd = $me['needs_membership'] ? my_membership_end($user['user_id']) : null;
$canBorrow = !$me['needs_membership'] || $membershipEnd !== null;

$title = 'My card';
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Your account</p>
                <h1>My library card</h1>
                <p class="muted">Show it at the desk to borrow, pick up or return books.</p>
            </div>
        </section>

        <div class="card-layout">
            <section class="library-card" aria-label="Library card">
                <div class="library-card-top">
                    <span class="mark"><?= icon('book') ?></span>
                    <span><?= e(setting('library_name')) ?><small>Library card</small></span>
                </div>
                <div class="library-card-qr">
                    <div class="qr" role="img" aria-label="QR code of your card number"><?= qr_svg($cardNo) ?></div>
                </div>
                <div class="library-card-name">
                    <strong><?= e("{$me['first_name']} {$me['last_name']}") ?></strong>
                    <span><?= e(label_of($me['member_type'])) ?><?= $me['employee_no'] !== null ? e(" · {$me['employee_no']}") : '' ?></span>
                </div>
                <div class="card-number-row">
                    <span><small>Card number</small><strong class="card-no"><?= e($cardNo) ?></strong></span>
                    <button type="button" class="small-button" data-copy="<?= e($cardNo) ?>" data-copy-name="Card number"><?= icon('copy') ?><span data-copy-label>Copy</span></button>
                </div>
                <dl class="library-card-facts">
                    <div><dt>Member since</dt><dd><?= e(date('M Y', strtotime($since))) ?></dd></div>
                    <div><dt>Books at a time</dt><dd><?= e($me['max_books']) ?></dd></div>
                    <div><dt>Borrowing</dt><dd><?= $canBorrow ? 'Allowed' : 'Needs a membership' ?></dd></div>
                </dl>
            </section>

            <section class="card">
                <h2>How to use it</h2>
                <p class="muted">Show this at the desk with <?= $me['member_type'] === 'EMPLOYEE' ? 'your company ID' : 'a valid ID with your photo' ?>. The ID proves the card is yours, so keep your card number to yourself anyway.</p>
                <ol class="mini-steps">
                    <li><strong>Show the QR code, or say your card number.</strong> The librarian scans it or types <?= e($cardNo) ?>.</li>
                    <li><strong>Show your ID.</strong> <?= $me['member_type'] === 'EMPLOYEE' ? 'The number and name must match.' : 'The name must match.' ?> Nothing from it is stored.</li>
                    <li><strong>Then each book is scanned.</strong> You get a receipt with the due date.</li>
                </ol>
                <?php if ($me['member_type'] === 'EMPLOYEE' && $me['identity_verified_at'] === null): ?>
                    <p class="note-box"><?= icon('alert') ?><span>Your company ID hasn't been checked yet. The desk checks it the first time you borrow.</span></p>
                <?php endif; ?>
                <?php if (!$canBorrow): ?>
                    <p class="note-box"><?= icon('alert') ?><span>You need a membership to borrow.</span><a class="small-button" href="<?= e(url('pages/membership.php')) ?>">See the plans</a></p>
                <?php endif; ?>
                <div class="actions">
                    <a class="button light" href="<?= e(url('pages/history.php')) ?>">Borrowing history</a>
                    <a class="button light" href="<?= e(url('pages/dashboard.php')) ?>">My borrowing</a>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

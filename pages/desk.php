<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/desk.php';

$staff = require_role('LIBRARIAN', 'SHELF_ASSISTANT');
$mode = in_array(query_text('mode'), ['return', 'hold', 'sweep'], true) ? query_text('mode') : 'checkout';
$isReturn = $mode === 'return';
$isLibrarian = $staff['role'] !== 'SHELF_ASSISTANT';

$title = 'Desk';
$scripts = ['desk.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main id="desk" data-api="<?= e(url('api/desk.php')) ?>" data-mode="<?= e($mode) ?>" data-token="<?= e(csrf_token()) ?>" data-conditions="<?= e(json_encode(RETURN_CONDITIONS)) ?>">
        <h1>Desk</h1>
        <nav class="tabs" aria-label="Desk">
            <a href="<?= e(url('pages/desk.php')) ?>"<?= $mode === 'checkout' ? ' aria-current="page"' : '' ?>>Checkout</a>
            <a href="<?= e(url('pages/desk.php?mode=return')) ?>"<?= $isReturn ? ' aria-current="page"' : '' ?>>Return</a>
            <a href="<?= e(url('pages/desk.php?mode=hold')) ?>"<?= $mode === 'hold' ? ' aria-current="page"' : '' ?>>Hold shelf</a>
            <a href="<?= e(url('pages/desk.php?mode=sweep')) ?>"<?= $mode === 'sweep' ? ' aria-current="page"' : '' ?>>Sweep</a>
        </nav>

        <form id="scan" class="card form" method="post">
            <label id="scan_label" for="scan_text"><?= $mode === 'checkout' ? 'Scan the member\'s QR code' : 'Scan a book' ?></label>
            <input id="scan_text" autocomplete="off" autofocus maxlength="200">
            <button type="submit">Enter</button>
            <p class="hint">Or type a call number, like COOK 41.</p>
        </form>
        <p id="message" role="alert"></p>
        <div id="receipts" role="status"></div>

        <section id="member" class="card" hidden></section>

        <section id="basket" class="card" hidden>
            <h2><?= e(['checkout' => 'Books to check out', 'return' => 'Books to return', 'hold' => 'Books to put away', 'sweep' => 'Books from the tables and carts'][$mode]) ?></h2>
            <table><tbody id="items"></tbody></table>
            <button id="finish" type="button"><?= in_array($mode, ['hold', 'sweep'], true) ? 'Done' : 'Finish' ?></button>
            <button id="clear" class="plain" type="button">Start over</button>
        </section>

        <?php if ($mode === 'hold'): ?>
            <section class="card">
                <h2>Clear from the hold shelf</h2>
                <?php $toClear = hold_shelf_to_clear(); ?>
                <?php if (!$toClear): ?>
                    <p>Nothing to clear.</p>
                <?php else: ?>
                    <p>Nobody is waiting for these. Scan them onto the Just returned shelf.</p>
                    <ul><?php foreach ($toClear as $row): ?><li><strong><?= e($row['call_no']) ?></strong> <?= e($row['title']) ?></li><?php endforeach; ?></ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php if ($mode === 'checkout' && $isLibrarian): ?>
            <details id="fallback" class="card form">
                <summary>No QR code? Search by name or employee number</summary>
                <p>Look at an ID first: a company ID for employees (the number must match), any valid ID for others (the name must match). Nothing from it is stored.</p>
                <form id="search" method="post">
                    <label for="search_text">Name or employee number</label>
                    <input id="search_text" autocomplete="off" maxlength="100">
                    <label class="check"><input id="saw_id" type="checkbox"> I saw their ID</label>
                    <button type="submit">Search</button>
                </form>
                <ul id="found"></ul>
            </details>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

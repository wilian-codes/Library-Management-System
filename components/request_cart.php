<?php
// The request cart: the books a member picked to request, beside the books they browse. On wide screens it is a panel
// on the right that can be hidden to a small button; on smaller screens the button opens it over the page.
// scripts/cart.js adds and removes books without leaving the page, and api/requests.php answers with the cart again.
// The books are sent together as one request (CLAUDE.md 5.2). Needs services/requests.php and components/book_card.php.
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/book_card.php';

/** The books a member's Add buttons start with, or null when they get none (a guest, or a request already waiting). */
function cart_listed(?array $member): ?array
{
    return $member === null || waiting_request($member['user_id']) ? null : request_list();
}

/** The whole cart: the panel and the button that opens it. Once per page, just before the footer. */
function request_cart(array $member): void
{
    $state = request_cart_state($member);
    $count = $state['waiting'] ? count($state['waiting']) : count($state['books']);
    // A member who hid the cart gets the button from the start, so it never slides away on the next page (cart.js
    // sets the cookie). "auto" is open on wide screens and hidden on smaller ones.
    $start = ($_COOKIE['libsys_cart'] ?? '') === 'closed' ? 'false' : 'auto';
    ?>
    <aside class="cart" id="request_cart" data-open="<?= $start ?>" aria-labelledby="cart_title">
        <div class="cart-backdrop" data-cart-close></div>
        <div class="cart-panel" id="cart_panel" role="region" aria-labelledby="cart_title">
            <div class="cart-head">
                <span class="disc"><?= icon('cart') ?></span>
                <div>
                    <h2 id="cart_title">My request</h2>
                    <p class="muted-small">Pick books, then send them together.</p>
                </div>
                <button class="cart-hide" type="button" data-cart-close aria-controls="cart_panel"><?= icon('go') ?><span class="unseen">Hide my request</span></button>
            </div>
            <div class="cart-body" id="cart_body"><?php request_cart_body($state); ?></div>
        </div>
        <button class="cart-fab" type="button" id="cart_open" aria-controls="cart_panel" aria-expanded="false">
            <?= icon('cart') ?><span>My request</span><span class="cart-fab-count" data-cart-count<?= $count ? '' : ' hidden' ?>><?= e($count) ?></span>
        </button>
    </aside>
    <?php
}

/** What is inside the cart. The API sends this part again after every change. */
function request_cart_body(array $state): void
{
    $books = $state['books'];
    $plural = fn(int $count): string => $count === 1 ? '1 book' : "$count books";
    ?>
    <div class="cart-state" data-listed="<?= e(implode(',', $state['listed'])) ?>" data-cart-total="<?= e($state['waiting'] ? count($state['waiting']) : count($books)) ?>" data-waiting="<?= $state['waiting'] ? '1' : '0' ?>">
    <?php if ($state['waiting']): ?>
        <div class="cart-note">
            <?= icon('clock') ?>
            <p><strong>Your request is waiting.</strong> Pick it up at the desk, or cancel it to send a new one.</p>
        </div>
        <ul class="cart-items">
            <?php foreach ($state['waiting'] as $loan): ?>
                <?php [$colour, $text] = request_book_status($loan); ?>
                <li>
                    <span class="cart-call"><?= e($loan['call_no']) ?></span>
                    <span class="cart-item-text"><strong><?= e($loan['title']) ?></strong><span class="badge <?= e($colour) ?>"><?= e($text) ?></span></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="cart-foot">
            <a class="button light" href="<?= e(url('pages/history.php?view=requests')) ?>#loans"><?= icon('go') ?>See my request</a>
        </div>
    <?php elseif (!$books): ?>
        <div class="cart-empty">
            <span class="disc big"><?= icon('book') ?></span>
            <p><strong>Nothing picked yet</strong></p>
            <p class="muted-small">Press <?= icon('plus') ?> on a book to add it. You can take <?= e($plural($state['max'] - $state['out'])) ?> more<?= $state['out'] ? ', counting the ' . e($plural($state['out'])) . ' you have out' : '' ?>.</p>
        </div>
    <?php else: ?>
        <ul class="cart-items">
            <?php foreach ($books as $book): ?>
                <li>
                    <a class="mini-cover" href="<?= e(url('pages/catalog_book.php?id=' . $book['book_id'])) ?>" tabindex="-1"><?php book_cover($book); ?></a>
                    <span class="cart-item-text">
                        <a href="<?= e(url('pages/catalog_book.php?id=' . $book['book_id'])) ?>"><strong><?= e($book['title']) ?></strong></a>
                        <?php if ($book['free'] > 0): ?>
                            <small><?= e($book['category']) ?> · <?= e($book['free']) ?> on the shelf</small>
                        <?php else: ?>
                            <span class="badge bad">None available now</span>
                        <?php endif; ?>
                    </span>
                    <?php request_toggle((int) $book['book_id'], true, 'remove', $book['title']); ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <dl class="cart-facts">
            <dt>Books</dt><dd><?= e($state['out'] + count($books)) ?> of <?= e($state['max']) ?><?= $state['out'] ? ', with ' . e($plural($state['out'])) . ' out' : '' ?></dd>
            <dt>Pick up</dt><dd>At the desk, all together, within <?= e(setting_int('pickup_days')) ?> days of the message that they are ready</dd>
            <dt>Due</dt><dd><?= $state['due_at'] !== null ? 'With your books out, ' . e(format_date($state['due_at'])) : e($state['loan_days']) . ' days after you pick them up' ?></dd>
        </dl>

        <?php if ($state['problems']): ?>
            <div class="cart-note bad"><?= icon('alert') ?><p><strong>You can't send it yet.</strong> <?= e(implode(' ', $state['problems'])) ?></p></div>
        <?php endif; ?>

        <form class="cart-foot" method="post" data-api="<?= e(url('api/requests.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send">
            <button type="submit"<?= $state['problems'] ? ' disabled' : '' ?>><?= icon('cart') ?>Send request (<?= e($plural(count($books))) ?>)</button>
            <p class="muted-small">After you send it, you can't add books until you pick it up or cancel it.</p>
        </form>
    <?php endif; ?>
    </div>
    <?php
}

/**
 * The button that puts a book in the cart or takes it out. cart.js keeps every button of the same book in step.
 * $look: 'card' (round, on a cover), 'big' (on the book page) or 'remove' (a small × in the cart).
 */
function request_toggle(int $bookId, bool $isListed, string $look, string $title): void
{
    ?>
    <form class="cart-toggle is-<?= e($look) ?>" method="post" action="<?= e(url('api/requests.php')) ?>" data-cart>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $isListed ? 'remove' : 'add' ?>" data-cart-action>
        <input type="hidden" name="book" value="<?= e($bookId) ?>">
        <?php if ($look === 'remove'): ?>
            <button class="cart-remove" type="submit" title="Take it out"><?= icon('close') ?><span class="unseen">Take <?= e($title) ?> out of my request</span></button>
        <?php elseif ($look === 'card'): ?>
            <button class="cart-add" type="submit" data-cart-book="<?= e($bookId) ?>" aria-pressed="<?= $isListed ? 'true' : 'false' ?>" title="<?= $isListed ? 'In your request' : 'Add to my request' ?>">
                <span class="when-off"><?= icon('plus') ?></span><span class="when-on"><?= icon('tick') ?></span>
                <span class="unseen"><?= e($title) ?>: in my request</span>
            </button>
        <?php else: ?>
            <button class="cart-big" type="submit" data-cart-book="<?= e($bookId) ?>" aria-pressed="<?= $isListed ? 'true' : 'false' ?>">
                <span class="when-off"><?= icon('plus') ?>Add to my request</span><span class="when-on"><?= icon('tick') ?>In my request</span>
            </button>
        <?php endif; ?>
    </form>
    <?php
}

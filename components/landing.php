<?php
// The landing page. index.php sets $newest, $categories, $plans, $limits, $me, $myBooks and $clock.
// Guests are invited to sign up. A reader sees the same page, with borrowing in front.
// A required file shares variables with the page, so ours start with $land.
$landCovers = array_slice(array_values(array_column(array_reverse($newest), null, 'category_id')), 0, 3);   // one per category
$landBuilding = brand_image('building.png');
$landPhoto = brand_image('aerial.jpg');
$landPrices = implode(' or ', array_map(fn($plan) => format_money($plan['price']) . ' for ' . strtolower($plan['name']), $plans));
$landEmployee = $limits['EMPLOYEE'];
$landOutsider = $limits['OUTSIDER'];
$landTitles = array_sum(array_column($categories, 'books'));
$landHeadline = $me === null ? 'Read here for free. Borrow and take it home.' : "Welcome back, {$me['first_name']}. What will you read next?";
$landOut = array_filter($myBooks, fn($row) => $row['status'] === 'BORROWED');
$landWaiting = count($myBooks) - count($landOut);
?>
<main class="landing">
    <section class="panel" id="top">
        <span class="blob one" aria-hidden="true"></span>
        <span class="blob two" aria-hidden="true"></span>
        <div class="hero">
            <div class="hero-text">
                <p class="eyebrow rise"><?= icon('spark') ?><?= e($me === null ? 'The LRN library' : 'Your library') ?></p>
                <h1 class="words"><?php foreach (explode(' ', $landHeadline) as $landWord): ?><span><?= e($landWord) ?></span> <?php endforeach; ?></h1>
                <p class="rise"><?= e($categories ? 'Books on ' . strtolower(implode(', ', array_column($categories, 'name'))) . '.' : '') ?></p>
                <div class="actions rise">
                    <?php if ($me === null): ?>
                        <a class="button" href="<?= e(url('pages/catalog.php')) ?>">Browse the books <?= icon('go') ?></a>
                        <a class="button light" href="<?= e(url('auth/login.php')) ?>">Log in to borrow</a>
                    <?php else: ?>
                        <a class="button" href="<?= e(url('pages/dashboard.php')) ?>#browse">Borrow a book <?= icon('go') ?></a>
                        <a class="button light" href="<?= e(url('pages/history.php')) ?>">My borrowing</a>
                    <?php endif; ?>
                </div>
                <?php if ($me !== null && $myBooks): ?>
                    <a class="due-pill rise" href="<?= e(url('pages/history.php')) ?>">
                        <?= icon('clock') ?>
                        <span>
                            <?= e(count($landOut) . (count($landOut) === 1 ? ' book out' : ' books out')) ?><?= $landWaiting > 0 ? e(", $landWaiting waiting") : '' ?>
                            <?php if ($clock !== null): ?>· <strong><?= e($clock['text']) ?></strong><?php endif; ?>
                        </span>
                    </a>
                <?php else: ?>
                    <dl class="stats rise">
                        <div><dt>Titles</dt><dd data-count="<?= e($landTitles) ?>"><?= e($landTitles) ?></dd></div>
                        <div><dt>Shelves</dt><dd data-count="<?= e(count($categories)) ?>"><?= e(count($categories)) ?></dd></div>
                        <div><dt>To read inside</dt><dd>Free</dd></div>
                    </dl>
                <?php endif; ?>
            </div>
            <div class="trio" id="trio" aria-hidden="true"><?php foreach ($landCovers as $row) { book_cover($row); } ?></div>
        </div>
        <?php if ($landBuilding !== null): ?>
            <img class="building" src="<?= e($landBuilding) ?>" width="1024" height="143" alt="">
        <?php endif; ?>
    </section>

    <section class="facts" aria-label="Who can borrow">
        <div class="reveal"><span class="disc"><?= icon('book') ?></span><h2>Anyone can read inside</h2><p class="muted">No account, no sign-in, no fee.</p></div>
        <div class="reveal"><span class="disc"><?= icon('card') ?></span><h2>Employees borrow free</h2><p class="muted">Up to <?= e($landEmployee['max_books']) ?> books for <?= e($landEmployee['loan_days']) ?> days.</p></div>
        <div class="reveal"><span class="disc"><?= icon('money') ?></span><h2>Everyone else can join</h2><p class="muted"><?= $landPrices === '' ? '' : e("$landPrices. ") ?>Up to <?= e($landOutsider['max_books']) ?> books.</p></div>
    </section>

    <?php if ($newest): ?>
        <section class="part reveal" id="new">
            <div class="row">
                <div>
                    <p class="eyebrow">Just arrived</p>
                    <h2>New in the library</h2>
                </div>
                <div class="arrows">
                    <button type="button" data-slide="-1" aria-label="Earlier books"><?= icon('go') ?></button>
                    <button type="button" data-slide="1" aria-label="More books"><?= icon('go') ?></button>
                </div>
            </div>
            <?php book_rail($newest, 'rail', 'New books'); ?>
        </section>
    <?php endif; ?>

    <section class="part reveal" id="browse">
        <div class="browse-band">
            <div class="browse-text">
                <p class="eyebrow">Want to browse?</p>
                <h2>Pick a shelf, or see every book at once.</h2>
                <p class="muted">Search by title, author, ISBN or call number. Filter by what is on the shelf right now.</p>
                <a class="button pink" href="<?= e(url('pages/catalog.php')) ?>">See all <?= e($landTitles) ?> books <?= icon('go') ?></a>
            </div>
            <ul class="shelves">
                <?php foreach ($categories as $row): ?>
                    <li><a class="<?= e(cover_class($row['category_id'])) ?>" href="<?= e(url('pages/catalog.php?category=' . $row['category_id'])) ?>">
                        <small><?= e($row['code']) ?></small>
                        <strong><?= e($row['name']) ?></strong>
                        <span><?= e($row['books']) ?> books <?= icon('go') ?></span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <section class="part" id="how">
        <p class="eyebrow">How borrowing works</p>
        <h2>Three steps, no paperwork</h2>
        <ol class="steps">
            <li class="reveal"><span class="disc"><?= icon('user') ?></span><h3>Sign up</h3><p class="muted">Employees use their employee number. Everyone else joins with a membership.</p></li>
            <li class="reveal"><span class="disc"><?= icon('find') ?></span><h3>Choose your books</h3><p class="muted">Request them online, or take them from the shelf.</p></li>
            <li class="reveal"><span class="disc"><?= icon('scan') ?></span><h3>Come to the desk</h3><p class="muted">Show your library card. Return the books at the desk by the due date.</p></li>
        </ol>
    </section>

    <section class="visit reveal<?= $landPhoto === null ? ' plain' : '' ?>" id="visit">
        <?php if ($landPhoto !== null): ?>
            <div class="photo"><img src="<?= e($landPhoto) ?>" width="1280" height="960" alt="The building from above" loading="lazy"></div>
        <?php endif; ?>
        <div>
            <p class="eyebrow">Visit</p>
            <h2>Visit the library</h2>
            <dl>
                <dt>Open</dt><dd><?= e(setting('opening_hours')) ?></dd>
                <dt>Returns</dt><dd>At the desk only. Wait for your receipt.</dd>
            </dl>
            <p><a class="button" href="#rules">Read the rules</a></p>
        </div>
    </section>

    <section class="part reveal">
        <p class="eyebrow">Good to know</p>
        <h2 class="part-title">Rules, membership and contact</h2>
        <?php library_info($plans, $limits, $me === null); ?>
    </section>
</main>
<footer class="foot">
    <div>
        <strong><?= e(setting('library_name')) ?></strong>
        <nav aria-label="More">
            <a href="<?= e(url('pages/catalog.php')) ?>">Browse</a>
            <a href="#rules">Rules</a>
            <?php if ($me === null): ?>
                <a href="<?= e(url('auth/signup.php')) ?>">Sign up</a><a href="<?= e(url('auth/login.php')) ?>">Log in</a>
            <?php else: ?>
                <a href="<?= e(url('pages/history.php')) ?>">My borrowing</a>
            <?php endif; ?>
        </nav>
        <span>An OJT training project. The library is imaginary.</span>
    </div>
</footer>

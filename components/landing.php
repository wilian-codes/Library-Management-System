<?php
// The landing page. index.php sets $newest, $categories, $plans, $limits, $allBooks, $shelf, $me, $myBooks and $clock.
// Guests are invited to sign up. A reader sees the same page, with their borrowing in front and no sign-up.
// A required file shares variables with the page, so ours start with $land.
$landBuilding = brand_image('building.png');
$landPhoto = brand_image('aerial.jpg');
$landEmployee = $limits['EMPLOYEE'];
$landOutsider = $limits['OUTSIDER'];
$landTitles = array_sum(array_column($categories, 'books'));
$landCopies = array_sum(array_column($allBooks, 'copies'));
$landOnShelf = array_sum(array_column($allBooks, 'available'));
// Plans come sorted by months: the first is the price shown big, the rest go under it.
$landPlan = $plans[0] ?? null;
$landMorePlans = implode(' · ', array_map(fn($plan) => format_money($plan['price']) . ' for ' . strtolower($plan['name']), array_slice($plans, 1)));
$landHeadline = $me === null ? 'Read here for free. Borrow and take it home.' : "Welcome back, {$me['first_name']}. What will you read next?";
$landOut = array_filter($myBooks, fn($row) => $row['status'] === 'BORROWED');
$landWaiting = count($myBooks) - count($landOut);
// The words that get the pink gradient in the headline.
$landGlow = ['free.', 'home.', 'next?'];
?>
<main class="landing">
    <section class="stage" id="top">
        <span class="glow one" aria-hidden="true"></span>
        <span class="glow two" aria-hidden="true"></span>
        <div class="stage-grid">
            <div class="stage-text">
                <p class="open-pill rise"><span class="live-dot" aria-hidden="true"></span><?= e(setting('opening_hours')) ?></p>
                <h1 class="words"><?php foreach (explode(' ', $landHeadline) as $landWord): ?><span<?= in_array($landWord, $landGlow, true) ? ' class="glow-word"' : '' ?>><?= e($landWord) ?></span> <?php endforeach; ?></h1>
                <p class="stage-lead rise"><?= e($landTitles) ?> titles on baking, pastry, food safety and more, on open shelves for anyone to read. LRN employees borrow free.</p>

                <form class="stage-search rise" method="get" action="<?= e(url('pages/catalog.php')) ?>" role="search">
                    <?= icon('find') ?>
                    <label class="unseen" for="land_search">Search the books</label>
                    <input id="land_search" name="search" type="search" maxlength="100" placeholder="Title, author, ISBN or call number" autocomplete="off">
                    <button type="submit">Search</button>
                </form>
                <ul class="chips rise" aria-label="Shelves">
                    <?php foreach ($categories as $row): ?>
                        <li><a href="<?= e(url('pages/catalog.php?category=' . $row['category_id'])) ?>"><b><?= e($row['code']) ?></b><?= e($row['name']) ?></a></li>
                    <?php endforeach; ?>
                </ul>

                <div class="actions rise">
                    <?php if ($me === null): ?>
                        <a class="button pink" href="<?= e(url('pages/catalog.php')) ?>">Browse the books <?= icon('go') ?></a>
                        <a class="button ghost" href="<?= e(url('auth/login.php')) ?>">Log in to borrow</a>
                    <?php else: ?>
                        <a class="button pink" href="<?= e(url('pages/dashboard.php')) ?>#browse">Borrow a book <?= icon('go') ?></a>
                        <a class="button ghost" href="<?= e(url('pages/history.php')) ?>">My borrowing</a>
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
                <?php endif; ?>
            </div>

            <?php if ($shelf): ?>
                <div class="bookcase" id="bookcase">
                    <p class="bookcase-sign" aria-hidden="true"><?= icon('shelf') ?>Sorted by call number</p>
                    <?php foreach (array_chunk($shelf, (int) ceil(count($shelf) / 2)) as $landRow => $landBooks): ?>
                        <div class="shelf-row">
                            <?php foreach ($landBooks as $landIndex => $row): ?>
                                <a class="spine <?= e(cover_class($row['category_id']) . " {$row['spine_height']} {$row['spine_width']}") ?> d<?= e($landRow * 9 + $landIndex) ?>" href="<?= e(book_link($row)) ?>" title="<?= e($row['title']) ?>">
                                    <small aria-hidden="true"><?= e($row['code']) ?></small>
                                    <span><?= e($row['title']) ?></span>
                                </a>
                            <?php endforeach; ?>
                            <span class="lean" aria-hidden="true"></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($landBuilding !== null): ?>
            <img class="building" src="<?= e($landBuilding) ?>" width="1024" height="143" alt="">
        <?php endif; ?>
    </section>

    <div class="ticker" aria-hidden="true">
        <?php for ($landCopy = 0; $landCopy < 2; $landCopy++): ?>
            <p><?php for ($landRepeat = 0; $landRepeat < 3; $landRepeat++): ?><?php foreach ($categories as $row): ?><span><b><?= e($row['code']) ?></b><?= e($row['name']) ?></span><?php endforeach; ?><?php endfor; ?></p>
        <?php endfor; ?>
    </div>

    <section class="numbers-band reveal" aria-label="The library in numbers">
        <div><strong data-count="<?= e($landTitles) ?>"><?= e($landTitles) ?></strong><span>titles</span></div>
        <div><strong data-count="<?= e($landCopies) ?>"><?= e($landCopies) ?></strong><span>copies</span></div>
        <div><strong data-count="<?= e($landOnShelf) ?>"><?= e($landOnShelf) ?></strong><span>ready to borrow right now</span></div>
        <div><strong>₱0</strong><span>to read inside, always</span></div>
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

    <?php if ($me === null): ?>
        <section class="part" id="passes">
            <p class="eyebrow">Who can use it</p>
            <h2>A place for everyone</h2>
            <div class="passes">
                <article class="pass reveal">
                    <span class="disc"><?= icon('book') ?></span>
                    <h3>Visitor</h3>
                    <p class="price">Free<small>no account</small></p>
                    <ul>
                        <li><?= icon('check') ?>Read any book inside</li>
                        <li><?= icon('check') ?>Search the catalog</li>
                        <li><?= icon('check') ?>See which copies are in</li>
                    </ul>
                    <a class="button light" href="<?= e(url('pages/catalog.php')) ?>">Browse the books</a>
                </article>
                <article class="pass featured reveal">
                    <span class="pass-tag">For LRN staff</span>
                    <span class="disc"><?= icon('card') ?></span>
                    <h3>Employee</h3>
                    <p class="price">Free<small>with your employee number</small></p>
                    <ul>
                        <li><?= icon('check') ?>Borrow up to <?= e($landEmployee['max_books']) ?> books</li>
                        <li><?= icon('check') ?>Keep them <?= e($landEmployee['loan_days']) ?> days<?= $landEmployee['max_renewals'] > 0 ? e(", renew for {$landEmployee['renewal_days']} more") : '' ?></li>
                        <li><?= icon('check') ?>Request online, pick up at the desk</li>
                    </ul>
                    <a class="button pink" href="<?= e(url('auth/signup.php')) ?>">Sign up free <?= icon('go') ?></a>
                </article>
                <article class="pass reveal">
                    <span class="disc"><?= icon('users') ?></span>
                    <h3>Member</h3>
                    <p class="price"><?= $landPlan === null ? 'Ask at the desk' : e(format_money($landPlan['price'])) ?><small><?= $landPlan === null ? '' : e('for ' . strtolower($landPlan['name']) . ($landMorePlans === '' ? '' : ", or $landMorePlans")) ?></small></p>
                    <ul>
                        <li><?= icon('check') ?>Borrow up to <?= e($landOutsider['max_books']) ?> books</li>
                        <li><?= icon('check') ?>Keep them <?= e($landOutsider['loan_days']) ?> days</li>
                        <li><?= icon('check') ?>Pay online or at the desk</li>
                    </ul>
                    <a class="button light" href="<?= e(url('auth/signup.php')) ?>">Join the library</a>
                </article>
            </div>
        </section>
    <?php endif; ?>

    <section class="part how" id="how">
        <div class="how-text">
            <p class="eyebrow">How borrowing works</p>
            <h2>Three steps, no paperwork</h2>
            <ol class="timeline">
                <li class="reveal"><span class="step-no">01</span><div><h3>Sign up</h3><p class="muted">Employees use their employee number. Everyone else joins with a membership.</p></div></li>
                <li class="reveal"><span class="step-no">02</span><div><h3>Choose your books</h3><p class="muted">Request them online and we set them aside, or take them from the shelf.</p></div></li>
                <li class="reveal"><span class="step-no">03</span><div><h3>Show your card at the desk</h3><p class="muted">One scan and they are yours. Bring them back to the desk by the due date.</p></div></li>
            </ol>
        </div>
        <div class="card-stage reveal" aria-hidden="true">
            <div class="sample-card" id="sample_card">
                <div class="sample-card-top"><span class="mark"><?= icon('book') ?></span><span><?= e(setting('library_name')) ?></span></div>
                <div class="sample-card-body">
                    <div>
                        <small>Library card</small>
                        <strong><?= e($me === null ? 'Your name here' : "{$me['first_name']} {$me['last_name']}") ?></strong>
                        <span class="sample-card-no">3F2A-91C0-7B44</span>
                    </div>
                    <span class="sample-card-qr"><?= qr_svg('3F2A-91C0-7B44') ?></span>
                </div>
                <span class="card-shine"></span>
            </div>
            <p class="card-caption">Your card lives on your phone. The desk scans it, then checks your ID.</p>
        </div>
    </section>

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

    <section class="finale reveal">
        <span class="glow one" aria-hidden="true"></span>
        <h2>Your next book is already on the shelf.</h2>
        <p>Come in and read, or take it home for <?= e($landEmployee['loan_days']) ?> days.</p>
        <div class="actions">
            <a class="button pink" href="<?= e(url('pages/catalog.php')) ?>">Find a book <?= icon('go') ?></a>
            <?php if ($me === null): ?>
                <a class="button ghost" href="<?= e(url('auth/signup.php')) ?>">Create an account</a>
            <?php endif; ?>
        </div>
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

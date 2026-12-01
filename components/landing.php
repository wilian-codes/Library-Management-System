<?php
// The landing page for guests. index.php sets $newest, $list, $categories, $plans and $limits.
// A required file shares variables with the page, so ours start with $land.
$landCovers = array_slice(array_values(array_column(array_reverse($newest), null, 'category_id')), 0, 3);   // one per category
$landBuilding = brand_image('building.png');
$landPhoto = brand_image('aerial.jpg');
$landPrices = implode(' or ', array_map(fn($plan) => format_money($plan['price']) . ' for ' . strtolower($plan['name']), $plans));
$landEmployee = $limits['EMPLOYEE'];
$landOutsider = $limits['OUTSIDER'];
?>
<main class="landing">
    <section class="panel">
        <div class="hero">
            <div>
                <h1>Read here for free. Borrow and take it home.</h1>
                <p><?= e($categories ? 'Books on ' . strtolower(implode(', ', array_column($categories, 'name'))) . '.' : '') ?></p>
                <div class="actions">
                    <a class="button" href="#books">Browse the books</a>
                    <a href="<?= e(url('auth/login.php')) ?>">Log in to borrow</a>
                </div>
            </div>
            <div class="trio" aria-hidden="true"><?php foreach ($landCovers as $row) { book_cover($row); } ?></div>
        </div>
        <?php if ($landBuilding !== null): ?>
            <img class="building" src="<?= e($landBuilding) ?>" width="1024" height="143" alt="">
        <?php endif; ?>
    </section>

    <section class="facts" aria-label="Who can borrow">
        <div><h2>Anyone can read inside</h2><p class="muted">No account, no sign-in, no fee.</p></div>
        <div><h2>Employees borrow free</h2><p class="muted">Up to <?= e($landEmployee['max_books']) ?> books for <?= e($landEmployee['loan_days']) ?> days.</p></div>
        <div><h2>Everyone else can join</h2><p class="muted"><?= $landPrices === '' ? '' : e("$landPrices. ") ?>Up to <?= e($landOutsider['max_books']) ?> books.</p></div>
    </section>

    <?php if ($newest): ?>
        <section class="part">
            <div class="row">
                <h2>New in the library</h2>
                <div class="arrows">
                    <button type="button" data-slide="-1" aria-label="Earlier books"><?= icon('go') ?></button>
                    <button type="button" data-slide="1" aria-label="More books"><?= icon('go') ?></button>
                </div>
            </div>
            <div class="rail" id="rail" tabindex="0" role="group" aria-label="New books">
                <?php foreach ($newest as $row): ?>
                    <a href="<?= e(book_link($row)) ?>"><?php book_cover($row); ?><strong><?= e($row['title']) ?></strong><span class="muted"><?= e($row['authors'] ?? label_of($row['resource_type'])) ?></span></a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="part" id="books">
        <h2>Find your book</h2>
        <?php catalog_filters($categories, 0, ''); ?>
        <?php if ($list['rows']) { book_rows($list['rows']); } else { echo '<p>No books found.</p>'; } ?>
        <?php pagination($list, []); ?>
    </section>

    <section class="part" id="how">
        <h2>How borrowing works</h2>
        <ol class="steps">
            <li><h3>Sign up</h3><p class="muted">Employees use their employee number. Everyone else joins with a membership.</p></li>
            <li><h3>Choose your books</h3><p class="muted">Request them online, or take them from the shelf.</p></li>
            <li><h3>Come to the desk</h3><p class="muted">Show your library card. Return the books at the desk by the due date.</p></li>
        </ol>
    </section>

    <section class="visit<?= $landPhoto === null ? ' plain' : '' ?>" id="visit">
        <?php if ($landPhoto !== null): ?>
            <img src="<?= e($landPhoto) ?>" width="1280" height="960" alt="The building from above" loading="lazy">
        <?php endif; ?>
        <div>
            <h2>Visit the library</h2>
            <dl>
                <dt>Open</dt><dd><?= e(setting('opening_hours')) ?></dd>
                <dt>Returns</dt><dd>At the desk only. Wait for your receipt.</dd>
            </dl>
            <p><a class="button" href="#rules">Read the rules</a></p>
        </div>
    </section>

    <section class="part"><?php library_info($plans, $limits); ?></section>
</main>
<footer class="foot">
    <div>
        <strong><?= e(setting('library_name')) ?></strong>
        <nav aria-label="More"><a href="#rules">Rules</a><a href="<?= e(url('auth/signup.php')) ?>">Sign up</a><a href="<?= e(url('auth/login.php')) ?>">Log in</a></nav>
        <span>An OJT training project. The library is imaginary.</span>
    </div>
</footer>

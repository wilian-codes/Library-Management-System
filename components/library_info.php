<?php
/** Rules, limits, plans and contact, all from the settings and the database. Three cards of the same height. */
function library_info(array $plans, array $limits, bool $isGuest = true): void
{
    ?>
    <div class="info-grid" id="rules">
        <section class="card info-card">
            <span class="disc"><?= icon('book') ?></span>
            <h2>Rules</h2>
            <p class="muted"><?= nl2br(e(setting('library_rules'))) ?></p>
            <div class="limit-tiles">
                <?php foreach (['EMPLOYEE' => 'LRN employee, free', 'OUTSIDER' => 'Others, with a membership'] as $type => $name): ?>
                    <div class="limit-tile">
                        <h3><?= e($name) ?></h3>
                        <dl>
                            <div><dt>Books</dt><dd><?= e($limits[$type]['max_books']) ?></dd></div>
                            <div><dt>Days</dt><dd><?= e($limits[$type]['loan_days']) ?></dd></div>
                            <div><dt>Renewals</dt><dd><?= e($limits[$type]['max_renewals']) ?><?= $limits[$type]['max_renewals'] > 0 ? '<small>' . e("+{$limits[$type]['renewal_days']} days") . '</small>' : '' ?></dd></div>
                        </dl>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="card info-card">
            <span class="disc"><?= icon('money') ?></span>
            <h2>Membership</h2>
            <p class="muted">For borrowers who are not LRN employees. Reading inside stays free.</p>
            <ul class="price-list">
                <?php foreach ($plans as $row): ?>
                    <li><span><?= e($row['name']) ?></span><strong><?= e(format_money($row['price'])) ?></strong></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($isGuest): ?>
                <a class="button info-action" href="<?= e(url('auth/signup.php?type=outsider')) ?>">Join the library</a>
            <?php endif; ?>
        </section>
        <section class="card info-card">
            <span class="disc"><?= icon('pin') ?></span>
            <h2>Contact</h2>
            <p class="muted">Ask us anything about books, your account or a membership.</p>
            <ul class="contact-list">
                <li><?= icon('clock') ?><span><small>Hours</small><?= e(setting('opening_hours')) ?></span></li>
                <li><?= icon('mail') ?><span><small>Email</small><?= e(setting('contact_email')) ?></span></li>
                <li><?= icon('phone') ?><span><small>Phone</small><?= e(setting('contact_phone')) ?></span></li>
            </ul>
        </section>
    </div>
    <?php
}

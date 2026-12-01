<?php
/** Rules, limits, plans and contact, all from the settings and the database. */
function library_info(array $plans, array $limits): void
{
    ?>
    <div class="columns" id="rules">
        <section class="card">
            <h2>Rules</h2>
            <p><?= nl2br(e(setting('library_rules'))) ?></p>
            <table>
                <thead><tr><th>To borrow</th><th>Books</th><th>Days</th><th>Renewals</th></tr></thead>
                <tbody>
                <?php foreach (['EMPLOYEE' => 'LRN employee (free)', 'OUTSIDER' => 'Others (membership)'] as $type => $name): ?>
                    <tr>
                        <td><?= e($name) ?></td>
                        <td><?= e($limits[$type]['max_books']) ?></td>
                        <td><?= e($limits[$type]['loan_days']) ?></td>
                        <td><?= e($limits[$type]['max_renewals']) ?><?= $limits[$type]['max_renewals'] > 0 ? e(", {$limits[$type]['renewal_days']} days") : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <section class="card">
            <h2>Membership</h2>
            <p>For borrowers who are not LRN employees.</p>
            <dl>
                <?php foreach ($plans as $row): ?>
                    <dt><?= e($row['name']) ?></dt><dd><?= e(format_money($row['price'])) ?></dd>
                <?php endforeach; ?>
            </dl>
            <h2>Contact</h2>
            <dl>
                <dt>Hours</dt><dd><?= e(setting('opening_hours')) ?></dd>
                <dt>Email</dt><dd><?= e(setting('contact_email')) ?></dd>
                <dt>Phone</dt><dd><?= e(setting('contact_phone')) ?></dd>
            </dl>
        </section>
    </div>
    <?php
}

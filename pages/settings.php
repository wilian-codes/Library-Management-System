<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/settings_admin.php';
require __DIR__ . '/../components/field.php';

require_role('ADMIN');

$title = 'Policies';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page auto-grid">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Policies</h1>
                <p class="muted">Due dates, pickup dates and penalty dates that are already saved never change. Limits use the new value right away.</p>
            </div>
        </section>
        <?php done_message(); ?>

        <form class="card form" method="post" data-api="<?= e(url('api/settings.php')) ?>">
            <h2>Borrowing</h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="member_types">
            <?php foreach (member_types() as $type): ?>
                <fieldset>
                    <legend><?= $type['name'] === 'EMPLOYEE' ? 'LRN employees' : 'Outsiders' ?></legend>
                    <?php
                    foreach (TYPE_LIMITS as $column => [$label, $min, $max]) {
                        field("{$type['name']}_$column", "$label ($min to $max)", (string) $type[$column], type: 'number');
                    }
                    if ($type['name'] === 'OUTSIDER') {
                        check_field('OUTSIDER_needs_membership', 'Borrowing needs a paid membership', (bool) $type['needs_membership']);
                    }
                    ?>
                </fieldset>
            <?php endforeach; ?>
            <button type="submit">Save borrowing</button>
        </form>

        <?php foreach (settings_by_group() as $group => $rows): ?>
            <?php if ($group === 'System'): ?>
                <section class="card">
                    <h2>System</h2>
                    <dl>
                        <?php foreach ($rows as $row): ?>
                            <dt><?= e($row['label']) ?></dt><dd><?= e($row['setting_value'] ?? 'Never') ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php else: ?>
                <form class="card form" method="post" data-api="<?= e(url('api/settings.php')) ?>">
                    <h2><?= e($group) ?></h2>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="settings">
                    <input type="hidden" name="group" value="<?= e($group) ?>">
                    <?php
                    foreach ($rows as $row) {
                        $key = $row['setting_key'];
                        $value = (string) $row['setting_value'];

                        if ($row['value_type'] === 'BOOL') {
                            check_field($key, $row['label'], $value === '1');
                        } elseif (in_array($key, LONG_SETTINGS, true)) {
                            textarea_field($key, $row['label'], $value, 5);
                        } elseif ($row['value_type'] === 'NUMBER') {
                            field($key, "{$row['label']} ({$row['min_value']} to {$row['max_value']})", $value, type: 'number');
                        } else {
                            field($key, $row['label'], $value, type: $row['value_type'] === 'EMAIL' ? 'email' : 'text', max: 200);
                        }
                        echo '<p class="hint">', e($row['description']), '</p>';
                    }
                    ?>
                    <button type="submit">Save <?= e(strtolower($group)) ?></button>
                </form>
            <?php endif; ?>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

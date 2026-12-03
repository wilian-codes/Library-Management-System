<?php
// Policies: every setting, one tab per group (SETTING_GROUPS). Each tab is its own form and saves on its own.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/settings_admin.php';
require __DIR__ . '/../components/field.php';

require_role('ADMIN');

$groups = settings_by_group();
$types = member_types();

/** One setting as a row: its name and what it does on the left, the value on the right. */
$settingRow = function (array $row): void {
    $key = $row['setting_key'];
    $value = (string) $row['setting_value'];
    $isLong = in_array($key, LONG_SETTINGS, true);
    ?>
    <div class="setting-row<?= $isLong ? ' is-long' : '' ?>">
        <div class="setting-text">
            <label for="<?= e($key) ?>"><?= e($row['label']) ?></label>
            <p class="hint"><?= e($row['description']) ?></p>
        </div>
        <div class="setting-value">
            <?php if ($row['value_type'] === 'BOOL'): ?>
                <label class="switch"><input type="checkbox" id="<?= e($key) ?>" name="<?= e($key) ?>" value="1"<?= $value === '1' ? ' checked' : '' ?>><span>On</span></label>
            <?php elseif ($isLong): ?>
                <textarea id="<?= e($key) ?>" name="<?= e($key) ?>" rows="6" maxlength="5000"><?= "\n" . e($value) ?></textarea>
            <?php elseif ($row['value_type'] === 'NUMBER'): ?>
                <input id="<?= e($key) ?>" name="<?= e($key) ?>" type="number" value="<?= e($value) ?>" min="<?= e($row['min_value']) ?>" max="<?= e($row['max_value']) ?>" required>
                <small class="note"><?= e("From {$row['min_value']} to {$row['max_value']}") ?></small>
            <?php else: ?>
                <input id="<?= e($key) ?>" name="<?= e($key) ?>" type="<?= $row['value_type'] === 'EMAIL' ? 'email' : 'text' ?>" value="<?= e($value) ?>" maxlength="200" required>
            <?php endif; ?>
        </div>
    </div>
    <?php
};

/** The head of a tab's card: icon, name, what it is about. */
$panelHead = function (string $group): void {
    [$icon, $about] = SETTING_GROUPS[$group];
    ?>
    <div class="panel-head">
        <span class="disc"><?= icon($icon) ?></span>
        <div>
            <h2><?= e($group) ?></h2>
            <p class="muted-small"><?= e($about) ?></p>
        </div>
    </div>
    <?php
};

$tabs = ['Borrowing' => count(TYPE_LIMITS) * count($types) + 1] + array_map('count', $groups);

$title = 'Policies';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Policies</h1>
                <p class="muted">Due dates, pickup dates and penalty dates that are already saved never change. Limits use the new value right away.</p>
            </div>
        </section>
        <?php done_message('Settings'); ?>

        <div class="policy-layout" data-tab-set>
            <nav class="policy-tabs" role="tablist" aria-label="Policy groups" aria-orientation="vertical">
                <?php foreach ($tabs as $group => $count): ?>
                    <?php $slug = setting_group_slug($group); ?>
                    <button type="button" role="tab" id="tab_<?= e($slug) ?>" data-tab="<?= e($slug) ?>" aria-controls="panel_<?= e($slug) ?>">
                        <?= icon(SETTING_GROUPS[$group][0] ?? 'gear') ?>
                        <span><?= e($group) ?></span>
                        <span class="count-pill"><?= e($count) ?></span>
                    </button>
                <?php endforeach; ?>
            </nav>

            <div class="policy-panels">
                <section class="card tab-panel" id="panel_borrowing" role="tabpanel" aria-labelledby="tab_borrowing">
                    <?php $panelHead('Borrowing'); ?>
                    <form method="post" data-api="<?= e(url('api/settings.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="member_types">
                        <div class="type-columns">
                            <?php foreach ($types as $type): ?>
                                <fieldset class="type-box">
                                    <legend><?= $type['name'] === 'EMPLOYEE' ? 'LRN employees (staff too)' : 'Outsiders' ?></legend>
                                    <?php foreach (TYPE_LIMITS as $column => [$label, $min, $max]): ?>
                                        <?php $key = "{$type['name']}_$column"; ?>
                                        <div class="setting-row is-compact">
                                            <div class="setting-text"><label for="<?= e($key) ?>"><?= e($label) ?></label></div>
                                            <div class="setting-value">
                                                <input id="<?= e($key) ?>" name="<?= e($key) ?>" type="number" value="<?= e($type[$column]) ?>" min="<?= e($min) ?>" max="<?= e($max) ?>" required>
                                                <small class="note"><?= e("From $min to $max") ?></small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if ($type['name'] === 'OUTSIDER'): ?>
                                        <div class="setting-row is-compact">
                                            <div class="setting-text"><label for="OUTSIDER_needs_membership">Borrowing needs a paid membership</label></div>
                                            <div class="setting-value"><label class="switch"><input type="checkbox" id="OUTSIDER_needs_membership" name="OUTSIDER_needs_membership" value="1"<?= $type['needs_membership'] ? ' checked' : '' ?>><span>On</span></label></div>
                                        </div>
                                    <?php else: ?>
                                        <p class="hint">Employees never need a membership.</p>
                                    <?php endif; ?>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                        <div class="panel-foot"><button type="submit"><?= icon('check') ?>Save borrowing</button></div>
                    </form>
                </section>

                <?php foreach ($groups as $group => $rows): ?>
                    <?php $slug = setting_group_slug($group); ?>
                    <section class="card tab-panel" id="panel_<?= e($slug) ?>" role="tabpanel" aria-labelledby="tab_<?= e($slug) ?>">
                        <?php $panelHead($group); ?>
                        <?php if ($group === 'System'): ?>
                            <dl class="sheet-details">
                                <?php foreach ($rows as $row): ?>
                                    <dt><?= e($row['label']) ?></dt><dd><?= e($row['setting_value'] === null ? 'Never' : format_time($row['setting_value'])) ?></dd>
                                <?php endforeach; ?>
                            </dl>
                            <p class="hint">The nightly job sets these. Nobody can change them here.</p>
                        <?php else: ?>
                            <form method="post" data-api="<?= e(url('api/settings.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="settings">
                                <input type="hidden" name="group" value="<?= e($group) ?>">
                                <?php foreach ($rows as $row) { $settingRow($row); } ?>
                                <div class="panel-foot"><button type="submit"><?= icon('check') ?>Save <?= e(strtolower($group)) ?></button></div>
                            </form>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

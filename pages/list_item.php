<?php
// Adds a row to a simple list, or changes one when ?id=... is given.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/lists.php';
require __DIR__ . '/../components/field.php';

$name = query_text('list');
$list = list_definition($name);
require_role($list['role'] ?? 'ADMIN');

$isNew = !isset($_GET['id']);
$item = $list === null || $isNew ? null : find_item($list, record_id($_GET['id']));

if ($list === null || (!$isNew && $item === null)) {
    fail(404, 'This does not exist.');
}

$id = $isNew ? '' : $item[$list['id']];
$title = $isNew ? "Add a {$list['one']}" : "Change a {$list['one']}";
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page auto-grid">
        <div class="page-top"><a class="button light" href="<?= e(url("pages/list.php?list=$name")) ?>" data-back><?= icon('go') ?><?= e($list['title']) ?></a></div>
        <section class="page-head">
            <div>
                <p class="eyebrow">Collection</p>
                <h1><?= e($title) ?></h1>
            </div>
        </section>
        <form class="card form" method="post" data-api="<?= e(url('api/lists.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="list" value="<?= e($name) ?>">
            <input type="hidden" name="action" value="<?= $isNew ? 'create' : 'update' ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <?php
            foreach ($list['fields'] as $field => $settings) {
                [$label, $type] = $settings;
                $value = (string) ($item[$field] ?? '');

                if (!$isNew && ($settings['fixed'] ?? false)) {
                    echo '<p><strong>', e($value), '</strong> (the ', e($field), ' can never change)</p>';
                } elseif ($type === 'check') {
                    check_field($field, $label, $isNew || $value === '1');
                } elseif ($type === 'select') {
                    select_field($field, $label, $settings['options'](), $value);
                } elseif ($type === 'textarea') {
                    textarea_field($field, $label, $value, max: $settings['max']);
                } elseif ($type === 'number') {
                    field($field, $label, $value, type: 'number');
                } elseif ($type === 'money') {
                    field($field, $label, $isNew ? '' : number_format((float) $value, 2, '.', ''), max: 9);
                } else {
                    field($field, $label, $value, max: $settings['max'], required: !($settings['optional'] ?? false));
                }
            }
            ?>
            <button type="submit">Save</button>
        </form>

        <?php if (!$isNew): ?>
            <form class="card" method="post" data-api="<?= e(url('api/lists.php')) ?>" data-confirm="Delete this <?= e($list['one']) ?>?">
                <h2>Delete</h2>
                <p>Only possible when nothing uses it.</p>
                <?= csrf_field() ?>
                <input type="hidden" name="list" value="<?= e($name) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($id) ?>">
                <button class="danger" type="submit">Delete</button>
            </form>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

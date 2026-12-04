<?php
// One page for all simple lists: ?list=categories and so on. Everything happens in boxes on this page:
// add, details, change, archive, and restore from the Archived tab. A shelf's box lists its books.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/lists.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

$name = query_text('list');
$list = list_definition($name);
require_role($list['role'] ?? 'ADMIN');

if ($list === null) {
    fail(404, 'This list does not exist.');
}

$isArchived = query_text('show') === 'archived';
$search = query_text('search');
$items = list_items($list, $search, query_page(), $isArchived);
$one = $list['one'];

/** How full a shelf is: a bar and "15 of 20 numbers used". Past three quarters it warns (leave a quarter free). */
$space = function (array $row): string {
    $size = $row['end_no'] - $row['start_no'] + 1;
    $isFull = $row['copies'] > $size * 0.75;

    return '<div class="space-meter' . ($isFull ? ' is-full' : '') . '">'
        . '<progress value="' . e(min($row['copies'], $size)) . '" max="' . e($size) . '" aria-label="Numbers used"></progress>'
        . '<span>' . e("{$row['copies']} of $size numbers used") . ($row['copies'] >= $size ? ', full' : ($isFull ? ', almost full' : '')) . '</span></div>';
};

/** The same text, read loosely: "ITSO 1-20" and "ITSO 1–20" are one name, so it isn't shown twice. */
$sameName = fn(?string $a, ?string $b): bool => ($loose = fn($text) => strtolower(preg_replace(['/\s*[-–—]\s*/u', '/\s+/u'], ['–', ' '], trim((string) $text))))($a) === $loose($b);

/** Shows one value of a row: money, a colour, a shelf sign, how full a shelf is, or plain text. */
$cell = function (array $row, string $column) use ($space, $sameName): string {
    return match ($column) {
        'price' => e(format_money($row['price'])),
        'color' => color_dot($row['color']) . ' ' . e($row['color'] === null ? 'None' : label_of($row['color'])),
        'sign' => '<span class="shelf-sign">' . color_dot($row['color']) . '<span class="call">' . e($row['sign']) . '</span></span>'
            . (!$sameName($row['name'], $row['sign']) ?'<small class="cell-sub">' . e($row['name']) . '</small>' : ''),
        'code' => isset($row['sign']) ? '<span class="badge">' . e($row['code']) . '</span>' : e($row['code']),
        'copies' => isset($row['sign']) ? $space($row) : e((string) $row['copies']),
        default => e((string) $row[$column]),
    };
};

/** The form fields of a list, with ids that start with $prefix (the same form is in every box). */
$fields = function (?array $item, string $prefix) use ($list): void {
    foreach ($list['fields'] as $field => $settings) {
        [$label, $type] = $settings;
        $value = (string) ($item[$field] ?? '');
        $id = "{$prefix}_$field";

        if ($item !== null && ($settings['fixed'] ?? false)) {
            echo '<p class="hint">', e($label), ': <strong>', e($value), '</strong></p>';
        } elseif ($type === 'check') {
            check_field($field, $label, $item === null || $value === '1', $id);
        } elseif ($type === 'color') {
            color_field($field, $label, $item['color'] ?? null, $id);
        } elseif ($type === 'select') {
            select_field($field, $label, $settings['options'](), $value, $id);
        } elseif ($type === 'textarea') {
            textarea_field($field, $label, $value, max: $settings['max'], id: $id);
        } elseif ($type === 'number') {
            field($field, $label, $value, type: 'number', id: $id);
        } elseif ($type === 'money') {
            field($field, $label, $item === null ? '' : number_format((float) $value, 2, '.', ''), max: 9, id: $id);
        } else {
            field($field, $label, $value, max: $settings['max'], required: !($settings['optional'] ?? false), id: $id);
        }
    }
};

/** A form with one button (archive or restore), posting to the lists API. */
$button = function (string $action, int $id, string $label, string $class, string $confirm, string $yes, bool $isDanger = false) use ($name): void {
    ?>
    <form class="<?= $action === 'delete' ? 'push-left' : '' ?>" method="post" data-api="<?= e(url('api/lists.php')) ?>" data-confirm="<?= e($confirm) ?>" data-confirm-yes="<?= e($yes) ?>"<?= $isDanger ? ' data-confirm-danger' : '' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="list" value="<?= e($name) ?>">
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="id" value="<?= e($id) ?>">
        <button class="<?= e($class) ?>" type="submit"><?= e($label) ?></button>
    </form>
    <?php
};

$title = $list['title'];
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow"><?= $list['role'] === 'ADMIN' ? 'Administration' : 'Collection' ?></p>
                <h1><?= e($list['title']) ?></h1>
                <?php if ($name === 'shelves'): ?>
                    <p class="muted">Each shelf holds one range of call numbers of its category. Leave about a quarter of every shelf empty for new books.</p>
                <?php endif; ?>
            </div>
            <button type="button" command="show-modal" commandfor="new_item" data-open="new_item"><?= icon('pen') ?>Add a <?= e($one) ?></button>
        </section>
        <?php done_message(ucfirst($one)); ?>

        <section class="card">
            <div class="section-head">
                <nav class="tabs" aria-label="Show">
                    <a href="<?= e(url("pages/list.php?list=$name")) ?>"<?= $isArchived ? '' : ' aria-current="page"' ?>>In use</a>
                    <a href="<?= e(url("pages/list.php?list=$name&show=archived")) ?>"<?= $isArchived ? ' aria-current="page"' : '' ?>>Archived</a>
                </nav>
                <form class="filters inline-filters" method="get" role="search">
                    <input type="hidden" name="list" value="<?= e($name) ?>">
                    <?php if ($isArchived): ?><input type="hidden" name="show" value="archived"><?php endif; ?>
                    <div><?php field('search', 'Search', $search, required: false); ?></div>
                    <button type="submit"><?= icon('find') ?>Search</button>
                </form>
            </div>

            <?php if ($isArchived): ?>
                <p class="hint">Archived <?= e($list['title']) ?> are not offered anywhere, but old records keep them. Restore brings one back when nothing in use clashes with it.</p>
            <?php endif; ?>

            <?php if (!$items['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('find') ?></span><p><?= $search === '' ? ($isArchived ? 'Nothing archived.' : 'Nothing here yet.') : 'Nothing found.' ?></p></div>
            <?php else: ?>
                <table class="data-table rows-open<?= $name === 'shelves' ? ' shelf-table' : '' ?>" data-server>
                    <thead><tr><?php foreach ($list['show'] as $column => $heading) { sort_header($heading, $column); } ?><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($items['rows'] as $row): ?>
                        <?php $box = "item_{$row[$list['id']]}"; ?>
                        <tr>
                            <?php foreach ($list['show'] as $column => $heading): ?>
                                <td data-label="<?= e($heading) ?>"><?= $cell($row, $column) ?></td>
                            <?php endforeach; ?>
                            <td class="row-end"><button class="small-button" type="button" command="show-modal" commandfor="<?= e($box) ?>" data-open="<?= e($box) ?>"><?= icon('go') ?>Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($items, ['list' => $name, 'show' => $isArchived ? 'archived' : '', 'search' => $search]); ?>
            <?php endif; ?>
        </section>

        <?php foreach ($items['rows'] as $row): ?>
            <?php $id = $row[$list['id']]; $box = "item_$id"; $heading = $row['code'] ?? $row['name']; ?>
            <dialog class="sheet wide" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
                <div class="member-head">
                    <div>
                        <p class="eyebrow"><?= e(ucfirst($one)) ?></p>
                        <h2 id="<?= e($box) ?>_title"><?= array_key_exists('color', $row) ? color_dot($row['color'] ?? null) . ' ' : '' ?><?= e($heading) ?><?= isset($row['code']) && $heading !== $row['name'] ? ' · ' . e($row['name']) : '' ?></h2>
                    </div>
                    <?php if ($isArchived): ?><span class="badge bad">Archived</span><?php endif; ?>
                </div>

                <dl class="sheet-details">
                    <?php foreach ($list['show'] as $column => $label): ?>
                        <dt><?= e($label) ?></dt><dd><?= $cell($row, $column) ?></dd>
                    <?php endforeach; ?>

                    <?php if (!empty($row['description'])): ?><dt>Description</dt><dd><?= e($row['description']) ?></dd><?php endif; ?>
                    <?php if ($isArchived): ?><dt>Archived</dt><dd><?= e(format_date($row['deleted_at'])) ?></dd><?php endif; ?>
                </dl>

                <?php if ($name === 'categories' && !$isArchived && $row['shelves'] > 0): ?>
                    <h3>Its shelves</h3>
                    <ul class="lines">
                        <?php foreach (category_shelves($id) as $shelf): ?>
                            <li><span class="call"><?= e($shelf['sign']) ?></span><span><?= $sameName($shelf['name'], $shelf['sign']) ? '' : e($shelf['name']) ?></span><span class="badge"><?= e($shelf['code']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($name === 'shelves' && !$isArchived): ?>
                    <?php $books = shelf_copies($id); ?>
                    <h3>Books on this shelf <span class="count-pill"><?= e(count($books)) ?></span></h3>
                    <?php if (!$books): ?>
                        <p class="muted">No copies have a number in this range yet.</p>
                    <?php else: ?>
                        <table class="data-table">
                            <thead><tr><th>Call number</th><th>Title</th><th data-filter>Status</th><th data-filter>Place</th></tr></thead>
                            <tbody>
                            <?php foreach ($books as $book): ?>
                                <tr>
                                    <td data-label="Call number" data-sort="<?= e($book['copy_no']) ?>"><span class="call"><?= e($book['call_no']) ?></span></td>
                                    <td data-label="Title"><?= e($book['title']) ?></td>
                                    <td data-label="Status"><?= e(label_of($book['status'])) ?></td>
                                    <td data-label="Place"><?= e(label_of($book['place'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($isArchived): ?>
                    <div class="sheet-foot">
                        <button class="plain" type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
                        <?php $button('restore', $id, 'Restore', '', "Restore this $one? It is offered again.", 'Restore'); ?>
                    </div>
                <?php else: ?>
                    <form class="form" id="<?= e($box) ?>_form" method="post" data-api="<?= e(url('api/lists.php')) ?>">
                        <h3>Change</h3>
                        <?= csrf_field() ?>
                        <input type="hidden" name="list" value="<?= e($name) ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" value="<?= e($id) ?>">
                        <?php $fields($row, $box); ?>
                    </form>
                    <div class="sheet-foot">
                        <?php $button('delete', $id, 'Archive', 'danger', "Archive this $one? Only possible when nothing uses it. It can be restored later.", 'Archive', true); ?>
                        <button class="plain" type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button>
                        <button type="submit" form="<?= e($box) ?>_form"><?= icon('check') ?>Save changes</button>
                    </div>
                <?php endif; ?>
            </dialog>
        <?php endforeach; ?>

        <dialog class="sheet wide" id="new_item" aria-labelledby="new_item_title">
            <h2 id="new_item_title">Add a <?= e($one) ?></h2>
            <form class="form" method="post" data-api="<?= e(url('api/lists.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="list" value="<?= e($name) ?>">
                <input type="hidden" name="action" value="create">
                <?php $fields(null, 'new'); ?>
                <div class="sheet-foot">
                    <button class="plain" type="button" command="close" commandfor="new_item" data-close>Cancel</button>
                    <button type="submit"><?= icon('check') ?>Add</button>
                </div>
            </form>
        </dialog>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

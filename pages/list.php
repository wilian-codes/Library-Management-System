<?php
// One page for all simple lists: ?list=categories and so on.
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

$search = query_text('search');
$items = list_items($list, $search, query_page());
$first = array_key_first($list['show']);
$link = fn(int $id): string => url("pages/list_item.php?list=$name&id=$id");

$title = $list['title'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Collection</p>
                <h1><?= e($list['title']) ?></h1>
            </div>
            <a class="button" href="<?= e(url("pages/list_item.php?list=$name")) ?>">Add a <?= e($list['one']) ?></a>
        </section>
        <?php done_message(); ?>
        <form class="filters" method="get">
            <input type="hidden" name="list" value="<?= e($name) ?>">
            <div><?php field('search', 'Search', $search, required: false); ?></div>
            <button type="submit">Search</button>
        </form>
        <section class="card">
            <table class="data-table" data-server>
                <thead><tr><?php foreach ($list['show'] as $column => $heading) { sort_header($heading, $column); } ?></tr></thead>
                <tbody>
                <?php foreach ($items['rows'] as $row): ?>
                    <tr>
                        <?php foreach ($list['show'] as $column => $heading): ?>
                            <?php $text = $column === 'price' ? format_money($row[$column]) : $row[$column]; ?>
                            <td><?php if ($column === $first): ?><a href="<?= e($link($row[$list['id']])) ?>"><?= e($text) ?></a><?php else: ?><?= e($text) ?><?php endif; ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items['rows']): ?>
                    <tr><td colspan="<?= e(count($list['show'])) ?>">Nothing found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php pagination($items, ['list' => $name, 'search' => $search]); ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

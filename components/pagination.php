<?php
/**
 * Page links under a list: previous, numbers, next. $list comes from page_of(), $query holds the filters to keep.
 * The sorting chosen with sort_header() is kept too.
 */
function pagination(array $list, array $query): void
{
    $query += ['sort' => query_text('sort'), 'dir' => query_text('dir')];
    $link = fn(int $page): string => '?' . http_build_query(array_filter($query, fn($value) => $value !== '') + ['page' => $page]);
    $first = max(1, min($list['page'] - 2, $list['pages'] - 4));
    $numbers = range($first, min($list['pages'], $first + 4));
    ?>
    <nav class="pagination" aria-label="Pages">
        <span><?= e($list['total']) ?> found, page <?= e($list['page']) ?> of <?= e($list['pages']) ?></span>
        <?php if ($list['pages'] > 1): ?>
            <span class="page-links">
                <?php if ($list['page'] > 1): ?>
                    <a rel="prev" href="<?= e($link($list['page'] - 1)) ?>">Previous</a>
                <?php endif; ?>
                <?php foreach ($numbers as $number): ?>
                    <a href="<?= e($link($number)) ?>"<?= $number === $list['page'] ? ' aria-current="page"' : '' ?>><?= e($number) ?></a>
                <?php endforeach; ?>
                <?php if ($list['page'] < $list['pages']): ?>
                    <a rel="next" href="<?= e($link($list['page'] + 1)) ?>">Next</a>
                <?php endif; ?>
            </span>
        <?php endif; ?>
    </nav>
    <?php
}

/** A column heading that sorts the list. $name must be a key of the list's sort_order() columns. */
function sort_header(string $label, string $name, string $class = ''): void
{
    $isSorted = query_text('sort') === $name;
    $isDown = $isSorted && query_text('dir') === 'desc';
    $query = array_filter($_GET, fn($value, $key) => is_string($value) && !in_array($key, ['page', 'sort', 'dir'], true), ARRAY_FILTER_USE_BOTH);
    $link = '?' . http_build_query($query + ['sort' => $name, 'dir' => $isSorted && !$isDown ? 'desc' : 'asc']);
    ?>
    <th<?= $class === '' ? '' : ' class="' . e($class) . '"' ?> aria-sort="<?= $isSorted ? ($isDown ? 'descending' : 'ascending') : 'none' ?>"><a class="sorter" href="<?= e($link) ?>"><?= e($label) ?><span class="arrow" aria-hidden="true"></span></a></th>
    <?php
}

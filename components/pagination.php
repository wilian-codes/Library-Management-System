<?php
/** Previous and next links. $list comes from page_of(), $query holds the filters to keep. */
function pagination(array $list, array $query): void
{
    $link = fn(int $page): string => '?' . http_build_query(array_filter($query, fn($value) => $value !== '') + ['page' => $page]);
    ?>
    <nav class="pagination" aria-label="Pages">
        <span><?= e($list['total']) ?> found, page <?= e($list['page']) ?> of <?= e($list['pages']) ?></span>
        <?php if ($list['page'] > 1): ?>
            <a rel="prev" href="<?= e($link($list['page'] - 1)) ?>">Previous</a>
        <?php endif; ?>
        <?php if ($list['page'] < $list['pages']): ?>
            <a rel="next" href="<?= e($link($list['page'] + 1)) ?>">Next</a>
        <?php endif; ?>
    </nav>
    <?php
}

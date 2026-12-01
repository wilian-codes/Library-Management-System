<?php
/** Category pills and the search box of the catalog. */
function catalog_filters(array $categories, int $categoryId, string $search): void
{
    $link = fn(int $id): string => url('index.php') . '?' . http_build_query(array_filter(['category' => $id, 'search' => $search])) . '#books';
    ?>
    <div class="catalog-filters">
        <nav class="pills" aria-label="Categories">
            <a href="<?= e($search === '' ? url('index.php#books') : $link(0)) ?>"<?= $categoryId === 0 ? ' aria-current="true"' : '' ?>>All</a>
            <?php foreach ($categories as $row): ?>
                <a href="<?= e($link($row['category_id'])) ?>"<?= $categoryId === $row['category_id'] ? ' aria-current="true"' : '' ?>><?= e($row['name']) ?> <small><?= e($row['books']) ?></small></a>
            <?php endforeach; ?>
        </nav>
        <form class="search" method="get" action="<?= e(url('index.php')) ?>#books" role="search">
            <?= icon('find') ?>
            <label class="unseen" for="search">Title, author, ISBN or call number</label>
            <input id="search" name="search" type="search" value="<?= e($search) ?>" maxlength="100" placeholder="Title, author, ISBN or call number">
            <?php if ($categoryId > 0): ?>
                <input type="hidden" name="category" value="<?= e($categoryId) ?>">
            <?php endif; ?>
            <button type="submit">Search</button>
        </form>
    </div>
    <?php
}

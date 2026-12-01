<?php
// Books shown as covers. There are no real covers yet, so they are drawn with the category code and the title.

/** The look of a category's covers. Categories are data, so it comes from the id. It is decoration only. */
function cover_class(int $categoryId): string
{
    return 'tone-' . ($categoryId % 6 + 1);
}

/** Hidden from screen readers, because the title is always written next to it. */
function book_cover(array $book): void
{
    ?>
    <span class="cover <?= e(cover_class($book['category_id'])) ?>" aria-hidden="true"><small><?= e($book['code']) ?></small><b><?= e($book['title']) ?></b></span>
    <?php
}

function availability_badge(int $available): string
{
    return $available > 0
        ? '<span class="badge ok">' . e("$available available") . '</span>'
        : '<span class="badge">None available right now</span>';
}

function book_link(array $row): string
{
    return url("pages/catalog_book.php?id={$row['book_id']}");
}

/** Tiles with a large cover. $rows come from list_books(). */
function book_grid(array $rows): void
{
    ?>
    <ul class="books">
        <?php foreach ($rows as $row): ?>
            <li><a href="<?= e(book_link($row)) ?>">
                <?php book_cover($row); ?>
                <strong><?= e($row['title']) ?></strong>
                <span class="muted"><?= e($row['authors'] ?? label_of($row['resource_type'])) ?></span>
                <?= availability_badge($row['available']) ?>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

/** A compact list. */
function book_rows(array $rows): void
{
    ?>
    <ul class="book-rows">
        <?php foreach ($rows as $row): ?>
            <li><a href="<?= e(book_link($row)) ?>">
                <span class="code <?= e(cover_class($row['category_id'])) ?>" aria-hidden="true"><?= e($row['code']) ?></span>
                <span><strong><?= e($row['title']) ?></strong><span class="muted"><?= e($row['authors'] ?? label_of($row['resource_type'])) ?></span></span>
                <?= availability_badge($row['available']) ?>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

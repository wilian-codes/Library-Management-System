<?php
// Books shown as covers: the uploaded picture, or one drawn with the category code and the title.
require_once __DIR__ . '/../services/covers.php';

/** The look of a category's covers. Categories are data, so it comes from the id. It is decoration only. */
function cover_class(int $categoryId): string
{
    return 'tone-' . ($categoryId % 6 + 1);
}

/** Hidden from screen readers, because the title is always written next to it. A picture when the book has one. */
function book_cover(array $book): void
{
    $src = cover_src($book['cover_url'] ?? null);
    if ($src !== null) {
        ?>
        <span class="cover photo-cover <?= e(cover_class($book['category_id'])) ?>" aria-hidden="true"><img src="<?= e($src) ?>" alt="" loading="lazy"></span>
        <?php
        return;
    }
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

/**
 * One book of the one-page catalog. The data- values are what catalog.js filters and sorts by.
 * $isShown: whether it matches the search the page was opened with. $listed: see catalog_view().
 */
function catalog_card(array $row, bool $isShown, ?array $listed = null): void
{
    $words = mb_strtolower(implode(' ', [$row['title'], $row['authors'] ?? '', $row['code'], $row['call_nos'] ?? '', $row['isbn'] ?? '']));
    ?>
    <li class="book-card" data-id="<?= e($row['book_id']) ?>" data-category="<?= e($row['category_id']) ?>" data-type="<?= e($row['resource_type']) ?>"
        data-available="<?= e($row['available']) ?>" data-added="<?= e($row['added_on']) ?>" data-title="<?= e(mb_strtolower($row['title'])) ?>" data-words="<?= e($words) ?>"<?= $isShown ? '' : ' hidden' ?>>
        <a href="<?= e(book_link($row)) ?>">
            <?php book_cover($row); ?>
            <span class="book-card-body">
                <small><?= e($row['category']) ?></small>
                <strong><?= e($row['title']) ?></strong>
                <span class="muted"><?= e($row['authors'] ?? label_of($row['resource_type'])) ?></span>
                <?= availability_badge($row['available']) ?>
            </span>
        </a>
        <?php if ($listed !== null && ($row['available'] > 0 || in_array((int) $row['book_id'], $listed, true))): ?>
            <?php request_toggle((int) $row['book_id'], in_array((int) $row['book_id'], $listed, true), 'card', $row['title']); ?>
        <?php endif; ?>
    </li>
    <?php
}

/** A row of covers that scrolls sideways. $rows come from list_books(). */
function book_rail(array $rows, string $id, string $label): void
{
    ?>
    <div class="rail" id="<?= e($id) ?>" tabindex="0" role="group" aria-label="<?= e($label) ?>">
        <?php foreach ($rows as $row): ?>
            <a href="<?= e(book_link($row)) ?>"><?php book_cover($row); ?><strong><?= e($row['title']) ?></strong><span class="muted"><?= e($row['authors'] ?? label_of($row['resource_type'])) ?></span></a>
        <?php endforeach; ?>
    </div>
    <?php
}

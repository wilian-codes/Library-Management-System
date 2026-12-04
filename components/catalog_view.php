<?php
// The browsing part of the catalog: filters, search, sorting and pages, all in the browser (scripts/catalog.js).
// Used by the public catalog and by a reader's dashboard. Without JavaScript the search box and the
// category boxes still work: the server hides what doesn't match, and every book stays on one page.
require_once __DIR__ . '/book_card.php';

/**
 * $page is the address the search form sends to, e.g. 'pages/catalog.php'.
 * $listed: the books in the viewer's request cart, so each card gets an Add button (components/request_cart.php), or null for none.
 */
function catalog_view(string $page, string $search, int $categoryId, ?array $listed = null): void
{
    $books = all_public_books();
    $shownIds = $search !== '' || $categoryId > 0 ? array_flip(matching_book_ids($search, $categoryId)) : null;
    $shownCount = $shownIds === null ? count($books) : count($shownIds);
    $types = array_values(array_unique(array_column($books, 'resource_type')));
    sort($types);
    ?>
    <form class="search big" id="catalog_search" method="get" action="<?= e(url($page)) ?>#browse" role="search">
        <?= icon('find') ?>
        <label class="unseen" for="search">Title, author, ISBN or call number</label>
        <input id="search" name="search" type="search" value="<?= e($search) ?>" maxlength="100" placeholder="Title, author, ISBN or call number" autocomplete="off">
        <?php if ($categoryId > 0): ?>
            <input type="hidden" name="category" value="<?= e($categoryId) ?>">
        <?php endif; ?>
        <button type="submit">Search</button>
    </form>

    <div class="catalog-body" id="browse">
        <aside class="filters-panel" id="filters" aria-label="Filters">
            <div class="filters-top">
                <h2><?= icon('filter') ?>Filters</h2>
                <button class="small-button" type="button" id="reset_filters">Clear all</button>
            </div>
            <fieldset class="filter-group">
                <legend>Category</legend>
                <button class="filter-all<?= $categoryId === 0 ? ' on' : '' ?>" type="button" id="all_books">All books <small><?= e(count($books)) ?></small></button>
                <?php foreach (public_categories() as $row): ?>
                    <label class="filter-check">
                        <input type="checkbox" name="category" value="<?= e($row['category_id']) ?>"<?= $categoryId === $row['category_id'] ? ' checked' : '' ?>>
                        <span class="code <?= e(cover_class($row['category_id'])) ?>" aria-hidden="true"><?= e($row['code']) ?></span>
                        <span><?= e($row['name']) ?></span>
                        <small><?= e($row['books']) ?></small>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="filter-group">
                <legend>Availability</legend>
                <label class="switch"><input type="checkbox" id="only_available"> <span>Available now</span></label>
            </fieldset>
            <?php if (count($types) > 1): ?>
                <fieldset class="filter-group">
                    <legend>Type</legend>
                    <?php foreach ($types as $type): ?>
                        <label class="filter-check"><input type="checkbox" name="type" value="<?= e($type) ?>"> <span><?= e(label_of($type)) ?></span></label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endif; ?>
        </aside>

        <section class="catalog-results" aria-labelledby="results_title">
            <div class="results-bar">
                <h2 class="unseen" id="results_title">Books</h2>
                <p class="count" id="count" aria-live="polite"><?= e($shownCount) ?> found</p>
                <div class="results-tools">
                    <button class="small-button filters-button" type="button" id="filters_button" aria-controls="filters" aria-expanded="false"><?= icon('filter') ?>Filters</button>
                    <label class="unseen" for="sort">Sort by</label>
                    <select id="sort">
                        <option value="title">Title, A to Z</option>
                        <option value="newest">Newest first</option>
                        <option value="available">Most available</option>
                    </select>
                </div>
            </div>
            <ul class="catalog-grid" id="books">
                <?php foreach ($books as $row): ?>
                    <?php catalog_card($row, $shownIds === null || isset($shownIds[$row['book_id']]), $listed); ?>
                <?php endforeach; ?>
            </ul>
            <div class="empty" id="empty"<?= $shownCount > 0 ? ' hidden' : '' ?>>
                <span class="disc"><?= icon('find') ?></span>
                <p id="empty_text"><?= $shownCount > 0 ? '' : 'No books found. Try a shorter word.' ?></p>
                <button class="button" type="button" id="empty_reset">See all books</button>
            </div>
            <nav class="pagination" id="book_pages" aria-label="Pages" hidden></nav>
        </section>
    </div>
    <?php
}

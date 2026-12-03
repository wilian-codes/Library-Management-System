<?php
// The books, for the librarian. Details opens the book's page (its form, cover and copies).
// The Archived tab lists deleted books, which can be restored.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/books.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

require_role('LIBRARIAN');

$isArchived = query_text('show') === 'archived';
$search = query_text('search');
$categoryId = record_id($_GET['category'] ?? null);
$list = list_books($search, $categoryId, query_page(), isArchived: $isArchived);
$query = ['show' => $isArchived ? 'archived' : '', 'search' => $search, 'category' => $categoryId === 0 ? '' : $categoryId];

$title = 'Books';
$scripts = ['forms.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Collection</p>
                <h1>Books</h1>
                <p class="muted">Every title and how many of its copies are on hand. Details opens a book with its copies.</p>
            </div>
            <a class="button" href="<?= e(url('pages/book.php')) ?>"><?= icon('pen') ?>Add a book</a>
        </section>
        <?php done_message('Book'); ?>

        <section class="card">
            <div class="section-head">
                <nav class="tabs" aria-label="Show">
                    <a href="<?= e(url('pages/books.php')) ?>"<?= $isArchived ? '' : ' aria-current="page"' ?>>In the collection</a>
                    <a href="<?= e(url('pages/books.php?show=archived')) ?>"<?= $isArchived ? ' aria-current="page"' : '' ?>>Archived</a>
                </nav>
                <form class="filters inline-filters" method="get" role="search">
                    <?php if ($isArchived): ?><input type="hidden" name="show" value="archived"><?php endif; ?>
                    <div><?php field('search', 'Title, author, ISBN, call number or barcode', $search, required: false); ?></div>
                    <div><?php select_field('category', 'Category', ['' => 'All'] + category_options(), (string) $categoryId); ?></div>
                    <button type="submit"><?= icon('find') ?>Search</button>
                </form>
            </div>

            <?php if ($isArchived): ?>
                <p class="hint">A book is archived when all its copies were withdrawn. Restore brings it back without copies; restore those on its page.</p>
            <?php endif; ?>

            <?php if (!$list['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('book') ?></span><p>No books found.</p></div>
            <?php else: ?>
                <table class="data-table rows-open" data-server>
                    <thead><tr><?php
                        sort_header('Title', 'title'); sort_header('Authors', 'authors'); sort_header('Category', 'category'); sort_header('Type', 'type');
                        $isArchived ? sort_header('Archived', 'archived') : sort_header('On hand', 'available', 'number');
                    ?><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <tr>
                            <td data-label="Title"><strong><?= e($row['title']) ?></strong></td>
                            <td data-label="Authors"><?= e($row['authors']) ?></td>
                            <td data-label="Category"><span class="category-cell"><?= color_dot($row['color']) ?><?= e($row['code']) ?></span></td>
                            <td data-label="Type"><?= e(label_of($row['resource_type'])) ?></td>
                            <?php if ($isArchived): ?>
                                <td data-label="Archived"><?= e(format_date($row['deleted_at'])) ?></td>
                                <td>
                                    <form method="post" data-api="<?= e(url('api/books.php')) ?>" data-confirm="Restore <?= e($row['title']) ?>? It comes back without copies." data-confirm-yes="Restore">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="restore">
                                        <input type="hidden" name="id" value="<?= e($row['book_id']) ?>">
                                        <button class="small-button" type="submit">Restore</button>
                                    </form>
                                </td>
                            <?php else: ?>
                                <td data-label="On hand" class="number"><?= e($row['available']) ?> of <?= e($row['copies']) ?></td>
                                <td><a class="button small-button" href="<?= e(url("pages/book.php?id={$row['book_id']}")) ?>">Details<?= icon('go') ?></a></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php pagination($list, $query); ?>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

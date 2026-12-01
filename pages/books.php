<?php
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/books.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

require_role('LIBRARIAN');

$search = query_text('search');
$categoryId = record_id($_GET['category'] ?? null);
$list = list_books($search, $categoryId, query_page());

$title = 'Books';
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <div class="heading">
            <h1>Books</h1>
            <a class="button" href="<?= e(url('pages/book.php')) ?>">Add a book</a>
        </div>
        <?php done_message(); ?>
        <form class="filters" method="get">
            <div><?php field('search', 'Title, author, ISBN, call number or barcode', $search, required: false); ?></div>
            <div><?php select_field('category', 'Category', ['' => 'All'] + category_options(), (string) $categoryId); ?></div>
            <button type="submit">Search</button>
        </form>
        <section class="card">
            <table>
                <thead><tr><th>Title</th><th>Authors</th><th>Category</th><th>Type</th><th class="number">Available</th></tr></thead>
                <tbody>
                <?php foreach ($list['rows'] as $row): ?>
                    <tr>
                        <td><a href="<?= e(url("pages/book.php?id={$row['book_id']}")) ?>"><?= e($row['title']) ?></a></td>
                        <td><?= e($row['authors']) ?></td>
                        <td><?= e($row['code']) ?></td>
                        <td><?= e(label_of($row['resource_type'])) ?></td>
                        <td class="number"><?= e($row['available']) ?> of <?= e($row['copies']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$list['rows']): ?>
                    <tr><td colspan="5">No books found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php pagination($list, ['search' => $search, 'category' => $categoryId === 0 ? '' : $categoryId]); ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

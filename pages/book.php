<?php
// Adds a book, or changes one when ?id=... is given.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/copies.php';
require __DIR__ . '/../components/field.php';

require_role('LIBRARIAN');

$isNew = !isset($_GET['id']);
$book = $isNew ? null : find_book(record_id($_GET['id']));

if (!$isNew && $book === null) {
    fail(404, 'This book does not exist.');
}

$copies = $isNew ? [] : book_copies($book['book_id']);
$activeCopies = array_filter($copies, fn($copy) => $copy['deleted_at'] === null);
$value = fn(string $field): string => (string) ($book[$field] ?? '');

$title = $isNew ? 'Add a book' : $book['title'];
$scripts = ['forms.js', 'book_form.js'];
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main>
        <p><a href="<?= e(url('pages/books.php')) ?>">All books</a></p>
        <h1><?= e($title) ?></h1>
        <?php done_message(); ?>

        <form class="card form" method="post" data-api="<?= e(url('api/books.php')) ?>">
            <h2>Book</h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isNew ? 'create' : 'update' ?>">
            <input type="hidden" name="id" value="<?= e($value('book_id')) ?>">
            <input type="hidden" name="google_volume_id" value="<?= e($value('google_volume_id')) ?>">
            <?php field('isbn', 'ISBN (type or scan it, optional)', $value('isbn'), max: 20, required: false); ?>
            <button id="lookup" class="plain" type="button" data-url="<?= e(url('api/isbn.php')) ?>">Fill from Google Books</button>
            <p id="lookup_note" role="status"></p>
            <?php
            field('title', 'Title', $value('title'), max: 300);
            field('subtitle', 'Subtitle', $value('subtitle'), max: 300, required: false);
            textarea_field('authors', 'Authors, one per line', $isNew ? '' : implode("\n", book_author_names($book['book_id'])), max: 2100);
            select_field('category_id', 'Category', category_options(), $value('category_id'));
            ?>
            <?php if ($activeCopies): ?>
                <label class="check"><input type="checkbox" name="relabel" value="1"> If I change the category, I will reprint the labels</label>
            <?php endif; ?>
            <?php
            select_field('resource_type', 'Type', options_of(RESOURCE_TYPES), $isNew ? 'BOOK' : $value('resource_type'));
            field('publisher', 'Publisher', $value('publisher'), max: 200, required: false);
            field('published_year', 'Year', $value('published_year'), type: 'number', required: false);
            field('language', 'Language', $value('language'), max: 20, required: false);
            field('pages', 'Pages', $value('pages'), type: 'number', required: false);
            textarea_field('description', 'Description', $value('description'), 6);
            ?>
            <button type="submit">Save</button>
        </form>

        <?php if (!$isNew): ?>
            <section class="card">
                <h2>Copies</h2>
                <?php if (!$copies): ?>
                    <p>No copies yet.</p>
                <?php else: ?>
                    <table>
                        <thead><tr><th>Call number</th><th>Barcode</th><th>Shelf</th><th>Condition</th><th>Status</th><th>Place</th></tr></thead>
                        <tbody>
                        <?php foreach ($copies as $row): ?>
                            <tr<?= $row['deleted_at'] === null ? '' : ' class="withdrawn"' ?>>
                                <td><a href="<?= e(url("pages/copy.php?id={$row['copy_id']}")) ?>"><?= e($row['call_no']) ?></a></td>
                                <td><?= e($row['accession_no']) ?></td>
                                <?php if ($row['deleted_at'] === null): ?>
                                    <td><?= e($row['shelf']) ?></td>
                                    <td><?= e(label_of($row['condition'])) ?></td>
                                    <td><?= e(label_of($row['status'])) ?></td>
                                    <td><?= e(label_of($row['place'])) ?></td>
                                <?php else: ?>
                                    <td colspan="4">Withdrawn: <?= e($row['withdraw_reason']) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <form class="card form" method="post" data-api="<?= e(url('api/copies.php')) ?>">
                <h2>Add copies</h2>
                <p>The call number and shelf are chosen automatically. New copies go to the Just returned shelf.</p>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="book_id" value="<?= e($book['book_id']) ?>">
                <?php
                field('count', 'How many', '1', type: 'number');
                select_field('condition', 'Condition', options_of(COPY_CONDITIONS), 'NEW');
                field('listed_price', 'Listed price in pesos (optional)', max: 9, required: false);
                field('acquired_at', 'Date acquired (optional)', type: 'date', required: false);
                field('accession_no', 'Barcode (leave empty to make one)', max: 30, required: false);
                ?>
                <button type="submit">Add</button>
            </form>

            <form class="card" method="post" data-api="<?= e(url('api/books.php')) ?>" data-confirm="Delete this book?">
                <h2>Delete</h2>
                <p>Only possible when every copy is withdrawn.</p>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($book['book_id']) ?>">
                <button class="danger" type="submit">Delete the book</button>
            </form>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>

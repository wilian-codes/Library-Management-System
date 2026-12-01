<?php
// Public page: search, categories, rules, hours and plans. No account needed.
require __DIR__ . '/services/bootstrap.php';
require __DIR__ . '/services/catalog.php';
require __DIR__ . '/components/field.php';
require __DIR__ . '/components/pagination.php';

$search = query_text('search');
$categoryId = record_id($_GET['category'] ?? null);
$list = list_books($search, $categoryId, query_page(), isPublic: true);
$categories = public_categories();
$plans = public_plans();
$limits = public_limits();

$title = 'Catalog';
require __DIR__ . '/components/header.php';
?>
<main class="page">
    <section class="hero">
        <h1><?= e(setting('library_name')) ?></h1>
        <p>Reading inside is free for everyone. <?= e(setting('opening_hours')) ?>.</p>
        <form class="search" method="get" role="search">
            <label for="search">Title, author, ISBN or call number</label>
            <div>
                <input id="search" name="search" type="search" value="<?= e($search) ?>" maxlength="100">
                <button type="submit">Search</button>
            </div>
            <?php if ($categoryId > 0): ?>
                <input type="hidden" name="category" value="<?= e($categoryId) ?>">
            <?php endif; ?>
        </form>
        <?php if ($viewer === null): ?>
            <p><a class="button" href="<?= e(url('auth/signup.php')) ?>">Sign up</a> <a href="<?= e(url('auth/login.php')) ?>">Log in to borrow</a></p>
        <?php endif; ?>
    </section>

    <nav class="chips" aria-label="Categories">
        <a href="<?= e(url('index.php')) ?>"<?= $categoryId === 0 ? ' aria-current="true"' : '' ?>>All</a>
        <?php foreach ($categories as $row): ?>
            <a href="<?= e(url('index.php?category=' . $row['category_id'])) ?>"<?= $categoryId === $row['category_id'] ? ' aria-current="true"' : '' ?>><?= e($row['name']) ?> (<?= e($row['books']) ?>)</a>
        <?php endforeach; ?>
    </nav>

    <section class="card">
        <h2><?= $search === '' ? 'Books' : 'Results for "' . e($search) . '"' ?></h2>
        <?php if (!$list['rows']): ?>
            <p>No books found. Try a shorter word, or <a href="<?= e(url('index.php')) ?>">see all books</a>.</p>
        <?php else: ?>
            <ul class="books">
                <?php foreach ($list['rows'] as $row): ?>
                    <li>
                        <span class="cover" aria-hidden="true"><?= e($row['code']) ?></span>
                        <div>
                            <a href="<?= e(url("pages/catalog_book.php?id={$row['book_id']}")) ?>"><?= e($row['title']) ?></a>
                            <p class="muted"><?= e($row['authors'] ?? label_of($row['resource_type'])) ?></p>
                            <p><?= $row['available'] > 0 ? e("{$row['available']} available") : 'None available right now' ?></p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php pagination($list, ['search' => $search, 'category' => $categoryId === 0 ? '' : $categoryId]); ?>
        <?php endif; ?>
    </section>

    <div class="columns">
        <section class="card">
            <h2>Rules</h2>
            <p><?= nl2br(e(setting('library_rules'))) ?></p>
            <table>
                <thead><tr><th>To borrow</th><th>Books</th><th>Days</th><th>Renewals</th></tr></thead>
                <tbody>
                <?php foreach (['EMPLOYEE' => 'LRN employee (free)', 'OUTSIDER' => 'Others (membership)'] as $type => $name): ?>
                    <tr>
                        <td><?= e($name) ?></td>
                        <td><?= e($limits[$type]['max_books']) ?></td>
                        <td><?= e($limits[$type]['loan_days']) ?></td>
                        <td><?= e($limits[$type]['max_renewals']) ?><?= $limits[$type]['max_renewals'] > 0 ? e(", {$limits[$type]['renewal_days']} days") : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <section class="card">
            <h2>Membership</h2>
            <p>For borrowers who are not LRN employees.</p>
            <dl>
                <?php foreach ($plans as $row): ?>
                    <dt><?= e($row['name']) ?></dt><dd><?= e(format_money($row['price'])) ?></dd>
                <?php endforeach; ?>
            </dl>
            <h2>Contact</h2>
            <dl>
                <dt>Hours</dt><dd><?= e(setting('opening_hours')) ?></dd>
                <dt>Email</dt><dd><?= e(setting('contact_email')) ?></dd>
                <dt>Phone</dt><dd><?= e(setting('contact_phone')) ?></dd>
            </dl>
        </section>
    </div>
</main>
<?php require __DIR__ . '/components/footer.php'; ?>

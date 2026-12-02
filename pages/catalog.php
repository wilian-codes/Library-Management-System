<?php
// The catalog for everyone: every book, with filters, search and pages. Public, no account needed.
// A logged-in reader browses on their dashboard instead, with their borrowing next to it.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/catalog.php';
require __DIR__ . '/../components/catalog_view.php';

if ((current_user()['role'] ?? '') === 'MEMBER') {
    $keep = array_filter(['search' => query_text('search'), 'category' => record_id($_GET['category'] ?? null) ?: '']);
    redirect('pages/dashboard.php' . ($keep ? '?' . http_build_query($keep) : ''));
}

$title = 'Browse the books';
$scripts = ['catalog.js'];
require __DIR__ . '/../components/header.php';
?>
<?php if ($topIsStaff): ?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
<?php endif; ?>
<main class="page catalog">
    <section class="catalog-head">
        <div>
            <p class="eyebrow">The catalog</p>
            <h1>Browse the books</h1>
            <p class="muted">Every book in the library. Reading inside is free<?= $viewer === null ? ', and you can log in to borrow' : '' ?>.</p>
        </div>
    </section>
    <?php catalog_view('pages/catalog.php', query_text('search'), record_id($_GET['category'] ?? null)); ?>
</main>
<?php if ($topIsStaff): ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../components/footer.php'; ?>

<?php
// Books. Functions that change something return errors by field ('' = general), empty when done.

require_once __DIR__ . '/isbn.php';
require_once __DIR__ . '/call_numbers.php';

const RESOURCE_TYPES = ['BOOK', 'MAGAZINE', 'MANUAL'];
/** Category colours the librarian can choose from (CK_libsys_categories_color). Each has a .swatch-... class in app.css. */
const CATEGORY_COLORS = ['ROSE', 'RED', 'ORANGE', 'AMBER', 'LIME', 'GREEN', 'TEAL', 'SKY', 'BLUE', 'VIOLET', 'BROWN', 'SLATE'];
const BOOK_GONE = ['' => 'This book no longer exists.'];

// ---------------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------------

/** The WHERE part of a book list and its values. With $isPublic: no barcode search, and only books that have a copy. */
function book_filter(string $search, int $categoryId, bool $isPublic, bool $isArchived = false): array
{
    $where = $isArchived ? 'b.deleted_at IS NOT NULL' : 'b.deleted_at IS NULL';
    $params = [];

    if ($isPublic) {
        $where .= ' AND EXISTS (SELECT 1 FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.deleted_at IS NULL)';
    }
    if ($search !== '') {
        $like = like_text($search);
        $where .= " AND (b.title LIKE ? ESCAPE '\\' OR b.isbn = ?
            OR EXISTS (SELECT 1 FROM dbo.libsys_book_authors AS x JOIN dbo.libsys_authors AS a ON a.author_id = x.author_id
                       WHERE x.book_id = b.book_id AND a.name LIKE ? ESCAPE '\\')
            OR EXISTS (SELECT 1 FROM dbo.libsys_book_copies AS c
                       WHERE c.book_id = b.book_id AND c.deleted_at IS NULL AND (c.call_no = ? OR c.accession_no = ?)))";
        array_push($params, $like, normal_isbn($search) ?? '', $like, $search, $isPublic ? '' : $search);
    }
    if ($categoryId > 0) {
        $where .= ' AND b.category_id = ?';
        $params[] = $categoryId;
    }

    return [$where, $params];
}

/** One page of books. */
function list_books(string $search, int $categoryId, int $page, bool $isPublic = false, bool $isNewestFirst = false, bool $isArchived = false): array
{
    [$where, $params] = book_filter($search, $categoryId, $isPublic, $isArchived);

    return page_of(
        "b.book_id, b.category_id, b.title, b.isbn, b.resource_type, b.cover_url, b.deleted_at, g.code, g.color,
         (SELECT STRING_AGG(a.name, ', ') WITHIN GROUP (ORDER BY a.name) FROM dbo.libsys_book_authors AS x JOIN dbo.libsys_authors AS a ON a.author_id = x.author_id WHERE x.book_id = b.book_id) AS authors,
         (SELECT COUNT(*) FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.deleted_at IS NULL) AS copies,
         (SELECT COUNT(*) FROM dbo.libsys_book_copies AS c WHERE c.book_id = b.book_id AND c.deleted_at IS NULL AND c.status = 'AVAILABLE') AS available",
        "dbo.libsys_books AS b JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id WHERE $where",
        $isNewestFirst ? 'CAST(b.created_at AS DATE) DESC, CHECKSUM(b.title), b.book_id'
            : sort_order(['title' => 'b.title', 'authors' => 'authors', 'category' => 'g.code', 'type' => 'b.resource_type', 'available' => 'available', 'archived' => 'b.deleted_at'], 'b.title, b.book_id', 'b.book_id'),
        $params,
        $page
    );
}

function find_book(int $bookId, bool $lock = false): ?array
{
    $hint = $lock ? 'WITH (UPDLOCK, HOLDLOCK)' : '';

    return row_of(
        "SELECT b.book_id, b.isbn, b.category_id, b.title, b.subtitle, b.publisher, b.published_year, b.language, b.pages,
                b.description, b.resource_type, b.google_volume_id, b.cover_url, g.code, g.name AS category
         FROM dbo.libsys_books AS b $hint
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         WHERE b.book_id = ? AND b.deleted_at IS NULL",
        [$bookId]
    );
}

function book_author_names(int $bookId): array
{
    return array_column(rows_of(
        'SELECT a.name FROM dbo.libsys_book_authors AS x JOIN dbo.libsys_authors AS a ON a.author_id = x.author_id WHERE x.book_id = ? ORDER BY a.name',
        [$bookId]
    ), 'name');
}

/** For a dropdown: id => "COOK Cooking". */
function category_options(): array
{
    $options = [];
    foreach (rows_of('SELECT category_id, code, name FROM dbo.libsys_categories WHERE deleted_at IS NULL ORDER BY code') as $row) {
        $options[$row['category_id']] = "{$row['code']} {$row['name']}";
    }

    return $options;
}

// ---------------------------------------------------------------------------
// Checking the form
// ---------------------------------------------------------------------------

/** A whole number in a range, null if empty, false if wrong. */
function optional_number(mixed $value, int $min, int $max): int|null|false
{
    $text = clean_text($value ?? '');

    if ($text === '') {
        return is_array($value) ? false : null;
    }

    return preg_match('/^\d{1,6}$/', $text) && (int) $text >= $min && (int) $text <= $max ? (int) $text : false;
}

function check_book_form(array $input): array
{
    $clean = $errors = [];

    foreach (['title' => 300, 'subtitle' => 300, 'publisher' => 200, 'language' => 20] as $field => $max) {
        $clean[$field] = clean_text($input[$field] ?? '');
        if (mb_strlen($clean[$field]) > $max) {
            $errors[$field] = "Use at most $max characters.";
        }
        $clean[$field] = $clean[$field] === '' ? null : $clean[$field];
    }
    if ($clean['title'] === null) {
        $errors['title'] = 'Enter a title.';
    }

    $isbn = clean_text($input['isbn'] ?? '');
    $clean['isbn'] = $isbn === '' ? null : normal_isbn($isbn);
    if ($isbn !== '' && $clean['isbn'] === null) {
        $errors['isbn'] = 'This is not a valid ISBN. Check the digits, or leave it empty.';
    }

    $clean['published_year'] = optional_number($input['published_year'] ?? null, 1000, (int) date('Y') + 1);
    if ($clean['published_year'] === false) {
        $errors['published_year'] = 'Enter a year, or leave it empty.';
    }
    $clean['pages'] = optional_number($input['pages'] ?? null, 1, 20000);
    if ($clean['pages'] === false) {
        $errors['pages'] = 'Enter a number of pages, or leave it empty.';
    }

    $description = clean_lines($input['description'] ?? '');
    $clean['description'] = $description === '' ? null : $description;
    if (mb_strlen($description) > 5000) {
        $errors['description'] = 'Use at most 5000 characters.';
    }

    $clean['resource_type'] = clean_text($input['resource_type'] ?? '');
    if (!in_array($clean['resource_type'], RESOURCE_TYPES, true)) {
        $errors['resource_type'] = 'Choose a type.';
    }

    $clean['category_id'] = record_id($input['category_id'] ?? null);
    if (!array_key_exists($clean['category_id'], category_options())) {
        $errors['category_id'] = 'Choose a category.';
    }

    $volumeId = clean_text($input['google_volume_id'] ?? '');
    $clean['google_volume_id'] = preg_match('/^[\w-]{1,50}$/', $volumeId) ? $volumeId : null;

    // One author per line. The same name twice, in any capitals, counts once.
    $authors = [];
    foreach (explode("\n", clean_lines($input['authors'] ?? '')) as $name) {
        if ($name !== '') {
            $authors[mb_strtolower($name)] ??= $name;
        }
    }
    $authors = array_values($authors);
    if (count($authors) > 10 || max([0, ...array_map('mb_strlen', $authors)]) > 200) {
        $errors['authors'] = 'Use at most 10 authors, one per line, each at most 200 characters.';
    }

    return [$clean, $authors, $errors];
}

// ---------------------------------------------------------------------------
// Changing
// ---------------------------------------------------------------------------

/** Adds a book, or changes one when $bookId is given. $savedId becomes its id. */
function save_book(array $actor, ?int $bookId, array $input, ?int &$savedId = null): array
{
    [$clean, $authors, $errors] = check_book_form($input);

    if ($errors) {
        return $errors;
    }

    return in_transaction(function () use ($actor, $bookId, $input, $clean, $authors, &$savedId): array {
        $old = $bookId === null ? null : find_book($bookId, lock: true);
        if ($bookId !== null && $old === null) {
            return BOOK_GONE;
        }

        // The range lock also stops someone else from adding the same ISBN before we are done.
        $same = $clean['isbn'] === null ? null : row_of(
            'SELECT title FROM dbo.libsys_books WITH (UPDLOCK, HOLDLOCK) WHERE isbn = ? AND deleted_at IS NULL AND book_id <> ?',
            [$clean['isbn'], $bookId ?? 0]
        );
        if ($same !== null) {
            return ['isbn' => "\"{$same['title']}\" already has this ISBN. Add a copy to it instead."];
        }

        if ($old === null) {
            if (lock_category($clean['category_id']) === null) {   // deleted a moment ago
                return ['category_id' => 'Choose a category.'];
            }
            $columns = array_keys($clean);
            $savedId = row_of(
                'INSERT INTO dbo.libsys_books (' . implode(', ', $columns) . ', created_by) OUTPUT INSERTED.book_id VALUES (' . str_repeat('?, ', count($columns)) . '?)',
                [...array_values($clean), $actor['user_id']]
            )['book_id'];
            write_authors($savedId, $authors);
            audit_log($actor['user_id'], 'CREATE', 'books', $savedId, null, array_filter($clean, fn($value) => $value !== null) + ['authors' => $authors]);

            return [];
        }

        $savedId = $bookId;
        $changed = array_filter($clean, fn($value, $field) => $value !== $old[$field], ARRAY_FILTER_USE_BOTH);

        if (isset($changed['category_id'])) {
            $errors = move_copies($actor, $bookId, $old['category_id'], $clean['category_id'], ($input['relabel'] ?? '') === '1');
            if ($errors) {
                return $errors;
            }
        }

        $oldValues = array_intersect_key($old, $changed);
        $oldAuthors = book_author_names($bookId);
        // Capitals don't matter, because the existing author is used anyway.
        $sorted = function (array $names): array {
            $names = array_map('mb_strtolower', $names);
            sort($names);
            return $names;
        };
        if ($sorted($authors) !== $sorted($oldAuthors)) {
            write_authors($bookId, $authors);
            $oldValues['authors'] = $oldAuthors;
            $changed['authors'] = $authors;
        }

        if (!$changed) {
            return [];
        }

        $set = implode(', ', array_map(fn($column) => "$column = ?", array_keys($clean)));
        db()->prepare("UPDATE dbo.libsys_books SET $set, updated_at = GETDATE() WHERE book_id = ?")->execute([...array_values($clean), $bookId]);
        audit_log($actor['user_id'], 'UPDATE', 'books', $bookId, $oldValues, $changed);

        return [];
    });
}

/** Uses existing authors with the same name, and adds the rest. */
function write_authors(int $bookId, array $names): void
{
    db()->prepare('DELETE FROM dbo.libsys_book_authors WHERE book_id = ?')->execute([$bookId]);
    $linked = [];

    foreach ($names as $name) {
        $authorId = row_of('SELECT TOP 1 author_id FROM dbo.libsys_authors WITH (UPDLOCK, HOLDLOCK) WHERE name = ? AND deleted_at IS NULL ORDER BY author_id', [$name])['author_id']
            ?? row_of('INSERT INTO dbo.libsys_authors (name) OUTPUT INSERTED.author_id VALUES (?)', [$name])['author_id'];

        // Two spellings can match one author in the database, e.g. with and without trailing marks.
        if (!isset($linked[$authorId])) {
            $linked[$authorId] = true;
            db()->prepare('INSERT INTO dbo.libsys_book_authors (book_id, author_id) VALUES (?, ?)')->execute([$bookId, $authorId]);
        }
    }
}

/** A new category means new call numbers and new labels for every copy. */
function move_copies(array $actor, int $bookId, int $fromCategory, int $toCategory, bool $confirmed): array
{
    // Always lock the lower id first, so two moves in opposite directions can't block each other.
    $codes = [];
    foreach ([min($fromCategory, $toCategory), max($fromCategory, $toCategory)] as $categoryId) {
        $codes[$categoryId] = lock_category($categoryId);
    }
    if ($codes[$toCategory] === null) {
        return ['category_id' => 'Choose a category.'];
    }

    $copies = rows_of('SELECT copy_id, call_no, status FROM dbo.libsys_book_copies WITH (UPDLOCK, HOLDLOCK) WHERE book_id = ? AND deleted_at IS NULL ORDER BY copy_no', [$bookId]);

    if (array_intersect(array_column($copies, 'status'), ['REQUESTED', 'ON_HOLD', 'ON_LOAN'])) {
        return ['category_id' => 'A copy is requested, on hold or on loan. Change the category when all copies are back.'];
    }
    if ($copies && !$confirmed) {
        return ['category_id' => 'This gives ' . count($copies) . ' copies new call numbers. Tick the box below to confirm that you will reprint their labels.'];
    }

    $numbers = free_numbers($toCategory, count($copies));
    if (count($numbers) < count($copies)) {
        return ['category_id' => 'The shelves of this category are full. Add a shelf or make a range longer.'];
    }

    foreach ($copies as $index => $copy) {
        $callNo = call_number($codes[$toCategory], $numbers[$index]['copy_no']);
        db()->prepare('UPDATE dbo.libsys_book_copies SET copy_no = ?, call_no = ?, shelf_id = ?, updated_at = GETDATE() WHERE copy_id = ?')
            ->execute([$numbers[$index]['copy_no'], $callNo, $numbers[$index]['shelf_id'], $copy['copy_id']]);
        audit_log($actor['user_id'], 'UPDATE', 'book_copies', $copy['copy_id'], ['call_no' => $copy['call_no']], ['call_no' => $callNo]);
    }

    return [];
}

function delete_book(array $actor, int $bookId): array
{
    return in_transaction(function () use ($actor, $bookId): array {
        $book = find_book($bookId, lock: true);
        if ($book === null) {
            return BOOK_GONE;
        }
        if (count_of('SELECT COUNT(*) FROM dbo.libsys_book_copies WITH (UPDLOCK, HOLDLOCK) WHERE book_id = ? AND deleted_at IS NULL', [$bookId]) > 0) {
            return ['' => 'Withdraw its copies first.'];
        }

        db()->prepare('UPDATE dbo.libsys_books SET deleted_at = GETDATE(), updated_at = GETDATE() WHERE book_id = ?')->execute([$bookId]);
        audit_log($actor['user_id'], 'DELETE', 'books', $bookId, ['title' => $book['title']], null);

        return [];
    });
}

/** Brings an archived book back, without copies (restore those on its page). Refused when another book has its ISBN now. */
function restore_book(array $actor, int $bookId): array
{
    return in_transaction(function () use ($actor, $bookId): array {
        $book = row_of('SELECT book_id, title, isbn FROM dbo.libsys_books WITH (UPDLOCK, HOLDLOCK) WHERE book_id = ? AND deleted_at IS NOT NULL', [$bookId]);
        if ($book === null) {
            return ['' => 'This book is not archived.'];
        }

        $same = $book['isbn'] === null ? null : row_of(
            'SELECT title FROM dbo.libsys_books WITH (UPDLOCK, HOLDLOCK) WHERE isbn = ? AND deleted_at IS NULL',
            [$book['isbn']]
        );
        if ($same !== null) {
            return ['' => "\"{$same['title']}\" has this ISBN now, so this book can't come back. Add copies to that one."];
        }

        db()->prepare('UPDATE dbo.libsys_books SET deleted_at = NULL, updated_at = GETDATE() WHERE book_id = ?')->execute([$bookId]);
        audit_log($actor['user_id'], 'UPDATE', 'books', $bookId, ['archived' => true], ['archived' => false]);

        return [];
    });
}

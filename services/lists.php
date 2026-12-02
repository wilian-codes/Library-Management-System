<?php
// The simple lists: categories, authors, locations, shelves, departments and plans.
// Each one is a definition below. Reading, saving and deleting are shared.

require_once __DIR__ . '/books.php';

/**
 * role    who may open it (the admin always may)
 * columns, from, order, search   the list page, all our own SQL
 * show    column => heading
 * fields  column => [label, type, ...]. Types: text, textarea, number, money, select, check.
 *         'optional' may be empty, 'fixed' can't change after it was created
 * check   extra rules: (clean values, old row or null) => errors
 * in_use  why a row can't be archived: (row) => text or null
 * layout  'cards' shows cards instead of a table (shelves). Every row opens a Details box with its form.
 */
function list_definitions(): array
{
    return [
        'categories' => [
            'title' => 'Categories', 'one' => 'category', 'role' => 'LIBRARIAN', 'table' => 'categories', 'id' => 'category_id',
            'columns' => 'x.category_id, x.code, x.name, x.description, x.color, x.deleted_at,
                (SELECT COUNT(*) FROM dbo.libsys_books AS b WHERE b.category_id = x.category_id AND b.deleted_at IS NULL) AS books,
                (SELECT COUNT(*) FROM dbo.libsys_shelves AS s WHERE s.category_id = x.category_id AND s.deleted_at IS NULL) AS shelves',
            'from' => 'dbo.libsys_categories AS x', 'order' => 'x.code', 'search' => ['x.code', 'x.name'],
            'show' => ['code' => 'Code', 'name' => 'Name', 'color' => 'Colour', 'books' => 'Books', 'shelves' => 'Shelves'],
            'fields' => [
                'code' => ['Code (3 to 5 letters, can never change)', 'text', 'max' => 5, 'fixed' => true],
                'name' => ['Name', 'text', 'max' => 100],
                'color' => ['Colour (on the screens and the labels)', 'color', 'optional' => true],
                'description' => ['Description', 'textarea', 'max' => 500, 'optional' => true],
            ],
            'check' => 'check_category', 'in_use' => 'category_in_use',
        ],
        'authors' => [
            'title' => 'Authors', 'one' => 'author', 'role' => 'LIBRARIAN', 'table' => 'authors', 'id' => 'author_id',
            'columns' => 'x.author_id, x.name, (SELECT COUNT(*) FROM dbo.libsys_book_authors AS l JOIN dbo.libsys_books AS b ON b.book_id = l.book_id AND b.deleted_at IS NULL WHERE l.author_id = x.author_id) AS books',
            'from' => 'dbo.libsys_authors AS x', 'order' => 'x.name, x.author_id', 'search' => ['x.name'],
            'show' => ['name' => 'Name', 'books' => 'Books'],
            'fields' => ['name' => ['Name', 'text', 'max' => 200]],
            'check' => fn(array $clean, ?array $old) => check_unused_value('authors', 'author_id', 'name', $clean, $old, 'This author is already on the list.'),
            'in_use' => fn(array $row) => count_of('SELECT COUNT(*) FROM dbo.libsys_book_authors AS l JOIN dbo.libsys_books AS b ON b.book_id = l.book_id AND b.deleted_at IS NULL WHERE l.author_id = ?', [$row['author_id']]) > 0
                ? 'This author still has books.' : null,
        ],
        'locations' => [
            'title' => 'Locations', 'one' => 'location', 'role' => 'LIBRARIAN', 'table' => 'locations', 'id' => 'location_id',
            'columns' => 'x.location_id, x.name, x.building, x.floor, (SELECT COUNT(*) FROM dbo.libsys_shelves AS s WHERE s.location_id = x.location_id AND s.deleted_at IS NULL) AS shelves',
            'from' => 'dbo.libsys_locations AS x', 'order' => 'x.name, x.location_id', 'search' => ['x.name', 'x.building'],
            'show' => ['name' => 'Name', 'building' => 'Building', 'floor' => 'Floor', 'shelves' => 'Shelves'],
            'fields' => [
                'name' => ['Name', 'text', 'max' => 100],
                'building' => ['Building', 'text', 'max' => 100, 'optional' => true],
                'floor' => ['Floor', 'text', 'max' => 50, 'optional' => true],
            ],
            'check' => fn(array $clean, ?array $old) => check_unused_value('locations', 'location_id', 'name', $clean, $old, 'This location is already on the list.'),
            'in_use' => fn(array $row) => count_of('SELECT COUNT(*) FROM dbo.libsys_shelves WHERE location_id = ? AND deleted_at IS NULL', [$row['location_id']]) > 0
                ? 'This location still has shelves.' : null,
        ],
        'shelves' => [
            'title' => 'Shelves', 'one' => 'shelf', 'role' => 'LIBRARIAN', 'table' => 'shelves', 'id' => 'shelf_id',
            'columns' => "x.shelf_id, x.code, x.name, x.location_id, x.category_id, x.start_no, x.end_no, x.deleted_at, g.code AS category, g.name AS category_name, g.color,
                g.code + ' ' + CAST(x.start_no AS VARCHAR(10)) + N'–' + CAST(x.end_no AS VARCHAR(10)) AS sign, l.name AS location,
                (SELECT COUNT(*) FROM dbo.libsys_book_copies AS c WHERE c.shelf_id = x.shelf_id AND c.deleted_at IS NULL) AS copies",
            'from' => 'dbo.libsys_shelves AS x JOIN dbo.libsys_categories AS g ON g.category_id = x.category_id JOIN dbo.libsys_locations AS l ON l.location_id = x.location_id',
            'order' => 'g.code, x.start_no', 'search' => ['x.code', 'x.name', 'g.code', 'g.name'],
            'show' => ['code' => 'Code', 'name' => 'Name', 'sign' => 'Sign', 'copies' => 'Copies'],
            'layout' => 'cards',
            'fields' => [
                'code' => ['Shelf code', 'text', 'max' => 20],
                'name' => ['Name', 'text', 'max' => 100],
                'location_id' => ['Location', 'select', 'options' => 'location_options'],
                'category_id' => ['Category', 'select', 'options' => 'category_options'],
                'start_no' => ['First number', 'number', 'min' => 1, 'max' => 99999],
                'end_no' => ['Last number', 'number', 'min' => 1, 'max' => 99999],
            ],
            'check' => 'check_shelf',
            'in_use' => 'shelf_in_use',
        ],
        'departments' => [
            'title' => 'Departments', 'one' => 'department', 'role' => 'ADMIN', 'table' => 'departments', 'id' => 'department_id',
            'columns' => "x.department_id, x.code, x.name, x.is_active, x.deleted_at, CASE x.is_active WHEN 1 THEN 'Active' ELSE 'Inactive' END AS status, (SELECT COUNT(*) FROM dbo.libsys_employees AS e WHERE e.department_id = x.department_id AND e.deleted_at IS NULL) AS employees",
            'from' => 'dbo.libsys_departments AS x', 'order' => 'x.name, x.department_id', 'search' => ['x.code', 'x.name'],
            'show' => ['code' => 'Code', 'name' => 'Name', 'status' => 'Status', 'employees' => 'Employees'],
            'fields' => [
                'code' => ['Code', 'text', 'max' => 20],
                'name' => ['Name', 'text', 'max' => 100],
                'is_active' => ['Active', 'check'],
            ],
            'check' => 'check_department',
            'in_use' => fn(array $row) => department_has_employees($row['department_id']) ? 'This department still has employees.' : null,
        ],
        'plans' => [
            'title' => 'Membership plans', 'one' => 'plan', 'role' => 'ADMIN', 'table' => 'membership_plans', 'id' => 'plan_id',
            'columns' => "x.plan_id, x.name, x.months, x.price, x.is_active, x.deleted_at, CASE x.is_active WHEN 1 THEN 'Active' ELSE 'Inactive' END AS status",
            'from' => 'dbo.libsys_membership_plans AS x', 'order' => 'x.months, x.plan_id', 'search' => ['x.name'],
            'show' => ['name' => 'Name', 'months' => 'Months', 'price' => 'Price', 'status' => 'Status'],
            'fields' => [
                'name' => ['Name', 'text', 'max' => 50],
                'months' => ['Months', 'number', 'min' => 1, 'max' => 120],
                'price' => ['Price in pesos', 'money'],
                'is_active' => ['Active (inactive plans are not sold)', 'check'],
            ],
            'check' => 'check_plan',
            'in_use' => fn(array $row) => count_of("SELECT COUNT(*) FROM dbo.libsys_memberships WHERE plan_id = ? AND status = 'PENDING'", [$row['plan_id']]) > 0
                ? 'Someone is paying for this plan right now.' : null,
        ],
    ];
}

function list_definition(string $name): ?array
{
    // Locations and authors have no page of their own anymore: the library is one room, and authors are
    // typed on the book form (an author nobody uses any more simply isn't shown).
    return in_array($name, ['locations', 'authors'], true) ? null : (list_definitions()[$name] ?? null);
}

// ---------------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------------

/** One page of a list. Archived rows are the ones soft deleted. */
function list_items(array $list, string $search, int $page, bool $isArchived = false): array
{
    $where = $isArchived ? 'x.deleted_at IS NOT NULL' : 'x.deleted_at IS NULL';
    $params = [];

    if ($search !== '') {
        $where .= ' AND (' . implode(' OR ', array_map(fn($column) => "$column LIKE ? ESCAPE '\\'", $list['search'])) . ')';
        $params = array_fill(0, count($list['search']), like_text($search));
    }

    $sorts = array_combine(array_keys($list['show']), array_keys($list['show']));   // the shown columns, by their names in the SELECT

    return page_of($list['columns'], "{$list['from']} WHERE $where", sort_order($sorts, $list['order'], $list['order']), $params, $page);
}

function find_item(array $list, int $id, bool $lock = false, bool $isArchived = false): ?array
{
    $columns = implode(', ', [$list['id'], ...array_keys($list['fields'])]);
    $hint = $lock ? 'WITH (UPDLOCK, HOLDLOCK)' : '';
    $deleted = $isArchived ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL';

    return row_of("SELECT $columns FROM dbo.libsys_{$list['table']} $hint WHERE {$list['id']} = ? AND $deleted", [$id]);
}

/** The copies on a shelf, in the order they stand. */
function shelf_copies(int $shelfId): array
{
    return rows_of(
        'SELECT c.copy_id, c.copy_no, c.call_no, c.status, c.place, b.book_id, b.title
         FROM dbo.libsys_book_copies AS c JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE c.shelf_id = ? AND c.deleted_at IS NULL
         ORDER BY c.copy_no',
        [$shelfId]
    );
}

/** The shelves of a category, for its Details box. */
function category_shelves(int $categoryId): array
{
    return rows_of(
        "SELECT s.code, s.name, g.code + ' ' + CAST(s.start_no AS VARCHAR(10)) + N'–' + CAST(s.end_no AS VARCHAR(10)) AS sign
         FROM dbo.libsys_shelves AS s JOIN dbo.libsys_categories AS g ON g.category_id = s.category_id
         WHERE s.category_id = ? AND s.deleted_at IS NULL ORDER BY s.start_no",
        [$categoryId]
    );
}

function location_options(): array
{
    return array_column(rows_of('SELECT location_id, name FROM dbo.libsys_locations WHERE deleted_at IS NULL ORDER BY name'), 'name', 'location_id');
}

// ---------------------------------------------------------------------------
// Checking and changing
// ---------------------------------------------------------------------------

/** The values of a form by the field definitions. Returns [clean, errors]. */
function check_item_form(array $list, array $input, ?array $old): array
{
    $clean = $errors = [];

    foreach ($list['fields'] as $name => $field) {
        if ($old !== null && ($field['fixed'] ?? false)) {
            $clean[$name] = $old[$name];   // whatever was sent is ignored
            continue;
        }

        $text = clean_text($input[$name] ?? '');

        switch ($field[1]) {
            case 'check':
                $clean[$name] = $text === '1' ? 1 : 0;
                break;
            case 'color':
                $clean[$name] = $text === '' ? null : $text;
                if ($text !== '' && !in_array($text, CATEGORY_COLORS, true)) {
                    $errors[$name] = 'Choose one of the colours.';
                }
                break;
            case 'number':
                $clean[$name] = optional_number($input[$name] ?? null, $field['min'], $field['max']);
                if (!is_int($clean[$name])) {
                    $errors[$name] = "Enter a number from {$field['min']} to {$field['max']}.";
                }
                break;
            case 'money':
                $clean[$name] = $text;
                if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $text) || (float) $text <= 0) {
                    $errors[$name] = 'Enter a price like 100 or 100.50.';
                }
                break;
            case 'select':
                $clean[$name] = record_id($input[$name] ?? null);
                if (!array_key_exists($clean[$name], $field['options']())) {
                    $errors[$name] = 'Choose one.';
                }
                break;
            default:
                $text = $field[1] === 'textarea' ? clean_lines($input[$name] ?? '') : $text;
                $clean[$name] = $text === '' ? null : $text;
                if ($text === '' && !($field['optional'] ?? false)) {
                    $errors[$name] = 'Fill this in.';
                } elseif (mb_strlen($text) > $field['max']) {
                    $errors[$name] = "Use at most {$field['max']} characters.";
                }
        }
    }

    return [$clean, $errors];
}

/** Adds a row, or changes one when $id is given. */
function save_item(array $actor, array $list, ?int $id, array $input): array
{
    try {
        return in_transaction(function () use ($actor, $list, $id, $input): array {
            $old = $id === null ? null : find_item($list, $id, lock: true);
            if ($id !== null && $old === null) {
                return ['' => "This {$list['one']} no longer exists."];
            }

            [$clean, $errors] = check_item_form($list, $input, $old);
            $errors = $errors ?: $list['check']($clean, $old);

            return $errors ?: write_item($actor, $list, $old, $clean);
        });
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {   // a unique rule, deleted rows included
            return ['' => 'One of these values is already used.'];
        }
        throw $error;
    }
}

function write_item(array $actor, array $list, ?array $old, array $clean): array
{
    $table = "dbo.libsys_{$list['table']}";
    $columns = array_keys($clean);

    if ($old === null) {
        $marks = implode(', ', array_fill(0, count($columns), '?'));
        $row = row_of("INSERT INTO $table (" . implode(', ', $columns) . ") OUTPUT INSERTED.{$list['id']} AS id VALUES ($marks)", array_values($clean));
        audit_log($actor['user_id'], 'CREATE', $list['table'], $row['id'], null, $clean);

        return [];
    }

    // The database writes money as "100.00", so compare prices as amounts.
    $isMoney = fn(string $name): bool => $list['fields'][$name][1] === 'money';
    $changed = array_filter(
        $clean,
        fn($value, $name) => $isMoney($name) ? (float) $value !== (float) $old[$name] : $value !== $old[$name],
        ARRAY_FILTER_USE_BOTH
    );

    if ($changed) {
        $set = implode(', ', array_map(fn($column) => "$column = ?", $columns));
        db()->prepare("UPDATE $table SET $set, updated_at = GETDATE() WHERE {$list['id']} = ?")->execute([...array_values($clean), $old[$list['id']]]);
        audit_log($actor['user_id'], 'UPDATE', $list['table'], $old[$list['id']], array_intersect_key($old, $changed), $changed);
    }

    return [];
}

function delete_item(array $actor, array $list, int $id): array
{
    return in_transaction(function () use ($actor, $list, $id): array {
        $row = find_item($list, $id, lock: true);
        if ($row === null) {
            return ['' => "This {$list['one']} no longer exists."];
        }

        $reason = $list['in_use']($row);
        if ($reason !== null) {
            return ['' => "$reason It can't be archived."];
        }

        db()->prepare("UPDATE dbo.libsys_{$list['table']} SET deleted_at = GETDATE(), updated_at = GETDATE() WHERE {$list['id']} = ?")->execute([$id]);
        audit_log($actor['user_id'], 'DELETE', $list['table'], $id, $row, null);

        return [];
    });
}

/** Brings an archived row back, if its rules still hold (e.g. a shelf range nobody took meanwhile). */
function restore_item(array $actor, array $list, int $id): array
{
    try {
        return in_transaction(function () use ($actor, $list, $id): array {
            $row = find_item($list, $id, lock: true, isArchived: true);
            if ($row === null) {
                return ['' => "This {$list['one']} is not archived."];
            }

            // The same rules as a change: the row is compared with the others still in use.
            $errors = $list['check'](array_intersect_key($row, $list['fields']), $row);
            if ($errors) {
                return ['' => 'It can\'t come back: ' . implode(' ', $errors)];
            }

            db()->prepare("UPDATE dbo.libsys_{$list['table']} SET deleted_at = NULL, updated_at = GETDATE() WHERE {$list['id']} = ?")->execute([$id]);
            audit_log($actor['user_id'], 'UPDATE', $list['table'], $id, ['archived' => true], ['archived' => false]);

            return [];
        });
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            return ['' => 'It can\'t come back: one of its values is used again.'];
        }
        throw $error;
    }
}

// ---------------------------------------------------------------------------
// Rules of each list
// ---------------------------------------------------------------------------

/** Refuses a value that another row already has. The range lock stops someone else from adding it meanwhile. */
function check_unused_value(string $table, string $idColumn, string $column, array $clean, ?array $old, string $message): array
{
    $same = count_of(
        "SELECT COUNT(*) FROM dbo.libsys_$table WITH (UPDLOCK, HOLDLOCK) WHERE $column = ? AND deleted_at IS NULL AND $idColumn <> ?",
        [$clean[$column], $old[$idColumn] ?? 0]
    );

    return $same > 0 ? [$column => $message] : [];
}

function check_category(array $clean, ?array $old): array
{
    if ($old === null) {
        if (!preg_match('/^[A-Z]{3,5}$/', $clean['code'])) {
            return ['code' => 'Use 3 to 5 capital letters.'];
        }

        // Deleted codes count too: old labels and receipts may still show them.
        foreach (array_column(rows_of('SELECT code FROM dbo.libsys_categories WITH (UPDLOCK, HOLDLOCK)'), 'code') as $code) {
            if (levenshtein($code, $clean['code']) <= 1) {
                return ['code' => $code === $clean['code'] ? 'This code is already used.' : "This is only one letter away from $code. Choose a clearer one."];
            }
        }
    }

    return check_unused_value('categories', 'category_id', 'name', $clean, $old, 'This name is already used.');
}

function category_in_use(array $row): ?string
{
    if (count_of('SELECT COUNT(*) FROM dbo.libsys_books WHERE category_id = ? AND deleted_at IS NULL', [$row['category_id']]) > 0) {
        return 'This category still has books.';
    }

    return count_of('SELECT COUNT(*) FROM dbo.libsys_shelves WHERE category_id = ? AND deleted_at IS NULL', [$row['category_id']]) > 0
        ? 'This category still has shelves.' : null;
}

function check_shelf(array $clean, ?array $old): array
{
    if ($clean['end_no'] < $clean['start_no']) {
        return ['end_no' => 'The last number must not be smaller than the first.'];
    }

    // Lock the categories (lower id first), so ranges and copies can't change while we check.
    $categories = array_unique([$clean['category_id'], $old['category_id'] ?? $clean['category_id']]);
    sort($categories);
    foreach ($categories as $categoryId) {
        if (lock_category($categoryId) === null) {
            return ['category_id' => 'Choose one.'];
        }
    }
    if (row_of('SELECT location_id FROM dbo.libsys_locations WITH (UPDLOCK, HOLDLOCK) WHERE location_id = ? AND deleted_at IS NULL', [$clean['location_id']]) === null) {
        return ['location_id' => 'Choose one.'];
    }

    $shelfId = $old['shelf_id'] ?? 0;
    $overlap = row_of(
        'SELECT TOP 1 code, start_no, end_no FROM dbo.libsys_shelves
         WHERE category_id = ? AND shelf_id <> ? AND deleted_at IS NULL AND start_no <= ? AND end_no >= ?',
        [$clean['category_id'], $shelfId, $clean['end_no'], $clean['start_no']]
    );
    if ($overlap !== null) {
        return ['start_no' => "Shelf {$overlap['code']} already holds {$overlap['start_no']} to {$overlap['end_no']}."];
    }

    if ($old !== null) {
        $copies = rows_of('SELECT copy_no FROM dbo.libsys_book_copies WITH (UPDLOCK, HOLDLOCK) WHERE shelf_id = ? AND deleted_at IS NULL', [$shelfId]);
        if ($copies && $clean['category_id'] !== $old['category_id']) {
            return ['category_id' => 'This shelf still has copies, so its category cannot change.'];
        }
        foreach (array_column($copies, 'copy_no') as $number) {
            if ($number < $clean['start_no'] || $number > $clean['end_no']) {
                return ['end_no' => "A copy with number $number is on this shelf. Keep it inside the range."];
            }
        }
    }

    return check_unused_value('shelves', 'shelf_id', 'code', $clean, $old, 'Another shelf already has this code.');
}

function shelf_in_use(array $row): ?string
{
    lock_category($row['category_id']);   // adding copies locks it too, so none can arrive meanwhile

    return count_of('SELECT COUNT(*) FROM dbo.libsys_book_copies WHERE shelf_id = ? AND deleted_at IS NULL', [$row['shelf_id']]) > 0
        ? 'This shelf still has copies.' : null;
}

function department_has_employees(int $departmentId): bool
{
    return count_of('SELECT COUNT(*) FROM dbo.libsys_employees WHERE department_id = ? AND deleted_at IS NULL', [$departmentId]) > 0;
}

function check_department(array $clean, ?array $old): array
{
    if ($old !== null && $old['is_active'] && !$clean['is_active'] && department_has_employees($old['department_id'])) {
        return ['' => 'This department still has employees. Move them first.'];
    }

    return check_unused_value('departments', 'department_id', 'name', $clean, $old, 'This name is already used.');
}

function check_plan(array $clean, ?array $old): array
{
    // People paid for a certain length, so it can't change under them. Prices are saved on each payment.
    if ($old !== null && $clean['months'] !== $old['months']
        && count_of('SELECT COUNT(*) FROM dbo.libsys_memberships WHERE plan_id = ?', [$old['plan_id']]) > 0) {
        return ['months' => 'Memberships already use this plan. Add a new plan instead.'];
    }

    return check_unused_value('membership_plans', 'plan_id', 'name', $clean, $old, 'This name is already used.');
}

<?php
// Small read helpers. All values go in as parameters.

const PAGE_SIZE = 25;

function rows_of(string $sql, array $params = []): array
{
    $statement = db()->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll();
}

function row_of(string $sql, array $params = []): ?array
{
    return rows_of($sql, $params)[0] ?? null;
}

function count_of(string $sql, array $params = []): int
{
    $statement = db()->prepare($sql);
    $statement->execute($params);

    return (int) $statement->fetchColumn();
}

/** One page of a list. $columns, $from (with WHERE) and $order are our own SQL, never user input. */
function page_of(string $columns, string $from, string $order, array $params, int $page): array
{
    $total = count_of("SELECT COUNT(*) FROM $from", $params);
    $pages = max(1, (int) ceil($total / PAGE_SIZE));
    $page = min(max(1, $page), $pages);
    $skip = ($page - 1) * PAGE_SIZE;

    return [
        'rows' => rows_of("SELECT $columns FROM $from ORDER BY $order OFFSET $skip ROWS FETCH NEXT " . PAGE_SIZE . ' ROWS ONLY', $params),
        'total' => $total, 'page' => $page, 'pages' => $pages,
    ];
}

/** Text for LIKE ... ESCAPE '\', so % _ and [ typed by the user are ordinary characters. */
function like_text(string $text): string
{
    return '%' . addcslashes($text, '\\%_[') . '%';
}

/** A text value from the address, or '' if it is missing or not text. */
function query_text(string $name): string
{
    return mb_substr(clean_text($_GET[$name] ?? ''), 0, 100);
}

/** A record number typed or sent by a visitor. 0 if it can't be one. */
function record_id(mixed $value): int
{
    return is_string($value) && preg_match('/^[1-9]\d{0,9}$/', $value) && (int) $value <= 2147483647 ? (int) $value : 0;
}

function query_page(): int
{
    return is_string($_GET['page'] ?? null) ? (int) $_GET['page'] : 1;
}

/**
 * The ORDER BY of a list, from ?sort= and ?dir= in the address. $columns is name => our own SQL, so nothing
 * typed by a visitor ever reaches the query. An unknown name gives $default. $last keeps equal rows in one order.
 */
function sort_order(array $columns, string $default, string $last): string
{
    $name = query_text('sort');

    if (!isset($columns[$name])) {
        return $default;
    }

    $direction = query_text('dir') === 'desc' ? 'DESC' : 'ASC';
    $parts = array_map(fn(string $part): string => trim($part) . " $direction", explode(',', $columns[$name]));

    return implode(', ', [...$parts, $last]);
}

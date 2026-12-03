<?php
/*
 * Adds MOCK data to the libsys_ tables. Every person, number and payment here is made up.
 *
 * Run it once, in a terminal:  php database/seed_mock_data.php
 * First set 'seed_password' in connection/config.php: every mock account uses it.
 *
 * - Only inserts and updates libsys_ rows. It deletes nothing.
 * - Stops if the tables already have data.
 * - One transaction: if anything fails, nothing is saved.
 * - Dates are counted from today, so the demo always has overdue and due-soon books.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../connection/database.php';

// Same clock as the server's GETDATE().
date_default_timezone_set('Asia/Manila');

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** A date and time counted from today, e.g. day(-3) is 9:00 three days ago. */
function day(int $offset, string $time = '09:00:00'): string
{
    return date('Y-m-d', strtotime("$offset days")) . ' ' . $time;
}

/** Due dates run to the end of the day. */
function due(int $offset): string
{
    return day($offset, '23:59:59');
}

/** Inserts one row into a libsys_ table. Table and column names come only from this file. */
function add_row(string $table, array $row): void
{
    $columns = implode(', ', array_keys($row));
    $marks = implode(', ', array_fill(0, count($row), '?'));
    $statement = db()->prepare("INSERT INTO dbo.libsys_$table ($columns) VALUES ($marks)");
    $statement->execute(array_values($row));
}

/** Inserts one row and returns its new id. */
function add(string $table, array $row): int
{
    add_row($table, $row);
    return (int) db()->lastInsertId();
}

function value(string $sql, array $params = []): mixed
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}

function audit(?int $userId, string $action, string $module, int|string|null $recordId, string $when): void
{
    add_row('audit_logs', [
        'user_id' => $userId, 'action' => $action, 'module' => $module, 'record_id' => $recordId === null ? null : (string) $recordId,
        'new_values' => json_encode(['mock' => true]), 'ip_address' => '127.0.0.1', 'user_agent' => 'Mock data', 'created_at' => $when,
    ]);
}

function notify(int $userId, string $type, string $title, string $body, string $when, ?string $dedupeKey = null): void
{
    add_row('notifications', [
        'user_id' => $userId, 'type' => $type, 'title' => $title, 'body' => $body, 'dedupe_key' => $dedupeKey, 'created_at' => $when,
    ]);
}

/** Opens a borrowing, or saves a closed one when $closedAt is given. $firstDay is null if nothing was borrowed yet. */
function add_session(int $userId, string $openedAt, ?string $firstDay, ?string $dueAt, ?string $closedAt = null, int $renewals = 0): int
{
    return add('borrow_sessions', [
        'user_id' => $userId, 'status' => $closedAt === null ? 'OPEN' : 'CLOSED', 'opened_at' => $openedAt,
        'first_borrowed_at' => $firstDay, 'due_at' => $dueAt, 'renew_count' => $renewals, 'closed_at' => $closedAt, 'created_at' => $openedAt,
    ]);
}

/** Every loan gets its own copy, so loans in the past never overlap. */
function next_copy(): int
{
    global $freeCopies;

    if (!$freeCopies) {
        throw new RuntimeException('Not enough copies for the mock loans.');
    }

    return array_shift($freeCopies);
}

function set_copy(int $copyId, string $status, string $place, ?string $missingSince = null): void
{
    $statement = db()->prepare('UPDATE dbo.libsys_book_copies SET status = ?, place = ?, missing_since = ? WHERE copy_id = ?');
    $statement->execute([$status, $place, $missingSince, $copyId]);
}

function add_loan(int $sessionId, int $copyId, string $status, array $extra = []): int
{
    return add('loans', $extra + ['session_id' => $sessionId, 'copy_id' => $copyId, 'channel' => 'DESK', 'status' => $status]);
}

/** A book that is out now. */
function lend(int $sessionId, string $when, int $staffId): int
{
    $copyId = next_copy();
    $loanId = add_loan($sessionId, $copyId, 'BORROWED', ['borrowed_at' => $when, 'issued_by' => $staffId, 'created_at' => $when]);
    set_copy($copyId, 'ON_LOAN', 'OUT');
    audit($staffId, 'CHECKOUT', 'loans', $loanId, $when);
    return $loanId;
}

/** A book that was borrowed and returned. */
function lend_and_return(int $sessionId, string $from, string $to, int $staffId, string $place = 'SHELF', string $condition = 'OK'): int
{
    $copyId = next_copy();
    $loanId = add_loan($sessionId, $copyId, 'RETURNED', [
        'borrowed_at' => $from, 'issued_by' => $staffId, 'returned_at' => $to, 'returned_via' => 'DESK',
        'received_by' => $staffId, 'return_condition' => $condition, 'created_at' => $from,
    ]);
    set_copy($copyId, $condition === 'OK' ? 'AVAILABLE' : 'REPAIR', $condition === 'OK' ? $place : 'REPAIR_SHELF');
    audit($staffId, 'CHECKOUT', 'loans', $loanId, $from);
    audit($staffId, 'RETURN', 'loans', $loanId, $to);
    return $loanId;
}

/** A book that was borrowed and became Lost. */
function lend_and_lose(int $sessionId, string $from, string $lostAt, int $staffId): int
{
    $copyId = next_copy();
    $loanId = add_loan($sessionId, $copyId, 'LOST', ['borrowed_at' => $from, 'issued_by' => $staffId, 'lost_at' => $lostAt, 'created_at' => $from]);
    set_copy($copyId, 'LOST', 'UNKNOWN');
    audit(null, 'MARK_LOST', 'loans', $loanId, $lostAt);
    return $loanId;
}

/** An online request. $place is where the copy physically is. */
function request_book(int $sessionId, int $userId, string $status, string $place, string $when, array $extra = []): int
{
    $copyId = next_copy();
    $loanId = add_loan($sessionId, $copyId, $status, $extra + ['channel' => 'ONLINE', 'requested_at' => $when, 'created_at' => $when]);

    // Only waiting requests hold the copy. Cancelled and expired ones leave it available where it is.
    set_copy($copyId, in_array($status, ['REQUESTED', 'ON_HOLD'], true) ? $status : 'AVAILABLE', $place);
    audit($userId, 'REQUEST', 'loans', $loanId, $when);
    return $loanId;
}

function penalize(int $userId, ?int $sessionId, ?int $loanId, string $type, string $reason, string $start, ?string $end, string $status = 'ACTIVE', array $extra = []): int
{
    $penaltyId = add('penalties', $extra + [
        'user_id' => $userId, 'session_id' => $sessionId, 'loan_id' => $loanId, 'type' => $type, 'status' => $status,
        'reason' => $reason, 'starts_at' => $start, 'ends_at' => $end, 'created_at' => $start,
    ]);
    notify($userId, 'PENALTY_ISSUED', 'Penalty issued', $reason, $start);
    return $penaltyId;
}

function add_membership(int $userId, int $planId, string $status, ?string $start, ?string $end, string $createdAt): int
{
    return add('memberships', ['user_id' => $userId, 'plan_id' => $planId, 'status' => $status, 'starts_at' => $start, 'ends_at' => $end, 'created_at' => $createdAt]);
}

function pay(int $userId, string $type, string $amount, string $method, string $status, string $when, array $extra): int
{
    $transactionId = add('transactions', $extra + [
        'user_id' => $userId, 'type' => $type, 'amount' => $amount, 'method' => $method, 'status' => $status,
        'paid_at' => in_array($status, ['PAID', 'VOIDED'], true) ? $when : null, 'created_at' => $when,
    ]);
    audit($extra['recorded_by'] ?? $userId, 'PAYMENT', 'transactions', $transactionId, $when);
    return $transactionId;
}

/** Stops the whole seed when a query finds rows that break a rule. */
function must_be_zero(string $rule, string $sql): void
{
    if ((int) value($sql) !== 0) {
        throw new RuntimeException("Mock data breaks a rule: $rule");
    }
}

// ---------------------------------------------------------------------------
// Checks before anything is written
// ---------------------------------------------------------------------------

try {
    $password = (string) (load_config()['seed_password'] ?? '');
    $minLength = (int) value("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key = 'password_min_length'");

    if (strlen($password) < max($minLength, 8)) {
        throw new RuntimeException("Set 'seed_password' (at least $minLength characters) in connection/config.php.");
    }

    foreach (['departments', 'employees', 'users', 'categories', 'books'] as $table) {
        if ((int) value("SELECT COUNT(*) FROM dbo.libsys_$table") > 0) {
            throw new RuntimeException("libsys_$table already has data. Nothing was added.");
        }
    }

    $catalog = json_decode((string) file_get_contents(__DIR__ . '/seed/books.json'), true, 512, JSON_THROW_ON_ERROR);

    // Any error undoes everything, and we never wait long for someone else's lock.
    db()->exec('SET XACT_ABORT ON; SET LOCK_TIMEOUT 10000;');
    db()->beginTransaction();

    // -----------------------------------------------------------------------
    // Employees and accounts
    // -----------------------------------------------------------------------
    $departments = [
        'PROD' => 'Production', 'RND' => 'R&D', 'QA' => 'Quality Assurance', 'HR' => 'HR',
        'IT' => 'IT', 'FIN' => 'Finance', 'LOG' => 'Logistics', 'SALES' => 'Sales & Marketing',
    ];
    $departmentIds = [];
    foreach ($departments as $code => $name) {
        $departmentIds[] = add('departments', ['code' => $code, 'name' => $name]);
    }

    // The first 3 are staff, the next 15 are members, the last 12 have no account (for sign-up demos).
    $names = [
        'Alex Admin', 'Lia Librarian', 'Sam Shelf',
        'Mark Reyes', 'Ana Cruz', 'Ben Santos', 'Carla Lim', 'Dino Garcia', 'Ella Ramos', 'Felix Tan', 'Gina Flores',
        'Hugo Castro', 'Iris Mendoza', 'Jon Navarro', 'Kaye Torres', 'Leo Aquino', 'Mia Salazar', 'Nico Valdez',
        'Olive Perez', 'Paolo Diaz', 'Queenie Uy', 'Rico Ocampo', 'Sara Dizon', 'Tomas Bautista', 'Una Villar', 'Vic Morales',
        'Wena Soriano', 'Xander Lopez', 'Yna Pascual', 'Zack Rivera',
    ];
    $employees = [];
    foreach ($names as $index => $name) {
        [$first, $last] = explode(' ', $name, 2);
        $employees[] = [
            'first' => $first, 'last' => $last,
            'id' => add('employees', [
                'employee_no' => sprintf('MOCK-%04d', $index + 1), 'first_name' => $first, 'last_name' => $last,
                'department_id' => $index === 0 ? $departmentIds[4] : $departmentIds[$index % count($departmentIds)],
                'is_active' => $index >= 27 ? 0 : 1,   // the last 3 are inactive
            ]),
        ];
    }

    $roleIds = $typeIds = [];
    foreach (['ADMIN', 'LIBRARIAN', 'SHELF_ASSISTANT', 'MEMBER'] as $name) {
        $roleIds[$name] = (int) value('SELECT role_id FROM dbo.libsys_roles WHERE name = ?', [$name]);
    }
    foreach (['EMPLOYEE', 'OUTSIDER'] as $name) {
        $typeIds[$name] = (int) value('SELECT member_type_id FROM dbo.libsys_member_types WHERE name = ?', [$name]);
    }
    $noticeVersion = value("SELECT setting_value FROM dbo.libsys_settings WHERE setting_key = 'privacy_notice_version'");
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $addUser = function (string $role, string $type, string $first, string $last, string $email, array $extra) use ($roleIds, $typeIds, $noticeVersion, $passwordHash): int {
        $createdAt = day(-420);
        return add('users', $extra + [
            'role_id' => $roleIds[$role], 'member_type_id' => $typeIds[$type], 'first_name' => $first, 'last_name' => $last, 'email' => $email,
            'password_hash' => $passwordHash, 'status' => 'ACTIVE', 'email_verified_at' => $createdAt,
            'privacy_consent_at' => $createdAt, 'privacy_notice_version' => $noticeVersion, 'created_at' => $createdAt,
        ]);
    };

    $admin = $addUser('ADMIN', 'EMPLOYEE', 'Alex', 'Admin', 'admin@example.com', ['employee_id' => $employees[0]['id'], 'identity_verified_at' => day(-420)]);
    $checked = ['identity_verified_at' => day(-419), 'identity_verified_by' => $admin];
    $librarian = $addUser('LIBRARIAN', 'EMPLOYEE', 'Lia', 'Librarian', 'librarian@example.com', ['employee_id' => $employees[1]['id']] + $checked);
    $assistant = $addUser('SHELF_ASSISTANT', 'EMPLOYEE', 'Sam', 'Shelf', 'shelf@example.com', ['employee_id' => $employees[2]['id']] + $checked);

    $e = [];   // employee members by first name
    foreach (array_slice($employees, 3, 15) as $person) {
        $extra = ['employee_id' => $person['id']];
        if ($person['first'] === 'Mia') {
            // Signed up, email not verified yet
            $extra += ['status' => 'PENDING', 'email_verified_at' => null];
        } elseif ($person['first'] !== 'Nico') {
            // Mia and Nico have not shown their company ID yet
            $extra += ['identity_verified_at' => day(-400), 'identity_verified_by' => $librarian];
        }
        $email = strtolower($person['first'] . '.' . $person['last']) . '@example.com';
        $e[$person['first']] = $addUser('MEMBER', 'EMPLOYEE', $person['first'], $person['last'], $email, $extra);
    }

    $o = [];   // outsiders by first name
    foreach (['Amy Stone', 'Bob Hill', 'Cora Lake', 'Dan Field', 'Eve Woods', 'Finn Rivers', 'Gail Brooks', 'Hank Forest'] as $index => $name) {
        [$first, $last] = explode(' ', $name);
        $o[$first] = $addUser('MEMBER', 'OUTSIDER', $first, $last, strtolower("$first.$last") . '@example.com', ['phone' => sprintf('0900-000-%04d', $index + 1)]);
    }

    // -----------------------------------------------------------------------
    // Catalog
    // -----------------------------------------------------------------------
    $locationId = add('locations', ['name' => 'Main library', 'building' => 'Building A', 'floor' => '1']);
    $categoryNames = ['BAKE' => 'Baking', 'PSTR' => 'Pastry and chocolate', 'COOK' => 'Cooking', 'BUSN' => 'Business', 'SAFE' => 'Food safety'];
    // Colours need database/003. SAFE is left without one, so the demo shows both cases.
    $categoryColors = ['BAKE' => 'AMBER', 'PSTR' => 'ROSE', 'COOK' => 'GREEN', 'BUSN' => 'BLUE', 'SAFE' => null];
    $shelfIds = $authorIds = [];
    $copiesByRound = [[], [], []];   // 1st, 2nd and 3rd copies of each title
    $copyShelf = [];
    $accession = 0;
    $bookIndex = 0;

    foreach ($catalog as $code => $books) {
        $categoryId = add('categories', ['code' => $code, 'name' => $categoryNames[$code], 'color' => $categoryColors[$code]]);
        $shelves = [];
        foreach ([[1, 20], [21, 40]] as $number => [$start, $end]) {
            $shelfCode = "$code-" . ($number + 1);
            $shelves[] = add('shelves', [
                'location_id' => $locationId, 'category_id' => $categoryId, 'code' => $shelfCode,
                'name' => "$code {$start}–{$end}", 'start_no' => $start, 'end_no' => $end,
            ]);
        }
        array_push($shelfIds, ...$shelves);
        $copyNo = 0;

        foreach ($books as $book) {
            $bookId = add('books', [
                'category_id' => $categoryId, 'title' => $book['title'], 'published_year' => $book['year'],
                'resource_type' => $book['type'] ?? 'BOOK', 'created_by' => $librarian, 'created_at' => day(-410),
            ]);
            foreach ($book['authors'] as $author) {
                $authorIds[$author] ??= add('authors', ['name' => $author]);
                add_row('book_authors', ['book_id' => $bookId, 'author_id' => $authorIds[$author]]);
            }

            // 1 to 3 copies per title
            for ($round = 0; $round <= $bookIndex % 3; $round++) {
                $copyNo++;
                $accession++;
                $shelfId = $shelves[$copyNo <= 20 ? 0 : 1];
                $copyId = add('book_copies', [
                    'book_id' => $bookId, 'shelf_id' => $shelfId, 'copy_no' => $copyNo, 'call_no' => "$code $copyNo",
                    'accession_no' => sprintf('LIB%06d', $accession), 'condition' => ['NEW', 'GOOD', 'FAIR'][$accession % 3],
                    'status' => 'AVAILABLE', 'place' => 'SHELF', 'listed_price' => (string) (450 + ($bookIndex * 35) % 900),
                    'acquired_at' => substr(day(-410), 0, 10), 'created_at' => day(-410),
                ]);
                $copiesByRound[$round][] = $copyId;
                $copyShelf[$copyId] = $shelfId;
            }
            $bookIndex++;
        }
    }

    // Mix the first copies across categories. 7 shares no factor with the 60 titles, so each is used once.
    // Copies next to each other are always different titles, so no member gets the same title twice.
    $mixed = [];
    foreach (array_keys($copiesByRound[0]) as $index) {
        $mixed[] = $copiesByRound[0][($index * 7) % count($copiesByRound[0])];
    }
    if (count(array_unique($mixed)) !== count($copiesByRound[0])) {
        throw new RuntimeException('The number of titles must not be a multiple of 7.');
    }
    $freeCopies = array_merge($mixed, $copiesByRound[1], $copiesByRound[2]);

    // -----------------------------------------------------------------------
    // Employee borrowings
    // -----------------------------------------------------------------------

    // Mark: the example in CLAUDE.md 5.10. Renewed, returned on time, 2 and 5 days late.
    $s = add_session($e['Mark'], day(-35), day(-35), due(-7), day(-2, '15:00:00'), 1);
    lend_and_return($s, day(-35), day(-7), $librarian);
    lend_and_return($s, day(-35), day(-5), $librarian);
    lend_and_return($s, day(-33), day(-2, '15:00:00'), $librarian, 'JUST_RETURNED');
    audit($e['Mark'], 'RENEW', 'borrow_sessions', $s, day(-23));
    penalize($e['Mark'], $s, null, 'STRIKE', 'Borrowing returned late', day(-2, '15:00:00'), null);
    penalize($e['Mark'], $s, null, 'SUSPENSION', 'Returned 5 days late', day(-2, '15:00:00'), day(3, '00:00:00'));

    // Ana: everything returned on time, so her hold moved to a new borrowing.
    $s = add_session($e['Ana'], day(-15), day(-15), due(-1), day(-1, '16:00:00'));
    lend_and_return($s, day(-15), day(-1, '16:00:00'), $librarian, 'JUST_RETURNED');
    lend_and_return($s, day(-15), day(-1, '16:00:00'), $librarian, 'JUST_RETURNED');
    $s = add_session($e['Ana'], day(-1, '16:00:00'), null, null);
    request_book($s, $e['Ana'], 'ON_HOLD', 'HOLD_SHELF', day(-3), ['ready_at' => day(-2), 'pickup_by' => substr(day(1), 0, 10)]);
    notify($e['Ana'], 'READY_FOR_PICKUP', 'Ready for pickup', 'Your book is ready at the desk until ' . substr(day(1), 0, 10) . '.', day(-2));

    // Ben: an ordinary open borrowing.
    $s = add_session($e['Ben'], day(-5), day(-5), due(9));
    lend($s, day(-5), $librarian);
    lend($s, day(-5), $librarian);

    // Carla: due soon.
    $s = add_session($e['Carla'], day(-13), day(-13), due(1));
    lend($s, day(-13), $librarian);
    notify($e['Carla'], 'DUE_SOON', 'Due soon', 'Your book is due on ' . substr(day(1), 0, 10) . '.', day(-1), "DUE_SOON:$s:" . substr(day(1), 0, 10));

    // Dino: overdue, 2 books.
    $s = add_session($e['Dino'], day(-17), day(-17), due(-3));
    lend($s, day(-17), $librarian);
    lend($s, day(-17), $librarian);
    notify($e['Dino'], 'OVERDUE', 'Overdue', 'Your books were due on ' . substr(day(-3), 0, 10) . '.', day(-2), "OVERDUE:$s:" . substr(day(-3), 0, 10));

    // Ella: waiting requests, one on its shelf and one on the Just returned shelf.
    $s = add_session($e['Ella'], day(-1, '17:00:00'), null, null);
    request_book($s, $e['Ella'], 'REQUESTED', 'SHELF', day(-1, '17:00:00'));
    request_book($s, $e['Ella'], 'REQUESTED', 'JUST_RETURNED', day(-1, '17:00:00'));

    // Felix: renewed and at his limit of 3.
    $s = add_session($e['Felix'], day(-16), day(-16), due(12), null, 1);
    for ($i = 0; $i < 3; $i++) {
        lend($s, day(-16), $librarian);
    }
    audit($e['Felix'], 'RENEW', 'borrow_sessions', $s, day(-4));

    // Gina: a Lost book, replacement still pending.
    $s = add_session($e['Gina'], day(-50), day(-50), due(-36), day(-6, '01:00:00'));
    $l = lend_and_lose($s, day(-50), day(-6, '01:00:00'), $librarian);
    penalize($e['Gina'], $s, null, 'STRIKE', 'A borrowed book became Lost', day(-6, '01:00:00'), null);
    penalize($e['Gina'], $s, null, 'SUSPENSION', 'A Lost book counts as 30 days late', day(-6, '01:00:00'), day(24, '00:00:00'));
    penalize($e['Gina'], $s, $l, 'REPLACEMENT', 'Replace the Lost book', day(-6, '01:00:00'), day(24, '00:00:00'));
    notify($e['Gina'], 'BOOK_LOST', 'Book marked lost', 'Replace it by ' . substr(day(24), 0, 10) . '.', day(-6, '01:00:00'), "BOOK_LOST:$l");

    // Hugo: 3 missed pickups, so online requests are paused.
    foreach ([-60, -30, -5] as $pickupDay) {
        $s = add_session($e['Hugo'], day($pickupDay - 4), null, null, day($pickupDay + 1, '01:00:00'));
        $l = request_book($s, $e['Hugo'], 'EXPIRED', 'SHELF', day($pickupDay - 4), ['ready_at' => day($pickupDay - 3), 'pickup_by' => substr(day($pickupDay), 0, 10)]);
        audit(null, 'EXPIRE', 'loans', $l, day($pickupDay + 1, '01:00:00'));
        notify($e['Hugo'], 'MISSED_PICKUP', 'Missed pickup', 'You did not pick up your request.', day($pickupDay + 1, '01:00:00'), "MISSED_PICKUP:{$e['Hugo']}:" . substr(day($pickupDay), 0, 10));
    }
    penalize($e['Hugo'], null, null, 'REQUEST_PAUSE', '3 missed pickups', day(-4, '01:00:00'), day(26, '00:00:00'));

    // Iris: a waived strike, and an unusable book that she already replaced.
    $s = add_session($e['Iris'], day(-70), day(-70), due(-56), day(-55));
    lend_and_return($s, day(-70), day(-55), $librarian);
    $waiver = ['resolved_by' => $admin, 'resolved_at' => day(-54), 'resolution_note' => 'Desk was closed by mistake'];
    $strike = penalize($e['Iris'], $s, null, 'STRIKE', 'Borrowing returned late', day(-55), null, 'WAIVED', $waiver);
    penalize($e['Iris'], $s, null, 'SUSPENSION', 'Returned 1 day late', day(-55), day(-54, '00:00:00'), 'WAIVED', $waiver);
    audit($admin, 'WAIVE', 'penalties', $strike, day(-54));
    $s = add_session($e['Iris'], day(-30), day(-30), due(-16), day(-20));
    $l = lend_and_return($s, day(-30), day(-20), $librarian, 'SHELF', 'UNUSABLE');
    penalize($e['Iris'], $s, $l, 'REPLACEMENT', 'Replace the unusable book', day(-20), day(10, '00:00:00'), 'RESOLVED', ['issued_by' => $librarian, 'resolved_by' => $librarian, 'resolved_at' => day(-10), 'resolution_note' => 'Replacement received']);

    // Jon: not replaced in time, referred to HR.
    $s = add_session($e['Jon'], day(-89), day(-89), due(-75), day(-45, '01:00:00'));
    $l = lend_and_lose($s, day(-89), day(-45, '01:00:00'), $librarian);
    penalize($e['Jon'], $s, null, 'STRIKE', 'A borrowed book became Lost', day(-45, '01:00:00'), null);
    penalize($e['Jon'], $s, null, 'SUSPENSION', 'A Lost book counts as 30 days late', day(-45, '01:00:00'), day(-15, '00:00:00'), 'RESOLVED', ['resolved_at' => day(-15, '01:00:00')]);
    penalize($e['Jon'], $s, $l, 'REPLACEMENT', 'Replace the Lost book', day(-45, '01:00:00'), day(-15, '00:00:00'));
    penalize($e['Jon'], $s, $l, 'HR_REFERRAL', 'Not replaced in 30 days', day(-14, '01:00:00'), null);

    // Kaye: an old loan, and a cancelled hold that is still on the hold shelf.
    $s = add_session($e['Kaye'], day(-45), day(-45), due(-31), day(-35));
    lend_and_return($s, day(-45), day(-35), $librarian);
    $s = add_session($e['Kaye'], day(-2), null, null, day(-1, '15:00:00'));
    $l = request_book($s, $e['Kaye'], 'CANCELLED', 'HOLD_SHELF', day(-2), ['ready_at' => day(-1, '13:00:00'), 'pickup_by' => substr(day(2), 0, 10), 'cancelled_at' => day(-1, '15:00:00')]);
    audit($e['Kaye'], 'CANCEL', 'loans', $l, day(-1, '15:00:00'));

    // Leo: one requested book was not found, the other is on hold.
    $s = add_session($e['Leo'], day(-2, '17:00:00'), null, null);
    $l = request_book($s, $e['Leo'], 'DECLINED', 'SHELF', day(-2, '17:00:00'), ['decline_reason' => 'Not found, and no other copy is available']);
    set_copy((int) value('SELECT copy_id FROM dbo.libsys_loans WHERE loan_id = ?', [$l]), 'MISSING', 'UNKNOWN', day(-1, '08:15:00'));
    audit($assistant, 'MARK_MISSING', 'loans', $l, day(-1, '08:15:00'));
    request_book($s, $e['Leo'], 'ON_HOLD', 'HOLD_SHELF', day(-2, '17:00:00'), ['ready_at' => day(-1, '08:30:00'), 'pickup_by' => substr(day(2), 0, 10)]);
    notify($e['Leo'], 'REQUEST_DECLINED', 'Request declined', 'One of your books could not be found.', day(-1, '08:15:00'));

    // Nico: not ID-checked yet. Requested a book that is still on the hold shelf.
    $s = add_session($e['Nico'], day(-1, '18:00:00'), null, null);
    request_book($s, $e['Nico'], 'REQUESTED', 'HOLD_SHELF', day(-1, '18:00:00'));

    // The librarian borrows too. The shelf assistant does the checkout, never the librarian.
    $s = add_session($librarian, day(-3), day(-3), due(11));
    lend($s, day(-3), $assistant);

    // -----------------------------------------------------------------------
    // Outsiders: memberships, payments and borrowings
    // -----------------------------------------------------------------------
    $plan = [];
    foreach ([1 => 'month', 12 => 'year'] as $months => $key) {
        $plan[$key] = (int) value('SELECT plan_id FROM dbo.libsys_membership_plans WHERE months = ?', [$months]);
        $price[$key] = (string) value('SELECT price FROM dbo.libsys_membership_plans WHERE months = ?', [$months]);
    }
    $cash = ['recorded_by' => $librarian];

    // Amy: active, paid in cash, at her limit of 2.
    $m = add_membership($o['Amy'], $plan['month'], 'ACTIVE', day(-10), day(20), day(-10));
    pay($o['Amy'], 'NEW_MEMBERSHIP', $price['month'], 'CASH', 'PAID', day(-10), ['membership_id' => $m] + $cash);
    $s = add_session($o['Amy'], day(-4), day(-4), due(10));
    lend($s, day(-4), $librarian);
    lend($s, day(-4), $librarian);

    // Bob: paid online, then renewed early. The renewal starts when the first one ends.
    $m = add_membership($o['Bob'], $plan['year'], 'ACTIVE', day(-350), day(15), day(-350));
    pay($o['Bob'], 'NEW_MEMBERSHIP', $price['year'], 'ONLINE', 'PAID', day(-350), ['membership_id' => $m, 'provider_ref' => 'cs_test_mock_0001']);
    $m = add_membership($o['Bob'], $plan['year'], 'ACTIVE', day(15), day(380), day(-5));
    pay($o['Bob'], 'RENEWAL', $price['year'], 'CASH', 'PAID', day(-5), ['membership_id' => $m] + $cash);

    // Cora: expired.
    $m = add_membership($o['Cora'], $plan['month'], 'EXPIRED', day(-60), day(-30), day(-60));
    pay($o['Cora'], 'NEW_MEMBERSHIP', $price['month'], 'CASH', 'PAID', day(-60), ['membership_id' => $m] + $cash);
    $s = add_session($o['Cora'], day(-50), day(-50), due(-36), day(-40));
    lend_and_return($s, day(-50), day(-40), $librarian);

    // Dan: 3 strikes, so a 90-day suspension. The strikes are resolved and counting starts over.
    $m = add_membership($o['Dan'], $plan['year'], 'ACTIVE', day(-200), day(165), day(-200));
    pay($o['Dan'], 'NEW_MEMBERSHIP', $price['year'], 'ONLINE', 'PAID', day(-200), ['membership_id' => $m, 'provider_ref' => 'cs_test_mock_0002']);
    foreach ([[-110, -96, -93], [-80, -66, -64], [-40, -26, -20]] as $index => [$from, $dueDay, $back]) {
        $s = add_session($o['Dan'], day($from), day($from), due($dueDay), day($back));
        lend_and_return($s, day($from), day($back), $librarian);
        penalize($o['Dan'], $s, null, 'STRIKE', 'Borrowing returned late', day($back), null, 'RESOLVED', ['resolved_at' => day(-20), 'resolution_note' => 'Counted in the 90-day suspension']);
        if ($index < 2) {
            $late = $back - $dueDay;
            penalize($o['Dan'], $s, null, 'SUSPENSION', "Returned $late days late", day($back), day($back + $late, '00:00:00'), 'RESOLVED', ['resolved_at' => day($back + $late, '01:00:00')]);
        } else {
            penalize($o['Dan'], $s, null, 'SUSPENSION', '3 strikes within 180 days', day($back), day($back + 90, '00:00:00'));
        }
    }

    // Eve: started an online payment 2 hours ago and closed the page.
    $twoHoursAgo = date('Y-m-d H:i:s', strtotime('-2 hours'));
    $m = add_membership($o['Eve'], $plan['month'], 'PENDING', null, null, $twoHoursAgo);
    pay($o['Eve'], 'NEW_MEMBERSHIP', $price['month'], 'ONLINE', 'PENDING', $twoHoursAgo, ['membership_id' => $m, 'provider_ref' => 'cs_test_mock_0003']);

    // Finn: the online payment failed.
    $m = add_membership($o['Finn'], $plan['year'], 'CANCELLED', null, null, day(-8));
    pay($o['Finn'], 'NEW_MEMBERSHIP', $price['year'], 'ONLINE', 'FAILED', day(-8), ['membership_id' => $m, 'provider_ref' => 'cs_test_mock_0004']);

    // Gail: a Lost book not replaced, so the membership was cancelled. She can't rejoin until it is settled.
    $m = add_membership($o['Gail'], $plan['year'], 'CANCELLED', day(-200), day(165), day(-200));
    pay($o['Gail'], 'NEW_MEMBERSHIP', $price['year'], 'CASH', 'PAID', day(-200), ['membership_id' => $m] + $cash);
    $s = add_session($o['Gail'], day(-79), day(-79), due(-65), day(-35, '01:00:00'));
    $l = lend_and_lose($s, day(-79), day(-35, '01:00:00'), $librarian);
    penalize($o['Gail'], $s, null, 'STRIKE', 'A borrowed book became Lost', day(-35, '01:00:00'), null);
    penalize($o['Gail'], $s, null, 'SUSPENSION', 'A Lost book counts as 30 days late', day(-35, '01:00:00'), day(-5, '00:00:00'), 'RESOLVED', ['resolved_at' => day(-5, '01:00:00')]);
    penalize($o['Gail'], $s, $l, 'REPLACEMENT', 'Replace the Lost book', day(-35, '01:00:00'), day(-5, '00:00:00'));
    penalize($o['Gail'], $s, $l, 'MEMBERSHIP_CANCELLED', 'Not replaced in 30 days', day(-4, '01:00:00'), null);

    // Hank: paid twice by mistake (one voided), and paid for a Lost book.
    $m = add_membership($o['Hank'], $plan['year'], 'ACTIVE', day(-120), day(245), day(-120));
    pay($o['Hank'], 'NEW_MEMBERSHIP', $price['year'], 'CASH', 'PAID', day(-120), ['membership_id' => $m] + $cash);
    $m = add_membership($o['Hank'], $plan['year'], 'CANCELLED', null, null, day(-120));
    $t = pay($o['Hank'], 'NEW_MEMBERSHIP', $price['year'], 'CASH', 'VOIDED', day(-120, '09:05:00'), ['membership_id' => $m, 'void_reason' => 'Recorded twice', 'voided_by' => $admin, 'voided_at' => day(-120, '10:00:00')] + $cash);
    audit($admin, 'VOID', 'transactions', $t, day(-120, '10:00:00'));
    $s = add_session($o['Hank'], day(-84), day(-84), due(-70), day(-40, '01:00:00'));
    $l = lend_and_lose($s, day(-84), day(-40, '01:00:00'), $librarian);
    penalize($o['Hank'], $s, null, 'STRIKE', 'A borrowed book became Lost', day(-40, '01:00:00'), null);
    penalize($o['Hank'], $s, null, 'SUSPENSION', 'A Lost book counts as 30 days late', day(-40, '01:00:00'), day(-10, '00:00:00'), 'RESOLVED', ['resolved_at' => day(-10, '01:00:00')]);
    penalize($o['Hank'], $s, $l, 'REPLACEMENT', 'Replace the Lost book', day(-40, '01:00:00'), day(-10, '00:00:00'), 'RESOLVED', ['resolved_by' => $librarian, 'resolved_at' => day(-30), 'resolution_note' => 'Paid the listed price']);
    $bookPrice = (string) value('SELECT c.listed_price FROM dbo.libsys_book_copies c JOIN dbo.libsys_loans l ON l.copy_id = c.copy_id WHERE l.loan_id = ?', [$l]);
    pay($o['Hank'], 'LOST_BOOK', $bookPrice, 'CASH', 'PAID', day(-30), ['loan_id' => $l] + $cash);

    // -----------------------------------------------------------------------
    // Floor work
    // -----------------------------------------------------------------------
    $notFound = next_copy();
    set_copy($notFound, 'MISSING', 'UNKNOWN', day(-5, '07:10:00'));
    audit($assistant, 'MARK_MISSING', 'book_copies', $notFound, day(-5, '07:10:00'));
    $problems = [
        -5 => [$notFound, 'NOT_FOUND', 'Gap on the shelf'],
        -3 => [next_copy(), 'RECOVERED', 'Was on the Just returned list, found on its shelf'],
        -2 => [next_copy(), 'MISPLACED', 'Found on another shelf'],
    ];

    // Every shelf, for the last 5 days, before opening
    for ($d = -5; $d <= -1; $d++) {
        foreach ($shelfIds as $shelfId) {
            $problem = isset($problems[$d]) && $copyShelf[$problems[$d][0]] === $shelfId ? $problems[$d] : null;
            $result = $problem[1] ?? null;
            $checkId = add('shelf_checks', [
                'shelf_id' => $shelfId, 'checked_by' => $assistant, 'started_at' => day($d, '07:05:00'), 'finished_at' => day($d, '07:15:00'), 'status' => 'DONE',
                'not_found_count' => (int) ($result === 'NOT_FOUND'), 'misplaced_count' => (int) ($result === 'MISPLACED'),
                'recovered_count' => (int) ($result === 'RECOVERED'), 'created_at' => day($d, '07:05:00'),
            ]);
            if ($problem) {
                add_row('shelf_check_items', ['check_id' => $checkId, 'copy_id' => $problem[0], 'result' => $result, 'note' => $problem[2], 'created_at' => day($d, '07:10:00')]);
            }
            audit($assistant, 'SHELF_CHECK', 'shelf_checks', $checkId, day($d, '07:15:00'));
        }
    }

    // Books read inside, 3 a day for 3 weeks. Uses only copies that were never lent.
    foreach (range(-21, -1) as $d) {
        for ($i = 0; $i < 3; $i++) {
            $copyId = $freeCopies[(($d + 21) * 3 + $i * 5) % count($freeCopies)];
            add_row('in_library_uses', ['copy_id' => $copyId, 'recorded_by' => $assistant, 'recorded_at' => day($d, '13:10:00'), 'created_at' => day($d, '13:10:00')]);
        }
        audit($assistant, 'SWEEP', 'in_library_uses', null, day($d, '13:15:00'));
    }

    audit($admin, 'LOGIN', 'auth', $admin, day(-1, '08:00:00'));
    audit($admin, 'LOGOUT', 'auth', $admin, day(-1, '17:00:00'));
    audit(null, 'LOGIN_FAILED', 'auth', null, day(-1, '08:01:00'));

    // -----------------------------------------------------------------------
    // The mock data must follow our own rules, or nothing is saved
    // -----------------------------------------------------------------------
    $waiting = "('REQUESTED','ON_HOLD','BORROWED')";
    must_be_zero('a copy and its loan must agree', "SELECT COUNT(*) FROM dbo.libsys_loans l JOIN dbo.libsys_book_copies c ON c.copy_id = l.copy_id
        WHERE l.status IN $waiting AND c.status <> CASE l.status WHEN 'BORROWED' THEN 'ON_LOAN' ELSE l.status END");
    must_be_zero('a reserved or lent copy needs a loan', "SELECT COUNT(*) FROM dbo.libsys_book_copies c WHERE c.status IN ('REQUESTED','ON_HOLD','ON_LOAN')
        AND NOT EXISTS (SELECT 1 FROM dbo.libsys_loans l WHERE l.copy_id = c.copy_id AND l.status IN $waiting)");
    must_be_zero('an open borrowing has a book out or waiting', "SELECT COUNT(*) FROM dbo.libsys_borrow_sessions s WHERE s.status = 'OPEN'
        AND NOT EXISTS (SELECT 1 FROM dbo.libsys_loans l WHERE l.session_id = s.session_id AND l.status IN $waiting)");
    must_be_zero('a closed borrowing has nothing out or waiting', "SELECT COUNT(*) FROM dbo.libsys_borrow_sessions s WHERE s.status = 'CLOSED'
        AND EXISTS (SELECT 1 FROM dbo.libsys_loans l WHERE l.session_id = s.session_id AND l.status IN $waiting)");
    must_be_zero('book limit', "SELECT COUNT(*) FROM (SELECT s.user_id, t.max_books FROM dbo.libsys_borrow_sessions s
        JOIN dbo.libsys_loans l ON l.session_id = s.session_id AND l.status IN $waiting
        JOIN dbo.libsys_users u ON u.user_id = s.user_id JOIN dbo.libsys_member_types t ON t.member_type_id = u.member_type_id
        GROUP BY s.user_id, t.max_books HAVING COUNT(*) > t.max_books) x");
    must_be_zero('one copy of a title per borrowing', "SELECT COUNT(*) FROM (SELECT l.session_id, c.book_id FROM dbo.libsys_loans l
        JOIN dbo.libsys_book_copies c ON c.copy_id = l.copy_id GROUP BY l.session_id, c.book_id HAVING COUNT(*) > 1) x");
    must_be_zero('nobody serves themselves', "SELECT COUNT(*) FROM dbo.libsys_loans l JOIN dbo.libsys_borrow_sessions s ON s.session_id = l.session_id
        WHERE l.issued_by = s.user_id OR l.received_by = s.user_id");
    must_be_zero('a copy is on the shelf its number belongs to', 'SELECT COUNT(*) FROM dbo.libsys_book_copies c JOIN dbo.libsys_shelves s ON s.shelf_id = c.shelf_id
        JOIN dbo.libsys_books b ON b.book_id = c.book_id WHERE c.copy_no NOT BETWEEN s.start_no AND s.end_no OR b.category_id <> s.category_id');
    must_be_zero('nothing borrowed by someone who may not borrow', "SELECT COUNT(*) FROM dbo.libsys_borrow_sessions s
        JOIN dbo.libsys_penalties p ON p.user_id = s.user_id AND p.status = 'ACTIVE' AND p.type IN ('SUSPENSION','REPLACEMENT','HR_REFERRAL')
        WHERE s.status = 'OPEN'");

    $pairs = (int) value('SELECT COUNT(*) FROM (SELECT DISTINCT status, place FROM dbo.libsys_book_copies) x');
    $statuses = (int) value('SELECT COUNT(*) FROM (SELECT DISTINCT status FROM dbo.libsys_loans) x');
    if ($pairs !== 11 || $statuses !== 8) {
        throw new RuntimeException("Mock data is incomplete: $pairs of 11 copy status and place pairs, $statuses of 8 loan statuses.");
    }

    db()->commit();
} catch (Throwable $error) {
    // Nothing is saved unless commit() was reached.
    try {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    } catch (Throwable) {
        // The server already rolled back (XACT_ABORT), or there is no connection.
    }
    fwrite(STDERR, 'FAILED, nothing was added: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

echo 'Mock data added:', PHP_EOL;
foreach (['employees', 'users', 'books', 'book_copies', 'borrow_sessions', 'loans', 'penalties', 'memberships', 'transactions', 'notifications', 'shelf_checks', 'in_library_uses', 'audit_logs'] as $table) {
    echo '  ', str_pad($table, 16), value("SELECT COUNT(*) FROM dbo.libsys_$table"), PHP_EOL;
}
echo 'Log in with admin@example.com, librarian@example.com or shelf@example.com and your seed_password.', PHP_EOL;

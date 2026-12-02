<?php
// Floor work: sweeps, reshelving runs and shelf checks (CLAUDE.md 5.5 to 5.7).

require_once __DIR__ . '/requests.php';

// ---------------------------------------------------------------------------
// Sweeps
// ---------------------------------------------------------------------------

/** What a scan means in a sweep: ['detail' => where it goes, 'loan' => row or null, 'owed' => row or null] or ['refuse' => why]. */
function sweep_scan(array $staff, array $copy): array
{
    if ($copy['deleted_at'] !== null || $copy['status'] === 'REPAIR') {
        return ['refuse' => 'Put it on the repair shelf.'];
    }

    $loan = active_loan($copy['copy_id']);
    $owed = $copy['status'] === 'LOST' ? owed_replacement($copy['copy_id']) : null;

    if (($copy['status'] === 'ON_LOAN' && is_own_account($staff, $loan['user_id'])) || ($owed !== null && is_own_account($staff, $owed['user_id']))) {
        return ['refuse' => 'This is your own loan. Another staff member must do it.'];
    }

    return ['loan' => $loan, 'owed' => $owed, 'detail' => match ($copy['status']) {
        'AVAILABLE' => 'Read inside: Just returned shelf',
        'ON_LOAN' => 'On loan: checked in as found, Just returned shelf',
        'REQUESTED' => 'Requested: hold shelf',
        'ON_HOLD' => 'On hold: back to the hold shelf',
        'MISSING' => 'Was missing: found, Just returned shelf',
        default => 'Was lost: found, Just returned shelf',
    }];
}

/** Inside use is counted per book, never per person. */
function count_inside_use(array $staff, int $copyId): void
{
    db()->prepare('INSERT INTO dbo.libsys_in_library_uses (copy_id, recorded_by) VALUES (?, ?)')->execute([$copyId, $staff['user_id']]);
}

/** Returns ['error'] or ['receipts']. */
function sweep(array $staff, array $copyIds): array
{
    if (!$copyIds || count($copyIds) > MAX_SCANS) {
        return ['error' => 'Scan a book first.'];
    }

    $copyIds = array_unique($copyIds);
    sort($copyIds);
    $tellHr = [];

    $result = in_transaction(function () use ($staff, $copyIds, &$tellHr): array {
        // Lock everyone involved before the copies, lower id first.
        $locked = [];
        foreach ($copyIds as $copyId) {
            $locked[] = active_loan($copyId)['user_id'] ?? null;
            $locked[] = owed_replacement($copyId)['user_id'] ?? null;
        }
        $locked = array_unique(array_filter($locked));
        sort($locked);
        foreach ($locked as $userId) {
            load_member('u.user_id', $userId, lock: true);
        }

        $plan = [];
        foreach ($copyIds as $copyId) {
            $copy = find_copy($copyId, lock: true);
            $scan = $copy === null ? ['refuse' => 'A copy no longer exists.'] : sweep_scan($staff, $copy);
            if (isset($scan['refuse'])) {
                return ['error' => ($copy === null ? '' : "{$copy['call_no']}: ") . $scan['refuse']];
            }
            foreach ([$scan['loan'], $scan['owed']] as $row) {
                if ($row !== null && !in_array($row['user_id'], $locked, true)) {
                    return ['error' => "{$copy['call_no']}: it just changed. Scan it again."];
                }
            }
            $plan[] = ['copy' => $copy] + $scan;
        }

        return do_sweep($staff, $plan, $tellHr);
    });

    email_notifications($result['messages'] ?? []);
    unset($result['messages']);
    foreach ($tellHr as $loanId) {
        email_hr($loanId, 'closed');
    }

    return $result;
}

/** Saves a checked and locked sweep. */
function do_sweep(array $staff, array $plan, array &$tellHr): array
{
    $toJustReturned = $toHold = $ready = $found = $messages = [];
    $uses = 0;

    foreach ($plan as ['copy' => $copy, 'loan' => $loan, 'owed' => $owed]) {
        $name = "{$copy['title']} ({$copy['call_no']})";

        switch ($copy['status']) {
            case 'AVAILABLE':
                db()->prepare("UPDATE dbo.libsys_book_copies SET place = 'JUST_RETURNED', reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?")->execute([$copy['copy_id']]);
                count_inside_use($staff, $copy['copy_id']);
                $uses++;
                $toJustReturned[] = $name;
                break;
            case 'MISSING':
                mark_found($staff, $copy, null);
                count_inside_use($staff, $copy['copy_id']);   // someone was reading it
                $uses++;
                $toJustReturned[] = "$name, was missing";
                break;
            case 'LOST':
                if (mark_found($staff, $copy, $owed)) {
                    $tellHr[] = $owed['loan_id'];
                }
                $toJustReturned[] = "$name, was lost";
                break;
            case 'ON_LOAN':
                $line = return_one($staff, ['copy' => $copy, 'loan' => $loan, 'condition' => 'OK'], 'FOUND');
                $found[$loan['user_id']][] = ['line' => $line, 'name' => $name, 'session_id' => $loan['session_id']];
                $toJustReturned[] = "$line, checked in for {$loan['first_name']} {$loan['last_name']}";
                break;
            case 'REQUESTED':
                hold_one($loan['loan_id'], $copy['copy_id']);
                $ready[$loan['user_id']][] = $name;
                $toHold[] = $name;
                break;
            default:
                $toHold[] = "$name, already on hold";
        }
    }

    foreach ($found as $userId => $items) {
        $messages[] = add_notification(
            $userId, 'FOUND_ON_FLOOR', 'We found your book',
            "We found this in the library and checked it in:\n" . implode("\n", array_column($items, 'line')) . "\n\nNext time, please bring it to the desk."
        );
        foreach (array_unique(array_column($items, 'session_id')) as $sessionId) {
            array_push($messages, ...close_if_done($sessionId, $userId));
        }
        array_push($messages, ...cancel_if_blocked($userId));
    }
    array_push($messages, ...tell_ready($ready));

    audit_log($staff['user_id'], 'SWEEP', 'book_copies', null, null, ['scanned' => count($plan), 'read_inside' => $uses, 'checked_in' => count($found)]);

    $receipts = [];
    if ($toHold) {
        $receipts[] = ['title' => 'Hold shelf', 'name' => count($toHold) . ' to put there', 'lines' => $toHold, 'note' => ''];
    }
    if ($toJustReturned) {
        $receipts[] = ['title' => 'Just returned shelf', 'name' => count($toJustReturned) . ' to put there', 'lines' => $toJustReturned, 'note' => ''];
    }

    return ['receipts' => $receipts, 'messages' => $messages];
}

// ---------------------------------------------------------------------------
// Reshelving runs
// ---------------------------------------------------------------------------

/** Everything on the Just returned shelf, by call number. */
function reshelve_list(): array
{
    return rows_of(
        "SELECT c.copy_id, c.call_no, c.status, c.reshelve_skips, b.title, b.category_id, s.code AS shelf
         FROM dbo.libsys_book_copies AS c
         JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         JOIN dbo.libsys_categories AS g ON g.category_id = b.category_id
         JOIN dbo.libsys_shelves AS s ON s.shelf_id = c.shelf_id
         WHERE c.place = 'JUST_RETURNED' AND c.deleted_at IS NULL
         ORDER BY g.code, c.copy_no"
    );
}

/**
 * The end-of-day run. $shown are the copies on the checklist, $ticked the ones put on their shelf.
 * A copy left unticked wasn't on the Just returned shelf: it is marked MISSING (CLAUDE.md 5.6).
 * A copy that was requested, lent or moved meanwhile is left alone. Returns ['errors'] or ['summary'].
 */
function finish_reshelving(array $staff, array $shown, array $ticked): array
{
    if (!$shown) {
        return ['errors' => ['' => 'There is nothing to put away.']];
    }

    $shown = array_unique($shown);
    sort($shown);

    return in_transaction(function () use ($staff, $shown, $ticked): array {
        $done = 0;
        $missing = [];

        foreach ($shown as $copyId) {
            $copy = find_copy($copyId, lock: true);
            if ($copy === null || $copy['deleted_at'] !== null || $copy['place'] !== 'JUST_RETURNED' || $copy['status'] !== 'AVAILABLE') {
                continue;
            }
            if (in_array($copyId, $ticked, true)) {
                db()->prepare("UPDATE dbo.libsys_book_copies SET place = 'SHELF', reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?")->execute([$copyId]);
                $done++;
                continue;
            }

            db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'MISSING', place = 'UNKNOWN', missing_since = GETDATE(), reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?")
                ->execute([$copyId]);
            audit_log($staff['user_id'], 'MARK_MISSING', 'book_copies', $copyId, ['status' => 'AVAILABLE', 'place' => 'JUST_RETURNED'], ['status' => 'MISSING', 'reason' => 'not on the Just returned shelf at reshelving']);
            $missing[] = [
                'call_no' => $copy['call_no'],
                'title' => $copy['title'],
                'shelf' => $copy['shelf'],
                'last' => row_of(
                    "SELECT TOP 1 u.first_name + ' ' + u.last_name AS who, l.returned_at FROM dbo.libsys_loans AS l
                     JOIN dbo.libsys_borrow_sessions AS s ON s.session_id = l.session_id JOIN dbo.libsys_users AS u ON u.user_id = s.user_id
                     WHERE l.copy_id = ? AND l.returned_at IS NOT NULL ORDER BY l.returned_at DESC",
                    [$copyId]
                ),
            ];
        }

        audit_log($staff['user_id'], 'RESHELVE_RUN', 'book_copies', null, null, ['reshelved' => $done, 'missing' => count($missing)]);

        return ['summary' => ['present' => $done, 'total' => $done + count($missing), 'missing' => $missing, 'at' => date('M j, g:i A')]];
    });
}

// ---------------------------------------------------------------------------
// Shelf checks
// ---------------------------------------------------------------------------

/** Shelves with today's check: null (not yet), IN_PROGRESS or DONE. */
function shelves_today(): array
{
    return rows_of(
        "SELECT s.shelf_id, s.code, g.code + ' ' + CAST(s.start_no AS VARCHAR(10)) + N'–' + CAST(s.end_no AS VARCHAR(10)) AS sign, k.check_id, k.status,
                (SELECT COUNT(*) FROM dbo.libsys_book_copies AS c WHERE c.shelf_id = s.shelf_id AND c.deleted_at IS NULL AND c.reshelve_skips >= CAST(? AS INT)) AS flagged
         FROM dbo.libsys_shelves AS s
         JOIN dbo.libsys_categories AS g ON g.category_id = s.category_id
         OUTER APPLY (SELECT TOP 1 check_id, status FROM dbo.libsys_shelf_checks
                      WHERE shelf_id = s.shelf_id AND started_at >= CAST(GETDATE() AS DATE) ORDER BY check_id DESC) AS k
         WHERE s.deleted_at IS NULL
         ORDER BY CASE k.status WHEN 'DONE' THEN 1 ELSE 0 END, g.code, s.start_no",
        [setting_int('reshelve_skip_limit')]
    );
}

/** Starts today's check of a shelf, or continues the open one. Returns its id, or null if the shelf is gone. */
function start_check(array $staff, int $shelfId): ?int
{
    return in_transaction(function () use ($staff, $shelfId): ?int {
        if (row_of('SELECT shelf_id FROM dbo.libsys_shelves WITH (UPDLOCK, HOLDLOCK) WHERE shelf_id = ? AND deleted_at IS NULL', [$shelfId]) === null) {
            return null;
        }

        $open = row_of("SELECT TOP 1 check_id FROM dbo.libsys_shelf_checks WHERE shelf_id = ? AND status = 'IN_PROGRESS' AND started_at >= CAST(GETDATE() AS DATE)", [$shelfId]);

        return $open['check_id']
            ?? row_of('INSERT INTO dbo.libsys_shelf_checks (shelf_id, checked_by) OUTPUT INSERTED.check_id VALUES (?, ?)', [$shelfId, $staff['user_id']])['check_id'];
    });
}

function find_check(int $checkId): ?array
{
    return row_of(
        "SELECT k.check_id, k.shelf_id, k.status, s.code, s.start_no, s.end_no, s.category_id, g.code AS category
         FROM dbo.libsys_shelf_checks AS k
         JOIN dbo.libsys_shelves AS s ON s.shelf_id = k.shelf_id
         JOIN dbo.libsys_categories AS g ON g.category_id = s.category_id
         WHERE k.check_id = ?",
        [$checkId]
    );
}

/** The copies of a shelf, in order. Those whose place isn't SHELF are the out list. */
function shelf_copies(int $shelfId): array
{
    return rows_of(
        'SELECT c.copy_id, c.call_no, c.status, c.place, c.reshelve_skips, b.title
         FROM dbo.libsys_book_copies AS c JOIN dbo.libsys_books AS b ON b.book_id = c.book_id
         WHERE c.shelf_id = ? AND c.deleted_at IS NULL ORDER BY c.copy_no',
        [$shelfId]
    );
}

function check_items(int $checkId): array
{
    return rows_of(
        'SELECT i.result, i.note, c.call_no FROM dbo.libsys_shelf_check_items AS i JOIN dbo.libsys_book_copies AS c ON c.copy_id = i.copy_id
         WHERE i.check_id = ? ORDER BY i.item_id',
        [$checkId]
    );
}

function add_check_item(int $checkId, int $copyId, string $result, string $note): void
{
    db()->prepare('INSERT INTO dbo.libsys_shelf_check_items (check_id, copy_id, result, note) VALUES (?, ?, ?, ?)')->execute([$checkId, $copyId, $result, $note]);
}

/** Runs $change in a check that is still open. Returns ['error'] or ['note']. */
function change_check(int $checkId, callable $change): array
{
    return in_transaction(function () use ($checkId, $change): array {
        $open = row_of("SELECT check_id FROM dbo.libsys_shelf_checks WITH (UPDLOCK, HOLDLOCK) WHERE check_id = ? AND status = 'IN_PROGRESS'", [$checkId]);

        return $open === null ? ['error' => 'This check is finished.'] : $change(find_check($checkId));
    });
}

/** A gap that isn't on the out list: the copy is missing. */
function check_gap(array $staff, int $checkId, int $copyId): array
{
    // A requested copy belongs to a member, who is locked first inside request_not_found().
    $loan = active_loan($copyId);
    if ($loan !== null && $loan['status'] === 'REQUESTED') {
        $check = find_check($checkId);
        if ($check === null || $check['status'] !== 'IN_PROGRESS' || (find_copy($copyId)['place'] ?? '') !== 'SHELF') {
            return ['error' => 'This copy is not expected on the shelf.'];
        }
        $result = request_not_found($staff, $loan['loan_id']);
        if (!isset($result['error'])) {
            add_check_item($checkId, $copyId, 'NOT_FOUND', 'Gap, was requested');
        }

        return $result;
    }

    return change_check($checkId, function (array $check) use ($staff, $copyId): array {
        $copy = find_copy($copyId, lock: true);
        if ($copy === null || $copy['deleted_at'] !== null || $copy['status'] !== 'AVAILABLE' || $copy['place'] !== 'SHELF' || !in_array($copyId, array_column(shelf_copies($check['shelf_id']), 'copy_id'), true)) {
            return ['error' => 'This copy is not expected on this shelf.'];
        }

        db()->prepare("UPDATE dbo.libsys_book_copies SET status = 'MISSING', place = 'UNKNOWN', missing_since = GETDATE(), updated_at = GETDATE() WHERE copy_id = ?")->execute([$copyId]);
        add_check_item($check['check_id'], $copyId, 'NOT_FOUND', 'Gap on the shelf');
        audit_log($staff['user_id'], 'MARK_MISSING', 'book_copies', $copyId, ['status' => 'AVAILABLE'], ['status' => 'MISSING', 'reason' => 'shelf check']);

        return ['note' => "{$copy['call_no']} is marked missing."];
    });
}

/** A book from the out list that is on the shelf after all. */
function check_recovered(array $staff, int $checkId, int $copyId): array
{
    return change_check($checkId, function (array $check) use ($staff, $copyId): array {
        $copy = find_copy($copyId, lock: true);
        if ($copy === null || $copy['deleted_at'] !== null || $copy['place'] === 'SHELF' || !in_array($copyId, array_column(shelf_copies($check['shelf_id']), 'copy_id'), true)) {
            return ['error' => 'This copy is not on the out list.'];
        }

        // A wrong tap could return someone else's book, so loans and lost books are scanned at the desk.
        if ($copy['place'] === 'JUST_RETURNED' || $copy['status'] === 'MISSING') {
            db()->prepare("UPDATE dbo.libsys_book_copies SET status = CASE status WHEN 'MISSING' THEN 'AVAILABLE' ELSE status END, place = 'SHELF', missing_since = NULL, reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?")
                ->execute([$copyId]);
            audit_log($staff['user_id'], 'UPDATE', 'book_copies', $copyId, ['status' => $copy['status'], 'place' => $copy['place']], ['place' => 'SHELF', 'reason' => 'shelf check']);
            $note = "{$copy['call_no']} is on its shelf.";
        } else {
            $note = "Take {$copy['call_no']} to the desk and scan it under Sweep.";
        }

        add_check_item($check['check_id'], $copyId, 'RECOVERED', 'Was ' . strtolower(label_of($copy['status'] === 'AVAILABLE' ? $copy['place'] : $copy['status'])));

        return ['note' => $note];
    });
}

/** A book that doesn't belong on this shelf, by the call number on its spine. */
function check_misplaced(array $staff, int $checkId, string $callNo): array
{
    return change_check($checkId, function (array $check) use ($staff, $callNo): array {
        $found = row_of('SELECT copy_id FROM dbo.libsys_book_copies WHERE call_no = ? AND deleted_at IS NULL', [$callNo]);
        $copy = $found === null ? null : find_copy($found['copy_id'], lock: true);
        if ($copy === null) {
            return ['error' => 'No book has this call number.'];
        }
        if ($copy['shelf'] === $check['code']) {
            return ['error' => 'This book belongs on this shelf.'];
        }

        if ($copy['status'] === 'AVAILABLE') {
            db()->prepare("UPDATE dbo.libsys_book_copies SET place = 'JUST_RETURNED', reshelve_skips = 0, updated_at = GETDATE() WHERE copy_id = ?")->execute([$copy['copy_id']]);
            audit_log($staff['user_id'], 'UPDATE', 'book_copies', $copy['copy_id'], ['place' => $copy['place']], ['place' => 'JUST_RETURNED', 'reason' => 'misplaced']);
            $note = "Put {$copy['call_no']} on the Just returned shelf.";
        } elseif ($copy['status'] === 'MISSING') {
            mark_found($staff, $copy, null);
            $note = "{$copy['call_no']} was missing. Put it on the Just returned shelf.";
        } else {
            $note = "Take {$copy['call_no']} to the desk and scan it under Sweep.";
        }

        add_check_item($check['check_id'], $copy['copy_id'], 'MISPLACED', "Found on {$check['code']}");

        return ['note' => $note];
    });
}

/** Only problems were saved. Everything else counts as present. */
function finish_check(array $staff, int $checkId): array
{
    return change_check($checkId, function (array $check) use ($staff): array {
        $counts = array_count_values(array_column(check_items($check['check_id']), 'result'));
        db()->prepare("UPDATE dbo.libsys_shelf_checks SET status = 'DONE', finished_at = GETDATE(), not_found_count = ?, misplaced_count = ?, recovered_count = ? WHERE check_id = ?")
            ->execute([$counts['NOT_FOUND'] ?? 0, $counts['MISPLACED'] ?? 0, $counts['RECOVERED'] ?? 0, $check['check_id']]);
        audit_log($staff['user_id'], 'SHELF_CHECK', 'shelf_checks', $check['check_id'], null, ['shelf' => $check['code']] + $counts);

        return ['note' => "{$check['code']} is checked."];
    });
}

/**
 * Finishes a shelf check from its checklist. $shown are the copies expected on the shelf, $present the ones ticked.
 * $foundOut are copies from the out list that turned out to be on the shelf. Every unticked copy is a gap (missing).
 * Each change is its own transaction, as with single taps, so one stale row stops nothing else. Returns ['error'] or ['notes'].
 */
function finish_checklist(array $staff, int $checkId, array $shown, array $present, array $foundOut): array
{
    $check = find_check($checkId);
    if ($check === null || $check['status'] !== 'IN_PROGRESS') {
        return ['error' => 'This check is finished.'];
    }

    $notes = [];
    foreach (array_unique(array_diff($shown, $present)) as $copyId) {
        $result = check_gap($staff, $checkId, $copyId);
        $notes[] = $result['error'] ?? $result['note'];
    }
    foreach (array_unique($foundOut) as $copyId) {
        $result = check_recovered($staff, $checkId, $copyId);
        $notes[] = $result['error'] ?? $result['note'];
    }

    $result = finish_check($staff, $checkId);

    return isset($result['error']) ? $result : ['notes' => array_values(array_filter($notes))];
}

/** Every shelf check, newest first, one page at a time. */
function list_checks(string $search, int $page): array
{
    $where = '1 = 1';
    $params = [];
    if ($search !== '') {
        $where = "(s.code LIKE ? ESCAPE '\\' OR u.first_name + ' ' + u.last_name LIKE ? ESCAPE '\\')";
        array_push($params, like_text($search), like_text($search));
    }

    return page_of(
        "k.check_id, k.status, k.started_at, k.finished_at, k.not_found_count, k.misplaced_count, k.recovered_count, s.code,
         g.code + ' ' + CAST(s.start_no AS VARCHAR(10)) + N'–' + CAST(s.end_no AS VARCHAR(10)) AS sign, u.first_name + ' ' + u.last_name AS who",
        "dbo.libsys_shelf_checks AS k
         JOIN dbo.libsys_shelves AS s ON s.shelf_id = k.shelf_id
         JOIN dbo.libsys_categories AS g ON g.category_id = s.category_id
         JOIN dbo.libsys_users AS u ON u.user_id = k.checked_by
         WHERE $where",
        sort_order(['when' => 'k.started_at', 'shelf' => 's.code', 'who' => 'u.last_name, u.first_name', 'status' => 'k.status', 'missing' => 'k.not_found_count'],
            'k.started_at DESC, k.check_id DESC', 'k.check_id DESC'),
        $params,
        $page
    );
}

/** One check with who did it, for its summary. */
function check_summary(int $checkId): ?array
{
    return row_of(
        "SELECT k.check_id, k.status, k.started_at, k.finished_at, k.not_found_count, k.misplaced_count, k.recovered_count, s.code, s.shelf_id,
                u.first_name + ' ' + u.last_name AS who
         FROM dbo.libsys_shelf_checks AS k JOIN dbo.libsys_shelves AS s ON s.shelf_id = k.shelf_id JOIN dbo.libsys_users AS u ON u.user_id = k.checked_by
         WHERE k.check_id = ?",
        [$checkId]
    );
}

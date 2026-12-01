<?php
// Shared by all tests. Every test changes data only inside a transaction that is undone.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$ok = $bad = 0;

/** One test. $detail is shown when it fails. */
function check(string $name, bool $passed, string $detail = ''): void
{
    global $ok, $bad;
    $passed ? $ok++ : $bad++;
    echo $passed ? 'ok    ' : 'FAIL  ', $name, $passed ? '' : " -> $detail", "\n";
}

require_once __DIR__ . '/dates.php';

/** Starts the transaction of a test and makes the mock dates fresh again. The test must roll it back. */
function begin_test(PDO $pdo): void
{
    $pdo->beginTransaction();
    shift_mock_dates($pdo, (int) getenv('TEST_DAYS'));
}

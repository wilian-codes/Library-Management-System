<?php
// The nightly job, run by Windows Task Scheduler: php jobs/nightly.php
// Prints and logs only counts, never names. Exit code 1 if something failed.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/job_errors.log');
date_default_timezone_set('Asia/Manila');   // same clock as the server's GETDATE()

foreach (['connection/database', 'services/http', 'services/format', 'services/query', 'services/settings', 'services/audit', 'services/nightly'] as $file) {
    require_once __DIR__ . "/../$file.php";
}

/** Only one job at a time, also across PCs. The lock ends with the connection if this script crashes. */
function take_job_lock(): bool
{
    $result = db()->query(
        "SET NOCOUNT ON; DECLARE @r INT;
         EXEC @r = sp_getapplock @Resource = 'libsys_nightly', @LockMode = 'Exclusive', @LockOwner = 'Session', @LockTimeout = 0;
         SELECT @r"
    )->fetchColumn();

    return (int) $result >= 0;
}

function write_line(string $text): void
{
    $line = date('Y-m-d H:i:s') . " $text" . PHP_EOL;
    echo $line;
    file_put_contents(__DIR__ . '/../storage/job.log', $line, FILE_APPEND);
}

try {
    if (!take_job_lock()) {
        write_line('Another nightly job is still running. Nothing was done.');
        exit(1);
    }

    $results = run_nightly();
    db()->exec("EXEC sp_releaseapplock @Resource = 'libsys_nightly', @LockOwner = 'Session'");

    $failed = array_sum(array_column($results, 'failed'));
    $parts = [];
    foreach ($results as $name => $result) {
        $parts[] = "$name {$result['done']}" . ($result['failed'] > 0 ? " ({$result['failed']} failed)" : '');
    }
    write_line(($failed > 0 ? 'Finished with errors: ' : 'Finished: ') . implode(', ', $parts));
    exit($failed > 0 ? 1 : 0);
} catch (Throwable $error) {
    error_log((string) $error);
    write_line('Failed. See storage/job_errors.log.');
    exit(1);
}

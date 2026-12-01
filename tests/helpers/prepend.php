<?php
// Loaded before every request of the test site: the request runs in a transaction that is undone at the very end.
if (PHP_SAPI === 'cli-server') {
    require_once getenv('LIB_ROOT') . '/connection/database.php';
    require_once __DIR__ . '/dates.php';

    db()->exec('SET LOCK_TIMEOUT 5000');
    db()->beginTransaction();
    shift_mock_dates(db(), (int) getenv('TEST_DAYS'));

    if (isset($_SERVER['HTTP_X_TEST_SQL'])) {
        db()->exec($_SERVER['HTTP_X_TEST_SQL']);   // a test prepares its own case
    }

    // Registered inside another one, so it also runs after work that a page does after its answer.
    register_shutdown_function(function (): void {
        register_shutdown_function(function (): void {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
        });
    });
}

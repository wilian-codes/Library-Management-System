<?php
// Every page and API endpoint requires this file first.

ini_set('display_errors', '0');   // errors go to the log, never to the screen
date_default_timezone_set('Asia/Manila');   // same clock as the server's GETDATE()

require_once __DIR__ . '/../connection/database.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/format.php';
require_once __DIR__ . '/query.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/../auth/session.php';

set_exception_handler(function (Throwable $error): void {
    error_log((string) $error);
    fail(500, 'Something went wrong. Please try again later.');
});

send_security_headers();
start_session();

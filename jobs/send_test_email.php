<?php
// Sends one test email: php jobs/send_test_email.php you@your-mail.com

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('display_errors', '0');
date_default_timezone_set('Asia/Manila');

foreach (['connection/database', 'services/http', 'services/settings', 'services/mail'] as $file) {
    require_once __DIR__ . "/../$file.php";
}

$to = $argv[1] ?? '';
$smtp = load_config()['smtp'] ?? [];

if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
    echo 'Give an address: php jobs/send_test_email.php you@your-mail.com', PHP_EOL;
    exit(1);
}
if (($smtp['host'] ?? '') === '' || is_mock_address($to)) {
    echo 'Nothing would be sent: ', is_mock_address($to) ? 'that is a mock address.' : "fill in 'smtp' in connection/config.php first.", PHP_EOL;
    exit(1);
}

try {
    make_mail($smtp, $to, 'Test from ' . setting('library_name'), "It works.\r\nSent " . date('M j, Y, g:i A') . '.')->send();
    echo 'Sent. Check the inbox, and the spam folder.', PHP_EOL;
} catch (Throwable $error) {
    echo 'FAILED: ', $error->getMessage(), PHP_EOL;
    exit(1);
}

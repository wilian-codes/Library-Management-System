<?php
// Sends email with PHPMailer. Without SMTP details in the config, emails are saved in storage/mail instead.

require_once __DIR__ . '/../lib/phpmailer/Exception.php';
require_once __DIR__ . '/../lib/phpmailer/PHPMailer.php';
require_once __DIR__ . '/../lib/phpmailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

/** Returns false if it failed. A failed email never stops the page. */
function send_mail(string $to, string $subject, string $body): bool
{
    $smtp = load_config()['smtp'] ?? [];

    if (($smtp['host'] ?? '') === '' || is_mock_address($to)) {
        return save_mail($to, $subject, $body);
    }

    try {
        $mail = make_mail($smtp, $to, $subject, $body);

        return $mail->send();
    } catch (Throwable $error) {
        // Only the kind of problem: the full text can hold addresses.
        error_log('Email not sent: ' . preg_replace('/\S+@\S+/', '[address]', $error->getMessage()));
        return false;
    }
}

/** Mock members use reserved domains. Nothing is ever really sent there. */
function is_mock_address(string $address): bool
{
    return preg_match('/@(?:.+\.)?(?:example\.(?:com|net|org)|[^.]+\.(?:test|invalid|localhost|example)|localhost)$/iD', trim($address)) === 1;
}

/** An email that is ready to send. Throws if the config or an address is wrong. */
function make_mail(#[SensitiveParameter] array $smtp, string $to, string $subject, string $body): PHPMailer
{
    $encryption = $smtp['encryption'] ?? 'tls';
    if (!in_array($encryption, [PHPMailer::ENCRYPTION_STARTTLS, PHPMailer::ENCRYPTION_SMTPS], true)) {
        throw new RuntimeException('smtp.encryption must be "tls" or "ssl".');   // never send a password in the open
    }

    $mail = new PHPMailer(true);   // throw exceptions
    $mail->isSMTP();
    $mail->Host = $smtp['host'];
    $mail->Port = (int) ($smtp['port'] ?? 587);
    $mail->SMTPSecure = $encryption;
    $mail->SMTPAuth = true;
    $mail->Username = $smtp['username'] ?? '';
    $mail->Password = $smtp['password'] ?? '';
    $mail->Timeout = 10;           // seconds, so a slow mail server doesn't hold the desk up
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->XMailer = ' ';          // don't show which library we use
    // Otherwise it would be taken from the request, which a visitor can fake.
    $mail->Hostname = parse_url(load_config()['app_url'] ?? '', PHP_URL_HOST) ?: 'localhost';

    $mail->setFrom($smtp['from_email'] ?? $mail->Username, $smtp['from_name'] ?? setting('library_name'));
    $mail->addAddress($to);
    $mail->Subject = str_replace(["\r", "\n"], ' ', $subject);
    $mail->Body = $body;

    return $mail;
}

/** Saves the email as a file, for work without a mail account. */
function save_mail(string $to, string $subject, string $body): bool
{
    $to = str_replace(["\r", "\n"], '', $to);
    $subject = str_replace(["\r", "\n"], '', $subject);
    $folder = __DIR__ . '/../storage/mail';

    if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
        error_log('Email not saved: storage/mail could not be created.');
        return false;
    }

    $file = $folder . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.txt';
    $saved = file_put_contents($file, "To: $to\r\nSubject: $subject\r\n\r\n$body\r\n") !== false;

    if (!$saved) {
        error_log('Email not saved: storage/mail is not writable.');
    }

    return $saved;
}

/** A full link for emails. The address comes from the config, never from the request. */
function mail_link(string $path): string
{
    $address = load_config()['app_url'] ?? 'http://localhost' . base_path();

    return rtrim($address, '/') . '/' . ltrim($path, '/');
}

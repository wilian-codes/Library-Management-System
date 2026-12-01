<?php
// Messages to members. In-app always, email as an extra.

require_once __DIR__ . '/mail.php';

/** Saves an in-app message and returns its id. Call email_notifications() after the transaction. */
function add_notification(int $userId, string $type, string $title, string $body, ?string $dedupeKey = null): int
{
    return row_of(
        'INSERT INTO dbo.libsys_notifications (user_id, type, title, body, dedupe_key) OUTPUT INSERTED.notification_id VALUES (?, ?, ?, ?, ?)',
        [$userId, $type, $title, mb_substr($body, 0, 1000), $dedupeKey]
    )['notification_id'];
}

/** Like add_notification(), but only the first time for this key. Lock the member first. Returns null if it was sent before. */
function add_notification_once(int $userId, string $type, string $title, string $body, string $dedupeKey): ?int
{
    return count_of('SELECT COUNT(*) FROM dbo.libsys_notifications WHERE dedupe_key = ?', [$dedupeKey]) > 0
        ? null
        : add_notification($userId, $type, $title, $body, $dedupeKey);
}

/** Emails messages that are already saved. A failed email never stops the desk: the in-app message is there. */
function email_notifications(array $ids): void
{
    if (setting('email_enabled') !== '1') {
        return;
    }

    foreach ($ids as $id) {
        try {
            $row = row_of(
                'SELECT n.title, n.body, u.email FROM dbo.libsys_notifications AS n JOIN dbo.libsys_users AS u ON u.user_id = n.user_id WHERE n.notification_id = ?',
                [$id]
            );
            if ($row !== null && send_mail($row['email'], $row['title'], $row['body'])) {
                db()->prepare('UPDATE dbo.libsys_notifications SET emailed_at = GETDATE() WHERE notification_id = ?')->execute([$id]);
            }
        } catch (Throwable $error) {
            error_log((string) $error);
        }
    }
}

function my_messages(int $userId): array
{
    return rows_of('SELECT TOP 10 title, body, created_at FROM dbo.libsys_notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC', [$userId]);
}

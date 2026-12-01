<?php
// The one place that writes audit logs.

/** Removes values that must never be in the logs. */
function audit_json(?array $values): ?string
{
    if ($values === null) {
        return null;
    }

    $private = array_flip(['password', 'password_hash', 'token', 'token_hash', 'email', 'phone']);
    $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    return json_encode((object) array_diff_key($values, $private), $flags);
}

/** $userId is who did it. It is null for an unknown email or the nightly job. */
function audit_log(?int $userId, string $action, string $module, int|string|null $recordId = null, ?array $old = null, ?array $new = null): void
{
    $statement = db()->prepare(
        'INSERT INTO dbo.libsys_audit_logs (user_id, action, module, record_id, old_values, new_values, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        $userId,
        $action,
        $module,
        $recordId === null ? null : (string) $recordId,
        audit_json($old),
        audit_json($new),
        $_SERVER['REMOTE_ADDR'] ?? null,
        // The browser sends this, so it may be too long or badly encoded.
        isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr(mb_scrub($_SERVER['HTTP_USER_AGENT'], 'UTF-8'), 0, 500, 'UTF-8') : null,
    ]);
}

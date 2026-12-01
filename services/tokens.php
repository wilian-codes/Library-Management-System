<?php
// One-time links for email verification and password reset. Only a hash of each token is stored.

const TOKEN_VERIFY = 'VERIFY_EMAIL';
const TOKEN_RESET = 'RESET_PASSWORD';

// Not a policy: only stops someone from filling a mailbox by pressing the button again and again.
const TOKEN_WAIT_MINUTES = 2;

/** Makes a new token and cancels older ones. Returns null if one was made moments ago. */
function create_token(int $userId, string $purpose): ?string
{
    $minutes = $purpose === TOKEN_VERIFY ? setting_int('verify_link_hours') * 60 : setting_int('reset_link_minutes');

    return in_transaction(function () use ($userId, $purpose, $minutes): ?string {
        // Lock the account, so two requests at once can't both make a token.
        db()->prepare('SELECT user_id FROM dbo.libsys_users WITH (UPDLOCK, HOLDLOCK) WHERE user_id = ?')->execute([$userId]);

        $recent = db()->prepare(
            'SELECT COUNT(*) FROM dbo.libsys_user_tokens
             WHERE user_id = ? AND purpose = ? AND created_at > DATEADD(MINUTE, -CAST(? AS INT), GETDATE())'
        );
        $recent->execute([$userId, $purpose, TOKEN_WAIT_MINUTES]);

        if ((int) $recent->fetchColumn() > 0) {
            return null;
        }

        cancel_tokens($userId, $purpose);
        $token = bin2hex(random_bytes(32));
        db()->prepare(
            'INSERT INTO dbo.libsys_user_tokens (user_id, purpose, token_hash, expires_at)
             VALUES (?, ?, ?, DATEADD(MINUTE, CAST(? AS INT), GETDATE()))'
        )->execute([$userId, $purpose, hash('sha256', $token), $minutes]);

        return $token;
    });
}

function cancel_tokens(int $userId, string $purpose): void
{
    db()->prepare('UPDATE dbo.libsys_user_tokens SET used_at = GETDATE() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$userId, $purpose]);
}

/** Whose token this is, or null if it is wrong, used or expired. Does not use it up. */
function token_user(string $token, string $purpose): ?int
{
    $statement = db()->prepare(
        'SELECT t.user_id FROM dbo.libsys_user_tokens AS t
         JOIN dbo.libsys_users AS u ON u.user_id = t.user_id AND u.deleted_at IS NULL
         WHERE t.token_hash = ? AND t.purpose = ? AND t.used_at IS NULL AND t.expires_at > GETDATE()'
    );
    $statement->execute([hash('sha256', $token), $purpose]);
    $userId = $statement->fetchColumn();

    return $userId === false ? null : (int) $userId;
}

/** Uses the token up. True only for the first one to do it, even if two requests arrive together. */
function use_token(string $token, string $purpose): bool
{
    $statement = db()->prepare(
        'UPDATE dbo.libsys_user_tokens SET used_at = GETDATE()
         WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > GETDATE()'
    );
    $statement->execute([hash('sha256', $token), $purpose]);

    return $statement->rowCount() === 1;
}

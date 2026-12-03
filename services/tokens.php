<?php
// One-time secrets sent by email: a 6-digit code to verify an email, a link to reset a password.
// Only a hash of each is stored. Codes are short, so their hash is keyed with storage/app.key (see code_hash()).

const TOKEN_VERIFY = 'VERIFY_EMAIL';
const TOKEN_RESET = 'RESET_PASSWORD';

// Not a policy: only stops someone from filling a mailbox by pressing the button again and again.
const TOKEN_WAIT_MINUTES = 1;

// Not a policy either: 6 digits are a million codes, so a code stops working after this many wrong tries.
const CODE_TRIES = 5;

/**
 * A secret of this installation, made on first use and kept in storage/app.key (the browser can't open storage/,
 * and git ignores the file). With it, a stolen copy of the database is not enough to work out a code.
 */
function app_key(): string
{
    static $key = null;
    $file = __DIR__ . '/../storage/app.key';

    if ($key === null) {
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0700, true);
        }
        // 'x' only creates a new file: if two requests come at once, the second one reads the first one's key.
        $handle = @fopen($file, 'x');
        if ($handle !== false) {
            fwrite($handle, bin2hex(random_bytes(32)));
            fclose($handle);
        }
        $key = trim((string) @file_get_contents($file));
        if (strlen($key) !== 64) {
            throw new RuntimeException('storage/app.key is missing or damaged.');
        }
    }

    return $key;
}

/** The stored form of a code: an HMAC with the app key, so the hash alone can't be tried against all codes. */
function code_hash(string $code): string
{
    return hash_hmac('sha256', "code:$code", app_key());
}

/**
 * Makes a new token and cancels older ones. Returns null if one was made moments ago.
 * For TOKEN_VERIFY it is a 6-digit code, for TOKEN_RESET a long link token.
 */
function create_token(int $userId, string $purpose): ?string
{
    $isCode = $purpose === TOKEN_VERIFY;
    $minutes = $isCode ? setting_int('verify_code_minutes') : setting_int('reset_link_minutes');

    return in_transaction(function () use ($userId, $purpose, $minutes, $isCode): ?string {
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
        $token = $isCode ? sprintf('%06d', random_int(0, 999999)) : bin2hex(random_bytes(32));
        db()->prepare(
            'INSERT INTO dbo.libsys_user_tokens (user_id, purpose, token_hash, expires_at)
             VALUES (?, ?, ?, DATEADD(MINUTE, CAST(? AS INT), GETDATE()))'
        )->execute([$userId, $purpose, $isCode ? code_hash($token) : hash('sha256', $token), $minutes]);

        return $token;
    });
}

function cancel_tokens(int $userId, string $purpose): void
{
    db()->prepare('UPDATE dbo.libsys_user_tokens SET used_at = GETDATE() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$userId, $purpose]);
}

/** The digits of a typed code: "123 456" and "123-456" are "123456". Null if it can't be a code. */
function clean_code(mixed $typed): ?string
{
    $digits = is_string($typed) ? preg_replace('/[\s-]/', '', $typed) : '';

    return preg_match('/^\d{6}$/D', $digits) === 1 ? $digits : null;
}

/**
 * Checks the newest email code of an account, inside the caller's transaction, after the caller locked the user row.
 * True uses it up. A wrong code counts a try, and the CODE_TRIES-th wrong try ends the code.
 */
function use_code(int $userId, string $code): bool
{
    $statement = db()->prepare(
        'SELECT TOP 1 token_id, token_hash, attempts FROM dbo.libsys_user_tokens WITH (UPDLOCK, HOLDLOCK)
         WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > GETDATE()
         ORDER BY token_id DESC'
    );
    $statement->execute([$userId, TOKEN_VERIFY]);
    $row = $statement->fetch();
    $statement->closeCursor();

    if (!$row) {
        return false;
    }

    if (hash_equals($row['token_hash'], code_hash($code))) {
        db()->prepare('UPDATE dbo.libsys_user_tokens SET used_at = GETDATE() WHERE token_id = ?')->execute([$row['token_id']]);
        return true;
    }

    db()->prepare(
        'UPDATE dbo.libsys_user_tokens SET attempts = attempts + 1, used_at = CASE WHEN attempts + 1 >= ? THEN GETDATE() END WHERE token_id = ?'
    )->execute([CODE_TRIES, $row['token_id']]);

    return false;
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

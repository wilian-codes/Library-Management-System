<?php
// The library card: a signed code that works for a few minutes, so a screenshot stops working.

const CARD_PREFIX = 'LIBM:';   // how the scan box tells a card from a book

/**
 * The signing key of the card codes. `qr_key` in the config wins. Without it, the library makes its own once,
 * in storage/card.key: git-ignored, and the browser can't open that folder. Null only if it can't be written.
 */
function card_key(): ?string
{
    $key = load_config()['qr_key'] ?? '';
    if (is_string($key) && strlen($key) >= 32) {
        return $key;
    }

    $file = __DIR__ . '/../storage/card.key';
    if (!is_file($file)) {
        // 'x' fails if another request made it a moment ago, so two keys can never exist.
        $handle = @fopen($file, 'x');
        if ($handle !== false) {
            fwrite($handle, bin2hex(random_bytes(32)));
            fclose($handle);
        }
    }
    $saved = is_file($file) ? trim((string) file_get_contents($file)) : '';

    return strlen($saved) >= 32 ? $saved : null;
}

/** The number printed on a member's card: part of their public id, so it says nothing about the account. */
function card_number(string $publicId): string
{
    return implode('-', str_split(strtoupper(substr(str_replace('-', '', $publicId), 0, 12)), 4));
}

function card_signature(string $id, string $expires, #[SensitiveParameter] string $key): string
{
    return strtoupper(substr(hash_hmac('sha256', "$id.$expires", $key), 0, 32));
}

function make_card_code(string $publicId, int $now, #[SensitiveParameter] string $key): string
{
    $id = strtoupper(str_replace('-', '', $publicId));
    $expires = strtoupper(base_convert((string) ($now + setting_int('qr_valid_minutes') * 60), 10, 36));

    return CARD_PREFIX . "$id.$expires." . card_signature($id, $expires, $key);
}

/** The public id on a valid card, or null. */
function read_card_code(string $code, int $now, #[SensitiveParameter] string $key): ?string
{
    if (!preg_match('/^' . CARD_PREFIX . '([0-9A-F]{32})\.([0-9A-Z]{1,8})\.([0-9A-F]{32})$/D', strtoupper($code), $part)) {
        return null;
    }
    if (!hash_equals(card_signature($part[1], $part[2], $key), $part[3]) || (int) base_convert($part[2], 36, 10) < $now) {
        return null;
    }

    return preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5', $part[1]);
}

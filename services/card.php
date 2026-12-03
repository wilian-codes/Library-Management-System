<?php
// The library card: a short card number, printed on the card and inside its QR code.
// It never changes, so it can be typed when the camera or scanner is down. That also means a photo of it works,
// so the desk always looks at an ID before serving anyone (pages/desk.php asks for it).

/** The card number: the start of the member's public id, e.g. 3F2A-91C0-7B44. It says nothing about the account. */
function card_number(string $publicId): string
{
    return implode('-', str_split(strtoupper(substr(str_replace('-', '', $publicId), 0, 12)), 4));
}

/** The text looks like a card number: 12 letters A-F or digits, with or without the dashes. */
function looks_like_card(string $text): bool
{
    return preg_match('/^[0-9A-F]{4}-?[0-9A-F]{4}-?[0-9A-F]{4}$/Di', trim($text)) === 1;
}

/** The public id of the member with this card number, or null. Null too if two accounts ever shared one. */
function find_card(string $text): ?string
{
    if (!looks_like_card($text)) {
        return null;
    }
    $digits = strtolower(str_replace('-', '', trim($text)));
    // A public id starts with these 12 characters as 8, a dash, then 4.
    $start = substr($digits, 0, 8) . '-' . substr($digits, 8, 4);

    $rows = rows_of(
        'SELECT TOP 2 public_id FROM dbo.libsys_users WHERE LEFT(LOWER(CONVERT(CHAR(36), public_id)), 13) = ? AND deleted_at IS NULL',
        [$start]
    );

    return count($rows) === 1 ? $rows[0]['public_id'] : null;
}

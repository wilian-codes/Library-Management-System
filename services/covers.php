<?php
// Book cover pictures, uploaded on the book page and kept in assets/covers/.
// Only JPEG, PNG and WebP up to 2 MB. The file is checked by its content, never by its name,
// and saved under a name we make, so an upload can never run as code or overwrite something else.

const COVER_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const COVER_MAX_BYTES = 2 * 1024 * 1024;
const COVER_FOLDER = 'assets/covers/';

/** The address of a book's cover picture, or null when it has none (then a cover is drawn). */
function cover_src(?string $coverUrl): ?string
{
    return $coverUrl !== null && str_starts_with($coverUrl, COVER_FOLDER) && is_file(__DIR__ . '/../' . $coverUrl)
        ? asset($coverUrl) : null;
}

/** Saves an uploaded picture as the book's cover. $file is one entry of $_FILES. Returns errors by field. */
function save_cover(array $actor, int $bookId, mixed $file): array
{
    $error = ['cover' => 'Choose a JPEG, PNG or WebP picture of at most 2 MB.'];
    if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return $error;
    }
    if ($file['size'] > COVER_MAX_BYTES) {
        return $error;
    }

    $type = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $size = @getimagesize($file['tmp_name']);
    if (!isset(COVER_TYPES[$type]) || $size === false || $size[0] < 50 || $size[1] < 50 || $size[0] > 6000 || $size[1] > 6000) {
        return $error;
    }

    $book = find_book($bookId);
    if ($book === null) {
        return BOOK_GONE;
    }

    $name = COVER_FOLDER . "book-$bookId-" . bin2hex(random_bytes(6)) . '.' . COVER_TYPES[$type];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $name)) {
        return ['cover' => 'The picture could not be saved. Try again.'];
    }

    $old = row_of('SELECT cover_url FROM dbo.libsys_books WHERE book_id = ?', [$bookId])['cover_url'];
    db()->prepare('UPDATE dbo.libsys_books SET cover_url = ?, updated_at = GETDATE() WHERE book_id = ?')->execute([$name, $bookId]);
    audit_log($actor['user_id'], 'UPDATE', 'books', $bookId, ['cover_url' => $old], ['cover_url' => $name]);
    remove_cover_file($old);

    return [];
}

/** Takes the picture off, so the drawn cover shows again. Returns errors by field. */
function delete_cover(array $actor, int $bookId): array
{
    $old = row_of('SELECT cover_url FROM dbo.libsys_books WHERE book_id = ? AND deleted_at IS NULL', [$bookId]);
    if ($old === null) {
        return BOOK_GONE;
    }

    db()->prepare('UPDATE dbo.libsys_books SET cover_url = NULL, updated_at = GETDATE() WHERE book_id = ?')->execute([$bookId]);
    audit_log($actor['user_id'], 'UPDATE', 'books', $bookId, ['cover_url' => $old['cover_url']], ['cover_url' => null]);
    remove_cover_file($old['cover_url']);

    return [];
}

/** Deletes an old picture of ours. Anything outside the covers folder is left alone. */
function remove_cover_file(?string $coverUrl): void
{
    if ($coverUrl !== null && preg_match('#^assets/covers/book-\d+-[0-9a-f]{12}\.(jpg|png|webp)$#', $coverUrl) === 1) {
        @unlink(__DIR__ . '/../' . $coverUrl);
    }
}

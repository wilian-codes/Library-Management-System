<?php
// ISBN checks and the Google Books lookup.

/** The 13-digit form of a valid ISBN-10 or ISBN-13, or null. One form, so the same book can't be added twice. */
function normal_isbn(string $text): ?string
{
    $isbn = strtoupper(preg_replace('/[\s-]/', '', $text));

    if (preg_match('/^\d{9}[\dX]$/', $isbn)) {
        $sum = 0;
        foreach (str_split($isbn) as $index => $digit) {
            $sum += (10 - $index) * ($digit === 'X' ? 10 : (int) $digit);
        }
        if ($sum % 11 !== 0) {
            return null;
        }
        $start = '978' . substr($isbn, 0, 9);

        return $start . isbn13_check_digit($start);
    }

    return preg_match('/^97[89]\d{10}$/', $isbn) && isbn13_check_digit($isbn) === (int) $isbn[12] ? $isbn : null;
}

function isbn13_check_digit(string $digits): int
{
    $sum = 0;
    for ($index = 0; $index < 12; $index++) {
        $sum += (int) $digits[$index] * ($index % 2 === 0 ? 1 : 3);
    }

    return (10 - $sum % 10) % 10;
}

/** Returns ['book' => fields for the form] or ['error' => message]. $isbn comes from normal_isbn(). */
function lookup_isbn(string $isbn): array
{
    $query = ['q' => "isbn:$isbn", 'maxResults' => 1];
    $key = load_config()['google_books_key'] ?? '';
    if ($key !== '') {
        $query['key'] = $key;
    }

    $request = curl_init('https://www.googleapis.com/books/v1/volumes?' . http_build_query($query));
    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA,   // use Windows' own certificate list
    ]);
    $body = curl_exec($request);
    $code = curl_getinfo($request, CURLINFO_RESPONSE_CODE);

    if (!is_string($body) || $code === 0) {
        return ['error' => 'Google Books could not be reached. Type the book in by hand.'];
    }
    if ($code === 429) {
        return ['error' => 'The Google Books limit for today is used up. Type the book in by hand.'];
    }
    if ($code !== 200) {
        error_log("Google Books answered $code");
        return ['error' => 'Google Books did not answer correctly. Type the book in by hand.'];
    }

    return read_google_book($body);
}

/** Turns the answer into form fields. Everything is cleaned, because it comes from outside. */
function read_google_book(string $body): array
{
    $item = json_decode($body, true)['items'][0] ?? null;
    $info = $item['volumeInfo'] ?? null;

    if (!is_array($info) || clean_text($info['title'] ?? '') === '') {
        return ['error' => 'Google Books does not know this ISBN. Type the book in by hand.'];
    }

    $authors = is_array($info['authors'] ?? null) ? array_filter(array_map('clean_text', $info['authors'])) : [];
    $year = preg_match('/^\d{4}/', clean_text($info['publishedDate'] ?? ''), $match) ? $match[0] : '';
    $pages = is_int($info['pageCount'] ?? null) && $info['pageCount'] > 0 ? (string) $info['pageCount'] : '';
    $volumeId = clean_text($item['id'] ?? '');

    return ['book' => [
        'title' => mb_substr(clean_text($info['title']), 0, 300),
        'subtitle' => mb_substr(clean_text($info['subtitle'] ?? ''), 0, 300),
        'authors' => implode("\n", array_slice($authors, 0, 10)),
        'publisher' => mb_substr(clean_text($info['publisher'] ?? ''), 0, 200),
        'published_year' => $year,
        'language' => mb_substr(clean_text($info['language'] ?? ''), 0, 20),
        'pages' => $pages,
        'description' => mb_substr(clean_lines(strip_tags(is_string($info['description'] ?? null) ? $info['description'] : '')), 0, 5000),
        'google_volume_id' => preg_match('/^[\w-]{1,50}$/', $volumeId) ? $volumeId : '',
    ]];
}

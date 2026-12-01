<?php
// How values look on screen, and how typed text is cleaned.

/** Trims, joins repeated spaces and drops control characters. Anything but text becomes ''. */
function clean_text(mixed $value): string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }

    return trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value));
}

/** Like clean_text(), but keeps line breaks. */
function clean_lines(mixed $value): string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }

    return trim(implode("\n", array_map('clean_text', preg_split('/\R/u', $value))));
}

/** A date typed in a form or filter, or '' if it isn't a real date. */
function filter_date(string $text): string
{
    return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $text, $part) && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) && (int) $part[1] >= 2000
        ? $text
        : '';
}

/** "SHELF_ASSISTANT" becomes "Shelf assistant". */
function label_of(?string $code): string
{
    return ucfirst(strtolower(str_replace('_', ' ', (string) $code)));
}

function format_date(?string $date): string
{
    return $date === null ? '' : date('M j, Y', strtotime($date));
}

function format_time(?string $date): string
{
    return $date === null ? '' : date('M j, Y, g:i A', strtotime($date));
}

function format_money(string|float $amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

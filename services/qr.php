<?php
// Makes one kind of QR code: version 4, error level L, up to 114 characters of 0-9 A-Z and $%*+-./: and space.
// Our library card always fits, so nothing more general is needed.

const QR_SIZE = 33;
const QR_DATA = 80;    // data codewords of version 4-L
const QR_CHECK = 20;   // error correction codewords of version 4-L
const QR_LETTERS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';

/** The code as an SVG image. */
function qr_svg(string $text): string
{
    $path = '';
    foreach (qr_matrix($text) as $row => $cells) {
        foreach ($cells as $column => $dark) {
            if ($dark) {
                $path .= 'M' . ($column + 4) . ' ' . ($row + 4) . 'h1v1h-1z';   // 4 cells of white border
            }
        }
    }
    $side = QR_SIZE + 8;

    return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $side $side\" shape-rendering=\"crispEdges\">"
        . "<path fill=\"#fff\" d=\"M0 0h{$side}v{$side}H0z\"/><path fill=\"#000\" d=\"$path\"/></svg>";
}

/** Rows of true (dark) and false (light). */
function qr_matrix(string $text): array
{
    $data = qr_data_codewords($text);
    $bits = '';
    foreach ([...$data, ...qr_check_codewords($data)] as $codeword) {
        $bits .= sprintf('%08b', $codeword);
    }

    $cells = qr_fixed_cells();

    // Data goes up and down in pairs of columns, from the right, skipping the timing column.
    $next = 0;
    $up = true;
    for ($right = QR_SIZE - 1; $right > 0; $right -= 2) {
        if ($right === 6) {
            $right = 5;
        }
        for ($step = 0; $step < QR_SIZE; $step++) {
            $row = $up ? QR_SIZE - 1 - $step : $step;
            foreach ([$right, $right - 1] as $column) {
                if ($cells[$row][$column] === null) {
                    $dark = ($bits[$next++] ?? '0') === '1';
                    $cells[$row][$column] = $dark !== (($row + $column) % 2 === 0);   // mask 0
                }
            }
        }
        $up = !$up;
    }

    return $cells;
}

function qr_data_codewords(string $text): array
{
    $length = strlen($text);
    if ($length > 114 || strspn($text, QR_LETTERS) !== $length) {
        throw new InvalidArgumentException('This text does not fit the QR code.');
    }

    $bits = '0010' . sprintf('%09b', $length);   // alphanumeric mode, then the length
    foreach (str_split($text, 2) as $pair) {
        $first = strpos(QR_LETTERS, $pair[0]);
        $bits .= strlen($pair) === 2
            ? sprintf('%011b', $first * 45 + strpos(QR_LETTERS, $pair[1]))
            : sprintf('%06b', $first);
    }

    $bits .= str_repeat('0', min(4, QR_DATA * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $codewords = array_map('bindec', str_split($bits, 8));

    for ($pad = 0; count($codewords) < QR_DATA; $pad++) {
        $codewords[] = $pad % 2 === 0 ? 0xEC : 0x11;
    }

    return $codewords;
}

/** Reed-Solomon error correction over GF(256), so a scratched or tilted code can still be read. */
function qr_check_codewords(array $data): array
{
    $power = $log = [];
    for ($index = 0, $value = 1; $index < 255; $index++) {
        $power[$index] = $value;
        $log[$value] = $index;
        $value = ($value << 1) ^ ($value >= 128 ? 0x11D : 0);
    }
    $times = fn(int $a, int $b): int => $a === 0 || $b === 0 ? 0 : $power[($log[$a] + $log[$b]) % 255];

    $generator = [1];
    for ($degree = 0; $degree < QR_CHECK; $degree++) {
        $longer = [...$generator, 0];
        foreach ($generator as $index => $factor) {
            $longer[$index + 1] ^= $times($factor, $power[$degree]);
        }
        $generator = $longer;
    }

    $rest = array_fill(0, QR_CHECK, 0);
    foreach ($data as $codeword) {
        $lead = $codeword ^ array_shift($rest);
        $rest[] = 0;
        foreach ($rest as $index => $old) {
            $rest[$index] = $old ^ $times($generator[$index + 1], $lead);
        }
    }

    return $rest;
}

/** The finder, timing, alignment and format cells. Cells for data stay null. */
function qr_fixed_cells(): array
{
    $cells = array_fill(0, QR_SIZE, array_fill(0, QR_SIZE, null));
    $last = QR_SIZE - 1;

    // Three corner squares, each with a white edge
    foreach ([[0, 0], [0, $last - 6], [$last - 6, 0]] as [$top, $left]) {
        for ($row = -1; $row <= 7; $row++) {
            for ($column = -1; $column <= 7; $column++) {
                if (isset($cells[$top + $row]) && array_key_exists($left + $column, $cells[$top + $row])) {
                    $ring = max(abs($row - 3), abs($column - 3));
                    $cells[$top + $row][$left + $column] = $ring !== 2 && $ring !== 4;
                }
            }
        }
    }

    for ($index = 8; $index <= $last - 8; $index++) {
        $cells[6][$index] = $cells[$index][6] = $index % 2 === 0;
    }
    for ($row = -2; $row <= 2; $row++) {
        for ($column = -2; $column <= 2; $column++) {
            $cells[26 + $row][26 + $column] = max(abs($row), abs($column)) !== 1;
        }
    }

    // Level L with mask 0, written twice
    foreach (str_split('111011111000100') as $index => $bit) {
        [$row, $column] = match (true) {
            $index < 6 => [8, $index],
            $index === 6 => [8, 7],
            $index === 7 => [8, 8],
            $index === 8 => [7, 8],
            default => [14 - $index, 8],
        };
        $cells[$row][$column] = $bit === '1';
        [$row, $column] = $index < 7 ? [$last - $index, 8] : [8, QR_SIZE - 15 + $index];
        $cells[$row][$column] = $bit === '1';
    }
    $cells[$last - 7][8] = true;

    return $cells;
}

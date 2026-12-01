<?php
// Code 128 barcodes (set B) as SVG, for the labels.

// Bar and space widths of the symbols 0 to 106
const CODE128 = [
    '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212',
    '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131',
    '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321',
    '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121',
    '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
    '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114',
    '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111', '111242', '121142', '121241', '114212',
    '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113',
    '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
];
const CODE128_START_B = 104;
const CODE128_STOP = 106;

/** Symbol numbers with start, check and stop. Takes printable ASCII. */
function code128_symbols(string $text): array
{
    if (!preg_match('/^[\x20-\x7E]{1,40}$/D', $text)) {
        throw new InvalidArgumentException('This text does not fit the barcode.');
    }

    $symbols = [CODE128_START_B];
    $sum = CODE128_START_B;
    foreach (str_split($text) as $index => $letter) {
        $symbol = ord($letter) - 32;
        $symbols[] = $symbol;
        $sum += $symbol * ($index + 1);
    }

    return [...$symbols, $sum % 103, CODE128_STOP];
}

function barcode_svg(string $text): string
{
    $x = 10;   // white edge
    $path = '';

    foreach (code128_symbols($text) as $symbol) {
        foreach (str_split(CODE128[$symbol]) as $index => $width) {
            if ($index % 2 === 0) {
                $path .= "M{$x} 0h{$width}v40h-{$width}z";
            }
            $x += (int) $width;
        }
    }
    $full = $x + 10;

    return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $full 40\" preserveAspectRatio=\"none\" shape-rendering=\"crispEdges\" role=\"img\">"
        . "<path fill=\"#fff\" d=\"M0 0h{$full}v40H0z\"/><path fill=\"#000\" d=\"$path\"/></svg>";
}

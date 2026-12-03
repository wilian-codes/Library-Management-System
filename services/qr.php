<?php
// QR codes for the library card and the copy labels, made by chillerlan/php-qrcode (lib/php-qrcode, MIT).
// The SVG comes back as plain markup: no data: address and no <style> block, because the Content-Security-Policy blocks both.

require_once __DIR__ . '/autoload.php';

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** The settings every QR code uses. */
function qr_options(): QROptions
{
    return new QROptions([
        'eccLevel' => EccLevel::M,      // about 15% can be scratched or creased and it still scans
        'addQuietzone' => true,         // the white border scanners need
        'quietzoneSize' => 4,
        'outputBase64' => false,        // markup, not a data: address
        'svgAddXmlHeader' => false,     // it goes inside a page
        'svgUseFillAttributes' => true, // colours as attributes, not a <style> block
        'drawLightModules' => false,    // only the dark cells: a smaller SVG
        'connectPaths' => true,         // one path for all dark cells
        'cssClass' => 'qr-svg',
    ]);
}

/** The code as an SVG image, on a white square so it scans on any background. */
function qr_svg(string $text): string
{
    if ($text === '') {
        throw new InvalidArgumentException('A QR code needs some text.');
    }
    $svg = (new QRCode(qr_options()))->render($text);

    // A white background under the dark cells. Added right after the opening tag, so the size and viewBox stay the library's.
    return preg_replace('/^(<svg[^>]*>)/', '$1<rect width="100%" height="100%" fill="#fff"/>', $svg, 1);
}

/** Rows of true (dark) and false (light), without the border. For tests. */
function qr_matrix(string $text): array
{
    $qr = new QRCode(new QROptions(['eccLevel' => EccLevel::M, 'addQuietzone' => false]));
    $qr->addByteSegment($text);

    return $qr->getQRMatrix()->getBooleanMatrix();
}

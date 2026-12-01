<?php
// The member's own QR code as an image.
define('PASSIVE_REQUEST', true);   // refreshing the picture must not keep the login alive
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/card.php';
require __DIR__ . '/../services/qr.php';

$user = require_login();
$key = card_key();

if ($key === null) {
    fail(503, 'The QR key is not set up.');
}

$publicId = row_of('SELECT public_id FROM dbo.libsys_users WHERE user_id = ?', [$user['user_id']])['public_id'];

header('Content-Type: image/svg+xml');
echo qr_svg(make_card_code($publicId, time(), $key));

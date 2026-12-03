<?php
// Finds the classes of the libraries in lib/ (code by others, unchanged), so no Composer is needed.
// Each namespace maps to its folder: chillerlan\QRCode\Output\QRMarkupSVG => lib/php-qrcode/src/Output/QRMarkupSVG.php

const LIBRARY_FOLDERS = [
    'chillerlan\\QRCode\\' => __DIR__ . '/../lib/php-qrcode/src/',
    'chillerlan\\Settings\\' => __DIR__ . '/../lib/php-settings-container/src/',
];

spl_autoload_register(function (string $class): void {
    foreach (LIBRARY_FOLDERS as $prefix => $folder) {
        if (str_starts_with($class, $prefix)) {
            $file = $folder . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

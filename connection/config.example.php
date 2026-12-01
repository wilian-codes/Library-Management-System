<?php
// Copy this file to config.php and fill it in. config.php is git-ignored: never commit it.

return [
    'db' => [
        'server'   => '',   // e.g. 'SERVER\INSTANCE' or '192.0.2.10,1433'
        'database' => '',
        'username' => '',   // leave username AND password empty to use Windows login
        'password' => '',

        // The training server may use a self-signed certificate, which ODBC Driver 18
        // rejects by default. Keep the connection encrypted, but trust that certificate.
        'trust_server_certificate' => true,
    ],

    // The address used in email links. Never taken from the request, because a visitor can fake that.
    'app_url' => 'http://localhost/your_folder/libsys',

    // The mock email account. While host is empty, emails are saved in storage/mail instead of sent.
    'smtp' => [
        'host' => '',             // e.g. 'smtp.gmail.com'
        'port' => 587,            // 587 for tls, 465 for ssl
        'encryption' => 'tls',    // 'tls' or 'ssl', never unencrypted
        'username' => '',
        'password' => '',         // Gmail needs an app password
        'from_email' => '',       // usually the same as username
        'from_name' => 'LRN Library',
    ],

    // PayMongo, TEST MODE ONLY. Anything that doesn't start with sk_test_ is ignored.
    'paymongo_secret_key' => '',

    // Signs the QR library cards. At least 32 random characters. Changing it only makes open cards refresh.
    'qr_key' => '',

    // Optional Google Books API key. Without one, the ISBN lookup shares a small public quota that is often used up.
    'google_books_key' => '',

    // Password for every mock account, only used by database/seed_mock_data.php. Not one you use elsewhere.
    'seed_password' => '',
];

<?php
// Looks an ISBN up in Google Books. Changes nothing.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/isbn.php';

api_guard('LIBRARIAN');
session_write_close();   // Google may be slow, so don't make this person's other pages wait

$isbn = normal_isbn(clean_text($_POST['isbn'] ?? ''));

send_json($isbn === null ? ['error' => 'This is not a valid ISBN. Check the digits.'] : lookup_isbn($isbn));

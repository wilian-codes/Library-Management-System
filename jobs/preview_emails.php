<?php
// Writes every kind of email as an HTML file, to look at the design without sending anything:
//   php jobs/preview_emails.php
// The files go to storage/mail/preview (git-ignored). Open them in a browser. The texts are made-up examples.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Manila');

foreach (['connection/database', 'services/http', 'services/settings', 'services/notifications'] as $file) {
    require_once __DIR__ . "/../$file.php";
}

$due = date('M j, Y', strtotime('+14 days'));
$soon = date('M j, Y', strtotime('+2 days'));
$pickup = date('M j, Y', strtotime('+3 days'));

// [type, title, body], written the way the app writes them
$examples = [
    ['CHECKOUT_RECEIPT', 'Checkout receipt', "Receipt no.: CO-" . date('ymd') . "-000042\nDate: " . date('M j, Y, g:i A') . "\nCard no.: 3F2A-91C0-7B44\nServed by: Lia S.\n\nBooks you borrowed:\n1. Bread: A Baker's Book of Techniques and Recipes (BAKE 1, barcode LIB000001): Due $due\n2. The Professional Pastry Chef (PSTR 4, barcode LIB000031): Picked up, due $due\n\nBooks this time: 2\nBooks out now: 2\nRenewals left: 1\nDue date: $due, 11:59 PM\n\nReturn the books at the desk and wait for your return receipt. Renew online before the due date."],
    ['RETURN_RECEIPT', 'Return receipt', "Receipt no.: RT-" . date('ymd') . "-000042\nDate: " . date('M j, Y, g:i A') . "\nCard no.: 3F2A-91C0-7B44\nServed by: Lia S.\n\nBooks you returned:\n1. Bread: A Baker's Book of Techniques and Recipes (BAKE 1, barcode LIB000001): On time\n2. The Professional Pastry Chef (PSTR 4, barcode LIB000031): 2 days late\n\nBooks returned: 2\nReturned late: 1\nBooks still out: 0\n\nKeep this receipt. No receipt means not returned."],
    ['PAYMENT_RECEIPT', 'Payment receipt', "Receipt no.: OR-" . date('ymd') . "-000007\nDate: " . date('M j, Y, g:i A') . "\nCard no.: 3F2A-91C0-7B44\nServed by: Lia S.\n\nWhat you paid for:\n1. Membership, 1 year: " . date('M j, Y') . ' to ' . date('M j, Y', strtotime('+1 year')) . ", ₱500.00\n\nMethod: Cash\nAmount paid: ₱500.00\n\nThank you. You can borrow from today until the membership ends."],
    ['READY_FOR_PICKUP', 'Ready for pickup', "Ready at the desk until $pickup:\nChocolates and Confections (PSTR 12)"],
    ['REQUEST_CANCELLED', 'Request cancelled', "Your membership ended, so this request was cancelled. Renew to request again.\nChocolates and Confections"],
    ['REQUEST_DECLINED', 'Request declined', 'Chocolates and Confections could not be found on the shelf. You can request it again later.'],
    ['DUE_SOON', 'Due soon', "Due $soon:\nOn Food and Cooking (COOK 41)\n\nYou can renew them once, online."],
    ['OVERDUE', 'Overdue', "These were due " . date('M j, Y', strtotime('-1 day')) . ". Please return them at the desk:\nOn Food and Cooking (COOK 41)"],
    ['BOOK_LOST', 'Book marked lost', 'On Food and Cooking (COOK 41) is now marked lost. Replace it by ' . date('M j, Y', strtotime('+30 days')) . ', or bring it back to the desk.'],
    ['MISSED_PICKUP', 'Missed pickup', "You did not pick up by " . date('M j, Y', strtotime('-1 day')) . ":\nChocolates and Confections\n\nMissed pickup 1 of 3."],
    ['FOUND_ON_FLOOR', 'We found your book', "We found this in the library and checked it in:\nOn Food and Cooking (COOK 41), on a cart\n\nNext time, please bring it to the desk."],
    ['PENALTY_ISSUED', 'Penalty: suspension', 'A book came back 5 days late, so you cannot borrow until ' . date('M j, Y', strtotime('+5 days')) . '.'],
    ['SUSPENSION_ENDED', 'Suspension ended', 'Your suspension is over.'],
    ['MEMBERSHIP_ENDING', 'Membership ending', 'Your membership ends ' . date('M j, Y', strtotime('+7 days')) . '. Renew it at the desk to keep borrowing.'],
];

$folder = __DIR__ . '/../storage/mail/preview';
if (!is_dir($folder) && !mkdir($folder, 0700, true)) {
    echo 'Could not create storage/mail/preview', PHP_EOL;
    exit(1);
}

$write = function (string $name, string $html) use ($folder): void {
    file_put_contents("$folder/$name.html", $html);
    echo "  $name.html", PHP_EOL;
};

echo 'Written to storage/mail/preview:', PHP_EOL;
foreach ($examples as [$type, $title, $body]) {
    [$label, $buttonText, $page] = NOTIFICATION_MAIL[$type];
    // Emails start with a greeting (services/notifications.php)
    $write(strtolower($type), mail_html($title, "Hello Ana,\n\n$body", $label, [$buttonText, mail_link($page)], mail_library()));
}

$write('verify_email', mail_html('Your code for ' . setting('library_name'), "Your code to verify this email:\r\n\r\n482915\r\n\r\nType it on the library website, on the page that asked for it. If you closed that page, log in and it opens again.\r\n\r\nIt works for 15 minutes. Never share it: library staff will never ask for it.\r\n\r\nIf you did not sign up, ignore this email. Nothing happens without the code.", 'Welcome', null, mail_library()));
$link = mail_link('auth/reset_password.php?token=example');
$write('reset_password', mail_html('Choose a password for ' . setting('library_name'), "You asked to reset your password.\r\n\r\nTo choose a new password, open this link:\r\n\r\n$link\r\n\r\nIt works for 30 minutes. If this was not you, ignore this email.", 'Your account', ['Choose a password'], mail_library()));
$write('password_changed', mail_html('Your password was changed', 'Your ' . setting('library_name') . ' password was changed. If this was not you, ask at the library desk.', 'Your account', null, mail_library()));
$write('hr_referral', mail_html('Library referral', "Mark Reyes (E-0012) did not replace this library book in time:\r\nOn Food and Cooking (COOK 41)", 'For HR', null, mail_library()));

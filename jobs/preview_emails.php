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
    ['CHECKOUT_RECEIPT', 'Checkout receipt', "Due $due:\nBread: A Baker's Book of Techniques and Recipes (BAKE 1)\nThe Professional Pastry Chef (PSTR 4)"],
    ['RETURN_RECEIPT', 'Return receipt', "Returned today:\nBread: A Baker's Book of Techniques and Recipes (BAKE 1), on time\nThe Professional Pastry Chef (PSTR 4), 2 days late"],
    ['PAYMENT_RECEIPT', 'Payment receipt', "Membership, 1 year:\n₱500.00, paid online\nValid until " . date('M j, Y', strtotime('+1 year'))],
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
    $write(strtolower($type), mail_html($title, $body, $label, [$buttonText, mail_link($page)], mail_library()));
}

$link = mail_link('auth/verify_email.php?token=example');
$write('verify_email', mail_html('Verify your email for ' . setting('library_name'), "Open this link and enter your password to finish signing up:\r\n\r\n$link\r\n\r\nIt works for 24 hours. If you did not sign up, ignore this email.", 'Welcome', ['Verify my email'], mail_library()));
$link = mail_link('auth/reset_password.php?token=example');
$write('reset_password', mail_html('Choose a password for ' . setting('library_name'), "You asked to reset your password.\r\n\r\nTo choose a new password, open this link:\r\n\r\n$link\r\n\r\nIt works for 30 minutes. If this was not you, ignore this email.", 'Your account', ['Choose a password'], mail_library()));
$write('password_changed', mail_html('Your password was changed', 'Your ' . setting('library_name') . ' password was changed. If this was not you, ask at the library desk.', 'Your account', null, mail_library()));
$write('hr_referral', mail_html('Library referral', "Mark Reyes (E-0012) did not replace this library book in time:\r\nOn Food and Cooking (COOK 41)", 'For HR', null, mail_library()));

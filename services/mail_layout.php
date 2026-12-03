<?php
// The look of every email: black, white and the logo pink, like the app.
// Emails are written as plain text everywhere else; this turns that text into the HTML version.
// Email programs ignore style sheets, so the styles are on each tag, the layout is tables, and there are no images.

/** HTML-escapes for emails (this file also runs without the app's helpers). */
function mail_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** A link alone on its line, e.g. a verification link. */
function is_mail_link(string $line): bool
{
    return preg_match('#^https?://\S+$#D', trim($line)) === 1;
}

/** A pink button. The full address is also written under it, for mail programs that block buttons. */
function mail_button(string $label, string $url): string
{
    $label = mail_escape($label);
    $href = mail_escape($url);

    return <<<HTML
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0 8px"><tr><td style="border-radius:999px;background:#18151a">
<a href="$href" style="display:inline-block;padding:13px 26px;border-radius:999px;color:#ffffff;font-weight:700;font-size:15px;text-decoration:none">$label</a>
</td></tr></table>
<p style="margin:0 0 18px;color:#8a8289;font-size:12px;line-height:1.5">If the button does not work, copy this link into your browser:<br><a href="$href" style="color:#8a8289;word-break:break-all">$href</a></p>
HTML;
}

/** The button at the end of a message: optional, since the email already says everything. Quieter than a needed link. */
function mail_soft_button(string $label, string $url): string
{
    $label = mail_escape($label);
    $href = mail_escape($url);

    return <<<HTML
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:22px 0 0;border-top:1px solid #ece8ea"><tr><td style="padding-top:18px">
<p style="margin:0 0 10px;color:#645d64;font-size:13px;line-height:1.5">Everything is in this email. If you want, you can also see it on the library website:</p>
<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="border-radius:999px;border:1px solid #cfc6cb;background:#ffffff">
<a href="$href" style="display:inline-block;padding:10px 20px;border-radius:999px;color:#18151a;font-weight:600;font-size:14px;text-decoration:none">$label</a>
</td></tr></table>
</td></tr></table>
HTML;
}

/** "Receipt no.: CO-261203-000042": a short name, a colon, a value. */
function is_mail_pair(string $line): bool
{
    return preg_match('/^[^:]{1,24}: \S/u', $line) === 1 && !is_mail_link($line);
}

/**
 * One paragraph of the plain text. "Due Dec 16:" followed by lines becomes a heading with a list,
 * and lines that are all "Name: value" become a table of two columns. That is how receipts are written.
 */
function mail_paragraph(string $paragraph, string $buttonText): string
{
    $lines = array_values(array_filter(array_map('trim', explode("\n", $paragraph)), fn(string $line): bool => $line !== ''));

    if (count($lines) === 1 && is_mail_link($lines[0])) {
        return mail_button($buttonText, $lines[0]);
    }

    // A code alone on its line (email verification): big, spaced digits in a box, easy to read and type.
    if (count($lines) === 1 && preg_match('/^\d{6}$/D', $lines[0]) === 1) {
        return '<p style="margin:4px 0 20px;padding:16px;border-radius:12px;background:#fdeef0;text-align:center;'
            . 'font:700 32px/1.2 Consolas,Menlo,monospace;letter-spacing:10px;color:#18151a">' . mail_escape($lines[0]) . '</p>';
    }

    if (count($lines) > 1 && count(array_filter($lines, 'is_mail_pair')) === count($lines)) {
        $rows = '';
        foreach ($lines as $index => $line) {
            [$name, $value] = explode(': ', $line, 2);
            $border = $index === 0 ? '' : 'border-top:1px solid #ece8ea;';
            $rows .= '<tr><td style="' . $border . 'padding:9px 14px;color:#645d64;font-size:13px;white-space:nowrap">' . mail_escape($name)
                . '</td><td align="right" style="' . $border . 'padding:9px 14px;font-size:14px;font-weight:600">' . mail_escape($value) . '</td></tr>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #ece8ea;border-radius:12px;border-collapse:separate">' . $rows . '</table>';
    }

    if (count($lines) > 1 && str_ends_with($lines[0], ':')) {
        $rows = '';
        foreach (array_slice($lines, 1) as $index => $line) {
            $border = $index === 0 ? '' : 'border-top:1px solid #ece8ea;';
            $rows .= '<tr><td style="' . $border . 'padding:11px 14px;font-size:14px;line-height:1.45">' . mail_escape($line) . '</td></tr>';
        }

        return '<p style="margin:18px 0 8px;font-weight:700;font-size:15px">' . mail_escape(rtrim($lines[0], ':')) . '</p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #ece8ea;border-radius:12px;background:#faf8f9;border-collapse:separate">' . $rows . '</table>';
    }

    return '<p style="margin:0 0 14px;font-size:15px;line-height:1.6">' . implode('<br>', array_map('mail_escape', $lines)) . '</p>';
}

/**
 * The whole email.
 * $label is the small word above the title (Receipt, Reminder...). $button is [text, url] for a button at the end;
 * a link alone on its own line in $body becomes a button too, called $button[0] or "Open the link".
 */
function mail_html(string $subject, string $body, string $label = '', ?array $button = null, array $library = []): string
{
    $body = str_replace("\r\n", "\n", trim($body));
    $buttonText = $button[0] ?? 'Open the link';
    $paragraphs = preg_split("/\n\s*\n/", $body) ?: [];
    $hasLink = false;
    $content = '';

    foreach ($paragraphs as $paragraph) {
        $hasLink = $hasLink || is_mail_link(trim($paragraph));
        $content .= mail_paragraph($paragraph, $buttonText);
    }
    if ($button !== null && isset($button[1]) && !$hasLink) {
        $content .= mail_soft_button($button[0], $button[1]);
    }

    $name = mail_escape($library['name'] ?? 'Library');
    $title = mail_escape($subject);
    // The grey preview line in the inbox list: the first line of the text.
    $preview = mail_escape(mb_substr(strtok($body, "\n") ?: $subject, 0, 120));
    $eyebrow = $label === '' ? '' : '<p style="margin:0 0 6px;color:#b4566a;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase">' . mail_escape($label) . '</p>';
    $contact = implode(' · ', array_map('mail_escape', array_filter([$library['hours'] ?? '', $library['email'] ?? '', $library['phone'] ?? ''])));
    $contactLine = $contact === '' ? '' : "<p style=\"margin:0 0 6px\">$contact</p>";

    return <<<HTML
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>$title</title></head>
<body style="margin:0;padding:0;background:#f3f0f1;color:#18151a;font-family:'Segoe UI',Inter,Arial,sans-serif">
<div style="display:none;max-height:0;overflow:hidden;opacity:0">$preview</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f0f1"><tr><td align="center" style="padding:28px 14px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px">
<tr><td style="padding:0 6px 14px">
<table role="presentation" cellpadding="0" cellspacing="0"><tr>
<td style="width:34px;height:34px;border-radius:50%;background:#18151a;color:#f8ced3;font-weight:800;font-size:15px;text-align:center;vertical-align:middle">L</td>
<td style="padding-left:10px;font-weight:700;font-size:15px;color:#18151a">$name</td>
</tr></table>
</td></tr>
<tr><td style="border-radius:20px;background:#ffffff;border:1px solid #ece8ea;overflow:hidden">
<div style="height:6px;background:#f8ced3;border-radius:20px 20px 0 0"></div>
<div style="padding:28px 28px 24px">
$eyebrow<h1 style="margin:0 0 18px;font-size:23px;line-height:1.25;color:#18151a">$title</h1>
$content
</div>
</td></tr>
<tr><td style="padding:18px 10px;color:#8a8289;font-size:12px;line-height:1.6;text-align:center">
<p style="margin:0 0 6px;font-weight:700;color:#645d64">$name</p>
$contactLine
<p style="margin:0">This email was sent automatically. Please don't reply; ask at the library desk instead.</p>
</td></tr>
</table>
</td></tr></table>
</body>
</html>
HTML;
}

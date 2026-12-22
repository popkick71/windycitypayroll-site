<?php
// Windy City Payroll quote form handler.
// Receives the POST from contact.html and emails the request to the site owner.
// Delivery uses the host's PHP mail(), the same path the other forms on this
// hosting account use. No passwords or SMTP credentials are needed or stored here.

ini_set('display_errors', '0');
ini_set('html_errors', '0');
header('Cache-Control: no-store');
@set_time_limit(60);
ob_start();

define('WCP_TO', 'db@burkefutures.com');
define('WCP_FROM_EMAIL', 'db@burkefutures.com');
define('WCP_FROM_NAME', 'Windy City Payroll Website');
define('WCP_SUBJECT', 'New Windy City Payroll quote request');
// Blind copy of each request to the assistant's inbox (added Dec 15, 2026).
define('WCP_BCC', 'db-4xhgwb@mail.grokbot.com');

function wcp_redirect($location)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Location: ' . $location, true, 303);
    exit;
}

function wcp_fail()
{
    wcp_redirect('contact.html?error=1');
}

if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') !== 'POST') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Allow: POST');
    header('Location: contact.html', true, 303);
    exit;
}

if ((int) (isset($_SERVER['CONTENT_LENGTH']) ? $_SERVER['CONTENT_LENGTH'] : 0) > 30000) {
    wcp_fail();
}

// Honeypot: real visitors never see or fill "website". Bots that fill it get a
// normal-looking thank-you page, but no email is sent.
$honeypot = isset($_POST['website']) ? $_POST['website'] : '';
if (!is_string($honeypot) || trim($honeypot) !== '') {
    wcp_redirect('thanks.html');
}

// Time check (added Dec 15, 2026): contact.html fills the hidden "t0" field
// with the page-load time (seconds) using a tiny inline script. Drop the
// submission silently (thank-you page, no email) if t0 is missing, not a
// plain number, in the future, less than 4 seconds old, or over 24 hours old.
// Visitors without JavaScript never fill t0, so their submissions are dropped
// the same way.
$t0 = isset($_POST['t0']) ? $_POST['t0'] : '';
$t0ok = is_string($t0) && preg_match('/^\d{9,11}(\.\d+)?$/', trim($t0)) === 1;
if ($t0ok) {
    $elapsed = microtime(true) - (float) trim($t0);
    $t0ok = $elapsed >= 4 && $elapsed <= 86400;
}
if (!$t0ok) {
    wcp_redirect('thanks.html');
}

// Read, length-check and clean one field. Single-line fields reject line breaks
// and control characters (header-injection attempts) instead of stripping them.
function wcp_field($key, $maxLength, $singleLine)
{
    $value = isset($_POST[$key]) ? $_POST[$key] : '';
    if (!is_string($value) || strlen($value) > $maxLength) {
        wcp_fail();
    }
    if (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8')) {
        wcp_fail();
    }
    if ($singleLine && preg_match('/[\r\n\x00-\x1F\x7F]/', $value)) {
        wcp_fail();
    }
    $value = str_replace(array("\r\n", "\r"), "\n", $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    return trim(strip_tags($value));
}

$name     = wcp_field('name', 120, true);
$business = wcp_field('business', 200, true);
$email    = wcp_field('email', 254, true);
$phone    = wcp_field('phone', 40, true);
$employees = wcp_field('employees', 60, true);
$states   = wcp_field('states', 200, true);
$stage    = wcp_field('stage', 120, true);
$current  = wcp_field('current_provider', 200, true);
$message  = wcp_field('message', 5000, false);

if ($name === '' || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    wcp_fail();
}
// Belt and braces against header injection in the Reply-To address.
if (preg_match('/[\r\n,;<>"\s]/', $email)) {
    wcp_fail();
}

// Light link filter (added Dec 15, 2026): drop silently if the message holds
// 3 or more URLs (http://, https:// or www.).
if (preg_match_all('~(?:https?://|www\.)[^\s]+~i', $message) >= 3) {
    wcp_redirect('thanks.html');
}

function wcp_or_blank($v)
{
    return $v !== '' ? $v : '(not provided)';
}

$body = "New quote request from the Windy City Payroll website\n"
    . "=====================================================\n\n"
    . 'Name:                     ' . $name . "\n"
    . 'Business:                 ' . wcp_or_blank($business) . "\n"
    . 'Email:                    ' . $email . "\n"
    . 'Phone:                    ' . wcp_or_blank($phone) . "\n"
    . 'Number of employees:      ' . wcp_or_blank($employees) . "\n"
    . 'State(s):                 ' . wcp_or_blank($states) . "\n"
    . 'Where they are:           ' . wcp_or_blank($stage) . "\n"
    . 'Current payroll provider: ' . wcp_or_blank($current) . "\n\n"
    . "Message:\n" . ($message !== '' ? $message : '(not provided)') . "\n\n"
    . "---\n"
    . "Reply to this email to answer " . $name . " directly.\n"
    . 'Submitted: ' . gmdate('Y-m-d H:i') . " UTC\n";

$headers = 'From: ' . WCP_FROM_NAME . ' <' . WCP_FROM_EMAIL . ">\r\n"
    . 'Reply-To: ' . $email . "\r\n"
    . 'Bcc: ' . WCP_BCC . "\r\n"
    . "MIME-Version: 1.0\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\n"
    . 'X-Mailer: WCP-Quote-Form';

$sent = false;
if (function_exists('mail')) {
    $sent = @mail(WCP_TO, WCP_SUBJECT, $body, $headers, '-f' . WCP_FROM_EMAIL);
    if (!$sent) {
        // Some hosts disallow the -f envelope parameter; retry without it.
        $sent = @mail(WCP_TO, WCP_SUBJECT, $body, $headers);
    }
}

if ($sent) {
    wcp_redirect('thanks.html');
}
@error_log('WCP quote form: mail() failed');
wcp_fail();

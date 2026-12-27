<?php
/**
 * Order form handler: validates the order and emails it.
 *
 * Uses PHP mail() where the host allows it. Where mail() is disabled, it logs in to a
 * mailbox over SMTP, using settings kept one folder above the website so that they are
 * never web-accessible or committed. File ../rfm-mail-config.php:
 *
 *   <?php
 *   return [
 *       'host'     => 'mail.rajshahifruitsmart.bd',
 *       'port'     => 465,
 *       'username' => 'orders@rajshahifruitsmart.bd',
 *       'password' => 'the mailbox password',
 *   ];
 */

const ORDER_TO = 'rajshahifruitsmart@gmail.com';
// Set this to a mailbox on your own domain (e.g. orders@yourdomain.com) for better
// inbox delivery. Left empty, no-reply@<current domain> is used.
const ORDER_FROM = '';

const FREE_DELIVERY_FROM = 3000;
const DISCOUNT_PERCENT = 10; // New Year offer on every product
const MAX_ORDERS_PER_HOUR = 10; // per visitor IP

// Regular prices before the discount, per kg unless a third value names another unit. Keep in step with the price list and order form in index.html.
const PRODUCTS = [
    'gol-patali'    => ['গোল পাটালি গুড়', 450],
    'fuel-patali'   => ['ফুয়েল পাটালি গুড়', 450],
    'danadar-gur'   => ['দানাদার গুড়', 450],
    'bij-gur'       => ['বিজ গুড় / চকলেট গুড়', 500],
    'combo-pack'    => ['ফ্যামিলি কম্বো প্যাক (২.৫ কেজি)', 1200, 'প্যাক'],
    'kumra-bori'    => ['চাল কুমড়ার বড়ি', 750],
    'chalta-achar'  => ['চালতা আচার', 450],
    'tetul-achar'   => ['তেঁতুল আচার', 450],
    'boroi-achar'   => ['বড়ই আচার', 450],
    'rosun-achar'   => ['রসুন আচার', 450],
    'mixed-achar'   => ['তেঁতুল-বড়ই মিক্সড আচার', 450],
    'amsotto-achar' => ['আমসত্ব আচার', 450],
];

function respond(int $status, bool $ok, string $message, array $extra = [])
{
    http_response_code($status);
    if (wants_json()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    } else {
        // Fallback for visitors without JavaScript.
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<body style="font-family:sans-serif;max-width:32rem;margin:4rem auto;padding:0 1rem">'
            . '<p>' . e($message) . '</p><p><a href="index.html#order">← ফিরে যান</a></p>';
    }
    exit;
}

// strpos() rather than str_contains() so the file also runs on PHP 7.
function wants_json(): bool
{
    return strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function field(string $name, int $maxLength): string
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value) || !preg_match('//u', $value)) {
        return '';
    }
    $value = trim(preg_replace('/[^\P{C}\n\x{200C}\x{200D}]+/u', '', str_replace("\r", '', $value)));
    preg_match('/^.{0,' . $maxLength . '}/us', $value, $m);
    return $m[0] ?? '';
}

function english_digits(string $value): string
{
    return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                          '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
}

function taka(float $amount): string
{
    return '৳ ' . number_format($amount, 0);
}

// Only orders that were actually emailed count, so a mail failure does not lock the customer out.
// Pass true to record one.
function rate_limited(bool $record = false): bool
{
    $file = sys_get_temp_dir() . '/rfm_order_' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $since = time() - 3600;
    $hits = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $hits = array_values(array_filter($hits, function ($t) use ($since) {
        return $t > $since;
    }));
    if (count($hits) >= MAX_ORDERS_PER_HOUR) {
        return true;
    }
    if ($record) {
        $hits[] = time();
        @file_put_contents($file, json_encode($hits), LOCK_EX);
    }
    return false;
}

// Sends over an implicit-TLS SMTP connection (port 465). $message is the full headers and body.
function smtp_send(array $config, string $to, string $message): bool
{
    $socket = @stream_socket_client("ssl://{$config['host']}:{$config['port']}", $errno, $error, 15);
    if (!$socket) {
        error_log("SMTP connect failed: {$errno} {$error}");
        return false;
    }
    stream_set_timeout($socket, 15);

    // Sends a command (none for the greeting) and checks the reply code.
    $step = function (string $command, int $expect, string $label) use ($socket): bool {
        if ($command !== '') {
            fwrite($socket, $command . "\r\n");
        }
        do {
            $line = (string) fgets($socket, 1024);
        } while (isset($line[3]) && $line[3] === '-');
        if ((int) $line === $expect) {
            return true;
        }
        error_log("SMTP {$label} failed: " . trim($line));
        return false;
    };

    $sent = $step('', 220, 'greeting')
        && $step('EHLO localhost', 250, 'EHLO')
        && $step('AUTH LOGIN', 334, 'AUTH')
        && $step(base64_encode($config['username']), 334, 'username')
        && $step(base64_encode($config['password']), 235, 'password')
        && $step("MAIL FROM:<{$config['username']}>", 250, 'MAIL FROM')
        && $step("RCPT TO:<{$to}>", 250, 'RCPT TO')
        && $step('DATA', 354, 'DATA')
        // A line holding only "." ends the message, so double any leading dot.
        && $step(preg_replace('/^\./m', '..', rtrim($message)) . "\r\n.", 250, 'message');

    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return $sent;
}

function send_order(string $subject, string $body, array $headers): bool
{
    // A disabled function is undefined on PHP 8, so calling it would be a fatal error.
    if (function_exists('mail')) {
        return mail(ORDER_TO, $subject, $body, $headers);
    }

    $file = dirname(__DIR__) . '/rfm-mail-config.php';
    $config = is_file($file) ? require $file : null;
    if (!is_array($config) || empty($config['host']) || empty($config['username']) || empty($config['password'])) {
        error_log("mail() is disabled and SMTP is not configured in {$file}");
        return false;
    }

    // The sender must be the mailbox that logs in.
    $headers = [
        'Date' => date('r'),
        'From' => "Rajshahi Fruits Mart <{$config['username']}>",
        'To' => ORDER_TO,
        'Subject' => $subject,
        'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . substr(strrchr($config['username'], '@'), 1) . '>',
    ] + $headers;
    $head = '';
    foreach ($headers as $name => $value) {
        $head .= "{$name}: {$value}\r\n";
    }

    return smtp_send($config + ['port' => 465], ORDER_TO, $head . "\r\n" . $body);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, false, 'অর্ডার ফর্ম থেকে অর্ডার করুন।');
}

// Honeypot: real visitors never see or fill this field.
if (field('website', 100) !== '') {
    respond(400, false, 'অর্ডারটি পাঠানো যায়নি।');
}

$name    = str_replace("\n", ' ', field('name', 80));
$phone   = preg_replace('/[\s\-()]+/', '', english_digits(field('phone', 25)));
$address = field('address', 400);
$note    = field('note', 500);

if ($name === '') {
    respond(422, false, 'আপনার নাম লিখুন।');
}
if (!preg_match('/^(?:\+?88)?(01[3-9]\d{8})$/', $phone, $m)) {
    respond(422, false, 'সঠিক ১১ সংখ্যার মোবাইল নম্বর লিখুন (যেমন 01XXXXXXXXX)।');
}
$phone = $m[1];
if ($address === '') {
    respond(422, false, 'সম্পূর্ণ ঠিকানা লিখুন।');
}

$quantities = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
$items = [];
$subtotal = 0; // at regular prices
$payable = 0;  // after the discount
foreach (PRODUCTS as $id => $product) {
    [$label, $regular] = $product;
    $unit = $product[2] ?? 'কেজি';
    $raw = $quantities[$id] ?? '';
    $qty = is_string($raw) ? round((float) english_digits($raw), 2) : 0;
    if ($qty <= 0) {
        continue;
    }
    if ($unit === 'প্যাক' && floor($qty) != $qty) {
        respond(422, false, 'কম্বো প্যাকের সংখ্যা পূর্ণ সংখ্যায় দিন (যেমন ১, ২)।');
    }
    if ($qty > 500) {
        respond(422, false, '৫০০ কেজির বেশি অর্ডারের জন্য Messenger-এ যোগাযোগ করুন।');
    }
    $price = $regular * (100 - DISCOUNT_PERCENT) / 100;
    $total = $qty * $price;
    $subtotal += $qty * $regular;
    $payable += $total;
    $items[] = ['id' => $id, 'name' => $label, 'qty' => $qty, 'unit' => $unit, 'regular' => $regular, 'price' => $price, 'total' => $total];
}
if (!$items) {
    respond(422, false, 'অন্তত একটি পণ্যের পরিমাণ দিন।');
}
if (rate_limited()) {
    respond(429, false, 'অনেকবার চেষ্টা করা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।');
}

// Whole taka, so the lines in the email add up.
$subtotal = round($subtotal);
$payable = round($payable);
$freeDelivery = $payable >= FREE_DELIVERY_FROM;

$date = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
$orderId = 'RFM-' . $date->format('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

// ---------- Email ----------
$cell = 'padding:10px 12px;border:1px solid #d9eedb;';

$rows = '';
foreach ($items as $i => $item) {
    $rows .= '<tr>'
        . "<td style=\"{$cell}\">" . ($i + 1) . '. ' . e($item['name']) . '</td>'
        . "<td style=\"{$cell}text-align:center\">" . $item['qty'] . ' ' . $item['unit'] . '</td>'
        . "<td style=\"{$cell}text-align:right\">" . '<del style="color:#888">' . taka($item['regular']) . '</del> ' . taka($item['price']) . '</td>'
        . "<td style=\"{$cell}text-align:right\">" . taka($item['total']) . '</td>'
        . '</tr>';
}

$customer = [
    'নাম (Name)'       => e($name),
    'ফোন (Phone)'      => '<a href="tel:' . $phone . '">' . $phone . '</a>',
    'ঠিকানা (Address)' => nl2br(e($address)),
];
if ($note !== '') {
    $customer['নোট (Note)'] = nl2br(e($note));
}
$customerRows = '';
foreach ($customer as $label => $value) {
    $customerRows .= "<tr><td style=\"{$cell}width:35%;background:#eff8f0;font-weight:bold\">{$label}</td>"
        . "<td style=\"{$cell}\">{$value}</td></tr>";
}

$totals = '<p style="text-align:right;margin:12px 0 0">পণ্যের মোট (Subtotal): ' . taka($subtotal) . '</p>'
    . '<p style="text-align:right;margin:8px 0 0">ছাড় (Discount ' . DISCOUNT_PERCENT . '%): − ' . taka($subtotal - $payable) . '</p>'
    . '<p style="text-align:right;margin:8px 0 0;font-size:20px;font-weight:bold;color:#207030">মোট (Total): ' . taka($payable) . '</p>'
    . '<p style="text-align:right;margin:4px 0 0">ডেলিভারি (Delivery): ' . ($freeDelivery ? 'ফ্রি (Free)' : 'জেলা অনুযায়ী চার্জ যোগ হবে (to be added)') . '</p>';

$table = 'width:100%;border-collapse:collapse;font-size:14px';
$html = '<!DOCTYPE html><html><body style="margin:0;padding:16px;background:#f6f0dc;font-family:Arial,sans-serif;color:#092113">'
    . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden">'
    . '<div style="background:#207030;color:#ffffff;padding:20px 24px">'
    . '<h2 style="margin:0">নতুন অর্ডার (New Order)</h2>'
    . "<p style=\"margin:6px 0 0\">{$orderId} · " . $date->format('d M Y, h:i A') . '</p></div>'
    . '<div style="padding:24px">'
    . '<h3 style="margin:0 0 8px">ক্রেতার তথ্য (Customer)</h3>'
    . "<table style=\"{$table}\">{$customerRows}</table>"
    . '<h3 style="margin:24px 0 8px">পণ্য (Products)</h3>'
    . "<table style=\"{$table}\"><tr style=\"background:#eff8f0\">"
    . "<th style=\"{$cell}text-align:left\">পণ্য</th><th style=\"{$cell}\">পরিমাণ</th>"
    . "<th style=\"{$cell}text-align:right\">দর</th><th style=\"{$cell}text-align:right\">দাম</th></tr>"
    . $rows . '</table>'
    . $totals
    . '<p style="margin:24px 0 0;font-size:13px;color:#555">পেমেন্ট: ক্যাশ অন ডেলিভারি (Cash on Delivery)</p>'
    . '</div></div></body></html>';

$host = preg_replace('/^www\.|:\d+$/', '', strtolower($_SERVER['HTTP_HOST'] ?? ''));
if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host)) {
    $host = 'rajshahifruitsmart.bd';
}
$from = ORDER_FROM !== '' ? ORDER_FROM : 'no-reply@' . $host;

$subject = '=?UTF-8?B?' . base64_encode("নতুন অর্ডার {$orderId} — " . taka($payable)) . '?=';
$headers = [
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/html; charset=UTF-8',
    'Content-Transfer-Encoding' => 'base64',
    'From' => "Rajshahi Fruits Mart <{$from}>",
];

if (!send_order($subject, chunk_split(base64_encode($html)), $headers)) {
    error_log("Order {$orderId}: email could not be sent");
    respond(500, false, 'দুঃখিত, অর্ডারটি পাঠানো যায়নি। অনুগ্রহ করে Messenger-এ মেসেজ করুন।');
}

rate_limited(true);

if (!wants_json()) {
    header('Location: thank-you.html', true, 303);
    exit;
}

respond(200, true, "ধন্যবাদ! আপনার অর্ডার ({$orderId}) পেয়েছি। আমরা শীঘ্রই ফোন করে নিশ্চিত করব।", [
    'orderId' => $orderId,
    'total' => $payable,
    'items' => array_map(function ($i) {
        return ['id' => $i['id'], 'name' => $i['name'], 'price' => $i['price'], 'qty' => $i['qty']];
    }, $items),
]);

<?php
// Receives the website enquiry form.
declare(strict_types=1);
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function reply(int $code, array $body): never
{
    http_response_code($code);
    echo json_encode($body);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405, ['ok' => false, 'message' => 'Method not allowed.']);

// Hidden field that only bots fill in.
if (!empty($_POST['website'])) reply(200, ['ok' => true]);

$field = static function (string $key, int $max): string {
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
};
$name = $field('name', 120);
$email = $field('email', 160);
$phone = $field('phone', 30);
$category = $field('category', 80);
$market = $field('market', 80);
$details = $field('details', 3000);

if ($name === '' || $details === '') reply(422, ['ok' => false, 'message' => 'Please add your name and requirements.']);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) reply(422, ['ok' => false, 'message' => 'Please check your email address.']);
$digits = preg_replace('/\D/', '', $phone);
if (strlen($digits) < 8 || strlen($digits) > 15) reply(422, ['ok' => false, 'message' => 'Please enter your phone number with country code.']);

try {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $recent = db()->prepare('SELECT COUNT(*) FROM enquiries WHERE ip = ? AND created_at > ?');
    $recent->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
    if ((int) $recent->fetchColumn() >= 8) reply(429, ['ok' => false, 'message' => 'Too many enquiries. Please try again later or call us.']);

    db()->prepare('INSERT INTO enquiries (name, email, phone, category, market, details, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$name, $email, $phone, $category, $market, $details, $ip, date('Y-m-d H:i:s')]);
} catch (Throwable $e) {
    error_log('Enquiry not saved: ' . $e->getMessage());
    reply(500, ['ok' => false, 'message' => 'We could not save your enquiry.']);
}
reply(200, ['ok' => true]);

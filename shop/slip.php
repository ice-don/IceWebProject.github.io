<?php
/* slip.php – serves a payment slip only to its owner or an admin.
 * Slips are NOT in a public folder, so nobody can guess a URL. */
require_once __DIR__ . '/config.php';

$user  = require_login();
$id    = (int)($_GET['id'] ?? 0);
$order = db_fetch_one('SELECT user_id,order_slip FROM orders WHERE order_id=?', 'i', [$id]);

if ($order === null || empty($order['order_slip'])
    || ((int)$order['user_id'] !== (int)$user['user_id'] && $user['user_type'] !== 'admin')) {
    http_response_code(404);
    exit('ไม่พบไฟล์');
}

// only files inside this site folder, no path tricks
$full = realpath(__DIR__ . '/' . $order['order_slip']);
$root = realpath(__DIR__);
if ($full === false || $root === false || !str_starts_with($full, $root . DIRECTORY_SEPARATOR) || !is_file($full)) {
    http_response_code(404);
    exit('ไม่พบไฟล์');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($full);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(403);
    exit('ชนิดไฟล์ไม่ถูกต้อง');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($full);

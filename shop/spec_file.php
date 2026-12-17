<?php
/* spec_file.php – GET ?id= เปิดไฟล์สเปคที่แนบ (เจ้าของออเดอร์หรือแอดมิน) | POST แนบสเปคเพิ่มในออเดอร์ของตัวเอง */
require_once __DIR__ . '/includes/pc_lib.php';

$user = require_login();
$uid  = (int)$user['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['order_id'] ?? 0);
    $o  = db_fetch_one('SELECT order_status FROM orders WHERE order_id=? AND user_id=?', 'ii', [$id, $uid]);
    if (!$o) { http_response_code(404); exit('ไม่พบคำสั่งซื้อ'); }
    [$err, $data] = pc_attach_read($uid);
    if (!in_array($o['order_status'], ['pending', 'slip_uploaded', 'paid'], true)) $err = 'ออเดอร์นี้แนบสเปคเพิ่มไม่ได้แล้ว';
    elseif ($err === null && !$data) $err = 'กรุณาเลือกสเปคหรือไฟล์ที่จะแนบ';
    if ($err !== null) {
        flash('warning', $err);
    } else {
        try {
            pc_attach_save($id, $data);
            flash('success', 'แนบสเปคกับออเดอร์เรียบร้อยแล้ว');
        } catch (Throwable $ex) {
            error_log('attach failed: ' . $ex->getMessage());
            flash('danger', 'แนบสเปคไม่สำเร็จ กรุณาลองใหม่');
        }
    }
    redirect('order.php?id=' . $id);
}

$f = db_fetch_one('SELECT f.*, o.user_id FROM pc_order_files f JOIN orders o ON o.order_id=f.order_id WHERE f.file_id=?', 'i', [(int)($_GET['id'] ?? 0)]);
$full = $f && $f['file_path'] ? realpath(__DIR__ . '/' . $f['file_path']) : false;
$dir  = realpath(__DIR__ . '/uploads/specs');
if (!$f || ((int)$f['user_id'] !== $uid && !is_admin()) || !$full || !$dir || !str_starts_with($full, $dir . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    exit('ไม่พบไฟล์');
}
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($full));
header('Content-Length: ' . filesize($full));
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['label']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($full);

<?php
/* admin/_init.php – include first on every admin page: config + admin-only gate + helpers */
require_once __DIR__ . '/../config.php';

$admin = current_user();
if ($admin === null) {
    flash('warning', 'กรุณาเข้าสู่ระบบด้วยบัญชีผู้ดูแล');
    redirect('../login.php?next=' . urlencode('admin/index.php'));
}
if ($admin['user_type'] !== 'admin') {
    http_response_code(403);
    exit('คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
}

const UPLOAD_DIR_PRODUCT = 'ProductImage';

/** URL of a stored image relative to the admin/ folder. */
function aimg(?string $path): string
{
    return '../' . img_url($path);
}

/** Pagination bar that keeps the other query params. */
function admin_pager(int $page, int $pages): string
{
    if ($pages <= 1) {
        return '';
    }
    $url = function (int $p): string {
        $qs = $_GET;
        $qs['page'] = $p;
        return '?' . http_build_query($qs);
    };
    $h = '<nav class="mt-3"><ul class="pagination pagination-sm justify-content-center flex-wrap">';
    $h .= '<li class="page-item ' . ($page <= 1 ? 'disabled' : '') . '"><a class="page-link" href="' . e($url($page - 1)) . '">&laquo;</a></li>';
    for ($i = 1; $i <= $pages; $i++) {
        $h .= '<li class="page-item ' . ($i === $page ? 'active' : '') . '"><a class="page-link" href="' . e($url($i)) . '">' . $i . '</a></li>';
    }
    $h .= '<li class="page-item ' . ($page >= $pages ? 'disabled' : '') . '"><a class="page-link" href="' . e($url($page + 1)) . '">&raquo;</a></li>';
    return $h . '</ul></nav>';
}

/**
 * Validate and store one uploaded image into ProductImage/.
 * @param array $file one entry of $_FILES
 * @return string stored relative path (e.g. "ProductImage/KB-0001_ab12cd.jpg")
 * @throws RuntimeException with a user-readable message
 */
function save_product_image(array $file, string $code): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('อัปโหลดรูปไม่สำเร็จ (รหัสข้อผิดพลาด ' . (int)($file['error'] ?? -1) . ')');
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('รูปใหญ่เกิน 5 MB: ' . $file['name']);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('รองรับเฉพาะ JPG, PNG, WEBP: ' . $file['name']);
    }
    $dir = __DIR__ . '/../' . UPLOAD_DIR_PRODUCT;
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new RuntimeException('สร้างโฟลเดอร์ ' . UPLOAD_DIR_PRODUCT . ' ไม่ได้');
    }
    $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $code) ?: 'p';
    $name = $safe . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('บันทึกไฟล์รูปไม่สำเร็จ ตรวจสอบสิทธิ์โฟลเดอร์');
    }
    return UPLOAD_DIR_PRODUCT . '/' . $name;
}

/** Delete an image file, only if it lives inside ProductImage/ (never arbitrary paths). */
function delete_product_image_file(?string $path): void
{
    $path = (string)$path;
    if (!str_starts_with($path, UPLOAD_DIR_PRODUCT . '/') || str_contains($path, '..')) {
        return;
    }
    $full = __DIR__ . '/../' . $path;
    if (is_file($full)) {
        @unlink($full);
    }
}

/** Turn $_FILES['x'] (multiple) into a list of single-file arrays, skipping empty slots. */
function normalize_files(string $field): array
{
    $out = [];
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f['name'])) {
        return $out;
    }
    foreach ($f['name'] as $i => $_) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/** Return stock to inventory for every line of an order (call inside a transaction). */
function restock_order(int $orderId): void
{
    db_exec(
        'UPDATE product p JOIN order_detail d ON d.pro_id=p.pro_id SET p.pro_stock=p.pro_stock+d.qty WHERE d.order_id=?',
        'i',
        [$orderId]
    );
}

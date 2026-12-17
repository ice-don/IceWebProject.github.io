<?php
require_once __DIR__ . '/config.php';

$user  = require_login();
$id    = (int)($_GET['id'] ?? 0);
$order = db_fetch_one('SELECT * FROM orders WHERE order_id=? AND user_id=?', 'ii', [$id, (int)$user['user_id']]);
if ($order === null) {
    http_response_code(404);
    exit('ไม่พบคำสั่งซื้อ');
}

$canUpload = in_array($order['order_status'], ['pending', 'slip_uploaded'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canUpload) {
        flash('warning', 'คำสั่งซื้อนี้ไม่สามารถแนบสลิปได้แล้ว');
        redirect('order.php?id=' . $id);
    }

    $f = $_FILES['slip'] ?? null;
    $err = '';
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        $err = 'อัปโหลดไฟล์ไม่สำเร็จ กรุณาเลือกไฟล์สลิป';
    } elseif ($f['size'] > 5 * 1024 * 1024) {
        $err = 'ไฟล์ใหญ่เกิน 5 MB';
    } else {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if ($ext === null || @getimagesize($f['tmp_name']) === false) {
            $err = 'รองรับเฉพาะไฟล์รูปภาพ JPG, PNG หรือ WEBP';
        }
    }

    if ($err !== '') {
        flash('danger', $err);
    } else {
        $dir = __DIR__ . '/uploads/slips';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = 'slip_' . $id . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
            flash('danger', 'บันทึกไฟล์ไม่สำเร็จ ตรวจสอบสิทธิ์โฟลเดอร์ uploads/slips');
        } else {
            $old = (string)$order['order_slip'];
            db_exec(
                "UPDATE orders SET order_slip=?, order_status='slip_uploaded'
                 WHERE order_id=? AND user_id=? AND order_status IN ('pending','slip_uploaded')",
                'sii',
                ['uploads/slips/' . $name, $id, (int)$user['user_id']]
            );
            if (str_starts_with($old, 'uploads/slips/') && is_file(__DIR__ . '/' . $old)) {
                @unlink(__DIR__ . '/' . $old);   // replace previous slip
            }
            flash('success', 'แนบสลิปเรียบร้อยแล้ว รอเจ้าหน้าที่ตรวจสอบ');
            redirect('order.php?id=' . $id);
        }
    }
    redirect('payment.php?id=' . $id);
}

$page_title = 'ชำระเงิน #' . $id . ' – ' . SHOP_NAME;
[$statusLabel, $statusClass] = order_status_info($order['order_status']);
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-3">ชำระเงิน – คำสั่งซื้อ #<?= $id ?> <span class="badge bg-<?= e($statusClass) ?> fs-6"><?= e($statusLabel) ?></span></h1>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="panel">
      <h2 class="h5 fw-bold">โอนเงินเข้าบัญชี</h2>
      <table class="table table-borderless mb-2">
        <tr><th style="width:130px">ธนาคาร</th><td><?= e(BANK_NAME) ?></td></tr>
        <tr><th>เลขที่บัญชี</th><td class="fw-bold fs-5"><?= e(BANK_ACCOUNT_NO) ?></td></tr>
        <tr><th>ชื่อบัญชี</th><td><?= e(BANK_ACCOUNT_NAME) ?></td></tr>
        <tr><th>ยอดที่ต้องชำระ</th><td class="text-danger fw-bold fs-4"><?= number_format((float)$order['order_total'], 2) ?> บาท</td></tr>
      </table>
      <div class="alert alert-info small mb-0">กรุณาโอนยอดให้ตรงกับจำนวนด้านบน แล้วแนบสลิปในแบบฟอร์มด้านขวา</div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="panel">
      <h2 class="h5 fw-bold">แนบสลิปการโอนเงิน</h2>
      <?php if ($canUpload): ?>
        <?php if ($order['order_slip']): ?>
          <p class="small text-success mb-2"><i class="bi bi-check-circle me-1"></i>แนบสลิปแล้ว (แนบใหม่เพื่อเปลี่ยนไฟล์ได้)</p>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input class="form-control mb-3" type="file" name="slip" accept="image/jpeg,image/png,image/webp" required>
          <button class="btn btn-primary w-100" type="submit"><i class="bi bi-upload me-1"></i>ส่งสลิป</button>
          <div class="form-text">ไฟล์ JPG / PNG / WEBP ขนาดไม่เกิน 5 MB</div>
        </form>
      <?php else: ?>
        <p class="mb-0">คำสั่งซื้อนี้อยู่ในสถานะ "<?= e($statusLabel) ?>" ไม่สามารถแนบสลิปได้</p>
      <?php endif; ?>
    </div>
    <a href="order.php?id=<?= $id ?>" class="btn btn-link mt-2">ดูรายละเอียดคำสั่งซื้อ →</a>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

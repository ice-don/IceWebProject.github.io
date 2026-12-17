<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/pc_lib.php';

$user = require_login();
$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$order = db_fetch_one('SELECT * FROM orders WHERE order_id=? AND user_id=?', 'ii', [$id, (int)$user['user_id']]);
if ($order === null) {
    http_response_code(404);
    exit('ไม่พบคำสั่งซื้อ');
}

/* customer may cancel only while still unpaid; stock is returned */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_check();
    $db = db();
    $db->begin_transaction();
    try {
        $row = db_fetch_one('SELECT order_status FROM orders WHERE order_id=? AND user_id=? FOR UPDATE', 'ii', [$id, (int)$user['user_id']]);
        if ($row && $row['order_status'] === 'pending') {
            db_exec("UPDATE orders SET order_status='cancelled' WHERE order_id=?", 'i', [$id]);
            db_exec(
                'UPDATE product p JOIN order_detail d ON d.pro_id=p.pro_id SET p.pro_stock=p.pro_stock+d.qty WHERE d.order_id=?',
                'i',
                [$id]
            );
            $db->commit();
            flash('success', 'ยกเลิกคำสั่งซื้อเรียบร้อยแล้ว');
        } else {
            $db->rollback();
            flash('warning', 'ไม่สามารถยกเลิกคำสั่งซื้อนี้ได้');
        }
    } catch (Throwable $e) {
        $db->rollback();
        error_log('cancel failed: ' . $e->getMessage());
        flash('danger', 'เกิดข้อผิดพลาด กรุณาลองใหม่');
    }
    redirect('order.php?id=' . $id);
}

$items = db_fetch_all(
    'SELECT d.*, COALESCE(d.pro_name, p.pro_name) AS name, p.pro_img
     FROM order_detail d LEFT JOIN product p ON p.pro_id=d.pro_id
     WHERE d.order_id=? ORDER BY d.detail_id',
    'i',
    [$id]
);
[$label, $cls] = order_status_info($order['order_status']);
$subtotal = array_sum(array_map(fn($i) => (float)$i['price_per_unit'] * (int)$i['qty'], $items));

$page_title = 'คำสั่งซื้อ #' . $id . ' – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h1 class="h3 mb-0">คำสั่งซื้อ #<?= $id ?> <span class="badge bg-<?= e($cls) ?> fs-6"><?= e($label) ?></span></h1>
  <a href="orders.php" class="btn btn-outline-secondary btn-sm">← คำสั่งซื้อทั้งหมด</a>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="panel p-0 overflow-hidden">
      <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th></th><th>สินค้า</th><th class="text-end">ราคา</th><th class="text-center">จำนวน</th><th class="text-end">รวม</th></tr></thead>
        <tbody>
        <?php foreach ($items as $i): ?>
          <tr>
            <td><img class="cart-img" style="width:56px;height:56px" src="<?= e(img_url($i['pro_img'])) ?>" alt=""></td>
            <td><?= e($i['name']) ?></td>
            <td class="text-end"><?= money($i['price_per_unit']) ?></td>
            <td class="text-center"><?= (int)$i['qty'] ?></td>
            <td class="text-end"><?= money((float)$i['price_per_unit'] * (int)$i['qty']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="panel mb-3">
      <h2 class="h6 fw-bold">สรุปยอด</h2>
      <div class="d-flex justify-content-between"><span>ราคาสินค้า</span><span><?= money($subtotal) ?></span></div>
      <div class="d-flex justify-content-between"><span>ค่าจัดส่ง</span><span><?= money($order['shipping_fee']) ?></span></div>
      <hr class="my-2">
      <div class="d-flex justify-content-between fw-bold text-danger"><span>ยอดรวม</span><span><?= number_format((float)$order['order_total'], 2) ?></span></div>
      <div class="small text-muted mt-2">สั่งซื้อเมื่อ <?= e(date('d/m/Y H:i', strtotime($order['order_date']))) ?></div>
    </div>

    <div class="panel mb-3">
      <h2 class="h6 fw-bold">ที่อยู่จัดส่ง</h2>
      <div><?= e($order['ship_name']) ?> · <?= e($order['ship_tel']) ?></div>
      <div class="text-muted"><?= nl2br(e($order['ship_address'])) ?></div>
      <?php if (!empty($order['tracking_no'])): ?>
        <div class="mt-2"><i class="bi bi-truck me-1"></i>เลขพัสดุ: <strong><?= e($order['tracking_no']) ?></strong></div>
      <?php endif; ?>
    </div>

    <?= pc_order_box($id, $order['order_status']) ?>

    <div class="panel">
      <h2 class="h6 fw-bold">การชำระเงิน</h2>
      <?php if ($order['order_slip']): ?>
        <a href="slip.php?id=<?= $id ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary mb-2"><i class="bi bi-image me-1"></i>ดูสลิปที่แนบ</a>
      <?php endif; ?>
      <?php if (in_array($order['order_status'], ['pending', 'slip_uploaded'], true)): ?>
        <a href="payment.php?id=<?= $id ?>" class="btn btn-warning w-100 mb-2"><?= $order['order_slip'] ? 'แนบสลิปใหม่' : 'ชำระเงิน / แนบสลิป' ?></a>
      <?php endif; ?>
      <?php if ($order['order_status'] === 'pending'): ?>
        <form method="post" onsubmit="return confirm('ยืนยันยกเลิกคำสั่งซื้อนี้?')">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel">
          <button class="btn btn-outline-danger w-100" type="submit">ยกเลิกคำสั่งซื้อ</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

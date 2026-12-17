<?php
require_once __DIR__ . '/config.php';

$user   = require_login();
$orders = db_fetch_all(
    'SELECT o.*, (SELECT SUM(d.qty) FROM order_detail d WHERE d.order_id=o.order_id) AS items
     FROM orders o WHERE o.user_id=? ORDER BY o.order_date DESC',
    'i',
    [(int)$user['user_id']]
);

$page_title = 'คำสั่งซื้อของฉัน – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-3"><i class="bi bi-box-seam me-2"></i>คำสั่งซื้อของฉัน</h1>

<?php if (!$orders): ?>
  <div class="panel text-center py-5">
    <p class="mb-3">คุณยังไม่มีคำสั่งซื้อ</p>
    <a href="products.php" class="btn btn-primary">เริ่มเลือกซื้อสินค้า</a>
  </div>
<?php else: ?>
  <div class="panel p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr><th>เลขที่</th><th>วันที่</th><th class="text-center">จำนวน</th><th class="text-end">ยอดชำระ</th><th>สถานะ</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($orders as $o): [$label, $cls] = order_status_info($o['order_status']); ?>
          <tr>
            <td class="fw-semibold">#<?= (int)$o['order_id'] ?></td>
            <td><?= e(date('d/m/Y H:i', strtotime($o['order_date']))) ?></td>
            <td class="text-center"><?= (int)$o['items'] ?> ชิ้น</td>
            <td class="text-end"><?= number_format((float)$o['order_total'], 2) ?></td>
            <td><span class="badge bg-<?= e($cls) ?>"><?= e($label) ?></span></td>
            <td class="text-end">
              <?php if ($o['order_status'] === 'pending'): ?>
                <a class="btn btn-sm btn-warning" href="payment.php?id=<?= (int)$o['order_id'] ?>">ชำระเงิน</a>
              <?php endif; ?>
              <a class="btn btn-sm btn-outline-primary" href="order.php?id=<?= (int)$o['order_id'] ?>">รายละเอียด</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

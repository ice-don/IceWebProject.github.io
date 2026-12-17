<?php
require_once __DIR__ . '/_init.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$order = db_fetch_one(
    'SELECT o.*, u.user_name, u.user_email FROM orders o LEFT JOIN shop_user u ON u.user_id=o.user_id WHERE o.order_id=?',
    'i',
    [$id]
);
if ($order === null) {
    http_response_code(404);
    exit('ไม่พบคำสั่งซื้อ');
}

/* allowed status transitions */
const ORDER_FLOW = [
    'pending'       => ['cancelled'],
    'slip_uploaded' => ['paid', 'pending', 'cancelled'],   // pending = reject slip
    'paid'          => ['shipped', 'cancelled'],
    'shipped'       => [],
    'cancelled'     => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $db = db();

    if ($action === 'set_status') {
        $to = (string)($_POST['to'] ?? '');
        $tracking = trim((string)($_POST['tracking_no'] ?? ''));
        $slipToRemove = null;
        $db->begin_transaction();
        try {
            // re-read inside the transaction so two admins can't apply conflicting changes
            $cur = db_fetch_one('SELECT order_status,order_slip FROM orders WHERE order_id=? FOR UPDATE', 'i', [$id]);
            if (!$cur || !in_array($to, ORDER_FLOW[$cur['order_status']] ?? [], true)) {
                throw new RuntimeException('ไม่สามารถเปลี่ยนสถานะนี้ได้ (สถานะปัจจุบันอาจเปลี่ยนไปแล้ว)');
            }
            if ($to === 'cancelled') {
                restock_order($id);
                db_exec("UPDATE orders SET order_status='cancelled' WHERE order_id=?", 'i', [$id]);
            } elseif ($to === 'pending') {   // reject slip: customer must upload again
                db_exec("UPDATE orders SET order_status='pending', order_slip=NULL WHERE order_id=?", 'i', [$id]);
                $slipToRemove = $cur['order_slip'];
            } elseif ($to === 'shipped') {
                db_exec("UPDATE orders SET order_status='shipped', tracking_no=? WHERE order_id=?", 'si', [$tracking !== '' ? mb_substr($tracking, 0, 100) : null, $id]);
            } else {
                db_exec('UPDATE orders SET order_status=? WHERE order_id=?', 'si', [$to, $id]);
            }
            $db->commit();
            if ($slipToRemove && str_starts_with($slipToRemove, 'uploads/slips/') && !str_contains($slipToRemove, '..')) {
                @unlink(__DIR__ . '/../' . $slipToRemove);
            }
            flash('success', 'อัปเดตสถานะคำสั่งซื้อ #' . $id . ' แล้ว');
        } catch (RuntimeException $e) {
            $db->rollback();
            flash('warning', $e->getMessage());
        } catch (Throwable $e) {
            $db->rollback();
            error_log('order status failed: ' . $e->getMessage());
            flash('danger', 'เกิดข้อผิดพลาด กรุณาลองใหม่');
        }
    } elseif ($action === 'tracking' && $order['order_status'] === 'shipped') {
        $tracking = trim((string)($_POST['tracking_no'] ?? ''));
        db_exec('UPDATE orders SET tracking_no=? WHERE order_id=?', 'si', [$tracking !== '' ? mb_substr($tracking, 0, 100) : null, $id]);
        flash('success', 'บันทึกเลขพัสดุแล้ว');
    }
    redirect('order.php?id=' . $id);
}

$items = db_fetch_all(
    'SELECT d.*, COALESCE(d.pro_name,p.pro_name) name, p.pro_img FROM order_detail d LEFT JOIN product p ON p.pro_id=d.pro_id WHERE d.order_id=? ORDER BY d.detail_id',
    'i',
    [$id]
);
$subtotal = array_sum(array_map(fn($i) => (float)$i['price_per_unit'] * (int)$i['qty'], $items));
[$label, $cls] = order_status_info($order['order_status']);
$next = ORDER_FLOW[$order['order_status']] ?? [];

$adm_title = 'คำสั่งซื้อ #' . $id;
require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">คำสั่งซื้อ #<?= $id ?> <span class="badge bg-<?= e($cls) ?> fs-6"><?= e($label) ?></span></h1>
  <a href="orders.php" class="btn btn-outline-secondary btn-sm">← รายการคำสั่งซื้อ</a>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="panel p-0 overflow-hidden mb-3"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th></th><th>สินค้า</th><th class="text-end">ราคา</th><th class="text-center">จำนวน</th><th class="text-end">รวม</th></tr></thead>
      <tbody>
      <?php foreach ($items as $i): ?>
        <tr><td><img class="thumb" src="<?= e(aimg($i['pro_img'])) ?>" alt=""></td><td><?= e($i['name']) ?></td>
            <td class="text-end"><?= money($i['price_per_unit']) ?></td><td class="text-center"><?= (int)$i['qty'] ?></td>
            <td class="text-end"><?= money((float)$i['price_per_unit'] * (int)$i['qty']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><td colspan="4" class="text-end">ราคาสินค้า</td><td class="text-end"><?= money($subtotal) ?></td></tr>
        <tr><td colspan="4" class="text-end">ค่าจัดส่ง</td><td class="text-end"><?= money($order['shipping_fee']) ?></td></tr>
        <tr class="fw-bold"><td colspan="4" class="text-end">ยอดรวม</td><td class="text-end text-danger"><?= number_format((float)$order['order_total'], 2) ?></td></tr>
      </tfoot>
    </table></div>

    <div class="panel">
      <h2 class="h6 fw-bold">ลูกค้าและที่อยู่จัดส่ง</h2>
      <div><?= e($order['ship_name']) ?> · <?= e($order['ship_tel']) ?></div>
      <div class="text-muted"><?= nl2br(e($order['ship_address'])) ?></div>
      <div class="small text-muted mt-2">บัญชี: <?= e($order['user_name']) ?> (<?= e($order['user_email']) ?>) · สั่งซื้อเมื่อ <?= e(date('d/m/Y H:i', strtotime($order['order_date']))) ?></div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="panel mb-3">
      <h2 class="h6 fw-bold">หลักฐานการโอน</h2>
      <?php if ($order['order_slip']): ?>
        <a href="../slip.php?id=<?= $id ?>" target="_blank" rel="noopener">
          <img class="img-fluid border rounded" style="max-height:320px" src="../slip.php?id=<?= $id ?>" alt="สลิป">
        </a>
        <div class="small text-muted mt-1">ยอดที่ต้องได้รับ: <strong><?= number_format((float)$order['order_total'], 2) ?> บาท</strong></div>
      <?php else: ?>
        <p class="text-muted mb-0">ลูกค้ายังไม่ได้แนบสลิป</p>
      <?php endif; ?>
    </div>

    <div class="panel">
      <h2 class="h6 fw-bold">ดำเนินการ</h2>
      <?php if (!$next): ?>
        <p class="text-muted mb-0">สถานะนี้เป็นสถานะสุดท้าย ไม่สามารถเปลี่ยนได้</p>
      <?php endif; ?>

      <?php foreach ($next as $to): ?>
        <form method="post" class="mb-2" <?php if ($to === 'cancelled'): ?>onsubmit="return confirm('ยกเลิกคำสั่งซื้อนี้? สินค้าจะถูกคืนเข้าสต็อก')"<?php endif; ?>>
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="set_status"><input type="hidden" name="to" value="<?= e($to) ?>">
          <?php if ($to === 'paid'): ?>
            <button class="btn btn-success w-100"><i class="bi bi-check-circle me-1"></i>ยืนยันการชำระเงิน</button>
          <?php elseif ($to === 'pending'): ?>
            <button class="btn btn-outline-warning w-100"><i class="bi bi-x-circle me-1"></i>สลิปไม่ถูกต้อง – ให้ลูกค้าแนบใหม่</button>
          <?php elseif ($to === 'shipped'): ?>
            <input class="form-control mb-2" name="tracking_no" maxlength="100" placeholder="เลขพัสดุ (ถ้ามี)">
            <button class="btn btn-primary w-100"><i class="bi bi-truck me-1"></i>บันทึกว่าจัดส่งแล้ว</button>
          <?php elseif ($to === 'cancelled'): ?>
            <button class="btn btn-outline-danger w-100"><i class="bi bi-trash me-1"></i>ยกเลิกคำสั่งซื้อ (คืนสต็อก)</button>
          <?php endif; ?>
        </form>
      <?php endforeach; ?>

      <?php if ($order['order_status'] === 'shipped'): ?>
        <hr><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="tracking">
          <label class="form-label small mb-1" for="trk">เลขพัสดุ</label>
          <div class="input-group"><input id="trk" class="form-control" name="tracking_no" value="<?= e($order['tracking_no']) ?>" maxlength="100"><button class="btn btn-outline-primary">บันทึก</button></div>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/_footer.php'; ?>

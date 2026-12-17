<?php
/* admin/pc_orders.php – แอดมินดูแลออเดอร์จัดสเปคคอม: ตรวจสลิป, สถานะประกอบ, จัดส่ง, ยกเลิก, ปริ้น */
require_once __DIR__ . '/../includes/pc_lib.php';
pc_admin_guard('pc_orders.php');

$id = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $db = db();
    $db->begin_transaction();
    try {
        $o = db_fetch_one('SELECT o.order_status, c.work_status FROM orders o JOIN pc_orders c ON c.order_id=o.order_id WHERE o.order_id=? FOR UPDATE', 'i', [$id]);
        if (!$o) throw new RuntimeException('ไม่พบออเดอร์นี้');
        $s = $o['order_status'];
        $need = function (bool $ok, string $msg) { if (!$ok) throw new RuntimeException($msg); };
        $set = fn(string $st) => db_exec('UPDATE orders SET order_status=? WHERE order_id=?', 'si', [$st, $id]);
        switch ($action) {
            case 'approve':
                $need($s === 'slip_uploaded', 'ออเดอร์นี้ไม่ได้อยู่ในสถานะรอตรวจสอบสลิป');
                $set('paid'); $msg = 'ยืนยันการชำระเงินแล้ว';
                break;
            case 'reject':
                $need($s === 'slip_uploaded', 'ออเดอร์นี้ไม่ได้อยู่ในสถานะรอตรวจสอบสลิป');
                $set('pending'); $msg = 'ปฏิเสธสลิปแล้ว ลูกค้าสามารถแนบสลิปใหม่ได้';
                break;
            case 'work':
                $w = (string)($_POST['work_status'] ?? '');
                $need($s === 'paid', 'เปลี่ยนสถานะประกอบได้หลังยืนยันการชำระเงิน และก่อนจัดส่ง');
                $need(isset(PC_WORK[$w]), 'สถานะไม่ถูกต้อง');
                db_exec('UPDATE pc_orders SET work_status=? WHERE order_id=?', 'si', [$w, $id]);
                $msg = 'อัปเดตสถานะ: ' . PC_WORK[$w];
                break;
            case 'ship':
                $t = mb_substr(trim((string)($_POST['tracking_no'] ?? '')), 0, 100);
                $need($s === 'paid' && $o['work_status'] === 'ready', 'ต้องชำระเงินแล้ว และประกอบเสร็จก่อนจึงจัดส่งได้');
                $need($t !== '', 'กรุณากรอกเลขพัสดุ');
                db_exec("UPDATE orders SET order_status='shipped', tracking_no=? WHERE order_id=?", 'si', [$t, $id]);
                $msg = 'บันทึกการจัดส่งแล้ว';
                break;
            case 'cancel':
                $need(in_array($s, ['pending', 'slip_uploaded', 'paid'], true), 'ออเดอร์นี้ยกเลิกไม่ได้แล้ว');
                $set('cancelled');
                db_exec('UPDATE product p JOIN order_detail d ON d.pro_id=p.pro_id SET p.pro_stock=p.pro_stock+d.qty WHERE d.order_id=?', 'i', [$id]);
                $msg = 'ยกเลิกออเดอร์และคืนสต็อกแล้ว';
                break;
            case 'note':
                db_exec('UPDATE pc_orders SET admin_note=? WHERE order_id=?', 'si', [mb_substr(trim((string)($_POST['admin_note'] ?? '')), 0, 3000), $id]);
                $msg = 'บันทึกโน้ตแล้ว';
                break;
            default:
                throw new RuntimeException('คำสั่งไม่ถูกต้อง');
        }
        $db->commit();
        flash('success', $msg);
    } catch (RuntimeException $ex) {
        $db->rollback();
        flash('warning', $ex instanceof mysqli_sql_exception ? 'เกิดข้อผิดพลาดกับฐานข้อมูล: ' . $ex->getMessage() : $ex->getMessage());
    }
    redirect('pc_orders.php?id=' . $id);
}

if ($id) {
    $o = db_fetch_one('SELECT o.*, c.spec, c.work_status, c.admin_note, u.user_name, u.user_email FROM orders o
        JOIN pc_orders c ON c.order_id=o.order_id LEFT JOIN shop_user u ON u.user_id=o.user_id WHERE o.order_id=?', 'i', [$id]);
    if (!$o) { flash('danger', 'ไม่พบออเดอร์จัดคอมนี้'); redirect('pc_orders.php'); }
    $items = db_fetch_all('SELECT * FROM order_detail WHERE order_id=? ORDER BY detail_id', 'i', [$id]);
    $sets = json_decode($o['spec'], true) ?: [];
    $s = $o['order_status'];
    [$label, $cls] = order_status_info($s);
    pc_admin_header('ออเดอร์ #' . $id, 'pc_orders.php');
    $btn = fn(string $a, string $text, string $c, string $confirm) => '<form method="post" class="mb-2" onsubmit="return confirm(\'' . e($confirm) . '\')">' . csrf_field()
        . '<button class="btn ' . $c . ' w-100" name="action" value="' . $a . '">' . e($text) . '</button></form>';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h4 mb-0">ออเดอร์จัดคอม #<?= $id ?> <span class="badge bg-<?= e($cls) ?> fs-6"><?= e($label) ?></span></h1>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-dark btn-sm" target="_blank" href="../build_print.php?order=<?= $id ?>"><i class="bi bi-printer me-1"></i>ปริ้นสเปค</a>
    <a class="btn btn-outline-dark btn-sm" target="_blank" href="../build_print.php?order=<?= $id ?>&amp;job=1"><i class="bi bi-tools me-1"></i>ปริ้นใบงานช่าง</a>
    <a class="btn btn-outline-secondary btn-sm" href="pc_orders.php">← กลับ</a>
  </div>
</div>
<div class="row g-3">
  <div class="col-lg-8">
    <?php foreach ($sets as $n => $lines): ?>
      <div class="panel mb-3"><h2 class="h6 fw-bold">สเปคที่ลูกค้าจัด<?= count($sets) > 1 ? ' – ชุดที่ ' . ($n + 1) : '' ?></h2>
        <div class="table-responsive"><table class="table table-sm mb-0">
          <?php foreach ($lines as $part => $l): ?><tr><th style="width:130px"><?= e(PC_PARTS[$part] ?? $part) ?></th><td><?= e($l['name']) ?></td><td class="text-center">x<?= (int)$l['qty'] ?></td><td class="text-end"><?= money($l['price'] * $l['qty']) ?></td></tr><?php endforeach; ?>
        </table></div></div>
    <?php endforeach; ?>
    <div class="panel mb-3"><h2 class="h6 fw-bold">สินค้าทั้งหมดในออเดอร์</h2>
      <div class="table-responsive"><table class="table table-sm mb-0">
        <?php foreach ($items as $i): ?><tr><td><?= e($i['pro_name']) ?></td><td class="text-center">x<?= (int)$i['qty'] ?></td><td class="text-end"><?= money($i['price_per_unit'] * $i['qty']) ?></td></tr><?php endforeach; ?>
        <tr><td colspan="2">ค่าจัดส่ง</td><td class="text-end"><?= money($o['shipping_fee']) ?></td></tr>
        <tr class="fw-bold"><td colspan="2">ยอดรวม</td><td class="text-end text-danger"><?= money($o['order_total']) ?> บาท</td></tr>
      </table></div></div>
    <form method="post" class="panel"><?= csrf_field() ?>
      <label class="form-label fw-bold" for="admin_note">บันทึกสำหรับช่าง / ทีมงาน (ลูกค้าไม่เห็น)</label>
      <textarea class="form-control mb-2" name="admin_note" id="admin_note" rows="3"><?= e($o['admin_note']) ?></textarea>
      <button class="btn btn-outline-primary btn-sm" name="action" value="note">บันทึกโน้ต</button>
    </form>
  </div>
  <div class="col-lg-4">
    <div class="panel mb-3"><h2 class="h6 fw-bold">ลูกค้า</h2>
      <div><?= e($o['ship_name']) ?> · <?= e($o['ship_tel']) ?></div>
      <div class="small text-muted"><?= e($o['user_email']) ?></div>
      <div class="mt-1"><?= nl2br(e($o['ship_address'])) ?></div>
      <div class="small text-muted mt-2">สั่งเมื่อ <?= e(date('d/m/Y H:i', strtotime($o['order_date']))) ?></div>
    </div>
    <?= pc_attach_box($id, $s, true) ?>
    <div class="panel"><h2 class="h6 fw-bold">ดำเนินการ</h2>
      <?php if (!empty($o['order_slip'])): ?><a class="btn btn-outline-primary w-100 mb-2" target="_blank" href="../slip.php?id=<?= $id ?>"><i class="bi bi-image me-1"></i>ดูสลิป</a><?php endif; ?>
      <?php if ($s === 'pending'): ?><p class="small text-muted">รอลูกค้าโอนเงินและแนบสลิป</p><?php endif; ?>
      <?php if ($s === 'slip_uploaded') {
          echo $btn('approve', 'ยืนยันการชำระเงิน', 'btn-success', 'ตรวจยอดในบัญชีแล้ว ยืนยันการชำระเงิน?');
          echo $btn('reject', 'สลิปไม่ถูกต้อง ให้แนบใหม่', 'btn-outline-warning', 'ปฏิเสธสลิปนี้?');
      } ?>
      <?php if ($s === 'paid'): ?>
        <form method="post" class="mb-3"><?= csrf_field() ?>
          <label class="form-label small" for="work_status">สถานะการประกอบ</label>
          <select class="form-select mb-2" name="work_status" id="work_status">
            <?php foreach (PC_WORK as $k => $t): ?><option value="<?= $k ?>" <?= $k === $o['work_status'] ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
          </select>
          <button class="btn btn-primary w-100" name="action" value="work">อัปเดตสถานะ</button>
        </form>
        <?php if ($o['work_status'] === 'ready'): ?>
          <form method="post" class="mb-3"><?= csrf_field() ?>
            <label class="form-label small" for="tracking_no">เลขพัสดุ</label>
            <input class="form-control mb-2" name="tracking_no" id="tracking_no" maxlength="100" required>
            <button class="btn btn-success w-100" name="action" value="ship">บันทึกการจัดส่ง</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($s === 'shipped'): ?><p class="mb-0">จัดส่งแล้ว เลขพัสดุ <strong><?= e($o['tracking_no'] ?? '') ?></strong></p><?php endif; ?>
      <?php if ($s === 'cancelled'): ?><p class="mb-0 text-muted">ออเดอร์นี้ถูกยกเลิกแล้ว</p><?php endif; ?>
      <?php if (in_array($s, ['pending', 'slip_uploaded', 'paid'], true)) echo $btn('cancel', 'ยกเลิกออเดอร์ (คืนสต็อก)', 'btn-outline-danger', 'ยกเลิกออเดอร์นี้และคืนสต็อกสินค้า?'); ?>
    </div>
  </div>
</div>
<?php
    pc_admin_footer();
    exit;
}

$tabs = ['' => 'ทั้งหมด', 'pending' => 'รอชำระเงิน', 'slip_uploaded' => 'รอตรวจสลิป', 'paid' => 'ชำระแล้ว / ประกอบ', 'shipped' => 'จัดส่งแล้ว', 'cancelled' => 'ยกเลิก'];
$f = isset($tabs[(string)($_GET['status'] ?? '')]) ? (string)($_GET['status'] ?? '') : '';
$q = trim((string)($_GET['q'] ?? ''));
$like = '%' . addcslashes($q, '%_\\') . '%';
$counts = array_column(db_fetch_all('SELECT o.order_status s, COUNT(*) c FROM orders o JOIN pc_orders p ON p.order_id=o.order_id GROUP BY o.order_status'), 'c', 's');
$rows = db_fetch_all(
    "SELECT o.*, c.work_status FROM orders o JOIN pc_orders c ON c.order_id=o.order_id
     WHERE (?='' OR o.order_status=?) AND (o.ship_name LIKE ? OR o.ship_tel LIKE ? OR o.order_id=?)
     ORDER BY o.order_date DESC LIMIT 300", 'ssssi', [$f, $f, $like, $like, (int)ltrim($q, '#')]);
pc_admin_header('ออเดอร์จัดคอม', 'pc_orders.php');
?>
<h1 class="h4 mb-3">ออเดอร์จัดสเปคคอม</h1>
<ul class="nav nav-pills mb-3 gap-1"><?php foreach ($tabs as $k => $t): $n = $k === '' ? array_sum($counts) : ($counts[$k] ?? 0); ?>
  <li class="nav-item"><a class="nav-link <?= $k === $f ? 'active' : 'bg-white' ?>" href="?status=<?= $k ?>"><?= $t ?> <span class="badge text-bg-light"><?= $n ?></span></a></li>
<?php endforeach; ?></ul>
<form class="d-flex gap-2 mb-3"><input type="hidden" name="status" value="<?= e($f) ?>"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="ค้นหาชื่อลูกค้า เบอร์โทร หรือเลขออเดอร์"><button class="btn btn-secondary text-nowrap">ค้นหา</button></form>
<div class="panel table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>เลขที่</th><th>วันที่</th><th>ลูกค้า</th><th class="text-end">ยอด</th><th>การชำระเงิน</th><th>การประกอบ</th><th class="text-end"></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): [$label, $cls] = order_status_info($r['order_status']); $oid = (int)$r['order_id']; ?>
    <tr>
      <td class="fw-semibold">#<?= $oid ?></td>
      <td class="small"><?= e(date('d/m/Y H:i', strtotime($r['order_date']))) ?></td>
      <td><?= e($r['ship_name']) ?><div class="small text-muted"><?= e($r['ship_tel']) ?></div></td>
      <td class="text-end"><?= money($r['order_total']) ?></td>
      <td><span class="badge bg-<?= e($cls) ?>"><?= e($label) ?></span></td>
      <td><?= $r['order_status'] === 'paid' ? e(PC_WORK[$r['work_status']] ?? $r['work_status']) : '<span class="text-muted">–</span>' ?></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-outline-dark" target="_blank" title="ปริ้นสเปค" href="../build_print.php?order=<?= $oid ?>"><i class="bi bi-printer"></i></a>
        <a class="btn btn-sm btn-primary" href="?id=<?= $oid ?>">จัดการ</a>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">ไม่มีออเดอร์จัดคอม</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php pc_admin_footer();

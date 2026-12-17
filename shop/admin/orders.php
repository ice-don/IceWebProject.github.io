<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'คำสั่งซื้อ';

$status = (string)($_GET['status'] ?? '');
$q      = trim((string)($_GET['q'] ?? ''));
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 20;
$valid  = ['pending', 'slip_uploaded', 'paid', 'shipped', 'cancelled'];

$where = ['1=1']; $types = ''; $params = [];
if (in_array($status, $valid, true)) { $where[] = 'o.order_status=?'; $types .= 's'; $params[] = $status; }
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(o.order_id=? OR o.ship_name LIKE ? OR u.user_name LIKE ? OR u.user_email LIKE ?)';
    $types .= 'isss'; array_push($params, (int)$q, $like, $like, $like);
}
$w = implode(' AND ', $where);

$total = (int)db_fetch_one("SELECT COUNT(*) c FROM orders o LEFT JOIN shop_user u ON u.user_id=o.user_id WHERE $w", $types, $params)['c'];
$pages = max(1, (int)ceil($total / $per));
$page  = min($page, $pages);
$rows  = db_fetch_all(
    "SELECT o.*, u.user_name, u.user_email,
            (SELECT SUM(d.qty) FROM order_detail d WHERE d.order_id=o.order_id) items
     FROM orders o LEFT JOIN shop_user u ON u.user_id=o.user_id
     WHERE $w ORDER BY (o.order_status='slip_uploaded') DESC, o.order_date DESC
     LIMIT $per OFFSET " . (($page - 1) * $per),
    $types,
    $params
);

require __DIR__ . '/_header.php';
?>
<h1 class="h3 mb-3">คำสั่งซื้อ <small class="text-muted fs-6">(<?= $total ?> รายการ)</small></h1>

<ul class="nav nav-pills mb-3 flex-wrap gap-1">
  <li class="nav-item"><a class="nav-link py-1 <?= $status === '' ? 'active' : '' ?>" href="orders.php">ทั้งหมด</a></li>
  <?php foreach ($valid as $s): [$l] = order_status_info($s); ?>
    <li class="nav-item"><a class="nav-link py-1 <?= $status === $s ? 'active' : '' ?>" href="orders.php?status=<?= e($s) ?>"><?= e($l) ?></a></li>
  <?php endforeach; ?>
</ul>

<form class="mb-3 d-flex gap-2" method="get">
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <input class="form-control" style="max-width:320px" name="q" value="<?= e($q) ?>" placeholder="เลขที่ออเดอร์ / ชื่อ / อีเมล">
  <button class="btn btn-secondary">ค้นหา</button>
</form>

<div class="panel p-0 overflow-hidden"><div class="table-responsive">
  <table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>เลขที่</th><th>วันที่</th><th>ลูกค้า</th><th class="text-center">ชิ้น</th><th class="text-end">ยอดรวม</th><th>สถานะ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o): [$l, $c] = order_status_info($o['order_status']); ?>
      <tr>
        <td class="fw-semibold">#<?= (int)$o['order_id'] ?></td>
        <td><?= e(date('d/m/Y H:i', strtotime($o['order_date']))) ?></td>
        <td><?= e($o['ship_name'] ?: $o['user_name']) ?><div class="small text-muted"><?= e($o['user_email']) ?></div></td>
        <td class="text-center"><?= (int)$o['items'] ?></td>
        <td class="text-end"><?= number_format((float)$o['order_total'], 2) ?></td>
        <td><span class="badge bg-<?= e($c) ?>"><?= e($l) ?></span> <?= $o['order_slip'] ? '<i class="bi bi-paperclip" title="มีสลิป"></i>' : '' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="order.php?id=<?= (int)$o['order_id'] ?>">จัดการ</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">ไม่พบคำสั่งซื้อ</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?= admin_pager($page, $pages) ?>
<?php require __DIR__ . '/_footer.php'; ?>

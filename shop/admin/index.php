<?php
require_once __DIR__ . '/_init.php';

$adm_title = 'แดชบอร์ด';

$one = fn(string $sql) => db_fetch_one($sql) ?? [];

$revenue   = (float)($one("SELECT COALESCE(SUM(order_total),0) v FROM orders WHERE order_status IN ('paid','shipped')")['v'] ?? 0);
$todayOrd  = (int)($one('SELECT COUNT(*) v FROM orders WHERE DATE(order_date)=CURDATE()')['v'] ?? 0);
$products  = (int)($one('SELECT COUNT(*) v FROM product WHERE is_active=1')['v'] ?? 0);
$users     = (int)($one("SELECT COUNT(*) v FROM shop_user WHERE user_type<>'admin'")['v'] ?? 0);
$visits7   = (int)($one('SELECT COUNT(*) v FROM site_traffic WHERE visit_time >= CURDATE() - INTERVAL 6 DAY')['v'] ?? 0);

$byStatus = [];
foreach (db_fetch_all('SELECT order_status s, COUNT(*) c FROM orders GROUP BY order_status') as $r) {
    $byStatus[$r['s']] = (int)$r['c'];
}

$lowStock = db_fetch_all('SELECT pro_id,pro_code,pro_name,pro_stock FROM product WHERE is_active=1 AND pro_stock<=5 ORDER BY pro_stock, pro_name LIMIT 8');
$top = db_fetch_all(
    "SELECT p.pro_id,p.pro_name,SUM(d.qty) q,SUM(d.qty*d.price_per_unit) amt
     FROM order_detail d JOIN orders o ON o.order_id=d.order_id JOIN product p ON p.pro_id=d.pro_id
     WHERE o.order_status IN ('paid','shipped') GROUP BY p.pro_id,p.pro_name ORDER BY q DESC LIMIT 5"
);
$recent = db_fetch_all(
    'SELECT o.order_id,o.order_date,o.order_total,o.order_status,COALESCE(u.user_name,"-") uname
     FROM orders o LEFT JOIN shop_user u ON u.user_id=o.user_id ORDER BY o.order_date DESC LIMIT 6'
);

/* last 7 days: visits and sales, with empty days filled in */
$days = [];
for ($i = 6; $i >= 0; $i--) {
    $days[date('Y-m-d', strtotime("-$i day"))] = ['v' => 0, 'sales' => 0.0];
}
foreach (db_fetch_all('SELECT DATE(visit_time) d, COUNT(*) c FROM site_traffic WHERE visit_time >= CURDATE() - INTERVAL 6 DAY GROUP BY d') as $r) {
    if (isset($days[$r['d']])) $days[$r['d']]['v'] = (int)$r['c'];
}
foreach (db_fetch_all("SELECT DATE(order_date) d, SUM(order_total) s FROM orders WHERE order_status IN ('paid','shipped') AND order_date >= CURDATE() - INTERVAL 6 DAY GROUP BY d") as $r) {
    if (isset($days[$r['d']])) $days[$r['d']]['sales'] = (float)$r['s'];
}
$maxV = max(1, ...array_column($days, 'v'));
$maxS = max(1, ...array_column($days, 'sales'));

require __DIR__ . '/_header.php';
?>
<h1 class="h3 mb-3">แดชบอร์ด</h1>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="stat"><div class="text-muted small">ยอดขายรวม (ชำระแล้ว)</div><div class="n text-success"><?= money($revenue) ?> ฿</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat"><div class="text-muted small">คำสั่งซื้อวันนี้</div><div class="n"><?= $todayOrd ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat"><div class="text-muted small">สินค้าที่วางขาย</div><div class="n"><?= $products ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat"><div class="text-muted small">ลูกค้า / เข้าชม 7 วัน</div><div class="n"><?= $users ?> <small class="text-muted fs-6">/ <?= number_format($visits7) ?></small></div></div></div>
</div>

<div class="row g-3 mb-4">
  <?php foreach (['pending', 'slip_uploaded', 'paid', 'shipped', 'cancelled'] as $s): [$label, $cls] = order_status_info($s); ?>
    <div class="col-6 col-md"><a class="text-decoration-none" href="orders.php?status=<?= e($s) ?>">
      <div class="stat text-center"><span class="badge bg-<?= e($cls) ?>"><?= e($label) ?></span><div class="n mt-1 text-dark"><?= $byStatus[$s] ?? 0 ?></div></div>
    </a></div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-6"><div class="panel">
    <h2 class="h6 fw-bold">เข้าชมเว็บไซต์ 7 วันล่าสุด</h2>
    <div class="d-flex align-items-end gap-2" style="height:140px">
      <?php foreach ($days as $d => $x): ?>
        <div class="flex-fill text-center small d-flex flex-column justify-content-end h-100">
          <div class="text-muted" style="font-size:.7rem"><?= $x['v'] ?></div>
          <div class="bar" style="height:<?= max(2, (int)round($x['v'] / $maxV * 100)) ?>px"></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex gap-2 text-muted" style="font-size:.7rem"><?php foreach ($days as $d => $_): ?><div class="flex-fill text-center"><?= e(date('d/m', strtotime($d))) ?></div><?php endforeach; ?></div>
  </div></div>
  <div class="col-lg-6"><div class="panel">
    <h2 class="h6 fw-bold">ยอดขาย 7 วันล่าสุด (บาท)</h2>
    <div class="d-flex align-items-end gap-2" style="height:140px">
      <?php foreach ($days as $d => $x): ?>
        <div class="flex-fill text-center small d-flex flex-column justify-content-end h-100">
          <div class="text-muted" style="font-size:.7rem"><?= $x['sales'] > 0 ? money($x['sales']) : '0' ?></div>
          <div class="bar" style="background:#198754;height:<?= max(2, (int)round($x['sales'] / $maxS * 100)) ?>px"></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex gap-2 text-muted" style="font-size:.7rem"><?php foreach ($days as $d => $_): ?><div class="flex-fill text-center"><?= e(date('d/m', strtotime($d))) ?></div><?php endforeach; ?></div>
  </div></div>
</div>

<div class="row g-3">
  <div class="col-lg-6"><div class="panel">
    <div class="d-flex justify-content-between"><h2 class="h6 fw-bold">คำสั่งซื้อล่าสุด</h2><a class="small" href="orders.php">ดูทั้งหมด</a></div>
    <table class="table table-sm align-middle mb-0">
      <?php foreach ($recent as $o): [$l, $c] = order_status_info($o['order_status']); ?>
        <tr>
          <td><a href="order.php?id=<?= (int)$o['order_id'] ?>">#<?= (int)$o['order_id'] ?></a></td>
          <td><?= e($o['uname']) ?></td>
          <td class="text-end"><?= money($o['order_total']) ?></td>
          <td class="text-end"><span class="badge bg-<?= e($c) ?>"><?= e($l) ?></span></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td class="text-muted">ยังไม่มีคำสั่งซื้อ</td></tr><?php endif; ?>
    </table>
  </div></div>

  <div class="col-lg-6"><div class="panel mb-3">
    <h2 class="h6 fw-bold">สินค้าใกล้หมด (≤ 5 ชิ้น)</h2>
    <table class="table table-sm align-middle mb-0">
      <?php foreach ($lowStock as $p): ?>
        <tr><td><a href="product_form.php?id=<?= (int)$p['pro_id'] ?>"><?= e(mb_strimwidth($p['pro_name'], 0, 55, '…')) ?></a></td>
            <td class="text-end"><span class="badge bg-<?= (int)$p['pro_stock'] === 0 ? 'danger' : 'warning text-dark' ?>"><?= (int)$p['pro_stock'] ?></span></td></tr>
      <?php endforeach; ?>
      <?php if (!$lowStock): ?><tr><td class="text-muted">สต็อกปกติทุกรายการ</td></tr><?php endif; ?>
    </table>
  </div>
  <div class="panel">
    <h2 class="h6 fw-bold">สินค้าขายดี</h2>
    <table class="table table-sm align-middle mb-0">
      <?php foreach ($top as $p): ?>
        <tr><td><?= e(mb_strimwidth($p['pro_name'], 0, 50, '…')) ?></td><td class="text-end"><?= (int)$p['q'] ?> ชิ้น</td><td class="text-end"><?= money($p['amt']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$top): ?><tr><td class="text-muted">ยังไม่มียอดขายที่ชำระแล้ว</td></tr><?php endif; ?>
    </table>
  </div></div>
</div>
<?php require __DIR__ . '/_footer.php'; ?>

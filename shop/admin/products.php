<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'จัดการสินค้า';

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['pro_id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'toggle') {
        db_exec('UPDATE product SET is_active = 1 - is_active WHERE pro_id=?', 'i', [$id]);
        flash('success', 'เปลี่ยนสถานะการขายแล้ว');
    } elseif ($action === 'delete') {
        $used = db_fetch_one('SELECT 1 FROM order_detail WHERE pro_id=? LIMIT 1', 'i', [$id]);
        if ($used) {
            // keep history intact: hide instead of delete
            db_exec('UPDATE product SET is_active=0 WHERE pro_id=?', 'i', [$id]);
            flash('warning', 'สินค้านี้เคยถูกสั่งซื้อ จึงลบไม่ได้ – ระบบซ่อนสินค้าจากหน้าร้านให้แทนแล้ว');
        } else {
            $p = db_fetch_one('SELECT pro_img FROM product WHERE pro_id=?', 'i', [$id]);
            $imgs = array_column(db_fetch_all('SELECT img_path FROM product_images WHERE pro_id=?', 'i', [$id]), 'img_path');
            if (db_exec('DELETE FROM product WHERE pro_id=?', 'i', [$id]) > 0) {
                foreach (array_unique(array_merge([$p['pro_img'] ?? ''], $imgs)) as $path) {
                    delete_product_image_file($path);
                }
                flash('success', 'ลบสินค้าแล้ว');
            }
        }
    }
    redirect('products.php?' . http_build_query(array_diff_key($_GET, ['page' => 1])) );
}

/* ---------- list ---------- */
$q      = trim((string)($_GET['q'] ?? ''));
$type   = (int)($_GET['type'] ?? 0);
$status = (string)($_GET['status'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 20;

$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.pro_name LIKE ? OR p.pro_code LIKE ? OR p.pro_brand LIKE ?)';
    $types .= 'sss'; array_push($params, $like, $like, $like);
}
if ($type > 0)            { $where[] = 'p.type_id=?'; $types .= 'i'; $params[] = $type; }
if ($status === 'active') { $where[] = 'p.is_active=1'; }
if ($status === 'hidden') { $where[] = 'p.is_active=0'; }
if ($status === 'low')    { $where[] = 'p.pro_stock<=5 AND p.is_active=1'; }
$w = implode(' AND ', $where);

$total = (int)db_fetch_one("SELECT COUNT(*) c FROM product p WHERE $w", $types, $params)['c'];
$pages = max(1, (int)ceil($total / $per));
$page  = min($page, $pages);
$rows  = db_fetch_all(
    "SELECT p.*, t.type_name FROM product p LEFT JOIN product_type t ON t.type_id=p.type_id
     WHERE $w ORDER BY p.pro_id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
    $types,
    $params
);

require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">สินค้า <small class="text-muted fs-6">(<?= $total ?> รายการ)</small></h1>
  <a href="product_form.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>เพิ่มสินค้า</a>
</div>

<form class="panel mb-3 row g-2 align-items-end" method="get">
  <div class="col-md-4"><label class="form-label small mb-1">ค้นหา</label>
    <input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="ชื่อ / รหัส / ยี่ห้อ"></div>
  <div class="col-md-3"><label class="form-label small mb-1">หมวดหมู่</label>
    <select class="form-select form-select-sm" name="type"><option value="0">ทั้งหมด</option>
      <?php foreach (categories() as $c): ?><option value="<?= (int)$c['type_id'] ?>" <?= $type === (int)$c['type_id'] ? 'selected' : '' ?>><?= e($c['type_name']) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-3"><label class="form-label small mb-1">สถานะ</label>
    <select class="form-select form-select-sm" name="status">
      <?php foreach (['' => 'ทั้งหมด', 'active' => 'วางขาย', 'hidden' => 'ซ่อนอยู่', 'low' => 'สต็อกต่ำ (≤5)'] as $k => $v): ?>
        <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2 d-grid"><button class="btn btn-sm btn-secondary">กรอง</button></div>
</form>

<div class="panel p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th></th><th>สินค้า</th><th>หมวดหมู่</th><th class="text-end">ราคา</th><th class="text-center">สต็อก</th><th class="text-center">สถานะ</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $p): ?>
        <tr class="<?= $p['is_active'] ? '' : 'table-secondary' ?>">
          <td><img class="thumb" src="<?= e(aimg($p['pro_img'])) ?>" alt=""></td>
          <td style="max-width:360px"><div class="fw-semibold"><?= e(mb_strimwidth($p['pro_name'], 0, 80, '…')) ?></div>
              <div class="small text-muted"><?= e($p['pro_code']) ?> · <?= e($p['pro_brand']) ?></div></td>
          <td><?= e($p['type_name'] ?? '-') ?></td>
          <td class="text-end"><?= money($p['pro_price']) ?>
            <?php if ((float)$p['pro_price_old'] > (float)$p['pro_price']): ?><div class="small text-muted text-decoration-line-through"><?= money($p['pro_price_old']) ?></div><?php endif; ?></td>
          <td class="text-center"><span class="badge bg-<?= (int)$p['pro_stock'] === 0 ? 'danger' : ((int)$p['pro_stock'] <= 5 ? 'warning text-dark' : 'light text-dark border') ?>"><?= (int)$p['pro_stock'] ?></span></td>
          <td class="text-center">
            <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="pro_id" value="<?= (int)$p['pro_id'] ?>">
              <button class="btn btn-sm <?= $p['is_active'] ? 'btn-success' : 'btn-outline-secondary' ?>" title="คลิกเพื่อสลับ"><?= $p['is_active'] ? 'วางขาย' : 'ซ่อน' ?></button></form>
          </td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="product_form.php?id=<?= (int)$p['pro_id'] ?>"><i class="bi bi-pencil"></i></a>
            <a class="btn btn-sm btn-outline-secondary" href="../product.php?id=<?= (int)$p['pro_id'] ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i></a>
            <form method="post" class="d-inline" onsubmit="return confirm('ลบสินค้านี้? (ถ้าเคยถูกสั่งซื้อ ระบบจะซ่อนแทน)')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="pro_id" value="<?= (int)$p['pro_id'] ?>">
              <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">ไม่พบสินค้า</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?= admin_pager($page, $pages) ?>
<?php require __DIR__ . '/_footer.php'; ?>

<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'ตั้งค่าจัดสเปค';
$parts = ['cpu'=>'CPU','mb'=>'Mainboard','vga'=>'VGA Card','ram'=>'Memory','hdd'=>'Harddisk','ssd'=>'SSD','psu'=>'Power Supply','case'=>'Case','cooler'=>'CPU Cooler','monitor'=>'Monitor'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['pro_id'] ?? 0);
    $part = (string)($_POST['pc_part'] ?? '');
    $clean = fn(string $k, int $n) => mb_substr(strtoupper(trim((string)($_POST[$k] ?? ''))), 0, $n) ?: null;
    db_exec('UPDATE product SET pc_part=?,pc_model=?,pc_socket=?,pc_ram=? WHERE pro_id=?', 'ssssi',
        [isset($parts[$part]) ? $part : null, $clean('pc_model', 50), $clean('pc_socket', 20), $clean('pc_ram', 10), $id]);
    flash('success', 'บันทึกแล้ว');
    redirect('pc_parts.php?' . http_build_query($_GET) . '#p' . $id);
}
$q    = trim((string)($_GET['q'] ?? ''));
$type = (int)($_GET['type'] ?? 0);
$fp   = (string)($_GET['part'] ?? '');
$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(pro_name LIKE ? OR pro_code LIKE ? OR pro_brand LIKE ? OR pc_model LIKE ? OR pc_socket LIKE ?)';
    $types .= 'sssss'; array_push($params, $like, $like, $like, $like, $like);
}
if ($type > 0) { $where[] = 'type_id=?'; $types .= 'i'; $params[] = $type; }
if ($fp === 'none') { $where[] = 'pc_part IS NULL'; }
elseif (isset($parts[$fp])) { $where[] = 'pc_part=?'; $types .= 's'; $params[] = $fp; }
$rows = db_fetch_all('SELECT pro_id,pro_name,pc_part,pc_model,pc_socket,pc_ram FROM product WHERE ' . implode(' AND ', $where) . ' ORDER BY pro_id DESC', $types, $params);
require __DIR__ . '/_header.php';
?>
<h1 class="h3 mb-2">ตั้งค่าจัดสเปค</h1>
<p class="text-muted">Socket ใช้กับ CPU และ Mainboard (เช่น AM5, LGA1700) ส่วน RAM ใช้กับ Mainboard และ Memory (เช่น DDR5)</p>
<form class="panel mb-3 row g-2 mx-0" method="get">
  <div class="col-md-4"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="ชื่อ / รหัส / ยี่ห้อ / Model / Socket" aria-label="ค้นหา"></div>
  <div class="col-md-3"><select class="form-select" name="type" aria-label="หมวดหมู่สินค้า"><option value="0">หมวดหมู่สินค้า: ทั้งหมด</option>
    <?php foreach (categories() as $c): ?><option value="<?= (int)$c['type_id'] ?>" <?= $type === (int)$c['type_id'] ? 'selected' : '' ?>><?= e($c['type_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><select class="form-select" name="part" aria-label="ประเภทอุปกรณ์จัดสเปค"><option value="">อุปกรณ์จัดสเปค: ทั้งหมด</option>
    <?php foreach ($parts + ['none' => 'ไม่ใช้จัดสเปค'] as $k => $v): ?><option value="<?= $k ?>" <?= $fp === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2 d-flex gap-2"><button class="btn btn-secondary flex-fill">ค้นหา</button><a class="btn btn-outline-secondary" href="pc_parts.php">ล้าง</a></div>
</form>
<p class="small text-muted">พบ <?= count($rows) ?> รายการ</p>
<div class="panel">
<?php if (!$rows): ?><p class="text-muted mb-0">ไม่พบสินค้าตามเงื่อนไข</p><?php endif; ?>
<?php foreach ($rows as $r): ?>
  <form method="post" class="row g-2 border-bottom py-2" id="p<?= (int)$r['pro_id'] ?>">
    <?= csrf_field() ?><input type="hidden" name="pro_id" value="<?= (int)$r['pro_id'] ?>">
    <div class="col-lg-4 small"><?= e($r['pro_name']) ?></div>
    <div class="col-lg-2"><select class="form-select form-select-sm" name="pc_part"><option value="">ไม่ใช้จัดสเปค</option>
      <?php foreach ($parts as $k => $v): ?><option value="<?= $k ?>" <?= $r['pc_part'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <?php foreach (['pc_model'=>'Model', 'pc_socket'=>'Socket', 'pc_ram'=>'RAM'] as $k => $v): ?>
      <div class="col"><input class="form-control form-control-sm" name="<?= $k ?>" placeholder="<?= $v ?>" value="<?= e($r[$k]) ?>"></div>
    <?php endforeach; ?>
    <div class="col-auto"><button class="btn btn-sm btn-primary">บันทึก</button></div>
  </form>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/_footer.php'; ?>

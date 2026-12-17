<?php
/* admin/pc_builds.php – แอดมินดูแลสเปคคอมของลูกค้าทุกคน: ค้นหา, จัดให้, แก้ไข, ให้คำแนะนำ, ปริ้น, ลบ */
require_once __DIR__ . '/../includes/pc_lib.php';
pc_admin_guard('pc_builds.php');

$editing = isset($_GET['new']) || isset($_GET['edit']);
$id = (int)($_GET['edit'] ?? 0);
$b  = ['user_id'=>0, 'build_name'=>'', 'items'=>'{}', 'admin_note'=>''];
if ($id) {
    $b = db_fetch_one('SELECT * FROM pc_builds WHERE build_id=?', 'i', [$id]);
    if (!$b) { flash('danger', 'ไม่พบสเปคนี้'); redirect('pc_builds.php'); }
}
$items = json_decode($b['items'], true) ?: [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['delete'])) {
        db_exec('DELETE FROM pc_builds WHERE build_id=?', 'i', [(int)$_POST['delete']]);
        flash('info', 'ลบสเปคแล้ว');
        redirect('pc_builds.php');
    }
    $b['user_id']    = (int)($_POST['user_id'] ?? 0);
    $b['build_name'] = mb_substr(trim((string)($_POST['build_name'] ?? '')), 0, 150);
    $b['admin_note'] = mb_substr(trim((string)($_POST['admin_note'] ?? '')), 0, 3000);
    $items = [];
    foreach (PC_PARTS as $part => $_) {
        $pid = (int)($_POST['part'][$part] ?? 0);
        if ($pid) $items[$part] = [$pid, max(1, min((int)($_POST['qty'][$part] ?? 1), PC_MAXQTY[$part] ?? 1))];
    }
    if (!db_fetch_one('SELECT 1 FROM shop_user WHERE user_id=?', 'i', [$b['user_id']])) $errors[] = 'กรุณาเลือกลูกค้า';
    if ($b['build_name'] === '') $errors[] = 'กรุณาตั้งชื่อสเปค';
    if (!$items) $errors[] = 'กรุณาเลือกอุปกรณ์อย่างน้อย 1 ชิ้น';
    if (!$errors) {
        $vals = [$b['user_id'], $b['build_name'], json_encode($items), $b['admin_note'] !== '' ? $b['admin_note'] : null];
        if ($id) db_exec('UPDATE pc_builds SET user_id=?, build_name=?, items=?, admin_note=? WHERE build_id=?', 'isssi', [...$vals, $id]);
        else     db_exec('INSERT INTO pc_builds (user_id,build_name,items,admin_note) VALUES (?,?,?,?)', 'isss', $vals);
        [, $problems] = pc_resolve($items);
        flash($problems ? 'warning' : 'success', 'บันทึกสเปคแล้ว' . ($problems ? ' แต่ควรตรวจสอบ: ' . implode(' / ', $problems) : ''));
        redirect('pc_builds.php');
    }
}

pc_admin_header('สเปคของลูกค้า', 'pc_builds.php');
if ($editing):
    $products = pc_products();
    $users = db_fetch_all('SELECT user_id,user_name,user_fullname,user_email FROM shop_user ORDER BY user_name');
?>
<h1 class="h4 mb-3"><?= $id ? 'แก้ไขสเปค #' . $id : 'จัดสเปคให้ลูกค้า' ?></h1>
<?php foreach ($errors as $m): ?><div class="alert alert-danger py-2"><?= e($m) ?></div><?php endforeach; ?>
<form method="post" class="panel">
  <?= csrf_field() ?>
  <div class="row g-3 mb-3">
    <div class="col-md-6"><label class="form-label" for="user_id">ลูกค้า *</label>
      <select class="form-select" name="user_id" id="user_id"><option value="">— เลือกลูกค้า —</option>
        <?php foreach ($users as $u): ?><option value="<?= (int)$u['user_id'] ?>" <?= (int)$u['user_id'] === (int)$b['user_id'] ? 'selected' : '' ?>><?= e(($u['user_fullname'] ?: $u['user_name']) . ' (' . $u['user_email'] . ')') ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-md-6"><label class="form-label" for="build_name">ชื่อสเปค *</label>
      <input class="form-control" name="build_name" id="build_name" maxlength="150" value="<?= e($b['build_name']) ?>"></div>
  </div>
  <?php foreach (PC_PARTS as $part => $label): $sel = (int)($items[$part][0] ?? 0); ?>
    <div class="row g-2 align-items-center mb-2">
      <label class="col-md-2 fw-semibold" for="p_<?= $part ?>"><?= $label ?></label>
      <div class="col"><select class="form-select part" name="part[<?= $part ?>]" id="p_<?= $part ?>"><option value="" data-price="0">— ไม่เลือก —</option>
        <?php foreach ($products as $p): if ($p['pc_part'] !== $part) continue; ?>
          <option value="<?= (int)$p['pro_id'] ?>" data-price="<?= (float)$p['pro_price'] ?>" <?= (int)$p['pro_id'] === $sel ? 'selected' : '' ?>><?= e($p['pro_name'] . ' — ' . money($p['pro_price']) . ' บาท (เหลือ ' . (int)$p['pro_stock'] . ')') ?></option>
        <?php endforeach; ?>
      </select></div>
      <div class="col-3 col-md-1"><input type="number" class="form-control qty" name="qty[<?= $part ?>]" aria-label="จำนวน <?= $label ?>" min="1" max="<?= PC_MAXQTY[$part] ?? 1 ?>" value="<?= (int)($items[$part][1] ?? 1) ?>"></div>
    </div>
  <?php endforeach; ?>
  <div class="text-end fs-5 fw-bold text-danger my-3">รวม <span id="sum">0</span> บาท</div>
  <label class="form-label" for="admin_note">คำแนะนำถึงลูกค้า (ลูกค้าเห็นในหน้า "สเปคของฉัน")</label>
  <textarea class="form-control mb-3" name="admin_note" id="admin_note" rows="3"><?= e($b['admin_note']) ?></textarea>
  <button class="btn btn-primary">บันทึก</button> <a class="btn btn-outline-secondary" href="pc_builds.php">ยกเลิก</a>
</form>
<script>
  function calc(){var t=0;document.querySelectorAll('select.part').forEach(function(s){
    var q=s.closest('.row').querySelector('.qty');t+=s.selectedOptions[0].dataset.price*(+q.value||1)});
    document.getElementById('sum').textContent=t.toLocaleString('en-US')}
  document.addEventListener('input',calc);calc();
</script>
<?php else:
    $q = trim((string)($_GET['q'] ?? ''));
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $rows = db_fetch_all(
        'SELECT b.*, u.user_name, u.user_fullname, u.user_email, u.user_tel FROM pc_builds b LEFT JOIN shop_user u ON u.user_id=b.user_id
         WHERE b.build_name LIKE ? OR u.user_name LIKE ? OR u.user_fullname LIKE ? OR u.user_email LIKE ? OR u.user_tel LIKE ?
         ORDER BY b.updated_at DESC, b.build_id DESC LIMIT 200', 'sssss', array_fill(0, 5, $like));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h4 mb-0">สเปคคอมของลูกค้า</h1>
  <a class="btn btn-primary" href="?new=1"><i class="bi bi-plus-lg me-1"></i>จัดสเปคให้ลูกค้า</a>
</div>
<form class="d-flex gap-2 mb-3"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="ค้นหาชื่อลูกค้า อีเมล เบอร์โทร หรือชื่อสเปค"><button class="btn btn-secondary text-nowrap">ค้นหา</button></form>
<div class="panel table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>#</th><th>ลูกค้า</th><th>สเปค</th><th class="text-end">ราคาปัจจุบัน</th><th>แก้ไขล่าสุด</th><th class="text-end">จัดการ</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): [$lines, $problems] = pc_resolve(json_decode($r['items'], true) ?: []); ?>
    <tr>
      <td><?= (int)$r['build_id'] ?></td>
      <td><?= e($r['user_fullname'] ?: $r['user_name'] ?: '(ลบบัญชีแล้ว)') ?><div class="small text-muted"><?= e($r['user_email']) ?> <?= e($r['user_tel']) ?></div></td>
      <td><details><summary><?= e($r['build_name']) ?></summary><ul class="small mb-0 mt-1"><?php foreach ($lines as $part => $l): ?><li><?= e(PC_PARTS[$part] . ': ' . $l['name'] . ' x' . $l['qty']) ?></li><?php endforeach; ?></ul></details>
        <?php if ($problems): ?><span class="badge bg-warning text-dark" title="<?= e(implode("\n", $problems)) ?>">ควรตรวจสอบ</span><?php endif; ?></td>
      <td class="text-end"><?= money(pc_total($lines)) ?></td>
      <td class="small"><?= e(date('d/m/Y H:i', strtotime($r['updated_at']))) ?></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-outline-dark" target="_blank" title="ปริ้น" href="../build_print.php?id=<?= (int)$r['build_id'] ?>"><i class="bi bi-printer"></i></a>
        <a class="btn btn-sm btn-outline-primary" title="แก้ไข" href="?edit=<?= (int)$r['build_id'] ?>"><i class="bi bi-pencil"></i></a>
        <form method="post" class="d-inline" onsubmit="return confirm('ลบสเปคนี้?')"><?= csrf_field() ?>
          <button class="btn btn-sm btn-outline-danger" title="ลบ" name="delete" value="<?= (int)$r['build_id'] ?>"><i class="bi bi-trash"></i></button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">ไม่พบสเปค</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php endif; pc_admin_footer();

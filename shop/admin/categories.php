<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'หมวดหมู่สินค้า';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['type_id'] ?? 0);
    $name   = trim((string)($_POST['type_name'] ?? ''));

    try {
        if ($action === 'add' || $action === 'rename') {
            if ($name === '' || mb_strlen($name) > 100) {
                flash('danger', 'กรุณากรอกชื่อหมวดหมู่ (ไม่เกิน 100 ตัวอักษร)');
            } elseif (db_fetch_one('SELECT 1 FROM product_type WHERE type_name=? AND type_id<>?', 'si', [$name, $id])) {
                flash('danger', 'มีหมวดหมู่ชื่อนี้อยู่แล้ว');
            } elseif ($action === 'add') {
                db_exec('INSERT INTO product_type (type_name) VALUES (?)', 's', [$name]);
                flash('success', 'เพิ่มหมวดหมู่แล้ว');
            } else {
                db_exec('UPDATE product_type SET type_name=? WHERE type_id=?', 'si', [$name, $id]);
                flash('success', 'เปลี่ยนชื่อหมวดหมู่แล้ว');
            }
        } elseif ($action === 'delete') {
            $n = (int)db_fetch_one('SELECT COUNT(*) c FROM product WHERE type_id=?', 'i', [$id])['c'];
            if ($n > 0) {
                flash('warning', "ลบไม่ได้ เพราะยังมีสินค้า $n รายการในหมวดนี้ – ย้ายสินค้าไปหมวดอื่นก่อน");
            } else {
                db_exec('DELETE FROM product_type WHERE type_id=?', 'i', [$id]);
                flash('success', 'ลบหมวดหมู่แล้ว');
            }
        }
    } catch (Throwable $e) {
        error_log('category action failed: ' . $e->getMessage());
        flash('danger', 'เกิดข้อผิดพลาด กรุณาลองใหม่');
    }
    redirect('categories.php?' . http_build_query($_GET));
}

$q    = trim((string)($_GET['q'] ?? ''));
$rows = db_fetch_all('SELECT t.type_id,t.type_name,COUNT(p.pro_id) n FROM product_type t LEFT JOIN product p ON p.type_id=t.type_id WHERE t.type_name LIKE ? GROUP BY t.type_id,t.type_name ORDER BY t.type_id', 's', ['%' . addcslashes($q, '%_\\') . '%']);
require __DIR__ . '/_header.php';
?>
<h1 class="h3 mb-3">หมวดหมู่สินค้า</h1>
<form class="d-flex gap-2 mb-3" method="get">
  <input class="form-control" style="max-width:320px" name="q" value="<?= e($q) ?>" placeholder="ค้นหาชื่อหมวดหมู่" aria-label="ค้นหา">
  <button class="btn btn-secondary">ค้นหา</button><a class="btn btn-outline-secondary" href="categories.php">ล้าง</a>
</form>
<div class="row g-4">
  <div class="col-lg-8"><div class="panel p-0 overflow-hidden">
    <table class="table align-middle mb-0">
      <thead class="table-light"><tr><th style="width:60px">#</th><th>ชื่อหมวดหมู่</th><th class="text-center">สินค้า</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c): ?>
        <tr>
          <td><?= (int)$c['type_id'] ?></td>
          <td>
            <form method="post" class="d-flex gap-2 m-0"><?= csrf_field() ?>
              <input type="hidden" name="action" value="rename"><input type="hidden" name="type_id" value="<?= (int)$c['type_id'] ?>">
              <input class="form-control form-control-sm" name="type_name" value="<?= e($c['type_name']) ?>" maxlength="100" required>
              <button class="btn btn-sm btn-outline-primary">บันทึก</button>
            </form>
          </td>
          <td class="text-center"><a href="products.php?type=<?= (int)$c['type_id'] ?>"><?= (int)$c['n'] ?></a></td>
          <td class="text-end">
            <form method="post" class="m-0" onsubmit="return confirm('ลบหมวดหมู่นี้?')"><?= csrf_field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="type_id" value="<?= (int)$c['type_id'] ?>">
              <button class="btn btn-sm btn-outline-danger" <?= (int)$c['n'] > 0 ? 'disabled title="มีสินค้าในหมวดนี้"' : '' ?>><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div></div>
  <div class="col-lg-4"><div class="panel">
    <h2 class="h6 fw-bold">เพิ่มหมวดหมู่ใหม่</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add">
      <input class="form-control mb-2" name="type_name" placeholder="ชื่อหมวดหมู่" maxlength="100" required>
      <button class="btn btn-primary w-100">เพิ่ม</button>
    </form>
  </div></div>
</div>
<?php require __DIR__ . '/_footer.php'; ?>

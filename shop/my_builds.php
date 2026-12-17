<?php
/* my_builds.php – สเปคคอมที่ลูกค้าบันทึกไว้ (เห็นเฉพาะของตัวเอง) */
require_once __DIR__ . '/includes/pc_lib.php';

$user = require_login();
$uid  = (int)$user['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);
    $name   = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 150);

    if ($action === 'save') {
        [$lines] = pc_resolve($_SESSION['build'] ?? []);
        if (!$lines) { flash('warning', 'ยังไม่ได้เลือกอุปกรณ์'); redirect('builder.php'); }
        $items = array_map(fn($l) => [$l['id'], $l['qty']], $lines);
        db_exec('INSERT INTO pc_builds (user_id,build_name,items) VALUES (?,?,?)', 'iss',
            [$uid, $name !== '' ? $name : 'สเปควันที่ ' . date('d/m/Y H:i'), json_encode($items)]);
        flash('success', 'บันทึกสเปคเรียบร้อยแล้ว');
        redirect('my_builds.php');
    }

    $b = db_fetch_one('SELECT * FROM pc_builds WHERE build_id=? AND user_id=?', 'ii', [$id, $uid]);
    if (!$b) { flash('danger', 'ไม่พบสเปคนี้'); redirect('my_builds.php'); }
    $items = json_decode($b['items'], true) ?: [];

    switch ($action) {
        case 'rename':
            if ($name !== '') {
                db_exec('UPDATE pc_builds SET build_name=? WHERE build_id=? AND user_id=?', 'sii', [$name, $id, $uid]);
                flash('success', 'เปลี่ยนชื่อแล้ว');
            }
            break;
        case 'delete':
            db_exec('DELETE FROM pc_builds WHERE build_id=? AND user_id=?', 'ii', [$id, $uid]);
            flash('info', 'ลบสเปคแล้ว');
            break;
        case 'edit':
            $_SESSION['build'] = $items;
            flash('info', 'โหลดสเปคเข้าหน้าจัดสเปคแล้ว แก้ไขเสร็จกด "บันทึกสเปค" จะได้เป็นสเปคใหม่');
            redirect('builder.php');
        case 'cart':
            $err = pc_add_to_cart($items);
            if ($err === null) { flash('success', 'เพิ่มสเปคลงตะกร้าแล้ว'); redirect('cart.php'); }
            flash('warning', $err);
            break;
    }
    redirect('my_builds.php');
}

$builds = db_fetch_all('SELECT * FROM pc_builds WHERE user_id=? ORDER BY updated_at DESC, build_id DESC', 'i', [$uid]);
$page_title = 'สเปคของฉัน – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h1 class="h3 mb-0"><i class="bi bi-pc-display me-2"></i>สเปคของฉัน</h1>
  <a class="btn btn-primary" href="builder.php"><i class="bi bi-plus-lg me-1"></i>จัดสเปคใหม่</a>
</div>
<?php if (!$builds): ?>
  <div class="panel text-center py-5"><p class="mb-0">ยังไม่มีสเปคที่บันทึกไว้</p></div>
<?php endif; ?>
<?php foreach ($builds as $b): [$lines, $problems] = pc_resolve(json_decode($b['items'], true) ?: []); $id = (int)$b['build_id']; ?>
  <div class="panel mb-3">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <div><h2 class="h5 fw-bold mb-0"><?= e($b['build_name']) ?></h2>
        <small class="text-muted">แก้ไขล่าสุด <?= e(date('d/m/Y H:i', strtotime($b['updated_at']))) ?></small></div>
      <div class="fs-5 fw-bold text-danger"><?= money(pc_total($lines)) ?> บาท</div>
    </div>
    <div class="table-responsive"><table class="table table-sm my-2">
      <?php foreach ($lines as $part => $l): ?>
        <tr><th style="width:130px"><?= e(PC_PARTS[$part]) ?></th><td><?= e($l['name']) ?></td><td class="text-center">x<?= $l['qty'] ?></td><td class="text-end"><?= money($l['price'] * $l['qty']) ?></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?php if ($b['admin_note']): ?><div class="alert alert-info py-2 small"><strong>คำแนะนำจากร้าน:</strong> <?= nl2br(e($b['admin_note'])) ?></div><?php endif; ?>
    <?php foreach ($problems as $m): ?><div class="alert alert-warning py-1 px-2 small mb-1"><?= e($m) ?></div><?php endforeach; ?>
    <div class="d-flex flex-wrap gap-2 mt-2">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn btn-danger btn-sm" name="action" value="cart" <?= $problems || !$lines ? 'disabled' : '' ?>><i class="bi bi-cart-plus me-1"></i>ใส่ตะกร้า</button>
        <button class="btn btn-outline-primary btn-sm" name="action" value="edit"><i class="bi bi-pencil me-1"></i>เปิดแก้ไข</button>
        <a class="btn btn-outline-dark btn-sm" target="_blank" href="build_print.php?id=<?= $id ?>"><i class="bi bi-printer me-1"></i>ปริ้น</a>
        <button class="btn btn-outline-secondary btn-sm" name="action" value="delete" onclick="return confirm('ลบสเปคนี้?')"><i class="bi bi-trash me-1"></i>ลบ</button>
      </form>
      <form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="rename">
        <input class="form-control form-control-sm" name="name" maxlength="150" value="<?= e($b['build_name']) ?>" aria-label="ชื่อสเปค">
        <button class="btn btn-outline-secondary btn-sm text-nowrap">เปลี่ยนชื่อ</button>
      </form>
    </div>
  </div>
<?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>

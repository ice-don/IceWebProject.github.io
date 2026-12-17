<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'ผู้ใช้งาน';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $uid  = (int)($_POST['user_id'] ?? 0);
    $role = (string)($_POST['role'] ?? '');
    if (($_POST['action'] ?? '') === 'role' && in_array($role, ['admin', 'user'], true)) {
        if ($uid === (int)$admin['user_id']) {
            flash('warning', 'ไม่สามารถเปลี่ยนสิทธิ์ของบัญชีที่กำลังใช้งานอยู่ได้');
        } else {
            db_exec("UPDATE shop_user SET user_type=? WHERE user_id=? AND user_type IN ('admin','user','customer')", 'si', [$role, $uid]);
            flash('success', 'เปลี่ยนสิทธิ์ผู้ใช้แล้ว');
        }
    }
    redirect('users.php?' . http_build_query($_GET));
}

$q     = trim((string)($_GET['q'] ?? ''));
$page  = max(1, (int)($_GET['page'] ?? 1));
$per   = 20;
$where = '1=1'; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where = '(u.user_name LIKE ? OR u.user_fullname LIKE ? OR u.user_email LIKE ?)';
    $types = 'sss'; $params = [$like, $like, $like];
}
$total = (int)db_fetch_one("SELECT COUNT(*) c FROM shop_user u WHERE $where", $types, $params)['c'];
$pages = max(1, (int)ceil($total / $per));
$page  = min($page, $pages);
$rows  = db_fetch_all(
    "SELECT u.user_id,u.user_name,u.user_fullname,u.user_email,u.user_tel,u.user_type,
            (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.user_id) orders_n,
            (SELECT COALESCE(SUM(o.order_total),0) FROM orders o WHERE o.user_id=u.user_id AND o.order_status IN ('paid','shipped')) spent
     FROM shop_user u WHERE $where ORDER BY u.user_id LIMIT $per OFFSET " . (($page - 1) * $per),
    $types,
    $params
);
require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">ผู้ใช้งาน <small class="text-muted fs-6">(<?= $total ?>)</small></h1>
  <form class="d-flex gap-2" method="get"><input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="ชื่อ / อีเมล"><button class="btn btn-sm btn-secondary">ค้นหา</button></form>
</div>
<div class="panel p-0 overflow-hidden"><div class="table-responsive">
  <table class="table align-middle mb-0">
    <thead class="table-light"><tr><th>#</th><th>ผู้ใช้</th><th>เบอร์โทร</th><th class="text-center">ออเดอร์</th><th class="text-end">ยอดซื้อ</th><th>สิทธิ์</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $u): $self = (int)$u['user_id'] === (int)$admin['user_id']; ?>
      <tr>
        <td><?= (int)$u['user_id'] ?></td>
        <td><div class="fw-semibold"><?= e($u['user_name']) ?> <?= $self ? '<span class="badge bg-info text-dark">คุณ</span>' : '' ?></div>
            <div class="small text-muted"><?= e($u['user_fullname']) ?> · <?= e($u['user_email']) ?></div></td>
        <td><?= e($u['user_tel']) ?></td>
        <td class="text-center"><?= (int)$u['orders_n'] ?></td>
        <td class="text-end"><?= money($u['spent']) ?></td>
        <td>
          <form method="post" class="d-flex gap-1 m-0"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
            <select name="role" class="form-select form-select-sm" style="width:110px" <?= $self ? 'disabled' : '' ?>>
              <option value="user" <?= $u['user_type'] !== 'admin' ? 'selected' : '' ?>>ลูกค้า</option>
              <option value="admin" <?= $u['user_type'] === 'admin' ? 'selected' : '' ?>>ผู้ดูแล</option>
            </select>
            <button class="btn btn-sm btn-outline-primary" <?= $self ? 'disabled' : '' ?>>บันทึก</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div></div>
<?= admin_pager($page, $pages) ?>
<?php require __DIR__ . '/_footer.php'; ?>

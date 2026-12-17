<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'รีวิวสินค้า';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        db_exec('DELETE FROM reviews WHERE review_id=?', 'i', [(int)($_POST['review_id'] ?? 0)]);
        flash('success', 'ลบรีวิวแล้ว');
    }
    redirect('reviews.php?' . http_build_query($_GET));
}

$page  = max(1, (int)($_GET['page'] ?? 1));
$per   = 20;
$q    = trim((string)($_GET['q'] ?? ''));
$type = (int)($_GET['type'] ?? 0);
$star = (int)($_GET['star'] ?? 0);
$where = ['1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.pro_name LIKE ? OR u.user_name LIKE ? OR r.comment LIKE ?)';
    $types .= 'sss'; array_push($params, $like, $like, $like);
}
if ($type > 0) { $where[] = 'p.type_id=?'; $types .= 'i'; $params[] = $type; }
if ($star >= 1 && $star <= 5) { $where[] = 'r.rating=?'; $types .= 'i'; $params[] = $star; }
$from = 'FROM reviews r JOIN product p ON p.pro_id=r.pro_id JOIN shop_user u ON u.user_id=r.user_id WHERE ' . implode(' AND ', $where);
$total = (int)db_fetch_one("SELECT COUNT(*) c $from", $types, $params)['c'];
$pages = max(1, (int)ceil($total / $per));
$page  = min($page, $pages);
$rows  = db_fetch_all(
    "SELECT r.*, p.pro_name, u.user_name $from ORDER BY r.created_at DESC LIMIT $per OFFSET " . (($page - 1) * $per),
    $types,
    $params
);
require __DIR__ . '/_header.php';
?>
<h1 class="h3 mb-3">รีวิวสินค้า <small class="text-muted fs-6">(<?= $total ?>)</small></h1>
<form class="panel mb-3 row g-2 mx-0" method="get">
  <div class="col-md-5"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="ชื่อสินค้า / ผู้รีวิว / ความคิดเห็น" aria-label="ค้นหา"></div>
  <div class="col-md-3"><select class="form-select" name="type" aria-label="หมวดหมู่"><option value="0">ทุกหมวดหมู่</option>
    <?php foreach (categories() as $c): ?><option value="<?= (int)$c['type_id'] ?>" <?= $type === (int)$c['type_id'] ? 'selected' : '' ?>><?= e($c['type_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><select class="form-select" name="star" aria-label="คะแนน"><option value="0">ทุกคะแนน</option>
    <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= $star === $i ? 'selected' : '' ?>><?= $i ?> ดาว</option><?php endfor; ?></select></div>
  <div class="col-md-2 d-flex gap-2"><button class="btn btn-secondary flex-fill">ค้นหา</button><a class="btn btn-outline-secondary" href="reviews.php">ล้าง</a></div>
</form>
<div class="panel p-0 overflow-hidden"><div class="table-responsive">
  <table class="table align-middle mb-0">
    <thead class="table-light"><tr><th>วันที่</th><th>สินค้า</th><th>ผู้รีวิว</th><th>คะแนน</th><th>ความคิดเห็น</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="text-nowrap"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></td>
        <td><a href="../product.php?id=<?= (int)$r['pro_id'] ?>#reviews" target="_blank" rel="noopener"><?= e(mb_strimwidth($r['pro_name'], 0, 45, '…')) ?></a></td>
        <td><?= e($r['user_name']) ?></td>
        <td class="text-nowrap"><?= stars((float)$r['rating']) ?></td>
        <td><?= nl2br(e($r['comment'])) ?></td>
        <td class="text-end"><form method="post" class="m-0" onsubmit="return confirm('ลบรีวิวนี้?')"><?= csrf_field() ?>
          <input type="hidden" name="action" value="delete"><input type="hidden" name="review_id" value="<?= (int)$r['review_id'] ?>">
          <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">ไม่พบรีวิว</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?= admin_pager($page, $pages) ?>
<?php require __DIR__ . '/_footer.php'; ?>

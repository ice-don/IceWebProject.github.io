<?php
require_once __DIR__ . '/_init.php';
$adm_title = 'ข้อความติดต่อ';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['msg_id'] ?? 0);
    switch ((string)($_POST['action'] ?? '')) {
        case 'read':   db_exec('UPDATE contact_messages SET is_read=1 WHERE msg_id=?', 'i', [$id]); break;
        case 'unread': db_exec('UPDATE contact_messages SET is_read=0 WHERE msg_id=?', 'i', [$id]); break;
        case 'delete': db_exec('DELETE FROM contact_messages WHERE msg_id=?', 'i', [$id]); flash('success', 'ลบข้อความแล้ว'); break;
        case 'read_all': db_exec('UPDATE contact_messages SET is_read=1 WHERE is_read=0'); flash('success', 'ทำเครื่องหมายอ่านแล้วทั้งหมด'); break;
    }
    redirect('messages.php?' . http_build_query($_GET));
}

$only  = ($_GET['show'] ?? '') === 'unread';
$page  = max(1, (int)($_GET['page'] ?? 1));
$per   = 15;
$q     = trim((string)($_GET['q'] ?? ''));
$where = [$only ? 'is_read=0' : '1=1']; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';
    $types = 'ssss'; $params = [$like, $like, $like, $like];
}
$w     = 'WHERE ' . implode(' AND ', $where);
$total = (int)db_fetch_one("SELECT COUNT(*) c FROM contact_messages $w", $types, $params)['c'];
$pages = max(1, (int)ceil($total / $per));
$page  = min($page, $pages);
$rows  = db_fetch_all("SELECT * FROM contact_messages $w ORDER BY created_at DESC LIMIT $per OFFSET " . (($page - 1) * $per), $types, $params);
require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">ข้อความติดต่อ <small class="text-muted fs-6">(<?= $total ?>)</small></h1>
  <div class="d-flex gap-2">
    <a class="btn btn-sm <?= $only ? 'btn-primary' : 'btn-outline-primary' ?>" href="messages.php?show=unread">ยังไม่อ่าน</a>
    <a class="btn btn-sm <?= !$only ? 'btn-primary' : 'btn-outline-primary' ?>" href="messages.php">ทั้งหมด</a>
    <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-sm btn-outline-secondary">อ่านแล้วทั้งหมด</button></form>
  </div>
</div>

<form class="d-flex gap-2 mb-3" method="get">
  <?php if ($only): ?><input type="hidden" name="show" value="unread"><?php endif; ?>
  <input class="form-control" style="max-width:360px" name="q" value="<?= e($q) ?>" placeholder="ชื่อ / อีเมล / หัวข้อ / ข้อความ" aria-label="ค้นหา">
  <button class="btn btn-secondary">ค้นหา</button><a class="btn btn-outline-secondary" href="messages.php">ล้าง</a>
</form>

<?php foreach ($rows as $m): ?>
  <div class="panel mb-3 <?= $m['is_read'] ? '' : 'border-primary' ?>">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <div>
        <?php if (!$m['is_read']): ?><span class="badge bg-primary me-1">ใหม่</span><?php endif; ?>
        <strong><?= e($m['subject'] ?: '(ไม่มีหัวข้อ)') ?></strong>
        <div class="small text-muted"><?= e($m['name']) ?> · <a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a> · <?= e(date('d/m/Y H:i', strtotime($m['created_at']))) ?></div>
      </div>
      <div class="d-flex gap-1 align-items-start">
        <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="msg_id" value="<?= (int)$m['msg_id'] ?>">
          <input type="hidden" name="action" value="<?= $m['is_read'] ? 'unread' : 'read' ?>">
          <button class="btn btn-sm btn-outline-secondary"><?= $m['is_read'] ? 'ทำเป็นยังไม่อ่าน' : 'ทำเป็นอ่านแล้ว' ?></button></form>
        <form method="post" class="m-0" onsubmit="return confirm('ลบข้อความนี้?')"><?= csrf_field() ?><input type="hidden" name="msg_id" value="<?= (int)$m['msg_id'] ?>">
          <input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
      </div>
    </div>
    <p class="mb-0 mt-2"><?= nl2br(e($m['message'])) ?></p>
  </div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="panel text-center text-muted py-4">ไม่มีข้อความ</div><?php endif; ?>
<?= admin_pager($page, $pages) ?>
<?php require __DIR__ . '/_footer.php'; ?>

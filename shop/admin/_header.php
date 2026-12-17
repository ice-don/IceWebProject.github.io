<?php
/* admin/_header.php – expects _init.php loaded; optional $adm_title */
$adm_title = $adm_title ?? 'จัดการร้านค้า';
$cur = basename($_SERVER['SCRIPT_NAME']);
$awaiting = (int)db_fetch_one("SELECT COUNT(*) c FROM orders WHERE order_status='slip_uploaded'")['c'];
$unread   = (int)db_fetch_one('SELECT COUNT(*) c FROM contact_messages WHERE is_read=0')['c'];
$chatUnread = (int)db_fetch_one('SELECT COUNT(*) c FROM chat_threads WHERE admin_unread>0')['c'];

$menu = [
    ['index.php',      'bi-speedometer2', 'แดชบอร์ด',        []],
    ['orders.php',     'bi-receipt',      'คำสั่งซื้อ',       ['order.php']],
    ['products.php',   'bi-box-seam',     'สินค้า',          ['product_form.php']],
    ['categories.php', 'bi-tags',         'หมวดหมู่',        []],
    ['reviews.php',    'bi-star',         'รีวิว',           []],
    ['messages.php',   'bi-envelope',     'ข้อความติดต่อ',    []],
    ['users.php',      'bi-people',       'ผู้ใช้งาน',        []],
    ['chat.php', 'bi-chat-dots', 'แชทลูกค้า', ['chat_api.php']],
    ['pc_parts.php', 'bi-cpu', 'ตั้งค่าจัดสเปค', []],
    ['pc_orders.php', 'bi-pc-display-horizontal', 'ออเดอร์จัดคอม', []],
    ['pc_builds.php', 'bi-pc-display', 'สเปคของลูกค้า', []],
];
$badges = ['orders.php' => $awaiting, 'messages.php' => $unread];
$badges = ['orders.php' => $awaiting, 'messages.php' => $unread, 'chat.php' => $chatUnread];

?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($adm_title) ?> – Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body { font-family: 'Sarabun', Tahoma, sans-serif; background: #f4f6fa; }
    .adm-side { background: #0f1a33; min-height: 100vh; width: 230px; flex: 0 0 230px; }
    .adm-side a { color: #aab4cc; padding: .6rem 1rem; display: flex; align-items: center; gap: .6rem; border-radius: 8px; text-decoration: none; }
    .adm-side a:hover { background: #1a2a52; color: #fff; }
    .adm-side a.active { background: #1a56db; color: #fff; }
    .panel { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1.25rem; }
    .thumb { width: 52px; height: 52px; object-fit: contain; background: #fff; border: 1px solid #e3e7ef; border-radius: 6px; }
    .stat { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1rem 1.25rem; height: 100%; }
    .stat .n { font-size: 1.7rem; font-weight: 700; }
    .bar { background: #1a56db; border-radius: 4px 4px 0 0; min-height: 2px; }
    @media (max-width: 991.98px) { .adm-side { width: 100%; min-height: 0; flex-basis: auto; } .adm-wrap { flex-direction: column; } }
  </style>
</head>
<body>
<div class="d-flex adm-wrap">
  <aside class="adm-side p-3">
    <div class="text-white fw-bold fs-5 mb-3"><i class="bi bi-cpu-fill me-1"></i><?= e(SHOP_NAME) ?> <small class="fw-normal opacity-50">Admin</small></div>
    <nav class="d-flex flex-column gap-1">
      <?php foreach ($menu as [$file, $icon, $label, $also]): ?>
        <a href="<?= e($file) ?>" class="<?= ($cur === $file || in_array($cur, $also, true)) ? 'active' : '' ?>">
          <i class="bi <?= e($icon) ?>"></i><span class="flex-grow-1"><?= e($label) ?></span>
          <?php if (!empty($badges[$file])): ?><span class="badge bg-danger rounded-pill"><?= (int)$badges[$file] ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <hr class="border-secondary my-2">
      <a href="../index.php"><i class="bi bi-shop"></i>ดูหน้าร้าน</a>
      <form action="../logout.php" method="post" class="m-0"><?= csrf_field() ?>
        <button class="btn btn-link text-start w-100 text-decoration-none" style="color:#ff8a8a;padding:.6rem 1rem" type="submit"><i class="bi bi-box-arrow-right me-2"></i>ออกจากระบบ</button>
      </form>
    </nav>
    <div class="small text-secondary mt-3 px-2">เข้าสู่ระบบ: <?= e($admin['user_name']) ?></div>
  </aside>

  <main class="flex-grow-1 p-3 p-lg-4" style="min-width:0">
    <?= flash_render() ?>

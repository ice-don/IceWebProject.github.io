<?php
/* includes/header.php – expects config.php already loaded; optional $page_title */
$user       = current_user();
$cartCount  = cart_count();
$cats       = categories();
$qCurrent   = (string)($_GET['q'] ?? '');
$typeNow    = (int)($_GET['type'] ?? 0);
$page_title = $page_title ?? SHOP_NAME;
log_visit();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($page_title) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>

<div class="topbar d-none d-md-block">
  <div class="container-xl d-flex justify-content-between">
    <span><i class="bi bi-truck me-1"></i>ส่งฟรีเมื่อซื้อครบ <?= money(FREE_SHIPPING_OVER) ?> บาท</span>
    <span><a href="contact.php">ติดต่อเรา</a></span>
  </div>
</div>

<nav class="navbar navbar-expand-lg navbar-dark site-nav sticky-top">
  <div class="container-xl">
    <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-cpu-fill me-1"></i><?= e(SHOP_NAME) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
            aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNav">
      <form class="flex-grow-1 my-2 my-lg-0 mx-lg-3" action="products.php" method="get" role="search">
        <div class="input-group">
          <select name="type" class="form-select search-type" aria-label="หมวดหมู่">
            <option value="0">ทุกหมวดหมู่</option>
            <?php foreach ($cats as $c): ?>
              <option value="<?= (int)$c['type_id'] ?>" <?= $typeNow === (int)$c['type_id'] ? 'selected' : '' ?>>
                <?= e($c['type_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <input type="search" name="q" value="<?= e($qCurrent) ?>" class="form-control"
                 placeholder="ค้นหาสินค้า ยี่ห้อ หรือรหัสสินค้า" aria-label="ค้นหาสินค้า">
          <button class="btn btn-warning" type="submit" aria-label="ค้นหา"><i class="bi bi-search"></i></button>
        </div>
      </form>

      <ul class="navbar-nav align-items-lg-center gap-lg-2">
        <li class="nav-item">
          <a class="nav-link position-relative" href="cart.php">
            <i class="bi bi-cart3 fs-5 me-1"></i>ตะกร้า
            <?php if ($cartCount > 0): ?>
              <span class="badge rounded-pill bg-danger cart-badge"><?= $cartCount ?></span>
            <?php endif; ?>
          </a>
        </li>

        <?php if ($user): ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle me-1"></i><?= e($user['user_name']) ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end">
              <li><a class="dropdown-item" href="orders.php"><i class="bi bi-box-seam me-2"></i>คำสั่งซื้อของฉัน</a></li>
              <li><a class="dropdown-item" href="chat.php"><i class="bi bi-chat-dots me-2"></i>แชทกับร้านค้า</a></li>
              <?php if ($user['user_type'] === 'admin' && is_file(__DIR__ . '/../admin/index.php')): ?>
                <li><a class="dropdown-item" href="admin/index.php"><i class="bi bi-speedometer2 me-2"></i>จัดการร้านค้า</a></li>
              <?php endif; ?>
              <li><hr class="dropdown-divider"></li>
              <li>
                <form action="logout.php" method="post" class="m-0">
                  <?= csrf_field() ?>
                  <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>ออกจากระบบ</button>
                </form>
              </li>
            </ul>
          </li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="login.php"><i class="bi bi-box-arrow-in-right me-1"></i>เข้าสู่ระบบ</a></li>
          <li class="nav-item"><a class="btn btn-outline-light btn-sm" href="register.php">สมัครสมาชิก</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<div class="catbar">
  <div class="container-xl">
    <a href="products.php" class="<?= basename($_SERVER['SCRIPT_NAME']) === 'products.php' && !$typeNow ? 'active' : '' ?>">สินค้าทั้งหมด</a>
    <a href="builder.php"><i class="bi bi-tools me-1"></i>จัดสเปคคอม</a>
    <?php foreach ($cats as $c): ?>
      <a href="products.php?type=<?= (int)$c['type_id'] ?>"
         class="<?= $typeNow === (int)$c['type_id'] ? 'active' : '' ?>">
        <i class="bi <?= e(category_icon($c['type_name'])) ?> me-1"></i><?= e($c['type_name']) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<main class="container-xl py-4">
<?= flash_render() ?>

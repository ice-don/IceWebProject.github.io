<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/product_card.php';

$page_title = SHOP_NAME . ' – ร้านอุปกรณ์คอมพิวเตอร์ออนไลน์';

$base = product_select_sql() . 'WHERE p.is_active=1 ';
$new  = db_fetch_all($base . 'ORDER BY p.created_at DESC, p.pro_id DESC LIMIT 8');
$sale = db_fetch_all($base . 'AND p.pro_price_old > p.pro_price ORDER BY (p.pro_price_old - p.pro_price)/p.pro_price_old DESC LIMIT 4');
$best = db_fetch_all($base . 'ORDER BY sold DESC, p.pro_views DESC LIMIT 4');

require __DIR__ . '/includes/header.php';
?>

<section class="hero mb-4">
  <div class="position-relative" style="z-index:1; max-width: 560px;">
    <span class="badge bg-warning text-dark mb-2">ศูนย์รวมสินค้าไอที</span>
    <h1 class="display-6" style="line-height: 1.5;" letter-spacing: 1px;>ครบเครื่องเรื่องไอที<br>เลือกสเปกที่ใช่ ในสไตล์คุณ</h1>
    <p class="mb-3 opacity-75">รวมอุปกรณ์คอมพิวเตอร์และเกมมิ่งเกียร์คุณภาพ พร้อมตอบโจทย์ทุกการใช้งานในที่เดียว</p>
    <a href="products.php" class="btn btn-warning btn-lg px-4">เลือกซื้อสินค้า <i class="bi bi-arrow-right ms-1"></i></a>
  </div>
</section>

<section class="service-strip row g-3 mb-2">
  <div class="col-6 col-lg-3"><div class="item"><i class="bi bi-truck"></i><div><strong>ส่งฟรี</strong><div class="small text-muted">ซื้อครบ <?= money(FREE_SHIPPING_OVER) ?> บาท</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="item"><i class="bi bi-patch-check"></i><div><strong>ของแท้ 100%</strong><div class="small text-muted">มีรับประกันสินค้า</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="item"><i class="bi bi-shield-lock"></i><div><strong>ชำระเงินปลอดภัย</strong><div class="small text-muted">โอนเงิน แนบสลิป</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="item"><i class="bi bi-headset"></i><div><strong>ติดต่อได้ตลอด</strong><div class="small text-muted">ทีมงานพร้อมช่วยเหลือ</div></div></div></div>
</section>

<h2 class="section-title h4">หมวดหมู่สินค้า</h2>
<div class="row row-cols-3 row-cols-md-4 row-cols-lg-7 g-3">
  <?php foreach (categories() as $c): ?>
    <div class="col">
      <a class="cat-tile" href="products.php?type=<?= (int)$c['type_id'] ?>">
        <i class="bi <?= e(category_icon($c['type_name'])) ?>"></i>
        <span class="small fw-semibold"><?= e($c['type_name']) ?></span>
      </a>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($sale): ?>
  <h2 class="section-title h4">โปรโมชัน ลดราคา</h2>
  <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
    <?php foreach ($sale as $p) echo product_card($p); ?>
  </div>
<?php endif; ?>

<h2 class="section-title h4 d-flex justify-content-between align-items-center">
  <span>สินค้ามาใหม่</span>
  <a href="products.php?sort=new" class="btn btn-sm btn-outline-primary">ดูทั้งหมด</a>
</h2>
<div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
  <?php foreach ($new as $p) echo product_card($p); ?>
  <?php if (!$new): ?><p class="text-muted">ยังไม่มีสินค้า</p><?php endif; ?>
</div>

<?php if ($best): ?>
  <h2 class="section-title h4">สินค้าขายดี</h2>
  <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
    <?php foreach ($best as $p) echo product_card($p); ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

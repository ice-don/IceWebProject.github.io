<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/product_card.php';

$id = (int)($_GET['id'] ?? 0);
$product = db_fetch_one(product_select_sql() . 'WHERE p.pro_id=? AND p.is_active=1', 'i', [$id]);
if ($product === null) {
    http_response_code(404);
    $page_title = 'ไม่พบสินค้า';
    require __DIR__ . '/includes/header.php';
    echo '<div class="panel text-center py-5"><h1 class="h4">ไม่พบสินค้านี้</h1><a href="products.php" class="btn btn-primary mt-3">กลับไปเลือกสินค้า</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ---- review submit ---- */
function user_bought(int $userId, int $proId): bool
{
    return db_fetch_one(
        "SELECT 1 FROM order_detail d JOIN orders o ON o.order_id=d.order_id
         WHERE o.user_id=? AND d.pro_id=? AND o.order_status IN ('paid','shipped') LIMIT 1",
        'ii',
        [$userId, $proId]
    ) !== null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $u = require_login();
    $rating  = (int)($_POST['rating'] ?? 0);
    $comment = trim((string)($_POST['comment'] ?? ''));
    if ($rating < 1 || $rating > 5) {
        flash('danger', 'กรุณาให้คะแนน 1–5 ดาว');
    } elseif (!user_bought((int)$u['user_id'], $id)) {
        flash('warning', 'รีวิวได้เฉพาะผู้ที่ซื้อและชำระเงินสินค้านี้แล้ว');
    } else {
        db_exec(
            'INSERT INTO reviews (pro_id,user_id,rating,comment) VALUES (?,?,?,?)
             ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment), created_at=NOW()',
            'iiis',
            [$id, (int)$u['user_id'], $rating, mb_substr($comment, 0, 1000)]
        );
        flash('success', 'บันทึกรีวิวเรียบร้อยแล้ว ขอบคุณครับ');
    }
    redirect('product.php?id=' . $id . '#reviews');
}

/* ---- count a view once per session ---- */
if (empty($_SESSION['viewed'][$id])) {
    db_exec('UPDATE product SET pro_views=pro_views+1 WHERE pro_id=?', 'i', [$id]);
    $_SESSION['viewed'][$id] = true;
    $product['pro_views'] = (int)$product['pro_views'] + 1;
}

/* ---- gallery (main image first, no duplicates) ---- */
$gallery = [];
if (!empty($product['pro_img'])) {
    $gallery[] = $product['pro_img'];
}
foreach (db_fetch_all('SELECT img_path FROM product_images WHERE pro_id=? ORDER BY img_id', 'i', [$id]) as $row) {
    $gallery[] = $row['img_path'];
}
$gallery = array_values(array_unique($gallery));
$gallery = array_values(array_filter($gallery, fn($p) => is_file(__DIR__ . '/' . $p)));
if (!$gallery) {
    $gallery = [''];   // -> placeholder
}

$reviews = db_fetch_all(
    'SELECT r.rating,r.comment,r.created_at,u.user_name FROM reviews r
     JOIN shop_user u ON u.user_id=r.user_id WHERE r.pro_id=? ORDER BY r.created_at DESC LIMIT 50',
    'i',
    [$id]
);
$related = db_fetch_all(
    product_select_sql() . 'WHERE p.is_active=1 AND p.type_id<=>? AND p.pro_id<>? ORDER BY p.created_at DESC LIMIT 4',
    'ii',
    [$product['type_id'] !== null ? (int)$product['type_id'] : null, $id]
);

$user    = current_user();
$canReview = $user !== null && user_bought((int)$user['user_id'], $id);
$stock   = (int)$product['pro_stock'];
$price   = (float)$product['pro_price'];
$old     = (float)($product['pro_price_old'] ?? 0);
$discount = ($old > $price && $old > 0) ? (int)round(($old - $price) / $old * 100) : 0;

$page_title = $product['pro_name'] . ' – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>

<nav aria-label="breadcrumb">
  <ol class="breadcrumb small">
    <li class="breadcrumb-item"><a href="index.php">หน้าแรก</a></li>
    <?php if ($product['type_name']): ?>
      <li class="breadcrumb-item"><a href="products.php?type=<?= (int)$product['type_id'] ?>"><?= e($product['type_name']) ?></a></li>
    <?php endif; ?>
    <li class="breadcrumb-item active" aria-current="page"><?= e($product['pro_brand'] ?: $product['pro_code']) ?></li>
  </ol>
</nav>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="gallery-main"><img id="mainImage" src="<?= e(img_url($gallery[0])) ?>" alt="<?= e($product['pro_name']) ?>"></div>
    <?php if (count($gallery) > 1): ?>
      <div class="gallery-thumbs">
        <?php foreach ($gallery as $i => $path): ?>
          <img src="<?= e(img_url($path)) ?>" alt="รูปที่ <?= $i + 1 ?>" class="<?= $i === 0 ? 'active' : '' ?>" data-full="<?= e(img_url($path)) ?>">
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="col-lg-6">
    <div class="buy-box">
      <div class="small text-muted mb-1"><?= e($product['pro_brand']) ?></div>
      <h1 class="h4 fw-bold"><?= e($product['pro_name']) ?></h1>
      <div class="small text-muted mb-2">
        รหัสสินค้า: <?= e($product['pro_code']) ?>
        <?php if ($product['review_count'] > 0): ?>
          &nbsp;·&nbsp; <?= stars((float)$product['avg_rating']) ?> (<?= (int)$product['review_count'] ?> รีวิว)
        <?php endif; ?>
        &nbsp;·&nbsp; ขายแล้ว <?= number_format((int)$product['sold']) ?> ชิ้น
        &nbsp;·&nbsp; <i class="bi bi-eye"></i> <?= number_format((int)$product['pro_views']) ?>
      </div>

      <div class="d-flex align-items-baseline gap-3 my-3">
        <span class="price"><?= money($price) ?>.-</span>
        <?php if ($discount > 0): ?>
          <span class="price-old"><?= money($old) ?>.-</span>
          <span class="badge bg-danger">ลด <?= $discount ?>%</span>
        <?php endif; ?>
      </div>

      <ul class="list-unstyled small mb-3">
        <li><i class="bi bi-shield-check text-success me-1"></i>รับประกัน: <?= e($product['pro_warranty'] ?: 'ตามเงื่อนไขร้านค้า') ?></li>
        <li>
          <i class="bi bi-box-seam text-primary me-1"></i>
          <?php if ($stock < 1): ?><span class="text-danger fw-semibold">สินค้าหมด</span>
          <?php elseif ($stock <= 5): ?><span class="text-warning fw-semibold">เหลือเพียง <?= $stock ?> ชิ้น</span>
          <?php else: ?><span class="text-success fw-semibold">มีสินค้าพร้อมส่ง</span> (<?= $stock ?> ชิ้น)<?php endif; ?>
        </li>
        <li><i class="bi bi-truck text-primary me-1"></i>ส่งฟรีเมื่อซื้อครบ <?= money(FREE_SHIPPING_OVER) ?> บาท</li>
      </ul>

      <form action="cart.php" method="post" class="row g-2 align-items-center">
        <?= csrf_field() ?>
        <input type="hidden" name="pro_id" value="<?= $id ?>">
        <div class="col-auto">
          <label class="visually-hidden" for="qty">จำนวน</label>
          <input type="number" id="qty" name="qty" class="form-control qty-input" value="1" min="1" max="<?= max(1, $stock) ?>" <?= $stock < 1 ? 'disabled' : '' ?>>
        </div>
        <div class="col">
          <button class="btn btn-outline-danger w-100" type="submit" name="action" value="add" <?= $stock < 1 ? 'disabled' : '' ?>>
            <i class="bi bi-cart-plus me-1"></i>ใส่ตะกร้า
          </button>
        </div>
        <div class="col">
          <button class="btn btn-danger w-100" type="submit" name="action" value="buynow" <?= $stock < 1 ? 'disabled' : '' ?>>
            ซื้อเลย
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="spec-box mt-4">
  <h2 class="h5 fw-bold">รายละเอียดสินค้า</h2>
  <?= $product['pro_detail'] ? e($product['pro_detail']) : 'ไม่มีรายละเอียดเพิ่มเติม' ?>
</div>

<section class="panel mt-4" id="reviews">
  <h2 class="h5 fw-bold">รีวิวจากผู้ซื้อ (<?= count($reviews) ?>)</h2>

  <?php if ($canReview): ?>
    <form method="post" class="border rounded p-3 mb-4 bg-light">
      <?= csrf_field() ?>
      <div class="row g-2">
        <div class="col-sm-3">
          <label class="form-label small mb-1" for="rating">ให้คะแนน</label>
          <select name="rating" id="rating" class="form-select" required>
            <option value="">เลือก...</option>
            <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= $i ?> ดาว</option><?php endfor; ?>
          </select>
        </div>
        <div class="col-sm-9">
          <label class="form-label small mb-1" for="comment">ความคิดเห็น</label>
          <textarea name="comment" id="comment" rows="2" maxlength="1000" class="form-control" placeholder="เล่าประสบการณ์การใช้งาน"></textarea>
        </div>
      </div>
      <button class="btn btn-primary btn-sm mt-2" type="submit">ส่งรีวิว</button>
    </form>
  <?php elseif ($user === null): ?>
    <p class="small text-muted"><a href="login.php?next=<?= urlencode('product.php?id=' . $id) ?>">เข้าสู่ระบบ</a> เพื่อรีวิวสินค้าที่คุณซื้อ</p>
  <?php else: ?>
    <p class="small text-muted">รีวิวได้เฉพาะผู้ที่ซื้อและชำระเงินสินค้านี้แล้ว</p>
  <?php endif; ?>

  <?php if (!$reviews): ?>
    <p class="text-muted mb-0">ยังไม่มีรีวิว</p>
  <?php endif; ?>
  <?php foreach ($reviews as $r): ?>
    <div class="border-top py-3">
      <div class="d-flex justify-content-between">
        <strong><?= e($r['user_name']) ?></strong>
        <small class="text-muted"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></small>
      </div>
      <?= stars((float)$r['rating']) ?>
      <?php if ($r['comment'] !== null && $r['comment'] !== ''): ?>
        <p class="mb-0 mt-1"><?= nl2br(e($r['comment'])) ?></p>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>

<?php if ($related): ?>
  <h2 class="section-title h4">สินค้าที่เกี่ยวข้อง</h2>
  <div class="row row-cols-2 row-cols-md-4 g-3">
    <?php foreach ($related as $p) echo product_card($p); ?>
  </div>
<?php endif; ?>

<script>
  document.querySelectorAll('.gallery-thumbs img').forEach(function (t) {
    t.addEventListener('click', function () {
      document.getElementById('mainImage').src = t.dataset.full;
      document.querySelectorAll('.gallery-thumbs img').forEach(function (x) { x.classList.remove('active'); });
      t.classList.add('active');
    });
  });
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>

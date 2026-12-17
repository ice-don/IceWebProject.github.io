<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/product_card.php';

/* ---- read & validate filters ---- */
$q      = trim((string)($_GET['q'] ?? ''));
$type   = (int)($_GET['type'] ?? 0);
$sort   = (string)($_GET['sort'] ?? 'new');
$min    = isset($_GET['min']) && $_GET['min'] !== '' ? max(0, (float)$_GET['min']) : null;
$max    = isset($_GET['max']) && $_GET['max'] !== '' ? max(0, (float)$_GET['max']) : null;
$inStock = !empty($_GET['instock']);
$page   = max(1, (int)($_GET['page'] ?? 1));

$sorts = [
    'new'        => ['ใหม่ล่าสุด',       'p.created_at DESC, p.pro_id DESC'],
    'popular'    => ['ขายดี',           'sold DESC, p.pro_views DESC'],
    'price_asc'  => ['ราคาต่ำ → สูง',   'p.pro_price ASC'],
    'price_desc' => ['ราคาสูง → ต่ำ',   'p.pro_price DESC'],
    'name'       => ['ชื่อ A → Z',      'p.pro_name ASC'],
];
if (!isset($sorts[$sort])) {
    $sort = 'new';
}

/* ---- build WHERE (all values bound, never concatenated) ---- */
$where  = ['p.is_active=1'];
$types  = '';
$params = [];

if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.pro_name LIKE ? OR p.pro_brand LIKE ? OR p.pro_code LIKE ?)';
    $types  .= 'sss';
    array_push($params, $like, $like, $like);
}
if ($type > 0) {
    $where[]  = 'p.type_id=?';
    $types   .= 'i';
    $params[] = $type;
}
if ($min !== null) {
    $where[]  = 'p.pro_price>=?';
    $types   .= 'd';
    $params[] = $min;
}
if ($max !== null && $max > 0) {
    $where[]  = 'p.pro_price<=?';
    $types   .= 'd';
    $params[] = $max;
}
if ($inStock) {
    $where[] = 'p.pro_stock>0';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$total = (int)db_fetch_one("SELECT COUNT(*) AS c FROM product p $whereSql", $types, $params)['c'];
$pages = max(1, (int)ceil($total / PER_PAGE));
$page  = min($page, $pages);
$offset = ($page - 1) * PER_PAGE;

$products = db_fetch_all(
    product_select_sql() . "$whereSql ORDER BY {$sorts[$sort][1]} LIMIT " . PER_PAGE . " OFFSET $offset",
    $types,
    $params
);

/* heading */
$heading = 'สินค้าทั้งหมด';
foreach (categories() as $c) {
    if ((int)$c['type_id'] === $type) {
        $heading = $c['type_name'];
    }
}
if ($q !== '') {
    $heading = 'ผลการค้นหา "' . $q . '"';
}
$page_title = $heading . ' – ' . SHOP_NAME;

/* pagination links keep every other filter */
function page_url(int $p): string
{
    $qs = $_GET;
    $qs['page'] = $p;
    return 'products.php?' . http_build_query($qs);
}

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3 gap-2">
  <div>
    <h1 class="h3 mb-0"><?= e($heading) ?></h1>
    <small class="text-muted">พบ <?= number_format($total) ?> รายการ</small>
  </div>
</div>

<div class="row g-4">
  <!-- filters -->
  <aside class="col-lg-3">
    <form method="get" action="products.php" class="panel">
      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>

      <h2 class="h6 fw-bold">หมวดหมู่</h2>
      <div class="list-group list-group-flush mb-3">
        <a class="list-group-item list-group-item-action px-0 <?= $type === 0 ? 'fw-bold text-primary' : '' ?>"
           href="products.php<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>">ทั้งหมด</a>
        <?php foreach (categories() as $c): ?>
          <a class="list-group-item list-group-item-action px-0 <?= $type === (int)$c['type_id'] ? 'fw-bold text-primary' : '' ?>"
             href="products.php?type=<?= (int)$c['type_id'] ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>">
            <?= e($c['type_name']) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <input type="hidden" name="type" value="<?= $type ?>">

      <h2 class="h6 fw-bold">ช่วงราคา (บาท)</h2>
      <div class="input-group input-group-sm mb-3">
        <input type="number" min="0" name="min" class="form-control" placeholder="ต่ำสุด" value="<?= $min !== null ? e($min) : '' ?>">
        <span class="input-group-text">–</span>
        <input type="number" min="0" name="max" class="form-control" placeholder="สูงสุด" value="<?= $max !== null ? e($max) : '' ?>">
      </div>

      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" name="instock" value="1" id="instock" <?= $inStock ? 'checked' : '' ?>>
        <label class="form-check-label" for="instock">เฉพาะสินค้าพร้อมส่ง</label>
      </div>

      <h2 class="h6 fw-bold">เรียงตาม</h2>
      <select name="sort" class="form-select form-select-sm mb-3">
        <?php foreach ($sorts as $key => [$label]): ?>
          <option value="<?= e($key) ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <div class="d-grid gap-2">
        <button class="btn btn-primary btn-sm" type="submit">ค้นหา</button>
        <a class="btn btn-outline-secondary btn-sm" href="products.php">ล้างตัวกรอง</a>
      </div>
    </form>
  </aside>

  <!-- results -->
  <section class="col-lg-9">
    <?php if (!$products): ?>
      <div class="panel text-center py-5">
        <i class="bi bi-search fs-1 text-muted"></i>
        <p class="mt-2 mb-3">ไม่พบสินค้าที่ตรงกับเงื่อนไข</p>
        <a href="products.php" class="btn btn-primary">ดูสินค้าทั้งหมด</a>
      </div>
    <?php else: ?>
      <div class="row row-cols-2 row-cols-md-3 g-3">
        <?php foreach ($products as $p) echo product_card($p); ?>
      </div>

      <?php if ($pages > 1): ?>
        <nav class="mt-4" aria-label="เปลี่ยนหน้า">
          <ul class="pagination justify-content-center flex-wrap">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= e(page_url($page - 1)) ?>">&laquo;</a>
            </li>
            <?php for ($i = 1; $i <= $pages; $i++): ?>
              <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= e(page_url($i)) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= e(page_url($page + 1)) ?>">&raquo;</a>
            </li>
          </ul>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

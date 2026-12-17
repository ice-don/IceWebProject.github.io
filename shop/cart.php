<?php
require_once __DIR__ . '/config.php';

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cart   = $_SESSION['cart'] ?? [];
    $action = isset($_POST['remove']) ? 'remove' : (string)($_POST['action'] ?? '');

    switch ($action) {
        case 'add':
        case 'buynow':
            $id  = (int)($_POST['pro_id'] ?? 0);
            $qty = max(1, (int)($_POST['qty'] ?? 1));
            $p   = db_fetch_one('SELECT pro_id,pro_name,pro_stock FROM product WHERE pro_id=? AND is_active=1', 'i', [$id]);
            if ($p === null) {
                flash('danger', 'ไม่พบสินค้านี้');
                redirect('products.php');
            }
            $stock = (int)$p['pro_stock'];
            if ($stock < 1) {
                flash('warning', 'สินค้าหมดชั่วคราว');
                redirect('product.php?id=' . $id);
            }
            $want = ($cart[$id] ?? 0) + $qty;
            if ($want > $stock) {
                flash('warning', 'มีสินค้าในสต็อกเพียง ' . $stock . ' ชิ้น ระบบปรับจำนวนให้แล้ว');
                $want = $stock;
            } elseif ($action === 'add') {
                flash('success', 'เพิ่ม "' . mb_strimwidth($p['pro_name'], 0, 50, '…') . '" ลงตะกร้าแล้ว');
            }
            $cart[$id] = $want;
            $_SESSION['cart'] = $cart;
            redirect($action === 'buynow' ? 'checkout.php' : 'cart.php');

        case 'update':
            foreach ((array)($_POST['qty'] ?? []) as $id => $q) {
                $id = (int)$id;
                $q  = (int)$q;
                if ($q <= 0) {
                    unset($cart[$id]);
                } elseif (isset($cart[$id])) {
                    $cart[$id] = $q;   // clamped to stock by cart_lines()
                }
            }
            $_SESSION['cart'] = $cart;
            flash('success', 'อัปเดตตะกร้าแล้ว');
            break;

        case 'remove':
            unset($cart[(int)$_POST['remove']]);
            $_SESSION['cart'] = $cart;
            break;

        case 'clear':
            $_SESSION['cart'] = [];
            flash('info', 'ล้างตะกร้าแล้ว');
            break;
    }
    redirect('cart.php');
}

/* ---------- view ---------- */
$lines    = cart_lines();
$subtotal = array_sum(array_column($lines, 'total'));
$shipping = shipping_for((float)$subtotal);
$total    = $subtotal + $shipping;
$itemCount = array_sum(array_column($lines, 'qty'));

$page_title = 'ตะกร้าสินค้า – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-3"><i class="bi bi-cart3 me-2"></i>ตะกร้าสินค้า</h1>

<?php if (!$lines): ?>
  <div class="panel text-center py-5">
    <i class="bi bi-cart-x display-4 text-muted"></i>
    <p class="mt-2 mb-3">ยังไม่มีสินค้าในตะกร้า</p>
    <a href="products.php" class="btn btn-primary">เลือกซื้อสินค้า</a>
  </div>
<?php else: ?>
<div class="row g-4">
  <div class="col-lg-8">
    <form method="post" class="panel">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead class="table-light">
            <tr><th></th><th>สินค้า</th><th class="text-end">ราคา</th><th style="width:110px">จำนวน</th><th class="text-end">รวม</th><th></th></tr>
          </thead>
          <tbody>
          <?php foreach ($lines as $l): $p = $l['p']; ?>
            <tr>
              <td><img class="cart-img" src="<?= e(img_url($p['pro_img'])) ?>" alt=""></td>
              <td>
                <a href="product.php?id=<?= (int)$p['pro_id'] ?>" class="fw-semibold text-dark"><?= e($p['pro_name']) ?></a>
                <div class="small text-muted">รหัส <?= e($p['pro_code']) ?> · เหลือ <?= (int)$p['pro_stock'] ?> ชิ้น</div>
              </td>
              <td class="text-end"><?= money($p['pro_price']) ?></td>
              <td>
                <input type="number" class="form-control form-control-sm" name="qty[<?= (int)$p['pro_id'] ?>]"
                       value="<?= $l['qty'] ?>" min="0" max="<?= (int)$p['pro_stock'] ?>">
              </td>
              <td class="text-end fw-semibold"><?= money($l['total']) ?></td>
              <td class="text-end">
                <button class="btn btn-sm btn-outline-danger" type="submit" name="remove" value="<?= (int)$p['pro_id'] ?>"
                        aria-label="ลบสินค้า" onclick="return confirm('ลบสินค้านี้ออกจากตะกร้า?')"><i class="bi bi-trash"></i></button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="d-flex justify-content-between mt-3">
        <a href="products.php" class="btn btn-outline-primary"><i class="bi bi-arrow-left me-1"></i>เลือกสินค้าต่อ</a>
        <button class="btn btn-secondary" type="submit"><i class="bi bi-arrow-repeat me-1"></i>อัปเดตจำนวน</button>
      </div>
    </form>
    <form method="post" class="mt-2 text-end" onsubmit="return confirm('ล้างสินค้าทั้งหมดในตะกร้า?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="clear">
      <button class="btn btn-link text-danger btn-sm" type="submit">ล้างตะกร้า</button>
    </form>
  </div>

  <div class="col-lg-4">
    <div class="panel">
      <h2 class="h5 fw-bold">สรุปคำสั่งซื้อ</h2>
      <div class="d-flex justify-content-between"><span>สินค้า (<?= $itemCount ?> ชิ้น)</span><span><?= money($subtotal) ?> บาท</span></div>
      <div class="d-flex justify-content-between">
        <span>ค่าจัดส่ง</span><span><?= $shipping > 0 ? money($shipping) . ' บาท' : '<span class="text-success">ฟรี</span>' ?></span>
      </div>
      <?php if ($shipping > 0): ?>
        <div class="small text-muted">ซื้ออีก <?= money(FREE_SHIPPING_OVER - $subtotal + 1) ?> บาท ส่งฟรี</div>
      <?php endif; ?>
      <hr>
      <div class="d-flex justify-content-between fs-5 fw-bold text-danger"><span>ยอดรวมทั้งหมด</span><span><?= money($total) ?> บาท</span></div>
      <a href="checkout.php" class="btn btn-success btn-lg w-100 mt-3">ดำเนินการชำระเงิน</a>
    </div>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
/* includes/product_card.php – shared product tile used on home and listing pages */

function product_card(array $p): string
{
    $id       = (int)$p['pro_id'];
    $price    = (float)$p['pro_price'];
    $old      = (float)($p['pro_price_old'] ?? 0);
    $stock    = (int)$p['pro_stock'];
    $sold     = (int)($p['sold'] ?? 0);
    $discount = ($old > $price && $old > 0) ? (int)round(($old - $price) / $old * 100) : 0;
    $isNew    = strtotime((string)$p['created_at']) > strtotime('-30 days');
    $rating   = (float)($p['avg_rating'] ?? 0);
    $reviews  = (int)($p['review_count'] ?? 0);
    $blurb    = mb_strimwidth((string)preg_replace('/\s+/u', ' ', (string)$p['pro_detail']), 0, 90, '…');

    ob_start(); ?>
    <div class="col">
      <div class="product-card h-100">
        <a href="product.php?id=<?= $id ?>" class="product-img-wrap">
          <img src="<?= e(img_url($p['pro_img'])) ?>" alt="<?= e($p['pro_name']) ?>" loading="lazy">
          <span class="badges">
            <?php if ($stock < 1): ?><span class="badge bg-dark">สินค้าหมด</span><?php endif; ?>
            <?php if ($discount > 0): ?><span class="badge bg-danger">-<?= $discount ?>%</span><?php endif; ?>
            <?php if ($isNew): ?><span class="badge bg-success">NEW</span><?php endif; ?>
          </span>
        </a>
        <div class="p-3 d-flex flex-column">
          <div class="small text-muted mb-1"><?= e($p['pro_brand'] ?: $p['type_name']) ?></div>
          <a href="product.php?id=<?= $id ?>" class="product-title"><?= e($p['pro_name']) ?></a>
          <p style="height:72px; overflow:hidden; font-weight:300; color:#64748B;">
            <?= $blurb !== '' ? e($blurb) : '&nbsp;' ?>
</p>
</p>

          <div class="mt-auto">
            <?php if ($reviews > 0): ?>
              <div class="small mb-1"><?= stars($rating) ?> <span class="text-muted">(<?= $reviews ?>)</span></div>
            <?php endif; ?>
            <div class="d-flex align-items-baseline gap-2">
              <span class="price"><?= money($price) ?>.-</span>
              <?php if ($discount > 0): ?><span class="price-old"><?= money($old) ?>.-</span><?php endif; ?>
            </div>
            <div class="d-flex justify-content-between small text-muted my-2">
              <span><i class="bi bi-eye"></i> <?= number_format((int)$p['pro_views']) ?></span>
              <span>ขายแล้ว <?= number_format($sold) ?></span>
            </div>
            <form action="cart.php" method="post" class="d-grid">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="add">
              <input type="hidden" name="pro_id" value="<?= $id ?>">
              <button class="btn btn-danger" type="submit" <?= $stock < 1 ? 'disabled' : '' ?>>
                <i class="bi bi-cart-plus me-1"></i><?= $stock < 1 ? 'สินค้าหมด' : 'ใส่ตะกร้า' ?>
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

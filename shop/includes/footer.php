</main>

<footer class="site-footer mt-5">
  <div class="container-xl py-4">
    <div class="row g-4">
      <div class="col-md-5">
        <h5 class="text-white"><i class="bi bi-cpu-fill me-1"></i><?= e(SHOP_NAME) ?></h5>
        <p class="mb-0">ร้านจำหน่ายอุปกรณ์คอมพิวเตอร์และอุปกรณ์ต่อพ่วงออนไลน์ โครงงาน ปวส. สาขาเทคโนโลยีธุรกิจดิจิทัล วิทยาลัยเทคนิคเพชรบูรณ์</p>
      </div>
      <div class="col-6 col-md-3">
        <h6 class="text-white">หมวดหมู่</h6>
        <ul class="list-unstyled mb-0">
          <?php foreach (categories() as $c): ?>
            <li><a href="products.php?type=<?= (int)$c['type_id'] ?>"><?= e($c['type_name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="col-6 col-md-4">
        <h6 class="text-white">บริการลูกค้า</h6>
        <ul class="list-unstyled mb-0">
          <li><a href="orders.php">ติดตามคำสั่งซื้อ</a></li>
          <li><a href="cart.php">ตะกร้าสินค้า</a></li>
          <li><a href="contact.php">ติดต่อเรา</a></li>
        </ul>
      </div>
    </div>
    <hr class="border-secondary">
    <small>&copy; <?= date('Y') ?> <?= e(SHOP_NAME) ?> – ใช้เพื่อการศึกษา</small>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
require_once __DIR__ . '/_init.php';

$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$edit = $id > 0;
$row  = $edit ? db_fetch_one('SELECT * FROM product WHERE pro_id=?', 'i', [$id]) : null;
if ($edit && $row === null) {
    http_response_code(404);
    exit('ไม่พบสินค้า');
}

$f = $row ?? ['pro_code' => '', 'type_id' => '', 'pro_name' => '', 'pro_brand' => '', 'pro_detail' => '', 'pro_price' => '',
              'pro_price_old' => '', 'pro_warranty' => '', 'pro_img' => '', 'pro_stock' => 0, 'is_active' => 1];
$gallery = $edit ? db_fetch_all('SELECT img_id,img_path FROM product_images WHERE pro_id=? ORDER BY img_id', 'i', [$id]) : [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $f['pro_code']      = trim((string)($_POST['pro_code'] ?? ''));
    $f['type_id']       = (int)($_POST['type_id'] ?? 0);
    $f['pro_name']      = trim((string)($_POST['pro_name'] ?? ''));
    $f['pro_brand']     = trim((string)($_POST['pro_brand'] ?? ''));
    $f['pro_detail']    = trim((string)($_POST['pro_detail'] ?? ''));
    $f['pro_price']     = (string)($_POST['pro_price'] ?? '');
    $f['pro_price_old'] = (string)($_POST['pro_price_old'] ?? '');
    $f['pro_warranty']  = trim((string)($_POST['pro_warranty'] ?? ''));
    $f['pro_stock']     = (string)($_POST['pro_stock'] ?? '0');
    $f['is_active']     = !empty($_POST['is_active']) ? 1 : 0;

    if ($f['pro_code'] === '' || mb_strlen($f['pro_code']) > 50)  $errors[] = 'กรุณากรอกรหัสสินค้า (ไม่เกิน 50 ตัวอักษร)';
    if ($f['pro_name'] === '' || mb_strlen($f['pro_name']) > 255) $errors[] = 'กรุณากรอกชื่อสินค้า (ไม่เกิน 255 ตัวอักษร)';
    if (!is_numeric($f['pro_price']) || (float)$f['pro_price'] < 0)    $errors[] = 'ราคาต้องเป็นตัวเลขที่ไม่ติดลบ';
    if ($f['pro_price_old'] !== '' && (!is_numeric($f['pro_price_old']) || (float)$f['pro_price_old'] < 0)) $errors[] = 'ราคาก่อนลดไม่ถูกต้อง';
    if (!ctype_digit(ltrim($f['pro_stock'], '-')) || (int)$f['pro_stock'] < 0) $errors[] = 'สต็อกต้องเป็นจำนวนเต็มที่ไม่ติดลบ';
    if ($f['type_id'] > 0 && !array_filter(categories(), fn($c) => (int)$c['type_id'] === $f['type_id'])) $errors[] = 'หมวดหมู่ไม่ถูกต้อง';

    if (!$errors && db_fetch_one('SELECT 1 FROM product WHERE pro_code=? AND pro_id<>?', 'si', [$f['pro_code'], $id])) {
        $errors[] = 'รหัสสินค้านี้ถูกใช้แล้ว';
    }

    if (!$errors) {
        $newFiles = [];            // files saved in this request (removed again if the DB write fails)
        $toDelete = [];            // files to remove after a successful commit
        $db = db();
        $origId = $id;
        $db->begin_transaction();
        try {
            $priceOld = $f['pro_price_old'] === '' ? null : (float)$f['pro_price_old'];
            $typeId   = $f['type_id'] > 0 ? $f['type_id'] : null;

            if ($edit) {
                db_exec(
                    'UPDATE product SET pro_code=?,type_id=?,pro_name=?,pro_brand=?,pro_detail=?,pro_price=?,pro_price_old=?,pro_warranty=?,pro_stock=?,is_active=? WHERE pro_id=?',
                    'sisssddsiii',
                    [$f['pro_code'], $typeId, $f['pro_name'], $f['pro_brand'], $f['pro_detail'], (float)$f['pro_price'], $priceOld, $f['pro_warranty'], (int)$f['pro_stock'], $f['is_active'], $id]
                );
            } else {
                db_exec(
                    'INSERT INTO product (pro_code,type_id,pro_name,pro_brand,pro_detail,pro_price,pro_price_old,pro_warranty,pro_stock,is_active) VALUES (?,?,?,?,?,?,?,?,?,?)',
                    'sisssddsii',
                    [$f['pro_code'], $typeId, $f['pro_name'], $f['pro_brand'], $f['pro_detail'], (float)$f['pro_price'], $priceOld, $f['pro_warranty'], (int)$f['pro_stock'], $f['is_active']]
                );
                $id = (int)$db->insert_id;
            }

            // main image
            if (!empty($_FILES['pro_img']) && ($_FILES['pro_img']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
                $path = save_product_image($_FILES['pro_img'], $f['pro_code']);
                $newFiles[] = $path;
                if (!empty($row['pro_img'])) $toDelete[] = $row['pro_img'];
                db_exec('UPDATE product SET pro_img=? WHERE pro_id=?', 'si', [$path, $id]);
            }

            // remove selected gallery images
            foreach ((array)($_POST['del_img'] ?? []) as $imgId) {
                $g = db_fetch_one('SELECT img_path FROM product_images WHERE img_id=? AND pro_id=?', 'ii', [(int)$imgId, $id]);
                if ($g) {
                    db_exec('DELETE FROM product_images WHERE img_id=?', 'i', [(int)$imgId]);
                    $toDelete[] = $g['img_path'];
                }
            }

            // add gallery images
            foreach (normalize_files('gallery') as $file) {
                $path = save_product_image($file, $f['pro_code']);
                $newFiles[] = $path;
                db_exec('INSERT INTO product_images (pro_id,img_path) VALUES (?,?)', 'is', [$id, $path]);
            }

            // no main image yet -> use the first gallery image
            $cur = db_fetch_one('SELECT pro_img FROM product WHERE pro_id=?', 'i', [$id]);
            if (empty($cur['pro_img'])) {
                $first = db_fetch_one('SELECT img_path FROM product_images WHERE pro_id=? ORDER BY img_id LIMIT 1', 'i', [$id]);
                if ($first) db_exec('UPDATE product SET pro_img=? WHERE pro_id=?', 'si', [$first['img_path'], $id]);
            }

            $db->commit();

            // never delete a file another row still points at
            foreach (array_unique($toDelete) as $p) {
                $still = db_fetch_one('SELECT 1 FROM product WHERE pro_img=? UNION SELECT 1 FROM product_images WHERE img_path=? LIMIT 1', 'ss', [$p, $p]);
                if (!$still) delete_product_image_file($p);
            }
            flash('success', $edit ? 'บันทึกการแก้ไขสินค้าแล้ว' : 'เพิ่มสินค้าเรียบร้อยแล้ว');
            redirect('products.php');
        } catch (RuntimeException $e) {
            $db->rollback();
            $origId = $id;   
            foreach ($newFiles as $p) delete_product_image_file($p);
            $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            $db->rollback();
            $origId = $id;   
            foreach ($newFiles as $p) delete_product_image_file($p);
            error_log('product save failed: ' . $e->getMessage());
            $errors[] = ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) ? 'รหัสสินค้านี้ถูกใช้แล้ว' : 'บันทึกไม่สำเร็จ กรุณาลองใหม่';
        }
    }
}

$adm_title = $edit ? 'แก้ไขสินค้า' : 'เพิ่มสินค้า';
require __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0"><?= e($adm_title) ?></h1>
  <a href="products.php" class="btn btn-outline-secondary btn-sm">← กลับรายการสินค้า</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="row g-4">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">

  <div class="col-lg-8"><div class="panel">
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label" for="pro_code">รหัสสินค้า *</label>
        <input class="form-control" id="pro_code" name="pro_code" value="<?= e($f['pro_code']) ?>" required maxlength="50"></div>
      <div class="col-md-4"><label class="form-label" for="type_id">หมวดหมู่</label>
        <select class="form-select" id="type_id" name="type_id"><option value="0">- ไม่ระบุ -</option>
          <?php foreach (categories() as $c): ?><option value="<?= (int)$c['type_id'] ?>" <?= (int)$f['type_id'] === (int)$c['type_id'] ? 'selected' : '' ?>><?= e($c['type_name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-md-4"><label class="form-label" for="pro_brand">ยี่ห้อ</label>
        <input class="form-control" id="pro_brand" name="pro_brand" value="<?= e($f['pro_brand']) ?>" maxlength="100"></div>
      <div class="col-12"><label class="form-label" for="pro_name">ชื่อสินค้า *</label>
        <input class="form-control" id="pro_name" name="pro_name" value="<?= e($f['pro_name']) ?>" required maxlength="255"></div>
      <div class="col-12"><label class="form-label" for="pro_detail">รายละเอียด</label>
        <textarea class="form-control" id="pro_detail" name="pro_detail" rows="8" placeholder="แต่ละบรรทัดขึ้นต้นด้วย • เพื่อแสดงเป็นสเปก"><?= e($f['pro_detail']) ?></textarea></div>
      <div class="col-md-3"><label class="form-label" for="pro_price">ราคาขาย (บาท) *</label>
        <input type="number" step="0.01" min="0" class="form-control" id="pro_price" name="pro_price" value="<?= e($f['pro_price']) ?>" required></div>
      <div class="col-md-3"><label class="form-label" for="pro_price_old">ราคาก่อนลด</label>
        <input type="number" step="0.01" min="0" class="form-control" id="pro_price_old" name="pro_price_old" value="<?= e($f['pro_price_old']) ?>"></div>
      <div class="col-md-3"><label class="form-label" for="pro_stock">สต็อก *</label>
        <input type="number" min="0" class="form-control" id="pro_stock" name="pro_stock" value="<?= e($f['pro_stock']) ?>" required></div>
      <div class="col-md-3"><label class="form-label" for="pro_warranty">รับประกัน</label>
        <input class="form-control" id="pro_warranty" name="pro_warranty" value="<?= e($f['pro_warranty']) ?>" maxlength="100" placeholder="เช่น 2 ปี"></div>
      <div class="col-12"><div class="form-check form-switch">
        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $f['is_active'] ? 'checked' : '' ?>>
        <label class="form-check-label" for="is_active">วางขายหน้าร้าน (ปิดเพื่อซ่อนสินค้า)</label></div></div>
    </div>
  </div></div>

  <div class="col-lg-4"><div class="panel">
    <h2 class="h6 fw-bold">รูปหลัก</h2>
    <?php if (!empty($f['pro_img'])): ?><img class="img-fluid border rounded mb-2" style="max-height:180px" src="<?= e(aimg($f['pro_img'])) ?>" alt=""><?php endif; ?>
    <input type="file" class="form-control mb-3" name="pro_img" accept="image/jpeg,image/png,image/webp">

    <h2 class="h6 fw-bold">รูปเพิ่มเติม (แกลเลอรี)</h2>
    <?php if ($gallery): ?>
      <div class="d-flex flex-wrap gap-2 mb-2">
        <?php foreach ($gallery as $g): ?>
          <label class="text-center small" style="width:72px">
            <img class="thumb d-block mb-1" style="width:72px;height:72px" src="<?= e(aimg($g['img_path'])) ?>" alt="">
            <input type="checkbox" name="del_img[]" value="<?= (int)$g['img_id'] ?>"> ลบ
          </label>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <input type="file" class="form-control" name="gallery[]" accept="image/jpeg,image/png,image/webp" multiple>
    <div class="form-text">JPG / PNG / WEBP ไม่เกิน 5 MB ต่อรูป เลือกได้หลายไฟล์พร้อมกัน</div>
  </div>
  <button class="btn btn-primary btn-lg w-100 mt-3" type="submit"><i class="bi bi-check-lg me-1"></i>บันทึก</button>
  </div>
</form>
<?php require __DIR__ . '/_footer.php'; ?>

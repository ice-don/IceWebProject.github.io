<?php
/* build_print.php – ใบสเปคสำหรับปริ้น / บันทึกเป็น PDF
 *   build_print.php           สเปคที่กำลังจัดอยู่
 *   build_print.php?id=5      สเปคที่บันทึกไว้ (เจ้าของ หรือ แอดมิน)
 *   build_print.php?order=12  สเปคในออเดอร์ (เจ้าของ หรือ แอดมิน)   &job=1 = ใบงานช่าง (แอดมิน)
 */
require_once __DIR__ . '/includes/pc_lib.php';

function pc_404(): never { http_response_code(404); exit('ไม่พบสเปคนี้'); }

$job = false; $sets = []; $meta = []; $note = ''; $shipping = null; $orderTotal = null;

if (isset($_GET['order'])) {
    $user = require_login();
    $id = (int)$_GET['order'];
    $o = db_fetch_one('SELECT o.*, c.spec, c.admin_note FROM orders o JOIN pc_orders c ON c.order_id=o.order_id WHERE o.order_id=?', 'i', [$id]);
    if (!$o || ((int)$o['user_id'] !== (int)$user['user_id'] && !is_admin())) pc_404();
    $job = is_admin() && !empty($_GET['job']);
    $sets = json_decode($o['spec'], true) ?: [];
    $title = $job ? 'ใบงานประกอบคอมพิวเตอร์' : 'ใบสเปคคอมพิวเตอร์';
    $meta = ['คำสั่งซื้อ' => '#' . $id, 'วันที่สั่ง' => date('d/m/Y H:i', strtotime($o['order_date'])),
             'สถานะ' => order_status_info($o['order_status'])[0],
             'ลูกค้า' => $o['ship_name'], 'โทร' => $o['ship_tel'], 'ที่อยู่' => $o['ship_address']];
    if ($job) $note = (string)$o['admin_note'];
} elseif (isset($_GET['file'])) {
    $user = require_login();
    $f = db_fetch_one('SELECT f.*, o.user_id, o.ship_name, o.ship_tel FROM pc_order_files f JOIN orders o ON o.order_id=f.order_id WHERE f.file_id=? AND f.spec IS NOT NULL', 'i', [(int)$_GET['file']]);
    if (!$f || ((int)$f['user_id'] !== (int)$user['user_id'] && !is_admin())) pc_404();
    $sets = [json_decode($f['spec'], true) ?: []];
    $title = 'ใบสเปคคอมพิวเตอร์';
    $meta = ['คำสั่งซื้อ' => '#' . $f['order_id'], 'ชื่อสเปค' => $f['label'], 'ลูกค้า' => $f['ship_name'], 'โทร' => $f['ship_tel'], 'แนบเมื่อ' => date('d/m/Y H:i', strtotime($f['created_at']))];
} elseif (isset($_GET['id'])) {
    $user = require_login();
    $b = db_fetch_one('SELECT b.*, u.user_name, u.user_fullname, u.user_tel FROM pc_builds b LEFT JOIN shop_user u ON u.user_id=b.user_id WHERE b.build_id=?', 'i', [(int)$_GET['id']]);
    if (!$b || ((int)$b['user_id'] !== (int)$user['user_id'] && !is_admin())) pc_404();
    [$lines] = pc_resolve(json_decode($b['items'], true) ?: []);
    $sets = [$lines];
    $title = 'ใบสเปคคอมพิวเตอร์';
    $meta = ['ชื่อสเปค' => $b['build_name'], 'ลูกค้า' => $b['user_fullname'] ?: $b['user_name'], 'โทร' => $b['user_tel'], 'ราคา ณ วันที่' => date('d/m/Y H:i')];
    $note = (string)$b['admin_note'];
} else {
    [$lines] = pc_resolve($_SESSION['build'] ?? []);
    $sets = $lines ? [$lines] : [];
    $title = 'ใบสเปคคอมพิวเตอร์';
    $u = current_user();
    $meta = ['ลูกค้า' => $u ? ($u['user_fullname'] ?: $u['user_name']) : '', 'ราคา ณ วันที่' => date('d/m/Y H:i')];
}
?><!doctype html>
<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title . ' – ' . SHOP_NAME) ?></title>
<style>
  @page{size:A4;margin:14mm}
  body{font-family:'Sarabun','Leelawadee UI',Tahoma,sans-serif;color:#111;background:#e9ecf1;margin:0;font-size:14px}
  .sheet{background:#fff;max-width:780px;margin:16px auto;padding:28px;box-sizing:border-box}
  header{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:3px solid #0f1a33;padding-bottom:10px}
  header b{font-size:22px;color:#0f1a33} h1{font-size:18px;margin:0}
  .meta{margin:14px 0;line-height:1.7} .meta span{display:inline-block;min-width:105px;color:#555;vertical-align:top}
  .meta div{display:flex} .meta p{margin:0;white-space:pre-line}
  table{width:100%;border-collapse:collapse;margin-top:12px} th,td{border:1px solid #c9ced8;padding:7px 8px;text-align:left}
  thead th{background:#eef2fa} .r{text-align:right;white-space:nowrap} .c{text-align:center}
  tr{break-inside:avoid} tfoot td{font-weight:700}
  .note{margin-top:14px;border:1px solid #c9ced8;padding:10px;white-space:pre-line}
  .sign{display:flex;justify-content:space-around;margin-top:56px;text-align:center}
  .foot{margin-top:18px;color:#555;font-size:12px}
  .bar{text-align:center;margin:16px} .bar button{padding:9px 22px;font:inherit;border:0;border-radius:8px;background:#1a56db;color:#fff;cursor:pointer}
  @media print{body{background:#fff}.sheet{margin:0;padding:0;max-width:none}.bar{display:none}}
</style></head><body>
<div class="bar"><button onclick="window.print()">🖨️ ปริ้น / บันทึกเป็น PDF</button></div>
<div class="sheet">
  <header><b><?= e(SHOP_NAME) ?></b><h1><?= e($title) ?></h1></header>
  <div class="meta"><?php foreach ($meta as $k => $v): if ((string)$v === '') continue; ?><div><span><?= e($k) ?></span><p><?= e($v) ?></p></div><?php endforeach; ?></div>
  <?php if (!$sets): ?><p><?= isset($_GET['order']) ? 'ออเดอร์นี้ไม่มีชุดสเปคจากตะกร้า ดูได้ที่ "สเปคที่แนบกับออเดอร์"' : 'ยังไม่ได้เลือกอุปกรณ์' ?></p><?php endif; ?>
  <?php foreach ($sets as $i => $lines): ?>
    <?php if (count($sets) > 1): ?><h3>ชุดที่ <?= $i + 1 ?></h3><?php endif; ?>
    <table>
      <thead><tr><?php if ($job): ?><th class="c">เช็ก</th><?php endif; ?><th>หมวด</th><th>รายการ</th><th class="c">จำนวน</th>
        <?php if (!$job): ?><th class="r">ราคา/ชิ้น</th><th class="r">รวม</th><?php endif; ?></tr></thead>
      <tbody><?php foreach ($lines as $part => $l): ?>
        <tr><?php if ($job): ?><td class="c">☐</td><?php endif; ?><td><?= e(PC_PARTS[$part] ?? $part) ?></td><td><?= e($l['name']) ?></td><td class="c"><?= (int)$l['qty'] ?></td>
        <?php if (!$job): ?><td class="r"><?= money($l['price']) ?></td><td class="r"><?= money($l['price'] * $l['qty']) ?></td><?php endif; ?></tr>
      <?php endforeach; ?></tbody>
      <?php if (!$job): ?><tfoot><tr><td colspan="4" class="r">รวมอุปกรณ์</td><td class="r"><?= money(pc_total($lines)) ?> บาท</td></tr></tfoot><?php endif; ?>
    </table>
  <?php endforeach; ?>
  <?php if ($note !== ''): ?><div class="note"><strong><?= $job ? 'บันทึกสำหรับช่าง' : 'คำแนะนำจากร้าน' ?>:</strong> <?= e($note) ?></div><?php endif; ?>
  <?php if ($job): ?>
    <div class="sign"><div>..............................<br>ผู้ประกอบ<br>วันที่ ....../....../......</div><div>..............................<br>ผู้ตรวจสอบ<br>วันที่ ....../....../......</div></div>
  <?php elseif (isset($_GET['order'])): ?>
    <p class="foot">ราคาตามวันที่สั่งซื้อ ไม่รวมค่าจัดส่ง เอกสารนี้ไม่ใช่ใบเสร็จรับเงิน</p>
  <?php else: ?>
    <p class="foot">ราคาและสต็อกอาจเปลี่ยนแปลงได้ เอกสารนี้ไม่ใช่ใบเสร็จรับเงิน</p>
  <?php endif; ?>
</div></body></html>

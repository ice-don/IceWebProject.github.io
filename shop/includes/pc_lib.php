<?php
/* pc_lib.php – ฟังก์ชันร่วมของระบบสเปคคอม: บันทึกสเปค, ปริ้น, ออเดอร์จัดคอม */
require_once __DIR__ . '/../config.php';

const PC_PARTS = ['cpu'=>'CPU','mb'=>'Mainboard','vga'=>'VGA Card','ram'=>'Memory','hdd'=>'Harddisk','ssd'=>'SSD',
    'psu'=>'Power Supply','case'=>'Case','cooler'=>'CPU Cooler','monitor'=>'Monitor'];
const PC_MAXQTY = ['ram'=>2, 'ssd'=>4, 'hdd'=>4];
const PC_WORK = ['waiting'=>'รอประกอบ', 'assembling'=>'กำลังประกอบ', 'testing'=>'กำลังทดสอบเครื่อง', 'ready'=>'ประกอบเสร็จ พร้อมส่ง'];

/* สร้างตารางให้อัตโนมัติครั้งแรก (ดู sql/03_pc_builds.sql) */
(function () {
    $sql = preg_replace('/--[^\n]*/', '', (string)file_get_contents(__DIR__ . '/../sql/03_pc_builds.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) {
        db()->query($q);
    }
})();

/** สินค้าที่ใช้จัดสเปคได้ [pro_id => row] */
function pc_products(): array
{
    $out = [];
    foreach (db_fetch_all('SELECT * FROM product WHERE is_active=1 AND pc_part IS NOT NULL ORDER BY pro_price') as $r) {
        $out[(int)$r['pro_id']] = $r;
    }
    return $out;
}

/**
 * แปลง [part => [pro_id, qty]] เป็นรายการพร้อมชื่อ/ราคาปัจจุบัน
 * @return array{0:array,1:string[]} [รายการ, ปัญหาที่พบ]
 */
function pc_resolve(array $items): array
{
    $all = pc_products();
    $lines = []; $problems = [];
    foreach (PC_PARTS as $part => $label) {
        if (!isset($items[$part]) || !is_array($items[$part])) continue;
        $id = (int)($items[$part][0] ?? 0);
        $n  = max(1, min((int)($items[$part][1] ?? 1), PC_MAXQTY[$part] ?? 1));
        $p  = $all[$id] ?? null;
        if (!$p || $p['pc_part'] !== $part) { $problems[] = "$label: สินค้านี้ไม่มีจำหน่ายแล้ว"; continue; }
        if ((int)$p['pro_stock'] < $n) $problems[] = "$label: {$p['pro_name']} เหลือ " . (int)$p['pro_stock'] . " ชิ้น (ต้องการ $n)";
        $lines[$part] = ['id'=>$id, 'name'=>$p['pro_name'], 'price'=>(float)$p['pro_price'], 'qty'=>$n, 'p'=>$p];
    }
    $clash = function (string $a, string $b, string $key, string $what) use ($lines, &$problems) {
        $x = $lines[$a]['p'][$key] ?? null; $y = $lines[$b]['p'][$key] ?? null;
        if ($x && $y && $x !== $y) $problems[] = PC_PARTS[$a] . ' กับ ' . PC_PARTS[$b] . " ใช้ $what ไม่ตรงกัน ($x ≠ $y)";
    };
    $clash('cpu', 'mb', 'pc_socket', 'Socket');
    $clash('mb', 'ram', 'pc_ram', 'ชนิด RAM');
    return [$lines, $problems];
}

function pc_total(array $lines): float
{
    return (float)array_sum(array_map(fn($l) => $l['price'] * $l['qty'], $lines));
}

/** ใส่สเปคทั้งชุดลงตะกร้า และจำไว้ว่าเป็นออเดอร์จัดคอม คืนค่าข้อความ error หรือ null */
function pc_add_to_cart(array $items): ?string
{
    [$lines, $problems] = pc_resolve($items);
    if ($problems) return implode(' / ', $problems);
    if (!$lines) return 'สเปคนี้ยังไม่มีอุปกรณ์';
    foreach ($lines as $l) {
        if (($_SESSION['cart'][$l['id']] ?? 0) + $l['qty'] > (int)$l['p']['pro_stock']) {
            return "{$l['name']} มีในสต็อกไม่พอ (รวมกับที่อยู่ในตะกร้าแล้ว)";
        }
    }
    $pack = [];
    foreach ($lines as $part => $l) {
        $_SESSION['cart'][$l['id']] = ($_SESSION['cart'][$l['id']] ?? 0) + $l['qty'];
        $pack[$part] = [$l['id'], $l['qty']];
    }
    $_SESSION['pc_cart'][] = $pack;
    return null;
}

/** จำสเปคที่กด "ใส่ตะกร้าทั้งชุด" จาก builder.php */
function pc_remember(array $pack): void
{
    if ($pack) $_SESSION['pc_cart'][] = $pack;
}

/** เรียกจาก checkout.php (ใน transaction) – ถ้าในออเดอร์มีสเปคครบชุด ให้บันทึกเป็นออเดอร์จัดคอม */
function pc_order_attach(int $orderId, array $cartLines): void
{
    $left = []; $info = [];
    foreach ($cartLines as $l) {
        $id = (int)$l['p']['pro_id'];
        $left[$id] = (int)$l['qty'];
        $info[$id] = $l['p'];
    }
    $spec = [];
    foreach ($_SESSION['pc_cart'] ?? [] as $pack) {
        $need = [];
        foreach ($pack as [$id, $n]) $need[$id] = ($need[$id] ?? 0) + $n;
        foreach ($need as $id => $n) if (($left[$id] ?? 0) < $n) continue 2;
        $set = [];
        foreach ($pack as $part => [$id, $n]) {
            $left[$id] -= $n;
            $price = db_fetch_one('SELECT price_per_unit FROM order_detail WHERE order_id=? AND pro_id=?', 'ii', [$orderId, $id]);
            $set[$part] = ['id'=>$id, 'name'=>$info[$id]['pro_name'], 'price'=>(float)($price['price_per_unit'] ?? $info[$id]['pro_price']), 'qty'=>$n];
        }
        $spec[] = $set;
    }
    if ($spec) {
        db_exec('INSERT INTO pc_orders (order_id,spec) VALUES (?,?)', 'is', [$orderId, json_encode($spec, JSON_UNESCAPED_UNICODE)]);
    }
}

/** ปุ่ม บันทึก/ปริ้น ในหน้า builder.php */
function pc_builder_actions(array $build): string
{
    if (!$build) return '<a class="btn btn-outline-primary btn-sm w-100 mt-2 pc-shop" href="my_builds.php"><i class="bi bi-folder me-1"></i>สเปคของฉัน</a>';
    $h  = '<div class="panel mt-2 p-2 pc-shop"><form method="post" action="my_builds.php" class="d-flex gap-2">' . csrf_field();
    $h .= '<input type="hidden" name="action" value="save"><input class="form-control form-control-sm" name="name" maxlength="150" placeholder="ตั้งชื่อสเปค เช่น คอมเล่นเกม">';
    $h .= '<button class="btn btn-primary btn-sm text-nowrap"><i class="bi bi-save me-1"></i>บันทึกสเปค</button></form>';
    $h .= '<div class="d-flex gap-2 mt-2"><a class="btn btn-outline-dark btn-sm flex-fill" target="_blank" href="build_print.php"><i class="bi bi-printer me-1"></i>ปริ้นสเปค</a>';
    $h .= '<a class="btn btn-outline-primary btn-sm flex-fill" href="my_builds.php"><i class="bi bi-folder me-1"></i>สเปคของฉัน</a></div></div>';
    return $h;
}

/** กล่องสถานะการประกอบ ในหน้า order.php ของลูกค้า */
function pc_order_box(int $orderId, string $orderStatus): string
{
    $row = db_fetch_one('SELECT work_status FROM pc_orders WHERE order_id=?', 'i', [$orderId]);
    if (!$row) return pc_attach_box($orderId, $orderStatus);
    $text = match ($orderStatus) {
        'pending', 'slip_uploaded' => 'เริ่มประกอบหลังร้านยืนยันการชำระเงิน',
        'cancelled' => 'คำสั่งซื้อนี้ถูกยกเลิก',
        'shipped'   => 'ประกอบเสร็จและจัดส่งแล้ว',
        default     => PC_WORK[$row['work_status']] ?? $row['work_status'],
    };
    return '<div class="panel mb-3"><h2 class="h6 fw-bold"><i class="bi bi-pc-display me-1"></i>ออเดอร์จัดสเปคคอม</h2>'
        . '<div class="mb-2">สถานะ: <strong>' . e($text) . '</strong></div>'
        . '<a class="btn btn-sm btn-outline-dark w-100" target="_blank" href="build_print.php?order=' . $orderId . '"><i class="bi bi-printer me-1"></i>ปริ้นสเปค</a></div>' . pc_attach_box($orderId, $orderStatus);
}

/* ---------- หน้าแอดมิน ---------- */
function pc_admin_guard(string $page): array
{
    $u = current_user();
    if ($u === null) {
        flash('warning', 'กรุณาเข้าสู่ระบบด้วยบัญชีแอดมิน');
        redirect('../login.php?next=' . urlencode('admin/' . $page));
    }
    if ($u['user_type'] !== 'admin') {
        http_response_code(403);
        exit('คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
    }
    return $u;
}

function pc_admin_header(string $title, string $active): void
{
    // ใช้แถบเมนูข้างเดียวกับหน้าแอดมินอื่น
    $admin     = current_user();
    $adm_title = $title;
    require __DIR__ . '/../admin/_header.php';
}

function pc_admin_footer(): void
{
    require __DIR__ . '/../admin/_footer.php';
}

/* ---------- ไฟล์สเปคที่แนบกับออเดอร์ ---------- */

/** ช่องเลือกสเปคที่บันทึกไว้ + ช่องเลือกไฟล์ (วางไว้ใน <form enctype="multipart/form-data">) */
function pc_attach_fields(int $userId): string
{
    $h = '<label class="form-label small" for="attach_build">เลือกจากสเปคที่บันทึกไว้</label>'
       . '<select class="form-select mb-2" name="attach_build" id="attach_build"><option value="">— ไม่แนบ —</option>';
    foreach (db_fetch_all('SELECT build_id,build_name FROM pc_builds WHERE user_id=? ORDER BY updated_at DESC', 'i', [$userId]) as $b) {
        $sel = (int)($_POST['attach_build'] ?? 0) === (int)$b['build_id'] ? ' selected' : '';
        $h .= '<option value="' . (int)$b['build_id'] . '"' . $sel . '>' . e($b['build_name']) . '</option>';
    }
    return $h . '</select><label class="form-label small" for="attach_file">หรือ / และ เลือกไฟล์สเปคจากเครื่อง</label>'
       . '<input class="form-control" type="file" name="attach_file" id="attach_file" accept=".pdf,.jpg,.jpeg,.png">'
       . '<div class="form-text mb-3">PDF, JPG, PNG ไม่เกิน 5 MB</div>';
}

/** ตรวจสิ่งที่ลูกค้าเลือกมา ก่อนบันทึกอะไร @return array{0:?string,1:array} [error, ข้อมูล] */
function pc_attach_read(int $userId): array
{
    $data = [];
    $bid = (int)($_POST['attach_build'] ?? 0);
    if ($bid) {
        $b = db_fetch_one('SELECT build_name,items FROM pc_builds WHERE build_id=? AND user_id=?', 'ii', [$bid, $userId]);
        if (!$b) return ['ไม่พบสเปคที่เลือก', []];
        [$lines] = pc_resolve(json_decode($b['items'], true) ?: []);
        if (!$lines) return ['สเปคที่เลือกไม่มีอุปกรณ์ที่ยังจำหน่ายอยู่', []];
        foreach ($lines as &$l) unset($l['p']);
        $data['build'] = ['label' => $b['build_name'], 'spec' => json_encode($lines, JSON_UNESCAPED_UNICODE)];
    }
    $f = $_FILES['attach_file'] ?? null;
    if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > 5 * 1024 * 1024) return ['ไฟล์ใหญ่เกิน 5 MB', []];
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return ['อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่', []];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $ext  = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
        if ($ext === null) return ['ไฟล์สเปครองรับเฉพาะ PDF, JPG หรือ PNG', []];
        $data['file'] = ['label' => mb_substr(basename((string)$f['name']), -200), 'tmp' => $f['tmp_name'], 'ext' => $ext];
    }
    return [null, $data];
}

/** ผูกสิ่งที่แนบเข้ากับออเดอร์ และทำให้ออเดอร์ขึ้นในหน้า "ออเดอร์จัดคอม" */
function pc_attach_save(int $orderId, array $data): void
{
    if (!$data) return;
    if (isset($data['file'])) {
        $dir = __DIR__ . '/../uploads/specs';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        if (!is_file($dir . '/.htaccess')) file_put_contents($dir . '/.htaccess', "Require all denied\n");
        $name = 'spec_' . $orderId . '_' . bin2hex(random_bytes(8)) . '.' . $data['file']['ext'];
        if (!move_uploaded_file($data['file']['tmp'], $dir . '/' . $name)) throw new RuntimeException('บันทึกไฟล์สเปคไม่สำเร็จ');
        db_exec('INSERT INTO pc_order_files (order_id,label,file_path) VALUES (?,?,?)', 'iss', [$orderId, $data['file']['label'], 'uploads/specs/' . $name]);
    }
    if (isset($data['build'])) {
        db_exec('INSERT INTO pc_order_files (order_id,label,spec) VALUES (?,?,?)', 'iss', [$orderId, $data['build']['label'], $data['build']['spec']]);
    }
    db_exec("INSERT IGNORE INTO pc_orders (order_id,spec) VALUES (?, '[]')", 'i', [$orderId]);
}

/** กล่องรายการไฟล์ที่แนบ (+ ฟอร์มแนบเพิ่มสำหรับลูกค้า) */
function pc_attach_box(int $orderId, string $orderStatus, bool $admin = false): string
{
    $root  = $admin ? '../' : '';
    $files = db_fetch_all('SELECT * FROM pc_order_files WHERE order_id=? ORDER BY file_id', 'i', [$orderId]);
    $h = '<div class="panel mb-3"><h2 class="h6 fw-bold"><i class="bi bi-paperclip me-1"></i>สเปคที่แนบกับออเดอร์</h2>';
    if (!$files) $h .= '<p class="small text-muted">ยังไม่มีไฟล์แนบ</p>';
    foreach ($files as $f) {
        $id   = (int)$f['file_id'];
        $href = $root . ($f['file_path'] ? 'spec_file.php?id=' : 'build_print.php?file=') . $id;
        $icon = $f['file_path'] ? 'bi-file-earmark-arrow-down' : 'bi-pc-display';
        $h .= '<a class="btn btn-sm btn-outline-primary w-100 mb-2 text-start text-break" target="_blank" href="' . $href . '"><i class="bi ' . $icon . ' me-1"></i>' . e($f['label']) . '</a>';
    }
    if (!$admin && in_array($orderStatus, ['pending', 'slip_uploaded', 'paid'], true)) {
        $h .= '<details class="mt-2"><summary class="small">แนบสเปคเพิ่ม</summary>'
            . '<form method="post" action="spec_file.php" enctype="multipart/form-data" class="mt-2">' . csrf_field()
            . '<input type="hidden" name="order_id" value="' . $orderId . '">' . pc_attach_fields((int)current_user()['user_id'])
            . '<button class="btn btn-primary btn-sm w-100">แนบกับออเดอร์นี้</button></form></details>';
    }
    return $h . '</div>';
}

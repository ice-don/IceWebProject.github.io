<?php
require_once __DIR__ . '/config.php';

if (current_user() !== null) {
    redirect('index.php');
}

$errors = [];
$old = ['user_name' => '', 'user_fullname' => '', 'user_email' => '', 'user_tel' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $k => $_) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['password2'] ?? '');

    if ($old['user_name'] === '' || mb_strlen($old['user_name']) > 100) {
        $errors[] = 'กรุณากรอกชื่อผู้ใช้ (ไม่เกิน 100 ตัวอักษร)';
    }
    if (!filter_var($old['user_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    }
    if ($old['user_tel'] !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $old['user_tel'])) {
        $errors[] = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
    }
    if (mb_strlen($password) < 8) {
        $errors[] = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร';
    }
    if ($password !== $confirm) {
        $errors[] = 'ยืนยันรหัสผ่านไม่ตรงกัน';
    }
    if (!$errors && db_fetch_one('SELECT 1 FROM shop_user WHERE user_email=?', 's', [$old['user_email']])) {
        $errors[] = 'อีเมลนี้ถูกใช้สมัครแล้ว';
    }

    if (!$errors) {
        try {
            // user_type is ALWAYS 'user' here – admins are created only from the database / admin panel
            db_exec(
                "INSERT INTO shop_user (user_name,user_fullname,user_email,user_tel,user_password,user_type)
                 VALUES (?,?,?,?,?, 'user')",
                'sssss',
                [
                    $old['user_name'],
                    $old['user_fullname'] !== '' ? $old['user_fullname'] : null,
                    $old['user_email'],
                    $old['user_tel'] !== '' ? $old['user_tel'] : null,
                    password_hash($password, PASSWORD_DEFAULT),
                ]
            );
            flash('success', 'สมัครสมาชิกสำเร็จ กรุณาเข้าสู่ระบบ');
            redirect('login.php');
        } catch (mysqli_sql_exception $e) {
            $errors[] = ($e->getCode() === 1062) ? 'อีเมลนี้ถูกใช้สมัครแล้ว' : 'ไม่สามารถสมัครสมาชิกได้ กรุณาลองใหม่';
        }
    }
}

$page_title = 'สมัครสมาชิก – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<div class="auth-card panel">
  <h1 class="h4 fw-bold mb-3 text-center">สมัครสมาชิก</h1>
  <?php if ($errors): ?>
    <div class="alert alert-danger py-2"><ul class="mb-0 ps-3"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <div class="mb-3">
      <label class="form-label" for="user_name">ชื่อผู้ใช้ *</label>
      <input class="form-control" id="user_name" name="user_name" value="<?= e($old['user_name']) ?>" required maxlength="100">
    </div>
    <div class="mb-3">
      <label class="form-label" for="user_fullname">ชื่อ-นามสกุล</label>
      <input class="form-control" id="user_fullname" name="user_fullname" value="<?= e($old['user_fullname']) ?>" maxlength="255">
    </div>
    <div class="mb-3">
      <label class="form-label" for="user_email">อีเมล *</label>
      <input type="email" class="form-control" id="user_email" name="user_email" value="<?= e($old['user_email']) ?>" required>
    </div>
    <div class="mb-3">
      <label class="form-label" for="user_tel">เบอร์โทรศัพท์</label>
      <input class="form-control" id="user_tel" name="user_tel" value="<?= e($old['user_tel']) ?>" maxlength="20" inputmode="tel">
    </div>
    <div class="row g-2 mb-3">
      <div class="col-sm-6">
        <label class="form-label" for="password">รหัสผ่าน * (8 ตัวขึ้นไป)</label>
        <input type="password" class="form-control" id="password" name="password" required minlength="8">
      </div>
      <div class="col-sm-6">
        <label class="form-label" for="password2">ยืนยันรหัสผ่าน *</label>
        <input type="password" class="form-control" id="password2" name="password2" required minlength="8">
      </div>
    </div>
    <button class="btn btn-primary w-100" type="submit">สมัครสมาชิก</button>
  </form>
  <p class="text-center small mt-3 mb-0">มีบัญชีอยู่แล้ว? <a href="login.php">เข้าสู่ระบบ</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

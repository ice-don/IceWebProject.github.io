<?php
require_once __DIR__ . '/config.php';

if (current_user() !== null) {
    redirect('index.php');
}

$next  = safe_next($_GET['next'] ?? $_POST['next'] ?? null);
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    // simple brute-force throttle: 5 failures -> wait 60s
    $lockUntil = (int)($_SESSION['login_lock'] ?? 0);
    if ($lockUntil > time()) {
        $error = 'ลองผิดหลายครั้งเกินไป กรุณารอ ' . ($lockUntil - time()) . ' วินาที';
    } else {
        $row = db_fetch_one('SELECT user_id,user_password FROM shop_user WHERE user_email=?', 's', [$email]);
        $ok  = false;
        if ($row !== null) {
            $stored = (string)$row['user_password'];
            if (password_get_info($stored)['algo'] !== null) {
                $ok = password_verify($password, $stored);
                if ($ok && password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                    db_exec('UPDATE shop_user SET user_password=? WHERE user_id=?', 'si', [password_hash($password, PASSWORD_DEFAULT), (int)$row['user_id']]);
                }
            } else {
                // legacy plain-text password: accept once, then upgrade to a hash
                $ok = hash_equals(trim($stored), $password);
                if ($ok) {
                    db_exec('UPDATE shop_user SET user_password=? WHERE user_id=?', 'si', [password_hash($password, PASSWORD_DEFAULT), (int)$row['user_id']]);
                }
            }
        }

        if ($ok) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$row['user_id'];
            unset($_SESSION['login_fail'], $_SESSION['login_lock']);
            flash('success', 'เข้าสู่ระบบเรียบร้อยแล้ว');
            redirect($next);
        }

        $_SESSION['login_fail'] = (int)($_SESSION['login_fail'] ?? 0) + 1;
        if ($_SESSION['login_fail'] >= 5) {
            $_SESSION['login_lock'] = time() + 60;
            $_SESSION['login_fail'] = 0;
        }
        $error = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
    }
}

$page_title = 'เข้าสู่ระบบ – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<div class="auth-card panel">
  <h1 class="h4 fw-bold mb-3 text-center">เข้าสู่ระบบ</h1>
  <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <div class="mb-3">
      <label class="form-label" for="email">อีเมล</label>
      <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required autofocus>
    </div>
    <div class="mb-3">
      <label class="form-label" for="password">รหัสผ่าน</label>
      <input type="password" class="form-control" id="password" name="password" required>
    </div>
    <button class="btn btn-primary w-100" type="submit">เข้าสู่ระบบ</button>
  </form>
  <p class="text-center small mt-3 mb-0">ยังไม่มีบัญชี? <a href="register.php">สมัครสมาชิก</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/config.php';

$user = current_user();
$form = [
    'name'    => $user ? (string)($user['user_fullname'] ?: $user['user_name']) : '',
    'email'   => $user ? (string)$user['user_email'] : '',
    'subject' => '',
    'message' => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($form as $k => $_) {
        $form[$k] = trim((string)($_POST[$k] ?? ''));
    }
    if ($form['name'] === '')                                    $errors[] = 'กรุณากรอกชื่อ';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL))      $errors[] = 'อีเมลไม่ถูกต้อง';
    if (mb_strlen($form['message']) < 5)                         $errors[] = 'กรุณากรอกข้อความ';

    if (!$errors) {
        db_exec(
            'INSERT INTO contact_messages (user_id,name,email,subject,message) VALUES (?,?,?,?,?)',
            'issss',
            [
                $user ? (int)$user['user_id'] : null,
                mb_substr($form['name'], 0, 200),
                mb_substr($form['email'], 0, 250),
                mb_substr($form['subject'], 0, 255),
                mb_substr($form['message'], 0, 5000),
            ]
        );
        flash('success', 'ส่งข้อความเรียบร้อยแล้ว ทางร้านจะติดต่อกลับโดยเร็วที่สุด');
        redirect('contact.php');
    }
}

$page_title = 'ติดต่อเรา – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="panel">
      <h1 class="h4 fw-bold mb-3"><i class="bi bi-chat-dots me-2"></i>ติดต่อเรา</h1>
      <?php if ($errors): ?>
        <div class="alert alert-danger py-2"><ul class="mb-0 ps-3"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label" for="name">ชื่อ *</label>
            <input class="form-control" id="name" name="name" value="<?= e($form['name']) ?>" required></div>
          <div class="col-md-6"><label class="form-label" for="email">อีเมล *</label>
            <input type="email" class="form-control" id="email" name="email" value="<?= e($form['email']) ?>" required></div>
          <div class="col-12"><label class="form-label" for="subject">หัวข้อ</label>
            <input class="form-control" id="subject" name="subject" value="<?= e($form['subject']) ?>" maxlength="255"></div>
          <div class="col-12"><label class="form-label" for="message">ข้อความ *</label>
            <textarea class="form-control" id="message" name="message" rows="5" required maxlength="5000"><?= e($form['message']) ?></textarea></div>
        </div>
        <button class="btn btn-primary mt-3" type="submit"><i class="bi bi-send me-1"></i>ส่งข้อความ</button>
      </form>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

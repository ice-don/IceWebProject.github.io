<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cart = $_SESSION['cart'] ?? [];   // keep the cart across logout
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['cart'] = $cart;
    flash('info', 'ออกจากระบบแล้ว');
}
redirect('index.php');

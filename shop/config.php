<?php
declare(strict_types=1);

/* ============================================================
 * config.php  –  database, session, helpers (included by every page)
 * ============================================================ */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

/* ---------- settings (edit these) ---------- */
const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'db_shop_it';

const SHOP_NAME          = 'IT Shop';
const SHIPPING_FEE       = 500;     // บาท
const FREE_SHIPPING_OVER = 10000;   // ซื้อเกินนี้ส่งฟรี
const PER_PAGE           = 12;

// ข้อมูลบัญชีรับโอน (แก้เป็นของจริงก่อนใช้งาน)
const BANK_NAME         = 'ธนาคารกสิกรไทย';
const BANK_ACCOUNT_NO   = 'xxx-x-xxxxx-x';
const BANK_ACCOUNT_NAME = 'ชื่อบัญชีร้านค้า';

/* ---------- database ---------- */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('ไม่สามารถเชื่อมต่อฐานข้อมูลได้ – ตรวจสอบว่าเปิด MySQL ใน XAMPP และแก้ค่าใน config.php แล้ว');
}

function db(): mysqli
{
    global $conn;
    return $conn;
}

function db_fetch_all(string $sql, string $types = '', array $params = []): array
{
    $stmt = db()->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function db_fetch_one(string $sql, string $types = '', array $params = []): ?array
{
    return db_fetch_all($sql, $types, $params)[0] ?? null;
}

/** Run INSERT/UPDATE/DELETE, return affected rows. */
function db_exec(string $sql, string $types = '', array $params = []): int
{
    $stmt = db()->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $n = $stmt->affected_rows;
    $stmt->close();
    return $n;
}

/* ---------- output / misc helpers ---------- */
function e(mixed $s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

function money(float|int|string|null $n): string
{
    return number_format((float)$n, 0, '.', ',');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Only allow redirects to local pages like "cart.php?x=1". */
function safe_next(?string $n): string
{
    return ($n !== null && preg_match('/^(admin\/)?[a-z_]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $n)) ? $n : 'index.php';
}

/** Record a page view in site_traffic (never breaks the page if it fails). */
function log_visit(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    try {
        db_exec(
            'INSERT INTO site_traffic (user_id,ip_address,user_agent,page_visited) VALUES (?,?,?,?)',
            'isss',
            [
                isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 50),
                mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
                mb_substr(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), 0, 255),
            ]
        );
    } catch (Throwable $e) {
        error_log('log_visit failed: ' . $e->getMessage());
    }
}

/** URL for a stored image path; falls back to a placeholder if missing. */
function img_url(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '' || !is_file(__DIR__ . '/' . $path)) {
        return 'assets/img/no-image.svg';
    }
    return implode('/', array_map('rawurlencode', explode('/', $path)));
}

function stars(float $avg): string
{
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        $cls = $avg >= $i ? 'bi-star-fill' : ($avg >= $i - 0.5 ? 'bi-star-half' : 'bi-star');
        $html .= '<i class="bi ' . $cls . '"></i>';
    }
    return '<span class="stars">' . $html . '</span>';
}

/* ---------- flash messages ---------- */
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function flash_render(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        $out .= '<div class="alert alert-' . e($type) . ' alert-dismissible fade show" role="alert">'
              . e($msg)
              . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('คำขอไม่ถูกต้อง (CSRF) – กรุณากลับไปโหลดหน้าใหม่แล้วลองอีกครั้ง');
    }
}

/* ---------- authentication ---------- */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['user_id'])) {
        $user = db_fetch_one(
            'SELECT user_id,user_name,user_fullname,user_email,user_tel,user_address,user_img,user_type
             FROM shop_user WHERE user_id=?',
            'i',
            [(int)$_SESSION['user_id']]
        );
        if ($user === null) {
            unset($_SESSION['user_id']);
        }
    }
    return $user;
}

function is_admin(): bool
{
    $u = current_user();
    return $u !== null && $u['user_type'] === 'admin';
}

function require_login(): array
{
    $u = current_user();
    if ($u === null) {
        flash('warning', 'กรุณาเข้าสู่ระบบก่อน');
        $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
        redirect('login.php?next=' . urlencode(basename($_SERVER['SCRIPT_NAME']) . ($qs !== '' ? '?' . $qs : '')));
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['user_type'] !== 'admin') {
        http_response_code(403);
        exit('คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
    }
    return $u;
}

/* ---------- catalogue ---------- */
function categories(): array
{
    static $cats = null;
    return $cats ??= db_fetch_all('SELECT type_id,type_name FROM product_type ORDER BY type_id');
}

function category_icon(string $name): string
{
    return match (strtolower($name)) {
        'notebook'    => 'bi-laptop',
        'pc set'      => 'bi-pc-display-horizontal',
        'mouse'       => 'bi-mouse',
        'keyboard'    => 'bi-keyboard',
        'monitor'     => 'bi-display',
        'gaming gear' => 'bi-controller',
        'accessories' => 'bi-headphones',
        default       => 'bi-box-seam',
    };
}

/** Base SELECT for product listings (append WHERE / ORDER BY / LIMIT). */
function product_select_sql(): string
{
    return "SELECT p.*, t.type_name,
        COALESCE((SELECT SUM(d.qty) FROM order_detail d JOIN orders o ON o.order_id=d.order_id
                  WHERE d.pro_id=p.pro_id AND o.order_status IN ('paid','shipped')),0) AS sold,
        (SELECT AVG(r.rating) FROM reviews r WHERE r.pro_id=p.pro_id) AS avg_rating,
        (SELECT COUNT(*) FROM reviews r WHERE r.pro_id=p.pro_id) AS review_count
        FROM product p LEFT JOIN product_type t ON t.type_id=p.type_id ";
}

/* ---------- cart (session: [pro_id => qty]) ---------- */
function cart_count(): int
{
    return array_sum(array_map('intval', $_SESSION['cart'] ?? []));
}

/**
 * Cart lines built from the DATABASE (never trust prices from the browser).
 * Drops inactive/missing products and clamps quantity to stock.
 * @return array<int,array{p:array,qty:int,total:float}>
 */
function cart_lines(): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!$cart) {
        return [];
    }
    $ids = array_map('intval', array_keys($cart));
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $rows = db_fetch_all(
        "SELECT pro_id,pro_code,pro_name,pro_price,pro_img,pro_stock FROM product
         WHERE is_active=1 AND pro_id IN ($ph)",
        str_repeat('i', count($ids)),
        $ids
    );
    $lines = [];
    $clean = [];
    foreach ($rows as $p) {
        $id  = (int)$p['pro_id'];
        $qty = min((int)$cart[$id], (int)$p['pro_stock']);
        if ($qty < 1) {
            continue;
        }
        $clean[$id] = $qty;
        $lines[] = ['p' => $p, 'qty' => $qty, 'total' => (float)$p['pro_price'] * $qty];
    }
    $_SESSION['cart'] = $clean;
    return $lines;
}

function shipping_for(float $subtotal): float
{
    return ($subtotal <= 0 || $subtotal > FREE_SHIPPING_OVER) ? 0.0 : (float)SHIPPING_FEE;
}

/* ---------- orders ---------- */
/** @return array{0:string,1:string} [label, bootstrap badge classes] */
function order_status_info(string $s): array
{
    return match ($s) {
        'pending'       => ['รอชำระเงิน', 'warning text-dark'],
        'slip_uploaded' => ['รอตรวจสอบสลิป', 'info text-dark'],
        'paid'          => ['ชำระเงินแล้ว', 'success'],
        'shipped'       => ['จัดส่งแล้ว', 'primary'],
        'cancelled'     => ['ยกเลิก', 'secondary'],
        default         => [$s, 'secondary'],
    };
}

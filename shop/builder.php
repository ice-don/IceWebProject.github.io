<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/pc_lib.php';

const PARTS = ['cpu'=>'CPU','mb'=>'Mainboard','vga'=>'VGA Card','ram'=>'Memory','hdd'=>'Harddisk','ssd'=>'SSD',
    'psu'=>'Power Supply','case'=>'Case','cooler'=>'CPU Cooler','monitor'=>'Monitor'];
const MAXQTY = ['ram'=>2, 'ssd'=>4, 'hdd'=>4];

$items = [];
foreach (db_fetch_all('SELECT * FROM product WHERE is_active=1 AND pc_part IS NOT NULL ORDER BY pro_price') as $r) {
    $items[(int)$r['pro_id']] = $r;
}

/** Reasons why $p cannot be used with the build (empty = compatible). */
function why(array $p, array $build): array
{
    $rules = ['cpu'=>[['mb','pc_socket']], 'mb'=>[['cpu','pc_socket'],['ram','pc_ram']], 'ram'=>[['mb','pc_ram']]];
    $out = [];
    foreach ($rules[$p['pc_part']] ?? [] as [$part, $key]) {
        $o = $build[$part]['p'] ?? null;
        if ($o && $p[$key] && $o[$key] && $p[$key] !== $o[$key]) {
            $out[] = 'เข้ากันไม่ได้กับ ' . PARTS[$part] . ': ' . $o['pro_name'] . " ({$p[$key]} ≠ {$o[$key]})";
        }
    }
    return $out;
}

/** Turn [part => [id, qty]] into usable rows, dropping missing or sold-out products. */
function load_build(array $saved, array $items): array
{
    $build = [];
    foreach ($saved as $part => [$id, $n]) {
        $p = $items[$id] ?? null;
        if ($p && $p['pc_part'] === $part && $p['pro_stock'] > 0 && !why($p, $build)) {
            $build[$part] = ['p'=>$p, 'n'=>max(1, min($n, MAXQTY[$part] ?? 1, (int)$p['pro_stock']))];
        }
    }
    return $build;
}

function total_of(array $build): float
{
    return (float)array_sum(array_map(fn($l) => $l['p']['pro_price'] * $l['n'], $build));
}

/** Cheapest compatible set first, then upgrade within each part's share of the budget. */
function auto_build(array $items, float $budget): ?array
{
    $of = fn($k) => array_values(array_filter($items, fn($p) => $p['pc_part'] === $k && $p['pro_stock'] > 0));
    $line = fn($p) => ['p'=>$p, 'n'=>1];
    $cores = [];
    foreach ($of('cpu') as $c) foreach ($of('mb') as $m) foreach ($of('ram') as $r) {
        if (!why($m, ['cpu'=>$line($c)]) && !why($r, ['mb'=>$line($m)])) {
            $cores[] = ['cpu'=>$line($c), 'mb'=>$line($m), 'ram'=>$line($r)];
        }
    }
    if (!$cores) return null;
    usort($cores, fn($a, $b) => total_of($a) <=> total_of($b));
    $set = $cores[0];
    foreach (['ssd','psu','case'] as $k) if ($of($k)) $set[$k] = $line($of($k)[0]);
    if (total_of($set) > $budget) return null;

    $up = function (string $k, float $cap) use (&$set, $of, $line, $budget) {
        $now = (float)($set[$k]['p']['pro_price'] ?? 0);
        foreach (array_reverse($of($k)) as $p) {
            $weak = $k === 'psu' && isset($set['vga']) && (int)$p['pc_model'] > 0 && (int)$p['pc_model'] < 650;
            if (!$weak && $p['pro_price'] > $now && $p['pro_price'] <= $cap && total_of($set) - $now + $p['pro_price'] <= $budget) {
                $set[$k] = $line($p);
                return;
            }
        }
    };
    $upCore = function (float $cap) use (&$set, $cores, $budget) {
        foreach (array_reverse($cores) as $c) {
            $new = array_merge($set, $c);
            if (total_of($c) <= $cap && total_of($new) <= $budget) { $set = $new; return; }
        }
    };
    $up('vga', $budget * .4); $up('psu', $budget * .1); $upCore($budget * .45);
    $up('ssd', $budget * .1); $up('cooler', $budget * .05); $up('case', $budget * .07);
    $up('vga', $budget); $upCore($budget);
    return $set;
}

$pack = fn(array $b) => array_map(fn($l) => [(int)$l['p']['pro_id'], $l['n']], $b);

/* shared link: ?b=12.1,15.2 */
if (isset($_GET['b'])) {
    $saved = [];
    foreach (explode(',', (string)$_GET['b']) as $x) {
        [$id, $n] = array_map('intval', explode('.', $x . '.1'));
        if (isset($items[$id])) $saved[$items[$id]['pc_part']] = [$id, $n];
    }
    $_SESSION['build'] = $pack(load_build($saved, $items));
    redirect('builder.php');
}

$build = load_build($_SESSION['build'] ?? [], $items);
$cur = isset(PARTS[$_GET['part'] ?? '']) ? $_GET['part'] : 'cpu';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['pick'])) {
        $p = $items[(int)$_POST['pick']] ?? null;
        if ($p && $p['pro_stock'] > 0 && !why($p, $build)) $build[$p['pc_part']] = ['p'=>$p, 'n'=>1];
    } elseif (isset($_POST['remove'])) {
        unset($build[(string)$_POST['remove']]);
    } elseif (isset($_POST['clear'])) {
        $build = [];
    } elseif (isset($_POST['auto']) || isset($_POST['preset'])) {
        $budget = (float)($_POST['preset'] ?? $_POST['budget'] ?? 0);
        $_SESSION['budget'] = $budget;
        $set = $budget > 0 ? auto_build($items, $budget) : null;
        if ($set) $build = $set;
        else flash('warning', 'จัดสเปคไม่ได้ กรุณาเพิ่มงบ หรือตรวจสอบว่ามีสินค้าครบ');
    } elseif (isset($_POST['update']) || isset($_POST['cart'])) {
        foreach ((array)($_POST['qty'] ?? []) as $k => $n) {
            if (isset($build[$k])) $build[$k]['n'] = (int)$n;
        }
    }
    $_SESSION['build'] = $pack($build);
    $build = load_build($_SESSION['build'], $items);
    if (isset($_POST['cart']) && $build) {
        foreach ($build as $l) {
            $id = (int)$l['p']['pro_id'];
            $_SESSION['cart'][$id] = min(($_SESSION['cart'][$id] ?? 0) + $l['n'], (int)$l['p']['pro_stock']);
        }
        pc_remember($pack($build));
        flash('success', 'เพิ่มสเปคของคุณลงตะกร้าแล้ว');
        redirect('cart.php');
    }
    redirect('builder.php?' . http_build_query($_GET));
}

/* ---------- filters ---------- */
$of = array_filter($items, fn($p) => $p['pc_part'] === $cur);
$f = [];
foreach (['q','pro_brand','pc_model','pc_socket','sort'] as $k) $f[$k] = trim((string)($_GET[$k] ?? ''));
$list = array_values(array_filter($of, function ($p) use ($f) {
    foreach (['pro_brand','pc_model','pc_socket'] as $k) if ($f[$k] !== '' && (string)$p[$k] !== $f[$k]) return false;
    return $f['q'] === '' || mb_stripos($p['pro_name'], $f['q']) !== false;
}));
$dir = $f['sort'] === 'desc' ? -1 : 1;
usort($list, fn($a, $b) => (bool)why($a, $build) <=> (bool)why($b, $build) ?: ($a['pro_price'] <=> $b['pro_price']) * $dir);

/* ---------- summary ---------- */
$total = total_of($build);
$budget = (float)($_SESSION['budget'] ?? 0);
$warn = [];
$miss = array_diff(['cpu','mb','ram','ssd','psu','case'], array_keys($build));
if (isset($build['hdd'])) $miss = array_diff($miss, ['ssd']);
if ($miss) $warn[] = 'ยังขาด: ' . implode(', ', array_map(fn($k) => PARTS[$k], $miss));
$need = isset($build['vga']) ? 650 : 450;
$watt = (int)($build['psu']['p']['pc_model'] ?? 0);
if ($watt && $watt < $need) $warn[] = "PSU {$watt}W อาจไม่พอ แนะนำ {$need}W ขึ้นไป (ค่าประมาณ)";
if (isset($build['cpu']) && !isset($build['vga']) && preg_match('/\d{4,5}K?F\b/', $build['cpu']['p']['pro_name'])) $warn[] = 'CPU รุ่นนี้ไม่มีการ์ดจอในตัว ต้องเลือก VGA Card';
if (isset($build['cpu']) && !isset($build['cooler'])) $warn[] = 'ตรวจสอบว่า CPU มีชุดระบายความร้อนมาในกล่องหรือไม่';

$text = implode("\n", array_map(fn($k, $l) => PARTS[$k] . ': ' . $l['p']['pro_name'] . ' x' . $l['n'], array_keys($build), $build));
$link = 'builder.php?b=' . implode(',', array_map(fn($l) => $l['p']['pro_id'] . '.' . $l['n'], $build));

$page_title = 'จัดสเปคคอม – ' . SHOP_NAME;
require __DIR__ . '/includes/header.php';
?>
<style>
  .pcb{--navy:#0f1a33;--blue:#1a56db;--line:#e3e7ef}
  .pcb .panel,.pc-card{background:#fff;border:1px solid var(--line);border-radius:10px;box-shadow:none}
  .pc-hero{background:var(--navy);color:#fff;border-radius:12px;padding:1.5rem}
  .pc-hero p{color:#b8c2da;margin:0}
  .pc-hero .sum{font-size:2rem;font-weight:700;font-variant-numeric:tabular-nums}
  .pc-row{display:flex;gap:.75rem;padding:.65rem 0;border-bottom:1px solid var(--line)}
  .pc-ico{flex:0 0 38px;height:38px;border-radius:8px;display:grid;place-items:center;background:#eef2fa;color:#64748b;font-size:1.15rem}
  .pc-row.done .pc-ico{background:var(--blue);color:#fff}
  .pc-row.cur{background:#f3f7ff;box-shadow:inset 3px 0 var(--blue);padding-left:.5rem}
  .pc-row a{color:var(--navy);text-decoration:none;font-weight:700}
  .pc-card{padding:.9rem;height:100%;display:flex;flex-direction:column;gap:.4rem}
  .pc-card:hover{border-color:var(--blue)}
  .pc-card.on{border:2px solid var(--blue);background:#f8faff}
  .pc-card img{width:100%;height:150px;object-fit:contain}
  .pc-card .name{color:var(--navy);text-decoration:none;font-weight:600;font-size:.9rem;min-height:2.7em}
  .price-line{color:var(--blue);font-size:1.15rem;font-variant-numeric:tabular-nums}
  .pc-card.no{background:#f6f7f9}
  .pc-card.no:hover{border-color:var(--line)}
  .pc-card.no > :not(.mt-auto), .pc-card.no .price-line{opacity:.4}
  .pc-why{color:#b02a37;font-size:.75rem}
  .pc-row{position:relative;cursor:pointer}
  .pc-row:hover{background:#f3f7ff}
  .pc-row input,.pc-row button{position:relative;z-index:2}
  @media(min-width:992px){.pc-side{position:sticky;top:70px;align-self:flex-start;max-height:calc(100vh - 80px);overflow:auto}}
  @media print{.site-nav,.catbar,.topbar,.site-footer,.pc-shop{display:none!important}.pc-side{position:static;max-height:none;width:100%!important}.pc-hero{color:#000;background:none}}
</style>
<?php $icons = ['cpu'=>'bi-cpu','mb'=>'bi-motherboard','vga'=>'bi-gpu-card','ram'=>'bi-memory','hdd'=>'bi-device-hdd','ssd'=>'bi-device-ssd','psu'=>'bi-plug','case'=>'bi-pc','cooler'=>'bi-fan','monitor'=>'bi-display']; ?>
<div class="pcb">
<div class="pc-hero d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
  <div><h1 class="h3 fw-bold mb-1">จัดสเปคคอมพิวเตอร์</h1><p>เลือกอุปกรณ์ทีละชิ้น หรือกำหนดงบให้ระบบจัดให้</p></div>
  <div class="text-end"><p>เลือกแล้ว <?= count($build) ?> หมวด</p><div class="sum"><?= money($total) ?> บาท</div></div>
</div>

<form method="post" class="panel mb-3 d-flex flex-wrap gap-2 align-items-center pc-shop">
  <?= csrf_field() ?>
  <label class="fw-bold" for="budget">งบประมาณ (บาท)</label>
  <input type="number" min="0" class="form-control w-auto" id="budget" name="budget" value="<?= $budget ?: '' ?>">
  <button class="btn btn-primary" name="auto" value="1">จัดสเปคตามงบ</button>
  <?php foreach ([25000, 35000, 50000, 70000] as $b): ?><button class="btn btn-outline-secondary" name="preset" value="<?= $b ?>"><?= money($b) ?></button><?php endforeach; ?>
</form>

<div class="row g-3">
  <div class="col-lg-4 pc-side">
    <form method="post" class="panel">
      <?= csrf_field() ?>
      <?php foreach (PARTS as $k => $label): $l = $build[$k] ?? null; ?>
        <div class="pc-row <?= $l ? 'done' : '' ?> <?= $k === $cur ? 'cur' : '' ?>">
          <span class="pc-ico"><i class="bi <?= $icons[$k] ?>"></i></span><div class="flex-grow-1" style="min-width:0">
          <a class="stretched-link" href="builder.php?part=<?= $k ?>"><?= $label ?></a>
          <?php if ($l): ?>
            <div class="small"><?= e($l['p']['pro_name']) ?></div>
            <div class="d-flex gap-2 align-items-center">
              <?php if (isset(MAXQTY[$k])): ?><input type="number" class="form-control form-control-sm" style="width:70px" name="qty[<?= $k ?>]" value="<?= $l['n'] ?>" min="1" max="<?= MAXQTY[$k] ?>"><?php endif; ?>
              <span class="flex-grow-1 text-end"><?= money($l['p']['pro_price'] * $l['n']) ?></span>
              <button class="btn btn-sm btn-link text-danger pc-shop" name="remove" value="<?= $k ?>">ลบ</button>
            </div>
          <?php else: ?><div class="small text-muted">ยังไม่ได้เลือก</div><?php endif; ?>
        </div></div>
      <?php endforeach; ?>
      <div class="d-flex justify-content-between fw-bold fs-5 my-2"><span>รวม</span><span class="text-danger"><?= money($total) ?> บาท</span></div>
      <?php if ($budget): ?>
        <div class="progress mb-1"><div class="progress-bar <?= $total > $budget ? 'bg-danger' : 'bg-success' ?>" style="width:<?= min(100, (int)($total / $budget * 100)) ?>%"></div></div>
        <div class="small mb-2"><?= $total > $budget ? 'เกินงบ ' . money($total - $budget) : 'เหลืองบ ' . money($budget - $total) ?> บาท</div>
      <?php endif; ?>
      <?php if ($build) foreach ($warn as $w): ?><div class="alert alert-warning py-1 px-2 small mb-1"><?= e($w) ?></div><?php endforeach; ?>
      <div class="pc-shop">
        <button class="btn btn-danger w-100 mt-2" name="cart" value="1" <?= $build ? '' : 'disabled' ?>>ใส่ตะกร้าทั้งชุด</button>
        <button class="btn btn-outline-secondary btn-sm mt-2" name="update" value="1">อัปเดตจำนวน</button>
        <button class="btn btn-link btn-sm text-danger mt-2" name="clear" value="1">ล้างสเปค</button>
      </div>
    </form>
    <?= pc_builder_actions($build) ?>
    <?php if ($build): ?>
      <details class="panel mt-2 pc-shop"><summary>แชร์สเปค</summary>
        <textarea class="form-control form-control-sm my-2" rows="6" readonly><?= e($text . "\nรวม " . money($total) . ' บาท') ?></textarea>
        <a href="<?= e($link) ?>">ลิงก์ของชุดนี้ (คลิกขวาเพื่อคัดลอก)</a>
      </details>
    <?php endif; ?>
  </div>

  <div class="col-lg-8 pc-shop">
    <form method="get" class="panel row g-2 mx-0 mb-3">
      <input type="hidden" name="part" value="<?= $cur ?>">
      <div class="col-md-8"><input class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="ค้นหา <?= PARTS[$cur] ?>"></div>
      <div class="col-md-4"><select class="form-select" name="sort"><option value="asc">ราคาต่ำ → สูง</option><option value="desc" <?= $dir < 0 ? 'selected' : '' ?>>ราคาสูง → ต่ำ</option></select></div>
      <?php foreach (['pro_brand'=>'Brand', 'pc_model'=>'Model', 'pc_socket'=>'Socket'] as $k => $label): ?>
        <div class="col-md-3"><select class="form-select" name="<?= $k ?>"><option value=""><?= $label ?>: ทั้งหมด</option>
          <?php foreach (array_unique(array_filter(array_column($of, $k))) as $v): ?><option <?= $f[$k] === $v ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></div>
      <?php endforeach; ?>
      <div class="col-md-3 d-grid"><button class="btn btn-secondary">ค้นหา</button></div>
    </form>

    <form method="post">
      <?= csrf_field() ?>
      <div class="row row-cols-2 row-cols-md-3 g-2">
        <?php foreach ($list as $p): $no = why($p, $build); $on = ($build[$cur]['p']['pro_id'] ?? 0) == $p['pro_id']; ?>
          <div class="col"><div class="pc-card <?= $on ? 'on' : '' ?> <?= $no ? 'no' : '' ?>">
            <b class="small text-muted"><?= e($p['pro_brand']) ?></b>
            <a class="name" href="product.php?id=<?= (int)$p['pro_id'] ?>"><?= e($p['pro_name']) ?></a>
            <img src="<?= e(img_url($p['pro_img'])) ?>" alt="">
            <div class="mt-auto">
              <?php foreach ($no as $w): ?><div class="pc-why"><?= e($w) ?></div><?php endforeach; ?>
              <div class="fw-bold mb-1 price-line"><?= money($p['pro_price']) ?> บาท</div>
              <?php if ($on): ?><button class="btn btn-sm btn-outline-danger w-100" name="remove" value="<?= $cur ?>">นำออก</button>
              <?php else: ?><button class="btn btn-sm btn-primary w-100" name="pick" value="<?= (int)$p['pro_id'] ?>" <?= $no || $p['pro_stock'] < 1 ? 'disabled' : '' ?>><?= $p['pro_stock'] < 1 ? 'สินค้าหมด' : ($no ? 'ใช้ร่วมกันไม่ได้' : 'เลือก') ?></button><?php endif; ?>
            </div>
          </div></div>
        <?php endforeach; ?>
      </div>
      <?php if (!$list): ?><p class="text-muted">ไม่พบสินค้า</p><?php endif; ?>
    </form>
  </div>
</div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

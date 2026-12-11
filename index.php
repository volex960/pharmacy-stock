<?php
declare(strict_types=1);
// مخزون صيدلية — تخزين JSON بدون قاعدة بيانات
$dir = __DIR__ . '/data';
$file = $dir . '/stock.json';
$notice = '';
if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
$writable = is_dir($dir) && is_writable($dir);

function load_items(string $file): array {
    if (!is_file($file)) return [];
    $raw = file_get_contents($file);
    $data = json_decode((string)$raw, true);
    return is_array($data) ? $data : [];
}
function save_items(string $file, array $items): bool {
    return file_put_contents($file, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) !== false;
}
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$items = load_items($file);
$action = $_POST['action'] ?? '';
if ($action !== '' && !$writable) {
    $notice = 'مجلد data غير قابل للكتابة. اعمل chmod 775 على مجلد data أو أنشئه يدويًا.';
} elseif ($action === 'add') {
    $name = trim((string)($_POST['name'] ?? ''));
    $qty = (int)($_POST['qty'] ?? 0);
    $min = (int)($_POST['min'] ?? 5);
    $exp = trim((string)($_POST['exp'] ?? ''));
    if ($name === '') { $notice = 'اكتب اسم الدواء.'; }
    else {
        $items[] = ['id' => time() . rand(10, 99), 'name' => $name, 'qty' => max(0, $qty), 'min' => max(0, $min), 'exp' => $exp];
        $notice = save_items($file, $items) ? 'تمت إضافة «' . $name . '».' : 'مش قادر أحفظ الملف.';
        $items = load_items($file);
    }
} elseif ($action === 'take') {
    $id = (string)($_POST['id'] ?? '');
    $n = max(1, (int)($_POST['n'] ?? 1));
    foreach ($items as $i => $it) {
        if ((string)$it['id'] === $id) { $items[$i]['qty'] = max(0, (int)$it['qty'] - $n); }
    }
    save_items($file, $items);
    $notice = 'تم خصم ' . $n . ' من الصنف.';
} elseif ($action === 'del') {
    $id = (string)($_POST['id'] ?? '');
    $items = array_values(array_filter($items, fn($it) => (string)$it['id'] !== $id));
    save_items($file, $items);
    $notice = 'تم حذف الصنف.';
}

$today = new DateTimeImmutable('today');
$soon = $today->modify('+60 days');
$lowCount = 0; $expCount = 0;
foreach ($items as $it) {
    if ((int)$it['qty'] <= (int)$it['min']) $lowCount++;
    if (!empty($it['exp'])) {
        try { $d = new DateTimeImmutable($it['exp']); if ($d <= $soon) $expCount++; } catch (Exception $e) {}
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>مخزون صيدلية — VIZORA</title>
<style>
:root{--bg:#f4f7f6;--card:#fff;--ink:#15241f;--muted:#5c6f68;--accent:#14664b;--line:#e0e8e4;--warn:#b4451f}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:"Segoe UI",Tahoma,Arial,sans-serif;line-height:1.7}
.wrap{max-width:900px;margin:0 auto;padding:24px 16px 60px}
h1{font-size:1.45rem;margin:0 0 4px}
.sub{color:var(--muted);margin:0 0 18px}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:18px;margin-bottom:16px}
.stats{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.stat{background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px 16px;font-size:.9rem}
.stat b{display:block;font-size:1.4rem;color:var(--accent)}
.stat.warn b{color:var(--warn)}
label{display:block;font-size:.86rem;color:var(--muted);margin-bottom:4px}
input,button{font:inherit}
input{padding:9px 11px;border:1px solid var(--line);border-radius:9px;width:100%;background:#fff}
.row{display:grid;grid-template-columns:2fr 90px 90px 1fr 110px;gap:10px;align-items:end}
button{cursor:pointer;border:0;border-radius:9px;padding:10px 14px;background:var(--accent);color:#fff;font-weight:600}
button.mini{padding:5px 10px;font-size:.85rem;background:#eaf2ee;color:var(--accent)}
button.danger{background:#fdece6;color:var(--warn)}
table{width:100%;border-collapse:collapse;margin-top:6px}
th,td{text-align:right;padding:9px 6px;border-bottom:1px solid var(--line);font-size:.94rem}
th{color:var(--muted);font-size:.83rem}
.tag{font-size:.78rem;border-radius:6px;padding:1px 7px}
.tag.low{background:#fdece6;color:var(--warn)}
.tag.ok{background:#eaf2ee;color:var(--accent)}
.notice{background:#eaf2ee;border:1px solid var(--line);border-radius:10px;padding:10px 14px;margin-bottom:14px;font-size:.92rem}
.empty{color:var(--muted)}
@media(max-width:700px){.row{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>
<div class="wrap">
  <h1>مخزون صيدلية</h1>
  <p class="sub">سجّل الأدوية والكميات وتواريخ الانتهاء، والتطبيق ينبهك على النواقص والقريب من الانتهاء.</p>

  <div class="stats">
    <div class="stat"><b><?= count($items) ?></b> صنف</div>
    <div class="stat<?= $lowCount ? ' warn' : '' ?>"><b><?= $lowCount ?></b> تحت الحد الأدنى</div>
    <div class="stat<?= $expCount ? ' warn' : '' ?>"><b><?= $expCount ?></b> ينتهي خلال ٦٠ يوم</div>
  </div>

  <?php if ($notice !== ''): ?><div class="notice"><?= h($notice) ?></div><?php endif; ?>
  <?php if (!$writable): ?><div class="notice">تنبيه: مجلد data مش قابل للكتابة، فلن يتم حفظ البيانات.</div><?php endif; ?>

  <div class="card">
    <form method="post" class="row">
      <input type="hidden" name="action" value="add">
      <div><label for="name">اسم الدواء</label><input id="name" name="name" placeholder="باراسيتامول 500" required></div>
      <div><label for="qty">الكمية</label><input id="qty" name="qty" type="number" min="0" value="10"></div>
      <div><label for="min">الحد الأدنى</label><input id="min" name="min" type="number" min="0" value="5"></div>
      <div><label for="exp">تاريخ الانتهاء</label><input id="exp" name="exp" type="date"></div>
      <div><button type="submit">إضافة</button></div>
    </form>
  </div>

  <div class="card">
    <?php if (!$items): ?>
      <p class="empty">مفيش أصناف لسه. ضيف أول دواء من الفورم فوق.</p>
    <?php else: ?>
    <table>
      <thead><tr><th>الدواء</th><th>الكمية</th><th>الحد الأدنى</th><th>الانتهاء</th><th>الحالة</th><th>خصم</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <?php
          $low = (int)$it['qty'] <= (int)$it['min'];
          $expTxt = $it['exp'] !== '' ? h($it['exp']) : '—';
        ?>
        <tr>
          <td><?= h((string)$it['name']) ?></td>
          <td><?= (int)$it['qty'] ?></td>
          <td><?= (int)$it['min'] ?></td>
          <td><?= $expTxt ?></td>
          <td><span class="tag <?= $low ? 'low' : 'ok' ?>"><?= $low ? 'ناقص' : 'متاح' ?></span></td>
          <td>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="take">
              <input type="hidden" name="id" value="<?= h((string)$it['id']) ?>">
              <input type="hidden" name="n" value="1">
              <button class="mini" type="submit">صرف ١</button>
            </form>
          </td>
          <td>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="del">
              <input type="hidden" name="id" value="<?= h((string)$it['id']) ?>">
              <button class="mini danger" type="submit">حذف</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
  <div data-slot="bottom" hidden></div>
</div>
</body>
</html>

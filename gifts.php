<?php
/**
 * 前台：礼尚往来（份子钱 / 随礼记账）
 * 默认仅管理员可见，可在后台打开「对所有人可见」。
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/storage.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/seed.php';
require_once __DIR__ . '/core/layout.php';
require_once __DIR__ . '/core/gifts.php';

zp_ensure_seed();

$cur      = zp_current_user();
$settings = zp_load_json(SETTINGS_FILE, zp_default_settings());
if (!zp_gifts_viewable($settings)) {
    header('Location: index.php');
    exit;
}
$isAdmin = $cur && ($cur['role'] ?? '') === 'admin';
$data    = zp_gifts_load();

$type  = ($_GET['type'] ?? 'in') === 'out' ? 'out' : 'in';
$books = array_values(array_filter($data['books'], fn($b) => ($b['type'] ?? 'in') === $type));
$bookId = trim((string) ($_GET['book'] ?? ''));
$valid = false;
foreach ($books as $b) { if ($b['id'] === $bookId) { $valid = true; break; } }
if (!$valid) $bookId = $books ? $books[0]['id'] : '';

$entries = array_values(array_filter($data['entries'], fn($e) => ($e['book_id'] ?? '') === $bookId));
usort($entries, function ($a, $b) {
    $d = strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? ''));
    return $d !== 0 ? $d : strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? ''));
});

$bookCount = ['in' => 0, 'out' => 0];
foreach ($data['books'] as $b) { $bookCount[($b['type'] ?? 'in') === 'out' ? 'out' : 'in']++; }
$current = null;
foreach ($books as $b) { if ($b['id'] === $bookId) { $current = $b; break; } }
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>宗谱 · 礼尚往来</title>
<link rel="stylesheet" href="<?= zp_asset('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= zp_asset('assets/css/pages.css') ?>">
<style>
  .gf-switch { display:flex; gap:8px; margin:22px 0 14px; }
  .gf-switch a { font-family:var(--din); font-size:12px; letter-spacing:.06em; padding:7px 15px;
    border:1px solid var(--hair); color:var(--ink-soft); text-decoration:none; }
  .gf-switch a.on { background:var(--ink); border-color:var(--ink); color:#fff; }
  .gf-books { display:flex; flex-wrap:wrap; gap:7px; margin:0 0 18px; }
  .gf-books a { font-family:var(--din); font-size:12px; padding:6px 13px; border:1px solid var(--hair);
    color:var(--ink-soft); text-decoration:none; }
  .gf-books a:hover { border-color:var(--ink-soft); color:var(--ink); }
  .gf-books a.on { background:var(--ink); border-color:var(--ink); color:#fff; }
  .gf-books a i { font-style:normal; font-family:var(--mono); font-size:10px; opacity:.6; margin-left:5px; }
  .gf-panel { border:1px solid var(--card-line); background:var(--card); overflow-x:auto; }
  .gf-panel-h { display:flex; align-items:center; gap:12px; padding:13px 16px; border-bottom:1px solid var(--hair); }
  .gf-panel-h b { font-family:var(--din); font-size:15px; letter-spacing:.04em; }
  .gf-panel-h span { font-family:var(--mono); font-size:10px; letter-spacing:.08em; color:var(--muted); }
  .gf-table { width:100%; border-collapse:collapse; font-size:13px; }
  .gf-table th { font-family:var(--mono); font-size:9.5px; font-weight:500; letter-spacing:.16em; text-transform:uppercase;
    color:var(--muted); text-align:left; padding:9px 16px; border-bottom:1px solid var(--hair); white-space:nowrap; }
  .gf-table td { padding:12px 16px; border-bottom:1px solid var(--hair-soft); vertical-align:top; line-height:1.6; }
  .gf-table tr:last-child td { border-bottom:0; }
  .gf-table td.name { font-weight:600; white-space:nowrap; }
  .gf-table td.gift { color:var(--accent); }
  .gf-table td.note { color:var(--ink-soft); }
  .gf-table td.date, .gf-table td.addr { font-family:var(--mono); font-size:11px; color:var(--muted); }
  .gf-empty { padding:56px 20px; text-align:center; color:var(--muted); font-size:13px; line-height:1.9; }
  @media (max-width:760px) {
    .gf-table th, .gf-table td { padding:9px 10px; }
    .gf-table td.addr { display:none; }
    .gf-table th:nth-child(3) { display:none; }
  }
</style>
</head>
<body>

<?php zp_render_header($cur, $settings, 'gifts', ['login' => 'link']); ?>

<main class="pg-wrap">
  <section class="pg-hero">
    <div class="pg-hero-en">GIFTS &amp; RETURNS</div>
    <h1>礼尚往来</h1>
    <p>份子钱与随礼的来往账。收礼、送礼分开记，谁来、送了什么、住哪儿，都留一笔。</p>
    <div class="pg-hero-meta">
      <span>收礼 <b><?= $bookCount['in'] ?></b> 本</span>
      <span>送礼 <b><?= $bookCount['out'] ?></b> 本</span>
      <span>当前礼簿 <b><?= count($entries) ?></b> 条</span>
    </div>
    <?php if ($isAdmin): ?>
      <a class="zp-btn accent pg-hero-act" href="admin.php#gifts">＋ 管理礼簿</a>
    <?php endif; ?>
    <?php if (!$isAdmin): ?>
      <span class="pg-hero-act ad-muted" style="font-family:var(--mono);font-size:10px;letter-spacing:.08em;color:var(--muted)">只读</span>
    <?php endif; ?>
  </section>

  <div class="gf-switch">
    <a href="gifts.php?type=in" class="<?= $type === 'in' ? 'on' : '' ?>">收礼</a>
    <a href="gifts.php?type=out" class="<?= $type === 'out' ? 'on' : '' ?>">送礼</a>
  </div>

  <?php if ($books): ?>
    <div class="gf-books">
      <?php foreach ($books as $b):
        $n = 0;
        foreach ($data['entries'] as $e) { if (($e['book_id'] ?? '') === $b['id']) $n++; }
      ?>
        <a href="gifts.php?type=<?= $type ?>&amp;book=<?= urlencode($b['id']) ?>" class="<?= $b['id'] === $bookId ? 'on' : '' ?>">
          <?= zp_h($b['name']) ?><i><?= $n ?></i>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="gf-panel">
      <div class="gf-panel-h">
        <b><?= zp_h($current['name'] ?? '礼簿') ?></b>
        <span><?= $type === 'in' ? '收礼' : '送礼' ?><?= !empty($current['note']) ? ' · ' . zp_h($current['note']) : '' ?></span>
        <span style="margin-left:auto">共 <?= count($entries) ?> 条</span>
      </div>
      <?php if ($entries): ?>
        <table class="gf-table">
          <thead><tr><th>姓名</th><th>礼品 / 礼金</th><th>地址</th><th>日期</th><th>备注</th></tr></thead>
          <tbody>
          <?php foreach ($entries as $e): ?>
            <tr>
              <td class="name"><?= zp_h($e['name'] ?? '') ?></td>
              <td class="gift"><?= zp_h($e['gift'] ?? '') ?: '—' ?></td>
              <td class="addr"><?= zp_h($e['address'] ?? '') ?: '—' ?></td>
              <td class="date"><?= zp_h($e['date'] ?? '') ?: '—' ?></td>
              <td class="note"><?= zp_h($e['note'] ?? '') ?: '—' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <div class="gf-empty">这本礼簿还没有记录。<?= $isAdmin ? '<br>去后台「礼尚往来」里添加第一笔。' : '' ?></div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="pg-blank">
      <div class="pg-blank-ic">礼</div>
      <h3>还没有<?= $type === 'in' ? '收礼' : '送礼' ?>簿</h3>
      <p><?= $isAdmin ? '去后台建一本礼簿，就可以开始记账了。' : '管理员还没有建立礼簿。' ?></p>
      <?php if ($isAdmin): ?><a class="zp-btn accent" href="admin.php#gifts">去后台新建</a><?php endif; ?>
    </div>
  <?php endif; ?>
</main>

<script src="<?= zp_asset('assets/js/nav.js') ?>"></script>
</body>
</html>

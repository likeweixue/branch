<?php
/**
 * 前台：字辈（一代一字，长幼有序）
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/storage.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/seed.php';
require_once __DIR__ . '/core/layout.php';

zp_ensure_seed();

$cur      = zp_current_user();
$settings = zp_load_json(SETTINGS_FILE, zp_default_settings());
$isAdmin  = $cur && ($cur['role'] ?? '') === 'admin';

$sets = zp_zibei_sets($settings);
$defSet = zp_zibei_default($settings);
$setId = preg_replace('/[^\w\-]/', '', (string) ($_GET['zb'] ?? ''));
$set = null;
foreach ($sets as $s) {
    if ($s['id'] === $setId) { $set = $s; break; }
}
if (!$set) $set = $defSet;
$zb = $set ? $set['chars'] : [];
$filter = trim((string) ($_GET['z'] ?? ''));
if ($filter !== '' && !in_array($filter, $zb, true)) $filter = '';

$setTree = $set ? $set['tree'] : null;
$setTreeName = '';
if ($setTree !== null) {
    $t = zp_tree_by_slug($settings, $setTree);
    $setTreeName = $t ? $t['name'] : '';
}

/* 当前字辈表绑定家族下的族人；未绑定时显示全部 */
$allMembers = zp_load_json(MEMBERS_FILE, []);
$peopleAll = [];
foreach ($allMembers as $m) {
    if ($setTree !== null && (string) ($m['tree_id'] ?? '') !== (string) $setTree) continue;
    $peopleAll[] = $m;
}
$people = $peopleAll;
if ($filter !== '') {
    $people = array_values(array_filter($peopleAll, function ($m) use ($filter) {
        return trim((string) ($m['zi_bei'] ?? '')) === $filter;
    }));
}
$zbOrder = array_flip($zb);
usort($people, function ($a, $b) use ($zbOrder) {
    $za = trim((string) ($a['zi_bei'] ?? ''));
    $zb_ = trim((string) ($b['zi_bei'] ?? ''));
    $ia = isset($zbOrder[$za]) ? (int) $zbOrder[$za] : 999;
    $ib = isset($zbOrder[$zb_]) ? (int) $zbOrder[$zb_] : 999;
    if ($ia !== $ib) return $ia <=> $ib;
    $ba = (string) ($a['birth'] ?? '');
    $bb = (string) ($b['birth'] ?? '');
    if ($ba !== $bb) return $ba < $bb ? -1 : 1;
    return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
});

$zv = $set['view'] ?? zp_zibei_view($settings['zibei_view'] ?? []);
$sizes = ['sm' => 48, 'md' => 68, 'lg' => 88, 'xl' => 112];
$sizePx = $sizes[$zv['size'] ?? 'lg'] ?? 88;
$font = in_array(($zv['font'] ?? 'serif'), ['serif', 'kai', 'sans'], true) ? ($zv['font'] ?? 'serif') : 'serif';
$dir = (($zv['direction'] ?? 'horizontal') === 'vertical') ? 'vertical' : 'horizontal';
$cols = max(1, min(20, (int) ($zv['cols'] ?? 5)));
$across = $dir === 'vertical' ? max(1, (int) ceil(count($zb) / $cols)) : $cols;

$baseUrl = 'zibei.php?zb=' . rawurlencode($set['id'] ?? '');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>宗谱 · 字辈</title>
<link rel="stylesheet" href="<?= zp_asset('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= zp_asset('assets/css/pages.css') ?>">
</head>
<body>

<?php zp_render_header($cur, $settings, 'zibei', ['login' => 'link']); ?>

<main class="pg-wrap">
  <section class="pg-hero">
    <div class="pg-hero-en">GENERATION NAMES</div>
    <h1>字辈</h1>
    <p>一代一字，长幼有序。字辈排到哪儿，家族的根就续到哪儿。</p>
    <div class="pg-hero-meta">
      <span>共 <b><?= count($zb) ?></b> 个字辈</span>
      <?php if ($zb): ?>
        <span>从 <b><?= zp_h($zb[0]) ?></b> 到 <b><?= zp_h($zb[count($zb) - 1]) ?></b></span>
      <?php endif; ?>
      <?php if ($zb): ?>
        <span class="zb-filter">
          <span class="zb-filter-label">筛选</span>
          <span class="zp-capsule is-collapsed zb-filter-caps" id="zbFilter" title="按字辈筛选族人">
            <a class="<?= $filter === '' ? 'on' : '' ?>" href="<?= $baseUrl ?>">族人 <b><?= count($peopleAll) ?></b></a>
            <?php foreach ($zb as $z): ?>
              <a class="<?= $filter === $z ? 'on' : '' ?>" href="<?= $baseUrl ?>&amp;z=<?= rawurlencode($z) ?>"><?= zp_h($z) ?></a>
            <?php endforeach; ?>
          </span>
        </span>
      <?php endif; ?>
    </div>

    <div class="pg-hero-actions">
      <?php if ($set && count($sets) > 1): ?>
        <div class="zp-capsule is-collapsed zb-switch" id="zbSwitch" title="切换字辈表">
          <?php foreach ($sets as $s): ?>
            <a class="<?= $set['id'] === $s['id'] ? 'on' : '' ?>" href="zibei.php?zb=<?= rawurlencode($s['id']) ?>"><?= zp_h($s['name']) ?></a>
          <?php endforeach; ?>
        </div>
      <?php elseif ($set): ?>
        <div class="zp-capsule zb-switch" title="当前字辈表">
          <a class="on" href="zibei.php?zb=<?= rawurlencode($set['id']) ?>"><?= zp_h($set['name']) ?></a>
        </div>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
        <a class="zp-btn accent pg-hero-act" href="admin.php#zb">设置</a>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($zb): ?>
    <section class="zb-stage">
      <div class="zb-display dir-<?= $dir ?> font-<?= $font ?>" style="--zb-size:<?= (int) $sizePx ?>px; --zb-cols:<?= $cols ?>; --zb-across:<?= $across ?>">
        <?php foreach ($zb as $z): ?><span><?= zp_h($z) ?></span><?php endforeach; ?>
      </div>
    </section>

    <section class="zb-people">
      <div class="zb-people-head">
        <h2><?= $filter !== '' ? '字辈「' . zp_h($filter) . '」的族人' : '族人' ?></h2>
        <span>
          <?= count($people) ?> 人
          <?php if ($setTreeName !== ''): ?> · <?= zp_h($setTreeName) ?><?php endif; ?>
        </span>
      </div>
      <?php if ($people): ?>
        <div class="zb-people-grid">
          <?php foreach ($people as $p): ?>
            <div class="zb-person">
              <b><?= zp_h($p['name'] ?? '') ?></b>
              <span>
                <?= trim((string) ($p['zi_bei'] ?? '')) !== '' ? '字辈 ' . zp_h($p['zi_bei']) : '未设字辈' ?>
                <?php if (!empty($p['birth'])): ?> · <?= zp_h(substr((string) $p['birth'], 0, 4)) ?> 年<?php endif; ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="zb-people-empty"><?= $filter !== '' ? '这个字辈下还没有族人。' : '这个家族还没有录入族人。' ?></p>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <div class="pg-blank zb-blank">
      <div class="pg-blank-ic">字</div>
      <h3>还没有设置字辈</h3>
      <p>在后台「字辈与排列」里按顺序填写字辈，保存后会在这里排成大字。</p>
      <?php if ($isAdmin): ?><a class="zp-btn accent" href="admin.php#zb">去设置</a><?php endif; ?>
    </div>
  <?php endif; ?>
</main>

<script src="<?= zp_asset('assets/js/capsule.js') ?>"></script>
<script src="<?= zp_asset('assets/js/nav.js') ?>"></script>
</body>
</html>

<?php
/**
 * 前台：族谱树首页 + DeepSeek 风格启动页
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/storage.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/seed.php';
require_once __DIR__ . '/core/layout.php';

zp_ensure_seed();

$members = zp_load_json(MEMBERS_FILE, []);
$settings = zp_load_json(SETTINGS_FILE, zp_default_settings());
$has_users = count(zp_load_json(USERS_FILE, [])) > 0;
$can_reg = !$has_users || !array_key_exists('register_enabled', $settings) || !empty($settings['register_enabled']);

// 多族谱图：?tree=slug 只显示该谱成员；无参数优先主谱，没有主谱则落到第一张启用的谱
$allTrees = zp_trees($settings);
$treeSlug = preg_replace('/[^\w\-]/', '', (string) ($_GET['tree'] ?? ''));
$curTree = zp_tree_by_slug($settings, $treeSlug);
if ($treeSlug !== '' && !$curTree) {
    header('Location: index.php');
    exit;
}
if ($curTree === null) {
    foreach ($allTrees as $t) {
        if (!empty($t['enabled'])) { $curTree = $t; $treeSlug = $t['slug']; break; }
    }
    // 没有主谱时，默认落到第一张启用的谱，并把 URL 补全，方便分享与高亮
    if ($curTree && $curTree['slug'] !== '') {
        header('Location: index.php?tree=' . rawurlencode($curTree['slug']));
        exit;
    }
}
$hasAnyTree = count($allTrees) > 0;
$treeNav = [];
foreach ($allTrees as $t) {
    if (!empty($t['enabled']) || ($curTree && $t['slug'] === $curTree['slug'])) $treeNav[] = $t;
}
$treeId = $curTree ? $curTree['slug'] : '';
$members = $hasAnyTree ? array_values(array_filter($members, function ($m) use ($treeId) {
    return (string) ($m['tree_id'] ?? '') === $treeId;
})) : [];
$me = null;
$cur = zp_current_user();
if ($cur) { $me = $cur['member_id'] ?? null; }

// 启动页配置
$su = $settings['startup'] ?? [];
$startupName = '访客';
if ($cur) {
    if (!empty($cur['member_id'])) {
        foreach ($members as $mm) { if ($mm['id'] === $cur['member_id']) { $startupName = $mm['name']; break; } }
    }
    if ($startupName === '访客') $startupName = $cur['username'];
}
$zp_startup = [
    'enabled' => !empty($su['enabled']),
    'mode'    => $su['mode'] ?? 'first',
    'name'    => $startupName,
    'brand1'  => $su['brand1'] ?? '宗谱',
    'brand2'  => $su['brand2'] ?? 'CLAN GENEALOGY',
    'brand3'  => $su['brand3'] ?? 'FAMILY TREE OS',
    'org'     => $su['org'] ?? '家族族谱',
];

$zp_graves = [];
foreach (zp_load_json(GRAVES_FILE, []) as $g) {
    $zp_graves[] = [
        'id'         => $g['id'] ?? '',
        'member_ids' => $g['member_ids'] ?? [],
        'place'      => $g['place'] ?? '',
        'address'    => $g['address'] ?? '',
    ];
}

$zp_data = [
    'members' => $members,
    'settings' => $settings,
    'graves' => $zp_graves,
    'me' => $me,
    'role' => $cur ? $cur['role'] : null,
    'logged_in' => !empty($cur),
];
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>宗谱 · 家族族谱</title>
<link rel="stylesheet" href="<?= zp_asset('assets/css/splash.css') ?>">
<link rel="stylesheet" href="<?= zp_asset('assets/css/app.css') ?>">
</head>
<body>

<!-- ============ 启动页 ============ -->
<div id="zp-splash" class="zp-boot">
  <div class="zps-black">
    <div class="zps-black-inner">
      <svg viewBox="0 0 100 100" aria-hidden="true"><path fill="currentColor" d="M50 8 L84 26 L84 62 L50 92 L16 62 L16 26 Z M50 18 L26 31 L26 57 L50 74 L74 57 L74 31 Z M50 30 a8 8 0 1 0 0 16 a8 8 0 1 0 0 -16 Z"/></svg>
      <div class="zps-black-zh"><?= htmlspecialchars($zp_startup['org']) ?></div>
      <div class="zps-black-en"><?= htmlspecialchars($zp_startup['brand2']) ?></div>
      <div class="zps-black-sub"><?= htmlspecialchars($zp_startup['brand3']) ?></div>
    </div>
  </div>

  <div class="zps-wash"></div>
  <div class="zps-flash"></div>

  <div class="zps-plate">
    <div class="zps-grain"></div>
    <div class="zps-brand">
      <div class="zps-b1"><?= htmlspecialchars($zp_startup['brand1']) ?></div>
      <div class="zps-b2"><?= htmlspecialchars($zp_startup['brand2']) ?></div>
      <div class="zps-b3"><b><?= htmlspecialchars($zp_startup['brand3']) ?></b></div>
    </div>

    <div class="zps-frame">
      <div class="zps-corner zps-c-tl"></div><div class="zps-corner zps-c-tr"></div>
      <div class="zps-corner zps-c-bl"></div><div class="zps-corner zps-c-br"></div>
    </div>

    <div class="zps-reticle">
      <svg viewBox="0 0 100 100">
        <g class="zps-rot-a"><circle class="ring-a" cx="50" cy="50" r="46"/></g>
        <g class="zps-rot-b"><circle class="ring-b" cx="50" cy="50" r="38"/></g>
        <circle class="dot-a" cx="50" cy="4" r="1.6"/>
        <circle class="dot-o" cx="50" cy="96" r="2.4"/>
        <path class="bracket" d="M14 30 L14 14 L30 14"/>
        <path class="bracket" d="M86 70 L86 86 L70 86"/>
      </svg>
    </div>

    <div class="zps-center">
      <div class="zps-status" id="zpsStatus"></div>
      <div class="zps-sub" id="zpsSub"></div>
      <div class="zps-rule"></div>
    </div>

    <div class="zps-slats">
      <div class="zps-slat"></div><div class="zps-slat"></div><div class="zps-slat"></div>
      <div class="zps-slat"></div><div class="zps-slat"></div><div class="zps-slat"></div>
    </div>

    <div class="zps-foot"><span>POWERED BY ZUPÚ</span><i></i></div>
    <div class="zps-skip" id="zpsSkip">SKIP ⏭</div>
    <div class="zps-vignette"></div>
  </div>

  <div class="zps-welcome">
    <div class="zps-w1">欢迎</div>
    <div class="zps-w2" id="zpsW2">访客</div>
    <div class="zps-w3">
      <svg viewBox="0 0 100 100" aria-hidden="true"><path fill="currentColor" d="M50 8 L84 26 L84 62 L50 92 L16 62 L16 26 Z M50 18 L26 31 L26 57 L50 74 L74 57 L74 31 Z M50 30 a8 8 0 1 0 0 16 a8 8 0 1 0 0 -16 Z"/></svg>
      <span><?= htmlspecialchars($zp_startup['brand3']) ?></span>
    </div>
    <div class="zps-w4">身份核验通过 · 谱系已就绪</div>
  </div>

  <div class="zps-bloom"></div>
  <div class="zps-streak"></div>
</div>

<!-- ============ 顶栏 ============ -->
<?php zp_render_header($cur, $settings, 'tree', ['login' => 'button']); ?>

<!-- ============ 画布 ============ -->
<div class="zp-stage" id="zpStage"></div>
<div class="zp-empty" id="zpEmpty" style="display:none">
  <?php if (!$hasAnyTree): ?>
    还没有族谱 · 请管理员先在后台创建
    <a class="zp-empty-link" href="admin.php#trees">去族谱管理</a>
  <?php else: ?>
    尚无家族成员 · 请管理员在后台添加
  <?php endif; ?>
</div>

<div class="zp-ctrl-stack">
  <div class="zp-ctrl is-collapsed" id="zpCtrl">
    <button type="button" id="zpSearch" class="on" title="搜索族人"><svg class="zp-i" viewBox="0 0 16 16" aria-hidden="true"><circle cx="7" cy="7" r="4.6"></circle><path d="M10.6 10.6 14 14"></path></svg><span class="lbl">搜索</span></button>
    <button type="button" id="zpZoomIn" title="放大"><svg class="zp-i" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3.6v8.8M3.6 8h8.8"></path></svg><span class="lbl">放大</span></button>
    <button type="button" id="zpZoomOut" title="缩小"><svg class="zp-i" viewBox="0 0 16 16" aria-hidden="true"><path d="M3.6 8h8.8"></path></svg><span class="lbl">缩小</span></button>
    <button type="button" id="zpFit" title="整棵树塞进一屏"><svg class="zp-i" viewBox="0 0 16 16" aria-hidden="true"><path d="M6 2.6H2.6V6M10 2.6h3.4V6M6 13.4H2.6V10M10 13.4h3.4V10"></path></svg><span class="lbl">全屏</span></button>
    <button type="button" id="zpReset" title="重置缩放"><svg class="zp-i" viewBox="0 0 16 16" aria-hidden="true"><path d="M13 8a5 5 0 1 1-1.7-3.7"></path><path d="M13.3 2.6v2.8h-2.8"></path></svg><span class="lbl">重置</span></button>
    <button type="button" id="zpToggle" title="切到横排"><svg class="zp-i" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.6 5.6h9.2M9.3 3.1l2.5 2.5-2.5 2.5"></path><path d="M13.4 10.4H4.2M6.7 7.9l-2.5 2.5 2.5 2.5"></path></svg><span class="lbl">切换</span></button>
    <button type="button" id="zpDownload" title="下载当前族谱高清大图"><svg class="zp-i" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.6v7.6M4.8 7.2 8 10.4l3.2-3.2"></path><path d="M3 12.6h10"></path></svg><span class="lbl">下载</span></button>
  </div>
  <?php if (!$hasAnyTree): ?>
    <div class="zp-capsule zp-tree-caps" id="zpTreeCaps"><a class="on" href="admin.php#trees">创建族谱</a></div>
  <?php elseif (count($treeNav) <= 1): ?>
    <div class="zp-capsule zp-tree-caps" id="zpTreeCaps">
      <?php foreach ($treeNav as $t): ?>
        <a class="on" href="<?= $t['slug'] === '' ? 'index.php' : 'index.php?tree=' . zp_h($t['slug']) ?>"><?= zp_h($t['name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="zp-capsule is-collapsed zp-tree-caps" id="zpTreeCaps">
      <?php foreach ($treeNav as $t): ?>
        <a class="<?= $t['slug'] === $treeId ? 'on' : '' ?>" href="<?= $t['slug'] === '' ? 'index.php' : 'index.php?tree=' . zp_h($t['slug']) ?>"><?= zp_h($t['name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- 族人搜索 -->
<div class="zp-search-mask" id="zpSearchMask">
  <div class="zp-search" role="dialog" aria-label="搜索族人">
    <div class="zp-search-bar">
      <svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><circle cx="7" cy="7" r="4.6" fill="none" stroke="currentColor" stroke-width="1.5"></circle><path d="M10.6 10.6 14 14" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path></svg>
      <input id="zpSearchInput" type="search" placeholder="搜索姓名，如 刘永生" autocomplete="off" spellcheck="false">
      <span class="zp-search-esc" id="zpSearchClose">ESC</span>
    </div>
    <div class="zp-search-list" id="zpSearchList"></div>
  </div>
</div>

<div class="zp-legend" id="zpLegend"></div>

<div class="zp-tip" id="zpTip"></div>
<div class="zp-toast" id="zpToast"></div>

<!-- ============ 登录浮层 ============ -->
<div class="zp-modal-mask" id="zpLogin">
  <div class="zp-modal">
    <div class="m-head"><h3 id="zpLoginTitle"><?= $has_users ? ($can_reg ? '登录 / 注册' : '登录') : '创建管理员' ?></h3><span class="x" id="zpLoginClose">✕</span></div>
    <div class="m-body">
      <div class="zp-field"><input id="zpUser" type="text" placeholder="你的名字"></div>
      <div class="zp-field"><input id="zpPass" type="password" placeholder="密码（至少 6 位）"></div>
      <?php if (!$has_users): ?>
        <div class="m-first">这是本站第一个账号，注册后自动成为管理员。</div>
      <?php endif; ?>
      <div class="m-actions">
        <?php if ($has_users): ?><button class="zp-btn accent" id="zpLoginBtn">登录</button><?php endif; ?>
        <?php if ($can_reg): ?>
          <button class="zp-btn<?= $has_users ? '' : ' accent' ?>" id="zpRegBtn"><?= $has_users ? '注册' : '注册并进入' ?></button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>window.ZP = <?= json_encode($zp_data, JSON_UNESCAPED_UNICODE) ?>;</script>
<script>window.ZP_STARTUP = <?= json_encode($zp_startup, JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= zp_asset('assets/js/splash.js') ?>"></script>
<script src="<?= zp_asset('assets/js/capsule.js') ?>"></script>
<script src="<?= zp_asset('assets/js/app.js') ?>"></script>
</body>
</html>

<?php
/**
 * 画布编辑器（无边记式）：拖拽成员节点、绘制父子/姻亲/自定义连线。
 * 横排 / 竖排自由切换，拖拽会自动吸附对齐，手工摆好可以「保存布局」。
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/storage.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/seed.php';

zp_ensure_seed();

if (!zp_is_admin()) {
    header('Location: index.php');
    exit;
}
$settings = zp_load_json(SETTINGS_FILE, zp_default_settings());
$allTrees = zp_trees($settings);
if (!count($allTrees)) {
    // 还没有任何族谱：先去后台建一张，才能进入画布
    header('Location: admin.php#trees');
    exit;
}
// 多族谱图：只加载当前谱的成员，各谱分别绘制、互不干扰
$treeSlug = preg_replace('/[^\w\-]/', '', (string) ($_GET['tree'] ?? ''));
$curTree = zp_tree_by_slug($settings, $treeSlug);
if ($treeSlug !== '' && !$curTree) {
    header('Location: editor.php');
    exit;
}
if ($curTree === null) {
    foreach ($allTrees as $t) {
        if (!empty($t['enabled'])) { $curTree = $t; $treeSlug = $t['slug']; break; }
    }
}
$treeId = $curTree ? $curTree['slug'] : '';
$allMembers = zp_load_json(MEMBERS_FILE, []);
$members = array_values(array_filter($allMembers, function ($m) use ($treeId) {
    return (string) ($m['tree_id'] ?? '') === $treeId;
}));
// 新成员编号要全局唯一（跨族谱也不重复）
$maxSeq = 0;
foreach ($allMembers as $m) {
    if (preg_match('/^m(\d+)$/', (string) ($m['id'] ?? ''), $mm)) $maxSeq = max($maxSeq, (int) $mm[1]);
}
$u = zp_current_user();
$me = $u['member_id'] ?? null;
$ed = [
    'members'    => $members,
    'settings'   => $settings,
    'me'         => $me,
    'tree'       => $treeId,
    'nextSeq'    => $maxSeq,
    'treeName'   => $curTree ? $curTree['name'] : '主谱',
    'trees'      => $allTrees,
    'layout'     => $settings['layout'] ?? 'horizontal',
    'layoutMode' => zp_layout_mode($settings),
    'styles'     => (object) ($settings['edge_styles'] ?? []),
    'arrows'     => (object) ($settings['edge_arrows'] ?? []),
    'freeEdges'  => $settings['free_edges'] ?? [],
];
/** 14px 描边图标（不用表情符号，保持简约） */
function ed_icon($name) {
    $p = [
        'select'   => '<path d="M3.6 2.4 12.4 8.2 8.6 9.2 6.9 13Z"/>',
        'hand'     => '<path d="M5.2 7.2V4.5a1 1 0 0 1 2 0v2.3"/><path d="M7.2 6.6V3.7a1 1 0 0 1 2 0v2.9"/><path d="M9.2 6.8V4.6a1 1 0 0 1 2 0v4.1c0 2.5-1.5 4.3-3.8 4.3-1.5 0-2.5-.7-3.3-2.1L2.9 9a1 1 0 0 1 1.6-1.2l.7 1"/>',
        'link'     => '<circle cx="3.7" cy="12.3" r="1.9"/><circle cx="12.3" cy="3.7" r="1.9"/><path d="M5.2 10.8 10.8 5.2"/>',
        'cut'      => '<path d="M2.4 8h3.4M10.2 8h3.4"/><path d="M6.4 5.2 9.6 10.8M9.6 5.2 6.4 10.8"/>',
        'person-x' => '<circle cx="6.4" cy="5.4" r="2.5"/><path d="M1.9 13.5c0-2.5 2.1-4.1 4.5-4.1 1.4 0 2.7.5 3.5 1.5"/><path d="M10.4 12.6h3.9"/>',
        'col'      => '<path d="M4 3.2v9.6M8 3.2v9.6M12 3.2v9.6"/>',
        'row'      => '<path d="M3.2 4h9.6M3.2 8h9.6M3.2 12h9.6"/>',
        'plus'     => '<path d="M8 3.4v9.2M3.4 8h9.2"/>',
        'x'        => '<path d="M4.2 4.2 11.8 11.8M11.8 4.2 4.2 11.8"/>',
        'trash'    => '<path d="M2.6 4.6h10.8"/><path d="M6.4 2.6h3.2"/><path d="M4.5 4.6 5.2 13a1 1 0 0 0 1 .9h3.6a1 1 0 0 0 1-.9l.7-8.4"/><path d="M6.7 7.2v4M9.3 7.2v4"/>',
        'arrow'    => '<path d="M2.6 8h9.4"/><path d="M8.6 4.6 12 8l-3.4 3.4"/>',
        'fit'      => '<path d="M2.6 6V2.6H6M10 2.6h3.4V6M13.4 10v3.4H10M6 13.4H2.6V10"/>',
        'tree'     => '<path d="M8 2.6v4.2M8 6.8H4.4v3M8 6.8h3.6v3"/>',
        'back'     => '<path d="M9.8 3.2 5 8l4.8 4.8"/><path d="M5.4 8h7"/>',
        'logout'   => '<path d="M6.2 3.2H3.4v9.6h2.8"/><path d="M8.6 8h4.4"/><path d="M10.8 5.8 13 8l-2.2 2.2"/>',
    ];
    return '<svg class="ed-i" viewBox="0 0 16 16" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>宗谱 · 画布编辑器</title>
<link rel="stylesheet" href="<?= zp_asset('assets/css/splash.css') ?>">
<link rel="stylesheet" href="<?= zp_asset('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= zp_asset('assets/css/editor.css') ?>">
</head>
<body class="ed-body">

<header class="zp-top">
  <a class="zp-brand" href="index.php" style="text-decoration:none;color:inherit"><b>宗谱</b><span>CANVAS EDITOR</span></a>
  <nav class="zp-nav">
    <a href="index.php">族谱</a>
    <a href="quotes.php">语录</a>
    <a href="history.php">历史</a>
  </nav>
  <div class="spacer"></div>
  <div class="zp-capsule is-collapsed ed-top-caps" id="edTopCaps">
    <a class="on" href="admin.php" title="返回后台" aria-label="返回后台"><?= ed_icon('back') ?><span>返回</span></a>
    <button class="zp-btn ghost" id="edLogout" title="退出" aria-label="退出"><?= ed_icon('logout') ?><span>退出</span></button>
  </div>
</header>

<div class="ed-toolbar">
  <div class="ed-tools">
    <div class="ed-grp">
      <span class="ed-grp-t">模式</span>
      <div class="ed-seg ed-modes is-collapsed" id="edModes">
        <button type="button" class="ed-mode on" data-mode="move" title="点选人物 / 线条，拖空白处框选，拖人物移动"><?= ed_icon('select') ?>选择</button>
        <button type="button" class="ed-mode" data-mode="hand" title="抓手：拖动平移画布（也可按住空格）"><?= ed_icon('hand') ?>抓手</button>
        <button type="button" class="ed-mode" data-mode="link" title="依次点两个人，新建一根线"><?= ed_icon('link') ?>连线</button>
        <button type="button" class="ed-mode" data-mode="unlink" title="点线条直接断开"><?= ed_icon('cut') ?>删线</button>
        <button type="button" class="ed-mode" data-mode="delete" title="点人物删除"><?= ed_icon('person-x') ?>删人</button>
      </div>
    </div>
    <div class="ed-grp">
      <span class="ed-grp-t">排列</span>
      <div class="ed-seg ed-orients is-collapsed" id="edOrient">
        <button type="button" data-orient="horizontal" title="长辈在左，一代一列"><?= ed_icon('col') ?>横排</button>
        <button type="button" data-orient="vertical" title="长辈在上，一代一行"><?= ed_icon('row') ?>竖排</button>
      </div>
    </div>
    <div class="zp-capsule is-collapsed ed-switch-caps" id="edSwitchCaps" title="画布辅助开关">
      <label class="ed-toggle on" title="对齐辅助线" data-capsule-keep>
        <span class="ed-toggle-t">吸附</span>
        <span class="ed-switch"><input type="checkbox" id="edSnap" checked><span class="ed-switch-track"></span></span>
      </label>
      <label class="ed-toggle" title="适应屏幕：缩放画布让全谱刚好显示" data-capsule-keep>
        <span class="ed-toggle-t">适应</span>
        <span class="ed-switch"><input type="checkbox" id="edFit"><span class="ed-switch-track"></span></span>
      </label>
      <label class="ed-toggle" title="自动排列：打开后按辈分重排；关闭后自由摆放" data-capsule-keep>
        <span class="ed-toggle-t">自动排列</span>
        <span class="ed-switch"><input type="checkbox" id="edAuto" checked><span class="ed-switch-track"></span></span>
      </label>
    </div>
  </div>
  <div class="ed-actions">
    <button class="zp-btn" id="edAddNode">添加</button>
    <button class="zp-btn accent" id="edSave">保存</button>
    <?php
      // 当前族谱放最前，配合 row-reverse 让胶囊从右往左展开
      $treeItems = [];
      foreach ($ed['trees'] as $t) { if ($t['slug'] === $treeId) $treeItems[] = $t; }
      foreach ($ed['trees'] as $t) { if ($t['slug'] !== $treeId) $treeItems[] = $t; }
    ?>
    <div class="zp-capsule is-collapsed ed-tree-caps" id="edTreeCaps" title="切换族谱图">
      <?php foreach ($treeItems as $t): ?>
        <a class="<?= $t['slug'] === $treeId ? 'on' : '' ?>" href="editor.php?tree=<?= htmlspecialchars($t['slug']) ?>"><?= htmlspecialchars($t['name']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="ed-hint" id="edHint">滚轮缩放；「选择」模式拖空白处框选多人，拖人物移动；按住空格或切到「抓手」平移画布。选中人物后拖四角小圆点可拉线连人；点连线可改颜色、箭头和虚实。</div>

<div class="ed-stage" id="edStage">
  <div class="ed-world" id="edWorld">
    <div class="ed-guide v" id="edGuideV" hidden></div>
    <div class="ed-guide h" id="edGuideH" hidden></div>
    <svg class="ed-lines" id="edLines" xmlns="http://www.w3.org/2000/svg"></svg>
    <div class="ed-nodes" id="edNodes"></div>
  </div>

  <aside class="ed-panel" id="edPanel" hidden></aside>
</div>

<!-- 面板式弹窗：新增成员 / 新建连线 / 确认删除 -->
<div class="ed-mask" id="edMask" hidden>
  <div class="ed-modal" role="dialog" aria-modal="true" aria-labelledby="edModalTitle">
    <div class="ed-modal-h">
      <h3 id="edModalTitle">添加成员</h3>
      <button type="button" class="ed-x" id="edModalX" aria-label="关闭"><?= ed_icon('x') ?></button>
    </div>
    <div class="ed-modal-b" id="edModalBody"></div>
    <div class="ed-modal-f">
      <button type="button" class="zp-btn ghost" id="edModalCancel">取消</button>
      <button type="button" class="zp-btn accent" id="edModalOk">确定</button>
    </div>
  </div>
</div>

<div class="zp-toast" id="zpToast"></div>

<script>window.ZP_ED = <?= json_encode($ed, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= zp_asset('assets/js/select.js') ?>"></script>
<script src="<?= zp_asset('assets/js/capsule.js') ?>"></script>
<script src="<?= zp_asset('assets/js/editor.js') ?>"></script>
</body>
</html>

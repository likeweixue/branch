<?php
/**
 * 前台：族史（Markdown 长文）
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

$pageTree = zp_page_tree($settings);
$ch      = zp_chronicle_for($settings, $pageTree ? $pageTree['slug'] : null);
$ch      = is_array($ch) ? $ch : [];
$title   = trim((string) ($ch['title'] ?? '')) ?: '族史';
$content = (string) ($ch['content'] ?? '');
$updated = (string) ($ch['updated'] ?? '');
$html    = trim($content) !== '' ? zp_md($content) : '';
$treeCaps = zp_tree_capsule($settings, 'chronicle.php', $pageTree);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>宗谱 · <?= zp_h($title) ?></title>
<link rel="stylesheet" href="<?= zp_asset('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= zp_asset('assets/css/pages.css') ?>">
</head>
<body>

<?php zp_render_header($cur, $settings, 'chronicle', ['login' => 'link']); ?>

<main class="pg-wrap">
  <section class="pg-hero">
    <div class="pg-hero-en">FAMILY CHRONICLE</div>
    <h1><?= zp_h($title) ?></h1>
    <p>族谱记名，族史记事。祖坟、支脉、来处与去处，都写在这里。</p>
    <div class="pg-hero-meta">
      <?php if ($updated !== ''): ?><span>最后更新 <b><?= zp_h($updated) ?></b></span><?php endif; ?>
      <span>标记 <b>Markdown</b></span>
    </div>
    <div class="pg-hero-actions">
      <?= $treeCaps ?>
      <?php if ($isAdmin): ?>
        <a class="zp-btn accent pg-hero-act" href="admin.php#chronicle">编辑</a>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($html !== ''): ?>
    <article class="ch-doc"><?= $html ?></article>
  <?php else: ?>
    <div class="pg-blank ch-blank">
      <div class="pg-blank-ic">史</div>
      <h3>还没有写下族史</h3>
      <p>在后台「族史」里用 Markdown 记下家族源流、祖坟与支脉故事，保存后会显示在这里。</p>
      <?php if ($isAdmin): ?><a class="zp-btn accent" href="admin.php#chronicle">去写</a><?php endif; ?>
    </div>
  <?php endif; ?>
</main>

<script src="<?= zp_asset('assets/js/nav.js') ?>"></script>
<script src="<?= zp_asset('assets/js/capsule.js') ?>"></script>
</body>
</html>

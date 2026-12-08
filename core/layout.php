<?php
/**
 * 共享页面骨架：顶栏（品牌 / 导航 / 账号）
 * 所有页面用同一套菜单，避免多处复制导致不一致。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';

function zp_h($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** 取字符串首字（兼容未装 mbstring 的环境） */
function zp_first_char($s) {
    $s = (string) $s;
    if ($s === '') return '?';
    if (function_exists('mb_substr')) {
        $c = mb_substr($s, 0, 1, 'UTF-8');
        if ($c !== '') return $c;
    }
    if (preg_match('/^./us', $s, $m)) return $m[0];
    return substr($s, 0, 1);
}

/** 前台内置菜单顺序：沿用后台保存的顺序，新菜单自动追加 */
function zp_nav_order($settings) {
    $items = zp_nav_items();
    $saved = is_array($settings['nav_order'] ?? null) ? $settings['nav_order'] : [];
    $out = [];
    foreach ($saved as $k) {
        if (isset($items[$k]) && !in_array($k, $out, true)) $out[] = $k;
    }
    // 新增菜单按默认位置就近插入（例如「字辈」插到「族谱」后面），不一律排到最后
    $defaults = array_keys($items);
    foreach ($defaults as $idx => $k) {
        if (in_array($k, $out, true)) continue;
        $pos = count($out);
        $placed = false;
        for ($j = $idx - 1; $j >= 0; $j--) {
            $p = array_search($defaults[$j], $out, true);
            if ($p !== false) { $pos = $p + 1; $placed = true; break; }
        }
        if (!$placed) {
            for ($j = $idx + 1; $j < count($defaults); $j++) {
                $p = array_search($defaults[$j], $out, true);
                if ($p !== false) { $pos = $p; break; }
            }
        }
        array_splice($out, $pos, 0, [$k]);
    }
    return $out;
}

/**
 * 渲染顶栏
 *
 * @param array|null $cur     当前登录用户（zp_current_user()）
 * @param array      $settings 站点设置
 * @param string     $active   当前导航 key：tree / quotes / history
 * @param array      $opt      sub        副标题（默认 CLAN GENEALOGY）
 *                             login      'button' 弹登录浮层 | 'link' 跳首页
 *                             extra_html 右侧附加按钮（后台用）
 *                             hide_admin_link 隐藏「后台」按钮（后台自身用）
 *                             show_tag   是否显示字辈标签
 */
function zp_render_header($cur, $settings, $active = 'tree', $opt = []) {
    $sub      = $opt['sub'] ?? 'CLAN GENEALOGY';
    $login    = $opt['login'] ?? 'link';
    $extra    = $opt['extra_html'] ?? '';
    $showTag  = array_key_exists('show_tag', $opt) ? $opt['show_tag'] : true;
    $hideAdminLink = !empty($opt['hide_admin_link']);
    $isAdmin  = $cur && ($cur['role'] ?? '') === 'admin';
    $zb       = $settings['zi_bei'] ?? [];
    $hidden   = (array) ($settings['nav_hidden'] ?? []);
    $trees    = zp_trees($settings);
    $menus    = is_array($settings['menus'] ?? null) ? $settings['menus'] : [];
    $curTree  = preg_replace('/[^\w\-]/', '', (string) ($_GET['tree'] ?? ''));
    ?>
<header class="zp-top">
  <a class="zp-brand" href="index.php" style="text-decoration:none;color:inherit"><b>宗谱</b><span><?= zp_h($sub) ?></span></a>
  <nav class="zp-nav">
    <?php $navLabels = zp_nav_items(); ?>
    <?php foreach (zp_nav_order($settings) as $k): $label = $navLabels[$k]; ?>
      <?php if (in_array($k, $hidden, true)) continue; ?>
      <?php if ($k === 'gifts' && !$isAdmin && empty($settings['gifts_public'])) continue; ?>
      <?php
        // 「族谱」总入口只在没有具体族谱可高亮时点亮，避免和主谱链接同时高亮
        $navOn = ($k === 'tree')
          ? ($active === 'tree' && $curTree === '' && !zp_main_tree($settings))
          : ($k === $active);
      ?>
      <a href="<?= $k === 'tree' ? 'index.php' : zp_h($k . '.php') ?>"<?= $navOn ? ' class="on"' : '' ?>><?= zp_h($label) ?></a>
    <?php endforeach; ?>
    <?php foreach ($trees as $t): if (empty($t['enabled'])) continue; ?>
      <?php $treeHref = $t['slug'] === '' ? 'index.php' : 'index.php?tree=' . zp_h($t['slug']); ?>
      <a href="<?= $treeHref ?>"<?= $active === 'tree' && $curTree === $t['slug'] && ($t['slug'] !== '' || zp_main_tree($settings)) ? ' class="on"' : '' ?>><?= zp_h($t['name']) ?></a>
    <?php endforeach; ?>
    <?php foreach ($menus as $mn): if (empty($mn['label']) || empty($mn['url'])) continue; ?>
      <?php $blank = ($mn['target'] ?? '') === '_blank'; ?>
      <a href="<?= zp_h($mn['url']) ?>"<?= $blank ? ' target="_blank" rel="noopener"' : '' ?>><?= zp_h($mn['label']) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="spacer"></div>
  <?= $extra ?>
  <?php if ($cur): ?>
    <div class="zp-capsule is-collapsed" id="zpUserMenu" title="账号与操作">
      <div class="zp-user on"><span class="dot"></span><span class="uname"><?= zp_h($cur['username']) ?></span><?php if ($isAdmin): ?><span class="urole">（管理员）</span><?php endif; ?></div>
      <button class="zp-btn ghost" id="zpLogout">退出</button>
      <?php if ($isAdmin && !$hideAdminLink): ?>
        <a class="zp-btn accent" href="admin.php">后台</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php $hasUsers = count(zp_load_json(USERS_FILE, [])) > 0; ?>
    <?php $canReg = !$hasUsers || !array_key_exists('register_enabled', $settings) || !empty($settings['register_enabled']); ?>
    <?php $authLabel = $hasUsers ? '登录' : '注册'; ?>
    <?php if ($login === 'button'): ?>
      <button class="zp-btn accent auth-pill" data-login-open><?= $authLabel ?></button>
    <?php else: ?>
      <a class="zp-btn accent auth-pill" href="index.php"><?= $authLabel ?></a>
    <?php endif; ?>
  <?php endif; ?>
</header>
    <?php
}

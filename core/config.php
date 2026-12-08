<?php
/**
 * 全局配置与常量
 * 纯文件存储（JSON），零数据库依赖，PHP 8.0+ 可运行。
 */
define('APP_ROOT', dirname(__DIR__));
define('DATA_DIR', APP_ROOT . '/data');
define('MEMBERS_FILE', DATA_DIR . '/members.json');
define('USERS_FILE', DATA_DIR . '/users.json');
define('SETTINGS_FILE', DATA_DIR . '/settings.json');
define('QUOTES_FILE', DATA_DIR . '/quotes.json');
define('EVENTS_FILE', DATA_DIR . '/events.json');
define('PHOTOS_FILE', DATA_DIR . '/photos.json');
define('SUBMISSIONS_FILE', DATA_DIR . '/submissions.json');   // 续谱收集表：待审的外部提交
define('LANDS_FILE', DATA_DIR . '/lands.json');               // 土地：地块与流转历史
define('GRAVES_FILE', DATA_DIR . '/graves.json');             // 坟墓：位置、朝向、照片
define('GIFTS_FILE', DATA_DIR . '/gifts.json');               // 礼尚往来：礼簿与随礼记录

define('UPLOAD_DIR', APP_ROOT . '/uploads');                  // 本地上传（地块/墓地照片）
define('UPLOAD_MAX_BYTES', 6 * 1024 * 1024);                  // 单张上限 6MB

/**
 * 清洗外部图片地址（图床链接）
 * 只接受 http(s) 绝对地址或站内相对路径，拒绝 javascript:/data: 等可执行协议。
 */
function zp_clean_url($u) {
    $u = trim((string) $u);
    if ($u === '') return '';
    if (strlen($u) > 1200) return '';
    // 去掉换行与控制字符，避免 header/HTML 注入
    $u = preg_replace('/[\x00-\x20\x7f]+/u', '', $u);
    if ($u === '') return '';
    if (preg_match('#^https?://#i', $u)) return $u;
    if (preg_match('#^//#', $u)) return 'https:' . $u;          // 协议相对
    if (preg_match('#^/[^/]#', $u)) return $u;                  // 站内绝对路径
    if (preg_match('#^(\.\.?/)?[\w\-.%/]+\.(jpe?g|png|gif|webp|avif|svg)$#i', $u)) return $u;
    return '';
}

/**
 * 把各种写法的日期解析成可排序整数（YYYYMMDDHHMMSS）
 * 支持：2026-08-06 / 2026/8/6 / 2026.8.6 / 2026 年 8 月 6 日 /
 *      2025 年 10 月06 日 16:00:00 / 2025-10-06 16:00 / 只有年份
 * 解析不出来返回 null（排序时永远沉底）
 */
function zp_date_key($s) {
    $s = trim((string) $s);
    if ($s === '') return null;
    $s = preg_replace('/[年月]/u', '-', $s);
    $s = preg_replace('/[日号]/u', ' ', $s);
    $s = preg_replace('/[时点]/u', ':', $s);
    $s = preg_replace('/分/u', ':', $s);
    $s = preg_replace('/秒/u', ' ', $s);
    $s = preg_replace('/\s+/u', ' ', trim($s));
    if (!preg_match('/^(\d{4})\s*(?:[-.\/]\s*(\d{1,2}))?\s*(?:[-.\/]\s*(\d{1,2}))?(?:\s*(\d{1,2})\s*:\s*(\d{1,2}))?(?:\s*:\s*(\d{1,2}))?/', $s, $m)) {
        return null;
    }
    $y  = (int) $m[1];
    $mo = (int) ($m[2] ?? 0);
    $d  = (int) ($m[3] ?? 0);
    $h  = (int) ($m[4] ?? 0);
    $mi = (int) ($m[5] ?? 0);
    $se = (int) ($m[6] ?? 0);
    return $y * 10000000000 + $mo * 100000000 + $d * 1000000 + $h * 10000 + $mi * 100 + $se;
}

/**
 * 按日期排序（默认倒序：最新的一条在最上面）
 * 没有日期（或解析不出）的条目，无论正序倒序都排在最后。
 */
function zp_sort_by_date(array $rows, $field = 'date', $desc = true) {
    usort($rows, function ($a, $b) use ($field, $desc) {
        $ka = zp_date_key($a[$field] ?? '');
        $kb = zp_date_key($b[$field] ?? '');
        if ($ka === null && $kb === null) return 0;
        if ($ka === null) return 1;
        if ($kb === null) return -1;
        return $desc ? ($kb <=> $ka) : ($ka <=> $kb);
    });
    return $rows;
}

/** 是否自定义布局（画布编辑器里手工摆过并保存） */
function zp_layout_mode($settings) {
    return (($settings['layout_mode'] ?? 'auto') === 'custom') ? 'custom' : 'auto';
}

/** 家族历史（大事记）可选分类 */
function zp_event_categories() {
    return ['迁徙', '婚嫁', '添丁', '归去', '求学', '事业', '家谱', '其他'];
}

/** 土地状态 */
function zp_land_status() {
    return ['在册', '已分', '已卖', '已征', '撂荒', '其他'];
}

/** 墓葬形制 */
function zp_grave_types() {
    return ['土坟', '石墓', '合葬', '骨灰', '衣冠冢', '其他'];
}

/** 清洗颜色值：只接受 #rgb / #rrggbb，非法则回退 */
function zp_clean_color($c, $fallback = '#1f1f1f') {
    $c = trim((string) $c);
    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c)) return strtolower($c);
    if (preg_match('/^([0-9a-f]{3}|[0-9a-f]{6})$/i', $c)) return '#' . strtolower($c);
    return $fallback;
}

/**
 * 连线类型（图例与线的语义都由这里定义，后台可增删改）
 * kind = parent   父/母线（每条父子连线都用它，除非成员指定了别的类型）
 * kind = marriage 姻亲线
 * kind = ''       自定义关系线，在成员表单里可选
 */
function zp_line_types($settings) {
    $types = $settings['line_types'] ?? null;
    if (!is_array($types) || !$types) {
        // 兼容旧数据：从 lines.parent / lines.marriage 迁移
        $lines = $settings['lines'] ?? [];
        $types = [
            ['id' => 'lt1', 'label' => '父子 / 母子', 'color' => $lines['parent'] ?? '#1f1f1f', 'kind' => 'parent'],
            ['id' => 'lt2', 'label' => '两姓结姻', 'color' => $lines['marriage'] ?? '#e5484d', 'kind' => 'marriage'],
        ];
    }
    $out = [];
    foreach ($types as $i => $t) {
        if (!is_array($t)) continue;
        $id = trim((string) ($t['id'] ?? ''));
        if ($id === '') $id = 'lt' . ($i + 1);
        $kind = (string) ($t['kind'] ?? '');
        if (!in_array($kind, ['parent', 'marriage'], true)) $kind = '';
        $out[] = [
            'id'    => preg_replace('/[^\w\-]/', '', $id),
            'label' => trim((string) ($t['label'] ?? '')) ?: '关系线',
            'color' => zp_clean_color($t['color'] ?? '', '#1f1f1f'),
            'kind'  => $kind,
        ];
    }
    if (!$out) {
        $out = [['id' => 'lt1', 'label' => '父子 / 母子', 'color' => '#1f1f1f', 'kind' => 'parent']];
    }
    // 保证一定有 parent / marriage 两种基础线
    $kinds = array_column($out, 'kind');
    $freeId = function () use (&$out) {
        $used = array_column($out, 'id');
        $n = count($out) + 1;
        while (in_array('lt' . $n, $used, true)) $n++;
        return 'lt' . $n;
    };
    if (!in_array('parent', $kinds, true)) {
        array_unshift($out, ['id' => $freeId(), 'label' => '父子 / 母子', 'color' => '#1f1f1f', 'kind' => 'parent']);
    }
    if (!in_array('marriage', $kinds, true)) {
        $out[] = ['id' => $freeId(), 'label' => '两姓结姻', 'color' => '#e5484d', 'kind' => 'marriage'];
    }
    return $out;
}

/** 取某个 kind 的线色（parent / marriage） */
function zp_line_color($settings, $kind, $fallback) {
    foreach (zp_line_types($settings) as $t) {
        if ($t['kind'] === $kind) return $t['color'];
    }
    return $fallback;
}

// 默认设置（首次运行时写入）
function zp_default_settings() {
    return [
        'zi_bei' => ['仁','德','朝','众','大','从','先','正','子','文','国','安','常','孟','学','永','远','照','光','明'],
        'layout' => 'horizontal', // horizontal 横排(左大字辈/右小字辈) | vertical 竖排(上大字辈/下小字辈)
        'layout_mode' => 'auto',  // auto 按代数自动排列 | custom 用画布编辑器保存的手工位置
        'edge_arrows' => [],      // 连线的箭头方向：{'parent:m3>m6': 'to'|'back'}，空 = 不画箭头
        'edge_styles' => [],      // 连线样式：{'parent:m3>m6': {c:'#e5484d', a:'to'}}，编辑器按根线自定义
        'free_edges'  => [],      // 自定义连线：[{id, from, to, label}]，只画线、不写入亲属关系
        'lines' => [
            'parent'  => '#1f1f1f', // 父子/母子（默认黑线，后台可改色）
            'marriage'=> '#e5484d', // 两姓结姻（红线）
            'self'    => '#ff7500', // 当前登录者本人高亮
        ],
        // 可自定义的关系线：后台可增删改，前台图例与连线取色都读这里
        'line_types' => [
            ['id' => 'lt1', 'label' => '父子 / 母子', 'color' => '#1f1f1f', 'kind' => 'parent'],
            ['id' => 'lt2', 'label' => '两姓结姻', 'color' => '#e5484d', 'kind' => 'marriage'],
        ],
        'startup' => [
            'enabled' => true,
            'mode'    => 'first',   // first 首次访问 | always 每次 | off 关闭
            'brand1'  => '宗谱',
            'brand2'  => 'CLAN GENEALOGY',
            'brand3'  => 'FAMILY TREE OS',
            'org'     => '家族族谱',
        ],
        'theme' => 'light',
        'gifts_public' => false,  // 礼尚往来是否对所有人可见（默认仅管理员）
        'register_enabled' => true, // 是否允许前台注册新账号
        'trees' => [],            // 多族谱图：[{id,name,slug,enabled}]，每个族谱图单独画、单独显示
        'menus' => [],            // 自定义前台菜单：[{id,label,url,target}]
        'nav_hidden' => [],       // 前台顶栏隐藏的内置菜单 key
        'nav_order' => [],        // 前台顶栏内置菜单顺序（key 数组）
    ];
}

/** 顶部导航项 key => 显示名 */
function zp_nav_items() {
    return [
        'tree'    => '族谱',
        'quotes'  => '语录',
        'album'   => '相册',
        'history' => '历史',
        'land'    => '土地',
        'grave'   => '坟茔',
        'gifts'   => '礼尚往来',
        'submit'  => '续谱',
    ];
}

/**
 * 规范化多族谱配置。
 * slug 用于 URL（index.php?tree=slug），缺省时回退到 id。
 */
function zp_trees($settings) {
    $trees = $settings['trees'] ?? [];
    if (!is_array($trees)) return [];
    $out = [];
    foreach ($trees as $i => $t) {
        if (!is_array($t)) continue;
        $name = trim((string) ($t['name'] ?? ''));
        if ($name === '') continue;
        $id = preg_replace('/[^\w\-]/', '', (string) ($t['id'] ?? ''));
        if ($id === '') $id = 'tr' . ($i + 1);
        $slug = preg_replace('/[^\w\-]/', '', (string) ($t['slug'] ?? ''));
        // 主谱用 id=main + 空 slug 表示，成员 tree_id 为空即属于主谱
        if ($slug === '' && $id !== 'main') $slug = $id;
        $out[] = [
            'id'      => $id,
            'name'    => $name,
            'slug'    => $slug,
            'enabled' => !empty($t['enabled']),
        ];
    }
    return $out;
}

/** 主谱（slug 为空）；没有配置主谱时返回 null */
function zp_main_tree($settings) {
    foreach (zp_trees($settings) as $t) {
        if ($t['slug'] === '') return $t;
    }
    return null;
}

/** 按 slug 找族谱；找不到返回 null */
function zp_tree_by_slug($settings, $slug) {
    $slug = preg_replace('/[^\w\-]/', '', (string) $slug);
    foreach (zp_trees($settings) as $t) {
        if ($t['slug'] === $slug) return $t;
    }
    return null;
}

if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0755, true);
}

/**
 * 静态资源 URL（带文件修改时间，改完样式/脚本无需手动清缓存）
 */
function zp_asset($rel) {
    $abs = APP_ROOT . '/' . ltrim($rel, '/');
    $v = @filemtime($abs);
    return htmlspecialchars($rel . '?v=' . ($v ?: '1'));
}

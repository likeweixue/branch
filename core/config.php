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
        'chronicle' => [          // 前台「族史」页（Markdown，兼容旧版单套）
            'title' => '族史',
            'content' => '',
            'updated' => '',
        ],
        'chronicle_sets' => [],   // 多套族史：[{id,title,tree,content,updated}]，tree=null 表示通用
        'zibei_view' => [         // 前台「字辈」页显示方式
            'size' => 'lg',       // sm / md / lg / xl
            'font' => 'serif',    // serif / kai / sans
            'direction' => 'horizontal', // horizontal / vertical
            'cols' => 5,          // 横排每行 / 竖排每列的字数
        ],
    ];
}

/** 顶部导航项 key => 显示名 */
function zp_nav_items() {
    return [
        'tree'      => '族谱',
        'zibei'     => '字辈',
        'chronicle' => '族史',
        'quotes'    => '语录',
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

/** 规范化一套字辈的显示方式 */
function zp_zibei_view($view, $fallback = []) {
    $f = array_merge(['size' => 'lg', 'font' => 'serif', 'direction' => 'horizontal', 'cols' => 5], is_array($fallback) ? $fallback : []);
    $v = is_array($view) ? $view : [];
    $size = $v['size'] ?? '';
    if (!in_array($size, ['sm', 'md', 'lg', 'xl'], true)) {
        $size = in_array(($f['size'] ?? ''), ['sm', 'md', 'lg', 'xl'], true) ? $f['size'] : 'lg';
    }
    $font = $v['font'] ?? '';
    if (!in_array($font, ['serif', 'kai', 'sans'], true)) {
        $font = in_array(($f['font'] ?? ''), ['serif', 'kai', 'sans'], true) ? $f['font'] : 'serif';
    }
    $dir = $v['direction'] ?? '';
    if (!in_array($dir, ['horizontal', 'vertical'], true)) {
        $dir = in_array(($f['direction'] ?? ''), ['horizontal', 'vertical'], true) ? $f['direction'] : 'horizontal';
    }
    return [
        'size'      => $size,
        'font'      => $font,
        'direction' => $dir,
        'cols'      => max(1, min(20, (int) ($v['cols'] ?? ($f['cols'] ?? 5)))),
    ];
}

/** 字辈表：支持多套字辈，每套可绑定一个家族（tree slug，null 表示不绑定） */
function zp_zibei_sets($settings) {
    $raw = $settings['zibei_sets'] ?? null;
    $out = [];
    if (is_array($raw)) {
        foreach ($raw as $i => $s) {
            if (!is_array($s)) continue;
            $chars = [];
            foreach ((array) ($s['chars'] ?? []) as $c) {
                $c = trim((string) $c);
                if ($c !== '') $chars[] = $c;
            }
            if (!$chars) continue;
            $id = preg_replace('/[^\w\-]/', '', (string) ($s['id'] ?? ''));
            if ($id === '') $id = 'zb' . ($i + 1);
            $name = trim((string) ($s['name'] ?? ''));
            $out[] = [
                'id'    => $id,
                'name'  => $name !== '' ? $name : '字辈表',
                'tree'  => array_key_exists('tree', $s) && $s['tree'] !== null ? (string) $s['tree'] : null,
                'chars' => $chars,
                'view'  => zp_zibei_view($s['view'] ?? [], $settings['zibei_view'] ?? []),
            ];
        }
        if ($out) return $out;
    }
    // 兼容旧版：settings.zi_bei 当作一套默认字辈；有主谱时默认绑定主谱
    $legacy = array_values(array_filter(array_map('trim', (array) ($settings['zi_bei'] ?? [])), function ($x) {
        return $x !== '';
    }));
    if (!$legacy) return [];
    $main = zp_main_tree($settings);
    return [[
        'id'    => 'zb_main',
        'name'  => $main ? ($main['name'] . '字辈') : '默认字辈',
        'tree'  => $main ? '' : null,
        'chars' => $legacy,
        'view'  => zp_zibei_view($settings['zibei_view'] ?? []),
    ]];
}

/** 默认显示的字辈表；找不到时取第一套 */
function zp_zibei_default($settings) {
    $sets = zp_zibei_sets($settings);
    if (!$sets) return null;
    $id = (string) ($settings['zibei_default'] ?? '');
    foreach ($sets as $s) {
        if ($s['id'] === $id) return $s;
    }
    return $sets[0];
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

/** 前台可切换的族谱（只取启用的） */
function zp_enabled_trees($settings) {
    return array_values(array_filter(zp_trees($settings), function ($t) {
        return !empty($t['enabled']);
    }));
}

/** 当前页面所选族谱：?tree=slug；无参数优先主谱，没有主谱则落到第一张启用谱 */
function zp_page_tree($settings) {
    $trees = zp_enabled_trees($settings);
    if (!$trees) return null;
    $slug = preg_replace('/[^\w\-]/', '', (string) ($_GET['tree'] ?? ''));
    foreach ($trees as $t) {
        if ($t['slug'] === $slug) return $t;
    }
    foreach ($trees as $t) {
        if ($t['slug'] === '') return $t;
    }
    return $trees[0];
}

/** 记录所属族谱（空字符串 = 主谱） */
function zp_record_tree($row) {
    return is_array($row) ? (string) ($row['tree_id'] ?? '') : '';
}

/** 记录是否属于指定族谱；$tree 为 null 时不过滤 */
function zp_in_tree($row, $tree) {
    if (!$tree) return true;
    return zp_record_tree($row) === (string) $tree['slug'];
}

/** 族谱切换链接：主谱不带 tree 参数 */
function zp_tree_href($page, $slug, array $extra = []) {
    $q = $extra;
    if ((string) $slug !== '') $q['tree'] = $slug;
    else unset($q['tree']);
    $qs = http_build_query($q);
    return $page . ($qs !== '' ? '?' . $qs : '');
}

/** 前台家族切换胶囊 HTML；没有启用族谱时返回空串 */
function zp_tree_capsule($settings, $page, $current, array $extra = [], $title = '切换家族') {
    $trees = zp_enabled_trees($settings);
    if (!$trees) return '';
    $cur = $current ? (string) $current['slug'] : '';
    $h = '<div class="zp-capsule is-collapsed zb-switch page-tree-caps" id="pageTreeCaps" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '">';
    foreach ($trees as $t) {
        $cls = $t['slug'] === $cur ? 'on' : '';
        $h .= '<a class="' . $cls . '" href="' . htmlspecialchars(zp_tree_href($page, $t['slug'], $extra), ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') . '</a>';
    }
    return $h . '</div>';
}

/**
 * 族史套数：每套可绑定一个家族（tree 为 slug；null = 通用/未绑定）
 * 兼容旧版 settings.chronicle 单套数据。
 */
function zp_chronicle_sets($settings) {
    $sets = $settings['chronicle_sets'] ?? null;
    $out = [];
    if (is_array($sets)) {
        foreach ($sets as $i => $s) {
            if (!is_array($s)) continue;
            $id = preg_replace('/[^\w\-]/', '', (string) ($s['id'] ?? ''));
            if ($id === '') $id = 'ch' . ($i + 1);
            $title = trim((string) ($s['title'] ?? ''));
            $out[] = [
                'id'      => $id,
                'title'   => $title !== '' ? $title : '族史',
                'tree'    => array_key_exists('tree', $s) && $s['tree'] !== null ? (string) $s['tree'] : null,
                'content' => (string) ($s['content'] ?? ''),
                'updated' => (string) ($s['updated'] ?? ''),
            ];
        }
    }
    if ($out) return $out;

    $ch = is_array($settings['chronicle'] ?? null) ? $settings['chronicle'] : [];
    if (trim((string) ($ch['content'] ?? '')) === '' && trim((string) ($ch['title'] ?? '')) === '') return [];
    $main = zp_main_tree($settings);
    return [[
        'id'      => 'ch_main',
        'title'   => trim((string) ($ch['title'] ?? '')) ?: '族史',
        'tree'    => $main ? '' : null,
        'content' => (string) ($ch['content'] ?? ''),
        'updated' => (string) ($ch['updated'] ?? ''),
    ]];
}

/** 取某族谱对应的族史：优先绑定该族的，其次通用未绑定的 */
function zp_chronicle_for($settings, $slug = null) {
    $sets = zp_chronicle_sets($settings);
    if (!$sets) return null;
    if ($slug === null) return $sets[0];
    $slug = (string) $slug;
    foreach ($sets as $s) {
        if ($s['tree'] !== null && $s['tree'] === $slug) return $s;
    }
    foreach ($sets as $s) {
        if ($s['tree'] === null) return $s;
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

/** 安全的链接地址：只允许 http(s) / 站内路径 / 锚点 / mailto */
function zp_md_url($url) {
    $url = trim((string) $url);
    if ($url === '') return '';
    if (preg_match('~^(https?://|/|#|mailto:)~i', $url)) return $url;
    return '';
}

/** Markdown 行内格式（输入已做 HTML 转义） */
function zp_md_inline($s) {
    $s = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function ($m) {
        $u = zp_md_url($m[2]);
        return $u === '' ? $m[1] : '<img src="' . $u . '" alt="' . $m[1] . '" loading="lazy" referrerpolicy="no-referrer">';
    }, $s);
    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
        $u = zp_md_url($m[2]);
        return $u === '' ? $m[1] : '<a href="' . $u . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
    }, $s);
    $s = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $s);
    $s = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '<em>$1</em>', $s);
    $s = preg_replace('/`([^`]+)`/s', '<code>$1</code>', $s);
    return $s;
}

/** 轻量 Markdown：标题 / 列表 / 引用 / 分隔线 / 粗斜体 / 链接 / 图片 */
function zp_md($text) {
    $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
    $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $blocks = preg_split('/\n{2,}/', trim($text));
    $out = '';
    foreach ($blocks as $block) {
        $block = trim($block);
        if ($block === '') continue;
        $lines = explode("\n", $block);
        if (count($lines) === 1 && preg_match('/^(-{3,}|\*{3,})$/', $lines[0])) {
            $out .= '<hr>';
            continue;
        }
        if (count($lines) === 1 && preg_match('/^(#{1,4})\s+(.*)$/', $lines[0], $m)) {
            $n = strlen($m[1]);
            $out .= '<h' . $n . '>' . zp_md_inline($m[2]) . '</h' . $n . '>';
            continue;
        }
        $allUl = true; $allOl = true; $allQuote = true;
        foreach ($lines as $l) {
            if (!preg_match('/^\s*[-*]\s+/', $l)) $allUl = false;
            if (!preg_match('/^\s*\d+\.\s+/', $l)) $allOl = false;
            if (!preg_match('/^\s*(?:&gt;|>)\s?/', $l)) $allQuote = false;
        }
        if ($allUl) {
            $out .= '<ul>';
            foreach ($lines as $l) $out .= '<li>' . zp_md_inline(preg_replace('/^\s*[-*]\s+/', '', $l)) . '</li>';
            $out .= '</ul>';
            continue;
        }
        if ($allOl) {
            $out .= '<ol>';
            foreach ($lines as $l) $out .= '<li>' . zp_md_inline(preg_replace('/^\s*\d+\.\s+/', '', $l)) . '</li>';
            $out .= '</ol>';
            continue;
        }
        if ($allQuote) {
            $out .= '<blockquote>';
            foreach ($lines as $l) {
                $out .= '<p>' . zp_md_inline(preg_replace('/^\s*(?:&gt;|>)\s?/', '', $l)) . '</p>';
            }
            $out .= '</blockquote>';
            continue;
        }
        $out .= '<p>' . implode('<br>', array_map('zp_md_inline', $lines)) . '</p>';
    }
    return $out;
}

<?php
/**
 * 统一 API 入口。前端通过 fetch 调用，返回 JSON。
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/storage.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/seed.php';
require_once __DIR__ . '/core/submissions.php';
require_once __DIR__ . '/core/gifts.php';

zp_ensure_seed();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function zp_json($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function zp_input() {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw, true);
    if (!is_array($d)) {
        $d = $_POST;
    }
    return is_array($d) ? $d : [];
}

function require_admin() {
    if (!zp_is_admin()) {
        zp_json(['ok' => false, 'msg' => '需要管理员权限'], 403);
    }
}

function require_post() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        zp_json(['ok' => false, 'msg' => '请使用 POST 请求'], 405);
    }
}

/* ---------- 树形工具 ---------- */
function zp_member_by_id($members, $id) {
    foreach ($members as $m) {
        if ($m['id'] === $id) return $m;
    }
    return null;
}

/** 在数组里按 id 找一行（语录 / 大事记通用） */
function zp_find_row($rows, $id) {
    foreach ($rows as $r) {
        if (($r['id'] ?? '') === $id) return $r;
    }
    return null;
}

/** 判断 $anc 是否是 $node 的祖先（沿 father/mother 上溯，BFS 防环） */
function zp_is_ancestor($members, $anc, $node) {
    $queue = [$node];
    $seen = [];
    $guard = 0;
    while ($queue && $guard++ < 500) {
        $curId = array_shift($queue);
        if (isset($seen[$curId])) continue;
        $seen[$curId] = true;
        if ($curId === $anc) return true;
        $m = zp_member_by_id($members, $curId);
        if ($m) {
            if (!empty($m['father_id'])) $queue[] = $m['father_id'];
            if (!empty($m['mother_id'])) $queue[] = $m['mother_id'];
        }
    }
    return false;
}

/** 规范化图片地址数组（去空、去重、限量） */
function zp_clean_photos($arr, $max = 12) {
    $out = [];
    if (!is_array($arr)) return $out;
    foreach ($arr as $u) {
        $u = is_string($u) ? zp_clean_url($u) : '';
        if ($u !== '' && !in_array($u, $out, true)) $out[] = $u;
        if (count($out) >= $max) break;
    }
    return $out;
}

/** 经纬度：非法或越界一律存 null（表示「未标点」） */
function zp_coord($v, $min, $max) {
    if ($v === null || $v === '') return null;
    if (!is_numeric($v)) return null;
    $f = (float) $v;
    if ($f < $min || $f > $max) return null;
    return round($f, 6);
}

/** 只保留真实存在的成员 id */
function zp_member_ids($arr, $members) {
    $out = [];
    foreach ((array) $arr as $mid) {
        if (is_string($mid) && $mid !== '' && zp_member_by_id($members, $mid) && !in_array($mid, $out, true)) {
            $out[] = $mid;
        }
    }
    return $out;
}

/** 记录所属族谱：非法 slug 回退为空（主谱） */
function zp_tree_slug($settings, $v) {
    $slug = preg_replace('/[^\w\-]/', '', (string) $v);
    if ($slug !== '' && !in_array($slug, array_column(zp_trees($settings), 'slug'), true)) $slug = '';
    return $slug;
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

switch ($action) {

    /* ============ 公开：获取族谱树 ============ */
    case 'get_tree':
        $members = zp_load_json(MEMBERS_FILE, []);
        $settings = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $me = null;
        $role = null;
        $u = zp_current_user();
        if ($u) {
            $me = $u['member_id'] ?? null;
            $role = $u['role'];
        }
        zp_json([
            'ok'       => true,
            'members'  => $members,
            'settings' => $settings,
            'me'       => $me,
            'role'     => $role,
            'logged_in'=> !empty($u),
        ]);
        break;

    /* ============ 登录 ============ */
    case 'login':
        require_post();
        $in = zp_input();
        $username = trim($in['username'] ?? '');
        $password = $in['password'] ?? '';
        $u = zp_login($username, $password);
        if ($u) {
            zp_json(['ok' => true, 'user' => ['id' => $u['id'], 'username' => $u['username'], 'role' => $u['role'], 'member_id' => $u['member_id'] ?? null]]);
        }
        zp_json(['ok' => false, 'msg' => '用户名或密码错误'], 401);
        break;

    /* ============ 登出 ============ */
    case 'logout':
        zp_logout();
        zp_json(['ok' => true]);
        break;

    /* ============ 注册 ============ */
    case 'register':
        require_post();
        $in = zp_input();
        $hasUsers = count(zp_load_json(USERS_FILE, [])) > 0;
        $regSettings = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $regOpen = !array_key_exists('register_enabled', $regSettings) || !empty($regSettings['register_enabled']);
        if ($hasUsers && !$regOpen) {
            zp_json(['ok' => false, 'msg' => '本站已关闭注册'], 403);
        }
        $res = zp_register($in['username'] ?? '', $in['password'] ?? '');
        if ($res['ok']) {
            zp_session_start();
            $_SESSION['uid'] = $res['id'];
            zp_json(['ok' => true, 'id' => $res['id'], 'first' => count(zp_load_json(USERS_FILE, [])) === 1]);
        }
        zp_json(['ok' => false, 'msg' => $res['msg']], 400);
        break;

    /* ============ 当前用户 ============ */
    case 'me':
        $u = zp_current_user();
        if ($u) {
            zp_json(['ok' => true, 'user' => ['id' => $u['id'], 'username' => $u['username'], 'role' => $u['role'], 'member_id' => $u['member_id'] ?? null]]);
        }
        zp_json(['ok' => false]);
        break;

    /* ============ 用户列表（管理员） ============ */
    case 'list_users':
        require_admin();
        $users = zp_load_json(USERS_FILE, []);
        $out = array_map(function ($u) {
            return [
                'id' => $u['id'],
                'username' => $u['username'],
                'role' => $u['role'],
                'member_id' => $u['member_id'] ?? null,
                'created' => $u['created'] ?? '',
            ];
        }, $users);
        zp_json(['ok' => true, 'users' => $out]);
        break;

    /* ============ 保存成员（管理员） ============ */
    case 'save_member':
        require_post();
        require_admin();
        $in = zp_input();
        $members = zp_load_json(MEMBERS_FILE, []);
        $id = $in['id'] ?? '';
        $isNew = ($id === '' || zp_member_by_id($members, $id) === null);

        // 校验
        $name = trim($in['name'] ?? '');
        if ($name === '') {
            zp_json(['ok' => false, 'msg' => '姓名不能为空'], 400);
        }
        $gender = ($in['gender'] ?? 'male') === 'female' ? 'female' : 'male';
        $father_id = !empty($in['father_id']) ? $in['father_id'] : null;
        $mother_id = !empty($in['mother_id']) ? $in['mother_id'] : null;
        $spouse_ids = isset($in['spouse_ids']) && is_array($in['spouse_ids']) ? array_values(array_unique(array_filter($in['spouse_ids'], fn($x) => $x !== '' && $x !== $id))) : [];
        $zi_bei = trim($in['zi_bei'] ?? '');
        $birth = trim($in['birth'] ?? '');
        $death = trim($in['death'] ?? '');
        $bio = trim($in['bio'] ?? '');
        $avatar = zp_clean_url($in['avatar'] ?? '');
        $order = (int) ($in['order'] ?? 1);
        $oldMember = $isNew ? null : zp_member_by_id($members, $id);
        $note = array_key_exists('note', $in) ? mb_substr(trim((string) $in['note']), 0, 200) : (string) ($oldMember['note'] ?? '');
        $dead = array_key_exists('dead', $in) ? !empty($in['dead']) : !empty($oldMember['dead']);
        // 与父母的连线类型（取自定义关系线里的 id，空 = 用默认父/母线）
        $link_type = preg_replace('/[^\w\-]/', '', (string) ($in['link_type'] ?? ''));
        $settingsNow = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $validTypes = array_column(zp_line_types($settingsNow), 'id');
        if ($link_type !== '' && !in_array($link_type, $validTypes, true)) $link_type = '';
        // 所属族谱图：空 = 主谱；非法 slug 回退到主谱
        $tree_id = preg_replace('/[^\w\-]/', '', (string) ($in['tree_id'] ?? ($oldMember['tree_id'] ?? '')));
        if ($tree_id !== '' && !in_array($tree_id, array_column(zp_trees($settingsNow), 'slug'), true)) $tree_id = '';

        if ($father_id && !zp_member_by_id($members, $father_id)) $father_id = null;
        if ($mother_id && !zp_member_by_id($members, $mother_id)) $mother_id = null;

        // 新成员先分配 id，便于关系互通校验
        if ($isNew) {
            $id = zp_next_id($members, 'm');
        }

        // 防环：不能选自己或自己的后代做父/母
        if ($father_id === $id || $mother_id === $id) {
            zp_json(['ok' => false, 'msg' => '父/母不能设为本人'], 400);
        }
        if (($father_id && zp_is_ancestor($members, $id, $father_id)) ||
            ($mother_id && zp_is_ancestor($members, $id, $mother_id))) {
            zp_json(['ok' => false, 'msg' => '父/母不能设为自己的后代（会形成环）'], 400);
        }

        $member = [
            'id'         => $id,
            'name'       => $name,
            'tree_id'    => $tree_id,
            'zi_bei'     => $zi_bei,
            'gender'     => $gender,
            'birth'      => $birth,
            'death'      => $death ?: null,
            'bio'        => $bio,
            'avatar'     => $avatar,
            'note'       => $note,
            'dead'       => $dead,
            'link_type'  => $link_type,
            'father_id'  => $father_id,
            'mother_id'  => $mother_id,
            'spouse_ids' => $spouse_ids,
            'order'      => $order,
        ];

        // 写回成员列表
        if (!$isNew && $oldMember && isset($oldMember['pos'])) $member['pos'] = $oldMember['pos'];
        if ($isNew) {
            $members[] = $member;
        } else {
            foreach ($members as &$m) {
                if ($m['id'] === $id) { $m = $member; break; }
            }
            unset($m);
        }

        // 配偶关系互通：保证双向
        $old = $isNew ? [] : (zp_member_by_id($members, $id)['spouse_ids'] ?? []);
        $old = is_array($old) ? $old : [];
        // 以最新 members 为准再处理
        foreach ($members as &$m) {
            if ($m['id'] === $id) continue;
            $sp = isset($m['spouse_ids']) && is_array($m['spouse_ids']) ? $m['spouse_ids'] : [];
            $hasMe = in_array($id, $sp, true);
            $wantMe = in_array($m['id'], $spouse_ids, true);
            if ($wantMe && !$hasMe) { $sp[] = $id; }
            if (!$wantMe && $hasMe) { $sp = array_values(array_diff($sp, [$id])); }
            $m['spouse_ids'] = $sp;
        }
        unset($m);

        zp_save_json(MEMBERS_FILE, $members);
        zp_json(['ok' => true, 'id' => $id]);
        break;

    /* ============ 删除成员（管理员） ============ */
    case 'delete_member':
        require_post();
        require_admin();
        $in = zp_input();
        $id = $in['id'] ?? '';
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $members = zp_load_json(MEMBERS_FILE, []);
        $members = array_values(array_filter($members, fn($m) => $m['id'] !== $id));
        // 清理相关父母的指向与配偶互通
        foreach ($members as &$m) {
            if (!empty($m['father_id']) && $m['father_id'] === $id) $m['father_id'] = null;
            if (!empty($m['mother_id']) && $m['mother_id'] === $id) $m['mother_id'] = null;
            if (!empty($m['spouse_ids'])) {
                $m['spouse_ids'] = array_values(array_filter($m['spouse_ids'], fn($s) => $s !== $id));
            }
        }
        unset($m);
        // 同时解绑用户绑定
        $users = zp_load_json(USERS_FILE, []);
        foreach ($users as &$u) {
            if (($u['member_id'] ?? null) === $id) $u['member_id'] = null;
        }
        unset($u);
        zp_save_json(MEMBERS_FILE, $members);
        zp_save_json(USERS_FILE, $users);

        // 语录：讲述人被删除后转为手填姓名，不丢内容
        $quotes = zp_load_json(QUOTES_FILE, []);
        $qTouched = false;
        foreach ($quotes as &$q) {
            if (($q['member_id'] ?? null) === $id) {
                $q['member_id'] = null;
                $qTouched = true;
            }
        }
        unset($q);
        if ($qTouched) zp_save_json(QUOTES_FILE, $quotes);

        // 大事记：移除对已删成员的引用
        $events = zp_load_json(EVENTS_FILE, []);
        $eTouched = false;
        foreach ($events as &$ev) {
            if (!empty($ev['member_ids']) && is_array($ev['member_ids']) && in_array($id, $ev['member_ids'], true)) {
                $ev['member_ids'] = array_values(array_diff($ev['member_ids'], [$id]));
                $eTouched = true;
            }
        }
        unset($ev);
        if ($eTouched) zp_save_json(EVENTS_FILE, $events);

        // 相册：移除照片里对已删成员的标注
        $photos = zp_load_json(PHOTOS_FILE, []);
        $pTouched = false;
        foreach ($photos as &$ph) {
            if (!empty($ph['member_ids']) && is_array($ph['member_ids']) && in_array($id, $ph['member_ids'], true)) {
                $ph['member_ids'] = array_values(array_diff($ph['member_ids'], [$id]));
                $pTouched = true;
            }
        }
        unset($ph);
        if ($pTouched) zp_save_json(PHOTOS_FILE, $photos);

        zp_json(['ok' => true]);
        break;

    /* ============ 预览 Markdown（管理员） ============ */
    case 'preview_md':
        require_post();
        require_admin();
        $in = zp_input();
        zp_json(['ok' => true, 'html' => zp_md((string) ($in['content'] ?? ''))]);
        break;

    /* ============ 保存设置（管理员） ============ */
    case 'save_settings':
        require_post();
        require_admin();
        $in = zp_input();
        $settings = zp_load_json(SETTINGS_FILE, zp_default_settings());

        if (isset($in['zi_bei']) && is_array($in['zi_bei'])) {
            $settings['zi_bei'] = array_values(array_filter(array_map('trim', $in['zi_bei']), fn($x) => $x !== ''));
        }
        // 多套字辈表：可分别绑定家族，并指定默认显示
        if (isset($in['zibei_sets']) && is_array($in['zibei_sets'])) {
            $validTrees = array_column(zp_trees($settings), 'slug');
            $sets = [];
            $usedIds = [];
            foreach ($in['zibei_sets'] as $i => $s) {
                if (!is_array($s)) continue;
                $chars = [];
                foreach ((array) ($s['chars'] ?? []) as $c) {
                    $c = trim((string) $c);
                    if ($c !== '') $chars[] = $c;
                }
                if (!$chars) continue;
                $id = preg_replace('/[^\w\-]/', '', (string) ($s['id'] ?? ''));
                if ($id === '' || in_array($id, $usedIds, true)) {
                    $base = $id !== '' ? $id : 'zb' . ($i + 1);
                    $id = $base;
                    $n = 2;
                    while (in_array($id, $usedIds, true)) { $id = $base . $n; $n++; }
                }
                $usedIds[] = $id;
                $name = trim((string) ($s['name'] ?? ''));
                $tree = array_key_exists('tree', $s) && $s['tree'] !== null ? (string) $s['tree'] : null;
                if ($tree !== null && !in_array($tree, $validTrees, true)) $tree = null;
                $sets[] = [
                    'id'    => $id,
                    'name'  => $name !== '' ? $name : '字辈表',
                    'tree'  => $tree,
                    'chars' => $chars,
                    'view'  => zp_zibei_view($s['view'] ?? [], $settings['zibei_view'] ?? []),
                ];
            }
            $settings['zibei_sets'] = $sets;
            $def = preg_replace('/[^\w\-]/', '', (string) ($in['zibei_default'] ?? ''));
            $defSet = null;
            foreach ($sets as $s) {
                if ($s['id'] === $def) { $defSet = $s; break; }
            }
            if (!$defSet && $sets) $defSet = $sets[0];
            $settings['zibei_default'] = $defSet ? $defSet['id'] : '';
            $settings['zi_bei'] = $defSet ? $defSet['chars'] : [];
        }
        if (isset($in['layout']) && in_array($in['layout'], ['horizontal', 'vertical', 'custom'], true)) {
            if ($in['layout'] === 'custom') {
                $settings['layout_mode'] = 'custom';     // 位置以画布编辑器保存的为准
            } else {
                $settings['layout'] = $in['layout'];
                $settings['layout_mode'] = 'auto';
            }
        }
        if (isset($in['lines']) && is_array($in['lines'])) {
            foreach (['parent', 'marriage', 'self'] as $k) {
                if (isset($in['lines'][$k])) {
                    $settings['lines'][$k] = zp_clean_color($in['lines'][$k], $settings['lines'][$k] ?? '#cfd3d8');
                }
            }
        }
        // 自定义关系线：名称 + 颜色 + 语义（parent / marriage / 自定义）
        if (isset($in['line_types']) && is_array($in['line_types'])) {
            $clean = [];
            foreach ($in['line_types'] as $i => $t) {
                if (!is_array($t)) continue;
                $label = trim((string) ($t['label'] ?? ''));
                if ($label === '') continue;
                $kind = (string) ($t['kind'] ?? '');
                if (!in_array($kind, ['parent', 'marriage'], true)) $kind = '';
                $id = preg_replace('/[^\w\-]/', '', (string) ($t['id'] ?? ''));
                if ($id === '') $id = 'lt' . ($i + 1);
                $clean[] = [
                    'id'    => $id,
                    'label' => mb_substr($label, 0, 24),
                    'color' => zp_clean_color($t['color'] ?? '', '#cfd3d8'),
                    'kind'  => $kind,
                ];
            }
            if ($clean) {
                // 规范化：基础两条必留
                $settings['line_types'] = zp_line_types(['line_types' => $clean]);
                foreach ($settings['line_types'] as $t) {
                    if ($t['kind'] === 'parent')   $settings['lines']['parent']   = $t['color'];
                    if ($t['kind'] === 'marriage') $settings['lines']['marriage'] = $t['color'];
                }
            }
        }
        if (isset($in['startup']) && is_array($in['startup'])) {
            foreach (['enabled', 'mode', 'brand1', 'brand2', 'brand3', 'org'] as $k) {
                if (isset($in['startup'][$k])) {
                    $settings['startup'][$k] = $in['startup'][$k];
                }
            }
        }
        if (isset($in['theme'])) {
            $settings['theme'] = $in['theme'];
        }
        if (isset($in['gifts_public'])) {
            $settings['gifts_public'] = !empty($in['gifts_public']);
        }
        if (isset($in['register_enabled'])) {
            $settings['register_enabled'] = !empty($in['register_enabled']);
        }
        // 前台内置菜单顺序
        if (isset($in['nav_order']) && is_array($in['nav_order'])) {
            $valid = array_keys(zp_nav_items());
            $order = [];
            foreach ($in['nav_order'] as $k) {
                $k = (string) $k;
                if (in_array($k, $valid, true) && !in_array($k, $order, true)) $order[] = $k;
            }
            $settings['nav_order'] = $order;
        }
        // 前台「族史」页（Markdown）
        if (isset($in['chronicle']) && is_array($in['chronicle'])) {
            $ch = $in['chronicle'];
            $title = trim((string) ($ch['title'] ?? ''));
            $settings['chronicle'] = [
                'title'   => $title !== '' ? $title : '族史',
                'content' => (string) ($ch['content'] ?? ''),
                'updated' => date('Y-m-d H:i:s'),
            ];
        }
        // 前台「字辈」页显示方式
        if (isset($in['zibei_view']) && is_array($in['zibei_view'])) {
            $v = $in['zibei_view'];
            $settings['zibei_view'] = [
                'size'      => in_array(($v['size'] ?? ''), ['sm', 'md', 'lg', 'xl'], true) ? $v['size'] : 'lg',
                'font'      => in_array(($v['font'] ?? ''), ['serif', 'kai', 'sans'], true) ? $v['font'] : 'serif',
                'direction' => (($v['direction'] ?? '') === 'vertical') ? 'vertical' : 'horizontal',
                'cols'      => max(1, min(20, (int) ($v['cols'] ?? 5))),
            ];
        }
        // 多族谱图：名称 + URL 标识（slug），数据按 tree_id 分开
        if (isset($in['trees']) && is_array($in['trees'])) {
            $trees = [];
            $usedSlug = [];
            foreach ($in['trees'] as $i => $t) {
                if (!is_array($t)) continue;
                $name = trim((string) ($t['name'] ?? ''));
                if ($name === '') continue;
                $id = preg_replace('/[^\w\-]/', '', (string) ($t['id'] ?? ''));
                if ($id === '') $id = 'tr' . ($i + 1);
                $slug = preg_replace('/[^\w\-]/', '', (string) ($t['slug'] ?? ''));
                $isMain = ($id === 'main');
                if ($slug === '' && !$isMain) $slug = $id;
                // 主谱只能有一个（slug 为空）
                if ($isMain) {
                    if (isset($usedSlug[''])) continue;
                    $slug = '';
                }
                // 保证 slug 唯一
                $base = $slug; $n = 2;
                while (isset($usedSlug[$slug])) { $slug = $base . $n; $n++; }
                $usedSlug[$slug] = true;
                $trees[] = [
                    'id'      => $id,
                    'name'    => mb_substr($name, 0, 40),
                    'slug'    => mb_substr($slug, 0, 40),
                    'enabled' => !empty($t['enabled']),
                ];
            }
            $settings['trees'] = $trees;
        }
        // 多套族史：每套可绑定一个家族（tree 为空串 = 主谱，null = 通用）
        if (isset($in['chronicle_sets']) && is_array($in['chronicle_sets'])) {
            $chSets = [];
            $validSlugs = array_column(zp_trees($settings), 'slug');
            foreach ($in['chronicle_sets'] as $i => $s) {
                if (!is_array($s)) continue;
                $id = preg_replace('/[^\w\-]/', '', (string) ($s['id'] ?? ''));
                if ($id === '') $id = 'ch' . ($i + 1);
                $tree = array_key_exists('tree', $s) ? (string) $s['tree'] : '__none';
                if ($tree === '__none' || $tree === 'null') {
                    $tree = null;
                } elseif ($tree === '') {
                    $tree = '';
                } elseif (!in_array($tree, $validSlugs, true)) {
                    $tree = null;
                }
                $title = trim((string) ($s['title'] ?? ''));
                $chSets[] = [
                    'id'      => $id,
                    'title'   => $title !== '' ? mb_substr($title, 0, 60) : '族史',
                    'tree'    => $tree,
                    'content' => (string) ($s['content'] ?? ''),
                    'updated' => date('Y-m-d H:i:s'),
                ];
            }
            $settings['chronicle_sets'] = $chSets;
            if ($chSets) {
                $settings['chronicle'] = [
                    'title'   => $chSets[0]['title'],
                    'content' => $chSets[0]['content'],
                    'updated' => $chSets[0]['updated'],
                ];
            } else {
                // 全部删除时同步清空旧字段，避免旧数据又被当成一套族史显示
                $settings['chronicle'] = ['title' => '族史', 'content' => '', 'updated' => ''];
            }
        }
        // 自定义前台菜单：名称、链接、打开方式
        if (isset($in['menus']) && is_array($in['menus'])) {
            $menus = [];
            foreach ($in['menus'] as $i => $m) {
                if (!is_array($m)) continue;
                $label = trim((string) ($m['label'] ?? ''));
                $url   = trim((string) ($m['url'] ?? ''));
                if ($label === '' || $url === '') continue;
                $url = preg_replace('/[\x00-\x1F\x7F]/', '', strip_tags($url));
                if (preg_match('#^\s*(javascript|data|vbscript):#i', $url)) continue;
                $id = preg_replace('/[^\w\-]/', '', (string) ($m['id'] ?? ''));
                if ($id === '') $id = 'mn' . ($i + 1);
                $menus[] = [
                    'id'     => $id,
                    'label'  => mb_substr($label, 0, 20),
                    'url'    => mb_substr($url, 0, 300),
                    'target' => (($m['target'] ?? '') === '_blank') ? '_blank' : '_self',
                ];
            }
            $settings['menus'] = $menus;
        }
        if (isset($in['nav_hidden']) && is_array($in['nav_hidden'])) {
            $known = ['tree', 'quotes', 'album', 'history', 'land', 'grave', 'gifts', 'submit'];
            $settings['nav_hidden'] = array_values(array_intersect($known, array_map('strval', $in['nav_hidden'])));
        }
        zp_save_json(SETTINGS_FILE, $settings);
        zp_json(['ok' => true]);
        break;

    /* ============ 用户管理（管理员） ============ */
    case 'save_user':
        require_post();
        require_admin();
        $in = zp_input();
        $users = zp_load_json(USERS_FILE, []);
        $id = $in['id'] ?? '';
        $username = trim($in['username'] ?? '');
        if ($username === '') zp_json(['ok' => false, 'msg' => '用户名不能为空'], 400);
        // 重名检查（排除自身）
        foreach ($users as $u) {
            if ($u['username'] === $username && $u['id'] !== $id) {
                zp_json(['ok' => false, 'msg' => '用户名已存在'], 400);
            }
        }
        $role = ($in['role'] ?? 'member') === 'admin' ? 'admin' : 'member';
        $member_id = !empty($in['member_id']) ? $in['member_id'] : null;
        $password = $in['password'] ?? '';

        if ($id === '' || zp_member_by_id_user($users, $id) === null) {
            if (strlen($password) < 6) zp_json(['ok' => false, 'msg' => '新增用户密码至少 6 位'], 400);
            $id = zp_next_id($users, 'u');
            $users[] = [
                'id' => $id,
                'username' => $username,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'member_id' => $member_id,
                'created' => date('Y-m-d H:i:s'),
            ];
        } else {
            foreach ($users as &$u) {
                if ($u['id'] === $id) {
                    $u['username'] = $username;
                    $u['role'] = $role;
                    $u['member_id'] = $member_id;
                    if ($password !== '') {
                        if (strlen($password) < 6) { zp_json(['ok' => false, 'msg' => '密码至少 6 位'], 400); }
                        $u['password'] = password_hash($password, PASSWORD_DEFAULT);
                    }
                    break;
                }
            }
            unset($u);
        }
        zp_save_json(USERS_FILE, $users);
        zp_json(['ok' => true, 'id' => $id]);
        break;

    case 'delete_user':
        require_post();
        require_admin();
        $in = zp_input();
        $id = $in['id'] ?? '';
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $users = zp_load_json(USERS_FILE, []);
        // 不允许删除最后一个管理员
        $admins = array_filter($users, fn($u) => ($u['role'] ?? '') === 'admin');
        if (count($admins) <= 1) {
            $target = null;
            foreach ($users as $u) { if ($u['id'] === $id) $target = $u; }
            if ($target && ($target['role'] ?? '') === 'admin') {
                zp_json(['ok' => false, 'msg' => '至少保留一个管理员'], 400);
            }
        }
        $users = array_values(array_filter($users, fn($u) => $u['id'] !== $id));
        zp_save_json(USERS_FILE, $users);
        zp_json(['ok' => true]);
        break;

    /* ============ 语录：列表 / 保存 / 删除（管理员） ============ */
    case 'list_quotes':
        require_admin();
        zp_json(['ok' => true, 'quotes' => zp_load_json(QUOTES_FILE, [])]);
        break;

    case 'save_quote':
        require_post();
        require_admin();
        $in = zp_input();
        $text = trim($in['text'] ?? '');
        if ($text === '') zp_json(['ok' => false, 'msg' => '语录内容不能为空'], 400);

        $quotes  = zp_load_json(QUOTES_FILE, []);
        $members = zp_load_json(MEMBERS_FILE, []);
        $settingsNow = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $id = trim($in['id'] ?? '');
        $isNew = ($id === '' || zp_find_row($quotes, $id) === null);

        $member_id = !empty($in['member_id']) ? $in['member_id'] : null;
        if ($member_id && !zp_member_by_id($members, $member_id)) $member_id = null;

        $row = [
            'tree_id'   => zp_tree_slug($settingsNow, $in['tree_id'] ?? ''),
            'member_id' => $member_id,
            'speaker'   => trim($in['speaker'] ?? ''),
            'relation'  => trim($in['relation'] ?? ''),
            'text'      => $text,
            'context'   => trim($in['context'] ?? ''),
            'year'      => trim($in['year'] ?? ''),
        ];

        if ($isNew) {
            $row = ['id' => zp_next_id($quotes, 'q')] + $row;
            $row['created'] = date('Y-m-d H:i:s');
            $quotes[] = $row;
        } else {
            $row = ['id' => $id] + $row;
            foreach ($quotes as &$q) {
                if ($q['id'] === $id) {
                    $row['created'] = $q['created'] ?? date('Y-m-d H:i:s');
                    $q = $row;
                    break;
                }
            }
            unset($q);
        }
        zp_save_json(QUOTES_FILE, $quotes);
        zp_json(['ok' => true, 'id' => $row['id']]);
        break;

    case 'delete_quote':
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim($in['id'] ?? '');
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $quotes = array_values(array_filter(zp_load_json(QUOTES_FILE, []), fn($q) => ($q['id'] ?? '') !== $id));
        zp_save_json(QUOTES_FILE, $quotes);
        zp_json(['ok' => true]);
        break;

    /* ============ 家族历史：列表 / 保存 / 删除（管理员） ============ */
    case 'list_events':
        require_admin();
        // 与前台一致：最新的排在最上面
        zp_json(['ok' => true, 'events' => zp_sort_by_date(zp_load_json(EVENTS_FILE, []), 'date', true)]);
        break;

    case 'save_event':
        require_post();
        require_admin();
        $in = zp_input();
        $title = trim($in['title'] ?? '');
        if ($title === '') zp_json(['ok' => false, 'msg' => '事件标题不能为空'], 400);

        $events  = zp_load_json(EVENTS_FILE, []);
        $members = zp_load_json(MEMBERS_FILE, []);
        $settingsNow = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $id = trim($in['id'] ?? '');
        $isNew = ($id === '' || zp_find_row($events, $id) === null);

        $ids = [];
        if (isset($in['member_ids']) && is_array($in['member_ids'])) {
            foreach ($in['member_ids'] as $mid) {
                if ($mid !== '' && zp_member_by_id($members, $mid) && !in_array($mid, $ids, true)) $ids[] = $mid;
            }
        }

        $row = [
            'tree_id'    => zp_tree_slug($settingsNow, $in['tree_id'] ?? ''),
            'date'       => trim($in['date'] ?? ''),
            'title'      => $title,
            'text'       => trim($in['text'] ?? ''),
            'category'   => trim($in['category'] ?? ''),
            'member_ids' => $ids,
        ];

        if ($isNew) {
            $row = ['id' => zp_next_id($events, 'e')] + $row;
            $row['created'] = date('Y-m-d H:i:s');
            $events[] = $row;
        } else {
            $row = ['id' => $id] + $row;
            foreach ($events as &$ev) {
                if ($ev['id'] === $id) {
                    $row['created'] = $ev['created'] ?? date('Y-m-d H:i:s');
                    $ev = $row;
                    break;
                }
            }
            unset($ev);
        }
        zp_save_json(EVENTS_FILE, $events);
        zp_json(['ok' => true, 'id' => $row['id']]);
        break;

    case 'delete_event':
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim($in['id'] ?? '');
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $events = array_values(array_filter(zp_load_json(EVENTS_FILE, []), fn($e) => ($e['id'] ?? '') !== $id));
        zp_save_json(EVENTS_FILE, $events);
        zp_json(['ok' => true]);
        break;

    /* ============ 家族相册：列表 / 保存 / 删除（管理员） ============ */
    case 'list_photos':
        require_admin();
        zp_json(['ok' => true, 'photos' => zp_load_json(PHOTOS_FILE, [])]);
        break;

    case 'save_photo':
        require_post();
        require_admin();
        $in = zp_input();
        $url = zp_clean_url($in['url'] ?? '');
        if ($url === '') zp_json(['ok' => false, 'msg' => '请填写有效的图片链接（http/https 开头）'], 400);

        $photos  = zp_load_json(PHOTOS_FILE, []);
        $members = zp_load_json(MEMBERS_FILE, []);
        $settingsNow = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $id = trim($in['id'] ?? '');
        $isNew = ($id === '' || zp_find_row($photos, $id) === null);

        $ids = [];
        if (isset($in['member_ids']) && is_array($in['member_ids'])) {
            foreach ($in['member_ids'] as $mid) {
                if ($mid !== '' && zp_member_by_id($members, $mid) && !in_array($mid, $ids, true)) $ids[] = $mid;
            }
        }

        $row = [
            'tree_id'    => zp_tree_slug($settingsNow, $in['tree_id'] ?? ''),
            'url'        => $url,
            'title'      => trim($in['title'] ?? ''),
            'date'       => trim($in['date'] ?? ''),
            'place'      => trim($in['place'] ?? ''),
            'note'       => trim($in['note'] ?? ''),
            'member_ids' => $ids,
        ];

        if ($isNew) {
            $row = ['id' => zp_next_id($photos, 'p')] + $row;
            $row['created'] = date('Y-m-d H:i:s');
            $photos[] = $row;
        } else {
            $row = ['id' => $id] + $row;
            foreach ($photos as &$ph) {
                if ($ph['id'] === $id) {
                    $row['created'] = $ph['created'] ?? date('Y-m-d H:i:s');
                    $ph = $row;
                    break;
                }
            }
            unset($ph);
        }
        zp_save_json(PHOTOS_FILE, $photos);
        zp_json(['ok' => true, 'id' => $row['id']]);
        break;

    case 'delete_photo':
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim($in['id'] ?? '');
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $photos = array_values(array_filter(zp_load_json(PHOTOS_FILE, []), fn($p) => ($p['id'] ?? '') !== $id));
        zp_save_json(PHOTOS_FILE, $photos);
        zp_json(['ok' => true]);
        break;

    /* ============ 续谱收集表：外部提交 / 管理员审核 ============ */
    case 'submit_change':
        require_post();
        $in = zp_input();
        // 蜜罐：正常用户看不见这个字段，填了基本都是机器人
        if (trim((string) ($in['website'] ?? '')) !== '') {
            zp_json(['ok' => true, 'msg' => '已提交，等待管理员审核']);
        }
        $r = zp_sub_add($in);
        zp_json($r, $r['ok'] ? 200 : 400);
        break;

    case 'list_submissions':
        require_admin();
        $rows = zp_subs_load();
        usort($rows, fn($a, $b) => strcmp((string) ($b['submitted'] ?? ''), (string) ($a['submitted'] ?? '')));
        zp_json(['ok' => true, 'submissions' => $rows, 'pending' => zp_subs_pending_count($rows)]);
        break;

    case 'review_submission':
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim((string) ($in['id'] ?? ''));
        $act = (string) ($in['action'] ?? '');
        $note = trim((string) ($in['note'] ?? ''));
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少申请编号'], 400);
        if ($act === 'approve') {
            $r = zp_sub_approve($id, $cur['username'] ?? 'admin', $note);
        } elseif ($act === 'reject') {
            $r = zp_sub_reject($id, $cur['username'] ?? 'admin', $note);
        } else {
            $r = ['ok' => false, 'msg' => '未知操作'];
        }
        zp_json($r, $r['ok'] ? 200 : 400);
        break;

    /* ============ 土地：列表 / 保存 / 删除（管理员） ============ */
    case 'list_lands':
        require_admin();
        $lands = zp_load_json(LANDS_FILE, []);
        foreach ($lands as &$ld) {
            if (!empty($ld['history']) && is_array($ld['history'])) {
                $ld['history'] = zp_sort_by_date($ld['history'], 'date', true);
            }
        }
        unset($ld);
        zp_json(['ok' => true, 'lands' => $lands]);
        break;

    case 'save_land':
        require_post();
        require_admin();
        $in = zp_input();
        $name = trim($in['name'] ?? '');
        if ($name === '') zp_json(['ok' => false, 'msg' => '地块名称不能为空'], 400);

        $lands   = zp_load_json(LANDS_FILE, []);
        $members = zp_load_json(MEMBERS_FILE, []);
        $settingsNow = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $id = trim($in['id'] ?? '');
        $isNew = ($id === '' || zp_find_row($lands, $id) === null);

        // 流转历史：只留有内容的分支，重新编号
        $hist = [];
        $hi = 0;
        foreach ((array) ($in['history'] ?? []) as $h) {
            if (!is_array($h)) continue;
            $date = trim((string) ($h['date'] ?? ''));
            $event = trim((string) ($h['event'] ?? ''));
            $note = trim((string) ($h['note'] ?? ''));
            $to = zp_member_ids($h['to_ids'] ?? [], $members);
            if ($date === '' && $event === '' && $note === '' && !$to) continue;
            $hist[] = ['id' => 'h' . (++$hi), 'date' => $date, 'event' => $event, 'to_ids' => $to, 'note' => $note];
        }
        // 存的时候就按时间倒序（最近一次变更在最前），前台/后台读出来顺序一致
        $hist = zp_sort_by_date($hist, 'date', true);

        $status = trim((string) ($in['status'] ?? '在册'));
        if (!in_array($status, zp_land_status(), true)) $status = '在册';

        $row = [
            'tree_id'   => zp_tree_slug($settingsNow, $in['tree_id'] ?? ''),
            'name'      => $name,
            'area'      => trim((string) ($in['area'] ?? '')),
            'unit'      => (trim((string) ($in['unit'] ?? '')) ?: '亩'),
            'location'  => trim((string) ($in['location'] ?? '')),
            'lat'       => zp_coord($in['lat'] ?? null, -90, 90),
            'lng'       => zp_coord($in['lng'] ?? null, -180, 180),
            'owner_ids' => zp_member_ids($in['owner_ids'] ?? [], $members),
            'status'    => $status,
            'note'      => trim((string) ($in['note'] ?? '')),
            'photos'    => zp_clean_photos($in['photos'] ?? []),
            'history'   => $hist,
        ];

        if ($isNew) {
            $row = ['id' => zp_next_id($lands, 'ld')] + $row;
            $row['created'] = date('Y-m-d H:i:s');
            $lands[] = $row;
        } else {
            $row = ['id' => $id] + $row;
            foreach ($lands as &$ld) {
                if ($ld['id'] === $id) {
                    $row['created'] = $ld['created'] ?? date('Y-m-d H:i:s');
                    $ld = $row;
                    break;
                }
            }
            unset($ld);
        }
        zp_save_json(LANDS_FILE, $lands);
        zp_json(['ok' => true, 'id' => $row['id']]);
        break;

    case 'delete_land':
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim($in['id'] ?? '');
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $lands = array_values(array_filter(zp_load_json(LANDS_FILE, []), fn($x) => ($x['id'] ?? '') !== $id));
        zp_save_json(LANDS_FILE, $lands);
        zp_json(['ok' => true]);
        break;

    /* ============ 坟墓：列表 / 保存 / 删除（管理员） ============ */
    case 'list_graves':
        require_admin();
        zp_json(['ok' => true, 'graves' => zp_load_json(GRAVES_FILE, [])]);
        break;

    case 'save_grave':
        require_post();
        require_admin();
        $in = zp_input();
        $members = zp_load_json(MEMBERS_FILE, []);
        $mid = zp_member_ids($in['member_ids'] ?? [], $members);
        $name = trim($in['name'] ?? '');
        if ($name === '' && $mid) {
            foreach ($members as $m) { if ($m['id'] === $mid[0]) { $name = $m['name'] . '墓'; break; } }
        }
        if ($name === '') zp_json(['ok' => false, 'msg' => '请填写墓名，或选择安葬的家人'], 400);

        $graves = zp_load_json(GRAVES_FILE, []);
        $settingsNow = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $id = trim($in['id'] ?? '');
        $isNew = ($id === '' || zp_find_row($graves, $id) === null);

        $type = trim((string) ($in['type'] ?? '土坟'));
        if (!in_array($type, zp_grave_types(), true)) $type = '土坟';

        $row = [
            'tree_id'    => zp_tree_slug($settingsNow, $in['tree_id'] ?? ''),
            'name'       => $name,
            'member_ids' => $mid,
            'place'      => trim((string) ($in['place'] ?? '')),
            'address'    => trim((string) ($in['address'] ?? '')),
            'lat'        => zp_coord($in['lat'] ?? null, -90, 90),
            'lng'        => zp_coord($in['lng'] ?? null, -180, 180),
            'facing'     => trim((string) ($in['facing'] ?? '')),
            'type'       => $type,
            'date'       => trim((string) ($in['date'] ?? '')),
            'visited'    => trim((string) ($in['visited'] ?? '')),
            'note'       => trim((string) ($in['note'] ?? '')),
            'photos'     => zp_clean_photos($in['photos'] ?? []),
        ];

        if ($isNew) {
            $row = ['id' => zp_next_id($graves, 'gv')] + $row;
            $row['created'] = date('Y-m-d H:i:s');
            $graves[] = $row;
        } else {
            $row = ['id' => $id] + $row;
            foreach ($graves as &$gv) {
                if ($gv['id'] === $id) {
                    $row['created'] = $gv['created'] ?? date('Y-m-d H:i:s');
                    $gv = $row;
                    break;
                }
            }
            unset($gv);
        }
        zp_save_json(GRAVES_FILE, $graves);
        zp_json(['ok' => true, 'id' => $row['id']]);
        break;

    case 'delete_grave':
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim($in['id'] ?? '');
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $graves = array_values(array_filter(zp_load_json(GRAVES_FILE, []), fn($x) => ($x['id'] ?? '') !== $id));
        zp_save_json(GRAVES_FILE, $graves);
        zp_json(['ok' => true]);
        break;

    /* ============ 礼尚往来：礼簿与随礼记录 ============ */
    case 'list_gifts': {
        $settings = zp_load_json(SETTINGS_FILE, zp_default_settings());
        if (!zp_gifts_viewable($settings)) zp_json(['ok' => false, 'msg' => '需要管理员权限'], 403);
        zp_json(['ok' => true, 'gifts' => zp_gifts_load()]);
        break;
    }

    case 'save_gift_book': {
        require_post();
        require_admin();
        $in = zp_input();
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') zp_json(['ok' => false, 'msg' => '礼簿名称不能为空'], 400);
        $type = ($in['type'] ?? 'in') === 'out' ? 'out' : 'in';
        $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 120);
        $settingsNow = zp_load_json(SETTINGS_FILE, zp_default_settings());
        $tree_id = zp_tree_slug($settingsNow, $in['tree_id'] ?? '');

        $d = zp_gifts_load();
        $id = trim((string) ($in['id'] ?? ''));
        $isNew = ($id === '' || zp_gifts_book($d, $id) === null);
        if ($isNew) {
            $id = zp_next_id($d['books'], 'gb');
            $d['books'][] = [
                'id' => $id, 'name' => mb_substr($name, 0, 40), 'type' => $type,
                'tree_id' => $tree_id, 'note' => $note, 'created' => date('Y-m-d H:i:s'),
            ];
        } else {
            foreach ($d['books'] as &$b) {
                if ($b['id'] === $id) {
                    $b['name'] = mb_substr($name, 0, 40);
                    $b['type'] = $type;
                    $b['tree_id'] = $tree_id;
                    $b['note'] = $note;
                    break;
                }
            }
            unset($b);
        }
        zp_save_json(GIFTS_FILE, $d);
        zp_json(['ok' => true, 'id' => $id]);
        break;
    }

    case 'delete_gift_book': {
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim((string) ($in['id'] ?? ''));
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $d = zp_gifts_load();
        $d['books'] = array_values(array_filter($d['books'], fn($b) => ($b['id'] ?? '') !== $id));
        $d['entries'] = array_values(array_filter($d['entries'], fn($e) => ($e['book_id'] ?? '') !== $id));
        zp_save_json(GIFTS_FILE, $d);
        zp_json(['ok' => true]);
        break;
    }

    case 'save_gift_entry': {
        require_post();
        require_admin();
        $in = zp_input();
        $d = zp_gifts_load();
        $bookId = trim((string) ($in['book_id'] ?? ''));
        if (!zp_gifts_book($d, $bookId)) zp_json(['ok' => false, 'msg' => '请选择礼簿'], 400);
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') zp_json(['ok' => false, 'msg' => '请填写来礼人姓名'], 400);

        $row = [
            'book_id' => $bookId,
            'name'    => mb_substr($name, 0, 40),
            'gift'    => mb_substr(trim((string) ($in['gift'] ?? '')), 0, 80),
            'address' => mb_substr(trim((string) ($in['address'] ?? '')), 0, 120),
            'note'    => mb_substr(trim((string) ($in['note'] ?? '')), 0, 160),
            'date'    => mb_substr(trim((string) ($in['date'] ?? '')), 0, 20),
        ];
        $id = trim((string) ($in['id'] ?? ''));
        $found = false;
        foreach ($d['entries'] as &$e) {
            if ($e['id'] === $id) {
                $row['id'] = $id;
                $e = $row;
                $found = true;
                break;
            }
        }
        unset($e);
        if (!$found) {
            $row = ['id' => zp_next_id($d['entries'], 'ge')] + $row;
            $row['created'] = date('Y-m-d H:i:s');
            $d['entries'][] = $row;
        }
        zp_save_json(GIFTS_FILE, $d);
        zp_json(['ok' => true, 'id' => $row['id']]);
        break;
    }

    case 'delete_gift_entry': {
        require_post();
        require_admin();
        $in = zp_input();
        $id = trim((string) ($in['id'] ?? ''));
        if ($id === '') zp_json(['ok' => false, 'msg' => '缺少 id'], 400);
        $d = zp_gifts_load();
        $d['entries'] = array_values(array_filter($d['entries'], fn($e) => ($e['id'] ?? '') !== $id));
        zp_save_json(GIFTS_FILE, $d);
        zp_json(['ok' => true]);
        break;
    }

    /* ============ 本地上传图片（管理员，仅图片） ============ */
    case 'upload_image':
        require_post();
        require_admin();
        $f = $_FILES['file'] ?? null;
        if (!$f || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            zp_json(['ok' => false, 'msg' => '没有收到文件，或上传中断'], 400);
        }
        if ((int) $f['size'] > UPLOAD_MAX_BYTES) {
            zp_json(['ok' => false, 'msg' => '图片超过 ' . round(UPLOAD_MAX_BYTES / 1048576) . 'MB，请压缩后再传'], 400);
        }
        $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif'];
        $mime = '';
        if (class_exists('finfo')) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $fi->file($f['tmp_name']);
        }
        if (!isset($map[$mime])) {
            // finfo 不可用时退回扩展名判断
            $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
            $byExt = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'avif' => 'image/avif'];
            if (isset($byExt[$ext])) { $mime = $byExt[$ext]; }
        }
        if (!isset($map[$mime])) zp_json(['ok' => false, 'msg' => '只支持 jpg / png / webp / gif / avif'], 400);

        $sub = date('Ym');
        $dir = UPLOAD_DIR . '/' . $sub;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            zp_json(['ok' => false, 'msg' => '上传目录不可写（uploads/）'], 500);
        }
        $fname = date('d') . '-' . bin2hex(random_bytes(8)) . '.' . $map[$mime];
        if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) {
            zp_json(['ok' => false, 'msg' => '保存失败，请检查 uploads/ 权限'], 500);
        }
        @chmod($dir . '/' . $fname, 0644);
        zp_json(['ok' => true, 'url' => 'uploads/' . $sub . '/' . $fname]);
        break;

    /* ============ 画布编辑器：整体保存树（含位置与关系） ============ */
    case 'save_tree':
        require_post();
        require_admin();
        $in = zp_input();
        $tree = preg_replace('/[^\w\-]/', '', (string) ($in['tree'] ?? ''));
        $savedSettings = zp_load_json(SETTINGS_FILE, zp_default_settings());
        if ($tree !== '' && !in_array($tree, array_column(zp_trees($savedSettings), 'slug'), true)) {
            zp_json(['ok' => false, 'msg' => '族谱不存在'], 400);
        }
        $incoming = isset($in['members']) && is_array($in['members']) ? $in['members'] : [];
        $byId = [];
        foreach ($incoming as $m) {
            if (empty($m['id']) || empty($m['name'])) {
                zp_json(['ok' => false, 'msg' => '存在缺少 id 或姓名的成员'], 400);
            }
            $byId[$m['id']] = $m;
        }
        // 防环：父/母不能是自己或自己的后代
        foreach ($incoming as $m) {
            foreach (['father_id', 'mother_id'] as $pk) {
                $pid = $m[$pk] ?? null;
                if ($pid && ($pid === $m['id'] || zp_is_ancestor($incoming, $m['id'], $pid))) {
                    zp_json(['ok' => false, 'msg' => '存在循环亲属关系（' . ($m['name'] ?? $m['id']) . '）'], 400);
                }
            }
        }
        // 配偶关系互惠（仅保留互相指向的）
        foreach ($incoming as &$m) {
            $m['spouse_ids'] = isset($m['spouse_ids']) && is_array($m['spouse_ids'])
                ? array_values(array_unique(array_filter($m['spouse_ids'], fn($x) => $x !== '' && isset($byId[$x]))))
                : [];
        }
        unset($m);
        foreach ($incoming as $m) {
            foreach ($m['spouse_ids'] as $sid) {
                $sp2 = $byId[$sid]['spouse_ids'] ?? [];
                if (!in_array($m['id'], $sp2, true)) { $byId[$sid]['spouse_ids'][] = $m['id']; }
            }
        }
        // 规整字段并保留坐标 pos（无坐标时不写，保持数据干净）
        $out = [];
        foreach ($incoming as $m) {
            $row = [
                'id'         => $m['id'],
                'name'       => $m['name'],
                'tree_id'    => $tree,
                'zi_bei'     => trim($m['zi_bei'] ?? ''),
                'gender'     => ($m['gender'] ?? 'male') === 'female' ? 'female' : 'male',
                'birth'      => trim($m['birth'] ?? ''),
                'death'      => trim($m['death'] ?? '') ?: null,
                'bio'        => trim($m['bio'] ?? ''),
                'note'       => mb_substr(trim((string) ($m['note'] ?? '')), 0, 200),
                'dead'       => !empty($m['dead']),
                'avatar'     => zp_clean_url($m['avatar'] ?? ''),
                'link_type'  => preg_replace('/[^\w\-]/', '', (string) ($m['link_type'] ?? '')),
                'father_id'  => (!empty($m['father_id']) && isset($byId[$m['father_id']])) ? $m['father_id'] : null,
                'mother_id'  => (!empty($m['mother_id']) && isset($byId[$m['mother_id']])) ? $m['mother_id'] : null,
                'spouse_ids' => $m['spouse_ids'],
                'order'      => (int) ($m['order'] ?? 1),
            ];
            if (isset($m['pos']) && is_array($m['pos']) && is_numeric($m['pos']['x'] ?? null) && is_numeric($m['pos']['y'] ?? null)) {
                $row['pos'] = ['x' => (float) $m['pos']['x'], 'y' => (float) $m['pos']['y']];
            }
            $out[] = $row;
        }
        // 合并保存：只替换当前族谱图的成员，其他族谱原样保留
        $existing = zp_load_json(MEMBERS_FILE, []);
        $kept = [];
        foreach ($existing as $m) {
            if ((string) ($m['tree_id'] ?? '') !== $tree) $kept[] = $m;
        }
        zp_save_json(MEMBERS_FILE, array_merge($kept, $out));

        // 连线样式（颜色 / 箭头）+ 自定义线 + 排列方式（编辑器与前台共用）
        $settings = $savedSettings;

        // 老字段 edge_arrows：仍然收，兼容老版本编辑器
        if (isset($in['arrows']) && is_array($in['arrows'])) {
            $clean = [];
            foreach ($in['arrows'] as $k => $v) {
                if (!is_string($k)) continue;
                if (!preg_match('/^(parent|marriage):[\w\-|>]+$/', $k)) continue;
                if (!in_array($v, ['to', 'back'], true)) continue;
                $clean[$k] = $v;
            }
            $settings['edge_arrows'] = $clean ?: new stdClass();
        }

        // 新字段 edge_styles：{ 'parent:m1>m2': {c:'#e5484d', a:'to'} }
        if (isset($in['styles']) && is_array($in['styles'])) {
            $styles = [];
            foreach ($in['styles'] as $k => $v) {
                if (!is_string($k) || !is_array($v)) continue;
                if (!preg_match('/^(parent|marriage|free):[\w\-|>]+$/', $k)) continue;
                $row = [];
                $c = strtolower(trim((string) ($v['c'] ?? '')));
                if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $c)) $row['c'] = $c;
                $a = (string) ($v['a'] ?? '');
                if (in_array($a, ['to', 'back'], true)) $row['a'] = $a;
                $d = (string) ($v['d'] ?? '');
                if (in_array($d, ['dash', 'solid'], true)) $row['d'] = $d;
                if ($row) $styles[$k] = $row;
            }
            $settings['edge_styles'] = $styles ?: new stdClass();
        }

        // 自定义线：只画线，不写入亲属关系
        if (isset($in['free_edges']) && is_array($in['free_edges'])) {
            $frees = [];
            $seen = [];
            foreach ($in['free_edges'] as $f) {
                if (!is_array($f)) continue;
                $fid = preg_replace('/[^\w\-]/', '', (string) ($f['id'] ?? ''));
                $a = (string) ($f['from'] ?? '');
                $b = (string) ($f['to'] ?? '');
                if ($fid === '' || $a === '' || $b === '' || $a === $b) continue;
                if (!isset($byId[$a]) || !isset($byId[$b])) continue;
                if (isset($seen[$fid])) continue;
                $seen[$fid] = true;
                $frees[] = [
                    'id'    => $fid,
                    'from'  => $a,
                    'to'    => $b,
                    'label' => mb_substr(trim((string) ($f['label'] ?? '')), 0, 20),
                ];
            }
            $settings['free_edges'] = $frees;
        }

        if (isset($in['layout']) && in_array($in['layout'], ['horizontal', 'vertical'], true)) {
            $settings['layout'] = $in['layout'];
        }
        if (isset($in['layout_mode']) && in_array($in['layout_mode'], ['auto', 'custom'], true)) {
            $settings['layout_mode'] = $in['layout_mode'];
        }
        zp_save_json(SETTINGS_FILE, $settings);
        zp_json(['ok' => true]);
        break;

    default:
        zp_json(['ok' => false, 'msg' => '未知操作'], 404);
}

function zp_member_by_id_user($users, $id) {
    foreach ($users as $u) {
        if ($u['id'] === $id) return $u;
    }
    return null;
}

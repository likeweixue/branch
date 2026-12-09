<?php
/**
 * 后台管理（需管理员登录）
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/storage.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/seed.php';
require_once __DIR__ . '/core/layout.php';
require_once __DIR__ . '/core/submissions.php';

zp_ensure_seed();

if (!zp_is_admin()) {
    header('Location: index.php');
    exit;
}
$cur = zp_current_user();
$members = zp_load_json(MEMBERS_FILE, []);
$settings = zp_load_json(SETTINGS_FILE, zp_default_settings());
$users_local = zp_load_json(USERS_FILE, []);
$quotes_local = zp_load_json(QUOTES_FILE, []);
$events_local = zp_sort_by_date(zp_load_json(EVENTS_FILE, []), 'date', true);
$photos_local = zp_load_json(PHOTOS_FILE, []);
$lands_local = zp_load_json(LANDS_FILE, []);
$graves_local = zp_load_json(GRAVES_FILE, []);
$line_types = zp_line_types($settings);
$subs_local = zp_subs_load();
$all_trees = zp_trees($settings);
$main_tree = zp_main_tree($settings);
$has_trees = count($all_trees) > 0;
$zp_admin = [
    'members' => $members, 'settings' => $settings, 'quotes' => $quotes_local, 'events' => $events_local,
    'photos' => $photos_local, 'lands' => $lands_local, 'graves' => $graves_local, 'line_types' => $line_types,
];

/* 服务端渲染辅助：取成员名 / 生成下拉选项（即便 JS 未加载也能显示数据） */
function zp_name($ms, $id) {
    if (!$id) return '—';
    foreach ($ms as $m) { if ($m['id'] === $id) return $m['name']; }
    return '—';
}
function zp_opt($ms, $sel, $withNone) {
    $h = $withNone ? '<option value="">（无）</option>' : '';
    foreach ($ms as $m) {
        $lab = htmlspecialchars($m['name']) . ($m['zi_bei'] ? '（' . htmlspecialchars($m['zi_bei']) . '）' : '');
        $h .= '<option value="' . $m['id'] . '"' . ($m['id'] === $sel ? ' selected' : '') . '>' . $lab . '</option>';
    }
    return $h;
}

/** 家族下拉：空值 = 主谱，其余为各族谱 slug */
function zp_tree_options($settings, $selected = '') {
    $main = zp_main_tree($settings);
    $label = $main ? $main['name'] : '主谱';
    $h = '<option value=""' . ($selected === '' ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
    foreach (zp_trees($settings) as $t) {
        if ($t['slug'] === '') continue;
        $h .= '<option value="' . htmlspecialchars($t['slug']) . '"'
            . ($selected === $t['slug'] ? ' selected' : '') . '>' . htmlspecialchars($t['name']) . '</option>';
    }
    return $h;
}

/** 族史 Markdown 编辑块（多套族史共用） */
function zp_ch_editor_html($content = '') {
    return '<div class="ch-editor">'
        . '<div class="ch-toolbar">'
        . '<button type="button" data-md="h2" title="二级标题">H2</button>'
        . '<button type="button" data-md="bold" title="粗体"><b>B</b></button>'
        . '<button type="button" data-md="italic" title="斜体"><i>I</i></button>'
        . '<button type="button" data-md="ul" title="无序列表">列表</button>'
        . '<button type="button" data-md="ol" title="有序列表">1.</button>'
        . '<button type="button" data-md="quote" title="引用">引用</button>'
        . '<button type="button" data-md="link" title="链接">链接</button>'
        . '<button type="button" data-md="hr" title="分隔线">分隔线</button>'
        . '<span class="ch-tool-sp"></span>'
        . '<button type="button" class="ch-mode on ch-edit-btn">编辑</button>'
        . '<button type="button" class="ch-mode ch-prev-btn">预览</button>'
        . '</div>'
        . '<div class="ch-editwrap">'
        . '<textarea class="ch-set-content" spellcheck="false" placeholder="## 小标题&#10;&#10;在这里写下家族的故事……">' . htmlspecialchars($content) . '</textarea>'
        . '<div class="ch-preview ch-doc" hidden></div>'
        . '</div></div>';
}

/** 截断文本（兼容未装 mbstring） */
function zp_trunc($s, $n = 46) {
    $s = trim((string) $s);
    if ($s === '') return '';
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($s, 'UTF-8') > $n ? mb_substr($s, 0, $n, 'UTF-8') . '…' : $s;
    }
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($chars) && count($chars) > $n) {
        return implode('', array_slice($chars, 0, $n)) . '…';
    }
    return $s;
}

/** 头像缩略图（有链接用图片，无链接用首字） */
function zp_ava_html($m, $cls = 'ad-thumb') {
    $url = zp_clean_url($m['avatar'] ?? '');
    $ini = zp_first_char($m['name'] ?? '?');
    if ($url !== '') {
        return '<span class="' . $cls . '"><img src="' . htmlspecialchars($url) . '" alt="" loading="lazy" referrerpolicy="no-referrer"></span>';
    }
    return '<span class="' . $cls . ' is-empty"><i>' . htmlspecialchars($ini) . '</i></span>';
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>宗谱 · 后台管理</title>
<link rel="stylesheet" href="<?= zp_asset('assets/css/splash.css') ?>">
<link rel="stylesheet" href="<?= zp_asset('assets/css/app.css') ?>">
<style>
  /* 胶囊按钮：去掉方框，统一圆角、阴影与按压反馈 */
  .zp-btn{border:0;border-radius:999px;height:22px;padding:0 10px;font-size:12px;line-height:22px;display:inline-flex;align-items:center;justify-content:center;gap:4px;text-decoration:none;background:rgba(10,10,10,.06);box-shadow:0 1px 2px rgba(20,15,10,.10);transition:background .16s,color .16s,transform .1s,box-shadow .16s;}
  .zp-top .zp-btn{height:22px;padding:0 9px;font-size:12px;line-height:22px;display:inline-flex;align-items:center;justify-content:center;}
  .zp-btn::before{display:none;}
  .zp-btn:hover{background:rgba(10,10,10,.1);color:var(--ink);box-shadow:0 2px 4px rgba(20,15,10,.14);}
  .zp-btn:active{transform:scale(.96);}
  .zp-btn.ghost{background:rgba(10,10,10,.06);color:var(--ink-soft);}
  .zp-btn.ghost:hover{background:rgba(10,10,10,.1);color:var(--ink);}
  .zp-btn.accent{background:var(--accent);color:#fff;}
  .zp-btn.accent:hover{background:#ef6c00;color:#fff;}
  .ad-wrap{max-width:1100px;margin:74px auto 40px;padding:0 20px;}
  .ad-nav{display:flex;gap:0;margin:0;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;background:var(--card);border:1px solid var(--hair);border-bottom:0;white-space:nowrap;scrollbar-width:thin;}
  .ad-nav button{border:0;border-right:1px solid var(--hair-soft);background:transparent;color:var(--ink-soft);font-family:var(--din);font-size:12.5px;letter-spacing:.02em;padding:11px 12px;border-radius:0;margin:0;flex:0 0 auto;cursor:pointer;}
  .ad-nav button:hover{background:var(--bg);}
  .ad-nav button.on{background:var(--bg);color:var(--accent);box-shadow:inset 0 -2px 0 var(--accent);}
  .ad-panel{display:none;background:var(--card);border:1px solid var(--hair);border-top:0;border-radius:0;padding:22px;box-shadow:0 8px 24px rgba(0,0,0,.05);overflow-x:auto;}
  .ad-panel.on{display:block;}
  .ad-panel h2{font-family:var(--din);font-size:17px;letter-spacing:.04em;margin:0 0 16px;}
  table.ad-t{width:100%;border-collapse:collapse;font-size:13px;}
  table.ad-t th,table.ad-t td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--hair-soft);}
  table.ad-t th{color:var(--muted);font-weight:600;font-family:var(--mono);font-size:10px;letter-spacing:.1em;}
  .ad-act{color:var(--accent);cursor:pointer;margin-right:10px;}
  .ad-act.del{color:#e5484d;}
  .ad-form{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:8px;background:var(--bg);padding:18px;border-radius:0;}
  .gift-book{display:flex;align-items:center;gap:12px;padding:10px 12px;border:1px solid var(--hair-soft);background:#fff;margin-bottom:8px;}
  .gift-book b{font-size:13px;}
  .gift-book .g-type{font-family:var(--mono);font-size:10px;padding:1px 7px;border:1px solid var(--hair);}
  .gift-book .g-type.in{color:#2f9e44;border-color:#b7e4c7;}
  .gift-book .g-type.out{color:#c92a2a;border-color:#ffc9c9;}
  .gift-book .g-n{margin-left:auto;font-family:var(--mono);font-size:11px;color:var(--muted);}
  .gift-book .ad-act{margin-left:10px;}
  .ad-form .full{grid-column:1 / -1;}
  /* 标签收进输入框：下拉/数字框用「一体式」外壳 */
  .ad-infield{display:flex;align-items:center;gap:8px;border:1px solid var(--hair);border-radius:8px;background:#fff;padding:0 11px;}
  .ad-infield:focus-within{border-color:var(--accent);}
  .ad-infield-t{flex:0 0 auto;font-size:12px;color:var(--muted);transition:opacity .15s;}
  .ad-infield:focus-within .ad-infield-t{opacity:0;}
  .ad-form .ad-infield select,.ad-form .ad-infield input{border:0;background:transparent;padding:9px 0;flex:1;min-width:0;outline:none;font:inherit;font-size:13px;color:var(--ink);width:auto;box-shadow:none;}
  .ad-form input:focus::placeholder,.ad-form textarea:focus::placeholder{color:transparent;}
  /* 表单弹窗 */
  .ad-modal-mask{position:fixed;inset:0;z-index:200;display:none;align-items:flex-start;justify-content:center;padding:6vh 16px 30px;background:rgba(24,21,16,.38);overflow:auto;}
  .ad-modal-mask.on{display:flex;}
  .ad-modal{width:min(780px,96vw);background:var(--card);border:1px solid var(--hair);box-shadow:0 28px 80px rgba(0,0,0,.28);}
  .ad-modal-h{display:flex;align-items:center;justify-content:space-between;padding:13px 18px;border-bottom:1px solid var(--hair);}
  .ad-modal-h b{font-family:var(--din);font-size:14px;letter-spacing:.05em;}
  .ad-modal-x{border:0;background:none;font-size:15px;line-height:1;color:var(--muted);cursor:pointer;padding:4px 6px;}
  .ad-modal-x:hover{color:var(--ink);}
  .ad-modal-body{padding:18px;}
  .ad-modal-body .ad-form{margin:0;padding:18px;background:var(--bg);}
  /* 内置确认 / 输入弹窗（替代浏览器 confirm/prompt） */
  .ad-dlg-mask{position:fixed;inset:0;z-index:300;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(24,21,16,.42);}
  .ad-dlg-mask.on{display:flex;}
  .ad-dlg{width:min(420px,94vw);background:var(--card);border:1px solid var(--hair);box-shadow:0 28px 80px rgba(0,0,0,.28);padding:20px;}
  .ad-dlg-t{font-family:var(--din);font-size:15px;letter-spacing:.04em;margin-bottom:10px;}
  .ad-dlg-m{font-size:13px;color:var(--ink-soft);line-height:1.7;white-space:pre-wrap;}
  .ad-dlg-i{display:block;width:100%;margin-top:12px;font:inherit;font-size:13px;padding:9px 11px;border:1px solid var(--hair);border-radius:8px;background:#fff;color:var(--ink);outline:none;}
  .ad-dlg-i:focus{border-color:var(--accent);}
  .ad-dlg-a{display:flex;justify-content:flex-end;gap:10px;margin-top:18px;}
  .ad-modal-body .ad-form .full{grid-column:1 / -1;}
  .ad-form label{font-size:12px;font-weight:600;color:var(--ink-soft);display:block;margin-bottom:5px;}
  .ad-form input,.ad-form select,.ad-form textarea{font:inherit;font-size:13px;padding:9px 11px;border:1px solid var(--hair);border-radius:8px;background:#fff;color:var(--ink);width:100%;outline:none;}
  .ad-form input:focus,.ad-form select:focus,.ad-form textarea:focus{border-color:var(--accent);}
  .ad-form textarea{resize:vertical;min-height:60px;}
  /* 胶囊开关 */
  .ad-switch{position:relative;display:inline-flex;width:38px;height:22px;cursor:pointer;flex:0 0 auto;}
  .ad-row label.ad-switch{min-width:0;width:38px;flex:0 0 38px;}
  .ad-switch input{position:absolute;opacity:0;width:0;height:0;}
  .ad-switch-track{position:absolute;inset:0;border-radius:999px;background:rgba(10,10,10,.16);transition:background .18s;}
  .ad-switch-track::after{content:"";position:absolute;top:2px;left:2px;width:18px;height:18px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.28);transition:transform .18s;}
  .ad-switch input:checked + .ad-switch-track{background:var(--accent);}
  .ad-switch input:checked + .ad-switch-track::after{transform:translateX(16px);}
  /* 菜单勾选：小号胶囊开关，高度与 12px 文字齐平 */
  .ad-switch.sm{width:28px;height:16px;}
  .ad-switch.sm .ad-switch-track::after{width:12px;height:12px;top:2px;left:2px;}
  .ad-switch.sm input:checked + .ad-switch-track::after{transform:translateX(12px);}
  /* 管理页搜索：默认只露「搜索」，点开展开输入框 */
  .ad-searchcap{flex:0 0 auto;}
  .ad-searchcap > .ad-search{display:inline-block;cursor:text;min-width:220px;max-width:none;flex:0 0 auto;padding:6px 12px;border:0;border-radius:999px;background:#fff;box-shadow:inset 0 0 0 1px var(--hair);}
  .ad-searchcap.is-collapsed > .ad-search{display:none;}
  .ad-searchcap:not(.is-collapsed) > .ad-searchbtn{display:none;}
  .ad-searchcap > .ad-searchbtn.on{background:#fff;color:var(--accent);box-shadow:0 1px 4px rgba(0,0,0,.10);}
  .ad-menus{display:flex;flex-direction:column;gap:8px;margin-top:10px;}
  .ad-menu-row{display:flex;align-items:center;gap:12px;padding:9px 12px;background:#fff;border:1px solid var(--hair-soft);font-size:13px;}
  .ad-menu-row .u{color:var(--muted);font-family:var(--mono);font-size:11px;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
  .ad-chk{display:flex;flex-wrap:wrap;gap:8px 14px;max-height:168px;overflow:auto;padding:2px;}
  .ad-chk label{display:flex;align-items:center;gap:5px;font-weight:400;font-size:12px;color:var(--ink);white-space:nowrap;}
  #navMenuList label{cursor:grab;padding:3px 2px;border-radius:6px;transition:background .15s,opacity .15s;}
  #navMenuList label:active{cursor:grabbing;}
  #navMenuList label.dragging{opacity:.35;background:rgba(255,117,0,.08);}
  #navMenuList label.drag-over{background:rgba(255,117,0,.16);box-shadow:inset 0 0 0 1px rgba(255,117,0,.35);}
  .ad-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px;}
  .ad-row label{font-size:12px;font-weight:600;color:var(--ink-soft);min-width:84px;}
  .ad-row input[type=text],.ad-row input[type=number],.ad-row select,.ad-row textarea{flex:1;font:inherit;font-size:13px;padding:8px 11px;border:1px solid var(--hair);border-radius:8px;background:#fff;color:var(--ink);outline:none;min-width:160px;}
  .ad-row input[type=number]{max-width:120px;}
  .ad-row textarea{font-family:var(--mono);min-height:54px;}
  .ad-search{font:inherit;font-size:13px;padding:8px 11px;border:1px solid var(--hair);border-radius:0;background:#fff;color:var(--ink);outline:none;min-width:200px;max-width:280px;flex:0 1 260px;}
  .ad-search:focus{border-color:var(--accent);}
  #geFilter{border-radius:0;}
  .ad-empty td{color:var(--muted);font-size:12.5px;padding:18px 10px;}
  .ad-note{margin:0 0 14px;padding:10px 12px;border-left:2px solid var(--accent);background:rgba(255,117,0,.07);color:var(--ink-soft);font-size:12.5px;line-height:1.7;}
  .zb-sets{display:flex;flex-direction:column;gap:10px;margin:8px 0 12px;}
  .zb-set{border:1px solid var(--hair);border-radius:10px;padding:10px 12px;background:#fff;}
  .zb-set .ad-row{margin:0 0 8px;}
  .zb-set-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;}
  .zb-set-del{border:0;background:rgba(10,10,10,.06);border-radius:999px;padding:5px 10px;font-size:12px;color:var(--ink-soft);cursor:pointer;}
  .zb-set-del:hover{background:rgba(255,117,0,.12);color:var(--accent);}
  .ad-color{display:flex;align-items:center;gap:10px;}
  .ad-color input[type=color]{width:46px;height:32px;border:0;border-radius:6px;background:none;padding:0;}
  .ad-muted{color:var(--muted);font-size:12px;font-family:var(--mono);letter-spacing:.04em;}
  .ad-sel-member{font-size:12px;color:var(--muted);}
  .ad-top a{text-decoration:none;}
  /* 续谱审核 */
  .ad-badge{display:inline-block;min-width:16px;padding:0 5px;height:16px;line-height:16px;border-radius:8px;
    background:var(--accent);color:#fff;font-size:10px;font-family:var(--din);margin-left:2px;text-align:center;}
  .ad-sub{border:1px solid var(--hair);border-radius:0;padding:0;margin-bottom:8px;background:#fff;}
  .ad-sub-sum{display:flex;align-items:baseline;gap:14px;width:100%;padding:11px 14px;border:0;background:none;
    font:inherit;color:var(--ink);text-align:left;cursor:pointer;}
  .ad-sub-sum:hover{background:var(--bg);}
  .ad-sub-sum b{font-size:13px;font-weight:600;}
  .ad-sub-sum span{font-family:var(--mono);font-size:10.5px;color:var(--muted);margin-left:auto;}
  .ad-sub-sum i{font-style:normal;font-family:var(--mono);font-size:10.5px;color:var(--accent);white-space:nowrap;}
  .ad-sub-body{display:none;padding:0 14px 14px;background:var(--bg);}
  .ad-sub.open .ad-sub-body{display:block;}
  .ad-sub.open .ad-sub-sum i{color:var(--muted);}
  /* 按家族折叠的分组表格 */
  .tree-group .ad-sub-body{padding-top:10px;}
  .tree-group .ad-t{background:#fff;}
  .tree-group .ad-sub-sum span{order:2;}
  .tree-group .ad-sub-sum i{order:3;}
  .ad-sub-head{display:flex;gap:12px;align-items:baseline;flex-wrap:wrap;margin-bottom:10px;font-size:14px;}
  .ad-sub-note{margin:0 0 10px;font-size:12px;color:var(--ink-soft);background:#fff;border-left:2px solid var(--accent);
    padding:8px 10px;border-radius:0 6px 6px 0;line-height:1.7;white-space:pre-wrap;}
  .ad-diff{background:#fff;border-radius:0;}
  .ad-diff-k{color:var(--muted);font-size:12px;white-space:nowrap;width:104px;}
  .ad-diff-old{color:var(--muted);}
  .ad-diff-new{color:var(--ink);font-weight:600;}
  .ad-sub-act{display:flex;gap:10px;margin-top:12px;}
  /* 关于 */
  .ad-about{width:100%;border:1px solid var(--hair);background:#fff;padding:26px 28px;}
  .ad-about-head{display:flex;align-items:center;gap:14px;margin-bottom:14px;}
  .ad-about-logo{width:46px;height:46px;border-radius:12px;background:var(--accent);color:#fff;
    font-family:var(--din);font-weight:700;font-size:22px;display:flex;align-items:center;justify-content:center;}
  .ad-about-head h3{margin:0;font-size:18px;font-family:var(--din);letter-spacing:.03em;}
  .ad-about-head p{margin:3px 0 0;color:var(--muted);font-size:12px;letter-spacing:.06em;}
  .ad-about-intro{margin:0;font-size:13px;line-height:1.9;color:var(--ink-soft);}
  .ad-about-list{margin:18px 0 0;display:flex;flex-direction:column;gap:10px;}
  .ad-about-list > div{display:flex;gap:16px;padding-top:10px;border-top:1px solid var(--hair-soft);font-size:13px;line-height:1.7;}
  .ad-about-list dt{flex:0 0 84px;color:var(--muted);}
  .ad-about-list dd{margin:0;color:var(--ink);min-width:0;word-break:break-all;}
  .ad-about-list a{color:var(--accent);text-decoration:none;}
  .ad-about-list a:hover{text-decoration:underline;}
  /* 头像 / 图片链接 */
  .ad-ava-row{display:flex;gap:14px;align-items:flex-start;}
  .ad-ava-prev{width:74px;height:74px;flex:0 0 74px;border-radius:10px;overflow:hidden;background:var(--bg-2);
    border:1px solid var(--hair);display:flex;align-items:center;justify-content:center;color:var(--muted);font-size:11px;}
  .ad-ava-prev img{width:100%;height:100%;object-fit:cover;display:block;}
  .ad-ava-input{flex:1;min-width:0;}
  .ad-ava-tip{font-size:11px;color:var(--muted);margin-top:6px;line-height:1.6;}
  .ad-thumb{width:34px;height:34px;border-radius:8px;overflow:hidden;background:var(--accent-soft);
    display:inline-flex;align-items:center;justify-content:center;vertical-align:middle;}
  .ad-thumb img{width:100%;height:100%;object-fit:cover;display:block;}
  .ad-thumb.is-empty i{font-style:normal;font-family:var(--din);font-weight:700;font-size:14px;color:var(--accent);}
  .ad-thumb-wide{width:58px;height:44px;border-radius:6px;}
  /* 连线类型编辑器 */
  .ad-lines{display:flex;flex-direction:column;gap:10px;margin:14px 0 6px;}
  .ad-line-row{display:grid;grid-template-columns:52px minmax(140px,1fr) 180px 96px 40px;gap:10px;align-items:center;
    background:var(--bg);border:1px solid var(--hair-soft);border-radius:0;padding:9px 12px;}
  .ad-line-row input[type=color]{width:44px;height:30px;border:0;border-radius:6px;background:none;padding:0;}
  .ad-line-row input[type=text]{font:inherit;font-size:13px;padding:7px 10px;border:1px solid var(--hair);
    border-radius:7px;background:#fff;color:var(--ink);outline:none;width:100%;}
  .ad-line-row .ln-prev{display:flex;align-items:center;gap:8px;font-family:var(--mono);font-size:10px;color:var(--muted);}
  .ad-line-row .ln-prev i{display:block;height:2px;flex:1;border-radius:2px;min-width:18px;}
  .ad-line-row .ln-kind{font-family:var(--mono);font-size:9.5px;letter-spacing:.08em;color:var(--muted);text-align:right;}
  .ad-line-row .ln-del{background:none;border:0;color:#e5484d;font-size:15px;line-height:1;padding:4px;}
  .ad-line-row .ln-del:disabled{color:var(--hair);cursor:not-allowed;}
  /* 土地流转 */
  .ad-hist{display:flex;flex-direction:column;gap:10px;}
  .ad-hist-row{display:grid;grid-template-columns:96px 150px minmax(120px,1fr) minmax(140px,1.4fr) 34px;gap:8px;align-items:center;
    background:#fff;border:1px solid var(--hair-soft);border-radius:0;padding:9px 11px;}
  .ad-hist-row input,.ad-hist-row select{font:inherit;font-size:12.5px;padding:7px 9px;border:1px solid var(--hair);
    border-radius:7px;background:#fff;color:var(--ink);outline:none;width:100%;}
  .ad-hist-row .h-to{max-height:74px;overflow:auto;border:1px solid var(--hair);border-radius:7px;padding:5px 7px;background:#fff;}
  .ad-hist-row .h-to label{display:flex;align-items:center;gap:4px;font-size:11.5px;font-weight:400;margin:1px 0;color:var(--ink);white-space:nowrap;}
  .ad-hist-row .h-del{background:none;border:0;color:#e5484d;font-size:14px;padding:4px;}
  /* 上传 */
  .ad-up{display:flex;align-items:center;gap:12px;margin-top:8px;flex-wrap:wrap;}
  .ad-up input[type=file]{font-size:11.5px;color:var(--muted);max-width:230px;}
  .ad-up .ad-muted{font-size:11px;}
  /* 族史编辑器 */
  .ch-editor{border:1px solid var(--hair);border-radius:10px;overflow:hidden;margin-bottom:14px;background:#fff;}
  .ch-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:8px 10px;background:var(--bg);border-bottom:1px solid var(--hair-soft);}
  .ch-toolbar button{border:0;border-radius:6px;background:#fff;box-shadow:inset 0 0 0 1px var(--hair);color:var(--ink-soft);font:inherit;font-size:12px;padding:5px 9px;cursor:pointer;}
  .ch-toolbar button:hover{color:var(--accent);}
  .ch-toolbar .ch-tool-sp{flex:1;}
  .ch-toolbar .ch-mode.on{background:var(--accent);color:#fff;box-shadow:none;}
  .ch-set-content{display:block;width:100%;min-height:320px;border:0;resize:vertical;padding:16px 18px;font-family:var(--mono);font-size:13px;line-height:1.9;color:var(--ink);outline:none;}
  .ch-preview{padding:20px 22px;min-height:420px;overflow:auto;}
  .ch-preview[hidden],.ch-set-content[hidden]{display:none;}
  .ch-doc{font-size:14.5px;line-height:2;color:var(--ink);}
  .ch-doc h1,.ch-doc h2,.ch-doc h3,.ch-doc h4{font-family:var(--din);letter-spacing:.02em;line-height:1.5;margin:1.4em 0 .6em;}
  .ch-doc h1{font-size:24px;}
  .ch-doc h2{font-size:19px;padding-bottom:6px;border-bottom:1px solid var(--hair-soft);}
  .ch-doc h3{font-size:16px;}
  .ch-doc p{margin:.7em 0;}
  .ch-doc ul,.ch-doc ol{margin:.6em 0;padding-left:1.6em;}
  .ch-doc li{margin:.3em 0;}
  .ch-doc blockquote{margin:1em 0;padding:10px 14px;border-left:3px solid var(--accent);background:rgba(255,117,0,.06);color:var(--ink-soft);}
  .ch-doc blockquote p{margin:0;}
  .ch-doc hr{border:0;border-top:1px solid var(--hair);margin:1.6em 0;}
  .ch-doc code{font-family:var(--mono);font-size:.92em;background:var(--bg-2);padding:1px 5px;border-radius:4px;}
  .ch-doc img{max-width:100%;border-radius:8px;display:block;margin:1em 0;}
  .ch-doc a{color:var(--accent);}
  @media (max-width:760px){
    .ad-wrap{margin-top:66px;padding:0 12px;}
    .ad-panel{padding:14px;}
    .ad-form{grid-template-columns:1fr;}
    table.ad-t{min-width:760px;}
  }
</style>
</head>
<body>

<header class="zp-top">
  <a class="zp-brand" href="index.php" style="text-decoration:none;color:inherit"><b>宗谱</b><span>ADMIN CONSOLE</span></a>
  <nav class="zp-nav">
    <a href="index.php">族谱</a>
    <a href="quotes.php">语录</a>
    <a href="album.php">相册</a>
    <a href="history.php">历史</a>
    <a href="land.php">土地</a>
    <a href="grave.php">坟茔</a>
    <a href="submit.php">续谱</a>
  </nav>
  <div class="spacer"></div>
  <a class="zp-btn accent solid" href="<?= $has_trees ? 'editor.php' : 'admin.php#trees' ?>">分支</a>
  <div class="zp-capsule is-collapsed" id="zpUserMenu" title="账号与操作">
    <div class="zp-user on"><span class="dot"></span><span class="uname"><?= zp_h($cur['username']) ?></span><span class="urole">（管理员）</span></div>
    <button class="zp-btn ghost" id="zpLogout">退出</button>
  </div>
</header>

<div class="ad-wrap">
  <div class="ad-nav">
    <button data-tab="members" class="on">成员管理</button>
    <button data-tab="trees">族谱管理</button>
    <button data-tab="zb">字辈与排列</button>
    <button data-tab="chronicle">族史</button>
    <button data-tab="lines">连线类型</button>
    <button data-tab="users">用户管理</button>
    <button data-tab="gifts">礼尚往来</button>
    <button data-tab="quotes">语录管理</button>
    <button data-tab="history">历史管理</button>
    <button data-tab="album">相册管理</button>
    <button data-tab="land">土地管理</button>
    <button data-tab="grave">坟茔管理</button>
    <button data-tab="review">续谱审核<?php $pend = zp_subs_pending_count($subs_local); ?><?php if ($pend > 0): ?> <span class="ad-badge"><?= $pend ?></span><?php endif; ?></button>
    <button data-tab="settings">设置</button>
    <button data-tab="about">关于</button>
  </div>

  <!-- 成员管理 -->
  <section class="ad-panel on" id="tab-members">
    <h2>成员管理</h2>
    <div class="ad-row"><button class="zp-btn accent" id="adAddMember">添加</button>
      <div class="ad-searchcap zp-capsule is-collapsed">
        <button type="button" class="ad-searchbtn on">搜索</button>
        <input type="search" id="mSearch" class="ad-search" placeholder="搜索成员姓名 / 字辈 / 亲属…">
      </div>
      <span class="ad-muted">提示：父/母填其一即可；配偶可多选（红线）。删除成员会一并清理其亲属指向。</span></div>
    <div class="ad-form" id="adMemberForm" style="display:none">
      <input type="hidden" id="m_id">
      <div><label>姓名 *</label><input id="m_name" type="text" placeholder="如 刘永生"></div>
      <div><label>字辈（可输入，也可从下拉选）</label><input id="m_zibei" type="text" list="zbList" maxlength="4" placeholder="如 永"><datalist id="zbList"><?php foreach (($settings['zi_bei'] ?? []) as $z): ?><option value="<?= htmlspecialchars($z) ?>"><?php endforeach; ?></datalist></div>
      <div><label>性别</label><select id="m_gender"><option value="male">男</option><option value="female">女</option></select></div>
      <div><label>所属族谱</label><select id="m_tree"><?php if ($main_tree): ?><option value=""><?= htmlspecialchars($main_tree['name']) ?></option><?php endif; ?><?php foreach ($all_trees as $t): if ($t['slug'] === '') continue; ?><option value="<?= htmlspecialchars($t['slug']) ?>"><?= htmlspecialchars($t['name']) ?></option><?php endforeach; ?><?php if (!$has_trees): ?><option value="">请先创建族谱</option><?php endif; ?></select></div>
      <div><label>出生日期</label><input id="m_birth" type="text" placeholder="YYYY-MM-DD"></div>
      <div><label>逝世日期（健在留空）</label><input id="m_death" type="text" placeholder="YYYY-MM-DD"></div>
      <div><label>父亲</label><select id="m_father"><?= zp_opt($members, '', true) ?></select></div>
      <div><label>母亲</label><select id="m_mother"><?= zp_opt($members, '', true) ?></select></div>
      <div class="full"><label>配偶（两姓结姻 · 红线，可多选）</label><div class="ad-chk" id="m_spouse"><?php foreach ($members as $m): ?><label><input type="checkbox" id="sp_<?= $m['id'] ?>" value="<?= $m['id'] ?>"><?= htmlspecialchars($m['name']) . ($m['zi_bei'] ? '（' . htmlspecialchars($m['zi_bei']) . '）' : '') ?></label><?php endforeach; ?></div></div>
      <div><label>同辈排行（数字，越小越年长）</label><input id="m_order" type="number" value="1" min="1"></div>
      <div><label>与父母的连线</label>
        <select id="m_linktype">
          <option value="">默认（父子 / 母子）</option>
          <?php foreach ($line_types as $t): if ($t['kind'] !== '') continue; ?>
            <option value="<?= zp_h($t['id']) ?>"><?= zp_h($t['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="full">
        <label>头像链接（图床地址，可留空）</label>
        <div class="ad-ava-row">
          <div class="ad-ava-prev" id="m_avatar_prev"><span>未设置</span></div>
          <div class="ad-ava-input">
            <input id="m_avatar" type="text" placeholder="https://图床域名/xxx.jpg">
            <div class="ad-ava-tip">支持任意图床直链（http/https）；留空则显示姓名首字。</div>
          </div>
        </div>
      </div>
      <div class="full"><label>简介 / 备注</label><textarea id="m_bio" placeholder="生平、事迹等"></textarea></div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="mCancel">取消</button>
        <button class="zp-btn accent" id="mSave">保存</button>
      </div>
    </div>
    <table class="ad-t">
      <thead><tr><th>头像</th><th>姓名</th><th>族谱</th><th>字辈</th><th>性别</th><th>生卒</th><th>父母</th><th>配偶</th><th>操作</th></tr></thead>
      <tbody id="mList"><?php foreach ($members as $m):
        $sp = [];
        foreach (($m['spouse_ids'] ?? []) as $sid) { $sp[] = zp_name($members, $sid); }
        $spouse = $sp ? implode('、', $sp) : '—';
        $par = array_filter([!empty($m['father_id']) ? zp_name($members, $m['father_id']) : null, !empty($m['mother_id']) ? zp_name($members, $m['mother_id']) : null]);
        $parents = $par ? implode(' / ', $par) : '—';
        $gender = ($m['gender'] ?? 'male') === 'female' ? '女' : '男';
        $birth = ($m['birth'] ?? '') ?: '?';
        $life = $birth . (!empty($m['death']) ? ' ～ ' . htmlspecialchars($m['death']) : '');
      ?><tr>
        <td><?= zp_ava_html($m) ?></td>
        <td><?= htmlspecialchars($m['name']) ?></td>
        <td><?= ($m['tree_id'] ?? '') !== '' ? htmlspecialchars((zp_tree_by_slug($settings, $m['tree_id'])['name'] ?? '—')) : '主谱' ?></td>
        <td><?= $m['zi_bei'] ? htmlspecialchars($m['zi_bei']) : '—' ?></td>
        <td><?= $gender ?></td>
        <td><?= htmlspecialchars($life) ?></td>
        <td><?= htmlspecialchars($parents) ?></td>
        <td><?= htmlspecialchars($spouse) ?></td>
        <td><span class="ad-act" data-edit="<?= $m['id'] ?>">编辑</span><span class="ad-act del" data-del="<?= $m['id'] ?>">删除</span></td>
      </tr><?php endforeach; ?></tbody>
    </table>
  </section>

  <!-- 字辈与排列 -->
  <section class="ad-panel" id="tab-zb">
    <h2>字辈与排列</h2>
    <?php $zbSets = zp_zibei_sets($settings); $zbDef = zp_zibei_default($settings); $zbDefId = $zbDef['id'] ?? ''; ?>
    <h2 style="margin-bottom:8px">字辈表</h2>
    <p class="ad-muted">可以建多套字辈表，分别绑定一个家族；前台「字辈」页可切换。绑定后，按字辈筛选只会显示该家族的族人。</p>
    <div class="zb-sets" id="zbSets">
      <?php foreach ($zbSets as $s):
        $sv = $s['view'];
        $bindName = '不绑定';
        if ($s['tree'] !== null) {
          $bt = zp_tree_by_slug($settings, $s['tree']);
          $bindName = $bt ? $bt['name'] : '家族已删除';
        }
      ?>
        <div class="ad-sub zb-set" data-id="<?= htmlspecialchars($s['id']) ?>">
          <button type="button" class="ad-sub-sum zb-set-sum">
            <b class="zb-sum-name"><?= htmlspecialchars($s['name']) ?></b>
            <span class="zb-sum-meta">绑定 <?= htmlspecialchars($bindName) ?> · <?= count($s['chars']) ?> 个字辈<?= $s['id'] === $zbDefId ? ' · 默认' : '' ?></span>
            <i>展开</i>
          </button>
          <div class="ad-sub-body">
            <div class="ad-row"><label>名称</label><input class="zb-set-name" type="text" value="<?= htmlspecialchars($s['name']) ?>" placeholder="如 刘族字辈"></div>
            <div class="ad-row"><label>绑定家族</label>
              <select class="zb-set-tree">
                <option value="__none"<?= $s['tree'] === null ? ' selected' : '' ?>>不绑定（显示所有族人）</option>
                <?php foreach ($all_trees as $t): ?>
                  <option value="<?= htmlspecialchars($t['slug']) ?>"<?= $s['tree'] === $t['slug'] ? ' selected' : '' ?>><?= htmlspecialchars($t['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="ad-row"><label>字辈序列</label><textarea class="zb-set-chars" placeholder="用空格或逗号分隔，如：仁 德 朝 众 大 ……"><?= htmlspecialchars(implode(' ', $s['chars'])) ?></textarea></div>
            <div class="ad-row"><label>字号</label>
              <select class="zb-set-size">
                <option value="sm"<?= $sv['size'] === 'sm' ? ' selected' : '' ?>>小（48px）</option>
                <option value="md"<?= $sv['size'] === 'md' ? ' selected' : '' ?>>中（68px）</option>
                <option value="lg"<?= $sv['size'] === 'lg' ? ' selected' : '' ?>>大（88px）</option>
                <option value="xl"<?= $sv['size'] === 'xl' ? ' selected' : '' ?>>特大（112px）</option>
              </select>
            </div>
            <div class="ad-row"><label>字体</label>
              <select class="zb-set-font">
                <option value="serif"<?= $sv['font'] === 'serif' ? ' selected' : '' ?>>宋体</option>
                <option value="kai"<?= $sv['font'] === 'kai' ? ' selected' : '' ?>>楷体</option>
                <option value="sans"<?= $sv['font'] === 'sans' ? ' selected' : '' ?>>黑体</option>
              </select>
            </div>
            <div class="ad-row"><label>排列</label>
              <select class="zb-set-dir">
                <option value="horizontal"<?= $sv['direction'] === 'horizontal' ? ' selected' : '' ?>>横排（自动换行）</option>
                <option value="vertical"<?= $sv['direction'] === 'vertical' ? ' selected' : '' ?>>竖排（从右到左）</option>
              </select>
            </div>
            <div class="ad-row"><label>排列字数</label>
              <input class="zb-set-cols" type="number" min="1" max="20" step="1" value="<?= (int) $sv['cols'] ?>">
              <span class="ad-muted">横排时每行几个字，竖排时每列几个字。</span>
            </div>
            <div class="zb-set-foot">
              <label class="ad-check"><input type="radio" name="zb_default" value="<?= htmlspecialchars($s['id']) ?>"<?= $s['id'] === $zbDefId ? ' checked' : '' ?>> 默认显示</label>
              <button type="button" class="zb-set-del">删除</button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="ad-row"><button type="button" class="zp-btn ghost" id="zbAddSet">＋ 添加字辈表</button></div>

    <template id="zbSetTpl">
      <div class="ad-sub zb-set" data-id="">
        <button type="button" class="ad-sub-sum zb-set-sum">
          <b class="zb-sum-name">新字辈表</b>
          <span class="zb-sum-meta">绑定 不绑定 · 0 个字辈</span>
          <i>收起</i>
        </button>
        <div class="ad-sub-body">
          <div class="ad-row"><label>名称</label><input class="zb-set-name" type="text" value="" placeholder="如 麻族字辈"></div>
          <div class="ad-row"><label>绑定家族</label>
            <select class="zb-set-tree">
              <option value="__none" selected>不绑定（显示所有族人）</option>
              <?php foreach ($all_trees as $t): ?>
                <option value="<?= htmlspecialchars($t['slug']) ?>"><?= htmlspecialchars($t['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="ad-row"><label>字辈序列</label><textarea class="zb-set-chars" placeholder="用空格或逗号分隔，如：仁 德 朝 众 大 ……"></textarea></div>
          <div class="ad-row"><label>字号</label>
            <select class="zb-set-size"><option value="sm">小（48px）</option><option value="md">中（68px）</option><option value="lg" selected>大（88px）</option><option value="xl">特大（112px）</option></select>
          </div>
          <div class="ad-row"><label>字体</label>
            <select class="zb-set-font"><option value="serif" selected>宋体</option><option value="kai">楷体</option><option value="sans">黑体</option></select>
          </div>
          <div class="ad-row"><label>排列</label>
            <select class="zb-set-dir"><option value="horizontal" selected>横排（自动换行）</option><option value="vertical">竖排（从右到左）</option></select>
          </div>
          <div class="ad-row"><label>排列字数</label>
            <input class="zb-set-cols" type="number" min="1" max="20" step="1" value="5">
            <span class="ad-muted">横排时每行几个字，竖排时每列几个字。</span>
          </div>
          <div class="zb-set-foot">
            <label class="ad-check"><input type="radio" name="zb_default" value=""> 默认显示</label>
            <button type="button" class="zb-set-del">删除</button>
          </div>
        </div>
      </div>
    </template>

    <p class="ad-muted">左侧为长辈（大字辈），右侧为晚辈（小字辈）。如「仁德朝众大…永远照光明」，仁是最高辈、明是最低辈。<br>
      选了「自定义」就到<a href="editor.php" style="color:var(--accent)">画布编辑器</a>里自己摆位置，摆好点「保存」，前台族谱会长得和编辑器里一样。</p>
    <div class="ad-row"><label>排列方向</label>
      <?php $lm = zp_layout_mode($settings); $ly = $lm === 'custom' ? 'custom' : ($settings['layout'] ?? 'horizontal'); ?>
      <select id="zb_layout"><option value="horizontal"<?= $ly==='horizontal'?' selected':'' ?>>横排（左大字辈 · 右小字辈）</option><option value="vertical"<?= $ly==='vertical'?' selected':'' ?>>竖排（上大字辈 · 下小字辈）</option><option value="custom"<?= $ly==='custom'?' selected':'' ?>>自定义（用画布编辑器保存的位置）</option></select>
    </div>
    <h2 style="margin-top:22px">启动页</h2>
    <p class="ad-muted">启动页已移到「设置」标签下统一管理。</p>
    <div class="ad-row" style="justify-content:flex-end"><button class="zp-btn accent" id="zbSave">保存</button></div>
  </section>

  <!-- 族史 -->
  <?php $chSets = zp_chronicle_sets($settings); ?>
  <section class="ad-panel" id="tab-chronicle">
    <h2>族史</h2>
    <p class="ad-muted" style="line-height:1.8">记家族源流、祖坟与支脉轶事，前台「族史」页会按这里的 Markdown 排版显示。<br>
      支持：<code># 标题</code>、<code>- 列表</code>、<code>1. 列表</code>、<code>&gt; 引用</code>、<code>**粗体**</code>、<code>*斜体*</code>、<code>[文字](链接)</code>、<code>---</code> 分隔线。</p>
    <p class="ad-muted">可以给每个家族各写一套族史，前台「族史」页按家族切换显示；不绑定家族的作为通用内容。</p>
    <div class="zb-sets" id="chSets">
      <?php if (!$chSets): ?><p class="ad-muted">还没有族史，点下面「添加族史」开始写。</p><?php endif; ?>
      <?php foreach ($chSets as $s):
        $bindName = '通用（不绑定家族）';
        if ($s['tree'] !== null) {
          $bindName = $s['tree'] === '' ? ($main_tree['name'] ?? '主谱') : (zp_tree_by_slug($settings, $s['tree'])['name'] ?? '家族已删除');
        }
      ?>
        <div class="ad-sub zb-set ch-set" data-id="<?= htmlspecialchars($s['id']) ?>">
          <button type="button" class="ad-sub-sum ch-set-sum">
            <b class="ch-sum-name"><?= htmlspecialchars($s['title']) ?></b>
            <span class="ch-sum-meta">绑定 <?= htmlspecialchars($bindName) ?><?= $s['updated'] !== '' ? ' · ' . htmlspecialchars($s['updated']) : '' ?></span>
            <i>展开</i>
          </button>
          <div class="ad-sub-body">
            <div class="ad-row"><label>标题</label><input class="ch-set-title" type="text" maxlength="60" value="<?= htmlspecialchars($s['title']) ?>" placeholder="如 刘氏祖宗族谱"></div>
            <div class="ad-row"><label>绑定家族</label>
              <select class="ch-set-tree">
                <option value="__none"<?= $s['tree'] === null ? ' selected' : '' ?>>通用（不绑定家族）</option>
                <?php foreach ($all_trees as $t): ?>
                  <option value="<?= htmlspecialchars($t['slug']) ?>"<?= $s['tree'] !== null && $s['tree'] === $t['slug'] ? ' selected' : '' ?>><?= htmlspecialchars($t['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?= zp_ch_editor_html($s['content']) ?>
            <div class="zb-set-foot">
              <span class="ad-muted ch-set-updated"><?= $s['updated'] !== '' ? '最后更新 ' . htmlspecialchars($s['updated']) : '' ?></span>
              <button type="button" class="zb-set-del ch-set-del">删除</button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="ad-row"><button type="button" class="zp-btn ghost" id="chAddSet">＋ 添加族史</button></div>

    <template id="chSetTpl">
      <div class="ad-sub zb-set ch-set" data-id="">
        <button type="button" class="ad-sub-sum ch-set-sum">
          <b class="ch-sum-name">新族史</b>
          <span class="ch-sum-meta">绑定 通用（不绑定家族）</span>
          <i>收起</i>
        </button>
        <div class="ad-sub-body">
          <div class="ad-row"><label>标题</label><input class="ch-set-title" type="text" maxlength="60" value="族史" placeholder="如 刘氏祖宗族谱"></div>
          <div class="ad-row"><label>绑定家族</label>
            <select class="ch-set-tree">
              <option value="__none" selected>通用（不绑定家族）</option>
              <?php foreach ($all_trees as $t): ?>
                <option value="<?= htmlspecialchars($t['slug']) ?>"><?= htmlspecialchars($t['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?= zp_ch_editor_html('') ?>
          <div class="zb-set-foot">
            <span class="ad-muted ch-set-updated"></span>
            <button type="button" class="zb-set-del ch-set-del">删除</button>
          </div>
        </div>
      </div>
    </template>

    <div class="ad-row" style="justify-content:flex-end"><button class="zp-btn accent" id="chSave">保存</button></div>
  </section>

  <!-- 连线类型 -->
  <section class="ad-panel" id="tab-lines">
    <h2>连线类型</h2>
    <p class="ad-muted" style="line-height:1.8">每条线代表一种关系，前台右下角的图例会照着这里的配置显示。<br>
      「父子 / 母子」和「两姓结姻」是两条基础线（不可删除，可改色改叫法）；其余可以自己加——比如「过继」「入赘」「义亲」，加完在成员表单的「与父母的连线」里就能选。</p>
    <div id="lnList" class="ad-lines"></div>
    <div class="ad-row"><button class="zp-btn ghost" id="lnAdd" type="button">新增</button></div>
    <div class="ad-row" style="margin-top:16px"><label>本人高亮</label>
      <div class="ad-color"><input type="color" id="ln_self" value="<?= htmlspecialchars($settings['lines']['self'] ?? '#ff7500') ?>"><span class="ad-muted">登录者自己的节点描边</span></div>
    </div>
    <div class="ad-row" style="justify-content:flex-end"><button class="zp-btn accent" id="lnSave">保存</button></div>
  </section>

  <!-- 土地管理 -->
  <section class="ad-panel" id="tab-land">
    <h2>土地管理</h2>
    <div class="ad-row"><button class="zp-btn accent" id="adAddLand">录入</button>
      <span class="ad-muted">记面积、位置与归属，再补上「哪年因为什么分给了谁」。填了经纬度就会出现在前台地图上。</span>
      <a class="zp-btn ghost ad-top" href="land.php" style="text-decoration:none" target="_blank">前往</a></div>

    <div class="ad-form" id="adLandForm" style="display:none">
      <input type="hidden" id="ld_id">
      <div><label>地块名称 *</label><input id="ld_name" type="text" placeholder="如 屋后坡地、大坵田"></div>
      <div><label>所属家族</label><select id="ld_tree"><?= zp_tree_options($settings) ?></select></div>
      <div><label>状态</label><select id="ld_status"><?php foreach (zp_land_status() as $s): ?><option value="<?= zp_h($s) ?>"><?= zp_h($s) ?></option><?php endforeach; ?></select></div>
      <div><label>面积</label><input id="ld_area" type="text" placeholder="如 2.3"></div>
      <div><label>单位</label><input id="ld_unit" type="text" value="亩" placeholder="亩 / 分 / 平方米"></div>
      <div class="full"><label>位置（小地名，越具体越好）</label><input id="ld_location" type="text" placeholder="如 村东头水井旁"></div>
      <div><label>纬度（可空）</label><input id="ld_lat" type="text" placeholder="26.123456"></div>
      <div><label>经度（可空）</label><input id="ld_lng" type="text" placeholder="113.123456"></div>
      <div class="full"><label>现归（可多选）</label><div class="ad-chk" id="ld_owners"></div></div>
      <div class="full"><label>备注</label><textarea id="ld_note" placeholder="四至、土质、种什么、有没有纠纷…"></textarea></div>

      <div class="full">
        <label>流转历史（这块地的来历：哪年、为什么、给了谁）</label>
        <div id="ld_hist" class="ad-hist"></div>
        <button class="zp-btn ghost" id="ld_addHist" type="button" style="margin-top:8px">＋ 加一条流转记录</button>
      </div>

      <div class="full">
        <label>照片（每行一个图床直链，也可以直接上传）</label>
        <textarea id="ld_photos" placeholder="https://图床/xxx.jpg&#10;uploads/202611/xxx.jpg"></textarea>
        <div class="ad-up"><input type="file" id="ld_file" accept="image/*" multiple><span class="ad-muted">支持 jpg/png/webp，单张 ≤6MB，上传后自动填进上面的框</span></div>
      </div>

      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="ldCancel">取消</button>
        <button class="zp-btn accent" id="ldSave">保存</button>
      </div>
    </div>

    <div id="ldList"><table class="ad-t">
      <thead><tr><th>名称</th><th>面积</th><th>位置</th><th>状态</th><th>归属</th><th>流转</th><th>操作</th></tr></thead>
      <tbody><?php foreach ($lands_local as $l):
        $own = [];
        foreach ((array) ($l['owner_ids'] ?? []) as $mid) { $n = zp_name($members, $mid); if ($n !== '—') $own[] = $n; }
        $hn = count((array) ($l['history'] ?? []));
      ?><tr>
        <td><?= zp_h($l['name'] ?? '') ?></td>
        <td><?= trim((string) ($l['area'] ?? '')) !== '' ? zp_h($l['area'] . ' ' . ($l['unit'] ?? '亩')) : '—' ?></td>
        <td><?= trim((string) ($l['location'] ?? '')) !== '' ? zp_h($l['location']) : '—' ?></td>
        <td><?= zp_h($l['status'] ?? '在册') ?></td>
        <td><?= $own ? zp_h(implode('、', $own)) : '—' ?></td>
        <td class="ad-muted"><?= $hn ?> 条</td>
        <td><span class="ad-act" data-ldedit="<?= zp_h($l['id']) ?>">编辑</span><span class="ad-act del" data-lddel="<?= zp_h($l['id']) ?>">删除</span></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </section>

  <!-- 坟茔管理 -->
  <section class="ad-panel" id="tab-grave">
    <h2>坟茔管理</h2>
    <div class="ad-row"><button class="zp-btn accent" id="adAddGrave">录入</button>
      <span class="ad-muted">写上地名与经纬度，附一张照片，就不怕「哭错坟」了。族谱里只有标了已故的家人，鼠标悬停才会显示安葬地。</span>
      <a class="zp-btn ghost ad-top" href="grave.php" style="text-decoration:none" target="_blank">前往</a></div>

    <div class="ad-form" id="adGraveForm" style="display:none">
      <input type="hidden" id="gv_id">
      <div><label>墓名 *（可留空，按安葬人生成）</label><input id="gv_name" type="text" placeholder="如 刘子隆墓"></div>
      <div><label>形制</label><select id="gv_type"><?php foreach (zp_grave_types() as $t): ?><option value="<?= zp_h($t) ?>"><?= zp_h($t) ?></option><?php endforeach; ?></select></div>
      <div><label>所属家族</label><select id="gv_tree"><?= zp_tree_options($settings) ?></select></div>
      <div class="full"><label>安葬的家人（可多选，合葬就选多个）</label><div class="ad-chk" id="gv_members"></div></div>
      <div><label>小地名</label><input id="gv_place" type="text" placeholder="如 弄袍坳"></div>
      <div><label>朝向</label><input id="gv_facing" type="text" placeholder="如 坐北朝南"></div>
      <div class="full"><label>详细地址（怎么走、找谁带路）</label><input id="gv_address" type="text" placeholder="如 从村口沿水泥路走 800 米，右手山坡第三台"></div>
      <div><label>纬度（可空）</label><input id="gv_lat" type="text" placeholder="26.123456"></div>
      <div><label>经度（可空）</label><input id="gv_lng" type="text" placeholder="113.123456"></div>
      <div><label>立碑 / 下葬时间</label><input id="gv_date" type="text" placeholder="如 1985 或 民国二十四年"></div>
      <div><label>最近祭扫</label><input id="gv_visited" type="text" placeholder="如 2026 清明"></div>
      <div class="full"><label>备注</label><textarea id="gv_note" placeholder="碑文、后人、修缮记录…"></textarea></div>
      <div class="full">
        <label>照片（每行一个直链，也可以直接上传）</label>
        <textarea id="gv_photos" placeholder="https://图床/xxx.jpg&#10;uploads/202611/xxx.jpg"></textarea>
        <div class="ad-up"><input type="file" id="gv_file" accept="image/*" multiple><span class="ad-muted">拍一张墓碑或周边的样子，下一代才认得路</span></div>
      </div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="gvCancel">取消</button>
        <button class="zp-btn accent" id="gvSave">保存</button>
      </div>
    </div>

    <div id="gvList"><table class="ad-t">
      <thead><tr><th>墓名</th><th>安葬人</th><th>地名</th><th>坐标</th><th>祭扫</th><th>操作</th></tr></thead>
      <tbody><?php foreach ($graves_local as $g):
        $who = [];
        foreach ((array) ($g['member_ids'] ?? []) as $mid) { $n = zp_name($members, $mid); if ($n !== '—') $who[] = $n; }
        $geo = ($g['lat'] !== null && $g['lng'] !== null) ? number_format((float) $g['lat'], 4, '.', '') . ', ' . number_format((float) $g['lng'], 4, '.', '') : '—';
      ?><tr>
        <td><?= zp_h($g['name'] ?? '') ?></td>
        <td><?= $who ? zp_h(implode('、', $who)) : '—' ?></td>
        <td><?= trim((string) ($g['place'] ?? '')) !== '' ? zp_h($g['place']) : '—' ?></td>
        <td class="ad-muted"><?= $geo ?></td>
        <td><?= trim((string) ($g['visited'] ?? '')) !== '' ? zp_h($g['visited']) : '—' ?></td>
        <td><span class="ad-act" data-gvedit="<?= zp_h($g['id']) ?>">编辑</span><span class="ad-act del" data-gvdel="<?= zp_h($g['id']) ?>">删除</span></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </section>

  <!-- 用户管理 -->
  <section class="ad-panel" id="tab-users">
    <h2>用户管理</h2>
    <div class="ad-row"><button class="zp-btn accent" id="adAddUser">添加</button>
      <div class="ad-searchcap zp-capsule is-collapsed">
        <button type="button" class="ad-searchbtn on">搜索</button>
        <input type="search" id="uSearch" class="ad-search" placeholder="搜索用户名 / 绑定成员…">
      </div>
      <span class="ad-muted">管理员可创建用户并绑定对应家族成员；普通用户仅可登录浏览。</span></div>
    <div class="ad-form" id="adUserForm" style="display:none">
      <input type="hidden" id="u_id">
      <div><label>用户名 *</label><input id="u_name" type="text"></div>
      <div><label>密码（新增必填 / 修改留空不改）</label><input id="u_pass" type="password" placeholder="至少 6 位"></div>
      <div><label>角色</label><select id="u_role"><option value="member">普通成员</option><option value="admin">管理员</option></select></div>
      <div><label>绑定成员</label><select id="u_member"><?= zp_opt($members, '', true) ?></select></div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="uCancel">取消</button>
        <button class="zp-btn accent" id="uSave">保存</button>
      </div>
    </div>
    <table class="ad-t">
      <thead><tr><th>用户名</th><th>角色</th><th>绑定成员</th><th>创建时间</th><th>操作</th></tr></thead>
      <tbody id="uList"><?php foreach ($users_local as $u):
        $role = ($u['role'] ?? 'member') === 'admin' ? '管理员' : '普通成员';
        $mem = !empty($u['member_id']) ? zp_name($members, $u['member_id']) : '—';
      ?><tr>
        <td><?= htmlspecialchars($u['username']) ?></td>
        <td><?= $role ?></td>
        <td><?= htmlspecialchars($mem) ?></td>
        <td><?= htmlspecialchars($u['created'] ?? '') ?></td>
        <td><span class="ad-act" data-uedit="<?= $u['id'] ?>">编辑</span><span class="ad-act del" data-udel="<?= $u['id'] ?>">删除</span></td>
      </tr><?php endforeach; ?></tbody>
    </table>
  </section>

  <!-- 礼尚往来 -->
  <section class="ad-panel" id="tab-gifts">
    <h2>礼尚往来</h2>
    <div class="ad-row">
      <label class="ad-check" style="display:flex;align-items:center;gap:8px">
        <input type="checkbox" id="giftsPublic" <?= !empty($settings['gifts_public']) ? 'checked' : '' ?>>
        <span>对所有人可见（关闭时仅管理员能在导航看到）</span>
      </label>
      <a class="zp-btn ghost ad-top" href="gifts.php" target="_blank" style="text-decoration:none">前往</a>
    </div>
    <div class="ad-sub">
      <h3>礼簿</h3>
      <p class="ad-muted" style="margin:0 0 10px">收礼、送礼分开建簿；每个礼簿下记来礼人、礼品、地址与备注。</p>
      <div id="giftBooks"></div>
      <div class="ad-form" id="giftBookForm" style="display:none">
        <input type="hidden" id="gb_id">
        <div><label>礼簿名称 *</label><input id="gb_name" placeholder="如：2026 婚礼 · 收礼"></div>
        <div><label>类型</label><select id="gb_type"><option value="in">收礼</option><option value="out">送礼</option></select></div>
        <div><label>所属家族</label><select id="gb_tree"><?= zp_tree_options($settings) ?></select></div>
        <div class="full"><label>备注</label><input id="gb_note" placeholder="可留空"></div>
        <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
          <button class="zp-btn ghost" id="gbCancel">取消</button>
          <button class="zp-btn accent" id="gbSave">保存</button>
        </div>
      </div>
      <button class="zp-btn accent" id="gbAdd" style="margin-top:12px">新建</button>
    </div>
    <div class="ad-sub">
      <h3>随礼记录</h3>
      <div class="ad-row">
        <select id="geFilter" style="max-width:280px"></select>
        <span class="ad-muted" id="geCount"></span>
        <input type="search" id="geSearch" class="ad-search" placeholder="搜索姓名 / 礼品 / 地址 / 备注…">
      </div>
      <table class="ad-t">
        <thead><tr><th>姓名</th><th>礼品 / 礼金</th><th>地址</th><th>日期</th><th>备注</th><th>操作</th></tr></thead>
        <tbody id="giftEntries"></tbody>
      </table>
      <div class="ad-form" id="giftEntryForm" style="display:none">
        <input type="hidden" id="ge_id">
        <div><label>礼簿 *</label><select id="ge_book"></select></div>
        <div><label>姓名 *</label><input id="ge_name" placeholder="来礼人 / 收礼人"></div>
        <div><label>礼品 / 礼金</label><input id="ge_gift" placeholder="如：现金 500 / 两瓶酒"></div>
        <div><label>地址</label><input id="ge_address" placeholder="村 / 小区 / 城市"></div>
        <div><label>日期</label><input id="ge_date" placeholder="2026-12-07"></div>
        <div class="full"><label>备注</label><input id="ge_note" placeholder="可留空"></div>
        <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
          <button class="zp-btn ghost" id="geCancel">取消</button>
          <button class="zp-btn accent" id="geSave">保存</button>
        </div>
      </div>
      <button class="zp-btn accent" id="geAdd" style="margin-top:12px">记录</button>
    </div>
  </section>

  <!-- 语录管理 -->
  <section class="ad-panel" id="tab-quotes">
    <h2>语录管理</h2>
    <div class="ad-row"><button class="zp-btn accent" id="adAddQuote">记录</button>
      <span class="ad-muted">记下长辈的原话与嘱托；前台「语录」页按讲述人筛选展示。</span>
      <a class="zp-btn ghost ad-top" href="quotes.php" style="text-decoration:none">前往</a></div>
    <div class="ad-form" id="adQuoteForm" style="display:none">
      <input type="hidden" id="q_id">
      <div><label>讲述人（选家族成员）</label><select id="q_member"><?= zp_opt($members, '', true) ?></select></div>
      <div><label>所属家族</label><select id="q_tree"><?= zp_tree_options($settings) ?></select></div>
      <div><label>称谓 / 身份</label><input id="q_relation" type="text" placeholder="如 祖父、父亲、外祖母"></div>
      <div><label>姓名（未选成员时手填）</label><input id="q_speaker" type="text" placeholder="如 麻家爷爷"></div>
      <div><label>年份（可空）</label><input id="q_year" type="text" placeholder="如 1998 或 1990 年代"></div>
      <div class="full"><label>语录内容 *</label><textarea id="q_text" placeholder="长辈的原话…"></textarea></div>
      <div class="full"><label>场合 / 背景</label><input id="q_context" type="text" placeholder="如 年节家宴上的嘱托"></div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="qCancel">取消</button>
        <button class="zp-btn accent" id="qSave">保存</button>
      </div>
    </div>
    <div id="qList"><table class="ad-t">
      <thead><tr><th>讲述人</th><th>内容</th><th>场合 / 年份</th><th>操作</th></tr></thead>
      <tbody><?php foreach ($quotes_local as $q):
        $sp = !empty($q['member_id']) ? zp_name($members, $q['member_id']) : (trim($q['speaker'] ?? '') ?: '佚名');
        $meta = array_filter([trim($q['context'] ?? ''), trim($q['year'] ?? '')]);
      ?><tr>
        <td><?= zp_h($sp) ?><?= !empty($q['relation']) ? '<span class="ad-muted"> · ' . zp_h($q['relation']) . '</span>' : '' ?></td>
        <td><?= zp_h(zp_trunc($q['text'] ?? '', 40)) ?></td>
        <td><?= $meta ? zp_h(implode(' · ', $meta)) : '—' ?></td>
        <td><span class="ad-act" data-qedit="<?= zp_h($q['id']) ?>">编辑</span><span class="ad-act del" data-qdel="<?= zp_h($q['id']) ?>">删除</span></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </section>

  <!-- 历史管理 -->
  <section class="ad-panel" id="tab-history">
    <h2>历史管理</h2>
    <div class="ad-row"><button class="zp-btn accent" id="adAddEvent">记录</button>
      <span class="ad-muted">迁徙、婚嫁、添丁、求学、事业……前台「历史」页按事件时间倒序排列，最新的一件在最上面。</span>
      <a class="zp-btn ghost ad-top" href="history.php" style="text-decoration:none">前往</a></div>
    <div class="ad-form" id="adEventForm" style="display:none">
      <input type="hidden" id="ev_id">
      <div><label>年代 / 日期</label><input id="ev_date" type="text" placeholder="如 1949、1985-03、1980 年代"></div>
      <div><label>分类</label><input id="ev_cat" type="text" list="evCats" placeholder="如 迁徙"><datalist id="evCats"><?php foreach (zp_event_categories() as $c): ?><option value="<?= zp_h($c) ?>"><?php endforeach; ?></datalist></div>
      <div><label>所属家族</label><select id="ev_tree"><?= zp_tree_options($settings) ?></select></div>
      <div class="full"><label>标题 *</label><input id="ev_title" type="text" placeholder="如 祖父自外地迁居本地"></div>
      <div class="full"><label>经过 / 说明</label><textarea id="ev_text" placeholder="时间、地点、人物、经过…"></textarea></div>
      <div class="full"><label>关联成员（可多选）</label><div class="ad-chk" id="ev_members"></div></div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="evCancel">取消</button>
        <button class="zp-btn accent" id="evSave">保存</button>
      </div>
    </div>
    <div id="evList"><table class="ad-t">
      <thead><tr><th>年代</th><th>标题</th><th>分类</th><th>关联成员</th><th>操作</th></tr></thead>
      <tbody><?php foreach ($events_local as $ev):
        $memNames = [];
        foreach ((array) ($ev['member_ids'] ?? []) as $mid) {
            if ($mid && zp_name($members, $mid) !== '—') $memNames[] = zp_name($members, $mid);
        }
      ?><tr>
        <td><?= trim($ev['date'] ?? '') !== '' ? zp_h($ev['date']) : '待考' ?></td>
        <td><?= zp_h($ev['title'] ?? '') ?></td>
        <td><?= trim($ev['category'] ?? '') !== '' ? zp_h($ev['category']) : '—' ?></td>
        <td><?= $memNames ? zp_h(implode('、', $memNames)) : '—' ?></td>
        <td><span class="ad-act" data-evedit="<?= zp_h($ev['id']) ?>">编辑</span><span class="ad-act del" data-evdel="<?= zp_h($ev['id']) ?>">删除</span></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </section>

  <!-- 相册管理 -->
  <section class="ad-panel" id="tab-album">
    <h2>相册管理</h2>
    <div class="ad-row"><button class="zp-btn accent" id="adAddPhoto">添加</button>
      <span class="ad-muted">只存图床直链，不占本站空间；前台「相册」按错位照片墙展示，滚轮缩放、点击放大。</span>
      <a class="zp-btn ghost ad-top" href="album.php" style="text-decoration:none">前往</a></div>
    <div class="ad-form" id="adPhotoForm" style="display:none">
      <input type="hidden" id="ph_id">
      <div class="full"><label>图片链接 *（图床直链）</label>
        <div class="ad-ava-row">
          <div class="ad-ava-prev ad-ph-prev" id="ph_prev"><span>预览</span></div>
          <div class="ad-ava-input">
            <input id="ph_url" type="text" placeholder="https://i.imgur.com/xxxx.jpg">
            <div class="ad-ava-tip">支持 jpg / png / webp / gif / avif 直链；粘贴后失焦即可预览。</div>
          </div>
        </div>
      </div>
      <div><label>标题</label><input id="ph_title" type="text" placeholder="如 1985 年春节全家福"></div>
      <div><label>所属家族</label><select id="ph_tree"><?= zp_tree_options($settings) ?></select></div>
      <div><label>拍摄时间（可空）</label><input id="ph_date" type="text" placeholder="如 1985 或 1985-02"></div>
      <div><label>地点（可空）</label><input id="ph_place" type="text" placeholder="如 老宅门前"></div>
      <div class="full"><label>照片里的人（可多选）</label><div class="ad-chk" id="ph_members"></div></div>
      <div class="full"><label>说明 / 备注</label><textarea id="ph_note" placeholder="当时的场景、谁拍的、背后的小故事…"></textarea></div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="phCancel">取消</button>
        <button class="zp-btn accent" id="phSave">保存</button>
      </div>
    </div>
    <div id="phList"><table class="ad-t">
      <thead><tr><th>照片</th><th>标题</th><th>时间</th><th>地点</th><th>人物</th><th>操作</th></tr></thead>
      <tbody><?php foreach ($photos_local as $ph):
        $who = [];
        foreach ((array) ($ph['member_ids'] ?? []) as $mid) {
            $n = zp_name($members, $mid);
            if ($n !== '—') $who[] = $n;
        }
      ?><tr>
        <td><?= zp_ava_html(['name' => $ph['title'] ?? '照', 'avatar' => $ph['url'] ?? ''], 'ad-thumb ad-thumb-wide') ?></td>
        <td><?= zp_h($ph['title'] ?? '') !== '' ? zp_h($ph['title']) : '（未命名）' ?><?= trim($ph['note'] ?? '') !== '' ? '<div class="ad-muted">' . zp_h(zp_trunc($ph['note'], 26)) . '</div>' : '' ?></td>
        <td><?= trim($ph['date'] ?? '') !== '' ? zp_h($ph['date']) : '待考' ?></td>
        <td><?= trim($ph['place'] ?? '') !== '' ? zp_h($ph['place']) : '—' ?></td>
        <td><?= $who ? zp_h(implode('、', $who)) : '—' ?></td>
        <td><span class="ad-act" data-phedit="<?= zp_h($ph['id']) ?>">编辑</span><span class="ad-act del" data-phdel="<?= zp_h($ph['id']) ?>">删除</span></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </section>

  <!-- 设置 -->
  <section class="ad-panel" id="tab-settings">
    <h2>设置</h2>
    <h2 style="margin-top:0;font-size:14px;color:var(--muted)">启动页</h2>
    <div class="ad-row"><label>启用启动页</label>
      <label class="ad-switch" title="启用启动页">
        <input type="checkbox" id="su_enabled" <?= !empty($settings['startup']['enabled'])?'checked':'' ?>>
        <span class="ad-switch-track"></span>
      </label>
    </div>
    <div class="ad-row"><label>播放时机</label><select id="su_mode"><option value="first"<?= ($settings['startup']['mode']??'first')==='first'?' selected':'' ?>>首次访问</option><option value="always"<?= ($settings['startup']['mode']??'')==='always'?' selected':'' ?>>每次访问</option><option value="off"<?= ($settings['startup']['mode']??'')==='off'?' selected':'' ?>>关闭</option></select></div>
    <div class="ad-row"><label>主标题</label><input type="text" id="su_b1" value="<?= htmlspecialchars($settings['startup']['brand1'] ?? '宗谱') ?>"></div>
    <div class="ad-row"><label>副标题</label><input type="text" id="su_b2" value="<?= htmlspecialchars($settings['startup']['brand2'] ?? 'CLAN GENEALOGY') ?>"></div>
    <div class="ad-row"><label>产品行</label><input type="text" id="su_b3" value="<?= htmlspecialchars($settings['startup']['brand3'] ?? 'FAMILY TREE OS') ?>"></div>
    <div class="ad-row"><label>组织名</label><input type="text" id="su_org" value="<?= htmlspecialchars($settings['startup']['org'] ?? '家族族谱') ?>"></div>
    <div class="ad-row">
      <label>用户注册</label>
      <label class="ad-switch" title="关闭后前台只能登录，不能再注册新账号">
        <input type="checkbox" id="reg_enabled" <?= (!array_key_exists('register_enabled', $settings) || !empty($settings['register_enabled'])) ? 'checked' : '' ?>>
        <span class="ad-switch-track"></span>
      </label>
      <span class="ad-muted">默认开启；关闭后前台隐藏注册入口，注册接口也会拒绝新账号。</span>
    </div>

    <h2 style="margin-top:26px">前台菜单</h2>
    <p class="ad-muted">勾选要显示在前台顶栏的页面，拖动可调整左右顺序；「族谱管理」里启用的族谱图与下面自定义的菜单会追加在后面。</p>
    <div class="ad-chk" id="navMenuList"></div>

    <h2 style="margin-top:24px;font-size:14px;color:var(--muted)">自定义菜单</h2>
    <p class="ad-muted">可以添加任意菜单：填写名称、链接，并选择本窗口或新窗口打开。</p>
    <div id="menuList" class="ad-menus"></div>
    <div class="ad-form" id="menuForm" style="display:none">
      <input type="hidden" id="mn_id">
      <div><label>菜单名称 *</label><input id="mn_label" type="text" placeholder="如 家训"></div>
      <div><label>打开方式</label><select id="mn_target"><option value="_self">本窗口打开</option><option value="_blank">新窗口打开</option></select></div>
      <div class="full"><label>链接 *</label><input id="mn_url" type="text" placeholder="如 https://example.com 或 index.php"></div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="mnCancel">取消</button>
        <button class="zp-btn accent" id="mnSave">保存菜单</button>
      </div>
    </div>
    <div class="ad-row" style="margin-top:10px"><button class="zp-btn ghost" id="adAddMenu" type="button">添加</button></div>

    <div class="ad-row" style="justify-content:flex-end;margin-top:18px"><button class="zp-btn accent" id="setSave">保存</button></div>
  </section>

  <!-- 族谱管理 -->
  <section class="ad-panel" id="tab-trees">
    <h2>族谱图</h2>
    <div class="ad-row">
      <button class="zp-btn accent" id="adAddTree">新建</button>
      <span class="ad-muted">每张族谱图单独画、单独显示。比如「麻家」谱只显示麻家成员，「刘家」谱只显示刘家成员，互不干扰；主谱放公共成员。</span>
    </div>
    <?php if (!$has_trees): ?>
      <div class="ad-note">还没有族谱。请先点「新建」创建一张族谱，才能进入画布绘制。</div>
    <?php endif; ?>
    <div class="ad-form" id="treeForm" style="display:none">
      <input type="hidden" id="tr_id">
      <div><label>族谱名称 *</label><input id="tr_name" type="text" placeholder="如 麻家"></div>
      <div><label>链接标识（可留空）</label><input id="tr_slug" type="text" placeholder="英文/数字，如 majia"></div>
      <div class="full"><label style="display:flex;align-items:center;gap:8px;font-weight:400"><input type="checkbox" id="tr_enabled" style="width:auto" checked> 在前台菜单显示</label></div>
      <div class="full" style="display:flex;gap:10px;justify-content:flex-end">
        <button class="zp-btn ghost" id="trCancel">取消</button>
        <button class="zp-btn accent" id="trSave">保存</button>
      </div>
    </div>
    <table class="ad-t">
      <thead><tr><th>名称</th><th>标识</th><th>成员数</th><th>前台显示</th><th>操作</th></tr></thead>
      <tbody id="treeList"></tbody>
    </table>
  </section>

  <!-- 续谱审核 -->
  <section class="ad-panel" id="tab-review">
    <h2>续谱审核</h2>
    <div class="ad-row">
      <a class="zp-btn ghost" href="submit.php" style="text-decoration:none" target="_blank">前往</a>
      <span class="ad-muted">亲戚在「续谱」页提交的新增 / 修改都排在这里。批准即写进族谱，驳回只留档不删记录。</span>
    </div>
    <?php
      $fields = zp_sub_fields();
      $nof = function ($id) use ($members) { return zp_name($members, $id); };
      $curId = [];
      foreach ($members as $m) { $curId[$m['id']] = $m; }
      $pendingRows = [];
      $doneRows = [];
      foreach ($subs_local as $s) {
          if (($s['status'] ?? 'pending') === 'pending') { $pendingRows[] = $s; } else { $doneRows[] = $s; }
      }
      usort($pendingRows, fn($a, $b) => strcmp((string) ($b['submitted'] ?? ''), (string) ($a['submitted'] ?? '')));
      usort($doneRows, fn($a, $b) => strcmp((string) ($b['reviewed']['at'] ?? ''), (string) ($a['reviewed']['at'] ?? '')));
    ?>
    <?php if (!$pendingRows): ?>
      <p class="ad-muted" style="padding:14px 0">目前没有待审的提交。</p>
    <?php endif; ?>
    <?php foreach ($pendingRows as $s):
      $p = $s['payload'] ?? [];
      $isEdit = ($s['type'] ?? 'new') === 'edit';
      $t = $isEdit ? ($curId[$s['target_id'] ?? ''] ?? null) : null;
    ?>
      <article class="ad-sub" data-sub="<?= zp_h($s['id']) ?>">
        <button type="button" class="ad-sub-sum" data-sub-toggle>
          <b><?= $isEdit ? '修正 · ' . zp_h($t['name'] ?? '（原成员已删除）') : '新增 · ' . zp_h($p['name'] ?? '') ?></b>
          <span>#<?= zp_h($s['id']) ?> · <?= zp_h($s['submitted'] ?? '') ?><?= !empty($s['submitter']['name']) ? ' · ' . zp_h($s['submitter']['name']) : '' ?></span>
          <i><?= count($fields) ?> 项 · 展开</i>
        </button>
        <div class="ad-sub-body">
        <?php if (trim((string) ($s['note'] ?? '')) !== ''): ?>
          <p class="ad-sub-note">说明：<?= zp_h($s['note']) ?></p>
        <?php endif; ?>
        <table class="ad-t ad-diff">
          <thead><tr><th>字段</th><?php if ($isEdit): ?><th>现在</th><?php endif; ?><th>提交</th></tr></thead>
          <tbody>
          <?php $changed = 0; ?>
          <?php foreach ($fields as $k => $label):
            $new = $p[$k] ?? '';
            $old = $t ? ($t[$k] ?? '') : null;
            if ($isEdit && (string) zp_sub_val($k, $old, $nof) === (string) zp_sub_val($k, $new, $nof)) continue;
            $changed++;
          ?>
            <tr>
              <td class="ad-diff-k"><?= zp_h($label) ?></td>
              <?php if ($isEdit): ?><td class="ad-diff-old"><?= zp_h(zp_sub_val($k, $old, $nof)) ?></td><?php endif; ?>
              <td class="ad-diff-new"><?= zp_h(zp_sub_val($k, $new, $nof)) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($isEdit && $changed === 0): ?>
            <tr><td colspan="3" class="ad-muted">没有字段差异</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
        <div class="ad-sub-act">
          <button class="zp-btn accent" data-approve="<?= zp_h($s['id']) ?>">确认</button>
          <button class="zp-btn ghost" data-reject="<?= zp_h($s['id']) ?>">驳回</button>
        </div>
        </div>
      </article>
    <?php endforeach; ?>

    <?php if ($doneRows): ?>
      <h2 style="margin-top:24px">已处理</h2>
      <table class="ad-t">
        <thead><tr><th>编号</th><th>内容</th><th>结果</th><th>处理时间</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($doneRows, 0, 60) as $s): ?>
          <tr>
            <td class="ad-muted">#<?= zp_h($s['id']) ?></td>
            <td><?= ($s['type'] ?? 'new') === 'edit' ? '修正 · ' : '新增 · ' ?><?= zp_h($s['payload']['name'] ?? '') ?></td>
            <td><?= ($s['status'] ?? '') === 'approved' ? '已合并' : '已驳回' ?></td>
            <td class="ad-muted"><?= zp_h($s['reviewed']['at'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

  <!-- 关于 -->
  <section class="ad-panel" id="tab-about">
    <h2>关于</h2>
    <div class="ad-about">
      <div class="ad-about-head">
        <div class="ad-about-logo">B</div>
        <div>
          <h3>Branch（分支）</h3>
          <p>纪念家族事物的开源软件</p>
        </div>
      </div>
      <p class="ad-about-intro">
        Branch（分支）用于纪念家族事物：把族谱、字辈、族史、相册、家族历史、土地、坟茔与礼尚往来收在一处。
        不用数据库，所有资料都以文件保存，部署简单，适合一个家族长期自己维护。
      </p>
      <dl class="ad-about-list">
        <div><dt>许可证</dt><dd><a href="https://github.com/likeweixue/branch/blob/main/LICENSE" target="_blank" rel="noopener">MIT</a></dd></div>
        <div><dt>开发者</dt><dd>workbuddy，Trae，麻昌生（likeweixue）</dd></div>
        <div><dt>开源地址</dt><dd><a href="https://github.com/likeweixue/branch" target="_blank" rel="noopener">https://github.com/likeweixue/branch</a></dd></div>
      </dl>
    </div>
  </section>
</div>

<div class="ad-modal-mask" id="adModalMask">
  <div class="ad-modal">
    <div class="ad-modal-h"><b id="adModalTitle">编辑</b><button type="button" class="ad-modal-x" id="adModalX" aria-label="关闭">✕</button></div>
    <div class="ad-modal-body" id="adModalBody"></div>
  </div>
</div>

<div class="ad-dlg-mask" id="adDlgMask">
  <div class="ad-dlg" role="dialog" aria-modal="true" aria-labelledby="adDlgTitle">
    <div class="ad-dlg-t" id="adDlgTitle">请确认</div>
    <div class="ad-dlg-m" id="adDlgMsg"></div>
    <input class="ad-dlg-i" id="adDlgInput" type="text" style="display:none">
    <div class="ad-dlg-a">
      <button type="button" class="zp-btn ghost" id="adDlgCancel">取消</button>
      <button type="button" class="zp-btn accent" id="adDlgOk">确定</button>
    </div>
  </div>
</div>

<div class="zp-toast" id="zpToast"></div>

<script>window.ZP_ADMIN = <?= json_encode($zp_admin, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= zp_asset('assets/js/select.js') ?>"></script>
<script src="<?= zp_asset('assets/js/capsule.js') ?>"></script>
<script src="<?= zp_asset('assets/js/admin.js') ?>"></script>
</body>
</html>

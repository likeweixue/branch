<?php
/**
 * 礼尚往来：礼簿（收礼 / 送礼）与随礼记录。
 * 数据量为家庭级，直接存 JSON。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/auth.php';

/** 读取礼簿数据；首次使用时自动建两本空礼簿 */
function zp_gifts_load() {
    $raw = zp_load_json(GIFTS_FILE, null);
    $isNew = !is_array($raw);
    $d = $isNew ? ['books' => [], 'entries' => []] : $raw;
    if (!isset($d['books']) || !is_array($d['books'])) {
        $d['books'] = [];
    }
    if (!isset($d['entries']) || !is_array($d['entries'])) {
        $d['entries'] = [];
    }
    if ($isNew) {
        $now = date('Y-m-d H:i:s');
        $d['books'] = [
            ['id' => 'gb1', 'name' => '收礼簿', 'type' => 'in',  'note' => '', 'created' => $now],
            ['id' => 'gb2', 'name' => '送礼簿', 'type' => 'out', 'note' => '', 'created' => $now],
        ];
        zp_save_json(GIFTS_FILE, $d);
    }
    return $d;
}

function zp_gifts_book($data, $id) {
    foreach ($data['books'] as $b) {
        if (($b['id'] ?? '') === $id) return $b;
    }
    return null;
}

/** 当前用户能否查看礼尚往来 */
function zp_gifts_viewable($settings) {
    return zp_is_admin() || !empty($settings['gifts_public']);
}

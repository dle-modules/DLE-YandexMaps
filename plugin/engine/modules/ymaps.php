<?php
defined('DATALIFEENGINE') || exit;
if (version_compare($config['version_id'] ?? '0', '22.0', '<') || !DLEPlugins::CheckIFActive('Яндекс.Карты')) return;
require_once ENGINE_DIR.'/modules/ymaps/feed.php';
require_once ENGINE_DIR.'/modules/ymaps/view.php';

try {
    $ymSettings = ymaps\settings();
    if (!$ymSettings['field']) return;
    if (($ymMode ?? '') === 'editor') {
        ymaps\assets();
        ymaps\editor($ymSettings);
        return;
    }
    DLEXFields::Init();
    $ymField = DLEXFields::$fields['fields'][$ymSettings['field']] ?? [];
    $ymPreset = $ymSettings['presets'][$ymName ?? 'all'] ?? null;
    if (!is_array($ymPreset)) return;
    if (isset($ymId)) {
        if (!is_string($ymId) || !preg_match('/^[1-9]\d{0,8}$/D',$ymId)) return;
        $ymPreset = ['postId'=>$ymId,'limit'=>1];
    }
    $ymFilters = ymaps\filters($ymPreset,$cat_info,(int)($ymCurrent ?? 0),(int)($category_id ?? 0));
    $ymData = ymaps\collect($ymSettings,$ymFilters,$ymField);
    if (isset($ymId) && !$ymData['features']) return;
    $ymSettings['detail'] = isset($ymId);
    ymaps\render($ymSettings,$ymData,($ymMode ?? '')==='json');
} catch (Throwable $ymError) {
    if (($member_id['user_group'] ?? 0)==1) echo 'Карты · Проверьте пресет, поле и доступ к БД.';
}

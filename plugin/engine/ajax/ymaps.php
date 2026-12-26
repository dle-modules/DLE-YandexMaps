<?php
defined('DATALIFEENGINE') || exit;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
if (version_compare($config['version_id'] ?? '0','22.0','<') || !DLEPlugins::CheckIFActive('Яндекс.Карты')) {
    http_response_code(404);
    exit('{}');
}
require_once ENGINE_DIR.'/modules/ymaps/feed.php';
try {
    DLEXFields::Init();
    $ymSettings = ymaps\settings();
    $ymField = DLEXFields::$fields['fields'][$ymSettings['field']] ?? [];
    $ymName = $_GET['ymName'] ?? 'all';
    if (!is_string($ymName) || !isset($ymSettings['presets'][$ymName])) throw new InvalidArgumentException();
    foreach (['catId','ymCurrent','ymCategory'] as $ymArg) {
        if (isset($_GET[$ymArg]) && (!is_string($_GET[$ymArg]) || !preg_match('/^[1-9]\d{0,8}$/D',$_GET[$ymArg]))) throw new InvalidArgumentException();
    }
    $ymCat = (int)($_GET['catId'] ?? 0);
    $ymFilters = ymaps\filters($ymSettings['presets'][$ymName],$cat_info,(int)($_GET['ymCurrent'] ?? 0),(int)($_GET['ymCategory'] ?? $ymCat));
    if ($ymCat) $ymFilters = ymaps\narrowCategory($ymFilters,$ymCat,$cat_info);
    echo ymaps\json(ymaps\collect($ymSettings,$ymFilters,$ymField));
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo '{"error":"invalid_filter"}';
} catch (Throwable $e) {
    http_response_code(500);
    echo '{"error":"map_unavailable"}';
}
exit;

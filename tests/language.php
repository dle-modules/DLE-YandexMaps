<?php
if (PHP_SAPI!=='cli') exit;
define('DATALIFEENGINE',true);
define('ENGINE_DIR',dirname(__DIR__).'/plugin/engine');
require ENGINE_DIR.'/modules/ymaps/view.php';

function verify($condition,$message) {
    if (!$condition) throw new Exception($message);
}
$source = ymaps\dictionary('Russian');
verify(count($source)>200 && count(ymaps\LANGUAGES)===25,'incomplete baseline');
$vars = static function ($s) {
    preg_match_all('/\{\w+\}/',$s,$matches);
    sort($matches[0]);
    return $matches[0];
};
$config=['langs'=>'French','http_home_url'=>'https://example.test/'];
verify(ymaps\adminLanguage()==='French','config language');
$selected_language='../Russian';
verify(ymaps\messages()===ymaps\dictionary('English'),'unsafe language fallback');
foreach (ymaps\LANGUAGES as $selected_language) {
    $pack=ymaps\dictionary($selected_language);
    verify(array_keys($pack)===array_keys($source),$selected_language);
    foreach ($pack as $k=>$v) {
        verify(preg_match('//u',$v) && $vars($v)===$vars($source[$k]),"$selected_language $k");
        verify(ymaps\t($k)===$v,"cache $k");
    }
    $public=ymaps\browser(['field'=>'geo']+ymaps\DEFAULTS,true);
    verify(!isset($public['labels']) && !isset($public['locale']),'public editor locale');
    ob_start();
    ymaps\editor(['field'=>'geo']+ymaps\DEFAULTS);
    $html=ob_get_clean();
    $first ??= $html;
    verify($first===$html,'public editor changed');
    verify(ymaps\clientLanguage(false)['labels']['editor.copy']===$pack['editor.copy'],'editor labels');
}
echo count($source)." keys x 25 languages PASS\n";

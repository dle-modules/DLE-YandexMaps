<?php
// Run against a temporary copy. Never damage the packaged language files.
if (PHP_SAPI!=='cli') exit;
define('DATALIFEENGINE',true);
$dir=sys_get_temp_dir().'/ymaps-'.bin2hex(random_bytes(8));
mkdir($dir);
mkdir($dir.'/language');
try {
    copy(__DIR__.'/../plugin/engine/modules/ymaps/language.php',$dir.'/language.php');
    file_put_contents($dir.'/language/Russian.lng',"<?php return ['only'=>'ru','common'=>'ru'];");
    file_put_contents($dir.'/language/English.lng',"<?php return ['common'=>'en','empty'=>'en','type'=>'en'];");
    file_put_contents($dir.'/language/French.lng',"<?php return ['common'=>'fr','empty'=>'  ','type'=>[]];");
    file_put_contents($dir.'/language/German.lng',"<?php return [;");
    require $dir.'/language.php';
    $selected_language='French';
    if (ymaps\t('only')!=='ru' || ymaps\t('common')!=='fr' || ymaps\t('empty')!=='en'
        || ymaps\t('type')!=='en' || ymaps\t('missing')!=='[missing]') throw new Exception('partial dictionary');
    foreach (['German','Polish','../Russian'] as $selected_language) {
        if (ymaps\t('common')!=='en' || ymaps\t('only')!=='ru') throw new Exception($selected_language);
    }
    echo "Fallback PASS\n";
} finally {
    foreach (glob($dir.'/language/*.lng') as $path) unlink($path);
    unlink($dir.'/language.php');
    rmdir($dir.'/language');
    rmdir($dir);
}

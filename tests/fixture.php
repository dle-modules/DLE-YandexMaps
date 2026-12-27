<?php
if (PHP_SAPI!=='cli') exit;
define('DATALIFEENGINE',true);
define('ENGINE_DIR',dirname(__DIR__).'/plugin/engine');
require ENGINE_DIR.'/modules/ymaps/view.php';
class DLEPlugins {static function CheckIFActive($name){return true;}}
class DLEXFields {
    public static $fields=['fields'=>['geo'=>['description'=>'Точка','type'=>'text']]];
    static function Init(){}
}
function echoheader(...$args){}
function echofooter(){}
$member_id=['user_group'=>1];
$is_loged_in=true;
$dle_login_hash='test';
$_SERVER['REQUEST_METHOD']='GET';
$selected_language=$argv[3] ?? 'Russian';
$config=['version_id'=>'22.0','admin_path'=>'test.php','http_home_url'=>'https://example.test/'];
$cat_info=[1=>['name'=>'Город']];
if ($argv[1]==='localized') {
    ymaps\editor(['field'=>'geo','editor'=>false]+ymaps\DEFAULTS,true);
    echo '<input type="text" name="xfield[geo]">';
}
if (in_array($argv[1],['admin','localized'],true)) {
    require ENGINE_DIR.'/inc/ymaps.php';
    exit;
}
$c=['key'=>$argv[2]??'','field'=>'geo','editor'=>true]+ymaps\DEFAULTS;
if (in_array($argv[1],['mmapps','openlayers'],true)) {
    $config['http_home_url']='http://localhost:39124/';
    $c['profiles']=ymaps\profiles();
    $c['profiles'][$argv[1]]['styles'][1]=['iconId'=>'human'];
    $c=ymaps\effective($c,$argv[1]);
    $c['cluster']=($argv[2]??'')!=='plain';
    $items=[];
    foreach ([37.62,37.62,37.6203,37.6207] as $i=>$lon) {
        $items[]=['id'=>$i+1,'type'=>'Feature','geometry'=>['type'=>'Point','coordinates'=>[$lon,55.75]],
            'properties'=>['url'=>'/news/'.($i+1),'title'=>'Точка '.($i+1),'style'=>$c['styles'][$i%2],'zoom'=>12]];
    }
    ymaps\render(['detail'=>true]+$c,['type'=>'FeatureCollection','features'=>$items],false);
    ymaps\editor($c);
    echo '<input type="text" name="xfield[geo]">';
    exit;
}
if ($argv[1]==='card') {
    $c['editorPopup']=true;
    $c['controls'][]='searchControl';
    $c['styles'][4]=['preset'=>'islands#redIcon'];
    echo '<select name="category[]"><option value="4">Test</option></select>';
    ymaps\editor($c);
    echo '<input type="text" name="xfield[geo]">';
    echo '<div data-ym-card data-ym-popup><template data-ym-balloon><strong>Кафе</strong><img src="https://example.test/a.jpg" onerror="bad()"><a href="javascript:bad()">X</a></template>';
    ymaps\render(['detail'=>true]+$c,['features'=>[['id'=>1,'geometry'=>['coordinates'=>[37.62,55.75]],'properties'=>['title'=>'Москва','url'=>'/news','zoom'=>12,'style'=>[]]]],'truncated'=>false],false);
    echo '</div>';
    ymaps\render(['remote'=>'https://example.test/index.php?controller=ajax&mod=ymaps']+$c,['features'=>[],'truncated'=>false],false);
    exit;
}
ymaps\editor($c);
echo '<input type="text" name="xfield[geo]" value="broken">';
foreach (explode(',',$argv[1]) as $n) {
    $items=[];
    for ($i=1;$i<=(int)$n;$i++) {
        $items[]=['id'=>$i,'geometry'=>['coordinates'=>[42,0]],'properties'=>['url'=>'/index.php?newsid='.$i,'zoom'=>0,'style'=>[],'title'=>'</script>{title}[hide]" &']];
    }
    ymaps\render($c,['type'=>'FeatureCollection','features'=>$items,'truncated'=>false],false);
}

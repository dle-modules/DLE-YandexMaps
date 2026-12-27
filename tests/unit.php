<?php
define('DATALIFEENGINE',true);
define('ENGINE_DIR',dirname(__DIR__).'/plugin/engine');
require ENGINE_DIR.'/modules/ymaps/view.php';
use function ymaps\{point,ids,filters,canView,validate};
function check($ok){if (!$ok) throw new Exception('Failed line '.debug_backtrace()[0]['line']);}
function rejects($fn){try{$fn();}catch(Throwable $e){return;}throw new Exception('Expected rejection');}
check(point('{"lat":"0","lon":0,"zoom":0}')===['lat'=>0.0,'lon'=>0.0,'zoom'=>0.0]);
foreach (['',null,'{}','bad',[],false,42,['lat'=>91],['lat'=>INF],['lat'=>0,'lon'=>181,'zoom'=>0],['lat'=>1,'lon'=>2,'zoom'=>0.5]] as $v) check(point($v)===null);
check(ids('1,2-3,this',4)===[1=>1,2=>2,3=>3,4=>4]);
foreach (['1-99999999','1 OR 1','this','0','5-3'] as $v) rejects(fn()=>ids($v));
$cats=[1=>['parentid'=>2],2=>['parentid'=>1]];
$f=filters(['catId'=>'this','notCatId'=>'2','subcats'=>true],$cats,0,1);
check(count($f['catId'])===2 && count($f['notCatId'])===1);
$field=['type'=>'text','allow_view_usergroups'=>'1,3'];
check(canView($field,1) && !canView($field,5) && !canView([],1));
$p=['user_hash'=>'secret','field'=>'geo','styles'=>'{"0":{"iconImageHref":"/public/ymaps/a.png","iconImageSize":[20,30],"iconImageOffset":[0,-30]}}','presets'=>'{"all":{"limit":5}}'];
$c=validate($p,['geo'=>$field],[]);
check(!isset($c['user_hash']) && $c['styles'][0]['iconImageOffset'][0]===0);
rejects(fn()=>validate(['styles'=>str_replace('a.png','../a.png',$p['styles'])]+$p,['geo'=>$field],[]));
rejects(fn()=>validate(['presets'=>'{"all":{"limit":10001}}']+$p,['geo'=>$field],[]));
$extra=['rulerControl','trafficControl','routeButtonControl'];
check(validate(['controls'=>[...$extra,'bad']]+$p,['geo'=>$field],[])['controls']===$extra);
$custom=['styles'=>'{"0":{"iconId":"human"}}','icons'=>json_encode(ymaps\DEFAULTS['icons'])]+$p;
check(validate($custom,['geo'=>$field],[])['styles'][0]['iconId']==='human');
rejects(fn()=>validate(['icons'=>'{}']+$custom,['geo'=>$field],[]));
rejects(fn()=>validate(['icons'=>str_replace('pin-human.png','../bad.png',$custom['icons'])]+$custom,['geo'=>$field],[]));
require ENGINE_DIR.'/modules/ymaps/card.php';
class DLEXFields {
    public static $fields=['fields'=>['private'=>['allow_view_usergroups'=>'1'],'public'=>['type'=>'text']]];
    static function Merge($raw,$lang=''){return $raw;}
}
check(ymaps\cardImages('<img src="/placeholder.png" data-src="/a.jpg"><img src="data:image/gif;base64,AA" data-src="/b.png"><img DATA-SRC="/c.webp" src="/c.jpg">')===['/a.jpg','/b.png','/c.webp']);
check(ymaps\cardImages('<img alt=" data-src=\'/wrong.png\' " src="/ok.png"><img data-src="" src="/b.gif">')===['/ok.png','/b.gif']);
function clear_content($text,$limit){return substr(strip_tags($text),0,$limit);}
$member_id=['user_group'=>5];
$user_group=[5=>['allow_hide'=>false]];
$row=['category'=>'1','short_story'=>'[hide=1]<img src="/secret.jpg">[/hide]<img src="/a.png"><img src="/a.png">',
    'full_story'=>'<dlehide data-allowed-groups="1"><img src="/secret2.png"></dlehide><img src="/b.webp?v=2">',
    'xfields'=>['private'=>'<img src="/secret3.png">','public'=>'<img src="/visible.gif">']];
check(ymaps\cards('[ymaps]{full-story limit="5"}[/ymaps]',['full_story'=>'Hello world']+$row)==='{full-story limit="5"}');
check(ymaps\cards('[ymaps]{short-story limit="5"}|{full-story limit="4"}[/ymaps]',
    ['short_story'=>'Hello world','full_story'=>'[hide=1]secret[/hide]Text']+$row)==='Hello|Text');
check(ymaps\cards('{image-1}[ymaps]{image-1}|{image-2}|{image-3}|{fullimage-1}[/ymaps]',$row)==='{image-1}/a.png|/a.png|/visible.gif|/b.webp?v=2');
check(ymaps\cards('[ymaps][image-1]A[/image-1][not-image-1]B[/not-image-1][not-fullimage-2]C[/not-fullimage-2][/ymaps]',$row)==='AC');
check(ymaps\cards('[ymaps][not-image-4][fullimage-1]D[/fullimage-1][/not-image-4][/ymaps]',$row)==='D');
check(ymaps\cards('[ymaps]{fullimage-2}[/ymaps]',$row)==='{THEME}/dleimages/no_image.jpg');
$member_id['user_group']=1;
check(ymaps\cards('[ymaps]{image-1}|{fullimage-1}[/ymaps]',$row)==='/secret.jpg|/secret2.png');
$groupFilter=filters(['catId'=>'1-2','notCatId'=>'2'],[],0,0);
check(ymaps\narrowCategory($groupFilter,1,$cats)['catId']===[1=>1]);
rejects(fn()=>ymaps\narrowCategory($groupFilter,2,$cats));
rejects(fn()=>ymaps\narrowCategory($groupFilter,3,$cats));
$color=['styles'=>'{"0":{"preset":"islands#circleIcon","iconColor":"#abcdef"}}']+$p;
check(validate($color,['geo'=>$field],[])['styles'][0]['iconColor']==='#abcdef');
rejects(fn()=>validate(['styles'=>str_replace('#abcdef','red',$color['styles'])]+$p,['geo'=>$field],[]));
foreach (ymaps\MARKER_COLORS as $name=>$_) foreach (ymaps\MARKER_FAMILIES as $suffix=>$caption) {
    $preset='islands#'.$name.$suffix;
    check(validate(['styles'=>json_encode([['preset'=>$preset]])]+$p,['geo'=>$field],[])['styles'][0]['preset']===$preset);
}
rejects(fn()=>validate(['styles'=>'{"0":{"preset":"islands#blueIcon","iconColor":"#abcdef"}}']+$p,['geo'=>$field],[]));
$config=['http_home_url'=>'https://example.test/'];
$profiles=ymaps\profiles();
$profiles['mmapps']['styles'][1]=['iconId'=>'human'];
$post=['provider'=>'openlayers','editorProvider'=>'mmapps','profiles'=>json_encode($profiles),'key'=>'only-yandex']+$custom;
$cfg=validate($post,['geo'=>$field],$cats);
foreach (ymaps\PROVIDERS as $site=>$_) foreach (ymaps\PROVIDERS as $editor=>$_label) {
    $out=ymaps\effective($cfg,$site);
    $out['editorOptions']=ymaps\effective($cfg,$editor);
    foreach ([false,true] as $editing) {
        $view=ymaps\browser($out,$editing);
        $name=$editing?$editor:$site;
        check($view['provider']===$name);
        check(isset($view['key'])===(!$editing && $name==='yandex'));
        if ($name!=='yandex') check($view['style']===['preset'=>'native:'.$name]);
        if ($editing && $name==='mmapps') check($view['styles'][1]['iconImageHref']==='/public/ymaps/pin-human.png');
    }
}
foreach (['islands#redIcon','native:mmapps'] as $invalid) {
    $profiles['openlayers']['styles'][0]=['preset'=>$invalid];
    rejects(fn()=>validate(['profiles'=>json_encode($profiles)]+$post,['geo'=>$field],$cats));
}
rejects(fn()=>validate(['provider'=>'other']+$post,['geo'=>$field],$cats));
echo "PHP PASS\n";

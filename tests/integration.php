<?php
// Only inside the disposable Linux container with a dedicated empty MySQL.
if (PHP_SAPI!=='cli' || !is_file('/dle.zip') || !is_file('/.dockerenv')) exit(2);
define('DATALIFEENGINE',true);
define('ROOT_DIR','/tmp/upload');
define('ENGINE_DIR',ROOT_DIR.'/engine');
define('SECURE_AUTH_KEY','fixture');
define('PREFIX','ymtest');
define('USERPREFIX',PREFIX);
define('COLLATE','utf8mb4');
$z = new ZipArchive;
$z->open('/dle.zip');
foreach (['install.php','engine/modules/show.full.php','engine/skins/default.skin.php','engine/inc/plugins.php','engine/ajax/editnews.php','engine/classes/urls.class.php','engine/modules/addnews.php','engine/classes/templates.class.php','engine/modules/functions.php','engine/classes/htmlpurifier/HTMLPurifier.standalone.php','engine/inc/include/functions.inc.php','engine/ajax/plugins.php','engine/classes/antivirus.class.php','engine/classes/parse.class.php','engine/classes/plugins.class.php','engine/classes/zipextract.class.php','engine/classes/mysql.php','engine/classes/xfields.class.php','engine/inc/addnews.php','engine/inc/editnews.php','engine/inc/include/init.php'] as $path) {
    $z->extractTo('/tmp','upload/'.$path);
}
chdir(ROOT_DIR);
mkdir('engine/data',0755,true);
touch('engine/data/dbconfig.php');
$config = ['version_id'=>'22.0','display_php_errors'=>true,'allow_alt_url'=>0,'allow_cache'=>true,'cache_type'=>0,'clear_cache'=>0,'allow_plugins'=>true,'http_home_url'=>'http://localhost/','skin'=>'custom','allow_multi_category'=>true];
require 'engine/classes/plugins.class.php';
require 'engine/classes/zipextract.class.php';
require 'engine/classes/xfields.class.php';
error_reporting(E_ALL);
function check($ok,$msg='assertion') {if (!$ok) throw new Exception($msg);}
$db = new db;
$db->connect('root','','ymtest','127.0.0.1');
$schema = file_get_contents('install.php');
foreach (['post','post_extras','post_extras_cats','admin_sections','post_lang','plugins','plugins_files','plugins_logs','admin_logs'] as $table) {
    check(preg_match('~CREATE TABLE (?:IF NOT EXISTS )?" \. PREFIX \. "_'.$table.' \(.*?ENGINE=InnoDB[^"]*~s',$schema,$match),$table);
    $ddl = str_replace('" . PREFIX . "',PREFIX,$match[0]);
    $ddl=preg_replace('~^.*\$sort_index.*$~m','',$ddl);
    $db->query("DROP TABLE IF EXISTS ymtest_$table");
    $db->query($ddl);
}
mkdir('language');
mkdir('engine/cache/system',0755,true);
$proc=proc_open(['php','-S','127.0.0.1:8383','/repo/tests/upload.php'],[1=>STDERR,2=>STDERR],$pipes);
try {
    usleep(250000);
    $answer=shell_exec('curl -sS -e http://127.0.0.1:8383/custom.php?mod=plugins -F pluginfile=@/repo/dist/ymaps.zip -F user_hash=test http://127.0.0.1:8383/');
    check(str_contains($answer,'"succes"'),substr(strip_tags($answer),0,500));
    $meta=$db->super_query("SELECT dleversion,versioncompare,notice FROM ymtest_plugins");
    foreach (['21.0'=>false,'22.0'=>true,'22.1'=>true,'23.0'=>true] as $v=>$expected) {
        check(version_compare($v,$meta['dleversion'],$meta['versioncompare'])===$expected);
    }
    check(str_contains($meta['notice'],'fullstory.tpl'));
    check(is_file('public/ymaps/map.js'));
    check($db->super_query("SELECT COUNT(*) n FROM ymtest_plugins_files")['n']==13);
    check($db->super_query("SELECT active FROM ymtest_plugins")['active']==1);
    $form=['field'=>'geo','key'=>'','styles'=>'{"0":{"preset":"islands#blueIcon"}}','presets'=>'{"all":{"limit":5}}','complete'=>'1'];
    require_once 'engine/modules/ymaps/view.php';
    foreach (ymaps\LANGUAGES as $language) check(count(ymaps\dictionary($language))>200,$language);
    foreach (ymaps\LANGUAGES as $language) {
        $core=$z->getFromName("upload/language/$language/adminpanel.lng");
        check(preg_match("~'language_code'\\s*=>\\s*['\"]([a-z]+)['\"]~",$core,$match),$language);
        $code=$match[1];
        $response=shell_exec("curl -sS -e http://127.0.0.1:8383/custom.php?mod=plugins -d 'action=docview&id=1&user_hash=test&testLanguage=$code' http://127.0.0.1:8383/");
        $doc=json_decode($response,true)['content'] ?? '';
        check(str_contains($doc,'fullstory.tpl') && !str_contains($doc,'[lang=') && substr_count($doc,'ymMode=')===3,$language.substr(strip_tags($response),0,300));
        if ($language!=='Russian') check(str_contains(html_entity_decode($doc),ymaps\dictionary($language)['doc.article']),$language);
    }
    echo "25 DLE documents PASS\n";
    $fresh=ymaps\settings(false);
    check($fresh['provider']==='openlayers' && $fresh['editorProvider']==='auto');
    check(ymaps\browser(ymaps\settings(),true)['provider']==='openlayers');
    check(!is_file(ymaps\FILE_NAME));
    $form+=['provider'=>'yandex','editorProvider'=>'auto','profiles'=>json_encode(ymaps\profiles())];
    foreach (['engines.js','vendor/supercluster.js','vendor/openlayers.js','vendor/openlayers.css','vendor/openlayers.txt'] as $file)
        check(is_file('public/ymaps/'.$file),$file);
    foreach (['guest'=>'test','invalid'=>'bad','admin'=>'test'] as $url=>$token) {
        $body=escapeshellarg(http_build_query($form+['user_hash'=>$token]));
        $response=shell_exec("curl -sS -d $body http://127.0.0.1:8383/$url");
        clearstatcache();
        check(is_file('engine/data/ymaps.json')===($url==='admin'),$url.substr(strip_tags($response),0,100));
    }
    check(!str_contains(file_get_contents('engine/data/ymaps.json'),'user_hash'));
    $baseline=ymaps\settings(false);
    foreach (ymaps\LANGUAGES as $language) {
        $messages=ymaps\dictionary($language);
        $payload=['testLanguage'=>$language,'user_hash'=>'test','provider'=>'openlayers']+$form;
        foreach (['settings.saved'=>$payload,'error.center'=>['height'=>'0']+$payload] as $key=>$post) {
            $body=escapeshellarg(http_build_query($post));
            $html=shell_exec("curl -sS -d $body http://127.0.0.1:8383/admin");
            check(str_contains($html,ymaps\h($messages[$key])),"$language $key");
        }
        $json=shell_exec("curl -sS -F testLanguage=$language -F user_hash=test -F ymIcon=@/repo/tests/fixture.php http://127.0.0.1:8383/admin");
        check((json_decode($json,true)['error'] ?? null)===$messages['error.dimensions'],"$language upload");
        $expected=array_replace($baseline,['provider'=>'openlayers']);
        check(ymaps\settings(false)===$expected,"$language values");
    }
    echo "25 admin forms and validation errors PASS\n";
    foreach (array_keys(ymaps\PROVIDERS) as $name) {
        $saved=ymaps\settings(false);
        $saved['provider']=$name;
        $saved['editorProvider']='yandex';
        ymaps\save($saved);
        check(ymaps\settings()['provider']===$name && ymaps\settings()['editorOptions']['provider']==='yandex');
    }
    echo "New install and saved providers PASS\n";
    $v41=json_decode(file_get_contents(ymaps\FILE_NAME),true);
    $v41['profiles']['leaflet']=$v41['profiles']['openlayers'];
    $v41['profiles']['leaflet']['height']=532;
    $v41['profiles']['leaflet']['styles']=[['preset'=>'native:leaflet'],['iconId'=>'human']];
    unset($v41['profiles']['openlayers']);
    $v41['editorProvider']='leaflet';
    $v41['provider']='leaflet';
    file_put_contents(ymaps\FILE_NAME,json_encode($v41));
    $updated=ymaps\settings(false);
    check($updated['provider']==='openlayers' && $updated['editorProvider']==='openlayers' && $updated['profiles']['openlayers']['styles'][0]['preset']==='native:openlayers');
    check(!isset($updated['profiles']['leaflet']) && $updated['profiles']['openlayers']['height']===532);
    check($updated['profiles']['openlayers']['styles'][1]['iconId']==='human');
    $v41['profiles']['openlayers']=ymaps\profiles()['openlayers'];
    $v41['profiles']['openlayers']['height']=666;
    file_put_contents(ymaps\FILE_NAME,json_encode($v41));
    check(ymaps\settings(false)['profiles']['openlayers']['height']===666);
    echo "4.1 profile migration PASS\n";
    $legacy=json_decode(file_get_contents(ymaps\FILE_NAME),true);
    unset($legacy['schema'],$legacy['profiles'],$legacy['provider'],$legacy['editorProvider']);
    $legacy['key']='old-domain-key';
    $legacy['center']=['lat'=>0,'lon'=>0,'zoom'=>0];
    $legacy['controls']=[];
    $legacy['cluster']=false;
    $original=json_encode($legacy);
    file_put_contents(ymaps\FILE_NAME,$original);
    $before=ymaps\browser(ymaps\settings());
    check($before['provider']==='yandex' && file_get_contents(ymaps\FILE_NAME)===$original);
    $selection=ymaps\settings(false);
    $selection['schema']=2;
    $selection['provider']='openlayers';
    $selection['editorProvider']='mmapps';
    ymaps\save($selection);
    check(file_get_contents(ymaps\FILE_NAME.'.v1.bak')===$original);
    check(ymaps\browser(ymaps\settings())['style']['preset']==='native:openlayers');
    check(ymaps\browser(ymaps\settings(),true)['style']['preset']==='native:mmapps');
    $selection['provider']='yandex';
    ymaps\save($selection);
    check(ymaps\browser(ymaps\settings())===$before);
    echo "Migration PASS\n";
    echo "Admin POST PASS\n";
    echo "DLE upload PASS\n";
} finally {proc_terminate($proc);}
$fs = new dle_zip_extract('/repo/dist/ymaps.zip');
$fs->skip_index[] = 0;
$fs->is_plugin = true;
$fs->ExtractZipArchive();
check(!$fs->errors_list);
$xml = simplexml_load_string($fs->zip->getFromName('ymaps.xml'));
foreach (['mysqlenable','mysqlupgrade','mysqlenable','mysqldisable','mysqlenable','mysqldelete','mysqlenable'] as $key) {
    $db->query(str_replace('{prefix}',PREFIX,(string)$xml->$key));
    check($db->super_query('SELECT COUNT(*) n FROM ymtest_admin_sections')['n']==(in_array($key,['mysqlenable','mysqlupgrade'])?1:0));
}
$section=$db->super_query("SELECT title,icon FROM ymtest_admin_sections WHERE name='ymaps'");
check($section['title']==='Яндекс.Карты' && str_starts_with($section['icon'],'<symbol'));
$apply = new ReflectionMethod(DLEPlugins::class,'applymod');
foreach ($xml->file as $file) {
    $name = (string)$file['name'];
    $src = file_get_contents($name);
    foreach ($file->operation as $op) {
        check(substr_count($src,(string)$op->searchcode)===1,$name);
        $src = $apply->invoke(null,$name,$src,['action'=>(string)$op['action'],'replacecount'=>0,'searchcount'=>1,'searchcode'=>(string)$op->searchcode,'replacecode'=>(string)$op->replacecode]);
    }
    if ($name==='engine/inc/plugins.php') check(substr_count($src,'?mod=ymaps')===1);
    elseif ($name==='engine/inc/include/functions.inc.php') check(substr_count($src,"ymaps\\t('plugin.name')")===1);
    elseif ($name==='engine/skins/default.skin.php') check(substr_count($src,"\$icons['ymaps'] = \$icon;")===1);
    elseif ($name==='engine/modules/show.full.php') check(substr_count($src,'ymaps\cards')===1);
    else check(substr_count($src,'ymaps\checkSubmission')===1);
    file_put_contents('/tmp/check.php',$src);
    passthru('php -l /tmp/check.php',$rc);
    check(!$rc);
}
require 'engine/modules/functions.php';
require_once 'engine/classes/urls.class.php';
file_put_contents('engine/data/rules.json','{}');
check(DLEPlugins::CheckIFActive('Яндекс.Карты'),'inactive');
foreach (['addnews','editnews'] as $name) {
    $compiled=DLEPlugins::Check(ENGINE_DIR.'/inc/'.$name.'.php');
    check(substr_count(file_get_contents($compiled),'ymaps\\editor')===1,'compiled editor');
    passthru('php -l '.escapeshellarg($compiled),$status);
    check(!$status);
}
require 'engine/modules/ymaps/feed.php';
class DLELanguage {public static $folder=''; static function All($all=false){return [];} static function Get(){return [];} static function CacheKey($key){return $key;}}
$is_logged=false;
DLEXFields::$fields=['fields'=>['geo'=>['type'=>'text']]];
$_TIME=time();
$member_id=['user_group'=>5];
$user_group=[5=>['allow_cats'=>'all','not_allow_cats'=>'']];
$c=['field'=>'geo']+ymaps\DEFAULTS;
$f=ymaps\filters([],[],0,0);
function runMap($n,$filter=null) {
    global $db,$c,$f;
    $start=microtime(true);
    $q=$db->query_num;
    $out=ymaps\collect($c,$filter??$f,['type'=>'text']);
    check(count($out['features'])===$n,"expected $n, got ".count($out['features']));
    printf("%d points %.1f ms %d sql %d bytes %d MiB peak\n",$n,1000*(microtime(true)-$start),$db->query_num-$q,strlen(ymaps\json($out)),memory_get_peak_usage(true)/1048576);
}

$fixture=['name'=>'geo','type'=>'text','description'=>'Map','safe_mode'=>1,'not_required'=>1,'category'=>'','allow_add_usergroups'=>'','use_as_links'=>0,'min'=>0,'max'=>0,'hint'=>'','default'=>'','disabled'=>false,'dynamic'=>false];
DLEXFields::$fields=['fields'=>['geo'=>$fixture]];
$_POST=['xfield'=>['geo'=>'{"lat":0,"lon":70.12345678,"zoom":0}']];
error_reporting(E_ERROR);
ymaps\save($c);
$parsed=DLEXFields::Parse();
ymaps\checkSubmission();
$xf=$parsed['filecontents'];
check(!DLEXFields::$error && $xf,'DLE parse');
$html=DLEXFields::FieldsList(['autor'=>'A','id'=>1,'xfields'=>stripslashes($xf)])['fields']['geo'];
$dom=new DOMDocument;
$dom->loadHTML($html);
$input=$dom->getElementsByTagName('input')->item(0);
check($input && $input->getAttribute('name')==='xfield[geo]' && ymaps\point($input->getAttribute('value'))['lon']===70.12345678,'reopen');
$_POST['xfield']['geo']='';
check(DLEXFields::Parse(stripslashes($xf))['filecontents']==='','delete');
error_reporting(E_ALL);
$_POST['xfield']['geo']='{"lat":-95,"lon":0,"zoom":0}';
ymaps\checkSubmission();
check((bool)DLEXFields::$error,'bad latitude');
echo "DLE field PASS\n";
$last=0;
foreach ([0,1,2,1000,10000] as $n) {
    for ($i=$last+1;$i<=$n;) {
        $rows=[];
        while ($i<=$n && count($rows)<500) $rows[]="(".($i++).",'A','1','','$xf','','',1)";
        $db->query("INSERT INTO ymtest_post (id,title,category,short_story,xfields,full_story,keywords,approve) VALUES ".implode(',',$rows));
    }
    $db->query("INSERT INTO ymtest_post_extras(news_id) SELECT id FROM ymtest_post WHERE id>$last");
    $last=$n;
    runMap($n);
    runMap($n);
}
$db->query("UPDATE ymtest_post_extras SET access='5:3' WHERE news_id=1");
$db->query("UPDATE ymtest_post_extras SET need_pass=1 WHERE news_id=2");
$db->query("UPDATE ymtest_post_extras SET allowed_country='RU' WHERE news_id=3");
$db->query("UPDATE ymtest_post SET approve=0 WHERE id=4");
$db->query("UPDATE ymtest_post SET date='2099-01-01' WHERE id=5");
$db->query("UPDATE ymtest_post SET xfields='geo|broken' WHERE id=6");
runMap(9994);
runMap(5,ymaps\filters(['limit'=>5,'startFrom'=>2],[],0,0));
$limited=ymaps\collect($c,ymaps\filters(['limit'=>1,'startFrom'=>1],[],0,0),['type'=>'text']);
check($limited['truncated'] && $limited['features'][0]['id']===9999);
$member_id['user_group']=1;
$user_group[1]=$user_group[5];
runMap(9995);
$member_id['user_group']=5;
runMap(9994);
$user_group[5]['not_allow_cats']='1';
runMap(0);
$user_group[5]['not_allow_cats']='';
$db->query('INSERT INTO ymtest_post_extras_cats(news_id,cat_id) SELECT id,1 FROM ymtest_post');
runMap(3,ymaps\filters(['postId'=>'1-10','catId'=>'1','notPostId'=>'7'],[],0,0));
require 'engine/classes/templates.class.php';
$config['admin_path']='custom.php';
$cat_info=[1=>['parentid'=>0,'name'=>'City']];
$category_id=1;
$tpl=(new ReflectionClass(dle_template::class))->newInstanceWithoutConstructor();
$tpl->include_mode='php';
$tpl->template=$tpl->copy_template='';
ymaps\save($c);
function loadMap($params) {
    global $tpl;
    return $tpl->load_file(['','engine/modules/ymaps.php?'.$params]);
}
check(str_contains(loadMap('ymId=7'),'http://localhost/index.php?newsid=7'),'detail');
check(str_contains(loadMap('ymMode=remote&ymName=all'),'index.php?controller=ajax'),'remote');
check(loadMap('ymId=1')==='','protected detail');
$user_group[5]['not_allow_cats']='1';
check(loadMap('ymId=7')==='','stale permission');
$user_group[5]['not_allow_cats']='';
$db->query("UPDATE ymtest_post SET title='Changed' WHERE id=7");
check(str_contains(loadMap('ymMode=json&ymId=7'),'Changed'),'cache');
$db->query("UPDATE ymtest_post SET xfields='geo|{\\\"lat\\\":9,\\\"lon\\\":5,\\\"zoom\\\":0}' WHERE id=7");
check(str_contains(loadMap('ymMode=json&ymId=7'),'[5,9]'),'new point');
$db->query("UPDATE ymtest_post SET approve=0 WHERE id=7");
check(loadMap('ymId=7')==='','moderation');
$db->query("UPDATE ymtest_post SET approve=1 WHERE id=7");
DLEXFields::$fields['fields']['geo']['allow_view_usergroups']='1';
check(loadMap('ymId=7')==='','field permission');
DLEXFields::$fields['fields']['geo']=$fixture;
$db->query("UPDATE ymtest_post SET xfields='' WHERE id=7");
check(loadMap('ymId=7')==='','no point');
check(str_contains(loadMap('ymId=7&ymFallback=center'),'37.62'),'center fallback');

for ($i=10001;$i<=20500;$i+=500) {
    $rows=[];
    for ($k=$i;$k<$i+500;$k++) $rows[]="($k,'B','1','','geo|broken','','',1)";
    $db->query("INSERT INTO ymtest_post (id,title,category,short_story,xfields,full_story,keywords,approve) VALUES ".implode(',',$rows));
}
$db->query("INSERT INTO ymtest_post_extras(news_id) SELECT id FROM ymtest_post WHERE id>10000");
$start=microtime(true);
$queries=$db->query_num;
$window=ymaps\collect($c,$f,$fixture);
check($window['truncated'] && $db->query_num-$queries===40,'candidate limit');
printf("20500 candidates %.1f ms %d sql %d bytes %d MiB peak\n",1000*(microtime(true)-$start),$db->query_num-$queries,strlen(ymaps\json($window)),memory_get_peak_usage(true)/1048576);
echo "Template PASS\n";
print_r($db->super_query('EXPLAIN '.ymaps\queryText($f,0,'2026-01-01','',true),true));
echo "PASS\n";

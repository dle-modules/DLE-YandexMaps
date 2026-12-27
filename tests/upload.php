<?php
if (PHP_SAPI!=='cli-server' || !is_file('/.dockerenv') || !is_file('/dle.zip')) exit;
define('DATALIFEENGINE',true);
define('ROOT_DIR','/tmp/upload');
define('ENGINE_DIR',ROOT_DIR.'/engine');
define('PREFIX','ymtest');
define('USERPREFIX',PREFIX);
define('COLLATE','utf8mb4');
define('SECURE_AUTH_KEY','fixture');
$config = ['version_id'=>'22.0','display_php_errors'=>true,'allow_plugins'=>true,'http_home_url'=>'http://localhost/','admin_path'=>'custom.php','skin'=>'custom'];
require ENGINE_DIR.'/classes/plugins.class.php';
error_reporting(E_ERROR); $db=new db;
$db->connect('root','','ymtest','127.0.0.1');
$member_id=['user_group'=>1,'name'=>'fixture'];
$_TIME=time();
$_IP='127.0.0.1';
$dle_login_hash='test';
if (isset($_POST['testLanguage']) && preg_match('/^[a-z]{2}$/D',$_POST['testLanguage'])) {
    $lang=['language_code'=>$_POST['testLanguage']];
}
if ($_SERVER['REQUEST_URI']!=='/') {
    if ($_SERVER['REQUEST_URI']==='/guest') $member_id['user_group']=5;
    $selected_language=$_POST['testLanguage'] ?? 'Russian';
    $is_loged_in=true;
    $cat_info=[];
    DLEXFields::$fields=['fields'=>['geo'=>['description'=>'Map','type'=>'text']]];
    function echoheader(...$args){}
    function echofooter(){}
    require ENGINE_DIR.'/inc/ymaps.php';
    return;
}
require ENGINE_DIR.'/inc/include/functions.inc.php';
require ENGINE_DIR.'/ajax/plugins.php';

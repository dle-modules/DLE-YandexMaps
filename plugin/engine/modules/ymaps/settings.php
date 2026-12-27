<?php
namespace ymaps;
defined("DATALIFEENGINE") || exit;

require_once __DIR__.'/model.php';

const FILE_NAME = ENGINE_DIR.'/data/ymaps.json';
const DEFAULTS = [
    'key'=>'', 'field'=>'', 'height'=>420, 'center'=>['lat'=>55.75,'lon'=>37.62,'zoom'=>10],
    'controls'=>['zoomControl','fullscreenControl','typeSelector'], 'cluster'=>true, 'editor'=>false, 'editorPopup'=>false,
    'styles'=>[0=>['preset'=>'islands#blueDotIcon']],
    'icons'=>[
        'blue1'=>['name'=>'Голубая метка · 55 px','iconImageHref'=>'/public/ymaps/pin-blue1.png','iconImageSize'=>[30,55],'iconImageOffset'=>[-15,-55]],
        'blue2'=>['name'=>'Голубая метка · 48 px','iconImageHref'=>'/public/ymaps/pin-blue2.png','iconImageSize'=>[30,48],'iconImageOffset'=>[-15,-48]],
        'blue3'=>['name'=>'Голубая метка · 41 px','iconImageHref'=>'/public/ymaps/pin-blue3.png','iconImageSize'=>[30,41],'iconImageOffset'=>[-15,-41]],
        'human'=>['name'=>'Человек','iconImageHref'=>'/public/ymaps/pin-human.png','iconImageSize'=>[30,48],'iconImageOffset'=>[-15,-48]]
    ],
    'presets'=>['all'=>['limit'=>10000]],
    'hint'=>'{title}', 'label'=>'', 'balloon'=>'{title} · №{id}'
];
const MARKER_COLORS = ['blue'=>'color.blue','red'=>'color.red','green'=>'color.green','orange'=>'color.orange','violet'=>'color.violet','gray'=>'color.gray',
    'black'=>'color.black','brown'=>'color.brown','darkBlue'=>'color.darkBlue','darkGreen'=>'color.darkGreen','darkOrange'=>'color.darkOrange',
    'lightBlue'=>'color.lightBlue','night'=>'color.night','olive'=>'color.olive','pink'=>'color.pink','yellow'=>'color.yellow'];
const MARKER_FAMILIES = ['DotIcon'=>'shape.dot','Icon'=>'shape.marker','CircleIcon'=>'shape.circle','CircleDotIcon'=>'shape.circleDot','StretchyIcon'=>'shape.label'];
const CUSTOM_COLORS = ['icon'=>'marker.title','dotIcon'=>'marker.dot','circleIcon'=>'marker.circle','circleDotIcon'=>'marker.circleDot'];
const ICON_PATH = '/(?:(?:public|uploads)/ymaps/[a-z0-9_-]+\.(?:png|webp)|templates/[a-z0-9_-]+/ymaps/icons/[a-z0-9_-]+\.(?:png|jpe?g|gif|webp))';

const CONTROLS = [
    'zoomControl'=>['control.zoom','control.zoomHelp'],
    'fullscreenControl'=>['control.fullscreen','control.fullscreenHelp'],
    'typeSelector'=>['control.type','control.typeHelp'],
    'searchControl'=>['control.search','control.searchHelp'],
    'geolocationControl'=>['control.location','control.locationHelp'],
    'rulerControl'=>['control.ruler','control.rulerHelp'],
    'trafficControl'=>['control.traffic','control.trafficHelp'],
    'routeEditor'=>['control.route','control.routeHelp'],
    'routeButtonControl'=>['control.directions','control.directionsHelp']
];

const PROVIDERS = ['yandex'=>'Яндекс Карты','mmapps'=>'Ммаппс','openlayers'=>'OpenLayers + OpenStreetMap'];

function providerLabel(string $key,string $label): string {
    return in_array($key,['yandex','mmapps'],true) ? t('provider.'.$key) : $label;
}

function profiles(): array {
    $out=[];
    foreach (array_diff(array_keys(PROVIDERS),['yandex']) as $name) {
        $out[$name]=['center'=>DEFAULTS['center'],'height'=>420,'controls'=>['zoomControl'],
            'cluster'=>true,'radius'=>60,'styles'=>[['preset'=>'native:'.$name]]];
    }
    return $out;
}

// Keep the original root fields as the Yandex profile for 4.0 compatibility.
function effective(array $c, string $provider): array {
    if ($provider!=='yandex') {
        $c=$c['profiles'][$provider]+$c;
        unset($c['key']);
    }
    $c['provider']=$provider;
    foreach ($c['styles'] as $id=>$style) {
        if (!isset($style['iconId'])) continue;
        $icon=$c['icons'][$style['iconId']];
        unset($icon['name']);
        $c['styles'][$id]=['iconLayout'=>'default#image']+$icon;
    }
    return $c;
}

function settings(bool $resolve=true): array {
    // Existing 4.0 configurations implicitly use Yandex.
    $c = is_file(FILE_NAME) ? json_decode(file_get_contents(FILE_NAME),true,12,JSON_THROW_ON_ERROR) : ['provider'=>'openlayers'];
    $c+=DEFAULTS;
    if (isset($c['schema']) && $c['schema']!==2) throw new \RuntimeException(t('error.version'));
    $c+=['provider'=>'yandex','editorProvider'=>'auto','profiles'=>profiles()];
    $defaults=profiles();
    $c['profiles']+=$defaults;
    // Keep an existing OpenLayers configuration when both profiles were configured.
    $old=$c['profiles']['leaflet'] ?? null;
    if ($old && $c['profiles']['openlayers']==$defaults['openlayers']
        && !in_array('openlayers',[$c['provider'],$c['editorProvider']],true)) {
        foreach ($old['styles'] as $id=>$style) {
            if (isset($style['preset'])) $old['styles'][$id]=['preset'=>'native:openlayers'];
        }
        $c['profiles']['openlayers']=$old;
    }
    unset($c['profiles']['leaflet']);
    foreach (['provider','editorProvider'] as $key) {
        if ($c[$key]==='leaflet') $c[$key]='openlayers';
    }
    if (!$resolve) return $c;
    $site=effective($c,$c['provider']);
    if ($c['editorProvider']!=='auto') $site['editorOptions']=effective($c,$c['editorProvider']);
    return $site;
}

function themeIcons(): array {
    global $config;
    $skin = $config['skin'] ?? '';
    if (!defined('ROOT_DIR') || !preg_match('/^[a-z0-9_-]+$/iD',$skin)) return [];
    $dir = '/templates/'.$skin.'/ymaps/icons/';
    $icons = [];
    foreach (glob(ROOT_DIR.$dir.'*') ?: [] as $file) {
        $name = basename($file);
        if (!preg_match('/^[a-z0-9_-]+\.(png|jpe?g|gif|webp)$/iD',$name) || is_link($file)) continue;
        $size = @getimagesize($file);
        if (!$size || max($size[0],$size[1])>512) continue;
        $icons['theme'.substr(sha1($dir.$name),0,16)] = ['name'=>$name,'iconImageHref'=>$dir.$name,
            'iconImageSize'=>[$size[0],$size[1]],'iconImageOffset'=>[-(int)round($size[0]/2),-$size[1]]];
    }
    return $icons;
}

function imageOptions(array $style): array {
    $path = $style['iconImageHref'] ?? '';
    if (!is_string($path) || !preg_match('~^'.ICON_PATH.'$~iD',$path)) {
        throw new \InvalidArgumentException(t('error.iconPath'));
    }
    $safe = ['iconImageHref'=>$path];
    foreach (['iconImageSize','iconImageOffset'] as $k) {
        $pair = $style[$k] ?? null;
        if (!is_array($pair) || array_keys($pair)!==[0,1]) throw new \InvalidArgumentException(t('error.pair'));
        foreach ($pair as $v) {
            if (!is_int($v) || abs($v)>512 || ($k==='iconImageSize' && $v<1)) throw new \InvalidArgumentException(t('error.size'));
        }
        $safe[$k]=$pair;
    }
    return $safe;
}

function uploadIcon(array $file): array {
    $tmp = $file['tmp_name'] ?? '';
    if (($file['error'] ?? 1)!==UPLOAD_ERR_OK || !is_uploaded_file($tmp) || filesize($tmp)>1048576) {
        throw new \RuntimeException(t('error.format'));
    }
    $info = @getimagesize($tmp);
    if (!$info || !in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_WEBP],true) || max($info[0],$info[1])>512) {
        throw new \RuntimeException(t('error.dimensions'));
    }
    if (!function_exists('imagecreatefromstring')) throw new \RuntimeException(t('error.gd'));
    $image = @imagecreatefromstring(file_get_contents($tmp));
    if (!$image) throw new \RuntimeException(t('error.image'));
    imagesavealpha($image,true);
    $dir = ROOT_DIR.'/uploads/ymaps';
    $name = hash_file('sha256',$tmp).'.png';
    if ((!is_dir($dir) && !@mkdir($dir,0755,true)) || !@imagepng($image,$dir.'/'.$name)) {
        throw new \RuntimeException(t('error.write'));
    }
    return ['path'=>'/uploads/ymaps/'.$name,'width'=>$info[0],'height'=>$info[1]];
}

function validate(array $p, array $fields, array $cats): array {
    $c = array_intersect_key($p,DEFAULTS) + DEFAULTS;
    $check = static function($ok,$msg) {
        if (!$ok) throw new \InvalidArgumentException($msg);
    };
    $check(is_string($c['key']) && strlen($c['key'])<=512, t('error.key'));
    $f = $fields[$c['field']] ?? [];
    $check(suitable($f), t('error.field'));
    $c['center'] = point($c['center']);
    $check($c['center'] && preg_match('/^\d{3,4}$/D',(string)$c['height']) && $c['height']>=240 && $c['height']<=1200, t('error.center'));
    $c['height'] = (int)$c['height'];
    foreach (['cluster','editor','editorPopup'] as $k) $c[$k] = ($p[$k] ?? '')==='1';
    $c['controls'] = array_values(array_intersect(array_keys(CONTROLS),$p['controls'] ?? []));
    foreach (['hint','label','balloon'] as $k) $check(is_string($c[$k]) && strlen($c[$k])<=500,t('error.template'));
    foreach (['styles','presets'] as $k) {
        $check(is_string($c[$k]) && strlen($c[$k])<=32768,t('error.jsonSize'));
        $c[$k] = json_decode($c[$k],true,8,JSON_THROW_ON_ERROR);
        $check(is_array($c[$k]),t('error.json'));
    }
    if (isset($p['icons'])) {
        $check(is_string($p['icons']) && strlen($p['icons'])<=32768,t('error.iconsSize'));
        $icons=json_decode($p['icons'],true,8,JSON_THROW_ON_ERROR);
        $check(is_array($icons),t('error.icons'));
        $c['icons']=[];
        foreach ($icons as $key=>$icon) {
            $check(preg_match('/^[a-z][a-z0-9_-]{0,40}$/D',$key) && is_array($icon) && is_string($icon['name'] ?? null)
                && trim($icon['name'])!=='' && strlen($icon['name'])<=256,t('error.iconName'));
            $c['icons'][$key]=['name'=>trim($icon['name'])]+imageOptions($icon);
        }
    }
    $check(isset($c['styles'][0],$c['presets']['all']), t('error.defaults'));
    foreach ($c['styles'] as $id=>$style) {
        $check(is_int($id) && ($id===0 || isset($cats[$id])) && is_array($style),t('error.category'));
        if (isset($style['iconColor'])) {
            $check(in_array($style['preset'] ?? '',array_map(static fn($name)=>'islands#'.$name,array_keys(CUSTOM_COLORS)),true)
                && is_string($style['iconColor']) && preg_match('/^#[a-f0-9]{6}$/iD',$style['iconColor']), t('error.color'));
            $c['styles'][$id] = ['preset'=>$style['preset'],'iconColor'=>$style['iconColor']];
        } elseif (isset($style['preset'])) {
            $check(preg_match('/^islands#('.implode('|',array_keys(MARKER_COLORS)).')('.implode('|',array_keys(MARKER_FAMILIES)).')$/D',$style['preset']), t('error.preset'));
            $c['styles'][$id] = ['preset'=>$style['preset']];
        } elseif (isset($style['iconId'])) {
            $check(is_string($style['iconId']) && isset($c['icons'][$style['iconId']]),t('error.missingIcon'));
            $c['styles'][$id]=['iconId'=>$style['iconId']];
        } else {
            $c['styles'][$id]=['iconLayout'=>'default#image']+imageOptions($style);
        }
    }
    foreach ($c['presets'] as $name=>$preset) {
        $check(preg_match('/^[a-z][a-z0-9_-]{0,31}$/D',$name) && is_array($preset) &&
            !array_diff(array_keys($preset),['postId','notPostId','catId','notCatId','subcats','notSubcats','limit','startFrom']), t('error.options'));
        foreach (['subcats','notSubcats'] as $k) $check(is_bool($preset[$k] ?? false),t('error.boolean'));
        foreach (['limit','startFrom'] as $k) {
            $v = $preset[$k] ?? 1;
            $check(is_int($v) && $v>=($k==='limit'?1:0) && $v<=10000,t('error.limit'));
        }
        foreach (['postId','notPostId','catId','notCatId'] as $k) {
            $check(!array_key_exists($k,$preset) || is_string($preset[$k]) || is_int($preset[$k]), t('error.ids'));
        }
        filters($preset,$cats,1,1);
    }
    $c['schema']=2;
    $c['provider']=$p['provider'] ?? 'yandex';
    $c['editorProvider']=$p['editorProvider'] ?? 'auto';
    $check(isset(PROVIDERS[$c['provider']]) && ($c['editorProvider']==='auto' || isset(PROVIDERS[$c['editorProvider']])), t('error.provider'));
    $c['profiles']=profiles();
    if (isset($p['profiles'])) {
        $check(is_string($p['profiles']) && strlen($p['profiles'])<=120000,t('error.profiles'));
        $profiles=json_decode($p['profiles'],true,8,JSON_THROW_ON_ERROR);
        foreach ($c['profiles'] as $name=>$defaults) {
            $v=$profiles[$name] ?? null;
            $check(is_array($v) && !array_diff_key($defaults,$v),t('error.incomplete'));
            $center=point($v['center']);
            $check($center && is_int($v['height']) && $v['height']>=240 && $v['height']<=1200 &&
                is_bool($v['cluster']) && is_int($v['radius']) && $v['radius']>=10 && $v['radius']<=160,t('error.dimensionsMap'));
            $check(is_array($v['controls']) && !array_diff($v['controls'],['zoomControl','scale']) &&
                is_array($v['styles']) && isset($v['styles'][0]),t('error.map'));
            foreach ($v['styles'] as $id=>$style) {
                $check(is_int($id) && (!$id || isset($cats[$id])) && is_array($style) && count($style)===1 &&
                    ($style===$defaults['styles'][0] || (is_string($style['iconId'] ?? null) && isset($c['icons'][$style['iconId']]))),
                    t('error.markers').' '.providerLabel($name,PROVIDERS[$name]));
            }
            $c['profiles'][$name]=['center'=>$center]+array_intersect_key($v,$defaults);
        }
    }
    return $c;
}

// Called after the engine has parsed the submitted fields and checked field permissions.
function checkSubmission(bool $admin=false): void {
    global $member_id;
    try {
        $name = settings()['field'];
    } catch (\Throwable $e) {
        return; // A broken map config must not lock the entire news desk.
    }
    $field = \DLEXFields::$fields['fields'][$name] ?? [];
    if (!$name || !suitable($field) || \DLEXFields::$error) return;
    $groups = $field['allow_add_usergroups'] ?? '';
    if ($groups && !in_array((string)$member_id['user_group'],explode(',',$groups),true)) return;
    $raw = $_POST['xfield'][$name] ?? '';
    if ($raw !== '' && (!is_string($raw) || !point($raw))) {
        \DLEXFields::$error = $admin ? numericRanges(t('error.coordinates')) : 'Проверьте координаты карты. Широта ±90, долгота ±180, целый масштаб 0–19. Для удаления очистите поле.';
    }
}

function save(array $config): void {
    if (is_file(FILE_NAME)) {
        $old=json_decode(file_get_contents(FILE_NAME),true,12,JSON_THROW_ON_ERROR);
        if (isset($old['schema']) && $old['schema']!==2) throw new \RuntimeException(t('error.version'));
        if (!isset($old['schema']) && !file_exists(FILE_NAME.'.v1.bak') && !copy(FILE_NAME,FILE_NAME.'.v1.bak'))
            throw new \RuntimeException(t('error.backup'));
    }
    $tmp = FILE_NAME.'.'.bin2hex(random_bytes(8));
    $data = json($config);
    if (@file_put_contents($tmp,$data,LOCK_EX)!==strlen($data) || !@rename($tmp,FILE_NAME)) {
        @unlink($tmp);
        throw new \RuntimeException(t('error.permissions'));
    }
}

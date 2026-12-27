<?php
defined('DATALIFEENGINE') || exit;
if (empty($is_loged_in) || (int)$member_id['user_group']!==1 || version_compare($config['version_id'] ?? '0', '22.0', '<') || !DLEPlugins::CheckIFActive('Яндекс.Карты')) return;

require_once ENGINE_DIR.'/modules/ymaps/view.php';
use function ymaps\{h,t};
DLEXFields::Init();
$ymFields = DLEXFields::$fields['fields'] ?? [];
$ymMessage = '';
$ymError = false;
try {
    $ym = ymaps\settings(false);
} catch (Throwable $e) {
    $ym = ymaps\DEFAULTS;
    $ymError = true;
    $ymMessage = t('error.read');
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['user_hash'] ?? null) || empty($dle_login_hash) || !hash_equals($dle_login_hash,$_POST['user_hash'])) {
        http_response_code(403);
        exit(h(t('error.session')));
    }
    if (isset($_FILES['ymIcon'])) {
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo ymaps\json(ymaps\uploadIcon($_FILES['ymIcon']));
        } catch (Throwable $e) {
            echo ymaps\json(['error'=>$e instanceof RuntimeException ? $e->getMessage() : t('error.upload')]);
        }
        exit;
    }
    try {
        if (strlen(serialize($_POST))>260000 || !isset($_POST['complete'],$_POST['profiles'],$_POST['provider'],$_POST['editorProvider'])) throw new InvalidArgumentException(t('error.form'));
        $ym = ymaps\validate($_POST,$ymFields,$cat_info);
        ymaps\save($ym);
        $ymMessage = t('settings.saved');
        $ymError = false;
    } catch (Throwable $e) {
        $ymError = true;
        $ymMessage = $e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : t('error.fields');
    }
}
$ym+=['profiles'=>ymaps\profiles(),'provider'=>'yandex','editorProvider'=>'auto'];
$ymProfile=$_POST['profile'] ?? $ym['provider'];
if (!is_string($ymProfile) || !isset(ymaps\PROVIDERS[$ymProfile])) $ymProfile=$ym['provider'];
$ymThemeIcons = ymaps\themeIcons();
$js_array[]='public/ymaps/map.js';
$css_array[]='public/ymaps/map.css';
echoheader(h(t('plugin.name')),h(t('settings.title')));
$ymAction = h($config['admin_path']);
$ymLanguage = ymaps\clientLanguage(true);
$ymTabs = [
    'main'=>['gear',t('tab.main')],
    'controls'=>['sliders',t('tab.controls')],
    'markers'=>['image',t('tab.markers')],
    'icons'=>['image',t('tab.icons')],
    'filters'=>['folder',t('tab.filters')],
    'text'=>['doc',t('tab.text')]
];
$ymRow = static function($id,$title,$input,$help='') {
    echo '<div class="srow"><div class="srow__t"><label for="ymaps-'.$id.'">'.h($title).'</label>';
    if ($help!=='') echo '<small>'.h(ymaps\numericRanges($help)).'</small>';
    echo '</div><div class="srow__f">'.$input.'</div></div>';
};
$ymInput = static function($name,$value,$attrs='type="text"') {
    return '<input class="form-control" id="ymaps-'.$name.'" name="'.$name.'" value="'.h($value).'" '.$attrs.'>';
};
$ymSwitch = static function($id,$checked,$name=null) {
    return '<input class="switch" type="checkbox" id="ymaps-'.$id.'" name="'.($name ?? $id).'" value="'.($name===null?1:$id).'"'.($checked?' checked':'').'>';
};

?>
<div class="setwrap" data-ym-settings<?=$ymLanguage['rtl'] ? ' dir="rtl"' : ''?>>
<aside class="setnav panel">
<nav class="sidenav" aria-label="<?=h(t('settings.maps'))?>">
<?php foreach ($ymTabs as $id=>[$icon,$title]): ?>
<a href="#ymaps-<?=$id?>" data-ym-tab="<?=$id?>"><svg class="ic" aria-hidden="true"><use href="#wb-i-<?=$icon?>"/></svg><span><?=h($title)?></span></a>
<?php endforeach ?>
</nav>
</aside>
<form class="setbody article-form" method="post" action="<?=$ymAction?>?mod=ymaps" data-ym-admin data-ym-language="<?=h(ymaps\json($ymLanguage))?>" data-news-base="<?=h($config['http_home_url'])?>">
<input type="hidden" name="user_hash" value="<?=h($dle_login_hash)?>">
<input type="hidden" name="icons" value="<?=h(json_encode((object)$ym['icons']))?>">
<input type="hidden" name="profiles" value="<?=h(json_encode($ym['profiles']))?>">
<input type="hidden" name="styles" value="<?=h(json_encode((object)$ym['styles']))?>">
<input type="hidden" name="presets" value="<?=h(json_encode((object)$ym['presets']))?>">
<?php if ($ymMessage): ?><div class="panel"><div class="panel__h" role="status"><?=h($ymMessage)?></div></div><?php endif ?>
<?php foreach ($ymTabs as $id=>[$icon,$title]): ?>
<section class="panel setgrp" id="ymaps-<?=$id?>" data-ym-section="<?=$id?>">
<div class="panel__h"><h2><?=h($title)?></h2></div>
<div class="srows">
<?php if ($id==='main'):
foreach (['provider'=>t('map.site'),'editorProvider'=>t('map.editor'),'profile'=>t('map.profile')] as $name=>$caption) {
    $choices=($name==='editorProvider'?['auto'=>t('map.auto')]:[])+ymaps\PROVIDERS;
    $options='';
    foreach ($choices as $key=>$label) {
        $selected=($ym[$name] ?? $ymProfile)===$key?' selected':'';
        $options.='<option value="'.$key.'"'.$selected.'>'.h(ymaps\providerLabel($key,$label)).'</option>';
    }
    $ymRow($name,$caption,'<select class="uniform" id="ymaps-'.$name.'" name="'.$name.'">'.$options.'</select>',
        $name==='profile'?t('map.profileHelp'):'');
}
$ymRow('key',t('map.key'),$ymInput('key',$ym['key'],'type="text" autocomplete="off" maxlength="512"'),t('map.keyHelp'));
$options = '<option value="">'.h(t('field.choose')).'</option>';
foreach ($ymFields as $name=>$field) {
    if (!ymaps\suitable($field)) continue;
    $options .= '<option value="'.h($name).'"'.($ym['field']===$name?' selected':'').'>'.h($field['description'].' · '.$name).'</option>';
}
$ymRow('field',t('field.coordinates'),'<select class="uniform" id="ymaps-field" name="field" required>'.$options.'</select>
<a href="'.$ymAction.'?mod=xfields&amp;action=add" target="_blank" rel="noopener" data-create-field>'.h(t('field.create')).'</a>',
    t('field.help'));
foreach (['lat'=>[t('map.lat'),-90,90],'lon'=>[t('map.lon'),-180,180],'zoom'=>[t('map.zoom'),0,19]] as $key=>[$label,$min,$max]) {
    $ymRow("center[$key]",$label,$ymInput("center[$key]",$ym['center'][$key],'type="number" step="'.($key==='zoom'?'1':'any').'" min="'.$min.'" max="'.$max.'" required'),t('map.range',['{min}'=>$min,'{max}'=>$max]));
}
$ymRow('height',t('map.height'),$ymInput('height',$ym['height'],'type="number" min="240" max="1200" required'),t('map.heightRange'));
$ymRow('radius',t('map.radius'),$ymInput('radius',60,'type="number" min="10" max="160" required'));
$ymRow('cluster',t('map.cluster'),$ymSwitch('cluster',$ym['cluster']));
$ymRow('editorPopup',t('map.popup'),$ymSwitch('editorPopup',$ym['editorPopup']));
$ymRow('editor',t('map.enable'),$ymSwitch('editor',$ym['editor']),t('map.enableHelp'));
?>
<div class="panel__f"><button type="button" class="btn" data-center-map><?=h(t('map.center'))?></button></div>
<div class="ym-canvas" hidden></div><div class="panel__f" data-preview-status role="status"></div>
<?php elseif ($id==='controls'):
foreach (ymaps\CONTROLS+['scale'=>['control.scale','control.scaleHelp']] as $key=>[$label,$help]) {
    $ymRow($key,t($label),$ymSwitch($key,in_array($key,$ym['controls'],true),$key==='scale'?'scale':'controls[]'),t($help));
}
elseif ($id==='markers'): ?>
<div class="panel__f"><?=h(t('marker.help'))?></div>
<?php
$options='<option value="0">'.h(t('marker.base')).'</option>';
foreach ($cat_info as $key=>$item) $options.='<option value="'.(int)$key.'">'.h($item['name']).' · '.(int)$key.'</option>';
$ymRow('category',t('marker.category'),'<select id="ymaps-category" class="uniform" data-category>'.$options.'</select>',t('marker.priority'));
$options='';
foreach (ymaps\MARKER_COLORS as $color=>$name) {
    $name=t($name);
    $options.='<optgroup label="'.h($name).'">';
    foreach (ymaps\MARKER_FAMILIES as $suffix=>$caption) {
    $caption=t($caption);
        $options.='<option value="islands#'.$color.$suffix.'">'.h($name).' · '.h($caption).'</option>';
    }
    $options.='</optgroup>';
}
$options.='<optgroup label="'.h(t('marker.custom')).'">';
foreach (ymaps\CUSTOM_COLORS as $suffix=>$caption) {
    $caption=t($caption);
    $options.='<option data-custom-color value="islands#'.$suffix.'">'.h($caption).' · '.h(t('marker.customSuffix')).'</option>';
}
$options.='</optgroup>';
$ymRow('style',t('marker.style'),'<select class="uniform" id="ymaps-style" data-preset><optgroup label="'.h(t('tab.icons')).'" data-custom-options></optgroup>'.$options.'</select>');
?>
<div class="panel__f">
<label hidden data-color-row><?=h(t('marker.color'))?> <input type="color" data-color value="#007c90"></label>
<button type="button" class="btn" data-open-icons><?=h(t('icon.add'))?></button>
<button type="button" class="btn" data-inherit><?=h(t('marker.reset'))?></button>
<button type="button" class="btn" data-preview><?=h(t('marker.preview'))?></button>
</div>
<div class="ym-canvas"></div><div class="panel__f" data-preview-status role="status"><?=h(t('marker.previewHelp'))?></div>
<?php elseif ($id==='icons'): ?>
<div class="panel__f"><?=h(t('icon.help'))?></div>
<?php
$ymRow('library',t('icon.title'),'<select class="uniform" id="ymaps-library" data-library></select>');
if ($ymThemeIcons) {
    $options='<option value="">'.h(t('icon.file')).'</option>';
    foreach ($ymThemeIcons as $key=>$icon) $options.='<option value="'.$key.'">'.h($icon['name']).'</option>';
    $ymRow('theme',t('icon.theme'),'<select id="ymaps-theme" data-theme-icons="'.h(ymaps\json($ymThemeIcons)).'">'.$options.'</select>');
}
$ymRow('upload',t('icon.add'),'<input class="form-control" id="ymaps-upload" type="file" accept="image/png,image/webp" data-upload>',t('icon.uploadHelp'));
?>
<div class="panel__f" data-upload-status role="status"></div>
<div data-icon-fields>
<?php
$ymRow('iconName',t('icon.name'),$ymInput('iconName','','type="text" maxlength="64" required'));
$ymRow('path',t('icon.path'),$ymInput('path','','type="text" required data-icon-pattern="'.h(ymaps\ICON_PATH).'"'),t('icon.pathHelp'));
foreach (['width'=>t('icon.width'),'sizeY'=>t('icon.height'),'offsetX'=>t('icon.x'),'offsetY'=>t('icon.y')] as $key=>$label) {
    $ymRow($key,$label.', '.t('icon.unit'),$ymInput($key,0,'type="number" required min="'.(str_starts_with($key,'offset')?-512:1).'" max="512"'));
}
?>
<div class="panel__f"><?=h(t('icon.anchorHelp'))?></div>
<div class="panel__f">
<button type="button" class="btn" data-anchor><?=h(t('icon.anchor'))?></button>
<button type="button" class="btn" data-duplicate><?=h(t('icon.copy'))?></button>
<button type="button" class="btn btn--danger" data-delete-icon><?=h(t('icon.remove'))?></button>
<button type="button" class="btn btn--primary" data-use-icon><?=h(t('icon.use'))?></button>
</div>
<div data-anchor-map><div class="ym-canvas"></div></div>
<div class="panel__f" data-preview-status role="status"></div>
</div>
<?php elseif ($id==='filters'): ?>
<div class="panel__f"><?=h(t('filter.help'))?></div>
<div class="panel__f"><?=h(t('filter.example'))?></div>
<div class="panel__f" data-filters><button type="button" class="btn btn--sm" data-add-filter><?=h(t('filter.add'))?></button></div>
<div class="panel__h"><h2 data-filter-title></h2><button class="btn btn--danger btn--sm" type="button" data-delete-filter><?=h(t('filter.delete'))?></button></div>
<?php
$ymRow('filterName',t('filter.name'),$ymInput('filterName','','type="text" required maxlength="32" pattern="[a-z][a-z0-9_\\-]{0,31}"'),t('filter.nameHelp'));
$ymRow('include',t('filter.code'),'<input class="form-control" id="ymaps-include" data-include readonly>',t('filter.codeHelp'));
foreach (['catId'=>t('filter.categories'),'notCatId'=>t('filter.excludeCategories'),'postId'=>t('filter.posts'),'notPostId'=>t('filter.excludePosts')] as $key=>$label) {
    $ymRow($key,$label,$ymInput($key,'','type="text" data-filter placeholder="1,3-7,this"'),(str_starts_with($key,'not')?t('filter.priority'):t('filter.empty')).' '.t('filter.sample').': 1,3-7. '.($key==='catId'||$key==='notCatId'?t('filter.categoryHelp'):t('filter.postHelp')));
    if ($key==='catId' || $key==='notCatId') {
        $sub=$key==='catId'?'subcats':'notSubcats';
        $ymRow($sub,$key==='catId'?t('filter.includeChildren'):t('filter.excludeChildren'),'<input class="switch" id="ymaps-'.$sub.'" type="checkbox" data-filter name="'.$sub.'">');
    }
}
foreach (['limit'=>t('filter.limit'),'startFrom'=>t('filter.skip')] as $key=>$label) {
    $ymRow($key,$label,$ymInput($key,'','type="number" data-filter min="'.($key==='limit'?1:0).'" max="10000" required'),$key==='limit'?t('filter.limitHelp'):t('filter.skipHelp'));
}
elseif ($id==='text'):
$example = isset($db) ? $db->super_query("SELECT id,title FROM ".PREFIX."_post WHERE approve=1 AND date<=NOW() ORDER BY id DESC LIMIT 1") : [];
$exampleTitle = html_entity_decode(strip_tags(stripslashes($example['title'] ?? t('text.example'))),ENT_QUOTES,'UTF-8');
?>
<div class="panel__f"><?=h(t('text.help'))?></div>
<?php
foreach (['hint'=>t('text.hint'),'label'=>t('text.label'),'balloon'=>t('text.balloon')] as $key=>$label) {
    $ymRow($key,$label,$ymInput($key,$ym[$key]),match ($key) {
        'hint'=>t('text.hintHelp'),
        'label'=>t('text.labelHelp'),
        'balloon'=>t('text.balloonHelp')
    });
}
?>
<div class="panel__h"><h2><?=h(t('text.number'))?> <span data-example-id><?=intval($example['id'] ?? 123)?></span> (<span data-example-title><?=h($exampleTitle)?></span>)</h2></div>
<?php foreach (['label'=>t('text.marker'),'hint'=>t('text.hover'),'balloon'=>t('text.click')] as $key=>$label): ?>
<div class="srow"><div class="srow__t"><?=h($label)?></div><div class="srow__f"><output data-example="<?=$key?>"></output></div></div>
<?php endforeach; ?>
<div class="panel__f"><button type="button" class="btn" data-example-map><?=h(t('text.view'))?></button></div>
<div class="ym-canvas"></div><div class="panel__f" data-preview-status role="status"></div>
<?php endif; ?>
</div>
</section>
<?php endforeach ?>
<div class="article-save">
<input type="hidden" name="complete" value="1">
<button class="btn btn--primary" type="submit"><svg class="ic" aria-hidden="true"><use href="#wb-i-save"/></svg><?=h(t('settings.save'))?></button>
</div>
</form>
</div>
<?php echofooter();

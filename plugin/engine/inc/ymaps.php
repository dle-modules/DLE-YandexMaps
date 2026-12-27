<?php
defined('DATALIFEENGINE') || exit;
if (empty($is_loged_in) || (int)$member_id['user_group']!==1 || version_compare($config['version_id'] ?? '0', '22.0', '<') || !DLEPlugins::CheckIFActive('Яндекс.Карты')) return;

require_once ENGINE_DIR.'/modules/ymaps/view.php';
use function ymaps\h;
DLEXFields::Init();
$ymFields = DLEXFields::$fields['fields'] ?? [];
$ymMessage = '';
$ymError = false;
try {
    $ym = ymaps\settings(false);
} catch (Throwable $e) {
    $ym = ymaps\DEFAULTS;
    $ymError = true;
    $ymMessage = 'Не удалось прочитать engine/data/ymaps.json. Восстановите файл из копии или проверьте его версию.';
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['user_hash'] ?? null) || empty($dle_login_hash) || !hash_equals($dle_login_hash,$_POST['user_hash'])) {
        http_response_code(403);
        exit('Сессия истекла. Обновите страницу.');
    }
    if (isset($_FILES['ymIcon'])) {
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo ymaps\json(ymaps\uploadIcon($_FILES['ymIcon']));
        } catch (Throwable $e) {
            echo ymaps\json(['error'=>$e instanceof RuntimeException ? $e->getMessage() : 'Ошибка загрузки иконки']);
        }
        exit;
    }
    try {
        if (strlen(serialize($_POST))>260000 || !isset($_POST['complete'],$_POST['profiles'],$_POST['provider'],$_POST['editorProvider'])) throw new InvalidArgumentException('Форма неполная или слишком большая');
        $ym = ymaps\validate($_POST,$ymFields,$cat_info);
        ymaps\save($ym);
        $ymMessage = 'Настройки сохранены';
        $ymError = false;
    } catch (Throwable $e) {
        $ymError = true;
        $ymMessage = $e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'Проверьте значения полей и попробуйте снова';
    }
}
$ym+=['profiles'=>ymaps\profiles(),'provider'=>'yandex','editorProvider'=>'auto'];
$ymProfile=$_POST['profile'] ?? $ym['provider'];
if (!is_string($ymProfile) || !isset(ymaps\PROVIDERS[$ymProfile])) $ymProfile=$ym['provider'];
$ymThemeIcons = ymaps\themeIcons();
$js_array[]='public/ymaps/map.js';
$css_array[]='public/ymaps/map.css';
echoheader('Яндекс.Карты','Настройки');
$ymAction = h($config['admin_path']);
$ymTabs = [
    'main'=>['gear','Основные'],
    'controls'=>['sliders','Управление картой'],
    'markers'=>['image','Метки категорий'],
    'icons'=>['image','Свои иконки'],
    'filters'=>['folder','Фильтры новостей'],
    'text'=>['doc','Тексты меток']
];
$ymRow = static function($id,$title,$input,$help='') {
    echo '<div class="srow"><div class="srow__t"><label for="ymaps-'.$id.'">'.h($title).'</label>';
    if ($help!=='') echo '<small>'.h($help).'</small>';
    echo '</div><div class="srow__f">'.$input.'</div></div>';
};
$ymInput = static function($name,$value,$attrs='type="text"') {
    return '<input class="form-control" id="ymaps-'.$name.'" name="'.$name.'" value="'.h($value).'" '.$attrs.'>';
};
$ymSwitch = static function($id,$checked,$name=null) {
    return '<input class="switch" type="checkbox" id="ymaps-'.$id.'" name="'.($name ?? $id).'" value="'.($name===null?1:$id).'"'.($checked?' checked':'').'>';
};

?>
<div class="setwrap" data-ym-settings>
<aside class="setnav panel">
<nav class="sidenav" aria-label="Настройки карт">
<?php foreach ($ymTabs as $id=>[$icon,$title]): ?>
<a href="#ymaps-<?=$id?>" data-ym-tab="<?=$id?>"><svg class="ic" aria-hidden="true"><use href="#wb-i-<?=$icon?>"/></svg><span><?=$title?></span></a>
<?php endforeach ?>
</nav>
</aside>
<form class="setbody article-form" method="post" action="<?=$ymAction?>?mod=ymaps" data-ym-admin data-news-base="<?=h($config['http_home_url'])?>">
<input type="hidden" name="user_hash" value="<?=h($dle_login_hash)?>">
<input type="hidden" name="icons" value="<?=h(json_encode((object)$ym['icons']))?>">
<input type="hidden" name="profiles" value="<?=h(json_encode($ym['profiles']))?>">
<input type="hidden" name="styles" value="<?=h(json_encode((object)$ym['styles']))?>">
<input type="hidden" name="presets" value="<?=h(json_encode((object)$ym['presets']))?>">
<?php if ($ymMessage): ?><div class="panel"><div class="panel__h" role="status"><?=h($ymMessage)?></div></div><?php endif ?>
<?php foreach ($ymTabs as $id=>[$icon,$title]): ?>
<section class="panel setgrp" id="ymaps-<?=$id?>" data-ym-section="<?=$id?>">
<div class="panel__h"><h2><?=$title?></h2></div>
<div class="srows">
<?php if ($id==='main'):
foreach (['provider'=>'Карта сайта','editorProvider'=>'Карта редактора','profile'=>'Настраиваемый профиль'] as $name=>$caption) {
    $choices=($name==='editorProvider'?['auto'=>'Как на сайте']:[])+ymaps\PROVIDERS;
    $options='';
    foreach ($choices as $key=>$label) {
        $selected=($ym[$name] ?? $ymProfile)===$key?' selected':'';
        $options.='<option value="'.$key.'"'.$selected.'>'.h($label).'</option>';
    }
    $ymRow($name,$caption,'<select class="uniform" id="ymaps-'.$name.'" name="'.$name.'">'.$options.'</select>',
        $name==='profile'?'Выберите карту, настройки которой хотите изменить. Файлы своих иконок общие для всех карт.':'');
}
$ymRow('key','Ключ JavaScript API',$ymInput('key',$ym['key'],'type="text" autocomplete="off" maxlength="512"'),'Ограничьте ключ доменами сайта.');
$options = '<option value="">Выберите поле</option>';
foreach ($ymFields as $name=>$field) {
    if (!ymaps\suitable($field)) continue;
    $options .= '<option value="'.h($name).'"'.($ym['field']===$name?' selected':'').'>'.h($field['description'].' · '.$name).'</option>';
}
$ymRow('field','Поле координат','<select class="uniform" id="ymaps-field" name="field" required>'.$options.'</select>
<a href="'.$ymAction.'?mod=xfields&amp;action=add" target="_blank" rel="noopener" data-create-field>Создать поле в DLE</a>',
    'Создайте текстовое поле и вернитесь на эту вкладку. Список обновится автоматически.');
foreach (['lat'=>['Широта',-90,90],'lon'=>['Долгота',-180,180],'zoom'=>['Масштаб',0,19]] as $key=>[$label,$min,$max]) {
    $ymRow("center[$key]",$label,$ymInput("center[$key]",$ym['center'][$key],'type="number" step="'.($key==='zoom'?'1':'any').'" min="'.$min.'" max="'.$max.'" required'),"От $min до $max");
}
$ymRow('height','Высота карты, пиксели',$ymInput('height',$ym['height'],'type="number" min="240" max="1200" required'),'От 240 до 1200');
$ymRow('radius','Радиус группы, пиксели',$ymInput('radius',60,'type="number" min="10" max="160" required'));
$ymRow('cluster','Группировать близкие метки',$ymSwitch('cluster',$ym['cluster']));
$ymRow('editorPopup','Открывать карту редактора в окне',$ymSwitch('editorPopup',$ym['editorPopup']));
$ymRow('editor','Загружать карту в админке',$ymSwitch('editor',$ym['editor']),'Включает карту в редакторе и предпросмотре.');
?>
<div class="panel__f"><button type="button" class="btn" data-center-map>Выбрать центр на карте</button></div>
<div class="ym-canvas" hidden></div><div class="panel__f" data-preview-status role="status"></div>
<?php elseif ($id==='controls'):
foreach (ymaps\CONTROLS+['scale'=>['Масштабная линейка','Показывает расстояние на карте.']] as $key=>[$label,$help]) {
    $ymRow($key,$label,$ymSwitch($key,in_array($key,$ym['controls'],true),$key==='scale'?'scale':'controls[]'),$help);
}
elseif ($id==='markers'): ?>
<div class="panel__f">Выберите стандартную метку текущего профиля или свою иконку. Базовый стиль действует для всех категорий без своей метки. Откройте предпросмотр и меняйте стиль. Чтобы применить его на сайте, сохраните настройки.</div>
<?php
$options='<option value="0">Базовый стиль</option>';
foreach ($cat_info as $key=>$item) $options.='<option value="'.(int)$key.'">'.h($item['name']).' · '.(int)$key.'</option>';
$ymRow('category','Категория','<select id="ymaps-category" class="uniform" data-category>'.$options.'</select>','Если у новости несколько категорий, используется первая с назначенным стилем.');
$options='';
foreach (ymaps\MARKER_COLORS as $color=>$name) {
    $options.='<optgroup label="'.$name.'">';
    foreach (ymaps\MARKER_FAMILIES as $suffix=>$caption) {
        $options.='<option value="islands#'.$color.$suffix.'">'.$name.' · '.$caption.'</option>';
    }
    $options.='</optgroup>';
}
$options.='<optgroup label="Свой цвет">';
foreach (ymaps\CUSTOM_COLORS as $suffix=>$caption) {
    $options.='<option data-custom-color value="islands#'.$suffix.'">'.$caption.' · свой цвет</option>';
}
$options.='</optgroup>';
$ymRow('style','Вид метки','<select class="uniform" id="ymaps-style" data-preset><optgroup label="Свои иконки" data-custom-options></optgroup>'.$options.'</select>');
?>
<div class="panel__f">
<label hidden data-color-row>Цвет метки <input type="color" data-color value="#007c90"></label>
<button type="button" class="btn" data-open-icons>Добавить свою иконку</button>
<button type="button" class="btn" data-inherit>Вернуть базовый стиль</button>
<button type="button" class="btn" data-preview>Предпросмотр</button>
</div>
<div class="ym-canvas"></div><div class="panel__f" data-preview-status role="status">Для просмотра метки нажмите "Предпросмотр".</div>
<?php elseif ($id==='icons'): ?>
<div class="panel__f">Загрузите изображение или выберите иконку для редактирования. Изменения применятся ко всем категориям с этой иконкой после сохранения настроек.</div>
<?php
$ymRow('library','Иконка','<select class="uniform" id="ymaps-library" data-library></select>');
if ($ymThemeIcons) {
    $options='<option value="">Выберите файл</option>';
    foreach ($ymThemeIcons as $key=>$icon) $options.='<option value="'.$key.'">'.h($icon['name']).'</option>';
    $ymRow('theme','Из темы','<select id="ymaps-theme" data-theme-icons="'.h(ymaps\json($ymThemeIcons)).'">'.$options.'</select>');
}
$ymRow('upload','Добавить свою иконку','<input class="form-control" id="ymaps-upload" type="file" accept="image/png,image/webp" data-upload>','PNG или WebP до 1 МБ, не более 512 × 512 пикселей. Файл загружается сразу.');
?>
<div class="panel__f" data-upload-status role="status"></div>
<div data-icon-fields>
<?php
$ymRow('iconName','Название',$ymInput('iconName','','type="text" maxlength="64" required'));
$ymRow('path','Файл иконки',$ymInput('path','','type="text" required data-icon-pattern="'.h(ymaps\ICON_PATH).'"'),'Можно указать путь к готовому файлу в /public/ymaps/ или /uploads/ymaps/.');
foreach (['width'=>'Ширина','sizeY'=>'Высота','offsetX'=>'Сдвиг по горизонтали','offsetY'=>'Сдвиг по вертикали'] as $key=>$label) {
    $ymRow($key,$label.', пиксели',$ymInput($key,0,'type="number" required min="'.(str_starts_with($key,'offset')?-512:1).'" max="512"'));
}
?>
<div class="panel__f">Пересечение линий показывает координаты новости. Совместите с ним кончик метки. Отрицательные значения сдвигают изображение влево и вверх.</div>
<div class="panel__f">
<button type="button" class="btn" data-anchor>По центру снизу</button>
<button type="button" class="btn" data-duplicate>Создать копию</button>
<button type="button" class="btn btn--danger" data-delete-icon>Удалить из списка</button>
<button type="button" class="btn btn--primary" data-use-icon>Использовать для категории</button>
</div>
<div data-anchor-map><div class="ym-canvas"></div></div>
<div class="panel__f" data-preview-status role="status"></div>
</div>
<?php elseif ($id==='filters'): ?>
<div class="panel__f">Фильтр определяет, какие новости с координатами попадут на одну карту. Он не меняет публикации и права доступа. Карты без параметра ymName используют фильтр all.</div>
<div class="panel__f">Например, для карты кафе создайте фильтр cafe, укажите ID категории кафе в поле "Категории" и сохраните настройки. Вставьте код в нужное место шаблона. Для другой карты можно создать отдельный фильтр.</div>
<div class="panel__f" data-filters><button type="button" class="btn btn--sm" data-add-filter>Создать фильтр</button></div>
<div class="panel__h"><h2 data-filter-title></h2><button class="btn btn--danger btn--sm" type="button" data-delete-filter>Удалить фильтр</button></div>
<?php
$ymRow('filterName','Имя фильтра',$ymInput('filterName','','type="text" required maxlength="32" pattern="[a-z][a-z0-9_\\-]{0,31}"'),'Начните с латинской буквы. Допустимы строчные буквы, цифры, дефис и подчёркивание. При переименовании обновите код в шаблоне.');
$ymRow('include','Код для шаблона','<input class="form-control" id="ymaps-include" data-include readonly>','Нажмите на строку, чтобы выделить код. Скопируйте его после сохранения фильтра.');
foreach (['catId'=>'Категории','notCatId'=>'Исключить категории','postId'=>'Публикации','notPostId'=>'Исключить публикации'] as $key=>$label) {
    $ymRow($key,$label,$ymInput($key,'','type="text" data-filter placeholder="1,3-7,this"'),(str_starts_with($key,'not')?'Исключения имеют приоритет. ':'Пустое поле не ограничивает выборку. ').'Пример: 1,3-7. Для текущей '.($key==='catId'||$key==='notCatId'?'категории используйте this на странице категории.':'новости используйте this в fullstory.tpl.'));
    if ($key==='catId' || $key==='notCatId') {
        $sub=$key==='catId'?'subcats':'notSubcats';
        $ymRow($sub,$key==='catId'?'Включить подкатегории':'Исключить подкатегории','<input class="switch" id="ymaps-'.$sub.'" type="checkbox" data-filter name="'.$sub.'">');
    }
}
foreach (['limit'=>'Максимум точек','startFrom'=>'Пропустить точек'] as $key=>$label) {
    $ymRow($key,$label,$ymInput($key,'','type="number" data-filter min="'.($key==='limit'?1:0).'" max="10000" required'),$key==='limit'?'Сколько точек показать после пропуска. Сначала идут новости с большим ID.':'Сколько подходящих точек пропустить в начале списка. Укажите 0, чтобы показать с первой.');
}
elseif ($id==='text'):
$example = isset($db) ? $db->super_query("SELECT id,title FROM ".PREFIX."_post WHERE approve=1 AND date<=NOW() ORDER BY id DESC LIMIT 1") : [];
$exampleTitle = html_entity_decode(strip_tags(stripslashes($example['title'] ?? 'Открытие музея на набережной')),ENT_QUOTES,'UTF-8');
?>
<div class="panel__f">Плагин подставит заголовок новости вместо {title} и её номер вместо {id}. Измените текст, чтобы сразу увидеть результат в примере ниже.</div>
<?php
foreach (['hint'=>'Подсказка','label'=>'Подпись','balloon'=>'Балун'] as $key=>$label) {
    $ymRow($key,$label,$ymInput($key,$ym[$key]),match ($key) {
        'hint'=>'Появляется при наведении на метку.',
        'label'=>'Текст на самой карте. Для длинного текста выберите метку с подписью.',
        'balloon'=>'Ссылка на новость в окне, которое открывается по нажатию на метку.'
    });
}
?>
<div class="panel__h"><h2>Пример для новости №<span data-example-id><?=intval($example['id'] ?? 123)?></span> (<span data-example-title><?=h($exampleTitle)?></span>)</h2></div>
<?php foreach (['label'=>'На метке','hint'=>'При наведении','balloon'=>'При нажатии'] as $key=>$label): ?>
<div class="srow"><div class="srow__t"><?=$label?></div><div class="srow__f"><output data-example="<?=$key?>"></output></div></div>
<?php endforeach; ?>
<div class="panel__f"><button type="button" class="btn" data-example-map>Посмотреть на карте</button></div>
<div class="ym-canvas"></div><div class="panel__f" data-preview-status role="status"></div>
<?php endif; ?>
</div>
</section>
<?php endforeach ?>
<div class="article-save">
<input type="hidden" name="complete" value="1">
<button class="btn btn--primary" type="submit"><svg class="ic" aria-hidden="true"><use href="#wb-i-save"/></svg>Сохранить настройки</button>
</div>
</form>
</div>
<?php echofooter();

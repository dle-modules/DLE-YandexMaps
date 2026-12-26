<?php
namespace ymaps;
defined("DATALIFEENGINE") || exit;

require_once __DIR__.'/model.php';

const FILE_NAME = ENGINE_DIR.'/data/ymaps.json';
const DEFAULTS = [
    'key'=>'', 'field'=>'', 'height'=>420, 'center'=>['lat'=>55.75,'lon'=>37.62,'zoom'=>10],
    'controls'=>['zoomControl','fullscreenControl','typeSelector'], 'cluster'=>true, 'editor'=>false,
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
const CONTROLS = [
    'zoomControl'=>['Кнопки масштаба','Кнопки «+» и «−» приближают и отдаляют карту без прокрутки страницы.'],
    'fullscreenControl'=>['Полноэкранный режим','Разворачивает карту на весь экран. Повторное нажатие возвращает её на страницу.'],
    'typeSelector'=>['Выбор типа карты','Позволяет переключаться между схемой, спутниковыми снимками и гибридным видом.'],
    'searchControl'=>['Поиск адресов','Находит место на карте. Результат поиска не добавляется в новости. Запросы могут тарифицироваться.'],
    'geolocationControl'=>['Местоположение пользователя','По нажатию запрашивает разрешение браузера и показывает, где находится посетитель.'],
    'rulerControl'=>['Линейка','Посетитель отмечает несколько точек и видит общую длину линии между ними.'],
    'trafficControl'=>['Пробки','Добавляет кнопку для показа загруженности дорог там, где доступны данные.'],
    'routeButtonControl'=>['Построение маршрута','Открывает панель выбора начальной и конечной точек пути. Проверьте доступность маршрутизации по своему тарифу.']
];

function settings(bool $resolve=true): array {
    $c = is_file(FILE_NAME) ? json_decode(file_get_contents(FILE_NAME),true,12,JSON_THROW_ON_ERROR) + DEFAULTS : DEFAULTS;
    if ($resolve) {
        foreach ($c['styles'] as $id=>$style) {
            if (!isset($style['iconId'])) continue;
            $icon = $c['icons'][$style['iconId']];
            unset($icon['name']);
            $c['styles'][$id] = ['iconLayout'=>'default#image'] + $icon;
        }
    }
    return $c;
}

function imageOptions(array $style): array {
    $path = $style['iconImageHref'] ?? '';
    if (!is_string($path) || !preg_match('~^/(?:public|uploads)/ymaps/[a-zA-Z0-9_-]+\.(png|webp)$~D',$path)) {
        throw new \InvalidArgumentException('Проверьте путь к иконке');
    }
    $safe = ['iconImageHref'=>$path];
    foreach (['iconImageSize','iconImageOffset'] as $k) {
        $pair = $style[$k] ?? null;
        if (!is_array($pair) || array_keys($pair)!==[0,1]) throw new \InvalidArgumentException('Нужна пара чисел');
        foreach ($pair as $v) {
            if (!is_int($v) || abs($v)>512 || ($k==='iconImageSize' && $v<1)) throw new \InvalidArgumentException('Размер или сдвиг вне диапазона');
        }
        $safe[$k]=$pair;
    }
    return $safe;
}

function uploadIcon(array $file): array {
    $tmp = $file['tmp_name'] ?? '';
    if (($file['error'] ?? 1)!==UPLOAD_ERR_OK || !is_uploaded_file($tmp) || filesize($tmp)>1048576) {
        throw new \RuntimeException('Выберите PNG или WebP до 1 МБ.');
    }
    $info = @getimagesize($tmp);
    if (!$info || !in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_WEBP],true) || max($info[0],$info[1])>512) {
        throw new \RuntimeException('Нужен PNG или WebP размером до 512 × 512 пикселей.');
    }
    if (!function_exists('imagecreatefromstring')) throw new \RuntimeException('Для загрузки изображений требуется PHP GD.');
    $image = @imagecreatefromstring(file_get_contents($tmp));
    if (!$image) throw new \RuntimeException('Не удалось прочитать изображение.');
    imagesavealpha($image,true);
    $dir = ROOT_DIR.'/uploads/ymaps';
    $name = hash_file('sha256',$tmp).'.png';
    if ((!is_dir($dir) && !@mkdir($dir,0755,true)) || !@imagepng($image,$dir.'/'.$name)) {
        throw new \RuntimeException('Проверьте права на запись в uploads/ymaps.');
    }
    return ['path'=>'/uploads/ymaps/'.$name,'width'=>$info[0],'height'=>$info[1]];
}

function validate(array $p, array $fields, array $cats): array {
    $c = array_intersect_key($p,DEFAULTS) + DEFAULTS;
    $check = static function($ok,$msg) {
        if (!$ok) throw new \InvalidArgumentException($msg);
    };
    $check(is_string($c['key']) && strlen($c['key'])<=512, 'Слишком длинное значение поля ключа');
    $f = $fields[$c['field']] ?? [];
    $check(suitable($f), 'Выберите одноязычное текстовое поле');
    $c['center'] = point($c['center']);
    $check($c['center'] && preg_match('/^\d{3,4}$/D',(string)$c['height']) && $c['height']>=240 && $c['height']<=1200, 'Проверьте центр, масштаб и высоту');
    $c['height'] = (int)$c['height'];
    foreach (['cluster','editor'] as $k) $c[$k] = ($p[$k] ?? '')==='1';
    $c['controls'] = array_values(array_intersect(array_keys(CONTROLS),$p['controls'] ?? []));
    foreach (['hint','label','balloon'] as $k) $check(is_string($c[$k]) && strlen($c[$k])<=500,'Шаблон длиннее 500 байт');
    foreach (['styles','presets'] as $k) {
        $check(is_string($c[$k]) && strlen($c[$k])<=32768,'Проверьте размер JSON');
        $c[$k] = json_decode($c[$k],true,8,JSON_THROW_ON_ERROR);
        $check(is_array($c[$k]),'Требуется объект JSON');
    }
    if (isset($p['icons'])) {
        $check(is_string($p['icons']) && strlen($p['icons'])<=32768,'Слишком большой список иконок');
        $icons=json_decode($p['icons'],true,8,JSON_THROW_ON_ERROR);
        $check(is_array($icons),'Проверьте список иконок');
        $c['icons']=[];
        foreach ($icons as $key=>$icon) {
            $check(preg_match('/^[a-z][a-z0-9_-]{0,40}$/D',$key) && is_array($icon) && is_string($icon['name'] ?? null)
                && trim($icon['name'])!=='' && strlen($icon['name'])<=256,'Проверьте название иконки');
            $c['icons'][$key]=['name'=>trim($icon['name'])]+imageOptions($icon);
        }
    }
    $check(isset($c['styles'][0],$c['presets']['all']), 'Нужны стиль 0 и пресет all');
    foreach ($c['styles'] as $id=>$style) {
        $check(is_int($id) && ($id===0 || isset($cats[$id])) && is_array($style),'Неизвестная категория или стиль');
        if (isset($style['preset'])) {
            $check(preg_match('/^islands#(?:black|blue|brown|darkBlue|darkGreen|darkOrange|gray|green|lightBlue|night|olive|orange|pink|red|violet|yellow)(?:Icon|DotIcon|CircleIcon|CircleDotIcon|StretchyIcon)$/D',$style['preset']), 'Проверьте islands#');
            $c['styles'][$id] = ['preset'=>$style['preset']];
        } elseif (isset($style['iconId'])) {
            $check(is_string($style['iconId']) && isset($c['icons'][$style['iconId']]),'Иконка категории не найдена');
            $c['styles'][$id]=['iconId'=>$style['iconId']];
        } else {
            $c['styles'][$id]=['iconLayout'=>'default#image']+imageOptions($style);
        }
    }
    foreach ($c['presets'] as $name=>$preset) {
        $check(preg_match('/^[a-z][a-z0-9_-]{0,31}$/D',$name) && is_array($preset) &&
            !array_diff(array_keys($preset),['postId','notPostId','catId','notCatId','subcats','notSubcats','limit','startFrom']), 'Проверьте имя и параметры пресета');
        foreach (['subcats','notSubcats'] as $k) $check(is_bool($preset[$k] ?? false),'Укажите true или false');
        foreach (['limit','startFrom'] as $k) {
            $v = $preset[$k] ?? 1;
            $check(is_int($v) && $v>=($k==='limit'?1:0) && $v<=10000,'Лимит или смещение вне диапазона');
        }
        foreach (['postId','notPostId','catId','notCatId'] as $k) {
            $check(!array_key_exists($k,$preset) || is_string($preset[$k]) || is_int($preset[$k]), 'ID должны быть строкой или целым числом');
        }
        filters($preset,$cats,1,1);
    }
    return $c;
}

// Called after the engine has parsed the submitted fields and checked field permissions.
function checkSubmission(): void {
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
        \DLEXFields::$error = 'Проверьте координаты карты. Широта ±90, долгота ±180, целый масштаб 0–19. Для удаления очистите поле.';
    }
}

function save(array $config): void {
    $tmp = FILE_NAME.'.'.bin2hex(random_bytes(8));
    $data = json($config);
    if (@file_put_contents($tmp,$data,LOCK_EX)!==strlen($data) || !@rename($tmp,FILE_NAME)) {
        @unlink($tmp);
        throw new \RuntimeException('Проверьте права на engine/data');
    }
}

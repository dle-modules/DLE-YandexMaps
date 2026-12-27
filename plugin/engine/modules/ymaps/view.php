<?php
namespace ymaps;
defined("DATALIFEENGINE") || exit;

require_once __DIR__.'/settings.php';

function browser(array $c, bool $editor=false): array {
    global $config;
    if ($editor) $c=$c['editorOptions'] ?? $c;
    $options = array_intersect_key($c,array_flip(['provider','radius','key','remote','detail','field','height','controls','center','cluster','label','hint','balloon']));
    if ($editor) {
        $options['styles']=$c['styles'];
        $options['editorPopup']=$c['editorPopup'];
        $options['enabled'] = (bool)$c['editor'];
        if (!$options['enabled']) unset($options['key']);
    }
    if (($c['provider'] ?? 'yandex')!=='yandex') $options['assetBase']=rtrim($config['http_home_url'],'/').'/public/ymaps/';
    $options['style']=$c['styles'][0];
    return $options;
}

function assets(): void {
    global $config;
    static $done = false;
    if ($done) return;
    $done = true;
    $base = h(rtrim($config['http_home_url'],'/').'/public/ymaps/');
    echo '<link rel="stylesheet" href="'.$base.'map.css"><script defer src="'.$base.'map.js"></script>';
}

function editor(array $c, bool $admin=false): void {
    if ($c['field']) echo '<span hidden data-ym-editor="'.h(json(browser($c,true)+($admin ? clientLanguage(false) : []))).'"></span>';
}

function render(array $c,array $collection,bool $onlyJson): void {
    $data = preg_replace_callback('/"[^"\\\\]*(?:\\\\.[^"\\\\]*)*"/s',
        static fn($match)=>str_replace(['{','['],['\u007b','\u005b'],$match[0]),json($collection));
    $script = '<script type="application/json" class="ymaps-data">'.$data.'</script>';
    if ($onlyJson) {
        echo $script;
        return;
    }
    assets();
    echo '<section class="ymaps" data-ym-map="'.h(json(browser($c))).'">'.$script;
    echo '<div class="ym-canvas" style="height:'.$c['height'].'px"></div><div role="status">Точек · '.count($collection['features']).'</div>';
    if ($collection['truncated']) echo '<p>Достигнут предел выборки. Уточните фильтр.</p>';
    echo '<details><summary>Новости на карте</summary><ol>';
    foreach (array_slice($collection['features'],0,20) as $item) {
        echo '<li><a href="'.h($item['properties']['url']).'">'.h($item['properties']['title']).'</a></li>';
    }
    echo '</ol></details></section>';
}



function quickEditor(string &$html, array &$fields, array $values, string $root): void {
    global $config;
    $c = settings();
    $name = $c['field'];
    if (!$name || empty($fields['fields'][$name]) || !suitable(\DLEXFields::$fields['fields'][$name] ?? [])) return;

    $marker = '<span hidden data-ym-editor="'.h(json(browser($c,true))).'"></span>';
    if (!isset($values[$name]) && !$config['quick_edit_mode']) $html .= $fields['fields'][$name];
    $html .= $marker;
    $base = json($root.'public/ymaps/');
    $fields['js_functions'] .= <<<JS

(function(base) {
    if (!window.ymapsMounted) DLEloadScript(base+'map.js').catch(() => {});
})($base);

JS;
}

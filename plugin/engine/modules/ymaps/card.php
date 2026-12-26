<?php
namespace ymaps;
defined('DATALIFEENGINE') || exit;
require_once __DIR__.'/settings.php';

// DLE filters hidden blocks after image extraction. Filter the sources first.
function visibleStory(string $text, int $group, bool $canHide): string {
    $allowed = static function(string $groups) use ($group,$canHide): bool {
        $groups = trim($groups);
        return $groups === '' ? $canHide : ($group===1 || in_array((string)$group,array_map('trim',explode(',',$groups)),true));
    };
    for ($i=0; $i<12 && preg_match('~\[hide|<dlehide~i',$text); $i++) {
        $text = preg_replace_callback('~\[hide(?:\s*=\s*([\d, ]+))?\]((?:(?!\[hide).)*?)\[/hide\]~is',
            static fn($m)=>$allowed($m[1]) ? $m[2] : '',$text) ?? '';
        $text = preg_replace_callback('~<dlehide\b([^>]*)>((?:(?!<dlehide).)*?)</dlehide>~is',
            static function($m) use ($allowed) {
                if (trim($m[1])!=='' && !preg_match('~data-allowed-groups=["\']([\d,\s]*)["\']~i',$m[1],$groups)) return '';
                return $allowed($groups[1] ?? '') ? $m[2] : '';
            },$text) ?? '';
    }
    return preg_match('~\[hide|<dlehide~i',$text) ? '' : $text;
}

function cardImages(string $source): array {
    preg_match_all('~<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i',$source,$tags);
    $images = [];
    foreach ($tags[0] as $tag) {
        preg_match_all('~\s([\w:-]+)\s*=\s*(["\'])(.*?)\2~is',$tag,$attrs,PREG_SET_ORDER);
        $urls = [];
        foreach ($attrs as $attr) $urls[strtolower($attr[1])] = $attr[3];
        foreach (['data-src','src'] as $name) {
            $url = html_entity_decode(trim($urls[$name] ?? ''),ENT_QUOTES,'UTF-8');
            if (!preg_match('~^(?:https?://|/(?!/)|[\w.-]+/)~i',$url)) continue;
            $path = parse_url($url,PHP_URL_PATH);
            if (!$path || !preg_match('~\.(?:jpe?g|gif|webp|png|bmp|avif|svg)$~i',$path)
                || preg_match('~engine/data/emoticons|/spoiler-(?:plus|minus)\.~i',$path)) continue;
            $images[] = $url;
            break;
        }
    }
    return $images;
}

function visibleFields(array $row,int $gid,bool $hide): string {
    $extra = '';
    foreach (\DLEXFields::Merge($row['xfields'],$row['lang_xfields'] ?? '') as $name=>$value) {
        $field = \DLEXFields::$fields['fields'][$name] ?? [];
        $groups = $field['allow_view_usergroups'] ?? '';
        if (!$field || !empty($field['disabled']) || !is_string($value)) continue;
        if ($groups && !in_array((string)$gid,explode(',',$groups),true)) continue;
        if (!empty($field['category']) && !array_intersect(explode(',',$field['category']),explode(',',$row['category']))) continue;
        $extra .= visibleStory($value,$gid,$hide);
    }
    return $extra;
}

// Limit extensions to the card. Leave the parent template and DLE xfield tags intact.
function cards(string $tpl,array $row): string {
    global $member_id,$user_group;
    $gid = (int)($member_id['user_group'] ?? 0);
    $hide = !empty($user_group[$gid]['allow_hide']);
    $short = visibleStory($row['short_story'],$gid,$hide);
    $full = visibleStory($row['full_story'],$gid,$hide);
    $lists = [];
    if (preg_match('~(?:\{|\[(?:not-)?)image-\d+~i',$tpl)) {
        $lists['image'] = cardImages($short.visibleFields($row,$gid,$hide));
    }
    if (stripos($tpl,'fullimage-')!==false) $lists['fullimage'] = cardImages($full);
    $nativeFull = $full === $row['full_story'] && substr_count(strtolower($tpl),'{full-story limit=')===1;
    return preg_replace_callback('~\[ymaps\](.*?)\[/ymaps\]~is',static function($block) use ($lists,$short,$full,$nativeFull) {
        $html = $block[1];
        // DLE handles a single full-story limit. Keep filtered or multiple excerpts local.
        $html = preg_replace_callback('~\{(short|full)-story limit=["\'](\d+)["\']\}~i',
            static function($m) use ($short,$full,$nativeFull) {
                $isFull = strtolower($m[1])==='full';
                if ($isFull && $nativeFull) return $m[0];
                return h(clear_content($isFull ? $full : $short,min(10000,(int)$m[2])));
            },$html);
        if (!$lists) return $html;
        $pattern = '~\[((not-)?(fullimage|image)-(\d+))\]((?:(?!\[(?:not-)?(?:fullimage|image)-\d+\]).)*?)\[/\1\]~is';
        for ($i=0;$i<12 && preg_match($pattern,$html);$i++) {
            $html = preg_replace_callback($pattern,static function($m) use ($lists) {
                $present = isset($lists[strtolower($m[3])][(int)$m[4]-1]);
                return $present === ($m[2]==='') ? $m[5] : '';
            },$html);
        }
        return preg_replace_callback('~\{(fullimage|image)-(\d+)\}~i',
            static fn($m)=>h($lists[strtolower($m[1])][(int)$m[2]-1] ?? '') ?: '{THEME}/dleimages/no_image.jpg',$html);
    },$tpl) ?? $tpl;
}

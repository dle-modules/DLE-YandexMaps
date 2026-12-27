<?php
namespace ymaps;
defined("DATALIFEENGINE") || exit;

require_once __DIR__.'/settings.php';

function queryText(array $f, int $cursor, string $date, string $lang, bool $multi, bool $fallback=false): string {
    $prefix = PREFIX;
    $where = ["p.approve=1","p.date<='$date'","e.need_pass=0","e.allowed_country=''","e.not_allowed_country=''"];
    if (!$fallback) $where[] = "p.xfields<>''";
    if ($cursor) $where[] = "p.id<$cursor";
    foreach (['postId'=>'IN','notPostId'=>'NOT IN'] as $name=>$op) {
        if ($f[$name]) $where[] = "p.id $op (".implode(',',array_map('intval',$f[$name])).")";
    }
    if ($multi && $f['catId'] && !isset($f['catId'][0])) {
        $where[] = "p.id IN (SELECT news_id FROM {$prefix}_post_extras_cats WHERE cat_id IN (".implode(',',array_map('intval',$f['catId']))."))";
    }
    if (!$multi && $f['catId']) {
        $where[] = "p.category IN ('".implode("','",array_map('intval',$f['catId']))."')";
    }
    $index = $f['postId'] ? 'PRIMARY' : 'approve_id';
    $join = $lang ? "LEFT JOIN {$prefix}_post_lang t ON t.news_id=p.id AND t.language='$lang'" : '';
    $title = $lang ? "COALESCE(NULLIF(t.title,''),p.title)" : 'p.title';
    return "SELECT p.id,p.category,p.xfields,e.access,$title AS title FROM {$prefix}_post p FORCE INDEX ($index)
        STRAIGHT_JOIN {$prefix}_post_extras e ON e.news_id=p.id $join WHERE ".implode(' AND ',$where)." ORDER BY p.id DESC LIMIT 500";
}

function feature(array $r, array $c, string $url): ?array {
    $values = \DLEXFields::Merge(stripslashes($r['xfields']));
    $pt = point($values[$c['field']] ?? null);
    if (!$pt && !empty($c['fallbackCenter']) && trim((string)($values[$c['field']] ?? ''))==='') $pt=$c['center'];
    if (!$pt) return null;
    $id = (int)$r['id'];
    $style = $c['styles'][0];
    foreach (explode(',',$r['category']) as $cat) {
        if (isset($c['styles'][$cat])) {
            $style = $c['styles'][$cat];
            break;
        }
    }
    $title = html_entity_decode(strip_tags(stripslashes($r['title'])),ENT_QUOTES,'UTF-8');
    return ['type'=>'Feature','id'=>$id,'geometry'=>['type'=>'Point','coordinates'=>[$pt['lon'],$pt['lat']]],
        'properties'=>['title'=>$title,'url'=>str_replace('ymapsID',(string)$id,$url),'zoom'=>$pt['zoom'],'style'=>$style]];
}

function collect(array $c, array $f, array $field): array {
    global $db, $config, $member_id, $user_group, $_TIME;
    $gid = (int)($member_id['user_group'] ?? 0);
    $out = ['type'=>'FeatureCollection','features'=>[],'truncated'=>false];
    if (!isset($user_group[$gid]) || !canView($field,$gid)) return $out;
    $language = \DLELanguage::Get();
    $lang = !empty($language['enabled']) && empty($language['deleting']) && isset($language['url']) ? $db->safesql($language['code']) : '';
    $group = $user_group[$gid];
    $url = \DLEUrl::BuildUrl('index',['query'=>'newsid=ymapsID']);
    if (!preg_match('~^(?:https?://|/(?!/))~i',$url)) throw new \RuntimeException('URL');
    $salt = hash('sha256',serialize(['4.1',$url,$gid,$group['allow_cats'],$group['not_allow_cats'],$field,$lang,$config['skin'],$c,$f]));
    $cursor = $seen = 0;
    $date = date('Y-m-d H:i:s',$_TIME);
    // Recheck access before using any cached payload. Cache only the conversion of this exact batch.
    for ($page=0; $page<40; $page++) {
        $q = $db->query(queryText($f,$cursor,$date,$lang,!empty($config['allow_multi_category']),!empty($c['fallbackCenter'])),false);
        if (!$q) throw new \RuntimeException('SQL');
        $rows = [];
        $count = 0;
        while ($row = $db->get_row($q)) {
            $count++;
            $cursor = (int)$row['id'];
            if (allowed($row,$group,$gid,$field,$f)) $rows[] = $row;
        }
        $db->free($q);
        if ($rows) {
            $key = hash('sha256',$salt.serialize($rows));
            $data = dle_cache('news_ymaps',$key,true,'15m');
            if ($data) {
                $batch = json_decode($data,true,12,JSON_THROW_ON_ERROR);
            } else {
                $batch = [];
                foreach ($rows as $item) {
                    $feature = feature($item,$c,$url);
                    if ($feature) $batch[] = $feature;
                }
                $data = json($batch);
                create_cache('news_ymaps',$data,$key,true,'15m');
            }
            foreach ($batch as $item) {
                if ($seen++ < $f['startFrom']) continue;
                if (count($out['features']) >= $f['limit']) {
                    $out['truncated'] = true;
                    return $out;
                }
                $out['features'][] = $item;
            }
        }
        if ($count<500) return $out;
    }
    $out['truncated'] = true;
    return $out;
}

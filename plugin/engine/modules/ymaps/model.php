<?php
namespace ymaps;
defined("DATALIFEENGINE") || exit;

function point($input): ?array {
    if (is_string($input) && strlen($input) <= 512) {
        $input = json_decode(html_entity_decode($input, ENT_QUOTES, 'UTF-8'), true, 4);
    }
    $out = [];
    foreach (['lat'=>90, 'lon'=>180, 'zoom'=>19] as $key=>$bound) {
        $v = $input[$key] ?? null;
        if (!is_numeric($v) || !is_finite((float)$v) || abs((float)$v) > $bound) return null;
        if ($key === 'zoom' && ($v < 0 || floor($v) != $v)) return null;
        $out[$key] = (float)$v;
    }
    return $out;
}

function ids(string $list, int $current=0): array {
    if ($list === '') return [];
    if (strlen($list)>2048) throw new \InvalidArgumentException('Слишком длинный список ID');
    $result = [];
    foreach (explode(',', $list) as $token) {
        $token = trim($token);
        if ($token === 'this') $token = (string)$current;
        if (!preg_match('/^([1-9]\d{0,8})(?:-([1-9]\d{0,8}))?$/D', $token, $m))
            throw new \InvalidArgumentException('Проверьте ID и контекст this');
        $a = (int)$m[1];
        $b = (int)($m[2] ?? $a);
        if ($b<$a || $b-$a+count($result)>=1000) throw new \InvalidArgumentException('Диапазон вне лимита 1000 ID');
        for ($i=$a; $i<=$b; $i++) $result[$i] = $i;
    }
    return $result;
}

function filters(array $preset, array $cats, int $post, int $cat): array {
    $out = [];
    foreach (['postId','notPostId','catId','notCatId'] as $name) {
        $category = in_array($name,['catId','notCatId'],true);
        $items = ids($preset[$name] ?? '', $category ? $cat : $post);
        if ($category && $items && !empty($preset[$name==='catId'?'subcats':'notSubcats'])) {
            $children = [];
            foreach ($cats as $id=>$row) $children[$row['parentid']][] = (int)$id;
            $todo = array_values($items);
            while ($todo) {
                foreach ($children[array_pop($todo)] ?? [] as $child) {
                    if (isset($items[$child])) continue;
                    if (count($items)>=2000) throw new \InvalidArgumentException('Слишком много подкатегорий');
                    $todo[] = $items[$child] = $child;
                }
            }
        }
        $out[$name] = $items;
    }
    return $out + ['limit'=>$preset['limit'] ?? 10000,'startFrom'=>$preset['startFrom'] ?? 0];
}

function narrowCategory(array $filter,int $id,array $cats): array {
    if (!isset($cats[$id]) || isset($filter['notCatId'][$id]) ||
        ($filter['catId'] && !isset($filter['catId'][$id]))) throw new \InvalidArgumentException('Категория недоступна');
    $filter['catId'] = [$id=>$id];
    return $filter;
}

function allowed(array $row, array $group, int $gid, array $field, array $filter): bool {
    if ((news_permission($row['access'])[$gid] ?? 0) == 3) return false;
    $cats = explode(',', $row['category'] ?: '0');
    $allow = explode(',', $group['allow_cats'] ?? '');
    if ($allow[0] !== 'all' && array_diff($cats,$allow)) return false;
    if (array_intersect($cats,explode(',', $group['not_allow_cats'] ?? ''))) return false;
    if (!empty($field['category']) && !array_intersect($cats,explode(',',$field['category']))) return false;
    if ($filter['catId'] && !array_intersect($cats,$filter['catId'])) return false;
    return !array_intersect($cats,$filter['notCatId']);
}

function suitable(array $field): bool {
    return ($field['type'] ?? '')==='text' && empty($field['multilingual']) && empty($field['disabled'])
        && empty($field['dynamic']) && empty($field['use_as_links']);
}

function canView(array $field, int $gid): bool {
    $groups = $field['allow_view_usergroups'] ?? '';
    return $gid>0 && suitable($field)
        && (!$groups || in_array((string)$gid, explode(',', $groups),true));
}

function h($value): string {
    return str_replace(['{','['],['&#123;','&#91;'],htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

function json($value): string {
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

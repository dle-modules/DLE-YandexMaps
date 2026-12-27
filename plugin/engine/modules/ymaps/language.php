<?php
namespace ymaps;
defined('DATALIFEENGINE') || exit;

const LANGUAGES = [
    'Arabic','Armenian','Belarusian','Chinese','Czech','English','French','German','Hebrew',
    'Hindi','Indonesian','Italian','Kazakh','Nederlands','Persian','Polish','Portuguese',
    'Romanian','Russian','Spanish','Thai','Turkish','Ukrainian','Uzbek','Vietnamese'
];

function adminLanguage(): string {
    $name = $GLOBALS['selected_language'] ?? $GLOBALS['config']['langs'] ?? 'Russian';
    return in_array($name, LANGUAGES, true) ? $name : 'English';
}

function dictionary(string $name): array {
    static $cache = [];
    if (!in_array($name, LANGUAGES, true)) return [];
    if (!isset($cache[$name])) {
        $path = __DIR__.'/language/'.$name.'.lng';
        try {
            $data = is_file($path) ? require $path : [];
        } catch (\Throwable $e) {
            $data = [];
        }
        $cache[$name] = is_array($data)
            ? array_filter($data, static fn($s) => is_string($s) && trim($s) !== '') : [];
    }
    return $cache[$name];
}

function messages(): array {
    static $cache = [];
    $lang = adminLanguage();
    return $cache[$lang] ??= dictionary($lang) + dictionary('English') + dictionary('Russian');
}

function t(string $key, array $values = []): string {
    return strtr(messages()[$key] ?? '['.$key.']', $values);
}

function isRtl(): bool {
    return in_array(adminLanguage(), ['Arabic','Hebrew','Persian'], true);
}

// Keep signs and endpoints together in both HTML help and plain-text errors.
function numericRanges(string $text): string {
    if (!isRtl()) return $text;
    return preg_replace('/±\d+|-?\d+ *– *\d+/u', "\u{2066}$0\u{2069}", $text);
}

function clientLanguage(bool $settings): array {
    $lang = adminLanguage();
    $keys = $settings ? ['admin','engine'] : ['editor','engine'];
    $labels = array_filter(messages(), static fn($key) => in_array(explode('.', $key)[0], $keys, true)
        || in_array($key, ['map.lat','map.lon','map.zoom','marker.title','error.iconPath','text.number',
            'editor.unavailable','editor.closed'], true), ARRAY_FILTER_USE_KEY);
    if (!$settings) $labels['editor.range'] = numericRanges(t('editor.range'));
    $iconLabels = [];
    if ($settings) {
        foreach (['blue1'=>'icon.blue55','blue2'=>'icon.blue48','blue3'=>'icon.blue41','human'=>'icon.human'] as $id=>$key) {
            $iconLabels[$id] = [DEFAULTS['icons'][$id]['name'],t($key)];
        }
    }
    return [
        'iconLabels' => $iconLabels,
        'labels' => $labels,
        'locale' => ['Russian'=>'ru_RU','Ukrainian'=>'uk_UA','Turkish'=>'tr_TR'][$lang] ?? 'en_RU',
        'rtl' => isRtl()
    ];
}

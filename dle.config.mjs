import { readFile } from 'node:fs/promises'
import { join } from 'node:path'

export default {
  input: 'plugin',
  files: [
    'engine/ajax/ymaps.php',
    'engine/inc/ymaps.php',
    'engine/modules/ymaps.php',
    'public/ymaps/map.js',
    'public/ymaps/map.css',
    'public/ymaps/icon.svg',
    'engine/modules/ymaps/*.php',
    'public/ymaps/pin-*.png',
    'public/ymaps/templates/*.tpl',
  ],
  async transformManifest(xml, { input, metadata, files }) {
    if (metadata.dleversion !== '22.0' || metadata.versioncompare !== 'greater' ||
        !/<notice>\s*<!\[CDATA\[\s*[^\s\]]/.test(xml) || !files.includes(metadata.icon)) {
      throw new Error('Проверьте версию DLE, уведомление и путь к SVG в ymaps.xml')
    }
    // В списке плагинов DLE использует SVG, в меню админки — symbol.
    const svg = (await readFile(join(input, metadata.icon), 'utf8')).trim()
    const body = svg.match(/^<svg\b[^>]*>([\s\S]+)<\/svg>$/)?.[1]
    if (!body) throw new Error('Не удалось прочитать SVG иконки')
    const symbol = '<symbol stroke="none" viewBox="0 0 48 48">' +
      body.replaceAll('fill="#009BB5"', 'fill="currentColor"') + '</symbol>'
    const paths = symbol.match(/<path\b[^>]*>/g)
    if (!paths?.length || paths.some(path => !path.includes('fill="currentColor"')) ||
        symbol.includes("'") || Buffer.byteLength(symbol) > 16384) {
      throw new Error('Проверьте цвет, кавычки и размер иконки меню')
    }
    const parts = xml.split('{ymaps_icon}')
    if (parts.length !== 3) throw new Error('В ymaps.xml нужны два маркера {ymaps_icon}')
    return parts.join(symbol)
  },
}

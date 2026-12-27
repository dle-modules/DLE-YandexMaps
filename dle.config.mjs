import { readFile, mkdir, copyFile, writeFile } from 'node:fs/promises'
import { build } from 'esbuild'
import { join } from 'node:path'

// Stage the pinned browser distributions without shipping node_modules.
const vendor = 'public/ymaps/vendor'
const assets = {
  'openlayers.txt': 'ol/LICENSE.md',
  'supercluster.js': 'supercluster/dist/supercluster.min.js',
  'kdbush.txt': 'kdbush/LICENSE',
  'supercluster.txt': 'supercluster/LICENSE',
}
await mkdir(join('plugin',vendor), {recursive:true})
for (const [file,source] of Object.entries(assets)) {
  if (!file.endsWith('.js')) await copyFile(join('node_modules',source),join('plugin',vendor,file))
}

const source = async file => (await readFile(join('node_modules',assets[file]),'utf8')).split('//# sourceMappingURL')[0]
await writeFile(join('plugin',vendor,'supercluster.js'),[
  'const module={exports:{}},exports=module.exports;',
  await source('supercluster.js'),
  'export default module.exports;',
].join('\n'))
await build({
  entryPoints: ['plugin/public/ymaps/openlayers.js'],
  outdir: join('plugin',vendor), bundle:true, minify:true, format:'esm', target:'es2020'
})
export default {
  input: 'plugin',
  files: [
    vendor+'/openlayers.js', vendor+'/openlayers.css',
    ...Object.keys(assets).map(file=>vendor+'/'+file),
    'engine/ajax/ymaps.php',
    'engine/inc/ymaps.php',
    'engine/modules/ymaps.php',
    'public/ymaps/map.js',
    'public/ymaps/engines.js',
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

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
    'engine/modules/ymaps/language/*.lng',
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
    return localizeNotice(parts.join(symbol), input, files)
  },
}
const codes = {
  Arabic:'ar', Armenian:'hy', Belarusian:'be', Chinese:'zh', Czech:'cs', English:'en',
  French:'fr', German:'de', Hebrew:'he', Hindi:'hi', Indonesian:'id', Italian:'it',
  Kazakh:'kk', Nederlands:'nl', Persian:'fa', Polish:'pl', Portuguese:'pt', Romanian:'ro',
  Russian:'ru', Spanish:'es', Thai:'th', Turkish:'tr', Ukrainian:'uk', Uzbek:'uz', Vietnamese:'vi'
}

// DLE processes [lang] in the plugin notice. Keep the seven code samples shared
// so the serialized article fits in the TEXT column even after BBCode processing.
async function localizeNotice(xml, input, files) {
  const packs = {}
  let reference
  for (const [name,code] of Object.entries(codes)) {
    const path = 'engine/modules/ymaps/language/'+name+'.lng'
    if (!files.includes(path)) throw Error('Missing language file: '+path)
    const source = await readFile(join(input,path),'utf8')
    const messages = {}
    for (const line of source.split(/\r?\n/)) {
      if (!line.trimStart().startsWith("'")) continue
      const match = line.match(/^    '([\w.]+)' => '((?:[^'\\]|\\['\\])+)',$/)
      if (!match || Object.hasOwn(messages,match[1]) || !match[2].trim() || /[⁇�]/.test(line)) {
        throw Error(path+' invalid or duplicate entry: '+line)
      }
      messages[match[1]] = match[2].replace(/\\(['\\])/g,'$1')
    }
    const signature = Object.keys(messages).sort().map(key =>
      key+':'+(messages[key].match(/\{\w+\}/g) || []).sort().join(',')).join('\n')
    reference ??= signature
    if (!signature || signature!==reference) throw Error(path+' inconsistent keys or placeholders')
    const literals = {
      'filter.help':['ymName','all'], 'filter.example':['cafe'],
      'filter.categoryHelp':['this'], 'filter.postHelp':['this','fullstory.tpl'],
      'error.context':['this'], 'error.defaults':['0','all'], 'error.boolean':['true','false'],
      'error.preset':['islands#'], 'error.template':['500'], 'error.range':['1000'],
      'icon.uploadHelp':['PNG','WebP','512 × 512'], 'error.dimensions':['PNG','WebP','512 × 512'],
      'error.format':['PNG','WebP'], 'icon.pathHelp':['/public/ymaps/','/uploads/ymaps/'],
      'error.read':['engine/data/ymaps.json'], 'doc.city':['ymName=city'], 'engine.webgl':['WebGL 2']
    }
    for (const [key,tokens] of Object.entries(literals)) {
      for (const token of tokens) {
        if (!messages[key]?.includes(token)) throw Error(path+' '+key+' missing '+token)
      }
    }
    const colors = Object.keys(messages).filter(key => key.startsWith('color.'))
    if (new Set(colors.map(key => messages[key].trim())).size !== 16) throw Error(path+' expected 16 distinct colors')
    packs[code] = messages
  }
  return xml.replace(/<notice><!\[CDATA\[([\s\S]*?)\]\]><\/notice>/, (_,body) => {
    const parts = body.split(/(<pre><code>.*?<\/code><\/pre>)/g)
    const headings = ['article','layout','all','city','editor','data','remote']
    if (parts.length!==15) throw Error('Expected seven map examples')
    const notice = parts.map((part,i) => {
      if (i%2) return part
      return Object.entries(packs).map(([code,m]) => {
        const text = key => m['doc.'+key].replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;')
        let html = ''
        if (code==='ru') html=part.trim()
        else if (i===14) html='<p>'+text('check')+'</p><p>'+text('update')+'</p>'
        else {
          if (!i) html='<h3>OpenLayers + OpenStreetMap / Yandex Maps / MMaps</h3>'+
            ['field','map','point','template'].map(key=>'<p>'+text(key)+'</p>').join('')
          const suffix = [' · fullstory.tpl',' · public/ymaps/templates/detail.tpl → ymaps/detail.tpl','','',' · addnews.tpl',' · .ymaps-data (JSON)','']
          html+='<p>'+text(headings[i/2])+suffix[i/2]+'</p>'
        }
        return '[lang='+code+']'+html+'[/lang]'
      }).join('')
    }).join('\n')
    if (Buffer.byteLength(notice)>63000) throw Error('Plugin documentation exceeds TEXT budget')
    return '<notice><![CDATA['+notice+']]></notice>'
  })
}

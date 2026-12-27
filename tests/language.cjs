const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const { readdirSync } = require('node:fs');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let html;
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.hostname==='tile.openstreetmap.org') return route.fulfill({path:'plugin/public/ymaps/pin-blue1.png'});
      if (url.hostname!=='example.test') return route.abort();
      if (url.pathname==='/') return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
      if (url.pathname.startsWith('/public/ymaps/')) return route.fulfill({path:'plugin'+url.pathname});
      return route.abort();
    });
    const languages = readdirSync('plugin/engine/modules/ymaps/language').filter(f=>f.endsWith('.lng'));
    assert.equal(languages.length,25);
    let baseline;
    for (const file of languages) {
      const language = file.slice(0,-4);
      const rtl = ['Arabic','Hebrew','Persian'].includes(language);
      html = execFileSync(process.env.PHP || 'php',['-n','tests/fixture.php','localized','',language],{encoding:'utf8'});
      assert.doesNotMatch(html,/Warning:|Fatal error:|\[\w+\.\w+\]/);
      html='<div id="wb-tabs"><a id="wb-tab-map" href="?mod=ymaps" aria-selected="true">Map</a></div>'+html;
      await page.goto('https://example.test/');
      // Reproduce DLE's horizontally scrolling mobile navigation on a direct link.
      await page.addStyleTag({content:'.sidenav{width:360px;display:flex;overflow-x:auto}.sidenav a{flex:0 0 145px}'});
      await page.evaluate(rtl=>{
        document.documentElement.dir=rtl?'rtl':'ltr';
        location.hash='ymaps-filters';
      },rtl);
      await page.addScriptTag({url:'https://example.test/public/ymaps/map.js'});
      assert(await page.evaluate(()=>{
        const nav=document.querySelector('.sidenav');
        const item=nav.querySelector('[aria-current=page]');
        const box=nav.getBoundingClientRect(), selected=item.getBoundingClientRect();
        return item.dataset.ymTab==='filters' && selected.left>=box.left && selected.right<=box.right;
      }),language);
      if (rtl) {
        const range=await page.locator('label[for="ymaps-center[lat]"] + small').textContent();
        assert(range.includes('\u2066-90 – 90\u2069'),language);
      }
      await page.evaluate(()=>{
        document.querySelector('[data-ym-tab=main]').click();
        document.querySelector('[name=editor]').click();
        document.querySelector('[data-center-map]').click();
      });
      await page.waitForSelector('#ymaps-main .ol-zoom-in',{timeout:4000});
      const result=await page.evaluate(()=>{
        const {labels}=JSON.parse(document.querySelector('[data-ym-admin]').dataset.ymLanguage);
        const zoom=document.querySelector('#ymaps-main .ol-zoom-in');
        return zoom.title===labels['map.zoom']+' +' &&
          document.querySelector('#ymaps-main [data-preview-status]').textContent===labels['admin.move'];
      });
      assert(result,language);
      await page.locator('[name=editor]').uncheck();
      const state = await page.evaluate(() => {
        const form=document.querySelector('[data-ym-admin]');
        const settings=JSON.parse(form.dataset.ymLanguage);
        const editor=JSON.parse(document.querySelector('[data-ym-editor]').dataset.ymEditor);
        const buttons=document.querySelectorAll('.ym-row button');
        if (buttons[1].textContent!==editor.labels['editor.copy']) throw Error('editor label');
        buttons[2].click();
        if (document.querySelector('.ymaps [role=status]').textContent!==editor.labels['editor.deleted']) throw Error('editor status');
        for (const link of document.querySelectorAll('[data-ym-tab]')) {
          link.click();
          if (form.querySelector('[data-ym-section]:not([hidden])').dataset.ymSection!==link.dataset.ymTab) throw Error('tab');
        }
        if (form.querySelector('[data-preset] option[value="native:openlayers"]')?.textContent!==settings.labels['admin.default']) throw Error('default marker');
        form.dispatchEvent(new Event('submit',{cancelable:true}));
        return {rtl:form.closest('[data-ym-settings]').dir,values:Object.fromEntries(new FormData(form))};
      });
      assert.equal(state.rtl,rtl?'rtl':'');
      assert.equal(state.values.provider,'openlayers');
      baseline ??= state.values;
      assert.deepEqual(state.values,baseline,language);
      if (language==='Arabic' || language==='English') {
        await page.goto('about:blank');
        await page.goto('https://example.test/');
        await page.addScriptTag({url:'https://example.test/public/ymaps/map.js'});
        assert.equal(await page.locator('[data-ym-tab][aria-current=page]').getAttribute('data-ym-tab'),'text');
      }
      assert.deepEqual(errors,[],language);
    }
    console.log('25 languages, editor, tabs, OpenLayers and unchanged form values PASS');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1});

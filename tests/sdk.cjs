// Explicit online smoke test. Never sends the site's settings or a production key.
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const assert=require('node:assert/strict');

function fixture(mode) {
  const cmd=process.env.PHP_IMAGE?'docker':process.env.PHP||'php';
  const prefix=process.env.PHP_IMAGE?['run','--rm','--network','none','-v',process.cwd()+':/repo:ro','-w','/repo',process.env.PHP_IMAGE,'php']:[];
  return execFileSync(cmd,[...prefix,'-n','tests/fixture.php',mode],{encoding:'utf8'});
}
(async()=>{
  const browser=await chromium.launch();
  try {
    for(const mode of ['card','admin']) {
      const page=await browser.newPage({viewport:{width:390,height:840}});
      const html=fixture(mode);
      page.setDefaultTimeout(20000);
      const errors=[]; page.on('pageerror',e=>errors.push(e.message));
      await page.route('http://127.0.0.1:18881/',r=>r.fulfill({contentType:'text/html',body:'<!doctype html><meta charset="utf-8">'+html}));
      await page.route('https://example.test/**',r=>r.request().resourceType()==='fetch'?r.fulfill({json:{features:[]}}):r.abort());
      await page.goto('http://127.0.0.1:18881/');
      await page.addStyleTag({path:'plugin/public/ymaps/map.css'});
      await page.addScriptTag({path:'plugin/public/ymaps/map.js'});
      if(mode==='admin'){
        await page.locator('[name=profile]').selectOption('yandex');
        await page.locator('[name=editor]').check();
        await page.locator('[data-ym-tab=controls]').click();
        await page.locator('[value=routeEditor]').check();
        await page.locator('[data-ym-tab=main]').click();
        await page.locator('[data-center-map]').click();
        const canvas=page.locator('[data-ym-section=main] .ym-canvas');
        await canvas.locator('ymaps').first().waitFor();
        const lat=page.locator('[name="center[lat]"]');
        const before=await lat.inputValue();
        await canvas.click({position:{x:140,y:145}});
        await page.waitForFunction(old=>document.getElementsByName('center[lat]')[0].value!==old,before);
      }else{
        await page.locator('[data-ym-card] .ym-open').click();
        const canvas=page.locator('dialog[open] .ym-canvas');
        await canvas.locator('ymaps').first().waitFor();
        await page.keyboard.press('Escape');
        await page.locator('.ym-open').first().click();
        await canvas.locator('ymaps').first().waitFor();
        await canvas.click({position:{x:140,y:140}});
        await page.waitForFunction(()=>document.getElementsByName('xfield[geo]')[0].value);
        assert.equal(await page.locator('script[src*="api-maps.yandex.ru/2.1/"]').count(),1);
      }
      assert.deepEqual(errors,[]);
      console.log(mode,'SDK PASS');
      await page.close();
    }
  }finally{await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1});

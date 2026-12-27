const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const assert=require('node:assert/strict');
const path=require('node:path');
const origin='http://localhost:39124';
const fixture=(...args)=>execFileSync(process.env.PHP||'php',['-n','tests/fixture.php',...args],{encoding:'utf8'});
(async()=>{
 const browser=await chromium.launch(process.env.LIVE_MAPS?{channel:'msedge'}:{});
 try {
  const admin=await browser.newPage();
  await admin.setContent(fixture('admin'));
  await admin.addScriptTag({path:'plugin/public/ymaps/map.js'});
  const values=await admin.evaluate(()=>{
    const form=document.querySelector('[data-ym-admin]');
    const set=(selector,v)=>{
      const el=form.querySelector(selector);
      el.value=v;
      el.dispatchEvent(new Event('change',{bubbles:true}));
      if(el.value!==v) throw Error(selector+' missing '+v);
    };
    set('[name=profile]','openlayers');
    set('[data-category]','1');
    set('[data-preset]','human');
    set('[name=height]','567');
    set('[name=profile]','mmapps');
    set('[data-preset]','blue2');
    set('[name=profile]','openlayers');
    if(form.querySelector('[data-preset]').value!=='human') throw Error('Lost icon');
    form.dispatchEvent(new Event('submit',{cancelable:true}));
    return Object.fromEntries(new FormData(form));
  });
  const profiles=JSON.parse(values.profiles);
  assert.equal(values.profile,'openlayers');
  assert.equal(profiles.openlayers.styles[1].iconId,'human');
  assert.equal(profiles.openlayers.height,567);
  assert.equal(profiles.mmapps.styles[1].iconId,'blue2');
  assert.equal(profiles.mmapps.height,420);
  assert.equal(JSON.parse(values.styles)[0].preset,'islands#blueDotIcon');
  await admin.close();
  console.log('profiles PASS');
  if (process.env.LIVE_OSM) {
    // Only one initial viewport. All interaction and load tests use local tiles.
    const osm=await browser.newPage({viewport:{width:720,height:540}});
    await osm.route(origin+'/**',r=>{
      const url=new URL(r.request().url());
      return url.pathname==='/' ? r.fulfill({contentType:'text/html; charset=utf-8',body:fixture('openlayers').split('<span hidden data-ym-editor')[0]})
        : r.fulfill({path:path.join('plugin',url.pathname)});
    });
    try {
      const tile=osm.waitForResponse(r=>r.url().startsWith('https://tile.openstreetmap.org/') && r.ok());
      await osm.goto(origin);
      assert.equal((await tile).headers()['content-type'],'image/png');
      console.log('OSM tiles PASS');
    } finally {await osm.close()}
  }
  const blocked=await browser.newPage();
  await blocked.addInitScript(()=>HTMLCanvasElement.prototype.getContext=()=>null);
  await blocked.route('**/*',r=>{
    const url=new URL(r.request().url());
    if (url.origin!==origin) return r.abort();
    return url.pathname==='/' ? r.fulfill({contentType:'text/html; charset=utf-8',body:fixture('mmapps')})
      : r.fulfill({path:path.join('plugin',url.pathname)});
  });
  await blocked.goto(origin);
  await blocked.locator('[data-ym-map] .ym-error').waitFor();
  assert.match(await blocked.locator('[data-ym-map] .ym-error').innerText(),/WebGL/);
  assert.equal(await blocked.locator('details a').count(),4);
  await blocked.close();
  console.log('WebGL fallback PASS');
  for(const name of (process.env.LIVE_MAPS?['openlayers','mmapps']:['openlayers'])) {
   const page=await browser.newPage({viewport:{width:800,height:1100}});
   page.setDefaultTimeout(12000);
   const errors=[];
   page.on('pageerror',e=>{errors.push(e.message);console.error(e.message)});
   await page.route('**/*',route=>{
     const url=new URL(route.request().url());
     if(url.origin===origin && url.pathname.startsWith('/public/ymaps/'))
       return route.fulfill({path:path.join('plugin',url.pathname)});
     if(url.origin===origin && url.pathname==='/admin') return route.fulfill({contentType:'text/html; charset=utf-8',
       body:'<!doctype html><link rel="stylesheet" href="/public/ymaps/map.css">'+fixture('admin').replaceAll('https://example.test/',origin+'/')+'<script src="/public/ymaps/map.js"></script>'});
     if(url.origin===origin) return route.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html>'+fixture(name,url.search.slice(1))});
     if(url.hostname==='tile.openstreetmap.org') return route.fulfill({path:'plugin/public/ymaps/pin-blue1.png'});
     if(name==='mmapps' && url.hostname.endsWith('.mmapps.ru')) return route.continue();
     return route.abort();
   });
   await page.addInitScript(()=>document.addEventListener('ymaps:ready',e=>window.result=e.detail));
   try {
    await page.goto(origin);
    await page.waitForFunction(()=>window.result);
    const ol=name==='openlayers';
    const olView=page.locator('[data-ym-map] .ol-viewport');
    async function checkCanvas(clustered) {
      const clickFeature=async (id,dy=0)=>{
        const [x,y]=await page.evaluate(id=>{
          const {manager,map}=result;
          const feature=manager.getFeatures().find(f=>(f.get('features')||[f]).some(item=>item.getId()===id));
          return map.getPixelFromCoordinate(feature.getGeometry().getCoordinates());
        },id);
        await olView.click({position:{x,y:y+dy}});
      };
      if(clustered) {
        assert.equal(await page.evaluate(()=>result.manager.getFeatures().length),1);
        await clickFeature(1);
        await page.waitForFunction(()=>result.map.getView().getZoom()===19);
        assert.equal(await page.evaluate(()=>result.manager.getFeatures().length),3);
      } else {
        await page.evaluate(()=>{result.map.getView().setZoom(19);result.map.renderSync()});
      }
      await clickFeature(1);
      await page.locator('.ym-ol-popup .ym-map-list a').first().waitFor();
      assert.equal(await page.locator('.ym-ol-popup .ym-map-list a').count(),2);
      await page.locator('.ym-ol-popup button').click();
      await page.waitForFunction(()=>performance.getEntriesByType('resource').some(r=>r.name.endsWith('pin-human.png')));
      await page.waitForFunction(()=>{
        const {map,manager}=result;
        const f=manager.getFeatures().find(f=>(f.get('features')||[f]).some(i=>i.getId()===4));
        const [x,y]=map.getPixelFromCoordinate(f.getGeometry().getCoordinates());
        return !map.getView().getAnimating() && map.hasFeatureAtPixel([x,y-22]);
      });
      await clickFeature(4,-22);
      await page.locator('.ym-ol-popup a[href="/news/4"]').waitFor();
    }
    if(ol) await checkCanvas(true);
    else {
      const group=page.locator('.ym-group').first();
      await group.click();
      await page.evaluate(()=>{
        result.map.camera.setView({center:{latitude:55.75,longitude:37.62},zoom:18},{mode:'jump'});
      });
      await page.locator('[data-ym-map] img[src$="pin-human.png"]').first().waitFor();
      await page.locator('[data-ym-map] .geo-object-marker').first().click();
      await page.locator('.ym-map-list a').first().waitFor({timeout:1500});
      assert.equal(await page.locator('.ym-map-list a').count(),2);
    }
    const editor=page.locator('.ymaps:not([data-ym-map]) .ym-canvas');
    await editor.locator('canvas').first().waitFor();
    await page.locator('[data-ym-editor-ready]').waitFor();
    await editor.click({position:{x:200,y:200}});
    await page.waitForFunction(()=>document.querySelector('[name="xfield[geo]"]').value);
    const saved=JSON.parse(await page.locator('[name="xfield[geo]"]').inputValue());
    assert.equal(saved.zoom,10);
    const pin=ol?editor:editor.locator('.geo-object-marker').first();
    await pin.scrollIntoViewIfNeeded();
    const rect=await pin.boundingBox();
    await page.mouse.move(rect.x+(ol?200:rect.width/2),rect.y+(ol?200:rect.height/2));
    await page.mouse.down();
    await page.mouse.move(rect.x+(ol?250:70),rect.y+(ol?160:-40),{steps:10});
    await page.mouse.up();
    await page.waitForFunction(lon=>JSON.parse(document.querySelector('[name="xfield[geo]"]').value).lon!==lon,saved.lon,{timeout:1500});

    await page.getByText('Удалить точку').click();
    assert.equal(await page.locator('[name="xfield[geo]"]').inputValue(),'');
    await page.goto(origin+'/?plain');
    await page.waitForFunction(()=>window.result);
    assert.equal(await page.locator('.ym-group').count(),0);
    if(ol) await checkCanvas(false);
    else {
      const same=page.locator('[data-ym-map] .geo-object-marker').first();
      await same.waitFor();
      await page.evaluate(()=>{
        result.map.camera.setView({center:{latitude:55.75,longitude:37.62},zoom:18},{mode:'jump'});
      });
      await same.click();
      await page.locator('.ym-map-list a').first().waitFor();
      assert.equal(await page.locator('.ym-map-list a').count(),2);
    }
    assert.deepEqual(errors,[]);
    if (process.env.MAP_BENCH) {
      const measurements=await page.evaluate(async name=>{
        const lib=await import('/public/ymaps/engines.js');
        const base=JSON.parse(document.querySelector('[data-ym-map]').dataset.ymMap);
        const metrics=[];
        const host=document.createElement('div');
        host.style.cssText='width:800px;height:420px';
        document.body.replaceChildren(host);
        for (const cluster of [true,false]) {
          const c={...base,cluster};
          const api=await lib.load(c);
          for (const size of [1,100,1000,10000]) {
            const features=Array.from({length:size},(_,i)=>({id:i+1,type:'Feature',
              geometry:{type:'Point',coordinates:[37.61+(i%100)*.001,55.75+Math.floor(i/100)*.001]},
              properties:{style:base.style,zoom:10}}));
            const m=await api.create(host,c,c.center);
            const start=performance.now();
            m.show(features,()=>({}));
            const sync=Math.round(performance.now()-start);
            await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
            metrics.push({name,cluster,size,sync,frames:Math.round(performance.now()-start),nodes:host.querySelectorAll('*').length});
            if (name!=='openlayers' && !cluster && size===10000) {
              const pager=host.previousElementSibling;
              if (!pager || pager.hidden) throw Error('Missing pagination');
              pager.lastElementChild.click();
              if(!pager.textContent.includes('501–1000')) throw Error('Next page unavailable');
            }
            m.destroy();
            host.previousElementSibling?.remove();
            host.replaceChildren();
          }
        }
        return metrics;
      },name);
      console.table(measurements);
    }
    await page.goto(origin+'/admin');
    await page.locator('[name=profile]').selectOption(name);
    await page.locator('[name=editor]').check();
    await page.locator('[data-center-map]').click();
    const main=page.locator('[data-ym-section=main]');
    await main.locator(ol?'.ol-viewport':'.geo-object-marker').first().waitFor();
    await main.locator('.ym-canvas').click({position:{x:120,y:140}});
    await page.waitForFunction(()=>+document.querySelector('[name="center[lon]"]').value!==37.62);
    await page.locator('[data-ym-tab=markers]').click();
    await page.locator('[data-preset]').selectOption('human');
    await page.locator('[data-preview]').click();
    await page.locator(ol?'[data-ym-section=markers] .ol-viewport':'[data-ym-section=markers] img[src$="pin-human.png"]').waitFor();
    for (const field of ['provider','editorProvider','profile']) {
      assert.equal(await main.locator('[name='+field+']').isHidden(),true);
    }
    await page.locator('[data-ym-tab=main]').click();
    assert.equal(await main.locator('[name=profile]').inputValue(),name);
    await main.locator('[name=profile]').selectOption('yandex');
    assert.equal(await page.locator(ol?'[data-ym-section=markers] .ol-viewport':'[data-ym-section=markers] img[src$="pin-human.png"]').count(),0);
    assert.deepEqual(errors,[]);
    console.log(name,'PASS');
   } catch(e) {console.error(await page.locator('[role=status]').allTextContents());throw e}
   await page.close();
  }
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});

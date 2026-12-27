const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const {point,convert} = require('../plugin/public/ymaps/map.js');
assert.deepEqual(point('{"lat":"0","lon":0,"zoom":0}'),{lat:0,lon:0,zoom:0});
for(const p of ['broken',{},null,{lat:0,lon:0,zoom:''},{lat:0,lon:0,zoom:20}]) assert.equal(point(p),null);
const f = convert({id:9,geometry:{coordinates:[70,0]},properties:{title:'<script>'}},{hint:'{title}',balloon:'{id}',label:''});
assert.deepEqual(f.geometry.coordinates,[0,70]);
assert(!f.properties.hintContent.includes('<'));
const fake = `
window.batches=[];window.counts=[]; window.maps=[]; window.destroyed=0;
class Events {add(k,fn){this[k]=fn}}
window.ymaps={
 ready:fn=>fn(),
 Map:class {
   constructor(el,opt){maps.push(this); this.el=el; this.z=opt.zoom; this.events=new Events();
     this.search={options:{set(){}},events:new Events(),getResult:async()=>({geometry:{getCoordinates:()=>[50,60]}})};
     this.controls={get:()=>this.search};
     this.geoObjects={add:o=>this.last=o,remove:()=>{}}; this.behaviors={disable:()=>{}}}
   getZoom(){return this.z} setCenter(p,z){this.z=z} setBounds(){} destroy(){destroyed++}
 },
 Placemark:class {constructor(coords,props,options){this.options=options;this.events=new Events();this.geometry={getCoordinates:()=>coords}}},
 ObjectManager:class {constructor(){this.i=counts.push(0)-1} add(b){batches.push(b);counts[this.i]+=b.features.length} getBounds(){return null}}
};`;
(async()=>{
 const browser=await chromium.launch();
 try {
  for(const mode of ['empty','offline','mock','admin','card']) {
   const page=await browser.newPage({viewport:{width:mode==='admin'?360:1100,height:850}});
   const errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   let requests=0;
   await page.route('**/*',route=>{
     if (route.request().url().startsWith('https://example.test/index.php?controller=ajax')) return route.fulfill({json:{
       features:[{id:2,geometry:{coordinates:[2,1]},properties:{title:'Remote',zoom:5,style:{},url:'/remote'}}],truncated:false
     }});
     if(route.request().url().startsWith('https://api-maps.yandex.ru/')) {
       requests++;
       if (mode==='empty') assert(!new URL(route.request().url()).searchParams.has('apikey'));
       if(mode==='mock'||mode==='card')return route.fulfill({contentType:'application/javascript',body:fake});
     }
     return route.abort();
   });
   const html=execFileSync(process.env.PHP_IMAGE?'docker':process.env.PHP||'php',[
     ...(process.env.PHP_IMAGE?['run','--rm','--network','none','-v',process.cwd()+':/repo:ro','-w','/repo',process.env.PHP_IMAGE,'php']:[]),'-n','tests/fixture.php', mode==='card'?'card':mode==='admin'?'admin':mode==='mock'?'0,1,1000,10000':'1',mode==='empty'?'':'test'],{encoding:'utf8',maxBuffer:8000000});
   await page.setContent('<!doctype html><meta charset="utf-8">'+html);
   await page.addStyleTag({path:'plugin/public/ymaps/map.css'});
   await page.addScriptTag({path:'plugin/public/ymaps/map.js'});
   page.setDefaultTimeout(5000);
   if(mode==='card'){
     await page.locator('[data-ym-card] .ym-open').click();
     await page.waitForFunction(()=>window.batches?.some(b=>b.features[0].id===1));
     const card=await page.evaluate(()=>batches.find(b=>b.features[0].id===1).features[0]);
     assert.deepEqual(card.geometry.coordinates,[55.75,37.62]);
     assert.match(card.properties.balloonContentBody,/<strong>Кафе/);
     assert.doesNotMatch(card.properties.balloonContentBody,/onerror|javascript:/);
     await page.keyboard.press('Escape');
     await page.locator('[data-ym-card] .ym-open').click();
     await page.getByText('Закрыть карту').last().click();
     await page.locator('.ym-open').first().click();
     await page.waitForFunction(()=>window.maps.some(m=>m.search.events.resultselect));
     const result=await page.evaluate(async()=>{
       const m=maps.find(m=>m.search.events.resultselect);
       await m.search.events.resultselect({get:()=>0});
       return [m.last.options.preset,JSON.parse(document.querySelector('input[type=text]').value)];
     });
     assert.equal(result[0],'islands#redIcon');
     assert.equal(result[1].lat,50);
     const delayed=await page.evaluate(async()=>{
       const m=maps.find(m=>m.search.events.resultselect);
       const field=document.querySelector('input[type=text]');
       const lat=document.querySelector('input[type=number]');
       let resolve;
       m.search.getResult=()=>new Promise(done=>{resolve=()=>done({geometry:{getCoordinates:()=>[51,61]}})});
       const search=()=>m.search.events.resultselect({get:()=>0});
       const first=search();
       lat.value='42';
       lat.dispatchEvent(new Event('input',{bubbles:true}));
       resolve();
       await first;
       const manual=lat.value;
       const second=search();
       m.z=7;
       m.events.boundschange({get:k=>k==='newZoom'?7:9});
       resolve();
       await second;
       return [manual,JSON.parse(field.value)];
     });
     assert.deepEqual(delayed,['42',{lat:51,lon:61,zoom:7}]);
     await page.keyboard.press('Escape');
     await page.locator('[data-ym-map]').last().locator('summary').click();
     await page.getByText('Remote',{exact:true}).waitFor();
     assert.equal(await page.evaluate(()=>batches.filter(b=>b.features[0].id===1).length),1);
   } else if(mode==='admin'){
     assert.equal(await page.locator('[name=provider]').inputValue(),'openlayers');
     assert.equal(await page.locator('[name=editorProvider]').inputValue(),'auto');
     assert.equal(await page.locator('[name=profile]').inputValue(),'openlayers');
     assert.equal(await page.locator('[data-preset]').inputValue(),'native:openlayers');
     await page.locator('[name=profile]').selectOption('yandex');
     assert.equal(await page.locator('[name=field] option').count(),2);
     assert.equal(await page.locator('[name=key]').getAttribute('type'),'text');
     assert.equal(await page.locator('[name="controls[]"]').count(),9);
     assert.equal(await page.locator('textarea').count(),0);
     await page.locator('[data-ym-tab="filters"]').click();
     const addFilter=page.locator('[data-filters] > [data-add-filter]:last-child');
     await addFilter.click();
     assert.equal(await addFilter.count(),1);
     await page.locator('[data-delete-filter]').click();
     await addFilter.click();
     assert.equal(await page.locator('[name=filterName]').inputValue(),'filter1');
     await page.locator('[name=filterName]').fill('city');
     await page.locator('[name=catId]').fill('1-3');
     await page.locator('[name=subcats]').check();
     assert.deepEqual(JSON.parse(await page.locator('[name=presets]').inputValue()).city,{limit:10000,catId:'1-3',subcats:true});
     assert.equal(await page.locator('[data-include]').inputValue(),'{include file="engine/modules/ymaps.php?ymName=city"}');
     await page.locator('[name=notPostId]').fill('2,this');
     assert.match(await page.locator('[data-include]').inputValue(),/&ymCurrent=\{news-id\}/);
     await page.locator('[data-ym-tab="text"]').click();
     await page.locator('[name=hint]').fill('{id} / {title}');
     assert.equal(await page.locator('[data-example="hint"]').textContent(),'123 / Открытие музея на набережной');
     await page.locator('[data-example-map]').click();
     assert.equal(await page.locator('[data-ym-section=text]').isVisible(),true);
     await page.locator('[data-ym-tab="markers"]').click();
     assert.equal(await page.locator('[data-custom-options] option').count(),4);
     assert.deepEqual(await page.locator('[name=path]').evaluate(el=>{
       const pattern=new RegExp('^(?:'+el.dataset.iconPattern+')$','i');
       return ['/templates/Air/ymaps/icons/test.JPG','/uploads/ymaps/a.png','/uploads/ymaps/a.gif','/templates/Air/ymaps/icons/../a.gif'].map(x=>pattern.test(x));
     }),[true,true,false,false]);
     await page.locator('[data-open-icons]').click();
     await page.locator('[data-duplicate]').click();
     await page.locator('[name=iconName]').fill('Музей');
     await page.locator('[name=offsetY]').fill('-31');
     await page.locator('[data-use-icon]').click();
     assert.equal(await page.locator('[data-preset]').inputValue(),'custom1');
     assert.equal(JSON.parse(await page.locator('[name=icons]').inputValue()).custom1.iconImageOffset[1],-31);
     assert.equal(await page.locator('[data-custom-options] option').count(),5);
     await page.locator('[data-category]').selectOption('1');
     await page.locator('[data-preset]').selectOption('islands#icon');
     await page.locator('[data-color]').fill('#abcdef');
     assert.equal(JSON.parse(await page.locator('[name=styles]').inputValue())[1].iconColor,'#abcdef');
     await page.locator('[data-preset]').selectOption('islands#redDotIcon');

     assert.equal(JSON.parse(await page.locator('[name=styles]').inputValue())[1].preset,'islands#redDotIcon');
     await page.locator('[data-preview]').click();
     await page.locator('[data-ym-section=markers] .ym-error').waitFor();
   } else {
     const field=page.locator('input[name="xfield[geo]"]');
     assert.equal(await field.inputValue(),'broken');
     if(mode==='mock'){
       await page.waitForFunction(()=>window.maps?.some(m=>m.events.click));
       await page.evaluate(()=>maps.find(m=>m.events.click).events.click({get:()=>[0,12]}));
       assert.equal(JSON.parse(await field.inputValue()).lon,12);
       await page.evaluate(()=>{maps.find(m=>m.events.click).last.geometry.getCoordinates=()=>[5,6];maps.find(m=>m.events.click).last.events.dragend()});
       assert.equal(JSON.parse(await field.inputValue()).lat,5);
       await page.evaluate(()=>maps.find(m=>m.events.click).events.boundschange({get:k=>k==='newZoom'?0:10}));
       assert.equal(JSON.parse(await field.inputValue()).zoom,0);
       for(const el of await page.locator('[data-ym-map]').all()) await el.scrollIntoViewIfNeeded();
       await page.waitForFunction(()=>counts.reduce((s,n)=>s+n,0)===11001);
       assert.deepEqual(await page.evaluate(()=>counts.sort((a,b)=>a-b)),[1,1000,10000]);
       // A quick-edit dialog must bind only its own field and release it on close.
       for (let i=0;i<2;i++) {
         await page.evaluate(()=>{
           const form=document.createElement('form');
           form.id='ajaxnews42';
           form.innerHTML='<input name="xfield[geo]" type="text">';
           form.append(document.querySelector('[data-ym-editor]').cloneNode());
           document.body.prepend(form);
         });
         const quick=page.locator('#ajaxnews42');
         await quick.locator('[data-ym-quick]').waitFor();
         assert.equal(await quick.locator('[data-ym-quick]').count(),1);
         assert.equal(await quick.locator('.xfieldsrow.xf_text .xfieldscolright input.quick-edit-text').count(),3);
         assert.equal(await quick.locator('.ui-dialog-buttonset .ui-button').count(),2);
         assert.equal(await quick.getByText('Копировать',{exact:true}).count(),0);
         assert.ok(await quick.locator('[data-ym-quick] > [role=status]').evaluate(e=>!e.textContent && e.offsetHeight>0));
         const theme=await page.addStyleTag({content:'.quick-edit-text {border-radius:17px} .ui-button {border-radius:23px}'});
         assert.equal(await quick.getByLabel('Широта').evaluate(e=>getComputedStyle(e).borderRadius),'17px');
         assert.equal(await quick.getByText('Удалить точку').evaluate(e=>getComputedStyle(e).borderRadius),'23px');
         await theme.evaluate(e=>e.remove());
         await quick.locator('input[type=number]').nth(0).fill('12');
         await quick.locator('input[type=number]').nth(1).fill('34');
         await quick.getByText('Применить координаты').click();
         assert.equal(await quick.evaluate(el=>JSON.parse(new FormData(el).get('xfield[geo]')).lon),34);
         await quick.evaluate(el=>el.remove());
         assert.equal(JSON.parse(await field.inputValue()).lon,6);
       }
       const baseline=await page.evaluate(()=>destroyed);
       assert.equal(await page.locator('[data-ym-map]').first().locator('[role=status]').textContent(),'Нет доступных точек');
       await page.evaluate(()=>document.querySelectorAll('[data-ym-map]').forEach(n=>n.remove()));
       await page.waitForFunction(n=>destroyed===n+3,baseline);
     } else {
       await page.locator('[data-ym-map] .ym-error').waitFor();
       assert.equal(await field.inputValue(),'broken');
       assert.equal(await page.locator('ol a').count(),1);
     }
     for(const el of await page.locator('input[type=number]').all()) await el.fill('0');
     await page.getByText('Применить координаты').click();
     assert.deepEqual(JSON.parse(await field.inputValue()),{lat:0,lon:0,zoom:0});
     await page.getByText('Удалить точку').click();
     assert.equal(await field.inputValue(),'');
   }
   assert.equal(requests,['empty','offline','mock','card'].includes(mode)?1:0);
   assert.deepEqual(errors,[]);
   console.log(mode,'PASS');
   await page.close();
  }
 } finally {await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1});

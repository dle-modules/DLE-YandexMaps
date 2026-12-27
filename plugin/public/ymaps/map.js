(() => {
  'use strict';
  function point(value) {
    try {
      const obj = typeof value === 'string' ? JSON.parse(value) : value;
      const out = {};
      for (const [k, max] of Object.entries({lat:90, lon:180, zoom:19})) {
        const v = obj[k];
        if (typeof v !== 'number' && !(typeof v === 'string' && /^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(v))) return null;
        if (!Number.isFinite(+v) || Math.abs(+v)>max) return null;
        out[k] = +v;
      }
      return Number.isInteger(out.zoom) && out.zoom >= 0 ? out : null;
    } catch { return null; }
  }

  const escape = s => s.replace(/[&<>"'{}[\]$]/g, c => '&#'+c.charCodeAt(0)+';');
  const link = f => /^(?:https?:\/\/|\/(?!\/))/i.test(f.properties.url) ? f.properties.url : '?newsid='+f.id;
  const formatText = (tpl,title,id) => tpl.replace(/\{(title|id)\}/g, (_,k) => k==='title' ? title : id);
  // Rebuild a small, inert subset of the theme markup before passing it to the SDK.
  function cardContent(root) {
    const card = root.closest('[data-ym-card]');
    const props = {};
    if (!card) return props;
    for (const [name,key] of [['hint','hintContent'],['label','iconContent'],['balloon','balloonContentBody']]) {
      const tpl = card.querySelector('template[data-ym-'+name+']');
      if (!tpl) continue;
      if (name!=='balloon') {
        props[key] = escape(tpl.content.textContent.trim());
        continue;
      }
      const box = document.createElement('div');
      function append(parent,node) {
        if (node.nodeType===3) return parent.append(node.data);
        if (node.nodeType!==1 || !/^(?:A|IMG|P|DIV|SPAN|B|I|STRONG|EM|BR|UL|OL|LI|SMALL|FIGURE|FIGCAPTION|H[2-6])$/.test(node.tagName)) return;
        const el = document.createElement(node.tagName);
        if (/^(IMG|A)$/.test(node.tagName)) {
          const attr = node.tagName==='IMG'?'src':'href';
          const value = node.getAttribute('data-src') || node.getAttribute(attr);
          if (!value) return;
          let url;
          try { url = new URL(value, document.baseURI); } catch { return; }
          if (!['http:','https:'].includes(url.protocol)) return;
          el.setAttribute(attr,url.href);
          if (attr==='src') el.alt=node.getAttribute('alt') || '';
        }
        if (node.className) el.className=node.className;
        parent.append(el);
        for (const child of node.childNodes) append(el,child);
      }
      for (const child of tpl.content.childNodes) append(box,child);
      props[key] = box.innerHTML.replace(/[{}[\]$]/g,c=>'&#'+c.charCodeAt(0)+';');
    }
    return props;
  }

  function popup(root,content,labels={}) {
    const button=document.createElement('button');
    button.type='button';
    button.className='ym-open';
    button.textContent=(labels['editor.open'] ?? 'Открыть карту');
    const dialog=document.createElement('dialog');
    dialog.className='ym-dialog';
    const close=document.createElement('button');
    close.type='button';
    close.textContent=(labels['editor.close'] ?? 'Закрыть карту');
    close.onclick=()=>dialog.close();
    content.before(button,dialog);
    dialog.append(close,content);
    button.onclick=()=>{
      dialog.showModal();
      mounted.get(root)?.map?.container?.fitToViewport();
    };
    dialog.onclose=()=>button.focus();
  }

  function convert(f, c, props={}) {
    const {title, style} = f.properties;
    const text = tpl => escape(formatText(tpl,title,f.id));
    return {type:'Feature', id:f.id, geometry:{type:'Point', coordinates:[...f.geometry.coordinates].reverse()},
      options:style, properties:{clusterCaption:escape(title),hintContent:text(c.hint), iconContent:text(c.label),
        balloonContentBody:'<a href="'+escape(link(f))+'">'+text(c.balloon)+'</a>',...props}};
  }
  if (typeof document === 'undefined') {
    module.exports = {point,convert};
    return;
  }
  if (window.ymapsMounted) return;
  window.ymapsMounted = true;
  const scriptBase = document.currentScript?.src;
  const engine = c => c.provider && c.provider!=='yandex'
    ? import(new URL('engines.js',new URL(c.assetBase || scriptBase,document.baseURI))).then(module=>module.load(c))
    : load(c.key,c.locale,c.labels);
  let sdk;
  function load(key,locale='ru_RU',labels={}) {
    if (!sdk) sdk = new Promise((resolve,reject) => {
      const fail = () => reject(Error((labels['editor.unavailable'] ?? 'Карты недоступны. Проверьте ключ и соединение')));
      const timer = setTimeout(fail,15000);
      const ready = () => window.ymaps?.ready(() => { clearTimeout(timer); resolve(window.ymaps); },fail);
      if (window.ymaps?.ready) return ready();
      let script = document.querySelector('script[src*="api-maps.yandex.ru/2.1"],script[src*="api-maps.yandex.com/2.1"]');
      const fresh = !script;
      script ||= document.createElement('script');
      script.addEventListener('load',ready,{once:true});
      script.addEventListener('error',fail,{once:true});
      if (fresh) {
        script.src = 'https://api-maps.yandex.ru/2.1/?lang='+encodeURIComponent(locale)+(key ? '&apikey='+encodeURIComponent(key) : '');
        document.head.append(script);
      }
    });
    return sdk;
  }

  const mounted = new Map();
  const status = (root,msg,error=false) => {
    const el = root.querySelector('[data-preview-status]') || root.querySelector('[role=status]:not(.ym-canvas *)');
    el.textContent = msg;
    el.classList.toggle('ym-error',error);
  };
  const lazy = new IntersectionObserver(entries => {
    for (const e of entries) if (e.isIntersecting) {
      lazy.unobserve(e.target);
      mounted.get(e.target)?.start?.();
    }
  },{rootMargin:'160px'});
  function mount(root, start) {
    const state = {};
    mounted.set(root,state);
    state.start = () => start(state).catch(e => {
      state.map?.destroy();
      state.map=null;
      root.querySelector('.ym-canvas').hidden = true;
      status(root,e.message,true);
    });
    lazy.observe(root);
  }
  async function map(state,root,api,c,p) {
    state.map?.destroy();
    state.map=null;
    const canvas = root.querySelector('.ym-canvas');
    canvas.hidden = false;
    canvas.style.height = c.height+'px';
    canvas.replaceChildren();
    if (api.create) {
      const host=document.createElement('div');
      host.style.height='100%';
      canvas.append(host);
      const instance=await api.create(host,c,p);
      if (!host.isConnected || canvas.hidden) {
        instance.destroy();
        throw Error(c.labels?.['editor.closed'] ?? 'Карта закрыта');
      }
      state.map=instance;
      return instance;
    }
    state.map = new api.Map(canvas,{center:[p.lat,p.lon],zoom:p.zoom,controls:c.controls});
    state.map.behaviors.disable('scrollZoom');
    return state.map;
  }
  function list(root) {
    const c = JSON.parse(root.dataset.ymMap);
    if (c.remote) {
      const state = {};
      mounted.set(root,state);
      const controller = new AbortController();
      state.cleanup=()=>controller.abort();
      status(root,'Загрузка меток…');
      fetch(c.remote,{signal:controller.signal,credentials:'same-origin'}).then(async response=>{
        if (!response.ok) throw Error();
        const data = await response.json();
        if (!root.isConnected) return;
        delete c.remote;
        root.dataset.ymMap=JSON.stringify(c);
        root.querySelector('.ymaps-data').textContent=JSON.stringify(data);
        status(root,'Точек · '+data.features.length+(data.truncated?' · выборка ограничена':''));
        list(root);
      }).catch(()=>{if (root.isConnected) status(root,'Не удалось загрузить метки',true)});
      return;
    }
    const {features} = JSON.parse(root.querySelector('.ymaps-data').textContent);
    if (!features.length) {
      root.querySelector('.ym-canvas').hidden = true;
      status(root,'Нет доступных точек');
      mounted.set(root,{});
      return;
    }
    const props = c.detail ? cardContent(root) : {};
    if (root.closest('[data-ym-popup]')) popup(root,root.querySelector('.ym-canvas'));
    const ol = root.querySelector('ol');
    let shown = ol.children.length;
    if (shown<features.length) {
      const more = document.createElement('button');
      more.type = 'button';
      more.textContent = 'Показать ещё';
      more.onclick = () => {
        for (const f of features.slice(shown,shown+50)) {
          const a = document.createElement('a');
          a.href = link(f);
          a.textContent = f.properties.title;
          ol.appendChild(document.createElement('li')).append(a);
          shown++;
        }
        more.hidden = shown>=features.length;
      };
      ol.after(more);
      if (!shown) more.click();
    }
    mount(root,async state => {
      const api = await engine(c);
      if (!root.isConnected) return;
      const first = features[0];
      const [lon,lat] = first.geometry.coordinates;
      const m = await map(state,root,api,c,c.detail ? {lat,lon,zoom:first.properties.zoom} : c.center);
      if (m.show) {
        const manager=m.show(features,f=>convert(f,c,props).properties);
        root.dispatchEvent(new CustomEvent('ymaps:ready',{bubbles:true,detail:{map:m.native,manager}}));
        return;
      }
      const manager = new api.ObjectManager({clusterize:c.cluster,gridSize:64});
      m.geoObjects.add(manager);
      for (let i=0;i<features.length;i+=500) {
        if (!root.isConnected) return;
        manager.add({type:'FeatureCollection',features:features.slice(i,i+500).map(f=>convert(f,c,props))});
        if (i+500<features.length) await new Promise(requestAnimationFrame);
      }
      if (!c.detail && features.length>1 && manager.getBounds()) m.setBounds(manager.getBounds(),{checkZoomRange:true,zoomMargin:36});
      if (!c.detail && features.length===1) m.setCenter([lat,lon],first.properties.zoom);
      root.dispatchEvent(new CustomEvent('ymaps:ready',{bubbles:true,detail:{map:m,manager}}));
    });
  }

  function edit(field,c) {
    const labels=c.labels || {};
    const root = document.createElement('section');
    if (c.rtl) root.dir='rtl';
    const native = !!field.closest('.article-control');
    const quick = field.closest('form[id^=ajaxnews]');
    if (quick) root.dataset.ymQuick = '';
    else root.className = native ? 'ymaps-editor' : 'ymaps';
    root.innerHTML = '<div class="ym-row"><button type="button" class="ym-primary"></button><button type="button"></button><button type="button"></button></div><div role="status"></div><div class="ym-canvas"></div>';
    const actions = root.firstElementChild;
    const [apply,copy,remove] = actions.children;
    apply.textContent=(labels['editor.apply'] ?? 'Применить координаты');
    copy.textContent=(labels['editor.copy'] ?? 'Копировать');
    remove.textContent=(labels['editor.delete'] ?? 'Удалить точку');
    if (quick) {
      actions.className = 'ui-dialog-buttonset';
      copy.remove();
      root.querySelector('[role=status]').style.minBlockSize = '1lh';
      for (const button of actions.children) button.className = 'ui-button ui-corner-all ui-widget';
      remove.classList.add('ui-button-delete');
    } else if (native) {
      apply.className = 'btn btn--primary';
      copy.className = 'btn';
      remove.className = 'btn btn--danger';
    }
    (field.closest('.article-control') || field).after(root);
    const inputs = {};
    for (const [k,name] of Object.entries({lat:(labels['map.lat'] ?? 'Широта'),lon:(labels['map.lon'] ?? 'Долгота'),zoom:(labels['map.zoom'] ?? 'Масштаб')})) {
      const label = document.createElement('label');
      label.textContent = name;
      const input = inputs[k] = document.createElement('input');
      input.type = 'number';
      if (native) input.className = 'form-control';
      input.step = 'any';
      if (quick) {
        const row = document.createElement('div');
        row.className = 'xfieldsrow xf_text';
        const control = document.createElement('div');
        control.className = 'xfieldscolright';
        label.className = 'xfieldscolleft';
        label.htmlFor = input.id = quick.id + '-ymaps-' + k;
        input.className = 'quick-edit-text';
        control.append(input);
        row.append(label,control);
        actions.before(row);
      } else {
        label.append(input);
        actions.before(label);
      }
    }
    let marker, current, m, api, revision=0, syncingZoom=false;
    for (const input of Object.values(inputs)) input.addEventListener('input',()=>revision++);
    const categories=(field.form || document).querySelector('select[name="category[]"],select[name="category"],select#category');
    function editorStyle() {
      for (const option of categories?.selectedOptions || []) {
        if (c.styles?.[option.value]) return c.styles[option.value];
      }
      return c.style;
    }
    function refreshStyle() {display(current,false)}
    categories?.addEventListener('change',refreshStyle);
    if (c.editorPopup && c.enabled) popup(root,root.querySelector('.ym-canvas'),labels);
    function display(p, syncInputs=true) {
      current = p;
      if (syncInputs) for (const k in inputs) inputs[k].value = p?.[k] ?? (k==='zoom' ? c.center.zoom : '');
      if (marker) m.geoObjects.remove(marker);
      marker = null;
      if (m && p) {
        marker = new api.Placemark([p.lat,p.lon],{}, {...editorStyle(),draggable:true});
        marker.events.add('dragend',()=>place(marker.geometry.getCoordinates()));
        m.geoObjects.add(marker);
      }
    }
    function write(p,zoomOnly=false) {
      if (field.disabled || field.readOnly) return;
      field.value = p ? JSON.stringify(p) : '';
      // Search may zoom before getResult resolves. Keep any pending coordinates.
      if (zoomOnly) {
        current=p;
        inputs.zoom.value=p.zoom;
      }
      syncingZoom=zoomOnly;
      try {
        field.dispatchEvent(new Event('input',{bubbles:true}));
        field.dispatchEvent(new Event('change',{bubbles:true}));
      } finally { syncingZoom=false; }
      if (!zoomOnly) status(root,p ? (labels['editor.selected'] ?? 'Точка выбрана. Сохраните новость') : (labels['editor.deleted'] ?? 'Точка удалена. Сохраните новость'));
    }
    function place([lat,lon]) {
      const p = point({lat,lon,zoom:Math.round(m.getZoom())});
      if (p) write(p);
    }
    function read() {
      if (syncingZoom) return;
      revision++;
      display(point(field.value));
      if (quick) field.hidden = !field.value || !!current;
      if (native) field.closest('.article-control').hidden = !field.value || !!current;
      if (!current && field.value) status(root,(labels['editor.json'] ?? 'Проверьте JSON координат. Поле сохранено без изменений'),true);
    }
    field.addEventListener('change',read);
    read();
    apply.onclick = () => {
      const p = point(Object.fromEntries(Object.entries(inputs).map(([k,v])=>[k,v.value])));
      if (!p) return status(root,(labels['editor.range'] ?? 'Допустимы широта ±90, долгота ±180 и целый масштаб 0–19'),true);
      write(p);
      m?.setCenter([p.lat,p.lon],p.zoom);
    };
    if (!quick) copy.onclick = async () => {
      if (!current) return status(root,(labels['editor.choose'] ?? 'Сначала выберите точку'),true);
      try {
        await navigator.clipboard.writeText(current.lat+', '+current.lon);
        status(root,(labels['editor.copied'] ?? 'Координаты скопированы'));
      } catch { status(root,(labels['editor.clipboard'] ?? 'Буфер недоступен. Скопируйте значение поля вручную'),true); }
    };
    remove.onclick = () => write(null);
    if (!c.enabled) root.querySelector('.ym-canvas').hidden = true;
    mount(root,async state => {
      if (!c.enabled) {
        if (native && (!field.value || current)) status(root,(labels['editor.disabled'] ?? 'Карта отключена. Введите координаты вручную.'));
        return;
      }
      api = await engine(c);
      if (!field.isConnected || !root.isConnected) return;
      m = await map(state,root,api,c,current || c.center);
      display(current,false);
      const search=m.controls?.get('searchControl');
      if (search) {
        search.options.set('noPlacemark',true);
        search.events.add('resultselect',async event=>{
          const request=++revision;
          try {
            const result=await search.getResult(event.get('index'));
            if (request===revision && field.isConnected && root.isConnected) place(result.geometry.getCoordinates());
          } catch {
            if (request===revision) status(root,(labels['editor.address'] ?? 'Не удалось определить координаты адреса'),true);
          }
        });
      }
      m.events.add('click',e=>place(e.get('coords')));
      m.events.add('boundschange',e=>{
        if (current && e.get('newZoom')!==e.get('oldZoom')) {
          const next = point({...current,zoom:Math.round(e.get('newZoom'))});
          if (next) write(next,true);
        }
      });
      root.dataset.ymEditorReady='1';
    });
    Object.assign(mounted.get(root),{field,cleanup:()=>{
      revision++;
      categories?.removeEventListener('change',refreshStyle);
      field.removeEventListener('change',read);
    }});
  }

  function admin(root) {
    const language=JSON.parse(root.dataset.ymLanguage);
    const {labels}=language;
    function iconLabel(id,item) {
      const pair=language.iconLabels?.[id];
      return pair && item.name===pair[0] ? pair[1] : item.name;
    }
    const state = {};
    mounted.set(root,state);
    const tabs = root.closest('[data-ym-settings]').querySelectorAll('[data-ym-tab]');
    const field = name => root.elements.namedItem(name);
    const section = name => root.querySelector('[data-ym-section="'+name+'"]');
    const views = {main:{},markers:{},icons:{},text:{}};
    const category = root.querySelector('[data-category]');
    const preset = root.querySelector('[data-preset]');
    let styles = JSON.parse(field('styles').value);
    const icons = JSON.parse(field('icons').value);
    const library = root.querySelector('[data-library]');
    const inherit = root.querySelector('[data-inherit]');
    const uploadStatus = root.querySelector('[data-upload-status]');
    const iconPath = new RegExp('^(?:'+field('path').dataset.iconPattern+')$','i');
    field('path').addEventListener('input',validatePath);
    function validatePath() {
      const path=field('path');
      path.setCustomValidity(iconPath.test(path.value)?'':labels['error.iconPath']);
    }
    const imageFields = ['iconName','path','width','sizeY','offsetX','offsetY'].map(field);
    const color=root.querySelector('[data-color]');
    const themeIcons=root.querySelector('[data-theme-icons]');
    if (themeIcons) themeIcons.onchange=()=>{
      if (!themeIcons.value) return;
      addIcon(JSON.parse(themeIcons.dataset.themeIcons)[themeIcons.value]);
      themeIcons.value='';
    };
    root.querySelector('[data-create-field]').onclick=()=>{
      const select=field('field');
      const known=new Set([...select.options].map(o=>o.value));
      window.addEventListener('focus',async ()=>{
        try {
          const response=await fetch(root.action,{cache:'no-store'});
          const doc=new DOMParser().parseFromString(await response.text(),'text/html');
          const added=[...doc.querySelectorAll('#ymaps-field option')].filter(o=>!known.has(o.value));
          for (const o of added) select.add(new Option(o.text,o.value));
          if (added.length===1) select.value=added[0].value;
          window.DLEselect?.(select,'instance')?.refresh();
        } catch { status(section('main'),labels['admin.reload'],true); }
      },{once:true});
    };
    // DLE drops the fragment when reopening a workspace tab. Remember only
    // the section ID, scoped to this browser tab and the DLE workspace tab.
    const workspace = document.querySelector('#wb-tabs [aria-selected="true"][href*="mod=ymaps"]');
    const sectionKey = workspace?.id && 'ymaps:section:'+location.pathname+':'+workspace.id;
    let active;
    function show(tab,update=true) {
      if (![...tabs].some(link=>link.dataset.ymTab===tab)) tab='main';
      active = tab;
      if (sectionKey) {
        try { sessionStorage.setItem(sectionKey,tab); } catch { /* Storage disabled */ }
      }
      for (const panel of root.querySelectorAll('[data-ym-section]')) panel.hidden = panel.dataset.ymSection !== tab;
      for (const link of tabs) {
        if (link.dataset.ymTab !== tab) {
          link.removeAttribute('aria-current');
          continue;
        }
        link.setAttribute('aria-current','page');
        // Scroll only the horizontal DLE navigation, leaving the form in place.
        const nav = link.parentElement;
        if (nav.scrollWidth > nav.clientWidth) {
          const item = link.getBoundingClientRect();
          const box = nav.getBoundingClientRect();
          if (item.left < box.left || item.right > box.right) {
            nav.scrollLeft += (item.left + item.right - box.left - box.right) / 2;
          }
        }
      }
      const hash = '#ymaps-'+tab;
      if (update && location.hash!==hash) history.replaceState(history.state,'',hash);
      root.action = root.action.split('#')[0]+hash;
      if (views[tab]?.map) views[tab].map.container?.fitToViewport();
      if (tab==='icons' && library.value) preview(tab,!views.icons.map);
      else if (tab!=='main' && views[tab]?.map) preview(tab,false);
    }
    const restore = () => {
      let tab = location.hash.replace(/^#ymaps-/,'');
      if (!tab && sectionKey) {
        try { tab = sessionStorage.getItem(sectionKey); } catch { /* Storage disabled */ }
      }
      show(tab,false);
    };
    window.addEventListener('hashchange',restore);
    for (const link of tabs) link.onclick = e => {
      e.preventDefault();
      show(link.dataset.ymTab);
    };
    root.addEventListener('invalid',e => {
      const panel = e.target.closest('[data-ym-section]');
      if (panel) show(panel.dataset.ymSection);
    },true);
    function closeMaps() {
      for (const [tab,v] of Object.entries(views)) {
        clearTimeout(v.timer);
        v.token = null;
        v.map?.destroy();
        v.map = v.marker = null;
        section(tab).querySelector('.ym-canvas').hidden = true;
      }
    }
    state.cleanup = () => {
      window.removeEventListener('hashchange',restore);
      tabObserver.disconnect();
      closeMaps();
    };
    function updatePreview(tab) {
      const v = views[tab];
      if (!v.map || active!==tab) return;
      clearTimeout(v.timer);
      v.timer = setTimeout(()=>preview(tab,false),100);
    }
    function selectCategory() {
      const style = styles[category.value] || styles[0];
      color.closest('label').hidden=!style.iconColor;
      color.value=style.iconColor || '#007c90';
      preset.value = style.preset || style.iconId;
      window.DLEselect?.(preset,'instance')?.render();
      field('styles').value = JSON.stringify(styles);
      inherit.hidden = category.value==='0' || !styles[category.value];
      updatePreview('markers');
    }
    category.onchange = selectCategory;
    preset.onchange = () => {
      styles[category.value] = icons[preset.value] ? {iconId:preset.value} : {preset:preset.value};
      if (preset.selectedOptions[0]?.hasAttribute('data-custom-color')) styles[category.value].iconColor=color.value;
      selectCategory();
    };
    color.oninput=()=>{
      styles[category.value]={preset:preset.value,iconColor:color.value};
      selectCategory();
    };
    inherit.onclick = () => {
      delete styles[category.value];
      selectCategory();
    };
    function nextIcon() {
      let n=1;
      while (icons['custom'+n]) n++;
      return 'custom'+n;
    }
    // Preserve direct image styles saved before the icon library existed.
    for (const [cat,style] of Object.entries(styles)) {
      if (!style.iconImageHref) continue;
      const key = nextIcon();
      icons[key] = {...style,name:style.iconImageHref.split('/').pop()+' · '+cat};
      styles[cat] = {iconId:key};
    }
    function syncLibrary(key) {
      field('icons').value = JSON.stringify(icons);
      for (const list of [library,root.querySelector('[data-custom-options]')]) {
        list.replaceChildren(...Object.entries(icons).map(([id,item])=>new Option(iconLabel(id,item),id)));
      }
      library.value = library.dataset.current = key || '';
      for (const select of [library,preset]) window.DLEselect?.(select,'instance')?.refresh();
      selectCategory();
    }
    function editIcon(key) {
      syncLibrary(key);
      const icon = icons[key];
      root.querySelector('[data-icon-fields]').hidden = !icon;
      imageFields.forEach(el=>el.disabled=!icon);
      if (!icon) {
        views.icons.token=null;
        views.icons.map?.destroy();
        views.icons.map=views.icons.marker=null;
        return;
      }
      const values = [icon.name,icon.iconImageHref,...icon.iconImageSize,...icon.iconImageOffset];
      field('iconName').setCustomValidity('');
      imageFields.forEach((el,i)=>el.value=values[i]);
      validatePath();
      if (active==='icons') preview('icons',!views.icons.map);
    }
    function changeIcon() {
      const key = library.value;
      field('iconName').setCustomValidity(field('iconName').value.trim()?'':labels['admin.iconName']);
      icons[key] = {name:field('iconName').value,iconImageHref:field('path').value,
        iconImageSize:[+field('width').value,+field('sizeY').value],
        iconImageOffset:[+field('offsetX').value,+field('offsetY').value]};
      if (library.selectedOptions[0]?.textContent!==iconLabel(key,icons[key])) syncLibrary(key);
      else field('icons').value=JSON.stringify(icons);
      updatePreview('icons');
    }
    const validIcon = () => imageFields.every(el=>el.reportValidity());
    for (const el of imageFields) el.oninput = changeIcon;
    library.onchange = () => {
      const key=library.value;
      if (!validIcon()) {
        library.value=library.dataset.current;
        window.DLEselect?.(library,'instance')?.render();
        return;
      }
      editIcon(key);
    };
    root.querySelector('[data-open-icons]').onclick = () => {
      if (icons[preset.value] && validIcon()) editIcon(preset.value);
      show('icons');
    };
    root.querySelector('[data-anchor]').onclick = () => {
      field('offsetX').value=-Math.round(field('width').value/2);
      field('offsetY').value=-field('sizeY').value;
      changeIcon();
    };
    root.querySelector('[data-use-icon]').onclick = () => {
      if (!validIcon()) return;
      styles[category.value]={iconId:library.value};
      selectCategory();
      show('markers');
    };
    function addIcon(icon) {
      const key=nextIcon();
      icons[key]=icon;
      editIcon(key);
      if (active==='icons') field('iconName').select();
    }
    root.querySelector('[data-duplicate]').onclick = () => {
      if (validIcon()) addIcon({...icons[library.value],name:labels['admin.copy']+' · '+field('iconName').value.slice(0,55)});
    };
    root.querySelector('[data-delete-icon]').onclick = () => {
      const uses=Object.entries(profiles).filter(([,p])=>Object.values(p.styles).some(s=>s.iconId===library.value));
      if (uses.length) {
        const profileNames=uses.map(([name])=>profile.querySelector('option[value="'+name+'"]').textContent);
        uploadStatus.textContent=labels['admin.used']+' '+profileNames.join(', ');
        return;
      }
      delete icons[library.value];
      editIcon(Object.keys(icons)[0]);
      uploadStatus.textContent=labels['admin.removed'];
    };
    const upload=root.querySelector('[data-upload]');
    upload.onchange=async () => {
      const file=upload.files[0];
      if (!file || !validIcon()) { upload.value=''; return; }
      if (file.size>1048576) {
        uploadStatus.textContent=labels['admin.size'];
        upload.value='';
        return;
      }
      const data=new FormData();
      data.append('user_hash',field('user_hash').value);
      data.append('ymIcon',file);
      const submit=root.querySelector('[type=submit]');
      upload.disabled=submit.disabled=true;
      uploadStatus.textContent=labels['admin.uploading'];
      try {
        const response=await fetch(root.action,{method:'POST',body:data});
        const result=await response.json();
        if (result.error) throw Error(result.error);
        if (!result.path) throw Error(labels['admin.path']);
        addIcon({name:file.name.replace(/\.[^.]+$/,'').slice(0,64)||labels['marker.title'],iconImageHref:result.path,
          iconImageSize:[result.width,result.height],iconImageOffset:[-Math.round(result.width/2),-result.height]});
        uploadStatus.textContent=labels['admin.uploaded'];
      } catch(e) { uploadStatus.textContent=e instanceof SyntaxError || e instanceof TypeError ? labels['admin.failed'] : e.message; }
      finally { upload.disabled=submit.disabled=false; upload.value=''; }
    };
    editIcon(Object.keys(icons)[0]);

    // Keep unsaved profile values separate while sharing one set of DLE form widgets.
    const profiles=JSON.parse(field('profiles').value);
    for (const data of Object.values(profiles)) data.styles={...data.styles};
    const profile=field('profile');
    const controlInputs=[...root.querySelectorAll('[name="controls[]"],[name="scale"]')];
    const nativeOptions=[...preset.children].filter(el=>!el.hasAttribute('data-custom-options'));
    const yandexOnly=field('key').closest('.srow');
    let activeProfile='yandex';
    function snapshot() {
      const center={};
      for (const k of ['lat','lon','zoom']) center[k]=+field('center['+k+']').value;
      return {styles,center,height:+field('height').value,cluster:field('cluster').checked,
        radius:+field('radius').value,controls:controlInputs.filter(el=>el.checked).map(el=>el.value)};
    }
    function chooseProfile(name) {
      closeMaps();
      profiles[activeProfile]=snapshot();
      activeProfile=name;
      const data=profiles[name],ya=name==='yandex';
      styles=data.styles;
      for (const [k,v] of Object.entries(data.center)) field('center['+k+']').value=v;
      field('height').value=data.height;
      field('radius').value=data.radius;
      field('radius').closest('.srow').hidden=ya;
      yandexOnly.hidden=!ya;
      for (const el of [field('cluster'),...controlInputs]) {
        if (el!==field('cluster')) el.closest('.srow').hidden=ya ? el.value==='scale' : !['scale','zoomControl'].includes(el.value);
        const checked=el===field('cluster') ? data.cluster : data.controls.includes(el.value);
        if (el.checked!==checked) {
          el.checked=checked;
          el.dispatchEvent(new Event('change',{bubbles:true}));
        }
      }
      const custom=preset.querySelector('[data-custom-options]');
      preset.replaceChildren(custom,...(ya?nativeOptions:[new Option(labels['admin.default'],'native:'+name)]));
      window.DLEselect?.(preset,'instance')?.refresh();
      selectCategory();
    }
    chooseProfile(profile.value);
    profile.onchange=()=>{
      if (Array.from(section('main').querySelectorAll('input[type=number]')).some(el=>!el.reportValidity())) {profile.value=activeProfile;return}
      chooseProfile(profile.value);
      if (active==='icons' && library.value && field('editor').checked) preview('icons',true);
    };
    root.addEventListener('submit',()=>{
      chooseProfile('yandex');
      const {yandex,...additional}=profiles;
      field('profiles').value=JSON.stringify(additional);
    });
    const filters = JSON.parse(field('presets').value);
    const menu = root.querySelector('[data-filters]');
    const addFilter = menu.querySelector('[data-add-filter]');
    const remove = root.querySelector('[data-delete-filter]');
    const inputs = root.querySelectorAll('[data-filter]');
    const snippet = root.querySelector('[data-include]');
    snippet.onclick = () => snippet.select();
    let current;
    function syncFilter() {
      field('presets').value = JSON.stringify(filters);
      const filter = filters[current];
      const needsId = [filter.postId,filter.notPostId].some(v=>String(v).split(',').some(t=>t.trim()==='this'));
      snippet.value = '{include file="engine/modules/ymaps.php?ymName='+current+(needsId?'&ymCurrent={news-id}':'')+'"}';
    }
    function selectFilter(name) {
      current = name;
      newName.value=name;
      newName.readOnly=name==='all';
      newName.setCustomValidity('');
      root.querySelector('[data-filter-title]').textContent = labels['admin.filter']+' · '+name;
      remove.hidden = name==='all';
      menu.replaceChildren(addFilter);
      for (const key of Object.keys(filters)) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn--sm'+(key===name?' btn--primary':'');
        button.textContent = key;
        button.onclick = () => selectFilter(key);
        addFilter.before(button);
      }
      for (const el of inputs) {
        const value = filters[name][el.name];
        if (el.type==='checkbox') el.checked = !!value;
        else el.value = value ?? ({limit:10000,startFrom:0}[el.name] ?? '');
      }
      syncFilter();
    }
    for (const el of inputs) el.oninput = () => {
      filters[current][el.name] = el.type==='checkbox' ? el.checked : el.type==='number' ? el.valueAsNumber : el.value;
      syncFilter();
    };
    const newName = field('filterName');
    newName.oninput = () => {
      const name=newName.value;
      newName.setCustomValidity('');
      if (!/^[a-z][a-z0-9_-]{0,31}$/.test(name) || name===current) return;
      if (Object.hasOwn(filters,name)) {
        newName.setCustomValidity(labels['admin.duplicate']);
        return;
      }
      filters[name]=filters[current];
      delete filters[current];
      selectFilter(name);
    };
    addFilter.onclick = () => {
      let n=1;
      while (filters['filter'+n]) n++;
      const name='filter'+n;
      filters[name]={limit:10000};
      selectFilter(name);
      newName.select();
    };
    remove.onclick = () => {
      if (current==='all') return;
      delete filters[current];
      selectFilter('all');
    };
    selectFilter('all');
    const title = root.querySelector('[data-example-title]').textContent;
    const id = root.querySelector('[data-example-id]').textContent;
    const sample = key => formatText(field(key).value,title,id);
    for (const output of root.querySelectorAll('[data-example]')) {
      const key = output.dataset.example;
      const render = () => {
        output.textContent = sample(key) || labels['admin.empty'];
        updatePreview('text');
      };
      field(key).oninput = render;
      render();
    }
    field('editor').addEventListener('change',()=>{
      if (field('editor').checked) return;
      closeMaps();
      for (const tab of Object.keys(views)) status(section(tab),labels['admin.disabled']);
    });
    root.querySelector('[data-center-map]').onclick = () => preview('main',true);
    root.querySelector('[data-preview]').onclick = () => preview('markers',true);
    root.querySelector('[data-example-map]').onclick = () => preview('text',true);
    restore();
    // DLE normalizes the workspace URL after initializing the form.
    const retainTab = () => {
      if (root.isConnected && active!=='main' && !location.hash && new URL(location.href).searchParams.get('mod')==='ymaps') history.replaceState(history.state,'','#ymaps-'+active);
    };
    const tabObserver = new MutationObserver(retainTab);
    const strip = document.getElementById('wb-tabs');
    if (strip) tabObserver.observe(strip,{childList:true,subtree:true,attributes:true,attributeFilter:['aria-selected']});
    retainTab();
    async function preview(tab,reset) {
      const v=views[tab], panel=section(tab);
      const token=v.token=Symbol();
      clearTimeout(v.timer);
      const data = new FormData(root);
      try {
        const p = point(Object.fromEntries(['lat','lon','zoom'].map(k=>[k,data.get('center['+k+']')])));
        if (!p) throw Error(labels['admin.coordinates']);
        if (!data.has('editor')) throw Error(labels['admin.disabled']);
        if (reset) status(panel,labels['admin.loading']);
        const base=new URL(root.dataset.newsBase,document.baseURI);
        const api = await engine({...language,provider:activeProfile,key:data.get('key'),assetBase:new URL('public/ymaps/',base).href});
        if (!root.isConnected || token!==v.token) return;
        const style = styles[category.value] || styles[0];
        const icon = icons[tab==='icons'?library.value:style.iconId];
        let options;
        if (icon) {
          if (!iconPath.test(icon.iconImageHref)) throw Error(labels['error.iconPath']);
          options={iconLayout:'default#image',iconImageHref:icon.iconImageHref,
            iconImageOffset:icon.iconImageOffset,iconImageSize:icon.iconImageSize};
        } else if (style.preset) options = {...style};
        else throw Error(labels['admin.choose']);
        const controls=tab==='icons'?[]:snapshot().controls;
        const height=tab==='icons'?360:Math.min(600,Math.max(240,+data.get('height')));
        const m = reset ? await map(v,panel,api,{height,controls,labels},p) : v.map;
        if (token!==v.token) return;
        if (tab==='icons' && reset) m.behaviors.disable(['drag','dblClickZoom','multiTouch','rightMouseButtonMagnifier','leftMouseButtonMagnifier']);
        if (!reset && v.marker) m.geoObjects.remove(v.marker);
        const props = tab==='icons'?{}:{iconContent:escape(sample('label')),hintContent:escape(sample('hint')),
          balloonContentBody:'<a href="'+escape(root.dataset.newsBase)+'?newsid='+id+'" target="_blank" rel="noopener">'+escape(sample('balloon'))+'</a>'};
        if (reset) v.center=[p.lat,p.lon];
        if (tab==='main') options.draggable=true;
        v.marker = new api.Placemark(v.center,props,options);
        if (tab==='main') {
          const sync=coords=>{
            const [lat,lon]=coords;
            const zoom=Math.round(m.getZoom());
            if (!point({lat,lon,zoom})) return;
            v.center=coords;
            for (const [k,value] of Object.entries({lat,lon,zoom})) field('center['+k+']').value=value;
          };
          v.marker.events.add('dragend',()=>sync(v.marker.geometry.getCoordinates()));
          m.events.add('click',e=>{
            const coords=e.get('coords');
            v.marker.geometry.setCoordinates(coords);
            sync(coords);
          });
          m.events.add('boundschange',()=>sync(v.center));
        }
        m.geoObjects.add(v.marker);
        if (reset && active===tab && tab!=='icons') panel.querySelector('.ym-canvas').scrollIntoView({block:'nearest'});
        status(panel,tab==='main'?labels['admin.move']:tab==='icons'?labels['admin.anchor']:labels['text.number']+' '+id+'. '+labels['admin.hover']);
      } catch(e) {
        if (token!==v.token) return;
        if (v.marker && v.map) v.map.geoObjects.remove(v.marker);
        v.marker = null;
        status(panel,e.message,true);
      }
    }
  }
  function scan() {
    for (const [root,s] of mounted) if (!root.isConnected || (s.field && !s.field.isConnected)) {
      lazy.unobserve(root);
      s.map?.destroy();
      s.cleanup?.();
      if (s.field) root.remove();
      mounted.delete(root);
    }
    for (const root of document.querySelectorAll('[data-ym-map],[data-ym-admin]')) {
      if (!mounted.has(root)) (root.hasAttribute('data-ym-map') ? list : admin)(root);
    }
    for (const config of document.querySelectorAll('[data-ym-editor]')) {
      const c = JSON.parse(config.dataset.ymEditor);
      const form = config.closest('form[id^=ajaxnews]');
      for (const field of document.getElementsByName('xfield['+c.field+']')) {
        if (field.closest('form[id^=ajaxnews]') !== form) continue;
        if (field.type==='text' && !field.disabled && !field.readOnly && ![...mounted.values()].some(s=>s.field===field)) edit(field,c);
      }
    }
  }
  const observer = new MutationObserver(changes=>{
    if (changes.some(e=>[...e.addedNodes,...e.removedNodes].some(n=>n.nodeType===1 &&
      (n.matches('[data-ym-map],[data-ym-admin],[data-ym-editor],input,.ymaps,.ymaps-editor,[data-ym-quick]') ||
       n.querySelector('[data-ym-map],[data-ym-admin],[data-ym-editor],input,.ymaps,.ymaps-editor,[data-ym-quick]'))))) scan();
  });
  observer.observe(document.documentElement,{childList:true,subtree:true});
  scan();
})();

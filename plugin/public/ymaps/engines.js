const assets = new Map();
const cdn = 'https://cdn.mmapps.ru/sdk/1.0.0/';
const local = file => new URL('vendor/'+file,import.meta.url).href;

function stylesheet(url,labels) {
  if (!assets.has(url)) assets.set(url,new Promise((resolve,reject)=>{
    const el=Object.assign(document.createElement('link'),{rel:'stylesheet',href:url});
    const timer=setTimeout(()=>el.onerror(),20000);
    el.onload=()=>{clearTimeout(timer);resolve()};
    el.onerror=()=>{
      clearTimeout(timer);
      assets.delete(url);
      el.remove();
      reject(Error(labels?.['engine.resources'] ?? 'Не удалось загрузить ресурсы карты'));
    };
    document.head.append(el);
  }));
  return assets.get(url);
}

// The editor and the three preview panes share this small marker interface.
class Placemark {
  constructor(coords,props,style) {
    Object.assign(this,{coords,props,style});
    this.events={add:(name,fn)=>{this[name]=fn}};
    this.geometry={
      getCoordinates:()=>this.coords,
      setCoordinates:xy=>{this.coords=xy;this.move(xy)}
    };
  }
  dragged(xy) {
    this.coords=xy;
    this.dragend?.();
  }
}

export async function load(c) {
  if (c.provider==='openlayers') {
    const [ol]=await Promise.all([import(local('openlayers.js')),stylesheet(local('openlayers.css'),c.labels)]);
    return {Placemark,create:(...args)=>ol.create({bridge,content,popup},...args)};
  }

  if (c.provider!=='mmapps') throw Error((c.labels?.['engine.unknown'] ?? 'Неизвестный движок карты'));
  const probe=document.createElement('canvas').getContext('webgl2');
  if (!probe) throw Error((c.labels?.['engine.webgl'] ?? 'Для Ммаппс требуется WebGL 2'));
  probe.getExtension('WEBGL_lose_context')?.loseContext();
  const [sdk,,cluster]=await Promise.all([import(cdn+'index.js'),stylesheet(cdn+'index.css',c.labels),
    c.cluster ? import(local('supercluster.js')) : null]);
  return {Placemark,create:(...args)=>createMm(sdk,cluster?.default,...args)};
}

function content(html) {
  // Only pre-escaped properties from convert() and the sanitized card template.
  const el=document.createElement('div');
  el.className='ym-map-content';
  el.innerHTML=html;
  return el;
}
function popup(entries,props) {
  const box=document.createElement('div');
  box.className='ym-map-list';
  for (const f of entries) box.append(content(props(f).balloonContentBody));
  return box;
}
// SDK 1.0.0 rejects >1000 objects. Keep a complete index and page only
// the visible selection.
function viewport(host,bounds,nodes,paint) {
  const panel=document.createElement('div');
  panel.className='ym-pages';
  panel.hidden=true;
  const button=text=>Object.assign(document.createElement('button'),{type:'button',textContent:text});
  const prev=button('Назад'),next=button('Далее'),status=document.createElement('span');
  status.setAttribute('aria-live','polite');
  panel.append(prev,status,next);
  // Keep the pager out of map layout. Changing viewport height at the
  // threshold could repeatedly toggle the pager during resize notifications.
  host.before(panel);
  let page=0;
  function refresh() {
    const box=bounds();
    const groups=new Map();
    for (const f of nodes(box)) {
      const [lat,lon]=coordinates(f);
      if (lat<box.south || lat>box.north || !inside(lon,box)) continue;
      const key=f.properties.cluster?'c'+f.id:'p'+f.geometry.coordinates.join(',');
      if (!groups.has(key)) groups.set(key,[]);
      groups.get(key).push(f);
    }
    const size=groups.size>1000 ? 500 : 1000;
    page=Math.max(0,Math.min(page,Math.ceil(groups.size/size)-1));
    const first=page*size;
    panel.hidden=groups.size<=size;
    prev.disabled=page===0;
    next.disabled=first+size>=groups.size;
    if (!panel.hidden) status.textContent='На карте '+(first+1)+'–'+Math.min(first+size,groups.size)+' из '+groups.size;
    paint(panel.hidden?groups:new Map([...groups].slice(first,first+size)));
  }
  function inside(lon,{west,east}) {
    if (east<west) east+=360;
    const wrapped=lon+360*Math.ceil((west-lon)/360);
    return wrapped<=east;
  }
  prev.onclick=()=>{page--;refresh()};
  next.onclick=()=>{page++;refresh()};
  refresh();
  return refresh;
}
function coordinates(f) {
  const [lon,lat]=f.geometry.coordinates;
  return [lat,lon];
}
function bridge(native,zoom,subscribe,add) {
  let previous=zoom();
  return {
    native,getZoom:zoom,
    geoObjects:{add,remove:marker=>marker.remove?.()},
    events:{add(name,fn) {
      if (name==='click') subscribe('click',coords=>fn({get:()=>coords}));
      else subscribe('zoomend',()=>{
        const next=zoom(),old=previous;
        previous=next;
        if (next!==old) fn({get:key=>key==='newZoom'?next:old});
      });
    }}
  };
}

const toPoint=([latitude,longitude])=>({latitude,longitude});
const fromPoint=({latitude,longitude})=>[latitude,longitude];
// MapLibre uses a 512px world at zoom 0. DLE stores the 256px tile scale.
const nativeZoom=z=>Math.max(0,z-1);
const jump={mode:'jump'};
async function createMm(sdk,Supercluster,host,c,p) {
  const geo=sdk.createClient();
  let m,seq=0,frame;
  let disposed=false;
  const destroy=()=>{
    if (disposed) return;
    disposed=true;
    cancelAnimationFrame(frame);
    m?.destroy();
    geo.destroy();
  };
  try {
    m=await geo.createMap({element:host,mapId:'ru',
      view:{center:toPoint([p.lat,p.lon]),zoom:nativeZoom(p.zoom)},
      controls:{navigation:c.controls.includes('zoomControl'),scale:c.controls.includes('scale')},
      interactions:{scrollZoom:false}});
    await m.ready;
    m.camera.setLimits({minZoom:0,maxZoom:18});
  } catch(e) {destroy();throw e}
  const camera=m.camera;
  const setCenter=(xy,z)=>camera.setView({center:toPoint(xy),zoom:nativeZoom(z)},jump);
  // Let MapLibre finish processing the originating click before opening a popup.
  function bindPopup(pin,build) {
    pin.on('click',e=>{
      e.stopPropagation();
      pin.tooltip.close();
      requestAnimationFrame(()=>{
        if (!disposed && host.isConnected && m.objects.get(pin.id)) pin.popup.open({element:build()});
      });
    });
  }
  function marker(xy,style,props,renderer) {
    if (style.iconImageHref) renderer=()=>{
      const [w,h]=style.iconImageSize;
      const image=new Image(w,h);
      image.src=style.iconImageHref;
      image.className='ym-custom-pin';
      image.alt=content(props.hintContent||'').textContent||(c.labels?.['marker.title'] ?? 'Метка');
      image.onerror=()=>{
        // Recreate the SDK view with the provider's default marker.
        if (!disposed && m.objects.get(pin.id)) pin.update({renderer:()=>null});
      };
      return {element:image,anchor:'top-left',offset:style.iconImageOffset};
    };
    const pin=m.objects.addMarker({id:'pin'+(++seq),point:toPoint(xy),draggable:!!style.draggable,
      ...(renderer?{renderer}:{})});
    if (props.iconContent) pin.tooltip.open({element:content(props.iconContent)});
    if (props.hintContent) {
      pin.on('mouseenter',()=>pin.tooltip.open({element:content(props.hintContent)}));
      pin.on('mouseleave',()=>props.iconContent?pin.tooltip.open({element:content(props.iconContent)}):pin.tooltip.close());
    }
    if (props.balloonContentBody) bindPopup(pin,()=>content(props.balloonContentBody));
    return pin;
  }
  const api=bridge(m,()=>Math.round(camera.getZoom()+1),(name,fn)=>m.on(name,e=>{
    if (name!=='click') fn();
    else if (!e.objectId) fn(fromPoint(e.point));
  }),obj=>{
    const pin=marker(obj.coords,obj.style,obj.props);
    obj.move=xy=>pin.update({point:toPoint(xy)});
    obj.remove=()=>pin.remove();
    pin.on('dragend',e=>obj.dragged(fromPoint(e.point)));
  });
  return Object.assign(api,{
    setCenter,destroy,container:{fitToViewport:()=>m.resize?.()},
    behaviors:{disable:()=>m.interactions.set({dragPan:false,doubleClickZoom:false,touchZoom:false,keyboard:false})},
    show(features,props) {
      if (features.length===1) setCenter(coordinates(features[0]),features[0].properties.zoom);
      else if (!c.detail) {
        const bounds={west:180,east:-180,north:-90,south:90};
        for (const f of features) {
          const [y,x]=coordinates(f);
          bounds.west=Math.min(bounds.west,x);bounds.east=Math.max(bounds.east,x);
          bounds.south=Math.min(bounds.south,y);bounds.north=Math.max(bounds.north,y);
        }
        if (bounds.west===bounds.east && bounds.south===bounds.north) setCenter(coordinates(features[0]),features[0].properties.zoom);
        else camera.fitBounds(bounds,{padding:36,duration:0});
      }
      const index=c.cluster ? new Supercluster({radius:c.radius,maxZoom:17}).load(features) : null;
      const visible=new Map();
      const render=viewport(host,()=>camera.getBounds(),({west,south,east,north})=>
        index ? index.getClusters([west,south,east,north],Math.floor(camera.getZoom())) : features,
      groups=>{
        for (const [key,pin] of visible) if (!groups.has(key)) {
          pin.remove();
          visible.delete(key);
        }
        for (const [key,entries] of groups) {
          if (visible.has(key)) continue;
          const f=entries[0],xy=coordinates(f);
          let pin;
          if (f.properties.cluster) {
            pin=marker(xy,{}, {},()=>{
              const el=document.createElement('button');
              el.type='button';
              el.className='ym-group';
              el.textContent=f.properties.point_count;
              el.setAttribute('aria-label',(c.labels?.['engine.show'] ?? 'Показать публикации')+': '+el.textContent);
              return el;
            });
            pin.on('click',()=>camera.setView({center:toPoint(xy),zoom:index.getClusterExpansionZoom(f.id)},jump));
          } else {
            const data=props(f);
            if (entries.length>1) delete data.balloonContentBody;
            pin=marker(xy,f.properties.style,data);
            if (entries.length>1) bindPopup(pin,()=>popup(entries,props));
          }
          visible.set(key,pin);
        }
      });
      const schedule=()=>{if (!disposed) {cancelAnimationFrame(frame);frame=requestAnimationFrame(render)}};
      for (const name of ['moveend','zoomend','resize']) m.on(name,schedule);
      return {index,visible};
    }
  });
}

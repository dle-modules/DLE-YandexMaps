import 'ol/ol.css';
import MapView from 'ol/Map.js';
import View from 'ol/View.js';
import Feature from 'ol/Feature.js';
import Overlay from 'ol/Overlay.js';
import Point from 'ol/geom/Point.js';
import {fromLonLat,toLonLat} from 'ol/proj.js';
import {boundingExtent} from 'ol/extent.js';
import TileLayer from 'ol/layer/Tile.js';
import VectorLayer from 'ol/layer/Vector.js';
import VectorSource from 'ol/source/Vector.js';
import Cluster from 'ol/source/Cluster.js';
import OSM from 'ol/source/OSM.js';
import {defaults as controls,ScaleLine} from 'ol/control.js';
import {defaults as interactions,Translate} from 'ol/interaction.js';
import {Style,Icon,Circle,Text,Stroke,Fill} from 'ol/style.js';
import ImageState from 'ol/ImageState.js';

const project=([lat,lon])=>fromLonLat([lon,lat]);
const unproject=xy=>{
  const [lon,lat]=toLonLat(xy);
  return [lat,lon];
};
const fill=color=>new Fill({color});
const circle=radius=>new Circle({radius,fill:fill('#00798c'),stroke:new Stroke({width:2,color:'#fff'})});
const point=xy=>new Feature(new Point(xy));

export function create({bridge,content,popup},host,c,p) {
  const view=new View({center:project([p.lat,p.lon]),zoom:p.zoom,maxZoom:19,constrainResolution:true,multiWorld:true});
  const toolbar=controls({zoom:c.controls.includes('zoomControl'),rotate:false,
    zoomOptions:c.labels ? {zoomInTipLabel:c.labels['map.zoom']+' +',zoomOutTipLabel:c.labels['map.zoom']+' −'} : {},
    attributionOptions:{collapsible:false}});
  if(c.controls.includes('scale')) toolbar.push(new ScaleLine());
  const m=new MapView({target:host,view,controls:toolbar,
    interactions:interactions({mouseWheelZoom:false,altShiftDragRotate:false,pinchRotate:false}),
    layers:[new TileLayer({source:new OSM()})]});
  const source=new VectorSource({wrapX:false});
  const cache=new Map();
  const fallback=circle(9);
  let group,drag,describe;
  const members=f=>f.get('features') || [f];
  function style(f) {
    const items=members(f);
    if(items.length>1) {
      const n=items.length;
      if(!cache.has(n)) cache.set(n,new Style({image:circle(18),text:new Text({
        text:String(n),font:'bold 13px sans-serif',fill:fill('#fff')
      })}));
      return cache.get(n);
    }
    const item=items[0];
    const s=item.get('style');
    let image=fallback;
    if(s.iconImageHref) {
      const key=JSON.stringify([s.iconImageHref,s.iconImageOffset,s.iconImageSize]);
      if(!cache.has(key)) {
        const [width,height]=s.iconImageSize;
        cache.set(key,new Icon({src:s.iconImageHref,width,height,anchor:s.iconImageOffset.map((x,i)=>-x/s.iconImageSize[i])}));
      }
      const icon=cache.get(key);
      if(icon.getImageState()!==ImageState.ERROR) image=icon;
    }
    const label=item.get('label');
    if(label) return new Style({image,text:new Text({text:label,offsetY:14,fill:fill('#202427'),
      stroke:new Stroke({width:3,color:'#fff'})})});
    if(!cache.has(image)) cache.set(image,new Style({image}));
    return cache.get(image);
  }
  const layer=new VectorLayer({source,style,renderBuffer:540});
  m.addLayer(layer);
  const panel=document.createElement('div');
  panel.className='ym-ol-popup';
  const close=Object.assign(document.createElement('button'),{type:'button',textContent:'×'});
  close.setAttribute('aria-label',c.labels?.['engine.close'] ?? 'Закрыть');
  const balloon=new Overlay({element:panel,positioning:'bottom-center',offset:[0,-16],autoPan:true});
  // Keep the popup close gesture out of OpenLayers' double-click detector.
  panel.onpointerdown=e=>e.stopPropagation();
  close.onclick=()=>balloon.setPosition(undefined);
  panel.onkeydown=e=>{if(e.key==='Escape') close.click()};
  m.addOverlay(balloon);
  const props=f=>f.get('props') || describe(f.get('news'));
  const hits=pixel=>{
    const found=[];
    m.forEachFeatureAtPixel(pixel,f=>{found.push(f)},{layerFilter:l=>l===layer,hitTolerance:3});
    return found;
  };
  m.on('pointermove',e=>{
    if(e.dragging) return;
    const f=hits(e.pixel)[0];
    host.style.cursor=f?'pointer':'';
    host.title=f && members(f).length===1 ? content(props(members(f)[0]).hintContent||'').textContent : '';
  });
  m.on('singleclick',e=>{
    close.click();
    const found=hits(e.pixel);
    if(!found.length) return;
    const first=members(found[0]);
    if(first.length>1 && view.getZoom()<19) {
      const extent=boundingExtent(first.map(f=>f.getGeometry().getCoordinates()));
      if(extent[0]!==extent[2] || extent[1]!==extent[3]) {
        view.fit(extent,{padding:[40,40,40,40],maxZoom:19});
        return;
      }
    }
    const items=found.flatMap(members);
    const html=props(items[0]).balloonContentBody;
    if(!html) return;
    panel.replaceChildren(close,items.length===1 ? content(html) : popup(items.map(f=>f.get('news')),describe));
    balloon.setPosition(e.coordinate);
  });
  function add(obj) {
    const f=point(project(obj.coords));
    f.setProperties({style:obj.style,props:obj.props,label:content(obj.props.iconContent||'').textContent});
    source.addFeature(f);
    obj.move=xy=>f.getGeometry().setCoordinates(project(xy));
    if(obj.style.draggable) {
      drag=new Translate({layers:[layer],hitTolerance:5});
      m.addInteraction(drag);
      drag.on('translateend',()=>obj.dragged(unproject(f.getGeometry().getCoordinates())));
    }
    obj.remove=()=>{
      if(drag) m.removeInteraction(drag);
      drag=null;
      close.click();
      source.removeFeature(f);
    };
  }
  const zoom=()=>Math.round(view.getZoom());
  const api=bridge(m,zoom,(name,fn)=>{
    if(name==='click') m.on('click',e=>fn(unproject(e.coordinate)));
    else m.on('moveend',fn);
  },add);
  return Object.assign(api,{
    setCenter:(xy,z)=>{view.setCenter(project(xy));view.setZoom(z)},
    container:{fitToViewport:()=>m.updateSize()},
    behaviors:{disable:()=>m.getInteractions().forEach(i=>i.setActive(false))},
    destroy(){group?.setSource(null);m.dispose();cache.clear()},
    show(features,formatter) {
      describe=formatter;
      const points=features.map(news=>{
        const f=point(fromLonLat(news.geometry.coordinates));
        f.setId(news.id);
        f.setProperties({news,style:news.properties.style,
          label:c.label || c.detail ? content(formatter(news).iconContent||'').textContent : ''});
        return f;
      });
      source.addFeatures(points);
      if(features.length===1 || c.detail) {
        view.setCenter(points[0].getGeometry().getCoordinates());
        view.setZoom(features[0].properties.zoom);
      } else view.fit(source.getExtent(),{padding:[36,36,36,36],maxZoom:19});
      if(c.cluster) {
        const distance=()=>zoom()>=19?0:c.radius;
        group=new Cluster({source,distance:distance(),wrapX:false});
        layer.setSource(group);
        view.on('change:resolution',()=>group.setDistance(distance()));
      }
      m.renderSync();
      return group || source;
    }
  });
}

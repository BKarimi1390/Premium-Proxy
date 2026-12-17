'use strict';
// The release carries a rendered first page and a public catalog. If the
// PHP handler goes down, the browser can still filter and open those entries.
function createStandby(){
  const template=$('cards').querySelector('article')?.cloneNode(true);
  if(!template)return null;
  let bundle, snapshot, active=false, checked=0;
  const ping=(row,code='ir')=>{
    const value=row.pings?.[code];
    return Number.isInteger(value) && value>=0 && value<100000?value:null;
  };
  const ranking=(a,b)=>(ping(a)??Infinity)-(ping(b)??Infinity) || a.id-b.id;
  const url=(row,web=false)=>(web?'https://t.me/proxy?':'tg://proxy?')+new URLSearchParams({
    server:row.host,port:row.port,secret:row.secret
  });
  async function json(path){
    const c=new AbortController(),timer=setTimeout(()=>c.abort(),6500);
    try{
      const res=await fetch(path,{signal:c.signal,credentials:'omit',referrerPolicy:'no-referrer',redirect:'error',cache:'no-store'});
      if(!res.ok)throw Error('catalog');
      const text=await res.text();
      if(text.length>2000000)throw Error('catalog size');
      return JSON.parse(text);
    }finally{clearTimeout(timer)}
  }
  async function local(){
    if(!bundle){
      const data=await json('assets/catalog.json?v=18.3');
      if(!bundle){
        bundle=data;
        snapshot={rows:data.rows,time:data.time};
      }
    }
    active=true;
  }
  function valid(r){
    return r && Number.isSafeInteger(r.id) && r.id>0 && r.status==='online' &&
      typeof r.host==='string' && /^[a-zA-Z0-9._:-]{1,253}$/.test(r.host) &&
      Number.isInteger(r.port) && r.port>0 && r.port<=65535 &&
      typeof r.secret==='string' && /^[A-Za-z0-9+/=_-]{1,1024}$/.test(r.secret) &&
      Array.isArray(r.platforms) && r.platforms.some(d=>['android','ios','desktop'].includes(d));
  }
  async function sync(manual){
    await local();
    if(!manual && Date.now()-checked<300000)return false;
    checked=Date.now();
    const rows=await json('https://raw.githubusercontent.com/BKarimi1390/Premium-Proxy/catalog/catalog.json');
    const time=rows?.[0]?.synced_at;
    if(!Array.isArray(rows) || rows.length<snapshot.rows.length*.75 || rows.length>5000 ||
       !Number.isInteger(time) || time<=snapshot.time || time<Date.now()/1000-7200 ||
       time>Date.now()/1000+30 || !rows.every(valid) || new Set(rows.map(r=>r.id)).size!==rows.length)return false;
    const known=new Map(bundle.rows.filter(r=>r.cc).map(r=>[r.host.toLowerCase(),r]));
    for(const row of rows){
      const prior=known.get(row.host.toLowerCase());
      if(/^[a-z]{2}$/.test(row.cc) && bundle.names[lang][row.cc])row.cc_source='source';
      else{
        row.cc=prior?.cc||'';
        row.cc_source=prior?.cc_source||'unknown';
      }
    }
    snapshot={rows,time};
    return true;
  }
  function card(row){
    const el=template.cloneNode(true),cc=row.cc,names=bundle.names[lang],ms=ping(row);
    const origin=t[({source:'sourceLocation',dns:'dnsLocation',ip:'ipLocation'})[row.cc_source]]||t.unknown;
    el.dataset.id=row.id;
    el.dataset.cc=cc||'unknown';
    el.dataset.info=JSON.stringify({origin,cc,ping:['ir','ru','cn'].map(k=>[names[k],ping(row,k),k]),
      devices:['android','ios','desktop'].filter(d=>row.platforms.includes(d)).map(d=>t[d]),
      up:Number(row.likes)||0,down:Number(row.dislikes)||0});
    const head=el.querySelector('.cardhead'),title=head.querySelector('h3');
    const flag=cc?regionFlag(cc):document.querySelector('#openCountries .i-chevron-down').cloneNode(true);
    if(cc)flag.className='flag';
    else{
      flag.setAttribute('class','icon i-globe');
      flag.querySelector('use').setAttribute('href','assets/icons.svg#i-globe');
    }
    head.firstElementChild.replaceWith(flag);
    title.textContent=names[cc]||t.unknown;
    title.title=origin;
    const latency=head.querySelector('.latency');
    latency.className='latency '+(ms===null?'neutral':ms<150?'fast':ms<350?'mid':'slow');
    latency.replaceChildren(latency.firstElementChild,(ms??'—')+' ms');
    const host=row.host, parts=host.replace(/\.$/,'').split('.');
    const mask=/^\d+\.\d+\.\d+\.\d+$/.test(host)?[parts[0],parts[1],'•••',parts[3]].join('.'):
      host.slice(0,3)+'•••'+(parts.length>1?'.'+parts.at(-1):'');
    el.querySelector('bdi').textContent=mask+':'+row.port;
    el.querySelector('.connect a').href=url(row);
    el.querySelector('[data-copy]').dataset.copy=url(row,true);
    return el;
  }
  function select(params){
    const {rows,time}=snapshot;
    const names=bundle.names[lang],country=params.get('country'),platform=params.get('platform');
    const ids=params.has('ids')?new Set(params.get('ids').split(',')):null;
    const codes=new Set(rows.map(r=>r.cc).filter(Boolean));
    const regions=Object.fromEntries([...codes].map(cc=>[cc,names[cc]]));
    if(rows.some(r=>!r.cc))regions.unknown=t.unknown;
    if(country && !regions[country])regions[country]=names[country]||t.unknown;
    const counts={};
    const items=rows.filter(r=>{
      if(platform!=='all' && !r.platforms.includes(platform))return false;
      if(ids && !ids.has(String(r.id)))return false;
      const code=r.cc||'unknown';
      counts[code]=(counts[code]||0)+1;
      return !country || country===code;
    });
    const sort=params.get('sort');
    items.sort((a,b)=>(sort==='likes' && b.likes-a.likes)||ranking(a,b));
    if(sort==='recommended' && !country){
      const first=new Map();
      for(const row of items){
        if(row.cc && !first.has(row.cc) && ping(row)!==null)first.set(row.cc,row);
        if(first.size===3)break;
      }
      for(const row of [...first.values()].reverse())items.unshift(...items.splice(items.indexOf(row),1));
    }
    const offset=Number(params.get('offset'))||0;
    const page=items.slice(offset,offset+Math.max(12,Number(params.get('limit'))||0));
    const next=offset+page.length,fast=rows.filter(r=>ping(r)!==null).sort(ranking)[0];
    const regionCounts=Object.fromEntries(Object.entries(counts).sort((a,b)=>b[1]-a[1]));
    return {nodes:page.map(card),count:rows.length,countries:codes.size,last_update:time,regions,regionCounts,
      next,done:next>=items.length,total:items.length,best:fast?{ping:ping(fast),tgUrl:url(fast)}:null,
      sync:{catalog:'standby',stale:true}};
  }
  return {local,sync,select,get active(){return active},reset(){active=false}};
}

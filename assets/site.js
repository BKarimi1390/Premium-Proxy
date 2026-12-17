'use strict';
const $ = id => document.getElementById(id);
const all = selector => [...document.querySelectorAll(selector)];
const root = document.documentElement;
const lang = root.lang;
const t = JSON.parse(document.body.dataset.text);
const format = new Intl.NumberFormat(lang).format;
const pressed = (el,state) => el.setAttribute('aria-pressed',String(state));
const read = key => { try {return localStorage.getItem(key)} catch {return null} };
const store = (key,value) => { try {localStorage.setItem(key,value)} catch {} };
let toastTimer;
function notify(msg) {
  clearTimeout(toastTimer);
  $('toast').textContent = msg;
  $('toast').hidden = false;
  toastTimer = setTimeout(()=> $('toast').hidden=true,3500);
}
let clockOffset=0;
function setSource(origin){
  const info=$('sync-info');
  if(!info)return;
  info.dataset.origin=origin||info.dataset.origin;
  const labels={direct:t.directSync,github:t.mirrorSync,mirror:t.mirrorSync,starter:t.snapshot};
  $('sync-source').textContent=labels[info.dataset.origin]||t.localSnapshot;
}
setSource();
function tick() {
  const stamp=Number($('updated').dataset.time);
  if (!stamp) { $('updated').textContent='—'; return; }
  const seconds=Math.max(0,(Date.now()+clockOffset)/1000-stamp);
  const [unit,n]=seconds<60?['second',1]:seconds<3600?['minute',60]:seconds<86400?['hour',3600]:['day',86400];
  const rtf=new Intl.RelativeTimeFormat(lang,{numeric:'auto',style:'short'});
  const date=new Date(stamp*1000);
  $('updated').textContent=seconds>86400*30?date.toLocaleDateString(lang):rtf.format(-Math.floor(seconds/n),unit);
  const exact=date.toLocaleString(lang,{dateStyle:'short',timeStyle:'medium'});
  $('updated').title=exact;
  if($('sync-time')){
    $('sync-time').dateTime=date.toISOString();
    $('sync-time').textContent=exact;
    $('sync-time').title=Intl.DateTimeFormat().resolvedOptions().timeZone;
  }
}
tick();
setInterval(tick,10000);
function toggleTheme(){
  root.dataset.theme=root.dataset.theme==='dark'?'light':'dark';
  store('theme',root.dataset.theme);
}
$('theme').onclick=toggleTheme;
$('language').onchange=()=>{
  const url=new URL(location.href);
  url.searchParams.set('lang',$('language').value);
  if(root.dataset.static)url.pathname=new URL($('language').value==='fa'?'index.html':'index-'+$('language').value+'.html',location.href).pathname;
  location.assign(url);
};
function menu(open){
  $('nav').classList.toggle('open',open);
  $('menu').setAttribute('aria-expanded',String(open));
}
$('menu').onclick=()=>menu(!$('nav').classList.contains('open'));
document.addEventListener('click',e=>{if(!e.target.closest('#menu')) menu(false)});
document.addEventListener('keydown',e=>{if(e.key==='Escape')menu(false)});
const nav=all('nav a');
function highlight(){
  let current=nav.filter(a=>$(a.hash.slice(1)).getBoundingClientRect().top<=135).pop() || nav[0];
  if(innerHeight+scrollY>=document.body.scrollHeight-4) current=nav.at(-1);
  nav.forEach(a=>a.classList.toggle('active',a===current));
}
addEventListener('scroll',highlight,{passive:true});
highlight();

const cards=$('cards');
const standby=typeof createStandby==='function'?createStandby():null;
const saved=new Set();
try {
  for(const id of JSON.parse(read('pp_saved')||'[]')) if(/^\d+$/.test(id)) saved.add(String(id));
} catch {}
let platform=document.querySelector('[data-device][aria-pressed=true]').dataset.device;
let onlySaved=false;
let request;
function paintSaves(){
  $('saved').classList.toggle('has',saved.size>0);
  all('[data-save]').forEach(b=>pressed(b,saved.has(b.closest('article').dataset.id)));
}
paintSaves();
function widgets(){
  all('[data-device]').forEach(b=>pressed(b,b.dataset.device===platform));
  pressed($('saved'),onlySaved);
  for(const el of [$('country'),$('sort')]) el.previousElementSibling.previousElementSibling.textContent=el.selectedOptions[0]?.textContent || '';
  $('country').dispatchEvent(new Event('countrypaint'));
}
function updateStats(data){
  cards.dataset.size=data.count;
  setSource(data.sync?.catalog);
  if(!running) showState(data.sync);
  $('total').textContent=format(data.count);
  $('nations').textContent=format(data.countries);
  $('updated').dataset.time=data.last_update;
  tick();
  $('best').hidden=!data.best;
  $('ping').replaceChildren('—');
  if(data.best){
    $('best').href=data.best.tgUrl;
    const unit=document.createElement('small');
    unit.textContent='ms';
    $('ping').replaceChildren(format(data.best.ping)+' ',unit);
  }
  if(data.regions){
    const select=$('country'),value=select.value;
    select.replaceChildren(new Option(t.country,''));
    for(const [cc,label] of Object.entries(data.regions))select.add(new Option(label,cc));
    select.value=value;
    if(select.selectedIndex<0)select.selectedIndex=0;
    cards.dataset.version=data.last_update;
    $('countryBar').dataset.counts=JSON.stringify(data.regionCounts);
  }
}
function filterURL(){
  const url=new URL(location.href);
  for(const key of ['offset','ids','locale','platform','sort','country'])url.searchParams.delete(key);
  if(platform!=='all')url.searchParams.set('platform',platform);
  if($('country').value)url.searchParams.set('country',$('country').value);
  if($('sort').value!=='recommended')url.searchParams.set('sort',$('sort').value);
  history.replaceState(null,'',url);
}
let lastState;
const state=()=>[platform,onlySaved,$('country').value,$('sort').value];
lastState=state();
async function load(append=false, preserve=false){
  request?.abort();
  const controller=request=new AbortController();
  const params=new URLSearchParams({locale:lang,platform,country:$('country').value,sort:$('sort').value});
  if(onlySaved)params.set('ids',[...saved].join(','));
  if(append)params.set('offset',cards.dataset.next);
  else if(preserve)params.set('limit',Math.min(120,cards.children.length));
  $('more').disabled=true;
  cards.setAttribute('aria-busy','true');
  widgets();
  const timer=setTimeout(()=>controller.abort(),15000);
  try{
    let data;
    if(!standby?.active){
      try{
        const response=await fetch('api.php?'+params,{signal:controller.signal,cache:'no-store'});
        if(!response.ok)throw Error('catalog');
        data=await response.json();
        if(!data.ok || typeof data.html!=='string')throw Error('Invalid catalog');
      }catch(err){
        if(!standby || request!==controller)throw err;
        await standby.local();
      }
    }
    if(standby?.active)data=standby.select(params);
    if(controller!==request)return false;
    if(append && data.last_update!==Number($('updated').dataset.time))return load();
    if(!append) cards.replaceChildren();
    if(data.nodes)cards.append(...data.nodes);
    else cards.insertAdjacentHTML('beforeend',data.html);
    cards.dataset.next=data.next;
    $('more').hidden=data.done;
    $('count').textContent=format(data.total);
    $('heading').textContent=onlySaved?t.saved:t.list;
    $('empty').hidden=!!data.total;
    $('reset').hidden=false;
    $('empty').querySelector('p').textContent=onlySaved && !saved.size?t.none:t.empty;
    updateStats(data);
    widgets();
    paintSaves();
    filterURL();
    lastState=state();
    return true;
  }catch(e){
    if(controller===request){
      [platform,onlySaved,$('country').value,$('sort').value]=lastState;
      widgets();
      notify(t.failed);
    }
    return false;
  }finally{
    clearTimeout(timer);
    if(controller===request){
      $('more').disabled=false;
      cards.removeAttribute('aria-busy');
    }
  }
}
$('more').onclick=()=>load(true);
$('devices').onclick=e=>{
  const btn=e.target.closest('button');
  if(!btn)return;
  platform=btn.dataset.device;
  load();
};
$('country').onchange=$('sort').onchange=()=>load();
function reset(savedMode){
  platform='all';
  $('country').value='';
  $('sort').value='recommended';
  onlySaved=savedMode;
  load();
}
$('saved').onclick=()=>{
  reset(!onlySaved);
  $('list').scrollIntoView();
};
$('reset').onclick=()=>reset(false);
// The server owns the clock, checkpoint and lock. Tabs can leave or join a sync.
let running=false, nextTimer, checking=false;
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
function plan(seconds=20){
  clearTimeout(nextTimer);
  nextTimer=setTimeout(checkSource,Math.max(3,Math.min(seconds,20))*1000);
}
function showState(sync,progress=false,error=''){
  const available=Number(cards.dataset.size)>0;
  if(!progress && sync?.catalog==='standby')error=t.standby;
  else if(!progress && sync?.writable===false)error=t.storage;
  else if(!progress && sync?.catalog==='starter' && !error)error=t.starter;
  const status=$('status'), note=$('sync-note');
  status.classList.toggle('off',!progress && !!(error || sync?.stale || !available));
  status.classList.toggle('working',progress);
  status.querySelector('span').textContent=progress?t.syncing:!available?t.offline:
      (error || sync?.stale)?t.savedData:t.online;
  const count=sync?.received;
  const meter=$('sync-progress');
  if(meter){
    meter.hidden=!progress;
    if(progress && count && sync.expected){
      meter.max=Math.max(sync.expected,count+1);
      meter.value=count;
    }else meter.removeAttribute('value');
  }
  note.textContent=error || (progress ? (count ? format(count)+' '+t.received : t.syncing) : '');
  note.hidden=!note.textContent;
  if(!available && error)$('empty').querySelector('p').textContent=error;
}
async function requestSync(url,post=false){
  const ctrl=new AbortController();
  const timer=setTimeout(()=>ctrl.abort(),post?30000:12000);
  try{
    const options={cache:'no-store',signal:ctrl.signal};
    if(post)Object.assign(options,{method:'POST',headers:{'X-Catalog-Refresh':'1'}});
    const response=await fetch(url,options);
    const data=await response.json();
    if(!response.ok && !data.sync)throw Error('Server error');
    if(data.sync?.server_time){
      clockOffset=data.sync.server_time*1000-Date.now();
      tick();
    }
    return data;
  }finally{clearTimeout(timer)}
}
async function applyUpdate(data,manual=false){
  const changed=Number($('updated').dataset.time)!==data.last_update ||
                Number(cards.dataset.size)!==data.count;
  if(data.count && (changed || manual)){
    if(cards.hasAttribute('aria-busy'))return false;
    return await load(false,true);
  }
  return !changed;
}
async function useStandby(manual){
  if(!standby)return false;
  try{
    await standby.local();
    if(!cards.hasAttribute('aria-busy'))await load(false,true);
    const changed=await standby.sync(manual).catch(()=>false);
    if(changed && !cards.hasAttribute('aria-busy'))await load(false,true);
    return true;
  }catch{return false}
}
async function refresh(manual=true){
  if(running)return;
  running=true;
  clearTimeout(nextTimer);
  const button=$('refresh');
  button.disabled=true;
  let delay=60, state, error='', message='';
  showState(null,true);
  try{
    let continuing=false;
    while(true){
      // Follow-up requests must not start another manual refresh after a peer finishes.
      const mode=manual&&!continuing?'manual':'auto';
      const data=await requestSync('api.php?mode='+mode,true);
      state=data.sync;
      if(state)standby?.reset();
      if(!state)throw Error('Unexpected response');
      const status=data.status;
      if(status==='busy'||status==='partial'){
        continuing=true;
        showState(state,true);
        if(data.count && (!Number(cards.dataset.size) || data.last_update>Number($('updated').dataset.time)))await applyUpdate(data);
        if(document.hidden || !navigator.onLine){delay=5; break}
        await pause(status==='busy'?2500:150);
        if(document.hidden){delay=5;break}
        continue;
      }
      if(['limited','failed','storage','disabled'].includes(status)){
        error=({limited:t.limited,storage:t.storage,disabled:t.disabled})[status]||t.sourceError;
        await applyUpdate(data);
        delay=state.retry_after||60;
      }else if(['cached','updated','cron_only'].includes(status)){
        const applied=await applyUpdate(data,manual && status!=='cached');
        if(!applied){error=t.waiting;delay=3;break}
        if(state.stale && status==='updated'){message=t.savedData;break}
        message=status==='cron_only'?t.cron:status==='cached'&&!continuing?t.cached:t.refreshed;
      }else throw Error('Sync failed');
      break;
    }
  }catch{ error=await useStandby(manual)?t.standby:t.waiting; delay=60 }
  finally{
    running=false;
    button.disabled=false;
    showState(state,false,error);
    if(manual && (error||message))notify(error||message);
    plan(delay);
  }
}
async function checkSource(){
  if(running||checking||document.hidden)return;
  if(!navigator.onLine){showState(null,false,t.waiting);plan();return}
  checking=true;
  try{
    const data=await requestSync('api.php?stats=1');
    if(running)return;
    const sync=data.sync;
    if(!sync)throw Error('No sync metadata');
    const recovering=!!standby?.active;
    if(data.count)standby?.reset();
    const applied=await applyUpdate(data,recovering);
    if(!applied && data.count){plan(3);return}
    if(running)return;
    if(sync.web_enabled && sync.writable!==false && sync.next_in===0){
      await refresh(false);
    }else{
      showState(sync,false,sync.retry_after?(sync.https==='none'?t.disabled:t.sourceError):'');
      plan(sync.next_in||60);
    }
  }catch{
    if(!running){
      const backup=await useStandby(false);
      if(!running){showState(null,false,backup?t.standby:t.waiting);plan(60)}
    }
  }
  finally{checking=false}
}
$('refresh').onclick=()=>refresh(true);
document.addEventListener('visibilitychange',()=>{if(!document.hidden)checkSource()});
addEventListener('online',checkSource);
addEventListener('pageshow',event=>{if(event.persisted)checkSource()});
if(root.dataset.static){
  const q=new URLSearchParams(location.search);
  const desired=q.get('lang');
  if(['fa','en','ru','zh'].includes(desired) && desired!==lang){
    const target=new URL(desired==='fa'?'index.html':'index-'+desired+'.html',location.href);
    target.search=location.search;
    target.hash=location.hash;
    location.replace(target);
  }
  if(['android','ios','desktop'].includes(q.get('platform')))platform=q.get('platform');
  for(const key of ['country','sort']){
    if([...$(key).options].some(o=>o.value===q.get(key)))$(key).value=q.get(key);
  }
  if(q.has('platform') || q.has('country') || q.has('sort'))load();
}
checkSource();

function regionFlag(code){
  const img=document.createElement('img');
  img.alt='';
  img.className='countryFlag';
  img.src='assets/flags/'+code+'.svg?v=17';
  return img;
}
let detail;
function renderVotes(){
  all('[data-vote]').forEach(button=>{
    const vote=button.dataset.vote, selected=detail.vote===vote;
    pressed(button,selected);
    button.querySelector('span').textContent=format(detail[vote]+Number(selected));
  });
}
function openDetails(card){
  const id=card.dataset.id;
  detail={id,...JSON.parse(card.dataset.info),vote:read('pb_vote_'+id)};
  $('modalName').textContent=card.querySelector('h3').textContent;
  $('countryOrigin').replaceChildren();
  if(detail.cc)$('countryOrigin').append(regionFlag(detail.cc));
  $('countryOrigin').append(detail.origin||t.unknown);
  $('support').textContent=detail.devices.join(' · ');
  $('pings').replaceChildren(...detail.ping.map(([region,ping,cc])=>{
    const line=document.createElement('div'),num=document.createElement('bdi');
    num.dir='ltr';
    num.textContent=ping===null?'—':ping+' ms';
    const label=document.createElement('span');
    if(cc)label.append(regionFlag(cc));
    label.append(region);
    line.append(label,num);
    return line;
  }));
  renderVotes();
  $('details').showModal();
}
all('[data-vote]').forEach(button=>button.onclick=()=>{
  detail.vote=detail.vote===button.dataset.vote?'':button.dataset.vote;
  store('pb_vote_'+detail.id,detail.vote);
  renderVotes();
});
$('close').onclick=()=>$('details').close();
$('details').onclick=e=>{
  const r=$('details').getBoundingClientRect();
  if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)$('details').close();
};
cards.onclick=async e=>{
  const btn=e.target.closest('button');
  if(!btn)return;
  const card=btn.closest('article'), id=card.dataset.id;
  if(btn.hasAttribute('data-save')){
    if(saved.has(id)){saved.delete(id);notify(t.removed)}
    else{
      if(saved.size>=200)return notify(t.limit);
      saved.add(id);notify(t.added);
    }
    store('pp_saved',JSON.stringify([...saved]));
    paintSaves();
    btn.dispatchEvent(new CustomEvent('bookmarkchange',{bubbles:true,detail:saved.has(id)}));
    if(onlySaved)load();
  }
  if(btn.dataset.copy){
    try{
      await navigator.clipboard.writeText(btn.dataset.copy);
      btn.dispatchEvent(new CustomEvent('linkcopied',{bubbles:true}));
      notify(t.copied);
    }catch{window.prompt(t.copy,btn.dataset.copy)}
  }
  if(btn.hasAttribute('data-detail'))openDetails(card);
};

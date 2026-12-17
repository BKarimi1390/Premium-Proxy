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
function tick() {
  const stamp=Number($('updated').dataset.time);
  if (!stamp) return;
  const seconds=Math.max(0,Date.now()/1000-stamp);
  const [unit,n]=seconds<60?['second',1]:seconds<3600?['minute',60]:seconds<86400?['hour',3600]:['day',86400];
  const rtf=new Intl.RelativeTimeFormat(lang,{numeric:'auto',style:'short'});
  const date=new Date(stamp*1000);
  $('updated').textContent=seconds>86400*30?date.toLocaleDateString(lang):rtf.format(-Math.floor(seconds/n),unit);
  $('updated').title=date.toLocaleString(lang);
}
tick();
setInterval(tick,30000);
$('theme').onclick=()=>{
  root.dataset.theme=root.dataset.theme==='dark'?'light':'dark';
  store('theme',root.dataset.theme);
};
$('language').onchange=()=>{
  const url=new URL(location.href);
  url.searchParams.set('lang',$('language').value);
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
  for(const el of [$('country'),$('sort')]) el.previousElementSibling.previousElementSibling.textContent=el.selectedOptions[0].textContent;
}
function updateStats(data){
  $('status').classList.remove('off');
  $('status').querySelector('span').textContent=t.online;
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
  if(Number(cards.dataset.version)!==data.last_update){
    const select=$('country'),value=select.value;
    select.replaceChildren(new Option(t.country,''));
    for(const [cc,label] of Object.entries(data.regions))select.add(new Option(label,cc));
    select.value=value;
    if(select.selectedIndex<0)select.selectedIndex=0;
    cards.dataset.version=data.last_update;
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
async function load(append=false){
  request?.abort();
  const controller=request=new AbortController();
  const params=new URLSearchParams({locale:lang,platform,country:$('country').value,sort:$('sort').value});
  if(onlySaved)params.set('ids',[...saved].join(','));
  if(append)params.set('offset',cards.dataset.next);
  $('more').disabled=true;
  cards.setAttribute('aria-busy','true');
  widgets();
  const timer=setTimeout(()=>controller.abort(),15000);
  try{
    const response=await fetch('api.php?'+params,{signal:controller.signal});
    if(!response.ok)throw Error('catalog');
    const data=await response.json();
    if(controller!==request)return false;
    if(append && data.last_update!==Number($('updated').dataset.time))return load();
    if(!append) cards.replaceChildren();
    cards.insertAdjacentHTML('beforeend',data.html);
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
async function refresh(){
  const button=$('refresh'),label=button.querySelector('span');
  if(button.disabled)return;
  button.disabled=true;
  let msg=t.refreshed;
  try{
    let status;
    do{
      const res=await fetch('update.php',{method:'POST',headers:{'X-Catalog-Refresh':'1'},signal:AbortSignal.timeout(30000)});
      status=(await res.json()).status;
      if(!res.ok)throw Error('Sync failed');
      if(status==='partial'){
        label.textContent=t.syncing;
        await new Promise(resolve=>setTimeout(resolve,300));
      }
    }while(status==='partial'&&!document.hidden);
    if(status==='busy'||status==='partial')msg=t.busy;
    if(status==='limited')msg=t.limited;
  }catch{msg=t.old}
  label.textContent=t.refresh;
  if(await load() || msg!==t.refreshed) notify(msg);
  button.disabled=false;
}
$('refresh').onclick=refresh;

// Pick up completed background or scheduled syncs without resetting a paged list.
setInterval(async()=>{
  if(document.hidden||$('refresh').disabled||cards.hasAttribute('aria-busy')||cards.children.length>12)return;
  try {
    const res=await fetch('api.php?stats=1');
    const data=await res.json();
    if(data.ok && data.last_update>Number($('updated').dataset.time))load();
  } catch {}
},120000);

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
  $('support').textContent=detail.devices.join(' · ');
  $('pings').replaceChildren(...detail.ping.map(([region,ping])=>{
    const line=document.createElement('div'),num=document.createElement('bdi');
    num.dir='ltr';
    num.textContent=ping===null?'—':ping+' ms';
    line.append(region,num);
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
    if(onlySaved)load();
  }
  if(btn.dataset.copy){
    try{
      await navigator.clipboard.writeText(btn.dataset.copy);
      notify(t.copied);
    }catch{window.prompt(t.copy,btn.dataset.copy)}
  }
  if(btn.hasAttribute('data-detail'))openDetails(card);
};

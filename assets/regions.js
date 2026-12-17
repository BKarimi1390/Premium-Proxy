'use strict';
(()=>{
  const select=$('country'),bar=$('countryBar'),dialog=$('countriesDialog');
  if(!dialog.showModal)return;
  const trigger=$('openCountries'),options=$('regionOptions'),search=$('regionQuery');
  const globe=trigger.firstElementChild.cloneNode(true);
  const flag=cc=>/^[a-z]{2}$/.test(cc)?regionFlag(cc):globe.cloneNode(true);
  const normalize=s=>s.toLowerCase().normalize('NFKD').replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[\p{M}\s‌-]/gu,'');
  const languages=Intl.DisplayNames ? ['fa','en','ru','zh'].map(l=>new Intl.DisplayNames(l,{type:'region'})) : [];
  const aliases={us:'usa america آمریکا',gb:'uk britain انگلیس',ir:'iran ایران',de:'germany آلمان',tr:'turkey ترکیه',ae:'uae امارات'};
  let rows=[],previous=null;
  function choose(cc){
    if(dialog.open)dialog.close();
    if(cc===select.value)return;
    select.value=cc;
    select.dispatchEvent(new Event('change',{bubbles:true}));
  }
  function button(row){
    const b=document.createElement('button'),label=document.createElement('span'),count=document.createElement('bdi');
    b.type='button';
    b.dataset.region=row.cc;
    label.textContent=row.name;
    count.textContent=format(row.count);
    b.append(flag(row.cc),label,count);
    pressed(b,row.cc===select.value);
    b.onclick=()=>choose(row.cc);
    return b;
  }
  function list(){
    const term=normalize(search.value);
    const matches=rows.filter(row=>!term || row.terms.some(s=>s.includes(term)));
    const exact=matches.findIndex(row=>row.cc===term);
    if(exact>0)matches.unshift(...matches.splice(exact,1));
    options.replaceChildren(...matches.map(button));
    options.scrollTop=0;
    $('noRegions').hidden=!!matches.length;
  }
  function paint(){
    const current=select.value,counts=JSON.parse(bar.dataset.counts);
    const labels=new Map([...select.options].map(opt=>[opt.value,opt.text]));
    const codes=Object.keys(counts).filter(cc=>cc!=='unknown' && labels.has(cc));
    $('regionCount').textContent=format(codes.length);
    if(counts.unknown)codes.push('unknown');
    if(current && !codes.includes(current))codes.push(current);
    const total=Object.values(counts).reduce((a,b)=>a+b,0);
    rows=['',...codes].map(cc=>{
      const name=labels.get(cc),terms=[name,cc,aliases[cc]||''];
      if(/^[a-z]{2}$/.test(cc))for(const l of languages)terms.push(l.of(cc.toUpperCase()));
      return {cc,name,count:cc?counts[cc]||0:total,terms:terms.map(normalize)};
    });
    trigger.firstElementChild.replaceWith(flag(current));
    trigger.querySelector('span').textContent=current?labels.get(current):t.chooseCountry;
    trigger.classList.toggle('chosen',!!current);
    const quick=rows.slice(0,7);
    for(const cc of ['ir',current]){
      const row=rows.find(item=>item.cc===cc);
      if(row && !quick.includes(row))quick.push(row);
    }
    const focus=bar.contains(document.activeElement)?document.activeElement.dataset.region:null;
    bar.replaceChildren(...quick.map(button));
    bar.hidden=!total && !current;
    if(focus!=null)bar.querySelector('[aria-pressed=true]')?.focus({preventScroll:true});
    if(previous!==current){
      const active=bar.querySelector('[aria-pressed=true]');
      if(active)bar.scrollLeft+=active.getBoundingClientRect().left-bar.getBoundingClientRect().left-(bar.clientWidth-active.offsetWidth)/2;
      previous=current;
    }
    if(dialog.open)list();
  }
  trigger.onclick=()=>{
    search.value='';
    list();
    dialog.showModal();
    search.focus({preventScroll:true});
  };
  search.oninput=list;
  search.onkeydown=e=>{
    if(e.key==='Enter' && search.value.trim() && !e.isComposing)options.firstElementChild?.click();
    if(e.key==='ArrowDown'){e.preventDefault();options.firstElementChild?.focus()}
  };
  $('countryClose').onclick=()=>dialog.close();
  dialog.onclick=e=>{
    if(e.target!==dialog)return;
    const r=dialog.getBoundingClientRect();
    if(e.clientX<r.left || e.clientX>r.right || e.clientY<r.top || e.clientY>r.bottom)dialog.close();
  };
  paint();
  select.addEventListener('countrypaint',paint);
  select.closest('label').hidden=true;
  trigger.hidden=false;
})();

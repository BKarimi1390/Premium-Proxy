/* Progressive enhancement. The catalog and API work independently of this file. */
(()=>{
  'use strict';
  const page=document.documentElement;
  const $=id=>document.getElementById(id);
  const el=selector=>document.querySelector(selector);
  const labels=JSON.parse(document.body.dataset.text);
  const allowed=()=>page.dataset.motion==='on';
  const ease='cubic-bezier(.16,.84,.29,1)';
  const spring='cubic-bezier(.24,1.46,.44,1)';
  const reduce=matchMedia('(prefers-reduced-motion: reduce)');
  const toggle=$('motion');
  let wipe;
  function setMotion(value){
    page.dataset.motion=value;
    toggle.title=allowed()?labels.pauseMotion:labels.playMotion;
    toggle.setAttribute('aria-label',toggle.title);
    if(!allowed()){
      wipe?.skipTransition();
      document.getAnimations?.().forEach(a=>a.cancel());
    }
    window.dispatchEvent(new Event('motionchange'));
  }
  toggle.hidden=false;
  setMotion(page.dataset.motion||'off');
  toggle.onclick=()=>{
    page.classList.add('entered');
    setMotion(allowed()?'off':'on');
    try{localStorage.setItem('pp_motion',page.dataset.motion)}catch{}
  };
  reduce.addEventListener?.('change',ev=>{
    try{localStorage.removeItem('pp_motion')}catch{}
    setMotion(ev.matches?'off':'on');
  });
  setTimeout(()=>page.classList.add('entered'),1300);
  function animate(node,frames,ms,options={}){
    if(node?.animate && allowed())return node.animate(frames,{duration:ms,easing:ease,...options});
  }
  const theme=$('theme'), switchTheme=theme.onclick;
  const alternate=new Image();
  alternate.src=page.dataset.theme==='dark'?'assets/sky.webp':'assets/night.webp';
  theme.onclick=()=>{
    if(!allowed()||!document.startViewTransition||!theme.animate){switchTheme();return}
    const box=theme.getBoundingClientRect();
    const x=Math.round(box.left+box.width/2),y=Math.round(box.top+box.height/2);
    const r=Math.ceil(Math.hypot(Math.max(x,innerWidth-x),Math.max(y,innerHeight-y)));
    wipe?.skipTransition();
    const trans=wipe=document.startViewTransition(()=>switchTheme());
    trans.ready.then(()=>{
      if(wipe!==trans || !allowed())return;
      const circle=radius=>'circle('+radius+'px at '+x+'px '+y+'px)';
      page.animate({clipPath:[circle(0),circle(r)]},{
        pseudoElement:'::view-transition-new(root)',duration:610,easing:'cubic-bezier(.44,.07,.22,1)'
      });
    }).catch(()=>trans.skipTransition());
    trans.finished.then(()=>{if(wipe===trans)wipe=null});
  };

  // Reposition indicators using actual sizes, including RTL and web font changes.
  function indicator(parent,selector,attribute,kind){
    const marker=document.createElement('span');
    const device=kind==='slider';
    marker.className=kind;
    marker.setAttribute('aria-hidden','true');
    parent.append(marker);
    let lastX,lastWidth;
    function align(){
      const target=parent.querySelector(selector);
      if(!target||!parent.offsetWidth)return;
      const w=device?target.offsetWidth:24;
      const x=target.offsetLeft+(target.offsetWidth-w)/2;
      if(x===lastX && w===lastWidth)return;
      marker.style.width=w+'px';
      marker.style.transform='translateX('+x+'px)';
      parent.classList.add('sliding');
      if(lastX!==undefined){
        marker.getAnimations?.().forEach(a=>a.cancel());
        animate(marker,[{transform:'translateX('+lastX+'px)',width:lastWidth+'px'},
                         {transform:'translateX('+x+'px)',width:w+'px'}],365);
      }
      lastX=x;lastWidth=w;
    }
    const observer=new MutationObserver(align);
    observer.observe(parent,{attributes:true,subtree:true,attributeFilter:[attribute]});
    if(window.ResizeObserver)new ResizeObserver(align).observe(parent);
    addEventListener('resize',align);
    document.fonts?.ready.then(align);
    align();
  }
  indicator($('nav'),'a.active','class','nav-line');
  indicator($('devices'),'[aria-pressed=true]','aria-pressed','slider');

  // Observe each element once. Elements stay visible even when scripting is disabled.
  const digits=new Intl.NumberFormat(page.lang);
  const countJobs=new WeakMap();
  function countTo(node){
    if(!allowed()||!node)return;
    const final=node.textContent;
    const n=Number(final.replace(/[۰-۹]/g,d=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[,٬\s]/g,''));
    if(!Number.isFinite(n)||n<2)return;
    const key={};countJobs.set(node,key);
    let prior=final;
    const start=performance.now();
    function frame(now){
      if(countJobs.get(node)!==key)return;
      if(node.textContent!==prior){countJobs.delete(node);return}
      const t=allowed()?Math.min(1,Math.max(0,(now-start)/820)):1;
      prior=t===1?final:digits.format(Math.round(n*(1-(1-t)**3)));
      node.textContent=prior;
      if(t<1)requestAnimationFrame(frame);
      else queueMicrotask(()=>countJobs.delete(node));
    }
    requestAnimationFrame(frame);
  }
  const grid=$('cards');
  function reveal(nodes){
    nodes.forEach((node,i)=>{
      const delay=Math.min(i,5)*59;
      const card=node.matches('.card');
      const stat=node.matches('.stat');
      animate(node,[{opacity:0,translate:'0 '+(card?24:16)+'px',scale:card ? .975 : .995},
                    {opacity:1,translate:'0 0',scale:1}],card?475:555,{delay,fill:'backwards'});
      if(stat||node.matches('.step')){
        animate(node.querySelector('.stat-icon'),[{rotate:'-16deg',scale:.55},{rotate:'0deg',scale:1}],500,
          {delay:delay+70,easing:spring,fill:'backwards'});
        if(stat)countTo(node.querySelector('#total,#nations'));
      }
      if(card){
        animate(node.querySelector('.latency'),[{clipPath:'inset(0 100% 0 0 round 9px)'},{clipPath:'inset(0 0% 0 0 round 9px)'}],460,
          {delay:delay+100,fill:'backwards'});
      }
    });
  }
  if('IntersectionObserver' in window){
    const observer=new IntersectionObserver(entries=>{
      const visible=entries.filter(e=>e.isIntersecting).map(e=>e.target);
      visible.forEach(n=>observer.unobserve(n));
      if(allowed())reveal(visible);
    },{rootMargin:'0px 0px 24px'});
    document.querySelectorAll('.stat,.directory>.title,.filters,.card,.step,.lower h2,details,footer .wrap').forEach(n=>observer.observe(n));
    new MutationObserver(records=>{
      for(const record of records){
        for(const n of record.removedNodes)if(n.nodeType===1)observer.unobserve(n);
        for(const n of record.addedNodes)if(n.nodeType===1)observer.observe(n);
      }
    }).observe(grid,{childList:true});
    new IntersectionObserver(([entry])=>{
      page.classList.toggle('away',!entry.isIntersecting);
      window.dispatchEvent(new Event('motionchange'));
    }).observe(el('.sky'));
  }
  for(const name of ['count','total','nations','ping']){
    const node=$(name);
    let prev=node.textContent;
    new MutationObserver(()=>{
      if(countJobs.has(node))return;
      if(node.textContent!==prev)animate(node,[{scale:1},{scale:1.12},{scale:1}],390);
      prev=node.textContent;
    }).observe(node,{childList:true});
  }
  // Pointer and tap feedback, without changing clickable bounds.
  grid.addEventListener('pointermove',ev=>{
    if(!allowed()||ev.pointerType!=='mouse')return;
    const card=ev.target.closest('.card');
    if(!card)return;
    const rect=card.getBoundingClientRect();
    card.style.setProperty('--x',(ev.clientX-rect.left)+'px');
    card.style.setProperty('--y',(ev.clientY-rect.top)+'px');
  },{passive:true});
  document.addEventListener('pointerdown',ev=>{
    if(!allowed()||ev.button!==0)return;
    const btn=ev.target.closest('.btn,#devices button');
    if(!btn||btn.disabled)return;
    const rect=btn.getBoundingClientRect();
    const ripple=document.createElement('i');
    ripple.className='ripple';
    ripple.setAttribute('aria-hidden','true');
    const radius=Math.ceil(Math.hypot(rect.width,rect.height));
    Object.assign(ripple.style,{width:2*radius+'px',height:2*radius+'px',left:ev.clientX-rect.left-radius+'px',top:ev.clientY-rect.top-radius+'px'});
    btn.append(ripple);
    setTimeout(()=>ripple.remove(),590);
  },{passive:true});
  const burst=(btn,add)=>{
    if(!allowed())return;
    animate(btn.querySelector('svg'),[{scale:1},{scale:.62,rotate:'-12deg'},{scale:1.26,rotate:'8deg'},{scale:1,rotate:'0deg'}],425);
    if(!add)return;
    const r=btn.getBoundingClientRect();
    for(let i=0;i<9;i++){
      const dot=document.createElement('i');
      const a=i/9*2*Math.PI;
      const distance=24+(i%3)*7;
      dot.className='burst';
      dot.setAttribute('aria-hidden','true');
      dot.style.left=r.left+r.width/2+'px';
      dot.style.top=r.top+r.height/2+'px';
      dot.style.background=['#187dff','#66d4ff','#9a7aff'][i%3];
      document.body.append(dot);
      animate(dot,[{opacity:1,transform:'scale(1)'},{opacity:0,transform:'translate('+Math.sin(a)*distance+'px,'+Math.cos(a)*distance+'px) scale(.25)'}],570);
      setTimeout(()=>dot.remove(),590);
    }
  };
  grid.addEventListener('bookmarkchange',ev=>{
    burst(ev.target,ev.detail);
    animate($('saved'),[{scale:1},{scale:1.15},{scale:1}],450,{delay:100});
  });
  grid.addEventListener('linkcopied',ev=>{
    const button=ev.target;
    const use=button.querySelector('use');
    use.setAttribute('href','assets/icons.svg#i-check');
    button.classList.add('copied');
    burst(button,false);
    clearTimeout(button.revert);
    button.revert=setTimeout(()=>{
      button.classList.remove('copied');
      use.setAttribute('href','assets/icons.svg#i-copy');
    },1500);
  });
  el('.rate').addEventListener('click',ev=>{
    const button=ev.target.closest('button');
    if(button)burst(button,false);
  });
  // Keep the native details/summary keyboard behavior and support quick reversal.
  document.querySelectorAll('details').forEach(box=>{
    const summary=box.querySelector('summary');
    let transition=null;
    let expanding=false;
    summary.addEventListener('click',e=>{
      if(!allowed()||!box.animate)return;
      e.preventDefault();
      const from=box.getBoundingClientRect().height;
      expanding=transition?!expanding:!box.open;
      if(transition){transition.oncancel=null;transition.cancel()}
      box.open=true;
      const to=expanding?box.offsetHeight:summary.offsetHeight+2;
      box.style.overflow='hidden';
      transition=animate(box,[{height:from+'px'},{height:to+'px'}],320);
      const finish=()=>{box.open=expanding;box.style.overflow='';transition=null};
      transition.onfinish=transition.oncancel=finish;
    });
  });
})();

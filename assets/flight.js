/* A folded paper glider lit from above, an orbit highlight, and starlight.
   Coordinates match both 1536×1024 illustrations. */
(()=>{
  'use strict';
  const canvas=document.getElementById('flight');
  const g=canvas.getContext('2d');
  if(!g)return;
  const root=document.documentElement;
  const pi=Math.PI;
  const {sin,cos}=Math;
  const clamp=x=>Math.max(0,Math.min(x,1));
  let elapsed=0, frame=0, previous=0, lastDraw=0;
  let dark=false, extra=-10;
  const pointer={x:0,y:0,dx:0,dy:0};
  const hero=document.querySelector('.hero');
  hero.addEventListener('pointermove',ev=>{
    if(ev.pointerType!=='mouse'||root.dataset.motion!=='on')return;
    const rect=canvas.getBoundingClientRect();
    pointer.dx=clamp((ev.clientX-rect.x)/rect.width)-.5;
    pointer.dy=clamp((ev.clientY-rect.y)/rect.height)-.5;
  },{passive:true});
  hero.addEventListener('pointerleave',()=>{pointer.dx=pointer.dy=0});
  function resize(){
    const width=Math.max(360,Math.round(Math.min(1536,canvas.clientWidth*Math.min(devicePixelRatio,2))));
    if(width===canvas.width)return;
    canvas.width=width;
    canvas.height=Math.round(width*2/3);
    g.setTransform(width/1536,0,0,canvas.height/1024,0,0);
  }
  resize();
  if(window.ResizeObserver)new ResizeObserver(resize).observe(canvas);
  else window.addEventListener('resize',resize);

  function light(x,y,size,strength,color,star){
    g.save();
    g.translate(x,y);
    g.globalAlpha=clamp(strength);
    const halo=g.createRadialGradient(0,0,0,0,0,size*1.6);
    halo.addColorStop(0,'#ffffff');
    halo.addColorStop(.24,color+'a0');
    halo.addColorStop(1,color+'00');
    g.fillStyle=halo;
    g.fillRect(-size*1.6,-size*1.6,size*3.2,size*3.2);
    g.fillStyle='white';
    if(star){
      g.beginPath();
      g.moveTo(0,-size);
      for(let i=0;i<4;i++){g.quadraticCurveTo(0,0,size,0);g.rotate(pi/2)}
      g.fill();
    }else{
      g.beginPath();g.arc(0,0,size*.23,0,pi*2);g.fill();
    }
    g.restore();
  }

  // Follow the visible near arc of the ring on the illustration.
  function orbit(u){
    const t=clamp(u),q=1-t;
    return [
      188*q**3+3*207*q*q*t+3*1203*q*t*t+1291*t**3,
      695*q**3+3*883*q*q*t+3*585*q*t*t+359*t**3
    ];
  }
  function streak(path,u,length,opacity,width,color){
    g.save();
    g.lineCap='round';
    g.strokeStyle=color;
    let [x,y]=path(u);
    for(let i=1;i<=26;i++){
      const v=i/26, [a,b]=path(u-length*v);
      g.globalAlpha=opacity*(1-v)**1.35;
      g.lineWidth=width*(1-v)+.3;
      g.beginPath();g.moveTo(x,y);g.lineTo(a,b);g.stroke();
      x=a;y=b;
    }
    g.restore();
  }
  function orbitLight(t){
    const u=((t+1.4)%5.7)/4.3;
    if(u>=1)return;
    const strength=clamp(Math.min(u,1-u)*7);
    streak(orbit,u,.18,strength*.46,15,'#2fd9ff');
    streak(orbit,u,.22,strength,4,'#fff');
    const [x,y]=orbit(u);
    light(x,y,25,strength,'#82eaff',true);
  }
  function curve(t){
    // Cubic flight path; the two wings rotate about its local tangent.
    const u=clamp(t),q=1-u;
    return [
      -65*q**3+3*560*q*q*u+3*1300*q*u*u+1490*u**3,
      738*q**3+3*1100*q*q*u+3*855*q*u*u+36*u**3
    ];
  }
  const folds=[
    [117,0,0],[-94,-12,69],[-61,0,10],[-82,32,0],[-61,0,-10],[-94,-12,-69]
  ];
  function glider(u){
    if(u<0||u>=1)return;
    const opacity=clamp(Math.min(u,1-u)*7);
    const [x,y]=curve(u),[nx,ny]=curve(u+.0001);
    const yaw=Math.atan2(ny-y,nx-x);
    const roll=.53+.36*sin(u*2*pi-.35);
    const depth=sin(u*pi);
    const size=.49+.47*depth;
    const turn=.24*cos(u*pi);
    const scale=1+depth*.22;
    const projection=folds.map(([a,b,c])=>{
      const h=b*cos(roll)-c*sin(roll), z=c*cos(roll)+b*sin(roll);
      const d=z*cos(turn)+a*sin(turn), f=510/(510-d);
      return [(a*cos(turn)-z*sin(turn))*f,h*f,d];
    });
    streak(curve,u-.034,.2,opacity*.72,3.8,dark?'#78d8ff':'#55a9fc');
    streak(curve,u-.04,.135,opacity*.9,2.1,'#ffffff');
    g.save();
    g.globalAlpha=opacity;
    g.translate(x,y);
    g.rotate(yaw);
    g.scale(size*scale,size*scale);
    // Fuselage crease, keel, near and far wings. Shade along each fold.
    const faces=[
      [5,4,'#c7e4ff','#668bce'],[4,3,'#587ebf','#274b95'],
      [3,2,'#a8c8f9','#567dba'],[2,1,'#ffffff','#b7dafa']
    ];
    const triangle=(a,b)=>{
      g.beginPath();
      g.moveTo(projection[0][0],projection[0][1]);
      g.lineTo(projection[a][0],projection[a][1]);
      g.lineTo(projection[b][0],projection[b][1]);
      g.closePath();
    };
    g.save();
    g.translate(0,13);
    g.fillStyle=dark?'#0579ff4f':'#4682c329';
    g.shadowColor=dark?'#159cff':'#4279c7';
    g.shadowBlur=14;
    triangle(1,5);g.fill();
    g.restore();
    for(const [a,b,lit,shade] of faces){
      triangle(a,b);
      const paint=g.createLinearGradient(64,-24,-82,50);
      paint.addColorStop(0,'#ffffff');
      paint.addColorStop(.46,lit);
      paint.addColorStop(1,shade);
      g.fillStyle=paint;g.fill();
      g.strokeStyle='#ffffffac';g.lineWidth=.85;g.stroke();
    }
    g.restore();
  }
  const glints=[[375,236,25],[517,151,23],[1023,220,18],[1298,338,22],[637,682,36],[420,525,24],[875,820,18],[283,641,15]];
  const stars=Array.from({length:18},(_,i)=>{
    const a=2*pi*(i+.33)/18;
    return [762+(545+130*sin(i*8))*cos(a),507+(383+76*cos(i*7))*sin(a),i%4];
  });
  function draw(now){
    frame=requestAnimationFrame(draw);
    if(now-lastDraw<1000/(innerWidth<761?30:50)-1)return;
    dark=root.dataset.theme==='dark';
    elapsed+=previous?Math.min(now-previous,80)/1000:0;
    previous=lastDraw=now;
    const t=elapsed;
    pointer.x+=(pointer.dx-pointer.x)*.09;
    pointer.y+=(pointer.dy-pointer.y)*.09;
    g.clearRect(0,0,1536,1024);
    for(const [i,[x,y,s]] of stars.entries()){
      const a=sin(t*1.4+i*12.3)*.5+.5, z=22+s*12;
      light(x+pointer.x*z+sin(t*.72+i)*16,y+pointer.y*z+cos(t*.55+i*3)*23,5+s*2.7,a*.78,dark?'#6fcaff':'#1f94fe',i%3===0);
    }
    glints.forEach(([x,y,r],i)=>{
      const strength=clamp(sin(t*1.65-i*2.18))**9;
      if(strength>.01)light(x,y,r*(.58+strength*.58),strength,'#aaeaff',true);
    });
    orbitLight(t);
    glider(((t+.18)%10.8)/5.65);
    glider((t-extra)/3.2);
  }
  function control(){
    const active=!document.hidden && root.dataset.motion==='on' && !root.classList.contains('away');
    if(active && !frame){previous=0;frame=requestAnimationFrame(draw)}
    if(!active && frame){cancelAnimationFrame(frame);frame=0}
  }
  hero.addEventListener('pointerdown',ev=>{
    if(!ev.target.closest('button,a') && elapsed-extra>3.5 && (elapsed+.18)%10.8>5.7)extra=elapsed;
  });
  document.addEventListener('visibilitychange',control);
  window.addEventListener('motionchange',control);
  control();
})();

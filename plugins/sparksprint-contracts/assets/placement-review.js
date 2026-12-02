(function(){
'use strict';
const assetBase=new URL('.',document.currentScript.src),LIMIT=5*1024*1024;
const hex=bytes=>[...new Uint8Array(bytes)].map(x=>x.toString(16).padStart(2,'0')).join('');
async function boundedPdf(response){
 if(!response.ok||!/^application\/pdf(?:;|$)/i.test(response.headers.get('content-type')||''))throw Error('Exact PDF response unavailable.');
 const advertised=response.headers.get('content-length');if(advertised&&Number(advertised)>LIMIT)throw Error('PDF exceeds size bound.');
 if(!response.body)throw Error('Bounded PDF response unavailable.');
 const reader=response.body.getReader(),parts=[];let count=0;
 try{while(true){const {value,done}=await reader.read();if(done)break;if(!value||((count+=value.byteLength)>LIMIT))throw Error('PDF exceeds size bound.');parts.push(value);}}
 catch(e){await reader.cancel().catch(()=>{});throw e;}finally{reader.releaseLock();}
 const bytes=new Uint8Array(count);let offset=0;for(const part of parts){bytes.set(part,offset);offset+=part.byteLength;}
 if(count<32||new TextDecoder().decode(bytes.slice(0,5))!=='%PDF-')throw Error('Exact PDF format mismatch.');
 return bytes;
}
function geometry(value){
 const g=JSON.parse(value||'null');if(!Array.isArray(g)||!g.length||g.length>12)throw Error('PDF geometry unavailable.');
 let pixels=0;for(const p of g){
  if(!Number.isInteger(p.width_px)||!Number.isInteger(p.height_px)||p.width_px<72||p.height_px<72||p.width_px>1800||p.height_px>1800||p.width_pt_x2!==p.width_px||p.height_pt_x2!==p.height_px||p.width_px*p.height_px>3000000||(pixels+=p.width_px*p.height_px)>18000000)throw Error('PDF geometry exceeds bound.');
 }
 return g;
}
const MAX_STROKES=12,MAX_POINTS=256,DRAW_W=1000,DRAW_H=320;
function drawBounds(strokes){
 let count=0,minX=DRAW_W,minY=DRAW_H,maxX=0,maxY=0;
 if(!Array.isArray(strokes)||!strokes.length||strokes.length>MAX_STROKES)return null;
 for(const stroke of strokes){
  if(!Array.isArray(stroke)||stroke.length<2||(count+=stroke.length)>MAX_POINTS)return null;
  let moved=false,last=null;
  for(const p of stroke){if(!Array.isArray(p)||p.length!==2||!Number.isInteger(p[0])||!Number.isInteger(p[1])||p[0]<0||p[0]>DRAW_W||p[1]<0||p[1]>DRAW_H)return null;if(last&&(last[0]!==p[0]||last[1]!==p[1]))moved=true;last=p;minX=Math.min(minX,p[0]);minY=Math.min(minY,p[1]);maxX=Math.max(maxX,p[0]);maxY=Math.max(maxY,p[1]);}
  if(!moved)return null;
 }
 return maxX-minX>=30&&maxY-minY>=10?{minX,minY,maxX,maxY}:null;
}
function paint(canvas,strokes,fit=false){
 const c=canvas.getContext('2d');if(!c)return;c.clearRect(0,0,canvas.width,canvas.height);c.strokeStyle='#0c235f';c.lineWidth=3;c.lineCap='round';c.lineJoin='round';
 let sx=canvas.width/DRAW_W,sy=canvas.height/DRAW_H,ox=0,oy=0,mx=0,my=0;
 if(fit){const b=drawBounds(strokes);if(!b)return;const w=b.maxX-b.minX,h=b.maxY-b.minY;sx=sy=Math.min((canvas.width-12)/w,(canvas.height-12)/h);if(sx<=0)return;ox=(canvas.width-w*sx)/2;oy=(canvas.height-h*sy)/2;mx=b.minX;my=b.minY;}
 for(const stroke of strokes){if(!stroke.length)continue;c.beginPath();c.moveTo(ox+(stroke[0][0]-mx)*sx,oy+(stroke[0][1]-my)*sy);for(const p of stroke.slice(1))c.lineTo(ox+(p[0]-mx)*sx,oy+(p[1]-my)*sy);c.stroke();}
}
const ALLURA_SHA='9c142b2e515832c0dfc4ff8b8ea18f40314943bf937b72e2b23c4661bac14cc6';
let alluraPromise=null;
function ensureAllura(){
 if(alluraPromise)return alluraPromise;
 alluraPromise=(async()=>{
  const url=new URL('vendor/fonts/Allura-Regular.ttf',assetBase);if(url.origin!==location.origin||!crypto.subtle||typeof FontFace!=='function')throw Error('Local font verification unavailable.');
  const response=await fetch(url,{credentials:'same-origin',redirect:'error',cache:'no-store'});
  if(!response.ok||!response.body||Number(response.headers.get('content-length')||0)>262144)throw Error('Pinned font unavailable.');
  const reader=response.body.getReader(),chunks=[];let n=0;
  try{while(true){const {done,value}=await reader.read();if(done)break;if(!value||(n+=value.byteLength)>262144)throw Error('Pinned font size exceeded.');chunks.push(value);}}
  catch(e){await reader.cancel().catch(()=>{});throw e;}finally{reader.releaseLock();}
  const bytes=new Uint8Array(n);let offset=0;for(const chunk of chunks){bytes.set(chunk,offset);offset+=chunk.byteLength;}
  if(hex(await crypto.subtle.digest('SHA-256',bytes))!==ALLURA_SHA)throw Error('Pinned font hash mismatch.');
  const face=new FontFace('SSAllura',bytes);await face.load();document.fonts.add(face);return true;
 })();return alluraPromise;
}
function init(){
 document.querySelectorAll('[data-ss-placement-group]').forEach(group=>{
  if(group.dataset.ready)return;group.dataset.ready='1';
  const form=group.closest('form'),article=group.closest('article'),inputs=[...group.querySelectorAll('input[name="placement_ids[]"]')],required=inputs.filter(i=>i.required),next=group.querySelector('[data-ss-next-placement]'),status=group.querySelector('[data-ss-placement-status]');
  const viewer=group.querySelector('[data-ss-viewer]'),q=k=>viewer?.querySelector('[data-ss-viewer-'+k+']'),load=q('load'),viewStatus=q('status'),canvas=q('canvas'),overlay=q('overlay'),source=article?.querySelector('[data-ss-canonical-download]');
  if(!next||!status||!form)return;
  const typed=form.elements.namedItem('name'),initials=form.elements.namedItem('initials_once');
  let doc=null,g=null,page=1,sequence=0,pending=null,loading=false,failed=false;const adopted=new Map(),scripts=new Map(),drawResetters=new Map(),scriptResetters=new Map();
  function value(input){return (input.dataset.ssMarkType==='initials'?initials?.value:typed?.value)?.trim()||'';}
  function valueValid(input){
   const v=value(input);return input.dataset.ssMarkType!=='initials'?v.length>=2&&v.length<=80&&/^[A-Za-z0-9 .,'-]+$/.test(v)&&/[A-Za-z]/.test(v):v.length>=1&&v.length<=20&&/^[A-Za-z0-9 .'-]+$/.test(v)&&/[A-Za-z]/.test(v);
  }
  function rect(input){
   const d=input.dataset,r={page:Number(d.ssMarkPage),x:Number(d.ssMarkX),y:Number(d.ssMarkY),width:Number(d.ssMarkWidth),height:Number(d.ssMarkHeight)};
   const p=g?.[r.page-1];if(!p||!Object.values(r).every(Number.isInteger)||r.x<0||r.y<0||r.width<100||r.height<38||r.x+r.width>p.width_px||r.y+r.height>p.height_px||!['signature','initials','name'].includes(d.ssMarkType))throw Error('Locked placement geometry mismatch.');
   return r;
  }
  function refresh(){
   const remaining=required.filter(input=>!input.checked);status.textContent=(required.length-remaining.length)+' of '+required.length+' required placements explicitly selected.';next.disabled=failed||loading||remaining.length===0;
   if(overlay)for(const button of overlay.querySelectorAll('[data-ss-viewer-field]')){
    const input=inputs.find(i=>i.value===button.dataset.ssViewerField);if(!input)continue;
    button.setAttribute('aria-pressed',String(input.checked));button.textContent=input.checked?(input.dataset.ssMarkType==='signature'?'/s/ ':'')+value(input):'Place '+input.dataset.ssMarkType;
    button.classList.remove('ss-sign-script-mark');
    if(input.checked&&scripts.has(input.dataset.ssMarkType)){button.textContent=value(input);button.classList.add('ss-sign-script-mark');button.setAttribute('aria-label','Selected own Allura '+input.dataset.ssMarkType+': '+input.dataset.ssMarkName);continue;}
    const strokes=adopted.get(input.dataset.ssMarkType);
    if(input.checked&&strokes){const preview=document.createElement('canvas');preview.width=Math.max(100,Number(input.dataset.ssMarkWidth));preview.height=Math.max(38,Number(input.dataset.ssMarkHeight));preview.className='ss-sign-drawn-preview';preview.setAttribute('aria-hidden','true');button.replaceChildren(preview);button.setAttribute('aria-label','Selected own drawn '+input.dataset.ssMarkType+': '+input.dataset.ssMarkName);paint(preview,strokes,true);}
    else button.setAttribute('aria-label',(input.required?'Required ':'Optional ')+input.dataset.ssMarkType+': '+input.dataset.ssMarkName);
   }
  }
  function fail(message){
   failed=true;loading=false;++sequence;if(pending){try{pending.cancel();}catch(e){}pending=null;}
   if(doc){doc.destroy().catch(()=>{});doc=null;}
   if(canvas)canvas.width=canvas.height=0;overlay?.replaceChildren();if(q('document'))q('document').hidden=true;
   if(viewStatus)viewStatus.textContent='Viewer verification failed. No marks retained. Reload before reviewing the exact source or signing. '+message;
   for(const input of inputs){input.checked=false;input.disabled=true;}
   for(const b of form.querySelectorAll('button:not([type]),button[type=submit],input[type=submit]'))b.disabled=true;
   if(load)load.disabled=true;refresh();
  }
  function draw(){
   overlay.replaceChildren();const p=g[page-1];
   for(const input of inputs){
    const r=rect(input);if(r.page!==page)continue;
    const b=document.createElement('button');b.type='button';b.className='ss-sign-locked-mark';b.dataset.ssViewerField=input.value;b.setAttribute('aria-label',(input.required?'Required ':'Optional ')+input.dataset.ssMarkType+': '+input.dataset.ssMarkName);
    Object.assign(b.style,{left:r.x/p.width_px*100+'%',top:r.y/p.height_px*100+'%',width:r.width/p.width_px*100+'%',height:r.height/p.height_px*100+'%'});
    b.onclick=()=>{if(failed||loading)return;if(!input.checked&&!valueValid(input)){viewStatus.textContent='Type your own valid '+(input.dataset.ssMarkType==='initials'?'initials':'name')+' first.';(input.dataset.ssMarkType==='initials'?initials:typed)?.focus();return;}input.checked=!input.checked;input.dispatchEvent(new Event('change',{bubbles:true}));viewStatus.textContent=input.checked?'Selected your locked '+input.dataset.ssMarkType+' placement.':'Placement selection removed.';};
    overlay.append(b);
   }
   refresh();
  }
  async function render(target){
   if(!doc||failed||loading||target<1||target>g.length)return false;
   loading=true;const seq=++sequence;next.disabled=true;q('prev').disabled=q('next').disabled=true;overlay.replaceChildren();
   try{
    const p=await doc.getPage(target),v=p.getViewport({scale:2}),expected=g[target-1];
    if(seq!==sequence)return false;
    if(Math.abs(v.width-expected.width_px)>.001||Math.abs(v.height-expected.height_px)>.001)throw Error('Rendered page geometry does not match frozen source.');
    canvas.width=expected.width_px;canvas.height=expected.height_px;
    pending=p.render({canvasContext:canvas.getContext('2d'),viewport:v});await pending.promise;pending=null;
    if(seq!==sequence)return false;
    page=target;q('page').textContent='Page '+page+' of '+g.length;q('document').hidden=false;loading=false;
    q('prev').disabled=page<=1;q('next').disabled=page>=g.length;draw();return true;
   }catch(e){if(seq===sequence)fail(String(e.message||e));return false;}
  }
  async function open(){
   if(failed||doc||loading)return;loading=true;load.disabled=true;viewStatus.textContent='Verifying exact frozen PDF…';
   try{
    if(!source||!canvas||!overlay||!crypto.subtle||!/^([a-f0-9]{64})$/.test(viewer.dataset.sha256||''))throw Error('Frozen source information unavailable.');
    // HTMLFormElement named controls (notably name=action) can shadow native properties.
    const endpoint=source.getAttribute('action'),method=source.getAttribute('method'),data=new FormData(source);
    if(!endpoint||method?.toLowerCase()!=='post'||data.get('action')!=='ss_pdf_sign_download'||data.get('kind')!=='canonical'||!data.get('_wpnonce')||!/^\d+$/.test(String(data.get('execution')||''))||String(form.elements.namedItem('execution')?.value)!==String(data.get('execution')))throw Error('Frozen source endpoint mismatch.');
    const url=new URL(endpoint,location.href);if(url.origin!==location.origin)throw Error('Frozen source endpoint mismatch.');
    g=geometry(viewer.dataset.geometry);for(const i of inputs)rect(i);
    const response=await fetch(url,{method:'POST',body:data,credentials:'same-origin',redirect:'error',cache:'no-store'}),bytes=await boundedPdf(response);
    if(hex(await crypto.subtle.digest('SHA-256',bytes))!==viewer.dataset.sha256)throw Error('SHA-256 does not match frozen source.');
    const pdfjs=await import(new URL('vendor/pdf.mjs',assetBase));pdfjs.GlobalWorkerOptions.workerSrc=new URL('vendor/pdf.worker.mjs',assetBase).href;
    doc=await pdfjs.getDocument({data:bytes,isEvalSupported:false,enableXfa:false,disableFontFace:true,stopAtErrors:true,disableAutoFetch:true,disableStream:true,disableRange:true,maxImageSize:3000000,canvasMaxAreaInBytes:16000000}).promise;
    if(doc.numPages!==g.length)throw Error('PDF page count does not match frozen source.');
    // Verify every page's geometry before allowing any visual confirmation.
    for(let i=1;i<=doc.numPages;i++){const p=await doc.getPage(i),v=p.getViewport({scale:2});if(Math.abs(v.width-g[i-1].width_px)>.001||Math.abs(v.height-g[i-1].height_px)>.001)throw Error('Frozen page geometry mismatch.');}
    loading=false;if(await render(1))viewStatus.textContent='Exact frozen PDF SHA-256 verified. Click only your assigned locked placements.';
   }catch(e){fail(String(e.message||e));}
  }
  const clearKind=kind=>{for(const input of inputs)if(input.dataset.ssMarkType===kind)input.checked=false;refresh();};
  for(const pad of group.querySelectorAll('[data-ss-script-kind]')){
   const kind=pad.dataset.ssScriptKind,hidden=pad.querySelector('[data-ss-script-value]'),adopt=pad.querySelector('[data-ss-script-adopt]'),reset=pad.querySelector('[data-ss-script-reset]'),sample=pad.querySelector('[data-ss-script-sample]'),scriptStatus=pad.querySelector('[data-ss-script-status]');
   if(!['signature','initials'].includes(kind)||!hidden||!adopt||!reset||!sample||!scriptStatus)continue;
   const ownInput=kind==='signature'?typed:initials,assigned=inputs.find(i=>i.dataset.ssMarkType===kind);
   const sync=()=>{sample.textContent=ownInput?.value?.trim()||'Type your own name or initials';};
   const clear=()=>{scripts.delete(kind);hidden.value='';clearKind(kind);scriptStatus.textContent='Plain typed mark selected. Explicitly confirm each field again.';sync();};
   scriptResetters.set(kind,clear);sync();adopt.disabled=true;
   ensureAllura().then(()=>{if(!failed){adopt.disabled=false;scriptStatus.textContent='Verified local Allura font. Plain typed mark selected by default.';}}).catch(()=>{scriptStatus.textContent='Pinned Allura font verification failed; use the plain typed mark.';});
   ownInput?.addEventListener('input',()=>{const wasAdopted=scripts.has(kind);if(wasAdopted){clear();scriptStatus.textContent='Typed value changed. Adopt the script appearance again if wanted.';}else sync();});
   adopt.addEventListener('click',()=>{
    if(failed||!assigned||!valueValid(assigned)){scriptStatus.textContent='Type your own valid identity first.';ownInput?.focus();return;}
    // Adopting a script appearance and a physical drawing for the same kind is mutually exclusive.
    if(adopted.has(kind))drawResetters.get(kind)?.();
    scripts.set(kind,value(assigned));hidden.value='allura-v1';clearKind(kind);scriptStatus.textContent='Allura appearance adopted for this exact typed value. Confirm every assigned field explicitly.';
   });
   reset.addEventListener('click',()=>{if(!failed){if(adopted.has(kind))drawResetters.get(kind)?.();clear();}});
  }
  for(const pad of group.querySelectorAll('[data-ss-draw-kind]')){
   const kind=pad.dataset.ssDrawKind,drawCanvas=pad.querySelector('[data-ss-draw-canvas]'),hidden=pad.querySelector('[data-ss-draw-value]'),adopt=pad.querySelector('[data-ss-draw-adopt]'),reset=pad.querySelector('[data-ss-draw-reset]'),drawStatus=pad.querySelector('[data-ss-draw-status]');
   if(!['signature','initials'].includes(kind)||!drawCanvas||!hidden||!adopt||!reset||!drawStatus)continue;
   let strokes=[],active=null;
   const clearConfirmations=()=>{for(const input of inputs)if(input.dataset.ssMarkType===kind)input.checked=false;refresh();};
   const clearAdoption=()=>{adopted.delete(kind);hidden.value='';clearConfirmations();};
   drawResetters.set(kind,()=>{clearAdoption();drawStatus.textContent='Drawn adoption cleared; select an appearance and reconfirm each field.';});
   const point=e=>{const r=drawCanvas.getBoundingClientRect();return [Math.max(0,Math.min(DRAW_W,Math.round((e.clientX-r.left)/r.width*DRAW_W))),Math.max(0,Math.min(DRAW_H,Math.round((e.clientY-r.top)/r.height*DRAW_H)))];};
   const total=()=>strokes.reduce((n,s)=>n+s.length,0);
   drawCanvas.addEventListener('pointerdown',e=>{
    if(failed||active!==null||(e.pointerType!=='touch'&&e.button!==0))return;e.preventDefault();
    if(strokes.length>=MAX_STROKES||total()>=MAX_POINTS-1){drawStatus.textContent='Stroke limit reached. Clear and redraw if needed.';return;}
    if(adopted.has(kind)){clearAdoption();drawStatus.textContent='Drawing changed; adopt it again and reconfirm each field.';}
    active=e.pointerId;drawCanvas.setPointerCapture(e.pointerId);strokes.push([point(e)]);paint(drawCanvas,strokes);
   });
   drawCanvas.addEventListener('pointermove',e=>{if(active!==e.pointerId)return;e.preventDefault();if(total()>=MAX_POINTS)return;const p=point(e),stroke=strokes[strokes.length-1],old=stroke[stroke.length-1];if(p[0]!==old[0]||p[1]!==old[1]){stroke.push(p);paint(drawCanvas,strokes);}});
   const done=e=>{if(active!==e.pointerId)return;active=null;if(strokes[strokes.length-1]?.length<2)strokes.pop();paint(drawCanvas,strokes);};
   drawCanvas.addEventListener('pointerup',done);drawCanvas.addEventListener('pointercancel',done);
   adopt.addEventListener('click',()=>{if(failed||active!==null)return;if(!drawBounds(strokes)){drawStatus.textContent='Draw a bounded nonempty fictional mark before adopting.';return;}
    if(scripts.has(kind))scriptResetters.get(kind)?.();const copy=JSON.parse(JSON.stringify(strokes));adopted.set(kind,copy);hidden.value=JSON.stringify(copy);clearConfirmations();drawStatus.textContent='Own fictional drawn '+kind+' adopted for this record. Explicitly confirm every assigned field again.';
   });
   reset.addEventListener('click',()=>{if(failed)return;if(scripts.has(kind))scriptResetters.get(kind)?.();active=null;strokes=[];clearAdoption();paint(drawCanvas,strokes);drawStatus.textContent='Cleared. Typed mark selected; confirm each field again.';});
  }
  if(load&&viewStatus&&canvas&&overlay){load.onclick=open;q('prev').onclick=()=>render(page-1);q('next').onclick=()=>render(page+1);}
  next.addEventListener('click',async()=>{
   const input=required.find(input=>!input.checked);if(!input||failed)return;
   if(doc&&await render(Number(input.dataset.ssMarkPage))){const b=[...overlay.querySelectorAll('[data-ss-viewer-field]')].find(x=>x.dataset.ssViewerField===input.value);if(b){b.scrollIntoView({block:'center'});b.focus();return;}}
   if(!failed){input.scrollIntoView({block:'center'});input.focus();}
  });
  for(const input of inputs)input.addEventListener('change',()=>{if(input.checked&&!valueValid(input)){input.checked=false;if(viewStatus)viewStatus.textContent='Type your own valid name or initials before confirming a placement.';}refresh();});
  for(const [control,type]of [[typed,'signature'],[initials,'initials']])if(control)control.addEventListener('input',()=>{
   let cleared=false;for(const input of inputs)if((input.dataset.ssMarkType===type||(type==='signature'&&input.dataset.ssMarkType==='name'))&&input.checked){input.checked=false;cleared=true;}
   if(cleared&&viewStatus)viewStatus.textContent='Typed value changed. Confirm each affected placement again.';refresh();
  });
  group.addEventListener('change',refresh);refresh();
 });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();

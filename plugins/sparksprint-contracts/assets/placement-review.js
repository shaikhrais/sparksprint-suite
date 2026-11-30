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
function init(){
 document.querySelectorAll('[data-ss-placement-group]').forEach(group=>{
  if(group.dataset.ready)return;group.dataset.ready='1';
  const form=group.closest('form'),article=group.closest('article'),inputs=[...group.querySelectorAll('input[name="placement_ids[]"]')],required=inputs.filter(i=>i.required),next=group.querySelector('[data-ss-next-placement]'),status=group.querySelector('[data-ss-placement-status]');
  const viewer=group.querySelector('[data-ss-viewer]'),q=k=>viewer?.querySelector('[data-ss-viewer-'+k+']'),load=q('load'),viewStatus=q('status'),canvas=q('canvas'),overlay=q('overlay'),source=article?.querySelector('[data-ss-canonical-download]');
  if(!next||!status||!form)return;
  const typed=form.elements.namedItem('name'),initials=form.elements.namedItem('initials_once');
  let doc=null,g=null,page=1,sequence=0,pending=null,loading=false,failed=false;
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
    const url=new URL(source.action,location.href);if(url.origin!==location.origin||source.method.toLowerCase()!=='post')throw Error('Frozen source endpoint mismatch.');
    g=geometry(viewer.dataset.geometry);for(const i of inputs)rect(i);
    const response=await fetch(url,{method:'POST',body:new FormData(source),credentials:'same-origin',redirect:'error',cache:'no-store'}),bytes=await boundedPdf(response);
    if(hex(await crypto.subtle.digest('SHA-256',bytes))!==viewer.dataset.sha256)throw Error('SHA-256 does not match frozen source.');
    const pdfjs=await import(new URL('vendor/pdf.mjs',assetBase));pdfjs.GlobalWorkerOptions.workerSrc=new URL('vendor/pdf.worker.mjs',assetBase).href;
    doc=await pdfjs.getDocument({data:bytes,isEvalSupported:false,enableXfa:false,disableFontFace:true,stopAtErrors:true,disableAutoFetch:true,disableStream:true,disableRange:true,maxImageSize:3000000,canvasMaxAreaInBytes:16000000}).promise;
    if(doc.numPages!==g.length)throw Error('PDF page count does not match frozen source.');
    // Verify every page's geometry before allowing any visual confirmation.
    for(let i=1;i<=doc.numPages;i++){const p=await doc.getPage(i),v=p.getViewport({scale:2});if(Math.abs(v.width-g[i-1].width_px)>.001||Math.abs(v.height-g[i-1].height_px)>.001)throw Error('Frozen page geometry mismatch.');}
    loading=false;if(await render(1))viewStatus.textContent='Exact frozen PDF SHA-256 verified. Click only your assigned locked placements.';
   }catch(e){fail(String(e.message||e));}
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

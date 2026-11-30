(function(){
'use strict';
const assetBase=new URL('.',document.currentScript.src);
const types=['text','multiline','number','currency','percentage','date','time','name','company','title','email','phone','address','signature','initials','checkbox','radio','dropdown','image','stamp','attachment','reference','system-date','system-time','signing-date','signing-time','calculated'];
const roles=['client','agency','prefill','system'];
function init(){
 const root=document.getElementById('ss-contract-designer');if(!root||root.dataset.ready)return;root.dataset.ready='1';
 const q=k=>root.querySelector('[data-cd-'+k+']'),canvas=q('canvas'),overlay=q('overlay'),status=q('status');
 let doc=null,page=1,hash='',fields=[],selected=null,renderSequence=0,pending=null,loading=false;
 const clamp=(n,a,b)=>Math.max(a,Math.min(b,n)),label=t=>t.replaceAll('-',' ');
 const field=()=>fields.find(f=>f.id===selected);
 function buttons(){q('prev').disabled=!doc||page<=1;q('next').disabled=!doc||page>=doc.numPages;q('export').disabled=!doc||!fields.length;q('page').textContent=doc?'Page '+page+' of '+doc.numPages:'Page 0 of 0';}
 function choose(f){selected=f?.id||null;q('properties').hidden=!f;q('empty').hidden=!!f;if(f){q('name').value=f.name;q('owner').value=f.role;q('required').checked=f.required;for(const k of ['x','y','width','height'])q(k).value=Math.round(f[k]*1000)/10;}draw();}
 function draw(){
  overlay.replaceChildren();q('list').replaceChildren();
  for(const f of fields){
   const li=document.createElement('li'),b=document.createElement('button');b.type='button';b.textContent='Page '+f.page+' · '+f.name;li.append(b);q('list').append(li);b.onclick=async()=>{if(page!==f.page){page=f.page;await render();}choose(f);};
   if(f.page!==page)continue;
   const el=document.createElement('button');el.type='button';el.className='ss-cd-field';el.dataset.owner=f.role;el.setAttribute('aria-pressed',String(f.id===selected));el.textContent=f.name;Object.assign(el.style,{left:f.x*100+'%',top:f.y*100+'%',width:f.width*100+'%',height:f.height*100+'%'});
   el.onclick=()=>choose(f);
   el.onkeydown=e=>{const dx={ArrowLeft:-.01,ArrowRight:.01}[e.key]||0,dy={ArrowUp:-.01,ArrowDown:.01}[e.key]||0;if(dx||dy){e.preventDefault();f.x=clamp(f.x+dx,0,1-f.width);f.y=clamp(f.y+dy,0,1-f.height);choose(f);overlay.querySelector('[aria-pressed=true]')?.focus();}};
   el.onpointerdown=e=>{if(e.button!==0)return;e.preventDefault();const r=overlay.getBoundingClientRect(),startX=e.clientX,startY=e.clientY,x=f.x,y=f.y;el.setPointerCapture(e.pointerId);el.onpointermove=ev=>{f.x=clamp(x+(ev.clientX-startX)/r.width,0,1-f.width);f.y=clamp(y+(ev.clientY-startY)/r.height,0,1-f.height);el.style.left=f.x*100+'%';el.style.top=f.y*100+'%';};el.onpointerup=()=>{el.onpointermove=null;choose(f);};};
   overlay.append(el);
  }
  buttons();
 }
 async function render(){if(!doc)return;const seq=++renderSequence;try{const p=await doc.getPage(page),viewport=p.getViewport({scale:1.25});if(seq!==renderSequence)return;canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);pending?.cancel();pending=p.render({canvasContext:canvas.getContext('2d'),viewport});await pending.promise;if(seq!==renderSequence)return;draw();}catch(e){if(e?.name!=='RenderingCancelledException')status.textContent='Unable to render this page.';}}
 q('file').onchange=async()=>{const file=q('file').files[0];if(!file||loading)return;if(file.size>20*1024*1024){status.textContent='PDF exceeds 20 MB.';return;}loading=true;try{status.textContent='Opening local PDF…';const bytes=new Uint8Array(await file.arrayBuffer());if(new TextDecoder().decode(bytes.slice(0,5))!=='%PDF-')throw Error('Choose a PDF file');const digest=await crypto.subtle.digest('SHA-256',bytes);const pdfjs=await import(new URL('vendor/pdf.mjs',assetBase));pdfjs.GlobalWorkerOptions.workerSrc=new URL('vendor/pdf.worker.mjs',assetBase).href;const candidate=await pdfjs.getDocument({data:bytes,isEvalSupported:false,enableXfa:false,disableFontFace:true}).promise;if(candidate.numPages>100){await candidate.destroy();throw Error('Maximum 100 pages');}doc?.destroy();doc=candidate;hash=[...new Uint8Array(digest)].map(x=>x.toString(16).padStart(2,'0')).join('');page=1;fields=[];choose(null);await render();status.textContent='Local PDF loaded; no upload.';}catch(e){status.textContent='Unable to open PDF: '+String(e.message||e).slice(0,100);}finally{loading=false;}};
 for(const type of types){const b=document.createElement('button');b.type='button';b.className='button';b.textContent=label(type);b.onclick=()=>{if(!doc){status.textContent='Choose a PDF first.';return;}if(fields.length>=200){status.textContent='Maximum 200 fields.';return;}const role=/^(system-|signing-|calculated|reference)/.test(type)?'system':q('role').value;const f={id:crypto.randomUUID(),type,name:label(type),role,page,x:.12,y:.12,width:.28,height:.05,required:true};fields.push(f);choose(f);};q('palette').append(b);}
 q('prev').onclick=()=>{if(page>1){page--;choose(null);render();}};q('next').onclick=()=>{if(doc&&page<doc.numPages){page++;choose(null);render();}};
 for(const k of ['name','owner','required','width','height','x','y'])q(k).onchange=()=>{const f=field();if(!f)return;if(k==='name')f.name=q(k).value.trim().slice(0,80)||label(f.type);else if(k==='owner')f.role=roles.includes(q(k).value)?q(k).value:f.role;else if(k==='required')f.required=q(k).checked;else{const n=Number(q(k).value)/100;if(Number.isFinite(n))f[k]=clamp(n,k==='width'||k==='height'?.01:0,k==='width'?1-f.x:k==='height'?1-f.y:k==='x'?1-f.width:1-f.height);}choose(f);};
 q('remove').onclick=()=>{fields=fields.filter(f=>f.id!==selected);choose(null);};
 q('export').onclick=()=>{const blob=new Blob([JSON.stringify({version:1,pdfSha256:hash,pages:doc.numPages,fields},null,2)],{type:'application/json'}),url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download='sparksprint-pdf-layout.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);};
 q('import').onchange=async()=>{try{const file=q('import').files[0];if(!doc||!file||file.size>256000)throw Error('Load exact PDF and valid draft first');const data=JSON.parse(await file.text());if(data.version!==1||data.pdfSha256!==hash||data.pages!==doc.numPages||!Array.isArray(data.fields)||data.fields.length>200)throw Error('Layout does not match this PDF');const ids=new Set();const next=data.fields.map(f=>{if(typeof f.id!=='string'||f.id.length>80||ids.has(f.id)||!types.includes(f.type)||!roles.includes(f.role)||typeof f.name!=='string'||!f.name.trim()||f.name.length>80||typeof f.required!=='boolean'||!Number.isInteger(f.page)||f.page<1||f.page>doc.numPages||!['x','y','width','height'].every(k=>Number.isFinite(f[k])&&f[k]>=0&&f[k]<=1)||f.width<.01||f.height<.01||f.x+f.width>1.000001||f.y+f.height>1.000001)throw Error('Invalid field layout');ids.add(f.id);return {id:f.id,type:f.type,name:f.name,role:f.role,page:f.page,x:f.x,y:f.y,width:f.width,height:f.height,required:f.required};});fields=next;choose(null);status.textContent='Matching draft layout loaded.';}catch(e){status.textContent=String(e.message||e);}};
 buttons();
}
document.addEventListener('DOMContentLoaded',init);document.addEventListener('ss-portal-content-ready',init);if(document.readyState!=='loading')init();
})();

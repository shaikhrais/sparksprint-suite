(function(){
'use strict';
const assetBase=new URL('.',document.currentScript.src);
const types=['text','multiline','number','currency','percentage','date','time','name','company','title','email','phone','address','signature','initials','checkbox','radio','dropdown','image','stamp','attachment','reference','system-date','system-time','signing-date','signing-time','calculated'];
const roles=['client','agency','prefill','system'];
function init(){
 const root=document.getElementById('ss-contract-designer');if(!root||root.dataset.ready)return;root.dataset.ready='1';
 const q=k=>root.querySelector('[data-cd-'+k+']'),canvas=q('canvas'),overlay=q('overlay'),status=q('status');
 let doc=null,page=1,hash='',fields=[],selected=null,renderSequence=0,pending=null,loading=false,sourceFile=null,revision=0,savedLayout='',savedBusiness='',savedPrefill=null,panelRevision=0,canonical=null;
 const storage=q('storage'),storageReady=storage?.dataset.cdEnabled==='1',normalizeReady=storage?.dataset.cdNormalizeReady==='1';
 const allowedRoles=t=>/^(system-|signing-|calculated$|reference$)/.test(t)?['system']:['signature','initials'].includes(t)?['client','agency']:['client','agency','prefill'];
 const clamp=(n,a,b)=>Math.max(a,Math.min(b,n)),label=t=>t.replaceAll('-',' ');
 const field=()=>fields.find(f=>f.id===selected);

 const prefillTypes=['text','multiline','number','currency','percentage','date','time','name','company','title','email','phone','address','checkbox'];
 function refreshPrefill(){
  if(!storageReady)return;
  const panel=q('prefill-panel'),assigned=fields.filter(f=>f.role==='prefill');
  const available=!!(!canonical&&doc&&revision&&savedLayout===JSON.stringify(layout())&&savedBusiness===q('business').value&&assigned.length);
  panel.hidden=!available;
  if(!available){panelRevision=0;q('prefill-fields').replaceChildren();q('prefill-confirm').checked=false;q('saveprefill').disabled=true;return;}
  if(panelRevision!==revision){
   panelRevision=revision;q('prefill-fields').replaceChildren();q('prefill-confirm').checked=false;
   for(const f of assigned){
    const wrap=document.createElement('label');wrap.textContent=f.name+' ('+label(f.type)+(f.required?', required':'')+')';
    if(!prefillTypes.includes(f.type)){const msg=document.createElement('span');msg.textContent=' — value type not supported yet';wrap.append(msg);q('prefill-fields').append(wrap);continue;}
    let input;
    if(f.type==='checkbox'){input=document.createElement('select');for(const [v,t] of [['','Choose'],['true','Yes'],['false','No']])input.add(new Option(t,v));}
    else if(['multiline','address'].includes(f.type)){input=document.createElement('textarea');input.maxLength=f.type==='multiline'?5000:500;}
    else {input=document.createElement('input');input.type=['date','time','email','tel'].includes(f.type)?f.type:f.type==='phone'?'tel':'text';input.maxLength=f.type==='text'?1000:180;}
    input.dataset.cdPrefillId=f.id;input.dataset.cdPrefillType=f.type;input.required=f.required;
    if(savedPrefill&&Object.prototype.hasOwnProperty.call(savedPrefill,f.id))input.value=String(savedPrefill[f.id]);
    wrap.append(input);q('prefill-fields').append(wrap);
   }
  }
  q('saveprefill').disabled=loading||!q('prefill-confirm').checked||assigned.some(f=>f.required&&!prefillTypes.includes(f.type));
 }

 function refreshNormalization(){
  if(!storageReady)return;
  const available=!!(!canonical&&normalizeReady&&doc&&revision&&doc.numPages<=12&&savedLayout===JSON.stringify(layout())&&savedBusiness===q('business').value);
  q('normalize-panel').hidden=!available;
  if(!available)q('normalize-confirm').checked=false;
  q('normalize').disabled=!available||loading||!q('normalize-confirm').checked;
  q('canonical-notice').hidden=!canonical;
  const issue=q('test-issue'),readiness=q('issue-readiness'),server=canonical?.test_signing;
  if(readiness)readiness.textContent=canonical?(server?.reason||'Disposable test signing readiness unavailable.'):'';
  if(issue){
   const bound=!!(canonical&&server?.eligible===true&&server.derivative_id===revision&&server.canonical_sha256===hash&&server.layout_sha256===canonical.layout_sha256&&/^[a-f0-9]{64}$/.test(server.layout_sha256||''));
   // Read the genuine named inputs from the actual form, not a duplicated client-side layout heuristic.
   const derivativeInput=issue.elements.namedItem('derivative'),pdfInput=issue.elements.namedItem('canonical_sha256'),layoutInput=issue.elements.namedItem('layout_sha256'),review=issue.elements.namedItem('review');
   const complete=[derivativeInput,pdfInput,layoutInput,review].every(input=>input instanceof HTMLInputElement&&input.form===issue);
   const eligible=!loading&&bound&&complete;
   issue.hidden=!eligible;
   if(eligible){derivativeInput.value=String(revision);pdfInput.value=hash;layoutInput.value=server.layout_sha256;}
   else if(review instanceof HTMLInputElement)review.checked=false;
   if(!loading&&canonical&&server?.eligible===true&&readiness&&!eligible)readiness.textContent='Server eligibility verified, but exact issue controls or fingerprint binding are unavailable. Test issue remains disabled.';
  }
  if(canonical){
   q('canonical-detail').textContent='Original revision #'+canonical.origin_record+' · original SHA-256 '+canonical.origin_source_sha256+' · derivative SHA-256 '+hash+' · '+doc.numPages+' pages at 144 DPI.';
   q('download-canonical').disabled=loading||!sourceFile;
  }
 }
 function buttons(){q('prev').disabled=loading||!doc||page<=1;q('next').disabled=loading||!doc||page>=doc.numPages;q('export').disabled=!doc||!fields.length;q('page').textContent=doc?'Page '+page+' of '+doc.numPages:'Page 0 of 0';if(storageReady){q('save').disabled=!!canonical||loading||!doc||!fields.length||!sourceFile||sourceFile.size>5*1024*1024||!q('consent').checked||!/^\d+$/.test(q('business').value)||Number(q('business').value)<=0;q('load').disabled=loading||!q('reopen').value;q('revision').textContent=revision?'Based on revision #'+revision:'New revision';q('business').disabled=!!canonical||loading;q('business-picker').disabled=!!canonical||loading;q('consent').disabled=!!canonical||loading;refreshPrefill();refreshNormalization();}q('role').disabled=!!canonical||loading;q('import').disabled=!!canonical||loading;for(const b of q('palette').querySelectorAll('button'))b.disabled=!!canonical||loading;for(const k of ['name','owner','required','width','height','x','y','remove','duplicate','confirm-placement','allow-drawn','allow-script'])q(k).disabled=!!canonical||loading;}
 function choose(f){if(canonical)f=null;selected=f?.id||null;q('properties').hidden=!f;q('empty').hidden=!!f;if(f){q('script-panel').hidden=!['signature','initials'].includes(f.type)||!['client','agency'].includes(f.role);q('allow-script').checked=f.allow_script===true;q('drawn-panel').hidden=!['signature','initials'].includes(f.type)||!['client','agency'].includes(f.role);q('allow-drawn').checked=f.allow_drawn===true;q('placement-panel').hidden=!['signature','initials','name'].includes(f.type)||!['client','agency'].includes(f.role);q('confirm-placement').checked=f.confirm_placement===true;q('attachment-note').hidden=f.type!=='attachment';q('decorative-note').hidden=!['image','stamp'].includes(f.type);q('reference-note').hidden=f.type!=='reference';q('field-id').value=f.id;q('option-panel').hidden=!['radio','dropdown'].includes(f.type);q('calc-panel').hidden=f.type!=='calculated';q('signing-panel').hidden=!['signing-date','signing-time'].includes(f.type);q('signing-party').value=f.signer||'client';q('options').value=(f.options||[]).join('\n');q('calc-inputs').value=(f.inputs||[]).join('\n');q('name').value=f.name;for(const o of q('owner').options)o.disabled=!allowedRoles(f.type).includes(o.value);q('owner').value=f.role;q('required').checked=f.required;for(const k of ['x','y','width','height'])q(k).value=Math.round(f[k]*1000)/10;}draw();}
 function draw(){
  overlay.replaceChildren();q('list').replaceChildren();
  for(const f of fields){
   const li=document.createElement('li'),b=document.createElement('button');b.type='button';b.textContent='Page '+f.page+' · '+f.name;li.append(b);q('list').append(li);b.onclick=async()=>{if(loading)return;if(page!==f.page){page=f.page;await render();}choose(f);};
   if(f.page!==page)continue;
   const el=document.createElement('button');el.type='button';el.className='ss-cd-field';el.dataset.owner=f.role;el.setAttribute('aria-pressed',String(f.id===selected));el.textContent=f.name;const handle=document.createElement('span');handle.dataset.cdResize='';handle.className='ss-cd-resize';handle.setAttribute('aria-hidden','true');el.append(handle);Object.assign(el.style,{left:f.x*100+'%',top:f.y*100+'%',width:f.width*100+'%',height:f.height*100+'%'});
   el.onclick=()=>{if(!canonical&&!loading)choose(f);};el.disabled=!!canonical||loading;
   el.onkeydown=e=>{if(canonical||loading)return;const dx={ArrowLeft:-.01,ArrowRight:.01}[e.key]||0,dy={ArrowUp:-.01,ArrowDown:.01}[e.key]||0;if(dx||dy){e.preventDefault();f.x=clamp(f.x+dx,0,1-f.width);f.y=clamp(f.y+dy,0,1-f.height);choose(f);overlay.querySelector('[aria-pressed=true]')?.focus();}};
   el.onpointerdown=e=>{if(canonical||loading||e.button!==0)return;e.preventDefault();const r=overlay.getBoundingClientRect(),startX=e.clientX,startY=e.clientY,x=f.x,y=f.y,w=f.width,h=f.height,resize=e.target===handle;el.setPointerCapture(e.pointerId);el.onpointermove=ev=>{const dx=(ev.clientX-startX)/r.width,dy=(ev.clientY-startY)/r.height;if(resize){f.width=clamp(w+dx,.01,1-f.x);f.height=clamp(h+dy,.01,1-f.y);el.style.width=f.width*100+'%';el.style.height=f.height*100+'%';}else{f.x=clamp(x+dx,0,1-f.width);f.y=clamp(y+dy,0,1-f.height);el.style.left=f.x*100+'%';el.style.top=f.y*100+'%';}};const finish=()=>{el.onpointermove=null;el.onpointerup=null;el.onpointercancel=null;choose(f);};el.onpointerup=finish;el.onpointercancel=finish;};
   overlay.append(el);
  }
  buttons();
 }

 async function stopPreview(){
  ++renderSequence;const task=pending;pending=null;
  if(task){try{task.cancel();}catch(e){}await task.promise.catch(()=>{});}
 }
 async function render(){
  if(!doc)return false;
  const active=doc,targetPage=page,seq=++renderSequence;let task=null;
  try{
   const old=pending;pending=null;
   if(old){try{old.cancel();}catch(e){}await old.promise.catch(()=>{});}
   if(seq!==renderSequence||doc!==active)return false;
   const p=await active.getPage(targetPage),base=p.getViewport({scale:1});
   if(!Number.isFinite(base.width)||!Number.isFinite(base.height)||base.width<=0||base.height<=0)throw Error('Unsupported page geometry');
   const scale=Math.min(1.25,1999/base.width,1999/base.height,Math.sqrt(3900000/(base.width*base.height))),viewport=p.getViewport({scale});
   if(seq!==renderSequence||doc!==active)return false;
   canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
   task=p.render({canvasContext:canvas.getContext('2d'),viewport});pending=task;await task.promise;
   if(seq!==renderSequence||doc!==active)return false;draw();return true;
  }catch(e){if(seq===renderSequence&&doc===active&&e?.name!=='RenderingCancelledException')status.textContent='Unable to render this page.';return false;}
  finally{if(pending===task)pending=null;}
 }
 async function openPdf(file){
  if(file.size>20*1024*1024)throw Error('PDF exceeds 20 MB.');
  const bytes=new Uint8Array(await file.arrayBuffer());if(new TextDecoder().decode(bytes.slice(0,5))!=='%PDF-')throw Error('Choose a PDF file');
  const digest=await crypto.subtle.digest('SHA-256',bytes),newHash=[...new Uint8Array(digest)].map(x=>x.toString(16).padStart(2,'0')).join('');
  const pdfjs=await import(new URL('vendor/pdf.mjs',assetBase));pdfjs.GlobalWorkerOptions.workerSrc=new URL('vendor/pdf.worker.mjs',assetBase).href;
  const candidate=await pdfjs.getDocument({data:bytes,isEvalSupported:false,enableXfa:false,disableFontFace:true,stopAtErrors:true,maxImageSize:16000000,canvasMaxAreaInBytes:64000000}).promise;
  if(candidate.numPages>100){await candidate.destroy();throw Error('Maximum 100 pages');}
  return {candidate,newHash};
 }
 async function adopt(file,opened,layout=null){
  const next=layout?validate(layout,opened.newHash,opened.candidate.numPages):[];
  if(layout&&!next){await opened.candidate.destroy();throw Error('Private layout does not match exact PDF');}
  await stopPreview();const previous=doc;doc=null;if(previous)await previous.destroy().catch(()=>{});canonical=null;doc=opened.candidate;hash=opened.newHash;sourceFile=file;page=1;fields=next;choose(null);if(!await render()){await doc.destroy();doc=null;sourceFile=null;hash='';fields=[];revision=0;savedLayout='';savedBusiness='';savedPrefill=null;canonical=null;canvas.width=canvas.height=0;choose(null);throw Error('PDF preview could not be rendered');}
 }
 q('file').onchange=async()=>{const file=q('file').files[0];if(!file||loading)return;loading=true;if(storageReady)q('consent').checked=false;buttons();try{status.textContent='Opening local PDF…';await adopt(file,await openPdf(file));revision=0;savedLayout='';savedBusiness='';savedPrefill=null;canonical=null;choose(null);if(storageReady)q('consent').checked=false;status.textContent='Local PDF loaded; no upload.';}catch(e){status.textContent='Unable to open PDF: '+String(e.message||e).slice(0,100)+(doc?'; previous document retained.':'');}finally{loading=false;draw();}};
 const tpl=q('template'),tplLoad=q('template-load');
 const entity=q('template-entity'),category=q('template-category'),subcategory=q('template-subcategory');
 if(tpl&&entity&&category&&subcategory){
  const initial=[...tpl.querySelectorAll('option[data-category][data-subcategory]')].map(o=>({id:o.value,title:o.textContent,category:o.dataset.category,subcategory:o.dataset.subcategory,entities:(o.dataset.entities||"").split(" ")}));
  const eligible=()=>initial.filter(t=>!entity.value||t.entities.includes(entity.value));
  const filter=()=>{const previous=tpl.value;tpl.replaceChildren(new Option('Choose template',''));let groups=new Map();for(const t of eligible()){if(category.value&&t.category!==category.value||subcategory.value&&t.subcategory!==subcategory.value)continue;const key=t.category+' / '+t.subcategory;if(!groups.has(key)){const group=document.createElement('optgroup');group.label=key;groups.set(key,group);tpl.append(group);}groups.get(key).append(new Option(t.title,t.id));}if([...tpl.options].some(o=>o.value===previous))tpl.value=previous;};
  const updateSubs=()=>{const previous=subcategory.value;subcategory.replaceChildren(new Option('All subcategories',''));const names=[...new Set(eligible().filter(t=>!category.value||t.category===category.value).map(t=>t.subcategory))];for(const name of names)subcategory.add(new Option(name,name));if(names.includes(previous))subcategory.value=previous;filter();};
  const updateCategories=()=>{const previous=category.value;category.replaceChildren(new Option('All categories',''));const names=[...new Set(eligible().map(t=>t.category))];for(const name of names)category.add(new Option(name,name));if(names.includes(previous))category.value=previous;updateSubs();};
  entity.addEventListener('change',updateCategories);category.addEventListener('change',updateSubs);subcategory.addEventListener('change',filter);updateCategories();
 }
 if(tpl&&tplLoad)tplLoad.onclick=async()=>{
  const id=tpl.value;if(!id||!(/^[0-9]{2}-[a-z0-9-]+$/.test(id))||loading)return;
  loading=true;tplLoad.disabled=true;buttons();try{
   status.textContent='Loading empty draft template…';
   const get=async(relative,limit)=>{const u=new URL('templates/'+relative,assetBase);if(u.origin!==location.origin)throw Error('Template source is not same origin.');const r=await fetch(u,{credentials:'same-origin',redirect:'error',cache:'no-store'});if(!r.ok||Number(r.headers.get('content-length')||0)>limit)throw Error('Template asset unavailable');const bytes=new Uint8Array(await r.arrayBuffer());if(bytes.length>limit)throw Error('Template asset is too large');return bytes;};
   const decode=bytes=>JSON.parse(new TextDecoder().decode(bytes));
   const catalog=decode(await get('index.json',64000)),t=Array.isArray(catalog)?catalog.find(v=>v.id===id):null;
   if(!t||!(/^[a-f0-9]{64}$/.test(t.sha256))||!(/^[a-f0-9]{64}$/.test(t.layout_sha256)))throw Error('Template identity is missing');
   const [pdfBytes,layoutBytes]=await Promise.all([get(id+'/source.pdf',5*1024*1024),get(id+'/layout.json',256000)]);
   const hex=async(bytes)=>Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),v=>v.toString(16).padStart(2,'0')).join('');
   if(await hex(pdfBytes)!==t.sha256||await hex(layoutBytes)!==t.layout_sha256)throw Error('Template fingerprint mismatch');
   const description=decode(layoutBytes);if(description.pages!==t.pages||description.fields?.length!==t.fields)throw Error('Template descriptor mismatch');
   const file=new File([pdfBytes],id+'.pdf',{type:'application/pdf'});
   await adopt(file,await openPdf(file),description);
   revision=0;savedLayout='';savedBusiness='';savedPrefill=null;panelRevision=0;canonical=null;
   if(storageReady){q('business').value='';q('business-picker').value='';q('consent').checked=false;q('reopen').value='';}
   choose(null);status.textContent='Fresh blank template loaded; choose a mapped customer. Not saved, issued or signed.';
  }catch(e){status.textContent='Unable to load template: '+String(e.message||e).slice(0,140);}finally{loading=false;tplLoad.disabled=false;draw();}
 };
 function addField(type,pos=null,preset=null){
  if(canonical||loading||!types.includes(type))return;
  if(!doc){status.textContent='Choose a PDF first.';return;}if(fields.length>=200){status.textContent='Maximum 200 fields.';return;}
  const possible=allowedRoles(type),role=possible.includes(q('role').value)?q('role').value:possible[0],f={id:crypto.randomUUID(),type,name:label(type),role,page,x:pos?clamp(pos.x,0,.72):.12,y:pos?clamp(pos.y,0,.95):.12,width:.28,height:.05,required:true};
  if(preset){f.name=preset.name;if(possible.includes(preset.role))f.role=preset.role;f.required=preset.required!==false;}
  if(['radio','dropdown'].includes(type))f.options=preset?.options?[...preset.options]:['Yes','No'];if(['signing-date','signing-time'].includes(type))f.signer=preset?.signer||'client';
  if(['signature','initials','name'].includes(type)&&['client','agency'].includes(role)&&fields.some(old=>old.type===type&&old.role===role))f.confirm_placement=true;
  if(preset&&['signature','initials'].includes(type)){f.allow_script=true;f.allow_drawn=true;f.confirm_placement=true;}
  if(preset&&type==='name'&&['client','agency'].includes(f.role))f.confirm_placement=true;
  fields.push(f);choose(f);
 }
 function paletteButton(type,host,preset=null){
  const b=document.createElement('button');b.type='button';b.className='button ss-cd-palette-field';b.textContent=preset?.name||label(type);if(preset)b.dataset.cdPreset=preset.id;else b.dataset.cdPaletteType=type;b.title='Click to add or drag onto the active PDF page';
  let suppress=false,drag=null;
  b.onclick=()=>{if(!suppress)addField(type,null,preset);suppress=false;};
  b.onpointerdown=e=>{if(e.button!==0||canonical||loading||!doc)return;drag={id:e.pointerId,x:e.clientX,y:e.clientY,moved:false};b.setPointerCapture(e.pointerId);};
  b.onpointermove=e=>{if(!drag||drag.id!==e.pointerId)return;if(Math.hypot(e.clientX-drag.x,e.clientY-drag.y)>8){drag.moved=true;b.classList.add('ss-cd-palette-dragging');}};
  b.onpointerup=e=>{if(!drag||drag.id!==e.pointerId)return;const moved=drag.moved;drag=null;b.classList.remove('ss-cd-palette-dragging');if(!moved)return;suppress=true;
   const r=overlay.getBoundingClientRect();if(r.width>0&&r.height>0&&e.clientX>=r.left&&e.clientX<=r.right&&e.clientY>=r.top&&e.clientY<=r.bottom)addField(type,{x:(e.clientX-r.left)/r.width,y:(e.clientY-r.top)/r.height},preset);
   else status.textContent='Drop the field inside the active PDF page.';setTimeout(()=>{suppress=false;},0);
  };
  b.onpointercancel=()=>{drag=null;b.classList.remove('ss-cd-palette-dragging');suppress=false;};host.append(b);
 }
 for(const type of types)paletteButton(type,q('palette'));
 const presets={
  'People and companies':[['legal-name','Legal company name','company','client'],['signer-name','Recipient full name','name','client'],['position','Job title','title','client'],['recipient-email','Recipient email','email','client'],['work-phone','Business telephone','phone','client'],['billing-address','Billing address','address','client'],['shipping-address','Shipping address','address','client'],['company-reg','Company registration number','text','client'],['tax-reg','Tax registration number','text','client'],['contact-name','Authorized contact full name','name','client']],
  'Contract and project':[['agreement-id','Agreement reference','text','prefill'],['project-id','Project reference','text','prefill'],['po-id','Purchase order number','text','prefill'],['invoice-id','Invoice reference','text','prefill'],['version','Document version','text','prefill'],['scope','Scope of work','multiline','prefill'],['deliverables','Deliverables','multiline','prefill'],['exceptions','Exceptions and conditions','multiline','client'],['asset-link','Asset URL (text only)','text','client'],['location','Service location','address','prefill']],
  'Commercial terms':[['unit-price','Unit price (CAD)','currency','prefill'],['quantity','Quantity','number','prefill'],['subtotal','Subtotal (CAD)','currency','prefill'],['tax','Tax (CAD)','currency','prefill'],['total','Total (CAD)','currency','prefill'],['deposit','Deposit (CAD)','currency','prefill'],['balance','Balance (CAD)','currency','prefill'],['monthly-fee','Monthly fee (CAD)','currency','prefill'],['discount','Discount (%)','percentage','prefill'],['commission','Commission (%)','percentage','prefill']],
  'Dates and review':[['effective','Effective date','date','prefill'],['expiry','Expiry date','date','prefill'],['payment-due','Payment due date','date','prefill'],['delivery-due','Delivery deadline','date','prefill'],['renewal','Renewal date','date','prefill'],['appointment','Appointment time','time','client'],['approval','Review decision','radio','client',['Approve','Request changes','Decline']],['consent','Consent acknowledgement','checkbox','client'],['review-notes','Review comments','multiline','client'],['currency-choice','Currency','dropdown','client',['CAD','USD','EUR','GBP']]],
  'Signing and evidence':[['recipient-sign','Recipient signature','signature','client'],['recipient-initials','Recipient initials','initials','client'],['agency-sign','Agency signature','signature','agency'],['agency-initials','Agency initials','initials','agency'],['recipient-date','Recipient signing date (UTC)','signing-date','system',null,'client'],['agency-date','Agency signing date (UTC)','signing-date','system',null,'agency'],['recipient-time','Recipient signing time (UTC)','signing-time','system',null,'client'],['agency-time','Agency signing time (UTC)','signing-time','system',null,'agency'],['record-id','System execution reference','reference','system'],['system-date','System date (UTC)','system-date','system']]
 };
 for(const [group,defs] of Object.entries(presets)){const section=document.createElement('details');section.className='ss-cd-preset-group';const title=document.createElement('summary');title.textContent=group;section.append(title);const host=document.createElement('div');host.className='ss-cd-preset-list';section.append(host);q('palette').append(section);for(const [id,name,type,role,options,signer] of defs)paletteButton(type,host,{id,name,role,options,signer});}

 q('prev').onclick=()=>{if(!loading&&page>1){page--;choose(null);render();}};q('next').onclick=()=>{if(!loading&&doc&&page<doc.numPages){page++;choose(null);render();}};
 for(const k of ['name','owner','required','width','height','x','y'])q(k).onchange=()=>{if(canonical||loading)return;const f=field();if(!f)return;if(k==='name')f.name=q(k).value.trim().slice(0,80)||label(f.type);else if(k==='owner'){f.role=allowedRoles(f.type).includes(q(k).value)?q(k).value:f.role;if(!['client','agency'].includes(f.role))delete f.confirm_placement;else if(['signature','initials','name'].includes(f.type)&&fields.some(old=>old.id!==f.id&&old.type===f.type&&old.role===f.role))f.confirm_placement=true;}else if(k==='required')f.required=q(k).checked;else{const n=Number(q(k).value)/100;if(Number.isFinite(n))f[k]=clamp(n,k==='width'||k==='height'?.01:0,k==='width'?1-f.x:k==='height'?1-f.y:k==='x'?1-f.width:1-f.height);}choose(f);};
 for(const [control,key] of [['options','options'],['calc-inputs','inputs']])q(control).onchange=()=>{if(canonical||loading)return;const f=field();if(!f)return;const v=q(control).value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean);if(v.length===0)delete f[key];else f[key]=v;choose(f);};
 q('signing-party').onchange=()=>{if(canonical||loading)return;const f=field();if(!f||!['signing-date','signing-time'].includes(f.type))return;const v=q('signing-party').value;if(['client','agency'].includes(v))f.signer=v;choose(f);};
 q('allow-script').onchange=()=>{if(canonical||loading)return;const f=field();if(!f||!['signature','initials'].includes(f.type)||!['client','agency'].includes(f.role))return;if(q('allow-script').checked)f.allow_script=true;else delete f.allow_script;choose(f);};
 q('allow-drawn').onchange=()=>{if(canonical||loading)return;const f=field();if(!f||!['signature','initials'].includes(f.type)||!['client','agency'].includes(f.role))return;if(q('allow-drawn').checked)f.allow_drawn=true;else delete f.allow_drawn;choose(f);};
 q('confirm-placement').onchange=()=>{if(canonical||loading)return;const f=field();if(!f||!['signature','initials','name'].includes(f.type)||!['client','agency'].includes(f.role))return;if(q('confirm-placement').checked)f.confirm_placement=true;else delete f.confirm_placement;choose(f);};
 q('duplicate').onclick=()=>{if(canonical||loading||fields.length>=200)return;const f=field();if(!f)return;const copy={...f,id:crypto.randomUUID(),page,x:clamp(f.x+.02,0,1-f.width),y:clamp(f.y+.02,0,1-f.height)};if(f.options)copy.options=[...f.options];if(f.inputs)copy.inputs=[...f.inputs];if(['signature','initials','name'].includes(f.type)&&['client','agency'].includes(f.role))copy.confirm_placement=true;fields.push(copy);choose(copy);status.textContent='Field duplicated with a new ID; move it to a nonoverlapping position.';};
 q('remove').onclick=()=>{if(canonical||loading)return;fields=fields.filter(f=>f.id!==selected);choose(null);};
 const layout=()=>({version:1,pdfSha256:hash,pages:doc.numPages,fields:fields.map(f=>{const out={id:f.id,type:f.type,name:f.name,role:f.role,page:f.page,x:f.x,y:f.y,width:f.width,height:f.height,required:f.required};for(const k of ['options','inputs','signer','confirm_placement','allow_drawn','allow_script'])if(Object.hasOwn(f,k))out[k]=f[k];return out;})});
 q('export').onclick=()=>{const blob=new Blob([JSON.stringify(layout(),null,2)],{type:'application/json'}),url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download='sparksprint-pdf-layout.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);};
 function validate(data,sha,pages){
  if(data.version!==1||data.pdfSha256!==sha||data.pages!==pages||!Array.isArray(data.fields)||data.fields.length>200)return null;
  const ids=new Set();const next=[];
  for(const f of data.fields){if(!f||typeof f.id!=='string'||!/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/.test(f.id)||ids.has(f.id)||!types.includes(f.type)||!roles.includes(f.role)||!allowedRoles(f.type).includes(f.role)||typeof f.name!=='string'||!f.name.trim()||f.name.length>80||typeof f.required!=='boolean'||!Number.isInteger(f.page)||f.page<1||f.page>pages||!['x','y','width','height'].every(k=>Number.isFinite(f[k])&&f[k]>=0&&f[k]<=1)||f.width<.01||f.height<.01||f.x+f.width>1.000001||f.y+f.height>1.000001)return null;ids.add(f.id);const clean={id:f.id,type:f.type,name:f.name,role:f.role,page:f.page,x:f.x,y:f.y,width:f.width,height:f.height,required:f.required};for(const k of ['options','inputs'])if(Object.hasOwn(f,k)){const validType=k==='options'?['radio','dropdown'].includes(f.type):f.type==='calculated';const v=f[k];if(!validType||!Array.isArray(v)||v.length<2||v.length>(k==='options'?8:5)||new Set(v).size!==v.length||v.some(x=>typeof x!=='string'||(k==='options'?(!/^[ -~]{1,40}$/.test(x)||x.trim()!==x):!/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/.test(x))))return null;clean[k]=v;}if(Object.hasOwn(f,'signer')){if(!['signing-date','signing-time'].includes(f.type)||!['client','agency'].includes(f.signer))return null;clean.signer=f.signer;}if(Object.hasOwn(f,'confirm_placement')){if(!['signature','initials','name'].includes(f.type)||!['client','agency'].includes(f.role)||f.confirm_placement!==true)return null;clean.confirm_placement=true;}if(Object.hasOwn(f,'allow_drawn')){if(!['signature','initials'].includes(f.type)||!['client','agency'].includes(f.role)||f.allow_drawn!==true)return null;clean.allow_drawn=true;}if(Object.hasOwn(f,'allow_script')){if(!['signature','initials'].includes(f.type)||!['client','agency'].includes(f.role)||f.allow_script!==true)return null;clean.allow_script=true;}next.push(clean);}
  return next;
 }
 q('import').onchange=async()=>{if(canonical||loading)return;try{const file=q('import').files[0];if(!doc||!file||file.size>256000)throw Error('Load exact PDF and valid draft first');const next=validate(JSON.parse(await file.text()),hash,doc.numPages);if(!next)throw Error('Layout does not match this PDF or contains invalid fields');fields=next;choose(null);status.textContent='Matching draft layout loaded.';}catch(e){status.textContent=String(e.message||e);}};
 if(storageReady){
  for(const k of ['business','consent','reopen','prefill-confirm','normalize-confirm'])q(k).addEventListener('change',buttons);
  const syncBusinessPicker=()=>{q('business-picker').value=[...q('business-picker').options].some(o=>o.value===q('business').value)?q('business').value:'';};
  q('business-picker').onchange=()=>{q('business').value=q('business-picker').value;buttons();};
  q('business').addEventListener('change',syncBusinessPicker);

  async function request(action,nonce,entries){
   const form=new FormData();form.set('action','ss_contract_pdf_'+action);form.set('_wpnonce',nonce);for(const [k,v] of Object.entries(entries)){if(Array.isArray(v)){v.forEach((blob,i)=>form.append(k+'[]',blob,'page-'+(i+1)+'.jpg'));}else form.set(k,v);}
   const res=await fetch(storage.dataset.cdEndpoint,{method:'POST',body:form,credentials:'same-origin',cache:'no-store',redirect:'error'});
   let json;try{json=await res.json();}catch(e){throw Error('Private draft '+action+' (HTTP '+res.status+') did not return JSON. Check the session and upload size.');}
   if(!res.ok||!json.success)throw Error('Private draft '+action+' (HTTP '+res.status+'): '+(json.data?.message||'Request failed.'));
   return json.data;
  }
  function addRevision(id,caption){revision=id;q('reopen').add(new Option('#'+revision+' · '+caption,String(revision)),1);q('reopen').value=String(revision);}
  q('save').onclick=async()=>{if(q('save').disabled)return;const sentLayout=JSON.stringify(layout()),sentBusiness=q('business').value;loading=true;buttons();try{status.textContent='Saving encrypted private draft…';const response=await request('save',storage.dataset.cdSaveNonce,{pdf:sourceFile,business:sentBusiness,parent:String(revision),confirm:'1',layout:sentLayout});addRevision(response.id,'newly saved');savedLayout=sentLayout;savedBusiness=sentBusiness;savedPrefill=null;q('consent').checked=false;status.textContent=response.message;}catch(e){status.textContent=String(e.message||e);}finally{loading=false;buttons();}};
  q('saveprefill').onclick=async()=>{
   if(q('saveprefill').disabled)return;const values=Object.create(null);
   for(const input of q('prefill-fields').querySelectorAll('[data-cd-prefill-id]')){
    if(input.value===''){if(input.required){status.textContent='Complete all required prefill fields.';return;}continue;}
    values[input.dataset.cdPrefillId]=input.dataset.cdPrefillType==='checkbox'?input.value==='true':input.value;
   }
   loading=true;buttons();try{status.textContent='Validating owner prefill…';const response=await request('prefill',storage.dataset.cdPrefillNonce,{draft:String(revision),confirm:'1',values:JSON.stringify(values)});
    addRevision(response.id,'validated prefill');savedPrefill=values;q('prefill-confirm').checked=false;status.textContent=response.message;
   }catch(e){status.textContent=String(e.message||e);}finally{loading=false;buttons();}
  };
  
  async function openRevision(id){
   const response=await request('load',storage.dataset.cdLoadNonce,{draft:id});
   const bytes=Uint8Array.from(atob(response.source),c=>c.charCodeAt(0)),file=new File([bytes],'private-draft.pdf',{type:'application/pdf'}),opened=await openPdf(file);
   let nextCanonical=null;
   if(response.variant==='raster_derivative'){
    try{
     nextCanonical=response.normalization;if(nextCanonical){nextCanonical.layout_sha256=response.layout_sha256;nextCanonical.test_signing=response.test_signing;}
     if(!nextCanonical||nextCanonical.state!=='review_required'||!Array.isArray(nextCanonical.geometry)||nextCanonical.geometry.length!==opened.candidate.numPages)throw Error('Canonical geometry unavailable');
     for(let i=0;i<nextCanonical.geometry.length;i++){const g=nextCanonical.geometry[i],p=await opened.candidate.getPage(i+1),v=p.getViewport({scale:1});if(v.width!==g.width_pt_x2/2||v.height!==g.height_pt_x2/2)throw Error('Canonical page geometry mismatch');}
    }catch(e){await opened.candidate.destroy();throw e;}
   }else if(response.variant!=='source'){await opened.candidate.destroy();throw Error('Unknown private draft type');}
   await adopt(file,opened,response.layout);canonical=nextCanonical;revision=response.id;savedLayout=JSON.stringify(layout());savedBusiness=String(response.business);savedPrefill=response.prefill;q('business').value=response.business;syncBusinessPicker();q('consent').checked=false;q('file').value='';q('normalize-confirm').checked=false;const review=q('test-issue')?.querySelector('[name=review]');if(review)review.checked=false;choose(null);
   status.textContent=canonical?'Exact canonical derivative previewed. Review required; not issued or signed.':'Matching encrypted private draft reopened.';
  }
  async function renderedPages(sourceDoc){
   if(!sourceDoc||sourceDoc.numPages<1||sourceDoc.numPages>12)throw Error('Raster conversion supports 1 to 12 pages');
   const pages=[];let pixels=0,bytes=0;const budget=Math.min(3000000,Math.floor(18000000/sourceDoc.numPages))*.99;
   for(let i=1;i<=sourceDoc.numPages;i++){
    status.textContent='Rendering page '+i+' of '+sourceDoc.numPages+' locally…';
    const p=await sourceDoc.getPage(i),base=p.getViewport({scale:1});
    if(!Number.isFinite(base.width)||!Number.isFinite(base.height)||base.width<=0||base.height<=0)throw Error('Unsupported page geometry');
    const scale=Math.min(2,1799/base.width,1799/base.height,Math.sqrt(budget/(base.width*base.height))),v=p.getViewport({scale});
    const temp=document.createElement('canvas');temp.width=Math.ceil(v.width);temp.height=Math.ceil(v.height);
    if(temp.width<72||temp.height<72||temp.width>1800||temp.height>1800||temp.width*temp.height>3000000||(pixels+=temp.width*temp.height)>18000000)throw Error('Page dimensions exceed raster limits');
    const ctx=temp.getContext('2d',{alpha:false});ctx.fillStyle='#ffffff';ctx.fillRect(0,0,temp.width,temp.height);
    try{await p.render({canvasContext:ctx,viewport:v,background:'#ffffff'}).promise;const blob=await new Promise(resolve=>temp.toBlob(resolve,'image/jpeg',.80));
     if(!blob||blob.type!=='image/jpeg'||(bytes+=blob.size)>5*1024*1024)throw Error('Rendered pages exceed 5 MiB');
     pages.push(blob);
    }finally{temp.width=temp.height=0;}
   }
   return pages;
  }
  q('normalize').onclick=async()=>{
   if(q('normalize').disabled)return;
   const sourceRevision=revision,sourceHash=hash,sourceLayout=savedLayout,business=savedBusiness;
   let stage='stored source verification',sourceDoc=null;loading=true;buttons();
   try{
    status.textContent='Verifying exact saved source revision…';
    const stored=await request('load',storage.dataset.cdLoadNonce,{draft:String(sourceRevision)});
    if(stored.id!==sourceRevision||stored.variant!=='source'||String(stored.business)!==business||stored.layout?.pdfSha256!==sourceHash)throw Error('Saved source identity does not match this revision');
    const bytes=Uint8Array.from(atob(stored.source),c=>c.charCodeAt(0)),file=new File([bytes],'normalization-source.pdf',{type:'application/pdf'}),opened=await openPdf(file);
    sourceDoc=opened.candidate;const validated=validate(stored.layout,opened.newHash,sourceDoc.numPages);
    if(opened.newHash!==sourceHash||!validated||JSON.stringify({version:1,pdfSha256:opened.newHash,pages:sourceDoc.numPages,fields:validated})!==sourceLayout)throw Error('Saved source or layout differs from the reviewed revision');
    stage='local raster rendering';const pages=await renderedPages(sourceDoc);
    await sourceDoc.destroy();sourceDoc=null;
    stage='server canonical storage';status.textContent='Creating private canonical derivative…';
    const response=await request('normalize',storage.dataset.cdNormalizeNonce,{draft:String(sourceRevision),confirm:'1',pages});
    q('reopen').add(new Option('#'+response.id+' · raster derivative, review required',String(response.id)),1);q('reopen').value=String(response.id);
    stage='canonical readback and preview';await openRevision(String(response.id));
   }catch(e){status.textContent='Normalization failed at '+stage+': '+String(e.message||e);}
   finally{if(sourceDoc)await sourceDoc.destroy().catch(()=>{});loading=false;draw();}
  };
  q('download-canonical').onclick=()=>{if(!canonical||!sourceFile||loading)return;const url=URL.createObjectURL(sourceFile),a=document.createElement('a');a.href=url;a.download='sparksprint-canonical-raster-'+revision+'-review-required.pdf';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);};
  q('load').onclick=async()=>{if(q('load').disabled)return;loading=true;q('consent').checked=false;buttons();try{status.textContent='Opening private draft…';await openRevision(q('reopen').value);}catch(e){status.textContent=String(e.message||e);}finally{loading=false;draw();}};

 }
 buttons();
}
document.addEventListener('DOMContentLoaded',init);document.addEventListener('ss-portal-content-ready',init);if(document.readyState!=='loading')init();
})();

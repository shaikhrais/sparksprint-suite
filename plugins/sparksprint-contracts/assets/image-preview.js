(function(){
'use strict';
const LIMIT=262144;
async function bytes(response){
 if(!response.ok||!/^image\/png(?:;|$)/i.test(response.headers.get('content-type')||'')||!response.body)throw Error('Exact preview unavailable.');
 const reader=response.body.getReader(),parts=[];let n=0;
 try{while(true){const {done,value}=await reader.read();if(done)break;if(!value||(n+=value.byteLength)>LIMIT)throw Error('Preview exceeds bound.');parts.push(value);}}
 catch(e){await reader.cancel().catch(()=>{});throw e;}finally{reader.releaseLock();}
 const out=new Uint8Array(n);let offset=0;for(const part of parts){out.set(part,offset);offset+=part.byteLength;}
 if(n<32||out[0]!==137||out[1]!==80||out[2]!==78||out[3]!==71)throw Error('Preview format mismatch.');return out;
}
function init(){
 for(const section of document.querySelectorAll('[data-ss-decorative-review]')){
  if(section.dataset.alphaPreviewReady)continue;section.dataset.alphaPreviewReady='1';
  const source=section.querySelector('[data-ss-image-preview]'),load=section.querySelector('[data-ss-image-viewer-load]'),status=section.querySelector('[data-ss-image-viewer-status]'),viewer=section.querySelector('[data-ss-image-viewer]'),canvas=section.querySelector('[data-ss-image-viewer-canvas]');
  if(!source||!load||!status||!viewer||!canvas)continue;
  load.addEventListener('click',async()=>{
   load.disabled=true;status.textContent='Verifying exact preview…';
   try{
    const endpoint=source.getAttribute('action'),method=source.getAttribute('method'),data=new FormData(source),expected=data.get('preview_sha256');
    if(!endpoint||method?.toLowerCase()!=='post'||data.get('action')!=='ss_pdf_image_preview'||!data.get('_wpnonce')||!/^\d+$/.test(String(data.get('execution')||''))||typeof expected!=='string'||!(/^[a-f0-9]{64}$/).test(expected)||!crypto.subtle)throw Error('Preview binding unavailable.');
    const url=new URL(endpoint,location.href);if(url.origin!==location.origin)throw Error('Preview endpoint mismatch.');
    const response=await fetch(url,{method:'POST',body:data,credentials:'same-origin',redirect:'error',cache:'no-store'}),png=await bytes(response);
    const hash=[...new Uint8Array(await crypto.subtle.digest('SHA-256',png))].map(x=>x.toString(16).padStart(2,'0')).join('');
    if(hash!==expected)throw Error('Preview SHA-256 mismatch.');
    const bitmap=await createImageBitmap(new Blob([png],{type:'image/png'}));
    try{
      if(bitmap.width<220||bitmap.height<80||bitmap.width>1800||bitmap.height>1800||bitmap.width*bitmap.height>3000000)throw Error('Preview geometry exceeds bound.');
      canvas.width=bitmap.width;canvas.height=bitmap.height;canvas.getContext('2d').drawImage(bitmap,0,0);viewer.hidden=false;
    }finally{bitmap.close();}
    status.textContent='Exact labelled preview SHA-256 verified. Checkerboard shows transparent pixels; only the approved image pixels and label will be composited.';
   }catch(e){
    viewer.hidden=true;canvas.width=canvas.height=0;status.textContent='Preview verification failed. Reload and review the exact preview before approval. '+String(e.message||e);
    const article=section.closest('article'),approval=article?.querySelector('input[name="image_approved"]');if(approval){approval.checked=false;approval.disabled=true;}
   }
  });
 }
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();

/* Staff-only mailbox presentation. Provider data stays text, no external images or markup. */
(function(){
'use strict';
const el=(tag,text,cls)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=String(text);if(cls)n.className=cls;return n;};
function init(root){
 if(root.dataset.mailEnhanced||typeof HTMLDialogElement==='undefined')return;
 const app=root.querySelector('.ss-mail-app'),native=root.querySelector('.ss-mail-native'),list=root.querySelector('.ss-mail-list'),status=root.querySelector('.ss-mail-status'),reader=root.querySelector('.ss-mail-reader');
 const source=root.querySelector('.ss-mail-compose-source'),compose=root.querySelector('[data-ss-mail-compose]'),form=compose?.querySelector('form'),composeButton=root.querySelector('[data-mail-compose]');
 if(!app||!native||!reader||typeof reader.showModal!=='function')return;
 root.dataset.mailEnhanced='1';app.hidden=false;native.hidden=true;
 let folder='inbox',sequence=0,controller=null,selected=null,composer=null;
 if(form&&source){
  composer=el('dialog',undefined,'ss-mail-composer');composer.setAttribute('aria-label','Compose mail');
  const head=el('header'),title=el('h3','Compose'), close=el('button','×');
  close.type='button';close.setAttribute('aria-label','Close compose');close.onclick=()=>composer.close();head.append(title,close);composer.append(head,compose);root.append(composer);
  compose.open=true;compose.querySelector('summary').hidden=true;
 }else composeButton.disabled=true;
 // A saved preview is a separate confirmation, never an automatic send.
 const confirmation=source?.querySelector('input[name=token]')?.closest('section');
 if(confirmation){const box=el('dialog',undefined,'ss-mail-composer');box.setAttribute('aria-label','Confirm mail');const header=el('header'),heading=el('h3','Review message'),close=el('button','×');close.type='button';close.setAttribute('aria-label','Close preview');close.onclick=()=>box.close();header.append(heading,close);box.append(header,confirmation);root.append(box);box.showModal();const review=el('button','Review pending');review.type='button';review.onclick=()=>box.showModal();root.querySelector('.ss-mail-actions').append(review);}
 function clearSource(){for(const field of ['source_kind','source_folder','source_uid','source_hash'])if(form?.elements[field])form.elements[field].value='';}
 function openCompose(kind=''){
  if(!composer||!form)return;
  const dirty=Array.from(['to','subject','body','reference']).some(k=>form.elements[k]?.value);
  if(dirty&&!window.confirm('Replace this unsent draft?'))return;
  form.reset();clearSource();
  composer.querySelector('h3').textContent=kind==='reply'?'Reply':kind==='forward'?'Forward text':'Compose';
  if(kind&&selected){
   if(!selected.source_hash)return;
   const subject=selected.subject||'(No subject)';
   form.elements.subject.value=(kind==='reply'?'Re: ':'Fwd: ')+subject.replace(/^(?:re|fwd):\s*/i,'').slice(0,240);
   if(kind==='reply')form.elements.to.value=selected.sender||'';
   else form.elements.body.value=('\n\n--- Forwarded message (text only) ---\nFrom: '+(selected.from||'')+'\nDate: '+(selected.date||'')+'\nSubject: '+subject+'\n\n'+(selected.body||'')).slice(0,64000);
   form.elements.source_kind.value=kind;form.elements.source_folder.value=folder;form.elements.source_uid.value=String(selected.uid);form.elements.source_hash.value=selected.source_hash;
  }
  if(reader.open)reader.close();
  composer.showModal();(kind==='reply'?form.elements.body:form.elements.to)?.focus();
 }
 composeButton.addEventListener('click',()=>openCompose());
 root.querySelector('[data-mail-close]').addEventListener('click',()=>reader.close());
 root.querySelector('[data-mail-reply]').addEventListener('click',()=>openCompose('reply'));
 root.querySelector('[data-mail-forward]').addEventListener('click',()=>openCompose('forward'));
 root.querySelector('[data-mail-tasks]').addEventListener('click',()=>{reader.close();document.querySelector('[data-mail-open-tasks]')?.click();});
 async function request(uid){
  const current=++sequence;controller?.abort();controller=new AbortController();
  status.textContent=uid?'Opening message…':'Loading '+(folder==='inbox'?'Inbox':'Sent')+'…';list.setAttribute('aria-busy','true');
  try{
   const endpoint=new URL(root.dataset.endpoint,location.href);
   if(endpoint.origin!==location.origin)throw Error('Invalid endpoint');
   const body=new URLSearchParams({action:'ss_mail_workspace_read',nonce:root.dataset.nonce,mailbox:root.dataset.mailbox,folder,uid:uid?String(uid):''});
   const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',body,signal:controller.signal});
   const result=await response.json();if(current!==sequence)return;
   if(!response.ok||!result.success)throw Error('Mailbox unavailable');
   if(uid){
    selected=result.data;if(!selected||String(selected.uid)!==String(uid))throw Error('Message unavailable');
    reader.querySelector('h3').textContent=selected.subject||'(No subject)';
    const meta=reader.querySelector('.ss-mail-meta');meta.replaceChildren(el('p','From: '+(selected.from||'')),el('p','To: '+(selected.to||'')),el('p',selected.date||''));
    reader.querySelector('.ss-mail-body').textContent=selected.body||'No plain-text preview available.';
    root.querySelector('[data-mail-reply]').disabled=!form||!selected.source_hash||!selected.sender||folder!=='inbox';
    root.querySelector('[data-mail-forward]').disabled=!form||!selected.source_hash;
    reader.showModal();status.textContent='';return;
   }
   if(!Array.isArray(result.data))throw Error('Invalid list');
   list.replaceChildren();selected=null;
   if(!result.data.length)list.append(el('p','No messages in this folder.','ss-mail-empty'));
   for(const item of result.data){
    if(!Number.isInteger(item.uid)||item.uid<1)continue;
    const button=el('button',undefined,'ss-mail-message'+(item.unseen===true?' ss-mail-unread':''));button.type='button';
    const name=folder==='sent'?(item.to||'Recipient'):(item.from||'Sender');
    button.append(el('span',name,'ss-mail-from'),el('span',item.subject||'(No subject)','ss-mail-subject'),el('time',item.date||'','ss-mail-date'));
    button.addEventListener('click',()=>request(item.uid));list.append(button);
   }
   status.textContent=result.data.length?'Latest '+result.data.length+' messages':'';
  }catch(error){if(error.name==='AbortError'||current!==sequence)return;status.textContent='Mailbox unavailable. Try Refresh.';}
  finally{if(current===sequence)list.removeAttribute('aria-busy');}
 }
 const tabs=Array.from(root.querySelectorAll('[data-folder]'));
 function switchFolder(next){folder=next;selected=null;if(reader.open)reader.close();tabs.forEach(t=>{t.setAttribute('aria-selected',String(t.dataset.folder===folder));t.tabIndex=t.dataset.folder===folder?0:-1;});list.replaceChildren();if(root.dataset.ready==='1')request(0);else status.textContent='Mailbox connection unavailable.';}
 for(const tab of tabs){tab.addEventListener('click',()=>switchFolder(tab.dataset.folder));tab.addEventListener('keydown',e=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(e.key))return;e.preventDefault();const next=e.key==='Home'?tabs[0]:e.key==='End'?tabs.at(-1):tabs[(tabs.indexOf(tab)+1)%tabs.length];next.focus();switchFolder(next.dataset.folder);});}
 root.querySelector('[data-mail-refresh]').addEventListener('click',()=>{if(root.dataset.ready==='1')request(0);});
 switchFolder('inbox');
}
document.querySelectorAll('[data-ss-mail-account]').forEach(init);
const workspace=document.querySelector('.ss-mail-workspace'),tasks=document.querySelector('#ss-mail-followups')?.closest('section');
if(workspace&&tasks&&workspace!==tasks){const accounts=[...workspace.querySelectorAll('[data-ss-mail-account]')],link=workspace.querySelector('[data-mail-open-tasks]'),back=workspace.querySelector('[data-mail-back]');if(link&&back){tasks.hidden=true;back.hidden=true;link.addEventListener('click',e=>{e.preventDefault();accounts.forEach(a=>a.hidden=true);tasks.hidden=false;back.hidden=false;link.hidden=true;tasks.scrollIntoView({block:'start'});});back.addEventListener('click',()=>{tasks.hidden=true;accounts.forEach(a=>a.hidden=false);back.hidden=true;link.hidden=false;workspace.scrollIntoView({block:'start'});});}}
})();

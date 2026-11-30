(function(){
'use strict';
// Progressive enhancement for the three owner portal workspaces only.
// Native POSTs, role previews, login, external and wp-admin links are unchanged.
const shell=document.querySelector('.ss-portal__workspace-layout');
let content=shell?.querySelector('#ss-portal-content');
if(!content?.dataset.ssPartialSession)return;
const initial=new URL(location.href),session=content.dataset.ssPartialSession,pathname=initial.pathname;
const workspaces=['overview','founder','components'],baseKeys=['ss_portal','ss_workspace'];
const forbiddenKey=/(?:token|nonce|password|passcode|login|logout|checkout|signature|signing|payment|credit|card|upload|delete|action|submit|confirm|invite|credential|secret|session|reset|grant|revoke|approve|approval|accept|decline|recipient|email|phone|address)/i;
const readOnlyInputTypes=['hidden','text','search','number','date','month','week','time','datetime-local','range','checkbox','radio','submit','button','reset'];
let sequence=0,controller=null,dirty=false,activeUrl=initial.href;
let activeIndex=history.state?.ssPortalPartial===true&&Number.isInteger(history.state.ssPortalIndex)?history.state.ssPortalIndex:0;
function keysFor(context){
 const keys=new Set(baseKeys);
 for(const key of (context?.dataset.ssPartialGetKeys||'').split(/[\s,]+/)){
  if(/^ss_[a-z][a-z0-9_]{0,47}$/.test(key)&&!forbiddenKey.test(key))keys.add(key);
 }
 return keys;
}
function safeRoute(url){return url.origin===location.origin&&url.pathname===pathname&&!url.username&&!url.password;}
function validQuery(params,keys){
 const seen=new Set();
 for(const [key,value] of params){
  if(!keys.has(key)||seen.has(key)||value.length>256||/[\u0000-\u001f\u007f]/.test(value))return false;
  seen.add(key);
 }
 return true;
}
function destination(url,context=content){
 if(!safeRoute(url)||!validQuery(url.searchParams,keysFor(context)))return null;
 if(url.searchParams.get('ss_portal')!=='admin')return null;
 const page=url.searchParams.has('ss_workspace')?url.searchParams.get('ss_workspace'):'overview';
 return workspaces.includes(page)?page:null;
}
function sameResource(first,second){
 if(first.origin!==second.origin||first.pathname!==second.pathname)return false;
 const a=new URLSearchParams(first.search),b=new URLSearchParams(second.search);a.sort();b.sort();
 return a.toString()===b.toString();
}
// Opt-in GET filters are read-only. Any other control or route stays entirely native.
function filterForm(form,submitter=null){
 if(!form?.hasAttribute('data-ss-partial-get')||!content.contains(form))return null;
 if((form.getAttribute('method')||'').toLowerCase()!=='get'||(form.target&&form.target!=='_self'))return null;
 if(form.enctype&&form.enctype!=='application/x-www-form-urlencoded')return null;
 if(form.hasAttribute('novalidate'))return null;
 const keys=keysFor(content);let action;
 try{action=new URL(form.action||location.href,location.href);}catch(_){return null;}
 if(!safeRoute(action)||!validQuery(action.searchParams,keys))return null;
 // Fail closed for files, passwords, textareas, image submits, unsanctioned field names,
 // controls outside this private content, and any form submission override.
 for(const field of form.elements){
  if(!content.contains(field)||!['INPUT','SELECT','BUTTON','FIELDSET','OUTPUT'].includes(field.tagName))return null;
  if(field.tagName==='INPUT'&&!readOnlyInputTypes.includes(field.type))return null;
  if(field.tagName==='BUTTON'&&!['submit','button','reset'].includes(field.type))return null;
  if(field.name&&!keys.has(field.name))return null;
  if(['formaction','formmethod','formtarget','formenctype','formnovalidate'].some(attr=>field.hasAttribute(attr)))return null;
 }
 if(submitter&&(submitter.form!==form||!content.contains(submitter)||submitter.type!=='submit'))return null;
 return action;
}
function filterUrl(form,submitter){
 const action=filterForm(form,submitter);if(!action)return null;
 let entries;
 try{entries=new FormData(form);if(submitter?.name)entries.append(submitter.name,submitter.value);}catch(_){return null;}
 const params=new URLSearchParams();
 for(const [key,value] of entries){if(typeof value!=='string')return null;params.append(key,value);}
 // HTML GET forms replace (rather than append to) the action's query.
 action.search=params.toString();
 return destination(action)?action:null;
}
// Native action/result, login and other non-allowlisted routes are not enhanced.
if(!destination(initial))return;
// Record the initial route as part of our own same-document history, not a new entry.
try{history.replaceState({...history.state,ssPortalPartial:true,ssPortalIndex:activeIndex},'',activeUrl);}catch(_){return;}
const status=document.createElement('div');status.className='ss-portal__partial-status';status.setAttribute('role','status');status.hidden=true;shell.append(status);
function noticeInput(event){
 const target=event.target;if(!target||!content.contains(target))return;
 const form=target.form||target.closest?.('form');
 if(form&&content.contains(form)&&!filterUrl(form,null))dirty=true;
}
shell.addEventListener('input',noticeInput);shell.addEventListener('change',noticeInput);
function markNav(doc){
 const oldLinks=shell.querySelectorAll('.ss-portal__side-nav a'),newLinks=doc.querySelectorAll('.ss-portal__side-nav a');
 if(oldLinks.length!==newLinks.length)return false;
 for(let i=0;i<oldLinks.length;i++)if(oldLinks[i].textContent!==newLinks[i].textContent||!newLinks[i].hasAttribute('href'))return false;
 oldLinks.forEach((link,i)=>{
  const source=newLinks[i];link.setAttribute('href',source.getAttribute('href'));
  for(const attr of ['aria-current','data-ss-workspace-current']){if(source.hasAttribute(attr))link.setAttribute(attr,source.getAttribute(attr));else link.removeAttribute(attr);}
 });return true;
}
function busy(){return !!content.querySelector('[aria-busy=true], #ss-website-run[disabled]:not([data-checked="0"])');}
function fallback(url,mode){
 // A popstate or refresh already has its target URL in the address bar.
 if(mode==='pop'||mode==='refresh')location.reload();else location.assign(url.href);
}
function restoreAfterCancelledPop(targetIndex){
 if(Number.isInteger(targetIndex)&&activeIndex!==targetIndex){history.go(activeIndex-targetIndex);return;}
 // Unknown history entries are not ours. Restore the visible route and keep its edits.
 history.pushState({ssPortalPartial:true,ssPortalIndex:activeIndex},'',activeUrl);
}
async function navigate(url,mode='push',targetIndex=null){
 const target=destination(url);if(!target){fallback(url,mode);return;}
 const current=++sequence;controller?.abort();controller=null;
 if(dirty||busy()){
  content.removeAttribute('aria-busy');status.hidden=true;
  if(!window.confirm(mode==='refresh'?'Refresh this workspace? Unsaved changes will be lost.':'Leave this workspace? Unsaved changes will be lost.')){
   if(mode==='pop')restoreAfterCancelledPop(targetIndex);
   return;
  }
  fallback(url,mode);return;
 }
 controller=new AbortController();
 const preserve=mode==='refresh',view={x:window.scrollX,y:window.scrollY,focus:content.contains(document.activeElement)?document.activeElement.id:null,wasRefresh:!!document.activeElement?.closest?.('[data-ss-partial-refresh]')};
 status.hidden=false;status.textContent='Loading workspace…';content.setAttribute('aria-busy','true');
 try{
  const response=await fetch(url.href,{method:'GET',credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{Accept:'text/html'}});
  if(current!==sequence)return;
  const responseUrl=new URL(response.url);
  if(!response.ok||!sameResource(responseUrl,url)||destination(responseUrl)!==target)throw Error('Invalid workspace response');
  const doc=new DOMParser().parseFromString(await response.text(),'text/html');
  if(current!==sequence)return;
  const replacement=doc.querySelector('#ss-portal-content');
  if(!replacement||replacement.dataset.ssPartialSession!==session||replacement.dataset.ssPartialWorkspace!==target||destination(responseUrl,replacement)!==target||!replacement.querySelector('.ss-app-title'))throw Error('Workspace identity changed');
  // Recheck the dirty/busy guard after the fetch as a user may edit while it is loading.
  if(dirty||busy()){
   if(!window.confirm(mode==='refresh'?'Refresh this workspace? Unsaved changes will be lost.':'Leave this workspace? Unsaved changes will be lost.')){
    if(mode==='pop')restoreAfterCancelledPop(targetIndex);return;
   }
   fallback(url,mode);return;
  }
  // Scripts never execute from the fetched markup. Existing module scripts rehydrate scoped controls.
  replacement.querySelectorAll('script').forEach(script=>script.remove());
  const next=document.importNode(replacement,true);
  if(!markNav(doc))throw Error('Workspace navigation changed');
  content.replaceWith(next);content=next;dirty=false;
  if(mode==='push'&&url.href!==activeUrl){activeIndex++;history.pushState({ssPortalPartial:true,ssPortalIndex:activeIndex},'',url.href);}
  else if(mode==='pop'&&Number.isInteger(targetIndex))activeIndex=targetIndex;
  activeUrl=url.href;document.title=doc.title||document.title;
  document.dispatchEvent(new Event('ss-portal-content-ready'));
  if(preserve){
   const focused=(view.focus&&document.getElementById(view.focus))||(view.wasRefresh&&content.querySelector('[data-ss-partial-refresh]'))||content;
   if(content.contains(focused)||focused===content)focused.focus?.({preventScroll:true});
   window.scrollTo(view.x,view.y);
  }else if(url.hash){let id;try{id=decodeURIComponent(url.hash.slice(1));}catch(_){id=url.hash.slice(1);}const anchor=document.getElementById(id);if(anchor&&content.contains(anchor)){anchor.scrollIntoView();anchor.focus?.({preventScroll:true});}else content.focus();}
  else{window.scrollTo(0,0);content.focus({preventScroll:true});}
  status.textContent='Workspace loaded.';
 }catch(error){
  if(error.name==='AbortError'||current!==sequence)return;
  // Ordinary native navigation is the only fallback, preserving login and server security.
  // A failed or identity-mismatched response must not silently discard an edit begun meanwhile.
  if((dirty||busy())&&!window.confirm(mode==='refresh'?'Refresh this workspace? Unsaved changes will be lost.':'Leave this workspace? Unsaved changes will be lost.')){
   if(mode==='pop')restoreAfterCancelledPop(targetIndex);return;
  }
  fallback(url,mode);
 }finally{if(current===sequence){content.removeAttribute('aria-busy');status.hidden=true;}}
}
shell.addEventListener('submit',event=>{
 if(event.defaultPrevented)return;
 const url=filterUrl(event.target,event.submitter||null);if(!url)return;
 event.preventDefault();navigate(url,url.href===activeUrl?'refresh':'push');
});
shell.addEventListener('click',event=>{
 if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
 const control=event.target.closest('[data-ss-partial-refresh]');
 if(control&&content.contains(control)){
  const current=new URL(location.href);
  if(!destination(current)||!sameResource(current,new URL(activeUrl)))return;
  activeUrl=current.href;
  const button=control.tagName==='BUTTON'&&control.type==='button'&&!control.disabled;
  let link=false;
  if(control.tagName==='A'&&control.hasAttribute('href')&&!control.target&&!control.hasAttribute('download')){
   try{const url=new URL(control.href,location.href);link=!!destination(url)&&sameResource(url,current);}catch(_){}
  }
  if(button||link){event.preventDefault();navigate(current,'refresh');return;}
 }
 const link=event.target.closest('a[href]');if(!link||link.target||link.hasAttribute('download')||link.getAttribute('href').startsWith('#'))return;
 let url;try{url=new URL(link.href,location.href);}catch(_){return;}
 const target=destination(url);if(!target||url.href===location.href)return;
 if(target===content.dataset.ssPartialWorkspace&&url.hash&&sameResource(url,new URL(activeUrl)))return;
 event.preventDefault();navigate(url);
});
function updateFragment(url,index){
 activeUrl=url.href;
 if(Number.isInteger(index)){activeIndex=index;return;}
 // New native fragment entries need an index so cancelling a later Back restores that entry.
 activeIndex++;try{history.replaceState({...history.state,ssPortalPartial:true,ssPortalIndex:activeIndex},'',activeUrl);}catch(_){}
}
window.addEventListener('popstate',event=>{
 if(location.href===activeUrl)return;
 const url=new URL(location.href),index=event.state?.ssPortalPartial===true?event.state.ssPortalIndex:null;
 // Native fragment navigation does not replace content and must not discard local edits.
 if(destination(url)&&sameResource(url,new URL(activeUrl))){updateFragment(url,index);return;}
 if(destination(url))navigate(url,'pop',index);
 else if(dirty||busy()){
  if(window.confirm('Leave this workspace? Unsaved changes will be lost.'))location.reload();else restoreAfterCancelledPop(index);
 }else location.reload();
});
window.addEventListener('hashchange',()=>{const url=new URL(location.href);if(url.href!==activeUrl&&destination(url)&&sameResource(url,new URL(activeUrl)))updateFragment(url,history.state?.ssPortalPartial===true?history.state.ssPortalIndex:null);});
})();

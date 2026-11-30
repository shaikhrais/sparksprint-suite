(function(){
'use strict';
// Progressive enhancement for the three owner portal workspaces only.
// Native POSTs, role previews, login, external and wp-admin links are unchanged.
const shell=document.querySelector('.ss-portal__workspace-layout');
let content=shell?.querySelector('#ss-portal-content');
if(!content?.dataset.ssPartialSession)return;
const initial=new URL(location.href), session=content.dataset.ssPartialSession, pathname=initial.pathname;
let sequence=0,controller=null,dirty=false,activeUrl=initial.href;
function destination(url){
 if(url.origin!==location.origin||url.pathname!==pathname)return null;
 if(url.searchParams.get('ss_portal')!=='admin')return null;
 if([...url.searchParams.keys()].some(key=>!['ss_portal','ss_workspace'].includes(key)))return null;
 if(url.searchParams.getAll('ss_portal').length!==1||url.searchParams.getAll('ss_workspace').length>1)return null;
 const page=url.searchParams.get('ss_workspace')||'overview';
 return ['overview','founder','components'].includes(page)?page:null;
}
const status=document.createElement('div');status.className='ss-portal__partial-status';status.setAttribute('role','status');status.hidden=true;shell.append(status);
shell.addEventListener('input',event=>{if(content.contains(event.target)&&event.target.closest('form'))dirty=true;});
function markNav(doc){
 const oldLinks=shell.querySelectorAll('.ss-portal__side-nav a'),newLinks=doc.querySelectorAll('.ss-portal__side-nav a');
 if(oldLinks.length!==newLinks.length)return false;
 for(let i=0;i<oldLinks.length;i++)if(oldLinks[i].textContent!==newLinks[i].textContent)return false;
 oldLinks.forEach((link,i)=>{
  const source=newLinks[i];link.setAttribute('href',source.getAttribute('href'));
  for(const attr of ['aria-current','data-ss-workspace-current']){if(source.hasAttribute(attr))link.setAttribute(attr,source.getAttribute(attr));else link.removeAttribute(attr);}
 });return true;
}
function busy(){return !!content.querySelector('[aria-busy=true], #ss-website-run[disabled]:not([data-checked="0"])');}
async function navigate(url,pop=false){
 const target=destination(url);if(!target){location.assign(url.href);return;}
 if(dirty||busy()){if(!pop&&!window.confirm('Leave this workspace? Unsaved changes will be lost.'))return;location.assign(url.href);return;}
 const current=++sequence;controller?.abort();controller=new AbortController();
 status.hidden=false;status.textContent='Loading workspace…';content.setAttribute('aria-busy','true');
 try{
  const response=await fetch(url.href,{method:'GET',credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{Accept:'text/html'}});
  if(current!==sequence)return;
  if(!response.ok||new URL(response.url).origin!==location.origin||destination(new URL(response.url))!==target)throw Error('Invalid workspace response');
  const doc=new DOMParser().parseFromString(await response.text(),'text/html');
  if(current!==sequence)return;
  const replacement=doc.querySelector('#ss-portal-content');
  if(!replacement||replacement.dataset.ssPartialSession!==session||replacement.dataset.ssPartialWorkspace!==target||!replacement.querySelector('.ss-app-title')||!markNav(doc))throw Error('Workspace identity changed');
  // Scripts never execute from the fetched markup. Existing module scripts rehydrate scoped controls.
  replacement.querySelectorAll('script').forEach(script=>script.remove());
  const next=document.importNode(replacement,true);
  content.replaceWith(next);content=next;dirty=false;
  if(!pop)history.pushState({ssPortalPartial:true},'',url.href);
  activeUrl=url.href;document.title=doc.title||document.title;
  document.dispatchEvent(new Event('ss-portal-content-ready'));
  if(url.hash){const anchor=document.getElementById(url.hash.slice(1));if(anchor&&content.contains(anchor)){anchor.scrollIntoView();anchor.focus?.({preventScroll:true});}else content.focus();}
  else{window.scrollTo(0,0);content.focus({preventScroll:true});}
  status.textContent='Workspace loaded.';
 }catch(error){
  if(error.name==='AbortError'||current!==sequence)return;
  // Ordinary native navigation is the only fallback, preserving login and server security.
  location.assign(url.href);
 }finally{if(current===sequence){content.removeAttribute('aria-busy');status.hidden=true;}}
}
shell.addEventListener('click',event=>{
 if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
 const link=event.target.closest('a[href]');if(!link||link.target||link.hasAttribute('download')||link.getAttribute('href').startsWith('#'))return;
 let url;try{url=new URL(link.href,location.href);}catch(_){return;}
 const target=destination(url);if(!target||url.href===location.href)return;
 if(target===content.dataset.ssPartialWorkspace&&url.hash)return;
 event.preventDefault();navigate(url);
});
window.addEventListener('popstate',()=>{if(location.href===activeUrl)return;const url=new URL(location.href);if(destination(url))navigate(url,true);else location.reload();});
})();

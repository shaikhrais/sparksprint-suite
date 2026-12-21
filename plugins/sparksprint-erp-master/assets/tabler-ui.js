(function(){
'use strict';
// Apply Tabler class vocabulary to existing authorized server-rendered UI; never change data or requests.
let observed=null, observer=null;
function enhance() {
 const root=document.querySelector('.ss-portal-app .ss-portal')||document.querySelector('body.ss-backend-ui #wpbody-content');
 if(!root)return;
 root.classList.add('ss-tabler-scope');
 // Record filters and other first-party widgets may insert controls after DOMContentLoaded.
 // Observe child inserts only, not class changes, so applying classes cannot loop.
 if(observed!==root){
  observer?.disconnect();observed=root;
  observer=new MutationObserver(records=>{
   if(records.some(record=>[...record.addedNodes].some(node=>node.nodeType===1&&(node.matches('input,select,textarea,form')||node.querySelector('input,select,textarea,form')))))enhance();
  });
  observer.observe(root,{childList:true,subtree:true});
 }

 const map=[
 ['.ss-portal__card,.ss-portal__workflow-card,.ssrd-card,.ssrd-kpi,.ssui-panel,.ss-backend-group','.card'],
 ['.ssui-btn:not(.ssui-btn--secondary):not(.ssui-btn--ghost),.ss-portal__hero-primary,.ssrd-button','.btn.btn-primary'],
 ['.ssui-btn--secondary,.ss-portal__button--outline','.btn.btn-outline-secondary'],
 ['.ssui-btn--ghost,.ssui-icon-button','.btn.btn-ghost-secondary'],
 ['.ssui-badge,.ssrd-badge','.badge'],
 ['.ss-portal__side-nav a','.nav-link'],
 ['.ssui-user-mark','.avatar'],
 ['.ss-portal__workspace-content input[type=text],.ss-portal__workspace-content input[type=search],.ss-portal__workspace-content input[type=email],.ss-portal__workspace-content input[type=date],.ss-portal__workspace-content input[type=number],.ss-portal__workspace-content textarea','.form-control'],
 ['.ss-portal__workspace-content select','.form-select'],
 ['.ssrd-table,.ssui-table table,.ss-backend-group table,table.wp-list-table','.table.table-vcenter'],
 ['.ssui-alert','.alert']
 ];
 // Only independent, multi-field forms with simple direct label wrappers.
 // Never restyle table-row controls, search forms, WP editors or compound widgets.
 const scope=root.matches('#wpbody-content')?root.querySelector('.wrap'):root.querySelector('.ss-portal__workspace-content');
 // Native HTML defaults input without type to text; cover it explicitly.
 // Keep editor internals and non-text controls untouched; preserve every field's identity.
 const textControls='input:not([type]),input[type=text],input[type=search],input[type=email],input[type=url],input[type=tel],input[type=number],input[type=password],input[type=date],input[type=time],input[type=datetime-local],input[type=month],input[type=week],textarea,select';
 if(scope)scope.querySelectorAll(textControls).forEach(control=>{
  if(control.closest('.wp-editor-wrap,.block-editor,.mce-container,.quicktags-toolbar,[contenteditable=true],.select2-container')||control.matches('.select2-hidden-accessible'))return;
  control.classList.add('ss-tabler-field',control.matches('select')?'form-select':'form-control');
 });
 if(scope)scope.querySelectorAll('form').forEach(form=>{
  if(form.closest('table,.wp-list-table,.postbox,.ssui-table')||form.id==='post'||form.querySelector('table,iframe,[contenteditable=true],fieldset'))return;
  const fields=[...form.children].filter(el=>{
   if(!el.matches('p,label,div'))return false;
   const label=el.matches('label')?el:el.querySelector(':scope > label');
   if(!label)return false;
   const controls=el.querySelectorAll('input:not([type=hidden]),select,textarea');
   return controls.length===1&&controls[0].matches('input:not([type=checkbox]):not([type=radio]):not([type=submit]):not([type=button]):not([type=file]),select,textarea');
  });
  if(fields.length<3)return;
  form.classList.add('ss-inner-form');
  for(const field of fields){
   field.classList.add('ss-inner-field');
   if(field.querySelector('textarea,select[multiple]'))field.classList.add('ss-inner-wide');
   const control=field.querySelector('input:not([type=hidden]),select,textarea');
   control.classList.add(control.matches('select')?'form-select':'form-control');
  }
 });
 for(const [selector,classes] of map)root.querySelectorAll(selector).forEach(node=>node.classList.add(...classes.slice(1).split('.')));
}
document.addEventListener('DOMContentLoaded',enhance);
document.addEventListener('ss-portal-content-ready',enhance);
if(document.readyState!=='loading')enhance();
})();

/* Shared transition manager: presentation only; navigation and form submission stay authoritative. */
(function(){
'use strict';
const selector='#ss-portal-content,body.ss-backend-ui #wpbody-content';
let root=null, observer=null, timer=0, indicator=null, animation=null;
const reduced=window.matchMedia('(prefers-reduced-motion: reduce)');
function hide(){
 clearTimeout(timer);timer=0;
 if(indicator){indicator.remove();indicator=null;}
}
function sync(){
 if(!root?.isConnected||root.getAttribute('aria-busy')!=='true'){hide();return;}
 if(timer||indicator)return;
 timer=setTimeout(()=>{
  timer=0;
  if(!root?.isConnected||root.getAttribute('aria-busy')!=='true')return;
  indicator=document.createElement('div');
  indicator.className='ss-transition-indicator';indicator.setAttribute('aria-hidden','true');
  for(let i=0;i<3;i++){const line=document.createElement('span');indicator.append(line);}
  document.body.append(indicator);
 },120);
}
function bind(reveal=false){
 const next=document.querySelector(selector);
 if(root!==next){
  observer?.disconnect();hide();animation?.cancel();root=next;
  if(!root)return;
  observer=new MutationObserver(sync);
  observer.observe(root,{attributes:true,attributeFilter:['aria-busy']});
 }
 sync();
 if(reveal&&root&&!reduced.matches&&document.documentElement?.dataset.ssMotionPage!=='off'&&document.documentElement?.dataset.ssMotionAll!=='off'&&typeof root.animate==='function'){
  animation?.cancel();
  animation=root.animate([{opacity:.88},{opacity:1}],{duration:Math.round(180*({fast:.7,normal:1,relaxed:1.4}[document.documentElement?.dataset.ssMotionSpeed]||1)),easing:'cubic-bezier(.2,.7,.2,1)'});
 }
}
document.addEventListener('ss-portal-content-ready',()=>bind(true));
document.addEventListener('DOMContentLoaded',()=>bind());
window.addEventListener('pagehide',()=>{hide();animation?.cancel();});
window.addEventListener('pageshow',()=>bind());
document.addEventListener('ss-motion-settings-changed',()=>{animation?.cancel();});
reduced.addEventListener?.('change',()=>{if(reduced.matches)animation?.cancel();});
if(document.readyState!=='loading')bind();
})();

(function(){
'use strict';
// Apply Tabler class vocabulary to existing authorized server-rendered UI; never change data or requests.
function enhance() {
 const root=document.querySelector('.ss-portal-app .ss-portal')||document.querySelector('body.ss-backend-ui #wpbody-content');
 if(!root)return;
 root.classList.add('ss-tabler-scope');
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

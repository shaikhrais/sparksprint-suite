(function(){
'use strict';
const sidebar=document.getElementById('ss-erp-admin-sidebar'),header=document.getElementById('ss-erp-admin-header');
if(!sidebar||!header||!document.body.classList.contains('ss-backend-ui'))return;
const search=sidebar.querySelector('#ss-erp-search'),label=header.querySelector('#ss-erp-active-label'),context=header.querySelector('#ss-erp-active-context');
const groups=Array.from(sidebar.querySelectorAll('[data-ss-erp-group]'));
const links=Array.from(sidebar.querySelectorAll('[data-ss-erp-route]'));
if(!search||!label||groups.length!==7||links.length<8||!sidebar.querySelector('.ss-erp-recovery a'))return;
const mobile=matchMedia('(max-width:782px)');
let open=!mobile.matches;
function toggle(value){
 open=value; document.body.classList.toggle('ss-erp-shell-closed',!open);
 sidebar.inert=!open;
 sidebar.setAttribute('aria-hidden',String(!open));
 header.querySelectorAll('[data-ss-erp-toggle]').forEach(b=>b.setAttribute('aria-expanded',String(open)));
}
function routeKey(raw){
 try{const u=new URL(raw,location.href);if(u.origin!==location.origin)return '';const q=['page','post_type','module'].map(k=>u.searchParams.get(k)||'').join('|');return u.pathname+'|'+q;}catch(e){return '';}
}
function active(){
 const current=routeKey(location.href);let matched=null;
 links.forEach(link=>{const yes=current===routeKey(link.href);if(yes){link.setAttribute('aria-current','page');matched=link;}else link.removeAttribute('aria-current');});
 groups.forEach(g=>g.removeAttribute('data-ss-erp-current-group'));
 if(matched){
  const g=matched.closest('details');
  const category=g?.querySelector('summary > span')?.textContent.trim()||'';
  if(g){g.open=true;g.setAttribute('data-ss-erp-current-group','1');}
  if(context)context.textContent=category&&!matched.classList.contains('ss-erp-section-overview')?'ERP / '+category:'ERP workspace';
  label.textContent=matched.classList.contains('ss-erp-section-overview')&&category?category:(matched.querySelector('span')?.textContent||matched.textContent.trim());
 }else{
  if(context)context.textContent='ERP workspace';
  label.textContent=document.querySelector('#wpbody-content h1')?.textContent.trim()||'Business module';
 }
}
function filter(){
 const query=search.value.trim().toLowerCase();
 groups.forEach(group=>{
  let visible=false;const matchGroup=group.querySelector('summary')?.textContent.toLowerCase().includes(query);
  group.querySelectorAll('[data-ss-erp-branch]').forEach(branch=>{
   let hit=matchGroup||!query||branch.textContent.toLowerCase().includes(query);
   branch.hidden=!hit;visible=visible||hit;
  });
  group.hidden=!!query&&!visible;if(query&&visible)group.open=true;
 });
 if(!query)active();
}
sidebar.querySelectorAll('[data-ss-erp-toggle]').forEach(b=>b.addEventListener('click',()=>{toggle(false);header.querySelector('[data-ss-erp-toggle]').focus();}));
header.querySelector('[data-ss-erp-toggle]').addEventListener('click',()=>toggle(!open));
search.addEventListener('input',filter);
mobile.addEventListener('change',()=>toggle(!mobile.matches));
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&mobile.matches&&open){toggle(false);header.querySelector('[data-ss-erp-toggle]').focus();}});
document.addEventListener('ss-portal-content-ready',()=>{active();if(mobile.matches)toggle(false);});
active();
sidebar.hidden=false;header.hidden=false;document.body.classList.add('ss-erp-shell-ready');toggle(open);
})();

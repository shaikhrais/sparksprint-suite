(function(){
'use strict';
function init(){
 document.querySelectorAll('[data-ss-placement-group]').forEach(group=>{
  if(group.dataset.ready)return;group.dataset.ready='1';
  const required=[...group.querySelectorAll('input[name="placement_ids[]"][required]')],next=group.querySelector('[data-ss-next-placement]'),status=group.querySelector('[data-ss-placement-status]');
  if(!next||!status)return;
  const refresh=()=>{const pending=required.filter(input=>!input.checked);status.textContent=(required.length-pending.length)+' of '+required.length+' required placements explicitly selected.';next.disabled=pending.length===0;};
  next.addEventListener('click',()=>{const input=required.find(input=>!input.checked);if(input){input.scrollIntoView({block:'center'});input.focus();}});
  group.addEventListener('change',refresh);refresh();
 });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();

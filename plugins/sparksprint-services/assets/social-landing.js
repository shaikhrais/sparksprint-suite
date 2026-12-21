'use strict';
document.querySelectorAll('.ss-social-landing').forEach(root=>{
 const buttons=[...root.querySelectorAll('[data-filter]')],cards=[...root.querySelectorAll('[data-industry]')];
 buttons.forEach(btn=>btn.addEventListener('click',()=>{buttons.forEach(b=>{b.classList.toggle('active',b===btn);b.setAttribute('aria-pressed',String(b===btn));});cards.forEach(c=>c.hidden=btn.dataset.filter!=='all'&&c.dataset.industry!==btn.dataset.filter);}));
 const form=root.querySelector('#ss-social-plan-form');if(!form)return;
 let current;
 const update=()=>{
  const data=new FormData(form);current={posts:data.get('posts')||'',platforms:data.getAll('platform'),extras:data.getAll('extra')};
  root.querySelector('#ss-social-posts-value').textContent=current.posts;
  root.querySelector('#ss-social-platform-value').textContent=current.platforms.join(', ')||'None selected';
  root.querySelector('#ss-social-extra-value').textContent=current.extras.join(', ')||'None selected';
  const plan=root.querySelector('.sparksprint-lead-form input[name="ss_social_plan"]');
  if(plan)plan.value=JSON.stringify(current);
 };
 form.addEventListener('submit',e=>e.preventDefault());form.addEventListener('change',update);update();
 const copy=root.querySelector('#ss-social-copy-plan');if(copy)copy.addEventListener('click',async()=>{
  const status=root.querySelector('#ss-social-plan-message');
  const plan='SparkSprint proposed social plan\n'+current.posts+' per month\nPlatforms: '+(current.platforms.join(', ')||'None')+'\nExtras: '+(current.extras.join(', ')||'None');
  try{await navigator.clipboard.writeText(plan);status.textContent='Plan copied.';}catch{status.textContent=plan.replaceAll('\n',' · ');}
 });
});

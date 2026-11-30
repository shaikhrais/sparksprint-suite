(() => {
 'use strict';
 const c=window.ssElementorLeadConfig;
 if(!c||!/^[-\w]{4,64}$/.test(c.widget)||!/^G-[A-Z0-9]{6,20}$/.test(c.measurementId)||location.pathname!==c.path||location.protocol!=='https:'||!window.jQuery)return;
 const selector='.elementor-widget-form[data-id="'+c.widget+'"] form.elementor-form';
 const pending=new WeakSet(),completed=new WeakSet();
 function consent(){try{const x=JSON.parse(localStorage.getItem('ss-sitekit-consent-choice-v1'));return !!(x&&x.statistics===true&&x.until>Date.now()&&x.until<=Date.now()+180*86400000&&typeof window.wp_has_consent==='function'&&window.wp_has_consent('statistics')===true);}catch(e){return false;}}
 document.addEventListener('submit',e=>{const form=e.target;if(!form||!form.matches?.(selector)||document.querySelectorAll(selector).length!==1)return;pending.add(form);completed.delete(form);},true);
 window.jQuery(document).on('submit_success.ssElementorLead',selector,function(){
  const form=this;
  if(!pending.has(form)||completed.has(form)||document.querySelectorAll(selector).length!==1)return;
  pending.delete(form);completed.add(form);
  if(!consent()||typeof window.gtag!=='function')return;
  window.gtag('event','generate_lead',{send_to:c.measurementId,lead_source:'website_contact',page_location:location.origin+location.pathname,page_referrer:''});
 });
})();

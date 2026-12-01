(() => {
 'use strict';
 const c=window.ssAuditLeadConfig;
 if(!c||!/^G-[A-Z0-9]{6,20}$/.test(c.measurementId)||location.protocol!=='https:'||location.pathname!==c.path||c.path!=='/free-website-seo-audit/')return;
 try{
  const x=JSON.parse(localStorage.getItem('ss-sitekit-consent-choice-v1'));
  if(!(x&&x.statistics===true&&x.until>Date.now()&&x.until<=Date.now()+180*86400000&&typeof window.wp_has_consent==='function'&&window.wp_has_consent('statistics')===true&&typeof window.gtag==='function'))return;
  window.gtag('event','generate_lead',{send_to:c.measurementId,lead_source:'website_audit',page_location:location.origin+location.pathname,page_referrer:''});
 }catch(e){}
})();

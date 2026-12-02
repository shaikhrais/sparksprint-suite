(() => {
 'use strict';
 const c=window.ssAuditLeadConfig;
 if(!c||location.protocol!=='https:'||location.pathname!==c.path||c.path!=='/free-website-seo-audit/'||window.ssAuditLeadHandled)return;
 window.ssAuditLeadHandled=true;
 // The server supplies config only after consuming a newly saved lead receipt.
 // Remove its opaque token before calling any optional measurement SDK.
 try {
  const u=new URL(location.href);
  if(!u.searchParams.has('ss_audit_receipt'))return;
  u.searchParams.delete('ss_audit_receipt');
  history.replaceState(history.state,'',u.pathname+u.search+u.hash);
 }catch(e){return;}
 let x;
 try { x=JSON.parse(localStorage.getItem('ss-sitekit-consent-choice-v1')); }catch(e){return;}
 if(!x||!(x.until>Date.now()&&x.until<=Date.now()+180*86400000)||typeof window.wp_has_consent!=='function')return;
 try {
  if(/^G-[A-Z0-9]{6,20}$/.test(c.measurementId)&&x.statistics===true&&window.wp_has_consent('statistics')===true&&typeof window.gtag==='function')
   window.gtag('event','generate_lead',{send_to:c.measurementId,lead_source:'website_audit',page_location:location.origin+location.pathname,page_referrer:''});
 }catch(e){}
 try {
  if(/^[0-9]{8,24}$/.test(c.metaPixelId)&&x.marketing===true&&window.wp_has_consent('marketing')===true&&typeof window.fbq==='function')
   window.fbq('trackSingle',c.metaPixelId,'Lead',{content_name:'Free website audit'});
 }catch(e){}
})();

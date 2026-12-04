(() => {
 'use strict';
 const c=window.ssConversionConfig;
 if(!c||window.ssConversionHandled||location.protocol!=='https:'||location.pathname!==c.path||!['direct','gtm','local_meta'].includes(c.transport)||!['website_contact','website_audit','website_consultation','website_service'].includes(c.source))return;
 window.ssConversionHandled=true;
 const emitted=new Set(), pending=new WeakSet();
 function consent(category){
  try {
   const saved=JSON.parse(localStorage.getItem(c.productionGtm === true ? 'ss-gtm-consent-choice-v2' : 'ss-sitekit-consent-choice-v1'));
   return !!(saved&&saved[category]===true&&saved.until>Date.now()&&saved.until<=Date.now()+180*86400000&&typeof window.wp_has_consent==='function'&&window.wp_has_consent(category)===true);
  }catch(_){return false;}
 }
 function safeLocation(){
  try {
   const u=new URL(location.href);
   const allowed=new Set(['ss_lead','ss_booking_result','ss_audit_receipt','utm_id','utm_source','utm_medium','utm_campaign','utm_term','utm_content','gclid','fbclid','msclkid','_gl','ttclid']);
   if(u.hash||Array.from(u.searchParams.keys()).some(k=>!allowed.has(k)))return false;
   // Remove the known status/attribution query only at confirmed success before dispatch. Attribution must already be set by the reviewed tag, not copied from arbitrary user inputs.
   if(u.search)history.replaceState(history.state,'',u.pathname);
   return true;
  } catch(_){return false;}
 }
 function mark(marker){
  if(!marker||marker.source!==c.source||typeof marker.event_id!=='string'||!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(marker.event_id)||emitted.has(marker.event_id))return;
  // Mark completed even if denied; later opt-in is not retroactive.
  emitted.add(marker.event_id);
  if(!safeLocation())return;
  if(c.stagedGtm===true && (typeof window.ssStageGtmReady!=='function'||!window.ssStageGtmReady()))return;
  const params={lead_source:c.source,event_id:marker.event_id,page_location:location.origin+location.pathname,page_referrer:''};
  if(c.transport!=='local_meta'&&c.analyticsEnabled===true&&consent('statistics')){
   if(c.transport==='gtm'){
    window.dataLayer=window.dataLayer||[];
    if(Array.isArray(window.dataLayer))window.dataLayer.push({event:'ss_lead_analytics',...params});
   }else if(/^G-[A-Z0-9]{6,20}$/.test(c.measurementId)&&typeof window.gtag==='function'){
    try { window.gtag('event','generate_lead',{...params,send_to:c.measurementId}); } catch(_){}
   }
  }
  const localMeta=c.transport==='local_meta';
  let marketingAllowed=false;
  try{marketingAllowed=localMeta?!!(window.SSCMMeta&&window.SSCMMeta.pixelId===c.metaPixelId&&typeof window.SSCMMeta.allowed==='function'&&window.SSCMMeta.allowed()===true):consent('marketing');}catch(_){}
  if(c.marketingEnabled===true&&marketingAllowed){
   if(c.transport==='gtm'){
    window.dataLayer=window.dataLayer||[];
    if(Array.isArray(window.dataLayer))window.dataLayer.push({event:'ss_lead_marketing',...params});
   }else if(/^[0-9]{8,24}$/.test(c.metaPixelId)&&typeof window.fbq==='function'){
    try {window.fbq('trackSingle',c.metaPixelId,'Lead',{content_name:c.source},{eventID:marker.event_id});}catch(_){}
   }
  }
 }
 // Redirect receipt is rendered only after one-time server consumption; no token is in the URL.
 if(c.receipt)mark(c.receipt);
 // Elementor frontend success is necessary but insufficient: require a marker from the CRM action.
 if(!window.jQuery)return;
 const selector='.elementor-widget-form form.elementor-form';
 document.addEventListener('submit',e=>{const form=e.target;if(form&&form.matches?.(selector))pending.add(form);},true);
 window.jQuery(document).on('submit_success.ssElementorLead',selector,function(event,response){
  if(!pending.has(this))return;
  pending.delete(this);
  // Some Elementor versions pass full response, others pass its data object.
  const marker=response?.data?.ss_conversion||response?.ss_conversion;
  // Unknown response shape deliberately undercounts instead of inventing success.
  mark(marker);
 });
})();

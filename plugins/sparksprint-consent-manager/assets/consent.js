(function(root){
  'use strict';
  const CATEGORIES=['preferences','statistics','marketing'];
  const DAY=86400;
  function parse(raw,policy,days,now){
    try {if(typeof raw!=='string'||new TextEncoder().encode(raw).length>1024)return null;const x=JSON.parse(raw),keys=['policy','at','until',...CATEGORIES,'receipt'];if(!x||typeof x!=='object'||Array.isArray(x)||Object.keys(x).some(k=>!keys.includes(k))||x.policy!==policy||!Number.isSafeInteger(x.at)||!Number.isSafeInteger(x.until)||x.at>now+60||x.until<=now||x.until<=x.at||x.until-x.at>days*DAY||!CATEGORIES.every(c=>typeof x[c]==='boolean')||('receipt' in x&&(typeof x.receipt!=='string'||!/^[a-f0-9]{32}$/.test(x.receipt))))return null;return x;}catch(_){return null;}
  }
  const sameChoice=(a,b)=>!!a&&!!b&&['policy','at','until',...CATEGORIES,'receipt'].every(k=>a[k]===b[k]);
  function decision(policy,days,values,now){return {policy,at:now,until:now+days*DAY,preferences:values.preferences===true,statistics:values.statistics===true,marketing:values.marketing===true};}
  function readCookie(doc,name){try{const raw=doc.cookie;if(typeof raw!=='string')return '';for(const part of raw.split(';')){const [k,...rest]=part.trim().split('=');if(k===name){try{return decodeURIComponent(rest.join('='));}catch(_){return '';}}}}catch(_){}return '';}
  function setCookie(doc,serialized){try{doc.cookie=serialized;return true;}catch(_){return false;}}

  // Google Basic Consent Mode: never create an external Google tag until a
  // current, validated, explicit statistics choice exists. Marketing remains off.
  function loadGa4(w,d,cfg,choice){
    const id=cfg.ga4;
    if(!cfg.trackerContext||typeof id!=='string'||!/^G-[A-Z0-9]{4,20}$/.test(id)||!choice||choice.statistics!==true||!Number.isInteger(choice.until)||choice.until<=Math.floor(Date.now()/1000)||typeof w.wp_has_consent!=='function'||!w.wp_has_consent('statistics'))return false;
    if(d.querySelector('script[src*="googletagmanager.com/gtag/js"],script[src*="googletagmanager.com/gtm.js"]')||w.gtag||w.dataLayer)return false;
    try{
      w['ga-disable-'+id]=false;w.dataLayer=[];w.gtag=function(){w.dataLayer.push(arguments);};
      w.gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
      w.gtag('consent','update',{analytics_storage:'granted',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
      w.gtag('js',new Date());
      w.gtag('config',id,{allow_google_signals:false,allow_ad_personalization_signals:false,cookie_domain:'none',cookie_path:'/',cookie_flags:'SameSite=Lax;Secure',cookie_expires:Math.max(1,Math.min(365*DAY,choice.until-Math.floor(Date.now()/1000))),cookie_update:false,page_location:w.location.origin+w.location.pathname,page_referrer:''});
      const script=d.createElement('script');script.id='sscm-ga4-loader';script.async=true;script.referrerPolicy='no-referrer';script.src='https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(id);d.head.appendChild(script);return true;
    }catch(_){return false;}
  }
  function stopGa4(w,cfg){if(typeof cfg.ga4==='string'&&/^G-[A-Z0-9]{4,20}$/.test(cfg.ga4)){w['ga-disable-'+cfg.ga4]=true;}}
  // Expire only the GA cookies this reviewed adapter owns. Match exact / path
  // with both the new host-only scope and the previously observed same-host domain.
  function clearGa4Cookies(w,d,cfg){
    if(typeof cfg.ga4!=='string'||!/^G-[A-Z0-9]{4,20}$/.test(cfg.ga4))return;
    const host=w.location.hostname;
    if(typeof host!=='string'||!/^[a-z0-9.-]+$/i.test(host))return;
    for(const name of ['_ga','_ga_'+cfg.ga4.slice(2)]){
      const expired=name+'=; Path=/; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; SameSite=Lax'+(w.location.protocol==='https:'?'; Secure':'');
      try{d.cookie=expired;d.cookie=expired+'; Domain='+host;}catch(_){}
    }
  }


  // Meta's documented consent API and manual-only setup. This adapter is
  // opt-in and never loads vendor code on an unapproved page or before consent.
  const ownedMeta=new WeakMap();
  function metaAllowed(w,d,cfg,choice){
    if(!cfg||!cfg.trackerContext||!cfg.metaContext||typeof cfg.meta!=='string'||!/^[0-9]{8,24}$/.test(cfg.meta)||cfg.metaPolicy!==cfg.policy||!choice||choice.policy!==cfg.policy||choice.marketing!==true||!Number.isSafeInteger(choice.until)||choice.until<=Math.floor(Date.now()/1000)||!w.navigator||w.navigator.globalPrivacyControl===true||typeof w.wp_has_consent!=='function')return false;
    try{
      if(w.wp_has_consent('marketing')!==true||w.location.protocol!=='https:'||w.location.search||w.location.hash)return false;
      if(d.referrer){const ref=new URL(d.referrer);if(ref.origin!==w.location.origin||ref.search||ref.hash)return false;}
      return true;
    }catch(_){return false;}
  }
  function clearMetaCookies(w,d,cfg){
    if(!cfg||!cfg.meta||!/^[0-9]{8,24}$/.test(cfg.meta)||!w.location||!w.location.hostname)return;
    const host=w.location.hostname;if(!/^[a-z0-9.-]+$/i.test(host))return;
    for(const name of ['_fbp','_fbc']){
      const expired=name+'=; Path=/; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; SameSite=Lax; Secure';
      try{d.cookie=expired;d.cookie=expired+'; Domain='+host;}catch(_){}
    }
  }
  function stopMeta(w,d,cfg){
    const own=ownedMeta.get(w);
    if(own){
      own.active=false;
      // A loading SDK must not later drain a previously granted event queue.
      if(!own.fn.callMethod&&Array.isArray(own.fn.queue))own.fn.queue.length=0;
      try{own.fn('consent','revoke');}catch(_){}
      if(!own.fn.callMethod&&own.script&&typeof own.script.remove==='function')own.script.remove();
      if(own.timer&&typeof w.clearTimeout==='function')w.clearTimeout(own.timer);
    }
    clearMetaCookies(w,d,cfg);
  }
  function loadMeta(w,d,cfg,choice){
    if(!metaAllowed(w,d,cfg,choice)||ownedMeta.has(w)||w.fbq||w._fbq||d.querySelector('script[src*="connect.facebook.net"],script[src*="fbevents.js"],img[src*="facebook.com/tr"],script[src*="googletagmanager.com/gtm.js"]'))return false;
    try{
      const fn=function(){if(fn.callMethod)fn.callMethod.apply(fn,arguments);else fn.queue.push(arguments);};
      fn.push=fn;fn.loaded=true;fn.version='2.0';fn.queue=[];
      const script=d.createElement('script');script.id='sscm-meta-loader';script.async=true;script.referrerPolicy='no-referrer';script.src='https://connect.facebook.net/en_US/fbevents.js';
      const own={fn,script,active:true,initialized:false,timer:null};ownedMeta.set(w,own);w.fbq=fn;w._fbq=fn;
      // Only the revocation command can be queued before the SDK runs. Once
      // loaded, revalidate the saved affirmative choice and use Meta's normal
      // direct command path; never queue a grant during an asynchronous load.
      fn('consent','revoke');
      const allowed=()=>{const current=parse(readCookie(d,cfg.cookie),cfg.policy,cfg.days,Math.floor(Date.now()/1000));return own.active&&w.fbq===fn&&metaAllowed(w,d,cfg,current);};
      w.SSCMMeta=Object.freeze({pixelId:cfg.meta,allowed:()=>own.initialized&&allowed()});
      script.onload=()=>{
        if(own.initialized)return;
        if(!allowed()||typeof fn.callMethod!=='function'){stopMeta(w,d,cfg);return;}
        try{
          fn('consent','grant');fn('set','autoConfig',false,cfg.meta);fn('init',cfg.meta);fn('track','PageView');own.initialized=true;
        }catch(_){stopMeta(w,d,cfg);}
      };
      if(typeof w.setTimeout==='function')own.timer=w.setTimeout(()=>stopMeta(w,d,cfg),Math.min(2147483647,Math.max(0,choice.until*1000-Date.now())));
      script.onerror=()=>stopMeta(w,d,cfg);
      d.head.appendChild(script);return true;
    }catch(_){stopMeta(w,d,cfg);return false;}
  }

  function run(w,d,cfg){
    const el=id=>d.getElementById('sscm-'+id),box=el('root'),panel=el('panel'),reopen=el('reopen'),cats=el('categories'),custom=el('customise'),save=el('save'),status=el('status');
    if(!box||!panel||!reopen||!cats||!custom||!save||!status||box.sscmInitialized)return;box.sscmInitialized=true;
    const now=()=>Math.floor(Date.now()/1000),checked=()=>Object.fromEntries(CATEGORIES.map(c=>[c,el(c).checked]));
    const get=()=>{const raw=readCookie(d,cfg.cookie);return raw.length<=1024?parse(raw,cfg.policy,cfg.days,now()):null;};
    function apply(choice){if(typeof w.wp_set_consent!=='function'||typeof w.wp_has_consent!=='function')return false;try{w.wp_set_consent('functional','allow');for(const c of CATEGORIES)w.wp_set_consent(c,choice&&choice[c]?'allow':'deny');w.wp_set_consent('statistics-anonymous',choice&&choice.statistics?'allow':'deny');return CATEGORIES.every(c=>w.wp_has_consent(c)===Boolean(choice&&choice[c]));}catch(_){return false;}}
    function show(visible){panel.hidden=!visible;reopen.setAttribute('aria-expanded',String(visible));}
    function customize(visible){cats.hidden=!visible;save.hidden=!visible;custom.setAttribute('aria-expanded',String(visible));}
    function restore(){const choice=get();if(!metaAllowed(w,d,cfg,choice))stopMeta(w,d,cfg);if(!choice||!choice.statistics){stopGa4(w,cfg);clearGa4Cookies(w,d,cfg);}if(choice&&choice.marketing&&w.navigator.globalPrivacyControl===true){write({...choice,marketing:false});return;}for(const c of CATEGORIES)el(c).checked=Boolean(choice&&choice[c]);if(!apply(choice)){stopMeta(w,d,cfg);stopGa4(w,cfg);clearGa4Cookies(w,d,cfg);status.textContent='Consent API is unavailable. Optional tracking must remain disabled.';show(true);return;}show(!choice);if(choice&&cfg.ga4)loadGa4(w,d,cfg,choice);if(choice&&cfg.meta)loadMeta(w,d,cfg,choice);}
    function record(choice,action){if(!cfg.record)return null;if(!w.crypto||typeof w.crypto.getRandomValues!=='function'||typeof w.fetch!=='function')return Promise.resolve(false);try{const url=new URL(cfg.record.url,w.location.origin);if(url.origin!==w.location.origin)return Promise.resolve(false);const receipt=choice.receipt;if(!/^[a-f0-9]{32}$/.test(receipt||''))return Promise.resolve(false);const body=new URLSearchParams({action:'sscm_record',nonce:cfg.record.nonce,receipt,policy:choice.policy,choice_action:action,preferences:choice.preferences?'1':'0',statistics:choice.statistics?'1':'0',marketing:choice.marketing?'1':'0'});return Promise.resolve(w.fetch(url.href,{method:'POST',body,credentials:'same-origin',keepalive:true,referrerPolicy:'no-referrer'})).then(async response=>{if(!response.ok||typeof response.json!=='function')return false;const data=await response.json();return data&&data.success===true&&data.data&&data.data.recorded===true;}).catch(()=>false);}catch(_){return Promise.resolve(false);}}
    let revision=0;
    function persist(choice,action,sequence){if(sequence!==revision)return;const text=encodeURIComponent(JSON.stringify(choice));const persisted=setCookie(d,cfg.cookie+'='+text+'; Path=/; Max-Age='+Math.max(0,choice.until-Math.ceil(Date.now()/1000))+'; SameSite=Lax'+(w.location.protocol==='https:'?'; Secure':''));const stored=persisted?get():null;if(!sameChoice(stored,choice)){stopMeta(w,d,cfg);stopGa4(w,cfg);clearGa4Cookies(w,d,cfg);setCookie(d,cfg.cookie+'=; Path=/; Max-Age=0; SameSite=Lax');apply(null);status.textContent='Your preferences could not be saved. Optional choices remain off.';show(true);return;}
      const old=last;if(old&&old.statistics&&!stored.statistics)stopGa4(w,cfg);if(!apply(stored)){stopMeta(w,d,cfg);stopGa4(w,cfg);clearGa4Cookies(w,d,cfg);setCookie(d,cfg.cookie+'=; Path=/; Max-Age=0; SameSite=Lax');apply(null);status.textContent='Your preferences could not be applied.';show(true);return;}
      last=stored;status.textContent='Privacy preferences saved.';show(false);customize(false);reopen.focus();if(!old||CATEGORIES.some(c=>old[c]!==stored[c]))w.location.reload();
    }
    function write(values,action='custom'){const sequence=++revision,choice=decision(cfg.policy,cfg.days,values,now());if(w.navigator.globalPrivacyControl===true)choice.marketing=false;if(cfg.record&&w.crypto&&typeof w.crypto.getRandomValues==='function'){try{const bytes=new Uint8Array(16);w.crypto.getRandomValues(bytes);choice.receipt=Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('');}catch(_){}}if(!choice.marketing)stopMeta(w,d,cfg);if(!choice.statistics){stopGa4(w,cfg);clearGa4Cookies(w,d,cfg);}
      // A denial or withdrawal never waits for logging. An optional grant does
      // wait when local receipt logging is enabled; a stale request cannot grant.
      const addsGrant=CATEGORIES.some(c=>choice[c]&&!(last&&last[c]));
      if(cfg.record&&addsGrant){if(last&&CATEGORIES.some(c=>last[c]&&!choice[c])){const reduced=decision(cfg.policy,cfg.days,Object.fromEntries(CATEGORIES.map(c=>[c,last[c]&&choice[c]])),now());const ok=setCookie(d,cfg.cookie+'='+encodeURIComponent(JSON.stringify(reduced))+'; Path=/; Max-Age='+Math.max(0,reduced.until-Math.ceil(Date.now()/1000))+'; SameSite=Lax'+(w.location.protocol==='https:'?'; Secure':''));const savedReduction=ok?get():null;if(!sameChoice(savedReduction,reduced)||!apply(savedReduction)){stopMeta(w,d,cfg);stopGa4(w,cfg);clearGa4Cookies(w,d,cfg);setCookie(d,cfg.cookie+'=; Path=/; Max-Age=0; SameSite=Lax'+(w.location.protocol==='https:'?'; Secure':''));last=null;apply(null);status.textContent='Your preferences could not be saved. Optional choices remain off.';show(true);return;}last=savedReduction;}status.textContent='Saving your privacy preferences…';const pending=record(choice,action);let timer;Promise.race([Promise.resolve(pending),new Promise(resolve=>{timer=setTimeout(()=>resolve(false),5000);})]).then(ok=>{clearTimeout(timer);return ok;}).then(ok=>{if(sequence!==revision)return;if(ok){persist(choice,action,sequence);return;}stopMeta(w,d,cfg);stopGa4(w,cfg);clearGa4Cookies(w,d,cfg);setCookie(d,cfg.cookie+'=; Path=/; Max-Age=0; SameSite=Lax'+(w.location.protocol==='https:'?'; Secure':''));last=null;apply(null);status.textContent='Your preferences could not be recorded. Optional choices remain off.';show(true);});return;}
      persist(choice,action,sequence);if(cfg.record)record(choice,action);
    }
    let last=get();el('accept').addEventListener('click',()=>write({preferences:true,statistics:true,marketing:true},'accept'));el('reject').addEventListener('click',()=>write({preferences:false,statistics:false,marketing:false},'reject'));custom.addEventListener('click',()=>{const open=cats.hidden;customize(open);if(open)el('preferences').focus();});save.addEventListener('click',()=>write(checked()));reopen.addEventListener('click',()=>{const open=panel.hidden;show(open);if(open)el('reject').focus();else reopen.focus();});panel.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();show(false);reopen.focus();}});box.hidden=false;restore();
  }
  if(typeof module==='object'&&module.exports)module.exports={parse,decision,readCookie,setCookie,run,loadGa4,stopGa4,clearGa4Cookies,metaAllowed,loadMeta,stopMeta,clearMetaCookies};
  else if(root.SSCM_CONFIG)run(root,root.document,root.SSCM_CONFIG);
})(typeof window==='undefined'?{}:window);

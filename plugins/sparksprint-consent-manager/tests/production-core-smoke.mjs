import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
const require=createRequire(import.meta.url);
const {chromium,firefox}=require('playwright');
const {cookieMetadata,requestMetadata}=require('../tools/browser-inventory.cjs');
const origin='https://sparksprint.ca',path='/cookie-policy/',categories=['preferences','statistics','marketing'];
const browser=await chromium.launch();
const evidenceDir=process.env.SSCM_EVIDENCE_DIR;
const results=[],requestHosts=new Map(),record=(id,status,detail)=>results.push({id,status,detail});
const knownOptional=(x)=>/^(?:_ga(?:_|$)|_gid$|_gat(?:_|$)|_fbp$|_fbc$|_clck$|_clsk$)/.test(x.name);
const trackingHost=(x)=>['statistics','marketing'].includes(x.category)||/googletagmanager\.com|googlesyndication\.com/.test(x.host);
try {
 const context=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true});
 const page=await context.newPage();
 page.on('request',r=>{const x=requestMetadata(r.url(),r.resourceType());if(x)requestHosts.set(x.host+'|'+x.type,x);});
 const response=await page.goto(origin+path,{waitUntil:'domcontentloaded',timeout:20000});
 if(!response||!response.ok()||page.url()!==origin+path)throw Error('Public page unavailable or redirected; stopped without retry');
 assert.equal(await page.locator('body.logged-in').count(),0,'anonymous page required');
 assert.equal(await page.locator('script[src*="sparksprint-consent-manager/assets/consent.js?ver=0.1.9"]').count(),1,'exact production version required');
 const panel=page.getByRole('region',{name:'Your privacy choices'}),reopen=page.getByRole('button',{name:'Privacy preferences',exact:true});
 const cookie=async()=> (await context.cookies()).find(c=>c.name==='sscm_choice_v1');
 const flags=async()=>{const c=await cookie();if(!c)return null;const p=JSON.parse(decodeURIComponent(c.value));return categories.map(k=>p[k]);};
 const optional=async()=> (await context.cookies()).filter(knownOptional).map(cookieMetadata);
 const waitChoice=async()=>panel.waitFor({state:'hidden',timeout:10000});
 const check=async(id,fn)=>{try{await fn();record(id,'PASS','Observed anonymous production UI and cookie metadata');}catch{record(id,'PARTIAL','Expected evidence not established; review required');}};
 await panel.waitFor({state:'visible',timeout:10000});
 await page.waitForTimeout(2000);
 await check('C01',async()=>{assert.equal(await cookie(),undefined);assert.deepEqual(await optional(),[]);assert.equal([...requestHosts.values()].some(trackingHost),false);});
 await check('C47',async()=>{assert.equal(await page.locator('#sscm-root').count(),1);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth&&innerHeight-document.querySelector('#sscm-reopen').getBoundingClientRect().bottom>=75),true);});
 if(evidenceDir)await page.screenshot({path:evidenceDir+'/mobile-banner.png'});
 await page.getByRole('button',{name:'Customise',exact:true}).click();
 if(evidenceDir)await page.screenshot({path:evidenceDir+'/mobile-granular.png'});
 await page.getByRole('checkbox',{name:'Preferences — remember optional site settings.'}).check();
 requestHosts.clear();
 await page.getByRole('button',{name:'Save preferences',exact:true}).click();
 await waitChoice();await page.waitForTimeout(2000);
 await check('C06',async()=>{assert.deepEqual(await flags(),[true,false,false]);assert.deepEqual(await optional(),[]);assert.equal([...requestHosts.values()].some(trackingHost),false);});
 await check('C14',async()=>{const c=await cookie(),p=JSON.parse(decodeURIComponent(c.value));assert.equal(c.domain,'sparksprint.ca');assert.equal(c.path,'/');assert.equal(c.secure,true);assert.equal(c.sameSite,'Lax');assert.ok(c.expires>0&&c.expires<=p.until+1);});
 await reopen.click();await panel.waitFor({state:'visible'});await page.getByRole('button',{name:'Reject all',exact:true}).click();await waitChoice();
 await check('C08',async()=>assert.deepEqual(await flags(),[false,false,false]));
 await check('C29',async()=>{assert.deepEqual(await optional(),[]);assert.equal([...requestHosts.values()].some(trackingHost),false);});
 const desktop=await browser.newContext({viewport:{width:1366,height:900},reducedMotion:'reduce'});const dp=await desktop.newPage();let observed=new Map();dp.on('request',req=>{const x=requestMetadata(req.url(),req.resourceType());if(x)observed.set(x.host+'|'+x.type,x);});
 const audit='/free-website-seo-audit/';const ar=await dp.goto(origin+audit,{waitUntil:'domcontentloaded',timeout:20000});
 if(!ar||!ar.ok()||dp.url()!==origin+audit){record('C05','PARTIAL','Public audit page unavailable; no retry');record('C47-desktop','PARTIAL','Desktop evidence unavailable');}else{
  assert.equal(await dp.locator('body.logged-in').count(),0);assert.equal(await dp.locator('script[src*="sparksprint-consent-manager/assets/consent.js?ver=0.1.9"]').count(),1);
  const dpanel=dp.getByRole('region',{name:'Your privacy choices'});await dpanel.waitFor({state:'visible',timeout:10000});if(evidenceDir)await dp.screenshot({path:evidenceDir+'/desktop-banner.png'});
  await dp.getByRole('button',{name:'Customise',exact:true}).click();if(evidenceDir)await dp.screenshot({path:evidenceDir+'/desktop-granular.png'});
  await check('C47-desktop',async()=>{assert.equal(await dp.evaluate(()=>document.documentElement.scrollWidth<=innerWidth&&innerHeight-document.querySelector('#sscm-reopen').getBoundingClientRect().bottom>=75),true);assert.equal(await dp.locator('#sscm-root').count(),1);});
  const accessibility=await dp.evaluate(()=>{const node=document.querySelector('#sscm-reject'),css=getComputedStyle(node);const lum=rgb=>rgb.match(/[0-9.]+/g).slice(0,3).map(Number).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((a,v,i)=>a+v*[.2126,.7152,.0722][i],0);const contrast=(a,b)=>(Math.max(lum(a),lum(b))+.05)/(Math.min(lum(a),lum(b))+.05);return {text:contrast(css.color,css.backgroundColor),control:contrast(css.borderColor,css.backgroundColor),reduced:matchMedia('(prefers-reduced-motion: reduce)').matches,transition:getComputedStyle(document.querySelector('#sscm-reopen')).transitionDuration};});
  await check('C48-contrast-motion',async()=>{assert.ok(accessibility.text>=4.5&&accessibility.control>=3);assert.equal(accessibility.reduced,true);assert.equal(accessibility.transition,'0s');});
  // Reflow at a narrow CSS viewport; actual browser zoom remains a separate manual test.
  await dp.setViewportSize({width:320,height:568});await check('C48-reflow',async()=>{const m=await dp.locator('#sscm-panel').evaluate(p=>({w:p.clientWidth,sw:p.scrollWidth,r:p.getBoundingClientRect().toJSON(),vw:innerWidth,vh:innerHeight}));assert.ok(m.sw<=m.w+1&&m.r.left>=0&&m.r.right<=m.vw&&m.r.top>=0&&m.r.bottom<=m.vh);});
  if(evidenceDir)await dp.screenshot({path:evidenceDir+'/320px-reflow.png'});
  await dp.setViewportSize({width:1366,height:900});
  await dp.getByRole('checkbox',{name:'Marketing — measure advertising and conversions.'}).check();await dp.getByRole('button',{name:'Save preferences',exact:true}).click();await dpanel.waitFor({state:'hidden',timeout:10000});await dp.waitForTimeout(2000);
  await check('C05',async()=>{const ch=(await desktop.cookies()).find(c=>c.name==='sscm_choice_v1');assert.ok(ch);const p=JSON.parse(decodeURIComponent(ch.value));assert.deepEqual(categories.map(k=>p[k]),[false,false,true]);assert.deepEqual((await desktop.cookies()).filter(c=>/^_ga(?:_|$)|^_gid$|^_gat(?:_|$)/.test(c.name)),[]);assert.equal([...observed.values()].some(x=>x.category==='statistics'||/googletagmanager\.com/.test(x.host)),false);});
  await dp.getByRole('button',{name:'Privacy preferences',exact:true}).click();await dp.getByRole('button',{name:'Reject all',exact:true}).click();await dpanel.waitFor({state:'hidden',timeout:10000});
 }
 await desktop.close();
 // Native GPC in a supported browser. Preference names from Mozilla source docs; no injected signal.
 const fb=await firefox.launch({firefoxUserPrefs:{'privacy.globalprivacycontrol.enabled':true,'privacy.globalprivacycontrol.pbmode.enabled':true}});
 try{
  const fc=await fb.newContext({viewport:{width:1280,height:720}}),fp=await fc.newPage(); const externalGpc=new Map();
  fp.on('request',req=>{const x=requestMetadata(req.url(),req.resourceType());if(x)externalGpc.set(x.host+'|'+x.type,x);});
  const fr=await fp.goto(origin+path,{waitUntil:'domcontentloaded',timeout:20000});
  if(!fr||!fr.ok()||fp.url()!==origin+path)record('C13','PARTIAL','Public browser route unavailable; no retry');
  else{
   const nativeSignal=await fp.evaluate(()=>navigator.globalPrivacyControl===true);const header=(await fr.request().allHeaders())['sec-gpc']==='1';
   if(!nativeSignal||!header)record('C13','PARTIAL','Native Firefox signal unavailable; not simulated');
   else{
    await fp.getByRole('region',{name:'Your privacy choices'}).waitFor({state:'visible',timeout:10000});
    await fp.getByRole('button',{name:'Customise',exact:true}).click();
    await fp.getByRole('checkbox',{name:'Marketing — measure advertising and conversions.'}).check();
    await fp.getByRole('button',{name:'Save preferences',exact:true}).click();
    await fp.getByRole('region',{name:'Your privacy choices'}).waitFor({state:'hidden',timeout:10000});
    await check('C13',async()=>{const ch=(await fc.cookies()).find(c=>c.name==='sscm_choice_v1');assert.ok(ch);const p=JSON.parse(decodeURIComponent(ch.value));assert.deepEqual(categories.map(k=>p[k]),[false,false,false]);assert.equal([...externalGpc.values()].some(trackingHost),false);});
   }
  }
  await fc.close();
 }finally{await fb.close();}
 // Ordinary visitor network-loss scenario: no request is sent while the browser is offline.
 const oc=await browser.newContext({viewport:{width:1024,height:768}}),op=await oc.newPage();
 const or=await op.goto(origin+path,{waitUntil:'domcontentloaded',timeout:20000});
 if(!or||!or.ok()||op.url()!==origin+path)record('C18','PARTIAL','Public page unavailable; no retry');
 else{
  await op.getByRole('region',{name:'Your privacy choices'}).waitFor({state:'visible',timeout:10000});
  await op.getByRole('button',{name:'Customise',exact:true}).click();
  await op.getByRole('checkbox',{name:'Preferences — remember optional site settings.'}).check();
  await oc.setOffline(true);
  try{
   await op.getByRole('button',{name:'Save preferences',exact:true}).click();
   await check('C18',async()=>{await op.getByText('Your preferences could not be recorded. Optional choices remain off.',{exact:true}).waitFor({timeout:9000});assert.equal((await oc.cookies()).some(c=>c.name==='sscm_choice_v1'),false);assert.equal((await oc.cookies()).some(knownOptional),false);});
  }finally{await oc.setOffline(false);}
 }
 await oc.close();
 // Cold navigation of ordinary public pages in independent anonymous sessions.
 const cold=[];
 for(const route of ['/','/privacy-policy/','/about/']){
  const cc=await browser.newContext({viewport:{width:1280,height:720}}),cp=await cc.newPage();const hostMeta=new Map();cp.on('request',req=>{const x=requestMetadata(req.url(),req.resourceType());if(x)hostMeta.set(x.host+'|'+x.type,x);});
  const cr=await cp.goto(origin+route,{waitUntil:'domcontentloaded',timeout:20000});
  if(!cr||!cr.ok()||cp.url()!==origin+route){cold.push({route,status:cr?.status()||null,complete:false});await cc.close();break;}
  await cp.getByRole('region',{name:'Your privacy choices'}).waitFor({state:'visible',timeout:10000});
  const meta=(await cc.cookies()).map(cookieMetadata).filter(Boolean);
  const cacheHints=(await cr.headersArray()).filter(h=>['age','x-cache','x-litespeed-cache','cf-cache-status'].includes(h.name.toLowerCase())).map(h=>({name:h.name.toLowerCase(),status:/^[a-zA-Z0-9 _,-]{1,50}$/.test(h.value)?h.value:'other'}));
  cold.push({route,status:cr.status(),complete:true,roots:await cp.locator('#sscm-root').count(),asset:await cp.locator('script[src*="sparksprint-consent-manager/assets/consent.js?ver=0.1.9"]').count(),knownTracker:[...hostMeta.values()].some(trackingHost),cookies:meta,cacheHints});
  await cc.close();
 }
 await check('C49',async()=>{assert.equal(cold.length,3);for(const x of cold){assert.ok(x.complete);assert.equal(x.roots,1);assert.equal(x.asset,1);assert.equal(x.knownTracker,false);}});
 console.log(JSON.stringify({scope:'anonymous mobile Cookie Policy and desktop audit route, ordinary consent choices only',environment:origin,phase:'production-acceptance',version:'0.1.9',timestamp:new Date().toISOString(),results,coldRoutes:cold,cookieMetadata:(await context.cookies()).map(cookieMetadata).filter(Boolean),externalResourceHosts:[...requestHosts.values()]},null,2));
 if(results.some(x=>x.status!=='PASS'))process.exitCode=1;
}finally{await browser.close();}

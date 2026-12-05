import {createRequire} from 'node:module';
import assert from 'node:assert/strict';
const require=createRequire(import.meta.url);
const {chromium}=require('playwright');
const {cookieMetadata,requestMetadata}=require('../tools/browser-inventory.cjs');
const mode=process.argv[2],origin='https://sparksprint.ca',version=mode==='meta-live'?'0.1.12':'0.1.9',path='/cookie-policy/';
if(!['receipt-outage','cold-cache','inventory','normal-choices','granular-reload','statistics-reload','marketing-reload','meta-baseline','meta-live'].includes(mode))throw Error('Choose a documented, bounded mode.');
const browser=await chromium.launch();
const result={environment:origin,version,mode,phase:'production-acceptance',timestamp:new Date().toISOString(),observations:[],complete:false};
const knownOptional=c=>/^_ga(?:_|$)|^_gid$|^_gat(?:_|$)|^_fbp$|^_fbc$|^_clck$|^_clsk$/.test(c.name);
const tracker=x=>['statistics','marketing'].includes(x.category)||/googletagmanager\.com|googlesyndication\.com/.test(x.host);
const metaCookieHeader=value=>{
 const chunks=value.split(';'),name=chunks.shift().split('=',1)[0].trim();
 if(!/^[-a-zA-Z0-9_.]{1,120}$/.test(name))return null;
 const attrs=new Map(chunks.map(x=>{const i=x.indexOf('=');return [x.slice(0,i<0?undefined:i).trim().toLowerCase(),i<0?'':x.slice(i+1).trim()];}));
 return {name,secure:attrs.has('secure'),httpOnly:attrs.has('httponly'),sameSite:['strict','lax','none'].includes((attrs.get('samesite')||'').toLowerCase())?attrs.get('samesite').toLowerCase():'unspecified',hostOnly:!attrs.has('domain'),hasExpiry:attrs.has('expires')||attrs.has('max-age')};
};
async function session(route,run){
 const context=await browser.newContext({viewport:{width:1280,height:720}}),page=await context.newPage(),hosts=new Map(),headers=[];
 const pending=[];
 page.on('request',req=>{const m=requestMetadata(req.url(),req.resourceType());if(m)hosts.set(m.host+'|'+m.type,m);});
 page.on('response',resp=>{if(new URL(resp.url()).origin!==origin||!['document','fetch','xhr'].includes(resp.request().resourceType()))return;pending.push(resp.headersArray().then(list=>{for(const h of list){if(h.name.toLowerCase()==='set-cookie'){const m=metaCookieHeader(h.value);if(m)headers.push(m);}}}).catch(()=>{}));});
 try{
  const resp=await page.goto(origin+route,{waitUntil:'domcontentloaded',timeout:20000});
  if(!resp||!resp.ok()||page.url()!==origin+route){result.observations.push({route,httpStatus:resp?.status()||null,status:'PARTIAL',reason:'Unavailable or redirected; stop without retry'});return false;}
  assert.equal(await page.locator('body.logged-in').count(),0);
  const panel=page.getByRole('region',{name:'Your privacy choices'});
  await panel.waitFor({state:'visible',timeout:10000});
  const item={route,httpStatus:resp.status(),status:'PASS',assetCount:await page.locator('script[src*="sparksprint-consent-manager/assets/consent.js?ver='+version+'"]').count(),rootCount:await page.locator('#sscm-root').count()};
  try{assert.equal(item.assetCount,1);assert.equal(item.rootCount,1);await run({context,page,panel,item,resp,hosts});}catch{item.status='PARTIAL';item.reason='Expected functional evidence not established';}
  await Promise.allSettled(pending);
  item.cookieMetadata=(await context.cookies()).map(cookieMetadata).filter(Boolean);
  item.responseCookieMetadata=headers;
  item.externalHosts=[...hosts.values()];
  item.knownTrackingObserved=item.externalHosts.some(tracker)||item.cookieMetadata.some(knownOptional);
  result.observations.push(item);
  return item.status==='PASS';
 }catch{result.observations.push({route,status:'PARTIAL',reason:'Browser evidence unavailable; stop without retry'});return false;}
 finally{await context.close();}
}
try{
 if(mode==='meta-live'){
  result.complete=await session('/',async({context,page,panel,item,hosts})=>{
   const metaHosts=x=>/^(?:.+\.)?(?:facebook\.com|facebook\.net|fbcdn\.net)$/.test(x);
   // Classify only the observed event name and configured pixel match; never retain request bodies or URLs.
   const classifyMetaRequest=req=>{
    const u=new URL(req.url());if(!metaHosts(u.hostname))return null;
    const kind=u.hostname==='connect.facebook.net'?(u.pathname.endsWith('/fbevents.js')?'sdk':'configuration'):['/tr','/tr/'].includes(u.pathname)?'pixel':'other';
    let ev=u.searchParams.get('ev'),id=u.searchParams.get('id');
    if(kind==='pixel'&&req.method()==='POST'){
     const body=req.postData();
     if(typeof body==='string'&&body.length<=65536&&(req.headers()['content-type']||'').includes('application/x-www-form-urlencoded')){
      const form=new URLSearchParams(body);ev=ev||form.get('ev');id=id||form.get('id');
     }
    }
    return {kind,method:req.method(),pageView:ev==='PageView',correctPixel:id==='288910914152185'};
   };
   const events=[],providerResponses=[],providerFailures=[],diagnostics=[];let phase='fresh',nonOk=false;
   const classify=message=>/content security policy|refused to (?:load|execute|connect)/i.test(message)?'content-security-policy':/MIME type|nosniff/i.test(message)?'mime':/invalid pixel|pixel id|pixel ID/i.test(message)?'pixel-id':/consent/i.test(message)?'consent':/facebook|fbevents|fbq|pixel/i.test(message)?'meta-sdk':null;
   page.on('console',msg=>{const category=classify(msg.text());if(category&&diagnostics.length<20)diagnostics.push({phase,level:msg.type(),category});});
   page.on('pageerror',err=>{if(diagnostics.length<20)diagnostics.push({phase,level:'pageerror',category:classify(err.message)||err.name});});
   page.on('request',req=>{const m=classifyMetaRequest(req);if(m)events.push({phase,...m});});
   page.on('response',resp=>{const u=new URL(resp.url());if(resp.request().isNavigationRequest()&&u.origin===origin&&!resp.ok())nonOk=true;const m=classifyMetaRequest(resp.request());if(m)providerResponses.push({phase,...m,status:resp.status(),mime:(resp.headers()['content-type']||'').split(';')[0],length:Number(resp.headers()['content-length'])||null});});
   page.on('requestfailed',req=>{const m=classifyMetaRequest(req);if(m)providerFailures.push({phase,...m,reason:(req.failure()?.errorText||'').match(/^net::ERR_[A-Z_]+$/)?.[0]||'other'});});
   const cookies=async()=> (await context.cookies()).filter(c=>/^_fb[pc]$/.test(c.name)).map(cookieMetadata);
   item.fresh={requests:[...hosts.values()].filter(x=>metaHosts(x.host)).length,cookies:await cookies(),loaderCount:await page.locator('script[src*="connect.facebook.net"]').count()};
   const consent=async()=>{const c=(await context.cookies()).find(c=>c.name==='sscm_choice_v1');if(!c)return null;const p=JSON.parse(decodeURIComponent(c.value));return {policy:p.policy,flags:['preferences','statistics','marketing'].map(k=>p[k])};};
   assert.equal(item.fresh.loaderCount,0);assert.equal(item.fresh.cookies.length,0);assert.equal(item.fresh.requests,0);
   await page.getByRole('button',{name:'Customise',exact:true}).click();
   await page.getByRole('checkbox',{name:'Marketing — measure advertising and conversions.'}).check();
   phase='marketing';
   const nav=page.waitForNavigation({waitUntil:'domcontentloaded',timeout:20000});
   await page.getByRole('button',{name:'Save preferences',exact:true}).click();
   const response=await nav;if(!response?.ok()||nonOk)throw Error('Production unavailable; stop');
   item.marketingChoice=await consent();assert.deepEqual(item.marketingChoice,{policy:'4',flags:[false,false,true]});
   try{await page.locator('#sscm-meta-loader').waitFor({state:'attached',timeout:10000});await page.waitForRequest(req=>{const m=classifyMetaRequest(req);return m?.kind==='pixel'&&m.pageView&&m.correctPixel;},{timeout:18000}).catch(()=>{});}catch{}
   const sdkState=await page.evaluate(()=>{let count=null,correct=null;try{const pixels=window.fbq?.getState?.()?.pixels;if(Array.isArray(pixels)){count=pixels.length;correct=pixels.some(p=>String(p?.id)==='288910914152185');}}catch{}return {present:typeof window.fbq==='function',callMethod:typeof window.fbq?.callMethod==='function',queueLength:Array.isArray(window.fbq?.queue)?window.fbq.queue.length:null,allowed:window.SSCMMeta?.allowed()===true,registeredCount:count,correctPixelRegistered:correct};});
   item.marketing={sdkState,diagnostics:diagnostics.slice(),providerResponses:providerResponses.slice(),providerFailures:providerFailures.slice(),loaderCount:await page.locator('#sscm-meta-loader').count(),cookies:await cookies(),events:events.filter(e=>e.phase==='marketing')};
   // Always withdraw after a positive test; no lead or actual form submission.
   await page.getByRole('button',{name:'Privacy preferences',exact:true}).click();phase='withdrawal';
   const nav2=page.waitForNavigation({waitUntil:'domcontentloaded',timeout:20000});
   await page.getByRole('button',{name:'Reject all',exact:true}).click();
   const response2=await nav2;if(!response2?.ok()||nonOk)throw Error('Production unavailable; stop');
   item.withdrawal={selection:await consent(),loaderCount:await page.locator('#sscm-meta-loader').count(),cookies:await cookies(),events:events.filter(e=>e.phase==='withdrawal')};
   assert.deepEqual(item.withdrawal.selection,{policy:'4',flags:[false,false,false]});
   assert.equal(item.withdrawal.loaderCount,0);assert.equal(item.withdrawal.cookies.length,0);assert.equal(item.withdrawal.events.filter(e=>e.kind==='pixel').length,0);
   assert.equal(item.marketing.loaderCount,1);assert.equal(item.marketing.events.filter(e=>e.kind==='pixel'&&e.pageView&&e.correctPixel).length,1);
  });
 }else if(mode==='meta-baseline'){
  result.complete=await session('/',async({context,page,panel,item})=>{
   const markers=async()=>({scriptCount:await page.locator('script[src*="connect.facebook.net"],script[src*="fbevents.js"]').count(),imageCount:await page.locator('img[src*="facebook.com/tr"]').count(),cookieNames:(await context.cookies()).map(c=>c.name).filter(n=>/^_fb[pc]$/.test(n))});
   item.fresh=await markers();
   await page.getByRole('button',{name:'Customise',exact:true}).click();
   await page.getByRole('checkbox',{name:'Marketing — measure advertising and conversions.'}).check();
   await page.getByRole('button',{name:'Save preferences',exact:true}).click();
   await panel.waitFor({state:'hidden',timeout:10000});
   await page.waitForLoadState('domcontentloaded');
   item.afterMarketingChoice=await markers();
   await page.getByRole('button',{name:'Privacy preferences',exact:true}).click();
   await page.getByRole('button',{name:'Reject all',exact:true}).click();
   await panel.waitFor({state:'hidden',timeout:10000});
   item.afterWithdrawal=await markers();
  });
 }else if(mode==='normal-choices'||mode==='granular-reload'||mode==='statistics-reload'||mode==='marketing-reload'){
  result.complete=await session(path,async({context,page,panel,item})=>{
   const states=mode==='normal-choices'?[['reject',[false,false,false]],['accept',[true,true,true]]]:mode==='statistics-reload'?[['statistics',[false,true,false]]]:mode==='marketing-reload'?[['marketing',[false,false,true]]]:[['preferences',[true,false,false]],['marketing',[false,false,true]]];
   const choices=async()=>{const c=(await context.cookies()).find(c=>c.name==='sscm_choice_v1');if(!c)return null;const p=JSON.parse(decodeURIComponent(c.value));return ['preferences','statistics','marketing'].map(k=>p[k]);};
   item.choices=[];
   for(const [action,expected] of states){
    item.phase=action+'-open';
    if(!await panel.isVisible())await page.getByRole('button',{name:'Privacy preferences',exact:true}).click();
    if(action==='reject'||action==='accept')await page.getByRole('button',{name:action==='reject'?'Reject all':'Accept all',exact:true}).click();
    else{
     await page.getByRole('button',{name:'Customise',exact:true}).click();
     for(const [name,flag] of [['Preferences — remember optional site settings.',expected[0]],['Statistics — measure website usage.',expected[1]],['Marketing — measure advertising and conversions.',expected[2]]])await page.getByRole('checkbox',{name}).setChecked(flag);
     await page.getByRole('button',{name:'Save preferences',exact:true}).click();
    }
    item.phase=action+'-save';await panel.waitFor({state:'hidden',timeout:10000});assert.deepEqual(await choices(),expected);
    item.phase=action+'-reload';const response=await page.reload({waitUntil:'domcontentloaded',timeout:20000});
    if(!response||!response.ok()||page.url()!==origin+path){item.httpStatus=response?.status()||null;throw Error('Public route unavailable; stop');}
    assert.deepEqual(await choices(),expected);
    await page.getByRole('button',{name:'Privacy preferences',exact:true}).click();await page.getByRole('button',{name:'Customise',exact:true}).click();
    item.phase=action+'-restored';const restored=await page.locator('#sscm-root input[type=checkbox]').evaluateAll(e=>e.map(x=>x.checked));assert.deepEqual(restored,expected);
    item.choices.push({action,stored:expected,reloaded:restored});
    if((await context.cookies()).some(knownOptional))throw Error('Unexpected optional cookie on non-tracking route');
    // Close without modifying the restored selection; reopen toggles the visible panel.
    await page.getByRole('button',{name:'Privacy preferences',exact:true}).click();
   }
   await page.getByRole('button',{name:'Privacy preferences',exact:true}).click();
   await page.getByRole('button',{name:'Reject all',exact:true}).click();await panel.waitFor({state:'hidden',timeout:10000});assert.deepEqual(await choices(),[false,false,false]);
  });
 }else if(mode==='receipt-outage'){
  result.complete=await session(path,async({context,page,item})=>{
   await page.getByRole('button',{name:'Customise',exact:true}).click();await page.getByRole('checkbox',{name:'Preferences — remember optional site settings.'}).check();
   await context.setOffline(true);
   try{await page.getByRole('button',{name:'Save preferences',exact:true}).click();await page.getByText('Your preferences could not be recorded. Optional choices remain off.',{exact:true}).waitFor({timeout:9000});assert.equal((await context.cookies()).some(c=>c.name==='sscm_choice_v1'||knownOptional(c)),false);item.outageDenied=true;}
   finally{await context.setOffline(false);}
  });
 }else if(mode==='cold-cache'){
  for(const route of ['/','/privacy-policy/','/about/']){
   if(!await session(route,async({resp,item})=>{item.cacheHints=(await resp.headersArray()).filter(x=>['age','x-cache','x-litespeed-cache','cf-cache-status'].includes(x.name.toLowerCase())).map(h=>({name:h.name.toLowerCase(),status:/^[A-Za-z0-9 _,-]{1,50}$/.test(h.value)?h.value:'other'}));}))break;
   if(result.observations.at(-1).knownTrackingObserved){result.observations.at(-1).status='PARTIAL';break;}
  }
  result.complete=result.observations.length===3&&result.observations.every(x=>x.status==='PASS');
 }else{
  result.complete=await session(path,async({context,page,panel,item})=>{
   item.freshCookieMetadata=(await context.cookies()).map(cookieMetadata).filter(Boolean);
   await page.getByRole('button',{name:'Reject all',exact:true}).click();await panel.waitFor({state:'hidden',timeout:10000});
   assert.equal((await context.cookies()).some(knownOptional),false);
  });
 }
}finally{await browser.close();}
console.log(JSON.stringify(result,null,2));
if(!result.complete)process.exitCode=1;

import {createRequire} from 'node:module';
import assert from 'node:assert/strict';
const require=createRequire(import.meta.url);
const {chromium}=require('playwright');
const {cookieMetadata,requestMetadata}=require('../tools/browser-inventory.cjs');
const mode=process.argv[2],origin='https://sparksprint.ca',version='0.1.9',path='/cookie-policy/';
if(!['receipt-outage','cold-cache','inventory'].includes(mode))throw Error('Choose a documented, bounded mode.');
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
  try{assert.equal(item.assetCount,1);assert.equal(item.rootCount,1);await run({context,page,panel,item,resp});}catch{item.status='PARTIAL';item.reason='Expected functional evidence not established';}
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
 if(mode==='receipt-outage'){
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

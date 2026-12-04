import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
import {fixture} from './browser-fixture.mjs';
const require=createRequire(import.meta.url),{chromium}=require('playwright');
const origin='https://sscm.fixture.invalid',cookie='sscm_fixture',categories=['preferences','statistics','marketing'];
const results=[];const browser=await chromium.launch(process.env.CHROMIUM_EXECUTABLE?{executablePath:process.env.CHROMIUM_EXECUTABLE}:undefined);
async function check(id,callback){try{await callback();results.push({id,status:'PASS'});}catch(e){results.push({id,status:'FAIL',detail:e.message});}}
async function session(fn,{record=false,receiptOK=true,seed=null,policy='1'}={}){
  const context=await browser.newContext({viewport:{width:390,height:844}});
  const requests=[];let receiptCalls=0;
  await context.route('**/*',async route=>{const u=new URL(route.request().url());if(u.origin!==origin){requests.push(u.origin);return route.abort();}if(u.pathname==='/receipt'){receiptCalls++;return route.fulfill({status:receiptOK?200:503,contentType:'application/json',body:JSON.stringify(receiptOK?{success:true,data:{recorded:true}}:{success:false})});}return route.fulfill({contentType:'text/html; charset=utf-8',body:fixture('bar',100,'#153c66',{policy,record:record?{url:'/receipt',nonce:'fixture'}:null})});});
  const essential={name:'wordpress_logged_in_fixture',value:'synthetic',domain:'sscm.fixture.invalid',path:'/',secure:true,httpOnly:true,sameSite:'Lax'};
  await context.addCookies([essential,...(seed?[{name:cookie,value:encodeURIComponent(JSON.stringify(seed)),url:origin,secure:true,sameSite:'Lax'}]:[])]);
  const page=await context.newPage();try{await page.goto(origin+'/first');const panel=page.locator('#sscm-panel'),reopen=page.getByRole('button',{name:'Privacy preferences',exact:true});const read=async()=>{const found=(await context.cookies()).find(c=>c.name===cookie);return found?{cookie:found,choice:JSON.parse(decodeURIComponent(found.value))}:null;};const state=()=>page.evaluate(()=>window.__sscmFixtureConsent);const click=async id=>{await page.locator('#sscm-'+id).click();};const accept=async id=>{await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),click(id)]);};await fn({context,page,panel,reopen,read,state,click,accept,receiptCalls:()=>receiptCalls});assert.deepEqual(requests,[],'no external network requests in cookie-only fixture');assert.equal((await context.cookies()).find(c=>c.name===essential.name)?.value,'synthetic','essential cookie preserved');}finally{await context.close();}
}
const flags=(value)=>Object.fromEntries(categories.map(c=>[c,value]));
const stored=(values={})=>{const now=Math.floor(Date.now()/1000);return{policy:'1',at:now-10,until:now+3600,...flags(false),...values}};
try{
 await check('C01',()=>session(async f=>{await f.panel.waitFor({state:'visible'});assert.equal(await f.read(),null);for(const c of categories)assert.equal((await f.state())[c],'deny');}));
 await check('C02',()=>session(async f=>{await f.accept('reject');const r=await f.read();for(const c of categories)assert.equal(r.choice[c],false);await f.panel.waitFor({state:'hidden'});}));
 await check('C03',()=>session(async f=>{await f.accept('accept');for(const c of categories)assert.equal((await f.read()).choice[c],true);}));
 for(const [id,chosen] of [['C04','statistics'],['C05','marketing'],['C06','preferences']])await check(id,()=>session(async f=>{await f.click('customise');await f.page.locator('#sscm-'+chosen).check();await f.accept('save');const r=await f.read();for(const c of categories)assert.equal(r.choice[c],c===chosen);}));
 await check('C07',()=>session(async f=>{await f.accept('accept');await f.page.goto(origin+'/second');for(const c of categories)assert.equal((await f.state())[c],'allow');await f.panel.waitFor({state:'hidden'});}));
 await check('C08',()=>session(async f=>{await f.accept('accept');await f.reopen.click();await f.panel.waitFor({state:'visible'});await f.accept('reject');for(const c of categories)assert.equal((await f.read()).choice[c],false);}));
 for(const [id,seed] of [['C09',{...stored(flags(true)),until:Math.floor(Date.now()/1000)-5}],['C10',{...stored(flags(true)),policy:'old'}],['C11',{...stored(flags(true)),unknown:'fixture'}]])await check(id,()=>session(async f=>{await f.panel.waitFor({state:'visible'});for(const c of categories)assert.equal((await f.state())[c],'deny');},{seed}));
 await check('C14',()=>session(async f=>{await f.accept('reject');const r=await f.read();assert.equal(r.cookie.domain,'sscm.fixture.invalid');assert.equal(r.cookie.path,'/');assert.equal(r.cookie.secure,true);assert.equal(r.cookie.sameSite,'Lax');assert.ok(r.cookie.expires<=r.choice.until+1);}));
 await check('C18',()=>session(async f=>{await f.click('accept');await f.page.getByText('Your preferences could not be recorded. Optional choices remain off.',{exact:true}).waitFor();assert.equal(await f.read(),null);assert.equal(f.receiptCalls(),1);for(const c of categories)assert.equal((await f.state())[c],'deny');},{record:true,receiptOK:false}));
 await check('C28',()=>session(async f=>{await f.accept('accept');await f.reopen.click();await f.accept('reject');assert.equal((await f.context.cookies()).find(c=>c.name==='wordpress_logged_in_fixture')?.httpOnly,true);}));
}finally{await browser.close();}
console.log(JSON.stringify({scope:'isolated real Chromium; providers disabled; no production acceptance',results},null,2));
if(results.some(r=>r.status==='FAIL'))process.exitCode=1;

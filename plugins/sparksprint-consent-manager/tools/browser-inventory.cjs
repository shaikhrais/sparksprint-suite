'use strict';
// Owner-run public inventory. Never captures cookie values or request URLs.
// Usage: npm install --no-save playwright && npx playwright install chromium
// node tools/browser-inventory.cjs [fresh|reject|statistics|marketing|accept]
const ORIGIN='https://sparksprint.ca';
const ROUTES=['/','/free-website-seo-audit/','/contact-us/','/book-a-marketing-consultation/','/service-enquiry/'];
const MODES=new Set(['fresh','reject','statistics','marketing','accept']);
const domainMatch=(host,suffix)=>host===suffix||host.endsWith('.'+suffix);
function cookieMetadata(c){
  if(!c||!/^[-a-zA-Z0-9_.]{1,120}$/.test(c.name)||!/^\.?[a-z0-9.-]{1,253}$/i.test(c.domain)||typeof c.path!=='string'||c.path.length>160)return null;
  let provider='Unknown / review',category='unclassified';
  if(/^_ga(?:_|$)|^_gid$|^_gat(?:_|$)/.test(c.name)){provider='Google Analytics';category='statistics';}
  else if(/^_fbp$|^_fbc$/.test(c.name)){provider='Meta';category='marketing';}
  else if(/^_clck$|^_clsk$/.test(c.name)){provider='Microsoft Clarity';category='statistics';}
  else if(/^(googlesitekit_auth_nonce|g_state)$/.test(c.name)){provider='Google Identity / Site Kit';category='review';}
  else if(/^sscm_choice_v1$|^wp_consent_/.test(c.name)){provider='SparkSprint / WP Consent API';category='necessary';}
  else if(/^wordpress_(?:logged_in_|sec_|test_cookie$)|^wp_woocommerce_session_|^woocommerce_(?:cart_hash|items_in_cart)$/.test(c.name)){provider='WordPress / WooCommerce';category='necessary';}
  return {name:c.name,domain:c.domain,path:c.path,secure:c.secure===true,httpOnly:c.httpOnly===true,sameSite:c.sameSite||'unspecified',expiry:c.expires>0?Math.floor(c.expires):null,provider,category};
}
function requestMetadata(raw,type){
  let u;try{u=new URL(raw);}catch{return null;}
  if(!['http:','https:'].includes(u.protocol)||u.origin===ORIGIN)return null;
  const host=u.hostname.toLowerCase();let service='Unknown / review',category='unclassified';
  for(const [suffix,label,cat] of [['googletagmanager.com','Google tag','review'],['google-analytics.com','Google Analytics','statistics'],['analytics.google.com','Google Analytics','statistics'],['googlesyndication.com','Google ads endpoint / review','review'],['doubleclick.net','Google ads','marketing'],['googleadservices.com','Google ads','marketing'],['facebook.com','Meta','marketing'],['facebook.net','Meta','marketing'],['clarity.ms','Microsoft Clarity','statistics'],['youtube.com','YouTube','review'],['youtube-nocookie.com','YouTube','review'],['accounts.google.com','Google sign-in','review'],['gstatic.com','Google assets','review']])if(domainMatch(host,suffix)){service=label;category=cat;break;}
  return {host,type:String(type).slice(0,30),service,category};
}
async function run(mode){
  if(!MODES.has(mode))throw Error('Use one documented inventory mode.');
  const {chromium}=require('playwright');const browser=await chromium.launch();
  const result={origin:ORIGIN,mode,generated_at:new Date().toISOString(),complete:false,routes:[]};
  try{
    const context=await browser.newContext({viewport:{width:1366,height:900}});
    const page=await context.newPage();let hosts=new Map();
    page.on('request',r=>{const item=requestMetadata(r.url(),r.resourceType());if(item)hosts.set(item.host+'|'+item.type,item);});
    for(let i=0;i<ROUTES.length;i++){
      const path=ROUTES[i];hosts=new Map();
      const response=await page.goto(ORIGIN+path,{waitUntil:'domcontentloaded',timeout:20000});
      if(!response||!response.ok()||new URL(page.url()).origin!==ORIGIN||new URL(page.url()).pathname!==path){result.routes.push({path,status:response?.status()||null,error:'Public page unavailable or redirected; stopped without retry'});return result;}
      if(await page.locator('body.logged-in').count())throw Error('Inventory must be anonymous.');
      if(i===0&&mode!=='fresh'){
        const panel=page.getByRole('region',{name:'Your privacy choices'});await panel.waitFor({timeout:10000});
        if(mode==='statistics'||mode==='marketing'){
          await page.getByRole('button',{name:'Customise',exact:true}).click();
          await page.getByRole('checkbox',{name:mode==='statistics'?'Statistics — measure website usage.':'Marketing — measure advertising and conversions.'}).check();
          await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded',timeout:15000}),page.getByRole('button',{name:'Save preferences'}).click()]);
        }else await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded',timeout:15000}),page.getByRole('button',{name:mode==='accept'?'Accept all':'Reject all',exact:true}).click()]);
      }
      await page.waitForTimeout(5000);
      const cookies=(await context.cookies()).map(cookieMetadata).filter(Boolean);
      result.routes.push({path,status:response.status(),cookies,externalResources:[...hosts.values()]});
    }
    result.complete=true;return result;
  }finally{await browser.close();}
}
if(require.main===module)run(process.argv[2]||'fresh').then(r=>{console.log(JSON.stringify(r,null,2));if(!r.complete)process.exitCode=1;}).catch(e=>{console.error('Inventory unavailable:',String(e.message).split('\n')[0]);process.exitCode=1;});
module.exports={cookieMetadata,requestMetadata,domainMatch,ORIGIN,ROUTES};

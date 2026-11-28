'use strict';
// Runs against disposable local WordPress only, no production traffic.
const path=require('path'),fs=require('fs'),assert=require('assert');
const { chromium }=require(process.env.SS_PLAYWRIGHT_MODULE);
const origin='http://127.0.0.1:8088';
const output=process.env.SS_SCREENSHOT_DIR;
if(process.env.GITHUB_ACTIONS!=='true'||!output||!process.env.SS_SCREENSHOT_PASSWORD)throw Error('Disposable CI only');
fs.mkdirSync(output,{recursive:true});
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
 const roles=[['administrator','Administrator','admin'],['manager','Sales Manager','1'],['caller','Sales Staff','1'],['delivery','Service Delivery Staff','1'],['customer','Customer','1']];
 for(const [key,label,route] of roles){
  for(const [device,width,height] of [['desktop',1440,1000],['mobile',390,844]]){
   const context=await browser.newContext({viewport:{width,height},deviceScaleFactor:1});
   await context.route('**/*',request=>new URL(request.request().url()).origin===origin?request.continue():request.abort());
   try{
    const page=await context.newPage();await page.goto(origin+'/?ss_portal='+route,{waitUntil:'domcontentloaded'});
    await page.locator('#ss-portal-user-login').fill('ss-demo-'+key);
    await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
    await page.locator('#ss-portal-submit').click();
    await page.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});
    const title=await page.locator('.ss-app-title').innerText();assert(title.includes(label),title);
    assert(await page.locator('body.ss-portal-app').count()===1,'standalone application shell missing');
    assert(!(await page.locator('#wpadminbar').isVisible()),'WordPress toolbar visible');
    assert(await page.locator('.ss-portal__workspace-layout').count()===1,'workspace missing');
    const geometry=await page.evaluate(()=>({page:document.documentElement.scrollWidth,viewport:window.innerWidth}));
    assert(geometry.page<=geometry.viewport+1,'horizontal viewport overflow: '+JSON.stringify(geometry));
    await page.screenshot({path:path.join(output,key+'-'+device+'.png'),fullPage:true,animations:'disabled'});
    console.log('Verified '+key+' '+device+' from authenticated WordPress route');
   }finally{await context.close()}
  }
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});

'use strict';
// Disposable CI only; local import simulates an owner-selected synthetic image. No screen-capture automation.
if(process.env.GITHUB_ACTIONS!=='true'||!process.env.SS_PLAYWRIGHT_MODULE||!process.env.SS_SCREENSHOT_PASSWORD||!process.env.SS_SCREENSHOT_DIR){
 console.log('Screenshot browser fixture skipped outside disposable browser stage.');process.exit(0);
}
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),assert=require('assert'),fs=require('fs'),path=require('path');
const origin='http://127.0.0.1:8088',route=origin+'/wp-admin/tools.php?page=sparksprint-screenshot-pdf';
const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAUAAAADICAIAAAAWZq/8AAACqElEQVR4nO3dMWoCYRRG0SQKIgHbLCB7yP5xB7YuQwhiIbgBi8EiL1fPqaf4mstrfpj3r++ft6dzPOynJ8Bf+JgeADxOwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGsPX0gGG7z830BLjj9HtZ8pkLDGEChjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGMAFDmIAhTMAQJmAIEzCECRjCBAxhAoYwAUOYgCFMwBAmYAgTMIQJGMIEDGEChrBX/7XKwh9YwP/kAkOYgCFMwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAEPbqb6HP1830BLhju1r0St8FhjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGMAFDmIAhTMAQJmAIEzCECRjCBAxhAoYwAUOYgCFMwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGMAFDmIAhTMAQJmAIEzCECRjCBAxhAoYwAUOYgCFMwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGMAFDmIAhTMAQJmAIEzCECRjCBAxhAoYwAUOYgCFMwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGMAFDmIAhTMAQJmAIEzCECRjCBAxhAoYwAUOYgCFMwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGMAFDmIAhTMAQJmAIEzCECRjCBAxhAoYwAUOYgCFMwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAECZgCBMwhAkYwgQMYQKGMAFD2Hp6wLDt6jI9AR7nAkOYgCFMwBAmYAgTMIQJGMIEDGEChjABQ5iAIUzAECZgCBMwhN0AtlQOWmjf8VAAAAAASUVORK5CYII=','base64');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const owner=await browser.newContext({viewport:{width:1440,height:1000},acceptDownloads:true});
  await owner.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  const page=await owner.newPage();
  await page.goto(origin+'/?ss_portal=admin',{waitUntil:'domcontentloaded'});
  await page.locator('#ss-portal-user-login').fill('ss-demo-administrator');
  await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
  await page.locator('#ss-portal-submit').click();await page.locator('.ss-app-title').waitFor();
  const response=await page.goto(route,{waitUntil:'domcontentloaded'});assert(response&&response.ok(),'Owner screenshot workspace did not open');
  const box=page.locator('#ss-shot-workspace');await box.waitFor();
  const row=box.locator('[data-kind=workspace]').first();
  await row.locator('.ss-shot-selected').check();
  assert(await row.locator('.ss-shot-file').isDisabled(),'Privacy acknowledgment must gate import');
  await box.locator('#ss-shot-ack').check();
  let posts=0;page.on('request',r=>{if(r.method()==='POST')posts++;});
  await row.locator('.ss-shot-file').setInputFiles({name:'synthetic.png',mimeType:'image/png',buffer:png});
  await row.locator('.ss-shot-preview').waitFor({state:'visible'});
  assert((await row.locator('.ss-shot-row-status').innerText()).includes('320 × 200'),'Actual local image dimensions not recorded');
  assert(await row.locator('.ss-shot-preview').evaluate(el=>el.src.startsWith('blob:')),'Preview is not local Blob');
  await row.locator('.ss-shot-caption input').fill('Synthetic local fixture');
  const downloadPromise=page.waitForEvent('download');
  await box.locator('#ss-shot-download').click();
  const download=await downloadPromise;
  const file=path.join(process.env.SS_SCREENSHOT_DIR,'screenshot-synthetic-local.pdf');
  await download.saveAs(file);
  const pdf=fs.readFileSync(file).toString('latin1');
  assert(pdf.startsWith('%PDF-1.4')&&pdf.includes('/Count 1')&&pdf.includes('Synthetic local fixture')&&pdf.includes('Human-imported local image'),'Actual browser PDF download invalid');
  assert(posts===0,'Local import or PDF triggered a POST');
  await page.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'screenshot-workspace-desktop.png'),fullPage:true});
  await page.setViewportSize({width:390,height:844});
  const geometry=await page.evaluate(()=>({page:document.documentElement.scrollWidth,viewport:window.innerWidth}));
  assert(geometry.page<=geometry.viewport+1,'Screenshot workspace mobile overflow');
  await page.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'screenshot-workspace-mobile.png'),fullPage:true});
  await row.locator('.ss-shot-remove').click();assert(await box.locator('#ss-shot-download').isDisabled(),'Remove did not clear PDF selection');
  await owner.close();
  const customer=await browser.newContext({viewport:{width:1440,height:900}});
  await customer.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  const cp=await customer.newPage();await cp.goto(origin+'/?ss_portal=1');
  await cp.locator('#ss-portal-user-login').fill('ss-demo-customer');await cp.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
  await cp.locator('#ss-portal-submit').click();await cp.locator('.ss-app-title').waitFor();
  await cp.goto(route,{waitUntil:'domcontentloaded'});assert(await cp.locator('#ss-shot-workspace').count()===0,'Customer accessed private screenshot workspace');
  await customer.close();
  console.log('Screenshot real owner screen, local image import, browser PDF download, mobile geometry and customer denial verified; screen permission not automated.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});

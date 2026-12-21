'use strict';
// Full viewport recordings of the verified ERP in the disposable synthetic WordPress fixture.
// Never record a real credential, live customer record, or production session.
const fs=require('fs'),path=require('path'),assert=require('assert/strict');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE);
const origin='http://127.0.0.1:8088';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable'||!process.env.SS_SCREENSHOT_PASSWORD)throw Error('Disposable CI only');
const output=path.join(process.env.SS_SCREENSHOT_DIR,'motion-recordings');
fs.mkdirSync(output,{recursive:true});
const viewport={width:1920,height:1080};
async function protect(context){await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());}
async function capture(browser,state,name,action){
 const context=await browser.newContext({storageState:state,viewport,deviceScaleFactor:1,recordVideo:{dir:output,size:viewport},reducedMotion:'no-preference'});
 await protect(context);const page=await context.newPage();const video=page.video();
 try{await action(page);}finally{await context.close();}
 await video.saveAs(path.join(output,name+'.webm'));await video.delete();
}
async function pause(page,ms=1300){await page.waitForTimeout(ms);}
async function open(page,route){
 await page.goto(origin+route,{waitUntil:'load'});
 await page.locator('.ss-motion-settings').waitFor();
 await page.evaluate(()=>document.fonts.ready);
}
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const signin=await browser.newContext({viewport});await protect(signin);
  const page=await signin.newPage();await page.goto(origin+'/?ss_portal=admin');
  await page.locator('#ss-portal-user-login').fill('ss-demo-administrator');
  await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
  await page.locator('#ss-portal-submit').click();await page.locator('.ss-app-title').waitFor();
  assert((await page.locator('.ss-app-title').innerText()).includes('Administrator'));
  const state=await signin.storageState();await signin.close();
  await capture(browser,state,'01-full-screen-motion-settings',async page=>{
   await open(page,'/?ss_portal=admin');await pause(page,1800);
   const motion=page.locator('.ss-motion-settings');
   await motion.locator('summary').click();await pause(page,1800);
   await motion.getByRole('checkbox',{name:'Cards and widgets'}).uncheck();await pause(page,1000);
   await motion.getByRole('checkbox',{name:'All animations'}).uncheck();await pause(page,1100);
   await motion.getByRole('combobox',{name:'Speed'}).selectOption('fast');await pause(page,1200);
   assert.equal(await page.locator('html').getAttribute('data-ss-motion-all'),'off');
   await motion.getByRole('button',{name:'Reset defaults'}).click();await pause(page,1300);
   await motion.locator('summary').click();await pause(page,900);
   await page.locator('#ssrd-overview').scrollIntoViewIfNeeded();await pause(page,1500);
  });
  await capture(browser,state,'02-full-screen-component-animations',async page=>{
   await open(page,'/?ss_portal=admin');await pause(page,1200);
   const motion=page.locator('.ss-motion-settings');await motion.locator('summary').click();
   await motion.getByRole('combobox',{name:'Speed'}).selectOption('relaxed');
   await motion.locator('summary').click();await pause(page,900);
   await page.locator('.ss-portal__side-nav a').filter({hasText:'UI component library'}).click();
   await page.locator('#ssui-library').waitFor();await pause(page,1600);
   const dialog=page.locator('[data-ssks-family="Dialogs"]');await dialog.scrollIntoViewIfNeeded();await pause(page,950);
   await dialog.getByRole('button',{name:'Open',exact:true}).click();await pause(page,1800);
   await dialog.getByRole('button',{name:'Done'}).click();await pause(page,800);
   await page.locator('#ssks-cards').scrollIntoViewIfNeeded();await pause(page,1200);
   await page.locator('#ssks-charts').scrollIntoViewIfNeeded();await pause(page,1600);
   await page.locator('.ss-portal__side-nav a').filter({hasText:'Overview'}).first().click();
   await page.locator('#ssrd-overview').waitFor();await pause(page,1700);
  });
  console.log('Two 1920x1080 full viewport recordings created from actual fictional ERP workspace.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});

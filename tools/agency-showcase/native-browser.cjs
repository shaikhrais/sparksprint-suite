'use strict';
const assert=require('node:assert/strict'),{chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),path=require('node:path');
const origin='http://127.0.0.1:8088';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw new Error('Disposable CI only');
(async()=>{const browser=await chromium.launch({headless:true});try{
const ctx=await browser.newContext({viewport:{width:1200,height:900}});await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
const p=await ctx.newPage();
let response=await p.goto(origin+'/?ss_agency_showcase=index');assert.equal(response.status(),403);
await p.goto(origin+'/?ss_portal=admin');await p.locator('#ss-portal-user-login').fill('ss-demo-administrator');await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor();
await p.goto(origin+'/wp-admin/admin.php?page=ss-agency-showcase');await p.getByRole('link',{name:'Open HTML5 showroom'}).click();
assert.ok(p.url().includes('ss_agency_showcase=index'));await p.getByRole('heading',{name:'Make your next website feel like your business.'}).waitFor();
await p.locator('a[href*="ss_agency_showcase=clinic"]').click();assert.ok(p.url().includes('ss_agency_showcase=clinic'));
if(process.env.SS_SCREENSHOT_DIR)await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'native-showcase-clinic.png'),fullPage:true});
response=await p.goto(origin+'/?ss_agency_showcase=proposal');assert.equal(response.status(),200);assert.ok((response.headers()['cache-control']||'').includes('no-store'));
await p.locator('#project').fill('Fictional proposal');assert.ok((await p.locator('#p-title').textContent()).includes('Fictional'));
console.log('PASS: private native WordPress showroom, links and editable proposal');
await ctx.close();
}finally{await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});

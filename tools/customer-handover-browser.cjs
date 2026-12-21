'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),origin='http://127.0.0.1:8088',portal=origin+'/?ss_portal=1';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw Error('Disposable CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8'));
(async()=>{const browser=await chromium.launch({headless:true});const contexts=[];
async function open(name){const c=await browser.newContext({acceptDownloads:true,viewport:{width:1260,height:940}});contexts.push(c);
await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
const page=await c.newPage();await page.goto(portal);await page.locator('#ss-portal-user-login').fill(name);await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await page.locator('#ss-portal-submit').click();await page.locator('.ss-app-title').waitFor();return page;}
try{
const admin=await open(f.admin),a=await open(f.alpha),b=await open(f.beta),panel=a.locator('#ss-client-handover');
await panel.getByText('No reviewed inventory is currently shared.').waitFor();
await admin.goto(origin+'/wp-admin/edit.php?post_type=ss_customer_business&page=ss-customer-handover&business='+f.alpha_business);
await admin.locator('[name="items[website][state]"]').selectOption('pending');await admin.locator('[name="items[website][note]"]').fill('Fictional domain access review');await admin.locator('[name=confirm]').check();await admin.getByRole('button',{name:'Save private draft'}).click();
await admin.getByText(/Version 1 · Recorded/).waitFor();await a.reload();await panel.getByText('No reviewed inventory is currently shared.').waitFor();
await admin.locator('[name=confirm]').check();await admin.getByRole('button',{name:'Record and share this version'}).click();await admin.getByText(/Version 2 · Recorded/).waitFor();
await a.reload();await panel.getByText(/Fictional domain access review/).waitFor();assert.equal(await b.locator('#ss-client-handover').getByText(/Fictional domain access review/).count(),0);
const [download]=await Promise.all([a.waitForEvent('download'),panel.getByRole('button',{name:'Download exact inventory CSV'}).click()]);
const file=path.join(process.env.SS_SCREENSHOT_DIR,'fictional-handover-inventory.csv');await download.saveAs(file);assert.match(fs.readFileSync(file,'utf8'),/Fictional domain access review/);await panel.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-handover-inventory.png')});
await admin.locator('[name=confirm]').check();await admin.getByRole('button',{name:'Save private draft'}).click();await admin.getByText(/Version 3 · Recorded/).waitFor();await a.reload();await panel.getByText('No reviewed inventory is currently shared.').waitFor();
console.log('PASS: Actual administrator handover draft/share, exact owner CSV download, other customer isolation and newer draft hold.');
}finally{await Promise.all(contexts.map(c=>c.close()));await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});

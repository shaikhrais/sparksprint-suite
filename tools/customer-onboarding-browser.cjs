'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),origin='http://127.0.0.1:8088',portal=origin+'/?ss_portal=1';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw new Error('Disposable CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8'));
(async()=>{const browser=await chromium.launch({headless:true});let ctxs=[];
async function open(user){const c=await browser.newContext({viewport:{width:1260,height:930}});ctxs.push(c);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());const page=await c.newPage();await page.goto(portal);await page.locator('#ss-portal-user-login').fill(user);await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await page.locator('#ss-portal-submit').click();await page.locator('.ss-app-title').waitFor();return page}
try{
const a=await open(f.alpha),b=await open(f.beta),admin=await open(f.admin);
const box=a.locator('#ss-client-onboarding');await box.waitFor();
await box.locator('[name=goals]').fill('Fictional onboarding test - private A');await box.locator('[name=services]').fill('Website development');await box.locator('[name=confirm]').check();
await box.getByRole('button',{name:'Submit new briefing revision'}).click();await box.getByText('Status: submitted · Revision 1',{exact:true}).waitFor();
assert.equal(await b.locator('#ss-client-onboarding').locator('[name=goals]').inputValue(),'');
await admin.goto(origin+'/wp-admin/admin.php?page=ss-customer-onboarding&business='+f.alpha_business);
await admin.getByText('Fictional onboarding test - private A',{exact:true}).waitFor();
await admin.locator('[name=note]').fill('Please clarify the service scope');await admin.locator('[name=confirm]').check();await admin.getByRole('button',{name:'Request revision'}).click();
await admin.getByText('Status: revision_requested · Revision 1',{exact:true}).waitFor();
await a.reload();await box.getByText('Please clarify the service scope',{exact:true}).waitFor();
await box.locator('[name=services]').fill('Website development and SEO');await box.locator('[name=confirm]').check();await box.getByRole('button',{name:'Submit new briefing revision'}).click();
await box.getByText('Status: submitted · Revision 2',{exact:true}).waitFor();
await admin.reload();await admin.locator('[name=confirm]').check();await admin.getByRole('button',{name:'Approve brief'}).click();await admin.getByText('Status: approved · Revision 2',{exact:true}).waitFor();
await a.reload();await box.getByText('Status: approved · Revision 2',{exact:true}).waitFor();
if(process.env.SS_SCREENSHOT_DIR)await box.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-onboarding-brief.png')});
console.log('PASS: Native customer onboarding submission, revision, review and exact account isolation');
}finally{await Promise.all(ctxs.map(c=>c.close()));await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});

'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),origin='http://127.0.0.1:8088',portal=origin+'/?ss_portal=1',queue=origin+'/wp-admin/admin.php?page=ss-project-acceptance';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw new Error('Disposable CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8'));
(async()=>{const browser=await chromium.launch({headless:true});let ctxs=[];
async function open(user){const c=await browser.newContext({viewport:{width:1260,height:930}});ctxs.push(c);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());const p=await c.newPage();await p.goto(portal);await p.locator('#ss-portal-user-login').fill(user);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor();return p}
try{
const a=await open(f.alpha),b=await open(f.beta),admin=await open(f.admin);
await admin.goto(queue);
const create=admin.locator('form:has(button[value=create])');
await create.locator('[name=project]').fill(String(f.project_id));await create.locator('[name=business]').fill(String(f.alpha_business));await create.locator('[name=kind]').selectOption('delivery');
await create.locator('[name=title]').fill('Fictional homepage delivery');await create.locator('[name=summary]').fill('Customer-safe homepage preview');await create.locator('[name=criteria]').fill('Responsive homepage reviewed');await create.locator('[name=reference]').fill('Fictional verified preview record');
await Promise.all([admin.waitForURL(u=>u.searchParams.has('id')),create.getByRole('button',{name:'Create private draft'}).click()]);
const id=new URL(admin.url()).searchParams.get('id');assert.ok(id);
await a.goto(portal+'&ss_project_review='+id);const section=a.locator('#ss-portal-project-acceptance');assert.equal(await section.getByText('Fictional homepage delivery',{exact:true}).count(),0);
await admin.getByRole('button',{name:'Submit exact revision for customer review'}).click();await admin.getByText(/Awaiting customer review/).first().waitFor();
await a.reload();await section.getByRole('heading',{name:'Fictional homepage delivery'}).waitFor();
await b.goto(portal+'&ss_project_review='+id);assert.equal(await b.locator('#ss-portal-project-acceptance').getByText('Fictional homepage delivery',{exact:true}).count(),0);
await section.locator('[name=confirm]').check();await section.getByRole('button',{name:'Accept exact revision'}).click();await section.getByText(/Customer accepted exact revision/).first().waitFor();
assert.equal(await section.getByRole('button',{name:'Accept exact revision'}).count(),0);
await admin.reload();await admin.getByText(/Customer accepted exact revision/).first().waitFor();
if(process.env.SS_SCREENSHOT_DIR)await section.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-project-acceptance.png')});
console.log('PASS: Native project draft isolation, submitted exact milestone, customer acceptance and persistent admin history');
}finally{await Promise.all(ctxs.map(c=>c.close()));await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});

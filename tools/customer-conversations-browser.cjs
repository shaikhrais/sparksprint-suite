'use strict';
// Real native WordPress workflow; document fixture and browser only in existing disposable CI.
const assert=require('node:assert/strict'),fs=require('node:fs');
const origin='http://127.0.0.1:8088';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable'||
   !process.env.SS_ARTWORK_FIXTURES||!process.env.SS_PLAYWRIGHT_MODULE||
   typeof process.env.SS_SCREENSHOT_PASSWORD!=='string'||process.env.SS_SCREENSHOT_PASSWORD.length<20) throw Error('Disposable synthetic CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8'));
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE);
const portal=origin+'/?ss_portal=1',support=p=>p.locator('#ss-portal-support .ss-support-workspace');
const queue=id=>origin+'/wp-admin/admin.php?page=ss-support-conversations&ticket='+id;
async function login(ctx,user){
 const p=await ctx.newPage();await p.goto(portal);
 await p.locator('#ss-portal-user-login').fill(user);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
 await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});return p;
}
(async()=>{
const browser=await chromium.launch({headless:true});
const contexts=[];async function context(){const c=await browser.newContext({viewport:{width:1200,height:900}});contexts.push(c);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());return c;}
try{
 const a=await login(await context(),f.alpha),b=await login(await context(),f.beta),admin=await login(await context(),f.admin);
 await a.goto(portal);await support(a).waitFor();
 const subject='Fictional browser support ticket '+Date.now(),msg='Fictional initial private service question',reply='Fictional actual support response';
 const create=support(a).locator('form:has(input[name="action"][value="ss_support_create_customer"])');
 await create.getByLabel('Subject',{exact:true}).fill(subject);await create.getByLabel('Priority',{exact:true}).selectOption('high');
 await create.getByLabel('Message (plain text)',{exact:true}).fill(msg);
 await Promise.all([a.waitForURL(u=>u.searchParams.has('ss_support_ticket'),{timeout:20000}),create.getByRole('button',{name:'Create private ticket',exact:true}).click()]);
 const id=Number(new URL(a.url()).searchParams.get('ss_support_ticket'));assert.ok(Number.isSafeInteger(id)&&id>0);
 const thread=support(a).locator('.ss-support-thread');await thread.getByRole('heading',{name:subject,exact:true}).waitFor();
 assert.match(await thread.innerText(),/Ticket status: New · Priority: High/);assert.ok((await thread.innerText()).includes(msg));assert.match(await thread.innerText(),/No reply yet/);
 await b.goto(portal+'&ss_support_ticket='+id);assert.equal(await support(b).getByText(subject,{exact:true}).count(),0);assert.equal(await support(b).locator('.ss-support-thread').count(),0);
 await admin.goto(queue(id));const staff=admin.locator('.ss-support-thread');await staff.getByRole('heading',{name:subject,exact:true}).waitFor();
 await staff.getByLabel('Status',{exact:true}).selectOption('waiting');await staff.getByRole('button',{name:'Record support response',exact:true}).click();
 await staff.getByText('Status or priority updated (no reply text).',{exact:true}).waitFor();assert.match(await staff.innerText(),/No reply yet/);
 await staff.getByLabel('Message (plain text)',{exact:true}).fill(reply);await staff.getByLabel('Priority',{exact:true}).selectOption('normal');await staff.getByRole('button',{name:'Record support response',exact:true}).click();
 await staff.getByText(reply,{exact:true}).waitFor();assert.ok(!(await staff.innerText()).includes('No reply yet'));assert.match(await staff.innerText(),/Support replies\s+1/);
 await a.reload();await thread.getByText(reply,{exact:true}).waitFor();assert.match(await thread.innerText(),/Ticket status: Waiting · Priority: Normal/);
 await thread.getByLabel('Message (plain text)',{exact:true}).fill('Fictional customer follow-up');await thread.getByRole('button',{name:'Add private reply',exact:true}).click();
 await thread.getByText('Fictional customer follow-up',{exact:true}).waitFor();assert.match(await thread.innerText(),/Ticket status: Open/);
 await admin.goto(queue(id));await staff.getByLabel('Status',{exact:true}).selectOption('closed');await staff.getByRole('button',{name:'Record support response',exact:true}).click();
 await staff.getByText('Ticket status: Closed · Priority: Normal',{exact:true}).waitFor();
 await a.reload();await thread.getByText('This ticket is closed. Open a new ticket for further help.',{exact:true}).waitFor();assert.equal(await thread.getByRole('button',{name:'Add private reply',exact:true}).count(),0);
 await admin.goto(origin+'/?ss_portal=admin&ss_view=customer');assert.equal(await support(admin).count(),0);
 const guest=await(await context()).newPage();await guest.goto(portal+'&ss_support_ticket='+id);assert.equal(await support(guest).count(),0);
 console.log('PASS: native private customer support create, admin-only status/actual reply evidence, customer follow-up, closure, second-account isolation/admin preview/guest denial; no external messaging.');
}finally{await Promise.all(contexts.map(c=>c.close()));await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});

'use strict';
// Actual disposable WordPress customer report capture/review/read/download/print; no external services.
const assert=require('node:assert/strict'),fs=require('node:fs'),os=require('node:os'),path=require('node:path'),{pathToFileURL}=require('node:url');
const origin='http://127.0.0.1:8088',portal=origin+'/?ss_portal=1',admin=origin+'/wp-admin/admin.php?page=sparksprint-customer-reports';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable'||typeof process.env.SS_SCREENSHOT_PASSWORD!=='string'||
process.env.SS_SCREENSHOT_PASSWORD.length<20||!process.env.SS_ARTWORK_FIXTURES||!process.env.SS_PLAYWRIGHT_MODULE||!process.env.SS_SCREENSHOT_DIR)throw Error('Disposable synthetic CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8'));
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),temp=fs.mkdtempSync(path.join(os.tmpdir(),'ss-private-report-'));
async function login(ctx,name){const p=await ctx.newPage();await p.goto(portal,{waitUntil:'domcontentloaded'});await p.locator('#ss-portal-user-login').fill(name);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});return p;}
async function download(page,label){const [d]=await Promise.all([page.waitForEvent('download',{timeout:20000}),page.getByRole('button',{name:label,exact:true}).click()]);const file=path.join(temp,d.suggestedFilename());await d.saveAs(file);return{file,text:fs.readFileSync(file,'utf8')};}
function headers(res,code){assert.equal(res.status(),code);assert.match(res.headers()['cache-control']||'',/no-store/);assert.equal(res.headers()['x-frame-options'],'DENY');assert.match(res.headers()['content-security-policy']||'',/default-src 'none'/);}
(async()=>{
 const browser=await chromium.launch({headless:true}),contexts=[];
 async function ctx(){const c=await browser.newContext({acceptDownloads:true,viewport:{width:1440,height:900}});contexts.push(c);
 await c.route('**/*',route=>{const u=new URL(route.request().url());return u.origin===origin||['file:','data:','blob:','about:'].includes(u.protocol)?route.continue():route.abort()});return c;}
 try{
 const adminCtx=await ctx(),a=await login(adminCtx,f.admin);
 await a.goto(admin,{waitUntil:'domcontentloaded'});const capture=a.locator('form').filter({has:a.locator('input[name="verb"][value="capture"]')});
 await capture.locator('select[name="business"]').selectOption(String(f.alpha_business));await capture.locator('input[name="month"]').fill(f.month);
 await capture.locator('input[name="external[reach]"]').fill('0');await capture.locator('input[name="external[impressions]"]').fill('17');
 await capture.locator('input[name="source"]').fill('Synthetic monthly source reference');
 await capture.locator('input[name="external_confirm"]').check();await capture.locator('textarea[name="note"]').fill('=Synthetic customer-safe note');
 await Promise.all([a.waitForURL(url=>url.searchParams.has('report_id')),capture.getByRole('button',{name:'Capture immutable draft'}).click()]);
 const id=Number(new URL(a.url()).searchParams.get('report_id'));assert.ok(id>0);
 const share=a.locator('form').filter({has:a.locator('input[name="verb"][value="share"]')});
 const digest=await share.locator('input[name="digest"]').inputValue();assert.match(digest,/^[a-f0-9]{64}$/);
 const url=origin+'/?ss_monthly_service_report=1&report_id='+id;
 const review=await adminCtx.newPage();headers(await review.goto(url),200);assert.match(await review.locator('.report-header').innerText(),/Private unshared draft/);await review.close();
 const alphaCtx=await ctx(),alpha=await login(alphaCtx,f.alpha);
 headers(await alpha.goto(url),403);assert.equal(await alpha.locator('.report-header').count(),0);
 const betaCtx=await ctx(),beta=await login(betaCtx,f.beta);
 headers(await beta.goto(url),403);const guestCtx=await ctx(),guest=await guestCtx.newPage();headers(await guest.goto(url),403);
 await share.locator('input[name="confirm"]').check();
 await Promise.all([a.waitForNavigation({waitUntil:'domcontentloaded'}),share.getByRole('button',{name:'Share reviewed version internally'}).click()]);
 assert.match(await a.locator('.wrap').innerText(),/shared/);
 await alpha.goto(portal,{waitUntil:'domcontentloaded'});
 const list=alpha.locator('#ss-customer-monthly-reports');await list.waitFor({state:'visible'});
 const link=list.locator('a').filter({hasText:'Service report '+f.month+' · version 1'});assert.equal(await link.count(),1);
 headers(await alpha.goto(await link.getAttribute('href')),200);
 const body=await alpha.locator('body').innerText();assert.match(body,/Fictional artwork Alpha business/);assert.doesNotMatch(body,/Fictional artwork Beta business|Fictional internal brief/);assert.match(body,/Administrator-reviewed shared version/);
 assert.ok(body.includes('Administrator-entered source evidence')&&body.includes('Not available')&&body.includes('No verified provider dataset imported'));
 assert.ok(body.includes(digest)&&body.includes('=Synthetic customer-safe note'));
 const cell=alpha.locator('tr').filter({has:alpha.getByRole('rowheader',{name:'Reach',exact:true})});assert.match(await cell.innerText(),/\b0\b/);
 assert.match(await alpha.locator('tr').filter({has:alpha.getByRole('rowheader',{name:'Impressions',exact:true})}).innerText(),/\b17\b/);
 headers(await beta.goto(url),403);headers(await guest.goto(url),403);
 const csv=await download(alpha,'Download CSV');assert.ok(csv.file.endsWith('.csv')&&csv.text.includes(digest)&&csv.text.includes("'=Synthetic customer-safe note"));
 const html=await download(alpha,'Download HTML');assert.ok(html.file.endsWith('.html')&&html.text.includes(digest)&&!html.text.includes('_wpnonce')&&!html.text.includes('ss_customer_report_export'));
 const offline=await alphaCtx.newPage();await offline.goto(pathToFileURL(html.file).href);assert.match(await offline.locator('.report-header').innerText(),/Administrator-reviewed shared version/);
 assert.equal(await offline.getByRole('button',{name:'Print / Save as PDF'}).count(),1);
 // Chromium print-to-PDF uses the same downloaded HTML5 document and print CSS. Verify genuine PDF bytes.
 await offline.emulateMedia({media:'print'});
 const pdf=await offline.pdf({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-monthly-report.pdf'),format:'A4',printBackground:true});
 assert.equal(pdf.subarray(0,5).toString(),'%PDF-');assert.ok(pdf.length>1000);
 assert.equal(await offline.locator('.actions').isVisible(),false);await offline.close();
 await alpha.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-monthly-report-desktop.png'),fullPage:true});
 await alpha.setViewportSize({width:390,height:844});assert.ok(await alpha.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 await alpha.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-monthly-report-mobile.png'),fullPage:true});
 const withdraw=a.locator('form').filter({has:a.locator('input[name="verb"][value="withdraw"]')});await withdraw.locator('input[name="confirm"]').check();
 await Promise.all([a.waitForNavigation({waitUntil:'domcontentloaded'}),withdraw.getByRole('button',{name:'Withdraw this version'}).click()]);
 headers(await alpha.goto(url),403);await alpha.goto(portal);await alpha.locator('#ss-customer-monthly-reports').waitFor({state:'visible'});assert.equal(await alpha.locator('#ss-customer-monthly-reports a[href*="report_id='+id+'"]').count(),0);
 console.log(JSON.stringify({result:'PASS',nativeCustomerReport:true,exactAdminReview:true,ownerIsolation:true,actualCSV:true,actualHTML:true,actualBrowserPDF:true,withdrawal:true,mobile:true}));
 }finally{for(const c of contexts)await c.close();await browser.close();fs.rmSync(temp,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1)});

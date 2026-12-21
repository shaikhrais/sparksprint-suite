'use strict';
// Real browser and WordPress audit/export endpoints; synthetic HTTP responses only.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE);
const origin='http://127.0.0.1:8088';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable'||!process.env.SS_SCREENSHOT_PASSWORD)throw Error('Disposable CI only');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const ctx=await browser.newContext({viewport:{width:390,height:844},acceptDownloads:true,reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  const page=await ctx.newPage();
  await page.goto(origin+'/?ss_portal=admin',{waitUntil:'domcontentloaded'});
  await page.locator('#ss-portal-user-login').fill('ss-demo-administrator');
  await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
  await page.locator('#ss-portal-submit').click();
  await page.locator('.ss-app-title').waitFor({state:'visible'});
  // The heading is streamed before later owner workspace sections. Wait for the actual
  // performance section and completed document rather than counting an in-flight response.
  const native=page.locator('#ss-website-performance');
  await page.waitForLoadState('domcontentloaded');
  try { await native.waitFor({state:'visible',timeout:30000}); }
  catch(error) {
    if(process.env.SS_SCREENSHOT_DIR) await page.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'website-performance-missing-diagnostic.png'),fullPage:true});
    console.error('Performance section missing after document load:',page.url(),await page.locator('body').innerText().then(t=>t.slice(-1500)));
    throw error;
  }
  assert(await native.count()===1,'Native performance dashboard rendered once');
  assert.match(await native.locator('[data-sswa=score]').innerText(),/Not measured/);
  assert(await native.locator('.sswa-gauge').isVisible(),'Actual gauge rendered');
  const geometry=await page.evaluate(()=>({width:document.documentElement.scrollWidth,viewport:innerWidth}));
  assert(geometry.width<=geometry.viewport+1,'Native mobile width overflow');
  const received=[];
  page.on('response',r=>{
    if(r.request().method()!=='POST'||!r.url().endsWith('/wp-admin/admin-ajax.php'))return;
    const params=new URLSearchParams(r.request().postData()||'');
    if(params.get('action')!=='ss_website_run_batch')return;
    received.push(r.json().catch(()=>null));
  });
  const sitemapPost=page.waitForResponse(r=>r.request().method()==='POST'&&new URLSearchParams(r.request().postData()||'').get('action')==='ss_website_sitemap',{timeout:120000});
  await native.getByRole('button',{name:'Start & run full audit (pages + sitemap)',exact:true}).click();
  const sitemapResponse=await sitemapPost;
  assert(sitemapResponse.status()===303,'Full run reached real authorized sitemap action');
  await page.waitForURL(u=>u.pathname==='/wp-admin/tools.php'&&u.searchParams.get('page')==='sparksprint-website-performance',{timeout:30000});
  const panel=page.locator('#ss-website-performance');
  await panel.getByText(/Last checked: \d{4}-\d{2}-\d{2}/).waitFor({timeout:30000});
  assert(received.length>0,'Browser observed live batch responses');
  // Navigation after the last batch can discard its network body before the
  // asynchronous observer finishes. Assert the authoritative persisted result
  // after the authorized sitemap redirect, not arrival order of response bodies.
  const checked=Number(await panel.locator('[data-sswa=checked]').innerText());
  const selected=Number(await panel.locator('[data-sswa=selected]').innerText());
  assert(selected>0&&checked===selected,'Full page queue persisted after sitemap redirect');
  const batches=(await Promise.all(received)).filter(Boolean);
  assert(batches.some(batch=>batch.success&&batch.data.checked>0),'At least one successful batch response');
  for(const metric of ['notfound','other4xx','server5xx','redirects','other2xx','unavailable'])assert.equal(await panel.locator('[data-sswa='+metric+']').innerText(),'1','Persisted '+metric);
  assert.equal(await panel.locator('[data-sswa=score]').innerText(),'100/100','Synthetic healthy metadata page score only (not a live score)');
  await page.reload({waitUntil:'domcontentloaded'});
  assert.equal(await panel.locator('[data-sswa=notfound]').innerText(),'1');
  assert.match(await panel.locator('.sswa-table').last().innerText(),/SYNTHETIC performance notfound[\s\S]*HTTP 404 not found/);
  assert.match(await panel.innerText(),/wp-sitemap\.xml — HTTP 200; urlset \/ 1 loc entries/);
  assert.equal(await panel.locator('[data-sswa=score]').innerText(),'100/100');
  assert.equal(await panel.locator('[data-sswa-gauge=score]').getAttribute('stroke-dasharray'),'100 100');
  const downloads={};
  for(const [kind,button] of [['html','Download full HTML report'],['csv','Download CSV']]){
    const [download]=await Promise.all([page.waitForEvent('download'),panel.getByRole('button',{name:button,exact:true}).click()]);
    assert.match(download.suggestedFilename(),new RegExp('^sparksprint-audit-.*\\.'+kind+'$'));
    downloads[kind]=fs.readFileSync(await download.path(),'utf8');
    assert.match(downloads[kind],/SYNTHETIC performance notfound/);
    assert.match(downloads[kind],/HTTP 404 not found/);
    assert.match(downloads[kind],/wp-sitemap\.xml/);
    assert.match(downloads[kind],/Scope status/);
  }
  assert.match(downloads.html,/<!doctype html>/i);assert.match(downloads.csv,/Metadata checklist/);
  const [reportPage]=await Promise.all([ctx.waitForEvent('page'),panel.getByRole('button',{name:'Export current full PDF',exact:true}).click()]);
  await reportPage.waitForLoadState('domcontentloaded');
  await reportPage.getByRole('heading',{name:'Website health report',exact:true}).waitFor();
  assert(await reportPage.getByRole('button',{name:'Print / Save as PDF',exact:true}).isVisible());
  assert.match(await reportPage.locator('main').innerText(),/SYNTHETIC performance notfound/);
  assert.match(await reportPage.locator('main').innerText(),/WordPress operational checks/);
  assert.match(await reportPage.locator('main').innerText(),/Homepage and lead readiness/);
  await reportPage.emulateMedia({media:'print'});
  assert.equal(await reportPage.locator('.toolbar').isVisible(),false,'Print controls excluded from PDF');
  const pdf=await reportPage.pdf({printBackground:true,preferCSSPageSize:true});
  assert.match(pdf.subarray(0,8).toString(),/^%PDF-1\.[0-9]$/);
  assert(pdf.length>10000,'Real rendered browser PDF');
  if(process.env.SS_SCREENSHOT_DIR){fs.writeFileSync(path.join(process.env.SS_SCREENSHOT_DIR,'website-audit-synthetic.pdf'),pdf);await reportPage.emulateMedia({media:'screen'});await reportPage.setViewportSize({width:1440,height:1000});await reportPage.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'website-audit-html5-preview.png')});}
  await reportPage.close();
  const saved=panel.getByRole('button',{name:'Export saved PDF',exact:true});
  assert(await saved.count()>=2,'Page and sitemap reports retained');
  await saved.first().locator('..').getByRole('combobox',{name:'Report section'}).selectOption({label:'Sitemap and robots'});
  const [historyPage]=await Promise.all([ctx.waitForEvent('page'),saved.first().click()]);
  await historyPage.waitForLoadState('domcontentloaded');
  await historyPage.getByRole('heading',{name:'Sitemap and robots',exact:true}).waitFor();
  assert.match(await historyPage.locator('main').innerText(),/wp-sitemap\.xml/);
  assert.doesNotMatch(await historyPage.locator('main').innerText(),/Homepage and lead readiness/);
  const historyPdf=await historyPage.pdf({printBackground:true,preferCSSPageSize:true});
  assert.match(historyPdf.subarray(0,8).toString(),/^%PDF-1\.[0-9]$/);
  await historyPage.close();
  const refresh=panel.getByRole('button',{name:'Refresh and save local evidence',exact:true});
  await refresh.click();
  await page.getByText('Local evidence refresh: All local evidence',{exact:true}).waitFor({timeout:30000});

  if(process.env.SS_SCREENSHOT_DIR){
    await page.goto(origin+'/?ss_portal=admin',{waitUntil:'domcontentloaded'});
    await native.locator('[data-sswa=notfound]').waitFor({state:'visible'});
    assert.equal(await native.locator('[data-sswa=notfound]').innerText(),'1','Native dashboard refreshed persisted result');
    await native.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'performance-synthetic-mobile.png'),animations:'disabled'});
    await page.setViewportSize({width:1440,height:1000});
    await native.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'performance-synthetic-desktop.png'),animations:'disabled'});
  }
  const guest=await browser.newContext({viewport:{width:390,height:844},reducedMotion:'reduce'});
  try{
    await guest.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
    const access=await guest.newPage();
    await access.goto(origin+'/?ss_website_dashboard=1',{waitUntil:'domcontentloaded'});
    assert.equal(new URL(access.url()).pathname,'/wp-login.php','Guest uses native WordPress authentication');
    assert(await access.getByRole('heading',{name:'Website Audit Dashboard'}).isVisible(),'Branded audit login visible');
    assert.equal(await access.locator('#ss-website-performance').count(),0,'Guest sees no report');
    const bounds=await access.evaluate(()=>({w:document.documentElement.scrollWidth,v:innerWidth}));
    assert(bounds.w<=bounds.v+1,'Mobile login does not overflow viewport');
    if(process.env.SS_SCREENSHOT_DIR)await access.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'website-audit-login-mobile.png')});
    await access.locator('#user_login').fill('ss-demo-administrator');
    await access.locator('#user_pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
    await access.locator('#wp-submit').click();
    await access.waitForURL(u=>u.pathname==='/wp-admin/tools.php'&&u.searchParams.get('page')==='sparksprint-website-performance');
    assert(await access.locator('#ss-website-performance').isVisible(),'Authorized administrator reaches protected dashboard');
  }finally{await guest.close();}
  const customer=await browser.newContext({viewport:{width:390,height:844},reducedMotion:'reduce'});
  try{
    await customer.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
    const denied=await customer.newPage();await denied.goto(origin+'/?ss_portal=1',{waitUntil:'domcontentloaded'});
    await denied.locator('#ss-portal-user-login').fill('ss-demo-customer');
    await denied.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
    await denied.locator('#ss-portal-submit').click();
    await denied.locator('.ss-app-title').waitFor();
    const denial=await denied.goto(origin+'/?ss_website_dashboard=1',{waitUntil:'domcontentloaded'});
    assert.equal(denial.status(),403,'Customer remains denied');
    assert(await denied.getByRole('heading',{name:'Administrator access required'}).isVisible());
    assert(await denied.getByRole('link',{name:'Sign out and switch account'}).isVisible());
    assert.equal(await denied.locator('#ss-website-performance').count(),0,'No report data in denied page');
    const oldLink=await denied.goto(origin+'/wp-admin/tools.php?page=sparksprint-website-performance',{waitUntil:'domcontentloaded'});
    assert.equal(oldLink.status(),403,'Old audit link reaches friendly denial without disclosure');
    if(process.env.SS_SCREENSHOT_DIR)await denied.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'website-audit-denied-mobile.png')});
  }finally{await customer.close();}
  console.log('Performance browser verified: native gauge, authorized full run, live batch counters, synthetic 404/4xx/5xx/redirect/2xx/unavailable results, sitemap, persistent reload, styled HTML/CSV and native HTML5 PDF exports. No network transport.');
 }finally{await ctx.close();await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});

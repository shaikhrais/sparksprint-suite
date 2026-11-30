'use strict';
// Isolated browser fixture: serves artificial owner workspace HTML on loopback only.
// No production site, WordPress account, provider or network dependency is used.
if(process.env.SS_PARTIAL_BROWSER!=='1'){console.log('Partial navigation browser fixture skipped; set SS_PARTIAL_BROWSER=1');process.exit(0);}
const assert=require('node:assert/strict');
const fs=require('node:fs');const http=require('node:http');const path=require('node:path');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE||'playwright');
const script=fs.readFileSync(path.join(__dirname,'../assets/partial-nav.js'),'utf8');
const requests=[];let mismatch=false,delayed=false;
function fixture(url,session){
 const workspace=url.searchParams.get('ss_workspace')||'overview';
 const status=url.searchParams.get('ss_filter_status')||'all',report=url.searchParams.get('ss_report_period')||'';
 const escape=s=>String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
 const hidden=`<input type="hidden" name="ss_portal" value="admin"><input type="hidden" name="ss_workspace" value="${escape(workspace)}">`;
 return `<!doctype html><html><head><title>${escape(workspace)} - Test</title><script>window.fullLoad=Date.now();window.fetchedScriptRuns=0;window.readyCount=0;document.addEventListener('ss-portal-content-ready',()=>window.readyCount++);</script></head><body><div class="ss-portal__workspace-layout"><nav class="ss-portal__side-nav"><a href="/?ss_portal=admin&ss_workspace=overview">Overview</a><a href="/?ss_portal=admin&ss_workspace=founder">Founder</a><a href="/?ss_portal=admin&ss_workspace=components">Components</a></nav>
 <main tabindex="-1" id="ss-portal-content" data-ss-partial-session="${session}" data-ss-partial-workspace="${escape(workspace)}" data-ss-partial-get-keys="ss_filter_status ss_report_period ss_token ss_action"><h1 class="ss-app-title">${escape(workspace)}</h1><output id="current-filter">${escape(status)}:${escape(report)}</output>
 <form id="filter" method="get" action="/" data-ss-partial-get>${hidden}<select name="ss_filter_status" id="filter-status"><option value="all" ${status==='all'?'selected':''}>All</option><option value="active" ${status==='active'?'selected':''}>Active</option><option value="slow" ${status==='slow'?'selected':''}>Slow</option></select><button id="filter-submit" type="submit">Filter</button></form>
 <form id="named" method="get" action="/" data-ss-partial-get>${hidden}<button type="submit" name="ss_report_period" value="month" id="named-btn">Month</button></form>
 <form id="dirty" method="post" action="/mutate"><input id="dirty-value" name="value"></form>
 <form id="native-post" method="post" action="/" data-ss-partial-get>${hidden}<button type="submit">native</button></form>
 <form id="native-file" method="get" action="/" data-ss-partial-get>${hidden}<input type="file" name="ss_filter_status"><button>native</button></form>
 <form id="native-password" method="get" action="/" data-ss-partial-get>${hidden}<input type="password" name="ss_filter_status"><button>native</button></form>
 <form id="native-unknown" method="get" action="/" data-ss-partial-get>${hidden}<input type="hidden" name="unknown" value="1"><button>native</button></form>
 <form id="native-secret" method="get" action="/" data-ss-partial-get>${hidden}<input type="hidden" name="ss_token" value="1"><button>native</button></form>
 <form id="native-action" method="get" action="/" data-ss-partial-get>${hidden}<input type="hidden" name="ss_action" value="sign"><button>native</button></form>
 <form id="native-unmarked" method="get" action="/">${hidden}<button>native</button></form>
 <form id="native-override" method="get" action="/" data-ss-partial-get>${hidden}<button formmethod="post">native</button></form>
 <form id="native-duplicate" method="get" action="/" data-ss-partial-get>${hidden}<input type="hidden" name="ss_filter_status" value="all"><input type="hidden" name="ss_filter_status" value="active"><button>native</button></form>
 <form id="native-external" method="get" action="https://unreachable.invalid/" data-ss-partial-get>${hidden}<button>native</button></form>
 <form id="native-checkout" method="get" action="/checkout" data-ss-partial-get>${hidden}<button>native</button></form>
 <button id="refresh" type="button" data-ss-partial-refresh>Refresh button</button><a id="refresh-link" data-ss-partial-refresh href="${escape(url.pathname+url.search)}">Refresh link</a>
 <a href="#anchor" id="anchor-link">Go to anchor</a><div style="height:1400px"></div><h2 id="anchor" tabindex="-1">Anchor</h2><div style="height:800px"></div>
 <script>window.fetchedScriptRuns++;</script></main></div><script>${script}</script></body></html>`;
}
const server=http.createServer((req,res)=>{
 const url=new URL(req.url,'http://127.0.0.1');
 const isFetch=req.headers['sec-fetch-dest']==='empty'||req.headers.accept==='text/html';
 requests.push({method:req.method,url:req.url,isFetch});
 if(req.method!=='GET'){res.writeHead(405);res.end('Never submit mutations in this fixture');return;}
 if(url.pathname!=='/'){res.writeHead(404);res.end('not found');return;}
 const send=()=>{
  if(res.destroyed)return;
  const session=mismatch&&isFetch?'changed-session':'fixture-owner-session';
  res.writeHead(200,{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'});res.end(fixture(url,session));
 };
 if(delayed&&isFetch&&url.searchParams.get('ss_filter_status')==='slow')setTimeout(send,450);else send();
});
async function ready(page,expected){await page.waitForFunction(n=>window.readyCount>=n,expected);}
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const origin='http://127.0.0.1:'+server.address().port;
 const executable=process.env.SS_CHROMIUM_EXECUTABLE||(!process.env.SS_PLAYWRIGHT_MODULE&&fs.existsSync('/usr/bin/chromium')?'/usr/bin/chromium':undefined);
 let browser;
 try{
  browser=await chromium.launch({headless:true,...(executable?{executablePath:executable}:{}),args:['--no-sandbox']});
  const context=await browser.newContext({viewport:{width:1200,height:700}});
  await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
  const page=await context.newPage(),start=origin+'/?ss_portal=admin&ss_workspace=overview';
  await page.goto(start);assert.equal(await page.evaluate(()=>window.fetchedScriptRuns),1);
  const historyLength=await page.evaluate(()=>history.length);
  await page.evaluate(()=>window.testSentinel='stays');
  await page.locator('#filter-status').selectOption('active');await page.locator('#filter-submit').click();await ready(page,1);
  assert.equal(new URL(page.url()).searchParams.get('ss_filter_status'),'active');
  assert.equal(await page.locator('#current-filter').textContent(),'active:');
  assert.equal(await page.locator('#filter-status').inputValue(),'active');
  assert.equal(await page.evaluate(()=>history.length),historyLength+1);
  assert.equal(await page.evaluate(()=>window.testSentinel),'stays');
  assert.equal(await page.evaluate(()=>window.fetchedScriptRuns),1,'fetched scripts never execute');
  await page.locator('#named-btn').click();await ready(page,2);
  assert.equal(new URL(page.url()).searchParams.get('ss_report_period'),'month');
  assert.equal(await page.locator('#current-filter').textContent(),'all:month');
  const beforeRefresh=await page.evaluate(()=>history.length);
  await page.evaluate(()=>{window.scrollTo(0,400);document.getElementById('refresh').focus({preventScroll:true});document.getElementById('refresh').click();});await ready(page,3);
  assert.equal(await page.evaluate(()=>history.length),beforeRefresh,'refresh adds no history entry');
  assert.equal(await page.evaluate(()=>document.activeElement.id),'refresh','refresh restores focus');
  assert.equal(await page.evaluate(()=>window.scrollY),400,'refresh preserves scroll');
  await page.locator('#refresh-link').click();await ready(page,4);
  assert.equal(await page.evaluate(()=>history.length),beforeRefresh);
  assert.equal(await page.locator('#current-filter').textContent(),'all:month');
  // Inspect interception without submitting unsafe/native forms or touching external sites.
  const excluded=await page.evaluate(()=>{
   const rows=[];
   const listener=e=>{rows.push([e.target.id,e.defaultPrevented]);e.preventDefault();};
   document.addEventListener('submit',listener);
   for(const form of document.querySelectorAll('form[id^=native-]'))form.dispatchEvent(new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:form.querySelector('button')}));
   document.removeEventListener('submit',listener);return rows;
  });
  assert(excluded.length>=10&&excluded.every(r=>r[1]===false),'unsafe/non-opted forms remain native');
  // Dirty business edits must prevent refresh and preserve browser back-state when cancelled.
  await page.locator('#dirty-value').fill('keep my draft');
  page.once('dialog',d=>d.dismiss());await page.locator('#refresh').click();
  assert.equal(await page.locator('#dirty-value').inputValue(),'keep my draft');
  assert.equal(await page.evaluate(()=>window.readyCount),4);
  const backDialog=new Promise(resolve=>page.once('dialog',async d=>{await d.dismiss();resolve();}));await page.evaluate(()=>history.back());await backDialog;
  await page.waitForURL('**/*ss_report_period=month');
  assert.equal(await page.locator('#dirty-value').inputValue(),'keep my draft','cancelled back keeps current draft');
  // A second navigation while an earlier GET is loading supersedes it; stale results do not apply.
  await page.goto(start);await page.evaluate(()=>window.testSentinel='stays');delayed=true;
  await page.locator('#filter-status').selectOption('slow');await page.locator('#filter-submit').click();
  await page.locator('#named-btn').click();await ready(page,1);
  await page.waitForTimeout(500);assert.equal(await page.locator('#current-filter').textContent(),'all:month');
  assert.equal(await page.evaluate(()=>window.readyCount),1,'superseded response is ignored');
  // A user edit begun while a request is loading is not wiped by the delayed response.
  await page.goto(start);let dismissed=false;page.once('dialog',d=>{dismissed=true;return d.dismiss();});
  await page.locator('#filter-status').selectOption('slow');await page.locator('#filter-submit').click();
  await page.locator('#dirty-value').fill('typed while loading');await page.waitForTimeout(600);
  assert.equal(dismissed,true,'late dirty guard confirms before replacement');
  assert.equal(await page.locator('#dirty-value').inputValue(),'typed while loading');
  assert.equal(page.url(),start);
  // Invalid role/session marker falls back to a normal document navigation.
  await page.goto(start);await page.evaluate(()=>window.testSentinel='stays');mismatch=true;
  await page.locator('#filter-status').selectOption('active');await page.locator('#filter-submit').click();
  await page.waitForFunction(()=>!window.testSentinel&&window.readyCount===0&&document.querySelector('#current-filter').textContent==='active:');
  assert.equal(new URL(page.url()).searchParams.get('ss_filter_status'),'active');
  assert(requests.filter(r=>r.isFetch).length>=7&&requests.every(r=>r.method==='GET'));
  await context.close();console.log('Partial navigation: synthetic GET, refresh, native exclusions, dirty guard, abort and session-fallback browser fixtures passed.');
 }finally{if(browser)await browser.close();await new Promise(resolve=>server.close(resolve));}
})().catch(e=>{console.error(e);process.exitCode=1;});

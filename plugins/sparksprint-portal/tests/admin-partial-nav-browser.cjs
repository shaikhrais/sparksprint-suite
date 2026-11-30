'use strict';
// Local synthetic browser fixture. No live WordPress, external request, or provider data.
if (process.env.SS_ADMIN_PARTIAL_BROWSER !== '1') { console.log('Admin partial browser fixture reserved for the isolated browser-test job'); process.exit(0); }
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const http=require('node:http');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE||'playwright');
const script=fs.readFileSync(path.join(__dirname,'../assets/admin-partial-nav.js'),'utf8');
const recordTable=fs.readFileSync(path.join(__dirname,'../assets/record-table.js'),'utf8');
const logs=[];let origin='';
const slugs=['module-a','module-b','module-c','bad-session','bad-content','bad-script','bad-asset','bad-redirect','slow'];
const route=slug=>origin+'/wp-admin/admin.php?page='+slug;
const htmlEscape=s=>s.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
function pageHtml(slug,{token='fixture-session',asset=false,unsafe='',marker=true}={}){
 const list=slugs.map(route);const meta=marker?`<meta name="ss-admin-partial" content="${token}" data-ss-route="/wp-admin/admin.php?page=${slug}" data-ss-routes="${htmlEscape(JSON.stringify(list))}">`:'';
 const links=slugs.map(x=>`<li id="menu-${x}" class="${x===slug?'current':'wp-not-current-submenu'}"><a ${x===slug?'aria-current="page"':''} href="${route(x)}">${x}</a></li>`).join('');
 return `<!doctype html><html lang="en"><head><title>${slug} fixture</title>${meta}<link rel="stylesheet" href="/fixture.css"><script>window.fixtureBoot=(window.fixtureBoot||0)+1;</script>${asset?'<script src="/trap-script.js"></script>':''}</head><body class="ss-backend-ui"><ul id="adminmenu">${links}</ul><div id="wpbody-content"><div id="screen-meta"><p>Fixed native screen controls</p></div><div id="screen-meta-links"><button type="button">Help</button></div><main><h1>${slug}</h1><form method="post" action="${origin}/wp-admin/admin-post.php" enctype="multipart/form-data"><input name="fixture-name" value="${slug}"><input name="fixture-file" type="file"><button type="submit">Native POST</button></form><table data-ss-record-table="Fixture records" data-ss-record-columns="0"><thead><tr><th>Name</th></tr></thead><tbody><tr><td>${slug} row</td></tr></tbody></table>${unsafe}<a id="native-third-party" href="${origin}/wp-admin/admin.php?page=unlisted">Native third-party</a><a id="native-action" href="${route('module-b')}&amp;action=fixture">Native query action</a></main></div><script src="/record-table.js"></script><script src="/admin-partial-nav.js"></script></body></html>`;
}
function send(res,status,type,body){res.writeHead(status,{'Content-Type':type,'Cache-Control':'no-store'});res.end(body);}
const server=http.createServer((req,res)=>{
 const u=new URL(req.url,origin||'http://127.0.0.1');
 const kind=req.headers['sec-fetch-dest']==='document'?'document':req.headers['sec-fetch-dest']==='empty'?'fetch':req.headers['sec-fetch-dest']||'other';
 logs.push({path:u.pathname,query:u.search,method:req.method,kind});
 if(u.pathname==='/admin-partial-nav.js')return send(res,200,'text/javascript',script);
 if(u.pathname==='/record-table.js')return send(res,200,'text/javascript',recordTable);
 if(u.pathname==='/fixture.css')return send(res,200,'text/css','body{font-family:sans-serif} .screen-reader-text{position:absolute;clip:rect(0,0,0,0)}');
 if(u.pathname==='/trap-script.js')return send(res,200,'text/javascript',"fetch('/trap')");
 if(u.pathname==='/trap'||u.pathname==='/missing-image')return send(res,404,'text/plain','not expected');
 if(u.pathname==='/wp-login.php')return send(res,200,'text/html','<!doctype html><title>Login</title><h1>Signed out</h1>');
 if(u.pathname==='/wp-admin/admin-post.php') { req.resume();return send(res,200,'text/html','<!doctype html><title>Native POST result</title><h1>Native POST completed</h1>'); }
 const slug=u.searchParams.get('page');
 if(!slug||!slugs.includes(slug)||u.searchParams.has('action'))return send(res,200,'text/html','<!doctype html><title>Native destination</title><h1>Native destination</h1>');
 if(slug==='bad-redirect'){res.writeHead(302,{Location:'/wp-login.php'});return res.end();}
 let options={};
 if(kind==='fetch') {
  if(slug==='bad-session')options.token='changed-session';
  if(slug==='bad-content')options.unsafe='<img src="/missing-image" onerror="fetch(\'/trap\')">';
  if(slug==='bad-script')options.unsafe='<script>fetch(\'/trap\')</script>';
  if(slug==='bad-asset')options.asset=true;
 }
 const body=pageHtml(slug,options);
 if(slug==='slow'&&kind==='fetch')return setTimeout(()=>send(res,200,'text/html',body),500);
 return send(res,200,'text/html; charset=utf-8',body);
});
(async()=>{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));origin='http://127.0.0.1:'+server.address().port;
 let browser;
 try {
  const option={headless:true};if(process.env.SS_CHROMIUM_PATH)option.executablePath=process.env.SS_CHROMIUM_PATH;
  browser=await chromium.launch(option);const context=await browser.newContext();
  await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  const p=await context.newPage();let count=0;
  const pageSlug=async slug=>{await p.goto(route(slug));await p.getByRole('heading',{name:slug,exact:true}).waitFor();await p.locator('.ss-record-toolbar').waitFor();await p.evaluate(()=>{window.ssFixturePersistent='initial';window.ssFixtureRehydration=0;document.addEventListener('ss-portal-content-ready',()=>window.ssFixtureRehydration++);});};
  const clicked=async slug=>{await p.locator('#menu-'+slug+' > a').click();await p.getByRole('heading',{name:slug,exact:true}).waitFor();};
  const filtered=(mark,slug,kind)=>logs.slice(mark).filter(r=>r.path==='/wp-admin/admin.php'&&r.query==='?page='+slug&&r.kind===kind);
  const logPass=label=>{console.log('PASS '+label);count++;};
  await pageSlug('module-a');let mark=logs.length;await clicked('module-b');
  assert.equal(p.url(),route('module-b'));assert.equal(await p.title(),'module-b fixture');
  assert.equal(await p.evaluate(()=>window.ssFixturePersistent),'initial');assert.equal(await p.evaluate(()=>window.fixtureBoot),1);
  assert.equal(await p.evaluate(()=>window.ssFixtureRehydration),1);assert.equal(await p.locator('#menu-module-b a').getAttribute('aria-current'),'page');
  assert.equal(await p.locator('.ss-record-toolbar').count(),1);assert.equal(await p.locator('input[name=fixture-name]').inputValue(),'module-b');
  assert.equal(filtered(mark,'module-b','fetch').length,1);assert.equal(filtered(mark,'module-b','document').length,0);
  logPass('same-session authorized GET swaps content, history, menu and record-table initialization without document navigation');
  mark=logs.length;await p.evaluate(()=>history.back());await p.getByRole('heading',{name:'module-a',exact:true}).waitFor();
  assert.equal(p.url(),route('module-a'));assert.equal(await p.evaluate(()=>window.ssFixturePersistent),'initial');assert.equal(filtered(mark,'module-a','fetch').length,1);logPass('back navigation refreshes from server without reload');
  mark=logs.length;await p.locator('#menu-slow a').click();await p.locator('#menu-module-c a').click();await p.getByRole('heading',{name:'module-c',exact:true}).waitFor();await p.waitForTimeout(600);
  assert.equal(p.url(),route('module-c'));assert.equal(await p.evaluate(()=>window.ssFixturePersistent),'initial');assert.equal(filtered(mark,'module-c','fetch').length,1);logPass('newer navigation supersedes stale response');
  for(const slug of ['bad-session','bad-content','bad-script','bad-asset']) {
   await pageSlug('module-a');mark=logs.length;await clicked(slug);
   assert.equal(await p.evaluate(()=>window.ssFixturePersistent),undefined);assert.equal(filtered(mark,slug,'fetch').length,1);assert.equal(filtered(mark,slug,'document').length,1);
   assert.equal(logs.slice(mark).filter(r=>['/trap','/trap-script.js','/missing-image'].includes(r.path)).length,0);
   logPass(slug+' falls back natively; fetched scripts/rejected resources never execute');
  }
  await pageSlug('module-a');mark=logs.length;await p.locator('#menu-bad-redirect a').click();await p.getByRole('heading',{name:'Signed out'}).waitFor();
  assert.equal(p.url(),origin+'/wp-login.php');assert.equal(filtered(mark,'bad-redirect','fetch').length,1);assert.equal(filtered(mark,'bad-redirect','document').length,1);
  assert.equal(logs.slice(mark).filter(r=>r.path==='/wp-login.php'&&r.kind==='fetch').length,0);logPass('login redirect not followed by fetch; native navigation authenticates normally');
  for(const id of ['native-third-party','native-action']){
   await pageSlug('module-a');mark=logs.length;await p.locator('#'+id).click();await p.getByRole('heading',{name:'Native destination'}).waitFor();
   assert.equal(logs.slice(mark).filter(r=>r.path==='/wp-admin/admin.php'&&r.kind==='fetch').length,0);logPass(id+' bypasses enhancement');
  }
  await pageSlug('module-a');await p.locator('input[name=fixture-name]').fill('unsaved');mark=logs.length;
  p.once('dialog',d=>d.dismiss());await p.locator('#menu-module-b a').click();assert.equal(p.url(),route('module-a'));assert.equal(await p.locator('input[name=fixture-name]').inputValue(),'unsaved');assert.equal(filtered(mark,'module-b','fetch').length,0);logPass('declined dirty-form navigation keeps user edits');
  mark=logs.length;p.once('dialog',d=>d.accept());await clicked('module-b');assert.equal(await p.evaluate(()=>window.ssFixturePersistent),undefined);assert.equal(filtered(mark,'module-b','fetch').length,0);logPass('accepted dirty-form navigation uses native full load');
  await pageSlug('module-a');await clicked('module-b');mark=logs.length;
  await p.locator('input[type=file]').setInputFiles({name:'fixture.txt',mimeType:'text/plain',buffer:Buffer.from('synthetic fixture only')});await p.getByRole('button',{name:'Native POST'}).click();await p.getByRole('heading',{name:'Native POST completed'}).waitFor();
  const posts=logs.slice(mark).filter(r=>r.path==='/wp-admin/admin-post.php');assert.equal(posts.length,1);assert.equal(posts[0].kind,'document');assert.equal(posts[0].method,'POST');logPass('native multipart POST/upload forms unchanged after a partial swap');
  console.log(`Admin partial navigation browser: ${count} isolated checks passed`);
  await context.close();
 }finally{if(browser)await browser.close();server.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});

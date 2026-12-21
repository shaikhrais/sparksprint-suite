'use strict';
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE);
const assert=require('node:assert/strict'),path=require('node:path'),fs=require('node:fs');
const {pathToFileURL}=require('node:url');
const folder=__dirname;const out=process.env.SS_SCREENSHOT_DIR;
(async()=>{const browser=await chromium.launch({headless:true});try{
const page=await browser.newPage({viewport:{width:1400,height:900}});let errors=[];page.on('pageerror',err=>errors.push(err.message));
await page.route('**/*',route=>route.request().url().startsWith('file:')||route.request().url().startsWith('data:')?route.continue():route.abort());
for(const name of ['index','clinic','restaurant','real-estate','retail','professional','proposal']){
  await page.goto(pathToFileURL(path.join(folder,name+'.html')).href);
  await page.locator('h1').first().waitFor();
  assert.ok(await page.title(),name);
  assert.ok(await page.locator('body').innerText(),name);
  const width=await page.locator('html').evaluate(el=>el.scrollWidth);
  assert.ok(width<=1401,'Desktop overflow '+name);
  if(out)await page.screenshot({path:path.join(out,'showcase-'+name+'.png'),fullPage:true});
  await page.setViewportSize({width:390,height:844});await page.reload();
  const narrow=await page.locator('html').evaluate(el=>el.scrollWidth);
  assert.ok(narrow<=391,'Mobile overflow '+name+': '+narrow);
  if(out&&['index','clinic','proposal'].includes(name))await page.screenshot({path:path.join(out,'showcase-'+name+'-mobile.png'),fullPage:true});
  await page.setViewportSize({width:1400,height:900});
}
await page.locator('#project').fill('Fictional website proposal');
await page.locator('#client').fill('Fictional sample client');
await page.locator('#tax').fill('13');await page.locator('#tax').dispatchEvent('input');
assert.ok((await page.locator('#p-total').textContent()).includes('$'));
assert.ok((await page.locator('#p-title').textContent()).includes('Fictional'));
const pdf=await page.pdf({preferCSSPageSize:true,printBackground:true});
assert.ok(pdf.length>1000&&pdf.subarray(0,4).toString()==='%PDF');
const pageCount=b=>(b.toString('latin1').match(/\/Type\s*\/Page\b/g)||[]).length;
assert.equal(pageCount(pdf),1,'Short sample proposal should be one page');
if(out)fs.writeFileSync(path.join(out,'showcase-proposal.pdf'),pdf);
await page.locator('#objective').fill(('Fictional detailed requirement and scope clarification. ').repeat(65));
await page.locator('#exclusions').fill(('Detailed excluded items and dependencies. ').repeat(35));
const long=await page.pdf({preferCSSPageSize:true,printBackground:true});
assert.ok(pageCount(long)>=2,'Long proposal should paginate without truncating');
if(out)fs.writeFileSync(path.join(out,'showcase-proposal-long.pdf'),long);
assert.deepEqual(errors,[]);console.log('PASS: 7 real browser pages, desktop/mobile, editable proposal and PDF');
}finally{await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});

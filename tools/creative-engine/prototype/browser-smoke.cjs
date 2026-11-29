'use strict';
// Actual no-network Playwright acceptance. Use the downloaded self-contained source via local path.
const assert=require('node:assert/strict'),fs=require('node:fs'),os=require('node:os'),path=require('node:path'),{pathToFileURL}=require('node:url');
const root=process.env.SS_CREATIVE_PROTOTYPE_HTML;
if(!root||!process.env.SS_PLAYWRIGHT_MODULE)throw Error('Set SS_CREATIVE_PROTOTYPE_HTML to the local index.html and SS_PLAYWRIGHT_MODULE to an installed Playwright module.');
const source=fs.realpathSync(root);
if(!fs.statSync(source).isFile()||path.extname(source)!=='.html')throw Error('Expected a local HTML file');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE);
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'ss-creative-browser-'));
async function download(page,id){
    const [d]=await Promise.all([page.waitForEvent('download',{timeout:20000}),page.locator('#'+id).click()]);
    const file=path.join(tmp,d.suggestedFilename());await d.saveAs(file);
    return {file,bytes:fs.readFileSync(file)};
}
async function decoded(page,bytes,mime){
    return page.evaluate(async(data)=>{const img=new Image();img.src=data;await img.decode();return [img.naturalWidth,img.naturalHeight];},'data:'+mime+';base64,'+bytes.toString('base64'));
}
(async()=>{
 const browser=await chromium.launch({headless:true});
 const context=await browser.newContext({viewport:{width:1440,height:1000},acceptDownloads:true,reducedMotion:'reduce'});
 const attempted=[];
 await context.route('**/*',route=>{const u=new URL(route.request().url());if(!['file:','data:','blob:','about:'].includes(u.protocol)){attempted.push(u.protocol);return route.abort();}return route.continue();});
 try{
 const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(String(e)));
 await page.goto(pathToFileURL(source).href);
 await page.locator('#exportSupport').waitFor({state:'visible'});
 await page.waitForFunction(()=>document.getElementById('exportSupport').textContent.includes('Optional encoders:'));
 assert.deepEqual(await page.locator('#canvas').evaluate(c=>[c.width,c.height]),[1080,1080]);
 const original=await page.locator('#canvas').evaluate(c=>c.toDataURL());
 await page.locator('#headline').fill('Original fictional demo');
 assert.notEqual(await page.locator('#canvas').evaluate(c=>c.toDataURL()),original,'Text changes the actual rendered canvas');
 await page.locator('#platformPreset').selectOption('portrait');
 assert.deepEqual(await page.locator('#canvas').evaluate(c=>[c.width,c.height]),[1080,1350]);
 await page.locator('#format').selectOption('custom');
 await page.locator('#customW').fill('960');await page.locator('#customH').fill('1200');await page.locator('#customApply').click();
 assert.deepEqual(await page.locator('#canvas').evaluate(c=>[c.width,c.height]),[960,1200]);
 await page.locator('#customW').fill('961');await page.locator('#customApply').click();
 assert.match(await page.locator('#status').textContent(),/Invalid custom size/);
 assert.deepEqual(await page.locator('#canvas').evaluate(c=>[c.width,c.height]),[960,1200]);
 await page.locator('#format').selectOption('story');
 const support=await page.evaluate(async()=>{const c=document.getElementById('canvas');const probe=m=>new Promise(r=>c.toBlob(b=>r(!!b&&b.type===m),m));return {jpeg:await probe('image/jpeg'),webp:await probe('image/webp'),webm:typeof MediaRecorder!=='undefined'&&typeof c.captureStream==='function'&&typeof MediaRecorder.isTypeSupported==='function'&&['video/webm;codecs=vp9','video/webm;codecs=vp8','video/webm'].some(t=>MediaRecorder.isTypeSupported(t))};});
 assert.equal(await page.locator('#jpeg').isEnabled(),support.jpeg);assert.equal(await page.locator('#webp').isEnabled(),support.webp);assert.equal(await page.locator('#webm').isEnabled(),support.webm);
 const png=await download(page,'png');assert.equal(png.bytes.subarray(0,8).toString('hex'),'89504e470d0a1a0a');assert.deepEqual(await decoded(page,png.bytes,'image/png'),[1080,1920]);
 if(support.jpeg){const jpg=await download(page,'jpeg');assert.equal(jpg.bytes.subarray(0,3).toString('hex'),'ffd8ff');assert.deepEqual(await decoded(page,jpg.bytes,'image/jpeg'),[1080,1920]);}
 if(support.webp){const webp=await download(page,'webp');assert.equal(webp.bytes.subarray(0,4).toString(),'RIFF');assert.equal(webp.bytes.subarray(8,12).toString(),'WEBP');assert.deepEqual(await decoded(page,webp.bytes,'image/webp'),[1080,1920]);}
 await page.locator('#headline').fill('<literal> & offline creative');
 // A genuine local PNG is loaded by the private browser editor; no remote asset fetch.
 await page.getByText('03 · Brand mark & image',{exact:true}).click();
 await page.locator('#logoFile').setInputFiles({name:'fictional-logo.png',mimeType:'image/png',buffer:png.bytes});
 await page.waitForFunction(()=>document.getElementById('status').textContent.includes('Local logo loaded.'));
 const json=JSON.parse((await download(page,'json')).bytes.toString());
 assert.deepEqual(json.canvas,{width:1080,height:1920});assert.equal(json.scene.headline,'<literal> & offline creative');assert.ok(json.assets.logo.data.startsWith('data:image/png;base64,'));
 const replay=await download(page,'replay');
 assert.ok(!replay.bytes.toString().includes('<literal>'),'User text is embedded as escaped JSON, not injected HTML');
 const clip=await context.newPage();clip.on('pageerror',e=>errors.push(String(e)));
 await clip.goto(pathToFileURL(replay.file).href);
 await clip.waitForFunction(()=>!document.getElementById('play').disabled);
 assert.equal(await clip.locator('#play').textContent(),'▶ Play scene');assert.equal(await clip.locator('#scrub').inputValue(),'6');
 assert.match(await clip.locator('#note').textContent(),/Reduced motion preference/);
 assert.deepEqual(await clip.locator('#canvas').evaluate(c=>[c.width,c.height]),[1080,1920]);
 const embedded=JSON.parse(await clip.locator('#scene-data').textContent());assert.equal(embedded.scene.headline,json.scene.headline);assert.equal(embedded.assets.logo.data,json.assets.logo.data);
 await clip.locator('#scrub').focus();await clip.locator('#scrub').press('Home');assert.match(await clip.locator('#timeLabel').textContent(),/^0\.0 /);
 await clip.locator('#play').click();assert.match(await clip.locator('#play').textContent(),/Pause/);await clip.locator('#play').click();
 if(support.webm&&process.env.SS_TEST_WEBM_CAPTURE==='1'){
    await page.locator('#clearLogo').click();await page.locator('#format').selectOption('square');
    await page.getByText('05 · Motion',{exact:true}).click();await page.locator('#duration').focus();await page.locator('#duration').press('Home');
    const video=await download(page,'webm');assert.equal(video.bytes.subarray(0,4).toString('hex'),'1a45dfa3','Actual EBML WebM video header');assert.ok(video.bytes.length>1000);console.log('WebM capture: actual download verified, '+video.bytes.length+' bytes');
 }else console.log('WebM capture: '+(support.webm?'codec detected; real-time capture omitted unless SS_TEST_WEBM_CAPTURE=1':'unsupported in this browser'));
 if(process.env.SS_SCREENSHOT_DIR){await page.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'creative-mixer-desktop.png'),fullPage:true,animations:'disabled'});}
 await page.setViewportSize({width:390,height:844});
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile view has no horizontal overflow');
 if(process.env.SS_SCREENSHOT_DIR){await page.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'creative-mixer-mobile.png'),fullPage:true,animations:'disabled'});}
 assert.deepEqual(errors,[]);assert.deepEqual(attempted,[],'No network request attempted');
 console.log(JSON.stringify({result:'PASS',localActualBrowser:true,formats:support,privateLogoReplay:true,staticRasterDimensions:true,customSize:true,mobile:true}));
 }finally{await context.close();await browser.close();fs.rmSync(tmp,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1)});

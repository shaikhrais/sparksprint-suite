'use strict';
// Actual native WordPress route and local file export acceptance. Disposable fixture roles only.
const assert=require('node:assert/strict'),fs=require('node:fs'),os=require('node:os'),path=require('node:path'),{pathToFileURL}=require('node:url');
const origin='http://127.0.0.1:8088',studio=origin+'/?ss_creative_studio=1',portal=origin+'/?ss_portal=1';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable'||typeof process.env.SS_SCREENSHOT_PASSWORD!=='string'||
process.env.SS_SCREENSHOT_PASSWORD.length<20||!process.env.SS_PLAYWRIGHT_MODULE||!process.env.SS_SCREENSHOT_DIR)throw Error('Disposable synthetic CI only');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE);
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'ss-native-studio-'));
const networkAttempts=[];
function validateHeaders(response,code){
    assert.equal(response.status(),code);
    const h=response.headers();
    assert.match(h['cache-control']||'',/no-store/);
    assert.match(h['content-security-policy']||'',/connect-src 'none'/);
    assert.match(h['content-security-policy']||'',/frame-ancestors 'none'/);
    assert.equal(h['x-frame-options'],'DENY');
}
async function context(browser){
 const ctx=await browser.newContext({viewport:{width:1440,height:1000},acceptDownloads:true,reducedMotion:'reduce'});
 await ctx.route('**/*',route=>{const u=new URL(route.request().url());if(u.origin===origin||['data:','blob:','file:','about:'].includes(u.protocol))return route.continue();let frame='';try{frame=route.request().frame().url()}catch(_e){}if(frame.startsWith(studio)||frame.startsWith('file:'))networkAttempts.push(u.origin);return route.abort()});
 return ctx;
}
async function login(ctx,key){
 const page=await ctx.newPage();
 await page.goto(portal,{waitUntil:'domcontentloaded'});
 await page.locator('#ss-portal-user-login').fill('ss-demo-'+key);
 await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
 await page.locator('#ss-portal-submit').click();
 await page.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});
 return page;
}
async function dimensions(page){
 return page.locator('#canvas').evaluate(c=>[c.width,c.height]);
}
async function download(page,id){
 const [d]=await Promise.all([page.waitForEvent('download',{timeout:30000}),page.locator('#'+id).click()]);
 const file=path.join(temp,d.suggestedFilename());await d.saveAs(file);
 return {file,bytes:fs.readFileSync(file)};
}
async function decodeRaster(page,bytes,mime){
 return page.evaluate(async(data)=>{const im=new Image();im.src=data;await im.decode();return [im.naturalWidth,im.naturalHeight];},'data:'+mime+';base64,'+bytes.toString('base64'));
}
(async()=>{
 const browser=await chromium.launch({headless:true});
 const contexts=[];
 async function isolated(){const c=await context(browser);contexts.push(c);return c;}
 try{
 const guest=await isolated(),g=await guest.newPage();
 validateHeaders(await g.goto(studio),403);
 assert.match(await g.locator('body').innerText(),/authorized agency staff/);
 assert.equal(await g.locator('#canvas').count(),0);
 const direct=await g.goto(origin+'/wp-content/plugins/sparksprint-content/creative-studio-view.php');
 assert.equal(direct.status(),403);assert.equal(await g.locator('#canvas').count(),0);
 for(const role of ['customer','caller','manager']){
    const denied=await isolated(),page=await login(denied,role);
    validateHeaders(await page.goto(studio+'&ss_view=staff'),403);
    assert.equal(await page.locator('#sampleGallery').count(),0);
    assert.equal(await page.locator('#canvas').count(),0);
    // No raw plugin view is available to an unauthorized user.
    assert.equal((await page.goto(origin+'/wp-content/plugins/sparksprint-content/creative-studio-view.php')).status(),403);
 }
 const admin=await isolated(),a=await login(admin,'administrator');
 await a.goto(origin+'/wp-admin/admin.php?page=sparksprint-creative-studio',{waitUntil:'domcontentloaded'});
 const menu=a.getByRole('link',{name:'Open private Creative Studio'});
 await menu.waitFor({state:'visible'});
 const adminHref=await menu.getAttribute('href');assert.equal(adminHref,studio);
 validateHeaders(await a.goto(adminHref),200);
 await a.locator('#sampleGallery .sample').first().waitFor({state:'visible'});
 assert.equal(await a.locator('#sampleGallery .sample').count(),6);
 const delivery=await isolated(),page=await login(delivery,'delivery');
 // The actual front-end entrypoint is independently authenticated, never an admin preview.
 const errors=[];page.on('pageerror',e=>errors.push(String(e)));
 const response=await page.goto(studio,{waitUntil:'domcontentloaded'});validateHeaders(response,200);
 await page.locator('#exportSupport').filter({hasText:'Optional encoders:'}).waitFor({state:'visible'});
 assert.equal(await page.locator('#sampleGallery .sample').count(),6);
 assert.equal(await page.locator('#sampleGallery img').evaluateAll(imgs=>imgs.every(i=>i.src.startsWith('data:image/png;base64,')&&i.complete&&i.naturalWidth>0)),true);
 assert.deepEqual(await dimensions(page),[1080,1080]);
 const initial=await page.locator('#canvas').evaluate(c=>c.toDataURL());
 await page.getByRole('button',{name:'Use Social calendar template',exact:true}).click();
 assert.equal(await page.locator('#headline').inputValue(),'Make every post count.');
 assert.deepEqual(await dimensions(page),[1080,1350]);
 assert.notEqual(await page.locator('#canvas').evaluate(c=>c.toDataURL()),initial);
 // Exact named platform dimensions and custom resolution. No fake preset success.
 const presets={
 'fb-square':[1080,1080],'fb-landscape':[1200,628],'fb-portrait':[1080,1350],
 'ig-square':[1080,1080],'ig-portrait':[1080,1350],'ig-reel':[1080,1920],
 'tt-vertical':[1080,1920],'li-square':[1080,1080],'li-landscape':[1200,628],
 'yt-landscape':[1920,1080],'yt-vertical':[1080,1920],'pin-portrait':[1000,1500],
 'x-wide':[1600,900],'x-square':[1080,1080],'th-portrait':[1080,1350],'th-square':[1080,1080]};
 for(const [id,expected] of Object.entries(presets)){
    await page.locator('#platformPreset').selectOption(id);
    assert.deepEqual(await dimensions(page),expected,id);
 }
 await page.locator('#format').selectOption('custom');
 await page.locator('#customW').fill('961');await page.locator('#customH').fill('1200');await page.locator('#customApply').click();
 assert.match(await page.locator('#status').innerText(),/Invalid custom size/);
 await page.locator('#customW').fill('960');await page.locator('#customApply').click();
 assert.deepEqual(await dimensions(page),[960,1200]);
 await page.locator('#platformPreset').selectOption('pin-portrait');
 assert.deepEqual(await dimensions(page),[1000,1500]);
 const requests=[];page.on('request',req=>{if(/^https?:/.test(req.url())&&!req.url().endsWith('/favicon.ico'))requests.push(req.method()+' '+req.url())});
 const png=await download(page,'png');
 assert.equal(png.bytes.subarray(0,8).toString('hex'),'89504e470d0a1a0a');
 assert.deepEqual(await decodeRaster(page,png.bytes,'image/png'),[1000,1500]);
 const support=await page.evaluate(async()=>{const c=document.getElementById('canvas'),probe=t=>new Promise(r=>c.toBlob(b=>r(!!b&&b.type===t),t));return{
   jpeg:await probe('image/jpeg'),webp:await probe('image/webp'),
   webm:typeof MediaRecorder!=='undefined'&&typeof c.captureStream==='function'&&typeof MediaRecorder.isTypeSupported==='function'&&['video/webm;codecs=vp9','video/webm;codecs=vp8','video/webm'].some(t=>MediaRecorder.isTypeSupported(t))
 };});
 for(const id of ['jpeg','webp','webm'])assert.equal(await page.locator('#'+id).isEnabled(),support[id],id+' detection');
 if(support.jpeg){const jpg=await download(page,'jpeg');assert.equal(jpg.bytes.subarray(0,3).toString('hex'),'ffd8ff');assert.deepEqual(await decodeRaster(page,jpg.bytes,'image/jpeg'),[1000,1500]);}
 if(support.webp){const webp=await download(page,'webp');assert.equal(webp.bytes.subarray(0,4).toString(),'RIFF');assert.equal(webp.bytes.subarray(8,12).toString(),'WEBP');assert.deepEqual(await decodeRaster(page,webp.bytes,'image/webp'),[1000,1500]);}
 // Real local image import + downloadable JSON/HTML5 replay. No server media upload or database write.
 await page.getByText('03 · Brand mark & image',{exact:true}).click();
 await page.locator('#logoFile').setInputFiles({name:'synthetic-demo-logo.png',mimeType:'image/png',buffer:png.bytes});
 await page.locator('#status').filter({hasText:'Local logo loaded.'}).waitFor({state:'visible'});
 await page.locator('#headline').fill('<literal> & sample creative');
 const scene=JSON.parse((await download(page,'json')).bytes.toString());
 assert.deepEqual(scene.canvas,{width:1000,height:1500});
 assert.equal(scene.scene.headline,'<literal> & sample creative');
 assert.match(scene.assets.logo.data,/^data:image\/png;base64,/);
 const replay=await download(page,'replay');
 assert.ok(!replay.bytes.toString().includes('<literal>'));
 const replayPage=await delivery.newPage();
 await replayPage.goto(pathToFileURL(replay.file).href,{waitUntil:'domcontentloaded'});
 await replayPage.locator('#play:enabled').waitFor({state:'visible'});
 assert.deepEqual(await dimensions(replayPage),[1000,1500]);
 assert.match(await replayPage.locator('#note').innerText(),/Reduced motion preference/);
 assert.equal(JSON.parse(await replayPage.locator('#scene-data').textContent()).scene.headline,scene.scene.headline);
 await replayPage.close();
 if(support.webm){
   await page.locator('#clearLogo').click();
   await page.locator('#format').selectOption('square');
   await page.getByText('05 · Motion',{exact:true}).click();
   await page.locator('#duration').focus();await page.locator('#duration').press('Home');
   const webm=await download(page,'webm');assert.equal(webm.bytes.subarray(0,4).toString('hex'),'1a45dfa3');assert.ok(webm.bytes.length>1000);
   const decoded=await page.evaluate(async(bytes)=>{const v=document.createElement('video');v.muted=true;v.preload='metadata';
      const blob=new Blob([Uint8Array.from(atob(bytes),c=>c.charCodeAt(0))],{type:'video/webm'}),url=URL.createObjectURL(blob);
      try{v.src=url;await new Promise((resolve,reject)=>{v.onloadedmetadata=resolve;v.onerror=reject;setTimeout(()=>reject(Error('Video decode timeout')),10000)});return [v.videoWidth,v.videoHeight]}finally{URL.revokeObjectURL(url);}
   },webm.bytes.toString('base64'));
   assert.deepEqual(decoded,[1080,1080]);console.log('Native WebM actual file decoded 1080×1080:',webm.bytes.length,'bytes');
 }else console.log('Native optional WebM browser codec unavailable (correctly disabled)');
 assert.deepEqual(errors,[]);assert.deepEqual(requests,[],'Local design operations never made an HTTP request');
 const post=await delivery.request.post(studio,{form:{fictional:'none'}});assert.equal(post.status(),405);
 await page.locator('#reset').click();
 await page.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'native-creative-studio-desktop.png'),fullPage:true,animations:'disabled'});
 await page.setViewportSize({width:390,height:844});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'Responsive studio has no horizontal overflow');
 await page.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'native-creative-studio-mobile.png'),fullPage:true,animations:'disabled'});
 assert.deepEqual(networkAttempts,[],'No external request made from native studio');
 console.log(JSON.stringify({result:'PASS',nativeWordPressRoute:true,authorizedAdminAndDelivery:true,deniedGuestCustomerCallerManager:true,
   namedPresets:Object.keys(presets).length,originalGallery:6,actualPNG:true,optionalExports:support,localJSONReplay:true,noHTTPDuringDesign:true,mobile:true}));
 }finally{for(const ctx of contexts)await ctx.close();await browser.close();fs.rmSync(temp,{recursive:true,force:true});}
})().catch(err=>{console.error(err);process.exit(1)});

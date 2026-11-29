'use strict';
// Disposable WordPress HTTP acceptance of actual original-byte download, no external transfer.
const assert=require('node:assert/strict'),fs=require('node:fs'),crypto=require('node:crypto'),os=require('node:os'),path=require('node:path');
const origin='http://127.0.0.1:8088',portal=origin+'/?ss_portal=1',staffURL=origin+'/?ss_creative_delivery=1',adminURL=origin+'/wp-admin/admin.php?page=sparksprint-creative-delivery';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable'||typeof process.env.SS_SCREENSHOT_PASSWORD!=='string'||
 process.env.SS_SCREENSHOT_PASSWORD.length<20||!process.env.SS_ARTWORK_FIXTURES||!process.env.SS_DELIVERY_FIXTURES||!process.env.SS_PLAYWRIGHT_MODULE)throw Error('Disposable synthetic CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8')),d=JSON.parse(fs.readFileSync(process.env.SS_DELIVERY_FIXTURES,'utf8'));
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),tmp=fs.mkdtempSync(path.join(os.tmpdir(),'ss-raster-delivery-'));
async function login(c,name){const p=await c.newPage();await p.goto(portal);await p.locator('#ss-portal-user-login').fill(name);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});return p;}
async function exactDownload(page,button,index){
 const [file]=await Promise.all([page.waitForEvent('download',{timeout:20000}),button.click()]);
 const output=path.join(tmp,file.suggestedFilename());await file.saveAs(output);const b=fs.readFileSync(output);
 assert.equal(crypto.createHash('sha256').update(b).digest('hex'),d.assets[index].sha256);
 assert.equal(b.toString('base64'),d.assets[index].base64);assert.equal(b.subarray(0,8).toString('hex'),'89504e470d0a1a0a');
 return b.length;
}
(async()=>{
 const browser=await chromium.launch({headless:true}),contexts=[];
 async function ctx(){const c=await browser.newContext({acceptDownloads:true});contexts.push(c);await c.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());return c;}
 try{
 const ac=await ctx(),admin=await login(ac,f.admin),sc=await ctx(),staff=await login(sc,'ss-demo-delivery');
 const cc=await ctx(),customer=await login(cc,d.customer_login),bc=await ctx(),beta=await login(bc,d.other_login),gc=await ctx(),guest=await gc.newPage();
 assert.equal((await guest.goto(staffURL)).status(),403);assert.equal((await beta.goto(staffURL)).status(),403);
 await customer.goto(portal);let section=customer.locator('#ss-customer-assets');await section.waitFor({state:'visible'});
 assert.equal(await section.locator('input[name="handoff_id"][value="'+d.handoff_id+'"]').count(),0);
 await staff.goto(staffURL);
 const card=staff.locator('.ss-delivery-item').filter({has:staff.getByRole('heading',{name:'Handoff #'+d.handoff_id,exact:true})});
 const req=card.locator('form').filter({has:card.locator('input[name="verb"][value="request"]')});
 await req.locator('input[name="note"]').fill('Synthetic private delivery request');await req.locator('input[name="confirm"]').check();
 await Promise.all([staff.waitForNavigation({waitUntil:'domcontentloaded'}),req.getByRole('button',{name:'Request private delivery'}).click()]);
 assert.match(await card.innerText(),/Status: requested/);assert.equal(await card.getByRole('button',{name:/Download/}).count(),0);
 await admin.goto(adminURL);
 const reviewed=admin.locator('.ss-delivery-item').filter({has:admin.getByRole('heading',{name:'Handoff #'+d.handoff_id,exact:true})});
 await exactDownload(admin,reviewed.getByRole('button',{name:'Download exact asset 1 for review'}),0);
 const release=reviewed.locator('form').filter({has:reviewed.locator('input[name="verb"][value="release"]')});
 await release.locator('input[name="note"]').fill('Synthetic exact release');await release.locator('input[name="confirm"]').check();
 await Promise.all([admin.waitForNavigation({waitUntil:'domcontentloaded'}),release.getByRole('button',{name:'Release exact verified raster assets'}).click()]);
 assert.match(await reviewed.innerText(),/Status: released/);
 await customer.goto(portal);section=customer.locator('#ss-customer-assets');
 const forms=section.locator('form').filter({has:section.locator('input[name="handoff_id"][value="'+d.handoff_id+'"]')});
 assert.equal(await forms.count(),2);
 assert.equal(await section.locator('img[src^="data:"],a[href*="wp-content/uploads"]').count(),0);
 const bytes1=await exactDownload(customer,forms.getByRole('button',{name:'Download asset 1'}),0);
 const bytes2=await exactDownload(customer,forms.getByRole('button',{name:'Download asset 2'}),1);
 await beta.goto(portal);assert.equal(await beta.locator('#ss-customer-assets input[name="handoff_id"][value="'+d.handoff_id+'"]').count(),0);
 // Defensively confirm exact owner recheck on the authenticated download handler against a different customer.
 const ownerForm=forms.first();const ownerNonce=await ownerForm.locator('input[name="_wpnonce"]').inputValue();
 const unauthorized=await bc.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_creative_delivery_download',handoff_id:String(d.handoff_id),position:'1',_wpnonce:ownerNonce}});
 assert.equal(unauthorized.status(),403);assert.ok(!String(unauthorized.headers()['content-type']).startsWith('image/'));
 const withdraw=reviewed.locator('form').filter({has:reviewed.locator('input[name="verb"][value="withdraw"]')});
 await withdraw.locator('input[name="note"]').fill('Synthetic withdrawal');await withdraw.locator('input[name="confirm"]').check();
 await Promise.all([admin.waitForNavigation({waitUntil:'domcontentloaded'}),withdraw.getByRole('button',{name:'Withdraw customer access'}).click()]);
 await customer.goto(portal);assert.equal(await customer.locator('#ss-customer-assets input[name="handoff_id"][value="'+d.handoff_id+'"]').count(),0);
 console.log(JSON.stringify({result:'PASS',actualOriginalBytes:[bytes1,bytes2],assignedStaffRequest:true,adminRelease:true,exactOwnerOnly:true,withdrawal:true}));
 }finally{for(const c of contexts)await c.close();await browser.close();fs.rmSync(tmp,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exit(1)});

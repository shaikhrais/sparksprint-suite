'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),origin='http://127.0.0.1:8088';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw Error('Disposable CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8')),out=process.env.SS_SCREENSHOT_DIR;
const logo=path.join(__dirname,'fixtures/sparksprint-logo-alpha.png'),logoBytes=fs.readFileSync(logo);
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
const alluraSha='9c142b2e515832c0dfc4ff8b8ea18f40314943bf937b72e2b23c4661bac14cc6';
const fields=[];
function field(id,type,name,role,page,x,y,width=40,height=6,more={}){
 fields.push({id,type,name,role,page,x:x/100,y:y/100,width:width/100,height:height/100,required:true,...more});
}
field('company','company','Company','client',1,40,15,52,4.2);
field('first','text','First name','client',1,40,21,52,4.2);
field('last','text','Last name','client',1,40,27,52,4.2);
field('email','email','Email address','client',1,40,33,52,4.2);
field('title','title','Title','client',1,40,39,52,4.2);
field('phone','phone','Phone','client',1,40,45,52,4.2);
field('cancel','checkbox','Cancel registration','client',1,40,51,52,4.2);
field('training','dropdown','252 Training Session 2010','client',1,40,57,52,4.2,{options:['2010-10-12 (DEMO)','2010-10-19 (DEMO)']});
field('job','radio','Job function','client',1,40,63,52,4.2,{options:['Campaign Management','CRM Administration','Email Deployment','Partner','Employee']});
field('dietary','text','Dietary requirements','client',1,40,69,52,4.2);
field('expectations','multiline','Expectations','client',1,40,75,52,8);
field('client-sign','signature','Applicant signature','client',1,8,88,40,8,{confirm_placement:true,allow_script:true,allow_drawn:true});
field('agency-sign','signature','Agency acknowledgement','agency',1,53,88,40,8,{confirm_placement:true,allow_script:true,allow_drawn:true});
const inputValues={company:'Example Studio Inc.',first:'Alex',last:'Example',email:'register@example.test',title:'Marketing Coordinator',phone:'9055550100',cancel:'0',training:'2010-10-12 (DEMO)',job:'Campaign Management',dietary:'Vegetarian',expectations:'Learn campaign planning.\nImprove client communication.'};
const html='<!doctype html><html><head><style>@page{size:A4;margin:0}*{box-sizing:border-box}body{margin:0;font:14px Arial,sans-serif;color:#202c36}.page{position:relative;width:210mm;height:297mm;background:#fff;overflow:hidden;print-color-adjust:exact}header{position:absolute;left:8%;right:8%;top:2.5%;height:9%;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #b5bfc7}header img{width:106px;height:auto}header h1{font-size:26px;margin:0 0 4px}header p{margin:0;font-size:11px;color:#5b6670}.rowlabel{position:absolute;left:8%;width:29%;font-weight:600;font-size:14px;line-height:1.25}.required{color:#b62536}.guide{position:absolute;border:1px solid #b6c0c8;background:transparent;border-radius:2px}.siglabel{position:absolute;font-size:12px;font-weight:600}.sigline{position:absolute;border-bottom:1px solid #85929c}footer{position:absolute;bottom:1%;left:8%;font-size:9px;color:#65717a}</style></head><body><section class="page"><header><div><h1>Training registration form</h1><p>Spark Sprint Media Inc. • Fictional completed sample</p></div><img alt="SparkSprint logo" src="data:image/png;base64,'+logoBytes.toString('base64')+'"></header>'+fields.map(x=>x.type==='signature'?'<div class="siglabel" style="left:'+x.x*100+'%;top:'+(x.y*100-2.3)+'%">'+x.name+'</div><div class="sigline" style="left:'+x.x*100+'%;top:'+x.y*100+'%;width:'+x.width*100+'%;height:'+x.height*100+'%"></div>':'<div class="rowlabel" style="top:'+(x.y*100+.7)+'%">'+(!['cancel','dietary','expectations'].includes(x.id)?'<span class="required">*</span> ':'')+x.name+'</div><div class="guide" style="left:'+x.x*100+'%;top:'+x.y*100+'%;width:'+x.width*100+'%;height:'+x.height*100+'%"></div>').join('')+'<footer>DEMONSTRATION ONLY • NO REAL REGISTRATION OR LEGAL OBLIGATION</footer></section></body></html>';
(async()=>{
 const browser=await chromium.launch({headless:true}),contexts=[];
 async function open(name){const c=await browser.newContext({viewport:{width:1440,height:1000}});contexts.push(c);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());const p=await c.newPage();await p.goto(origin+'/?ss_portal=1');await p.locator('#ss-portal-user-login').fill(name);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor();return p;}
 async function submit(p,b){const [r]=await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),b.click()]);assert(r&&r.ok(),'application action rejected');}
 const snap=(p,name)=>p.screenshot({path:path.join(out,name+'.png'),animations:'disabled'});
 try{
  const owner=await open(f.admin),client=await open(f.alpha),other=await open(f.beta),url=origin+'/wp-admin/admin.php?page=sparksprint-contracts';
  const src=await owner.context().newPage();await src.setContent(html);const sourcePath=path.join(out,'Fictional-SparkSprint-Training-Registration-Original.pdf');await src.pdf({path:sourcePath,format:'A4',printBackground:true,preferCSSPageSize:true});await src.close();
  await owner.goto(url);let designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();await designer.locator('[data-cd-file]').setInputFiles(sourcePath);await designer.getByText('Local PDF loaded; no upload.',{exact:true}).waitFor();
  const layout={version:1,pdfSha256:sha(fs.readFileSync(sourcePath)),pages:1,fields};const layoutPath=path.join(out,'Fictional-SparkSprint-Training-Registration-Layout.json');fs.writeFileSync(layoutPath,JSON.stringify(layout));
  await designer.locator('[data-cd-import]').setInputFiles(layoutPath);await designer.getByText('Matching draft layout loaded.',{exact:true}).waitFor();
  await designer.locator('[data-cd-business-picker]').selectOption(String(f.alpha_business));await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
  await snap(owner,'training-registration-form-design');
  await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();
  await designer.getByText('Exact canonical derivative previewed. Review required; not issued or signed.',{exact:true}).waitFor({timeout:60000});
  const [canonical]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);const canonicalPath=path.join(out,'Fictional-SparkSprint-Training-Registration-Canonical.pdf');await canonical.saveAs(canonicalPath);
  const issue=designer.locator('[data-cd-test-issue]');await issue.waitFor();await issue.locator('[name=review]').check();await submit(owner,issue.getByRole('button',{name:'Issue disposable PDF signing test'}));
  const rec=owner.locator('.ss-pdf-signing-record').filter({hasText:'State: issued'});await rec.waitFor();const title=await rec.locator('h3').innerText();const find=p=>p.locator('.ss-pdf-signing-record').filter({has:p.getByRole('heading',{name:title,exact:true})});
  await client.reload();await other.reload();assert.equal(await find(other).count(),0);assert.equal(await client.locator('#ss-contract-designer').count(),0);
  
  async function fill(p,role){
   let r=find(p);
   const form=r.locator('form').filter({has:p.locator('input[name=action][value=ss_pdf_sign_advance]')});
   await form.locator('[name=name]').fill(role==='client'?'Alex Example':'Taylor Example');
   for(const field of fields.filter(x=>x.role===role&&Object.hasOwn(inputValues,x.id))){
    const v=form.locator('[name="values['+field.id+']"]');
    if(['checkbox','dropdown'].includes(field.type))await v.selectOption(inputValues[field.id]);
    else if(field.type==='radio')await form.locator('input[name="values['+field.id+']"][value="'+inputValues[field.id]+'"]').check();
    else await v.fill(inputValues[field.id]);
   }
   const group=form.locator('[data-ss-placement-group]');await group.waitFor();
   const script=group.locator('[data-ss-script-kind=signature]');
   await script.locator('[data-ss-script-status]').filter({hasText:'Verified local Allura font'}).waitFor({timeout:30000});
   assert.equal(await script.locator('[data-ss-script-sample]').innerText(),role==='client'?'Alex Example':'Taylor Example');
   await script.locator('[data-ss-script-adopt]').click();
   assert.equal(await script.locator('[data-ss-script-value]').inputValue(),'allura-v1');
   if(role==='client'){
    const pad=group.locator('[data-ss-draw-kind=signature]'),canvas=pad.locator('[data-ss-draw-canvas]');
    await canvas.scrollIntoViewIfNeeded();const box=await canvas.boundingBox();assert(box&&box.width>50&&box.height>20);
    await p.mouse.move(box.x+box.width*.15,box.y+box.height*.25);await p.mouse.down();
    await p.mouse.move(box.x+box.width*.40,box.y+box.height*.70,{steps:5});
    await p.mouse.move(box.x+box.width*.75,box.y+box.height*.30,{steps:5});await p.mouse.up();
    await pad.locator('[data-ss-draw-adopt]').click();
    assert.equal(await script.locator('[data-ss-script-value]').inputValue(),'');
    assert((await pad.locator('[data-ss-draw-value]').inputValue()).length>10);
    assert.equal(await group.locator('input[name="placement_ids[]"]:checked').count(),0);
    await script.locator('[data-ss-script-adopt]').click();
    assert.equal(await pad.locator('[data-ss-draw-value]').inputValue(),'');
    assert.equal(await script.locator('[data-ss-script-value]').inputValue(),'allura-v1');
   }
   assert.equal(await group.locator('input[name="placement_ids[]"]:checked').count(),0,'Style adoption must not select placements automatically');
   for(const field of fields.filter(x=>x.role===role&&['name','signature','initials'].includes(x.type)))await group.locator('input[name="placement_ids[]"][value="'+field.id+'"]').check();
   for(const key of ['review','econsent','authority'])await form.locator('[name='+key+']').check();
   await snap(p,'training-registration-form-'+role+'-filled');await submit(p,form.getByRole('button',{name:role==='client'?'Sign disposable PDF test':'Countersign disposable PDF test'}));
  }
  await fill(client,'client');await find(client).getByText(/State: client_signed/).waitFor();await owner.goto(url);await fill(owner,'agency');await client.reload();const final=find(client);await final.getByText(/State: executed/).waitFor();
  const [copy]=await Promise.all([client.waitForEvent('download'),final.getByRole('button',{name:'Download flattened signed test PDF'}).click()]);const signedPath=path.join(out,'Fictional-SparkSprint-Training-Registration-Signed.pdf');await copy.saveAs(signedPath);
  const [audit]=await Promise.all([client.waitForEvent('download'),final.getByRole('button',{name:'Download signed test evidence JSON'}).click()]);const auditPath=path.join(out,'Fictional-SparkSprint-Training-Registration-Audit.json');await audit.saveAs(auditPath);
  const evidence=JSON.parse(fs.readFileSync(auditPath)).evidence;assert.equal(evidence.final_pdf_sha256,sha(fs.readFileSync(signedPath)));assert.equal(evidence.snapshot.canonical_sha256,sha(fs.readFileSync(canonicalPath)));
  assert.equal(evidence.schema,'sparksprint-disposable-allura-placement-v7');
  assert.equal(evidence.snapshot.origin_source_sha256,sha(fs.readFileSync(sourcePath)));
  assert.equal(evidence.events[1].placement_values['client-sign'],'Alex Example');assert.equal(evidence.events[2].placement_values['agency-sign'],'Taylor Example');
  for(const [event,ownName] of [[evidence.events[1],'Alex Example'],[evidence.events[2],'Taylor Example']]){
   const mark=event.script_adoption.signature;
   assert.equal(mark.style,'allura-v1');assert.equal(mark.font,'Allura');assert.equal(mark.font_sha256,alluraSha);assert.equal(mark.text,ownName);
   const {sha256,...adoption}=mark;assert.equal(sha256,sha(JSON.stringify(adoption)));
  }
  assert.deepEqual(evidence.events[1].field_values,{...inputValues,cancel:false});
  await other.reload();assert.equal(await find(other).count(),0);await snap(client,'training-registration-form-completed');
  console.log('PASS: reference training registration form with explicitly adopted pinned Allura fictional signatures, exact evidence retained.');
 }catch(e){console.error(e);process.exitCode=1;}finally{await browser.close();}
})();

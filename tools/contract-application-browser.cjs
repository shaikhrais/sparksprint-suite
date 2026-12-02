'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),origin='http://127.0.0.1:8088';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw Error('Disposable CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8')),out=process.env.SS_SCREENSHOT_DIR;
const logo=path.join(__dirname,'fixtures/sparksprint-logo-alpha.png'),logoBytes=fs.readFileSync(logo);
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
const fields=[];
function field(id,type,name,role,page,x,y,width=40,height=6,more={}){
 fields.push({id,type,name,role,page,x:x/100,y:y/100,width:width/100,height:height/100,required:true,...more});
}
field('business','company','Business / organization','client',1,8,22);
field('contact','name','Applicant full name','client',1,53,22,40,6,{confirm_placement:true});
field('email','email','Business email','client',1,8,34);
field('phone','phone','Telephone','client',1,53,34);
field('address','address','Business address','client',1,8,46,40,10);
field('service','dropdown','Requested service','client',1,53,46,40,6,{options:['Website development','SEO','Social media']});
field('notes','multiline','Project objectives','client',1,8,60,85,12);
field('budget','currency','Proposed budget (CAD)','client',1,8,78);
field('start','date','Preferred start date','client',1,53,78);
field('contactok','checkbox','May we contact you about this request?','client',1,8,90);
field('reference','reference','Application record reference','system',1,53,90);
field('repeatname','name','Applicant full name (confirmation)','client',2,8,22,40,6,{confirm_placement:true});
field('agencyname','name','Agency representative','agency',2,53,22,40,6,{confirm_placement:true});
field('client-sign','signature','Applicant signature','client',2,8,35,40,8,{confirm_placement:true});
field('agency-sign','signature','Agency signature','agency',2,53,35,40,8,{confirm_placement:true});
field('client-init','initials','Applicant initials','client',2,8,51,40,6,{confirm_placement:true});
field('agency-init','initials','Agency initials','agency',2,53,51,40,6,{confirm_placement:true});
field('confirm','checkbox','Applicant confirms information','client',2,8,64);
field('route','radio','Agency follow-up channel','agency',2,53,64,40,6,{options:['Email','Phone']});
field('date','system-date','Final execution date (UTC)','system',2,8,77);
field('time','system-time','Final execution time (UTC)','system',2,53,77);
field('logo','image','Agency logo / decorative branding','agency',2,53,87,40,10);
const inputValues={business:'Example Studio Inc.',email:'apply@example.test',phone:'9055550100',address:'123 Example Avenue\nHamilton ON',service:'Website development',notes:'New five-page business website.\nMobile design and search visibility.',budget:'1250.00',start:'2026-12-15',contactok:'1',confirm:'1',route:'Email'};
const htmlPage=n=>'<section class="page"><header><img alt="SparkSprint Media logo" src="data:image/png;base64,'+logoBytes.toString('base64')+'"><div><strong>SPARK SPRINT MEDIA INC.</strong><h1>Business service application</h1><p>Fictional demonstration only • Not a real application or obligation</p></div></header><div class="section-title">'+(n===1?'01  Applicant and project details':'02  Review and acknowledgement')+'</div>'+fields.filter(x=>x.page===n).map(x=>'<div class="field" style="left:'+x.x*100+'%;top:'+(x.y*100-2.4)+'%;width:'+x.width*100+'%;height:'+(x.height*100+2.4)+'%"><label>'+x.name+'</label><div class="guide"></div></div>').join('')+'<footer>SPARKSPRINT.CA &nbsp; • &nbsp; TEST ONLY &nbsp; • &nbsp; PAGE '+n+' OF 2</footer></section>';
const html='<!doctype html><html><head><style>@page{size:A4;margin:0}*{box-sizing:border-box}body{margin:0;font:14px Arial,sans-serif;color:#173047} .page{position:relative;width:210mm;height:297mm;background:#f2f7ec;break-after:page;overflow:hidden;print-color-adjust:exact;-webkit-print-color-adjust:exact}.page:last-child{break-after:auto}header{position:absolute;left:5%;right:5%;top:3%;height:12%;background:#e2eef4;border-radius:8px;display:flex;align-items:center;gap:20px;padding:16px}header img{width:150px;height:auto}header strong{font-size:12px;letter-spacing:1px;color:#17558a}h1{font-size:25px;margin:4px 0}header p{font-size:12px;margin:4px 0;color:#39566b}.section-title{position:absolute;left:8%;top:15.5%;font-weight:bold;font-size:18px;color:#17558a}.field label{display:block;font-size:12px;color:#39566b;font-weight:bold}.field{position:absolute}.guide{position:absolute;left:0;right:0;bottom:0;height:1px;background:#7890a2}footer{position:absolute;bottom:1%;left:8%;font-size:10px;color:#607483}</style></head><body>'+htmlPage(1)+htmlPage(2)+'</body></html>';
(async()=>{
 const browser=await chromium.launch({headless:true}),contexts=[];
 async function open(name){const c=await browser.newContext({viewport:{width:1440,height:1000}});contexts.push(c);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());const p=await c.newPage();await p.goto(origin+'/?ss_portal=1');await p.locator('#ss-portal-user-login').fill(name);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor();return p;}
 async function submit(p,b){const [r]=await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),b.click()]);assert(r&&r.ok(),'application action rejected');}
 const snap=(p,name)=>p.screenshot({path:path.join(out,name+'.png'),animations:'disabled'});
 try{
  const owner=await open(f.admin),client=await open(f.alpha),other=await open(f.beta),url=origin+'/wp-admin/admin.php?page=sparksprint-contracts';
  const src=await owner.context().newPage();await src.setContent(html);const sourcePath=path.join(out,'Fictional-SparkSprint-Full-Application-Original.pdf');await src.pdf({path:sourcePath,format:'A4',printBackground:true,preferCSSPageSize:true});await src.close();
  await owner.goto(url);let designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();await designer.locator('[data-cd-file]').setInputFiles(sourcePath);await designer.getByText('Local PDF loaded; no upload.',{exact:true}).waitFor();
  const layout={version:1,pdfSha256:sha(fs.readFileSync(sourcePath)),pages:2,fields};const layoutPath=path.join(out,'Fictional-SparkSprint-Full-Application-Layout.json');fs.writeFileSync(layoutPath,JSON.stringify(layout));
  await designer.locator('[data-cd-import]').setInputFiles(layoutPath);await designer.getByText('Matching draft layout loaded.',{exact:true}).waitFor();
  await designer.locator('[data-cd-business-picker]').selectOption(String(f.alpha_business));await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
  await snap(owner,'application-form-design');
  await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();
  await designer.getByText('Exact canonical derivative previewed. Review required; not issued or signed.',{exact:true}).waitFor({timeout:60000});
  const [canonical]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);const canonicalPath=path.join(out,'Fictional-SparkSprint-Full-Application-Canonical.pdf');await canonical.saveAs(canonicalPath);
  const issue=designer.locator('[data-cd-test-issue]');await issue.waitFor();await issue.locator('[name=review]').check();await submit(owner,issue.getByRole('button',{name:'Issue disposable PDF signing test'}));
  const rec=owner.locator('.ss-pdf-signing-record').filter({hasText:'State: issued'});await rec.waitFor();const title=await rec.locator('h3').innerText();const find=p=>p.locator('.ss-pdf-signing-record').filter({has:p.getByRole('heading',{name:title,exact:true})});
  await client.reload();await other.reload();assert.equal(await find(other).count(),0);assert.equal(await client.locator('#ss-contract-designer').count(),0);
  let previewHash;
  async function fill(p,role){
   let r=find(p);
   if(role==='agency'){
    const stage=r.locator('[data-ss-image-stage]');await stage.locator('[name=image]').setInputFiles(logo);await submit(p,stage.getByRole('button',{name:'Stage decorative preview'}));r=find(p);
    const preview=r.locator('[data-ss-image-preview]');previewHash=await preview.locator('[name=preview_sha256]').inputValue();
    const [dl]=await Promise.all([p.waitForEvent('download'),preview.getByRole('button',{name:'Download exact labelled decorative preview'}).click()]);await dl.saveAs(path.join(out,'Fictional-SparkSprint-Full-Application-Logo-Preview.png'));
    assert.equal(sha(fs.readFileSync(path.join(out,'Fictional-SparkSprint-Full-Application-Logo-Preview.png'))),previewHash);await p.reload();r=find(p);
   }
   const form=r.locator('form').filter({has:p.locator('input[name=action][value=ss_pdf_sign_advance]')});
   await form.locator('[name=name]').fill(role==='client'?'Alex Example':'Taylor Example');await form.locator('[name=initials_once]').fill(role==='client'?'AE':'TE');
   for(const field of fields.filter(x=>x.role===role&&Object.hasOwn(inputValues,x.id))){
    const v=form.locator('[name="values['+field.id+']"]');
    if(['checkbox','dropdown'].includes(field.type))await v.selectOption(inputValues[field.id]);
    else if(field.type==='radio')await form.locator('input[name="values['+field.id+']"][value="'+inputValues[field.id]+'"]').check();
    else await v.fill(inputValues[field.id]);
   }
   const group=form.locator('[data-ss-placement-group]');await group.waitFor();
   for(const field of fields.filter(x=>x.role===role&&['name','signature','initials'].includes(x.type)))await group.locator('input[name="placement_ids[]"][value="'+field.id+'"]').check();
   if(role==='agency')await form.locator('[name=image_approved]').check();
   for(const key of ['review','econsent','authority'])await form.locator('[name='+key+']').check();
   await snap(p,'application-form-'+role+'-filled');await submit(p,form.getByRole('button',{name:role==='client'?'Sign disposable PDF test':'Countersign disposable PDF test'}));
  }
  await fill(client,'client');await find(client).getByText(/State: client_signed/).waitFor();await owner.goto(url);await fill(owner,'agency');await client.reload();const final=find(client);await final.getByText(/State: executed/).waitFor();
  const [copy]=await Promise.all([client.waitForEvent('download'),final.getByRole('button',{name:'Download flattened signed test PDF'}).click()]);const signedPath=path.join(out,'Fictional-SparkSprint-Full-Application-Signed.pdf');await copy.saveAs(signedPath);
  const [audit]=await Promise.all([client.waitForEvent('download'),final.getByRole('button',{name:'Download signed test evidence JSON'}).click()]);const auditPath=path.join(out,'Fictional-SparkSprint-Full-Application-Audit.json');await audit.saveAs(auditPath);
  const evidence=JSON.parse(fs.readFileSync(auditPath)).evidence;assert.equal(evidence.final_pdf_sha256,sha(fs.readFileSync(signedPath)));assert.equal(evidence.snapshot.canonical_sha256,sha(fs.readFileSync(canonicalPath)));
  assert.equal(evidence.events[1].placement_values.contact,'Alex Example');assert.equal(evidence.events[1].placement_values.repeatname,'Alex Example');assert.equal(evidence.events[2].image_review.preview_sha256,previewHash);assert.equal(evidence.events[2].image_review.review.image.source_sha256,sha(logoBytes));
  await other.reload();assert.equal(await find(other).count(),0);await snap(client,'application-form-completed');
  console.log('PASS: complete fictional branded application filled by assigned client and agency, signed copy and exact logo approval evidence retained.');
 }catch(e){console.error(e);process.exitCode=1;}finally{await browser.close();}
})();

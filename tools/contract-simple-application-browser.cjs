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
field('business','company','Business / organization','client',1,8,20,40,4.5);
field('contact','name','Applicant full name','client',1,53,20,40,4.5,{confirm_placement:true});
field('email','email','Business email','client',1,8,28,40,4.5);
field('phone','phone','Telephone','client',1,53,28,40,4.5);
field('address','address','Business address','client',1,8,36,40,7);
field('service','dropdown','Requested service','client',1,53,36,40,4.5,{options:['Website development','SEO','Social media']});
field('notes','multiline','Project objectives','client',1,8,47,85,8);
field('budget','currency','Budget (CAD)','client',1,8,58,40,4.5);
field('start','date','Preferred start date','client',1,53,58,40,4.5);
field('contactok','checkbox','Contact permission','client',1,8,66,40,4.5);
field('route','radio','Follow-up channel','agency',1,53,66,40,4.5,{options:['Email','Phone']});
field('repeatname','name','Applicant confirmation name','client',1,8,74,40,4.5,{confirm_placement:true});
field('agencyname','name','Agency representative','agency',1,53,74,40,4.5,{confirm_placement:true});
field('client-sign','signature','Applicant signature','client',1,8,82,40,5.5,{confirm_placement:true});
field('agency-sign','signature','Agency signature','agency',1,53,82,40,5.5,{confirm_placement:true});
field('client-init','initials','Applicant initials','client',1,8,92,40,4.5,{confirm_placement:true});
field('agency-init','initials','Agency initials','agency',1,53,92,40,4.5,{confirm_placement:true});
field('date','system-date','Execution date (UTC)','system',1,8,12,40,4.5);
field('reference','reference','Record reference','system',1,53,12,40,4.5);
const inputValues={business:'Example Studio Inc.',email:'apply@example.test',phone:'9055550100',address:'123 Example Avenue\nHamilton ON',service:'Website development',notes:'New five-page business website.\nMobile design and search visibility.',budget:'1250.00',start:'2026-12-15',contactok:'1',confirm:'1',route:'Email'};
const html='<!doctype html><html><head><style>@page{size:A4;margin:0}*{box-sizing:border-box}body{margin:0;font:12px Arial,sans-serif;color:#202c36}.page{position:relative;width:210mm;height:297mm;background:#fff;overflow:hidden;print-color-adjust:exact}header{position:absolute;left:8%;right:7%;top:2%;height:8%;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #b5bfc7}header img{width:100px;height:auto}header h1{font-size:24px;margin:0 0 3px}header p{margin:0;font-size:11px;color:#5b6670}.field{position:absolute}.field label{display:block;font-size:11px;color:#303b44;font-weight:600}.guide{position:absolute;left:0;right:0;bottom:0;height:1px;background:#c2c9cf}footer{position:absolute;bottom:.6%;left:8%;font-size:9px;color:#65717a}</style></head><body><section class="page"><header><div><h1>Business service application</h1><p>Spark Sprint Media Inc. • Fictional demonstration only</p></div><img alt="SparkSprint logo" src="data:image/png;base64,'+logoBytes.toString('base64')+'"></header>'+fields.map(x=>'<div class="field" style="left:'+x.x*100+'%;top:'+(x.y*100-1.5)+'%;width:'+x.width*100+'%;height:'+(x.height*100+1.5)+'%"><label>'+x.name+'</label><div class="guide"></div></div>').join('')+'<footer>SPARKSPRINT.CA • TEST ONLY • NO REAL OBLIGATION</footer></section></body></html>';
(async()=>{
 const browser=await chromium.launch({headless:true}),contexts=[];
 async function open(name){const c=await browser.newContext({viewport:{width:1440,height:1000}});contexts.push(c);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());const p=await c.newPage();await p.goto(origin+'/?ss_portal=1');await p.locator('#ss-portal-user-login').fill(name);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor();return p;}
 async function submit(p,b){const [r]=await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),b.click()]);assert(r&&r.ok(),'application action rejected');}
 const snap=(p,name)=>p.screenshot({path:path.join(out,name+'.png'),animations:'disabled'});
 try{
  const owner=await open(f.admin),client=await open(f.alpha),other=await open(f.beta),url=origin+'/wp-admin/admin.php?page=sparksprint-contracts';
  const src=await owner.context().newPage();await src.setContent(html);const sourcePath=path.join(out,'Fictional-SparkSprint-Simple-Application-Original.pdf');await src.pdf({path:sourcePath,format:'A4',printBackground:true,preferCSSPageSize:true});await src.close();
  await owner.goto(url);let designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();assert.equal(await designer.locator('.ss-cd-grid > aside:first-child nav[aria-label="Contract template selection"] [data-cd-template]').count(),1);await designer.locator('[data-cd-template-entity]').selectOption('vendor');assert.equal(await designer.locator('[data-cd-template] option[value]:not([value=""])').count(),15);await designer.locator('[data-cd-template]').selectOption('40-supplier-agreements');await designer.locator('[data-cd-template-load]').click();await designer.getByText('Fresh blank template loaded; choose a mapped customer. Not saved, issued or signed.',{exact:true}).waitFor({timeout:60000});assert.equal(await designer.locator('[data-cd-list] li').count(),29);await designer.locator('.ss-cd-preset-group').filter({hasText:'People and companies'}).locator('summary').click();await designer.locator('[data-cd-preset=legal-name]').click();assert.equal(await designer.locator('[data-cd-name]').inputValue(),'Legal company name');assert.equal(await designer.locator('[data-cd-owner]').inputValue(),'client');await designer.locator('[data-cd-remove]').click();assert.equal(await designer.locator('[data-cd-list] li').count(),29);await designer.locator('[data-cd-template-entity]').selectOption('service_provider');assert.equal(await designer.locator('[data-cd-template] option[value]:not([value=""])').count(),18);await designer.locator('[data-cd-template-entity]').selectOption('business_partner');assert.equal(await designer.locator('[data-cd-template] option[value]:not([value=""])').count(),16);await designer.locator('[data-cd-template-entity]').selectOption('customer');await designer.locator('[data-cd-template]').selectOption('00-master-service-contract');await designer.locator('[data-cd-template-load]').click();await designer.getByText('Fresh blank template loaded; choose a mapped customer. Not saved, issued or signed.',{exact:true}).waitFor({timeout:60000});assert.equal(await designer.locator('[data-cd-list] li').count(),79);assert.equal(await designer.locator('[data-cd-business]').inputValue(),'');await designer.locator('[data-cd-template-category]').selectOption('Monthly operations');await designer.locator('[data-cd-template-subcategory]').selectOption('Content submission');assert.equal(await designer.locator('[data-cd-template] option[value]:not([value=""])').count(),1);await designer.locator('[data-cd-template]').selectOption('14-monthly-content-submission');await designer.locator('[data-cd-template-load]').click();await designer.getByText('Fresh blank template loaded; choose a mapped customer. Not saved, issued or signed.',{exact:true}).waitFor({timeout:60000});assert.equal(await designer.locator('[data-cd-list] li').count(),12);await designer.locator('[data-cd-file]').setInputFiles(sourcePath);await designer.getByText('Local PDF loaded; no upload.',{exact:true}).waitFor();
  const layout={version:1,pdfSha256:sha(fs.readFileSync(sourcePath)),pages:1,fields};const layoutPath=path.join(out,'Fictional-SparkSprint-Simple-Application-Layout.json');fs.writeFileSync(layoutPath,JSON.stringify(layout));
  await designer.locator('[data-cd-import]').setInputFiles(layoutPath);await designer.getByText('Matching draft layout loaded.',{exact:true}).waitFor();
  await designer.locator('[data-cd-business-picker]').selectOption(String(f.alpha_business));await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
  await snap(owner,'simple-application-form-design');
  await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();
  await designer.getByText('Exact canonical derivative previewed. Review required; not issued or signed.',{exact:true}).waitFor({timeout:60000});
  const [canonical]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);const canonicalPath=path.join(out,'Fictional-SparkSprint-Simple-Application-Canonical.pdf');await canonical.saveAs(canonicalPath);
  const issue=designer.locator('[data-cd-test-issue]');await issue.waitFor();await issue.locator('[name=review]').check();await submit(owner,issue.getByRole('button',{name:'Issue disposable PDF signing test'}));
  const rec=owner.locator('.ss-pdf-signing-record').filter({hasText:'State: issued'});await rec.waitFor();const title=await rec.locator('h3').innerText();const find=p=>p.locator('.ss-pdf-signing-record').filter({has:p.getByRole('heading',{name:title,exact:true})});
  await client.reload();await other.reload();assert.equal(await find(other).count(),0);assert.equal(await client.locator('#ss-contract-designer').count(),0);
  
  async function fill(p,role){
   let r=find(p);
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
   for(const key of ['review','econsent','authority'])await form.locator('[name='+key+']').check();
   await snap(p,'simple-application-form-'+role+'-filled');await submit(p,form.getByRole('button',{name:role==='client'?'Sign disposable PDF test':'Countersign disposable PDF test'}));
  }
  await fill(client,'client');await find(client).getByText(/State: client_signed/).waitFor();await owner.goto(url);await fill(owner,'agency');await client.reload();const final=find(client);await final.getByText(/State: executed/).waitFor();
  const [copy]=await Promise.all([client.waitForEvent('download'),final.getByRole('button',{name:'Download flattened signed test PDF'}).click()]);const signedPath=path.join(out,'Fictional-SparkSprint-Simple-Application-Signed.pdf');await copy.saveAs(signedPath);
  const [audit]=await Promise.all([client.waitForEvent('download'),final.getByRole('button',{name:'Download signed test evidence JSON'}).click()]);const auditPath=path.join(out,'Fictional-SparkSprint-Simple-Application-Audit.json');await audit.saveAs(auditPath);
  const evidence=JSON.parse(fs.readFileSync(auditPath)).evidence;assert.equal(evidence.final_pdf_sha256,sha(fs.readFileSync(signedPath)));assert.equal(evidence.snapshot.canonical_sha256,sha(fs.readFileSync(canonicalPath)));
  assert.equal(evidence.events[1].placement_values.contact,'Alex Example');assert.equal(evidence.events[1].placement_values.repeatname,'Alex Example');assert.equal(evidence.events[2].placement_values['agencyname'],'Taylor Example');
  await other.reload();assert.equal(await find(other).count(),0);await snap(client,'simple-application-form-completed');
  console.log('PASS: simple one-page fictional application filled and signed by assigned parties, exact evidence retained.');
 }catch(e){console.error(e);process.exitCode=1;}finally{await browser.close();}
})();

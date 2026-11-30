'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE),origin='http://127.0.0.1:8088',portal=origin+'/?ss_portal=1';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw Error('Disposable CI only');
const f=JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES,'utf8')),out=process.env.SS_SCREENSHOT_DIR;
const title='DEMO ONLY - Website services agreement';
const body=`FICTIONAL TEST AGREEMENT - NOT A REAL OBLIGATION
Service provider: Spark Sprint Media Inc. (demonstration role).
Service recipient: Fictional Alpha Studio (nonexistent test company).
1. Scope: design a five-page informational website, mobile responsive, with contact form and basic SEO metadata.
2. Deliverables: home, about, services, contact and privacy pages; two review rounds; handover of approved site files and written instructions.
3. Timing: proposed 20 business days after receipt of approved content and access. Client to supply accurate materials and approve deliverables within five business days.
4. Demonstration price: CAD 1,000 + applicable HST; 50% at commencement and 50% after acceptance. No actual charges or payment authorization.
5. Changes: agree scope, fees and schedule in writing before additional work. No guaranteed rankings, leads or revenue.
6. Ownership: approved original custom work transfers on full payment; pre-existing tools and third-party licenses remain with their respective owners.
7. Confidentiality and privacy: use authorized access only, protect business information, and avoid including credentials or personal data in email. Agree retention and handover.
8. Termination: written notice, payment for agreed completed work, and a documented handover. Resolve disputes through good-faith discussion; Ontario law applies.
9. Electronic execution: each authorized representative reviews and signs the exact record voluntarily. Both parties may retain a copy of the executed agreement. Any amendment requires a new approved record.
10. This is an illustrative test only, not a client contract or legal advice.`;
(async()=>{const browser=await chromium.launch({headless:true}),contexts=[];
 async function open(name,mobile=false){const c=await browser.newContext(mobile?{viewport:{width:390,height:844},isMobile:true,hasTouch:true,deviceScaleFactor:2}:{viewport:{width:1440,height:1000}});contexts.push(c);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());const p=await c.newPage();await p.goto(portal);await p.locator('#ss-portal-user-login').fill(name);await p.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);await p.locator('#ss-portal-submit').click();await p.locator('.ss-app-title').waitFor();return p;}
 async function submit(p,button){const [r]=await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),button.click()]);assert(r&&r.ok(),'contract action failed');}
 const snap=(p,name)=>p.screenshot({path:path.join(out,name+'.png'),fullPage:false,animations:'disabled'});
 async function waitCanonical(p,designer,label){
  try{
   await p.waitForFunction(()=>{const text=document.querySelector('#ss-contract-designer [data-cd-status]')?.textContent||'';return text==='Exact canonical derivative previewed. Review required; not issued or signed.'||text.startsWith('Normalization failed at ');},{},{timeout:60000});
   const status=await designer.locator('[data-cd-status]').innerText();
   assert.equal(status,'Exact canonical derivative previewed. Review required; not issued or signed.',label+' normalization did not complete');
  }catch(e){
   const state=await designer.evaluate(root=>({status:root.querySelector('[data-cd-status]')?.textContent,revision:root.querySelector('[data-cd-revision]')?.textContent,selectedRevision:root.querySelector('[data-cd-reopen]')?.value,page:root.querySelector('[data-cd-page]')?.textContent,normalizeDisabled:root.querySelector('[data-cd-normalize]')?.disabled,normalizePanelHidden:root.querySelector('[data-cd-normalize-panel]')?.hidden,canonicalNoticeHidden:root.querySelector('[data-cd-canonical-notice]')?.hidden,testIssueHidden:root.querySelector('[data-cd-test-issue]')?.hidden,fieldLabels:[...root.querySelectorAll('[data-cd-list] button')].map(n=>n.textContent)})).catch(()=>({status:'Designer unavailable'}));
   console.error(label+' normalization diagnostic:',JSON.stringify(state));
   await designer.screenshot({path:path.join(out,'contract-normalization-'+label+'-failure.png'),animations:'disabled'}).catch(async()=>{await snap(p,'contract-normalization-'+label+'-failure').catch(()=>{});});
   throw e;
  }
 }

 try{
 const owner=await open(f.admin),client=await open(f.alpha),other=await open(f.beta);
 const url=origin+'/wp-admin/admin.php?page=sparksprint-contracts';
 await owner.goto(url);
 const sample=await owner.context().newPage();await sample.setContent('<html><head><style>@page{size:A4;margin:18mm}body{font:18px Arial;background:#dcefcf;-webkit-print-color-adjust:exact;print-color-adjust:exact}.sample-swatch{width:280px;height:180px;margin:24px 0}.second{break-before:page}</style></head><body><h1>Fictional contract field layout</h1><p>Provider and recipient</p><p>Signature area</p><div class="sample-swatch" style="background:#e00000"></div><section class="second"><h1>Fictional second page</h1><p>Raster verification only</p><div class="sample-swatch" style="background:#0000e0"></div></section></body></html>');const samplePath=path.join(out,'Fictional-Field-Designer-Source.pdf');await sample.pdf({path:samplePath,format:'A4',printBackground:true});await sample.close();
 let designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();
 await designer.locator('[data-cd-file]').setInputFiles(samplePath);
 await designer.getByText('Local PDF loaded; no upload.',{exact:true}).waitFor({timeout:30000});
 await designer.locator('[data-cd-palette]').getByRole('button',{name:'signature',exact:true}).click();
 await designer.locator('[data-cd-name]').fill('Client signature');await designer.locator('[data-cd-name]').blur();
 await designer.locator('[data-cd-x]').fill('40');await designer.locator('[data-cd-x]').blur();
 await designer.locator('[data-cd-role]').selectOption('agency');
 await designer.locator('[data-cd-palette]').getByRole('button',{name:'signature',exact:true}).click();
 await designer.locator('[data-cd-name]').fill('Agency signature');await designer.locator('[data-cd-name]').blur();
 assert.equal(await designer.locator('.ss-cd-field').count(),2);
 await designer.screenshot({path:path.join(out,'contract-pdf-designer.png'),animations:'disabled'});
 const [layout]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-export]').click()]);const layoutPath=path.join(out,'contract-layout-draft.json');await layout.saveAs(layoutPath);
 const parsed=JSON.parse(fs.readFileSync(layoutPath,'utf8'));assert.equal(parsed.fields.length,2);assert.equal(parsed.fields[0].name,'Client signature');assert.equal(parsed.fields[1].role,'agency');assert.match(parsed.pdfSha256,/^[a-f0-9]{64}$/);
 await designer.locator('[data-cd-import]').setInputFiles(layoutPath);await designer.getByText('Matching draft layout loaded.',{exact:true}).waitFor();assert.equal(await designer.locator('.ss-cd-field').count(),2);
 await designer.locator('[data-cd-business-picker]').selectOption(String(f.alpha_business));assert.equal(await designer.locator('[data-cd-business]').inputValue(),String(f.alpha_business));
 await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();
 await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
 const firstRevision=await designer.locator('[data-cd-reopen]').inputValue();assert.match(firstRevision,/^[1-9][0-9]*$/);
 const saveNonce=await designer.locator('[data-cd-storage]').getAttribute('data-cd-save-nonce');
 const loadNonce=await designer.locator('[data-cd-storage]').getAttribute('data-cd-load-nonce');
 // Access-control check with synthetic accounts only: own customer is not allowed to read owner-only drafts.
 for(const p of [client,other]){
  const denied=await p.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_contract_pdf_load',draft:firstRevision,_wpnonce:loadNonce}});
  assert.equal(denied.status(),403,'Customer PDF draft access not denied');
 }
 const invalid=await owner.request.post(origin+'/wp-admin/admin-post.php',{multipart:{action:'ss_contract_pdf_save',business:String(f.alpha_business),confirm:'1',layout:JSON.stringify({...parsed,pdfSha256:'0'.repeat(64)}),_wpnonce:saveNonce,pdf:{name:'synthetic.pdf',mimeType:'application/pdf',buffer:fs.readFileSync(samplePath)}}});
 assert.equal(invalid.status(),400,'Source digest mismatch not rejected');
 await owner.reload();designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();
 await designer.locator('[data-cd-reopen]').selectOption(firstRevision);await designer.locator('[data-cd-load]').click();
 await designer.getByText('Matching encrypted private draft reopened.',{exact:true}).waitFor();
 assert.equal(await designer.locator('.ss-cd-field').count(),2);
 const [restored]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-export]').click()]);const restoredPath=path.join(out,'contract-layout-restored.json');await restored.saveAs(restoredPath);
 assert.deepEqual(JSON.parse(fs.readFileSync(restoredPath,'utf8')),parsed,'Restored layout changed');
 await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();
 await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
 assert.notEqual(await designer.locator('[data-cd-reopen]').inputValue(),firstRevision,'Revision was overwritten');
 await designer.screenshot({path:path.join(out,'contract-private-pdf-draft.png'),animations:'disabled'});
 await designer.locator('[data-cd-role]').selectOption('prefill');
 await designer.locator('[data-cd-palette]').getByRole('button',{name:'text',exact:true}).click();
 await designer.locator('[data-cd-name]').fill('Fictional sender reference');await designer.locator('[data-cd-name]').blur();
 assert.equal(await designer.locator('[data-cd-prefill-panel]').isVisible(),false,'Prefill not available for unsaved layout');
 await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();
 await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
 await designer.locator('[data-cd-prefill-panel]').waitFor();
 const prefillBase=await designer.locator('[data-cd-reopen]').inputValue();
 await designer.locator('[data-cd-prefill-id]').fill('  Fictional sender reference value  ');
 await designer.locator('[data-cd-prefill-confirm]').check();await designer.locator('[data-cd-saveprefill]').click();
 await designer.getByText('Validated prefill saved as a new private draft revision. Not issued or signed.',{exact:true}).waitFor();
 const prefillRevision=await designer.locator('[data-cd-reopen]').inputValue();assert.notEqual(prefillRevision,prefillBase);
 await owner.reload();designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();
 await designer.locator('[data-cd-reopen]').selectOption(prefillRevision);await designer.locator('[data-cd-load]').click();
 await designer.getByText('Matching encrypted private draft reopened.',{exact:true}).waitFor();
 assert.equal(await designer.locator('[data-cd-prefill-id]').inputValue(),'Fictional sender reference value');
 assert.equal(await designer.locator('.ss-cd-field').count(),3);
 await designer.locator('[data-cd-prefill-panel]').screenshot({path:path.join(out,'contract-owner-prefill.png'),animations:'disabled'});
 await designer.locator('[data-cd-normalize-panel]').waitFor();
 await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();
 await waitCanonical(owner,designer,'initial');
 await designer.locator('[data-cd-canonical-notice]').waitFor();assert.equal(await designer.locator('[data-cd-save]').isDisabled(),true);
 assert.equal(await designer.locator('[data-cd-palette]').getByRole('button',{name:'text',exact:true}).isDisabled(),true);
 const canonicalId=await designer.locator('[data-cd-reopen]').inputValue();assert.notEqual(canonicalId,prefillRevision);
 const [canonicalDownload]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);
 const canonicalPath=path.join(out,'Fictional-Canonical-Raster-Review-Required.pdf');await canonicalDownload.saveAs(canonicalPath);
 const currentLoadNonce=await designer.locator('[data-cd-storage]').getAttribute('data-cd-load-nonce');
 const canonicalResponse=await owner.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_contract_pdf_load',draft:canonicalId,_wpnonce:currentLoadNonce}});
 assert.equal(canonicalResponse.status(),200);const canonical=(await canonicalResponse.json()).data;
 const canonicalBytes=fs.readFileSync(canonicalPath);assert.deepEqual(canonicalBytes,Buffer.from(canonical.source,'base64'));
 assert.equal(canonical.variant,'raster_derivative');assert.equal(canonical.normalization.state,'review_required');assert.equal(canonical.normalization.origin_record,Number(prefillRevision));assert.equal(canonical.normalization.origin_source_sha256,parsed.pdfSha256);
 assert.equal(canonical.layout.pdfSha256,crypto.createHash('sha256').update(canonicalBytes).digest('hex'));assert.notEqual(canonical.layout.pdfSha256,parsed.pdfSha256);assert.equal(canonical.normalization.geometry.length,2);
 assert.equal(canonical.prefill,null);
 assert.equal(canonical.test_signing.eligible,false,'Unsupported prefill layout must not be eligible for test signing');
 fs.writeFileSync(path.join(out,'Fictional-Canonical-Raster-Manifest.json'),JSON.stringify({derivative_sha256:canonical.layout.pdfSha256,origin_source_sha256:parsed.pdfSha256,geometry:canonical.normalization.geometry},null,2));
 const deniedDerivative=await other.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_contract_pdf_load',draft:canonicalId,_wpnonce:currentLoadNonce}});assert.equal(deniedDerivative.status(),403);
 await designer.screenshot({path:path.join(out,'contract-canonical-raster-preview.png'),animations:'disabled'});
 await designer.locator('[data-cd-next]').click();await designer.getByText('Page 2 of 2',{exact:true}).waitFor();
 await designer.locator('[data-cd-reopen]').selectOption(prefillRevision);await designer.locator('[data-cd-load]').click();
 await designer.getByText('Matching encrypted private draft reopened.',{exact:true}).waitFor();
 assert.equal(await designer.locator('[data-cd-prefill-id]').inputValue(),'Fictional sender reference value');
 assert.equal(await designer.locator('[data-cd-canonical-notice]').isVisible(),false);
 // Narrow candidate signing workflow: only two required signatures, no other fields.
 const list=designer.locator('[data-cd-list]');
 await list.getByRole('button',{name:/Fictional sender reference/}).click();await designer.locator('[data-cd-remove]').click();
 async function placement(name,y){
  await list.getByRole('button',{name:new RegExp(name)}).click();
  for(const [key,value] of [['x','10'],['width','80'],['y',String(y)],['height','8']]){
   await designer.locator('[data-cd-'+key+']').fill(value);await designer.locator('[data-cd-'+key+']').blur();
  }
 }
 await placement('Client signature',70);await placement('Agency signature',82);
 await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();
 await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
 const twoSignatureSource=await designer.locator('[data-cd-reopen]').inputValue();
 await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();
 await waitCanonical(owner,designer,'signing');
 const [frozenDownload]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);
 const frozenPath=path.join(out,'Fictional-Signing-Canonical-Test.pdf');await frozenDownload.saveAs(frozenPath);
 const signingId=await designer.locator('[data-cd-reopen]').inputValue(),signingNonce=await designer.locator('[data-cd-storage]').getAttribute('data-cd-load-nonce');
 const signingReadback=await owner.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_contract_pdf_load',draft:signingId,_wpnonce:signingNonce}});
 assert.equal(signingReadback.status(),200);const signingDraft=(await signingReadback.json()).data;
 const readiness=signingDraft.test_signing;
 const issueTest=designer.locator('[data-cd-test-issue]');
 try{
  assert.equal(readiness.eligible,true,'Server denied exact canonical test issue: '+readiness.reason);
  assert.equal(readiness.derivative_id,Number(signingId));assert.equal(readiness.canonical_sha256,crypto.createHash('sha256').update(fs.readFileSync(frozenPath)).digest('hex'));assert.equal(readiness.layout_sha256,signingDraft.layout_sha256);
  await issueTest.waitFor();
  assert.equal(await issueTest.locator('[name=derivative]').inputValue(),signingId);
  assert.equal(await issueTest.locator('[name=canonical_sha256]').inputValue(),readiness.canonical_sha256);
  assert.equal(await issueTest.locator('[name=layout_sha256]').inputValue(),readiness.layout_sha256);
 }catch(e){
  const dom=await issueTest.evaluate(form=>({hidden:form.hidden,names:[...form.elements].map(input=>({name:input.name,type:input.type,associated:input.form===form})),message:document.querySelector('#ss-contract-designer [data-cd-issue-readiness]')?.textContent})).catch(()=>({unavailable:true}));
  console.error('Disposable issue form diagnostic:',JSON.stringify({readiness,fields:signingDraft.layout.fields,dom}));
  await designer.screenshot({path:path.join(out,'contract-signing-issue-form-failure.png'),animations:'disabled'}).catch(()=>{});throw e;
 }
 await issueTest.locator('[name=review]').check();await submit(owner,issueTest.getByRole('button',{name:'Issue disposable PDF signing test'}));
 const testRecord=owner.locator('.ss-pdf-signing-record').filter({hasText:'State: issued'});await testRecord.waitFor();
 const testTitle=await testRecord.locator('h3').innerText();
 const testFind=p=>p.locator('.ss-pdf-signing-record').filter({has:p.getByRole('heading',{name:testTitle,exact:true})});
 await client.reload();await other.reload();let clientTest=testFind(client);await clientTest.waitFor();assert.equal(await testFind(other).count(),0);
 const [clientFrozen]=await Promise.all([client.waitForEvent('download'),clientTest.getByRole('button',{name:'Download exact frozen canonical test PDF'}).click()]);
 const clientFrozenPath=path.join(out,'Fictional-Client-Signing-Canonical-Test.pdf');await clientFrozen.saveAs(clientFrozenPath);assert.deepEqual(fs.readFileSync(clientFrozenPath),fs.readFileSync(frozenPath));
 const clientSign=clientTest.locator('form').filter({has:client.locator('input[name=action][value=ss_pdf_sign_advance]')});
 await clientSign.locator('[name=name]').fill('Fictional Client Signer');for(const name of ['review','econsent','authority'])await clientSign.locator('[name='+name+']').check();
 await clientSign.scrollIntoViewIfNeeded();await snap(client,'contract-disposable-pdf-client-sign');await submit(client,clientSign.getByRole('button',{name:'Sign disposable PDF test'}));
 await testFind(client).getByText(/State: client_signed/).waitFor();
 await owner.goto(url);const ownerTest=testFind(owner),ownerSign=ownerTest.locator('form').filter({has:owner.locator('input[name=action][value=ss_pdf_sign_advance]')});
 await ownerSign.locator('[name=name]').fill('Fictional Agency Signer');for(const name of ['review','econsent','authority'])await ownerSign.locator('[name='+name+']').check();
 await ownerSign.scrollIntoViewIfNeeded();await snap(owner,'contract-disposable-pdf-owner-sign');await submit(owner,ownerSign.getByRole('button',{name:'Countersign disposable PDF test'}));
 await client.reload();clientTest=testFind(client);await clientTest.getByText(/State: executed/).waitFor();
 await clientTest.scrollIntoViewIfNeeded();await snap(client,'contract-disposable-pdf-executed');
 const [signedTest]=await Promise.all([client.waitForEvent('download'),clientTest.getByRole('button',{name:'Download flattened signed test PDF'}).click()]);
 const signedTestPath=path.join(out,'Fictional-Flattened-Signed-Test.pdf');await signedTest.saveAs(signedTestPath);
 const [signedEvidence]=await Promise.all([client.waitForEvent('download'),clientTest.getByRole('button',{name:'Download signed test evidence JSON'}).click()]);
 const signedEvidencePath=path.join(out,'Fictional-Flattened-Signed-Test-Audit.json');await signedEvidence.saveAs(signedEvidencePath);
 const testAudit=JSON.parse(fs.readFileSync(signedEvidencePath,'utf8')),testEvidence=testAudit.evidence;
 assert.equal(testEvidence.snapshot.canonical_sha256,crypto.createHash('sha256').update(fs.readFileSync(frozenPath)).digest('hex'));
 assert.equal(testEvidence.final_pdf_sha256,crypto.createHash('sha256').update(fs.readFileSync(signedTestPath)).digest('hex'));assert.notEqual(testEvidence.final_pdf_sha256,testEvidence.snapshot.canonical_sha256);
 assert.equal(testEvidence.snapshot_sha256,crypto.createHash('sha256').update(JSON.stringify(testEvidence.snapshot)).digest('hex'));
 assert.equal(testAudit.evidence_sha256,crypto.createHash('sha256').update(JSON.stringify(testEvidence)).digest('hex'));
 assert.deepEqual(testEvidence.events.map(x=>x.event),['issued','client_signed','agency_signed']);assert.equal(testEvidence.events[1].typed_name,'Fictional Client Signer');assert.equal(testEvidence.events[2].typed_name,'Fictional Agency Signer');
 assert.equal(await clientTest.locator('input[name=action][value=ss_pdf_sign_advance]').count(),0);
 await other.reload();assert.equal(await testFind(other).count(),0);
 console.log('PASS: disposable canonical PDF test issue, mapped customer review/sign, separate owner countersign, exact immutable flattened test PDF and audit download.');
 // Separate scalar fixture; do not change or reopen the prior executed two-signature record.
 await owner.goto(url);designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();
 await designer.locator('[data-cd-reopen]').selectOption(twoSignatureSource);await designer.locator('[data-cd-load]').click();
 await designer.getByText('Matching encrypted private draft reopened.',{exact:true}).waitFor();
 await designer.locator('[data-cd-next]').click();await designer.getByText('Page 2 of 2',{exact:true}).waitFor();
 async function addScalar(type,role,name,x,y,height=7){
  await designer.locator('[data-cd-role]').selectOption(role);
  await designer.locator('[data-cd-palette]').getByRole('button',{name:type.replaceAll('-',' '),exact:true}).click();
  await designer.locator('[data-cd-name]').fill(name);await designer.locator('[data-cd-name]').blur();
  for(const [key,value] of [['x',String(x)],['width','40'],['y',String(y)],['height',String(height)]]){
   await designer.locator('[data-cd-'+key+']').fill(value);await designer.locator('[data-cd-'+key+']').blur();
  }
 }
 await addScalar('text','client','Fictional client project',8,45);
 await addScalar('checkbox','client','Fictional client decision',53,45);
 await addScalar('currency','agency','Fictional agency amount',8,57);
 await addScalar('initials','agency','Fictional agency initials',53,57);
 await addScalar('system-date','system','Final UTC date',8,69);
 await addScalar('system-time','system','Final UTC time',53,69);
 await addScalar('dropdown','client','Fictional service choice',8,5);
 await designer.locator('[data-cd-options]').fill('Website\nSocial media');await designer.locator('[data-cd-options]').blur();
 await addScalar('radio','agency','Fictional delivery choice',53,5);
 await designer.locator('[data-cd-options]').fill('Digital\nPrint');await designer.locator('[data-cd-options]').blur();
 await addScalar('number','client','Fictional quantity A',8,17);
 const quantityA=await designer.locator('[data-cd-field-id]').inputValue();
 await addScalar('number','agency','Fictional quantity B',53,17);
 const quantityB=await designer.locator('[data-cd-field-id]').inputValue();
 await addScalar('calculated','system','Fictional sum',8,29);
 await designer.locator('[data-cd-calc-inputs]').fill(quantityA+'\n'+quantityB);await designer.locator('[data-cd-calc-inputs]').blur();
 await addScalar('signing-date','system','Client signed UTC date',8,81);
 await designer.locator('[data-cd-signing-party]').selectOption('client');
 await addScalar('signing-time','system','Client signed UTC time',53,81);
 await designer.locator('[data-cd-signing-party]').selectOption('client');
 await addScalar('signing-date','system','Agency signed UTC date',8,91);
 await designer.locator('[data-cd-signing-party]').selectOption('agency');
 await addScalar('signing-time','system','Agency signed UTC time',53,91);
 await designer.locator('[data-cd-signing-party]').selectOption('agency');
 await designer.locator('[data-cd-prev]').click();await designer.getByText('Page 1 of 2',{exact:true}).waitFor();
 await addScalar('name','client','Fictional contact name',8,5);
 await addScalar('company','client','Fictional company',53,5);
 await addScalar('title','agency','Fictional title',8,17);
 await addScalar('email','client','Fictional email',53,17);
 await addScalar('phone','agency','Fictional phone',8,29);
 await addScalar('reference','system','Immutable test record reference',53,29);
 await addScalar('multiline','client','Fictional project notes',8,42,13);
 await addScalar('address','agency','Fictional business address',53,42,13);



 await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();
 await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
 await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();await waitCanonical(owner,designer,'scalar');
 const [scalarCanonicalDownload]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);
 const scalarCanonicalPath=path.join(out,'Fictional-Scalar-Canonical-Test.pdf');await scalarCanonicalDownload.saveAs(scalarCanonicalPath);
 const scalarId=await designer.locator('[data-cd-reopen]').inputValue(),scalarNonce=await designer.locator('[data-cd-storage]').getAttribute('data-cd-load-nonce');
 const scalarReadback=await owner.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_contract_pdf_load',draft:scalarId,_wpnonce:scalarNonce}});
 assert.equal(scalarReadback.status(),200);const scalarDraft=(await scalarReadback.json()).data;assert.equal(scalarDraft.test_signing.eligible,true,scalarDraft.test_signing.reason+" "+JSON.stringify(scalarDraft.layout.fields));
 const scalarFields=Object.fromEntries(scalarDraft.layout.fields.map(field=>[field.name,field.id]));
 const scalarIssue=designer.locator('[data-cd-test-issue]');await scalarIssue.waitFor();await scalarIssue.locator('[name=review]').check();await submit(owner,scalarIssue.getByRole('button',{name:'Issue disposable PDF signing test'}));
 const scalarRecord=owner.locator('.ss-pdf-signing-record').filter({hasText:'State: issued'});await scalarRecord.waitFor();const scalarTitle=await scalarRecord.locator('h3').innerText();
 const scalarFind=p=>p.locator('.ss-pdf-signing-record').filter({has:p.getByRole('heading',{name:scalarTitle,exact:true})});
 await client.reload();await other.reload();let scalarClient=scalarFind(client);await scalarClient.waitFor();assert.equal(await scalarFind(other).count(),0);
 const [scalarClientSource]=await Promise.all([client.waitForEvent('download'),scalarClient.getByRole('button',{name:'Download exact frozen canonical test PDF'}).click()]);
 const scalarClientPath=path.join(out,'Fictional-Scalar-Client-Canonical-Test.pdf');await scalarClientSource.saveAs(scalarClientPath);assert.deepEqual(fs.readFileSync(scalarClientPath),fs.readFileSync(scalarCanonicalPath));
 const scalarClientForm=scalarClient.locator('form').filter({has:client.locator('input[name=action][value=ss_pdf_sign_advance]')});
 assert.equal(await scalarClientForm.locator('[name^="values["]').count(),8);
 const valueField=(form,label)=>form.locator('[name="values['+scalarFields[label]+']"]');
 await valueField(scalarClientForm,'Fictional client project').fill('Project Alpha');
 await valueField(scalarClientForm,'Fictional client decision').selectOption('0');
 await valueField(scalarClientForm,'Fictional service choice').selectOption('Website');
 await valueField(scalarClientForm,'Fictional quantity A').fill('12');
 await valueField(scalarClientForm,'Fictional contact name').fill('Alex Test');
 await valueField(scalarClientForm,'Fictional company').fill('Example Studio');
 await valueField(scalarClientForm,'Fictional email').fill('qa@example.test');
 await valueField(scalarClientForm,'Fictional project notes').fill('Line one\nLine two');
 await scalarClientForm.locator('[name=name]').fill('Fictional Scalar Client');for(const name of ['review','econsent','authority'])await scalarClientForm.locator('[name='+name+']').check();
 await scalarClientForm.scrollIntoViewIfNeeded();await snap(client,'contract-scalar-client-fields');await submit(client,scalarClientForm.getByRole('button',{name:'Sign disposable PDF test'}));
 await scalarFind(client).getByText(/State: client_signed/).waitFor();
 await owner.goto(url);const scalarOwner=scalarFind(owner),scalarOwnerForm=scalarOwner.locator('form').filter({has:owner.locator('input[name=action][value=ss_pdf_sign_advance]')});
 assert.equal(await scalarOwnerForm.locator('[name^="values["]').count(),8);
 await valueField(scalarOwnerForm,'Fictional agency amount').fill('125.50');
 await valueField(scalarOwnerForm,'Fictional agency initials').fill('FA');
 await scalarOwnerForm.locator('input[type=radio][name="values['+scalarFields['Fictional delivery choice']+']"][value="Digital"]').check();
 await valueField(scalarOwnerForm,'Fictional quantity B').fill('7');
 await valueField(scalarOwnerForm,'Fictional title').fill('Manager');
 await valueField(scalarOwnerForm,'Fictional phone').fill('9055550100');
 await valueField(scalarOwnerForm,'Fictional business address').fill('123 Example Ave\nHamilton ON');
 await scalarOwnerForm.locator('[name=name]').fill('Fictional Scalar Agency');for(const name of ['review','econsent','authority'])await scalarOwnerForm.locator('[name='+name+']').check();
 await scalarOwnerForm.scrollIntoViewIfNeeded();await snap(owner,'contract-scalar-agency-fields');await submit(owner,scalarOwnerForm.getByRole('button',{name:'Countersign disposable PDF test'}));
 await client.reload();scalarClient=scalarFind(client);await scalarClient.getByText(/State: executed/).waitFor();
 await scalarClient.scrollIntoViewIfNeeded();await snap(client,'contract-scalar-executed');
 const [scalarSigned]=await Promise.all([client.waitForEvent('download'),scalarClient.getByRole('button',{name:'Download flattened signed test PDF'}).click()]);
 const scalarSignedPath=path.join(out,'Fictional-Scalar-Flattened-Signed-Test.pdf');await scalarSigned.saveAs(scalarSignedPath);
 const [scalarAudit]=await Promise.all([client.waitForEvent('download'),scalarClient.getByRole('button',{name:'Download signed test evidence JSON'}).click()]);
 const scalarAuditPath=path.join(out,'Fictional-Scalar-Flattened-Signed-Test-Audit.json');await scalarAudit.saveAs(scalarAuditPath);
 const scalarEvidence=JSON.parse(fs.readFileSync(scalarAuditPath,'utf8')).evidence;
 const scalarClientEvent=scalarEvidence.events[1],scalarOwnerEvent=scalarEvidence.events[2];
 assert.deepEqual(scalarClientEvent.field_values,{[scalarFields['Fictional client project']]:'Project Alpha',[scalarFields['Fictional client decision']]:false,[scalarFields['Fictional service choice']]:'Website',[scalarFields['Fictional quantity A']]:'12',[scalarFields['Fictional contact name']]:'Alex Test',[scalarFields['Fictional company']]:'Example Studio',[scalarFields['Fictional email']]:'qa@example.test',[scalarFields['Fictional project notes']]:'Line one\nLine two'});
 assert.deepEqual(scalarOwnerEvent.field_values,{[scalarFields['Fictional agency amount']]:'125.50',[scalarFields['Fictional agency initials']]:'FA',[scalarFields['Fictional delivery choice']]:'Digital',[scalarFields['Fictional quantity B']]:'7',[scalarFields['Fictional title']]:'Manager',[scalarFields['Fictional phone']]:'9055550100',[scalarFields['Fictional business address']]:'123 Example Ave\nHamilton ON'});
 assert.deepEqual(scalarOwnerEvent.system_values,{[scalarFields['Final UTC date']]:scalarOwnerEvent.timestamp_utc.slice(0,10),[scalarFields['Final UTC time']]:scalarOwnerEvent.timestamp_utc.slice(11,19),[scalarFields['Fictional sum']]:'19',[scalarFields['Client signed UTC date']]:scalarClientEvent.timestamp_utc.slice(0,10),[scalarFields['Client signed UTC time']]:scalarClientEvent.timestamp_utc.slice(11,19),[scalarFields['Agency signed UTC date']]:scalarOwnerEvent.timestamp_utc.slice(0,10),[scalarFields['Agency signed UTC time']]:scalarOwnerEvent.timestamp_utc.slice(11,19),[scalarFields['Immutable test record reference']]:'SS-PDF-'+scalarEvidence.record_id});
 assert.equal(scalarEvidence.snapshot.canonical_sha256,crypto.createHash('sha256').update(fs.readFileSync(scalarCanonicalPath)).digest('hex'));
 assert.equal(scalarEvidence.final_pdf_sha256,crypto.createHash('sha256').update(fs.readFileSync(scalarSignedPath)).digest('hex'));
 await other.reload();assert.equal(await scalarFind(other).count(),0);
 assert.equal(await testFind(client).getByText(/State: executed/).count(),1,'Original two-signature fixture preserved');
 console.log('PASS: separate browser scalar form workflow, exact role values, explicit false checkbox, dropdown/radio choices, bounded integer sum, server UTC system values and flattened audit copy.');
 // Decorative image and stamp use separate authenticated staging, exact server preview and explicit approval.
 await owner.goto(url);designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();
 await designer.locator('[data-cd-reopen]').selectOption(twoSignatureSource);await designer.locator('[data-cd-load]').click();
 await designer.getByText('Matching encrypted private draft reopened.',{exact:true}).waitFor();
 await designer.locator('[data-cd-next]').click();await designer.getByText('Page 2 of 2',{exact:true}).waitFor();
 await addScalar('image','client','Fictional decorative image',8,45,15);
 await addScalar('stamp','agency','Fictional decorative stamp',53,45,15);
 await addScalar('attachment','client','Fictional client appendix',8,65);
 await addScalar('attachment','agency','Fictional agency appendix',53,65);
 await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();
 await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
 await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();await waitCanonical(owner,designer,'decorative');
 const [decorativeCanonicalDownload]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);
 const decorativeCanonicalPath=path.join(out,'Fictional-Decorative-Canonical-Test.pdf');await decorativeCanonicalDownload.saveAs(decorativeCanonicalPath);
 const decorativeId=await designer.locator('[data-cd-reopen]').inputValue(),decorativeNonce=await designer.locator('[data-cd-storage]').getAttribute('data-cd-load-nonce');
 const decorativeReadback=await owner.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_contract_pdf_load',draft:decorativeId,_wpnonce:decorativeNonce}});
 assert.equal(decorativeReadback.status(),200);const decorativeDraft=(await decorativeReadback.json()).data;assert.equal(decorativeDraft.test_signing.eligible,true,decorativeDraft.test_signing.reason);
 const decorativeIssue=designer.locator('[data-cd-test-issue]');await decorativeIssue.waitFor();await decorativeIssue.locator('[name=review]').check();await submit(owner,decorativeIssue.getByRole('button',{name:'Issue disposable PDF signing test'}));
 const decorativeRecord=owner.locator('.ss-pdf-signing-record').filter({hasText:'State: issued'});await decorativeRecord.waitFor();const decorativeTitle=await decorativeRecord.locator('h3').innerText();
 const decorativeFind=p=>p.locator('.ss-pdf-signing-record').filter({has:p.getByRole('heading',{name:decorativeTitle,exact:true})});
 const artPage=await owner.context().newPage();await artPage.setViewportSize({width:100,height:100});
 const imagePaths={};
 for(const [role,color] of [['client','#12a850'],['agency','#a110d0']]){
  await artPage.setContent('<html><body style="margin:0;background:'+color+'"></body></html>');
  const file=path.join(out,'Fictional-Decorative-'+role+'-Source.png');await artPage.screenshot({path:file});imagePaths[role]=file;
 }
 await artPage.close();
 await client.reload();await other.reload();assert.equal(await decorativeFind(other).count(),0);
 const approvals={};
 async function reviewDecorative(page,role){
  let record=decorativeFind(page),stage=record.locator('[data-ss-image-stage]');await stage.waitFor();
  await stage.locator('input[name=image]').setInputFiles(imagePaths[role]);await submit(page,stage.getByRole('button',{name:'Stage decorative preview'}));
  record=decorativeFind(page);const preview=record.locator('[data-ss-image-preview]');
  await preview.waitFor();const previewHash=await preview.locator('[name=preview_sha256]').inputValue(),reviewHash=await preview.locator('[name=review_sha256]').inputValue();
  const [download]=await Promise.all([page.waitForEvent('download'),preview.getByRole('button',{name:'Download exact labelled decorative preview'}).click()]);
  const previewPath=path.join(out,'Fictional-Decorative-'+role+'-Preview.png');await download.saveAs(previewPath);
  assert.equal(crypto.createHash('sha256').update(fs.readFileSync(previewPath)).digest('hex'),previewHash);
  approvals[role]={reviewHash,previewHash,sourceHash:crypto.createHash('sha256').update(fs.readFileSync(imagePaths[role])).digest('hex')};
  await page.reload();record=decorativeFind(page);
  const textValue='Fictional '+role+' appendix\nNo real obligation.';
  const textStage=record.locator('[data-ss-text-stage]');await textStage.locator('[name=attachment_text]').fill(textValue);await submit(page,textStage.getByRole('button',{name:'Stage plain-text preview'}));
  record=decorativeFind(page);const textPreview=record.locator('[data-ss-text-preview]');await textPreview.waitFor();
  const textReviewHash=await textPreview.locator('[name=review_sha256]').inputValue(),textPreviewHash=await textPreview.locator('[name=preview_sha256]').inputValue();
  const [textDownload]=await Promise.all([page.waitForEvent('download'),textPreview.getByRole('button',{name:'Download exact plain-text preview'}).click()]);
  const textPath=path.join(out,'Fictional-Decorative-'+role+'-Text-Preview.txt');await textDownload.saveAs(textPath);
  assert.equal(fs.readFileSync(textPath,'utf8'),textValue);assert.equal(crypto.createHash('sha256').update(fs.readFileSync(textPath)).digest('hex'),textPreviewHash);
  Object.assign(approvals[role],{textValue,textReviewHash,textPreviewHash});
  await page.reload();record=decorativeFind(page);const form=record.locator('form').filter({has:page.locator('input[name=action][value=ss_pdf_sign_advance]')});
  assert.equal(await form.locator('[name=image_review_sha256]').inputValue(),reviewHash);assert.equal(await form.locator('[name=image_preview_sha256]').inputValue(),previewHash);
  await form.locator('[name=image_approved]').check();
  assert.equal(await form.locator('[name=attachment_review_sha256]').inputValue(),textReviewHash);assert.equal(await form.locator('[name=attachment_preview_sha256]').inputValue(),textPreviewHash);
  await form.locator('[name=attachment_approved]').check();
  await form.locator('[name=name]').fill('Fictional '+role+' signer');for(const name of ['review','econsent','authority'])await form.locator('[name='+name+']').check();
  await form.scrollIntoViewIfNeeded();await snap(page,'contract-decorative-'+role+'-review');
  await submit(page,form.getByRole('button',{name:role==='client'?'Sign disposable PDF test':'Countersign disposable PDF test'}));
 }
 await reviewDecorative(client,'client');await decorativeFind(client).getByText(/State: client_signed/).waitFor();
 await owner.goto(url);await reviewDecorative(owner,'agency');
 await client.reload();const decorativeClient=decorativeFind(client);await decorativeClient.getByText(/State: executed/).waitFor();
 const [decorativeSigned]=await Promise.all([client.waitForEvent('download'),decorativeClient.getByRole('button',{name:'Download flattened signed test PDF'}).click()]);
 const decorativeSignedPath=path.join(out,'Fictional-Decorative-Flattened-Signed-Test.pdf');await decorativeSigned.saveAs(decorativeSignedPath);
 const [decorativeAudit]=await Promise.all([client.waitForEvent('download'),decorativeClient.getByRole('button',{name:'Download signed test evidence JSON'}).click()]);
 const decorativeAuditPath=path.join(out,'Fictional-Decorative-Flattened-Signed-Test-Audit.json');await decorativeAudit.saveAs(decorativeAuditPath);
 const decorativeEnvelope=JSON.parse(fs.readFileSync(decorativeAuditPath,'utf8')),de=decorativeEnvelope.evidence;
 assert.equal(de.schema,'sparksprint-disposable-plain-text-attachment-v4');
 assert.equal(decorativeEnvelope.evidence_sha256,crypto.createHash('sha256').update(JSON.stringify(de)).digest('hex'));
 assert.equal(de.final_pdf_sha256,crypto.createHash('sha256').update(fs.readFileSync(decorativeSignedPath)).digest('hex'));
 for(const [i,role] of [[1,'client'],[2,'agency']]){
  const ev=de.events[i].image_review,expected=approvals[role];assert.equal(ev.approved,true);assert.equal(ev.review_sha256,expected.reviewHash);assert.equal(ev.preview_sha256,expected.previewHash);assert.equal(ev.review.image.source_sha256,expected.sourceHash);assert.equal(ev.review.role,role);assert.equal(ev.review.jpeg_base64,undefined);assert.equal(ev.review.png_base64,undefined);
  const textRecord=de.events[i].attachment_review;assert.equal(textRecord.approved,true);assert.equal(textRecord.preview_downloaded,true);assert.equal(textRecord.review_sha256,expected.textReviewHash);assert.equal(textRecord.preview_sha256,expected.textPreviewHash);assert.equal(textRecord.review.normalized_sha256,expected.textPreviewHash);assert.equal(textRecord.review.text,undefined);
  const [finalText]=await Promise.all([client.waitForEvent('download'),decorativeClient.getByRole('button',{name:'Download '+role+' immutable plain-text attachment'}).click()]);
  const finalTextPath=path.join(out,'Fictional-Decorative-'+role+'-Text-Final.txt');await finalText.saveAs(finalTextPath);assert.equal(fs.readFileSync(finalTextPath,'utf8'),expected.textValue);

 }
 await other.reload();assert.equal(await decorativeFind(other).count(),0);await snap(client,'contract-decorative-executed');
 console.log('PASS: separate fictional decorative image and stamp staging, exact labelled preview hashes, role-specific approvals and signed PDF evidence.');
 // Admin-only palette drag, duplicate, and multiple locked signing fields.
 await owner.goto(url);designer=owner.locator('#ss-contract-designer');await designer.locator(':scope > summary').click();
 await designer.locator('[data-cd-reopen]').selectOption(twoSignatureSource);await designer.locator('[data-cd-load]').click();
 await designer.getByText('Matching encrypted private draft reopened.',{exact:true}).waitFor();
 await designer.locator('[data-cd-next]').click();await designer.getByText('Page 2 of 2',{exact:true}).waitFor();
 await designer.locator('[data-cd-role]').selectOption('client');
 // Both palette and PDF must be visible simultaneously for a physical pointer drag.
 await owner.setViewportSize({width:1600,height:1800});
 const dragButton=designer.locator('[data-cd-palette-type=signature]');await dragButton.scrollIntoViewIfNeeded();
 let db=await dragButton.boundingBox(),ov=await designer.locator('[data-cd-overlay]').boundingBox();assert(db&&ov);
 let targetX=ov.x+ov.width*.1,targetY=ov.y+ov.height*.12;
 const top=Math.min(db.y+db.height/2,targetY),bottom=Math.max(db.y+db.height/2,targetY);
 if(top<80||bottom>1720){
  await owner.evaluate(delta=>window.scrollBy(0,delta),(top+bottom)/2-900);
  db=await dragButton.boundingBox();ov=await designer.locator('[data-cd-overlay]').boundingBox();assert(db&&ov);
  targetX=ov.x+ov.width*.1;targetY=ov.y+ov.height*.12;
 }
 assert(targetY>=0&&targetY<1800&&db.y+db.height/2>=0&&db.y+db.height/2<1800,'Drag source/target not visible: '+JSON.stringify({db,ov,targetY}));
 await owner.mouse.move(db.x+db.width/2,db.y+db.height/2);await owner.mouse.down();await owner.mouse.move(targetX,targetY,{steps:12});await owner.mouse.up();
 const draggedId=await designer.locator('[data-cd-field-id]').inputValue();assert(draggedId);
 assert(Math.abs(Number(await designer.locator('[data-cd-x]').inputValue())-10)<2);assert(Math.abs(Number(await designer.locator('[data-cd-y]').inputValue())-12)<2);
 await designer.locator('[data-cd-name]').fill('Client signature second');await designer.locator('[data-cd-name]').blur();
 await designer.locator('[data-cd-allow-drawn]').check();
 await designer.locator('[data-cd-width]').fill('40');await designer.locator('[data-cd-width]').blur();
 await designer.locator('[data-cd-height]').fill('7');await designer.locator('[data-cd-height]').blur();
 await owner.setViewportSize({width:1440,height:1000});
 await designer.locator('[data-cd-duplicate]').click();const duplicateId=await designer.locator('[data-cd-field-id]').inputValue();assert.notEqual(duplicateId,draggedId);
 await designer.locator('[data-cd-name]').fill('Client signature third');await designer.locator('[data-cd-name]').blur();
 for(const [key,value] of [['x','8'],['y','25']]){await designer.locator('[data-cd-'+key+']').fill(value);await designer.locator('[data-cd-'+key+']').blur();}
 await addScalar('signature','agency','Agency signature second',53,12);
 await addScalar('initials','client','Client initials one',8,42);
 await designer.locator('[data-cd-allow-drawn]').check();
 await addScalar('initials','client','Client initials two',8,55);
 await addScalar('initials','agency','Agency initials one',53,42);
 await addScalar('initials','agency','Agency initials two',53,55);
 let repeatedNames=0;
 for(const y of [68,80,92])for(const x of [8,53]){
  await addScalar('name','client','Client name repeated '+(++repeatedNames),x,y);
  await designer.locator('[data-cd-confirm-placement]').check();
 }
 await designer.locator('[data-cd-prev]').click();await designer.getByText('Page 1 of 2',{exact:true}).waitFor();
 for(const y of [5,17])for(const x of [8,53]){
  await addScalar('name','client','Client name repeated '+(++repeatedNames),x,y);
  await designer.locator('[data-cd-confirm-placement]').check();
 }
 assert.equal(repeatedNames,10);

 await snap(owner,'contract-multiple-placement-designer');
 await designer.locator('[data-cd-consent]').check();await designer.locator('[data-cd-save]').click();
 await designer.getByText('Encrypted private draft revision saved. Not issued or signed.',{exact:true}).waitFor();
 await designer.locator('[data-cd-normalize-confirm]').check();await designer.locator('[data-cd-normalize]').click();await waitCanonical(owner,designer,'multiple-placement');
 const [multiCanonicalDownload]=await Promise.all([owner.waitForEvent('download'),designer.locator('[data-cd-download-canonical]').click()]);
 const multiCanonicalPath=path.join(out,'Fictional-Multi-Canonical-Test.pdf');await multiCanonicalDownload.saveAs(multiCanonicalPath);
 const multiId=await designer.locator('[data-cd-reopen]').inputValue(),multiNonce=await designer.locator('[data-cd-storage]').getAttribute('data-cd-load-nonce');
 const multiReadback=await owner.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'ss_contract_pdf_load',draft:multiId,_wpnonce:multiNonce}});
 assert.equal(multiReadback.status(),200);const multiDraft=(await multiReadback.json()).data;assert.equal(multiDraft.test_signing.eligible,true,multiDraft.test_signing.reason+' '+JSON.stringify(multiDraft.layout.fields));
 assert.equal(multiDraft.layout.fields.length,19);
 const multiIssue=designer.locator('[data-cd-test-issue]');await multiIssue.waitFor();await multiIssue.locator('[name=review]').check();await submit(owner,multiIssue.getByRole('button',{name:'Issue disposable PDF signing test'}));
 const multiRecord=owner.locator('.ss-pdf-signing-record').filter({hasText:'State: issued'});await multiRecord.waitFor();const multiTitle=await multiRecord.locator('h3').innerText();
 const multiFind=p=>p.locator('.ss-pdf-signing-record').filter({has:p.getByRole('heading',{name:multiTitle,exact:true})});
 await client.reload();await other.reload();const mobileClient=await open(f.alpha,true);assert.equal(await multiFind(other).count(),0);assert.equal(await mobileClient.locator('#ss-contract-designer').count(),0);
 const multiExpected={};
 async function clickPlacements(p,role){
  let record=multiFind(p),form=record.locator('form').filter({has:p.locator('input[name=action][value=ss_pdf_sign_advance]')});
  let group=form.locator('[data-ss-placement-group]');await group.waitFor();
  // A benign mismatched synthetic source must fail the verified viewer without applying marks.
  if(role==='client'){
   let injected=0;const badSource=async route=>{const req=route.request();if(req.method()==='POST'&&(req.postData()||'').includes('ss_pdf_sign_download')){injected++;return route.fulfill({status:200,contentType:'application/pdf',body:fs.readFileSync(samplePath)});}return route.continue();};
   await p.route('**/wp-admin/admin-post.php',badSource);await group.locator('[data-ss-viewer-load]').click();
   await group.locator('[data-ss-viewer-status]').filter({hasText:'Viewer verification failed'}).waitFor({timeout:30000});
   assert.equal(injected,1,'Benign mismatched source actually intercepted');assert.match(await group.locator('[data-ss-viewer-status]').innerText(),/SHA-256 does not match/);
   assert(await form.getByRole('button',{name:'Sign disposable PDF test'}).isDisabled());
   assert.equal(await group.locator('input[name="placement_ids[]"]:checked').count(),0);
   await p.unroute('**/wp-admin/admin-post.php',badSource);await p.reload();
   record=multiFind(p);form=record.locator('form').filter({has:p.locator('input[name=action][value=ss_pdf_sign_advance]')});group=form.locator('[data-ss-placement-group]');await group.waitFor();
  }
  const fields=multiDraft.layout.fields.filter(x=>x.role===role&&['signature','initials','name'].includes(x.type));
  const name=role==='client'?'Fictional Client One':'Fictional Agency One',initials=role==='client'?'FC':'FA';multiExpected[role]={};
  await form.locator('[name=name]').fill(name);await form.locator('[name=initials_once]').fill(initials);
  if(role==='client'){
   for(const kind of ['signature','initials']){
    const pad=group.locator('[data-ss-draw-kind='+kind+']'),canvas=pad.locator('[data-ss-draw-canvas]');
    await canvas.scrollIntoViewIfNeeded();const c=await canvas.boundingBox();assert(c);
    // Deliberately fictional geometric mark, not anyone's real signature.
    const session=await p.context().newCDPSession(p);
    const coords=[[.12,.68],[.34,.25],[.55,.72],[.83,.36]].map(([x,y])=>({x:c.x+c.width*x,y:c.y+c.height*y}));
    await session.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[coords[0]]});
    for(const point of coords.slice(1))await session.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[point]});
    await session.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
    await session.detach();
    await pad.locator('[data-ss-draw-adopt]').click();
    assert((await pad.locator('[data-ss-draw-value]').inputValue()).length>10);
   }
  }else assert.equal(await group.locator('[data-ss-draw-kind]').count(),0);

  assert.equal(await group.locator('input[name="placement_ids[]"]').count(),fields.length);
  assert.equal(await group.locator('input[name="placement_ids[]"]:checked').count(),0);
  const viewerErrors=[];const errorListener=e=>viewerErrors.push(String(e.message||e));p.on('pageerror',errorListener);
  await group.locator('[data-ss-viewer-load]').click();
  try{await group.locator('[data-ss-viewer-status]').filter({hasText:/Exact frozen PDF SHA-256 verified/}).waitFor({timeout:30000});}
  catch(e){
   console.error('Locked signer viewer diagnostic:',JSON.stringify({role,status:await group.locator('[data-ss-viewer-status]').innerText(),scriptErrors:viewerErrors,ready:await group.getAttribute('data-ready'),viewer:await group.locator('[data-ss-viewer]').evaluate(el=>({sha:el.dataset.sha256,geometry:el.dataset.geometry,src:el.closest('article')?.querySelector('[data-ss-canonical-download]')?.action}))}));
   await snap(p,'contract-locked-viewer-failure-'+role);throw e;
  }finally{p.off('pageerror',errorListener);}
  assert(await group.locator('[data-ss-viewer-canvas]').isVisible());

  for(const field of fields){
   await group.locator('[data-ss-next-placement]').click();
   const button=group.locator('[data-ss-viewer-field="'+field.id+'"]');
   await button.waitFor({timeout:30000});await button.click();
   await group.locator('input[name="placement_ids[]"][value="'+field.id+'"]:checked').waitFor({state:'attached'});
   multiExpected[role][field.id]=field.type==='initials'?initials:name;
  }
  assert.equal(await group.locator('input[name="placement_ids[]"]:checked').count(),fields.length);
  await form.locator('[name=name]').fill(name+' X');
  assert.equal(await group.locator('input[name="placement_ids[]"]:checked').count(),fields.filter(x=>x.type==='initials').length,'Changed name must clear all prior signature/name clicks');
  await form.locator('[name=name]').fill(name);
  for(const field of fields.filter(x=>x.type!=='initials')){
   await group.locator('[data-ss-next-placement]').click();
   await group.locator('[data-ss-viewer-field="'+field.id+'"]').click();
   await group.locator('input[name="placement_ids[]"][value="'+field.id+'"]:checked').waitFor({state:'attached'});
  }
  assert.equal(await group.locator('input[name="placement_ids[]"]:checked').count(),fields.length);

  for(const key of ['review','econsent','authority'])await form.locator('[name='+key+']').check();
  await snap(p,'contract-multiple-placement-'+role);
  await submit(p,form.getByRole('button',{name:role==='client'?'Sign disposable PDF test':'Countersign disposable PDF test'}));
 }
 await clickPlacements(mobileClient,'client');await multiFind(mobileClient).getByText(/State: client_signed/).waitFor();
 await owner.goto(url);await clickPlacements(owner,'agency');await client.reload();const multiClient=multiFind(client);await multiClient.getByText(/State: executed/).waitFor();
 const [multiSigned]=await Promise.all([client.waitForEvent('download'),multiClient.getByRole('button',{name:'Download flattened signed test PDF'}).click()]);const multiSignedPath=path.join(out,'Fictional-Multi-Flattened-Signed-Test.pdf');await multiSigned.saveAs(multiSignedPath);
 const [multiAudit]=await Promise.all([client.waitForEvent('download'),multiClient.getByRole('button',{name:'Download signed test evidence JSON'}).click()]);const multiAuditPath=path.join(out,'Fictional-Multi-Flattened-Signed-Test-Audit.json');await multiAudit.saveAs(multiAuditPath);
 const multiEnvelope=JSON.parse(fs.readFileSync(multiAuditPath,'utf8')),me=multiEnvelope.evidence;
 assert.equal(me.schema,'sparksprint-disposable-drawn-placement-v6');assert.equal(multiEnvelope.evidence_sha256,crypto.createHash('sha256').update(JSON.stringify(me)).digest('hex'));
 assert.deepEqual(me.events[1].placement_values,multiExpected.client);assert.deepEqual(me.events[2].placement_values,multiExpected.agency);
 assert.deepEqual(Object.keys(me.events[1].drawing_adoption),['signature','initials']);assert.equal(me.events[2].drawing_adoption,undefined);
 for(const mark of Object.values(me.events[1].drawing_adoption))assert.equal(mark.sha256,crypto.createHash('sha256').update(JSON.stringify(mark.strokes)).digest('hex'));

 assert.equal(me.final_pdf_sha256,crypto.createHash('sha256').update(fs.readFileSync(multiSignedPath)).digest('hex'));
 await other.reload();assert.equal(await multiFind(other).count(),0);
 console.log('PASS: owner pointer drag onto PDF page, new-ID duplication and explicit locked signer-specific multiple signature/initial placements, exact audit and output.');


 
 
 
 
 console.log('PASS: local PDF design, exact hash draft round trip, encrypted mapped owner-only draft persistence, cross-customer denial, digest validation, reopened layout and immutable revision; no PDF issue/signing.');
 const create=owner.locator('form').filter({has:owner.locator('input[name=operation][value=create]')});
 await create.locator('[name=business]').fill(String(f.alpha_business));await create.locator('[name=template]').selectOption('website-agreement');await create.locator('[name=title]').fill(title);await create.locator('[name=body]').fill(body);
 await snap(owner,'contract-workflow-01-draft');await submit(owner,create.getByRole('button',{name:'Save private immutable draft'}));
 const find=p=>p.locator('article.ss-portal__card').filter({has:p.getByRole('heading',{name:title,exact:true})});
 let a=find(owner);await a.waitFor();await client.reload();assert.equal(await find(client).count(),0,'private draft visible to client');
 const hash=await a.locator('code').first().innerText();assert.match(hash,/^[a-f0-9]{64}$/);
 const issue=a.locator('form').filter({has:owner.locator('[name=operation][value=issue]')});await issue.locator('[name=confirm]').check();await submit(owner,issue.getByRole('button',{name:'Issue to customer portal'}));
 a=find(owner);await a.getByText(/Record #.*issued/).waitFor();await snap(owner,'contract-workflow-02-issued');
 // Inspect actual email draft UI only. Never invoke send.
 await a.getByText('Communication drafts and reported activity',{exact:true}).click();
 await a.getByText('Your SparkSprint document is ready for signature',{exact:true}).waitFor();
 const draftForm=a.locator('form').filter({has:owner.locator('input[name=subject][value="Your SparkSprint document is ready for signature"]')});
 assert.equal(await draftForm.count(),1,'expected mapped fictional mail draft');
 await submit(owner,draftForm.getByRole('button',{name:'Prepare one email in Mail (not sent)'}));await owner.getByText('Your SparkSprint document is ready for signature',{exact:false}).first().waitFor();await snap(owner,'contract-workflow-03-email-preview');
 await client.reload();await other.reload();let c=find(client);await c.waitFor();assert.equal(await find(other).count(),0,'other customer can see contract');assert.equal(await c.locator('code').first().innerText(),hash);
 const sign=c.locator('form').filter({has:client.locator('[name=operation][value=sign]')});await sign.locator('[name=name]').fill('Fictional Client Signer');for(const name of ['confirm','authority','econsent'])await sign.locator('[name='+name+']').check();
 await sign.scrollIntoViewIfNeeded();await snap(client,'contract-workflow-04-client-sign');await submit(client,sign.getByRole('button',{name:'Sign exact agreement'}));await find(client).getByText(/Record #.*client_signed/).waitFor();
 await owner.goto(url);a=find(owner);const counter=a.locator('form').filter({has:owner.locator('[name=operation][value=counter]')});await counter.locator('[name=name]').fill('Fictional Agency Signer');for(const name of ['confirm','authority','econsent'])await counter.locator('[name='+name+']').check();await counter.scrollIntoViewIfNeeded();await snap(owner,'contract-workflow-05-owner-sign');await submit(owner,counter.getByRole('button',{name:'Countersign as authorized owner'}));
 await client.reload();c=find(client);await c.getByText(/Record #.*executed/).waitFor();assert.equal(await c.locator('code').first().innerText(),hash);await c.getByText(/client_signed.*Fictional Client Signer/).waitFor();await c.getByText(/owner_signed.*Fictional Agency Signer/).waitFor();assert.equal(await c.locator('input[name=operation]').count(),0,'Executed record cannot be signed again');assert.equal(await c.locator('input[name=action][value=ss_contract_export]').count(),2);
 await c.scrollIntoViewIfNeeded();await snap(client,'contract-workflow-06-signed-account');
 const [clientAudit]=await Promise.all([client.waitForEvent('download'),c.getByRole('button',{name:'Download execution evidence JSON'}).click()]);
 const auditPath=path.join(out,'Fictional-Contract-Execution-Evidence.json');await clientAudit.saveAs(auditPath);
 const auditBytes=fs.readFileSync(auditPath),audit=JSON.parse(auditBytes.toString('utf8'));
 assert.equal(audit.evidence.document.body.replace(/\r\n/g,'\n'),body);assert.equal(audit.evidence.document_sha256,hash);
 assert.equal(audit.evidence_sha256,crypto.createHash('sha256').update(JSON.stringify(audit.evidence)).digest('hex'));
 assert.deepEqual(audit.evidence.execution_events.map(x=>x.event),['created','issued','client_signed','owner_signed']);
 const [signedText]=await Promise.all([client.waitForEvent('download'),c.getByRole('button',{name:'Download signed text copy'}).click()]);
 const textPath=path.join(out,'Fictional-Contract-Signed.txt');await signedText.saveAs(textPath);
 assert.ok(fs.readFileSync(textPath,'utf8').includes(audit.evidence.document.body),'Signed text copy must retain exact stored line endings');
 await owner.goto(url);a=find(owner);
 const [ownerAudit]=await Promise.all([owner.waitForEvent('download'),a.getByRole('button',{name:'Download execution evidence JSON'}).click()]);
 const ownerAuditPath=path.join(out,'Fictional-Owner-Execution-Evidence.json');await ownerAudit.saveAs(ownerAuditPath);
 assert.deepEqual(fs.readFileSync(ownerAuditPath),auditBytes,'Owner and client audit downloads differ');
 
 const stored=await c.evaluate(el=>({title:el.querySelector('h3').textContent,body:el.querySelector('div').textContent,lines:[...el.querySelectorAll(':scope > p')].map(x=>x.textContent)}));assert.equal(stored.body,body);
 const pdf=await client.context().newPage();const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 await pdf.setContent('<html><head><style>@page{size:A4;margin:18mm}body{font:14px Arial;line-height:1.55;color:#172336}h1{color:#4632da}pre{white-space:pre-wrap;font:inherit}section{break-inside:avoid;border-top:1px solid #ddd;padding-top:10px}small{font-weight:bold;color:#b23434}</style></head><body><small>FICTIONAL TEST RECORD — NOT A LEGALLY EXECUTED REAL CONTRACT</small><h1>'+esc(stored.title)+'</h1><pre>'+esc(stored.body)+'</pre><section><h2>Signing evidence</h2>'+stored.lines.map(l=>'<p>'+esc(l)+'</p>').join('')+'</section></body></html>');
 await pdf.pdf({path:path.join(out,'SparkSprint-Fictional-Signed-Contract.pdf'),printBackground:true,preferCSSPageSize:true});await pdf.close();
 await other.reload();assert.equal(await find(other).count(),0);console.log('PASS: actual draft, issue, mail preview (not sent), mapped customer signature, owner countersignature, account retention, exact unchanged hash, unrelated customer isolated, sample print PDF.');
 }finally{await Promise.all(contexts.map(c=>c.close()));await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});

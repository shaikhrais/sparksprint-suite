'use strict';
// Runs against disposable local WordPress only, no production traffic.
const path=require('path'),fs=require('fs'),assert=require('assert');
const { chromium }=require(process.env.SS_PLAYWRIGHT_MODULE);
const origin='http://127.0.0.1:8088';
const output=process.env.SS_SCREENSHOT_DIR;
if(process.env.GITHUB_ACTIONS!=='true'||!output||!process.env.SS_SCREENSHOT_PASSWORD)throw Error('Disposable CI only');
fs.mkdirSync(output,{recursive:true});
// Functional acceptance is separate from the screenshot assertions: only normal UI entry
// points are used, on generated dummy records, with persisted readback after reload.
async function submit(page,control) {
  const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded',timeout:30000}),control.click()]);
  assert(response&&response.status()<400,'form submit failed: '+page.url());
}
async function verifyNavigation(page,key) {
  const links=await page.locator('.ss-portal__side-nav a[href]').evaluateAll(nodes=>nodes.map(a=>({url:a.getAttribute('href'),label:a.innerText})));
  assert(links.length>=2,key+' sidebar missing');
  let anchors=0,modules=0;
  for(const item of links) {
    if(item.url.startsWith('#')) {
      const found=await page.evaluate(href=>!!document.getElementById(href.slice(1)),item.url);
      assert(found,key+' linked section absent: '+item.label+' '+item.url); anchors++;
    } else {
      const url=new URL(item.url,origin);
      const studio=url.pathname==='/'&&url.search==='?ss_creative_studio=1';
      const handoff=url.pathname==='/'&&url.search==='?ss_creative_handoff=1';
      const assetDelivery=url.pathname==='/'&&url.search==='?ss_creative_delivery=1';
      const founder=url.pathname==='/'&&url.searchParams.get('ss_portal')==='admin'&&url.searchParams.get('ss_workspace')==='founder';
      const components=url.pathname==='/'&&url.searchParams.get('ss_portal')==='admin'&&url.searchParams.get('ss_workspace')==='components';
      const priorityQueue=url.pathname==='/'&&url.searchParams.get('ss_portal')==='1'&&url.searchParams.get('ss_account_queue')==='priority'&&Array.from(url.searchParams.keys()).length===2&&url.hash==='#ss-account-management';
      assert(url.origin===origin&&(url.pathname.startsWith('/wp-admin/')||studio||handoff||assetDelivery||founder||components||priorityQueue),'unexpected sidebar destination '+item.url);
      if(priorityQueue)assert(key==='account-manager','Priority account queue is not a generic workspace route');
      if(founder||components)assert(key==='administrator','Owner workspace exposed to wrong role');
      if(studio)assert(['administrator','delivery'].includes(key),'Creative Studio exposed to wrong role');
      if(handoff)assert(key==='delivery','Creative handoff exposed to wrong role');
      if(assetDelivery)assert(key==='delivery','Private asset delivery exposed to wrong role');
      const tab=await page.context().newPage();
      try {
        const response=await tab.goto(url.href,{waitUntil:'domcontentloaded',timeout:30000});
        assert(response&&response.ok(),key+' module failed: '+item.label+' '+tab.url());
        if(priorityQueue){const current=new URL(tab.url());assert(current.searchParams.get('ss_account_queue')==='priority'&&current.hash==='#ss-account-management'&&await tab.locator('#ss-account-management').count()===1,'Priority account queue destination missing');assert(await tab.locator('#ss-account-management select[name=ss_account_queue]').inputValue()==='priority'&&!(await tab.locator('body').innerText()).includes('DEMO – Other tenant hidden'),'Priority queue must select the correct scope and retain assigned customer privacy');modules++;continue;}
        if(components){assert(await tab.locator('#ssui-library').count()===1&&await tab.locator('#ssrd-overview').count()===0&&await tab.locator('#ss-founder-workspace').count()===0,'Native UI catalogue missing or not separate');modules++;continue;}
        if(founder){assert(await tab.locator('#ss-founder-workspace').count()===1&&await tab.locator('#ss-founder-tracker').count()===1&&await tab.locator('#ss-monthly-kpi-entry').count()===1,'Native founder destination missing or duplicate');assert(await tab.locator('#ssrd-overview').count()===0,'Founder route must not duplicate overview');modules++;continue;}
        if(studio){assert(new URL(tab.url()).search==='?ss_creative_studio=1'&&await tab.getByRole('heading',{name:'Build your creative.'}).count()===1,'Creative Studio native destination missing');modules++;continue;}
        if(handoff){assert(new URL(tab.url()).search==='?ss_creative_handoff=1'&&await tab.getByRole('heading',{name:'Assigned creative handoffs'}).count()===1,'Creative handoff destination missing');modules++;continue;}
        if(assetDelivery){assert(new URL(tab.url()).search==='?ss_creative_delivery=1'&&await tab.getByRole('heading',{name:'Assigned private raster delivery requests'}).count()===1,'Private raster delivery destination missing');modules++;continue;}
        assert(new URL(tab.url()).pathname.startsWith('/wp-admin/'),key+' admin route mismatch');
        assert(await tab.locator('#wpbody-content').count()===1,key+' module has no admin body: '+item.label);
        const body=await tab.locator('#wpbody-content').innerText();
        assert(body.trim().length>15&&!/critical error on this website|Sorry, you are not allowed to access this page|Fatal error:/i.test(body),key+' invalid page '+item.label);
        modules++;
        console.log('Verified admin destination '+item.label.replace(/\s+/g,' ').trim()+' -> '+url.pathname+url.search);
      } finally {await tab.close();}
    }
  }
  console.log('Verified navigation '+key+': '+anchors+' real linked sections, '+modules+' admin destinations; disabled items not counted as functional');
}
async function verifyWrites(page,key) {
  const marker='DEMO-BROWSER-ACCEPTANCE';
  if(key==='administrator') {
    const panel=page.locator('#ssrd-users');
    await panel.locator('[name=account_login]').fill('ss-demo-browser-customer');
    await panel.locator('[name=account_email]').fill('ss-demo-browser-customer@example.invalid');
    await panel.locator('[name=account_role]').selectOption('sparksprint_customer');
    await panel.locator('[name=account_password]').fill('synthetic-browser-customer-only-2026');
    await submit(page,panel.getByRole('button',{name:'Create user account',exact:true}));
    assert(page.url().includes('ssrd_user_result=created'),'account outcome not created');
    await page.goto(origin+'/?ss_portal=admin',{waitUntil:'domcontentloaded'});
    const row=page.locator('#ssrd-users tr').filter({hasText:'ss-demo-browser-customer'});
    assert(await row.count()===1&&/Customer/.test(await row.innerText()),'account not persisted with expected role');
    console.log('Verified administrator browser account creation and fresh readback');
  } else if(key==='account-manager') {
    const panel=page.locator('#ss-account-management');
    assert((await panel.innerText()).includes('DEMO – Cedar Studio')&&!(await panel.innerText()).includes('DEMO – Other tenant hidden'),'Account manager assigned tenant only');
    assert(await panel.locator('input[name=action][value=ss_account_assign]').count()===0,'Account manager cannot reassign clients');
    await panel.locator('[name=health]').selectOption('healthy');
    await panel.locator('[name=note]').fill('Synthetic account manager follow-up');
    await submit(page,panel.getByRole('button',{name:'Record follow-up',exact:true}));
    assert(page.url().includes('ss_account_result=saved'),'Account follow-up save missing');
    await page.goto(origin+'/?ss_portal=1',{waitUntil:'domcontentloaded'});
    await panel.locator('details summary').click();
    assert((await panel.innerText()).includes('Synthetic account manager follow-up'),'Account manager follow-up did not persist');
    assert(!(await page.locator('body').innerText()).includes('DEMO – Other tenant hidden'),'Cross-customer data exposed');
    console.log('Verified actual assigned account manager follow-up and isolated tenant visibility');
  } else if(key==='manager') {
    const assign=page.locator('#ss-portal-sales form').filter({has:page.locator('input[name=action][value=ss_sales_assign]')});
    await assign.locator('[name=lead_reference]').fill(marker);
    await assign.locator('[name=assigned_user]').selectOption({label:'Demo Caller'});
    await submit(page,assign.getByRole('button',{name:'Create blocked assignment',exact:true}));
    assert(page.url().includes('ss_sales_result=created'),'assignment not created');
    await page.goto(origin+'/?ss_portal=1',{waitUntil:'domcontentloaded'});
    const assignment=page.locator('.ss-sales-assignment').filter({has:page.getByRole('heading',{name:'manual: '+marker,exact:true})});
    assert(await assignment.count()===1,'manager assignment did not persist');
    assert((await assignment.innerText()).includes('BLOCKED'),'new assignment must remain blocked');
    console.log('Verified manager creates persisted blocked assignment for fixture caller');
  } else if(key==='caller') {
    // Manager fixture created in preceding independent browser context; no outbound call.
    const assignment=page.locator('.ss-sales-assignment').filter({has:page.getByRole('heading',{name:'manual: '+marker,exact:true})});
    await assignment.waitFor({state:'visible'});
    await assignment.locator('[name=status]').selectOption('In progress');
    await assignment.locator('[name=qualification]').selectOption('Qualified');
    await assignment.locator('[name=requirements]').fill('Synthetic browser requirements only');
    await submit(page,assignment.getByRole('button',{name:'Save assignment',exact:true}));
    assert(page.url().includes('ss_sales_result=saved'),'caller update failed');
    await page.goto(origin+'/?ss_portal=1',{waitUntil:'domcontentloaded'});
    assert(await assignment.locator('[name=status]').inputValue()==='In progress','caller status did not persist');
    assert(await assignment.locator('[name=qualification]').inputValue()==='Qualified','caller qualification did not persist');
    assert(await assignment.locator('[name=requirements]').inputValue()==='Synthetic browser requirements only','caller requirements did not persist');
    await assignment.locator('[name=duration_seconds]').fill('35');
    await assignment.locator('[name=direction]').selectOption('inbound');
    await assignment.locator('[name=outcome]').selectOption('Conversation');
    await assignment.locator('[name=notes]').fill('Synthetic inbound activity note only');
    await submit(page,assignment.getByRole('button',{name:'Save activity log',exact:true}));
    assert(page.url().includes('ss_sales_result=logged'),'manual activity did not save');
    await page.goto(origin+'/?ss_portal=1',{waitUntil:'domcontentloaded'});
    assert((await assignment.innerText()).includes('Synthetic inbound activity note only'),'manual activity not persisted');
    console.log('Verified caller persisted status, qualification, requirements and synthetic inbound log');
  } else if(key==='delivery') {
    const task=page.locator('#ssrd-delivery tr').filter({hasText:'DEMO – Draft social posts'});
    await task.locator('[name=task_status]').selectOption('in_progress');
    await submit(page,task.getByRole('button',{name:'Save',exact:true}));
    assert(page.url().includes('ssrd_delivery_result=status-saved'),'delivery status outcome missing');
    assert((await page.locator('#ssrd-delivery').innerText()).includes('Task status saved.'),'delivery status inline feedback missing');
    await page.goto(origin+'/?ss_portal=1',{waitUntil:'domcontentloaded'});
    assert((await task.innerText()).includes('in_progress'),'delivery status did not persist');
    await task.locator('[name=minutes]').fill('18');
    await task.locator('[name=notes]').fill('Synthetic delivery work acceptance');
    await submit(page,task.getByRole('button',{name:'Save work log',exact:true}));
    assert(page.url().includes('ssrd_delivery_result=saved'),'work log submit failed');
    await page.goto(origin+'/?ss_portal=1',{waitUntil:'domcontentloaded'});
    await task.locator('details summary').click();
    assert((await task.innerText()).includes('My recorded time: 18 min')&&(await task.innerText()).includes('Synthetic delivery work acceptance'),'delivery log did not persist');
    console.log('Verified delivery status and work log persisted through browser');
  }
}
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
 const roles=[['administrator','Administrator','admin'],['manager','Sales Manager','1'],['account-manager','Account Manager','1'],['caller','Sales Staff','1'],['delivery','Service Delivery Staff','1'],['customer','Customer','1']];
 for(const [key,label,route] of roles){
  for(const [device,width,height] of [['desktop',1440,1000],['mobile',390,844]]){
   const context=await browser.newContext({viewport:{width,height},deviceScaleFactor:1});
   await context.route('**/*',request=>new URL(request.request().url()).origin===origin?request.continue():request.abort());
   try{
    const page=await context.newPage();await page.goto(origin+'/?ss_portal='+route,{waitUntil:'domcontentloaded'});
    await page.locator('#ss-portal-user-login').fill('ss-demo-'+key);
    await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
    await page.locator('#ss-portal-submit').click();
    await page.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});
    const title=await page.locator('.ss-app-title').innerText();assert(title.includes(label),title);
    assert(await page.locator('body.ss-portal-app').count()===1,'standalone application shell missing');
    assert(!(await page.locator('#wpadminbar').isVisible()),'WordPress toolbar visible');
    assert(await page.locator('.ss-portal__workspace-layout').count()===1,'workspace missing');
    await page.waitForLoadState('load');
    await page.evaluate(async()=>{await document.fonts.ready;await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));});
    assert(await page.locator('.ss-portal__menu').evaluate(el=>el.open)===(device==='desktop'),'Responsive navigation default state');
    assert(await page.locator('.ssui-toolbar').count()===1,'Shared toolbar absent');
    const navToggle=page.locator('[data-ssui-menu-toggle]');
    await navToggle.click();
    assert(await page.locator('.ss-portal__menu').evaluate(el=>el.open)===(device!=='desktop'),'Shared toolbar toggle not functional');
    await navToggle.click();
    assert(await page.locator('.ss-portal__menu').evaluate(el=>el.open)===(device==='desktop'),'Shared toolbar toggle did not restore');
    await page.locator('.ss-portal.ss-tabler-scope').waitFor({state:'visible'});
    const formAudit=await page.locator('.ss-portal__workspace-content').evaluate(scope=>{
      const selectors='input:not([type]),input[type=text],input[type=search],input[type=email],input[type=url],input[type=tel],input[type=number],input[type=password],input[type=date],input[type=time],input[type=datetime-local],input[type=month],input[type=week],textarea,select';
      const fields=[...scope.querySelectorAll(selectors)].filter(c=>!c.closest('.wp-editor-wrap,.block-editor,.mce-container,.quicktags-toolbar,[contenteditable=true],.select2-container')&&!c.matches('.select2-hidden-accessible'));
      return {total:fields.length,legacy:fields.filter(c=>!c.classList.contains('ss-tabler-field')).map(c=>c.name||c.id||c.tagName)};
    });
    assert.equal(formAudit.legacy.length,0,key+' '+device+' legacy controls: '+formAudit.legacy.join(', '));
    console.log('Tabler roles: '+key+' '+device+' '+formAudit.total+' supported fields normalized');

    assert(await page.locator('#ss-tabler-core-css').count()===1,'Actual local Tabler CSS missing');
    assert(await page.locator('.ss-portal').evaluate(el=>getComputedStyle(el).getPropertyValue('--tblr-primary').trim())==='#4632da','Tabler theme token');

    // Guided actions follow only the real role menu; they never imply workflow completion.
    const guideRole={administrator:'administrator',manager:'sales_manager','account-manager':'account_manager',caller:'sales_agent',delivery:'delivery_staff',customer:'customer'}[key];
    const guide=page.locator('#ss-portal-guided-actions');
    assert.equal(await guide.count(),1,key+' missing role guide');
    assert.equal(await guide.getAttribute('data-ss-guide-role'),guideRole,key+' guide role mismatch');
    assert(await guide.locator('.ss-portal__guided-card').count()>=2,key+' workflow guide missing steps');
    const guideAudit=await guide.evaluate(el=>{
      const menu=new Set(Array.from(document.querySelectorAll('.ss-portal__side-nav a[href]')).map(a=>a.getAttribute('href')));
      return Array.from(el.querySelectorAll('a[href]')).map(a=>{
        const href=a.getAttribute('href');const u=new URL(href,location.href);
        return {href,inMenu:menu.has(href),sameOrigin:u.origin===location.origin,fragmentPresent:!href.startsWith('#')||!!document.getElementById(href.slice(1))};
      });
    });
    assert(guideAudit.length>0&&guideAudit.every(x=>x.inMenu&&x.sameOrigin&&x.fragmentPresent),key+' invalid guided destination '+JSON.stringify(guideAudit));
    const guideDetails=guide.locator('details'),guideSummary=guideDetails.locator('summary');
    assert(await guideDetails.evaluate(el=>el.open),'Guide should start expanded');
    await guideSummary.click();assert(!await guideDetails.evaluate(el=>el.open),key+' guide collapse failed');
    await guideSummary.click();assert(await guideDetails.evaluate(el=>el.open),key+' guide expand failed');
    console.log('Verified role guide '+key+' '+device+': '+guideAudit.length+' actual role menu links and native expand/collapse');
    await guide.screenshot({path:path.join(output,'guided-'+key+'-'+device+'.png'),animations:'disabled'});
    const dailyId={administrator:'#ssrd-owner-today',manager:'#ssrd-manager-today',caller:'#ssrd-caller-today',delivery:'#ssrd-delivery-today'}[key];
    if(dailyId){
      const daily=page.locator(dailyId);
      assert.equal(await daily.count(),1,key+' daily focus missing');
      assert(await daily.isVisible(),key+' daily focus hidden');
      assert((await daily.innerText()).trim().length>30,key+' daily focus missing guidance');
      if(key==='delivery'){
        assert.equal(await daily.locator('.ssrd-daily-stat').count(),6,'Delivery priority indicators missing');
        assert.equal(await daily.locator('a[href="#ssrd-delivery-queue"]').count(),1,'Delivery priority queue action missing');
        assert.equal(await page.locator('#ssrd-delivery-queue').count(),1,'Delivery queue missing');
      }
      await daily.screenshot({path:path.join(output,'daily-focus-'+key+'-'+device+'.png'),animations:'disabled'});
      console.log('Verified actual daily focus widget '+key+' '+device);
    }

    const geometry=await page.evaluate(()=>({page:document.documentElement.scrollWidth,viewport:window.innerWidth,overflow:Array.from(document.querySelectorAll('body *')).map(el=>({tag:el.tagName,id:el.id,cls:typeof el.className==='string'?el.className:'',right:Math.round(el.getBoundingClientRect().right),width:Math.round(el.getBoundingClientRect().width)})).filter(el=>el.right>window.innerWidth+2).sort((a,b)=>b.right-a.right).slice(0,15)}));
    await page.screenshot({path:path.join(output,key+'-'+device+'.png'),fullPage:true,animations:'disabled'});
    if(device==='desktop')await page.screenshot({path:path.join(output,'tabler-review-'+key+'.png'),fullPage:false,animations:'disabled'});
    assert(geometry.page<=geometry.viewport+1,'horizontal viewport overflow: '+JSON.stringify(geometry));
    console.log('Verified '+key+' '+device+' from authenticated WordPress route');
    if(key==='administrator') {
      const guideTab=await context.newPage();
      try {
        await guideTab.goto(origin+'/wp-admin/admin.php?page=ss-mail',{waitUntil:'domcontentloaded'});
        const mailSteps=guideTab.locator('.ss-mail-steps');
        assert.equal(await mailSteps.locator('a').count(),6,'Six mailbox steps missing');
        const mailAnchors=await mailSteps.locator('a').evaluateAll(nodes=>nodes.map(a=>({href:a.getAttribute('href'),target:!!document.getElementById(a.getAttribute('href').slice(1))})));
        assert(mailAnchors.every(x=>x.href.startsWith('#')&&x.target),'Mail guide anchor missing');
        await mailSteps.locator('a[href="#ss-mail-compose"]').click();
        assert(new URL(guideTab.url()).hash==='#ss-mail-compose','Mail compose guide link failed');
        assert((await guideTab.locator('.ss-mail-notice').innerText()).includes('Staff API sending is separately enabled per mailbox'),'Mail provider state missing');
        await mailSteps.screenshot({path:path.join(output,'mail-six-step-guide-'+device+'.png'),animations:'disabled'});
        await guideTab.goto(origin+'/wp-admin/admin.php?page=sparksprint-backend',{waitUntil:'domcontentloaded'});
        assert.equal(await guideTab.locator('.ss-erp-guide-grid > [data-ss-guide-step]').count(),6,'ERP journey steps missing');
        assert.equal(await guideTab.locator('.ss-erp-overview-grid .ss-backend-group').count(),7,'ERP category card count');
        assert.equal(await guideTab.locator('.ss-erp-category-link').count(),7,'ERP category links missing');
        await guideTab.locator('.ss-erp-guide').screenshot({path:path.join(output,'erp-journey-'+device+'.png'),animations:'disabled'});
        await guideTab.locator('.ss-erp-category-link').filter({hasText:'Growth'}).click();
        await guideTab.locator('.ss-erp-category-grid .ss-backend-group').waitFor();
        assert.equal(await guideTab.locator('.ss-erp-category-grid .ss-backend-group').count(),1,'ERP category navigation target');
        console.log('Verified owner mail and ERP guided navigation '+device);
      } finally {await guideTab.close();}
      if(device==='desktop'){
        const flowTab=await context.newPage();
        try{
          await flowTab.goto(origin+'/wp-admin/admin.php?page=ss-email-automation',{waitUntil:'load'});
          const board=flowTab.locator('.ss-ea-board');
          assert(await board.count()===1,'Email automation visual builder missing');
          const title='Synthetic branching browser fixture';
          await flowTab.locator('input[name=title]').fill(title);
          const addStep=async type=>{
            await board.locator('.ss-ea-add').click();
            await board.locator('.ss-ea-step:visible').last().locator('.ss-ea-type select').selectOption(type);
          };
          for(const type of ['branch','wait','draft_email','jump','internal_task','end']) await addStep(type);
          const rows=board.locator('.ss-ea-step:visible');
          assert.equal(await rows.count(),6,'Six active visual nodes');
          await rows.nth(0).locator('[data-type=branch] .ss-ea-branch-choice').nth(0).selectOption('2');
          await rows.nth(0).locator('[data-type=branch] .ss-ea-branch-choice').nth(1).selectOption('5');
          await rows.nth(3).locator('[data-type=jump] .ss-ea-branch-choice').selectOption('6');
          await rows.nth(1).locator('input[name$="[hours]"]').fill('48');
          const draft=rows.nth(2).locator('[data-type=draft_email]');
          for(const [key,value] of Object.entries({subject:'Synthetic welcome draft',body:'Synthetic example only',sender:'Example Sender',contact:'Example contact',unsubscribe:'Example opt-out instruction'}))
            await draft.locator('[name$="['+key+']"]').fill(value);
          await rows.nth(4).locator('[name$="[task]"]').fill('Review alternative path');
          assert((await board.locator('.ss-ea-map').innerText()).includes('Yes → Step 2'),'Visual branch destination missing');
          await rows.nth(1).locator('.ss-ea-down').click();
          assert((await board.locator('.ss-ea-map').innerText()).includes('Yes → Step 3'),'Stable branch destination did not follow reorder');
          await rows.nth(2).locator('.ss-ea-up').click();
          assert((await board.locator('.ss-ea-map').innerText()).includes('Yes → Step 2'),'Restore order failed');
          await board.screenshot({path:path.join(output,'email-automation-branching-builder.png'),animations:'disabled'});
          await submit(flowTab,flowTab.getByRole('button',{name:'Save new immutable draft',exact:true}));
          assert(flowTab.url().includes('result=saved'),'Visual graph failed to persist');
          const record=flowTab.locator('.ss-ea-record').filter({hasText:title});
          assert(await record.count()===1,'Persisted branch workflow absent');
          await submit(flowTab,record.getByRole('button',{name:'Rehearse only'}));
          assert(new URL(flowTab.url()).searchParams.get('result')==='rehearsed','Rehearsal result missing');
          const run=flowTab.locator('.ss-ea-record').filter({hasText:'sample_only'}).first();
          await run.locator('details summary').filter({hasText:'View draft'}).first().click();
          assert(await run.getByText('Synthetic welcome draft',{exact:true}).isVisible(),'Yes path sample draft not visible after expansion');
          console.log('Verified visual branching builder, stable reorder, stored graph and consent-aware sample path');
          await flowTab.getByRole('link',{name:'Marketing workspace',exact:true}).click();
          await flowTab.locator('.ss-ea-spec-editor[data-kind=template] .ss-ea-panel').first().waitFor();
          const wizard=flowTab.locator('.ss-ea-wizard-nav');
          assert.equal(await wizard.locator('a').count(),5,'Campaign guide must present five steps');
          const wizardAnchors=await wizard.locator('a').evaluateAll(nodes=>nodes.map(a=>({href:a.getAttribute('href'),target:!!document.getElementById(a.getAttribute('href').slice(1))})));
          assert(wizardAnchors.every(x=>x.href.startsWith('#')&&x.target),'Campaign wizard destination missing');
          await wizard.locator('a[href="#ss-ea-audience"]').click();
          assert(new URL(flowTab.url()).hash==='#ss-ea-audience','Campaign guide click did not open audience section');
          await wizard.locator('a[href="#ss-ea-template"]').click();
          assert(new URL(flowTab.url()).hash==='#ss-ea-template','Campaign guide return failed');
          await wizard.screenshot({path:path.join(output,'email-five-step-guide.png'),animations:'disabled'});

          assert(await flowTab.locator('.ss-ea-seeds a').count()>=12,'Template gallery missing');
          const contentForm=flowTab.locator('form').filter({has:flowTab.locator('.ss-ea-spec-editor[data-kind=template]')});
          await contentForm.locator('input[name=title]').fill('Synthetic browser responsive template');
          const designControl=contentForm.locator('[data-ss-email-design-picker="1"]');
          await designControl.waitFor({state:'visible'});
          assert(await designControl.locator('option').count()===6,'Six email designs missing');
          await designControl.selectOption('editorial');
          assert(await flowTab.getByRole('heading',{name:'Campaign activity timeline',exact:true}).isVisible(),'Campaign activity timeline missing');
          assert(await flowTab.locator('[aria-label="Action button catalogue"] span').count()===13,'Action button catalogue incomplete');
          assert(JSON.parse(await contentForm.locator('textarea[name=spec]').inputValue()).design==='editorial','Selected design not reflected in saved specification');
          await contentForm.getByRole('button',{name:'Save immutable template draft',exact:true}).click();
          await flowTab.waitForURL(url=>url.searchParams.get('result')==='saved');
          const templateRecord=flowTab.locator('.ss-ea-record').filter({hasText:'Synthetic browser responsive template'});
          assert(await templateRecord.count()===1,'Stored template not found');
          await templateRecord.getByRole('button',{name:'Preview only',exact:true}).click();
          await flowTab.locator('#ss-preview').waitFor();
          assert(await flowTab.locator('#ss-preview').getAttribute('sandbox')==='','Preview iframe not sandboxed');
          assert((await flowTab.locator('#ss-preview').getAttribute('srcdoc')).includes('data-ss-email-design="editorial"'),'Saved selected design not reflected in renderer');
          await flowTab.locator('#ss-device').selectOption('390');
          assert((await flowTab.locator('#ss-preview').getAttribute('style')).includes('390px'),'Responsive phone preview control');
          await flowTab.screenshot({path:path.join(output,'email-responsive-template-preview.png'),animations:'disabled'});
          console.log('Verified native template gallery, draft storage, sandboxed mobile preview and HTML/plain-text rendering');

        } finally {await flowTab.close();}
      }
      assert(await page.locator('.ssrd-chart-grid .ssrd-chart-card').count()===4,'Owner chart cards missing');
      const spectrum=await page.locator('#ss-portal-content .ssrd .ssrd-grid > .ssrd-kpi').first().evaluate(el=>({background:getComputedStyle(el).backgroundImage,border:getComputedStyle(el).borderTopWidth}));
      assert(spectrum.background.includes('linear-gradient')&&spectrum.border==='4px','Portal central CSS must not override spectrum cards');
      assert(await page.locator('.ssrd-owner-chart').count()===1,'Actual monthly revenue chart missing');
      assert(await page.locator('.ssrd-donut').count()===1,'Actual CRM outcomes chart missing');
      await page.locator('.ssrd-chart-grid').screenshot({path:path.join(output,'owner-analytics-'+device+'.png'),animations:'disabled'});
      assert(await page.locator('#ss-portal-workflow-directory .ss-portal__workflow-card').count()>=5,'Owner workflow directory missing');
      await page.locator('.ss-portal__sidebar').evaluate(el=>{el.dataset.ciOriginalShell='yes';});
      if(device==='mobile')await page.locator('[data-ssui-menu-toggle]').click();
      await page.locator('.ss-portal__side-nav').getByRole('link',{name:'Founder plan and KPI reporting',exact:true}).click();
      await page.locator('#ss-founder-workspace').waitFor({state:'visible'});
      assert(await page.locator('.ss-portal__sidebar').getAttribute('data-ci-original-shell')==='yes','Partial navigation replaced sidebar');
      assert(await page.locator('.ss-record-toolbar').count()>0,'Founder record controls rehydrated');
      await page.locator('.ss-portal__side-nav').getByRole('link',{name:'UI component library',exact:true}).click();
      await page.locator('#ssui-library').waitFor({state:'visible'});
      assert(await page.locator('.ss-portal__sidebar').getAttribute('data-ci-original-shell')==='yes','Component workspace reloaded entire document');
      await page.locator('#ssui-library [data-ssui-demo-result]').filter({hasText:'Primary'}).click();
      assert((await page.locator('#ssui-library .ssui-demo-result').innerText()).includes('Primary button activated'),'Component controls rehydrated after partial navigation');
      await page.goBack();
      await page.locator('#ss-founder-workspace').waitFor({state:'visible'});
      assert(await page.locator('.ss-portal__sidebar').getAttribute('data-ci-original-shell')==='yes','Browser back retained shell');
      await page.locator('.ss-portal__side-nav').getByRole('link',{name:'Overview',exact:true}).click();
      await page.locator('#ssrd-overview').waitFor({state:'visible'});
      assert(await page.locator('.ss-portal__sidebar').getAttribute('data-ci-original-shell')==='yes','Overview retained shell');
      assert(await page.locator('#ss-website-performance').getAttribute('data-ss-audit-ready')==='1','Website audit controls rehydrated');

      await page.goto(origin+'/?ss_portal=admin&ss_workspace=founder',{waitUntil:'domcontentloaded'});
      assert(await page.locator('#ss-founder-workspace').count()===1&&await page.locator('#ss-monthly-kpi-entry').count()===1,'Native founder workspace absent');
      assert(await page.locator('#ssrd-overview').count()===0,'Native founder route is not separate');
      await page.waitForLoadState('load');
      const founderGeometry=await page.evaluate(()=>({page:document.documentElement.scrollWidth,viewport:window.innerWidth}));
      assert(founderGeometry.page<=founderGeometry.viewport+1,'Founder viewport overflow: '+JSON.stringify(founderGeometry));
      const founderTable=page.locator('table[data-ss-record-table="Founder progress"]');
      await page.locator('.ss-record-toolbar').first().waitFor();
      const filter=page.locator('.ss-record-toolbar').first().getByRole('searchbox');
      await filter.fill('nonmatching synthetic search');
      assert(await founderTable.locator('tbody tr:visible').count()===0,'Actual founder table loaded-row filter');
      await page.locator('.ss-record-toolbar').first().getByRole('button',{name:'Clear'}).click();
      assert(await founderTable.locator('tbody tr:visible').count()===6,'Actual founder table reset retains all source rows');
      await page.screenshot({path:path.join(output,'founder-'+device+'.png'),fullPage:true,animations:'disabled'});
      await page.goto(origin+'/?ss_portal=admin&ss_workspace=components',{waitUntil:'domcontentloaded'});
      const catalogue=page.locator('#ssui-library');
      assert(await catalogue.count()===1&&await catalogue.locator('form').count()===0,'Owner component library must have no record forms');
      assert((await catalogue.innerText()).includes('Not ported')&&(await catalogue.innerText()).includes('Implemented component inventory'),'Implemented and unsupported families distinguished');
      await page.waitForLoadState('load');
      const catalogGeometry=await page.evaluate(()=>({page:document.documentElement.scrollWidth,viewport:window.innerWidth}));
      assert(catalogGeometry.page<=catalogGeometry.viewport+1,'Component catalogue viewport overflow: '+JSON.stringify(catalogGeometry));
      await page.screenshot({path:path.join(output,'component-library-'+device+'.png'),fullPage:true,animations:'disabled'});
      let demoPosts=0;page.on('request',request=>{if(request.method()==='POST')demoPosts++;});
      const detailsTab=catalogue.getByRole('tab',{name:'Details'});
      await detailsTab.click();
      assert(await detailsTab.getAttribute('aria-selected')==='true'&&await catalogue.locator('#ssui-panel-details').isVisible(),'Native tab interaction failed');
      await detailsTab.press('ArrowRight');
      assert(await catalogue.getByRole('tab',{name:'Notes'}).getAttribute('aria-selected')==='true','Keyboard tab navigation failed');
      const openDialog=catalogue.getByRole('button',{name:'Open dialog'});
      await openDialog.click();assert(await catalogue.locator('#ssui-example-dialog').isVisible(),'Native modal failed to open');
      await page.keyboard.press('Escape');await catalogue.locator('#ssui-example-dialog').waitFor({state:'hidden'});
      await page.waitForFunction(()=>document.activeElement?.dataset.ssuiDialogOpen==='ssui-example-dialog');
      assert(await openDialog.evaluate(el=>el===document.activeElement),'Modal opener focus not restored');
      await catalogue.locator('[data-ssui-demo-result]').filter({hasText:'Primary'}).click();
      assert((await catalogue.locator('.ssui-demo-result').innerText()).includes('Primary button activated'),'Local component feedback failed');
      const kitchen=catalogue.locator('#ssks-demo');
      assert(await kitchen.locator('[data-ssks-family]').count()===53,'All 53 reference families represented');
      assert(await kitchen.locator('[data-ssks-card]').count()===9,'All nine card patterns represented');
      assert(await kitchen.locator('[data-ssks-chart]').count()===6,'All six chart patterns represented');
      assert(await kitchen.locator('[data-ssks-widget]').count()===31,'All 31 reference widget patterns represented');
      const group=kitchen.locator('[data-ssks-family="Button group"]');
      await group.getByRole('button',{name:'Week'}).click();
      assert(await group.getByRole('button',{name:'Week'}).getAttribute('aria-pressed')==='true','Native choice interaction');
      const transfer=kitchen.locator('[data-ssks-family="Transfer list"]');
      await transfer.locator('select').first().selectOption({label:'A'});
      await transfer.getByRole('button',{name:'Move selected →'}).click();
      assert(await transfer.locator('[data-ssks-target] option').count()===1,'Local transfer interaction');
      await kitchen.locator('[data-ssks-chart]').first().scrollIntoViewIfNeeded();
      await page.screenshot({path:path.join(output,'kitchen-sink-charts-'+device+'.png'),animations:'disabled'});
      const advanced=catalogue.locator('#ssks-advanced');
      const dataTable=advanced.locator('[data-ssadv-table]');
      assert(await dataTable.locator('tbody tr').count()===3,'Advanced table page size');
      await dataTable.locator('[data-ssadv-search]').fill('branding');
      assert((await dataTable.locator('tbody').innerText()).includes('Example branding')&&await dataTable.locator('tbody tr').count()===1,'Advanced table search');
      await dataTable.locator('[data-ssadv-search]').fill('');
      await dataTable.locator('[data-ssadv-filter]').selectOption('Ready');
      assert(await dataTable.locator('tbody tr').count()===2,'Advanced table filter');
      await dataTable.locator('[data-ssadv-filter]').selectOption('');
      await dataTable.locator('[data-ssadv-sort="effort"]').click();
      assert((await dataTable.locator('tbody tr').first().innerText()).includes('Example report'),'Advanced table numeric sort');
      await dataTable.locator('[data-ssadv-next]').click();
      assert((await dataTable.locator('[data-ssadv-page]').innerText()).includes('2 / 2'),'Advanced table pagination');
      const wiz=advanced.locator('[data-ssadv-wizard]');
      await wiz.locator('[data-ssadv-name]').fill('Fictional project');
      await wiz.locator('[data-ssadv-forward]').click();
      await wiz.locator('[data-ssadv-service]').selectOption('SEO');
      await wiz.locator('[data-ssadv-forward]').click();
      assert((await wiz.locator('[data-ssadv-summary]').innerText()).includes('Fictional project · SEO'),'Wizard local review');
      const board=advanced.locator('[data-ssadv-kanban]');
      await board.getByRole('combobox',{name:'Move example design'}).selectOption('done');
      assert((await board.locator('[data-ssadv-column="done"]').innerText()).includes('Example design'),'Kanban local move');
      const graph=advanced.locator('[data-ssadv-chart]');
      await graph.getByRole('button',{name:'Month'}).click();
      assert(await graph.locator('meter').first().evaluate(m=>m.value)===65,'Interactive chart period');
      const timeline=advanced.locator('[data-ssadv-timeline]');
      await timeline.getByRole('checkbox',{name:'Draft review'}).check();
      assert(await timeline.locator('progress').evaluate(p=>p.value)===2,'Interactive milestone progress');
      const edit=advanced.locator('[data-ssadv-editor] [contenteditable]');
      await edit.fill('Local text');
      await edit.evaluate(el=>{const range=document.createRange();range.selectNodeContents(el);const sel=window.getSelection();sel.removeAllRanges();sel.addRange(range);el.dispatchEvent(new KeyboardEvent('keyup',{bubbles:true}));});
      await advanced.locator('[data-ssadv-format="strong"]').click();
      assert((await edit.locator('strong').innerText())==='Local text','Rich text local formatting');
      await advanced.screenshot({path:path.join(output,'advanced-components-'+device+'.png'),animations:'disabled'});
      assert(demoPosts===0,'Local component preview attempted a POST');

    } else {
      if(key==='caller'){
        const motion=page.locator('#ss-portal-content .ss-motion-settings');
        assert(await motion.count()===1,'Motion settings remains inside the workspace');
        await motion.locator('summary').click();
        await motion.getByRole('checkbox',{name:'Cards and widgets'}).uncheck();
        assert(await page.locator('html').getAttribute('data-ss-motion-cards')==='off','Card animation independently disabled');
        await motion.getByRole('checkbox',{name:'All animations'}).uncheck();
        assert(await page.locator('html').getAttribute('data-ss-motion-all')==='off','Master motion disabled');
        await motion.getByRole('button',{name:'Reset defaults'}).click();
        assert(await page.locator('html').getAttribute('data-ss-motion-all')==='on','Master motion reset');
        await motion.locator('summary').click();
        const dialer=page.locator('[data-ss-voip-call]').first();
        if(await dialer.count()){
          await dialer.getByRole('button',{name:'Dialer'}).click();
          const dialog=dialer.locator('dialog');
          assert(await dialog.isVisible(),'Side dialer opens');
          assert(await dialog.locator('.ss-voip-prepare button[type=submit]').isDisabled(),'No provider authorization in disposable fixture');
          await page.screenshot({path:path.join(output,'side-dialer-'+device+'.png'),animations:'disabled'});
          await dialog.getByRole('button',{name:'Close call preparation'}).click();
          assert(!await dialog.isVisible(),'Side dialer closes');
        }
      }
      if(key==='account-manager') assert((await page.locator('#ss-account-management').innerText()).includes('DEMO – Cedar Studio')&&!(await page.locator('body').innerText()).includes('DEMO – Other tenant hidden'),'Account manager tenant isolation');
      if(key==='delivery'){
        for(const [query,name] of [['ss_creative_handoff','private-creative-handoff'],['ss_creative_delivery','private-creative-delivery']]){
          const response=await page.goto(origin+'/?'+query+'=1',{waitUntil:'domcontentloaded'});
          assert(response&&response.ok(),name+' assigned staff route');
          assert(await page.locator('body.ssui-theme').count()===1,name+' shared UI marker');
          const ink=await page.locator('body').evaluate(el=>getComputedStyle(el).getPropertyValue('--ssui-ink').trim());
          assert(ink==='#243247',name+' shared tokens');
          await page.screenshot({path:path.join(output,name+'-'+device+'.png'),fullPage:true,animations:'disabled'});
        }
      }
      await page.goto(origin+'/?ss_portal=admin&ss_workspace=founder',{waitUntil:'domcontentloaded'});
      assert(await page.locator('#ss-founder-workspace').count()===0&&await page.getByRole('heading',{name:'Administrator access required'}).count()===1,'Non-owner accessed founder workspace');
      await page.goto(origin+'/?ss_portal=admin&ss_workspace=components',{waitUntil:'domcontentloaded'});
      assert(await page.locator('#ssui-library').count()===0&&await page.getByRole('heading',{name:'Administrator access required'}).count()===1,'Non-owner accessed component library');

    }

   }finally{await context.close()}
  }
 }
 for(const [key,label,route] of roles){
   const context=await browser.newContext({viewport:{width:1440,height:1000}});
   await context.route('**/*',request=>new URL(request.request().url()).origin===origin?request.continue():request.abort());
   try {
     const page=await context.newPage();await page.goto(origin+'/?ss_portal='+route,{waitUntil:'domcontentloaded'});
     await page.locator('#ss-portal-user-login').fill('ss-demo-'+key);
     await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
     await page.locator('#ss-portal-submit').click();
     await page.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});
     assert((await page.locator('.ss-app-title').innerText()).includes(label));
     // The workspace header can stream before later portal hook sections. Wait for the
     // complete actual response before asserting each declared navigation anchor.
     await page.waitForLoadState('load');
     if(key==='administrator') {
       await page.locator('#ss-portal-nav-search').fill('founder');
       assert(await page.locator('.ss-portal__side-nav a[href*="ss_workspace=founder"]').isVisible(),'Workflow search finds founder');
       assert(!(await page.locator('.ss-portal__side-nav a[href*="page=sparksprint-leads"]').isVisible()),'Workflow search hides unmatched lead page');
       await page.locator('#ss-portal-nav-search').fill('');
     }
     await verifyNavigation(page,key);
     await verifyWrites(page,key);
   }finally{await context.close()}
 }
 const unlinked=await browser.newContext({viewport:{width:1440,height:900}});
 try{
   await unlinked.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
   const page=await unlinked.newPage();await page.goto(origin+'/?ss_portal=1');
   await page.locator('#ss-portal-user-login').fill('ss-demo-browser-customer');
   await page.locator('#ss-portal-user-pass').fill('synthetic-browser-customer-only-2026');
   await page.locator('#ss-portal-submit').click();await page.locator('.ss-app-title').waitFor();
   assert((await page.locator('.ss-app-title').innerText()).includes('Customer'));
   assert(await page.locator('.ss-portal__side-nav a[href="#ssrd-support"],.ss-portal__side-nav a[href="#ssrd-billing"],.ss-portal__side-nav a[href="#ssrd-projects"]').count()===0,'Unlinked customer must not get dead navigation');
   assert((await page.locator('.ss-portal__side-nav').innerText()).includes('No linked business'));
 }finally{await unlinked.close();}
  }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});

'use strict';
// Real browser acceptance, hard-bound to the isolated CI server. Never connect to external platforms.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const origin = 'http://127.0.0.1:8088';
if (process.env.GITHUB_ACTIONS !== 'true' || process.env.SS_SCREENSHOT_CONTEXT !== 'disposable' ||
    typeof process.env.SS_SCREENSHOT_PASSWORD !== 'string' || process.env.SS_SCREENSHOT_PASSWORD.length < 20 ||
    !process.env.SS_ARTWORK_FIXTURES || !process.env.SS_PLAYWRIGHT_MODULE || !process.env.SS_SCREENSHOT_DIR) {
    throw new Error('Disposable synthetic CI only');
}
const { chromium } = require(process.env.SS_PLAYWRIGHT_MODULE);
const fixture = JSON.parse(fs.readFileSync(process.env.SS_ARTWORK_FIXTURES, 'utf8'));
assert.match(fixture.month, /^\d{4}-(0[1-9]|1[0-2])$/);
const portal = origin + '/?ss_portal=1&ss_artwork_month=' + fixture.month;
const adminPortal = origin + '/?ss_portal=admin&ss_view=customer';
const adminRecord = id => origin + '/wp-admin/admin.php?page=sparksprint-content&ss_id=' + Number(id);
const section = page => page.locator('#ss-portal-content-approval .ss-customer-content');
const article = (page, title) => section(page).locator('article').filter({has:page.getByRole('heading',{name:title,exact:true})});
const appearance = async (locator, description) => {
    await locator.waitFor({state:'visible', timeout:20000});
    assert.equal(await locator.count(), 1, description);
};
async function login(context, username, url, expectedRole) {
    const page = await context.newPage();
    await page.goto(url, {waitUntil:'domcontentloaded'});
    await page.locator('#ss-portal-user-login').fill(username);
    await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
    await page.locator('#ss-portal-submit').click();
    await page.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});
    assert.match(await page.locator('.ss-app-title').innerText(),expectedRole);
    return page;
}
(async () => {
    const browser = await chromium.launch({headless:true});
    // No provider API, analytics endpoint, ad network, attachment URL or email send can escape these contexts.
    async function isolatedContext() {
        const context = await browser.newContext({viewport:{width:1024,height:800},reducedMotion:'reduce'});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        return context;
    }
    const alphaContext = await isolatedContext();
    const betaContext = await isolatedContext();
    const adminContext = await isolatedContext();
    const guestContext = await isolatedContext();
    try {
        const a = await login(alphaContext, fixture.alpha, portal, /Customer/);
        await a.goto(portal,{waitUntil:'domcontentloaded'}); // Native login redirects to the current identity's portal.
        await appearance(section(a), 'Mapped customer monthly artwork panel');
        assert.equal(await a.locator('a[href="#ss-portal-content-approval"]').count(),1,'Actual sidebar links to artwork workspace');
        await appearance(article(a,fixture.approval.title),'Own approval artwork');
        await appearance(article(a,fixture.revision.title),'Own revision artwork');
        assert.equal(await article(a,fixture.approval.title).getByText(fixture.approval.caption,{exact:true}).count(),1);
        assert.equal(await article(a,fixture.beta_record.title).count(),0,'Another customer’s artwork is not disclosed');
        assert.equal(await article(a,fixture.hidden.title).count(),0,'Private agency draft hidden');
        const own = article(a,fixture.approval.title);
        await appearance(own.getByRole('img',{name:'Current artwork preview'}),'Private raster displayed');
        assert.match(await own.getByRole('img',{name:'Current artwork preview'}).getAttribute('src'), /^data:image\/png;base64,/);
        assert.equal(await own.getByRole('img',{name:'Current artwork preview'}).evaluate(img=>img.complete&&img.naturalWidth>0), true,'Raster decodes in browser');
        // Verify actual native form, not a mocked button success. Customer must explicitly authorize this version.
        assert.equal(await own.locator('input[name="action"]').getAttribute('value'),'ss_customer_artwork_decision');
        assert.equal(await own.locator('input[name="id"]').getAttribute('value'),String(fixture.approval.id));
        await own.getByRole('checkbox').check();
        await Promise.all([
            a.waitForURL(url=>url.searchParams.get('ss_artwork_month')===fixture.month&&url.pathname==='/'&&url.searchParams.has('ss_artwork_receipt'),{timeout:20000}),
            own.getByRole('button',{name:'Approve artwork',exact:true}).click()
        ]);
        await appearance(section(a).locator('[role=status]').filter({hasText:'Artwork decision saved.'}),'Server-confirmed receipt');
        await appearance(article(a,fixture.approval.title).getByText(/Status: Customer approved; admin review pending\./),'Customer review persisted');
        assert.equal(await article(a,fixture.approval.title).getByRole('button',{name:'Approve artwork',exact:true}).count(),0,'Approval button disappears');
        await a.goto(portal,{waitUntil:'domcontentloaded'});
        await appearance(article(a,fixture.approval.title).getByText(/Status: Customer approved; admin review pending\./),'Status survives fresh portal navigation');
        assert.equal(await section(a).getByRole('status').count(),0,'Old one-time receipt absent on fresh navigation');
        
        const revised = article(a,fixture.revision.title);
        const feedback = 'Fictional revision: please adjust the headline and colors.';
        await revised.getByRole('textbox',{name:'Feedback (required for revision requests)'}).fill(feedback);
        await Promise.all([
            a.waitForURL(url=>url.searchParams.has('ss_artwork_receipt'),{timeout:20000}),
            revised.getByRole('button',{name:'Request changes / withdraw approval',exact:true}).click()
        ]);
        await appearance(article(a,fixture.revision.title).getByText(/Status: Changes requested\./),'Revision request recorded');
        await appearance(article(a,fixture.revision.title).getByText('Your feedback: '+feedback,{exact:true}),'Customer feedback persists');
        await a.goto(portal,{waitUntil:'domcontentloaded'});
        await appearance(article(a,fixture.revision.title).getByText('Your feedback: '+feedback,{exact:true}),'Feedback persists on fresh navigation');

        const b = await login(betaContext,fixture.beta,portal,/Customer/);
        // Ordinary route parameters cannot select another account's business.
        await b.goto(portal+'&business_id='+fixture.alpha_business,{waitUntil:'domcontentloaded'});
        await appearance(article(b,fixture.beta_record.title),'Isolated second customer sees own artwork');
        assert.equal(await article(b,fixture.approval.title).count(),0,'Second account cannot view first customer’s approved artwork');
        assert.equal(await article(b,fixture.revision.title).count(),0,'Second account cannot view first customer’s feedback');
        assert.equal(await section(b).locator('input[name="id"][value="'+fixture.approval.id+'"]').count(),0,'Only second customer own actions exposed');
        const deniedRecord = await b.goto(adminRecord(fixture.approval.id),{waitUntil:'domcontentloaded'});
        // WordPress may deny the capability before the optional dashboard redirect runs.
        assert.ok(deniedRecord.status()===403 || (deniedRecord.status()===200 && /\?ss_portal=1/.test(b.url())), 'Dedicated customer must be denied or redirected to its own portal');
        assert.equal(await b.getByText(fixture.approval.title,{exact:true}).count(),0,'Admin record navigation leaks no other customer data');

        const admin = await login(adminContext,fixture.admin,adminPortal,/Administrator/);
        await admin.goto(adminPortal+'&ss_artwork_month='+fixture.month,{waitUntil:'domcontentloaded'});
        await appearance(admin.getByRole('heading',{name:'Customer workspace preview',exact:true}),'Neutral administrator preview');
        assert.equal(await section(admin).count(),0,'Preview does not render actual customer section');
        assert.equal(await admin.getByRole('button',{name:'Approve artwork',exact:true}).count(),0,'Preview has no customer approve action');
        assert.equal(await admin.getByRole('button',{name:'Request changes / withdraw approval',exact:true}).count(),0,'Preview has no customer revision action');
        assert.equal(await admin.getByText(fixture.approval.title,{exact:true}).count(),0,'Preview contains no fictional customer artwork');
        // Explicit admin route proves both decisions were persisted in WordPress, not client-side.
        await admin.goto(adminRecord(fixture.approval.id),{waitUntil:'domcontentloaded'});
        await appearance(admin.getByText(/Status: Customer approved; admin review pending; version 2\./),'Admin sees recorded customer authorization');
        await appearance(admin.getByRole('button',{name:'Record approval',exact:true}),'Admin still must record separate approval');
        await admin.goto(adminRecord(fixture.revision.id),{waitUntil:'domcontentloaded'});
        await appearance(admin.getByText(/Status: Changes requested; version 2\./),'Admin sees recorded changes request');
        assert.ok((await admin.locator('.wrap').innerText()).includes(feedback),'Admin sees feedback reference');

        // Agency creates another artwork through the actual multipart admin form.
        // It uses only a fixture PNG buffer; no public attachment or provider upload.
        const newArtworkTitle='FICTIONAL ALPHA — actual admin uploaded artwork';
        const newArtworkCaption='Fictional caption created through the browser; never published.';
        const newDate=fixture.month+'-23';
        const png=Buffer.from(fixture.png_base64,'base64');
        assert.equal(png.subarray(0,8).toString('hex'),'89504e470d0a1a0a','Fixture buffer is PNG');
        await admin.goto(origin+'/wp-admin/admin.php?page=sparksprint-content',{waitUntil:'domcontentloaded'});
        const draftForm=admin.locator('form:has(input[name="action"][value="ss_content_save"]):has(input[name="verb"][value="save"])');
        await appearance(draftForm.getByRole('button',{name:'Save draft',exact:true}),'Native artwork draft form');
        assert.equal((await draftForm.getAttribute('enctype')).toLowerCase(),'multipart/form-data');
        await draftForm.locator('input[name="title"]').fill(newArtworkTitle);
        await draftForm.locator('select[name="customer_id"]').selectOption(String(fixture.alpha_business));
        await draftForm.locator('input[name="planned_date"]').fill(newDate);
        await draftForm.locator('select[name="platform"]').selectOption('facebook');
        await draftForm.locator('select[name="sector"]').selectOption('general');
        await draftForm.locator('input[name="channel"]').fill('Social media');
        await draftForm.locator('textarea[name="body"]').fill(newArtworkCaption);
        await draftForm.locator('textarea[name="source"]').fill('Fictional CI fixture; no publication.');
        await draftForm.locator('input[name="artwork"]').setInputFiles({name:'fictional-artwork.png',mimeType:'image/png',buffer:png});
        const actualUpload=admin.waitForRequest(req=>req.method()==='POST'&&new URL(req.url()).pathname==='/wp-admin/admin-post.php');
        await Promise.all([
            admin.waitForURL(url=>url.pathname==='/wp-admin/admin.php'&&url.searchParams.get('page')==='sparksprint-content'
                &&url.searchParams.has('ss_id')&&url.searchParams.get('ss_saved')==='1',{timeout:20000}),
            draftForm.getByRole('button',{name:'Save draft',exact:true}).click(),
        ]);
        assert.match(await (await actualUpload).headerValue('content-type'),/^multipart\/form-data; boundary=/i,'Actual browser multipart POST');
        const artworkId=Number(new URL(admin.url()).searchParams.get('ss_id'));
        assert.ok(Number.isSafeInteger(artworkId)&&artworkId>0,'WordPress returned new persistent artwork ID');
        await appearance(admin.getByText(/Status: Draft; version 1\./),'Actual admin upload created a private draft');
        const newPreview=admin.getByRole('img',{name:'Current artwork preview'}).first();
        await appearance(newPreview,'Admin private preview after upload');
        assert.equal(await newPreview.getAttribute('src'),'data:image/png;base64,'+fixture.png_base64,'Uploaded PNG stored and shown exactly');
        await a.goto(portal,{waitUntil:'domcontentloaded'});
        assert.equal(await article(a,newArtworkTitle).count(),0,'New draft is not visible before submitting for review');
        const reviewButton=admin.getByRole('button',{name:'Submit for review',exact:true});
        await appearance(reviewButton,'Admin review submission form');
        await reviewButton.click();
        await appearance(admin.getByText(/Status: Awaiting customer \/ admin review; version 2\./),'WordPress persisted review transition');
        await a.goto(portal,{waitUntil:'domcontentloaded'});
        const uploadedArtwork=article(a,newArtworkTitle);
        await appearance(uploadedArtwork,'New admin-uploaded artwork appears for mapped customer');
        await appearance(uploadedArtwork.getByText(newArtworkCaption,{exact:true}),'Customer sees actual uploaded caption');
        assert.equal(await uploadedArtwork.getByRole('img',{name:'Current artwork preview'}).getAttribute('src'),'data:image/png;base64,'+fixture.png_base64,'Customer sees exact uploaded image');
        assert.equal(await uploadedArtwork.locator('input[name="id"]').getAttribute('value'),String(artworkId),'Customer controls are for the new persistent ID');
        await appearance(uploadedArtwork.getByRole('button',{name:'Approve artwork',exact:true}),'Customer can explicitly decide on new artwork');
        assert.equal(await uploadedArtwork.evaluate(el=>getComputedStyle(el).borderLeftWidth),'4px','Artwork card stylesheet is loaded in authenticated app');
        assert.equal(await uploadedArtwork.getByRole('button',{name:'Approve artwork',exact:true}).evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(8, 101, 61)','Approve action visually distinct');
        await b.goto(portal,{waitUntil:'domcontentloaded'});
        await appearance(article(b,fixture.beta_record.title),'Second customer still sees own monthly artwork');
        assert.equal(await article(b,newArtworkTitle).count(),0,'New uploaded artwork is also isolated from second customer');

        // Deliver a genuine rendered screenshot of the mapped fictional customer content panel.
        fs.mkdirSync(process.env.SS_SCREENSHOT_DIR,{recursive:true});
        await section(a).screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-monthly-artwork.png'),animations:'disabled'});

        const guest = await guestContext.newPage();
        await guest.goto(portal,{waitUntil:'domcontentloaded'});
        assert.equal(await section(guest).count(),0,'Guest sees no artwork');
        assert.equal(await guest.getByText(fixture.approval.title,{exact:true}).count(),0,'Guest cannot read customer artwork');
        assert.equal(await guest.getByText(newArtworkTitle,{exact:true}).count(),0,'Guest cannot read new uploaded artwork');
        console.log('Verified browser workflow: actual native admin multipart artwork upload and review, own private artwork and caption, explicit customer approval and revision, persistent server receipt/status/feedback, second-account isolation, neutral admin preview, separate admin approval, guest denial and fictional customer monthly screenshot. No provider traffic or publication.');
    } finally {
        await Promise.all([alphaContext.close(),betaContext.close(),adminContext.close(),guestContext.close()]);
        await browser.close();
    }
})().catch(error=>{console.error(error);process.exit(1);});

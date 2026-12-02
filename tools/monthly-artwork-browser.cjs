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
const article = (page, title) => section(page).locator(':scope > article').filter({has:page.getByRole('heading',{name:title,exact:true})});
const option = (record,number) => record.locator('.ss-creative-option[data-ss-variant="'+number+'"]');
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
        assert.equal(await a.locator('.ss-portal__side-nav a[href="#ss-portal-content-approval"]').count(),1,'Actual sidebar links to artwork workspace');
        assert.equal(await a.locator('#ss-portal-guided-actions a[href="#ss-portal-content-approval"]').count(),1,'Guided customer journey links to the same artwork workspace');
        await appearance(article(a,fixture.approval.title),'Own approval artwork');
        await appearance(article(a,fixture.revision.title),'Own revision artwork');
        assert.equal(await article(a,fixture.approval.title).getByText(fixture.approval.caption,{exact:true}).count(),0,'Internal agency brief never shown in the new customer variant UI');
        assert.equal(await article(a,fixture.beta_record.title).count(),0,'Another customer’s artwork is not disclosed');
        assert.equal(await article(a,fixture.hidden.title).count(),0,'Private agency draft hidden');
        const own = article(a,fixture.approval.title);
        assert.equal(await own.locator('.ss-creative-option').count(),3,'Exactly three comparison cards');
        for(let n=1;n<=3;n++) {
            const card=option(own,n);
            await appearance(card.getByRole('heading',{name:'Option '+n+': '+fixture.approval.options[n-1].title,exact:true}),'Numbered creative option');
            await appearance(card.getByText(fixture.approval.options[n-1].caption,{exact:true}),'Exact option caption');
            await appearance(card.locator('.ss-creative-fingerprint').filter({hasText:fixture.approval.options[n-1].fingerprint}),'Exact option fingerprint');
        }
        const single=option(own,1), carousel=option(own,2), storyboard=option(own,3);
        const privateImage=single.getByRole('img',{name:'Current artwork preview'});
        await appearance(privateImage,'Private single raster displayed');
        assert.equal(await privateImage.getAttribute('src'),'data:image/png;base64,'+fixture.png_variants_base64[0]);
        assert.equal(await privateImage.evaluate(img=>img.complete&&img.naturalWidth>0),true,'Raster decodes in browser');
        await appearance(single.getByText('Single image',{exact:true}),'Image format label');
        await appearance(single.getByText('Organic placement: Page image post.',{exact:true}),'Facebook organic image placement');
        await appearance(carousel.getByText('Organic placement: Page multi-image post (not paid carousel).',{exact:true}),'Facebook organic carousel placement');
        await appearance(storyboard.getByText('Organic placement: Page video post.',{exact:true}),'Facebook organic video placement');
        await appearance(carousel.getByText('Ordered carousel slides',{exact:true}),'Carousel format label');
        assert.deepEqual(await carousel.locator('figcaption').allTextContents(),['Slide 1','Slide 2'],'Carousel previews preserve ordered slides');
        assert.deepEqual(await carousel.locator('img').evaluateAll(images=>images.map(img=>img.getAttribute('src'))),fixture.png_variants_base64.slice(1).map(data=>'data:image/png;base64,'+data),'Carousel slide bytes are correctly ordered');
        await appearance(storyboard.getByText(/Storyboard only, not playable/),'Video storyboard explicitly not playable');
        assert.equal(await storyboard.locator('video').count(),0,'No multimedia transport or misleading video playback');
        // Verify actual native form, not a mocked button success. Selecting a different radio resets acknowledgement.
        assert.equal(await own.locator('input[name="action"]').getAttribute('value'),'ss_customer_artwork_decision');
        assert.equal(await own.locator('input[name="id"]').getAttribute('value'),String(fixture.approval.id));
        const selection=own.getByRole('group',{name:'Select exactly one artwork option'});
        assert.equal(await selection.getByRole('radio').count(),3,'Keyboard-accessible native radio group');
        const firstChoice=selection.locator('input[name="variant"][value="1"]');
        const secondChoice=selection.locator('input[name="variant"][value="2"]');
        const confirmation=own.locator('input[name="confirm"]');
        await firstChoice.check();
        await confirmation.check();
        await firstChoice.focus();
        await firstChoice.press('ArrowDown');
        await secondChoice.waitFor({state:'visible'});
        assert.equal(await secondChoice.isChecked(),true,'Native keyboard selection moves to second option');
        assert.equal(await confirmation.isChecked(),false,'Changed option requires renewed confirmation');
        assert.equal(await option(own,2).evaluate(el=>el.classList.contains('ss-creative-option--choosing')),true,'Selected option is visually highlighted');
        await confirmation.check();
        await Promise.all([
            a.waitForURL(url=>url.searchParams.get('ss_artwork_month')===fixture.month&&url.pathname==='/'&&url.searchParams.has('ss_artwork_receipt'),{timeout:20000}),
            own.getByRole('button',{name:'Approve selected option',exact:true}).click()
        ]);
        await appearance(section(a).locator('[role=status]').filter({hasText:'Artwork decision saved.'}),'Server-confirmed receipt');
        await appearance(article(a,fixture.approval.title).getByText(/Status: Customer selected; final review \/ admin approval pending\./),'Customer review persisted');
        assert.equal(await article(a,fixture.approval.title).getByRole('button',{name:'Approve selected option',exact:true}).count(),0,'Approval button disappears');
        await appearance(option(article(a,fixture.approval.title),2).getByText('Selected option',{exact:true}),'Chosen option persisted');
        assert.equal(await option(article(a,fixture.approval.title),1).locator('.ss-creative-selected').count(),0,'Unchosen option is never marked approved');
        await a.goto(portal,{waitUntil:'domcontentloaded'});
        await appearance(article(a,fixture.approval.title).getByText(/Status: Customer selected; final review \/ admin approval pending\./),'Status survives fresh portal navigation');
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

        // Legacy single artwork remains viewable for migration but cannot be newly approved.
        const legacy=article(a,fixture.legacy.title);
        await appearance(legacy.getByText(/Legacy record: request three new options before approval/),'Legacy record disclosure');
        assert.equal(await legacy.getByRole('button',{name:'Approve selected option',exact:true}).count(),0,'Legacy record lacks an exact approval action');
        // A motion storyboard is a direction choice only, never authorization of unreviewed final media.
        const motion=article(a,fixture.motion.title);
        await appearance(option(motion,3).getByText('Animation storyboard',{exact:true}),'Animation storyboard format label');
        await appearance(option(motion,3).getByText(/Storyboard only, not playable/),'Animation storyboard disclaimer');
        await motion.locator('input[name="variant"][value="3"]').check();
        await motion.locator('input[name="confirm"]').check();
        await Promise.all([
            a.waitForURL(url=>url.searchParams.has('ss_artwork_receipt'),{timeout:20000}),
            motion.getByRole('button',{name:'Approve selected option',exact:true}).click()
        ]);
        await appearance(motion.getByText(/Status: Customer selected; final review \/ admin approval pending\./),'Direction choice is recorded, final review pending');
        await appearance(motion.getByRole('group',{name:'Separate final video / animation review'}),'Independent final-file review required');
        await appearance(motion.getByText(/portal only shows storyboard stills/i),'No playable file review claim');
        assert.equal(await motion.locator('input[name="full_confirm"]').isChecked(),false,'Final-file authorization never prechecked');
        assert.equal(await motion.locator('input[name="full_sha256"]').inputValue(),'','No final-file hash confirmation prefilled');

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
        assert.equal(await admin.getByRole('button',{name:'Approve selected option',exact:true}).count(),0,'Preview has no customer approve action');
        assert.equal(await admin.getByRole('button',{name:'Request changes / withdraw approval',exact:true}).count(),0,'Preview has no customer revision action');
        assert.equal(await admin.getByText(fixture.approval.title,{exact:true}).count(),0,'Preview contains no fictional customer artwork');
        // Explicit admin route proves both decisions were persisted in WordPress, not client-side.
        await admin.goto(adminRecord(fixture.approval.id),{waitUntil:'domcontentloaded'});
        await appearance(admin.getByText(/Status: Customer selected; final review \/ admin approval pending; version 2\./),'Admin sees recorded customer authorization');
        await appearance(admin.getByRole('button',{name:'Record approval',exact:true}),'Admin still must record separate approval');
        await appearance(admin.getByText(/Selected option 2, authorization fingerprint:/),'Administrator sees exact selected variant');
        assert.ok((await admin.locator('.wrap').innerText()).includes(fixture.approval.options[1].fingerprint),'Selected carousel authorization fingerprint persisted');
        await appearance(admin.locator('input[name="format_review"]'),'Separate production format and intended placement check');
        await appearance(admin.getByRole('link',{name:'Official platform publishing guidance',exact:true}),'Adapter links to official format guidance without claiming verification');
        await admin.goto(adminRecord(fixture.motion.id),{waitUntil:'domcontentloaded'});
        await appearance(admin.getByText(/Hold: exact selected variant or final motion-file approval is incomplete/),'Motion direction only cannot become publish-ready');
        assert.equal(await admin.getByRole('button',{name:'Schedule internal publication',exact:true}).count(),0,'Motion storyboard not scheduled before actual file and admin review');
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
        const uploadVariants=[
            {format:'image',title:'First image option',caption:newArtworkCaption,images:[0]},
            {format:'carousel',title:'Ordered carousel option',caption:'Fictional alternative carousel caption.',images:[1,2]},
            {format:'video',title:'Video direction option',caption:'Fictional alternative storyboard caption.',images:[2]},
        ];
        for(let n=1;n<=3;n++){
            const v=uploadVariants[n-1],prefix='variant_'+n+'_';
            await draftForm.locator('select[name="'+prefix+'format"]').selectOption(v.format);
            await draftForm.locator('input[name="'+prefix+'title"]').fill(v.title);
            await draftForm.locator('textarea[name="'+prefix+'caption"]').fill(v.caption);
            for(let i=0;i<v.images.length;i++){
                const buffer=Buffer.from(fixture.png_variants_base64[v.images[i]],'base64');
                await draftForm.locator('input[name="'+prefix+'preview_'+(i+1)+'"]').setInputFiles({name:'fictional-artwork-'+n+'-'+(i+1)+'.png',mimeType:'image/png',buffer});
            }
        }
        const motionPrefix='variant_3_';
        await draftForm.locator('input[name="'+motionPrefix+'production_sha256"]').fill(fixture.motion.motion_hash);
        await draftForm.locator('input[name="'+motionPrefix+'width"]').fill('1080');
        await draftForm.locator('input[name="'+motionPrefix+'height"]').fill('1920');
        await draftForm.locator('input[name="'+motionPrefix+'duration_seconds"]').fill('12');
        await draftForm.locator('textarea[name="'+motionPrefix+'production_notes"]').fill('Synthetic storyboard reference; no final media reviewed.');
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
        assert.equal(await uploadedArtwork.locator('.ss-creative-option').count(),3,'Actual multipart record contains three ready options');
        assert.equal(await option(uploadedArtwork,1).getByRole('img',{name:'Current artwork preview'}).getAttribute('src'),'data:image/png;base64,'+fixture.png_base64,'Customer sees exact uploaded image');
        assert.deepEqual(await option(uploadedArtwork,2).locator('figcaption').allTextContents(),['Slide 1','Slide 2'],'Actual multipart carousel stored in order');
        assert.equal(await uploadedArtwork.locator('input[name="id"]').getAttribute('value'),String(artworkId),'Customer controls are for the new persistent ID');
        await appearance(uploadedArtwork.getByRole('button',{name:'Approve selected option',exact:true}),'Customer can explicitly decide on new artwork');
        assert.equal(await uploadedArtwork.evaluate(el=>getComputedStyle(el).borderLeftWidth),'4px','Artwork card stylesheet is loaded in authenticated app');
        assert.equal(await uploadedArtwork.getByRole('button',{name:'Approve selected option',exact:true}).evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(8, 101, 61)','Approve action visually distinct');
        await b.goto(portal,{waitUntil:'domcontentloaded'});
        await appearance(article(b,fixture.beta_record.title),'Second customer still sees own monthly artwork');
        assert.equal(await article(b,newArtworkTitle).count(),0,'New uploaded artwork is also isolated from second customer');

        // Deliver a genuine rendered screenshot of the mapped fictional customer content panel.
        fs.mkdirSync(process.env.SS_SCREENSHOT_DIR,{recursive:true});
        await a.setViewportSize({width:1440,height:900});
        await a.reload({waitUntil:'domcontentloaded'});
        await appearance(uploadedArtwork,'Desktop comparison re-rendered');
        assert.equal(await uploadedArtwork.locator('.ss-creatives').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length),3,'Desktop creative comparison uses three columns');
        await section(a).screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-monthly-artwork.png'),animations:'disabled'});
        await uploadedArtwork.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-creative-options.png'),animations:'disabled'});
        await a.setViewportSize({width:390,height:844});
        await a.reload({waitUntil:'domcontentloaded'});
        await appearance(uploadedArtwork,'Mobile comparison re-rendered');
        assert.equal(await uploadedArtwork.locator('.ss-creatives').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length),1,'Mobile creative comparison is one column');
        assert.equal(await uploadedArtwork.evaluate(el=>el.scrollWidth<=el.clientWidth+1),true,'Mobile creative card has no horizontal overflow');
        await uploadedArtwork.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-creative-options-mobile.png'),animations:'disabled'});

        // Native mapped brand preferences and private logo; no provider or public attachment.
        const brand=a.locator('#ss-portal-brand .ss-brand-profile');
        const brandForm=brand.locator('form');
        await appearance(brand.getByText('Brand review: missing. Revision 0.',{exact:true}),'New customer brand profile is not configured');
        await brandForm.locator('input[name="primary"]').fill('#bb2255');
        await brandForm.locator('input[name="secondary"]').fill('#334455');
        await brandForm.locator('input[name="accent"]').fill('#55aa77');
        await brandForm.locator('textarea[name="font"]').fill('Fictional Brand Sans');
        await brandForm.locator('textarea[name="tone"]').fill('Fictional friendly tone');
        await brandForm.locator('textarea[name="creative"]').fill('Fictional private customer preference');
        await brandForm.locator('input[name="brand_logo"]').setInputFiles({name:'fictional-logo.png',mimeType:'image/png',buffer:png});
        await Promise.all([
            a.waitForURL(url=>url.searchParams.get('ss_brand_saved')==='1',{timeout:20000}),
            brandForm.getByRole('button',{name:'Save brand preferences',exact:true}).click()
        ]);
        await appearance(brand.getByText('Brand review: pending. Revision 1.',{exact:true}),'Brand is saved but not yet approved');
        assert.equal(await brand.getByRole('img',{name:'Saved customer logo'}).getAttribute('src'),'data:image/png;base64,'+fixture.png_base64,'Saved logo remains private inline byte-exact raster');
        await appearance(brand.getByText('Primary: #bb2255',{exact:true}),'Customer saved palette shown in own workspace');
        await b.goto(portal,{waitUntil:'domcontentloaded'});
        assert.equal(await b.locator('#ss-portal-brand').getByRole('img',{name:'Saved customer logo'}).count(),0,'Second mapped customer sees no first logo');
        await appearance(b.locator('#ss-portal-brand').getByText('Brand review: missing. Revision 0.',{exact:true}),'Second mapped customer sees own brand state');
        await admin.goto(origin+'/wp-admin/admin.php?page=ss-customer-brand&business='+fixture.alpha_business,{waitUntil:'domcontentloaded'});
        await appearance(admin.getByText('Brand review: pending.',{exact:true}),'Administrator reviews exact customer brand separately');
        await admin.locator('input[name="confirm"]').check();
        await admin.getByRole('button',{name:'Approve exact brand revision',exact:true}).click();
        await appearance(admin.getByText('Brand review: approved.',{exact:true}),'Separate administrator approval persisted');
        await a.goto(portal,{waitUntil:'domcontentloaded'});
        await appearance(brand.getByText('Brand review: approved. Revision 1.',{exact:true}),'Customer sees approved active revision');
        await brand.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'customer-brand-preferences.png'),animations:'disabled'});
        await brandForm.locator('textarea[name="tone"]').fill('Changed fictional tone');
        await brandForm.getByRole('button',{name:'Save brand preferences',exact:true}).click();
        await appearance(brand.getByText('Brand review: pending. Revision 2.',{exact:true}),'Customer changes require fresh administrator review');
        const guest = await guestContext.newPage();
        await guest.goto(portal,{waitUntil:'domcontentloaded'});
        assert.equal(await section(guest).count(),0,'Guest sees no artwork');
        assert.equal(await guest.locator('#ss-portal-brand').count(),0,'Guest sees no private brand profile');
        assert.equal(await guest.getByText(fixture.approval.title,{exact:true}).count(),0,'Guest cannot read customer artwork');
        assert.equal(await guest.getByText(newArtworkTitle,{exact:true}).count(),0,'Guest cannot read new uploaded artwork');
        console.log('Verified browser workflow: actual native admin multipart three-option upload and review, own private artwork and caption, keyboard-accessible selection, exact customer approval and revision, ordered carousel and storyboard review gating, persistent server receipt/status/feedback, second-account isolation, neutral admin preview, separate admin approval, guest denial and fictional customer monthly screenshot. No provider traffic or publication.');
    } finally {
        await Promise.all([alphaContext.close(),betaContext.close(),adminContext.close(),guestContext.close()]);
        await browser.close();
    }
})().catch(error=>{console.error(error);process.exit(1);});

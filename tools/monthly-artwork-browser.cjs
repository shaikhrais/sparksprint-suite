'use strict';
// Real browser acceptance, hard-bound to the isolated CI server. Never connect to external platforms.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const origin = 'http://127.0.0.1:8088';
if (process.env.GITHUB_ACTIONS !== 'true' || process.env.SS_SCREENSHOT_CONTEXT !== 'disposable' ||
    typeof process.env.SS_SCREENSHOT_PASSWORD !== 'string' || process.env.SS_SCREENSHOT_PASSWORD.length < 20 ||
    !process.env.SS_ARTWORK_FIXTURES || !process.env.SS_PLAYWRIGHT_MODULE) {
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
        assert.equal((await b.goto(adminRecord(fixture.approval.id),{waitUntil:'domcontentloaded'})).status(),200);
        assert.match(b.url(),/\?ss_portal=1/,'Dedicated customer cannot reach administrative record');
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

        const guest = await guestContext.newPage();
        await guest.goto(portal,{waitUntil:'domcontentloaded'});
        assert.equal(await section(guest).count(),0,'Guest sees no artwork');
        assert.equal(await guest.getByText(fixture.approval.title,{exact:true}).count(),0,'Guest cannot read customer artwork');
        console.log('Verified browser workflow: own private artwork and caption, explicit customer approval and revision, persistent server receipt/status/feedback, second-account isolation, neutral admin preview, separate admin approval, guest denial. No provider traffic or publication.');
    } finally {
        await Promise.all([alphaContext.close(),betaContext.close(),adminContext.close(),guestContext.close()]);
        await browser.close();
    }
})().catch(error=>{console.error(error);process.exit(1);});

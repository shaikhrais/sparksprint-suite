'use strict';
// Browser-level acceptance of actual form submits on disposable synthetic WordPress.
// Runs after dashboard-screenshots.cjs using the same fixture account/server.
const assert = require('assert/strict');
const { chromium } = require(process.env.SS_PLAYWRIGHT_MODULE);
const origin = 'http://127.0.0.1:8088';
if (process.env.GITHUB_ACTIONS !== 'true' || process.env.SS_SCREENSHOT_CONTEXT !== 'disposable' || !process.env.SS_SCREENSHOT_PASSWORD) {
    throw Error('Disposable synthetic CI only');
}
(async () => {
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ viewport: {width: 390,height: 844}, reducedMotion:'reduce' });
    try {
        await context.route('**/*', async route => {
            if (new URL(route.request().url()).origin !== origin) return route.abort();
            return route.continue();
        });
        const page = await context.newPage();
        await page.goto(origin+'/?ss_portal=1', {waitUntil:'domcontentloaded'});
        await page.locator('#ss-portal-user-login').fill('ss-demo-customer');
        await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
        await page.locator('#ss-portal-submit').click();
        await page.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});
        assert.match(await page.locator('.ss-app-title').innerText(),/Customer/);
        await page.locator('.ss-portal__workspace-layout[data-ss-feedback-ready="1"]').waitFor({state:'attached',timeout:10000});
        const support = page.locator('#ssrd-support');
        const form = support.locator('form').filter({has:page.locator('input[name="action"][value="ssrd_submit_request"]')});
        const button = form.getByRole('button',{name:'Submit internal request'});
        assert.equal(await form.count(),1);
        // No toast just by loading the workspace or manually loading its old inline result URL.
        assert.equal(await page.locator('.ss-portal__toast').count(),0);
        await page.goto(origin+'/?ss_portal=1&ssrd_request=saved#ssrd-support',{waitUntil:'domcontentloaded'});
        await page.locator('.ss-portal__workspace-layout[data-ss-feedback-ready="1"]').waitFor({state:'attached',timeout:10000});
        // This WordPress form has a named hidden action field. Its native
        // .action property is shadowed, so literal action attr must be read.
        assert.equal(await form.evaluate(node=>node.action instanceof HTMLInputElement),true);
        assert.match(await form.getAttribute('action'),/\/wp-admin\/admin-post\.php$/);
        assert.equal(await page.locator('.ss-portal__toast').count(),0);
        // Native invalid (blank required fields) is not treated as saving.
        await button.click({noWaitAfter:true});
        assert.equal(await form.getAttribute('aria-busy'),null);
        assert.equal(await page.locator('.ss-portal__toast').count(),0);
        // Browser-valid whitespace is rejected by server-side field validation.
        await form.locator('#ssrd-subject').fill('   ');
        await form.locator('#ssrd-details').fill('Synthetic feedback test, no customer data.');
        const rejected = page.waitForRequest(req=>req.method()==='POST' && new URL(req.url()).pathname.endsWith('/wp-admin/admin-post.php'));
        await button.click();
        assert.equal(new URLSearchParams((await rejected).postData()).get('ss_portal_feedback'),'1');
        const errorToast = page.locator('.ss-portal__toast--error');
        await errorToast.getByText('Please select a request category and complete both text fields.').waitFor();
        assert.equal(await errorToast.locator('[role=alert]').count(),1);
        assert.equal(await page.locator('.ss-portal__toast--success').count(),0);
        await errorToast.getByRole('button',{name:'Dismiss message'}).click();
        assert.equal(await page.locator('.ss-portal__toast').count(),0);
        const subject='DEMO feedback acceptance record';
        await form.locator('#ssrd-subject').fill(subject);
        await form.locator('#ssrd-details').fill('Synthetic record for browser test only.');
        // Pause the actual server submission until we have checked saving and duplicate-click UI.
        let release; const allowRequest = new Promise(resolve => { release=resolve; });
        let requests=0;
        let seen; const requestPaused=new Promise(resolve=>{seen=resolve;});
        await page.route('**/wp-admin/admin-post.php', async route=>{
            if (route.request().method()!=='POST') return route.continue();
            requests++; seen();
            await allowRequest;
            return route.continue();
        });
        const accepted = page.waitForRequest(req=>req.method()==='POST' && new URL(req.url()).pathname.endsWith('/wp-admin/admin-post.php'));
        try {
            // A native submit starts the original request; inspect the DOM in
            // the same execution before navigation can replace the old page.
            const state = await form.evaluate(node=>{
                node.requestSubmit(node.querySelector('button[type=submit]'));
                const busy=node.getAttribute('aria-busy');
                const saving=node.querySelector('.ss-portal__saving')?.textContent;
                const toast=!!document.querySelector('.ss-portal__toast--success');
                const duplicateAllowed=node.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
                return {busy,saving,toast,duplicateAllowed};
            });
            assert.equal(state.busy,'true');
            assert.equal(state.saving,'Saving…');
            assert.equal(state.toast,false);
            assert.equal(state.duplicateAllowed,false);
            assert.equal(new URLSearchParams((await accepted).postData()).get('ss_portal_feedback'),'1');
            await requestPaused;
            assert.equal(requests,1);
        } finally { release(); }
        const toast = page.locator('.ss-portal__toast--success');
        await toast.getByText('Request saved for the SparkSprint team. No message has been sent.').waitFor({timeout:20000});
        assert.equal(await toast.locator('[role=status]').count(),1);
        assert.equal(await toast.evaluate(node=>getComputedStyle(node).animationName),'none','Reduced-motion setting disables toast entrance');
        assert.equal(await support.getByRole('row').filter({hasText:subject}).count(),1,'Actual server record appears once');
        assert.equal(new URL(page.url()).searchParams.has('ss_portal_feedback'),false,'One-time receipt removed from history');
        await page.reload({waitUntil:'domcontentloaded'});
        assert.equal(await page.locator('.ss-portal__toast').count(),0,'Refresh never replays success toast');
        assert.equal(await support.getByRole('row').filter({hasText:subject}).count(),1,'Saved record persists after reload');
        console.log('Verified actual WordPress customer submit: native validation, server rejection, loading, duplicate guard, saved record, accessible reduced-motion toast and one-time receipt.');
    } finally { await context.close(); await browser.close(); }
})().catch(err=>{console.error(err);process.exit(1)});

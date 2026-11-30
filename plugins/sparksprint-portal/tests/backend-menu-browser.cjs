'use strict';
// Read-only real wp-admin navigation checks on disposable fixture accounts; never production.
const assert = require('assert/strict');
const path = require('path');
const origin = 'http://127.0.0.1:8088';
if (!process.env.SS_SCREENSHOT_CONTEXT) { console.log('Backend menu browser check reserved for disposable WordPress job'); process.exit(0); }
if (process.env.GITHUB_ACTIONS !== 'true' || process.env.SS_SCREENSHOT_CONTEXT !== 'disposable' || !process.env.SS_SCREENSHOT_PASSWORD || !process.env.SS_SCREENSHOT_DIR)
    throw Error('Disposable synthetic CI only');
const { chromium } = require(process.env.SS_PLAYWRIGHT_MODULE);
const root = '/wp-admin/admin.php?page=sparksprint-backend';
async function login(browser, key, route, viewport) {
    const context = await browser.newContext({viewport});
    await context.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
    const page = await context.newPage();
    await page.goto(origin + '/?ss_portal=' + route,{waitUntil:'domcontentloaded'});
    await page.locator('#ss-portal-user-login').fill('ss-demo-' + key);
    await page.locator('#ss-portal-user-pass').fill(process.env.SS_SCREENSHOT_PASSWORD);
    await page.locator('#ss-portal-submit').click();
    await page.locator('.ss-app-title').waitFor({state:'visible',timeout:20000});
    return {context, page};
}
async function topSlugs(page) {
    return page.locator('#adminmenu > li > a[href]').evaluateAll(nodes => nodes.map(a => {
        const u = new URL(a.href); return u.searchParams.has('page') ? u.searchParams.get('page') : u.pathname.split('/').pop() + u.search;
    }));
}
(async()=>{
    const browser = await chromium.launch({headless:true});
    try {
        const admin = await login(browser,'administrator','admin',{width:1440,height:1000});
        try {
            const p=admin.page;
            let r=await p.goto(origin+root,{waitUntil:'domcontentloaded'});
            assert(r && r.ok(),'root directory HTTP status');
            await p.locator('#ss-backend-directory').waitFor({state:'visible'});
            const menus=await topSlugs(p);
            assert(menus.includes('sparksprint-backend'),'central top menu');
            for (const slug of ['sparksprint-leads','sparksprint-proposals','sparksprint-sales','sparksprint-reporting','sparksprint-content','sparksprint-commerce'])
                assert(!menus.includes(slug),'duplicate first-party top-level menu '+slug);
            assert(menus.includes('tools.php') && menus.includes('options-general.php') && menus.includes('index.php'),'native WordPress recovery paths retained');
            const groupTitles=await p.locator('#ss-backend-directory .ss-backend-group h2').allTextContents();
            assert(groupTitles.length===7,'all seven group sections populated');
            const links=await p.locator('#ss-backend-directory .ss-backend-group a').evaluateAll(nodes=>nodes.map(a=>({label:a.textContent,href:a.href})));
            assert(links.length>=40,'expected grouped registered native modules');
            const urls=links.map(l=>new URL(l.href).pathname + new URL(l.href).search);
            for(const route of ['/wp-admin/admin.php?page=sparksprint-leads','/wp-admin/admin.php?page=sparksprint-proposal-review','/wp-admin/tools.php?page=sparksprint-website-manager','/wp-admin/options-general.php?page=sparksprint-seo','/wp-admin/edit.php?post_type=ss_customer_business','/wp-admin/edit.php?post_type=ss_customer_business&page=ss-customer-onboarding','/wp-admin/edit.php?post_type=ss_delivery_task'])
                assert(urls.includes(route),'canonical directory link missing: '+route);
            await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-menu-desktop.png'),fullPage:true,animations:'disabled'});
            const first = p.locator('#adminmenu a[href]').filter({hasText:'Growth & sales'}).first();
            assert(await first.count()===1,'native submenu entry exists');
            // Actual group route uses the normal WP menu, not an embedded app or iframe.
            await p.goto(origin+root+'-sales',{waitUntil:'domcontentloaded'});
            assert.deepEqual(await p.locator('#ss-backend-directory .ss-backend-group h2').allTextContents(),['Growth & sales']);
            assert.equal(await p.locator('#ss-backend-directory iframe').count(),0);
            // Every non-create link is opened as a direct native GET. Native post-new.php can create an auto-draft, so verify its registered URL without opening it.
            let opened=0;
            const tab=await admin.context.newPage();
            try {
                for(const item of links) {
                    const u=new URL(item.href);
                    assert.equal(u.origin,origin);
                    assert(u.pathname.startsWith('/wp-admin/'));
                    assert(!u.searchParams.has('action') && !u.searchParams.has('_wpnonce'));
                    if (u.pathname.endsWith('/post-new.php')) continue;
                    const response=await tab.goto(item.href,{waitUntil:'domcontentloaded',timeout:30000});
                    assert(response && response.ok(),'canonical route failed '+item.label);
                    assert(new URL(tab.url()).pathname.startsWith('/wp-admin/'),'route unexpectedly redirected '+item.label);
                    const body=await tab.locator('#wpbody-content').innerText();
                    opened++;
                    assert(body.trim().length>10 && !/critical error on this website|Sorry, you are not allowed to access this page|Fatal error:/i.test(body),'invalid native page '+item.label);
                }
            } finally { await tab.close(); }
            await p.setViewportSize({width:390,height:844});
            await p.goto(origin+root,{waitUntil:'domcontentloaded'});
            await p.locator('#ss-backend-directory').waitFor();
            await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-menu-mobile.png'),fullPage:true,animations:'disabled'});
            console.log('Backend admin menu: seven native groups and '+links.length+' authorized canonical destinations listed; '+opened+' non-create destinations opened, duplicate menu presentation only.');
        } finally { await admin.context.close(); }
        const staff=await login(browser,'manager','1',{width:1440,height:1000});
        try {
            const p=staff.page;
            let r=await p.goto(origin+'/wp-admin/admin.php?page=sparksprint-sales',{waitUntil:'domcontentloaded'});
            assert(r && r.ok(),'existing sales staff path remains accessible');
            if(new URL(p.url()).pathname.startsWith('/wp-admin/')){
                const menus=await topSlugs(p);
                assert(menus.includes('sparksprint-sales')&&!menus.includes('sparksprint-backend'),'staff menu preserved and no owner directory');
            } else {
                assert.equal(new URL(p.url()).searchParams.get('ss_portal'),'1','legitimate portal restriction preserved');
            }
            r=await p.goto(origin+root,{waitUntil:'domcontentloaded'});
            assert.equal(await p.locator('#ss-backend-directory').count(),0,'staff direct owner directory access denied');
            assert(r&&(r.status()===403||new URL(p.url()).searchParams.get('ss_portal')==='1'),'expected native denial or existing portal restriction');
            console.log('Backend admin menu: staff canonical role path preserved; direct owner directory denied.');
        } finally { await staff.context.close(); }
    } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exit(1);});

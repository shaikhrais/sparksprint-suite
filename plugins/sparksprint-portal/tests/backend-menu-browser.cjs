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
async function assertCleanAdmin(page, label, expectedTitle=null) {
    const title=(await page.title()).trim();
    // Core appends the site name after “‹”; a missing original page title can otherwise
    // look nonempty despite triggering the PHP 8.x strip_tags(null) deprecation.
    assert(title.length>0 && title.split('‹')[0].trim().length>0,'missing canonical admin page title '+label+': '+title);
    if(expectedTitle) assert(title.startsWith(expectedTitle),'wrong original registered title '+label+': '+title);
    const doc=await page.locator('html').innerText();
    assert(!/strip_tags\(\):\s*Passing null/i.test(doc),'WordPress title deprecation on '+label);
    assert(!/(?:Deprecated|Warning|Notice|Fatal error|Parse error)\s*:\s*[\s\S]{0,320}?(?:\.php\s+on\s+line\s+\d+|\/wp-admin\/admin-header\.php)/i.test(doc),'visible PHP debug warning on '+label);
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
            await assertCleanAdmin(p,'consolidated directory');
            await p.locator('#wpbody-content.ss-tabler-scope').waitFor();
            assert.equal(await p.locator('#ss-tabler-core-css').count(),1,'actual shared Tabler CSS');
            assert.equal(await p.locator('body.ss-backend-ui').count(),1,'registered directory body marker');
            assert.equal(await p.locator('#sparksprint-backend-ui-css').count(),1,'scoped local stylesheet loaded');
            assert.equal(await p.locator('#sparksprint-ui-tokens-css').count(),1,'shared original design tokens loaded');
            const colors=await p.locator('#wpbody-content').evaluate(node=>({
                navy:getComputedStyle(node).getPropertyValue('--ssb-navy').trim(),
                accent:getComputedStyle(node).getPropertyValue('--ssb-accent').trim(),
                grid:getComputedStyle(node.querySelector('.ss-backend-grid')).display
            }));
            assert.deepEqual(colors,{navy:'#172336',accent:'#4632da',grid:'grid'},'original navy/light directory components applied');
            assert.equal(await p.locator('.ss-backend-nav a[aria-current="page"]').textContent(),'All modules');
            const toolbar=p.locator('#ss-backend-directory .ss-backend-toolbar');
            assert.equal(await toolbar.getByRole('heading',{level:1,name:'Administration',exact:true}).count(),1,'one compact page title');
            assert.equal(await p.locator('#ss-backend-directory h1').count(),1,'no repeated directory title');
            assert.equal(await toolbar.getByRole('link',{name:'Agency dashboard',exact:true}).count(),1,'original dashboard entry retained');
            assert.equal(await toolbar.evaluate(node=>getComputedStyle(node).backgroundColor),'rgb(255, 255, 255)','light toolbar instead of oversized dark hero');
            assert.equal(await p.locator('#ss-backend-directory .ss-backend-eyebrow,#ss-backend-directory .ss-backend-help').count(),0,'redundant visual title and footer removed');
            assert.equal(await p.getByText('Open the original module pages from one directory.',{exact:false}).count(),0,'redundant directory prose absent');

            const firstDirectoryLink=p.locator('.ss-backend-group a[data-ss-native]').first();
            await p.keyboard.press('Tab');
            await firstDirectoryLink.focus();
            assert.equal(await firstDirectoryLink.evaluate(node=>document.activeElement===node),true,'directory links are actual keyboard-focusable anchors');

            const sidebar=p.locator('#ss-erp-admin-sidebar');
            await sidebar.waitFor({state:'visible'});
            assert.equal(await sidebar.locator('[data-ss-erp-group]').count(),7,'seven Tabler sidebar groups');
            assert(!(await p.locator('#adminmenumain').isVisible()),'native sidebar visually replaced');
            assert(await sidebar.getByRole('link',{name:'Native WordPress / recovery'}).isVisible(),'native recovery accessible');
            const toggle=p.locator('#ss-erp-admin-header [data-ss-erp-toggle]');
            await toggle.click();assert(!(await sidebar.isVisible()),'desktop sidebar collapsed');
            await toggle.click();assert(await sidebar.isVisible(),'desktop sidebar expanded');
            await sidebar.locator('#ss-erp-search').fill('contracts');
            assert(await sidebar.getByRole('link',{name:'Contracts and offers'}).isVisible(),'search opens applicable nested module');
            assert(!(await sidebar.getByRole('link',{name:'Lead management',exact:true}).isVisible()),'search filters unrelated branches');
            await sidebar.locator('#ss-erp-search').fill('');
            await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-shell-desktop.png'),fullPage:false,animations:'disabled'});
            const menus=await topSlugs(p);
            assert(menus.includes('sparksprint-backend'),'central top menu');
            for (const slug of ['sparksprint-leads','sparksprint-proposals','sparksprint-sales','sparksprint-reporting','sparksprint-content','sparksprint-commerce','ss-mail'])
                assert(!menus.includes(slug),'duplicate first-party top-level menu '+slug);
            assert(menus.includes('tools.php') && menus.includes('options-general.php') && menus.includes('index.php'),'native WordPress recovery paths retained');
            const groupTitles=await p.locator('#ss-backend-directory .ss-backend-group h2').allTextContents();
            assert(groupTitles.length===7,'all seven group sections populated');
            const links=await p.locator('#ss-backend-directory .ss-backend-group a[data-ss-native]').evaluateAll(nodes=>nodes.map(a=>({label:a.textContent,href:a.href})));
            assert(links.length>=40,'expected grouped registered native modules');
            const urls=links.map(l=>new URL(l.href).pathname + new URL(l.href).search);
            const shellRoutes=await sidebar.locator('[data-ss-erp-route]').evaluateAll(nodes=>nodes.map(a=>a.href));
            for(const item of links)assert(shellRoutes.includes(item.href),'canonical route absent from ERP sidebar '+item.label);
            for(const route of ['/wp-admin/admin.php?page=sparksprint-leads','/wp-admin/admin.php?page=sparksprint-proposal-review','/wp-admin/admin.php?page=sparksprint-contracts','/wp-admin/admin.php?page=ss-mailboxes','/wp-admin/admin.php?page=ss-mail-tasks','/wp-admin/tools.php?page=sparksprint-website-manager','/wp-admin/options-general.php?page=sparksprint-seo','/wp-admin/edit.php?post_type=ss_customer_business','/wp-admin/edit.php?post_type=ss_customer_business&page=ss-customer-onboarding','/wp-admin/edit.php?post_type=ss_delivery_task'])
                assert(urls.includes(route),'canonical directory link missing: '+route);
            await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-menu-desktop.png'),fullPage:true,animations:'disabled'});
            const first = p.locator('#adminmenu a[href]').filter({hasText:'Growth & sales'}).first();
            assert(await first.count()===1 && !(await first.isVisible()),'legacy group route retained but redundant ERP submenu hidden');
            // Actual group route uses the normal WP menu, not an embedded app or iframe.
            await p.goto(origin+root+'-sales',{waitUntil:'domcontentloaded'});
            assert.deepEqual(await p.locator('#ss-backend-directory .ss-backend-group h2').allTextContents(),['Growth & sales']);
            assert.equal(await p.locator('#ss-backend-directory iframe').count(),0);
            // Capture the actual seven category views in disposable WordPress, then every registered module.
            for(const key of ['sales','clients','finance','marketing','communications','website','reports']){
                const groupURL=origin+root+'-'+key;
                const result=await p.goto(groupURL,{waitUntil:'domcontentloaded'});
                assert(result&&result.ok(),'category screen '+key);
                await p.locator('#ss-backend-directory').waitFor();
                await assertCleanAdmin(p,'directory group '+key);
                await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-group-'+key+'.png'),fullPage:false,animations:'disabled'});
            }
            // In the disposable fixture only, open blank native create forms as well; no form submits or production records.
            let opened=0;
            const tab=await admin.context.newPage();
            try {
                for(const item of links) {
                    const u=new URL(item.href);
                    assert.equal(u.origin,origin);
                    assert(u.pathname.startsWith('/wp-admin/'));
                    assert(!u.searchParams.has('action') && !u.searchParams.has('_wpnonce'));

                    const response=await tab.goto(item.href,{waitUntil:'domcontentloaded',timeout:30000});
                    assert(response && response.ok(),'canonical route failed '+item.label);
                    assert(new URL(tab.url()).pathname.startsWith('/wp-admin/'),'route unexpectedly redirected '+item.label);
                    const body=await tab.locator('#wpbody-content').innerText();
                    await assertCleanAdmin(tab,item.label,u.searchParams.get('page')==='sparksprint-leads'?'SparkSprint Leads':null);
                    assert.equal(await tab.locator('body.ss-backend-ui').count(),1,'registered native module scope missing '+item.label);
                    assert.equal(await tab.locator('#sparksprint-backend-ui-css').count(),1,'native module styles missing '+item.label);
                    await tab.locator('#ss-erp-admin-sidebar').waitFor({state:'visible'});
                    await tab.locator('#wpbody-content.ss-tabler-scope').waitFor();
                    const audit=await tab.locator('#wpbody-content .wrap').first().evaluate(scope=>{
                        const controls=scope.querySelectorAll('input:not([type]),input[type=text],input[type=search],input[type=email],input[type=url],input[type=tel],input[type=number],input[type=password],input[type=date],input[type=time],input[type=datetime-local],input[type=month],input[type=week],textarea,select');
                        const fields=[...controls].filter(c=>!c.closest('.wp-editor-wrap,.block-editor,.mce-container,.quicktags-toolbar,[contenteditable=true],.select2-container')&&!c.matches('.select2-hidden-accessible'));
                        return {total:fields.length,legacy:fields.filter(c=>!c.classList.contains('ss-tabler-field')).map(c=>c.name||c.id||c.tagName)};
                    });
                    assert.equal(audit.legacy.length,0,'legacy fields on '+item.label+': '+audit.legacy.join(', '));
                    console.log('Tabler admin: '+item.label+' '+audit.total+' supported fields normalized');
                    if(u.searchParams.get('page')==='sparksprint-contracts'){
                        const draft=tab.locator('form').filter({has:tab.locator('input[name=operation][value=create]')});
                        const title=draft.locator('input[name=title]');
                        assert(await title.evaluate(el=>el.classList.contains('form-control')&&el.classList.contains('ss-tabler-field')),'contract title uses Tabler control');
                        const bounds=await draft.locator('.ss-inner-field').evaluateAll(els=>els.map(el=>({w:el.offsetWidth,y:el.offsetTop})));
                        assert.equal(bounds.length,4,'four contract draft fields');
                        assert(bounds[2].w>bounds[0].w&&bounds[3].w===bounds[2].w,'contract title and body full width');
                        await tab.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-contract-form-desktop.png'),fullPage:true,animations:'disabled'});
                    }

                    assert.equal(await tab.locator('#ss-erp-admin-sidebar [aria-current=page]').count(),1,'active sidebar route '+item.label);
                    if(u.searchParams.get('page')==='sparksprint-leads'){
                        const form=tab.locator('form').filter({has:tab.locator('input[name=action][value=sparksprint_lead_create]')});
                        assert.equal(await form.count(),1,'original native lead form preserved');
                        await form.locator('.ss-inner-field').first().waitFor();
                        assert.equal(await form.locator('.ss-inner-field').count(),8,'all lead fields aligned');
                        const geometry=await form.locator('.ss-inner-field').evaluateAll(fields=>fields.slice(0,2).map(el=>({x:el.offsetLeft,y:el.offsetTop,width:el.offsetWidth})));
                        assert(geometry[0].x<geometry[1].x&&Math.abs(geometry[0].y-geometry[1].y)<3,'desktop lead fields align in two columns');
                        assert(Math.abs(geometry[0].width-geometry[1].width)<3,'equal field widths');

                        assert(await form.getByRole('button',{name:'Add lead',exact:true}).isVisible(),'native lead submit action visible');
                        assert(await tab.getByText('Permission is unknown until separately verified',{exact:false}).isVisible(),'essential permission guidance remains visible');
                        await tab.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-module-leads-desktop.png'),fullPage:true,animations:'disabled'});
                    }
                    if(u.pathname.endsWith('/edit.php') && u.searchParams.get('post_type')==='ss_customer_business' && !u.searchParams.has('page'))
                        await tab.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-cpt-customers-desktop.png'),fullPage:true,animations:'disabled'});

                    opened++;
                    assert(body.trim().length>10 && !/critical error on this website|Sorry, you are not allowed to access this page|Fatal error:/i.test(body),'invalid native page '+item.label);
                    const name=String(opened).padStart(2,'0')+'-'+item.label.toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');
                    await tab.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'business-page-'+name+'.png'),fullPage:false,animations:'disabled'});
                }
            } finally { await tab.close(); }
            // Unrelated ordinary WordPress pages must not acquire either stylesheet or body marker.
            for(const native of ['/wp-admin/index.php','/wp-admin/edit.php','/wp-admin/edit.php?post_type=page','/wp-admin/users.php','/wp-admin/options-general.php','/wp-admin/plugins.php']){
                const core=await p.goto(origin+native,{waitUntil:'domcontentloaded'});
                assert(core&&core.ok(),'native core recovery page '+native);
                assert.equal(await p.locator('body.ss-backend-ui').count(),0,'core page body marker must remain absent '+native);
                assert.equal(await p.locator('#sparksprint-backend-ui-css').count(),0,'core page stylesheet must remain absent '+native);
                assert.equal(await p.locator('#ss-erp-admin-sidebar').count(),0,'native recovery has no ERP shell');
                assert(await p.locator('#adminmenu > li > a').first().isVisible(),'native menu restored');
            }
            await p.setViewportSize({width:390,height:844});
            await p.goto(origin+root,{waitUntil:'domcontentloaded'});
            await p.locator('#ss-backend-directory').waitFor();
            assert.equal(await p.locator('.ss-backend-grid').evaluate(node=>getComputedStyle(node).gridTemplateColumns.trim().split(' ').length),1,'mobile single-column directory cards');
            await p.locator('body.ss-erp-shell-ready').waitFor();
            assert(!(await p.locator('#ss-erp-admin-sidebar').isVisible()),'mobile menu initially closed');
            await p.locator('#ss-erp-admin-header [data-ss-erp-toggle]').click();
            await p.locator('#ss-erp-admin-sidebar').waitFor({state:'visible'});
            await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-shell-mobile-open.png'),fullPage:false,animations:'disabled'});
            await p.keyboard.press('Escape');
            assert(!(await p.locator('#ss-erp-admin-sidebar').isVisible()),'mobile Escape closes menu');
            await p.screenshot({path:path.join(process.env.SS_SCREENSHOT_DIR,'backend-menu-mobile.png'),fullPage:true,animations:'disabled'});
            const mobileGeometry=await p.evaluate(()=>({page:document.documentElement.scrollWidth,viewport:innerWidth,overflow:[...document.querySelectorAll('#ss-backend-directory, #ss-backend-directory *')].map(el=>({tag:el.tagName,cls:el.className,right:Math.round(el.getBoundingClientRect().right),width:Math.round(el.getBoundingClientRect().width)})).filter(x=>x.right>innerWidth+2).sort((a,b)=>b.right-a.right).slice(0,8)}));
            assert(mobileGeometry.page<=mobileGeometry.viewport+1,'mobile native directory should not overflow: '+JSON.stringify(mobileGeometry));
            console.log('Backend admin menu: seven native groups and '+links.length+' authorized canonical destinations listed; '+opened+' canonical destinations opened, duplicate menu presentation only.');
        } finally { await admin.context.close(); }
        const staff=await login(browser,'manager','1',{width:1440,height:1000});
        try {
            const p=staff.page;
            let r=await p.goto(origin+'/wp-admin/admin.php?page=sparksprint-sales',{waitUntil:'domcontentloaded'});
            assert(r && r.ok(),'existing sales staff path remains accessible');
            if(new URL(p.url()).pathname.startsWith('/wp-admin/')){
                const menus=await topSlugs(p);
                assert(menus.includes('sparksprint-sales')&&!menus.includes('sparksprint-backend'),'staff menu preserved and no owner directory');
                assert.equal(await p.locator('body.ss-backend-ui').count(),1,'legitimate staff module gets presentation only');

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

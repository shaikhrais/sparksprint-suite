import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import assert from 'node:assert/strict';
const require=createRequire(import.meta.url);
const {chromium}=require('playwright');
const css=readFileSync(new URL('../assets/consent.css',import.meta.url),'utf8');
const js=readFileSync(new URL('../assets/consent.js',import.meta.url),'utf8');
const php=readFileSync(new URL('../sparksprint-consent-manager.php',import.meta.url),'utf8');
const raw=php.match(/<section id="sscm-root"[\s\S]*?<\/section>/)?.[0];
assert.ok(raw,'Actual PHP banner template is required');
function fixture(layout,rootFont,brand){
  const banner=raw
    .replace("<?php echo esc_attr($s['layout']); ?>",layout)
    .replace("<?php echo esc_html($s['title']); ?>",'Your privacy choices')
    .replace("<?php echo esc_html($s['message']); ?>",'We use essential cookies. You can choose whether to allow optional statistics and marketing.')
    .replace("<?php esc_attr_e('Privacy preferences','sparksprint-consent-manager'); ?>",'Privacy preferences')
    .replace("<?php echo esc_url(get_privacy_policy_url()); ?>",'#privacy-policy')
    .replace("<?php esc_html_e('Privacy policy','sparksprint-consent-manager'); ?>",'Privacy policy')
    .replace("<?php echo esc_url($cookie_policy); ?>",'#cookie-policy')
    .replace("<?php esc_html_e('Cookie policy and declaration','sparksprint-consent-manager'); ?>",'Cookie policy and declaration')
    .replace(/<\?php[\s\S]*?\?>/g,'');
  // All requests are fulfilled locally or aborted. No production or provider traffic.
  return `<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <style>html{font-size:${rootFont}%}body{margin:0}main{min-height:80vh;padding:1rem}</style><style>${css}</style><style>#sscm-root{--sscm-brand:${brand}}</style>
  <main><button id="page-action">Page action</button><h1>Example page</h1><p id="privacy-policy">Privacy policy example</p><p id="cookie-policy">Cookie policy example</p></main><button id="footer-action">Footer action</button>${banner}
  <script>const granted={};window.wp_set_consent=(category,value)=>{granted[category]=value};window.wp_has_consent=category=>granted[category]==='allow';window.SSCM_CONFIG={cookie:'sscm_fixture',days:180,policy:'1',trackerContext:false,ga4:'',record:null};</script><script>${js.replaceAll('</script','<\\/script')}</script></html>`;
}
const lum=rgb=>{
 const v=rgb.match(/[\d.]+/g).slice(0,3).map(Number).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);
 return v[0]*.2126+v[1]*.7152+v[2]*.0722;
};
const contrast=(a,b)=>(Math.max(lum(a),lum(b))+.05)/(Math.min(lum(a),lum(b))+.05);
const browser=await chromium.launch(process.env.CHROMIUM_EXECUTABLE?{executablePath:process.env.CHROMIUM_EXECUTABLE}:undefined);
try{
  const fixtures=[
    {name:'desktop',width:1280,height:720,rootFont:100,layout:'bar',brand:'#153c66'},
    {name:'mobile',width:390,height:844,rootFont:100,layout:'compact',brand:'#ffffff'},
    {name:'320-css-px reflow',width:320,height:568,rootFont:100,layout:'dialog',brand:'#ffff00'},
    {name:'200-percent text',width:640,height:480,rootFont:200,layout:'bar',brand:'#ffdddd'},
  ];
  for(const spec of fixtures){
    const context=await browser.newContext({viewport:{width:spec.width,height:spec.height},reducedMotion:'reduce'});
    const url='https://sscm.fixture.invalid/';
    await context.route('**/*',route=>route.request().url()===url?route.fulfill({contentType:'text/html; charset=utf-8',body:fixture(spec.layout,spec.rootFont,spec.brand)}):route.abort());
    const page=await context.newPage();
    await page.goto(url);
    const panel=page.locator('#sscm-panel'), reject=page.getByRole('button',{name:'Reject all',exact:true}), accept=page.getByRole('button',{name:'Accept all',exact:true});
    await panel.waitFor({state:'visible'});
    const props=await page.evaluate(()=>['sscm-accept','sscm-reject'].map(id=>{const x=document.getElementById(id),s=getComputedStyle(x);return {color:s.color,bg:s.backgroundColor,border:s.borderColor,font:s.fontWeight,display:s.display,padding:s.padding,minHeight:s.minHeight,textDecoration:s.textDecoration,opacity:s.opacity};}));
    assert.deepEqual(props[0],props[1],spec.name+' unequal decision styling');
    assert.ok(contrast(props[0].color,props[0].bg)>=4.5,spec.name+' text contrast below 4.5:1');
    assert.ok(contrast(props[0].border,props[0].bg)>=3,spec.name+' control border contrast below 3:1');
    assert.ok((await reject.boundingBox()).height>=24 && (await accept.boundingBox()).height>=24,spec.name+' target too small');
    await page.getByRole('button',{name:'Customise',exact:true}).click();
    const metrics=await page.evaluate(()=>{
      const root=document.getElementById('sscm-root'),p=document.getElementById('sscm-panel'),r=root.getBoundingClientRect(),pr=p.getBoundingClientRect();
      return {rootX:r.x,rootRight:r.right,rootTop:r.top,rootBottom:r.bottom,panelWidth:p.clientWidth,panelScrollWidth:p.scrollWidth,panelTop:pr.top,panelBottom:pr.bottom,viewportWidth:innerWidth,viewportHeight:innerHeight,docWidth:document.documentElement.scrollWidth};
    });
    assert.ok(metrics.rootX>=-1&&metrics.rootRight<=metrics.viewportWidth+1&&metrics.rootTop>=-1&&metrics.rootBottom<=metrics.viewportHeight+1,spec.name+' banner outside viewport '+JSON.stringify(metrics));
    assert.ok(metrics.panelScrollWidth<=metrics.panelWidth+1 && metrics.docWidth<=metrics.viewportWidth+1,spec.name+' horizontal overflow');
    // Verify external keyboard focus is not covered by the sticky panel.
    await page.locator('#footer-action').focus();
    await page.keyboard.press('Shift+Tab');
    const outside=await page.evaluate(()=>({active:document.activeElement.id,focus:document.activeElement.matches(':focus-visible'),position:getComputedStyle(document.getElementById('sscm-root')).position}));
    assert.equal(outside.active,'page-action');
    assert.equal(outside.focus,true);
    assert.equal(outside.position,'relative',spec.name+' sticky banner should yield to external keyboard focus');
    // Traverse all rendered native banner controls from the footer and verify visible focus.
    await page.keyboard.press('Tab'); // footer
    await page.keyboard.press('Tab'); // privacy-policy link
    const ids=[];
    for(let i=0;i<10;i++){
      const focus=await page.evaluate(()=>{const e=document.activeElement,s=getComputedStyle(e);return{id:e.id||'',inside:!!e.closest('#sscm-root'),visible:e.matches(':focus-visible'),outline:s.outlineStyle,width:parseFloat(s.outlineWidth),rect:e.getBoundingClientRect().toJSON(),vw:innerWidth,vh:innerHeight};});
      assert.ok(focus.inside && focus.visible && focus.outline!=='none' && focus.width>=2,spec.name+' missing browser focus '+JSON.stringify(focus));
      assert.ok(focus.rect.bottom>0&&focus.rect.top<focus.vh&&focus.rect.right>0&&focus.rect.left<focus.vw,spec.name+' focused control outside viewport '+JSON.stringify(focus));
      ids.push(focus.id);
      await page.keyboard.press('Tab');
    }
    for(const id of ['sscm-preferences','sscm-statistics','sscm-marketing','sscm-reject','sscm-accept','sscm-customise','sscm-save','sscm-reopen'])assert.ok(ids.includes(id),spec.name+' skipped '+id);
    assert.equal(await page.evaluate(()=>getComputedStyle(document.getElementById('sscm-reopen')).transitionDuration),'0s');
    console.log('PASS C45–C48 synthetic UI',spec.name);
    await context.close();
  }
}finally{await browser.close();}
console.log('Candidate synthetic accessibility checks completed; live theme and manual assistive technology review are separate release gates.');

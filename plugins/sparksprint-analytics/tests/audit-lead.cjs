const fs=require('fs'),vm=require('vm'),assert=require('assert');
const code=fs.readFileSync(__dirname+'/../assets/elementor-leads.js','utf8');
const path='/free-website-seo-audit/',id='12345678-1234-4abc-9def-1234567890ab';
function run(o={}) {
 const calls=[];const u=new URL('https://sparksprint.ca'+path+(o.query??'?ss_lead=received'));const consent={statistics:true,marketing:true,until:Date.now()+10000,...o.consent};
 const ctx={URL,Date,location:{protocol:'https:',pathname:path,origin:u.origin,href:u.href,...o.location},history:{state:null,replaceState(...a){calls.push(['history',a[2]])}},localStorage:{getItem(){if(o.storageFail)throw Error();return JSON.stringify(consent)}},window:{ssConversionConfig:o.config===null?null:{transport:'direct',analyticsEnabled:true,marketingEnabled:true,measurementId:'G-12345678',metaPixelId:'123456789012345',path,source:'website_audit',receipt:o.receipt===false?null:{source:'website_audit',event_id:id},...o.config},wp_has_consent:(k)=>o.domConsent?.[k]??true,gtag:(...args)=>calls.push(['ga',...args]),fbq:(...args)=>calls.push(['meta',...args])}};
 if(o.noFbq)delete ctx.window.fbq;vm.runInNewContext(code,ctx);if(o.repeat)vm.runInNewContext(code,ctx);return calls;
}
const count=(calls,n)=>calls.filter(a=>a[0]===n).length;
let c=run({repeat:true});assert.equal(count(c,'ga'),1);assert.equal(count(c,'meta'),1);assert.equal(c[0][0],'history');assert.equal(c[0][1],path);assert.equal(c[2][1],'trackSingle');assert.equal(c[2][3],'Lead');
for(const o of [{consent:{marketing:false}},{domConsent:{marketing:false}},{consent:{until:0}},{storageFail:true},{receipt:false},{config:null},{config:{metaPixelId:'bad'}},{noFbq:true},{location:{protocol:'http:'}},{location:{pathname:'/other/'}},{query:'?private=abc'}])assert.equal(count(run(o),'meta'),0,JSON.stringify(o));
assert.equal(count(run({consent:{statistics:false}}),'meta'),1);assert.equal(count(run({consent:{statistics:false}}),'ga'),0);assert.equal(count(run({consent:{marketing:false}}),'ga'),1);assert.equal(count(run({config:{measurementId:''}}),'meta'),1);
console.log('PASS: redirect receipt, no token URL, consent, repetition, ID and failure checks (synthetic)');

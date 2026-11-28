const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const source=fs.readFileSync(require('node:path').join(__dirname,'../assets/elementor-leads.js'),'utf8');
function run(opts={}) {
 let listener, success, selector;const calls=[];const form={matches:s=>s===selector},other={matches:()=>false};
 const document={querySelectorAll:()=>opts.duplicate?[form,other]:[form],addEventListener:(n,cb,capture)=>{assert.equal(n,'submit');assert.equal(capture,true);listener=cb;}};
 const window={ssElementorLeadConfig:{widget:'candidate123',measurementId:'G-FIXTURE123',path:'/contact-us/'},jQuery:()=>({on:(name,sel,cb)=>{assert.equal(name,'submit_success.ssElementorLead');selector=sel;success=cb;}}),wp_has_consent:()=>opts.consent!==false,gtag:(...args)=>calls.push(args)};
 const localStorage={getItem:()=>JSON.stringify({statistics:opts.user!==false,until:opts.expired?0:Date.now()+100000})};
 vm.runInNewContext(source,{window,document,localStorage,location:{pathname:opts.path||'/contact-us/',protocol:'https:',origin:'https://fixture.invalid'},Date,WeakSet});
 return {calls,form,other,submit:(f=form)=>listener?.({target:f}),success:(f=form)=>success?.call(f)};
}
let t=run();t.success();assert.equal(t.calls.length,0);t.submit(t.other);t.success(t.other);assert.equal(t.calls.length,0);t.submit();assert.equal(t.calls.length,0);t.success();t.success();assert.equal(t.calls.length,1);assert.equal(t.calls[0][0],'event');assert.equal(t.calls[0][1],'generate_lead');assert.deepEqual(JSON.parse(JSON.stringify(t.calls[0][2])),{send_to:'G-FIXTURE123',lead_source:'website_contact',page_location:'https://fixture.invalid/contact-us/',page_referrer:''});t.submit();t.success();assert.equal(t.calls.length,2);
for(const opts of [{consent:false},{user:false},{expired:true},{duplicate:true},{path:'/newsletter/'}]){t=run(opts);t.submit();t.success();assert.equal(t.calls.length,0);}
console.log('PASS: consent-gated, exact-widget, successful-submit-only, duplicate-event and no-PII synthetic checks.');

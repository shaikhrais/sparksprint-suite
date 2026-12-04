const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const source=fs.readFileSync(require('node:path').join(__dirname,'../assets/elementor-leads.js'),'utf8');
const id='12345678-1234-4abc-9def-1234567890ab';
const valid={source:'website_contact',event_id:id};
function run(options={}){
 let submit,success,selector;const calls=[],other={matches:()=>false};const form={matches:s=>s===selector};
 const config={path:'/contact-us/',source:'website_contact',transport:'direct',analyticsEnabled:true,marketingEnabled:true,measurementId:'G-FIXTURE123',metaPixelId:'123456789012345',...options.config};
 const document={addEventListener:(n,cb,capture)=>{assert.equal(n,'submit');assert.equal(capture,true);submit=cb}};
 const window={ssConversionConfig:config,wp_has_consent:k=>options.wpConsent?.[k]??true,gtag:(...x)=>calls.push(['ga',...x]),fbq:(...x)=>calls.push(['meta',...x]),jQuery:()=>({on:(n,s,cb)=>{assert.equal(n,'submit_success.ssElementorLead');selector=s;success=cb;}}),dataLayer:[]};
 if(options.localMeta)window.SSCMMeta={pixelId:options.localMeta.pixelId||config.metaPixelId,allowed:()=>options.localMeta.allowed===true};
 const localStorage={getItem:()=>{if(options.storageFail)throw Error();return JSON.stringify({statistics:true,marketing:true,until:Date.now()+100000,...options.consent})}};
 const u=new URL('https://fixture.invalid'+config.path+(options.query||''));const location={protocol:u.protocol,pathname:u.pathname,origin:u.origin,href:u.href,...options.location};
 const history={state:null,replaceState:(...a)=>calls.push(['history',a[2]])};
 vm.runInNewContext(source,{window,document,localStorage,location,history,URL,Date,WeakSet,Set});
 return {calls,window,form,other,submit:(f=form)=>submit?.({target:f}),success:(marker=valid,f=form,wrap=true)=>success?.call(f,{},wrap?{data:{ss_conversion:marker}}:{ss_conversion:marker})};
}
const count=(t,n)=>t.calls.filter(x=>x[0]===n).length;
let t=run();t.success();assert.equal(t.calls.length,0);t.submit(t.other);t.success(valid,t.other);assert.equal(t.calls.length,0);
t.submit();t.success(null);assert.equal(t.calls.length,0,'Generic UI success without new server CRM marker cannot convert');
t.submit();t.success({source:'website_service',event_id:id});assert.equal(t.calls.length,0);
t.submit();t.success(valid);t.success(valid);t.submit();t.success(valid);assert.equal(count(t,'ga'),1);assert.equal(count(t,'meta'),1);
assert.deepEqual(JSON.parse(JSON.stringify(t.calls[0])),['ga','event','generate_lead',{lead_source:'website_contact',event_id:id,page_location:'https://fixture.invalid/contact-us/',page_referrer:'',send_to:'G-FIXTURE123'}]);
assert.equal(t.calls[1][2],'123456789012345');assert.equal(t.calls[1][3],'Lead');assert.equal(t.calls[1][5].eventID,id);
for(const opts of [{consent:{until:0}},{consent:{statistics:false,marketing:false}},{wpConsent:{statistics:false,marketing:false}},{storageFail:true},{location:{protocol:'http:'}},{config:{transport:'disabled'}},{query:'?email=private@example.test'},{query:'#private'}]){
 t=run(opts);t.submit();t.success();assert.equal(count(t,'ga')+count(t,'meta'),0,JSON.stringify(opts));
}
t=run({consent:{statistics:false}});t.submit();t.success();assert.equal(count(t,'ga'),0);assert.equal(count(t,'meta'),1);
t=run({consent:{marketing:false}});t.submit();t.success();assert.equal(count(t,'ga'),1);assert.equal(count(t,'meta'),0);
t=run({config:{transport:'gtm'},query:'?utm_source=ads'});t.submit();t.success();assert.equal(count(t,'ga')+count(t,'meta'),0);assert.equal(t.window.dataLayer.length,2);assert.equal(t.window.dataLayer[0].event,'ss_lead_analytics');assert.equal(t.window.dataLayer[1].event,'ss_lead_marketing');assert.equal(t.window.dataLayer[0].page_location,'https://fixture.invalid/contact-us/');assert.equal(t.calls[0][0],'history');assert.equal(t.calls[0][1],'/contact-us/');
for (const sourceName of ['website_service','website_consultation','website_audit']){
 t=run({config:{source:sourceName,path:'/example/'}});t.submit();t.success({source:sourceName,event_id:id},t.form,false);assert.equal(count(t,'ga'),1);assert.equal(count(t,'meta'),1);
}
console.log('PASS: server marker required; provider transports, source allowlist, separate consent, failure, duplication, URL privacy, and service/consultation/audit synthetic fixtures.');

const localMode={transport:'local_meta',analyticsEnabled:true,marketingEnabled:true};
for(const [options,expected] of [
 [{config:localMode},0],
 [{config:localMode,localMeta:{allowed:false}},0],
 [{config:localMode,localMeta:{allowed:true,pixelId:'999999999999999'}},0],
 [{config:localMode,localMeta:{allowed:true},storageFail:true},1],
 [{config:localMode,localMeta:{allowed:true},query:'?email=synthetic@example.test'},0]
]){const x=run(options);x.submit();x.success();x.submit();x.success();assert.equal(count(x,'meta'),expected);assert.equal(count(x,'ga'),0);assert.equal(x.window.dataLayer.length,0);}
console.log('PASS: local Meta-only source requires current CMP adapter, correct ID and confirmed lead; no legacy storage or Google dispatch.');

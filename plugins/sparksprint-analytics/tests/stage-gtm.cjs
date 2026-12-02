const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../assets/sitekit-consent.js'),'utf8');
function fixture({host='ssstage.sparksprint.ca',id='GTM-TEST1234',mode='staging',saved=null,legacy=false,search='',applyFails=false}={}){
 const map={}, cons={}, appended=[], store=new Map(), listeners={}; let reloads=0;
 if(saved)store.set(mode==='production'&&!legacy?'ss-gtm-consent-choice-v2':'ss-sitekit-consent-choice-v1',JSON.stringify({...saved,until:Date.now()+86400000}));
 for(const name of ['ss-sitekit-consent','ss-sitekit-panel','ss-sitekit-preferences','ss-sitekit-status','ss-sitekit-save','ss-sitekit-reject','ss-stage-analytics-only','ss-stage-marketing-only']){
  map[name]={hidden:true,addEventListener:(event,cb)=>{listeners[name+event]=cb;},setAttribute(){},focus(){}};
 }
 const location={hostname:host,protocol:'https:',search,hash:'',reload(){reloads++;}};
 const window={ssStageGtmConfig:{id,mode},location,wp_has_consent:k=>!!cons[k],wp_set_consent:(k,v)=>{if(!applyFails)cons[k]=v==='allow';},addEventListener(){}};
 const document={getElementById:k=>map[k],createElement:()=>({}),head:{appendChild:s=>appended.push(s)}};
 const localStorage={getItem:k=>store.get(k),setItem:(k,v)=>store.set(k,v),removeItem:k=>store.delete(k)};
 vm.runInNewContext(source,{window,document,location,localStorage,Date,JSON,Boolean,encodeURIComponent});
 return {window,location,appended,click:k=>listeners[k+'click'](),reloads:()=>reloads};
}
let f=fixture();assert.equal(f.appended.length,0);
f.click('ss-sitekit-reject');assert.equal(f.appended.length,0);
f.click('ss-stage-analytics-only');assert.equal(f.appended.length,1);
assert.equal(f.appended[0].src,'https://www.googletagmanager.com/gtm.js?id=GTM-TEST1234');
assert.equal(f.appended[0].referrerPolicy,'no-referrer');
assert.equal(f.window.dataLayer[0][1],'default');
assert.equal(f.window.dataLayer[0][2].analytics_storage,'denied');
assert.equal(f.window.dataLayer[1][2].analytics_storage,'granted');
assert.equal(f.window.dataLayer[1][2].ad_storage,'denied');
assert.equal(f.window.dataLayer[1][2].ad_user_data,'denied');
f.click('ss-stage-analytics-only');assert.equal(f.appended.length,1);
f.click('ss-sitekit-reject');assert.equal(f.reloads(),1);
f=fixture({saved:{statistics:false,marketing:true}});assert.equal(f.appended.length,1);
assert.equal(f.window.dataLayer[1][2].analytics_storage,'denied');
assert.equal(f.window.dataLayer[1][2].ad_storage,'granted');
f=fixture({host:'sparksprint.ca',saved:{statistics:true,marketing:true}});assert.equal(f.appended.length,0);
f=fixture({id:'GTM-P8FGFV2B',saved:{statistics:true,marketing:true}});assert.equal(f.appended.length,0);
f=fixture({search:'?receipt=unknown',saved:{statistics:true,marketing:true}});assert.equal(f.appended.length,0);
assert.equal(f.window.ssStageGtmReady(),false);
f.location.search='';assert.equal(f.window.ssStageGtmReady(),true);assert.equal(f.appended.length,1);
f=fixture({applyFails:true,saved:{statistics:true,marketing:true}});assert.equal(f.appended.length,0);
f=fixture({host:'sparksprint.ca',id:'GTM-P8FGFV2B',mode:'production',saved:{statistics:true,marketing:false}});assert.equal(f.appended.length,1);
assert.equal(f.window.dataLayer[1][2].ad_storage,'denied');
f=fixture({host:'sparksprint.ca',id:'GTM-TEST1234',mode:'production',saved:{statistics:true,marketing:true}});assert.equal(f.appended.length,0);
f=fixture({host:'ssstage.sparksprint.ca',id:'GTM-P8FGFV2B',mode:'production',saved:{statistics:true,marketing:true}});assert.equal(f.appended.length,0);
f=fixture({host:'sparksprint.ca',id:'GTM-P8FGFV2B',mode:'production',legacy:true,saved:{statistics:true,marketing:true}});assert.equal(f.appended.length,0);
console.log('Staging and production GTM: default denial, rejection, granular opt-in, withdrawal reload, one loader, production exclusion, URL guard and consent failure passed.');

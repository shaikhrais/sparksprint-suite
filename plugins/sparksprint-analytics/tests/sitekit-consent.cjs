const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../assets/sitekit-consent.js'),'utf8');
const markup=fs.readFileSync(path.join(__dirname,'../includes/sitekit-consent.php'),'utf8');
const key='ss-sitekit-consent-choice-v1';
function run(initial=null, fail=false, refuseMarketing=false){
 const nodes={};for(const id of ['consent','panel','preferences','status','save','reject'])nodes['ss-sitekit-'+id]={hidden:true,events:{},setAttribute(){},focus(){},addEventListener(n,cb){this.events[n]=cb}};
 const state={},storage=new Map(),calls=[],listeners={};if(initial)storage.set(key,JSON.stringify(initial));
 const window={wp_has_consent:c=>state[c]==='allow',wp_set_consent:(c,v)=>{calls.push([c,v]);if(!(refuseMarketing&&c==='marketing'&&v==='allow'))state[c]=v;},addEventListener:(n,cb)=>listeners[n]=cb};
 vm.runInNewContext(source,{window,document:{getElementById:id=>nodes[id]},localStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>{if(fail)throw Error();storage.set(k,v)},removeItem:k=>storage.delete(k)},Date});
 return {nodes,state,storage,calls,listeners,click:id=>nodes['ss-sitekit-'+id].events.click()};
}
const panel=markup.slice(markup.indexOf('<div id="ss-sitekit-panel"'), markup.indexOf('<button id="ss-sitekit-preferences"'));
// Two production buttons must remain unconditional. Extra choices exist only inside the reviewed GTM-page guard.
const guarded=panel.match(/<\?php if \(self::gtm_page_id\(\)\) : \?>([\s\S]*?)<\?php endif; \?>/);
assert.ok(guarded,'reviewed GTM controls must have a server-rendered guard');
assert.equal((guarded[1].match(/<button /g)||[]).length,2);
assert.match(guarded[1],/id="ss-stage-analytics-only"/);
assert.match(guarded[1],/id="ss-stage-marketing-only"/);
assert.equal((panel.replace(guarded[0],'').match(/<button /g)||[]).length,2);
assert.equal(/type="checkbox"/.test(panel),false);assert.match(panel,/>Accept<\/button>/);assert.match(panel,/>Decline<\/button>/);
const fresh=run();assert.equal(fresh.nodes['ss-sitekit-panel'].hidden,false);assert.equal(fresh.state.statistics,'deny');assert.equal(fresh.state.marketing,'deny');assert.equal(fresh.calls.some(c=>c[1]==='allow'),false);
fresh.click('save');assert.deepEqual(fresh.state,{statistics:'allow','statistics-anonymous':'allow',marketing:'allow',preferences:'deny'});assert.equal(fresh.nodes['ss-sitekit-panel'].hidden,true);
fresh.click('preferences');assert.equal(fresh.nodes['ss-sitekit-panel'].hidden,false);fresh.click('reject');assert.deepEqual(fresh.state,{statistics:'deny','statistics-anonymous':'deny',marketing:'deny',preferences:'deny'});assert.equal(fresh.nodes['ss-sitekit-panel'].hidden,true);
const returning=run({statistics:true,marketing:false,until:Date.now()+100000});assert.equal(returning.state.statistics,'allow');assert.equal(returning.state.marketing,'deny');assert.equal(returning.nodes['ss-sitekit-panel'].hidden,true);returning.storage.clear();returning.listeners.storage({key:null});assert.equal(returning.state.statistics,'deny');assert.equal(returning.nodes['ss-sitekit-panel'].hidden,false);
const expired=run({statistics:true,marketing:true,until:Date.now()-10});assert.equal(expired.state.statistics,'deny');assert.equal(expired.state.marketing,'deny');assert.equal(expired.nodes['ss-sitekit-panel'].hidden,false);
const failed=run(null,true);failed.click('save');assert.equal(failed.state.statistics,'deny');assert.equal(failed.calls.some(c=>c[1]==='allow'),false);assert.equal(failed.nodes['ss-sitekit-panel'].hidden,false);
const failedApply=run(null,false,true);failedApply.click('save');assert.equal(failedApply.state.statistics,'deny');assert.equal(failedApply.state.marketing,'deny');assert.equal(failedApply.storage.has(key),false);assert.equal(failedApply.nodes['ss-sitekit-panel'].hidden,false);
console.log('PASS: two-button markup, default deny, affirmative acceptance, rejection, withdrawal, legacy choice, expiry, cross-tab and fail-closed storage/API tests (synthetic).');

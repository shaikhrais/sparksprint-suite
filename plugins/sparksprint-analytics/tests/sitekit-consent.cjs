const assert=require('node:assert/strict'), vm=require('node:vm'), fs=require('node:fs');
const source=fs.readFileSync(require('node:path').join(__dirname,'../assets/sitekit-consent.js'),'utf8');
function run(initial=null, fail=false){
 const nodes={};for(const id of ['consent','panel','preferences','statistics','marketing','status','save','reject']) nodes['ss-sitekit-'+id]={hidden:true,checked:false,events:{},setAttribute(){},focus(){},addEventListener(n,cb){this.events[n]=cb;}};
 const state={},storage=new Map(),calls=[],listeners={};if(initial)storage.set('ss-sitekit-consent-choice-v1',JSON.stringify(initial));
 const window={wp_has_consent:c=>state[c]==='allow',wp_set_consent:(c,v)=>{calls.push([c,v]);state[c]=v;},addEventListener:(n,cb)=>listeners[n]=cb};
 vm.runInNewContext(source,{window,document:{getElementById:id=>nodes[id]},localStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>{if(fail)throw Error();storage.set(k,v);}},Date});
 return {nodes,state,storage,calls,listeners};
}
const fresh=run();assert.equal(fresh.nodes['ss-sitekit-panel'].hidden,false);assert.equal(fresh.state.statistics,'deny');assert.equal(fresh.state.marketing,'deny');
fresh.nodes['ss-sitekit-statistics'].checked=true;fresh.nodes['ss-sitekit-save'].events.click();assert.equal(fresh.state.statistics,'allow');assert.equal(fresh.state.marketing,'deny');assert.equal(fresh.nodes['ss-sitekit-panel'].hidden,true);
fresh.nodes['ss-sitekit-preferences'].events.click();assert.equal(fresh.nodes['ss-sitekit-panel'].hidden,false);fresh.nodes['ss-sitekit-reject'].events.click();assert.equal(fresh.state.statistics,'deny');assert.equal(fresh.state.marketing,'deny');
const returning=run({statistics:true,marketing:false,until:Date.now()+100000});assert.equal(returning.state.statistics,'allow');assert.equal(returning.nodes['ss-sitekit-panel'].hidden,true);returning.storage.clear();returning.listeners.storage({key:null});assert.equal(returning.state.statistics,'deny');assert.equal(returning.nodes['ss-sitekit-panel'].hidden,false);
const failed=run(null,true);failed.nodes['ss-sitekit-statistics'].checked=true;failed.nodes['ss-sitekit-save'].events.click();assert.equal(failed.state.statistics,'deny');assert.equal(failed.calls.some(c=>c[1]==='allow'),false);assert.equal(failed.nodes['ss-sitekit-panel'].hidden,false);
console.log('PASS: 16 synthetic Site Kit consent bridge checks; no network or live tracking.');

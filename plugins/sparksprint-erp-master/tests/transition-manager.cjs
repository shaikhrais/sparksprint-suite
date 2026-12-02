const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../assets/tabler-ui.js'),'utf8').split('/* Shared transition manager:')[1];
let root, observer, timers=new Map(), seq=0, nodes=[], animations=0, cancels=0;
const events={}, win={}, reduced={matches:false,addEventListener(){}};
function makeRoot(){return {isConnected:true,busy:false,getAttribute(){return this.busy?'true':null},animate(){animations++;return {cancel(){cancels++}}}}}
root=makeRoot();
const document={readyState:'complete',querySelector(){return root},addEventListener(k,v){events[k]=v},createElement(){return {append(){},setAttribute(){},remove(){nodes=nodes.filter(n=>n!==this)}}},body:{append(n){nodes.push(n)}}};
const ctx={document,window:{matchMedia(){return reduced},addEventListener(k,v){win[k]=v}},MutationObserver:class{constructor(fn){this.fn=fn}observe(){observer=this.fn}disconnect(){}},setTimeout(fn){timers.set(++seq,fn);return seq},clearTimeout(i){timers.delete(i)}};
vm.runInNewContext('/* Shared transition manager:'+source,ctx);
function advance(){const pending=[...timers.values()];timers.clear();pending.forEach(fn=>fn())}
root.busy=true;observer();root.busy=false;observer();advance();assert.equal(nodes.length,0,'quick load must not flash');
root.busy=true;observer();advance();assert.equal(nodes.length,1);observer();advance();assert.equal(nodes.length,1,'one indicator');
root.busy=false;observer();assert.equal(nodes.length,0);
root.busy=true;observer();advance();root.isConnected=false;root=makeRoot();events['ss-portal-content-ready']();assert.equal(nodes.length,0);assert.equal(animations,1);
reduced.matches=true;events['ss-portal-content-ready']();assert.equal(animations,1,'respect reduced motion');
root.busy=true;observer();advance();win.pagehide();assert.equal(nodes.length,0);win.pageshow();advance();assert.equal(nodes.length,1);
console.log('Transition manager: fast completion, single indicator, replacement cleanup, reduced motion and page restore passed.');

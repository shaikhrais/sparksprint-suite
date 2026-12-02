const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs'),path=require('node:path');
const code=fs.readFileSync(path.join(__dirname,'../assets/motion-settings.js'),'utf8');
function run(stored){
 let persisted=stored;
 const nodes=[];
 function element(tag){return {tag,children:[],events:{},append(...list){this.children.push(...list)},addEventListener(k,v){this.events[k]=v}}}
 const root={querySelector(){return null},prepend(el){el.isConnected=true;nodes.push(el)}};
 const document={documentElement:{dataset:{}},readyState:'complete',querySelector(){return root},createElement:element,dispatchEvent(){},addEventListener(){},body:{append(el){nodes.push(el)}}};
 vm.runInNewContext(code,{document,localStorage:{getItem(){return persisted},setItem(k,v){persisted=v}},Event:class{}});
 const panel=nodes[0],body=panel.children[1],fields=body.children.filter(n=>n.tag==='label').map(n=>n.children[0]);
 return {dataset:document.documentElement.dataset,fields,reset:body.children.at(-1),saved:()=>JSON.parse(persisted)};
}
let p=run('{"enabled":true,"speed":"fast","cards":false,"icons":"foo"}');
assert.equal(p.dataset.ssMotionSpeed,'fast');assert.equal(p.dataset.ssMotionCards,'off');assert.equal(p.dataset.ssMotionIcons,'on');
p.fields[0].checked=false;p.fields[0].events.change();assert.equal(p.dataset.ssMotionAll,'off');assert.equal(p.saved().enabled,false);
p.reset.events.click();assert.equal(p.dataset.ssMotionCards,'on');assert.equal(p.dataset.ssMotionSpeed,'normal');assert.equal(p.dataset.ssMotionAll,'on');
assert.equal(run('{malformed').dataset.ssMotionSpeed,'normal');
console.log('Motion settings: valid persisted preferences, invalid input fallback, switch and reset passed.');
const fs=require('fs'),vm=require('vm'),assert=require('assert');
class El{constructor(tag){this.tagName=tag;this.children=[];this.value='';this.events={};}append(...a){for(const child of a){this.children.push(child);if(child&&typeof child==='object')child.parent=this;}}replaceChildren(...a){this.children=[];this.append(...a);}querySelector(s){return this.children.find(x=>'.'+x.className===s);}setAttribute(k,v){this[k]=String(v);}addEventListener(k,v){this.events[k]=v;}remove(){if(this.parent)this.parent.children=this.parent.children.filter(x=>x!==this);}}
const ids={};const E=id=>ids[id]??=(new El('div'));const document={getElementById:E,createElement:t=>new El(t),querySelector:s=>E(s)};
for(const [id,v] of Object.entries({project:'Website design and launch',client:'',ref:'',tax:'0',objective:'Create a website',exclusions:'Dependencies',terms:'Final terms',preset:''}))E(id).value=v;
const src=fs.readFileSync(__dirname+'/proposal.html','utf8').match(/<script>([\s\S]+)<\/script>/)[1];
const ctx={document, Intl,Date,BigInt,Number,JSON};vm.createContext(ctx);vm.runInContext(src,ctx);
const run=s=>vm.runInContext(s,ctx);let d=run('collect()');assert.equal(d.subtotalCents,195000);assert.equal(d.totalCents,195000);
E('tax').value='13';run('update()');d=run('collect()');assert.equal(d.estimatedTaxCents,25350);assert.equal(d.totalCents,220350);
E('scope').children[0].querySelector('.rate').value='0.01';E('scope').children[0].querySelector('.qty').value='3';assert.equal(run('collect().scope[0].amountCents'),3);
E('scope').children[0].querySelector('.qty').value='1.5';run('update()');assert.equal(E('print').disabled,true);assert.equal(E('p-total').textContent,'—');
E('scope').children[0].querySelector('.qty').value='3';run('update()');assert.equal(E('print').disabled,false);
E('scope').children[0].querySelector('.rate').value='-1';assert.throws(()=>run('collect()'));
assert.throws(()=>run("parseCents('1.001')"));
assert.throws(()=>run("parseCents('1000001')"));
E('preset').value='social';E('apply-preset').onclick();d=run('collect()');assert.equal(d.subtotalCents,79000);assert.equal(d.scope.length,3);
run("addScope(['Custom',2,10.25])");assert.equal(run('collect().scope[3].amountCents'),2050);
E('scope').children[3].children[3].events.click();assert.equal(run('collect().scope.length'),3);
E('milestones').children[0].querySelector('.milestone').value='';E('milestones').children[0].querySelector('.due').value='2026-12-01';assert.throws(()=>run('collect()'));
console.log('Proposal smoke: startup, cents, tax, fractional quantity rejection, negative/precision bounds, preset, add/remove, milestone gate passed.');

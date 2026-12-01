const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const js=fs.readFileSync(require('node:path').join(__dirname,'../assets/audit-lead.js'),'utf8');
function run({consent=true,config=true,path='/free-website-seo-audit/',api=true}={}){
 const calls=[];const window={ssAuditLeadConfig:config?{measurementId:'G-FIXTURE123',path:'/free-website-seo-audit/'}:null,wp_has_consent:()=>api,gtag:(...x)=>calls.push(x)};
 vm.runInNewContext(js,{window,location:{protocol:'https:',pathname:path,origin:'https://fixture.invalid'},localStorage:{getItem:()=>JSON.stringify({statistics:consent,until:Date.now()+60000})},Date,JSON});
 return calls;
}
assert.equal(run({consent:false}).length,0);assert.equal(run({api:false}).length,0);assert.equal(run({config:false}).length,0);assert.equal(run({path:'/contact-us/'}).length,0);
const c=run();assert.equal(c.length,1);assert.equal(c[0][0],'event');assert.equal(c[0][1],'generate_lead');assert.equal(c[0][2].lead_source,'website_audit');assert.equal(c[0][2].page_location,'https://fixture.invalid/free-website-seo-audit/');
console.log('Audit conversion only from server receipt + consent');

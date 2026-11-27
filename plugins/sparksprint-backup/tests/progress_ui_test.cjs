// Exercise the actual progress.js in a synthetic DOM, with no network or site data.
const assert = require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const {webcrypto}=require('node:crypto');
const code=fs.readFileSync(require('node:path').join(__dirname,'../progress.js'),'utf8');
function harness(responses, publicOnly = false, modeDisabled = false) {
  const ids = Object.fromEntries(['ss-backup-form','ss-backup-percent','ss-backup-label','ss-backup-detail','ss-backup-progress','ss-backup-status','ss-count-tables','ss-count-files','ss-count-rows','ss-count-bytes','ss-backup-status-nonce','ss-backup-job'].map(k=>[k,{textContent:'',value:'',dataset:{},removeAttribute(n){delete this[n]}}]));
  const form=ids['ss-backup-form']; const button={disabled:false};
  ids['ss-backup-mode-status']={textContent:''};
  ids['ss-public-assets-only']={checked:modeDisabled,disabled:modeDisabled,addEventListener(name,cb){this.change=cb}};
  const setupButton={disabled:false};
  if(modeDisabled) ids['ss-public-setup-form']={querySelector:()=>setupButton,addEventListener(name,cb){this.submit=cb}};
  form.elements={archive_password:{value:'test-password-synthetic'}};
  form.querySelector=()=>button;
  form.addEventListener=(name, cb)=>{form.submit=cb};
  ids['ss-backup-status-nonce'].value='synthetic';
  const tasks=[];
  const context={document:{getElementById:id=>ids[id]},window:{crypto:webcrypto,ajaxurl:'synthetic'},crypto:webcrypto,URLSearchParams,Date,fetch:async()=>{const item=responses.shift(); if(item===null) throw Error('unavailable'); assert(item);return {ok:true,json:async()=>({success:true,data:item})}},setTimeout:cb=>tasks.push(cb)};
  vm.runInNewContext(code,context);
  assert.equal(form.elements.archive_password.required,true);
  if (modeDisabled) assert.equal(ids['ss-public-assets-only'].checked,false);
  if(publicOnly) { ids['ss-public-assets-only'].checked=true; ids['ss-public-assets-only'].change(); assert.equal(form.elements.archive_password.required,false); assert.equal(form.elements.archive_password.disabled,true); assert.equal(form.elements.archive_password.value,''); assert.match(button.textContent,/unencrypted public assets only/); }
  form.submit({preventDefault(){throw Error('Unexpected prevented submission')}});
  return {ids,button,form,setupButton,tasks,step:async()=>await tasks.shift()()};
}
(async()=>{
  const h=harness([
    {stage:'Database export',percent:40,tables_done:2,tables_total:5,rows:200,bytes:1048576},
    {stage:'Adding archive entries',percent:62,tables_done:5,tables_total:5,files_done:620,files_total:1000,rows:5200,bytes:106430464},
    {stage:'Compressing and encrypting archive',percent:null,tables_done:5,tables_total:5,files_done:1000,files_total:1000,rows:5200,bytes:106430464},
    {stage:'Archive created (download initiated)',percent:100,tables_done:5,tables_total:5,files_done:1000,files_total:1000,rows:5200,bytes:106430464},
  ]);
  assert.equal(h.ids['ss-count-files'].textContent,'—');assert.equal(h.button.disabled,true);
  await h.step(); assert.equal(h.ids['ss-count-tables'].textContent,'2 / 5');assert.equal(h.ids['ss-backup-percent'].value,40);
  await h.step(); assert.match(h.ids['ss-count-files'].textContent,/620\s*\/\s*1[,.]?000/);assert.equal(h.ids['ss-backup-percent'].value,62);
  await h.step(); assert.equal(h.ids['ss-backup-percent'].value,undefined);assert.equal(h.ids['ss-backup-progress'].dataset.state,'active');
  await h.step(); assert.equal(h.ids['ss-backup-status'].textContent,'Archive created');assert.equal(h.ids['ss-backup-progress'].dataset.state,'success');assert.equal(h.button.disabled,false);assert.equal(h.form.elements.archive_password.value,'');assert.equal(h.tasks.length,0);
  console.log('PASS: measured stages, four count cards, indeterminate compression, archive-created status without claiming receipt/restore');
  const f=harness([{stage:'Failed or interrupted',percent:null,reason:'Input size limit'}]);await f.step();assert.equal(f.ids['ss-backup-progress'].dataset.state,'error');assert.equal(f.ids['ss-backup-status'].textContent,'Failed');assert.equal(f.button.disabled,false);assert.equal(f.tasks.length,0);
  console.log('PASS: failure state and no completion claim');
  const u=harness([null]);await u.step();assert.equal(u.ids['ss-backup-progress'].dataset.state,'uncertain');assert.equal(u.ids['ss-backup-status'].textContent,'Unconfirmed');assert.match(u.ids['ss-backup-label'].textContent,/may still be running/);
  console.log('PASS: unavailable polling is unconfirmed, not failure or success');
  const p=harness([{stage:'Archive created (public assets only; download initiated)',percent:100,public_only:true,tables_done:null,tables_total:null,rows:null,files_done:1,files_total:1,bytes:100}],true);
  await p.step();assert.equal(p.ids['ss-count-tables'].textContent,'Not included');assert.equal(p.ids['ss-count-rows'].textContent,'Not included');assert.match(p.ids['ss-backup-mode-status'].textContent,/not a restore copy/);assert.match(p.ids['ss-backup-detail'].textContent,/Database and rows: not included/);
  console.log('PASS: explicit passwordless public-only mode disables password and does not display database counts');
  const locked=harness([{stage:'Archive created (download initiated)',percent:100,public_only:false}],false,true);
  assert.equal(locked.form.elements.archive_password.required,true);assert.equal(locked.setupButton.disabled,true);let prevented=false;locked.ids['ss-public-setup-form'].submit({preventDefault(){prevented=true}});assert.equal(prevented,true);await locked.step();assert.equal(locked.setupButton.disabled,false);
  console.log('PASS: unavailable public scope stays unchecked and setup cannot navigate away during active backup');
})().catch(e=>{console.error(e);process.exitCode=1});

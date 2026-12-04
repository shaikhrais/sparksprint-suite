'use strict';
const assert=require('node:assert/strict'),{validateEvidence,resultStatus,gateDecision,requiredLocalLanes,isCore}=require('./release-gate.cjs');
const ids=Array.from({length:52},(_,i)=>'C'+String(i+1).padStart(2,'0'));
const manifest={commit:'a'.repeat(40),packageSha256:'b'.repeat(64),version:'0.1.7',environment:'https://sparksprint.ca',phase:'production-acceptance',deployedAt:'2026-01-01T00:00:00Z'};
const row={status:'PASS',reference:'fixture',detail:'synthetic fixture only',observedAt:'2026-01-02T00:00:00Z'};
const envelope={release:manifest,checks:Object.fromEntries(ids.map(id=>[id,row]))};
assert.equal(Object.keys(validateEvidence(envelope,manifest,ids)).length,52);
for(const [key,value] of Object.entries({commit:'c'.repeat(40),packageSha256:'c'.repeat(64),version:'0.1.6',environment:'https://staging.invalid',phase:'candidate-qualification',deployedAt:'2026-01-02T00:00:00Z'}))assert.throws(()=>validateEvidence({...envelope,release:{...manifest,[key]:value}},manifest,ids),/mismatch/);
assert.throws(()=>validateEvidence({...envelope,checks:{C01:{...row,observedAt:'2025-12-31T00:00:00Z'}}},manifest,ids),/stale/);
const report=ids.map(id=>({id,status:'PASS',synthetic:{status:'PASS'}})), lanes=Object.fromEntries(requiredLocalLanes.map(l=>[l,{status:'PASS'}]));
assert.equal(gateDecision(report,lanes,false),true);
for(const lane of requiredLocalLanes){assert.equal(gateDecision(report,{...lanes,[lane]:{status:'FAIL'}},false),false);assert.equal(gateDecision(report,{...lanes,[lane]:{status:'NOT_RUN'}},false),false);}
assert.equal(gateDecision(report.map((r,i)=>i===0?{...r,status:'OFF'}:r),lanes,false),false);
assert.equal(resultStatus({status:'PASS'},{wordpress:'FAIL'},row),'FAIL');
assert.equal(resultStatus({status:'FAIL'},{wordpress:'PASS'},row),'FAIL');
assert.equal(resultStatus({status:'PASS'},{wordpress:'PASS'},null),'NOT_TESTED');
assert.equal(gateDecision(report,{...lanes,accessibility:{status:'FAIL'}},true),false);
assert.equal(gateDecision(report,{...lanes,accessibility:{status:'NOT_RUN'}},true),true);
console.log('PASS: strict gate rejects failed/missing lanes, OFF, stale evidence and mismatched release identity.');

const coreOnly=report.map(r=>isCore(r.id)?r:{...r,status:'NOT_TESTED',synthetic:{status:'NOT_RUN'}});
assert.equal(coreOnly.filter(r=>isCore(r.id)).length,34);
assert.equal(gateDecision(coreOnly,lanes,false,'core'),true);
assert.equal(gateDecision(coreOnly,lanes,false,'all'),false);
assert.equal(gateDecision(coreOnly.map(r=>r.id==='C42'?{...r,status:'PARTIAL'}:r),lanes,false,'core'),false);
assert.equal(gateDecision(coreOnly,{...lanes,'core-browser':{status:'FAIL'}},false,'core'),false);
assert.equal(gateDecision(coreOnly,{...lanes,wordpress:{status:'NOT_RUN'}},false,'core'),false);
console.log('PASS: core-only gate requires all 34 evidence rows and all local lanes; full 52 remains independent.');

'use strict';
const requiredLocalLanes=['consent','records','wordpress','inventory','accessibility','core-browser'];
const evidenceStatuses=new Set(['PASS','FAIL','PARTIAL','OFF','NOT_TESTED']);
const identityFields=['commit','packageSha256','version','environment','phase'];
function validateManifest(m) {
  if(!m||!/^[a-f0-9]{40}$/.test(m.commit)||!/^[a-f0-9]{64}$/.test(m.packageSha256)||!/^\d+\.\d+\.\d+$/.test(m.version)||m.environment!=='https://sparksprint.ca'||m.phase!=='production-acceptance') throw Error('Expected production acceptance manifest with commit, package SHA256, version, environment and phase');
  if(!Number.isFinite(Date.parse(m.deployedAt))) throw Error('Expected verified deployment timestamp');
  return m;
}
function validateEvidence(envelope,expected,ids) {
  validateManifest(expected);
  if(!envelope||!envelope.release||!envelope.checks||Array.isArray(envelope.checks)||typeof envelope.checks!=='object')throw Error('Evidence envelope required');
  for(const k of [...identityFields,'deployedAt'])if(envelope.release[k]!==expected[k])throw Error('Evidence release identity mismatch: '+k);
  for(const [id,v] of Object.entries(envelope.checks)){
    const observed=Date.parse(v?.observedAt);
    if(!ids.includes(id)||!evidenceStatuses.has(v?.status)||typeof v.reference!=='string'||!v.reference.trim()||typeof v.detail!=='string'||!v.detail.trim()||!Number.isFinite(observed)||observed<Date.parse(expected.deployedAt)||observed>Date.now()+60000)throw Error('Invalid or stale independent evidence: '+id);
  }
  return envelope.checks;
}
function resultStatus(synthetic,lanes,evidence) {
  if(synthetic.status==='FAIL'||Object.values(lanes).includes('FAIL'))return 'FAIL';
  return evidence?.status||'NOT_TESTED';
}
function gateDecision(report,laneResults,syntheticOnly) {
  const failure=report.some(r=>r.synthetic.status==='FAIL'||r.status==='FAIL')||Object.values(laneResults).some(r=>r.status==='FAIL');
  if(syntheticOnly)return !failure;
  return !failure&&report.length===52&&new Set(report.map(r=>r.id)).size===52&&report.every(r=>r.status==='PASS')&&requiredLocalLanes.every(l=>laneResults[l]?.status==='PASS');
}
module.exports={validateManifest,validateEvidence,resultStatus,gateDecision,requiredLocalLanes};

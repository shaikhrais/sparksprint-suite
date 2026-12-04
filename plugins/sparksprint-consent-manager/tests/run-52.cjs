'use strict';
// Run every available safe synthetic lane, then report every independent check.
// A lane passing cannot substitute for missing per-requirement production evidence.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{spawnSync}=require('node:child_process');
const {validateEvidence,resultStatus,gateDecision,isCore}=require('./release-gate.cjs');
const dir=path.join(__dirname,'requirements');const ids=Array.from({length:52},(_,i)=>`C${String(i+1).padStart(2,'0')}`);
const contracts=ids.map(id=>require(path.join(dir,id+'.cjs')));
const allowed=new Set(['consent','browser','records','wordpress','inventory','accessibility','core-browser','meta','clarity','gtm','manual','ci','report']);
if(fs.readdirSync(dir).filter(x=>/^C\d\d\.cjs$/.test(x)).length!==52||contracts.some((c,i)=>c.id!==ids[i]||!c.requirement||!c.evidence||!c.sources.length||c.lanes.some(l=>!allowed.has(l))))throw Error('Invalid 52-check contract catalog');
const cmds={consent:[[process.execPath,'consent.cjs'],[process.execPath,'standards-browser.cjs']],records:[['php','records-fixtures.php']],wordpress:[['php','standards-server.php']],inventory:[['php','inventory.php'],[process.execPath,'browser-inventory.cjs']],accessibility:[[process.execPath,'accessibility.mjs']],'core-browser':[[process.execPath,'core-browser.mjs']]};
const laneResults={};
for(const lane of allowed){let result={status:'NOT_RUN',reason:'requires independent live/provider/manual evidence'};if(cmds[lane]){const runs=cmds[lane].map(([bin,file])=>{if(file==='accessibility.mjs'||file==='core-browser.mjs'){try{require.resolve('playwright')}catch(_){return {file,status:'NOT_RUN',reason:'Playwright unavailable'};}}const r=spawnSync(bin,[path.join(__dirname,file)],{encoding:'utf8',timeout:120000,env:process.env});return {file,status:r.error?.code==='ENOENT'||r.stderr?.includes("Executable doesn't exist")?'NOT_RUN':r.error?'FAIL':r.status===0?'PASS':'FAIL',reason:r.error?.code||undefined,stdout:r.stdout||'',stderr:r.stderr||''};});result={status:runs.some(x=>x.status==='FAIL')?'FAIL':runs.some(x=>x.status==='NOT_RUN')?'NOT_RUN':'PASS',runs};}laneResults[lane]=result;}
const argv=process.argv.slice(2),scope=argv.includes('--core')?'core':'all',args=argv.filter(a=>a!=='--core'),syntheticOnly=args.length===0||(args.length===1&&args[0]==='--synthetic');let evidence={},release=null;
if(!syntheticOnly){
  if(args.length!==6||args[0]!=='--manifest'||args[2]!=='--package'||args[4]!=='--evidence')throw Error('Strict usage: node run-52.cjs [--core] --manifest release.json --package plugin.zip --evidence evidence.json');
  release=JSON.parse(fs.readFileSync(args[1],'utf8'));
  const actualHash=crypto.createHash('sha256').update(fs.readFileSync(args[3])).digest('hex');
  if(actualHash!==release.packageSha256)throw Error('Release package SHA256 mismatch');
  const version=fs.readFileSync(path.join(__dirname,'../sparksprint-consent-manager.php'),'utf8').match(/\* Version:\s*(\d+\.\d+\.\d+)/)?.[1];
  if(version!==release.version)throw Error('Release version mismatch');
  const git=spawnSync('git',['rev-parse','HEAD'],{cwd:__dirname,encoding:'utf8'});
  if(git.status!==0||git.stdout.trim()!==release.commit)throw Error('Release commit does not match checkout');
  const dirty=spawnSync('git',['status','--porcelain','--untracked-files=normal','--','.'],{cwd:path.join(__dirname,'..'),encoding:'utf8'});
  if(dirty.status!==0||dirty.stdout.trim())throw Error('Release plugin checkout contains uncommitted changes');
  evidence=validateEvidence(JSON.parse(fs.readFileSync(args[5],'utf8')),release,ids);
}
async function main(){const report=await Promise.all(contracts.map(async c=>{let synthetic={status:'NOT_RUN',reason:'requires mapped lane or independent environment'};if(c.synthetic&&(scope==='all'||isCore(c.id))){try{await c.synthetic();synthetic={status:'PASS'};}catch(err){synthetic={status:'FAIL',reason:err.message};}}const e=evidence[c.id],lanes=Object.fromEntries(c.lanes.map(l=>[l,laneResults[l].status]));const regression=synthetic.status==='FAIL'||Object.values(lanes).includes('FAIL');return {id:c.id,requirement:c.requirement,expectedEvidence:c.evidence,sources:c.sources,synthetic,lanes,independentEvidence:e||null,status:resultStatus(synthetic,lanes,e),note:regression?'Individual or mapped lane failed; inspect the current results.':!e?'No independent production evidence supplied.':undefined};}));
const counts=Object.fromEntries(['PASS','FAIL','PARTIAL','OFF','NOT_TESTED'].map(s=>[s,report.filter(r=>r.status===s).length]));
const byScope=Object.fromEntries([['cookieCore',report.filter(r=>isCore(r.id))],['providers',report.filter(r=>!isCore(r.id))]].map(([name,rows])=>[name,{total:rows.length,counts:Object.fromEntries(['PASS','FAIL','PARTIAL','OFF','NOT_TESTED'].map(s=>[s,rows.filter(r=>r.status===s).length]))}]));
console.log(JSON.stringify({timestamp:new Date().toISOString(),scope:syntheticOnly?'candidate-qualification only':'production-acceptance',gateScope:scope,release,counts,byScope,report,laneResults},null,2));
process.exitCode=gateDecision(report,laneResults,syntheticOnly,scope)?0:1;}
main().catch(err=>{console.error(err);process.exitCode=1;});

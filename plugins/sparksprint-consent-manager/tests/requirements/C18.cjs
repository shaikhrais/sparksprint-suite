// Independently executable acceptance contract; no runtime duplication.
const {assert,CATS,fixture,choice,ga4}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C18",
  "requirement": "Consent receipt failure cannot grant tracking",
  "evidence": "unit and live",
  "lanes": [
    "records",
    "wordpress"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports=Object.freeze({...contract,async synthetic(){
 const tick=()=>new Promise(resolve=>setImmediate(resolve));
 for(const fetch of [()=>Promise.reject(Error('fixture offline')),()=>Promise.resolve({ok:false}),()=>Promise.resolve({ok:true,json:async()=>({success:false})})]){
  const f=fixture({recordFetch:fetch});f.click('accept');assert.equal(f.stored(),null);await tick();assert.equal(f.stored(),null);assert.equal(f.states.statistics,'deny');assert.equal(f.scripts.length,0);assert.match(f.nodes.status.textContent,/could not be recorded/);
 }
 const success=()=>Promise.resolve({ok:true,json:async()=>({success:true,data:{recorded:true}})});const granted=fixture({recordFetch:success});granted.click('accept');assert.equal(granted.stored(),null);await tick();assert.equal(granted.stored().statistics,true);
 let resolve;const race=fixture({recordFetch:()=>new Promise(r=>{resolve=r;})});race.click('accept');const earlier=resolve;race.click('reject');assert.equal(race.stored().statistics,false);earlier({ok:true,json:async()=>({success:true,data:{recorded:true}})});await tick();assert.equal(race.stored().statistics,false);
 let finish;const mixed=fixture({initial:JSON.stringify(choice({statistics:true})),recordFetch:()=>new Promise(r=>{finish=r;})});mixed.nodes.statistics.checked=false;mixed.nodes.marketing.checked=true;mixed.click('save');assert.equal(mixed.states.statistics,'deny');assert.equal(mixed.stored().statistics,false);assert.equal(mixed.stored().marketing,false);assert.equal(mixed.w['ga-disable-'+ga4],true);finish({ok:true,json:async()=>({success:true,data:{recorded:true}})});await tick();assert.equal(mixed.stored().marketing,true);
}});

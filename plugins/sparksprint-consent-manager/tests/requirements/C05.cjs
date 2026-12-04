// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C05",
  "requirement": "Marketing-only excludes analytics",
  "evidence": "UI & network",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice({marketing:true}))});assert.equal(f.stored().marketing,true);assert.equal(f.scripts.length,0);assert.equal(f.states.statistics,'deny');}});

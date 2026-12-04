// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C04",
  "requirement": "Statistics-only grants statistics, denies marketing",
  "evidence": "UI cookie flags",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture();f.nodes.statistics.checked=true;f.click('save');assert.equal(f.stored().statistics,true);assert.equal(f.stored().marketing,false);}});

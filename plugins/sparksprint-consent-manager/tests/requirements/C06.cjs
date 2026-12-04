// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C06",
  "requirement": "Preference-only excludes statistics/marketing",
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
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice({preferences:true}))});assert.equal(f.states.preferences,'allow');assert.equal(f.states.statistics,'deny');assert.equal(f.states.marketing,'deny');assert.equal(f.scripts.length,0);}});

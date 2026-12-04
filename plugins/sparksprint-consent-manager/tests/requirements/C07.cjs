// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C07",
  "requirement": "Reload retains every choice",
  "evidence": "independent browser",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){for(const values of [{},{preferences:true},{statistics:true},{marketing:true},{preferences:true,statistics:true,marketing:true}]){const f=fixture({initial:JSON.stringify(choice(values))});for(const c of CATS)assert.equal(f.states[c],values[c]?'allow':'deny');}}});

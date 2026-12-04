// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C02",
  "requirement": "Reject all stores explicit deny",
  "evidence": "cookie and UI",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture();f.click('reject');for(const c of CATS)assert.equal(f.stored()[c],false);assert.equal(f.nodes.panel.hidden,true);}});

// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C32",
  "requirement": "GA4 expected stream and sanitized page location/referrer",
  "evidence": "network metadata / DebugView with synthetic values",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice())});const config=f.w.dataLayer.find(c=>c[0]==='config');assert.equal(config[1],ga4);assert.equal(config[2].page_location,'https://'+host+'/public/');assert.equal(config[2].page_referrer,'');}});

// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C25",
  "requirement": "Accept all loads one GA4 tag and actual expected event",
  "evidence": "desktop/mobile",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice())});assert.equal(f.scripts.length,1);assert.equal(f.w.dataLayer.filter(c=>c[0]==='config').length,1);}});

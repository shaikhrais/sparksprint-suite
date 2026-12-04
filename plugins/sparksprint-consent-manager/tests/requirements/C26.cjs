// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C26",
  "requirement": "Withdrawal disables GA4 in current document; no new optional requests after completed transition",
  "evidence": "record request initiation phase & subsequent documents",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice())});f.click('reject');assert.equal(f.w['ga-disable-'+ga4],true);assert.equal(f.stored().statistics,false);}});

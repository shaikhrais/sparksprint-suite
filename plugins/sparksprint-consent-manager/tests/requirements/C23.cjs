// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C23",
  "requirement": "GA4 stats-only one loader, one expected measurement",
  "evidence": "desktop/mobile; stream ID/event name",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice({statistics:true}))});assert.equal(f.scripts.length,1);assert.equal(f.w.dataLayer.filter(c=>c[0]==='config').length,1);}});

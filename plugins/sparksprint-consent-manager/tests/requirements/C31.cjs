// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C31",
  "requirement": "Google signals/ad_personalization/ad_user_data/ad_storage denied in GA-only mode",
  "evidence": "Tag Assistant",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice())});for(const command of f.w.dataLayer.slice(0,2))for(const k of ['ad_storage','ad_user_data','ad_personalization'])assert.equal(command[2][k],'denied');}});

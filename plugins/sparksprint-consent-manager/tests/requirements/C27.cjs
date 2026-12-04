// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C27",
  "requirement": "Known GA4 local cookies deleted using exact domain/path after withdrawal",
  "evidence": "cookie metadata only",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice()),seedGA:true});f.click('reject');for(const c of f.jar.values())assert.ok(!/^_ga(?:_|$)/.test(c.name));}});

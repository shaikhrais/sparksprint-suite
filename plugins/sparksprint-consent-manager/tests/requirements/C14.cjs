// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C14",
  "requirement": "Consent cookie host-only, Secure, SameSite, Path=/, expiry",
  "evidence": "browser cookie metadata",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture();f.click('reject');const raw=f.writes.find(x=>x.startsWith(f.config.cookie+'='));assert.match(raw,/Path=\/; Max-Age=15552000; SameSite=Lax; Secure$/);assert.ok(!raw.includes('Domain='));}});

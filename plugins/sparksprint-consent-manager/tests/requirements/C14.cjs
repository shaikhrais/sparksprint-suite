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
module.exports = Object.freeze({...contract, synthetic(){const f=fixture();f.click('reject');const raw=f.writes.find(x=>x.startsWith(f.config.cookie+'='));const match=raw.match(/Path=\/; Max-Age=(\d+); SameSite=Lax; Secure$/);assert.ok(match,'cookie attributes');const remaining=Number(match[1]);assert.ok(remaining>=15551999&&remaining<=15552000,'immediate write rounds down, never extends lifetime');assert.ok(!raw.includes('Domain='));}});

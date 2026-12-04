// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C28",
  "requirement": "Necessary login/cart/CF7 state preserved after withdrawal",
  "evidence": "synthetic operations",
  "lanes": [
    "browser",
    "wordpress"
  ],
  "sources": [
    "https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic",
    "https://datatracker.ietf.org/doc/html/rfc6265"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice()),seedGA:true});f.click('reject');for(const [name,value] of Object.entries(essential))assert.equal(f.jar.get(name+'||/').value,value,name);}});

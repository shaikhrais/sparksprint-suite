// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C10",
  "requirement": "Wrong policy version prompts anew",
  "evidence": "unit and anonymous browser",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){denied(fixture({initial:JSON.stringify({...choice(),policy:'previous'}),seedGA:true}));}});

// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C12",
  "requirement": "Storage unavailable denies trackers and explains failure",
  "evidence": "unit and browser",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){for(const mode of ['blocked','throw','getthrow']){const f=fixture({mode});f.click('accept');denied(f);assert.match(f.nodes.status.textContent,/could not be saved/);}const prior=choice({});prior.at-=60;prior.until-=60;const unchanged=fixture({initial:JSON.stringify(prior),mode:'blocked'});unchanged.click('reject');assert.match(unchanged.nodes.status.textContent,/could not be saved/);assert.equal(unchanged.reloads(),0);}});

// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C08",
  "requirement": "Reopen and change permission without login",
  "evidence": "keyboard and pointer",
  "lanes": [
    "consent",
    "browser"
  ],
  "sources": [
    "https://datatracker.ietf.org/doc/html/rfc6265",
    "https://wordpress.org/plugins/wp-consent-api/"
  ]
};
module.exports = Object.freeze({...contract, synthetic(){const f=fixture({initial:JSON.stringify(choice({statistics:true}))});assert.equal(f.nodes.panel.hidden,true);f.click('reopen');assert.equal(f.nodes.panel.hidden,false);f.click('reject');assert.equal(f.stored().statistics,false);}});

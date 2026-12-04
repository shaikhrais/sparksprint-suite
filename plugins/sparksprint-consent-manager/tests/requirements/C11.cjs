// Independently executable acceptance contract; no runtime duplication.
const {assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied}=require('../requirements-fixture.cjs');
const contract = {
  "id": "C11",
  "requirement": "Malformed, truncated, invalid category, future timestamp fail closed",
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
module.exports = Object.freeze({...contract, synthetic(){for(const raw of ['not-json','{',JSON.stringify({...choice(),statistics:'true'}),JSON.stringify({...choice(),at:now+120}),JSON.stringify({...choice(),unknown:'fixture'}),JSON.stringify({...choice(),receipt:'bad'}),JSON.stringify({...choice(),receipt:null}),JSON.stringify({...choice(),at:now+0.5})])denied(fixture({initial:raw}));}});

const assert=require('node:assert/strict');
const {cookieMetadata,requestMetadata,domainMatch,ROUTES}=require('../tools/browser-inventory.cjs');
const synthetic={name:'_ga',value:'never-retained',domain:'sparksprint.ca',path:'/',secure:true,httpOnly:false,sameSite:'Lax',expires:43210};
const x=cookieMetadata(synthetic);assert.equal(x.category,'statistics');assert.equal(x.expiry,43210);assert.equal(JSON.stringify(x).includes('never-retained'),false);
assert.equal(cookieMetadata({...synthetic,name:'sscm_choice_v1'}).category,'necessary');assert.equal(cookieMetadata({...synthetic,name:'mystery'}).category,'unclassified');assert.equal(cookieMetadata({...synthetic,name:'<invalid>'}),null);
const req=requestMetadata('https://www.google-analytics.com/g/collect?email=synthetic-invalid','fetch');assert.equal(req.category,'statistics');assert.equal(JSON.stringify(req).includes('synthetic-invalid'),false);assert.equal(requestMetadata('https://sparksprint.ca/contact-us/','document'),null);assert.equal(requestMetadata('https://example.invalid/?value=hidden','image').category,'unclassified');assert.equal(domainMatch('notgoogle-analytics.com','google-analytics.com'),false);assert.ok(ROUTES.every(x=>!/(?:account|checkout|cart|staff|portal|wp-admin)/.test(x)));
console.log('PASS: dynamic inventory metadata only, classification, route limits and no values.');

const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../assets/consent.js'), 'utf8');
const id = 'G-ABC1234567';
const key = 'sparksprint-analytics:notice-v1:' + id;
const allowed = () => JSON.stringify({choice:'allowed', expires:Date.now() + 100000});

function stub(config = {}) {
  let storage = new Map(Object.entries(config.storage || {}));
  let session = new Map();
  let handlers = {};
  let calls = [];
  let cookies = [];
  let reloads = 0;
  function el(dataset = {}) {
    return {
      hidden:true, dataset, attributes:{}, handlers:{}, textContent:'',
      setAttribute(k,v){this.attributes[k]=v;},
      addEventListener(name,fn){this.handlers[name]=fn;},
      focus(){},
      click(){this.handlers.click?.();},
      remove(){this.removed=true;},
    };
  }
  const ids = {
    'ssga-controls':el({id:config.id || id, paths:JSON.stringify(config.paths || ['/','/services/']), eligible:config.eligible === false ? '0' : '1'}),
    'ssga-panel':el(), 'ssga-status':el(), 'ssga-settings':el(), 'ssga-accept':el(), 'ssga-decline':el(),
  };
  const document = {
    readyState: config.readyState || 'complete',
    getElementById(name){return ids[name];},
    querySelectorAll(){return config.scripts || [];},
    createElement(tag){assert.equal(tag,'script'); return el();},
    head:{appendChild(script){calls.push(script);}},
    get cookie(){return config.cookie || '';},
    set cookie(value){cookies.push(value);},
  };
  const window = {
    location: {
      protocol:'https:', origin:'https://example.test', hostname:'example.test',
      pathname:'/services/', search:'', hash:'', ...config.location,
      reload(){reloads++;}
    },
    localStorage:{
      getItem(k){if(config.denyRead) throw Error('blocked'); return storage.get(k) ?? null;},
      setItem(k,v){if(config.denyWrite) throw Error('blocked'); storage.set(k,v);},
      removeItem(k){if(config.denyRemove) throw Error('blocked'); storage.delete(k);},
    },
    sessionStorage:{
      getItem(k){if(config.denySession) throw Error('blocked'); return session.get(k) ?? null;},
      setItem(k,v){if(config.denySession) throw Error('blocked'); session.set(k,v);},
      removeItem(k){if(config.denySession) throw Error('blocked'); session.delete(k);},
    },
    setTimeout(fn){this.expiryCallback=fn; return 1;},
    clearTimeout(){this.expiryCallback=null;},
    addEventListener(name,fn){handlers[name]=fn;},
    ...config.window,
  };
  const context = vm.createContext({window,document,URL,Date});
  vm.runInContext(source, context);
  return {
    config, window, document, ids, calls, cookies, storage, handlers, reloads:()=>reloads,
    accept:()=>ids['ssga-accept'].click(), decline:()=>ids['ssga-decline'].click(),
    script:()=>calls[0],
    commands:()=>JSON.parse(JSON.stringify(Array.from(window.dataLayer || [], x => Array.from(x)))),
  };
}

test('first visit stays local and shows the choice; denial does not create a tag', () => {
  const s = stub();
  assert.equal(s.calls.length, 0);
  assert.equal(s.window.gtag,undefined);
  assert.equal(s.ids['ssga-panel'].hidden,false);
  s.decline();
  assert.equal(s.calls.length,0);
  assert.equal(JSON.parse(s.storage.get(key)).choice,'declined');
});

test('affirmative consent starts one tag and sends only a safe, explicit page view', () => {
  const s=stub();
  s.accept(); s.accept();
  assert.equal(s.calls.length,1);
  assert.equal(s.script().src,'https://www.googletagmanager.com/gtag/js?id=' + id);
  assert.equal(s.script().referrerPolicy,'no-referrer');
  const cmd=s.commands();
  assert.equal(cmd[0][0],'consent');
  assert.equal(cmd[0][1],'default');
  assert.equal(cmd[0][2].analytics_storage,'denied');
  assert.equal(cmd[1][2].analytics_storage,'granted');
  assert.equal(cmd[1][2].ad_storage,'denied');
  assert.equal(cmd[1][2].ad_user_data,'denied');
  assert.equal(cmd[1][2].ad_personalization,'denied');
  const ga=cmd.find(x=>x[0]==='config')[2];
  assert.equal(ga.send_page_view,false);
  assert.equal(ga.allow_google_signals,false);
  assert.equal(ga.allow_ad_personalization_signals,false);
  assert.equal(ga.page_referrer,'');
  assert.equal(ga.page_location,'https://example.test/services/');
  assert.equal(ga.page_title,'Public page');
  assert.equal(cmd.filter(x=>x[0]==='event'&&x[1]==='page_view').length,1);
});

test('remembered consent starts one tag; withdrawal disables and reloads safely', () => {
  const s=stub({storage:{[key]:allowed()}, cookie:'ssga_ga=123; ssga_ga_ABC=456; _ga=other; session_id=keep'});
  assert.equal(s.calls.length,1);
  s.decline();
  assert.equal(s.window['ga-disable-'+id],true);
  assert.equal(s.reloads(),1);
  assert.equal(s.script().removed,true);
  assert.equal(JSON.parse(s.storage.get(key)).choice,'declined');
  assert.ok(s.cookies.every(x=>x.startsWith('ssga_')));
  assert.equal(s.cookies.length,4);
});

test('pending, stale and invalid preferences fail closed', () => {
  for (const value of [undefined,'invalid JSON',JSON.stringify({choice:'allowed',expires:0}),JSON.stringify({choice:'allowed',expires:Date.now()+9999999999999})]) {
    const s=stub({storage:value===undefined?{}:{[key]:value}});
    assert.equal(s.calls.length,0);
  }
});

test('existing Google setup prevents duplicate loading even after consent', () => {
  for (const options of [
    {window:{dataLayer:[]}},
    {window:{gtag: ()=>{}}},
    {scripts:[{src:'https://www.googletagmanager.com/gtm.js?id=GTM-EXISTING'}]},
    {scripts:[{src:'https://www.google-analytics.com/analytics.js'}]},
  ]) {
    const s=stub(options);
    s.accept();
    assert.equal(s.calls.length,0);
    assert.match(s.ids['ssga-status'].textContent,/separate analytics integration/);
  }
});

test('ineligible routes, insecure pages, query/hash and unreviewed paths never request a tag', () => {
  for (const opts of [
    {eligible:false}, {paths:['/']}, {location:{search:'?email=test@example.test'}},
    {location:{hash:'#private'}}, {location:{protocol:'http:'}}, {id:'not-a-GA4-id'},
  ]) {
    const s=stub({...opts,storage:{[key]:allowed()}});
    assert.equal(s.calls.length,0);
  }
});

test('storage unavailable blocks consent', () => {
  const s=stub({denyRead:true,denyWrite:true});
  s.accept();
  assert.equal(s.calls.length,0);
  assert.match(s.ids['ssga-status'].textContent,/could not save/);
});

test('withdrawal in another tab disables an already loaded tag', () => {
  const s=stub({storage:{[key]:allowed()}});
  s.storage.set(key,JSON.stringify({choice:'declined',expires:Date.now()+100000}));
  s.handlers.storage({key});
  assert.equal(s.window['ga-disable-'+id],true);
  assert.equal(s.reloads(),1);
});

test('failed persistent withdrawal does not reload into prior affirmative preference', () => {
  const s=stub({storage:{[key]:allowed()},denyWrite:true,denyRemove:true,denySession:true});
  s.decline();
  assert.equal(s.window['ga-disable-'+id],true);
  assert.equal(s.reloads(),0);
  assert.match(s.ids['ssga-status'].textContent,/may not retain/);
});

test('saved preference does not cause loading before page and existing-tag initializers complete', () => {
  const s=stub({storage:{[key]:allowed()},readyState:'loading'});
  assert.equal(s.calls.length,0);
  assert.equal(s.ids['ssga-controls'].hidden,true);
  s.window.dataLayer=[];
  s.handlers.load();
  assert.equal(s.calls.length,0);
});

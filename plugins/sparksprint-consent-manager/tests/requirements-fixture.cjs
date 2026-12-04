const assert=require('node:assert/strict');
const {decision,run}=require('../assets/consent.js');
const CATS=['preferences','statistics','marketing'],policy='test-policy',days=180,host='example.test',ga4='G-FIXTURE123';
const now=Math.floor(Date.now()/1000),choice=(values={preferences:true,statistics:true,marketing:true})=>decision(policy,days,values,now);
const essential={wordpress_logged_in_fixture:'auth-sentinel',wp_woocommerce_session_fixture:'cart-sentinel',woocommerce_cart_hash:'cart-hash-sentinel',cf7_fixture:'form-sentinel',unrelated_cookie:'keep-sentinel'};
function fixture({initial,mode='ok',gpc=false,trackerContext=true,pathname='/public/',seedGA=false,recordFetch=null}={}){
 const nodes=Object.fromEntries(['root','panel','reopen','categories','customise','save','status','accept','reject',...CATS].map(id=>[id,{hidden:true,checked:false,textContent:'',events:{},setAttribute(){},focus(){},addEventListener(name,fn){this.events[name]=fn;}}]));
 const jar=new Map(),writes=[],scripts=[],states={},config={ga4,cookie:'sscm_fixture',policy,days,trackerContext};
 const put=(name,value,domain='',path='/')=>jar.set(name+'|'+domain+'|'+path,{name,value,domain,path});
 for(const [name,value] of Object.entries(essential))put(name,value);
 if(initial!==undefined)put(config.cookie,encodeURIComponent(initial));
 if(seedGA)for(const name of ['_ga','_ga_'+ga4.slice(2)]){put(name,'ga-fixture');put(name,'legacy-fixture',host);}
 const d={getElementById:id=>nodes[id.replace(/^sscm-/,'')],querySelector:()=>scripts.length?scripts[0]:null,createElement:()=>({}),head:{appendChild:s=>scripts.push(s)}};
 Object.defineProperty(d,'cookie',{get(){if(mode==='getthrow')throw Error('Cookie read denied');return [...jar.values()].map(c=>c.name+'='+c.value).join('; ');},set(input){writes.push(input);if(mode==='throw'||mode==='getthrow')throw new Error('Synthetic cookie storage denied');if(mode==='blocked')return;const [pair,...rest]=input.split(';'),at=pair.indexOf('='),name=pair.slice(0,at),value=pair.slice(at+1);const attrs=Object.fromEntries(rest.map(x=>{const [k,...v]=x.trim().split('=');return [k.toLowerCase(),v.join('=')];}));const domain=(attrs.domain||'').replace(/^\./,''),path=attrs.path||'/';if(attrs['max-age']==='0')jar.delete(name+'|'+domain+'|'+path);else put(name,value,domain,path);}});
 let reloads=0;const w={navigator:{globalPrivacyControl:gpc},location:{hostname:host,protocol:'https:',origin:'https://'+host,pathname,reload(){reloads++;}},wp_set_consent(c,v){states[c]=v;},wp_has_consent:c=>states[c]==='allow'};
 if(recordFetch){config.record={url:'/wp-admin/admin-ajax.php',nonce:'fixture'};w.crypto={getRandomValues(a){a.fill(7)}};w.fetch=recordFetch;}
 run(w,d,config);return {w,d,jar,writes,scripts,states,config,nodes,reloads:()=>reloads,click:id=>nodes[id].events.click(),stored:()=>{const val=jar.get(config.cookie+'||/');return val?JSON.parse(decodeURIComponent(val.value)):null;}};
}
function denied(f){assert.equal(f.scripts.length,0);assert.equal(f.w['ga-disable-'+ga4],true);for(const c of CATS)assert.equal(f.states[c],'deny',c);assert.equal(f.nodes.panel.hidden,false);}

module.exports={assert,decision,run,CATS,policy,days,host,ga4,now,choice,essential,fixture,denied};

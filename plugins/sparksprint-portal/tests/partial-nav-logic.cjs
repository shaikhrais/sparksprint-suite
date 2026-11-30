'use strict';
// Dependency-free policy and asynchronous-navigation fixtures. The browser fixture
// exercises the same production script in a real DOM when Chromium is available.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../assets/partial-nav.js'),'utf8');
const instrumented=source.replace(/\}\)\(\);\s*$/, 'globalThis.testApi={destination,filterUrl,filterForm,sameResource,noticeInput,navigate,isDirty:()=>dirty};})();');
assert.notEqual(instrumented,source,'fixture exposes lexical helpers only in its isolated VM');
const origin='https://example.test',start=origin+'/?ss_portal=admin&ss_workspace=overview';
function element(props={}){
 const attrs=new Set(props.attrs||[]);return Object.assign({_inside:true,tagName:'INPUT',type:'hidden',name:'',value:'',
  hasAttribute:k=>attrs.has(k),getAttribute:k=>null,closest:()=>null,contains:o=>!!o?._inside,querySelector:()=>null,
  querySelectorAll:()=>[],setAttribute(){},removeAttribute(){},focus(){}},props);
}
function scenario(options={}){
 const calls={assigned:[],reloaded:0,pushed:[],replaceState:[],go:[],confirm:[],replacements:[],fetches:[],scroll:[],ready:0};
 const location={origin,href:options.start||start,assign:u=>calls.assigned.push(u),reload:()=>calls.reloaded++};
 const history={state:null,replaceState(state,title,url){this.state=state;calls.replaceState.push(url);location.href=url;},pushState(state,title,url){this.state=state;calls.pushed.push(url);location.href=url;},go:delta=>calls.go.push(delta)};
 const makeContent=(workspace='overview',session='one')=>element({dataset:{ssPartialSession:session,ssPartialWorkspace:workspace,ssPartialGetKeys:'ss_filter_status ss_report_period ss_token ss_action ss_password ss_signature ss_checkout'},
  querySelector:selector=>selector==='.ss-app-title'?element():null,
  replaceWith:node=>calls.replacements.push(node)});
 const content=makeContent(),shell=element({querySelector:()=>content,append(){},addEventListener(){}});
 const document={querySelector:()=>shell,createElement:()=>element(),activeElement:element({id:'filter'}),title:'start',importNode:node=>node,dispatchEvent:()=>calls.ready++,getElementById:()=>null};
 let replacement=makeContent(),responseBody='';
 class DOMParser{parseFromString(){return {querySelector:()=>replacement,querySelectorAll:()=>[],title:'result'};}}
 class FormData{constructor(form){this.entries=form.entries.slice();}append(k,v){this.entries.push([k,v]);}[Symbol.iterator](){return this.entries[Symbol.iterator]();}}
 const window={scrollX:5,scrollY:60,scrollTo:(x,y)=>calls.scroll.push([x,y]),confirm:message=>{calls.confirm.push(message);return options.confirm===true;},addEventListener(){}};
 const fetch=async(url,config)=>{calls.fetches.push({url,config});if(options.fetch)return options.fetch(url,config);return {ok:true,url,text:async()=>responseBody};};
 const context=vm.createContext({URL,URLSearchParams,Set,location,history,document,window,DOMParser,FormData,fetch,AbortController,Event:class{constructor(type){this.type=type;}},console});
 vm.runInContext(instrumented,context);
 return {api:context.testApi,calls,location,content,document,makeContent,set replacement(value){replacement=value;}};
}
function form(fields,entries,opts={}){
 const attrs=opts.attrs??['data-ss-partial-get'];
 const f=element({tagName:'FORM',attrs,action:opts.action??origin+'/',target:opts.target??'',enctype:opts.enctype??'application/x-www-form-urlencoded',elements:fields,entries,
  getAttribute:k=>k==='method'?(opts.method??'get'):null});
 fields.forEach(field=>field.form=f);return f;
}
const base=[['ss_portal','admin'],['ss_workspace','overview']];
function validFilter(extra=[]) {const entries=[...base,...extra];return form(entries.map(([name,value])=>element({name,value})),entries);}
const first=scenario(),a=first.api;
assert.equal(a.destination(new URL(start)),'overview');
assert.equal(a.destination(new URL(start+'&ss_filter_status=active')),'overview');
for(const route of [start+'&unknown=1',start+'&ss_token=1',start+'&ss_action=send',start+'&ss_signature=sign',start+'&ss_checkout=pay',start+'&ss_filter_status=all&ss_filter_status=active',start+'&ss_filter_status='+('x'.repeat(257)),start+'&ss_filter_status=%00',origin+'/?ss_portal=1',origin+'/?ss_portal=admin&ss_workspace=customer','https://external.invalid/?ss_portal=admin',origin+'/checkout?ss_portal=admin'])assert.equal(a.destination(new URL(route)),null,route);
assert.equal(a.filterUrl(validFilter([['ss_filter_status','active']]),null).href,start+'&ss_filter_status=active');
const named=validFilter(),submitter=element({tagName:'BUTTON',type:'submit',name:'ss_report_period',value:'month',form:named});named.elements.push(submitter);
assert.equal(a.filterUrl(named,submitter).searchParams.get('ss_report_period'),'month');
const native=[form([],base,{method:'post'}),form([],base,{attrs:[]}),form([],base,{action:'https://external.invalid/'}),form([],base,{target:'_blank'}),form([],base,{enctype:'multipart/form-data'}),form([element({type:'file'})],base),form([element({type:'password'})],base),form([element({tagName:'TEXTAREA'})],base),form([element({name:'unknown'})],base),form([element({name:'ss_token'})],base),form([element({attrs:['formmethod']})],base),form([],base,{attrs:['data-ss-partial-get','novalidate']}),form([],[]),form([],base.concat([['ss_filter_status','active'],['ss_filter_status','all']])),form([],base.concat([['ss_filter_status',{}]]))];
for(const item of native)assert.equal(a.filterUrl(item,null),null);
assert.equal(a.sameResource(new URL(start+'#one'),new URL(origin+'/?ss_workspace=overview&ss_portal=admin#two')),true);
assert.equal(a.sameResource(new URL(start),new URL(start+'&ss_filter_status=active')),false);
a.noticeInput({target:validFilter([['ss_filter_status','active']]).elements[2]});assert.equal(a.isDirty(),false);
a.noticeInput({target:form([element({name:'name',type:'text'})],[],{method:'post'}).elements[0]});assert.equal(a.isDirty(),true);
(async()=>{
 await a.navigate(new URL(start+'&ss_filter_status=active'));
 assert.equal(first.calls.confirm.length,1);assert.equal(first.calls.fetches.length,0);assert.equal(first.calls.replacements.length,0);
 const normal=scenario();await normal.api.navigate(new URL(start+'&ss_filter_status=active'));
 assert.equal(normal.calls.fetches.length,1);assert.equal(normal.calls.fetches[0].config.method,'GET');assert.equal(normal.calls.fetches[0].config.credentials,'same-origin');assert.equal(normal.calls.fetches[0].config.cache,'no-store');assert.equal(normal.calls.replacements.length,1);assert.equal(normal.calls.pushed.length,1);assert.equal(normal.calls.ready,1);
 await normal.api.navigate(new URL(normal.location.href),'refresh');assert.equal(normal.calls.pushed.length,1);assert.deepEqual(normal.calls.scroll.slice(-1),[[5,60]]);
 const identity=scenario();identity.replacement=identity.makeContent('overview','other');await identity.api.navigate(new URL(start+'&ss_filter_status=active'));assert.equal(identity.calls.assigned.length,1);assert.equal(identity.calls.replacements.length,0);
 const queryMismatch=scenario({fetch:async(url)=>({ok:true,url:start,text:async()=>''})});await queryMismatch.api.navigate(new URL(start+'&ss_filter_status=active'));assert.equal(queryMismatch.calls.assigned.length,1);assert.equal(queryMismatch.calls.replacements.length,0);
 let unblock;const delayed=scenario({fetch:async(url)=>{await new Promise(resolve=>unblock=resolve);return {ok:true,url,text:async()=>''};}});
 const pending=delayed.api.navigate(new URL(start+'&ss_filter_status=active'));delayed.api.noticeInput({target:form([element({name:'name',type:'text'})],[],{method:'post'}).elements[0]});unblock();await pending;
 assert.equal(delayed.calls.confirm.length,1);assert.equal(delayed.calls.replacements.length,0);assert.equal(delayed.calls.assigned.length,0);
 let failResponse;const delayedFailure=scenario({fetch:async()=>{await new Promise(resolve=>failResponse=resolve);return {ok:false,url:start,text:async()=>''};}});
 const failing=delayedFailure.api.navigate(new URL(start+'&ss_filter_status=active'));delayedFailure.api.noticeInput({target:form([element({name:'edit',type:'text'})],[],{method:'post'}).elements[0]});failResponse();await failing;
 assert.equal(delayedFailure.calls.confirm.length,1);assert.equal(delayedFailure.calls.assigned.length,0,'failed fetch does not destroy late edit');
 let unblockFirst;let n=0;const raced=scenario({fetch:async(url)=>{if(++n===1)await new Promise(resolve=>unblockFirst=resolve);return {ok:true,url,text:async()=>''};}});
 const old=raced.api.navigate(new URL(start+'&ss_filter_status=active'));const recent=raced.api.navigate(new URL(start+'&ss_report_period=month'));await recent;unblockFirst();await old;
 assert.equal(raced.calls.replacements.length,1);assert.equal(new URL(raced.location.href).searchParams.get('ss_report_period'),'month');assert.equal(raced.calls.fetches[0].config.signal.aborted,true);
 const off=scenario({start:origin+'/?ss_portal=admin&ss_signature=unsafe'});assert.equal(off.api,undefined);assert.equal(off.calls.replaceState.length,0);
 console.log('Partial navigation: dependency-free policy, dirty guard, query/session checks, refresh and asynchronous supersession passed.');
})().catch(error=>{console.error(error);process.exitCode=1;});

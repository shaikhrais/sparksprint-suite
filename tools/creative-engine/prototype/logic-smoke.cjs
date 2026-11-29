'use strict';
// Offline JS wiring smoke only: actual Chromium binary is unavailable in this environment.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const html=fs.readFileSync(__dirname+'/index.html','utf8');
const script=html.slice(html.indexOf('<script>')+8,html.lastIndexOf('</script>'));
const keys=[...html.matchAll(/data-key="([^"]+)"/g)].map(x=>x[1]);
const draws=[];const ctx=new Proxy({},{
  get(t,p){if(p==='measureText')return txt=>({width:String(txt).length*11});if(p==='createRadialGradient')return ()=>({addColorStop(){}});if(p==='fillText')return (...a)=>draws.push(a);if(p in t)return t[p];return ()=>{};},
  set(t,p,v){t[p]=v;return true;}
});
const elements=new Map();
function make(id){return {id,value:'',textContent:'',dataset:{key:id},listeners:{},width:1080,height:1080,disabled:false,addEventListener(type,fn){this.listeners[type]=fn;},fire(type){return this.listeners[type]({target:this});},click(){return this.fire('click');}};}
const get=id=>{if(!elements.has(id))elements.set(id,make(id));return elements.get(id);};
get('canvas').getContext=()=>ctx;
get('canvas').toBlob=(fn,type)=>fn(new Blob(['fake bytes for control branch only'],{type:type==='image/webp'?'image/png':type}));
let exported=[],nextId=1;
const urls={createObjectURL(blob){exported.push(blob);return 'blob:'+exported.length;},revokeObjectURL(){}};
const sandbox={document:{getElementById:get,querySelectorAll:()=>keys.map(get),createElement:()=>({click(){}})},Blob,URL:urls,
 console,performance:{now:()=>1000},requestAnimationFrame:()=>nextId++,cancelAnimationFrame(){},setTimeout(){}};
vm.runInNewContext(script,sandbox);
(async()=>{
await Promise.resolve();await Promise.resolve();assert.equal(get('jpeg').disabled,false);assert.equal(get('webp').disabled,true);assert.equal(get('webm').disabled,true);assert.match(get('exportSupport').textContent,/WebP unavailable/);
assert.match(get('rendererStatus').textContent,/Adapter will refuse/);
assert.equal(get('canvas').width,1080);assert.equal(get('canvas').height,1080);assert.ok(draws.find(d=>String(d[0]).includes('SparkSprint Media')));
get('format').value='story';get('format').fire('input');assert.equal(get('canvas').height,1920);
get('platformPreset').value='portrait';get('platformPreset').fire('change');assert.equal(get('canvas').height,1350);
get('format').value='custom';get('format').fire('input');get('customW').value='960';get('customH').value='1200';get('customApply').click();assert.equal(get('canvas').width,960);assert.equal(get('canvas').height,1200);
get('customW').value='961';get('customApply').click();assert.equal(get('canvas').width,960);assert.match(get('status').textContent,/Invalid custom size/);
get('headline').value='A fictional headline';get('headline').fire('input');assert.ok(draws.find(d=>String(d[0]).includes('fictional')));
get('duration').value='8';get('duration').fire('input');assert.equal(get('scrub').max,8);assert.equal(get('motionFact').textContent,'8 seconds');
get('scrub').value='1.5';get('scrub').fire('input');assert.equal(get('timeLabel').textContent,'1.5 / 8.0s');
get('play').click();assert.match(get('play').textContent,/Pause/);get('play').click();assert.match(get('play').textContent,/Play scene/);
await get('png').click();assert.equal(exported[0].type,'image/png');await get('jpeg').click();assert.equal(exported[1].type,'image/jpeg');
await get('webp').click();assert.equal(exported.length,2);assert.match(get('status').textContent,/Nothing downloaded/);
get('json').click();assert.equal(exported[2].type,'application/json');
const data=JSON.parse(await exported[2].text());assert.equal(data.schema,'sparksprint-creative-scene/1');assert.deepEqual(data.canvas,{width:960,height:1200});assert.equal(data.scene.headline,'A fictional headline');assert.equal(data.scene.duration,8);assert.equal(data.assets.logo,null);
get('headline').value='<literal> & text';get('headline').fire('input');get('replay').click();assert.equal(exported[3].type,'text/html');
const replay=await exported[3].text();assert.ok(!replay.includes('<literal>'));const match=replay.match(/<script id="scene-data" type="application\/json">([\s\S]*?)<\/script>/);assert.ok(match);const pdata=JSON.parse(match[1]);assert.equal(pdata.scene.headline,'<literal> & text');assert.match(replay,/Animation begins only when you press Play/);
const replayScript=replay.slice(replay.lastIndexOf('<script>')+8,replay.lastIndexOf('</script>'));new vm.Script(replayScript);
get('reset').click();get('rendererPreset').click();assert.match(get('rendererStatus').textContent,/settings match/);
get('font').value='serif';get('font').fire('input');assert.match(get('rendererStatus').textContent,/modern sans/);get('reset').click();assert.equal(get('canvas').height,1080);assert.equal(get('headline').value,'Turn attention into action.');
console.log('PASS: offline composer JS wiring; MIME fallback rejected, HTML replay data escaped and script parses, custom dimensions and platform preset, renderer subset status, motion, exports and reset. Canvas capture/draw mocked; browser visual QA not claimed.');
})().catch(e=>{console.error(e);process.exit(1)});

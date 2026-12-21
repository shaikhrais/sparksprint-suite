'use strict';
// Build a local, scoped copy of the exact official Tabler release. No runtime CDN.
const fs=require('fs'),path=require('path'),crypto=require('crypto'),cp=require('child_process');
const postcss=require('postcss'),parse=require('postcss-selector-parser');
const dir=process.argv[2],out=process.argv[3];
const bytes=fs.readFileSync(dir);
const expected='lqR2kfrxvH6q0fESm4ABJk3lhUJGQ/tBtiNi4oSCvDgMNljStTLpY38F+e5EtaUqufpbZq8MIxN94QK8cTApAA==';
if(crypto.createHash('sha512').update(bytes).digest('base64')!==expected)throw Error('Tabler package integrity mismatch');
const css=cp.execFileSync('tar',['-xOf',dir,'package/dist/css/tabler.min.css'],{encoding:'utf8',maxBuffer:4*1024*1024});
const root=postcss.parse(css);
const scope=':where(.ss-tabler-scope)';
root.walkAtRules('charset',r=>r.remove());
root.walkAtRules('import',r=>{throw Error('Unexpected @import '+r.params)});
root.walkComments(c=>{if(/sourceMappingURL/.test(c.text))c.remove();});
root.walkRules(rule=>{
 let p=rule.parent;while(p){if(p.type==='atrule'&&/keyframes$/i.test(p.name))return;p=p.parent;}
 rule.selector=parse(selectors=>{
  selectors.each(sel=>{
   const first=sel.nodes[0];
   if(first&&(first.type==='tag'&&['html','body'].includes(first.value)||first.type==='pseudo'&&first.value===':root')){
    first.replaceWith(parse().astSync(scope).nodes[0].nodes[0]);return;
   }
   const prefix=parse().astSync(scope+' ').nodes[0].nodes;
   sel.prepend(...prefix.slice().reverse());
  });
 }).processSync(rule.selector);
});
fs.mkdirSync(path.dirname(out),{recursive:true});
fs.writeFileSync(out,root.toString()+'\n');
console.log('Scoped official Tabler 1.7.5 CSS, sha256 '+crypto.createHash('sha256').update(fs.readFileSync(out)).digest('hex'));

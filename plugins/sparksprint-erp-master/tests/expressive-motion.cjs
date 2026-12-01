const fs=require('node:fs'),assert=require('node:assert/strict'),path=require('node:path');
const css=fs.readFileSync(path.join(__dirname,'../assets/tabler-ui.css'),'utf8').split('/* Expressive motion tokens.')[1];
assert(css.includes('@media(prefers-reduced-motion:no-preference)'));
assert(css.includes('@media print'));
for(const key of ['card','chart','icon','dialog','backdrop'])assert(css.includes('@keyframes ss-motion-'+key));
assert(!/infinite|animation-delay\s*:\s*(?:[7-9]\d|\d{3,})ms|url\s*\(/.test(css));
assert(css.includes('animation-delay:60ms'));
assert(css.includes(':not(:disabled):not([aria-disabled=true])'));
console.log('Expressive motion: five finite patterns, bounded stagger, disabled controls, reduced motion and print guards verified.');
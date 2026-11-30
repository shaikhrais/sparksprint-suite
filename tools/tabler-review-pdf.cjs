'use strict';
const fs=require('fs'),path=require('path');
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SS_SCREENSHOT_CONTEXT!=='disposable')throw Error('Synthetic CI only');
const {chromium}=require(process.env.SS_PLAYWRIGHT_MODULE);
const output=process.env.SS_SCREENSHOT_DIR;
(async()=>{
 const names=fs.readdirSync(output).filter(n=>/^tabler-review-.*\.png$/.test(n)).sort();
 if(names.length<6)throw Error('Missing role screenshot evidence: '+names.join(', '));
 names.push('backend-menu-desktop.png');
 const pages=names.map(n=>{
  const img=fs.readFileSync(path.join(output,n)).toString('base64');
  return '<section><header>SPARKSPRINT / TABLER 1.7.5</header><h1>'+n.replace(/^tabler-review-/,'').replace(/\.png$/,'').replaceAll('-',' ')+'</h1><p>Authenticated disposable WordPress screenshot. Fictional test records; not production.</p><img src="data:image/png;base64,'+img+'"></section>';
 });
 const browser=await chromium.launch({headless:true});try{
 const page=await browser.newPage();await page.setContent('<!doctype html><html><head><style>@page{size:A4 landscape;margin:12mm}body{font:13px Arial;color:#172336;margin:0}section{break-after:page}section:last-child{break-after:auto}header{color:#4632da;font-weight:700;letter-spacing:1px}h1{margin:6px 0;font-size:19px;text-transform:capitalize}p{margin:0 0 10px;color:#64748b}img{display:block;max-width:100%;max-height:155mm;object-fit:contain;object-position:top left;border:1px solid #ddd}</style></head><body>'+pages.join('')+'</body></html>');
 await page.evaluate(()=>Promise.all([...document.images].map(i=>i.decode())));
 await page.pdf({path:path.join(output,'SparkSprint-Tabler-Role-Dashboards.pdf'),printBackground:true,preferCSSPageSize:true});
 console.log('Generated actual authenticated Tabler screenshot PDF with '+pages.length+' pages.');
 const backendNames=['backend-shell-desktop.png',...fs.readdirSync(output).filter(n=>/^backend-group-.*\.png$/.test(n)).sort(),'backend-module-leads-desktop.png','backend-cpt-customers-desktop.png','backend-shell-mobile-open.png'];
 const backendPages=backendNames.map(n=>'<section><header>SPARKSPRINT / TABLER BACKEND</header><h1>'+n.replace(/\.png$/,'').replaceAll('-',' ')+'</h1><p>Authenticated disposable WordPress screenshot; fictional records.</p><img src="data:image/png;base64,'+fs.readFileSync(path.join(output,n)).toString('base64')+'"></section>');
 await page.setContent('<!doctype html><html><head><style>@page{size:A4 landscape;margin:10mm}body{font:13px Arial;color:#172336;margin:0}section{break-after:page}section:last-child{break-after:auto}header{color:#4632da;font-weight:700}h1{margin:6px 0;font-size:19px;text-transform:capitalize}p{margin:0 0 8px;color:#64748b}img{display:block;max-width:100%;max-height:160mm;object-fit:contain;object-position:top left;border:1px solid #ddd}</style></head><body>'+backendPages.join('')+'</body></html>');
 await page.evaluate(()=>Promise.all([...document.images].map(i=>i.decode())));
 await page.pdf({path:path.join(output,'SparkSprint-Tabler-Backend-Review.pdf'),printBackground:true,preferCSSPageSize:true});
 console.log('Generated Tabler backend review PDF with '+backendPages.length+' pages.');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1;});

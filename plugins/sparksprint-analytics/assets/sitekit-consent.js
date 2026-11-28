(() => {
 'use strict';
 const root=document.getElementById('ss-sitekit-consent');
 if(!root || typeof window.wp_has_consent!=='function' || typeof window.wp_set_consent!=='function')return;
 const panel=document.getElementById('ss-sitekit-panel'), prefs=document.getElementById('ss-sitekit-preferences'), statistics=document.getElementById('ss-sitekit-statistics'), marketing=document.getElementById('ss-sitekit-marketing'), status=document.getElementById('ss-sitekit-status'), save=document.getElementById('ss-sitekit-save'), reject=document.getElementById('ss-sitekit-reject');
 if(!panel||!prefs||!statistics||!marketing||!status||!save||!reject)return;
 const key='ss-sitekit-consent-choice-v1';
 const categories=['statistics','statistics-anonymous','marketing','preferences'];
 function read(){try{const x=JSON.parse(localStorage.getItem(key));return x&&typeof x.statistics==='boolean'&&typeof x.marketing==='boolean'&&x.until>Date.now()&&x.until<=Date.now()+180*86400000?x:null;}catch(e){return null;}}
 function show(open){panel.hidden=!open;prefs.setAttribute('aria-expanded',String(open));}
 function apply(s,m){try{window.wp_set_consent('statistics',s?'allow':'deny');window.wp_set_consent('statistics-anonymous',s?'allow':'deny');window.wp_set_consent('marketing',m?'allow':'deny');window.wp_set_consent('preferences','deny');return categories.every((c,i)=>Boolean(window.wp_has_consent(c))===[s,s,m,false][i]);}catch(e){return false;}}
 function store(s,m){try{localStorage.setItem(key,JSON.stringify({statistics:s,marketing:m,until:Date.now()+180*86400000}));const saved=read();if(!saved||saved.statistics!==s||saved.marketing!==m)throw Error();}catch(e){apply(false,false);status.textContent='Your choices could not be saved. Optional tracking remains off.';return;}if(!apply(s,m)){try{localStorage.removeItem(key);}catch(e){}apply(false,false);status.textContent='Your optional choices could not be applied. Please try again.';return;}statistics.checked=s;marketing.checked=m;status.textContent='Your privacy preferences have been saved.';show(false);prefs.focus();}
 save.addEventListener('click',()=>store(statistics.checked,marketing.checked));reject.addEventListener('click',()=>store(false,false));
 prefs.addEventListener('click',()=>{statistics.checked=!!window.wp_has_consent('statistics');marketing.checked=!!window.wp_has_consent('marketing');show(panel.hidden);});
 window.addEventListener('storage',e=>{if(e.key!==key&&e.key!==null)return;const x=read();apply(!!x?.statistics,!!x?.marketing);statistics.checked=!!x?.statistics;marketing.checked=!!x?.marketing;show(!x);});
 const x=read();if(!x)apply(false,false);else if(!apply(x.statistics,x.marketing)){apply(false,false);status.textContent='Saved choices could not be restored. Please choose again.';}
 statistics.checked=!!x?.statistics&&!!window.wp_has_consent('statistics');marketing.checked=!!x?.marketing&&!!window.wp_has_consent('marketing');root.hidden=false;show(!x||statistics.checked!==x?.statistics||marketing.checked!==x?.marketing);
})();

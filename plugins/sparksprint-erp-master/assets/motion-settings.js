/* Local device-only motion preferences. No account data, network requests or permissions. */
(function(){
'use strict';
const key='sparksprint.motion.v1',groups=['page','cards','charts','icons','dialogs','loading','buttons','forms','tables','navigation','feedback','disclosures','media','layout','badges'];
const defaults=()=>({enabled:true,speed:'normal',...Object.fromEntries(groups.map(g=>[g,true]))});
function normalize(value){const result=defaults();if(!value||typeof value!=='object'||Array.isArray(value))return result;
 if(typeof value.enabled==='boolean')result.enabled=value.enabled;
 if(['fast','normal','relaxed'].includes(value.speed))result.speed=value.speed;
 for(const group of groups)if(typeof value[group]==='boolean')result[group]=value[group];
 return result;
}
let prefs;try{prefs=normalize(JSON.parse(localStorage.getItem(key)||'null'));}catch(_){prefs=defaults();}
let panel=null;
function apply(){
 const target=document.documentElement.dataset;target.ssMotionAll=prefs.enabled?'on':'off';target.ssMotionSpeed=prefs.speed;
 for(const group of groups)target['ssMotion'+group[0].toUpperCase()+group.slice(1)]=prefs[group]?'on':'off';
 document.dispatchEvent(new Event('ss-motion-settings-changed'));
}
function save(){try{localStorage.setItem(key,JSON.stringify(prefs));}catch(_){}apply();}
function make(tag,text){const node=document.createElement(tag);if(text)node.textContent=text;return node;}
function render(){
 const root=document.querySelector('#ss-portal-content,body.ss-backend-ui #wpbody-content');
 if(!root||panel?.isConnected)return;
 panel=make('details');panel.className='ss-motion-settings';panel.append(make('summary','Motion settings'));
 const body=make('div');body.className='ss-motion-settings__body';panel.append(body);
 body.append(make('strong','Animation preferences'),make('p','Applies to this browser. Your device’s reduced-motion setting always takes priority.'));
 const fields={};
 function toggle(name,label){
  const row=make('label');const input=make('input');input.type='checkbox';input.checked=prefs[name];row.append(input,make('span',label));body.append(row);fields[name]=input;
  input.addEventListener('change',()=>{prefs[name]=input.checked;save();});
 }
 toggle('enabled','All animations');
 const row=make('label','Speed');const speed=make('select');
 for(const [value,label] of [['fast','Fast (0.7× duration)'],['normal','Normal'],['relaxed','Relaxed (1.4× duration)']]){const option=make('option',label);option.value=value;speed.append(option);}
 speed.value=prefs.speed;row.append(speed);body.append(row);
 speed.addEventListener('change',()=>{prefs.speed=speed.value;save();});
 for(const [group,label] of [['page','Page transitions'],['cards','Cards and widgets'],['charts','Charts and meters'],['icons','Icons'],['dialogs','Dialogs'],['loading','Loading animation'],['buttons','Button feedback'],['forms','Form fields and selection'],['tables','Tables and lists'],['navigation','Navigation and tabs'],['feedback','Alerts and notifications'],['disclosures','Accordions and menus'],['media','Media and image tiles'],['layout','Layout and typography'],['badges','Badges and chips']])toggle(group,label);
 const reset=make('button','Reset defaults');reset.type='button';reset.addEventListener('click',()=>{prefs=defaults();speed.value=prefs.speed;for(const [name,input] of Object.entries(fields))input.checked=prefs[name];save();});body.append(reset);
 const toolbar=root.querySelector('.ssui-toolbar');
 if(toolbar)toolbar.after(panel);else root.prepend(panel);
}
apply();
document.addEventListener('DOMContentLoaded',render);
document.addEventListener('ss-portal-content-ready',render);
if(document.readyState!=='loading')render();
})();

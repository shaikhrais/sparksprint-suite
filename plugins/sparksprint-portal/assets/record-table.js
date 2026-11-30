(function(){
'use strict';
// Enhances existing authorized server-rendered tables only; never fetches, changes forms, or persists data.
function init(){
 document.querySelectorAll('table[data-ss-record-table]').forEach(table=>{
  const body=table.tBodies[0],head=table.tHead?.rows[0];if(!body||!head||table.dataset.ssRecordReady)return;
  const count=head.cells.length,rows=Array.from(body.rows).filter(row=>row.cells.length===count);
  if(!rows.length)return;
  table.dataset.ssRecordReady='1';
  const label=table.dataset.ssRecordTable,fields=(table.dataset.ssRecordColumns||'0').split(',').map(Number).filter(i=>Number.isInteger(i)&&i>=0&&i<count);
  if(!fields.length)return;
  const bar=document.createElement('div');bar.className='ss-record-toolbar';bar.setAttribute('role','group');bar.setAttribute('aria-label',label+' view controls');
  const searchLabel=document.createElement('label');searchLabel.textContent='Filter loaded records';
  const input=document.createElement('input');input.type='search';input.placeholder='Search this page';input.maxLength=100;searchLabel.append(input);
  const reset=document.createElement('button');reset.type='button';reset.textContent='Clear';reset.className='button';
  const status=document.createElement('output');status.setAttribute('role','status');
  bar.append(searchLabel,reset,status);table.before(bar);
  let sort=-1,ascending=true;
  function text(row,col){return row.cells[col]?.innerText.trim()||'';}
  function render(){
   const q=input.value.trim().toLocaleLowerCase();let visible=0;
   const ordered=sort<0?rows.slice():rows.slice().sort((a,b)=>(ascending?1:-1)*text(a,sort).localeCompare(text(b,sort),undefined,{numeric:true,sensitivity:'base'}));
   ordered.forEach(row=>{const matches=!q||fields.some(col=>text(row,col).toLocaleLowerCase().includes(q));row.hidden=!matches;if(matches)visible++;body.append(row);});
   status.textContent=visible+' of '+rows.length+' loaded rows · server pagination unchanged';
   Array.from(head.cells).forEach((cell,i)=>{if(i===sort)cell.setAttribute('aria-sort',ascending?'ascending':'descending');else cell.removeAttribute('aria-sort');});
  }
  fields.forEach(i=>{
   const cell=head.cells[i];if(cell.querySelector('button,a,input,select'))return;
   const button=document.createElement('button');button.type='button';button.className='ss-record-sort';button.textContent=cell.textContent.trim()+' ↕';
   button.addEventListener('click',()=>{ascending=sort===i?!ascending:true;sort=i;render();});
   cell.replaceChildren(button);
  });
  input.addEventListener('input',render);reset.addEventListener('click',()=>{input.value='';sort=-1;ascending=true;render();input.focus();});render();
 });
}
document.addEventListener('ss-portal-content-ready',init);
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();

(function () {
  'use strict';
  function el(tag, text, cls) {var n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n;}
  function input(parent,label,val,on,kind){
    var wrap=el('label',label),node=el(kind==='textarea'?'textarea':'input');
    if(kind!=='textarea')node.type=kind||'text';else node.rows=3;
    node.value=typeof val==='string'?val:'';
    node.addEventListener('input',function(){on(node.value);});wrap.appendChild(node);parent.appendChild(wrap);return node;
  }
  function select(parent,label,value,choices,on){
    var wrap=el('label',label),node=el('select');
    choices.forEach(function(pair){var op=el('option',pair[1]);op.value=pair[0];node.appendChild(op);});
    node.value=value;node.addEventListener('change',function(){on(node.value);});wrap.appendChild(node);parent.appendChild(wrap);return node;
  }
  function button(parent,label,on){var b=el('button',label,'button');b.type='button';b.addEventListener('click',on);parent.appendChild(b);return b;}
  document.querySelectorAll('.ss-ea-spec-editor').forEach(function(editor){
    var control=editor.querySelector('.ss-ea-editor-controls'),text=editor.querySelector('textarea[name=spec]'),status=editor.querySelector('.ss-ea-spec-status'),data;
    var kind=editor.dataset.kind;
    function sync(){text.value=JSON.stringify(data,null,2);status.textContent='Draft updated. Save a new immutable revision to preview.';}
    function redraw(){control.replaceChildren();if(kind==='template')template();else segment();sync();}
    function template(){
      var basics=el('div',undefined,'ss-ea-panel');basics.appendChild(el('h3','Email and brand'));
      ['title','subject','preheader'].forEach(k=>input(basics,k,data[k],v=>{data[k]=v;sync();}));
      data.brand=data.brand||{};data.sender=data.sender||{};
      var designSelect=select(basics,'Email design',data.design||'hero',[['minimal','Minimal'],['executive','Executive brief'],['hero','Branded hero'],['editorial','Editorial'],['offer','Offer spotlight'],['newsletter','Newsletter']],v=>{data.design=v;sync();});
      designSelect.setAttribute('aria-label','Email design');designSelect.setAttribute('data-ss-email-design-picker','1');
      ['name','primary','background','text'].forEach(k=>input(basics,'Brand '+k,data.brand[k],v=>{data.brand[k]=v;sync();},k==='name'?'text':'color'));
      select(basics,'Brand logo',data.brand.logo||'',[['','No logo'],['spark-logo','Official SparkSprint logo']],v=>{if(v)data.brand.logo=v;else delete data.brand.logo;sync();});
      var illustrations=[['web-review','Website review'],['workspace','Workspace'],['planning','Planning']];
      var actionChoices=[['book_consultation','Request consultation'],['request_audit','Request website audit'],['view_audit','View audit'],['view_quote','Review quote'],['place_order','Request service'],['approve_artwork','Review artwork'],['request_support','Request support'],['manage_preferences','Manage email preferences'],['give_feedback','Give feedback'],['renew_service','Review renewal'],['view_offer','View service options'],['view_contract','Review contract'],['view_project','View project updates']];
      var symbols=[['check','✓ Check'],['search','⌕ Search'],['arrow','→ Arrow'],['calendar','▦ Calendar'],['document','▤ Document'],['spark','✦ Spark'],['question','? Question'],['offer','% Offer'],['cart','＋ Cart'],['growth','↗ Growth']];
      ['name','address','email'].forEach(k=>input(basics,'Sender '+k,data.sender[k],v=>{data.sender[k]=v;sync();}));
      input(basics,'Unsubscribe URL placeholder',data.unsubscribe_url,v=>{data.unsubscribe_url=v;sync();});
      control.appendChild(basics);
      var cards=el('div',undefined,'ss-ea-blocks');cards.appendChild(el('h3','Email content blocks'));
      data.blocks=Array.isArray(data.blocks)?data.blocks:[];
      data.blocks.forEach(function(block,i){
        var card=el('section',undefined,'ss-ea-panel');card.appendChild(el('strong',(i+1)+' · '+block.type));
        var toolbar=el('div',undefined,'ss-ea-controls');
        button(toolbar,'↑',()=>{if(i>0&&block.type!=='footer'){var a=data.blocks[i-1];data.blocks[i-1]=block;data.blocks[i]=a;redraw();}});
        button(toolbar,'↓',()=>{if(i<data.blocks.length-1&&data.blocks[i+1].type!=='footer'&&block.type!=='footer'){var a=data.blocks[i+1];data.blocks[i+1]=block;data.blocks[i]=a;redraw();}});
        button(toolbar,'Remove',()=>{data.blocks.splice(i,1);redraw();});card.appendChild(toolbar);
        if(['heading','text','footer'].includes(block.type))input(card,'Text',block.text,v=>{block.text=v;sync();},'textarea');
        if(block.type==='cta'){input(card,'Button label',block.label,v=>{block.label=v;sync();});input(card,'Approved HTTPS URL',block.url,v=>{block.url=v;sync();});}
        if(block.type==='image'){input(card,'Image URL',block.url,v=>{block.url=v;sync();});input(card,'Alternative text',block.alt,v=>{block.alt=v;sync();});}
        if(block.type==='action'){select(card,'Action button',block.action_id,actionChoices,v=>{block.action_id=v;sync();});card.appendChild(el('small','Draft-only: destination must be independently verified before activation.'));}
        if(block.type==='visual')select(card,'Approved illustration',block.asset,illustrations,v=>{block.asset=v;sync();});
        if(block.type==='feature'){select(card,'Feature icon',block.symbol,symbols,v=>{block.symbol=v;sync();});input(card,'Feature label',block.label,v=>{block.label=v;sync();});input(card,'Feature text',block.text,v=>{block.text=v;sync();},'textarea');}
        cards.appendChild(card);
      });
      var types=[['heading','Heading'],['text','Text'],['cta','Button'],['action','Business action button'],['image','Image'],['visual','Approved illustration'],['feature','Icon feature'],['separator','Separator'],['footer','Footer text']];
      var picker=select(cards,'Add block','text',types,()=>{});
      button(cards,'+ Add block',()=>{
        if(data.blocks.length>=20)return;
        var t=picker.value,block={type:t};
        if(['heading','text','footer'].includes(t))block.text='New text';
        if(t==='cta'){block.label='Learn more';block.url='https://sparksprint.ca/';}
        if(t==='image'){block.url='https://sparksprint.ca/';block.alt='Describe the approved image';}
        if(t==='action')block.action_id='book_consultation';
        if(t==='visual')block.asset='web-review';
        if(t==='feature'){block.symbol='check';block.label='Feature';block.text='Describe the benefit';}
        if(t==='footer'){if(data.blocks.some(b=>b.type==='footer'))return;data.blocks.push(block);}
        else {var foot=data.blocks.findIndex(b=>b.type==='footer');data.blocks.splice(foot===-1?data.blocks.length:foot,0,block);}
        redraw();
      });control.appendChild(cards);
    }
    function segment(){
      var p=el('div',undefined,'ss-ea-panel');
      input(p,'Purpose (marketing, marketing:topic or inquiry_reply)',data.purpose,v=>{data.purpose=v;sync();});
      var stages=['New','Qualified','Contacted','Interested','Appointment Booked','Proposal Sent','Negotiation','Won','Lost'];
      function group(parent,g,depth){
        if(depth>4)return;
        var panel=el('div',undefined,'ss-ea-rule-group');select(panel,'Match',g.op,[['all','All conditions (AND)'],['any','Any condition (OR)']],v=>{g.op=v;sync();});
        (g.rules||[]).forEach(function(rule,i){
          var row=el('div',undefined,'ss-ea-rule');if(rule.op)group(row,rule,depth+1);
          else {
            select(row,'Field',rule.field,[['stage','CRM stage'],['source','CRM source'],['tag','Tag']],v=>{rule.field=v;rule.value=v==='stage'?'New':'';redraw();});
            select(row,'Operator',rule.operator,[['is','Is'],['is_not','Is not']],v=>{rule.operator=v;sync();});
            if(rule.field==='stage')select(row,'Stage',rule.value,stages.map(x=>[x,x]),v=>{rule.value=v;sync();});
            else input(row,'Value',rule.value,v=>{rule.value=v;sync();});
          }
          button(row,'Remove',()=>{g.rules.splice(i,1);redraw();});panel.appendChild(row);
        });
        button(panel,'+ Rule',()=>{g.rules=g.rules||[];g.rules.push({field:'stage',operator:'is',value:'New'});redraw();});
        if(depth<4)button(panel,'+ Group',()=>{g.rules=g.rules||[];g.rules.push({op:'all',rules:[{field:'stage',operator:'is',value:'New'}]});redraw();});
        parent.appendChild(panel);
      }
      group(p,data.rules,1);control.appendChild(p);
    }
    function load(){try{data=JSON.parse(text.value);if(!data||typeof data!=='object'||Array.isArray(data))throw Error();redraw();editor.querySelector('.ss-ea-json').open=false;}catch(e){status.textContent='Invalid JSON. Edit the specification and reload.';}}
    editor.querySelector('.ss-ea-reload-editor').addEventListener('click',load);
    load();
  });
})();

(function () {
    'use strict';
    const workspace = document.querySelector('.ss-portal__workspace-layout');
    if (!workspace) return;
    const details = workspace.querySelector('#ss-portal-nav-details');
    if (details) {
        const sync = () => workspace.querySelector('[data-ssui-menu-toggle]')?.setAttribute('aria-expanded', String(details.open));
        details.addEventListener('toggle',sync);
        workspace.addEventListener('click',event=>{if(event.target.closest('[data-ssui-menu-toggle]')){details.open=!details.open;sync();}});
        document.addEventListener('ss-portal-content-ready',sync);sync();
    }
    // Reinitialize only newly inserted owner catalogue; no duplicate listeners.
    function initCatalogue(){
    const catalog = workspace.querySelector('#ssui-library');
    if (!catalog || catalog.dataset.ssCatalogReady) return;
    catalog.dataset.ssCatalogReady='1';
    catalog.querySelectorAll('[data-ssui-tabs]').forEach(root => {
        const tabs = Array.from(root.querySelectorAll('[role=tab]'));
        function activate(active, focus = false) {
            tabs.forEach(tab => {
                const selected = tab === active;
                tab.setAttribute('aria-selected', String(selected));
                tab.tabIndex = selected ? 0 : -1;
                const panel = document.getElementById(tab.getAttribute('aria-controls'));
                if (panel && root.contains(panel)) panel.hidden = !selected;
            });
            if (focus) active.focus();
        }
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab));
            tab.addEventListener('keydown', event => {
                let next;
                switch (event.key) {
                    case 'ArrowRight': next = (index + 1) % tabs.length; break;
                    case 'ArrowLeft': next = (index - 1 + tabs.length) % tabs.length; break;
                    case 'Home': next = 0; break;
                    case 'End': next = tabs.length - 1; break;
                    default: return;
                }
                event.preventDefault();
                activate(tabs[next], true);
            });
        });
    });
    const openers = new WeakMap();
    catalog.querySelectorAll('[data-ssui-dialog-open]').forEach(opener => {
        opener.addEventListener('click', () => {
            const dialog = document.getElementById(opener.dataset.ssuiDialogOpen);
            if (!dialog || !catalog.contains(dialog) || typeof dialog.showModal !== 'function') return;
            if (!dialog.open) {
                openers.set(dialog, opener);
                dialog.showModal();
            }
        });
    });
    catalog.querySelectorAll('dialog').forEach(dialog => {
        dialog.querySelectorAll('[data-ssui-dialog-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('close', () => openers.get(dialog)?.focus());
    });
    catalog.querySelectorAll('[data-ssui-demo-result]').forEach(button => {
        button.addEventListener('click', () => {
            const result = button.closest('.ssui-panel')?.querySelector('.ssui-demo-result');
            if (result) result.textContent = button.dataset.ssuiDemoResult;
        });
    });

    const kitchen=catalog.querySelector('#ssks-demo');
    if (kitchen) {
        kitchen.addEventListener('click', event => {
            const button=event.target.closest('button');
            if (!button || !kitchen.contains(button)) return;
            const card=button.closest('.ssks-example');
            if (!card) return;
            if (button.hasAttribute('data-ssks-choice')) {
                button.closest('.ssks-group').querySelectorAll('[data-ssks-choice]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));
            }
            if (button.hasAttribute('data-ssks-feedback')) {
                const out=card.querySelector('.ssks-output');
                if(out)out.textContent='Local preview: '+(button.getAttribute('aria-label')||button.textContent.trim());
            }
            if(button.hasAttribute('data-ssks-transfer')){
                const source=card.querySelector('select:not([data-ssks-target])'),target=card.querySelector('[data-ssks-target]');
                Array.from(source.selectedOptions).forEach(option=>target.append(option));
            }
        });
        kitchen.addEventListener('input',event=>{
            if(!event.target.matches('[data-ssks-range]'))return;
            const output=event.target.closest('.ssks-example').querySelector('.ssks-output');
            if(output)output.textContent=event.target.value;
        });
    }

    const advanced=catalog.querySelector('#ssks-advanced');
    if (advanced) {
        const table=advanced.querySelector('[data-ssadv-table]');
        const records=[{name:'Example website',status:'New',effort:12},{name:'Example branding',status:'Review',effort:8},{name:'Example SEO',status:'Ready',effort:5},{name:'Example report',status:'Review',effort:2},{name:'Example banner',status:'New',effort:4},{name:'Example campaign',status:'Ready',effort:9}];
        let page=0,sort='name',direction=1;
        const redraw=()=>{
            const term=table.querySelector('[data-ssadv-search]').value.toLowerCase(),status=table.querySelector('[data-ssadv-filter]').value,size=Number(table.querySelector('[data-ssadv-size]').value);
            const filtered=records.filter(r=>r.name.toLowerCase().includes(term)&&(!status||r.status===status)).sort((a,b)=>direction*(typeof a[sort]==='number'?a[sort]-b[sort]:a[sort].localeCompare(b[sort])));
            const pages=Math.max(1,Math.ceil(filtered.length/size));page=Math.min(page,pages-1);
            const body=table.querySelector('[data-ssadv-rows]');body.replaceChildren();
            filtered.slice(page*size,(page+1)*size).forEach(record=>{
                const row=document.createElement('tr');
                ['name','status','effort'].forEach(key=>{const cell=document.createElement(key==='name'?'th':'td');if(key==='name')cell.scope='row';cell.textContent=record[key];row.append(cell);});body.append(row);
            });
            if(!filtered.length){const row=document.createElement('tr'),cell=document.createElement('td');cell.colSpan=3;cell.textContent='No matching examples';row.append(cell);body.append(row);}
            table.querySelector('[data-ssadv-page]').textContent=(page+1)+' / '+pages+' · '+filtered.length+' examples';
            table.querySelector('[data-ssadv-prev]').disabled=page===0;table.querySelector('[data-ssadv-next]').disabled=page>=pages-1;
            table.querySelectorAll('[data-ssadv-sort]').forEach(b=>{const th=b.closest('th');if(b.dataset.ssadvSort===sort)th.setAttribute('aria-sort',direction===1?'ascending':'descending');else th.removeAttribute('aria-sort');});
        };
        table.querySelector('[data-ssadv-search]').addEventListener('input',()=>{page=0;redraw();});
        ['[data-ssadv-filter]','[data-ssadv-size]'].forEach(sel=>table.querySelector(sel).addEventListener('change',()=>{page=0;redraw();}));
        table.querySelector('[data-ssadv-prev]').addEventListener('click',()=>{page=Math.max(0,page-1);redraw();});
        table.querySelector('[data-ssadv-next]').addEventListener('click',()=>{page++;redraw();});
        table.querySelectorAll('[data-ssadv-sort]').forEach(b=>b.addEventListener('click',()=>{const key=b.dataset.ssadvSort;direction=key===sort?-direction:1;sort=key;page=0;redraw();}));redraw();
        const wizard=advanced.querySelector('[data-ssadv-wizard]'),steps=Array.from(wizard.querySelectorAll('[data-ssadv-step]')),name=wizard.querySelector('[data-ssadv-name]');
        let step=0;
        const show=()=>{steps.forEach((el,i)=>el.hidden=i!==step);wizard.querySelectorAll('.ssadv-wizard-steps li').forEach((li,i)=>{if(i===step)li.setAttribute('aria-current','step');else li.removeAttribute('aria-current');});wizard.querySelector('[data-ssadv-back]').disabled=step===0;wizard.querySelector('[data-ssadv-forward]').textContent=step===2?'Reset preview':'Next';wizard.querySelector('[data-ssadv-summary]').textContent=name.value+' · '+wizard.querySelector('[data-ssadv-service]').value;};
        wizard.querySelector('[data-ssadv-forward]').addEventListener('click',()=>{if(step===0&&!name.value.trim()){name.reportValidity();name.focus();return;}if(step===2){step=0;name.value='';}else step++;show();});
        wizard.querySelector('[data-ssadv-back]').addEventListener('click',()=>{step=Math.max(0,step-1);show();});
        const editor=advanced.querySelector('[data-ssadv-editor]'),editable=editor.querySelector('[contenteditable]');
        let range=null;
        const remember=()=>{const sel=window.getSelection();if(sel&&sel.rangeCount&&editable.contains(sel.getRangeAt(0).commonAncestorContainer))range=sel.getRangeAt(0).cloneRange();};
        editable.addEventListener('mouseup',remember);editable.addEventListener('keyup',remember);
        editor.querySelectorAll('[data-ssadv-format]').forEach(b=>{b.addEventListener('mousedown',e=>e.preventDefault());b.addEventListener('click',()=>{if(!range||range.collapsed||!editable.contains(range.commonAncestorContainer))return;const node=document.createElement(b.dataset.ssadvFormat==='strong'?'strong':'em');node.textContent=range.toString();range.deleteContents();range.insertNode(node);range=null;editable.focus();});});
        editor.querySelector('[data-ssadv-clear]').addEventListener('click',()=>{editable.textContent=editable.innerText;range=null;});
        editable.addEventListener('paste',e=>{e.preventDefault();const sel=window.getSelection();if(!sel||!sel.rangeCount||!editable.contains(sel.getRangeAt(0).commonAncestorContainer))return;const r=sel.getRangeAt(0);r.deleteContents();const t=document.createTextNode((e.clipboardData?.getData('text/plain')||'').slice(0,2000));r.insertNode(t);r.setStartAfter(t);r.collapse(true);sel.removeAllRanges();sel.addRange(r);});
        // Prevent HTML injection through drag/drop; no persistence or HTML rendering from user input.
        editable.addEventListener('drop',e=>e.preventDefault());
        const kanban=advanced.querySelector('[data-ssadv-kanban]');kanban.addEventListener('change',e=>{if(!e.target.matches('select'))return;const destination=Array.from(kanban.querySelectorAll('[data-ssadv-column]')).find(el=>el.dataset.ssadvColumn===e.target.value);if(destination){destination.append(e.target.closest('[data-ssadv-ticket]'));kanban.querySelector('output').textContent='Example card moved.';e.target.focus();}});
        const chart=advanced.querySelector('[data-ssadv-chart]');chart.querySelectorAll('[data-ssadv-period]').forEach(b=>b.addEventListener('click',()=>{const values=b.dataset.ssadvPeriod==='month'?[65,44,83]:[33,62,48];chart.querySelectorAll('[data-ssadv-period]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));chart.querySelectorAll('.ssadv-chart-bars>div').forEach((row,i)=>{row.querySelector('meter').value=values[i];row.querySelector('output').textContent=values[i];});}));
        const timeline=advanced.querySelector('[data-ssadv-timeline]');timeline.addEventListener('change',()=>{const n=timeline.querySelectorAll('input:checked').length;timeline.querySelector('progress').value=n;timeline.querySelector('output').textContent=n+' of 3 complete';});
    }
    }
    document.addEventListener('ss-portal-content-ready',initCatalogue);
    initCatalogue();
})();

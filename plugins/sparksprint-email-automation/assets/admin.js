(function () {
    'use strict';
    document.querySelectorAll('.ss-ea-board').forEach(function (board) {
        var container = board.querySelector('.ss-ea-cards');
        var map = board.querySelector('.ss-ea-map');
        var feedback = board.querySelector('.ss-ea-feedback');
        var form = board.closest('form');
        var drag = null;
        function steps() { return Array.from(container.querySelectorAll('.ss-ea-step')); }
        function type(step) { return step.querySelector('.ss-ea-type select').value; }
        function label(step) { var s = step.querySelector('.ss-ea-type select'); return s.options[s.selectedIndex].textContent; }
        function active() { return steps().filter(function (s) { return !!type(s); }); }
        function refresh(step) {
            var current = type(step);
            step.querySelectorAll('[data-type]').forEach(function (group) {
                var on = group.dataset.type === current;
                group.hidden = !on;
                group.querySelectorAll('input,select,textarea').forEach(function (input) { input.disabled = !on; });
            });
            step.hidden = !current;
            step.classList.toggle('ss-ea-unused', !current);
        }
        // Keep destination identity stable across drag reorder. Convert back to canonical indices only on submit.
        function destinations(step, all) {
            var position = all.indexOf(step);
            step.querySelectorAll('.ss-ea-branch-choice').forEach(function (select) {
                var input = select.previousElementSibling;
                var current = select.dataset.target === undefined ? (input.dataset.target || '') : select.dataset.target;
                select.replaceChildren();
                function option(value, text) { var o = document.createElement('option'); o.value = value; o.textContent = text; select.appendChild(o); }
                option('', 'Choose destination');
                if (input.name.endsWith('[yes]') || input.name.endsWith('[no]')) option('0', 'End path');
                all.slice(position + 1).forEach(function (target, offset) {
                    option(target.dataset.nodeId, 'Step ' + (position + offset + 2) + ' · ' + label(target));
                });
                if (Array.from(select.options).some(function(o){ return o.value === current; })) select.value = current;
                else select.value = '';
                select.dataset.target = current;
                // If a target has been removed or moved before the source, do not silently choose another.
                if (current && !select.value) select.setAttribute('aria-invalid','true');
                else select.removeAttribute('aria-invalid');
                input.disabled = true;
                select.disabled = !type(step) || select.closest('[data-type]').hidden;
            });
        }
        function draw(all) {
            map.replaceChildren();
            var title = document.createElement('strong'); title.textContent = 'Automation path · draft only'; map.appendChild(title);
            var start = document.createElement('div'); start.className = 'ss-ea-map-node ss-ea-map-trigger'; start.textContent = 'Trigger'; map.appendChild(start);
            all.forEach(function (step, pos) {
                var node = document.createElement('div'); node.className = 'ss-ea-map-node ss-ea-map-'+type(step); 
                var txt = document.createElement('span'); txt.textContent = (pos+1) + ' · ' + label(step); node.appendChild(txt);
                if (type(step)==='branch' || type(step)==='jump') {
                    var links = document.createElement('div'); links.className='ss-ea-map-links';
                    step.querySelectorAll('[data-type="'+type(step)+'"] .ss-ea-branch-choice').forEach(function(sel,j){
                        var dest=all.findIndex(function(candidate){return candidate.dataset.nodeId===sel.value;});
                        var p=document.createElement('span'); p.className=j===0?'ss-ea-yes':'ss-ea-no';
                        p.textContent=(type(step)==='branch'?(j===0?'Yes → ':'No → '):'Go → ')+(sel.value==='0'?'End':dest>=0?'Step '+(dest+1):'Unassigned');
                        links.appendChild(p);
                    });
                    node.appendChild(links);
                }
                map.appendChild(node);
            });
            var end = document.createElement('div'); end.className='ss-ea-map-node ss-ea-map-end';end.textContent='End';map.appendChild(end);
        }
        function render() {
            steps().forEach(refresh);
            var all = active();
            all.forEach(function(step, i){
                step.querySelector('legend').textContent='Step '+(i+1);
                destinations(step,all);
                step.querySelector('.ss-ea-up').disabled=i===0;
                step.querySelector('.ss-ea-down').disabled=i===all.length-1;
            });
            board.querySelector('.ss-ea-add').disabled=all.length===steps().length;
            draw(all);
        }
        steps().forEach(function(step){
            step.querySelectorAll('.ss-ea-target').forEach(function(input){
                // Keep the server form usable without JS; native select supports keyboard and touch.
                var select=document.createElement('select');select.className='ss-ea-branch-choice';select.dataset.target=input.dataset.target;
                input.hidden=true; input.after(select); select.addEventListener('change',function(){select.dataset.target=select.value;draw(active());});
            });
            step.querySelector('.ss-ea-type select').addEventListener('change',render);
            step.querySelector('.ss-ea-remove').addEventListener('click',function(){
                step.querySelector('.ss-ea-type select').value='';
                board.querySelectorAll('.ss-ea-branch-choice').forEach(function(s){
                    if(s.dataset.target===step.dataset.nodeId){s.dataset.target='';s.previousElementSibling.dataset.target='';s.value='';}
                });
                step.querySelectorAll('.ss-ea-branch-choice').forEach(function(s){s.dataset.target='';s.previousElementSibling.dataset.target='';});
                container.appendChild(step);render();
            });
            step.querySelector('.ss-ea-up').addEventListener('click',function(){var all=active(),i=all.indexOf(step);if(i>0){container.insertBefore(step,all[i-1]);render();}});
            step.querySelector('.ss-ea-down').addEventListener('click',function(){var all=active(),i=all.indexOf(step);if(i>=0&&i<all.length-1){container.insertBefore(all[i+1],step);render();}});
            step.querySelector('.ss-ea-handle').addEventListener('dragstart',function(e){drag=step;e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',step.dataset.nodeId);});
            step.addEventListener('dragover',function(e){if(drag&&drag!==step){e.preventDefault();e.dataTransfer.dropEffect='move';}});
            step.addEventListener('drop',function(e){if(!drag||drag===step)return;e.preventDefault();var all=active();if(all.indexOf(drag)<all.indexOf(step))container.insertBefore(drag,step.nextSibling);else container.insertBefore(drag,step);drag=null;render();});
            step.querySelector('.ss-ea-handle').addEventListener('dragend',function(){drag=null;});
        });
        board.querySelector('.ss-ea-add').addEventListener('click',function(){
            var step=steps().find(function(s){return !type(s);});
            if(!step)return;
            container.appendChild(step);step.querySelector('.ss-ea-type select').value='wait';render();step.querySelector('.ss-ea-type select').focus();
        });
        form.addEventListener('submit',function(e){
            var all=active(),valid=true,targets=[];
            all.forEach(function(step,i){
                step.querySelectorAll('.ss-ea-branch-choice:not(:disabled)').forEach(function(sel){
                    var dest=all.findIndex(function(t){return t.dataset.nodeId===sel.value;});
                    if(sel.value==='0')dest=-1;
                    if(!sel.value||(sel.value!=='0'&&dest<=i)){valid=false;sel.setAttribute('aria-invalid','true');}
                    targets.push({input:sel.previousElementSibling,value:dest+1});
                });
            });
            if(!valid){e.preventDefault();feedback.textContent='Choose valid later-step destinations before saving.';return;}
            steps().forEach(function(step){step.querySelectorAll('input,select,textarea').forEach(function(input){if(!type(step))input.disabled=true;});});
            all.forEach(function(step,i){step.querySelectorAll('[name]').forEach(function(input){input.name=input.name.replace(/^steps\[\d+\]/,'steps['+i+']');});});
            targets.forEach(function(target){target.input.disabled=false;target.input.value=target.value;});
        });
        render();
    });
})();

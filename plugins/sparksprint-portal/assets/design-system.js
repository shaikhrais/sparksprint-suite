(function () {
    'use strict';
    const workspace = document.querySelector('.ss-portal__workspace-layout');
    if (!workspace) return;
    const details = workspace.querySelector('#ss-portal-nav-details');
    const toggle = workspace.querySelector('[data-ssui-menu-toggle]');
    if (details && toggle) {
        const sync = () => toggle.setAttribute('aria-expanded', String(details.open));
        details.addEventListener('toggle', sync);
        toggle.addEventListener('click', () => { details.open = !details.open; sync(); });
        sync();
    }
    // The example catalogue has no form submission or persistence.
    const catalog = workspace.querySelector('#ssui-library');
    if (!catalog) return;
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
})();
